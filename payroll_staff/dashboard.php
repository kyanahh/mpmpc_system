
<?php
require_once '../config/database.php';

/* =====================================================
   PAGE CONFIGURATION
===================================================== */

$pageTitle = 'Payroll Staff Dashboard';
$currentPage = 'dashboard_payroll';

/* =====================================================
   DASHBOARD DATA INITIALIZATION
===================================================== */

$totalEmployees = 0;
$attendanceRecordsToday = 0;
$pendingPayrollPeriods = 0;
$processingPayrollPeriods = 0;

/* =====================================================
   TOTAL ACTIVE EMPLOYEES
===================================================== */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM employees
    WHERE status = 'Active'
");

if ($result) {
    $totalEmployees = (int) $result->fetch_assoc()['total'];
}

/* =====================================================
   ATTENDANCE RECORDS TODAY
===================================================== */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM attendance
    WHERE attendance_date = CURDATE()
");

if ($result) {
    $attendanceRecordsToday = (int) $result->fetch_assoc()['total'];
}

/* =====================================================
   PENDING PAYROLL PERIODS
===================================================== */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM payroll_periods
    WHERE payroll_status = 'Draft'
");

if ($result) {
    $pendingPayrollPeriods = (int) $result->fetch_assoc()['total'];
}

/* =====================================================
   PAYROLL PERIODS CURRENTLY PROCESSING
===================================================== */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM payroll_periods
    WHERE payroll_status = 'Processing'
");

if ($result) {
    $processingPayrollPeriods = (int) $result->fetch_assoc()['total'];
}

/* =====================================================
   REUSABLE PAYROLL STAFF LAYOUT HEADER
===================================================== */

require_once 'includes/layout_header.php';
?>

<!-- =====================================================
     DASHBOARD WELCOME SECTION
===================================================== -->

<div class="dashboard-welcome mb-4">

    <div>
        <h4 class="mb-1">
            Welcome,
            <?= htmlspecialchars(
                $_SESSION['full_name'] ?? 'Payroll Staff',
                ENT_QUOTES,
                'UTF-8'
            ) ?>!
        </h4>

        <p class="mb-0">
            Payroll operations and workforce information overview.
        </p>
    </div>

</div>

<!-- =====================================================
     DASHBOARD STATISTICS
===================================================== -->

<div class="row g-3 mb-4">

    <!-- ACTIVE EMPLOYEES -->

    <div class="col-sm-6 col-xl-3">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="payroll-stat-label">
                            Active Employees
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format($totalEmployees) ?>
                        </div>
                    </div>

                    <div class="payroll-stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-people"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- ATTENDANCE RECORDS TODAY -->

    <div class="col-sm-6 col-xl-3">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="payroll-stat-label">
                            Attendance Today
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format($attendanceRecordsToday) ?>
                        </div>
                    </div>

                    <div class="payroll-stat-icon bg-info-subtle text-info">
                        <i class="bi bi-calendar-check"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- PENDING PAYROLL PERIODS -->

    <div class="col-sm-6 col-xl-3">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="payroll-stat-label">
                            Pending Payroll Periods
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format($pendingPayrollPeriods) ?>
                        </div>
                    </div>

                    <div class="payroll-stat-icon bg-warning-subtle text-warning">
                        <i class="bi bi-calendar-range"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- PAYROLL CURRENTLY PROCESSING -->

    <div class="col-sm-6 col-xl-3">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="payroll-stat-label">
                            Payroll Processing
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format($processingPayrollPeriods) ?>
                        </div>
                    </div>

                    <div class="payroll-stat-icon bg-success-subtle text-success">
                        <i class="bi bi-calculator"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- =====================================================
     PAYROLL WORKSPACE
===================================================== -->

<div class="card payroll-workspace-card mb-4">

    <div class="card-header">

        <h5 class="fw-bold mb-0">
            <i class="bi bi-wallet2 text-primary me-2"></i>
            Payroll Workspace
        </h5>

    </div>

    <div class="card-body">

        <p class="text-muted mb-4">
            Manage payroll-related employee information,
            review attendance records, prepare payroll periods,
            process payroll, and generate payroll reports.
        </p>

        <div class="row g-3">

            <!-- ATTENDANCE -->

            <div class="col-md-6 col-xl-4">

                <a href="attendance.php" class="text-decoration-none">

                    <div class="payroll-workspace-tile h-100">

                        <div class="tile-icon text-primary">
                            <i class="bi bi-calendar-check"></i>
                        </div>

                        <h6>Attendance Records</h6>

                        <p>
                            Review employee attendance information used for payroll.
                        </p>

                    </div>

                </a>

            </div>

            <!-- PAYROLL PERIODS -->

            <div class="col-md-6 col-xl-4">

                <a href="payroll_periods.php" class="text-decoration-none">

                    <div class="payroll-workspace-tile h-100">

                        <div class="tile-icon text-success">
                            <i class="bi bi-calendar-range"></i>
                        </div>

                        <h6>Payroll Periods</h6>

                        <p>
                            Organize payroll schedules and processing periods.
                        </p>

                    </div>

                </a>

            </div>

            <!-- PAYROLL PROCESSING -->

            <div class="col-md-6 col-xl-4">

                <a href="payroll_processing.php" class="text-decoration-none">

                    <div class="payroll-workspace-tile h-100">

                        <div class="tile-icon text-warning">
                            <i class="bi bi-calculator"></i>
                        </div>

                        <h6>Payroll Processing</h6>

                        <p>
                            Prepare and process employee payroll computations.
                        </p>

                    </div>

                </a>

            </div>

            <!-- PAYROLL RECORDS -->

            <div class="col-md-6 col-xl-4">

                <a href="payroll_records.php" class="text-decoration-none">

                    <div class="payroll-workspace-tile h-100">

                        <div class="tile-icon text-info">
                            <i class="bi bi-file-earmark-text"></i>
                        </div>

                        <h6>Payroll Records</h6>

                        <p>
                            Review payroll records and processed transactions.
                        </p>

                    </div>

                </a>

            </div>

            <!-- PAYROLL REPORTS -->

            <div class="col-md-6 col-xl-4">

                <a href="payroll_reports.php" class="text-decoration-none">

                    <div class="payroll-workspace-tile h-100">

                        <div class="tile-icon text-danger">
                            <i class="bi bi-bar-chart"></i>
                        </div>

                        <h6>Payroll Reports</h6>

                        <p>
                            Generate payroll summaries and payroll reports.
                        </p>

                    </div>

                </a>

            </div>

            <!-- EMPLOYEE INFORMATION -->

            <div class="col-md-6 col-xl-4">

                <a href="employees.php" class="text-decoration-none">

                    <div class="payroll-workspace-tile h-100">

                        <div class="tile-icon text-secondary">
                            <i class="bi bi-people"></i>
                        </div>

                        <h6>Employee Information</h6>

                        <p>
                            Access employee information required for payroll operations.
                        </p>

                    </div>

                </a>

            </div>

        </div>

    </div>

</div>

<!-- =====================================================
     ROLE INFORMATION
===================================================== -->

<div class="payroll-role-info">

    <h5 class="fw-bold mb-3">
        <i class="bi bi-info-circle text-primary me-2"></i>
        Payroll Staff Role
    </h5>

    <p class="text-muted mb-0">
        This workspace is designed for authorized Payroll Staff members.
        Access to system administration, AI attendance predictions,
        and administrative configuration functions is restricted
        to authorized roles.
    </p>

</div>

<!-- =====================================================
     REUSABLE PAYROLL STAFF LAYOUT FOOTER
===================================================== -->

<?php require_once 'includes/layout_footer.php'; ?>
