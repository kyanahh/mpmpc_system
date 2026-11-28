<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Deduction Reports';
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

$periodId = isset($_GET['period_id'])
    ? (int)$_GET['period_id']
    : 0;

if ($periodId <= 0 && !empty($periods)) {
    $periodId = (int)$periods[0]['payroll_period_id'];
}

$selectedPeriod = null;

foreach ($periods as $period) {
    if ((int)$period['payroll_period_id'] === $periodId) {
        $selectedPeriod = $period;
        break;
    }
}

/* =========================================================
   FETCH DEDUCTION REPORT
========================================================= */

$deductionRecords = [];

$totalEmployees = 0;
$totalSSS = 0;
$totalPhilHealth = 0;
$totalPagibig = 0;
$totalBIR = 0;
$totalOtherDeductions = 0;
$totalDeductions = 0;
$totalGrossPay = 0;
$totalNetPay = 0;

if ($selectedPeriod) {

    $query = "
        SELECT

            pr.payroll_id,
            pr.employee_id,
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

            d.department_name,

            COALESCE(psd.sss_employee_share, 0) AS sss_employee_share,
            COALESCE(psd.philhealth_employee_share, 0) AS philhealth_employee_share,
            COALESCE(psd.pagibig_employee_share, 0) AS pagibig_employee_share,
            COALESCE(psd.bir_withholding_tax, 0) AS bir_withholding_tax,

            COALESCE(psd.total_employee_deductions, 0)
                AS statutory_employee_deductions

        FROM payroll_records pr

        INNER JOIN employees e
            ON e.employee_id = pr.employee_id

        LEFT JOIN departments d
            ON d.department_id = e.department_id

        LEFT JOIN payroll_statutory_deductions psd
            ON psd.payroll_id = pr.payroll_id

        WHERE pr.payroll_period_id = ?
          AND pr.payroll_status = 'Released'

        ORDER BY e.last_name ASC, e.first_name ASC
    ";

    $stmt = $conn->prepare($query);

    if ($stmt) {

        $stmt->bind_param("i", $periodId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            /* Other deductions are the remaining deductions */
            $otherDeductions = max(
                0,
                (float)$row['total_deductions']
                - (float)$row['statutory_employee_deductions']
            );

            $row['other_deductions'] = $otherDeductions;

            $deductionRecords[] = $row;

            $totalEmployees++;

            $totalSSS += (float)$row['sss_employee_share'];
            $totalPhilHealth += (float)$row['philhealth_employee_share'];
            $totalPagibig += (float)$row['pagibig_employee_share'];
            $totalBIR += (float)$row['bir_withholding_tax'];
            $totalOtherDeductions += $otherDeductions;

            $totalDeductions += (float)$row['total_deductions'];
            $totalGrossPay += (float)$row['gross_pay'];
            $totalNetPay += (float)$row['net_pay'];
        }

        $stmt->close();
    }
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

/* =========================================================
   HELPER
========================================================= */

function deductionMoney($amount)
{
    return number_format((float)$amount, 2);
}

include '../includes/header.php';
include '../includes/sidebar.php';
?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

        <!-- PAGE HEADER -->
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">

            <div>

                <h2 class="fw-bold mb-1">
                    <i class="bi bi-cash-stack text-primary me-2"></i>
                    Deduction Reports
                </h2>

                <p class="text-muted mb-0">
                    Review employee payroll deductions for released payroll periods.
                </p>

            </div>

            <a href="reports.php"
               class="btn btn-outline-secondary mt-3 mt-lg-0">

                <i class="bi bi-arrow-left me-1"></i>
                Back to Reports

            </a>

        </div>

        <!-- FILTER -->
        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-funnel text-primary me-2"></i>
                Deduction Report Filter

            </div>

            <div class="card-body">

                <form method="GET"
                      action="reports_deductions.php">

                    <div class="row g-3 align-items-end">

                        <div class="col-lg-9">

                            <label class="form-label fw-semibold">
                                Payroll Period
                            </label>

                            <select name="period_id"
                                    class="form-select"
                                    required>

                                <?php foreach ($periods as $period): ?>

                                    <option
                                        value="<?= (int)$period['payroll_period_id'] ?>"
                                        <?= $periodId == $period['payroll_period_id']
                                            ? 'selected'
                                            : '' ?>>

                                        <?= htmlspecialchars(
                                            $period['period_name']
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

        <!-- REPORT -->
        <div class="card border-0 shadow-sm"
             id="deductionReport">

            <div class="card-body p-4">

                <!-- REPORT ACTION -->
                <div class="d-flex justify-content-end mb-3 report-actions">

                    <button type="button"
                            class="btn btn-primary"
                            onclick="window.print()">

                        <i class="bi bi-printer me-1"></i>
                        Print Deduction Report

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
                        EMPLOYEE DEDUCTION REPORT
                    </h5>

                    <?php if ($selectedPeriod): ?>

                        <p class="text-muted mb-0">
                            <?= htmlspecialchars(
                                $selectedPeriod['period_name']
                            ) ?>
                        </p>

                    <?php endif; ?>

                </div>

                <hr>

                <!-- REPORT INFORMATION -->
                <?php if ($selectedPeriod): ?>

                    <div class="row mb-4">

                        <div class="col-md-6 mb-2">

                            <small class="text-muted">
                                Payroll Period
                            </small>

                            <div class="fw-bold">

                                <?= htmlspecialchars(
                                    $selectedPeriod['period_name']
                                ) ?>

                            </div>

                        </div>

                        <div class="col-md-6 mb-2">

                            <small class="text-muted">
                                Payment Date
                            </small>

                            <div class="fw-bold">

                                <?= !empty($selectedPeriod['payment_date'])
                                    ? date(
                                        'F d, Y',
                                        strtotime(
                                            $selectedPeriod['payment_date']
                                        )
                                    )
                                    : 'N/A' ?>

                            </div>

                        </div>

                    </div>

                <?php endif; ?>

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

                        <div class="card border-0 bg-danger bg-opacity-10 h-100">

                            <div class="card-body">

                                <small class="text-muted">
                                    Total Deductions
                                </small>

                                <h3 class="fw-bold text-danger mb-0">
                                    ₱<?= deductionMoney($totalDeductions) ?>
                                </h3>

                            </div>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="card border-0 bg-success bg-opacity-10 h-100">

                            <div class="card-body">

                                <small class="text-muted">
                                    Total Net Pay
                                </small>

                                <h3 class="fw-bold text-success mb-0">
                                    ₱<?= deductionMoney($totalNetPay) ?>
                                </h3>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- DEDUCTION SUMMARY -->
                <div class="table-responsive mb-4">

                    <table class="table table-bordered align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>SSS</th>
                                <th>PhilHealth</th>
                                <th>Pag-IBIG</th>
                                <th>BIR</th>
                                <th>Other Deductions</th>

                            </tr>

                        </thead>

                        <tbody>

                            <tr>

                                <td>
                                    ₱<?= deductionMoney($totalSSS) ?>
                                </td>

                                <td>
                                    ₱<?= deductionMoney($totalPhilHealth) ?>
                                </td>

                                <td>
                                    ₱<?= deductionMoney($totalPagibig) ?>
                                </td>

                                <td>
                                    ₱<?= deductionMoney($totalBIR) ?>
                                </td>

                                <td>
                                    ₱<?= deductionMoney($totalOtherDeductions) ?>
                                </td>

                            </tr>

                        </tbody>

                    </table>

                </div>

                <!-- TABLE HEADING -->
                <div class="mb-3">

                    <h5 class="fw-bold">
                        <i class="bi bi-table me-2"></i>
                        Employee Deduction Details
                    </h5>

                </div>

                <!-- DEDUCTION TABLE -->
                <div class="table-responsive">

                    <table class="table table-bordered table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>#</th>
                                <th>Employee Code</th>
                                <th>Employee Name</th>
                                <th>Department</th>
                                <th>Gross Pay</th>
                                <th>SSS</th>
                                <th>PhilHealth</th>
                                <th>Pag-IBIG</th>
                                <th>BIR</th>
                                <th>Other</th>
                                <th>Total Deductions</th>
                                <th>Net Pay</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (!empty($deductionRecords)): ?>

                                <?php foreach ($deductionRecords as $index => $record): ?>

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
                                                $record['department_name']
                                                ?? 'N/A'
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            ₱<?= deductionMoney(
                                                $record['gross_pay']
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            ₱<?= deductionMoney(
                                                $record['sss_employee_share']
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            ₱<?= deductionMoney(
                                                $record['philhealth_employee_share']
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            ₱<?= deductionMoney(
                                                $record['pagibig_employee_share']
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            ₱<?= deductionMoney(
                                                $record['bir_withholding_tax']
                                            ) ?>
                                        </td>

                                        <td class="text-end">
                                            ₱<?= deductionMoney(
                                                $record['other_deductions']
                                            ) ?>
                                        </td>

                                        <td class="text-end fw-bold">
                                            ₱<?= deductionMoney(
                                                $record['total_deductions']
                                            ) ?>
                                        </td>

                                        <td class="text-end text-success fw-bold">
                                            ₱<?= deductionMoney(
                                                $record['net_pay']
                                            ) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="12"
                                        class="text-center text-muted py-4">

                                        No released payroll deduction records
                                        found for this payroll period.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                        <?php if (!empty($deductionRecords)): ?>

                            <tfoot class="table-light fw-bold">

                                <tr>

                                    <td colspan="4"
                                        class="text-end">
                                        TOTAL
                                    </td>

                                    <td class="text-end">
                                        ₱<?= deductionMoney($totalGrossPay) ?>
                                    </td>

                                    <td class="text-end">
                                        ₱<?= deductionMoney($totalSSS) ?>
                                    </td>

                                    <td class="text-end">
                                        ₱<?= deductionMoney($totalPhilHealth) ?>
                                    </td>

                                    <td class="text-end">
                                        ₱<?= deductionMoney($totalPagibig) ?>
                                    </td>

                                    <td class="text-end">
                                        ₱<?= deductionMoney($totalBIR) ?>
                                    </td>

                                    <td class="text-end">
                                        ₱<?= deductionMoney(
                                            $totalOtherDeductions
                                        ) ?>
                                    </td>

                                    <td class="text-end">
                                        ₱<?= deductionMoney($totalDeductions) ?>
                                    </td>

                                    <td class="text-end">
                                        ₱<?= deductionMoney($totalNetPay) ?>
                                    </td>

                                </tr>

                            </tfoot>

                        <?php endif; ?>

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
        font-size: 8pt !important;
        background: white !important;
    }

    body * {
        visibility: hidden !important;
    }

    #deductionReport,
    #deductionReport * {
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

    #deductionReport {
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

    #deductionReport > .card-body {
        padding: 0 !important;
    }

    /* HEADER */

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

    #deductionReport hr {
        margin: 8px 0 !important;
        border-top: 1px solid black !important;
    }

    /* REPORT DETAILS */

    #deductionReport > .card-body > .row.mb-4 {
        margin-bottom: 8px !important;
    }

    #deductionReport small {
        font-size: 8pt !important;
    }

    /* SUMMARY CARDS */

    #deductionReport .row.g-3.mb-4 {
        display: flex !important;
        flex-direction: row !important;
        flex-wrap: nowrap !important;
        gap: 5px !important;
        margin: 5px 0 8px !important;
    }

    #deductionReport .row.g-3.mb-4 > div {
        flex: 1 1 0 !important;
        width: 33.333% !important;
        max-width: 33.333% !important;
        padding: 0 !important;
    }

    #deductionReport .row.g-3.mb-4 .card {
        height: auto !important;
        margin: 0 !important;
        border: 1px solid #999 !important;
        border-radius: 0 !important;
        background: white !important;
    }

    #deductionReport .row.g-3.mb-4 .card-body {
        padding: 7px !important;
    }

    #deductionReport .row.g-3.mb-4 h3 {
        font-size: 12pt !important;
        margin: 3px 0 0 !important;
        font-weight: bold !important;
    }

    /* TABLE */

    .table-responsive {
        overflow: visible !important;
    }

    #deductionReport table {
        width: 100% !important;
        font-size: 7pt !important;
        border-collapse: collapse !important;
        margin-bottom: 0 !important;
    }

    #deductionReport table th,
    #deductionReport table td {
        padding: 3px 4px !important;
        border: 1px solid black !important;
        color: black !important;
        background: white !important;
        vertical-align: middle !important;
    }

    #deductionReport table th {
        font-weight: bold !important;
        text-align: center !important;
    }

    #deductionReport table thead {
        display: table-header-group !important;
    }

    #deductionReport table tr {
        page-break-inside: avoid !important;
    }

    #deductionReport table tfoot td {
        font-weight: bold !important;
    }

    /* PREPARED BY */

    .prepared-by-section {
        display: block !important;
        margin-top: 25px !important;
        page-break-inside: avoid !important;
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
        color: black !important;
    }

    /* REMOVE WEB CARD EFFECTS */

    #deductionReport .card {
        box-shadow: none !important;
    }

    #deductionReport .bg-primary,
    #deductionReport .bg-success,
    #deductionReport .bg-danger,
    #deductionReport .bg-opacity-10 {
        background: white !important;
    }

    #deductionReport .text-primary,
    #deductionReport .text-success,
    #deductionReport .text-danger,
    #deductionReport .text-muted {
        color: black !important;
    }

}

</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>