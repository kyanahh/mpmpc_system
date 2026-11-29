
<?php
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['employee_id'])) {
    header("Location: ../login.php");
    exit;
}

$employee_id = (int) $_SESSION['employee_id'];

$currentPage = 'payroll';
$pageTitle = 'My Payroll';

// Filters
$selectedMonth = isset($_GET['month']) ? (int)$_GET['month'] : 0;
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

if ($selectedMonth < 0 || $selectedMonth > 12) {
    $selectedMonth = 0;
}

if ($selectedYear < 2000 || $selectedYear > 2100) {
    $selectedYear = (int)date('Y');
}

// Fetch released payroll records only
$query = "
    SELECT
        pr.payroll_id,
        pr.payroll_period_id,
        pr.employee_id,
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
        pr.generated_at,
        pr.reviewed_at,
        pr.approved_at,
        pr.released_at,
        pr.remarks,

        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.payment_date

    FROM payroll_records pr

    LEFT JOIN payroll_periods pp
        ON pr.payroll_period_id = pp.payroll_period_id

    WHERE pr.employee_id = ?
      AND (
            pr.payroll_status = 'Released'
            OR pr.workflow_status = 'Released'
      )
";

$params = [$employee_id];
$types = "i";

// Month filter
if ($selectedMonth > 0) {
    $query .= " AND MONTH(pp.start_date) = ?";
    $params[] = $selectedMonth;
    $types .= "i";
}

// Year filter
$query .= " AND YEAR(pp.start_date) = ?";
$params[] = $selectedYear;
$types .= "i";

$query .= "
    ORDER BY pp.start_date DESC, pr.payroll_id DESC
";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();

$result = $stmt->get_result();

$payrollRecords = [];

while ($row = $result->fetch_assoc()) {
    $payrollRecords[] = $row;
}

$stmt->close();

// Summary totals
$totalGross = 0;
$totalDeductions = 0;
$totalNet = 0;
$totalPayrollRecords = count($payrollRecords);

foreach ($payrollRecords as $record) {
    $totalGross += (float)$record['gross_pay'];
    $totalDeductions += (float)$record['total_deductions'];
    $totalNet += (float)$record['net_pay'];
}

// Helpers
function payrollEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function payrollMoney($value)
{
    return '₱' . number_format((float)$value, 2);
}

function payrollFormatDate($date)
{
    if (empty($date)) {
        return '--';
    }

    return date('M d, Y', strtotime($date));
}

function payrollStatusBadge($status)
{
    $status = trim((string)$status);

    if ($status === 'Released') {
        return '<span class="payroll-status released">
                    <i class="bi bi-check-circle me-1"></i>Released
                </span>';
    }

    return '<span class="payroll-status default">' .
        payrollEscape($status) .
        '</span>';
}

require_once 'includes/layout_header.php';
?>

<style>
.payroll-page {
    width: 100%;
}

.payroll-heading {
    margin-bottom: 24px;
}

.payroll-heading h2 {
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 6px;
}

.payroll-heading p {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 0;
}

.payroll-stat-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.payroll-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.payroll-stat-label {
    color: #64748b;
    font-size: 13px;
    font-weight: 500;
}

.payroll-stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.payroll-stat-value {
    font-size: 25px;
    font-weight: 700;
    margin-bottom: 4px;
    word-break: break-word;
}

.payroll-stat-subtitle {
    color: #64748b;
    font-size: 12px;
}

.payroll-filter-card,
.payroll-table-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.payroll-filter-card {
    padding: 20px;
    margin-bottom: 20px;
}

.payroll-table-card {
    overflow: hidden;
}

.payroll-table-header {
    padding: 18px 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.payroll-table-header h5 {
    font-size: 15px;
    font-weight: 600;
    margin: 0;
}

.payroll-table-card th {
    background: #f8fafc;
    color: #64748b;
    font-size: 12px;
    font-weight: 600;
    padding: 14px 16px;
    white-space: nowrap;
}

.payroll-table-card td {
    font-size: 13px;
    padding: 15px 16px;
    vertical-align: middle;
}

.payroll-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.payroll-status.released {
    background: #dcfce7;
    color: #15803d;
}

.payroll-status.default {
    background: #f1f5f9;
    color: #475569;
}

.payroll-empty {
    text-align: center;
    padding: 60px 20px;
}

.payroll-empty i {
    font-size: 42px;
    color: #94a3b8;
    margin-bottom: 15px;
}

.payroll-empty h5 {
    font-size: 16px;
    font-weight: 600;
}

.payroll-empty p {
    color: #64748b;
    font-size: 13px;
}

.payroll-net {
    font-weight: 700;
    color: #059669;
}

.payroll-gross {
    font-weight: 600;
}

.payroll-deductions {
    font-weight: 600;
    color: #dc2626;
}

.payroll-period {
    font-weight: 600;
    color: #0f172a;
}

.payroll-date-sub {
    font-size: 11px;
    color: #64748b;
    margin-top: 3px;
}

.payroll-summary-note {
    padding: 16px 20px;
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
    color: #64748b;
    font-size: 12px;
}

@media (max-width: 768px) {
    .payroll-stat-card {
        padding: 16px;
    }

    .payroll-stat-value {
        font-size: 21px;
    }

    .payroll-table-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
}
</style>

<div class="payroll-page">

    <!-- PAGE HEADING -->
    <div class="payroll-heading">
        <h2>My Payroll</h2>
        <p>View your released payroll records and compensation history.</p>
    </div>

    <!-- SUMMARY CARDS -->
    <div class="row g-3 mb-4">

        <!-- TOTAL GROSS -->
        <div class="col-xl-4 col-md-6">
            <div class="payroll-stat-card">

                <div class="payroll-stat-top">
                    <span class="payroll-stat-label">Total Gross Pay</span>

                    <div class="payroll-stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-wallet2"></i>
                    </div>
                </div>

                <div class="payroll-stat-value">
                    <?= payrollMoney($totalGross) ?>
                </div>

                <div class="payroll-stat-subtitle">
                    Gross pay for displayed records
                </div>

            </div>
        </div>

        <!-- TOTAL DEDUCTIONS -->
        <div class="col-xl-4 col-md-6">
            <div class="payroll-stat-card">

                <div class="payroll-stat-top">
                    <span class="payroll-stat-label">Total Deductions</span>

                    <div class="payroll-stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-dash-circle"></i>
                    </div>
                </div>

                <div class="payroll-stat-value text-danger">
                    <?= payrollMoney($totalDeductions) ?>
                </div>

                <div class="payroll-stat-subtitle">
                    Total deductions for displayed records
                </div>

            </div>
        </div>

        <!-- TOTAL NET -->
        <div class="col-xl-4 col-md-6">
            <div class="payroll-stat-card">

                <div class="payroll-stat-top">
                    <span class="payroll-stat-label">Total Net Pay</span>

                    <div class="payroll-stat-icon bg-success-subtle text-success">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                </div>

                <div class="payroll-stat-value text-success">
                    <?= payrollMoney($totalNet) ?>
                </div>

                <div class="payroll-stat-subtitle">
                    Net pay for displayed records
                </div>

            </div>
        </div>

    </div>

    <!-- PAYROLL RECORD COUNT -->
    <div class="row g-3 mb-4">

        <div class="col-md-12">

            <div class="payroll-stat-card">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="payroll-stat-label mb-2">
                            Released Payroll Records
                        </div>

                        <div class="payroll-stat-value">
                            <?= $totalPayrollRecords ?>
                        </div>

                        <div class="payroll-stat-subtitle">
                            Number of released payroll records shown
                        </div>
                    </div>

                    <div class="payroll-stat-icon bg-info-subtle text-info">
                        <i class="bi bi-file-earmark-text"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- FILTER -->
    <div class="payroll-filter-card">

        <form method="GET" class="row g-3 align-items-end">

            <div class="col-md-4">

                <label class="form-label fw-semibold">
                    Month
                </label>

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

                <label class="form-label fw-semibold">
                    Year
                </label>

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
                    Filter Payroll
                </button>

            </div>

        </form>

    </div>

    <!-- PAYROLL TABLE -->
    <div class="payroll-table-card">

        <div class="payroll-table-header">

            <h5>
                <i class="bi bi-wallet2 me-2 text-primary"></i>
                Payroll History
            </h5>

            <span class="text-muted small">
                <?= count($payrollRecords) ?> record(s)
            </span>

        </div>

        <?php if (count($payrollRecords) > 0): ?>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>

                        <tr>
                            <th>Payroll Period</th>
                            <th>Payment Date</th>
                            <th>Salary Type</th>
                            <th>Gross Pay</th>
                            <th>Deductions</th>
                            <th>Net Pay</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($payrollRecords as $record): ?>

                            <tr>

                                <!-- PERIOD -->
                                <td>

                                    <div class="payroll-period">

                                        <?= payrollEscape(
                                            $record['period_name'] ?? 'Payroll Period'
                                        ) ?>

                                    </div>

                                    <div class="payroll-date-sub">

                                        <?= payrollFormatDate($record['start_date']) ?>
                                        -
                                        <?= payrollFormatDate($record['end_date']) ?>

                                    </div>

                                </td>

                                <!-- PAYMENT DATE -->
                                <td>

                                    <?= payrollFormatDate(
                                        $record['payment_date'] ?? $record['released_at']
                                    ) ?>

                                </td>

                                <!-- SALARY TYPE -->
                                <td>

                                    <?= payrollEscape(
                                        $record['salary_type'] ?? 'N/A'
                                    ) ?>

                                </td>

                                <!-- GROSS -->
                                <td class="payroll-gross">

                                    <?= payrollMoney($record['gross_pay']) ?>

                                </td>

                                <!-- DEDUCTIONS -->
                                <td class="payroll-deductions">

                                    <?= payrollMoney($record['total_deductions']) ?>

                                </td>

                                <!-- NET -->
                                <td class="payroll-net">

                                    <?= payrollMoney($record['net_pay']) ?>

                                </td>

                                <!-- STATUS -->
                                <td>

                                    <?= payrollStatusBadge(
                                        $record['payroll_status'] === 'Released'
                                            ? $record['payroll_status']
                                            : $record['workflow_status']
                                    ) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <div class="payroll-summary-note">

                <i class="bi bi-info-circle me-1"></i>

                Only released payroll records are displayed.
                Payroll calculations and statutory deductions are generated
                by the existing payroll system.

            </div>

        <?php else: ?>

            <div class="payroll-empty">

                <i class="bi bi-wallet2 d-block"></i>

                <h5>No Released Payroll Records</h5>

                <p>
                    No released payroll records were found for
                    <?= $selectedMonth > 0
                        ? payrollEscape(date('F', mktime(0, 0, 0, $selectedMonth, 1)))
                        : 'the selected period' ?>
                    <?= $selectedYear ?>.
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php require_once 'includes/layout_footer.php'; ?>
