
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Payroll Reports';
$basePath = '../';

/* =========================================================
   FETCH RELEASED PAYROLL PERIODS
========================================================= */

$periods = [];

$periodQuery = "
    SELECT payroll_period_id, period_name, start_date, end_date, payment_date
    FROM payroll_periods
    WHERE payroll_status = 'Released'
    ORDER BY start_date DESC
";

$periodResult = $conn->query($periodQuery);

if ($periodResult) {
    while ($row = $periodResult->fetch_assoc()) {
        $periods[] = $row;
    }
}

/* =========================================================
   SELECT PAYROLL PERIOD
========================================================= */

$selectedPeriod = isset($_GET['period_id'])
    ? (int)$_GET['period_id']
    : 0;

$payrollRecords = [];
$selectedPeriodDetails = null;

$totalGross = 0;
$totalDeductions = 0;
$totalNetPay = 0;
$totalEmployees = 0;

/* =========================================================
   FETCH PAYROLL REGISTER
========================================================= */

if ($selectedPeriod > 0) {

    /* Get selected period details */
    $periodStmt = $conn->prepare("
        SELECT payroll_period_id, period_name, start_date, end_date, payment_date
        FROM payroll_periods
        WHERE payroll_period_id = ?
          AND payroll_status = 'Released'
        LIMIT 1
    ");

    if ($periodStmt) {
        $periodStmt->bind_param("i", $selectedPeriod);
        $periodStmt->execute();

        $periodResult = $periodStmt->get_result();
        $selectedPeriodDetails = $periodResult->fetch_assoc();

        $periodStmt->close();
    }

    /* Fetch released payroll records */
    if ($selectedPeriodDetails) {

        $stmt = $conn->prepare("
            SELECT
                pr.payroll_id,
                pr.employee_id,
                pr.basic_salary,
                pr.gross_pay,
                pr.total_deductions,
                pr.net_pay,
                pr.payroll_status,

                e.employee_code,
                e.first_name,
                e.middle_name,
                e.last_name,
                e.suffix,
                e.position,

                d.department_name

            FROM payroll_records pr

            INNER JOIN employees e
                ON pr.employee_id = e.employee_id

            LEFT JOIN departments d
                ON e.department_id = d.department_id

            WHERE pr.payroll_period_id = ?
              AND pr.payroll_status = 'Released'

            ORDER BY e.last_name, e.first_name
        ");

        if ($stmt) {

            $stmt->bind_param("i", $selectedPeriod);
            $stmt->execute();

            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {

                $payrollRecords[] = $row;

                $totalGross += (float)$row['gross_pay'];
                $totalDeductions += (float)$row['total_deductions'];
                $totalNetPay += (float)$row['net_pay'];

                $totalEmployees++;
            }

            $stmt->close();
        }
    }
}

/* =========================================================
   HELPER
========================================================= */

function reportMoney($amount)
{
    return number_format((float)$amount, 2);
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

/* MPMPC LOGO */
$reportLogo = '../assets/images/mpmpc-logo.png';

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
                    <i class="bi bi-wallet2 text-primary me-2"></i>
                    Payroll Reports
                </h2>

                <p class="text-muted mb-0">
                    Generate payroll registers and payroll summaries
                    for released payroll periods.
                </p>
            </div>

            <a href="reports.php" class="btn btn-outline-secondary mt-3 mt-lg-0">
                <i class="bi bi-arrow-left me-1"></i>
                Back to Reports
            </a>
        </div>

        <!-- PERIOD FILTER -->
        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-funnel text-primary me-2"></i>
                Payroll Period Filter
            </div>

            <div class="card-body">

                <form method="GET" action="reports_payroll.php">

                    <div class="row g-3 align-items-end">

                        <div class="col-lg-9">

                            <label class="form-label fw-semibold">
                                Released Payroll Period
                            </label>

                            <select name="period_id"
                                    class="form-select"
                                    required>

                                <option value="">
                                    Select Payroll Period
                                </option>

                                <?php foreach ($periods as $period): ?>

                                    <option
                                        value="<?= (int)$period['payroll_period_id'] ?>"
                                        <?= $selectedPeriod == $period['payroll_period_id']
                                            ? 'selected'
                                            : '' ?>
                                    >

                                        <?= htmlspecialchars($period['period_name']) ?>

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
        <?php if ($selectedPeriod > 0): ?>

            <?php if ($selectedPeriodDetails): ?>

                <!-- REPORT HEADER -->
                <div class="card border-0 shadow-sm mb-4"
                     id="payrollReport">

                    <div class="card-body p-4">

                        <div class="text-center mb-4 report-header">

                            <h4 class="fw-bold mb-1">
                                MAPAG-AMPON PARISH
                            </h4>

                            <h5 class="fw-bold mb-2">
                                MULTI-PURPOSE COOPERATIVE
                            </h5>

                            <h5 class="fw-bold text-primary">
                                PAYROLL REGISTER
                            </h5>

                            <p class="text-muted mb-0">
                                <?= htmlspecialchars(
                                    $selectedPeriodDetails['period_name']
                                ) ?>
                            </p>

                        </div>

                        <hr>

                        <!-- PERIOD INFORMATION -->
                        <div class="row mb-4">

                            <div class="col-md-6 mb-2">

                                <small class="text-muted">
                                    Payroll Period
                                </small>

                                <div class="fw-bold">
                                    <?= htmlspecialchars(
                                        $selectedPeriodDetails['period_name']
                                    ) ?>
                                </div>

                            </div>

                            <div class="col-md-6 mb-2">

                                <small class="text-muted">
                                    Payment Date
                                </small>

                                <div class="fw-bold">

                                    <?= !empty($selectedPeriodDetails['payment_date'])
                                        ? date(
                                            'F d, Y',
                                            strtotime(
                                                $selectedPeriodDetails['payment_date']
                                            )
                                        )
                                        : 'N/A' ?>

                                </div>

                            </div>

                        </div>

                        <!-- SUMMARY CARDS -->
                        <div class="row g-3 mb-4">

                            <div class="col-md-4">

                                <div class="card border-0 bg-primary bg-opacity-10 h-100">

                                    <div class="card-body">

                                        <small class="text-muted">
                                            Employees Paid
                                        </small>

                                        <h3 class="fw-bold text-primary mb-0">
                                            <?= number_format($totalEmployees) ?>
                                        </h3>

                                    </div>

                                </div>

                            </div>

                            <div class="col-md-4">

                                <div class="card border-0 bg-success bg-opacity-10 h-100">

                                    <div class="card-body">

                                        <small class="text-muted">
                                            Total Gross Pay
                                        </small>

                                        <h3 class="fw-bold text-success mb-0">
                                            ₱<?= reportMoney($totalGross) ?>
                                        </h3>

                                        </div>

                                </div>

                            </div>

                            <div class="col-md-4">

                                <div class="card border-0 bg-danger bg-opacity-10 h-100">

                                    <div class="card-body">

                                        <small class="text-muted">
                                            Total Deductions
                                        </small>

                                        <h3 class="fw-bold text-danger mb-0">
                                            ₱<?= reportMoney($totalDeductions) ?>
                                        </h3>

                                    </div>

                                </div>

                            </div>

                        </div>

                        <!-- NET PAY SUMMARY -->
                        <div class="card border-success mb-4">

                            <div class="card-body">

                                <div class="d-flex justify-content-between
                                            align-items-center flex-wrap">

                                    <div>
                                        <small class="text-muted">
                                            TOTAL NET PAY
                                        </small>

                                        <h3 class="fw-bold text-success mb-0">
                                            ₱<?= reportMoney($totalNetPay) ?>
                                        </h3>
                                    </div>

                                </div>

                            </div>

                        </div>

                        <!-- PAYROLL REGISTER TABLE -->
                        <div class="mb-3">

                            <h5 class="fw-bold">
                                <i class="bi bi-table me-2"></i>
                                Payroll Register
                            </h5>

                        </div>

                        <div class="table-responsive">

                            <table class="table table-bordered table-hover align-middle">

                                <thead class="table-light">

                                    <tr>
                                        <th>#</th>
                                        <th>Employee Code</th>
                                        <th>Employee Name</th>
                                        <th>Position</th>
                                        <th>Department</th>
                                        <th class="text-end">Gross Pay</th>
                                        <th class="text-end">Deductions</th>
                                        <th class="text-end">Net Pay</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php if (!empty($payrollRecords)): ?>

                                        <?php foreach ($payrollRecords as $index => $record): ?>

                                            <tr>

                                                <td>
                                                    <?= $index + 1 ?>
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
                                                        $record['position'] ?? 'N/A'
                                                    ) ?>
                                                </td>

                                                <td>
                                                    <?= htmlspecialchars(
                                                        $record['department_name'] ?? 'N/A'
                                                    ) ?>
                                                </td>

                                                <td class="text-end">
                                                    ₱<?= reportMoney(
                                                        $record['gross_pay']
                                                    ) ?>
                                                </td>

                                                <td class="text-end text-danger">
                                                    ₱<?= reportMoney(
                                                        $record['total_deductions']
                                                    ) ?>
                                                </td>

                                                <td class="text-end fw-bold text-success">
                                                    ₱<?= reportMoney(
                                                        $record['net_pay']
                                                    ) ?>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <tr>
                                            <td colspan="8"
                                                class="text-center text-muted py-4">

                                                No released payroll records
                                                found for this period.

                                            </td>
                                        </tr>

                                    <?php endif; ?>

                                </tbody>

                                <?php if (!empty($payrollRecords)): ?>

                                    <tfoot class="table-light fw-bold">

                                        <tr>

                                            <td colspan="5"
                                                class="text-end">
                                                TOTAL
                                            </td>

                                            <td class="text-end">
                                                ₱<?= reportMoney($totalGross) ?>
                                            </td>

                                            <td class="text-end">
                                                ₱<?= reportMoney($totalDeductions) ?>
                                            </td>

                                            <td class="text-end text-success">
                                                ₱<?= reportMoney($totalNetPay) ?>
                                            </td>

                                        </tr>

                                    </tfoot>

                                <?php endif; ?>

                            </table>

                        </div>

                        <!-- PREPARED BY -->
                        <div class="prepared-by-section mt-4">

                            <p class="mb-5">Prepared by:</p>

                            <div class="prepared-signature-line"></div>

                            <strong>
                                <?= htmlspecialchars($generatedBy) ?>
                            </strong>

                            <p class="mb-0">Authorized System User</p>

                        </div>

                        <!-- REPORT ACTIONS -->
                        <div class="d-flex justify-content-end gap-2 flex-wrap mt-4 report-actions">

                            <button type="button"
                                    class="btn btn-primary"
                                    onclick="window.print()">

                                <i class="bi bi-printer me-1"></i>
                                Print Payroll Register

                            </button>

                        </div>

                    </div>

                </div>

            <?php else: ?>

                <div class="alert alert-warning">

                    <i class="bi bi-exclamation-triangle me-2"></i>

                    The selected payroll period was not found
                    or has not been released.

                </div>

            <?php endif; ?>

        <?php endif; ?>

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

    #payrollReport,
    #payrollReport * {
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

    #payrollReport {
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

    #payrollReport > .card-body {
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

    #payrollReport hr {
        margin: 8px 0 !important;
        border-top: 1px solid black !important;
    }

    /* PAYROLL PERIOD DETAILS */

    #payrollReport > .card-body > .row.mb-4 {
        margin-bottom: 8px !important;
    }

    #payrollReport small {
        font-size: 8pt !important;
    }

    #payrollReport .fw-bold {
        color: black !important;
    }

    /* SUMMARY CARDS - FORCE HORIZONTAL LAYOUT */

    #payrollReport .row.g-3.mb-4 {
        display: flex !important;
        flex-direction: row !important;
        flex-wrap: nowrap !important;
        gap: 5px !important;
        margin: 5px 0 8px !important;
    }

    #payrollReport .row.g-3.mb-4 > div {
        flex: 1 1 0 !important;
        width: 33.333% !important;
        max-width: 33.333% !important;
        padding: 0 !important;
    }

    #payrollReport .row.g-3.mb-4 .card {
        height: auto !important;
        margin: 0 !important;
        border: 1px solid #999 !important;
        border-radius: 0 !important;
        background: white !important;
    }

    #payrollReport .row.g-3.mb-4 .card-body {
        padding: 7px !important;
    }

    #payrollReport .row.g-3.mb-4 h3 {
        font-size: 12pt !important;
        margin: 3px 0 0 !important;
        font-weight: bold !important;
    }

    /* TOTAL NET PAY CARD */

    #payrollReport .card.border-success {
        margin: 5px 0 10px !important;
        border: 1px solid black !important;
        border-radius: 0 !important;
        background: white !important;
    }

    #payrollReport .card.border-success .card-body {
        padding: 8px !important;
    }

    #payrollReport .card.border-success h3 {
        font-size: 13pt !important;
        margin: 2px 0 0 !important;
    }

    /* TABLE HEADING */

    #payrollReport h5 {
        font-size: 11pt !important;
        font-weight: bold !important;
        margin: 8px 0 !important;
        color: black !important;
    }

    /* TABLE */

    .table-responsive {
        overflow: visible !important;
    }

    #payrollReport table {
        width: 100% !important;
        font-size: 8pt !important;
        border-collapse: collapse !important;
        margin-bottom: 0 !important;
    }

    #payrollReport table th,
    #payrollReport table td {
        padding: 4px 5px !important;
        border: 1px solid black !important;
        color: black !important;
        background: white !important;
        vertical-align: middle !important;
    }

    #payrollReport table th {
        font-weight: bold !important;
        text-align: center !important;
    }

    #payrollReport table td {
        font-weight: normal !important;
    }

    #payrollReport table tfoot td {
        font-weight: bold !important;
    }

    #payrollReport table thead {
        display: table-header-group !important;
    }

    #payrollReport table tr {
        page-break-inside: avoid !important;
    }

    /* REMOVE WEB DESIGN EFFECTS */

    #payrollReport .card {
        box-shadow: none !important;
    }

    #payrollReport .bg-primary,
    #payrollReport .bg-success,
    #payrollReport .bg-danger,
    #payrollReport .bg-opacity-10 {
        background: white !important;
    }

    #payrollReport .text-primary,
    #payrollReport .text-success,
    #payrollReport .text-danger,
    #payrollReport .text-muted {
        color: black !important;
    }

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

</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
