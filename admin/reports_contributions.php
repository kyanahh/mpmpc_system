<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Government Contributions';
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
   INITIALIZE TOTALS
========================================================= */

$contributionRecords = [];

$totalEmployees = 0;

$totalSSSEmployee = 0;
$totalSSSEmployer = 0;
$totalSSECEC = 0;

$totalPhilHealthEmployee = 0;
$totalPhilHealthEmployer = 0;

$totalPagibigEmployee = 0;
$totalPagibigEmployer = 0;

$totalEmployeeContributions = 0;
$totalEmployerContributions = 0;
$totalAllContributions = 0;

/* =========================================================
   FETCH CONTRIBUTION RECORDS
========================================================= */

/* =========================================================
   FETCH CONTRIBUTION RECORDS
========================================================= */

if ($selectedPeriod) {

    $query = "
        SELECT
            pr.payroll_id,
            pr.employee_id,
            pr.payroll_period_id,
            pr.payroll_status,

            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.suffix,
            e.position,

            d.department_name,

            COALESCE(psd.sss_employee_share, 0) AS sss_employee_share,
            COALESCE(psd.sss_employer_share, 0) AS sss_employer_share,
            COALESCE(psd.sss_employer_ec_share, 0) AS employer_ec_share,
            
            COALESCE(psd.philhealth_employee_share, 0) AS philhealth_employee_share,
            COALESCE(psd.philhealth_employer_share, 0) AS philhealth_employer_share,

            COALESCE(psd.pagibig_employee_share, 0) AS pagibig_employee_share,
            COALESCE(psd.pagibig_employer_share, 0) AS pagibig_employer_share

        FROM payroll_records AS pr

        INNER JOIN employees AS e
            ON e.employee_id = pr.employee_id

        LEFT JOIN departments AS d
            ON d.department_id = e.department_id

        LEFT JOIN mpmpc_system.payroll_statutory_deductions AS psd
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

            $contributionRecords[] = $row;

            $totalEmployees++;

            $totalSSSEmployee += (float)$row['sss_employee_share'];
            $totalSSSEmployer += (float)$row['sss_employer_share'];
            $totalSSECEC += (float)$row['employer_ec_share'];

            $totalPhilHealthEmployee +=
                (float)$row['philhealth_employee_share'];

            $totalPhilHealthEmployer +=
                (float)$row['philhealth_employer_share'];

            $totalPagibigEmployee +=
                (float)$row['pagibig_employee_share'];

            $totalPagibigEmployer +=
                (float)$row['pagibig_employer_share'];
        }

        $stmt->close();
    }
}

/* =========================================================
   COMPUTE CONTRIBUTION TOTALS
========================================================= */

$totalEmployeeContributions =
    $totalSSSEmployee
    + $totalPhilHealthEmployee
    + $totalPagibigEmployee;

$totalEmployerContributions =
    $totalSSSEmployer
    + $totalSSECEC
    + $totalPhilHealthEmployer
    + $totalPagibigEmployer;

$totalAllContributions =
    $totalEmployeeContributions
    + $totalEmployerContributions;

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

function contributionMoney($amount)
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

                    <i class="bi bi-bank text-primary me-2"></i>
                    Government Contributions

                </h2>

                <p class="text-muted mb-0">

                    Review employee and employer government contribution shares.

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
                Contribution Report Filter

            </div>

            <div class="card-body">

                <form method="GET"
                      action="reports_contributions.php">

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
             id="contributionReport">

            <div class="card-body p-4">

                <!-- PRINT BUTTON -->
                <div class="d-flex justify-content-end mb-3 report-actions">

                    <button type="button"
                            class="btn btn-primary"
                            onclick="window.print()">

                        <i class="bi bi-printer me-1"></i>
                        Print Contributions Report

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
                        GOVERNMENT CONTRIBUTIONS REPORT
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
                                    Employees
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
                                    Employee Shares
                                </small>

                                <h3 class="fw-bold text-success mb-0">

                                    ₱<?= contributionMoney(
                                        $totalEmployeeContributions
                                    ) ?>

                                </h3>

                            </div>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="card border-0 bg-info bg-opacity-10 h-100">

                            <div class="card-body">

                                <small class="text-muted">
                                    Employer Shares
                                </small>

                                <h3 class="fw-bold text-primary mb-0">

                                    ₱<?= contributionMoney(
                                        $totalEmployerContributions
                                    ) ?>

                                </h3>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- CONTRIBUTION SUMMARY -->
                <div class="table-responsive mb-4">

                    <table class="table table-bordered align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Contribution</th>
                                <th>Employee Share</th>
                                <th>Employer Share</th>
                                <th>Total</th>

                            </tr>

                        </thead>

                        <tbody>

                            <tr>

                                <td class="fw-semibold">
                                    SSS
                                </td>

                                <td class="text-end">
                                    ₱<?= contributionMoney(
                                        $totalSSSEmployee
                                    ) ?>
                                </td>

                                <td class="text-end">
                                    ₱<?= contributionMoney(
                                        $totalSSSEmployer
                                    ) ?>
                                </td>

                                <td class="text-end fw-bold">

                                    ₱<?= contributionMoney(
                                        $totalSSSEmployee
                                        + $totalSSSEmployer
                                    ) ?>

                                </td>

                            </tr>

                            <tr>

                                <td class="fw-semibold">
                                    Employer EC
                                </td>

                                <td class="text-end">
                                    ₱0.00
                                </td>

                                <td class="text-end">
                                    ₱<?= contributionMoney($totalSSECEC) ?>
                                </td>

                                <td class="text-end fw-bold">
                                    ₱<?= contributionMoney($totalSSECEC) ?>
                                </td>

                            </tr>

                            <tr>

                                <td class="fw-semibold">
                                    PhilHealth
                                </td>

                                <td class="text-end">
                                    ₱<?= contributionMoney(
                                        $totalPhilHealthEmployee
                                    ) ?>
                                </td>

                                <td class="text-end">
                                    ₱<?= contributionMoney(
                                        $totalPhilHealthEmployer
                                    ) ?>
                                </td>

                                <td class="text-end fw-bold">

                                    ₱<?= contributionMoney(
                                        $totalPhilHealthEmployee
                                        + $totalPhilHealthEmployer
                                    ) ?>

                                </td>

                            </tr>

                            <tr>

                                <td class="fw-semibold">
                                    Pag-IBIG
                                </td>

                                <td class="text-end">
                                    ₱<?= contributionMoney(
                                        $totalPagibigEmployee
                                    ) ?>
                                </td>

                                <td class="text-end">
                                    ₱<?= contributionMoney(
                                        $totalPagibigEmployer
                                    ) ?>
                                </td>

                                <td class="text-end fw-bold">

                                    ₱<?= contributionMoney(
                                        $totalPagibigEmployee
                                        + $totalPagibigEmployer
                                    ) ?>

                                </td>

                            </tr>

                        </tbody>

                        <tfoot class="table-light fw-bold">

                            <tr>

                                <td>
                                    TOTAL
                                </td>

                                <td class="text-end">

                                    ₱<?= contributionMoney(
                                        $totalEmployeeContributions
                                    ) ?>

                                </td>

                                <td class="text-end">

                                    ₱<?= contributionMoney(
                                        $totalEmployerContributions
                                    ) ?>

                                </td>

                                <td class="text-end">

                                    ₱<?= contributionMoney(
                                        $totalAllContributions
                                    ) ?>

                                </td>

                            </tr>

                        </tfoot>

                    </table>

                </div>

                <!-- TABLE HEADING -->
                <div class="mb-3">

                    <h5 class="fw-bold">

                        <i class="bi bi-table me-2"></i>
                        Employee Contribution Details

                    </h5>

                </div>

                <!-- CONTRIBUTION DETAILS -->
                <div class="table-responsive">

                    <table class="table table-bordered table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th rowspan="2">#</th>
                                <th rowspan="2">Employee Code</th>
                                <th rowspan="2">Employee Name</th>
                                <th rowspan="2">Department</th>

                                <th colspan="3">SSS</th>

                                <th colspan="2">PhilHealth</th>

                                <th colspan="2">Pag-IBIG</th>

                                <th rowspan="2">
                                    Employee Total
                                </th>

                                <th rowspan="2">
                                    Employer Total
                                </th>

                            </tr>

                            <tr>

                                <th>EE</th>
                                <th>ER</th>
                                <th>EC</th>

                                <th>EE</th>
                                <th>ER</th>

                                <th>EE</th>
                                <th>ER</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (!empty($contributionRecords)): ?>

                                <?php foreach (
                                    $contributionRecords
                                    as $index => $record
                                ): ?>

                                    <?php

                                    $employeeTotal =
                                        (float)$record['sss_employee_share']
                                        + (float)$record['philhealth_employee_share']
                                        + (float)$record['pagibig_employee_share'];

                                    $employerTotal =
                                        (float)$record['sss_employer_share']
                                        + (float)$record['employer_ec_share']
                                        + (float)$record['philhealth_employer_share']
                                        + (float)$record['pagibig_employer_share'];

                                    ?>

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

                                            <?= contributionMoney(
                                                $record['sss_employee_share']
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= contributionMoney(
                                                $record['sss_employer_share']
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= contributionMoney(
                                                $record['employer_ec_share']
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= contributionMoney(
                                                $record['philhealth_employee_share']
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= contributionMoney(
                                                $record['philhealth_employer_share']
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= contributionMoney(
                                                $record['pagibig_employee_share']
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= contributionMoney(
                                                $record['pagibig_employer_share']
                                            ) ?>

                                        </td>

                                        <td class="text-end fw-bold">

                                            <?= contributionMoney(
                                                $employeeTotal
                                            ) ?>

                                        </td>

                                        <td class="text-end fw-bold">

                                            <?= contributionMoney(
                                                $employerTotal
                                            ) ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="13"
                                        class="text-center text-muted py-4">

                                        No released contribution records
                                        found for this payroll period.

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
        font-size: 8pt !important;
        background: white !important;
    }

    body * {
        visibility: hidden !important;
    }

    #contributionReport,
    #contributionReport * {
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

    #contributionReport {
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

    #contributionReport > .card-body {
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

    #contributionReport hr {
        margin: 8px 0 !important;
        border-top: 1px solid black !important;
    }

    /* REPORT INFORMATION */

    #contributionReport > .card-body > .row.mb-4 {
        margin-bottom: 8px !important;
    }

    #contributionReport small {
        font-size: 8pt !important;
    }

    /* SUMMARY CARDS */

    #contributionReport .row.g-3.mb-4 {
        display: flex !important;
        flex-direction: row !important;
        flex-wrap: nowrap !important;
        gap: 5px !important;
        margin: 5px 0 8px !important;
    }

    #contributionReport .row.g-3.mb-4 > div {
        flex: 1 1 0 !important;
        width: 33.333% !important;
        max-width: 33.333% !important;
        padding: 0 !important;
    }

    #contributionReport .row.g-3.mb-4 .card {
        height: auto !important;
        margin: 0 !important;
        border: 1px solid #999 !important;
        border-radius: 0 !important;
        background: white !important;
    }

    #contributionReport .row.g-3.mb-4 .card-body {
        padding: 7px !important;
    }

    #contributionReport .row.g-3.mb-4 h3 {
        font-size: 12pt !important;
        margin: 3px 0 0 !important;
        font-weight: bold !important;
    }

    /* TABLE */

    .table-responsive {
        overflow: visible !important;
    }

    #contributionReport table {
        width: 100% !important;
        font-size: 7pt !important;
        border-collapse: collapse !important;
        margin-bottom: 0 !important;
    }

    #contributionReport table th,
    #contributionReport table td {
        padding: 3px 4px !important;
        border: 1px solid black !important;
        color: black !important;
        background: white !important;
        vertical-align: middle !important;
    }

    #contributionReport table th {
        font-weight: bold !important;
        text-align: center !important;
    }

    #contributionReport table thead {
        display: table-header-group !important;
    }

    #contributionReport table tr {
        page-break-inside: avoid !important;
    }

    #contributionReport table tfoot td {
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

    #contributionReport .card {
        box-shadow: none !important;
    }

    #contributionReport .bg-primary,
    #contributionReport .bg-success,
    #contributionReport .bg-danger,
    #contributionReport .bg-info,
    #contributionReport .bg-opacity-10 {
        background: white !important;
    }

    #contributionReport .text-primary,
    #contributionReport .text-success,
    #contributionReport .text-danger,
    #contributionReport .text-muted {
        color: black !important;
    }

}

</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>