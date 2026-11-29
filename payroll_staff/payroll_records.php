<?php
require_once '../config/database.php';

$pageTitle = 'Payroll Records';
$currentPage = 'payroll_records_payroll';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   SECURITY / SESSION
========================================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/* =========================================================
   HELPERS
========================================================= */

function psrec_e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function psrec_money($value)
{
    return '₱' . number_format((float)$value, 2);
}

function psrec_get_period(mysqli $conn, int $periodId)
{
    $stmt = $conn->prepare("
        SELECT *
        FROM payroll_periods
        WHERE payroll_period_id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $periodId);
    $stmt->execute();

    $period = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $period ?: null;
}

/* =========================================================
   FILTERS
========================================================= */

$selectedPeriodId = (int)($_GET['period_id'] ?? 0);
$search = trim($_GET['search'] ?? '');

$selectedPeriod = $selectedPeriodId > 0
    ? psrec_get_period($conn, $selectedPeriodId)
    : null;

/* =========================================================
   LOAD PAYROLL PERIODS
========================================================= */

$periodList = [];

$periodQuery = $conn->query("
    SELECT *
    FROM payroll_periods
    ORDER BY start_date DESC
");

if ($periodQuery) {
    while ($periodRow = $periodQuery->fetch_assoc()) {
        $periodList[] = $periodRow;
    }
}

/* =========================================================
   LOAD PAYROLL RECORDS
========================================================= */

$payrollList = [];

$sql = "
    SELECT
        pr.*,

        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix,

        pp.period_name,
        pp.start_date,
        pp.end_date,

        psd.sss_employee_share,
        psd.sss_employer_share,
        psd.sss_employer_ec_share,

        psd.philhealth_employee_share,
        psd.philhealth_employer_share,

        psd.pagibig_employee_share,
        psd.pagibig_employer_share,

        psd.bir_withholding_tax,

        psd.total_employee_deductions
            AS statutory_employee_deductions,

        psd.total_employer_contributions

    FROM payroll_records pr

    INNER JOIN employees e
        ON e.employee_id = pr.employee_id

    INNER JOIN payroll_periods pp
        ON pp.payroll_period_id = pr.payroll_period_id

    LEFT JOIN payroll_statutory_deductions psd
        ON psd.payroll_id = pr.payroll_id

    WHERE 1 = 1
";

$params = [];
$types = '';

if ($selectedPeriodId > 0) {
    $sql .= " AND pr.payroll_period_id = ?";
    $params[] = $selectedPeriodId;
    $types .= 'i';
}

if ($search !== '') {
    $sql .= "
        AND (
            e.employee_code LIKE ?
            OR e.first_name LIKE ?
            OR e.middle_name LIKE ?
            OR e.last_name LIKE ?
        )
    ";

    $searchParam = '%' . $search . '%';

    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;

    $types .= 'ssss';
}

$sql .= "
    ORDER BY pp.start_date DESC,
             e.last_name ASC,
             e.first_name ASC
";

$stmt = $conn->prepare($sql);

if ($stmt) {

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {

        /* ================================================
           ATTENDANCE DEDUCTION BREAKDOWN
        ================================================ */

        $attendanceStmt = $conn->prepare("
            SELECT
                COUNT(
                    CASE
                        WHEN attendance_status = 'Absent'
                        THEN 1
                    END
                ) AS absent_days

            FROM attendance

            WHERE employee_id = ?
              AND attendance_date BETWEEN ? AND ?
        ");

        $absentDays = 0;

        if ($attendanceStmt) {

            $attendanceStmt->bind_param(
                'iss',
                $row['employee_id'],
                $row['start_date'],
                $row['end_date']
            );

            $attendanceStmt->execute();

            $attendanceData = $attendanceStmt
                ->get_result()
                ->fetch_assoc();

            $absentDays = (float)(
                $attendanceData['absent_days'] ?? 0
            );

            $attendanceStmt->close();
        }

        /* ================================================
           RATE CALCULATIONS
        ================================================ */

        $dailyRate = 0;
        $hourlyRate = 0;

        if ($row['salary_type'] === 'Monthly') {

            $dailyRate = (float)$row['basic_salary'] / 26;
            $hourlyRate = $dailyRate / 8;

        } elseif ($row['salary_type'] === 'Daily') {

            $dailyRate = (float)$row['basic_salary'];
            $hourlyRate = $dailyRate / 8;

        } elseif ($row['salary_type'] === 'Hourly') {

            $hourlyRate = (float)$row['basic_salary'];
        }

        /* ================================================
           ATTENDANCE DEDUCTIONS
        ================================================ */

        $absenceDeduction = 0;

        if ($row['salary_type'] === 'Monthly') {
            $absenceDeduction = $absentDays * $dailyRate;
        }

        $lateDeduction = (
            (float)$row['late_minutes'] / 60
        ) * $hourlyRate;

        $undertimeDeduction = (
            (float)$row['undertime_minutes'] / 60
        ) * $hourlyRate;

        $row['absent_days'] = $absentDays;
        $row['daily_rate'] = $dailyRate;
        $row['hourly_rate'] = $hourlyRate;

        $row['absence_deduction'] = $absenceDeduction;
        $row['late_deduction'] = $lateDeduction;
        $row['undertime_deduction'] = $undertimeDeduction;

        $payrollList[] = $row;
    }

    $stmt->close();
}

/* =========================================================
   TOTALS
========================================================= */

$totalGross = 0;
$totalDeductions = 0;
$totalNet = 0;
$totalEmployerContributions = 0;

foreach ($payrollList as $row) {

    $totalGross += (float)$row['gross_pay'];

    $totalDeductions += (float)$row['total_deductions'];

    $totalNet += (float)$row['net_pay'];

    $totalEmployerContributions += (float)(
        $row['total_employer_contributions'] ?? 0
    );
}

/* =========================================================
   LOAD LAYOUT
========================================================= */

require_once 'includes/layout_header.php';
?>

<style>
.payroll-records-card {
    border: 1px solid #e5eaf2;
    border-radius: 14px;
    box-shadow: 0 3px 10px rgba(15,23,42,.04);
}

.payroll-records-stat {
    background: #fff;
    border: 1px solid #e5eaf2;
    border-radius: 12px;
    padding: 20px;
    height: 100%;
}

.payroll-records-stat .stat-label {
    font-size: .85rem;
    color: #64748b;
}

.payroll-records-stat .stat-value {
    font-size: 1.35rem;
    font-weight: 700;
    color: #16365c;
    margin-top: 6px;
}

.payroll-records-table {
    min-width: 1150px;
}

.payroll-records-table th {
    white-space: nowrap;
    background: #f8fafc;
    font-size: .85rem;
}

.payroll-records-table td {
    vertical-align: middle;
}

.payroll-records-modal-table th {
    background: #f8fafc;
}

@media print {
    .no-print {
        display: none !important;
    }
}
</style>

<!-- =========================================================
     PAGE HEADER
========================================================= -->

<div class="container-fluid py-4">

    <div class="d-flex flex-wrap justify-content-between
                align-items-center gap-3 mb-4">

        <div>

            <h3 class="fw-bold mb-1">
                Payroll Records
            </h3>

            <p class="text-muted mb-0">
                Review and monitor previously generated payroll records.
            </p>

        </div>

    </div>

    <!-- =====================================================
         SUMMARY CARDS
    ====================================================== -->

    <div class="row g-3 mb-4">

        <div class="col-md-3">

            <div class="payroll-records-stat">

                <div class="stat-label">
                    Payroll Records
                </div>

                <div class="stat-value">
                    <?= number_format(count($payrollList)) ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="payroll-records-stat">

                <div class="stat-label">
                    Total Gross Pay
                </div>

                <div class="stat-value text-success">
                    <?= psrec_money($totalGross) ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="payroll-records-stat">

                <div class="stat-label">
                    Total Deductions
                </div>

                <div class="stat-value text-danger">
                    <?= psrec_money($totalDeductions) ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="payroll-records-stat">

                <div class="stat-label">
                    Total Net Pay
                </div>

                <div class="stat-value text-primary">
                    <?= psrec_money($totalNet) ?>
                </div>

            </div>

        </div>

    </div>

    <!-- =====================================================
         FILTERS
    ====================================================== -->

    <div class="card payroll-records-card mb-4">

        <div class="card-body">

            <form method="GET">

                <div class="row g-3 align-items-end">

                    <div class="col-md-5">

                        <label class="form-label fw-semibold">
                            Payroll Period
                        </label>

                        <select
                            name="period_id"
                            class="form-select">

                            <option value="0">
                                All Payroll Periods
                            </option>

                            <?php foreach ($periodList as $period): ?>

                                <option
                                    value="<?= (int)$period['payroll_period_id'] ?>"
                                    <?= $selectedPeriodId === (int)$period['payroll_period_id']
                                        ? 'selected'
                                        : '' ?>>

                                    <?= psrec_e($period['period_name']) ?>

                                    (<?= psrec_e(
                                        date('M d, Y', strtotime($period['start_date']))
                                    ) ?> -

                                    <?= psrec_e(
                                        date('M d, Y', strtotime($period['end_date']))
                                    ) ?>)

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-5">

                        <label class="form-label fw-semibold">
                            Search Employee
                        </label>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Employee code or name"
                            value="<?= psrec_e($search) ?>">

                    </div>

                    <div class="col-md-2">

                        <div class="d-flex gap-2">

                            <button
                                type="submit"
                                class="btn btn-primary w-100">

                                <i class="bi bi-search me-1"></i>
                                Filter

                            </button>

                            <a
                                href="payroll_records.php"
                                class="btn btn-outline-secondary">

                                <i class="bi bi-arrow-counterclockwise"></i>

                            </a>

                        </div>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- =====================================================
         PAYROLL RECORDS TABLE
    ====================================================== -->

    <div class="card payroll-records-card">

        <div class="card-header bg-white py-3">

            <div class="d-flex flex-wrap
                        justify-content-between
                        align-items-center gap-2">

                <h5 class="fw-bold mb-0">

                    <i class="bi bi-journal-text text-primary me-2"></i>
                    Payroll History

                </h5>

                <span class="text-muted small">

                    <?= number_format(
                        count($payrollList)
                    ) ?> record(s)

                </span>

            </div>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-hover
                              table-bordered
                              payroll-records-table">

                    <thead>

                        <tr>

                            <th>Payroll Period</th>
                            <th>Employee Code</th>
                            <th>Employee</th>
                            <th>Salary Type</th>
                            <th>Days</th>
                            <th>Hours</th>
                            <th>Gross Pay</th>
                            <th>Deductions</th>
                            <th>Net Pay</th>
                            <th>Status</th>
                            <th>Action</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($payrollList)): ?>

                            <tr>

                                <td colspan="11"
                                    class="text-center py-5">

                                    <i class="bi bi-folder2-open
                                               fs-1 text-muted"></i>

                                    <h6 class="mt-3">
                                        No payroll records found
                                    </h6>

                                    <p class="text-muted mb-0">
                                        Try another payroll period or search.
                                    </p>

                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($payrollList as $row): ?>

                                <?php
                                    $employeeFullName = trim(
                                        $row['first_name']
                                        . ' '
                                        . ($row['middle_name'] ?? '')
                                        . ' '
                                        . $row['last_name']
                                        . ' '
                                        . ($row['suffix'] ?? '')
                                    );

                                    $status = $row['payroll_status'] ?? 'Draft';

                                    $statusClass = 'secondary';

                                    if (
                                        strtolower($status) === 'approved'
                                        || strtolower($status) === 'paid'
                                    ) {
                                        $statusClass = 'success';
                                    } elseif (
                                        strtolower($status) === 'pending'
                                    ) {
                                        $statusClass = 'warning';
                                    } elseif (
                                        strtolower($status) === 'rejected'
                                    ) {
                                        $statusClass = 'danger';
                                    }
                                ?>

                                <tr>

                                    <td>

                                        <div class="fw-semibold">

                                            <?= psrec_e(
                                                $row['period_name']
                                            ) ?>

                                        </div>

                                        <small class="text-muted">

                                            <?= psrec_e(
                                                date(
                                                    'M d, Y',
                                                    strtotime(
                                                        $row['start_date']
                                                    )
                                                )
                                            ) ?>

                                            -

                                            <?= psrec_e(
                                                date(
                                                    'M d, Y',
                                                    strtotime(
                                                        $row['end_date']
                                                    )
                                                )
                                            ) ?>

                                        </small>

                                    </td>

                                    <td>
                                        <?= psrec_e(
                                            $row['employee_code']
                                        ) ?>
                                    </td>

                                    <td>

                                        <div class="fw-semibold">
                                            <?= psrec_e(
                                                $employeeFullName
                                            ) ?>
                                        </div>

                                    </td>

                                    <td>
                                        <?= psrec_e(
                                            $row['salary_type']
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= number_format(
                                            (float)$row['days_worked'],
                                            2
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= number_format(
                                            (float)$row['hours_worked'],
                                            2
                                        ) ?>
                                    </td>

                                    <td class="text-success fw-semibold">

                                        <?= psrec_money(
                                            $row['gross_pay']
                                        ) ?>

                                    </td>

                                    <td class="text-danger">

                                        <?= psrec_money(
                                            $row['total_deductions']
                                        ) ?>

                                    </td>

                                    <td class="fw-bold text-primary">

                                        <?= psrec_money(
                                            $row['net_pay']
                                        ) ?>

                                    </td>

                                    <td>

                                        <span class="badge bg-<?= $statusClass ?>">

                                            <?= psrec_e($status) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-primary"
                                            data-bs-toggle="modal"
                                            data-bs-target="#recordModal<?= (int)$row['payroll_id'] ?>">

                                            <i class="bi bi-eye me-1"></i>
                                            View

                                        </button>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                    <?php if (!empty($payrollList)): ?>

                        <tfoot>

                            <tr class="fw-bold">

                                <td colspan="6" class="text-end">
                                    TOTAL
                                </td>

                                <td class="text-success">
                                    <?= psrec_money($totalGross) ?>
                                </td>

                                <td class="text-danger">
                                    <?= psrec_money($totalDeductions) ?>
                                </td>

                                <td class="text-primary">
                                    <?= psrec_money($totalNet) ?>
                                </td>

                                <td colspan="2"></td>

                            </tr>

                        </tfoot>

                    <?php endif; ?>

                </table>

            </div>

        </div>

    </div>

</div>

<!-- =========================================================
     PAYROLL RECORD DETAIL MODALS
========================================================= -->

<?php foreach ($payrollList as $row): ?>

    <?php
        $employeeFullName = trim(
            $row['first_name']
            . ' '
            . ($row['middle_name'] ?? '')
            . ' '
            . $row['last_name']
            . ' '
            . ($row['suffix'] ?? '')
        );
    ?>

    <div
        class="modal fade"
        id="recordModal<?= (int)$row['payroll_id'] ?>"
        tabindex="-1"
        aria-hidden="true">

        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">

            <div class="modal-content border-0 shadow">

                <div class="modal-header bg-primary text-white">

                    <div>

                        <h5 class="modal-title fw-bold">

                            <i class="bi bi-receipt me-2"></i>
                            Payroll Record

                        </h5>

                        <small>
                            Historical payroll breakdown
                        </small>

                    </div>

                    <button
                        type="button"
                        class="btn-close btn-close-white"
                        data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body p-4">

                    <!-- EMPLOYEE INFORMATION -->

                    <div class="border rounded-3 p-3 mb-4">

                        <div class="row g-3">

                            <div class="col-md-6">

                                <small class="text-muted">
                                    Employee Name
                                </small>

                                <div class="fw-bold">

                                    <?= psrec_e(
                                        $employeeFullName
                                    ) ?>

                                </div>

                            </div>

                            <div class="col-md-6">

                                <small class="text-muted">
                                    Employee Code
                                </small>

                                <div class="fw-bold">

                                    <?= psrec_e(
                                        $row['employee_code']
                                    ) ?>

                                </div>

                            </div>

                            <div class="col-md-6">

                                <small class="text-muted">
                                    Salary Type
                                </small>

                                <div class="fw-semibold">

                                    <?= psrec_e(
                                        $row['salary_type']
                                    ) ?>

                                </div>

                            </div>

                            <div class="col-md-6">

                                <small class="text-muted">
                                    Status
                                </small>

                                <div>

                                    <span class="badge bg-secondary">

                                        <?= psrec_e(
                                            $row['payroll_status']
                                        ) ?>

                                    </span>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- PERIOD -->

                    <h6 class="fw-bold mb-2">
                        Payroll Period
                    </h6>

                    <div class="border rounded-3 p-3 mb-4">

                        <div class="fw-semibold">

                            <?= psrec_e(
                                $row['period_name']
                            ) ?>

                        </div>

                        <small class="text-muted">

                            <?= psrec_e(
                                date(
                                    'F d, Y',
                                    strtotime(
                                        $row['start_date']
                                    )
                                )
                            ) ?>

                            -

                            <?= psrec_e(
                                date(
                                    'F d, Y',
                                    strtotime(
                                        $row['end_date']
                                    )
                                )
                            ) ?>

                        </small>

                    </div>

                    <!-- ATTENDANCE -->

                    <h6 class="fw-bold mb-3">
                        Attendance Summary
                    </h6>

                    <div class="table-responsive mb-4">

                        <table class="table table-bordered">

                            <tbody>

                                <tr>

                                    <th class="bg-light">
                                        Days Worked
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['days_worked'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Hours Worked
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['hours_worked'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Overtime Hours
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['overtime_hours'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Late Minutes
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['late_minutes']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Undertime Minutes
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['undertime_minutes']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Absent Days
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['absent_days'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- EARNINGS -->

                    <h6 class="fw-bold mb-3">
                        Earnings
                    </h6>

                    <div class="table-responsive mb-4">

                        <table class="table table-bordered">

                            <tbody>

                                <tr>

                                    <th class="bg-light">
                                        Basic Salary
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['basic_salary']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Gross Pay
                                    </th>

                                    <td class="text-end fw-bold text-success">
                                        <?= psrec_money(
                                            $row['gross_pay']
                                        ) ?>
                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- DEDUCTIONS -->

                    <h6 class="fw-bold mb-3">
                        Employee Deduction Breakdown
                    </h6>

                    <div class="table-responsive mb-4">

                        <table class="table table-bordered">

                            <tbody>

                                <tr>

                                    <th class="bg-light">
                                        SSS Employee Share
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['sss_employee_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        PhilHealth Employee Share
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['philhealth_employee_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Pag-IBIG Employee Share
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['pagibig_employee_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        BIR Withholding Tax
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['bir_withholding_tax'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Absence Deduction
                                    </th>

                                    <td class="text-end text-danger">
                                        <?= psrec_money(
                                            $row['absence_deduction']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Late Deduction
                                    </th>

                                    <td class="text-end text-danger">
                                        <?= psrec_money(
                                            $row['late_deduction']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Undertime Deduction
                                    </th>

                                    <td class="text-end text-danger">
                                        <?= psrec_money(
                                            $row['undertime_deduction']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr class="table-danger">

                                    <th>
                                        Total Deductions
                                    </th>

                                    <td class="text-end fw-bold">
                                        <?= psrec_money(
                                            $row['total_deductions']
                                        ) ?>
                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- EMPLOYER CONTRIBUTIONS -->

                    <h6 class="fw-bold mb-3">

                        Employer Contributions

                        <small class="text-muted fw-normal">
                            (Not deducted from employee net pay)
                        </small>

                    </h6>

                    <div class="table-responsive mb-4">

                        <table class="table table-bordered">

                            <tbody>

                                <tr>

                                    <th class="bg-light">
                                        SSS Employer Share
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['sss_employer_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        SSS EC Employer Share
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['sss_employer_ec_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        PhilHealth Employer Share
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['philhealth_employer_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Pag-IBIG Employer Share
                                    </th>

                                    <td class="text-end">
                                        <?= psrec_money(
                                            $row['pagibig_employer_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr class="table-primary">

                                    <th>
                                        Total Employer Contributions
                                    </th>

                                    <td class="text-end fw-bold">
                                        <?= psrec_money(
                                            $row['total_employer_contributions'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- FINAL SUMMARY -->

                    <div class="border border-primary rounded-3 p-3">

                        <div class="d-flex justify-content-between mb-2">

                            <span>
                                Gross Pay
                            </span>

                            <span>
                                <?= psrec_money(
                                    $row['gross_pay']
                                ) ?>
                            </span>

                        </div>

                        <div class="d-flex justify-content-between mb-2">

                            <span class="text-danger">
                                Total Deductions
                            </span>

                            <span class="text-danger">

                                - <?= psrec_money(
                                    $row['total_deductions']
                                ) ?>

                            </span>

                        </div>

                        <hr>

                        <div class="d-flex justify-content-between">

                            <span class="fw-bold fs-5">
                                NET PAY
                            </span>

                            <span class="fw-bold fs-4 text-primary">

                                <?= psrec_money(
                                    $row['net_pay']
                                ) ?>

                            </span>

                        </div>

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                        <i class="bi bi-x-lg me-1"></i>
                        Close

                    </button>

                </div>

            </div>

        </div>

    </div>

<?php endforeach; ?>

<?php require_once 'includes/layout_footer.php'; ?>