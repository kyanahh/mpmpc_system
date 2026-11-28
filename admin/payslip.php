
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$currentPage = 'payslip';

$pageTitle = 'Employee Payslip';
$basePath = '../';

/*
========================================================
FETCH EMPLOYEES
========================================================
*/

$employees = [];

$employeeQuery = "
    SELECT employee_id, employee_code, first_name, last_name
    FROM employees
    WHERE status = 'Active'
    ORDER BY last_name, first_name
";

$employeeResult = $conn->query($employeeQuery);

if ($employeeResult) {
    while ($row = $employeeResult->fetch_assoc()) {
        $employees[] = $row;
    }
}

/*
========================================================
FETCH RELEASED PAYROLL PERIODS
========================================================
*/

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

/*
========================================================
SELECT EMPLOYEE AND PERIOD
========================================================
*/

$selectedEmployee = isset($_GET['employee_id'])
    ? (int) $_GET['employee_id']
    : 0;

$selectedPeriod = isset($_GET['period_id'])
    ? (int) $_GET['period_id']
    : 0;

$payslip = null;

/*
========================================================
FETCH RELEASED PAYSLIP
========================================================
*/

if ($selectedEmployee > 0 && $selectedPeriod > 0) {

    $stmt = $conn->prepare("
        SELECT
            pr.*,
            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.suffix,
            e.position,
            e.department_id,
            d.department_name,
            pp.period_name,
            pp.start_date,
            pp.end_date,
            pp.payment_date,

            psd.sss_employee_share,
            psd.sss_employer_share,
            psd.sss_employer_ec_share,

            psd.philhealth_employee_share,
            psd.philhealth_employer_share,

            psd.pagibig_employee_share,
            psd.pagibig_employer_share,

            psd.bir_withholding_tax

        FROM payroll_records pr

        INNER JOIN employees e
            ON pr.employee_id = e.employee_id

        INNER JOIN payroll_periods pp
            ON pr.payroll_period_id = pp.payroll_period_id

        LEFT JOIN departments d
            ON e.department_id = d.department_id

        LEFT JOIN payroll_statutory_deductions psd
            ON pr.payroll_id = psd.payroll_id

        WHERE pr.employee_id = ?
          AND pr.payroll_period_id = ?
          AND pr.payroll_status = 'Released'
          AND pp.payroll_status = 'Released'

        LIMIT 1
    ");

    if ($stmt) {

        $stmt->bind_param(
            "ii",
            $selectedEmployee,
            $selectedPeriod
        );

        $stmt->execute();

        $result = $stmt->get_result();

        $payslip = $result->fetch_assoc();

        $stmt->close();
    }
}

/*
========================================================
HELPER
========================================================
*/

function payslipMoney($amount)
{
    return number_format((float)$amount, 2);
}

$pageTitle = 'Payslip';
$basePath = '../';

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
                <i class="bi bi-receipt text-primary me-2"></i>
                Employee Payslip
            </h2>

            <p class="text-muted mb-0">
                View and print released employee payroll records.
            </p>
        </div>

    </div>


    <!-- SELECT EMPLOYEE AND PERIOD -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-search text-primary me-2"></i>
            Select Employee and Payroll Period
        </div>

        <div class="card-body">

            <form method="GET" action="payslip.php">

                <div class="row g-3 align-items-end">

                    <div class="col-lg-5">

                        <label class="form-label fw-semibold">
                            Employee
                        </label>

                        <select
                            name="employee_id"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Select Employee
                            </option>

                            <?php foreach ($employees as $employee): ?>

                                <option
                                    value="<?= (int)$employee['employee_id'] ?>"
                                    <?= $selectedEmployee == $employee['employee_id'] ? 'selected' : '' ?>
                                >

                                    <?= htmlspecialchars(
                                        $employee['employee_code']
                                        . ' - '
                                        . $employee['last_name']
                                        . ', '
                                        . $employee['first_name']
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-lg-5">

                        <label class="form-label fw-semibold">
                            Payroll Period
                        </label>

                        <select
                            name="period_id"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Select Payroll Period
                            </option>

                            <?php foreach ($periods as $period): ?>

                                <option
                                    value="<?= (int)$period['payroll_period_id'] ?>"
                                    <?= $selectedPeriod == $period['payroll_period_id'] ? 'selected' : '' ?>
                                >

                                    <?= htmlspecialchars($period['period_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-lg-2">

                        <button
                            type="submit"
                            class="btn btn-primary w-100"
                        >

                            <i class="bi bi-search me-1"></i>
                            View Payslip

                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>


    <!-- PAYSLIP -->

    <?php if ($selectedEmployee > 0 && $selectedPeriod > 0): ?>

        <?php if ($payslip): ?>

            <div class="card border-0 shadow-sm mb-4" id="payslipCard">

                <div class="card-body p-4">

                    <!-- HEADER -->

                    <div class="text-center mb-4">

                        <h4 class="fw-bold mb-1">
                            MAPAG-AMPON PARISH
                        </h4>

                        <h5 class="fw-bold mb-1">
                            MULTI-PURPOSE COOPERATIVE
                        </h5>

                        <p class="text-muted mb-2">
                            Employee Payroll Statement
                        </p>

                        <h5 class="fw-bold text-primary">
                            PAYSLIP
                        </h5>

                    </div>


                    <hr>


                    <!-- EMPLOYEE INFORMATION -->

                    <div class="row mb-4">

                        <div class="col-md-6 mb-3">

                            <small class="text-muted">
                                Employee Code
                            </small>

                            <h6 class="fw-bold">
                                <?= htmlspecialchars($payslip['employee_code']) ?>
                            </h6>

                        </div>


                        <div class="col-md-6 mb-3">

                            <small class="text-muted">
                                Employee Name
                            </small>

                            <h6 class="fw-bold">

                                <?= htmlspecialchars(
                                    $payslip['first_name']
                                    . ' '
                                    . ($payslip['middle_name'] ?? '')
                                    . ' '
                                    . $payslip['last_name']
                                    . ' '
                                    . ($payslip['suffix'] ?? '')
                                ) ?>

                            </h6>

                        </div>


                        <div class="col-md-6 mb-3">

                            <small class="text-muted">
                                Position
                            </small>

                            <h6 class="fw-bold">
                                <?= htmlspecialchars($payslip['position'] ?? 'N/A') ?>
                            </h6>

                        </div>


                        <div class="col-md-6 mb-3">

                            <small class="text-muted">
                                Department
                            </small>

                            <h6 class="fw-bold">
                                <?= htmlspecialchars($payslip['department_name'] ?? 'N/A') ?>
                            </h6>

                        </div>


                        <div class="col-md-6 mb-3">

                            <small class="text-muted">
                                Payroll Period
                            </small>

                            <h6 class="fw-bold">
                                <?= htmlspecialchars($payslip['period_name']) ?>
                            </h6>

                        </div>


                        <div class="col-md-6 mb-3">

                            <small class="text-muted">
                                Payment Date
                            </small>

                            <h6 class="fw-bold">

                                <?= !empty($payslip['payment_date'])
                                    ? date('F d, Y', strtotime($payslip['payment_date']))
                                    : 'N/A' ?>

                            </h6>

                        </div>

                    </div>


                    <!-- ATTENDANCE -->

                    <div class="card bg-light border-0 mb-4">

                        <div class="card-body">

                            <h6 class="fw-bold mb-3">
                                <i class="bi bi-clock-history me-2"></i>
                                Attendance Summary
                            </h6>

                            <div class="row text-center">

                                <div class="col-md-3 col-6 mb-3">

                                    <small class="text-muted">
                                        Days Worked
                                    </small>

                                    <h5 class="fw-bold">
                                        <?= number_format((float)$payslip['days_worked'], 2) ?>
                                    </h5>

                                </div>


                                <div class="col-md-3 col-6 mb-3">

                                    <small class="text-muted">
                                        Hours Worked
                                    </small>

                                    <h5 class="fw-bold">
                                        <?= number_format((float)$payslip['hours_worked'], 2) ?>
                                    </h5>

                                </div>


                                <div class="col-md-3 col-6 mb-3">

                                    <small class="text-muted">
                                        Late Minutes
                                    </small>

                                    <h5 class="fw-bold text-danger">
                                        <?= (int)$payslip['late_minutes'] ?>
                                    </h5>

                                </div>


                                <div class="col-md-3 col-6 mb-3">

                                    <small class="text-muted">
                                        Undertime Minutes
                                    </small>

                                    <h5 class="fw-bold text-danger">
                                        <?= (int)$payslip['undertime_minutes'] ?>
                                    </h5>

                                </div>

                            </div>

                        </div>

                    </div>


                    <!-- EARNINGS -->

                    <div class="mb-4">

                        <h6 class="fw-bold mb-3 text-success">
                            <i class="bi bi-plus-circle me-2"></i>
                            Earnings
                        </h6>

                        <div class="table-responsive">

                            <table class="table table-bordered">

                                <thead class="table-light">

                                    <tr>
                                        <th>Description</th>
                                        <th class="text-end">Amount</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <tr>

                                        <td>
                                            Basic Pay
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($payslip['basic_salary']) ?>
                                        </td>

                                    </tr>


                                    <tr>

                                        <td>
                                            Overtime Pay
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($payslip['overtime_hours']) ?>
                                        </td>

                                    </tr>


                                    <tr class="table-success fw-bold">

                                        <td>
                                            Gross Pay
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($payslip['gross_pay']) ?>
                                        </td>

                                    </tr>

                                </tbody>

                            </table>

                        </div>

                    </div>


                    <!-- DEDUCTIONS -->

                    <div class="mb-4">

                        <h6 class="fw-bold mb-3 text-danger">
                            <i class="bi bi-dash-circle me-2"></i>
                            Deductions
                        </h6>

                        <div class="table-responsive">

                            <table class="table table-bordered">

                                <thead class="table-light">

                                    <tr>
                                        <th>Description</th>
                                        <th class="text-end">Amount</th>
                                    </tr>

                                </thead>

                                <tbody>


                                    <tr>

                                        <td>
                                            SSS Employee Share
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($payslip['sss_employee_share'] ?? 0) ?>
                                        </td>

                                    </tr>


                                    <tr>

                                        <td>
                                            PhilHealth Employee Share
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($payslip['philhealth_employee_share'] ?? 0) ?>
                                        </td>

                                    </tr>


                                    <tr>

                                        <td>
                                            Pag-IBIG Employee Share
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($payslip['pagibig_employee_share'] ?? 0) ?>
                                        </td>

                                    </tr>


                                    <tr>

                                        <td>
                                            Withholding Tax
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($payslip['bir_withholding_tax'] ?? 0) ?>
                                        </td>

                                    </tr>


                                    <?php
                                    $otherPayrollDeductions = max(
                                        0,
                                        (float)$payslip['total_deductions']
                                        - (float)($payslip['sss_employee_share'] ?? 0)
                                        - (float)($payslip['philhealth_employee_share'] ?? 0)
                                        - (float)($payslip['pagibig_employee_share'] ?? 0)
                                        - (float)($payslip['bir_withholding_tax'] ?? 0)
                                    );
                                    ?>

                                    <tr>
                                        <td>
                                            Other Payroll Deductions
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($otherPayrollDeductions) ?>
                                        </td>
                                    </tr>


                                    <tr class="table-danger fw-bold">

                                        <td>
                                            Total Deductions
                                        </td>

                                        <td class="text-end">
                                            ₱<?= payslipMoney($payslip['total_deductions']) ?>
                                        </td>

                                    </tr>

                                </tbody>

                            </table>

                        </div>

                    </div>


                    <!-- NET PAY -->

                    <div class="card border-success mb-4">

                        <div class="card-body text-center">

                            <small class="text-muted">
                                NET PAY
                            </small>

                            <h2 class="fw-bold text-primary mb-0">

                                ₱<?= payslipMoney($payslip['net_pay']) ?>

                            </h2>

                        </div>

                    </div>


                    <!-- PAYROLL STATUS -->

                    <div class="text-center mb-3">

                        <span class="badge bg-success fs-6 px-3 py-2">

                            <i class="bi bi-check-circle me-1"></i>
                            PAYROLL RELEASED

                        </span>

                    </div>

                    <!-- PRINT AUTHORIZATION -->
                    <?php
                    $printedBy = $_SESSION['user_name']
                        ?? $_SESSION['fullname']
                        ?? $_SESSION['full_name']
                        ?? $_SESSION['name']
                        ?? $_SESSION['username']
                        ?? 'Administrator';
                    ?>

                    <div class="print-authorization">
                        <div class="authorized-by">
                            <p class="mb-1">Authorized by:</p>
                            <p class="fw-bold mb-0">
                                <?= htmlspecialchars($printedBy) ?>
                            </p>
                        </div>
                    </div>


                    <!-- ACTIONS -->

                    <div class="d-flex justify-content-center gap-2 flex-wrap">

                        <button
                            type="button"
                            class="btn btn-primary"
                            onclick="window.print()"
                        >

                            <i class="bi bi-printer me-1"></i>
                            Print Payslip

                        </button>

                        <a
                            href="payslip.php"
                            class="btn btn-outline-secondary"
                        >

                            <i class="bi bi-arrow-counterclockwise me-1"></i>
                            Clear Selection

                        </a>

                    </div>

                </div>

            </div>


        <?php else: ?>

            <div class="alert alert-warning">

                <i class="bi bi-exclamation-triangle me-2"></i>

                No released payroll record was found for the selected employee and payroll period.

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>

</div>


<!-- PRINT STYLE -->
<style>

.print-authorization {
    display: none;
}

@media print {

    @page {
        size: A4 portrait;
        margin: 12mm;
    }

    html,
    body {
        background: #ffffff !important;
        font-family: Arial, Helvetica, sans-serif !important;
        font-size: 11pt !important;
        color: #333333 !important;
    }

    body * {
        visibility: hidden !important;
    }

    #payslipCard,
    #payslipCard * {
        visibility: visible !important;
    }

    /* REMOVE SYSTEM UI */
    .sidebar,
    .app-sidebar,
    .sidebar-wrapper,
    .navbar,
    nav,
    footer,
    form,
    .container-fluid > div:first-child,
    #payslipCard button,
    #payslipCard a,
    .badge,
    .btn,
    .card-header {
        display: none !important;
    }

    /* PAYSLIP CONTAINER */
    #payslipCard {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        border: none !important;
        box-shadow: none !important;
        background: white !important;
    }

    #payslipCard .card-body {
        padding: 0 !important;
        margin: 0 !important;
    }

    /* HEADER */
    #payslipCard h4 {
        font-size: 22pt !important;
        font-weight: bold !important;
        margin-bottom: 2px !important;
        color: #222222 !important;
    }

    #payslipCard h5 {
        font-size: 15pt !important;
        font-weight: bold !important;
        margin-bottom: 4px !important;
        color: #333333 !important;
    }

    #payslipCard .text-primary {
        color: #245ba8 !important;
    }

    #payslipCard .text-muted {
        color: #333333 !important;
    }

    #payslipCard hr {
        border-top: 2px solid #333333 !important;
        opacity: 1 !important;
        margin: 15px 0 20px 0 !important;
    }

    /* EMPLOYEE INFORMATION */
    #payslipCard .row.mb-4 {
        margin-bottom: 18px !important;
    }

    #payslipCard .row.mb-4 > div {
        width: 50% !important;
        flex: 0 0 50% !important;
        margin-bottom: 8px !important;
    }

    #payslipCard small {
        font-size: 10pt !important;
    }

    #payslipCard h6 {
        font-size: 11pt !important;
        font-weight: bold !important;
        margin-top: 2px !important;
    }

    /* HIDE ATTENDANCE SUMMARY */
    #payslipCard .bg-light {
        display: none !important;
    }

    /* SECTION HEADINGS */
    #payslipCard h6.fw-bold.mb-3 {
        font-size: 15pt !important;
        margin-bottom: 8px !important;
        color: #333333 !important;
    }

    /* TABLES */
    #payslipCard table {
        width: 100% !important;
        border-collapse: collapse !important;
        border: none !important;
        margin-bottom: 15px !important;
    }

    #payslipCard table th {
        background: #86a4d8 !important;
        color: #ffffff !important;
        font-weight: bold !important;
        text-align: center !important;
        padding: 8px !important;
        border: none !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    #payslipCard table td {
        padding: 8px !important;
        border-bottom: 1px solid #8ca6cf !important;
        border-left: none !important;
        border-right: none !important;
        border-top: none !important;
    }

    #payslipCard table td.text-end {
        text-align: right !important;
    }

    #payslipCard table tr.fw-bold td {
        font-weight: bold !important;
        border-top: 2px solid #8ca6cf !important;
        border-bottom: 2px solid #8ca6cf !important;
    }

    #payslipCard .table-responsive {
        overflow: visible !important;
    }

    /* REMOVE COLORED CARD EFFECTS */
    #payslipCard .card {
        border: none !important;
        box-shadow: none !important;
        background: white !important;
    }

    #payslipCard .card-body {
        background: white !important;
    }

    /* NET PAY */
    #payslipCard .card.border-success {
        border: none !important;
        margin-top: 10px !important;
        margin-bottom: 15px !important;
    }

    #payslipCard .card.border-success .card-body {
        text-align: left !important;
        padding: 5px 0 !important;
    }

    #payslipCard .card.border-success small {
        font-size: 12pt !important;
        font-weight: bold !important;
    }

    #payslipCard .card.border-success h2 {
        font-size: 18pt !important;
        font-weight: bold !important;
        color: #333333 !important;
    }

    /* PAYROLL STATUS */
    #payslipCard .text-center.mb-3 {
        display: none !important;
    }

    /* AUTHORIZATION */
    .print-authorization {
        display: block !important;
        margin-top: 45px !important;
        width: 100% !important;
        page-break-inside: avoid !important;
    }

    .authorized-by {
        text-align: right !important;
        margin-bottom: 70px !important;
    }

    .signature-line {
        text-align: right !important;
    }

    /* PRINT CLEANUP */
    .text-success,
    .text-danger {
        color: #333333 !important;
    }

    .table-success,
    .table-danger {
        background: white !important;
    }

    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

}

</style>


<?php include __DIR__ . '/../includes/footer.php'; ?>
