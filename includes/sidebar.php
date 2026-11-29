
<?php
$basePath = $basePath ?? '';
$currentPage = $currentPage ?? '';
$role = $_SESSION['role'] ?? '';

function sidebarActive($page, $currentPage) {
    return $page === $currentPage ? 'active' : '';
}
?>

<div class="sidebar" id="sidebar">

    <!-- BRANDING -->
    <div class="sidebar-brand">
        <img
            src="<?= htmlspecialchars($basePath) ?>assets/images/mpmpc-logo.png"
            alt="MPMPC Logo"
        >

        <div class="sidebar-brand-text">
            MPMPC
            <small>Management System</small>
        </div>
    </div>

    <!-- MAIN MENU -->
    <div class="sidebar-label">Main Menu</div>

    <nav class="nav flex-column">

        <a href="<?= htmlspecialchars($basePath) ?>dashboard.php"
           class="nav-link <?= sidebarActive('dashboard', $currentPage) ?>">
            <i class="bi bi-grid"></i>
            Dashboard
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>employees.php"
           class="nav-link <?= sidebarActive('employees', $currentPage) ?>">
            <i class="bi bi-people"></i>
            Employees
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>attendance.php"
           class="nav-link <?= sidebarActive('attendance', $currentPage) ?>">
            <i class="bi bi-calendar-check"></i>
            Attendance
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>leave-management.php"
           class="nav-link <?= sidebarActive('leave-management', $currentPage) ?>">
            <i class="bi bi-calendar-x"></i>
            Leave Management
        </a>

        <li class="nav-item">
            <a href="<?= htmlspecialchars($basePath) ?>payroll_periods.php" 
                class="nav-link <?= sidebarActive('payroll_periods', $currentPage) ?>">
                <i class="bi bi-calendar-range"></i>
                <span>Payroll Periods</span>
            </a>
        </li>

        <a href="<?= htmlspecialchars($basePath) ?>payroll_generate.php"
             class="nav-link <?= sidebarActive('payroll_generate', $currentPage) ?>">
            <i class="bi bi-calculator"></i>
            Payroll Generation
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>admin/payroll_review.php"
             class="nav-link <?= sidebarActive('payroll_review', $currentPage) ?>">
            <i class="bi bi-book"></i>
            Payroll Review
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>admin/payroll_approval.php"
             class="nav-link <?= sidebarActive('payroll_approval', $currentPage) ?>">
            <i class="bi bi-check2-circle"></i>
            Payroll Approval
        </a>
        
        <a href="<?= htmlspecialchars($basePath) ?>admin/payroll_release.php"
             class="nav-link <?= sidebarActive('payroll_release', $currentPage) ?>">
            <i class="bi bi-cash-stack"></i>
            Payroll Release
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>admin/payslip.php"
             class="nav-link <?= sidebarActive('payslip', $currentPage) ?>">
            <i class="bi bi-receipt"></i>
            Payslips
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>admin/reports.php"
           class="nav-link <?= sidebarActive('reports', $currentPage) ?>">
            <i class="bi bi-file-earmark-bar-graph"></i>
            Reports
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>analytics/index.php"
           class="nav-link <?= sidebarActive('analytics', $currentPage) ?>">
            <i class="bi bi-graph-up-arrow"></i>
            AI Analytics
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>attendance_predictions.php"
           class="nav-link <?= sidebarActive('attendance_predictions', $currentPage) ?>">
            <i class="bi bi-robot"></i>
            Attendance Predictions
        </a>

        <a href="<?= htmlspecialchars($basePath) ?>announcements.php"
           class="nav-link <?= sidebarActive('announcements', $currentPage) ?>">
            <i class="bi bi-bell"></i>
            Announcements
        </a>

    </nav>

    <!-- ADMINISTRATION -->
    <?php if ($role === 'Administrator'): ?>

        <div class="sidebar-label">Administration</div>

        <nav class="nav flex-column">

            <a href="<?= htmlspecialchars($basePath) ?>admin/users.php"
               class="nav-link <?= sidebarActive('users', $currentPage) ?>">
                <i class="bi bi-person-gear"></i>
                User Management
            </a>

            <a href="<?= htmlspecialchars($basePath) ?>admin/settings.php"
               class="nav-link <?= sidebarActive('settings', $currentPage) ?>">
                <i class="bi bi-gear"></i>
                System Settings
            </a>

            <a href="<?= htmlspecialchars($basePath) ?>admin/statutory_settings.php"
            class="nav-link <?= sidebarActive('statutory_settings', $currentPage) ?>">
                <i class="bi bi-calculator"></i>
                Statutory Settings
            </a>

            <a href="<?= htmlspecialchars($basePath) ?>admin/sss_contributions.php"
            class="nav-link <?= sidebarActive('sss_contributions', $currentPage) ?>">
                <i class="bi bi-table"></i>
                SSS Contributions
            </a>

        </nav>

    <?php endif; ?>

</div>
