<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Attendance Reports';
$basePath = '../';

/* =========================================================
   REPORT FILTERS
========================================================= */

$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo = $_GET['date_to'] ?? date('Y-m-d');
$departmentId = isset($_GET['department_id'])
    ? (int)$_GET['department_id']
    : 0;

/* Basic date validation */
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-m-01');
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = date('Y-m-d');
}

/* =========================================================
   FETCH DEPARTMENTS
========================================================= */

$departments = [];

$departmentQuery = "
    SELECT department_id, department_name
    FROM departments
    ORDER BY department_name ASC
";

$departmentResult = $conn->query($departmentQuery);

if ($departmentResult) {
    while ($row = $departmentResult->fetch_assoc()) {
        $departments[] = $row;
    }
}

/* =========================================================
   FETCH ATTENDANCE REPORT
========================================================= */

$attendanceRecords = [];

$totalRecords = 0;
$totalPresent = 0;
$totalLate = 0;
$totalAbsent = 0;
$totalIncomplete = 0;
$totalRestDay = 0;
$totalHoliday = 0;

$totalHours = 0;
$totalLateMinutes = 0;
$totalUndertimeMinutes = 0;

$departmentCondition = '';

if ($departmentId > 0) {
    $departmentCondition = " AND e.department_id = $departmentId ";
}

$attendanceQuery = "
    SELECT
        a.attendance_id,
        a.employee_id,
        a.attendance_date,
        a.time_in,
        a.time_out,
        a.attendance_status,
        a.late_minutes,
        a.undertime_minutes,
        a.total_hours,
        a.overtime_hours,
        a.remarks,

        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix,
        e.position,

        d.department_name

    FROM attendance a

    INNER JOIN employees e
        ON a.employee_id = e.employee_id

    LEFT JOIN departments d
        ON e.department_id = d.department_id

    WHERE a.attendance_date BETWEEN ? AND ?
    $departmentCondition

    ORDER BY a.attendance_date DESC, e.last_name ASC, e.first_name ASC
";

$stmt = $conn->prepare($attendanceQuery);

if ($stmt) {

    $stmt->bind_param("ss", $dateFrom, $dateTo);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {

        $attendanceRecords[] = $row;

        $totalRecords++;

        $status = $row['attendance_status'];

        if ($status === 'Present') {
            $totalPresent++;
        } elseif ($status === 'Late') {
            $totalLate++;
        } elseif ($status === 'Absent') {
            $totalAbsent++;
        } elseif ($status === 'Incomplete') {
            $totalIncomplete++;
        } elseif ($status === 'On Rest Day') {
            $totalRestDay++;
        } elseif ($status === 'Holiday') {
            $totalHoliday++;
        }

        $totalHours += (float)($row['total_hours'] ?? 0);
        $totalLateMinutes += (int)($row['late_minutes'] ?? 0);
        $totalUndertimeMinutes += (int)($row['undertime_minutes'] ?? 0);
    }

    $stmt->close();
}

/* =========================================================
   HELPER FUNCTIONS
========================================================= */

function attendanceDateFormat($date)
{
    return !empty($date)
        ? date('M d, Y', strtotime($date))
        : 'N/A';
}

function attendanceTimeFormat($time)
{
    return !empty($time)
        ? date('h:i A', strtotime($time))
        : 'N/A';
}

function attendanceHoursFormat($hours)
{
    return number_format((float)$hours, 2);
}

/* =========================================================
   REPORT GENERATOR
========================================================= */

$generatedBy = $_SESSION['user_name']
    ?? $_SESSION['fullname']
    ?? $_SESSION['full_name']
    ?? $_SESSION['name']
    ?? $_SESSION['username']
    ?? 'System Administrator';

$generatedDate = date('F d, Y h:i A');

include '../includes/header.php';
?>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

        <!-- PAGE HEADER -->
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">

            <div>

                <h2 class="fw-bold mb-1">
                    <i class="bi bi-calendar-check text-primary me-2"></i>
                    Attendance Reports
                </h2>

                <p class="text-muted mb-0">
                    Generate employee attendance reports and summaries.
                </p>

            </div>

            <a href="reports.php"
               class="btn btn-outline-secondary mt-3 mt-lg-0">

                <i class="bi bi-arrow-left me-1"></i>
                Back to Reports

            </a>

        </div>

        <!-- FILTERS -->
        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-funnel text-primary me-2"></i>
                Attendance Report Filters

            </div>

            <div class="card-body">

                <form method="GET" action="reports_attendance.php">

                    <div class="row g-3 align-items-end">

                        <div class="col-lg-3">

                            <label class="form-label fw-semibold">
                                Start Date
                            </label>

                            <input type="date"
                                   name="date_from"
                                   class="form-control"
                                   value="<?= htmlspecialchars($dateFrom) ?>"
                                   required>

                        </div>

                        <div class="col-lg-3">

                            <label class="form-label fw-semibold">
                                End Date
                            </label>

                            <input type="date"
                                   name="date_to"
                                   class="form-control"
                                   value="<?= htmlspecialchars($dateTo) ?>"
                                   required>

                        </div>

                        <div class="col-lg-3">

                            <label class="form-label fw-semibold">
                                Department
                            </label>

                            <select name="department_id"
                                    class="form-select">

                                <option value="0">
                                    All Departments
                                </option>

                                <?php foreach ($departments as $department): ?>

                                    <option
                                        value="<?= (int)$department['department_id'] ?>"
                                        <?= $departmentId == $department['department_id']
                                            ? 'selected'
                                            : '' ?>>

                                        <?= htmlspecialchars(
                                            $department['department_name']
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-lg-3">

                            <button type="submit"
                                    class="btn btn-primary w-100">

                                <i class="bi bi-search me-1"></i>
                                Generate Report

                            </button>

                        </div>

                    </div>

                </form>

            </div>

        </div>

        <!-- REPORT RESULTS -->
        <div class="card border-0 shadow-sm"
             id="attendanceReport">

            <div class="card-body p-4">


            <!-- REPORT ACTIONS -->
            <div class="d-flex justify-content-end gap-2 flex-wrap mb-3 report-actions">

                <button type="button"
                        class="btn btn-primary"
                        onclick="window.print()">

                    <i class="bi bi-printer me-1"></i>
                    Print Attendance Report

                </button>

            </div>

                <!-- REPORT HEADER -->
                <div class="text-center mb-4 report-header">

                    <h4 class="fw-bold mb-1">
                        MAPAG-AMPON PARISH
                    </h4>

                    <h5 class="fw-bold mb-2">
                        MULTI-PURPOSE COOPERATIVE
                    </h5>

                    <h5 class="fw-bold text-primary">
                        ATTENDANCE REPORT
                    </h5>

                    <p class="text-muted mb-0">
                        <?= attendanceDateFormat($dateFrom) ?>
                        -
                        <?= attendanceDateFormat($dateTo) ?>
                    </p>

                </div>

                <hr>

                <!-- REPORT INFORMATION -->
                <div class="row mb-4">

                    <div class="col-md-6 mb-2">

                        <small class="text-muted">
                            Reporting Period
                        </small>

                        <div class="fw-bold">
                            <?= attendanceDateFormat($dateFrom) ?>
                            -
                            <?= attendanceDateFormat($dateTo) ?>
                        </div>

                    </div>

                    <div class="col-md-6 mb-2">

                        <small class="text-muted">
                            Department
                        </small>

                        <div class="fw-bold">

                            <?php

                            $selectedDepartmentName = 'All Departments';

                            if ($departmentId > 0) {
                                foreach ($departments as $department) {
                                    if (
                                        (int)$department['department_id']
                                        === $departmentId
                                    ) {
                                        $selectedDepartmentName =
                                            $department['department_name'];
                                        break;
                                    }
                                }
                            }

                            ?>

                            <?= htmlspecialchars($selectedDepartmentName) ?>

                        </div>

                    </div>

                </div>

                <!-- SUMMARY CARDS -->
                <div class="row g-3 mb-4">

                    <div class="col-md-4">

                        <div class="card border-0 bg-primary bg-opacity-10 h-100">

                            <div class="card-body">

                                <small class="text-muted">
                                    Total Attendance Records
                                </small>

                                <h3 class="fw-bold text-primary mb-0">
                                    <?= number_format($totalRecords) ?>
                                </h3>

                            </div>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="card border-0 bg-success bg-opacity-10 h-100">

                            <div class="card-body">

                                <small class="text-muted">
                                    Present
                                </small>

                                <h3 class="fw-bold text-success mb-0">
                                    <?= number_format($totalPresent) ?>
                                </h3>

                            </div>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="card border-0 bg-danger bg-opacity-10 h-100">

                            <div class="card-body">

                                <small class="text-muted">
                                    Absent
                                </small>

                                <h3 class="fw-bold text-danger mb-0">
                                    <?= number_format($totalAbsent) ?>
                                </h3>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- ATTENDANCE STATUS SUMMARY -->
                <div class="table-responsive mb-4">

                    <table class="table table-bordered align-middle">

                        <thead class="table-light">

                            <tr>
                                <th>Late</th>
                                <th>Incomplete</th>
                                <th>Rest Day</th>
                                <th>Holiday</th>
                                <th>Total Hours</th>
                                <th>Total Late Minutes</th>
                                <th>Total Undertime Minutes</th>
                            </tr>

                        </thead>

                        <tbody>

                            <tr>

                                <td>
                                    <?= number_format($totalLate) ?>
                                </td>

                                <td>
                                    <?= number_format($totalIncomplete) ?>
                                </td>

                                <td>
                                    <?= number_format($totalRestDay) ?>
                                </td>

                                <td>
                                    <?= number_format($totalHoliday) ?>
                                </td>

                                <td>
                                    <?= attendanceHoursFormat($totalHours) ?>
                                </td>

                                <td>
                                    <?= number_format($totalLateMinutes) ?>
                                </td>

                                <td>
                                    <?= number_format($totalUndertimeMinutes) ?>
                                </td>

                            </tr>

                        </tbody>

                    </table>

                </div>

                <!-- ATTENDANCE TABLE HEADING -->
                <div class="mb-3">

                    <h5 class="fw-bold">
                        <i class="bi bi-table me-2"></i>
                        Attendance Details
                    </h5>

                </div>

                <!-- ATTENDANCE TABLE -->
                <div class="table-responsive">

                    <table class="table table-bordered table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>#</th>
                                <th>Date</th>
                                <th>Employee Code</th>
                                <th>Employee Name</th>
                                <th>Department</th>
                                <th>Time In</th>
                                <th>Time Out</th>
                                <th>Status</th>
                                <th>Late (Min)</th>
                                <th>Undertime (Min)</th>
                                <th>Hours</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (!empty($attendanceRecords)): ?>

                                <?php foreach ($attendanceRecords as $index => $record): ?>

                                    <tr>

                                        <td>
                                            <?= $index + 1 ?>
                                        </td>

                                        <td>
                                            <?= attendanceDateFormat(
                                                $record['attendance_date']
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                $record['employee_code']
                                            ) ?>
                                        </td>

                                        <td class="fw-semibold">

                                            <?= htmlspecialchars(
                                                $record['last_name']
                                                . ', '
                                                . $record['first_name']
                                                . ' '
                                                . ($record['middle_name'] ?? '')
                                                . ' '
                                                . ($record['suffix'] ?? '')
                                            ) ?>

                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                $record['department_name']
                                                ?? 'N/A'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= attendanceTimeFormat(
                                                $record['time_in']
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= attendanceTimeFormat(
                                                $record['time_out']
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                $record['attendance_status']
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            <?= number_format(
                                                (int)$record['late_minutes']
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            <?= number_format(
                                                (int)$record['undertime_minutes']
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            <?= attendanceHoursFormat(
                                                $record['total_hours']
                                            ) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="11"
                                        class="text-center text-muted py-4">

                                        No attendance records found
                                        for the selected filters.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PREPARED BY -->
                <div class="prepared-by-section mt-4">

                    <p class="mb-5">
                        Prepared by:
                    </p>

                    <div class="prepared-signature-line"></div>

                    <strong>
                        <?= htmlspecialchars($generatedBy) ?>
                    </strong>

                    <p class="mb-0">
                        Authorized System User
                    </p>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- PRINT STYLES -->
<style>

@media print {

    @page {
        size: landscape;
        margin: 8mm;
    }

    body {
        font-family: Arial, Helvetica, sans-serif !important;
        font-size: 9pt !important;
        background: white !important;
    }

    body * {
        visibility: hidden !important;
    }

    #attendanceReport,
    #attendanceReport * {
        visibility: visible !important;
    }

    .sidebar,
    .app-sidebar,
    .sidebar-wrapper,
    .navbar,
    nav,
    footer,
    form,
    .report-actions,
    .container-fluid > div:first-child {
        display: none !important;
    }

    #attendanceReport {
        position: absolute !important;
        top: 0 !important;
        left: 0 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        border: none !important;
        box-shadow: none !important;
        background: white !important;
    }

    #attendanceReport > .card-body {
        padding: 0 !important;
    }

    /* REPORT HEADING */

    .report-header {
        text-align: center !important;
        margin-bottom: 8px !important;
    }

    .report-header h4 {
        font-size: 15pt !important;
        font-weight: bold !important;
        margin-bottom: 2px !important;
        color: black !important;
    }

    .report-header h5 {
        font-size: 12pt !important;
        font-weight: bold !important;
        margin-bottom: 5px !important;
        color: black !important;
    }

    .report-header p {
        font-size: 10pt !important;
        margin-bottom: 3px !important;
        color: black !important;
    }

    #attendanceReport hr {
        margin: 8px 0 !important;
        border-top: 1px solid black !important;
    }

    /* REPORT INFORMATION */

    #attendanceReport > .card-body > .row.mb-4 {
        margin-bottom: 8px !important;
    }

    #attendanceReport small {
        font-size: 8pt !important;
    }

    #attendanceReport .fw-bold {
        color: black !important;
    }

    /* SUMMARY CARDS */

    #attendanceReport .row.g-3.mb-4 {
        display: flex !important;
        flex-direction: row !important;
        flex-wrap: nowrap !important;
        gap: 5px !important;
        margin: 5px 0 8px !important;
    }

    #attendanceReport .row.g-3.mb-4 > div {
        flex: 1 1 0 !important;
        width: 33.333% !important;
        max-width: 33.333% !important;
        padding: 0 !important;
    }

    #attendanceReport .row.g-3.mb-4 .card {
        height: auto !important;
        margin: 0 !important;
        border: 1px solid #999 !important;
        border-radius: 0 !important;
        background: white !important;
    }

    #attendanceReport .row.g-3.mb-4 .card-body {
        padding: 7px !important;
    }

    #attendanceReport .row.g-3.mb-4 h3 {
        font-size: 12pt !important;
        margin: 3px 0 0 !important;
        font-weight: bold !important;
    }

    /* TABLE */

    .table-responsive {
        overflow: visible !important;
    }

    #attendanceReport table {
        width: 100% !important;
        font-size: 8pt !important;
        border-collapse: collapse !important;
        margin-bottom: 0 !important;
    }

    #attendanceReport table th,
    #attendanceReport table td {
        padding: 4px 5px !important;
        border: 1px solid black !important;
        color: black !important;
        background: white !important;
        vertical-align: middle !important;
    }

    #attendanceReport table th {
        font-weight: bold !important;
        text-align: center !important;
    }

    #attendanceReport table thead {
        display: table-header-group !important;
    }

    #attendanceReport table tr {
        page-break-inside: avoid !important;
    }

    /* PREPARED BY */

    .prepared-by-section {
        display: block !important;
        margin-top: 30px !important;
        page-break-inside: avoid !important;
        color: black !important;
    }

    .prepared-by-section p {
        color: black !important;
    }

    .prepared-signature-line {
        width: 220px !important;
        border-bottom: 1px solid black !important;
        margin-bottom: 5px !important;
    }

    .prepared-by-section strong {
        display: block !important;
        font-size: 10pt !important;
        color: black !important;
    }

    .prepared-by-section p:last-child {
        font-size: 9pt !important;
    }

    /* REMOVE WEB DESIGN EFFECTS */

    #attendanceReport .card {
        box-shadow: none !important;
    }

    #attendanceReport .bg-primary,
    #attendanceReport .bg-success,
    #attendanceReport .bg-danger,
    #attendanceReport .bg-opacity-10 {
        background: white !important;
    }

    #attendanceReport .text-primary,
    #attendanceReport .text-success,
    #attendanceReport .text-danger,
    #attendanceReport .text-muted {
        color: black !important;
    }

}

</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>