
<?php

$currentPage = $currentPage ?? '';

if (!function_exists('payrollSidebarActive')) {
    function payrollSidebarActive($page, $currentPage)
    {
        return $page === $currentPage ? 'active' : '';
    }
}

?>

<div class="sidebar">

    <!-- BRAND -->
    <div class="sidebar-header">

        <div class="sidebar-logo">
            <img
                src="../assets/images/mpmpc-logo.png"
                alt="MPMPC Logo"
                onerror="this.style.display='none';"
            >
        </div>

        <div class="sidebar-brand-text">
            <h5 class="mb-0">MPMPC</h5>
            <small>Payroll Staff</small>
        </div>

    </div>

    <!-- NAVIGATION -->
    <div class="sidebar-menu">

        <div class="sidebar-section-label">
            WORKSPACE
        </div>

        <a
            href="dashboard.php"
            class="sidebar-link <?= payrollSidebarActive('dashboard_payroll', $currentPage) ?>"
        >
            <i class="bi bi-grid"></i>
            <span>Dashboard</span>
        </a>

        <div class="sidebar-section-label">
            PAYROLL OPERATIONS
        </div>

        <a
            href="employees.php"
            class="sidebar-link <?= payrollSidebarActive('employees_payroll', $currentPage) ?>"
        >
            <i class="bi bi-people"></i>
            <span>Employees</span>
        </a>

        <a
            href="attendance.php"
            class="sidebar-link <?= payrollSidebarActive('attendance_payroll', $currentPage) ?>"
        >
            <i class="bi bi-calendar-check"></i>
            <span>Attendance Records</span>
        </a>

        <a
            href="payroll_periods.php"
            class="sidebar-link <?= payrollSidebarActive('payroll_periods_payroll', $currentPage) ?>"
        >
            <i class="bi bi-calendar-range"></i>
            <span>Payroll Periods</span>
        </a>

        <a
            href="payroll_processing.php"
            class="sidebar-link <?= payrollSidebarActive('payroll_processing_payroll', $currentPage) ?>"
        >
            <i class="bi bi-calculator"></i>
            <span>Payroll Processing</span>
        </a>

        <a
            href="payroll_submission.php"
            class="sidebar-link <?= payrollSidebarActive('payroll_submission_payroll', $currentPage) ?>"
        >
            <i class="bi bi-check"></i>
            <span>Payroll Submission</span>
        </a>

        <a
            href="payroll_records.php"
            class="sidebar-link <?= payrollSidebarActive('payroll_records_payroll', $currentPage) ?>"
        >
            <i class="bi bi-file-earmark-text"></i>
            <span>Payroll Records</span>
        </a>

        <a
            href="payroll_reports.php"
            class="sidebar-link <?= payrollSidebarActive('payroll_reports_payroll', $currentPage) ?>"
        >
            <i class="bi bi-bar-chart"></i>
            <span>Payroll Reports</span>
        </a>

        <div class="sidebar-section-label">
            ACCOUNT
        </div>

        <a
            href="profile.php"
            class="sidebar-link <?= payrollSidebarActive('profile_payroll', $currentPage) ?>"
        >
            <i class="bi bi-person-circle"></i>
            <span>My Profile</span>
        </a>

    </div>

</div>
