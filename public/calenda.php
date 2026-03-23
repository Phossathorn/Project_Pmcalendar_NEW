<?php

declare(strict_types=1);

session_start();
if (($_SESSION['authenticated'] ?? false) !== true) {
    header('Location: index.php');
    exit;
}
require_once __DIR__ . '/../src/UserStore.php';

$accountName = trim((string) ($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User'));
$accountPhoto = trim((string) ($_SESSION['avatar_url'] ?? ''));
$accountRole = trim((string) ($_SESSION['role'] ?? ''));
if ($accountRole === '') {
    $user = UserStore::findUser((string) ($_SESSION['username'] ?? ''));
    $accountRole = $user['role'] ?? 'Technician';
    $_SESSION['role'] = $accountRole;
}
$accountInitial = 'U';
if (preg_match('/[\p{L}\p{N}]/u', $accountName, $m) === 1) {
    $accountInitial = strtoupper((string) $m[0]);
}

header('Content-Type: text/html; charset=UTF-8');

$dsn = 'mysql:host=127.0.0.1;port=3306;dbname=db_pmmachine;charset=utf8mb4';
$dbUser = 'root';
$dbPass = '';

$rows = [];
$error = null;
$totalMachines = 0;
$cancelRequestCount = 0;
$allowedAreas = [];
$allowedPriorities = [];
$allowedCycles = ['1Y', '6M', '3M', '1M'];

$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'area' => (string) ($_GET['area'] ?? ''),
    'priority' => (string) ($_GET['priority'] ?? ''),
    'cycle' => (string) ($_GET['cycle'] ?? ''),
];

if (!in_array($filters['area'], $allowedAreas, true)) {
    $filters['area'] = '';
}
if (!in_array($filters['priority'], $allowedPriorities, true)) {
    $filters['priority'] = '';
}
if (!in_array($filters['cycle'], $allowedCycles, true)) {
    $filters['cycle'] = '';
}

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $tblStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t'
    );
    foreach (['machines', 'pm_programs', 'pm_schedules', 'pm_records_v2'] as $tableName) {
        $tblStmt->execute(['t' => $tableName]);
        if ((int) $tblStmt->fetchColumn() === 0) {
            throw new RuntimeException('Normalized PM tables are missing');
        }
    }

    $totalMachines = (int) $pdo->query('SELECT COUNT(*) FROM machines WHERE is_active = 1')->fetchColumn();
    $allowedAreas = $pdo->query(
        "SELECT DISTINCT area FROM machines WHERE is_active = 1 AND area <> '' ORDER BY area ASC"
    )->fetchAll(PDO::FETCH_COLUMN);
    $allowedPriorities = $pdo->query(
        "SELECT DISTINCT rank_code FROM machines WHERE is_active = 1 AND rank_code IS NOT NULL AND rank_code <> '' ORDER BY rank_code ASC"
    )->fetchAll(PDO::FETCH_COLUMN);
    $cancelRequestCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM pm_records_v2 WHERE action_status = 'CANCEL_REQUESTED'"
    )->fetchColumn();

    $where = ['m.is_active = 1'];
    $params = [];

    if ($filters['q'] !== '') {
        $where[] = '(m.machine_code LIKE :q OR m.machine_name LIKE :q)';
        $params['q'] = '%' . $filters['q'] . '%';
    }
    if ($filters['area'] !== '') {
        $where[] = 'm.area = :area';
        $params['area'] = $filters['area'];
    }
    if ($filters['priority'] !== '') {
        $where[] = 'm.rank_code = :priority';
        $params['priority'] = $filters['priority'];
    }
    if ($filters['cycle'] !== '') {
        $where[] = 'EXISTS (
            SELECT 1
            FROM pm_programs pgf
            WHERE pgf.machine_id = m.machine_id
              AND pgf.is_active = 1
              AND pgf.cycle_code = :cycle
        )';
        $params['cycle'] = $filters['cycle'];
    }

    $sql = <<<SQL
        SELECT
            m.machine_id,
            m.machine_code,
            m.machine_name,
            m.area,
            m.rank_code AS priority_level,
            (
                SELECT MAX(r.performed_date)
                FROM pm_records_v2 r
                JOIN pm_schedules ps ON ps.schedule_id = r.schedule_id
                JOIN pm_programs pg ON pg.program_id = ps.program_id
                WHERE pg.machine_id = m.machine_id
                  AND r.action_status = 'DONE'
            ) AS last_maintenance_date,
            (
                SELECT ps.plan_year
                FROM pm_schedules ps
                JOIN pm_programs pg ON pg.program_id = ps.program_id
                WHERE pg.machine_id = m.machine_id
                  AND ps.schedule_status NOT IN ('DONE', 'CANCEL')
                ORDER BY ps.plan_year ASC, ps.plan_month ASC, FIELD(pg.cycle_code, '1M', '3M', '6M', '1Y') ASC
                LIMIT 1
            ) AS next_plan_year,
            (
                SELECT ps.plan_month
                FROM pm_schedules ps
                JOIN pm_programs pg ON pg.program_id = ps.program_id
                WHERE pg.machine_id = m.machine_id
                  AND ps.schedule_status NOT IN ('DONE', 'CANCEL')
                ORDER BY ps.plan_year ASC, ps.plan_month ASC, FIELD(pg.cycle_code, '1M', '3M', '6M', '1Y') ASC
                LIMIT 1
            ) AS next_plan_month,
            (
                SELECT pg.cycle_code
                FROM pm_schedules ps
                JOIN pm_programs pg ON pg.program_id = ps.program_id
                WHERE pg.machine_id = m.machine_id
                  AND ps.schedule_status NOT IN ('DONE', 'CANCEL')
                ORDER BY ps.plan_year ASC, ps.plan_month ASC, FIELD(pg.cycle_code, '1M', '3M', '6M', '1Y') ASC
                LIMIT 1
            ) AS next_plan_cycle
        FROM machines m
        WHERE
    SQL;

    $sql .= "\n  " . implode("\n  AND ", $where);
    $sql .= <<<'SQL'

        ORDER BY
            CASE m.rank_code
                WHEN 'AA' THEN 1
                WHEN 'A' THEN 2
                WHEN 'B' THEN 3
                ELSE 4
            END,
            m.machine_code ASC
    SQL;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    $error = $e->getMessage();
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function priorityClassName(?string $priority): string
{
    $priority = strtoupper(trim((string) $priority));

    return match ($priority) {
        'AA+' => 'priority-aa-plus',
        'AA' => 'priority-aa',
        'A' => 'priority-a',
        'B' => 'priority-b',
        'C' => 'priority-c',
        default => 'priority-default',
    };
}

function thaiDateLabel(?string $dateValue): string
{
    $dateValue = trim((string) $dateValue);
    if ($dateValue === '' || $dateValue === '-') {
        return '-';
    }

    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $dateValue);
    if (!$dt instanceof DateTimeImmutable) {
        return $dateValue;
    }

    return $dt->format('d/m/Y');
}

function nextPlanLabel(?string $cycle, ?string $year, ?string $month): string
{
    $cycle = trim((string) $cycle);
    $year = (int) $year;
    $month = (int) $month;

    if ($cycle === '' || $year <= 0 || $month <= 0) {
        return '-';
    }

    return sprintf('%02d/%04d', $month, $year) . ' (' . $cycle . ')';
}

if (!in_array($filters['area'], $allowedAreas, true)) {
    $filters['area'] = '';
}
if (!in_array($filters['priority'], $allowedPriorities, true)) {
    $filters['priority'] = '';
}

$sidebarCurrentNav = 'calenda';
$sidebarAccountName = $accountName;
$sidebarAccountPhoto = $accountPhoto;
$sidebarAccountRole = $accountRole;
$sidebarAccountInitial = $accountInitial;
$sidebarCancelRequestCount = $cancelRequestCount;
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>รายการเครื่องจักร TEAM PM</title>
    <link rel="stylesheet" href="assets/css/calenda.css?v=<?= (int) filemtime(__DIR__ . '/assets/css/calenda.css') ?>">
</head>
<body>
    <div class="bg-orb orb-a"></div>
    <div class="bg-orb orb-b"></div>

    <main class="page">
        <div class="page-shell">
            <?php require __DIR__ . '/includes/sidebar.php'; ?>
            <section class="content-area">
                <header class="hero">
                    <div class="hero-main">
                        <p class="eyebrow">ระบบงาน PM TEAM</p>
                        <h1>รายการเครื่องจักร TEAM PM</h1>
                        <p class="sub">แสดงรายชื่อเครื่องจักรจากโครงสร้างข้อมูลใหม่ พร้อมวันซ่อมล่าสุดและรอบซ่อมบำรุงครั้งถัดไป</p>
                    </div>
                </header>

                <?php if ($error !== null): ?>
                    <section class="alert error">
                        <h2>เชื่อมต่อข้อมูลรายการเครื่องจักรไม่สำเร็จ</h2>
                        <p>ตรวจสอบตาราง schema ใหม่และข้อมูลนำเข้าในฐาน <code>db_pmmachine</code></p>
                        <p>System error details are hidden on this page.</p>
                    </section>
                <?php else: ?>
                    <section class="summary" id="calendar-updates">
                        <div class="metric">
                            <span>จำนวนเครื่องจักรทั้งหมด</span>
                            <strong><?= $totalMachines ?></strong>
                        </div>
                        <div class="metric">
                            <span>พื้นที่ทั้งหมด</span>
                            <strong>Area A / B / C</strong>
                        </div>
                        <div class="metric">
                            <span>ระดับความสำคัญ</span>
                            <strong>AA / A / B</strong>
                        </div>
                    </section>

                    <section class="filters">
                        <form method="get" class="filter-form">
                            <div class="filter-grid">
                                <label>
                                    <span>คำค้นหา</span>
                                    <input type="text" name="q" value="<?= h($filters['q']) ?>" placeholder="รหัส / ชื่อเครื่อง">
                                </label>

                                <label>
                                    <span>พื้นที่</span>
                                    <select name="area">
                                        <option value="">ทั้งหมด</option>
                                        <?php foreach ($allowedAreas as $area): ?>
                                            <option value="<?= h($area) ?>" <?= $filters['area'] === $area ? 'selected' : '' ?>><?= h($area) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>

                                <label>
                                    <span>ความสำคัญ</span>
                                    <select name="priority">
                                        <option value="">ทั้งหมด</option>
                                        <?php foreach ($allowedPriorities as $priority): ?>
                                            <option value="<?= h($priority) ?>" <?= $filters['priority'] === $priority ? 'selected' : '' ?>><?= h($priority) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>

                                <label>
                                    <span>รอบ PM</span>
                                    <select name="cycle">
                                        <option value="">ทั้งหมด</option>
                                        <?php foreach ($allowedCycles as $cycle): ?>
                                            <option value="<?= h($cycle) ?>" <?= $filters['cycle'] === $cycle ? 'selected' : '' ?>><?= h($cycle) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>

                            <div class="filter-actions">
                                <button type="submit">ค้นหา/กรอง</button>
                                <a href="calenda.php">ล้างค่า</a>
                            </div>
                        </form>
                    </section>

                    <section class="table-wrap" id="calendar-report">
                        <table>
                            <thead>
                                <tr>
                                    <th>ลำดับ</th>
                                    <th>รหัสเครื่อง</th>
                                    <th>ชื่อเครื่องจักร</th>
                                    <th>พื้นที่</th>
                                    <th>ความสำคัญ</th>
                                    <th>ซ่อมล่าสุด</th>
                                    <th>กำหนดถัดไป</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($rows) === 0): ?>
                                    <tr>
                                        <td colspan="7" class="empty">ยังไม่พบข้อมูลในตาราง machines กรุณานำเข้าข้อมูลจาก Excel ก่อน</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $idx => $row): ?>
                                        <?php $priorityClass = priorityClassName((string) ($row['priority_level'] ?? '')); ?>
                                        <tr>
                                            <td><?= $idx + 1 ?></td>
                                            <td><strong><?= h((string) $row['machine_code']) ?></strong></td>
                                            <td><?= h((string) $row['machine_name']) ?></td>
                                            <td><span class="chip chip-area"><?= h((string) $row['area']) ?></span></td>
                                            <td><span class="chip <?= h($priorityClass) ?>"><?= h((string) ($row['priority_level'] ?? '-')) ?></span></td>
                                            <td><?= h(thaiDateLabel((string) ($row['last_maintenance_date'] ?? '-'))) ?></td>
                                            <td><?= h(nextPlanLabel((string) ($row['next_plan_cycle'] ?? ''), (string) ($row['next_plan_year'] ?? ''), (string) ($row['next_plan_month'] ?? ''))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>
                <?php endif; ?>
            </section>
        </div>
    </main>
</body>
</html>
