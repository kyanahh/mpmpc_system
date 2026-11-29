
<?php
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'Payroll Reports';
$currentPage = 'payroll_reports';

date_default_timezone_set('Asia/Manila');

// ======================================================
// HELPERS
// ======================================================

function prpt_e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function prpt_money($value): string {
    return '₱' . number_format((float)$value, 2);
}

// ======================================================
// SESSION
// ======================================================

$userId = (int)(
    $_SESSION['user_id']
    ?? $_SESSION['employee_id']
    ?? $_SESSION['id']
    ?? 0
);

if (!$userId) {
    header('Location: ../login.php');
    exit;
}

// ======================================================
// PAYROLL PERIODS
// ======================================================

$periods = [];

$periodQuery = $conn->query("
    SELECT
        payroll_period_id,
        period_name,
        start_date,
        end_date,
        payroll_status
    FROM payroll_periods
    ORDER BY start_date DESC
");

if ($periodQuery) {
    while ($row = $periodQuery->fetch_assoc()) {
        $periods[] = $row;
    }
}

// ======================================================
// SELECTED PERIOD
// ======================================================

$selectedPeriodId = (int)(
    $_GET['period_id'] ?? 0
);

$selectedPeriod = null;

foreach ($periods as $period) {

    if (
        (int)$period['payroll_period_id']
        === $selectedPeriodId
    ) {
        $selectedPeriod = $period;
        break;
    }
}

// ======================================================
// REPORT DATA
// ======================================================

$records = [];

$totalEmployees = 0;
$totalGrossPay = 0;
$totalDeductions = 0;
$totalNetPay = 0;

$totalSSSEmployee = 0;
$totalSSSEmployer = 0;
$totalSSSEC = 0;

$totalPhilHealthEmployee = 0;
$totalPhilHealthEmployer = 0;

$totalPagibigEmployee = 0;
$totalPagibigEmployer = 0;

$totalBIR = 0;
$totalEmployerContributions = 0;

$statusCounts = [
    'Draft' => 0,
    'Reviewed' => 0,
    'Approved' => 0,
    'Released' => 0,
    'Rejected' => 0
];

// ======================================================
// LOAD REPORT
// ======================================================

if ($selectedPeriodId > 0) {

    $stmt = $conn->prepare("
        SELECT
            pr.payroll_id,
            pr.employee_id,
            pr.payroll_period_id,
            pr.salary_type,
            pr.basic_salary,
            pr.days_worked,
            pr.hours_worked,
            pr.overtime_hours,
            pr.late_minutes,
            pr.undertime_minutes,
            pr.gross_pay,
            pr.total_deductions,
            pr.net_pay,
            pr.payroll_status,

            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.position,

            sd.sss_employee_share,
            sd.sss_employer_share,
            sd.sss_employer_ec_share,

            sd.philhealth_employee_share,
            sd.philhealth_employer_share,

            sd.pagibig_employee_share,
            sd.pagibig_employer_share,

            sd.bir_withholding_tax,
            sd.total_employer_contributions

        FROM payroll_records pr

        INNER JOIN employees e
            ON e.employee_id = pr.employee_id

        LEFT JOIN payroll_statutory_deductions sd
            ON sd.payroll_id = pr.payroll_id

        WHERE pr.payroll_period_id = ?

        ORDER BY
            e.last_name,
            e.first_name
    ");

    if ($stmt) {

        $stmt->bind_param(
            'i',
            $selectedPeriodId
        );

        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            $records[] = $row;

            $totalEmployees++;

            $totalGrossPay += (float)$row['gross_pay'];
            $totalDeductions += (float)$row['total_deductions'];
            $totalNetPay += (float)$row['net_pay'];

            $totalSSSEmployee +=
                (float)($row['sss_employee_share'] ?? 0);

            $totalSSSEmployer +=
                (float)($row['sss_employer_share'] ?? 0);

            $totalSSSEC +=
                (float)($row['sss_employer_ec_share'] ?? 0);

            $totalPhilHealthEmployee +=
                (float)($row['philhealth_employee_share'] ?? 0);

            $totalPhilHealthEmployer +=
                (float)($row['philhealth_employer_share'] ?? 0);

            $totalPagibigEmployee +=
                (float)($row['pagibig_employee_share'] ?? 0);

            $totalPagibigEmployer +=
                (float)($row['pagibig_employer_share'] ?? 0);

            $totalBIR +=
                (float)($row['bir_withholding_tax'] ?? 0);

            $totalEmployerContributions +=
                (float)($row['total_employer_contributions'] ?? 0);

            $status = $row['payroll_status'];

            if (isset($statusCounts[$status])) {
                $statusCounts[$status]++;
            }
        }

        $stmt->close();
    }
}

// ======================================================
// REPORT TOTALS
// ======================================================

$totalEmployeeStatutory =
    $totalSSSEmployee
    + $totalPhilHealthEmployee
    + $totalPagibigEmployee;

$totalEmployerStatutory =
    $totalSSSEmployer
    + $totalSSSEC
    + $totalPhilHealthEmployer
    + $totalPagibigEmployer;

$totalCombinedContributions =
    $totalEmployerStatutory
    + $totalEmployeeStatutory;

// ======================================================
// PAGE
// ======================================================

require_once 'includes/layout_header.php';
?>

<div class="container-fluid">

    <!-- HEADER -->

    <div class="mb-4">

        <h2 class="fw-bold mb-1">

            <i class="bi bi-bar-chart-line text-primary me-2"></i>
            Payroll Reports

        </h2>

        <p class="text-muted mb-0">

            Payroll summaries, statutory contributions,
            employee payroll records and reporting.

        </p>

    </div>

    <!-- FILTER -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <form method="GET">

                <div class="row g-3 align-items-end">

                    <div class="col-md-9">

                        <label class="form-label fw-semibold">
                            Payroll Period
                        </label>

                        <select name="period_id"
                                class="form-select"
                                required>

                            <option value="">
                                Select Payroll Period
                            </option>

                            <?php foreach ($periods as $period): ?>

                                <?php

                                $periodLabel =
                                    $period['period_name']
                                    ?: date(
                                        'F d, Y',
                                        strtotime($period['start_date'])
                                    )
                                    . ' - '
                                    . date(
                                        'F d, Y',
                                        strtotime($period['end_date'])
                                    );

                                ?>

                                <option value="<?php
                                    echo (int)$period['payroll_period_id'];
                                ?>"
                                    <?php
                                    echo $selectedPeriodId
                                        === (int)$period['payroll_period_id']
                                        ? 'selected'
                                        : '';
                                    ?>>

                                    <?php echo prpt_e($periodLabel); ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3">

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

    <?php if ($selectedPeriod): ?>

        <?php

        $periodLabel =
            $selectedPeriod['period_name']
            ?: date(
                'F d, Y',
                strtotime($selectedPeriod['start_date'])
            )
            . ' - '
            . date(
                'F d, Y',
                strtotime($selectedPeriod['end_date'])
            );

        ?>

        <!-- REPORT HEADER -->

        <div class="card border-0 shadow-sm mb-4"
             id="printReportHeader">

            <div class="card-body">

                <div class="d-flex justify-content-between
                            align-items-center flex-wrap gap-3">

                    <div>

                        <h4 class="fw-bold mb-1">
                            Payroll Report
                        </h4>

                        <h5 class="text-primary mb-1">
                            <?php echo prpt_e($periodLabel); ?>
                        </h5>

                        <small class="text-muted">

                            Period:
                            <?php
                            echo date(
                                'F d, Y',
                                strtotime($selectedPeriod['start_date'])
                            );
                            ?>
                            -
                            <?php
                            echo date(
                                'F d, Y',
                                strtotime($selectedPeriod['end_date'])
                            );
                            ?>

                        </small>

                    </div>

                    <button type="button"
                            class="btn btn-outline-dark"
                            onclick="window.print()">

                        <i class="bi bi-printer me-1"></i>
                        Print Report

                    </button>

                </div>

            </div>

        </div>

        <!-- SUMMARY -->

        <div class="row g-3 mb-4">

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Employees
                        </small>

                        <h3 class="fw-bold mb-0">
                            <?php echo $totalEmployees; ?>
                        </h3>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Gross Pay
                        </small>

                        <h4 class="fw-bold text-success mb-0">
                            <?php
                            echo prpt_money($totalGrossPay);
                            ?>
                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Deductions
                        </small>

                        <h4 class="fw-bold text-danger mb-0">
                            <?php
                            echo prpt_money($totalDeductions);
                            ?>
                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Net Pay
                        </small>

                        <h4 class="fw-bold text-primary mb-0">
                            <?php
                            echo prpt_money($totalNetPay);
                            ?>
                        </h4>

                    </div>

                </div>

            </div>

        </div>

        <!-- STATUS SUMMARY -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white">

                <h5 class="fw-bold mb-0">
                    Payroll Status Summary
                </h5>

            </div>

            <div class="card-body">

                <div class="row g-3">

                    <?php foreach ($statusCounts as $status => $count): ?>

                        <div class="col-md-2">

                            <div class="border rounded p-3">

                                <small class="text-muted">
                                    <?php echo prpt_e($status); ?>
                                </small>

                                <h4 class="fw-bold mb-0">
                                    <?php echo $count; ?>
                                </h4>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </div>

        </div>

        <!-- STATUTORY SUMMARY -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white">

                <h5 class="fw-bold mb-0">

                    <i class="bi bi-bank text-primary me-2"></i>
                    Statutory Contribution Summary

                </h5>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Contribution</th>
                                <th class="text-end">
                                    Employee Share
                                </th>
                                <th class="text-end">
                                    Employer Share
                                </th>
                                <th class="text-end">
                                    Combined
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                            <tr>

                                <th>SSS</th>

                                <td class="text-end">
                                    <?php
                                    echo prpt_money(
                                        $totalSSSEmployee
                                    );
                                    ?>
                                </td>

                                <td class="text-end">
                                    <?php
                                    echo prpt_money(
                                        $totalSSSEmployer
                                        + $totalSSSEC
                                    );
                                    ?>
                                </td>

                                <td class="text-end fw-bold">
                                    <?php
                                    echo prpt_money(
                                        $totalSSSEmployee
                                        + $totalSSSEmployer
                                        + $totalSSSEC
                                    );
                                    ?>
                                </td>

                            </tr>

                            <tr>

                                <th>PhilHealth</th>

                                <td class="text-end">
                                    <?php
                                    echo prpt_money(
                                        $totalPhilHealthEmployee
                                    );
                                    ?>
                                </td>

                                <td class="text-end">
                                    <?php
                                    echo prpt_money(
                                        $totalPhilHealthEmployer
                                    );
                                    ?>
                                </td>

                                <td class="text-end fw-bold">
                                    <?php
                                    echo prpt_money(
                                        $totalPhilHealthEmployee
                                        + $totalPhilHealthEmployer
                                    );
                                    ?>
                                </td>

                            </tr>

                            <tr>

                                <th>Pag-IBIG</th>

                                <td class="text-end">
                                    <?php
                                    echo prpt_money(
                                        $totalPagibigEmployee
                                    );
                                    ?>
                                </td>

                                <td class="text-end">
                                    <?php
                                    echo prpt_money(
                                        $totalPagibigEmployer
                                    );
                                    ?>
                                </td>

                                <td class="text-end fw-bold">
                                    <?php
                                    echo prpt_money(
                                        $totalPagibigEmployee
                                        + $totalPagibigEmployer
                                    );
                                    ?>
                                </td>

                            </tr>

                            <tr class="table-warning">

                                <th>BIR Withholding Tax</th>

                                <td class="text-end">
                                    <?php
                                    echo prpt_money($totalBIR);
                                    ?>
                                </td>

                                <td class="text-end">
                                    —
                                </td>

                                <td class="text-end fw-bold">
                                    <?php
                                    echo prpt_money($totalBIR);
                                    ?>
                                </td>

                            </tr>

                        </tbody>

                        <tfoot class="table-light">

                            <tr>

                                <th>
                                    Employee Contributions
                                </th>

                                <th colspan="3"
                                    class="text-end fw-bold">

                                    <?php
                                    echo prpt_money(
                                        $totalEmployeeStatutory
                                    );
                                    ?>

                                </th>

                            </tr>

                            <tr>

                                <th>
                                    Employer Contributions
                                </th>

                                <th colspan="3"
                                    class="text-end fw-bold">

                                    <?php
                                    echo prpt_money(
                                        $totalEmployerStatutory
                                    );
                                    ?>

                                </th>

                            </tr>

                        </tfoot>

                    </table>

                </div>

            </div>

        </div>

        <!-- EMPLOYEE PAYROLL REPORT -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white">

                <h5 class="fw-bold mb-0">

                    <i class="bi bi-people text-primary me-2"></i>
                    Employee Payroll Report

                </h5>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered table-hover
                                  align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Employee Code</th>
                                <th>Employee Name</th>
                                <th>Position</th>
                                <th>Salary Type</th>
                                <th>Gross Pay</th>
                                <th>Deductions</th>
                                <th>Net Pay</th>
                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($records)): ?>

                                <tr>

                                    <td colspan="8"
                                        class="text-center text-muted py-5">

                                        No payroll records found.

                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php foreach ($records as $row): ?>

                                    <?php

                                    $employeeName = trim(
                                        $row['first_name']
                                        . ' '
                                        . ($row['middle_name'] ?? '')
                                        . ' '
                                        . $row['last_name']
                                    );

                                    ?>

                                    <tr>

                                        <td>
                                            <?php
                                            echo prpt_e(
                                                $row['employee_code']
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo prpt_e(
                                                $employeeName
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo prpt_e(
                                                $row['position']
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo prpt_e(
                                                $row['salary_type']
                                            );
                                            ?>
                                        </td>

                                        <td class="text-end">

                                            <?php
                                            echo prpt_money(
                                                $row['gross_pay']
                                            );
                                            ?>

                                        </td>

                                        <td class="text-end text-danger">

                                            <?php
                                            echo prpt_money(
                                                $row['total_deductions']
                                            );
                                            ?>

                                        </td>

                                        <td class="text-end fw-bold text-success">

                                            <?php
                                            echo prpt_money(
                                                $row['net_pay']
                                            );
                                            ?>

                                        </td>

                                        <td>

                                            <span class="badge bg-secondary">

                                                <?php
                                                echo prpt_e(
                                                    $row['payroll_status']
                                                );
                                                ?>

                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                        <tfoot class="table-light">

                            <tr>

                                <th colspan="4">
                                    TOTAL
                                </th>

                                <th class="text-end">
                                    <?php
                                    echo prpt_money(
                                        $totalGrossPay
                                    );
                                    ?>
                                </th>

                                <th class="text-end text-danger">
                                    <?php
                                    echo prpt_money(
                                        $totalDeductions
                                    );
                                    ?>
                                </th>

                                <th class="text-end text-success">
                                    <?php
                                    echo prpt_money(
                                        $totalNetPay
                                    );
                                    ?>
                                </th>

                                <th></th>

                            </tr>

                        </tfoot>

                    </table>

                </div>

            </div>

        </div>

    <?php endif; ?>

</div>


<style>
/* =====================================================
   PAYROLL REPORT - PRINT LAYOUT
   ===================================================== */

@media print {

    /* A4 Landscape paper setup */
    @page {
        size: A4 landscape;
        margin: 10mm;
    }

    html,
    body {
        width: 100% !important;
        height: auto !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #ffffff !important;
        color: #000000 !important;
        font-family: Arial, Helvetica, sans-serif !important;
        font-size: 9pt !important;
    }

    /* Remove dashboard interface */
    .sidebar,
    .navbar,
    nav,
    header:not(#printReportHeader),
    footer,
    .btn,
    button,
    form,
    .no-print,
    .sidebar-wrapper,
    .main-sidebar,
    .topbar,
    .breadcrumb,
    .dropdown,
    .modal,
    [class*="sidebar"],
    [class*="navbar"] {
        display: none !important;
    }

    /* Main report container */
    .container-fluid,
    .container,
    main,
    .content-wrapper,
    .main-content {
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: visible !important;
    }

    /* Remove dashboard card appearance */
    .card {
        border: none !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        background: #ffffff !important;
        margin-bottom: 10px !important;
        break-inside: auto !important;
        page-break-inside: auto !important;
    }

    .card-header {
        background: #ffffff !important;
        border-bottom: 1px solid #000000 !important;
        padding: 5px 0 !important;
    }

    .card-body {
        padding: 5px 0 !important;
    }

    /* Report title */
    #printReportHeader {
        display: block !important;
        border-bottom: 1px solid #000000 !important;
        margin-bottom: 12px !important;
    }

    #printReportHeader h4,
    #printReportHeader h5 {
        color: #000000 !important;
        margin-bottom: 3px !important;
    }

    #printReportHeader small {
        color: #000000 !important;
    }

    /* Compact summary cards */
    .row {
        display: flex !important;
        flex-wrap: wrap !important;
        margin-left: 0 !important;
        margin-right: 0 !important;
    }

    .col-md-3,
    .col-md-2 {
        padding: 4px !important;
    }

    .col-md-3 {
        width: 25% !important;
    }

    .col-md-2 {
        width: 16.666667% !important;
    }

    /* Summary cards should not look like dashboard widgets */
    .card .card-body h3,
    .card .card-body h4 {
        font-size: 12pt !important;
        margin: 3px 0 !important;
    }

    .card .card-body small {
        font-size: 8pt !important;
    }

    /* Tables */
    table {
        width: 100% !important;
        border-collapse: collapse !important;
        table-layout: auto !important;
        font-size: 8pt !important;
        margin-bottom: 8px !important;
    }

    th,
    td {
        border: 1px solid #000000 !important;
        padding: 4px 5px !important;
        color: #000000 !important;
        background: #ffffff !important;
        vertical-align: middle !important;
        word-wrap: break-word !important;
    }

    th {
        font-weight: bold !important;
        text-align: left !important;
    }

    thead {
        display: table-header-group !important;
    }

    tfoot {
        display: table-footer-group !important;
    }

    tr {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    /* Preserve readable numeric columns */
    .text-end {
        text-align: right !important;
    }

    .text-center {
        text-align: center !important;
    }

    /* Remove Bootstrap colored backgrounds */
    .table-light,
    .table-warning,
    .table-success,
    .table-danger,
    .bg-light,
    .bg-white {
        background: #ffffff !important;
    }

    /* Remove colored text for professional printing */
    .text-primary,
    .text-success,
    .text-danger,
    .text-warning,
    .text-muted {
        color: #000000 !important;
    }

    /* Status badges */
    .badge {
        background: transparent !important;
        color: #000000 !important;
        border: 1px solid #000000 !important;
        font-size: 7pt !important;
        padding: 2px 4px !important;
    }

    /* Prevent responsive tables from clipping */
    .table-responsive {
        overflow: visible !important;
        width: 100% !important;
    }

    /* Report section headings */
    h2,
    h3,
    h4,
    h5 {
        color: #000000 !important;
        font-size: 11pt !important;
    }

    /* Remove decorative icons */
    i,
    .bi {
        display: none !important;
    }

    /* Ensure report content is visible */
    body {
        visibility: visible !important;
    }

    /* Print-friendly section spacing */
    .mb-4 {
        margin-bottom: 8px !important;
    }

    .mb-3 {
        margin-bottom: 6px !important;
    }

    /* Avoid unnecessary section breaks */
    .card-header,
    h5 {
        break-after: avoid !important;
        page-break-after: avoid !important;
    }
}

/* =====================================================
   SCREEN VIEW
   ===================================================== */

@media screen {

    #printReportHeader {
        display: block;
    }
}
</style>


<?php
require_once 'includes/layout_footer.php';
?>
