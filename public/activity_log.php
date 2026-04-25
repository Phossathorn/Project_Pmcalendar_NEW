<?php

declare(strict_types=1);

session_start();
if (($_SESSION['authenticated'] ?? false) !== true) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../src/UserStore.php';
require_once __DIR__ . '/../src/AuditLogger.php';

$accountName = trim((string) ($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'ผู้ใช้'));
$accountPhoto = trim((string) ($_SESSION['avatar_url'] ?? ''));
$accountRole = trim((string) ($_SESSION['role'] ?? ''));
if ($accountRole === '') {
    $user = UserStore::findUser((string) ($_SESSION['username'] ?? ''));
    $accountRole = $user['role'] ?? 'Technician';
    $_SESSION['role'] = $accountRole;
}
if ($accountRole !== 'admin') {
    header('Location: dashboard.php');
    exit;
}
$accountInitial = 'U';
if (preg_match('/[\p{L}\p{N}]/u', $accountName, $m) === 1) {
    $accountInitial = strtoupper((string) $m[0]);
}

header('Content-Type: text/html; charset=UTF-8');

$dsn = 'mysql:host=127.0.0.1;port=3306;dbname=db_pmmachine;charset=utf8mb4';
$dbUser = 'root';
$dbPass = '';

$error = null;
$rows = [];
$cancelRequestCount = 0;
$eventType = (string) ($_GET['event_type'] ?? '');
$q = trim((string) ($_GET['q'] ?? ''));
$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate = trim((string) ($_GET['to_date'] ?? ''));

if (!in_array($eventType, ['', 'AUTH', 'PM_RECORD'], true)) {
    $eventType = '';
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function thaiDateTimeLabel(?string $value): string
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return '-';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $raw);
    if (!$dt instanceof DateTimeImmutable) {
        return $raw;
    }
    return $dt->format('d/m/Y H:i:s');
}

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    AuditLogger::ensureTable($pdo);

    $cancelRequestCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM pm_records_v2 WHERE action_status = 'CANCEL_REQUESTED'"
    )->fetchColumn();

    $sql = 'SELECT
                log_id,
                event_type,
                status,
                action_title,
                username,
                display_name,
                machine_code,
                machine_name,
                detail_summary,
                created_at
            FROM activity_logs
            WHERE 1=1';
    $params = [];

    if ($eventType !== '') {
        $sql .= ' AND event_type = :event_type';
        $params['event_type'] = $eventType;
    }
    if ($q !== '') {
        $sql .= ' AND (
            username LIKE :q
            OR display_name LIKE :q
            OR machine_code LIKE :q
            OR machine_name LIKE :q
            OR action_title LIKE :q
            OR detail_summary LIKE :q
        )';
        $params['q'] = '%' . $q . '%';
    }
    if ($fromDate !== '' && DateTimeImmutable::createFromFormat('Y-m-d', $fromDate)) {
        $sql .= ' AND DATE(created_at) >= :from_date';
        $params['from_date'] = $fromDate;
    }
    if ($toDate !== '' && DateTimeImmutable::createFromFormat('Y-m-d', $toDate)) {
        $sql .= ' AND DATE(created_at) <= :to_date';
        $params['to_date'] = $toDate;
    }

    $sql .= ' ORDER BY log_id DESC LIMIT 500';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$sidebarCurrentNav = 'activity_log';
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
    <title>Action LOG</title>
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
                        <p class="eyebrow">PM TEAM</p>
                        <h1>Action LOG</h1>
                        <p class="sub">ติดตามการเข้า/ออกระบบ และรายการบันทึกหรือแก้ไขงานเครื่องจักร</p>
                    </div>
                </header>

                <?php if ($error !== null): ?>
                    <section class="alert error">
                        <h2>ไม่สามารถโหลดข้อมูลได้</h2>
                        <p><?= h($error) ?></p>
                    </section>
                <?php else: ?>
                    <section class="filters">
                        <form method="get" class="filter-form">
                            <div class="filter-grid">
                                <label>
                                    <span>ประเภท</span>
                                    <select name="event_type">
                                        <option value=""<?= $eventType === '' ? ' selected' : '' ?>>ทั้งหมด</option>
                                        <option value="AUTH"<?= $eventType === 'AUTH' ? ' selected' : '' ?>>เข้า/ออกระบบ</option>
                                        <option value="PM_RECORD"<?= $eventType === 'PM_RECORD' ? ' selected' : '' ?>>บันทึก/แก้ไขงาน</option>
                                    </select>
                                </label>
                                <label>
                                    <span>วันที่เริ่ม</span>
                                    <input type="date" name="from_date" value="<?= h($fromDate) ?>">
                                </label>
                                <label>
                                    <span>วันที่สิ้นสุด</span>
                                    <input type="date" name="to_date" value="<?= h($toDate) ?>">
                                </label>
                                <label>
                                    <span>ค้นหา</span>
                                    <input type="text" name="q" value="<?= h($q) ?>" placeholder="ชื่อผู้ใช้ / เครื่องจักร / หัวข้อกิจกรรม">
                                </label>
                            </div>
                            <div class="filter-actions">
                                <button type="submit">แสดงผล</button>
                                <a href="activity_log.php">ล้างค่า</a>
                            </div>
                        </form>
                    </section>

                    <section class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>วันเวลา</th>
                                    <th>ผู้ใช้</th>
                                    <th>สถานะ</th>
                                    <th>เครื่องจักร</th>
                                    <th>หัวข้อกิจกรรม</th>
                                    <th>รายละเอียด</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($rows) === 0): ?>
                                    <tr><td colspan="7" class="empty">ยังไม่พบข้อมูลกิจกรรม</td></tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $idx => $row): ?>
                                        <?php
                                        $displayUser = trim((string) ($row['display_name'] ?? ''));
                                        if ($displayUser === '') {
                                            $displayUser = (string) ($row['username'] ?? '-');
                                        } else {
                                            $displayUser .= ' (' . (string) ($row['username'] ?? '-') . ')';
                                        }
                                        $machineLabel = trim((string) ($row['machine_code'] ?? ''));
                                        $machineName = trim((string) ($row['machine_name'] ?? ''));
                                        if ($machineLabel === '' && $machineName === '') {
                                            $machineLabel = '-';
                                        } elseif ($machineName !== '') {
                                            $machineLabel .= ' - ' . $machineName;
                                        }
                                        ?>
                                        <tr>
                                            <td><?= $idx + 1 ?></td>
                                            <td><?= h(thaiDateTimeLabel((string) ($row['created_at'] ?? ''))) ?></td>
                                            <td><?= h($displayUser) ?></td>
                                            <td><?= h((string) ($row['status'] ?? '-')) ?></td>
                                            <td><?= h($machineLabel) ?></td>
                                            <td><?= h((string) ($row['action_title'] ?? '-')) ?></td>
                                            <td><?= h((string) ($row['detail_summary'] ?? '-')) ?></td>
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
