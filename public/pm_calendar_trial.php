<?php
declare(strict_types=1);

session_start();
if (($_SESSION['authenticated'] ?? false) !== true) {
    header('Location: index.php');
    exit;
}
require_once __DIR__ . '/../src/UserStore.php';

$accountName = trim((string) ($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'ผู้ใช้'));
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
$availableYears = [];
$allowedAreas = [];
$allowedPriorities = [];
$allowedCycles = ['1Y', '6M', '3M', '1M'];

$monthNames = [
    1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
    5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
    9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
];

$currentYear = (int) date('Y');
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'area' => (string) ($_GET['area'] ?? ''),
    'priority' => (string) ($_GET['priority'] ?? ''),
    'cycle' => (string) ($_GET['cycle'] ?? ''),
    'month' => (int) ($_GET['month'] ?? 0),
    'year' => (int) ($_GET['year'] ?? $currentYear),
];

if (!in_array($filters['cycle'], $allowedCycles, true)) {
    $filters['cycle'] = '';
}
if ($filters['month'] < 0 || $filters['month'] > 12) {
    $filters['month'] = 0;
}
if ($filters['year'] < 2000 || $filters['year'] > 2100) {
    $filters['year'] = $currentYear;
}

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $tblStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t'
    );
    foreach (['machines', 'pm_programs', 'pm_schedules'] as $tableName) {
        $tblStmt->execute(['t' => $tableName]);
        if ((int) $tblStmt->fetchColumn() === 0) {
            throw new RuntimeException('Normalized PM tables are missing');
        }
    }

    $totalMachines = (int) $pdo->query('SELECT COUNT(*) FROM machines WHERE is_active = 1')->fetchColumn();
    $availableYears = $pdo->query(
        'SELECT DISTINCT plan_year FROM pm_schedules ORDER BY plan_year DESC'
    )->fetchAll(PDO::FETCH_COLUMN);
    $allowedAreas = $pdo->query(
        "SELECT DISTINCT area FROM machines WHERE is_active = 1 AND area <> '' ORDER BY area ASC"
    )->fetchAll(PDO::FETCH_COLUMN);
    $allowedPriorities = $pdo->query(
        "SELECT DISTINCT rank_code FROM machines WHERE is_active = 1 AND rank_code IS NOT NULL AND rank_code <> '' ORDER BY rank_code ASC"
    )->fetchAll(PDO::FETCH_COLUMN);
    $cancelRequestCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM pm_records_v2 WHERE action_status = 'CANCEL_REQUESTED'"
    )->fetchColumn();

    if (count($availableYears) > 0 && !in_array($filters['year'], array_map('intval', $availableYears), true)) {
        $filters['year'] = (int) $availableYears[0];
    }
    if (!in_array($filters['area'], $allowedAreas, true)) {
        $filters['area'] = '';
    }
    if (!in_array($filters['priority'], $allowedPriorities, true)) {
        $filters['priority'] = '';
    }

    $where = ['s.plan_year = :year', 'm.is_active = 1', 'pg.is_active = 1'];
    $params = ['year' => $filters['year']];

    if ($filters['month'] > 0) {
        $where[] = 's.plan_month = :month';
        $params['month'] = $filters['month'];
    }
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
        $where[] = 'pg.cycle_code = :cycle';
        $params['cycle'] = $filters['cycle'];
    }

    $sql = <<<SQL
        SELECT
            s.schedule_id,
            s.plan_year,
            s.plan_month,
            pg.cycle_code AS planned_cycle,
            s.schedule_status AS status,
            m.machine_code,
            m.machine_name,
            m.area,
            m.rank_code AS priority_level,
            (
                SELECT MAX(r.performed_date)
                FROM pm_records_v2 r
                JOIN pm_schedules rs ON rs.schedule_id = r.schedule_id
                JOIN pm_programs rpg ON rpg.program_id = rs.program_id
                WHERE rpg.machine_id = m.machine_id
                  AND r.action_status = 'DONE'
            ) AS last_maintenance_date,
            (
                SELECT ns.plan_year
                FROM pm_schedules ns
                JOIN pm_programs npg ON npg.program_id = ns.program_id
                WHERE npg.machine_id = m.machine_id
                  AND (
                        ns.plan_year > s.plan_year
                     OR (ns.plan_year = s.plan_year AND ns.plan_month > s.plan_month)
                     OR (
                            ns.plan_year = s.plan_year
                        AND ns.plan_month = s.plan_month
                        AND FIELD(npg.cycle_code, '1M', '3M', '6M', '1Y') > FIELD(pg.cycle_code, '1M', '3M', '6M', '1Y')
                     )
                  )
                ORDER BY ns.plan_year ASC, ns.plan_month ASC, FIELD(npg.cycle_code, '1M', '3M', '6M', '1Y') ASC
                LIMIT 1
            ) AS next_plan_year,
            (
                SELECT ns.plan_month
                FROM pm_schedules ns
                JOIN pm_programs npg ON npg.program_id = ns.program_id
                WHERE npg.machine_id = m.machine_id
                  AND (
                        ns.plan_year > s.plan_year
                     OR (ns.plan_year = s.plan_year AND ns.plan_month > s.plan_month)
                     OR (
                            ns.plan_year = s.plan_year
                        AND ns.plan_month = s.plan_month
                        AND FIELD(npg.cycle_code, '1M', '3M', '6M', '1Y') > FIELD(pg.cycle_code, '1M', '3M', '6M', '1Y')
                     )
                  )
                ORDER BY ns.plan_year ASC, ns.plan_month ASC, FIELD(npg.cycle_code, '1M', '3M', '6M', '1Y') ASC
                LIMIT 1
            ) AS next_plan_month,
            (
                SELECT npg.cycle_code
                FROM pm_schedules ns
                JOIN pm_programs npg ON npg.program_id = ns.program_id
                WHERE npg.machine_id = m.machine_id
                  AND (
                        ns.plan_year > s.plan_year
                     OR (ns.plan_year = s.plan_year AND ns.plan_month > s.plan_month)
                     OR (
                            ns.plan_year = s.plan_year
                        AND ns.plan_month = s.plan_month
                        AND FIELD(npg.cycle_code, '1M', '3M', '6M', '1Y') > FIELD(pg.cycle_code, '1M', '3M', '6M', '1Y')
                     )
                  )
                ORDER BY ns.plan_year ASC, ns.plan_month ASC, FIELD(npg.cycle_code, '1M', '3M', '6M', '1Y') ASC
                LIMIT 1
            ) AS next_plan_cycle
        FROM pm_schedules s
        JOIN pm_programs pg ON pg.program_id = s.program_id
        JOIN machines m ON m.machine_id = pg.machine_id
        WHERE
    SQL;

    $sql .= "\n  " . implode("\n  AND ", $where);
    $sql .= <<<'SQL'

        ORDER BY
            s.plan_month ASC,
            CASE m.rank_code
                WHEN 'AA+' THEN 1
                WHEN 'AA' THEN 2
                WHEN 'A' THEN 3
                WHEN 'B' THEN 4
                WHEN 'C' THEN 5
                ELSE 6
            END,
            m.machine_code ASC,
            FIELD(pg.cycle_code, '1M', '3M', '6M', '1Y')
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

function monthYearLabel(int $month, int $year): string
{
    return sprintf('%02d/%04d', $month, $year);
}

function nextPlanLabel(?string $cycle, ?string $year, ?string $month): string
{
    $cycle = trim((string) $cycle);
    $year = (int) $year;
    $month = (int) $month;

    if ($cycle === '' || $year <= 0 || $month <= 0) {
        return '-';
    }

    return monthYearLabel($month, $year) . ' (' . $cycle . ')';
}

$sidebarCurrentNav = 'pm_calendar';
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
    <title>PM Calendar ทดลอง</title>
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
                        <p class="eyebrow">PM CALENDAR TRIAL</p>
                        <h1>PM Calendar แบบทดลอง</h1>
                        <p class="sub">หน้านี้ยึดรอบ PM ของแถวนั้นและแผนถัดไปตาม schedule รายเดือนใน Excel/ฐานข้อมูล โดยยังไม่ทับหน้าใช้งานจริง</p>
                    </div>
                </header>

                <?php if ($error !== null): ?>
                    <section class="alert error">
                        <h2>ไม่สามารถเชื่อมต่อข้อมูล PM Calendar ได้</h2>
                        <p>ตรวจสอบ schema ใหม่และข้อมูลในฐาน <code>db_pmmachine</code></p>
                    </section>
                <?php else: ?>
                    <section class="summary">
                        <div class="metric">
                            <span>จำนวนเครื่องจักรทั้งหมด</span>
                            <strong><?= $totalMachines ?></strong>
                        </div>
                        <div class="metric">
                            <span>รายการทดลองตามเงื่อนไข</span>
                            <strong><?= count($rows) ?></strong>
                        </div>
                        <div class="metric">
                            <span>ปีที่เลือก</span>
                            <strong><?= $filters['year'] ?><?= $filters['month'] > 0 ? ' / ' . h($monthNames[$filters['month']] ?? (string) $filters['month']) : ' / ทุกเดือน' ?></strong>
                        </div>
                    </section>

                    <section class="filters">
                        <form method="get" class="filter-form">
                            <div class="filter-grid">
                                <label>
                                    <span>ค้นหา</span>
                                    <input type="text" name="q" value="<?= h($filters['q']) ?>" placeholder="รหัส / ชื่อเครื่อง">
                                </label>

                                <label>
                                    <span>พื้นที่</span>
                                    <select name="area">
                                        <option value="">ทั้งหมด</option>
                                        <?php foreach ($allowedAreas as $area): ?>
                                            <option value="<?= h((string) $area) ?>" <?= $filters['area'] === $area ? 'selected' : '' ?>><?= h((string) $area) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>

                                <label>
                                    <span>ความสำคัญ</span>
                                    <select name="priority">
                                        <option value="">ทั้งหมด</option>
                                        <?php foreach ($allowedPriorities as $priority): ?>
                                            <option value="<?= h((string) $priority) ?>" <?= $filters['priority'] === $priority ? 'selected' : '' ?>><?= h((string) $priority) ?></option>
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

                                <label>
                                    <span>เดือน</span>
                                    <select name="month">
                                        <option value="0"<?= $filters['month'] === 0 ? ' selected' : '' ?>>ทุกเดือน</option>
                                        <?php foreach ($monthNames as $m => $name): ?>
                                            <option value="<?= $m ?>"<?= $filters['month'] === $m ? ' selected' : '' ?>><?= h($name) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>

                                <label>
                                    <span>ปี (ค.ศ.)</span>
                                    <select name="year">
                                        <?php if (count($availableYears) === 0): ?>
                                            <option value="<?= $filters['year'] ?>"><?= $filters['year'] ?></option>
                                        <?php else: ?>
                                            <?php foreach ($availableYears as $year): ?>
                                                <?php $year = (int) $year; ?>
                                                <option value="<?= $year ?>"<?= $filters['year'] === $year ? ' selected' : '' ?>><?= $year ?></option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                </label>
                            </div>

                            <div class="filter-actions">
                                <button type="submit">ค้นหา/กรอง</button>
                                <a href="pm_calendar_trial.php">ล้างค่า</a>
                                <a href="pm_calendar.php">กลับหน้าใช้งานจริง</a>
                            </div>
                        </form>
                    </section>

                    <section class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>ลำดับ</th>
                                    <th>เดือน</th>
                                    <th>รหัสเครื่อง</th>
                                    <th>ชื่อเครื่องจักร</th>
                                    <th>พื้นที่</th>
                                    <th>ความสำคัญ</th>
                                    <th>รอบ PM เดือนนี้</th>
                                    <th>ซ่อมล่าสุด</th>
                                    <th class="next-cycle-col">แผนงานถัดไปของเครื่อง</th>
                                    <th>สถานะ</th>
                                    <th>จัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($rows) === 0): ?>
                                    <tr>
                                        <td colspan="11" class="empty">ยังไม่พบข้อมูลตามเงื่อนไข</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $idx => $row): ?>
                                        <?php $priorityClass = priorityClassName((string) ($row['priority_level'] ?? '')); ?>
                                        <tr>
                                            <td><?= $idx + 1 ?></td>
                                            <td><?= h($monthNames[(int) $row['plan_month']] ?? (string) $row['plan_month']) ?></td>
                                            <td><strong><?= h((string) $row['machine_code']) ?></strong></td>
                                            <td><?= h((string) $row['machine_name']) ?></td>
                                            <td><span class="chip chip-area"><?= h((string) $row['area']) ?></span></td>
                                            <td><span class="chip <?= h($priorityClass) ?>"><?= h((string) ($row['priority_level'] ?? '-')) ?></span></td>
                                            <td><?= h((string) $row['planned_cycle']) ?></td>
                                            <td><?= h(thaiDateLabel((string) ($row['last_maintenance_date'] ?? '-'))) ?></td>
                                            <td class="next-cycle-col"><?= h(nextPlanLabel((string) ($row['next_plan_cycle'] ?? ''), (string) ($row['next_plan_year'] ?? ''), (string) ($row['next_plan_month'] ?? ''))) ?></td>
                                            <td><?= h((string) $row['status']) ?></td>
                                            <td>
                                                <a class="chip chip-area" href="pm_task.php?schedule_id=<?= (int) $row['schedule_id'] ?><?= in_array($accountRole, ['Manager', 'Leader'], true) ? '&view=1' : '' ?>">
                                                    <?= in_array($accountRole, ['Manager', 'Leader'], true) ? 'ดูงาน' : 'บันทึกงาน' ?>
                                                </a>
                                            </td>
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
