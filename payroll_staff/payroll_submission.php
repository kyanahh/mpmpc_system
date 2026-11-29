
<?php
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'Payroll Submission';
$currentPage = 'payroll_submission';

date_default_timezone_set('Asia/Manila');

// ======================================================
// HELPERS
// ======================================================

function ps_e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function ps_money($value): string {
    return '₱' . number_format((float)$value, 2);
}

function ps_status_class($status): string {
    switch ($status) {
        case 'Draft':
            return 'secondary';
        case 'Reviewed':
            return 'warning';
        case 'Approved':
            return 'success';
        case 'Released':
            return 'primary';
        case 'Rejected':
            return 'danger';
        case 'Pending Approval':
            return 'warning';
        default:
            return 'secondary';
    }
}

// ======================================================
// SESSION / SECURITY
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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ======================================================
// SUBMIT REVIEWED PAYROLL TO ADMIN
// ======================================================

$message = '';
$messageType = 'danger';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['submit_for_admin'])
) {

    $submittedToken = $_POST['csrf_token'] ?? '';

    $payrollPeriodId = (int)(
        $_POST['payroll_period_id'] ?? 0
    );

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $submittedToken
        )
    ) {

        $message = 'Invalid security token. Please refresh the page.';

    } elseif ($payrollPeriodId <= 0) {

        $message = 'Invalid payroll period.';

    } else {

        try {

            $conn->begin_transaction();

            // Lock all payroll records in the selected period
            $stmt = $conn->prepare("
                SELECT
                    payroll_id,
                    payroll_status,
                    workflow_status
                FROM payroll_records
                WHERE payroll_period_id = ?
                FOR UPDATE
            ");

            if (!$stmt) {
                throw new Exception(
                    'Unable to load payroll records.'
                );
            }

            $stmt->bind_param(
                'i',
                $payrollPeriodId
            );

            $stmt->execute();

            $result = $stmt->get_result();

            $records = [];

            while ($row = $result->fetch_assoc()) {
                $records[] = $row;
            }

            $stmt->close();

            if (empty($records)) {
                throw new Exception(
                    'No payroll records found for this payroll period.'
                );
            }

            // Verify that all payroll records are still Draft
            foreach ($records as $record) {

                if (
                    $record['payroll_status'] !== 'Draft'
                    && !(
                        $record['payroll_status'] === 'Reviewed'
                        && $record['workflow_status'] === 'Pending Approval'
                    )
                ) {

                    throw new Exception(
                        'This payroll period contains records that are already processed or cannot be submitted.'
                    );
                }
            }

            // Prevent duplicate submission
            $alreadySubmitted = false;

            foreach ($records as $record) {

                if (
                    $record['payroll_status'] === 'Reviewed'
                    && $record['workflow_status'] === 'Pending Approval'
                ) {
                    $alreadySubmitted = true;
                }
            }

            if ($alreadySubmitted) {

                throw new Exception(
                    'This payroll period has already been submitted to Admin.'
                );
            }

            // Submit entire payroll period
            $stmt = $conn->prepare("
                UPDATE payroll_records
                SET payroll_status = 'Reviewed',
                    workflow_status = 'Pending Approval',
                    reviewed_by = ?,
                    reviewed_at = NOW(),
                    submitted_by = ?,
                    submitted_at = NOW()
                WHERE payroll_period_id = ?
                  AND payroll_status = 'Draft'
            ");

            if (!$stmt) {
                throw new Exception(
                    'Unable to submit payroll.'
                );
            }

            $stmt->bind_param(
                'iii',
                $userId,
                $userId,
                $payrollPeriodId
            );

            $stmt->execute();

            $affectedRows = $stmt->affected_rows;

            $stmt->close();

            if ($affectedRows <= 0) {
                throw new Exception(
                    'No Draft payroll records were updated.'
                );
            }

            // Log submission history if table exists
            $historyTableCheck = $conn->query("
                SHOW TABLES LIKE 'payroll_approval_history'
            ");

            if (
                $historyTableCheck
                && $historyTableCheck->num_rows > 0
            ) {

                $historyStmt = $conn->prepare("
                    INSERT INTO payroll_approval_history
                    (
                        payroll_period_id,
                        action,
                        performed_by,
                        action_date,
                        remarks
                    )
                    VALUES (?, 'Submitted', ?, NOW(), ?)
                ");

                if ($historyStmt) {

                    $remarks =
                        'Payroll Staff reviewed and submitted payroll for Admin approval.';

                    $historyStmt->bind_param(
                        'iis',
                        $payrollPeriodId,
                        $userId,
                        $remarks
                    );

                    $historyStmt->execute();
                    $historyStmt->close();
                }
            }

            $conn->commit();

            $message =
                'Payroll has been reviewed and successfully submitted to Admin for approval.';

            $messageType = 'success';

        } catch (Throwable $e) {

            $conn->rollback();

            $message = $e->getMessage();
            $messageType = 'danger';
        }
    }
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
// SELECTED PAYROLL PERIOD
// ======================================================

$selectedPeriodId = (int)(
    $_GET['period_id']
    ?? $_POST['payroll_period_id']
    ?? 0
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
// PAYROLL RECORDS
// ======================================================

$payrollRecords = [];

$employeeCount = 0;
$totalGrossPay = 0;
$totalDeductions = 0;
$totalNetPay = 0;

$draftCount = 0;
$reviewedCount = 0;
$approvedCount = 0;
$releasedCount = 0;

if ($selectedPeriodId > 0) {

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
            pr.workflow_status,

            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.position

        FROM payroll_records pr

        INNER JOIN employees e
            ON e.employee_id = pr.employee_id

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

            $payrollRecords[] = $row;

            $employeeCount++;

            $totalGrossPay += (float)$row['gross_pay'];
            $totalDeductions += (float)$row['total_deductions'];
            $totalNetPay += (float)$row['net_pay'];

            if ($row['payroll_status'] === 'Draft') {
                $draftCount++;
            }

            if ($row['payroll_status'] === 'Reviewed') {
                $reviewedCount++;
            }

            if ($row['payroll_status'] === 'Approved') {
                $approvedCount++;
            }

            if ($row['payroll_status'] === 'Released') {
                $releasedCount++;
            }
        }

        $stmt->close();
    }
}

// ======================================================
// STATUTORY BREAKDOWNS
// ======================================================

$breakdowns = [];

if (!empty($payrollRecords)) {

    $payrollIds = array_map(
        function ($row) {
            return (int)$row['payroll_id'];
        },
        $payrollRecords
    );

    $placeholders = implode(
        ',',
        array_fill(0, count($payrollIds), '?')
    );

    $types = str_repeat('i', count($payrollIds));

    $stmt = $conn->prepare("
        SELECT *
        FROM payroll_statutory_deductions
        WHERE payroll_id IN ($placeholders)
    ");

    if ($stmt) {

        $stmt->bind_param(
            $types,
            ...$payrollIds
        );

        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            $breakdowns[
                (int)$row['payroll_id']
            ] = $row;
        }

        $stmt->close();
    }
}

// ======================================================
// PAGE
// ======================================================

require_once 'includes/layout_header.php';
?>

<div class="container-fluid">

    <!-- PAGE HEADER -->

    <div class="mb-4">

        <h2 class="fw-bold mb-1">
            <i class="bi bi-clipboard-check text-primary me-2"></i>
            Payroll Submission
        </h2>

        <p class="text-muted mb-0">
            Review generated payroll records, verify the breakdown,
            and submit the payroll period to Admin for approval.
        </p>

    </div>

    <!-- ALERTS -->

    <?php if ($message): ?>

        <div class="alert alert-<?php echo ps_e($messageType); ?>
                    alert-dismissible fade show">

            <?php echo ps_e($message); ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- WORKFLOW -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <div class="row g-3">

                <div class="col-md-4">

                    <div class="d-flex gap-3">

                        <div class="rounded-circle bg-primary-subtle
                                    text-primary p-3">

                            <i class="bi bi-calculator fs-4"></i>

                        </div>

                        <div>

                            <h6 class="fw-bold mb-1">
                                1. Generate Payroll
                            </h6>

                            <small class="text-muted">
                                Payroll Staff generates payroll
                                using attendance and salary data.
                            </small>

                        </div>

                    </div>

                </div>

                <div class="col-md-4">

                    <div class="d-flex gap-3">

                        <div class="rounded-circle bg-warning-subtle
                                    text-warning p-3">

                            <i class="bi bi-clipboard-check fs-4"></i>

                        </div>

                        <div>

                            <h6 class="fw-bold mb-1">
                                2. Review & Submit
                            </h6>

                            <small class="text-muted">
                                Verify employee earnings,
                                deductions, tax and net pay.
                            </small>

                        </div>

                    </div>

                </div>

                <div class="col-md-4">

                    <div class="d-flex gap-3">

                        <div class="rounded-circle bg-success-subtle
                                    text-success p-3">

                            <i class="bi bi-shield-check fs-4"></i>

                        </div>

                        <div>

                            <h6 class="fw-bold mb-1">
                                3. Admin Approval
                            </h6>

                            <small class="text-muted">
                                Submitted payroll will appear
                                in Admin Payroll Approval.
                            </small>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- SELECT PAYROLL PERIOD -->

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

                                    <?php echo ps_e($periodLabel); ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3">

                        <button type="submit"
                                class="btn btn-primary w-100">

                            <i class="bi bi-search me-1"></i>
                            Load Payroll Period

                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <?php if ($selectedPeriod): ?>

        <?php

        $selectedPeriodLabel =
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

        $canSubmit = (
            $employeeCount > 0
            && $draftCount === $employeeCount
        );

        ?>

        <!-- PERIOD DETAILS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <div class="d-flex justify-content-between
                            align-items-center flex-wrap gap-3">

                    <div>

                        <h5 class="fw-bold mb-1">
                            <?php echo ps_e($selectedPeriodLabel); ?>
                        </h5>

                        <small class="text-muted">
                            Selected payroll period
                        </small>

                    </div>

                    <span class="badge bg-<?php
                        echo ps_e(
                            ps_status_class(
                                $row['payroll_status']
                            )
                        ) ?>">

                        <?php
                        echo ps_e(
                            $row['payroll_status']
                        );
                        ?>

                    </span>

                </div>

                <hr>

                <div class="row g-3">

                    <div class="col-md-4">

                        <div class="border rounded p-3">

                            <small class="text-muted">
                                Start Date
                            </small>

                            <div class="fw-semibold">

                                <?php
                                echo date(
                                    'F d, Y',
                                    strtotime($selectedPeriod['start_date'])
                                );
                                ?>

                            </div>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="border rounded p-3">

                            <small class="text-muted">
                                End Date
                            </small>

                            <div class="fw-semibold">

                                <?php
                                echo date(
                                    'F d, Y',
                                    strtotime($selectedPeriod['end_date'])
                                );
                                ?>

                            </div>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="border rounded p-3">

                            <small class="text-muted">
                                Payroll Status
                            </small>

                            <div class="fw-semibold">

                                <?php
                                echo $reviewedCount > 0
                                    ? 'Reviewed / Submitted'
                                    : 'Draft';
                                ?>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- SUMMARY CARDS -->

        <div class="row g-3 mb-4">

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Employees
                        </small>

                        <h3 class="fw-bold mb-0">
                            <?php echo $employeeCount; ?>
                        </h3>

                        <i class="bi bi-people text-primary"></i>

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
                            <?php echo ps_money($totalGrossPay); ?>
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
                            <?php echo ps_money($totalDeductions); ?>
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
                            <?php echo ps_money($totalNetPay); ?>
                        </h4>

                    </div>

                </div>

            </div>

        </div>

        <!-- STATUS SUMMARY -->

        <div class="row g-3 mb-4">

            <div class="col-md-3">

                <div class="card border-0 shadow-sm">

                    <div class="card-body">

                        <small>Draft</small>

                        <h4 class="fw-bold">
                            <?php echo $draftCount; ?>
                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm">

                    <div class="card-body">

                        <small>Reviewed</small>

                        <h4 class="fw-bold text-warning">
                            <?php echo $reviewedCount; ?>
                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm">

                    <div class="card-body">

                        <small>Approved</small>

                        <h4 class="fw-bold text-success">
                            <?php echo $approvedCount; ?>
                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm">

                    <div class="card-body">

                        <small>Released</small>

                        <h4 class="fw-bold text-primary">
                            <?php echo $releasedCount; ?>
                        </h4>

                    </div>

                </div>

            </div>

        </div>

        <!-- PAYROLL RECORDS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <div class="d-flex justify-content-between
                            align-items-center flex-wrap gap-2">

                    <h5 class="fw-bold mb-0">

                        <i class="bi bi-table text-primary me-2"></i>
                        Payroll Records for Review

                    </h5>

                    <?php if ($canSubmit): ?>

                        <button type="button"
                                class="btn btn-success"
                                data-bs-toggle="modal"
                                data-bs-target="#submitReviewModal">

                            <i class="bi bi-send me-1"></i>
                            Submit Reviewed Payroll to Admin

                        </button>

                    <?php endif; ?>

                </div>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">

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
                                <th>Details</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($payrollRecords)): ?>

                                <tr>

                                    <td colspan="10"
                                        class="text-center text-muted py-5">

                                        No payroll records found.

                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php foreach ($payrollRecords as $row): ?>

                                    <?php

                                    $payrollId =
                                        (int)$row['payroll_id'];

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
                                            echo ps_e(
                                                $row['employee_code']
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo ps_e($employeeName);
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo ps_e(
                                                $row['salary_type']
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo number_format(
                                                (float)$row['days_worked'],
                                                2
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo number_format(
                                                (float)$row['hours_worked'],
                                                2
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo ps_money(
                                                $row['gross_pay']
                                            );
                                            ?>
                                        </td>

                                        <td class="text-danger">
                                            <?php
                                            echo ps_money(
                                                $row['total_deductions']
                                            );
                                            ?>
                                        </td>

                                        <td class="fw-bold text-success">
                                            <?php
                                            echo ps_money(
                                                $row['net_pay']
                                            );
                                            ?>
                                        </td>

                                        <td>

                                            <span class="badge bg-<?php
                                                echo ps_e(
                                                    ps_status_class(
                                                        $row['payroll_status']
                                                    )
                                                ) ?>">

                                                <?php
                                                echo ps_e(
                                                    $row['payroll_status']
                                                );
                                                ?>

                                            </span>

                                        </td>

                                        <td>

                                            <button type="button"
                                                    class="btn btn-outline-primary btn-sm"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#breakdownModal<?php
                                                        echo $payrollId;
                                                    ?>">

                                                <i class="bi bi-eye me-1"></i>
                                                View

                                            </button>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

        <!-- EMPLOYEE BREAKDOWN MODALS -->

        <?php foreach ($payrollRecords as $row): ?>

            <?php

            $payrollId = (int)$row['payroll_id'];

            $employeeName = trim(
                $row['first_name']
                . ' '
                . ($row['middle_name'] ?? '')
                . ' '
                . $row['last_name']
            );

            $bd = $breakdowns[$payrollId] ?? [];

            ?>

            <div class="modal fade"
                 id="breakdownModal<?php echo $payrollId; ?>"
                 tabindex="-1">

                <div class="modal-dialog modal-xl modal-dialog-scrollable">

                    <div class="modal-content">

                        <div class="modal-header">

                            <h5 class="modal-title fw-bold">

                                Payroll Breakdown —
                                <?php echo ps_e($employeeName); ?>

                            </h5>

                            <button type="button"
                                    class="btn-close"
                                    data-bs-dismiss="modal">
                            </button>

                        </div>

                        <div class="modal-body">

                            <!-- EMPLOYEE -->

                            <div class="row g-3 mb-4">

                                <div class="col-md-4">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Employee Code
                                        </small>

                                        <div class="fw-bold">
                                            <?php
                                            echo ps_e(
                                                $row['employee_code']
                                            );
                                            ?>
                                        </div>

                                    </div>

                                </div>

                                <div class="col-md-4">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Employee Name
                                        </small>

                                        <div class="fw-bold">
                                            <?php
                                            echo ps_e($employeeName);
                                            ?>
                                        </div>

                                    </div>

                                </div>

                                <div class="col-md-4">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Position
                                        </small>

                                        <div class="fw-bold">
                                            <?php
                                            echo ps_e(
                                                $row['position']
                                            );
                                            ?>
                                        </div>

                                    </div>

                                </div>

                            </div>

                            <!-- ATTENDANCE -->

                            <h6 class="fw-bold mb-3">
                                Attendance Summary
                            </h6>

                            <div class="row g-3 mb-4">

                                <div class="col-md-3">

                                    <div class="border rounded p-3">

                                        <small>Days Worked</small>

                                        <h5 class="fw-bold mb-0">

                                            <?php
                                            echo number_format(
                                                (float)$row['days_worked'],
                                                2
                                            );
                                            ?>

                                        </h5>

                                    </div>

                                </div>

                                <div class="col-md-3">

                                    <div class="border rounded p-3">

                                        <small>Hours Worked</small>

                                        <h5 class="fw-bold mb-0">

                                            <?php
                                            echo number_format(
                                                (float)$row['hours_worked'],
                                                2
                                            );
                                            ?>

                                        </h5>

                                    </div>

                                </div>

                                <div class="col-md-3">

                                    <div class="border rounded p-3">

                                        <small>Overtime Hours</small>

                                        <h5 class="fw-bold mb-0">

                                            <?php
                                            echo number_format(
                                                (float)$row['overtime_hours'],
                                                2
                                            );
                                            ?>

                                        </h5>

                                    </div>

                                </div>

                                <div class="col-md-3">

                                    <div class="border rounded p-3">

                                        <small>Salary Type</small>

                                        <h5 class="fw-bold mb-0">
                                            <?php
                                            echo ps_e(
                                                $row['salary_type']
                                            );
                                            ?>
                                        </h5>

                                    </div>

                                </div>

                            </div>

                            <!-- EARNINGS -->

                            <h6 class="fw-bold mb-3">
                                Earnings
                            </h6>

                            <div class="table-responsive mb-4">

                                <table class="table table-bordered">

                                    <tbody>

                                        <tr>

                                            <th>Basic Salary</th>

                                            <td class="text-end">

                                                <?php
                                                echo ps_money(
                                                    $row['basic_salary']
                                                );
                                                ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <th>Gross Pay</th>

                                            <td class="text-end fw-bold">

                                                <?php
                                                echo ps_money(
                                                    $row['gross_pay']
                                                );
                                                ?>

                                            </td>

                                        </tr>

                                    </tbody>

                                </table>

                            </div>


                            <!-- EMPLOYEE DEDUCTION BREAKDOWN -->

                            <?php

                            // Employee statutory deductions
                            $sssEmployee = (float)($bd['sss_employee_share'] ?? 0);
                            $philhealthEmployee = (float)($bd['philhealth_employee_share'] ?? 0);
                            $pagibigEmployee = (float)($bd['pagibig_employee_share'] ?? 0);
                            $birTax = (float)($bd['bir_withholding_tax'] ?? 0);

                            // Attendance deductions based on stored payroll values
                            $lateMinutes = (int)($row['late_minutes'] ?? 0);
                            $undertimeMinutes = (int)($row['undertime_minutes'] ?? 0);

                            // Calculate hourly rate based on salary type
                            $hourlyRate = 0;

                            if ($row['salary_type'] === 'Monthly') {
                                $hourlyRate = ((float)$row['basic_salary'] / 26) / 8;
                            } elseif ($row['salary_type'] === 'Daily') {
                                $hourlyRate = (float)$row['basic_salary'] / 8;
                            } elseif ($row['salary_type'] === 'Hourly') {
                                $hourlyRate = (float)$row['basic_salary'];
                            }

                            // Estimated late and undertime deductions
                            $lateDeduction = ($lateMinutes / 60) * $hourlyRate;
                            $undertimeDeduction = ($undertimeMinutes / 60) * $hourlyRate;

                            // Statutory deductions total
                            $statutoryTotal =
                                $sssEmployee
                                + $philhealthEmployee
                                + $pagibigEmployee
                                + $birTax;

                            // Residual deduction represents other deductions
                            // such as absence deduction, if included in payroll total.
                            $otherDeduction = max(
                                0,
                                (float)$row['total_deductions']
                                - $statutoryTotal
                                - $lateDeduction
                                - $undertimeDeduction
                            );

                            ?>

                            <h6 class="fw-bold mb-3">
                                Employee Deduction Breakdown
                            </h6>

                            <div class="table-responsive mb-4">

                                <table class="table table-bordered table-hover">

                                    <thead class="table-light">

                                        <tr>
                                            <th>Deduction</th>
                                            <th class="text-end">Amount</th>
                                        </tr>

                                    </thead>

                                    <tbody>

                                        <tr>
                                            <td>SSS Employee Share</td>
                                            <td class="text-end">
                                                <?php echo ps_money($sssEmployee); ?>
                                            </td>
                                        </tr>

                                        <tr>
                                            <td>PhilHealth Employee Share</td>
                                            <td class="text-end">
                                                <?php echo ps_money($philhealthEmployee); ?>
                                            </td>
                                        </tr>

                                        <tr>
                                            <td>Pag-IBIG Employee Share</td>
                                            <td class="text-end">
                                                <?php echo ps_money($pagibigEmployee); ?>
                                            </td>
                                        </tr>

                                        <tr>
                                            <td>BIR Withholding Tax</td>
                                            <td class="text-end">
                                                <?php echo ps_money($birTax); ?>
                                            </td>
                                        </tr>

                                        <tr>
                                            <td>
                                                Late Deduction
                                                <small class="text-muted">
                                                    (<?php echo $lateMinutes; ?> minutes)
                                                </small>
                                            </td>

                                            <td class="text-end">
                                                <?php echo ps_money($lateDeduction); ?>
                                            </td>
                                        </tr>

                                        <tr>
                                            <td>
                                                Undertime Deduction
                                                <small class="text-muted">
                                                    (<?php echo $undertimeMinutes; ?> minutes)
                                                </small>
                                            </td>

                                            <td class="text-end">
                                                <?php echo ps_money($undertimeDeduction); ?>
                                            </td>
                                        </tr>

                                        <tr>
                                            <td>
                                                Other / Absence Deductions
                                            </td>

                                            <td class="text-end">
                                                <?php echo ps_money($otherDeduction); ?>
                                            </td>
                                        </tr>

                                        <tr class="table-danger">

                                            <th>
                                                Total Employee Deductions
                                            </th>

                                            <th class="text-end">
                                                <?php
                                                echo ps_money(
                                                    $row['total_deductions']
                                                );
                                                ?>
                                            </th>

                                        </tr>

                                    </tbody>

                                </table>

                            </div>

                            <!-- EMPLOYER CONTRIBUTIONS -->

                            <h6 class="fw-bold mb-3">
                                Employer Contributions
                            </h6>

                            <div class="table-responsive mb-4">

                                <table class="table table-bordered">

                                    <tbody>

                                        <tr>

                                            <th>SSS Employer Share</th>

                                            <td class="text-end">

                                                <?php
                                                echo ps_money(
                                                    $bd['sss_employer_share']
                                                    ?? 0
                                                );
                                                ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <th>SSS EC Share</th>

                                            <td class="text-end">

                                                <?php
                                                echo ps_money(
                                                    $bd['sss_employer_ec_share']
                                                    ?? 0
                                                );
                                                ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <th>PhilHealth Employer Share</th>

                                            <td class="text-end">

                                                <?php
                                                echo ps_money(
                                                    $bd['philhealth_employer_share']
                                                    ?? 0
                                                );
                                                ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <th>Pag-IBIG Employer Share</th>

                                            <td class="text-end">

                                                <?php
                                                echo ps_money(
                                                    $bd['pagibig_employer_share']
                                                    ?? 0
                                                );
                                                ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <th>Total Employer Contributions</th>

                                            <td class="text-end fw-bold">

                                                <?php
                                                echo ps_money(
                                                    $bd['total_employer_contributions']
                                                    ?? 0
                                                );
                                                ?>

                                            </td>

                                        </tr>

                                    </tbody>

                                </table>

                            </div>

                            <!-- NET PAY -->

                            <div class="border rounded p-3 bg-light">

                                <div class="d-flex justify-content-between
                                            align-items-center">

                                    <span class="fw-bold">
                                        Net Pay
                                    </span>

                                    <span class="fs-4 fw-bold text-success">

                                        <?php
                                        echo ps_money(
                                            $row['net_pay']
                                        );
                                        ?>

                                    </span>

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

        <?php endforeach; ?>

        <!-- SUBMIT CONFIRMATION MODAL -->

        <?php if ($canSubmit): ?>

            <div class="modal fade"
                 id="submitReviewModal"
                 tabindex="-1">

                <div class="modal-dialog modal-dialog-centered">

                    <div class="modal-content">

                        <div class="modal-header">

                            <h5 class="modal-title fw-bold">
                                Submit Payroll for Admin Approval
                            </h5>

                            <button type="button"
                                    class="btn-close"
                                    data-bs-dismiss="modal">
                            </button>

                        </div>

                        <div class="modal-body">

                            <p>
                                Confirm that you have reviewed
                                all payroll records for this period.
                            </p>

                            <div class="alert alert-warning">

                                Once submitted, the payroll will be
                                forwarded to Admin for approval.

                                Payroll Staff will no longer be able
                                to submit or modify this payroll
                                through this page.

                            </div>

                            <div class="border rounded p-3">

                                <div class="d-flex justify-content-between mb-2">

                                    <strong>Employees</strong>

                                    <span>
                                        <?php echo $employeeCount; ?>
                                    </span>

                                </div>

                                <div class="d-flex justify-content-between mb-2">

                                    <strong>Gross Pay</strong>

                                    <span>
                                        <?php
                                        echo ps_money($totalGrossPay);
                                        ?>
                                    </span>

                                </div>

                                <div class="d-flex justify-content-between mb-2">

                                    <strong>Total Deductions</strong>

                                    <span class="text-danger">
                                        <?php
                                        echo ps_money($totalDeductions);
                                        ?>
                                    </span>

                                </div>

                                <hr>

                                <div class="d-flex justify-content-between">

                                    <strong>Net Pay</strong>

                                    <span class="fw-bold text-success">
                                        <?php
                                        echo ps_money($totalNetPay);
                                        ?>
                                    </span>

                                </div>

                            </div>

                        </div>

                        <div class="modal-footer">

                            <button type="button"
                                    class="btn btn-secondary"
                                    data-bs-dismiss="modal">

                                Cancel

                            </button>

                            <form method="POST">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?php
                                        echo ps_e(
                                            $_SESSION['csrf_token']
                                        );
                                       ?>">

                                <input type="hidden"
                                       name="payroll_period_id"
                                       value="<?php
                                        echo $selectedPeriodId;
                                       ?>">

                                <button type="submit"
                                        name="submit_for_admin"
                                        class="btn btn-success">

                                    <i class="bi bi-send me-1"></i>
                                    Confirm Review & Submit

                                </button>

                            </form>

                        </div>

                    </div>

                </div>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>

<?php
require_once 'includes/layout_footer.php';
?>
