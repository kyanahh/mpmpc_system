
<?php
// employee/includes/sidebar.php

$employeeNavigation = [
    ['key' => 'dashboard',     'label' => 'Dashboard',     'icon' => 'bi-speedometer2',       'url' => 'dashboard.php'],
    ['key' => 'attendance',    'label' => 'My Attendance', 'icon' => 'bi-calendar-check',      'url' => 'attendance.php'],
    ['key' => 'leave',         'label' => 'My Leave',      'icon' => 'bi-calendar2-plus',     'url' => 'leave.php'],
    ['key' => 'payroll',       'label' => 'My Payroll',    'icon' => 'bi-wallet2',            'url' => 'payroll.php'],
    ['key' => 'payslips',      'label' => 'Payslips',      'icon' => 'bi-file-earmark-text',  'url' => 'payslips.php'],
    ['key' => 'announcements',  'label' => 'Announcements', 'icon' => 'bi-megaphone',         'url' => 'announcements.php'],
];

$employeeSettingsNavigation = [
    ['key' => 'profile', 'label' => 'My Profile', 'icon' => 'bi-person-circle', 'url' => 'profile.php'],
];
?>

<aside class="employee-sidebar" id="employeeSidebar">

    <!-- BRAND -->
    <div class="employee-sidebar-brand">

        <div class="employee-brand-icon">
            <i class="bi bi-building"></i>
        </div>

        <div class="employee-brand-text">
            <strong>MPMPC</strong>
            <span>Employee Portal</span>
        </div>

    </div>

    <!-- MAIN MENU -->
    <div class="employee-sidebar-section-label">
        MAIN MENU
    </div>

    <nav class="employee-sidebar-nav">

        <?php foreach ($employeeNavigation as $item): ?>

            <a href="<?= htmlspecialchars($item['url']) ?>"
               class="employee-nav-link <?= ($currentPage ?? '') === $item['key'] ? 'active' : '' ?>">

                <i class="bi <?= htmlspecialchars($item['icon']) ?>"></i>

                <span><?= htmlspecialchars($item['label']) ?></span>

            </a>

        <?php endforeach; ?>

    </nav>

    <!-- ACCOUNT -->
    <div class="employee-sidebar-section-label">
        ACCOUNT
    </div>

    <nav class="employee-sidebar-nav">

        <?php foreach ($employeeSettingsNavigation as $item): ?>

            <a href="<?= htmlspecialchars($item['url']) ?>"
               class="employee-nav-link <?= ($currentPage ?? '') === $item['key'] ? 'active' : '' ?>">

                <i class="bi <?= htmlspecialchars($item['icon']) ?>"></i>

                <span><?= htmlspecialchars($item['label']) ?></span>

            </a>

        <?php endforeach; ?>

        <!-- LOGOUT -->
        <a href="logout.php"
           class="employee-nav-link employee-logout-link">

            <i class="bi bi-box-arrow-right"></i>

            <span>Logout</span>

        </a>

    </nav>

    <!-- SIDEBAR FOOTER -->
    <div class="employee-sidebar-bottom">

        <div class="employee-sidebar-bottom-icon">
            <i class="bi bi-shield-check"></i>
        </div>

        <div>
            <strong>Employee Account</strong>
            <span>Secure portal access</span>
        </div>

    </div>

</aside>
