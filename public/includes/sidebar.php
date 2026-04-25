<?php

declare(strict_types=1);

$sidebarCurrentNav = (string) ($sidebarCurrentNav ?? '');
$sidebarAccountName = (string) ($sidebarAccountName ?? ($accountName ?? $displayName ?? $username ?? 'User'));
$sidebarAccountPhoto = trim((string) ($sidebarAccountPhoto ?? ($accountPhoto ?? $avatarUrl ?? '')));
$sidebarAccountRole = (string) ($sidebarAccountRole ?? ($accountRole ?? ''));
$sidebarAccountInitial = (string) ($sidebarAccountInitial ?? ($accountInitial ?? $initial ?? 'U'));
$sidebarCancelRequestCount = isset($sidebarCancelRequestCount) ? (int) $sidebarCancelRequestCount : null;

$navClass = static function (string $navKey) use ($sidebarCurrentNav): string {
    return $sidebarCurrentNav === $navKey ? ' active' : '';
};
?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <span class="brand-badge">PM</span>
        <strong>PM Operations</strong>
    </div>
    <div class="sidebar-divider"></div>

    <nav class="sidebar-nav">
        <?php if ($sidebarAccountRole !== 'Technician'): ?>
            <a class="sub-link<?= $navClass('dashboard') ?>" href="dashboard.php">แดชบอร์ด</a>
        <?php endif; ?>
        <a class="sub-link<?= $navClass('calenda') ?>" href="calenda.php">รายการเครื่องจักร TEAM PM</a>
        <a class="sub-link<?= $navClass('pm_calendar') ?>" href="pm_calendar.php">PM Calendar</a>
        <a class="sub-link<?= $navClass('pm_record') ?>" href="pm_record.php">PM RECORD</a>
        <?php if ($sidebarAccountRole === 'admin'): ?>
            <a class="sub-link<?= $navClass('activity_log') ?>" href="activity_log.php">Action LOG</a>
            <a class="sub-link<?= $navClass('cancel_requests') ?>" href="cancel_requests.php">แจ้งเตือนยกเลิก<?= $sidebarCancelRequestCount !== null && $sidebarCancelRequestCount > 0 ? ' (' . $sidebarCancelRequestCount . ')' : '' ?></a>
            <a class="sub-link<?= $navClass('user_management') ?>" href="user_management.php">จัดการผู้ใช้</a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-divider"></div>
    <div class="account-card">
        <div class="account-avatar<?= $sidebarAccountPhoto !== '' ? ' has-image' : '' ?>">
            <?php if ($sidebarAccountPhoto !== ''): ?>
                <img src="<?= h($sidebarAccountPhoto) ?>" alt="รูปโปรไฟล์">
            <?php else: ?>
                <?= h($sidebarAccountInitial) ?>
            <?php endif; ?>
        </div>
        <div class="account-meta">
            <strong><?= h($sidebarAccountName) ?></strong>
            <span><?= h($sidebarAccountRole !== '' ? $sidebarAccountRole : 'บัญชีผู้ใช้งาน') ?></span>
        </div>
        <details class="account-menu">
            <summary aria-label="เมนูบัญชี">...</summary>
            <div class="account-dropdown">
                <a href="account.php">จัดการบัญชี</a>
                <a class="danger" href="index.php?logout=1">ออกจากระบบ</a>
            </div>
        </details>
    </div>
</aside>

