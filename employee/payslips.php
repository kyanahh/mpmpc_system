
<?php
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['employee_id'])) {
    header("Location: ../login.php");
    exit;
}

$employee_id = (int)$_SESSION['employee_id'];

$currentPage = 'payslips';
$pageTitle = 'Payslips';

$selectedMonth = isset($_GET['month']) ? (int)$_GET['month'] : 0;
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

if ($selectedMonth < 0 || $selectedMonth > 12) {
    $selectedMonth = 0;
}

if ($selectedYear < 2000 || $selectedYear > 2100) {
    $selectedYear = (int)date('Y');
}

/*
========================================================
FETCH EMPLOYEE INFORMATION
========================================================
*/

$employeeQuery = "
    SELECT
        e.employee_id,
        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix,
        e.position,
        e.department_id,
        d.department_name
    FROM employees e
    LEFT JOIN departments d
        ON e.department_id = d.department_id
    WHERE e.employee_id = ?
    LIMIT 1
";

$employeeStmt = $conn->prepare($employeeQuery);
$employeeStmt->bind_param("i", $employee_id);
$employeeStmt->execute();

$employeeResult = $employeeStmt->get_result();
$employeeInfo = $employeeResult->fetch_assoc();

$employeeStmt->close();

/*
========================================================
FETCH RELEASED PAYSLIPS
========================================================
*/

$query = "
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
        pr.workflow_status,
        pr.released_at,
        pr.remarks,

        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.payment_date,

        psd.sss_employee_share,
        psd.philhealth_employee_share,
        psd.pagibig_employee_share,
        psd.bir_withholding_tax

    FROM payroll_records pr

    INNER JOIN payroll_periods pp
        ON pr.payroll_period_id = pp.payroll_period_id

    LEFT JOIN payroll_statutory_deductions psd
        ON pr.payroll_id = psd.payroll_id

    WHERE pr.employee_id = ?
      AND pr.payroll_status = 'Released'
      AND pp.payroll_status = 'Released'
";

$params = [$employee_id];
$types = "i";

if ($selectedMonth > 0) {
    $query .= " AND MONTH(pp.start_date) = ?";
    $params[] = $selectedMonth;
    $types .= "i";
}

$query .= " AND YEAR(pp.start_date) = ?";
$params[] = $selectedYear;
$types .= "i";

$query .= " ORDER BY pp.start_date DESC, pr.payroll_id DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();

$result = $stmt->get_result();

$payslips = [];

while ($row = $result->fetch_assoc()) {
    $payslips[] = $row;
}

$stmt->close();

/*
========================================================
SUMMARY
========================================================
*/

$totalGross = 0;
$totalDeductions = 0;
$totalNet = 0;

foreach ($payslips as $payslip) {
    $totalGross += (float)$payslip['gross_pay'];
    $totalDeductions += (float)$payslip['total_deductions'];
    $totalNet += (float)$payslip['net_pay'];
}

/*
========================================================
HELPERS
========================================================
*/

function employeePayslipEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function employeePayslipMoney($amount)
{
    return number_format((float)$amount, 2);
}

function employeePayslipDate($date)
{
    if (empty($date)) {
        return 'N/A';
    }

    return date('F d, Y', strtotime($date));
}

$employeeFullName = '';

if ($employeeInfo) {
    $employeeFullName = trim(
        ($employeeInfo['first_name'] ?? '') . ' ' .
        ($employeeInfo['middle_name'] ?? '') . ' ' .
        ($employeeInfo['last_name'] ?? '') . ' ' .
        ($employeeInfo['suffix'] ?? '')
    );
}

require_once 'includes/layout_header.php';
?>

<style>
.payslips-page {
    width: 100%;
}

.payslips-heading {
    margin-bottom: 24px;
}

.payslips-heading h2 {
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 6px;
}

.payslips-heading p {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 0;
}

.payslip-stat-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.payslip-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 18px;
}

.payslip-stat-label {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}

.payslip-stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.payslip-stat-value {
    font-size: 25px;
    font-weight: 700;
    word-break: break-word;
}

.payslip-stat-subtitle {
    color: #64748b;
    font-size: 12px;
    margin-top: 4px;
}

.payslip-filter-card,
.payslip-table-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.payslip-filter-card {
    padding: 20px;
    margin-bottom: 20px;
}

.payslip-table-card {
    overflow: hidden;
}

.payslip-table-header {
    padding: 18px 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.payslip-table-header h5 {
    font-size: 15px;
    font-weight: 600;
    margin: 0;
}

.payslip-table-card th {
    background: #f8fafc;
    color: #64748b;
    font-size: 12px;
    font-weight: 600;
    padding: 14px 16px;
    white-space: nowrap;
}

.payslip-table-card td {
    font-size: 13px;
    padding: 15px 16px;
    vertical-align: middle;
}

.payslip-period {
    font-weight: 600;
}

.payslip-subtext {
    font-size: 11px;
    color: #64748b;
    margin-top: 3px;
}

.payslip-net {
    color: #059669;
    font-weight: 700;
}

.payslip-status {
    background: #dcfce7;
    color: #15803d;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.payslip-empty {
    text-align: center;
    padding: 60px 20px;
}

.payslip-empty i {
    font-size: 42px;
    color: #94a3b8;
    margin-bottom: 15px;
}

.payslip-empty h5 {
    font-size: 16px;
    font-weight: 600;
}

.payslip-empty p {
    color: #64748b;
    font-size: 13px;
}

/* FORMAL PAYSLIP */

.payslip-document {
    background: #ffffff;
    color: #333;
    padding: 30px;
    font-family: Arial, Helvetica, sans-serif;
}

.payslip-document-header {
    text-align: center;
    margin-bottom: 20px;
}

.payslip-document-header h4 {
    font-size: 22px;
    font-weight: bold;
    margin-bottom: 2px;
}

.payslip-document-header h5 {
    font-size: 15px;
    font-weight: bold;
    margin-bottom: 4px;
}

.payslip-document-header p {
    margin-bottom: 10px;
    color: #555;
}

.payslip-document-header .payslip-heading {
    font-size: 19px;
    font-weight: bold;
    color: #245ba8;
    letter-spacing: 1px;
    margin-top: 10px;
}

.payslip-document hr {
    border-top: 2px solid #333;
    opacity: 1;
    margin: 15px 0 20px;
}

.payslip-employee-info {
    margin-bottom: 20px;
}

.payslip-employee-info .info-label {
    font-size: 12px;
    color: #64748b;
    display: block;
    margin-bottom: 3px;
}

.payslip-employee-info .info-value {
    font-size: 14px;
    font-weight: 700;
    color: #222;
}

.payslip-attendance-summary {
    background: #f8fafc;
    border-radius: 10px;
    padding: 18px;
    margin-bottom: 25px;
}

.payslip-attendance-summary h6 {
    font-weight: bold;
    margin-bottom: 15px;
}

.payslip-attendance-item {
    text-align: center;
}

.payslip-attendance-item small {
    color: #64748b;
    display: block;
    margin-bottom: 4px;
}

.payslip-attendance-item strong {
    font-size: 17px;
}

.payslip-section {
    margin-bottom: 25px;
}

.payslip-section-title {
    font-size: 15px;
    font-weight: bold;
    margin-bottom: 12px;
}

.payslip-section table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 15px;
}

.payslip-section table th {
    background: #86a4d8;
    color: #fff;
    font-weight: bold;
    text-align: center;
    padding: 10px;
}

.payslip-section table td {
    padding: 10px;
    border-bottom: 1px solid #8ca6cf;
}

.payslip-section table td.text-end {
    text-align: right;
}

.payslip-section table tr.total-row td {
    font-weight: bold;
    border-top: 2px solid #8ca6cf;
    border-bottom: 2px solid #8ca6cf;
}

.payslip-net-pay-box {
    border: 1px solid #86a4d8;
    padding: 18px;
    margin-top: 20px;
}

.payslip-net-pay-box .net-label {
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 5px;
}

.payslip-net-pay-box .net-amount {
    font-size: 25px;
    font-weight: bold;
    color: #245ba8;
}

.payslip-release-status {
    text-align: center;
    margin-top: 20px;
}

.payslip-release-status span {
    background: #dcfce7;
    color: #15803d;
    display: inline-block;
    padding: 8px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.payslip-acknowledgment {
    margin-top: 50px;
    display: flex;
    justify-content: space-between;
    gap: 40px;
}

.payslip-acknowledgment div {
    width: 48%;
}

.payslip-acknowledgment .signature-line {
    border-top: 1px solid #333;
    padding-top: 8px;
    text-align: center;
    margin-top: 50px;
    font-size: 12px;
}

@media (max-width: 768px) {
    .payslip-stat-card {
        padding: 16px;
    }

    .payslip-stat-value {
        font-size: 21px;
    }

    .payslip-table-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }

    .payslip-document {
        padding: 20px;
    }
}

/* PRINT */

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

    #payslipModal,
    #payslipModal * {
        visibility: visible !important;
    }

    #payslipModal {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        display: block !important;
    }

    #payslipModal .modal-dialog {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
    }

    #payslipModal .modal-content {
        border: none !important;
        box-shadow: none !important;
        background: white !important;
    }

    #payslipModal .modal-header,
    #payslipModal .modal-footer,
    .btn-close,
    .no-print {
        display: none !important;
    }

    #payslipModal .modal-body {
        padding: 0 !important;
        margin: 0 !important;
    }

    .payslip-document {
        position: relative !important;
        width: 100% !important;
        padding: 0 !important;
        margin: 0 !important;
        border: none !important;
        box-shadow: none !important;
        background: #ffffff !important;
    }

    .payslip-document-header h4 {
        font-size: 22pt !important;
        color: #222 !important;
    }

    .payslip-document-header h5 {
        font-size: 15pt !important;
        color: #333 !important;
    }

    .payslip-document-header .payslip-heading {
        color: #245ba8 !important;
    }

    .payslip-document hr {
        border-top: 2px solid #333 !important;
        opacity: 1 !important;
    }

    /* HIDE ATTENDANCE SUMMARY ON PRINT, LIKE ADMIN */
    .payslip-attendance-summary {
        display: none !important;
    }

    .payslip-section {
        page-break-inside: avoid !important;
    }

    .payslip-section table {
        width: 100% !important;
        border-collapse: collapse !important;
    }

    .payslip-section table th {
        background: #86a4d8 !important;
        color: #ffffff !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .payslip-section table td {
        border-bottom: 1px solid #8ca6cf !important;
    }

    .payslip-section table tr.total-row td {
        border-top: 2px solid #8ca6cf !important;
        border-bottom: 2px solid #8ca6cf !important;
    }

    .payslip-net-pay-box {
        border: none !important;
        padding: 10px 0 !important;
        margin-top: 10px !important;
    }

    .payslip-net-pay-box .net-amount {
        color: #333333 !important;
    }

    .payslip-release-status {
        display: none !important;
    }

    .payslip-acknowledgment {
        page-break-inside: avoid !important;
    }

    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
</style>

<div class="payslips-page">

    <!-- PAGE HEADER -->
    <div class="payslips-heading">
        <h2>Payslips</h2>
        <p>View and print your formal released payroll statements.</p>
    </div>

    <!-- SUMMARY -->
    <div class="row g-3 mb-4">

        <div class="col-xl-4 col-md-6">
            <div class="payslip-stat-card">
                <div class="payslip-stat-top">
                    <span class="payslip-stat-label">Gross Pay</span>
                    <div class="payslip-stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-wallet2"></i>
                    </div>
                </div>

                <div class="payslip-stat-value">
                    ₱<?= number_format($totalGross, 2) ?>
                </div>

                <div class="payslip-stat-subtitle">
                    Total gross pay displayed
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-6">
            <div class="payslip-stat-card">
                <div class="payslip-stat-top">
                    <span class="payslip-stat-label">Total Deductions</span>
                    <div class="payslip-stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-dash-circle"></i>
                    </div>
                </div>

                <div class="payslip-stat-value text-danger">
                    ₱<?= number_format($totalDeductions, 2) ?>
                </div>

                <div class="payslip-stat-subtitle">
                    Total deductions displayed
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-6">
            <div class="payslip-stat-card">
                <div class="payslip-stat-top">
                    <span class="payslip-stat-label">Net Pay</span>
                    <div class="payslip-stat-icon bg-success-subtle text-success">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                </div>

                <div class="payslip-stat-value text-success">
                    ₱<?= number_format($totalNet, 2) ?>
                </div>

                <div class="payslip-stat-subtitle">
                    Total net pay displayed
                </div>
            </div>
        </div>

    </div>

    <!-- FILTER -->
    <div class="payslip-filter-card">

        <form method="GET" class="row g-3 align-items-end">

            <div class="col-md-4">
                <label class="form-label fw-semibold">Month</label>

                <select name="month" class="form-select">
                    <option value="0" <?= $selectedMonth === 0 ? 'selected' : '' ?>>
                        All Months
                    </option>

                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>"
                            <?= $selectedMonth === $m ? 'selected' : '' ?>>
                            <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Year</label>

                <select name="year" class="form-select">
                    <?php
                    $currentYear = (int)date('Y');

                    for ($y = $currentYear; $y >= $currentYear - 10; $y--):
                    ?>
                        <option value="<?= $y ?>"
                            <?= $selectedYear === $y ? 'selected' : '' ?>>
                            <?= $y ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-filter me-1"></i>
                    Filter Payslips
                </button>
            </div>

        </form>

    </div>

    <!-- PAYSLIP LIST -->
    <div class="payslip-table-card">

        <div class="payslip-table-header">
            <h5>
                <i class="bi bi-file-earmark-text me-2 text-primary"></i>
                Released Payslips
            </h5>

            <span class="text-muted small">
                <?= count($payslips) ?> record(s)
            </span>
        </div>

        <?php if (!empty($payslips)): ?>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>Payroll Period</th>
                            <th>Payment Date</th>
                            <th>Gross Pay</th>
                            <th>Deductions</th>
                            <th>Net Pay</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($payslips as $p): ?>

                            <?php
                            $otherDeductions = max(
                                0,
                                (float)$p['total_deductions']
                                - (float)($p['sss_employee_share'] ?? 0)
                                - (float)($p['philhealth_employee_share'] ?? 0)
                                - (float)($p['pagibig_employee_share'] ?? 0)
                                - (float)($p['bir_withholding_tax'] ?? 0)
                            );

                            $payslipData = [
                                'payroll_id' => $p['payroll_id'],
                                'employee_code' => $employeeInfo['employee_code'] ?? '',
                                'employee_name' => $employeeFullName,
                                'position' => $employeeInfo['position'] ?? 'N/A',
                                'department' => $employeeInfo['department_name'] ?? 'N/A',
                                'period_name' => $p['period_name'],
                                'start_date' => $p['start_date'],
                                'end_date' => $p['end_date'],
                                'payment_date' => $p['payment_date'] ?? $p['released_at'],
                                'salary_type' => $p['salary_type'],
                                'basic_salary' => $p['basic_salary'],
                                'days_worked' => $p['days_worked'],
                                'hours_worked' => $p['hours_worked'],
                                'overtime_hours' => $p['overtime_hours'],
                                'late_minutes' => $p['late_minutes'],
                                'undertime_minutes' => $p['undertime_minutes'],
                                'gross_pay' => $p['gross_pay'],
                                'sss' => $p['sss_employee_share'],
                                'philhealth' => $p['philhealth_employee_share'],
                                'pagibig' => $p['pagibig_employee_share'],
                                'bir' => $p['bir_withholding_tax'],
                                'other_deductions' => $otherDeductions,
                                'total_deductions' => $p['total_deductions'],
                                'net_pay' => $p['net_pay'],
                                'remarks' => $p['remarks']
                            ];
                            ?>

                            <tr>

                                <td>
                                    <div class="payslip-period">
                                        <?= employeePayslipEscape($p['period_name']) ?>
                                    </div>

                                    <div class="payslip-subtext">
                                        <?= employeePayslipDate($p['start_date']) ?>
                                        -
                                        <?= employeePayslipDate($p['end_date']) ?>
                                    </div>
                                </td>

                                <td>
                                    <?= employeePayslipDate(
                                        $p['payment_date'] ?? $p['released_at']
                                    ) ?>
                                </td>

                                <td class="fw-semibold">
                                    ₱<?= number_format((float)$p['gross_pay'], 2) ?>
                                </td>

                                <td class="text-danger fw-semibold">
                                    ₱<?= number_format((float)$p['total_deductions'], 2) ?>
                                </td>

                                <td class="payslip-net">
                                    ₱<?= number_format((float)$p['net_pay'], 2) ?>
                                </td>

                                <td>
                                    <span class="payslip-status">
                                        <i class="bi bi-check-circle me-1"></i>
                                        Released
                                    </span>
                                </td>

                                <td>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary view-payslip-btn"
                                        data-payslip="<?= employeePayslipEscape(
                                            json_encode(
                                                $payslipData,
                                                JSON_HEX_APOS |
                                                JSON_HEX_QUOT |
                                                JSON_HEX_TAG |
                                                JSON_HEX_AMP
                                            )
                                        ) ?>">

                                        <i class="bi bi-eye me-1"></i>
                                        View

                                    </button>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="payslip-empty">
                <i class="bi bi-file-earmark-text d-block"></i>

                <h5>No Released Payslips</h5>

                <p>
                    No released payslips were found for the selected period.
                </p>
            </div>

        <?php endif; ?>

    </div>

</div>

<!-- FORMAL PAYSLIP MODAL -->
<div class="modal fade" id="payslipModal" tabindex="-1" aria-hidden="true">

    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">

        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-receipt me-2 text-primary"></i>
                    Employee Payslip
                </h5>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal">
                </button>
            </div>

            <div class="modal-body">

                <!-- THIS IS THE PRINT DOCUMENT -->
                <div class="payslip-document" id="payslipDocument">

                    <!-- HEADER -->
                    <div class="payslip-document-header">

                        <h4>MAPAG-AMPON PARISH</h4>

                        <h5>MULTI-PURPOSE COOPERATIVE</h5>

                        <p>Employee Payroll Statement</p>

                        <div class="payslip-heading">
                            PAYSLIP
                        </div>

                    </div>

                    <hr>

                    <!-- EMPLOYEE INFORMATION -->
                    <div class="row payslip-employee-info">

                        <div class="col-md-6 mb-3">
                            <span class="info-label">Employee Code</span>
                            <div class="info-value" id="printEmployeeCode"></div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <span class="info-label">Employee Name</span>
                            <div class="info-value" id="printEmployeeName"></div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <span class="info-label">Position</span>
                            <div class="info-value" id="printPosition"></div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <span class="info-label">Department</span>
                            <div class="info-value" id="printDepartment"></div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <span class="info-label">Payroll Period</span>
                            <div class="info-value" id="printPeriod"></div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <span class="info-label">Payment Date</span>
                            <div class="info-value" id="printPaymentDate"></div>
                        </div>

                    </div>

                    <!-- ATTENDANCE SUMMARY -->
                    <div class="payslip-attendance-summary">

                        <h6>
                            <i class="bi bi-clock-history me-2"></i>
                            Attendance Summary
                        </h6>

                        <div class="row g-3">

                            <div class="col-6 col-md-3">
                                <div class="payslip-attendance-item">
                                    <small>Days Worked</small>
                                    <strong id="printDaysWorked"></strong>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="payslip-attendance-item">
                                    <small>Hours Worked</small>
                                    <strong id="printHoursWorked"></strong>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="payslip-attendance-item">
                                    <small>Late Minutes</small>
                                    <strong class="text-danger" id="printLate"></strong>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="payslip-attendance-item">
                                    <small>Undertime Minutes</small>
                                    <strong class="text-danger" id="printUndertime"></strong>
                                </div>
                            </div>

                        </div>

                    </div>

                    <!-- EARNINGS -->
                    <div class="payslip-section">

                        <div class="payslip-section-title text-success">
                            <i class="bi bi-plus-circle me-2"></i>
                            Earnings
                        </div>

                        <table>

                            <thead>
                                <tr>
                                    <th>Description</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>

                            <tbody>

                                <tr>
                                    <td>Basic Pay</td>
                                    <td class="text-end" id="printBasicPay"></td>
                                </tr>

                                <tr class="total-row">
                                    <td>Gross Pay</td>
                                    <td class="text-end" id="printGrossPay"></td>
                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- DEDUCTIONS -->
                    <div class="payslip-section">

                        <div class="payslip-section-title text-danger">
                            <i class="bi bi-dash-circle me-2"></i>
                            Deductions
                        </div>

                        <table>

                            <thead>
                                <tr>
                                    <th>Description</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>

                            <tbody>

                                <tr>
                                    <td>SSS Employee Share</td>
                                    <td class="text-end" id="printSSS"></td>
                                </tr>

                                <tr>
                                    <td>PhilHealth Employee Share</td>
                                    <td class="text-end" id="printPhilHealth"></td>
                                </tr>

                                <tr>
                                    <td>Pag-IBIG Employee Share</td>
                                    <td class="text-end" id="printPagibig"></td>
                                </tr>

                                <tr>
                                    <td>Withholding Tax</td>
                                    <td class="text-end" id="printBIR"></td>
                                </tr>

                                <tr>
                                    <td>Other Payroll Deductions</td>
                                    <td class="text-end" id="printOtherDeductions"></td>
                                </tr>

                                <tr class="total-row">
                                    <td>Total Deductions</td>
                                    <td class="text-end" id="printTotalDeductions"></td>
                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- NET PAY -->
                    <div class="payslip-net-pay-box">

                        <div class="net-label">
                            NET PAY
                        </div>

                        <div class="net-amount" id="printNetPay"></div>

                    </div>

                    <!-- RELEASE STATUS -->
                    <div class="payslip-release-status">
                        <span>
                            <i class="bi bi-check-circle me-1"></i>
                            PAYROLL RELEASED
                        </span>
                    </div>

                    <!-- ACKNOWLEDGMENT -->
                    <div class="payslip-acknowledgment">

                        <div>
                            <div class="signature-line">
                                Employee Acknowledgment
                            </div>
                        </div>

                        <div>
                            <div class="signature-line">
                                Date
                            </div>
                        </div>

                    </div>

                    <!-- REMARKS -->
                    <div id="printRemarksContainer" class="mt-4" style="display:none;">
                        <strong>Remarks:</strong>
                        <span id="printRemarks"></span>
                    </div>

                </div>

            </div>

            <div class="modal-footer no-print">

                <button
                    type="button"
                    class="btn btn-light"
                    data-bs-dismiss="modal">
                    Close
                </button>

                <button
                    type="button"
                    class="btn btn-primary"
                    onclick="window.print()">

                    <i class="bi bi-printer me-1"></i>
                    Print Payslip

                </button>

            </div>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const modalElement = document.getElementById('payslipModal');
    const payslipModal = new bootstrap.Modal(modalElement);

    function money(value) {
        return '₱' + Number(value || 0).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function formatDate(value) {
        if (!value) {
            return 'N/A';
        }

        const date = new Date(value + 'T00:00:00');

        if (isNaN(date.getTime())) {
            return value;
        }

        return date.toLocaleDateString('en-US', {
            month: 'long',
            day: '2-digit',
            year: 'numeric'
        });
    }

    function setText(id, value) {
        document.getElementById(id).textContent = value ?? '';
    }

    document.querySelectorAll('.view-payslip-btn').forEach(function (button) {

        button.addEventListener('click', function () {

            let data;

            try {
                data = JSON.parse(this.dataset.payslip);
            } catch (error) {
                alert('Unable to load payslip details.');
                return;
            }

            // EMPLOYEE INFORMATION
            setText('printEmployeeCode', data.employee_code);
            setText('printEmployeeName', data.employee_name);
            setText('printPosition', data.position);
            setText('printDepartment', data.department);

            // PAYROLL PERIOD
            setText('printPeriod', data.period_name);
            setText('printPaymentDate', formatDate(data.payment_date));

            // ATTENDANCE
            setText('printDaysWorked', data.days_worked);
            setText('printHoursWorked', data.hours_worked);
            setText('printLate', data.late_minutes);
            setText('printUndertime', data.undertime_minutes);

            // EARNINGS
            setText('printBasicPay', money(data.basic_salary));
            setText('printGrossPay', money(data.gross_pay));

            // DEDUCTIONS
            setText('printSSS', money(data.sss));
            setText('printPhilHealth', money(data.philhealth));
            setText('printPagibig', money(data.pagibig));
            setText('printBIR', money(data.bir));
            setText('printOtherDeductions', money(data.other_deductions));
            setText('printTotalDeductions', money(data.total_deductions));

            // NET PAY
            setText('printNetPay', money(data.net_pay));

            // REMARKS
            const remarksContainer = document.getElementById('printRemarksContainer');

            if (data.remarks && String(data.remarks).trim() !== '') {
                setText('printRemarks', data.remarks);
                remarksContainer.style.display = 'block';
            } else {
                remarksContainer.style.display = 'none';
            }

            payslipModal.show();

        });

    });

});
</script>

<?php require_once 'includes/layout_footer.php'; ?>
