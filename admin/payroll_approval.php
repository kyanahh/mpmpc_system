<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$currentPage = 'payroll_approval';

date_default_timezone_set('Asia/Manila');

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

$currentUserId = (int)$_SESSION['user_id'];

/*
========================================================
HELPER FUNCTIONS
========================================================
*/

function approval_money($amount)
{
    return '₱' . number_format((float)$amount, 2);
}

function approval_log($action, $module, $recordId, $description)
{
    if (function_exists('logActivity')) {
        try {
            logActivity(
                $_SESSION['user_id'] ?? null,
                $action,
                $module,
                $recordId,
                $description
            );
        } catch (Throwable $e) {
            // Audit logging must not interrupt payroll processing.
        }
    }
}

/*
========================================================
CSRF TOKEN
========================================================
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
========================================================
PROCESS PAYROLL APPROVAL / REJECTION
========================================================
*/

$successMessage = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {

        $errorMessage = "Invalid security token. Please refresh the page.";

    } else {

        $periodId = (int)($_POST['period_id'] ?? 0);
        $currentUserId = (int)$_SESSION['user_id'];

        /*
        ================================================
        APPROVE INDIVIDUAL PAYROLL
        ================================================
        */

        if (isset($_POST['approve_individual'])) {

            $payrollId = (int)($_POST['payroll_id'] ?? 0);

            if ($payrollId <= 0 || $periodId <= 0) {

                $errorMessage = "Invalid payroll record.";

            } else {

                $conn->begin_transaction();

                try {

                    $stmt = $conn->prepare("
                        UPDATE payroll_records
                        SET payroll_status = 'Approved',
                            workflow_status = 'Approved',
                            approved_by = ?,
                            approved_at = NOW(),
                            reviewed_by = COALESCE(reviewed_by, ?),
                            reviewed_at = COALESCE(reviewed_at, NOW())
                        WHERE payroll_id = ?
                          AND payroll_period_id = ?
                          AND payroll_status = 'Reviewed'
                          AND workflow_status = 'Pending Approval'
                    ");

                    if (!$stmt) {
                        throw new Exception("Unable to prepare approval query.");
                    }

                    $stmt->bind_param(
                        "iiii",
                        $currentUserId,
                        $currentUserId,
                        $payrollId,
                        $periodId
                    );

                    $stmt->execute();

                    if ($stmt->affected_rows <= 0) {
                        throw new Exception(
                            "This payroll is no longer pending approval."
                        );
                    }

                    $stmt->close();

                    // Approval history
                    $historyStmt = $conn->prepare("
                        INSERT INTO payroll_approval_history
                        (
                            payroll_period_id,
                            action,
                            performed_by,
                            action_date,
                            remarks
                        )
                        VALUES (?, 'Approved', ?, NOW(), ?)
                    ");

                    if (!$historyStmt) {
                        throw new Exception("Unable to record approval history.");
                    }

                    $remarks = "Individual payroll record ID {$payrollId} approved.";

                    $historyStmt->bind_param(
                        "iis",
                        $periodId,
                        $currentUserId,
                        $remarks
                    );

                    $historyStmt->execute();
                    $historyStmt->close();

                    $conn->commit();

                    approval_log(
                        'UPDATE',
                        'Payroll Approval',
                        $payrollId,
                        'Approved payroll record ID ' . $payrollId . '.'
                    );

                    $successMessage = "Payroll successfully approved.";

                } catch (Throwable $e) {

                    $conn->rollback();
                    $errorMessage = $e->getMessage();
                }
            }
        }

        /*
        ================================================
        APPROVE ALL SUBMITTED PAYROLL
        ================================================
        */

        if (isset($_POST['approve_all'])) {

            if ($periodId <= 0) {

                $errorMessage = "Please select a payroll period.";

            } else {

                $conn->begin_transaction();

                try {

                    $stmt = $conn->prepare("
                        UPDATE payroll_records
                        SET payroll_status = 'Approved',
                            workflow_status = 'Approved',
                            approved_by = ?,
                            approved_at = NOW()
                        WHERE payroll_period_id = ?
                          AND payroll_status = 'Reviewed'
                          AND workflow_status = 'Pending Approval'
                    ");

                    if (!$stmt) {
                        throw new Exception("Unable to prepare approval query.");
                    }

                    $stmt->bind_param(
                        "ii",
                        $currentUserId,
                        $periodId
                    );

                    $stmt->execute();

                    $approvedCount = $stmt->affected_rows;

                    $stmt->close();

                    if ($approvedCount <= 0) {
                        throw new Exception(
                            "There are no submitted payroll records awaiting approval."
                        );
                    }

                    // Approval history
                    $historyStmt = $conn->prepare("
                        INSERT INTO payroll_approval_history
                        (
                            payroll_period_id,
                            action,
                            performed_by,
                            action_date,
                            remarks
                        )
                        VALUES (?, 'Approved', ?, NOW(), ?)
                    ");

                    if (!$historyStmt) {
                        throw new Exception("Unable to record approval history.");
                    }

                    $remarks = "Approved {$approvedCount} payroll records.";

                    $historyStmt->bind_param(
                        "iis",
                        $periodId,
                        $currentUserId,
                        $remarks
                    );

                    $historyStmt->execute();
                    $historyStmt->close();

                    // Check period completion
                    $periodStatusStmt = $conn->prepare("
                        SELECT
                            COUNT(*) AS total_records,
                            SUM(
                                CASE
                                    WHEN payroll_status = 'Approved'
                                    THEN 1
                                    ELSE 0
                                END
                            ) AS approved_records
                        FROM payroll_records
                        WHERE payroll_period_id = ?
                    ");

                    if (!$periodStatusStmt) {
                        throw new Exception("Unable to check payroll period.");
                    }

                    $periodStatusStmt->bind_param("i", $periodId);
                    $periodStatusStmt->execute();

                    $statusResult = $periodStatusStmt
                        ->get_result()
                        ->fetch_assoc();

                    $periodStatusStmt->close();

                    $totalRecords = (int)$statusResult['total_records'];
                    $approvedRecords = (int)$statusResult['approved_records'];

                    if (
                        $totalRecords > 0
                        && $totalRecords === $approvedRecords
                    ) {

                        $updatePeriodStmt = $conn->prepare("
                            UPDATE payroll_periods
                            SET payroll_status = 'Completed'
                            WHERE payroll_period_id = ?
                        ");

                        if (!$updatePeriodStmt) {
                            throw new Exception("Unable to update payroll period.");
                        }

                        $updatePeriodStmt->bind_param("i", $periodId);
                        $updatePeriodStmt->execute();
                        $updatePeriodStmt->close();
                    }

                    $conn->commit();

                    approval_log(
                        'UPDATE',
                        'Payroll Approval',
                        $periodId,
                        "Approved {$approvedCount} payroll records for period ID {$periodId}."
                    );

                    $successMessage =
                        "{$approvedCount} payroll record(s) successfully approved.";

                } catch (Throwable $e) {

                    $conn->rollback();
                    $errorMessage = $e->getMessage();
                }
            }
        }

        /*
        ================================================
        REJECT SUBMITTED PAYROLL
        ================================================
        */

        if (isset($_POST['reject_all'])) {

            $rejectionReason = trim(
                $_POST['rejection_reason'] ?? ''
            );

            if ($periodId <= 0) {

                $errorMessage = "Invalid payroll period.";

            } elseif ($rejectionReason === '') {

                $errorMessage = "Rejection reason is required.";

            } else {

                $conn->begin_transaction();

                try {

                    $stmt = $conn->prepare("
                        UPDATE payroll_records
                        SET workflow_status = 'Rejected',
                            rejected_by = ?,
                            rejected_at = NOW(),
                            rejection_reason = ?,
                            payroll_status = 'Draft',
                            remarks = ?
                        WHERE payroll_period_id = ?
                          AND payroll_status = 'Reviewed'
                          AND workflow_status = 'Pending Approval'
                    ");

                    if (!$stmt) {
                        throw new Exception("Unable to prepare rejection query.");
                    }

                    $stmt->bind_param(
                        "issi",
                        $currentUserId,
                        $rejectionReason,
                        $rejectionReason,
                        $periodId
                    );

                    $stmt->execute();

                    $rejectedCount = $stmt->affected_rows;

                    $stmt->close();

                    if ($rejectedCount <= 0) {
                        throw new Exception(
                            "There are no submitted payroll records to reject."
                        );
                    }

                    $historyStmt = $conn->prepare("
                        INSERT INTO payroll_approval_history
                        (
                            payroll_period_id,
                            action,
                            performed_by,
                            action_date,
                            remarks
                        )
                        VALUES (?, 'Rejected', ?, NOW(), ?)
                    ");

                    if (!$historyStmt) {
                        throw new Exception("Unable to record rejection history.");
                    }

                    $historyStmt->bind_param(
                        "iis",
                        $periodId,
                        $currentUserId,
                        $rejectionReason
                    );

                    $historyStmt->execute();
                    $historyStmt->close();

                    $conn->commit();

                    approval_log(
                        'UPDATE',
                        'Payroll Approval',
                        $periodId,
                        "Rejected {$rejectedCount} payroll records. Reason: {$rejectionReason}"
                    );

                    $successMessage =
                        "{$rejectedCount} payroll record(s) rejected.";

                } catch (Throwable $e) {

                    $conn->rollback();
                    $errorMessage = $e->getMessage();
                }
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

$selectedPeriodId = (int)(
    $_GET['period_id']
    ?? $_POST['period_id']
    ?? 0
);

/*
========================================================
SELECT CURRENT PERIOD
========================================================
*/

$selectedPeriod = null;

foreach ($periods as $period) {
    if ((int)$period['payroll_period_id'] === $selectedPeriodId) {
        $selectedPeriod = $period;
        break;
    }
}

/*
========================================================
PAYROLL DATA
========================================================
*/

$payrollRecords = [];

$employeeCount = 0;
$totalGrossPay = 0;
$totalDeductions = 0;
$totalNetPay = 0;
$approvedCount = 0;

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
            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.position
        FROM payroll_records pr
        INNER JOIN employees e
            ON e.employee_id = pr.employee_id
            WHERE pr.payroll_period_id = ?
            AND pr.payroll_status = 'Reviewed'
            AND pr.workflow_status = 'Pending Approval'
        ORDER BY e.last_name, e.first_name
    ");

    if ($stmt) {

        $stmt->bind_param("i", $selectedPeriodId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            $payrollRecords[] = $row;

            $employeeCount++;
            $totalGrossPay += (float)$row['gross_pay'];
            $totalDeductions += (float)$row['total_deductions'];
            $totalNetPay += (float)$row['net_pay'];
        }

        $stmt->close();
    }
}

/*
========================================================
APPROVED RECORD COUNT
========================================================
*/

if ($selectedPeriodId > 0) {

    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM payroll_records
        WHERE payroll_period_id = ?
        AND payroll_status = 'Approved'
        AND workflow_status = 'Approved'
    ");

    if ($countStmt) {

        $countStmt->bind_param("i", $selectedPeriodId);
        $countStmt->execute();

        $approvedCount = (int)(
            $countStmt->get_result()->fetch_assoc()['total'] ?? 0
        );

        $countStmt->close();
    }
}

/*
========================================================
STATUTORY DEDUCTION BREAKDOWN
========================================================
*/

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

        $stmt->bind_param($types, ...$payrollIds);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $breakdowns[(int)$row['payroll_id']] = $row;
        }

        $stmt->close();
    }
}

/*
========================================================
PAGE
========================================================
*/
$pageTitle = 'Payroll Approval';
$basePath = '../';

include '../includes/header.php';
?>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

        <!-- PAGE HEADER -->

    <div class="mb-4">

        <h3 class="fw-bold mb-1">
            <i class="bi bi-shield-check text-primary me-2"></i>
            Payroll Approval
        </h3>

        <p class="text-muted mb-0">
            Review previously reviewed payroll records and authorize payroll approval.
        </p>

    </div>

    <!-- ALERTS -->

    <?php if ($successMessage): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <i class="bi bi-check-circle me-2"></i>
            <?= htmlspecialchars($successMessage) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <?php if ($errorMessage): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <i class="bi bi-exclamation-circle me-2"></i>
            <?= htmlspecialchars($errorMessage) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- SELECT PAYROLL PERIOD -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <h6 class="fw-bold mb-3">

                <i class="bi bi-calendar3 text-primary me-2"></i>
                Select Payroll Period

            </h6>

            <form method="GET">

                <div class="row g-3 align-items-end">

                    <div class="col-md-8">

                        <label class="form-label">
                            Payroll Period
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
                                    <?= $selectedPeriodId === (int)$period['payroll_period_id'] ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($period['period_name']) ?>

                                    (<?= htmlspecialchars($period['payroll_status']) ?>)

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-4">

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

        <!-- PERIOD DETAILS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <div class="d-flex justify-content-between flex-wrap gap-3">

                    <div>

                        <h5 class="fw-bold mb-1">

                            <?= htmlspecialchars($selectedPeriod['period_name']) ?>

                        </h5>

                        <div class="text-muted small">

                            <?= date('F d, Y', strtotime($selectedPeriod['start_date'])) ?>
                            –
                            <?= date('F d, Y', strtotime($selectedPeriod['end_date'])) ?>

                        </div>

                    </div>

                    <div>

                        <span class="badge bg-secondary">

                            <?= htmlspecialchars($selectedPeriod['payroll_status']) ?>

                        </span>

                    </div>

                </div>

            </div>

        </div>

        <!-- SUMMARY CARDS -->

        <div class="row g-3 mb-4">

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <div class="text-muted small">
                            Awaiting Approval
                        </div>

                        <h3 class="fw-bold text-primary mb-0">

                            <?= $employeeCount ?>

                        </h3>

                        <small class="text-muted">
                            Reviewed payroll records
                        </small>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <div class="text-muted small">
                            Total Gross Pay
                        </div>

                        <h4 class="fw-bold text-success mb-0">

                            <?= approval_money($totalGrossPay) ?>

                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <div class="text-muted small">
                            Total Deductions
                        </div>

                        <h4 class="fw-bold text-danger mb-0">

                            <?= approval_money($totalDeductions) ?>

                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <div class="text-muted small">
                            Total Net Pay
                        </div>

                        <h4 class="fw-bold text-primary mb-0">

                            <?= approval_money($totalNetPay) ?>

                        </h4>

                    </div>

                </div>

            </div>

        </div>

        <!-- PAYROLL RECORDS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                    <h5 class="fw-bold mb-0">

                        <i class="bi bi-table text-primary me-2"></i>
                        Reviewed Payroll Records

                    </h5>


                    <?php if ($employeeCount > 0): ?>

                        <div class="d-flex flex-wrap gap-2">

                            <button type="button"
                                    class="btn btn-danger"
                                    data-bs-toggle="modal"
                                    data-bs-target="#rejectAllModal">

                                <i class="bi bi-x-circle me-1"></i>
                                Reject Submission

                            </button>

                            <button type="button"
                                    class="btn btn-success"
                                    data-bs-toggle="modal"
                                    data-bs-target="#approveAllModal">

                                <i class="bi bi-check-circle me-1"></i>
                                Approve All Reviewed Payroll

                            </button>

                        </div>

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
                                        class="text-center py-4 text-muted">

                                        No reviewed payroll records available for approval.

                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php foreach ($payrollRecords as $row): ?>

                                    <?php

                                    $middleName = trim(
                                        $row['middle_name'] ?? ''
                                    );

                                    $employeeName = trim(
                                        $row['first_name']
                                        . ' '
                                        . ($middleName ? $middleName . ' ' : '')
                                        . $row['last_name']
                                    );

                                    ?>

                                    <tr>

                                        <td class="fw-semibold">

                                            <?= htmlspecialchars($row['employee_code']) ?>

                                        </td>

                                        <td>

                                            <?= htmlspecialchars($employeeName) ?>

                                        </td>

                                        <td>

                                            <?= htmlspecialchars($row['salary_type']) ?>

                                        </td>

                                        <td>

                                            <?= number_format((float)$row['days_worked'], 2) ?>

                                        </td>

                                        <td>

                                            <?= number_format((float)$row['hours_worked'], 2) ?>

                                        </td>

                                        <td class="text-success fw-semibold">

                                            <?= approval_money($row['gross_pay']) ?>

                                        </td>

                                        <td>

                                            <?= approval_money($row['total_deductions']) ?>

                                        </td>

                                        <td class="text-primary fw-bold">

                                            <?= approval_money($row['net_pay']) ?>

                                        </td>

                                        <td>

                                            <span class="badge bg-warning text-dark">

                                                <?= htmlspecialchars($row['payroll_status']) ?>

                                            </span>

                                        </td>

                                        <td>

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

                            <tfoot class="table-light">

                                <tr>

                                    <th colspan="5" class="text-end">
                                        TOTAL
                                    </th>

                                    <th class="text-success">

                                        <?= approval_money($totalGrossPay) ?>

                                    </th>

                                    <th>

                                        <?= approval_money($totalDeductions) ?>

                                    </th>

                                    <th class="text-primary">

                                        <?= approval_money($totalNetPay) ?>

                                    </th>

                                    <th colspan="2"></th>

                                </tr>

                            </tfoot>

                        <?php endif; ?>

                    </table>

                </div>

            </div>

        </div>

        <!-- INDIVIDUAL BREAKDOWN MODALS -->

        <?php foreach ($payrollRecords as $row): ?>

            <?php

            $payrollId = (int)$row['payroll_id'];

            $middleName = trim(
                $row['middle_name'] ?? ''
            );

            $employeeName = trim(
                $row['first_name']
                . ' '
                . ($middleName ? $middleName . ' ' : '')
                . $row['last_name']
            );

            $deductions = $breakdowns[$payrollId] ?? [];

            ?>

            <div class="modal fade"
                 id="breakdownModal<?= $payrollId ?>"
                 tabindex="-1">

                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">

                    <div class="modal-content">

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

                            <!-- EMPLOYEE DETAILS -->

                            <div class="row g-3 mb-4">

                                <div class="col-md-6">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Employee
                                        </small>

                                        <div class="fw-semibold">

                                            <?= htmlspecialchars($employeeName) ?>

                                        </div>

                                    </div>

                                </div>

                                <div class="col-md-6">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Employee Code
                                        </small>

                                        <div class="fw-semibold">

                                            <?= htmlspecialchars($row['employee_code']) ?>

                                        </div>

                                    </div>

                                </div>

                                <div class="col-md-6">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Position
                                        </small>

                                        <div class="fw-semibold">

                                            <?= htmlspecialchars($row['position'] ?? '-') ?>

                                        </div>

                                    </div>

                                </div>

                                <div class="col-md-6">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Salary Type
                                        </small>

                                        <div class="fw-semibold">

                                            <?= htmlspecialchars($row['salary_type']) ?>

                                        </div>

                                    </div>

                                </div>

                            </div>

                            <!-- ATTENDANCE -->

                            <h6 class="fw-bold mb-3">

                                <i class="bi bi-clock text-primary me-2"></i>
                                Attendance Summary

                            </h6>

                            <div class="row g-3 mb-4">

                                <div class="col-md-4">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Days Worked
                                        </small>

                                        <h5 class="fw-bold mb-0">

                                            <?= number_format((float)$row['days_worked'], 2) ?>

                                        </h5>

                                    </div>

                                </div>

                                <div class="col-md-4">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Hours Worked
                                        </small>

                                        <h5 class="fw-bold mb-0">

                                            <?= number_format((float)$row['hours_worked'], 2) ?>

                                        </h5>

                                        </div>

                                </div>

                                <div class="col-md-4">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Overtime Hours
                                        </small>

                                        <h5 class="fw-bold text-success mb-0">

                                            <?= number_format((float)$row['overtime_hours'], 2) ?>

                                        </h5>

                                    </div>

                                </div>

                                <div class="col-md-6">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Late Minutes
                                        </small>

                                        <h5 class="fw-bold text-warning mb-0">

                                            <?= (int)$row['late_minutes'] ?> minutes

                                        </h5>

                                    </div>

                                </div>

                                <div class="col-md-6">

                                    <div class="border rounded p-3">

                                        <small class="text-muted">
                                            Undertime Minutes
                                        </small>

                                        <h5 class="fw-bold text-danger mb-0">

                                            <?= (int)$row['undertime_minutes'] ?> minutes

                                        </h5>

                                    </div>

                                </div>

                            </div>

                            <!-- EARNINGS -->

                            <h6 class="fw-bold mb-3">

                                <i class="bi bi-wallet2 text-success me-2"></i>
                                Earnings

                            </h6>

                            <div class="table-responsive mb-4">

                                <table class="table table-bordered">

                                    <tbody>

                                        <tr>

                                            <td>
                                                Basic Salary
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($row['basic_salary']) ?>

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

                                                <?= number_format((float)$row['overtime_hours'], 2) ?>

                                            </td>

                                        </tr>

                                        <tr class="table-success fw-bold">

                                            <td>
                                                Gross Pay
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($row['gross_pay']) ?>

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

                                <table class="table table-bordered">

                                    <thead class="table-light">

                                        <tr>

                                            <th>
                                                Deduction
                                            </th>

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

                                                <?= approval_money($deductions['sss_employee_share'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                PhilHealth Employee Share
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['philhealth_employee_share'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                Pag-IBIG Employee Share
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['pagibig_employee_share'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                BIR Withholding Tax
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['bir_withholding_tax'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                Absence Deduction
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['absence_deduction'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                Late Deduction
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['late_deduction'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                Undertime Deduction
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['undertime_deduction'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr class="table-danger fw-bold">

                                            <td>
                                                Total Deductions
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($row['total_deductions']) ?>

                                            </td>

                                        </tr>

                                    </tbody>

                                </table>

                            </div>

                            <!-- EMPLOYER CONTRIBUTIONS -->

                            <h6 class="fw-bold mb-3">

                                <i class="bi bi-building text-primary me-2"></i>
                                Employer Contributions

                            </h6>

                            <div class="table-responsive mb-4">

                                <table class="table table-bordered">

                                    <thead class="table-light">

                                        <tr>

                                            <th>
                                                Contribution
                                            </th>

                                            <th class="text-end">
                                                Amount
                                            </th>

                                        </tr>

                                    </thead>

                                    <tbody>

                                        <tr>

                                            <td>
                                                SSS Employer Share
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['sss_employer_share'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                SSS Employer EC Share
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['sss_employer_ec_share'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                PhilHealth Employer Share
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['philhealth_employer_share'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr>

                                            <td>
                                                Pag-IBIG Employer Share
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['pagibig_employer_share'] ?? 0) ?>

                                            </td>

                                        </tr>

                                        <tr class="table-primary fw-bold">

                                            <td>
                                                Total Employer Contributions
                                            </td>

                                            <td class="text-end">

                                                <?= approval_money($deductions['total_employer_contributions'] ?? 0) ?>

                                            </td>

                                        </tr>

                                    </tbody>

                                </table>

                            </div>

                            <!-- NET PAY -->

                            <div class="card bg-primary text-white border-0">

                                <div class="card-body">

                                    <div class="d-flex justify-content-between align-items-center">

                                        <div>

                                            <small>
                                                Net Pay
                                            </small>

                                            <h4 class="fw-bold mb-0">

                                                <?= approval_money($row['net_pay']) ?>

                                            </h4>

                                        </div>

                                        <i class="bi bi-cash-stack fs-2"></i>

                                    </div>

                                </div>

                            </div>

                        </div>

                        <!-- MODAL FOOTER -->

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

        <!-- APPROVE ALL CONFIRMATION MODAL -->

        <div class="modal fade"
             id="approveAllModal"
             tabindex="-1">

            <div class="modal-dialog modal-dialog-centered">

                <div class="modal-content">

                    <div class="modal-header bg-success text-white">

                        <h5 class="modal-title fw-bold">

                            Confirm Payroll Approval

                        </h5>

                        <button type="button"
                                class="btn-close btn-close-white"
                                data-bs-dismiss="modal">

                        </button>

                    </div>

                    <div class="modal-body">

                        <p>
                            Are you sure you want to approve all reviewed payroll records for this period?
                        </p>

                        <div class="alert alert-warning">

                            <strong><?= $employeeCount ?></strong>
                            payroll record(s) will be approved.

                            <br><br>

                            <strong>Total Net Pay:</strong>

                            <?= approval_money($totalNetPay) ?>

                        </div>

                        <p class="text-muted small mb-0">

                            Once approved, these records will move to the next payroll workflow stage.

                        </p>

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
                                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                            <input type="hidden"
                                   name="period_id"
                                   value="<?= $selectedPeriodId ?>">

                            <button type="submit"
                                    name="approve_all"
                                    class="btn btn-success">

                                <i class="bi bi-check-circle me-1"></i>
                                Confirm Approval

                            </button>

                        </form>

                    </div>

                </div>

            </div>

        </div>


        <!-- REJECT PAYROLL SUBMISSION MODAL -->

        <div class="modal fade"
            id="rejectAllModal"
            tabindex="-1">

            <div class="modal-dialog modal-dialog-centered">

                <div class="modal-content">

                    <div class="modal-header bg-danger text-white">

                        <h5 class="modal-title fw-bold">

                            Reject Payroll Submission

                        </h5>

                        <button type="button"
                                class="btn-close btn-close-white"
                                data-bs-dismiss="modal">

                        </button>

                    </div>

                    <form method="POST">

                        <div class="modal-body">

                            <p>
                                Are you sure you want to reject this payroll submission?
                            </p>

                            <div class="alert alert-warning">

                                <strong><?= $employeeCount ?></strong>
                                payroll record(s) will be returned to Payroll Staff.

                            </div>

                            <label class="form-label fw-semibold">
                                Rejection Reason
                            </label>

                            <textarea name="rejection_reason"
                                    class="form-control"
                                    rows="4"
                                    required
                                    placeholder="Explain why this payroll submission is rejected..."></textarea>

                            <small class="text-muted">
                                Payroll Staff will be able to read this reason and correct the payroll.
                            </small>

                        </div>

                        <div class="modal-footer">

                            <button type="button"
                                    class="btn btn-secondary"
                                    data-bs-dismiss="modal">

                                Cancel

                            </button>

                            <input type="hidden"
                                name="csrf_token"
                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                            <input type="hidden"
                                name="period_id"
                                value="<?= $selectedPeriodId ?>">

                            <button type="submit"
                                    name="reject_all"
                                    class="btn btn-danger">

                                <i class="bi bi-x-circle me-1"></i>
                                Confirm Rejection

                            </button>

                        </div>

                    </form>

                </div>

            </div>

        </div>

    <?php endif; ?>

    </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>