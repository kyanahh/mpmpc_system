
<?php
require_once '../includes/auth.php';
requireRole(['Administrator']);

$pageTitle = 'Payroll Review';
$currentPage = 'payroll_review';
$basePath = '../';

$success = $_SESSION['payroll_review_success'] ?? '';
unset($_SESSION['payroll_review_success']);

$error = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
========================================================
REVIEW PAYROLL RECORDS
========================================================
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid security token.';
    } else {

        $periodId = (int)($_POST['period_id'] ?? 0);

        if ($periodId <= 0) {
            $error = 'Invalid payroll period.';
        } else {

            /*
            Only Draft payroll records can be marked Reviewed.
            */

            $stmt = $conn->prepare("
                UPDATE payroll_records
                SET
                    payroll_status = 'Reviewed',
                    reviewed_by = ?,
                    reviewed_at = NOW(),
                    updated_at = NOW()
                WHERE payroll_period_id = ?
                  AND payroll_status = 'Draft'
            ");

            if ($stmt) {

                $adminId = $_SESSION['user_id'] ?? 0;

                $stmt->bind_param(
                    "ii",
                    $adminId,
                    $periodId
                );

                if ($stmt->execute()) {

                    $affectedRows = $stmt->affected_rows;

                    if ($affectedRows > 0) {

                        if (function_exists('logActivity')) {

                            logActivity(
                                $_SESSION['user_id'] ?? null,
                                'UPDATE',
                                'Payroll Review',
                                $periodId,
                                'Marked payroll records as Reviewed.'
                            );

                        }

                        $_SESSION['payroll_review_success'] =
                            $affectedRows .
                            ' payroll record(s) marked as Reviewed successfully.';

                    } else {

                        $_SESSION['payroll_review_success'] =
                            'No Draft payroll records were found to review.';
                    }

                    $stmt->close();

                    header(
                        'Location: payroll_review.php?period_id=' .
                        $periodId
                    );

                    exit;

                } else {

                    $error = 'Database error: ' . $stmt->error;
                }

                $stmt->close();

            } else {

                $error = 'Unable to prepare payroll review query.';
            }
        }
    }
}

/*
========================================================
PAYROLL PERIODS
========================================================
*/

$periods = [];

$periodResult = $conn->query("
    SELECT
        payroll_period_id,
        period_name,
        start_date,
        end_date,
        payroll_status
    FROM payroll_periods
    ORDER BY start_date DESC
");

if ($periodResult) {

    while ($row = $periodResult->fetch_assoc()) {
        $periods[] = $row;
    }
}

/*
========================================================
SELECT PAYROLL PERIOD
========================================================
*/

$selectedPeriodId = isset($_GET['period_id'])
    ? (int)$_GET['period_id']
    : 0;

if ($selectedPeriodId <= 0 && !empty($periods)) {
    $selectedPeriodId = (int)$periods[0]['payroll_period_id'];
}

$selectedPeriod = null;

foreach ($periods as $period) {

    if ((int)$period['payroll_period_id'] === $selectedPeriodId) {
        $selectedPeriod = $period;
        break;
    }
}

/*
========================================================
PAYROLL RECORDS
========================================================
*/

$payrollRecords = [];

$totalEmployees = 0;
$totalGrossPay = 0;
$totalDeductions = 0;
$totalNetPay = 0;

$draftCount = 0;
$reviewedCount = 0;
$approvedCount = 0;
$releasedCount = 0;

if ($selectedPeriod) {

    $stmt = $conn->prepare("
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
            pr.generated_at,
            pr.reviewed_at,

            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.suffix,
            e.position,

            psd.sss_employee_share,
            psd.sss_employer_share,
            psd.sss_employer_ec_share,

            psd.philhealth_employee_share,
            psd.philhealth_employer_share,

            psd.pagibig_employee_share,
            psd.pagibig_employer_share,

            psd.bir_withholding_tax,

            psd.total_employee_deductions,
            psd.total_employer_contributions

        FROM payroll_records pr

        INNER JOIN employees e
            ON e.employee_id = pr.employee_id

        LEFT JOIN payroll_statutory_deductions psd
            ON psd.payroll_id = pr.payroll_id

        WHERE pr.payroll_period_id = ?

        ORDER BY e.last_name ASC, e.first_name ASC
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $selectedPeriodId
        );

        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            $payrollRecords[] = $row;

            $totalEmployees++;

            $totalGrossPay += (float)$row['gross_pay'];

            $totalDeductions +=
                (float)$row['total_deductions'];

            $totalNetPay +=
                (float)$row['net_pay'];

            switch ($row['payroll_status']) {

                case 'Draft':
                    $draftCount++;
                    break;

                case 'Reviewed':
                    $reviewedCount++;
                    break;

                case 'Approved':
                    $approvedCount++;
                    break;

                case 'Released':
                    $releasedCount++;
                    break;
            }
        }

        $stmt->close();
    }
}

/*
========================================================
SEARCH
========================================================
*/

$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $payrollRecords = array_filter(
        $payrollRecords,
        function ($row) use ($search) {

            $employeeName =
                $row['first_name'] . ' ' .
                $row['middle_name'] . ' ' .
                $row['last_name'];

            return
                stripos(
                    $row['employee_code'],
                    $search
                ) !== false

                ||

                stripos(
                    $employeeName,
                    $search
                ) !== false;
        }
    );
}

include '../includes/header.php';
?>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

        <!-- PAGE HEADER -->

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

            <div>

                <h3 class="fw-bold mb-1">
                    <i class="bi bi-clipboard-check text-primary me-2"></i>
                    Payroll Review
                </h3>

                <p class="text-muted mb-0">
                    Review generated payroll records before they proceed to approval.
                </p>

            </div>

        </div>

        <!-- ALERTS -->

        <?php if ($success): ?>

            <div class="alert alert-success alert-dismissible fade show">

                <i class="bi bi-check-circle me-2"></i>

                <?= htmlspecialchars($success) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>

            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="alert alert-danger alert-dismissible fade show">

                <i class="bi bi-exclamation-circle me-2"></i>

                <?= htmlspecialchars($error) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>

            </div>

        <?php endif; ?>

        <!-- PAYROLL PERIOD SELECTOR -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <form method="GET"
                      class="row g-3 align-items-end">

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
                                    <?= (
                                        (int)$period['payroll_period_id']
                                        === $selectedPeriodId
                                    ) ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($period['period_name']) ?>

                                    (
                                    <?= date(
                                        'M d, Y',
                                        strtotime($period['start_date'])
                                    ) ?>

                                    -

                                    <?= date(
                                        'M d, Y',
                                        strtotime($period['end_date'])
                                    ) ?>
                                    )

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-3">

                        <button type="submit"
                                class="btn btn-primary w-100">

                            <i class="bi bi-search me-1"></i>
                            Load Period

                        </button>

                    </div>

                </form>

            </div>

        </div>

        <?php if ($selectedPeriod): ?>

            <!-- PERIOD INFORMATION -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-body">

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">

                        <div>

                            <h5 class="fw-bold mb-1">

                                <?= htmlspecialchars(
                                    $selectedPeriod['period_name']
                                ) ?>

                            </h5>

                            <small class="text-muted">
                                Selected payroll period
                            </small>

                        </div>

                        <span class="badge bg-primary fs-6">

                            <?= htmlspecialchars(
                                $selectedPeriod['payroll_status']
                            ) ?>

                        </span>

                    </div>

                    <div class="row g-3">

                        <div class="col-md-4">

                            <div class="border rounded p-3 h-100">

                                <div class="text-muted small">
                                    Start Date
                                </div>

                                <h6 class="fw-bold mb-0">

                                    <?= date(
                                        'F d, Y',
                                        strtotime(
                                            $selectedPeriod['start_date']
                                        )
                                    ) ?>

                                </h6>

                            </div>

                        </div>

                        <div class="col-md-4">

                            <div class="border rounded p-3 h-100">

                                <div class="text-muted small">
                                    End Date
                                </div>

                                <h6 class="fw-bold mb-0">

                                    <?= date(
                                        'F d, Y',
                                        strtotime(
                                            $selectedPeriod['end_date']
                                        )
                                    ) ?>

                                </h6>

                            </div>

                        </div>

                        <div class="col-md-4">

                            <div class="border rounded p-3 h-100">

                                <div class="text-muted small">
                                    Payroll Status
                                </div>

                                <h6 class="fw-bold mb-0">

                                    <?= htmlspecialchars(
                                        $selectedPeriod['payroll_status']
                                    ) ?>

                                </h6>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- SUMMARY CARDS -->

            <div class="row g-3 mb-4">

                <div class="col-md-6 col-xl-3">

                    <div class="card border-0 shadow-sm h-100">

                        <div class="card-body">

                            <div class="text-muted small">
                                Employees
                            </div>

                            <h3 class="fw-bold mb-0">
                                <?= $totalEmployees ?>
                            </h3>

                            <i class="bi bi-people text-primary fs-4"></i>

                        </div>

                    </div>

                </div>

                <div class="col-md-6 col-xl-3">

                    <div class="card border-0 shadow-sm h-100">

                        <div class="card-body">

                            <div class="text-muted small">
                                Total Gross Pay
                            </div>

                            <h4 class="fw-bold text-success mb-0">

                                ₱<?= number_format(
                                    $totalGrossPay,
                                    2
                                ) ?>

                            </h4>

                        </div>

                    </div>

                </div>

                <div class="col-md-6 col-xl-3">

                    <div class="card border-0 shadow-sm h-100">

                        <div class="card-body">

                            <div class="text-muted small">
                                Total Deductions
                            </div>

                            <h4 class="fw-bold text-danger mb-0">

                                ₱<?= number_format(
                                    $totalDeductions,
                                    2
                                ) ?>

                            </h4>

                        </div>

                    </div>

                </div>

                <div class="col-md-6 col-xl-3">

                    <div class="card border-0 shadow-sm h-100">

                        <div class="card-body">

                            <div class="text-muted small">
                                Total Net Pay
                            </div>

                            <h4 class="fw-bold text-primary mb-0">

                                ₱<?= number_format(
                                    $totalNetPay,
                                    2
                                ) ?>

                            </h4>

                        </div>

                    </div>

                </div>

            </div>

            <!-- REVIEW STATUS -->

            <div class="row g-3 mb-4">

                <div class="col-md-3">

                    <div class="card border-0 shadow-sm">

                        <div class="card-body">

                            <div class="text-muted small">
                                Draft
                            </div>

                            <h4 class="fw-bold mb-0">
                                <?= $draftCount ?>
                            </h4>

                        </div>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="card border-0 shadow-sm">

                        <div class="card-body">

                            <div class="text-muted small">
                                Reviewed
                            </div>

                            <h4 class="fw-bold text-info mb-0">
                                <?= $reviewedCount ?>
                            </h4>

                        </div>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="card border-0 shadow-sm">

                        <div class="card-body">

                            <div class="text-muted small">
                                Approved
                            </div>

                            <h4 class="fw-bold text-success mb-0">
                                <?= $approvedCount ?>
                            </h4>

                        </div>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="card border-0 shadow-sm">

                        <div class="card-body">

                            <div class="text-muted small">
                                Released
                            </div>

                            <h4 class="fw-bold text-primary mb-0">
                                <?= $releasedCount ?>
                            </h4>

                        </div>

                    </div>

                </div>

            </div>

            <!-- SEARCH -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-body">

                    <form method="GET"
                          class="row g-3 align-items-end">

                        <input type="hidden"
                               name="period_id"
                               value="<?= $selectedPeriodId ?>">

                        <div class="col-md-9">

                            <label class="form-label fw-semibold">
                                Search Employee
                            </label>

                            <input type="text"
                                   name="search"
                                   class="form-control"
                                   placeholder="Employee code or name..."
                                   value="<?= htmlspecialchars($search) ?>">

                        </div>

                        <div class="col-md-3">

                            <button type="submit"
                                    class="btn btn-outline-primary w-100">

                                <i class="bi bi-search me-1"></i>
                                Search

                            </button>

                        </div>

                    </form>

                </div>

            </div>

            <!-- PAYROLL TABLE -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">

                        <h5 class="fw-semibold mb-0">

                            <i class="bi bi-table text-primary me-2"></i>
                            Payroll Records

                        </h5>

                        <?php if ($draftCount > 0): ?>

                            <button type="button"
                                    class="btn btn-success"
                                    data-bs-toggle="modal"
                                    data-bs-target="#reviewPayrollModal">

                                <i class="bi bi-check-circle me-1"></i>
                                Mark Draft Payroll as Reviewed

                            </button>

                        <?php endif; ?>

                    </div>

                </div>

                <div class="card-body">

                    <div class="table-responsive">

                        <table class="table table-hover align-middle">

                            <thead class="table-light text-nowrap">

                                <tr>

                                    <th>Employee Code</th>
                                    <th>Employee Name</th>
                                    <th>Salary Type</th>
                                    <th>Days</th>
                                    <th>Hours</th>
                                    <th>Gross Pay</th>
                                    <th>Deductions</th>
                                    <th>Net Pay</th>
                                    <th>Status</th>
                                    <th class="text-center">Details</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php if (empty($payrollRecords)): ?>

                                    <tr>

                                        <td colspan="10"
                                            class="text-center py-5 text-muted">

                                            <i class="bi bi-inbox fs-1"></i>

                                            <p class="mt-2 mb-0">
                                                No payroll records found for this period.
                                            </p>

                                        </td>

                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($payrollRecords as $row): ?>

                                        <?php
                                            $sssEmployee = (float)($row['sss_employee_share'] ?? 0);
                                            $philhealthEmployee = (float)($row['philhealth_employee_share'] ?? 0);
                                            $pagibigEmployee = (float)($row['pagibig_employee_share'] ?? 0);
                                            $birTax = (float)($row['bir_withholding_tax'] ?? 0);

                                            $statutoryEmployeeDeductions =
                                                $sssEmployee +
                                                $philhealthEmployee +
                                                $pagibigEmployee +
                                                $birTax;

                                            /*
                                            Remaining deductions are currently treated as
                                            other deductions, such as attendance-related deductions.
                                            */

                                            $otherDeductions = max(
                                                0,
                                                (float)$row['total_deductions']
                                                - $statutoryEmployeeDeductions
                                            );

                                            $employeeName =
                                                trim(
                                                    $row['first_name'] . ' ' .
                                                    $row['middle_name'] . ' ' .
                                                    $row['last_name'] . ' ' .
                                                    $row['suffix']
                                                );

                                        $badgeClass = 'secondary';

                                        if (
                                            $row['payroll_status']
                                            === 'Draft'
                                        ) {
                                            $badgeClass = 'secondary';
                                        } elseif (
                                            $row['payroll_status']
                                            === 'Reviewed'
                                        ) {
                                            $badgeClass = 'info';
                                        } elseif (
                                            $row['payroll_status']
                                            === 'Approved'
                                        ) {
                                            $badgeClass = 'success';
                                        } elseif (
                                            $row['payroll_status']
                                            === 'Released'
                                        ) {
                                            $badgeClass = 'primary';
                                        }

                                        ?>

                                        <tr>

                                            <td class="text-nowrap fw-semibold">

                                                <?= htmlspecialchars(
                                                    $row['employee_code']
                                                ) ?>

                                            </td>

                                            <td class="text-nowrap">

                                                <?= htmlspecialchars(
                                                    $employeeName
                                                ) ?>

                                            </td>

                                            <td>

                                                <?= htmlspecialchars(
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

                                            <td class="text-nowrap text-success fw-semibold">

                                                ₱<?= number_format(
                                                    (float)$row['gross_pay'],
                                                    2
                                                ) ?>

                                            </td>

                                            <td class="text-nowrap">

                                                ₱<?= number_format(
                                                    (float)$row['total_deductions'],
                                                    2
                                                ) ?>

                                            </td>

                                            <td class="text-nowrap text-primary fw-semibold">

                                                ₱<?= number_format(
                                                    (float)$row['net_pay'],
                                                    2
                                                ) ?>

                                            </td>

                                            <td>
                                                <span class="badge bg-<?= $badgeClass ?>">
                                                    <?= htmlspecialchars($row['payroll_status']) ?>
                                                </span>
                                            </td>

                                            <td class="text-center">

                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#breakdownModal<?= (int)$row['payroll_id'] ?>">

                                                    <i class="bi bi-eye me-1"></i>
                                                    View

                                                </button>

                                            </td>

                                        </tr>


                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                            <?php if (!empty($payrollRecords)): ?>

                                <tfoot class="table-light fw-bold">

                                    <tr>

                                        <td colspan="6"
                                            class="text-end">
                                            TOTAL
                                        </td>

                                        <td class="text-success">

                                            ₱<?= number_format(
                                                $totalGrossPay,
                                                2
                                            ) ?>

                                        </td>

                                        <td>

                                            ₱<?= number_format(
                                                $totalDeductions,
                                                2
                                            ) ?>

                                        </td>

                                        <td class="text-primary">

                                            ₱<?= number_format(
                                                $totalNetPay,
                                                2
                                            ) ?>

                                        </td>

                                        <td></td>

                                    </tr>

                                </tfoot>

                            <?php endif; ?>

                                   

                        </table>

                    </div>

                </div>

            </div>

            <?php foreach ($payrollRecords as $row): ?>

                                                         <!-- PAYROLL BREAKDOWN MODAL -->

                                    <div class="modal fade"
                                        id="breakdownModal<?= (int)$row['payroll_id'] ?>"
                                        tabindex="-1"
                                        aria-hidden="true">

                                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">

                                            <div class="modal-content border-0 shadow">

                                                <div class="modal-header bg-primary text-white">

                                                    <div>

                                                        <h5 class="modal-title fw-bold">

                                                            Payroll Breakdown

                                                        </h5>

                                                        <small>

                                                            <?= htmlspecialchars($row['employee_code']) ?>

                                                            -

                                                            <?= htmlspecialchars($employeeName) ?>

                                                        </small>

                                                    </div>

                                                    <button type="button"
                                                            class="btn-close btn-close-white"
                                                            data-bs-dismiss="modal">

                                                    </button>

                                                </div>

                                                <div class="modal-body">

                                                    <!-- EMPLOYEE INFORMATION -->

                                                    <div class="card border-0 bg-light mb-3">

                                                        <div class="card-body">

                                                            <div class="row g-3">

                                                                <div class="col-md-6">

                                                                    <div class="text-muted small">
                                                                        Employee
                                                                    </div>

                                                                    <div class="fw-semibold">

                                                                        <?= htmlspecialchars($employeeName) ?>

                                                                    </div>

                                                                </div>

                                                                <div class="col-md-6">

                                                                    <div class="text-muted small">
                                                                        Employee Code
                                                                    </div>

                                                                    <div class="fw-semibold">

                                                                        <?= htmlspecialchars($row['employee_code']) ?>

                                                                    </div>

                                                                </div>

                                                                <div class="col-md-6">

                                                                    <div class="text-muted small">
                                                                        Position
                                                                    </div>

                                                                    <div class="fw-semibold">

                                                                        <?= htmlspecialchars($row['position'] ?? 'N/A') ?>

                                                                    </div>

                                                                </div>

                                                                <div class="col-md-6">

                                                                    <div class="text-muted small">
                                                                        Salary Type
                                                                    </div>

                                                                    <div class="fw-semibold">

                                                                        <?= htmlspecialchars($row['salary_type']) ?>

                                                                    </div>

                                                                </div>

                                                            </div>

                                                        </div>

                                                    </div>

                                                    <!-- ATTENDANCE SUMMARY -->

                                                    <h6 class="fw-bold mb-3">

                                                        <i class="bi bi-clock-history text-primary me-2"></i>

                                                        Attendance Summary

                                                    </h6>

                                                    <div class="row g-3 mb-4">

                                                        <div class="col-md-4">

                                                            <div class="border rounded p-3">

                                                                <div class="text-muted small">
                                                                    Days Worked
                                                                </div>

                                                                <h5 class="fw-bold mb-0">

                                                                    <?= number_format(
                                                                        (float)$row['days_worked'],
                                                                        2
                                                                    ) ?>

                                                                </h5>

                                                            </div>

                                                        </div>

                                                        <div class="col-md-4">

                                                            <div class="border rounded p-3">

                                                                <div class="text-muted small">
                                                                    Hours Worked
                                                                </div>

                                                                <h5 class="fw-bold mb-0">

                                                                    <?= number_format(
                                                                        (float)$row['hours_worked'],
                                                                        2
                                                                    ) ?>

                                                                </h5>

                                                            </div>

                                                        </div>

                                                        <div class="col-md-4">

                                                            <div class="border rounded p-3">

                                                                <div class="text-muted small">
                                                                    Overtime Hours
                                                                </div>

                                                                <h5 class="fw-bold text-success mb-0">

                                                                    <?= number_format(
                                                                        (float)$row['overtime_hours'],
                                                                        2
                                                                    ) ?>

                                                                </h5>

                                                            </div>

                                                        </div>

                                                        <div class="col-md-6">

                                                            <div class="border rounded p-3">

                                                                <div class="text-muted small">
                                                                    Late Minutes
                                                                </div>

                                                                <h5 class="fw-bold text-warning mb-0">

                                                                    <?= (int)$row['late_minutes'] ?>

                                                                    minutes

                                                                </h5>

                                                            </div>

                                                        </div>

                                                        <div class="col-md-6">

                                                            <div class="border rounded p-3">

                                                                <div class="text-muted small">
                                                                    Undertime Minutes
                                                                </div>

                                                                <h5 class="fw-bold text-danger mb-0">

                                                                    <?= (int)$row['undertime_minutes'] ?>

                                                                    minutes

                                                                </h5>

                                                            </div>

                                                        </div>

                                                    </div>

                                                    <!-- GROSS PAY -->

                                                    <h6 class="fw-bold mb-3">

                                                        <i class="bi bi-wallet2 text-success me-2"></i>

                                                        Earnings

                                                    </h6>

                                                    <div class="table-responsive mb-4">

                                                        <table class="table table-bordered align-middle">

                                                            <tbody>

                                                                <tr>

                                                                    <td>
                                                                        Basic Salary
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            (float)$row['basic_salary'],
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        Salary Type
                                                                    </td>

                                                                    <td class="text-end">

                                                                        <?= htmlspecialchars($row['salary_type']) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        Overtime Hours
                                                                    </td>

                                                                    <td class="text-end">

                                                                        <?= number_format(
                                                                            (float)$row['overtime_hours'],
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr class="table-success fw-bold">

                                                                    <td>
                                                                        Gross Pay
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            (float)$row['gross_pay'],
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                            </tbody>

                                                        </table>

                                                    </div>

                                                    <!-- EMPLOYEE DEDUCTIONS -->

                                                    <h6 class="fw-bold mb-3">

                                                        <i class="bi bi-dash-circle text-danger me-2"></i>

                                                        Employee Deductions

                                                    </h6>

                                                    <div class="table-responsive mb-4">

                                                        <table class="table table-bordered align-middle">

                                                            <thead class="table-light">

                                                                <tr>

                                                                    <th>Deduction</th>

                                                                    <th class="text-end">
                                                                        Amount
                                                                    </th>

                                                                </tr>

                                                            </thead>

                                                            <tbody>

                                                                <tr>

                                                                    <td>
                                                                        SSS Employee Share
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            $sssEmployee,
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        PhilHealth Employee Share
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            $philhealthEmployee,
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        Pag-IBIG Employee Share
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            $pagibigEmployee,
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        BIR Withholding Tax
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            $birTax,
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        Other / Attendance-Related Deductions
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            $otherDeductions,
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr class="table-danger fw-bold">

                                                                    <td>
                                                                        Total Employee Deductions
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            (float)$row['total_deductions'],
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                            </tbody>

                                                        </table>

                                                    </div>

                                                    <!-- EMPLOYER CONTRIBUTIONS -->

                                                    <h6 class="fw-bold mb-3">

                                                        <i class="bi bi-building text-info me-2"></i>

                                                        Employer Contributions

                                                    </h6>

                                                    <div class="table-responsive mb-4">

                                                        <table class="table table-bordered align-middle">

                                                            <tbody>

                                                                <tr>

                                                                    <td>
                                                                        SSS Employer Share
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            (float)($row['sss_employer_share'] ?? 0),
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        SSS Employer EC Share
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            (float)($row['sss_employer_ec_share'] ?? 0),
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        PhilHealth Employer Share
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            (float)($row['philhealth_employer_share'] ?? 0),
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                                <tr>

                                                                    <td>
                                                                        Pag-IBIG Employer Share
                                                                    </td>

                                                                    <td class="text-end">

                                                                        ₱<?= number_format(
                                                                            (float)($row['pagibig_employer_share'] ?? 0),
                                                                            2
                                                                        ) ?>

                                                                    </td>

                                                                </tr>

                                                            </tbody>

                                                        </table>

                                                    </div>

                                                    <!-- NET PAY -->

                                                    <div class="card border-0 bg-primary text-white">

                                                        <div class="card-body">

                                                            <div class="row align-items-center">

                                                                <div class="col-6">

                                                                    <div class="small">
                                                                        Gross Pay
                                                                    </div>

                                                                    <h6 class="mb-0">

                                                                        ₱<?= number_format(
                                                                            (float)$row['gross_pay'],
                                                                            2
                                                                        ) ?>

                                                                    </h6>

                                                                </div>

                                                                <div class="col-6 text-end">

                                                                    <div class="small">
                                                                        Total Deductions
                                                                    </div>

                                                                    <h6 class="mb-0">

                                                                        ₱<?= number_format(
                                                                            (float)$row['total_deductions'],
                                                                            2
                                                                        ) ?>

                                                                    </h6>

                                                                </div>

                                                            </div>

                                                            <hr class="border-light">

                                                            <div class="text-center">

                                                                <div class="small">
                                                                    NET PAY
                                                                </div>

                                                                <h2 class="fw-bold mb-0">

                                                                    ₱<?= number_format(
                                                                        (float)$row['net_pay'],
                                                                        2
                                                                    ) ?>

                                                                </h2>

                                                            </div>

                                                        </div>

                                                    </div>

                                                </div>

                                                <div class="modal-footer">

                                                    <button type="button"
                                                            class="btn btn-secondary"
                                                            data-bs-dismiss="modal">

                                                        Close

                                                    </button>

                                                </div>

                                            </div>

                                        </div>

                                    </div>
                                    <!-- END PAYROLL BREAKDOWN MODAL -->
            
            <?php endforeach; ?>

            <!-- REVIEW INSTRUCTIONS -->

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-white py-3">

                    <h5 class="fw-semibold mb-0">

                        <i class="bi bi-info-circle text-primary me-2"></i>
                        Payroll Review Guidelines

                    </h5>

                </div>

                <div class="card-body">

                    <ul class="mb-0">

                        <li class="mb-2">
                            Verify employee attendance, overtime, late minutes and undertime.
                        </li>

                        <li class="mb-2">
                            Check gross pay, deductions and net pay for each employee.
                        </li>

                        <li class="mb-2">
                            Review SSS, PhilHealth, Pag-IBIG and BIR withholding tax computations.
                        </li>

                        <li class="mb-2">
                            Draft payroll records can be marked Reviewed using the action above.
                        </li>

                        <li>
                            Reviewed payroll records will proceed to the payroll approval workflow in the next module.
                        </li>

                    </ul>

                </div>

            </div>

        <?php else: ?>

            <div class="alert alert-warning">

                <i class="bi bi-exclamation-triangle me-2"></i>

                No payroll periods are currently available.

            </div>

        <?php endif; ?>

    </div>

</div>

<!-- =====================================================
     CONFIRM PAYROLL REVIEW MODAL
===================================================== -->

<div class="modal fade"
     id="reviewPayrollModal"
     tabindex="-1"
     aria-labelledby="reviewPayrollModalLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content border-0 shadow">

            <!-- MODAL HEADER -->

            <div class="modal-header">

                <h5 class="modal-title fw-bold"
                    id="reviewPayrollModalLabel">

                    <i class="bi bi-clipboard-check text-success me-2"></i>
                    Confirm Payroll Review

                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close">

                </button>

            </div>

            <!-- MODAL BODY -->

            <div class="modal-body">

                <div class="text-center py-3">

                    <div class="mb-3">

                        <i class="bi bi-check-circle-fill text-success"
                           style="font-size: 3.5rem;">

                        </i>

                    </div>

                    <h5 class="fw-bold">
                        Mark Payroll as Reviewed?
                    </h5>

                    <p class="text-muted mb-3">

                        You are about to mark all Draft payroll
                        records for the selected payroll period
                        as Reviewed.

                    </p>

                </div>

                <div class="alert alert-warning mb-0">

                    <i class="bi bi-exclamation-triangle me-2"></i>

                    <strong>Reminder:</strong>

                    Please ensure that employee attendance,
                    gross pay, deductions and net pay have
                    been checked before proceeding.

                </div>

            </div>

            <!-- MODAL FOOTER -->

            <div class="modal-footer">

                <button type="button"
                        class="btn btn-light border"
                        data-bs-dismiss="modal">

                    <i class="bi bi-x-circle me-1"></i>
                    Cancel

                </button>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars(
                               $_SESSION['csrf_token']
                           ) ?>">

                    <input type="hidden"
                           name="period_id"
                           value="<?= (int)$selectedPeriodId ?>">

                    <button type="submit"
                            class="btn btn-success">

                        <i class="bi bi-check-circle me-1"></i>
                        Confirm Review

                    </button>

                </form>

            </div>

        </div>

    </div>

</div>

<?php include '../includes/footer.php'; ?>
