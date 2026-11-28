
<?php

require_once 'includes/auth.php';

$currentPage = 'dashboard';

requireLogin();

$pageTitle = 'Dashboard';
$basePath = '';

/* =========================================================
   INITIALIZE DASHBOARD DATA
========================================================= */

$totalEmployees = 0;
$activeEmployees = 0;
$todayAttendance = 0;
$pendingPayroll = 0;

$todayPresent = 0;
$todayLate = 0;
$todayAbsent = 0;
$todayIncomplete = 0;

$recentAttendance = [];

/* =========================================================
   TOTAL EMPLOYEES
========================================================= */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM employees
");

if ($result) {
    $totalEmployees = (int)$result->fetch_assoc()['total'];
}

/* =========================================================
   ACTIVE EMPLOYEES
========================================================= */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM employees
    WHERE status = 'Active'
");

if ($result) {
    $activeEmployees = (int)$result->fetch_assoc()['total'];
}

/* =========================================================
   TODAY'S ATTENDANCE RECORDS
========================================================= */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM attendance
    WHERE attendance_date = CURDATE()
");

if ($result) {
    $todayAttendance = (int)$result->fetch_assoc()['total'];
}

/* =========================================================
   PENDING PAYROLL PERIODS
========================================================= */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM payroll_periods
    WHERE payroll_status IN ('Draft', 'Processing')
");

if ($result) {
    $pendingPayroll = (int)$result->fetch_assoc()['total'];
}

/* =========================================================
   TODAY'S ATTENDANCE STATUS
========================================================= */

$result = $conn->query("
    SELECT

        SUM(CASE
            WHEN attendance_status = 'Present'
            THEN 1 ELSE 0
        END) AS present_count,

        SUM(CASE
            WHEN attendance_status = 'Late'
            THEN 1 ELSE 0
        END) AS late_count,

        SUM(CASE
            WHEN attendance_status = 'Absent'
            THEN 1 ELSE 0
        END) AS absent_count,

        SUM(CASE
            WHEN attendance_status = 'Incomplete'
            THEN 1 ELSE 0
        END) AS incomplete_count

    FROM attendance

    WHERE attendance_date = CURDATE()
");

if ($result) {

    $attendanceSummary = $result->fetch_assoc();

    $todayPresent = (int)($attendanceSummary['present_count'] ?? 0);
    $todayLate = (int)($attendanceSummary['late_count'] ?? 0);
    $todayAbsent = (int)($attendanceSummary['absent_count'] ?? 0);
    $todayIncomplete = (int)($attendanceSummary['incomplete_count'] ?? 0);
}

/* =========================================================
   RECENT ATTENDANCE ACTIVITY
========================================================= */

$recentQuery = "
    SELECT

        a.attendance_date,
        a.time_in,
        a.time_out,
        a.attendance_status,

        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix,

        COALESCE(d.department_name, 'Unassigned') AS department_name

    FROM attendance a

    INNER JOIN employees e
        ON e.employee_id = a.employee_id

    LEFT JOIN departments d
        ON d.department_id = e.department_id

    ORDER BY a.attendance_date DESC, a.time_in DESC

    LIMIT 10
";

$result = $conn->query($recentQuery);

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $recentAttendance[] = $row;
    }
}

/* =========================================================
   HELPER FUNCTIONS
========================================================= */

function dashboardEmployeeName($row) {

    $name = $row['first_name'] . ' ';

    if (!empty($row['middle_name'])) {
        $name .= $row['middle_name'] . ' ';
    }

    $name .= $row['last_name'];

    if (!empty($row['suffix'])) {
        $name .= ' ' . $row['suffix'];
    }

    return trim($name);
}

function dashboardStatusBadge($status) {

    switch ($status) {

        case 'Present':
            return 'success';

        case 'Late':
            return 'warning';

        case 'Absent':
            return 'danger';

        case 'Incomplete':
            return 'info';

        case 'On Rest Day':
            return 'secondary';

        case 'Holiday':
            return 'primary';

        default:
            return 'secondary';
    }
}

function dashboardTimeFormat($time) {

    if (empty($time)) {
        return '--';
    }

    return date('h:i A', strtotime($time));
}

?>

<?php require_once 'includes/header.php'; ?>

<?php require_once 'includes/sidebar.php'; ?>

<div class="main-content">

    <?php require_once 'includes/navbar.php'; ?>

    <div class="content-area">

        <!-- =================================================
             WELCOME HEADER
        ================================================== -->

        <div class="mb-4">

            <h4 class="fw-bold mb-1">

                Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?>!

            </h4>

            <p class="text-muted mb-0">

                Here's an overview of MPMPC's attendance
                and payroll management system.

            </p>

        </div>

        <!-- =================================================
             MAIN STATISTICS
        ================================================== -->

        <div class="row g-3 mb-4">

            <!-- TOTAL EMPLOYEES -->

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div>

                                <p class="text-muted mb-1">
                                    Total Employees
                                </p>

                                <h3 class="fw-bold mb-0">
                                    <?= number_format($totalEmployees) ?>
                                </h3>

                            </div>

                            <div class="text-primary fs-3">
                                <i class="bi bi-people"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- ACTIVE EMPLOYEES -->

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div>

                                <p class="text-muted mb-1">
                                    Active Employees
                                </p>

                                <h3 class="fw-bold mb-0">
                                    <?= number_format($activeEmployees) ?>
                                </h3>

                            </div>

                            <div class="text-success fs-3">
                                <i class="bi bi-person-check"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- ATTENDANCE TODAY -->

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div>

                                <p class="text-muted mb-1">
                                    Attendance Records Today
                                </p>

                                <h3 class="fw-bold mb-0">
                                    <?= number_format($todayAttendance) ?>
                                </h3>

                            </div>

                            <div class="text-info fs-3">
                                <i class="bi bi-clock-history"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- PAYROLL -->

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div>

                                <p class="text-muted mb-1">
                                    Pending Payroll Periods
                                </p>

                                <h3 class="fw-bold mb-0">
                                    <?= number_format($pendingPayroll) ?>
                                </h3>

                            </div>

                            <div class="text-warning fs-3">
                                <i class="bi bi-cash-stack"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- =================================================
             TODAY'S ATTENDANCE BREAKDOWN
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <h5 class="fw-bold mb-0">

                    <i class="bi bi-calendar-check text-primary me-2"></i>
                    Today's Attendance Overview

                </h5>

            </div>

            <div class="card-body">

                <div class="row g-3">

                    <!-- PRESENT -->

                    <div class="col-6 col-lg-3">

                        <div class="border rounded p-3 h-100">

                            <p class="text-muted mb-2">
                                Present
                            </p>

                            <h3 class="fw-bold text-success mb-0">

                                <?= number_format($todayPresent) ?>

                            </h3>

                        </div>

                    </div>

                    <!-- LATE -->

                    <div class="col-6 col-lg-3">

                        <div class="border rounded p-3 h-100">

                            <p class="text-muted mb-2">
                                Late
                            </p>

                            <h3 class="fw-bold text-warning mb-0">

                                <?= number_format($todayLate) ?>

                            </h3>

                        </div>

                    </div>

                    <!-- ABSENT -->

                    <div class="col-6 col-lg-3">

                        <div class="border rounded p-3 h-100">

                            <p class="text-muted mb-2">
                                Absent
                            </p>

                            <h3 class="fw-bold text-danger mb-0">

                                <?= number_format($todayAbsent) ?>

                            </h3>

                        </div>

                    </div>

                    <!-- INCOMPLETE -->

                    <div class="col-6 col-lg-3">

                        <div class="border rounded p-3 h-100">

                            <p class="text-muted mb-2">
                                Incomplete
                            </p>

                            <h3 class="fw-bold text-info mb-0">

                                <?= number_format($todayIncomplete) ?>

                            </h3>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- =================================================
             RECENT ATTENDANCE
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <div class="d-flex justify-content-between align-items-center flex-wrap">

                    <h5 class="fw-bold mb-0">

                        <i class="bi bi-clock-history text-primary me-2"></i>
                        Recent Attendance Activity

                    </h5>

                    <span class="text-muted small">

                        Latest 10 records

                    </span>

                </div>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Date</th>
                                <th>Employee</th>
                                <th>Department</th>
                                <th>Time In</th>
                                <th>Time Out</th>
                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (!empty($recentAttendance)): ?>

                                <?php foreach ($recentAttendance as $attendance): ?>

                                    <tr>

                                        <td>

                                            <?= date(
                                                'M d, Y',
                                                strtotime($attendance['attendance_date'])
                                            ) ?>

                                        </td>

                                        <td>

                                            <div class="fw-semibold">

                                                <?= htmlspecialchars(
                                                    dashboardEmployeeName($attendance)
                                                ) ?>

                                            </div>

                                            <small class="text-muted">

                                                <?= htmlspecialchars(
                                                    $attendance['employee_code']
                                                ) ?>

                                            </small>

                                        </td>

                                        <td>

                                            <?= htmlspecialchars(
                                                $attendance['department_name']
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= dashboardTimeFormat(
                                                $attendance['time_in']
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= dashboardTimeFormat(
                                                $attendance['time_out']
                                            ) ?>

                                        </td>

                                        <td>

                                            <span class="badge bg-<?= dashboardStatusBadge(
                                                $attendance['attendance_status']
                                            ) ?>">

                                                <?= htmlspecialchars(
                                                    $attendance['attendance_status']
                                                ) ?>

                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="6"
                                        class="text-center text-muted py-4">

                                        No attendance records available.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

        <!-- =================================================
             SYSTEM OVERVIEW
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <h5 class="fw-bold mb-3">

                    <i class="bi bi-info-circle text-primary me-2"></i>
                    System Overview

                </h5>

                <p class="text-muted mb-0">

                    The MPMPC AI-Driven Web-Based Management System
                    centralizes employee records, attendance monitoring,
                    payroll processing, payroll reports, and attendance analytics.
                    The system supports administrative monitoring and
                    data-driven decision-making through organized employee
                    information, attendance analysis, and payroll records.

                </p>

            </div>

        </div>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>
