
<?php

require_once 'includes/auth.php';

requireLogin();

$pageTitle = 'Dashboard';
$basePath = '';

$totalEmployees = 0;
$activeEmployees = 0;
$todayAttendance = 0;
$pendingPayroll = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM employees
");

if ($result) {
    $totalEmployees = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM employees
    WHERE status = 'Active'
");

if ($result) {
    $activeEmployees = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM attendance
    WHERE attendance_date = CURDATE()
");

if ($result) {
    $todayAttendance = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM payroll_periods
    WHERE payroll_status IN ('Draft', 'Processing')
");

if ($result) {
    $pendingPayroll = (int)$result->fetch_assoc()['total'];
}

?>

<?php require_once 'includes/header.php'; ?>

<?php require_once 'includes/sidebar.php'; ?>

<div class="main-content">

    <?php require_once 'includes/navbar.php'; ?>

    <div class="content-area">

        <div class="mb-4">

            <h4 class="fw-bold mb-1">
                Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?>!
            </h4>

            <p class="text-muted mb-0">
                Here's an overview of MPMPC's attendance and payroll system.
            </p>

        </div>

        <div class="row g-3 mb-4">

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between">

                            <div>

                                <p class="text-muted mb-1">
                                    Total Employees
                                </p>

                                <h3 class="fw-bold mb-0">
                                    <?= $totalEmployees ?>
                                </h3>

                            </div>

                            <div class="text-primary fs-3">
                                <i class="bi bi-people"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between">

                            <div>

                                <p class="text-muted mb-1">
                                    Active Employees
                                </p>

                                <h3 class="fw-bold mb-0">
                                    <?= $activeEmployees ?>
                                </h3>

                            </div>

                            <div class="text-success fs-3">
                                <i class="bi bi-person-check"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between">

                            <div>

                                <p class="text-muted mb-1">
                                    Attendance Records Today
                                </p>

                                <h3 class="fw-bold mb-0">
                                    <?= $todayAttendance ?>
                                </h3>

                            </div>

                            <div class="text-info fs-3">
                                <i class="bi bi-clock-history"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between">

                            <div>

                                <p class="text-muted mb-1">
                                    Pending Payroll Periods
                                </p>

                                <h3 class="fw-bold mb-0">
                                    <?= $pendingPayroll ?>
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

        <div class="card border-0 shadow-sm">

            <div class="card-body">

                <h5 class="fw-bold mb-3">
                    System Overview
                </h5>

                <p class="text-muted mb-0">

                    The MPMPC AI-Driven Web-Based Management System
                    centralizes employee records, attendance monitoring,
                    payroll management, reports, and attendance analytics.

                </p>

            </div>

        </div>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>
