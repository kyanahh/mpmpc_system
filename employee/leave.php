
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

$currentPage = 'leave';
$pageTitle = 'My Leave';

/*
========================================================
HELPER FUNCTIONS
========================================================
*/

function leave_escape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function leave_format_date($date)
{
    return !empty($date) ? date('M d, Y', strtotime($date)) : '--';
}

/*
========================================================
CSRF TOKEN
========================================================
*/

if (empty($_SESSION['leave_csrf'])) {
    $_SESSION['leave_csrf'] = bin2hex(random_bytes(32));
}

/*
========================================================
FLASH MESSAGE
========================================================
*/

$leaveMessage = $_SESSION['leave_message'] ?? '';
$leaveMessageType = $_SESSION['leave_message_type'] ?? 'success';

unset($_SESSION['leave_message']);
unset($_SESSION['leave_message_type']);

/*
========================================================
HANDLE POST REQUESTS
========================================================
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['leave_csrf'], $csrfToken)) {

        $_SESSION['leave_message'] =
            'Invalid request. Please refresh the page.';

        $_SESSION['leave_message_type'] = 'danger';

        header("Location: leave.php");
        exit;
    }

    $action = $_POST['action'] ?? '';

    /*
    ----------------------------------------------------
    SUBMIT LEAVE REQUEST
    ----------------------------------------------------
    */

    if ($action === 'submit_leave') {

        $leaveType = trim($_POST['leave_type'] ?? '');
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate = trim($_POST['end_date'] ?? '');
        $reason = trim($_POST['reason'] ?? '');

        $allowedLeaveTypes = [
            'Vacation Leave',
            'Sick Leave',
            'Personal Leave',
            'Emergency Leave',
            'Other'
        ];

        $errors = [];

        if (!in_array($leaveType, $allowedLeaveTypes, true)) {
            $errors[] = 'Please select a valid leave type.';
        }

        if (empty($startDate) || empty($endDate)) {
            $errors[] = 'Please select your leave dates.';
        }

        if (empty($reason)) {
            $errors[] = 'Please provide a reason for your leave.';
        }

        $startTimestamp = strtotime($startDate);
        $endTimestamp = strtotime($endDate);

        if (!$startTimestamp || !$endTimestamp) {
            $errors[] = 'Invalid leave dates.';
        }

        if (
            $startTimestamp &&
            $endTimestamp &&
            $endTimestamp < $startTimestamp
        ) {
            $errors[] = 'The end date cannot be earlier than the start date.';
        }

        if (
            $startTimestamp &&
            $endTimestamp &&
            $endTimestamp >= $startTimestamp
        ) {
            $totalDays = (int)(
                ($endTimestamp - $startTimestamp) / 86400
            ) + 1;
        } else {
            $totalDays = 0;
        }

        /*
        --------------------------------------------
        CHECK DATE OVERLAPS
        --------------------------------------------
        */

        if (empty($errors)) {

            $overlapStmt = $conn->prepare("
                SELECT leave_request_id
                FROM employee_leave_requests
                WHERE employee_id = ?
                  AND status IN ('Pending', 'Approved')
                  AND start_date <= ?
                  AND end_date >= ?
                LIMIT 1
            ");

            $overlapStmt->bind_param(
                "iss",
                $employee_id,
                $endDate,
                $startDate
            );

            $overlapStmt->execute();

            $overlapResult = $overlapStmt->get_result();

            if ($overlapResult->num_rows > 0) {
                $errors[] =
                    'You already have a pending or approved leave request overlapping these dates.';
            }

            $overlapStmt->close();
        }

        /*
        --------------------------------------------
        INSERT REQUEST
        --------------------------------------------
        */

        if (empty($errors)) {

            $insertStmt = $conn->prepare("
                INSERT INTO employee_leave_requests
                (
                    employee_id,
                    leave_type,
                    start_date,
                    end_date,
                    total_days,
                    reason,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, 'Pending')
            ");

            $insertStmt->bind_param(
                "isssis",
                $employee_id,
                $leaveType,
                $startDate,
                $endDate,
                $totalDays,
                $reason
            );

            if ($insertStmt->execute()) {

                $_SESSION['leave_message'] =
                    'Your leave request has been submitted successfully.';

                $_SESSION['leave_message_type'] = 'success';

            } else {

                $_SESSION['leave_message'] =
                    'Unable to submit your leave request. Please try again.';

                $_SESSION['leave_message_type'] = 'danger';
            }

            $insertStmt->close();

        } else {

            $_SESSION['leave_message'] = implode(' ', $errors);
            $_SESSION['leave_message_type'] = 'warning';
        }

        header("Location: leave.php");
        exit;
    }

    /*
    ----------------------------------------------------
    CANCEL PENDING REQUEST
    ----------------------------------------------------
    */

    if ($action === 'cancel_leave') {

        $leaveRequestId = (int)($_POST['leave_request_id'] ?? 0);

        $cancelStmt = $conn->prepare("
            UPDATE employee_leave_requests
            SET status = 'Cancelled'
            WHERE leave_request_id = ?
              AND employee_id = ?
              AND status = 'Pending'
        ");

        $cancelStmt->bind_param(
            "ii",
            $leaveRequestId,
            $employee_id
        );

        if ($cancelStmt->execute() && $cancelStmt->affected_rows > 0) {

            $_SESSION['leave_message'] =
                'Your leave request has been cancelled.';

            $_SESSION['leave_message_type'] = 'success';

        } else {

            $_SESSION['leave_message'] =
                'Unable to cancel this request. It may have already been reviewed.';

            $_SESSION['leave_message_type'] = 'warning';
        }

        $cancelStmt->close();

        header("Location: leave.php");
        exit;
    }
}

/*
========================================================
FETCH LEAVE REQUESTS
========================================================
*/

$leaveRequests = [];

$stmt = $conn->prepare("
    SELECT *
    FROM employee_leave_requests
    WHERE employee_id = ?
    ORDER BY created_at DESC
");

$stmt->bind_param("i", $employee_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $leaveRequests[] = $row;
}

$stmt->close();

/*
========================================================
LEAVE SUMMARY
========================================================
*/

$totalRequests = count($leaveRequests);
$pendingRequests = 0;
$approvedRequests = 0;
$rejectedRequests = 0;
$cancelledRequests = 0;

foreach ($leaveRequests as $request) {

    switch ($request['status']) {

        case 'Pending':
            $pendingRequests++;
            break;

        case 'Approved':
            $approvedRequests++;
            break;

        case 'Rejected':
            $rejectedRequests++;
            break;

        case 'Cancelled':
            $cancelledRequests++;
            break;
    }
}

require_once 'includes/layout_header.php';
?>

<style>
.leave-page {
    padding-bottom: 25px;
}

.leave-page-header {
    margin-bottom: 25px;
}

.leave-page-header h2 {
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.leave-page-header p {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 0;
}

.leave-summary-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 15px;
    padding: 22px;
    height: 100%;
    transition: .2s;
}

.leave-summary-card:hover {
    transform: translateY(-2px);
}

.leave-summary-icon {
    width: 45px;
    height: 45px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 15px;
}

.leave-summary-label {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 8px;
}

.leave-summary-value {
    font-size: 28px;
    font-weight: 700;
    color: #1e293b;
}

.leave-history-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 15px;
    overflow: hidden;
}

.leave-history-header {
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
}

.leave-history-header h5 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.leave-history-body {
    padding: 20px;
}

.leave-history-table {
    min-width: 950px;
}

.leave-history-table th {
    background: #f8fafc;
    font-size: 12px;
    color: #64748b;
    text-transform: uppercase;
    font-weight: 600;
    white-space: nowrap;
    padding: 13px;
}

.leave-history-table td {
    font-size: 13px;
    padding: 13px;
    vertical-align: middle;
}

.leave-status-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 11px;
    border-radius: 50px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.leave-status-pending {
    background: #fef3c7;
    color: #92400e;
}

.leave-status-approved {
    background: #dcfce7;
    color: #166534;
}

.leave-status-rejected {
    background: #fee2e2;
    color: #991b1b;
}

.leave-status-cancelled {
    background: #e2e8f0;
    color: #475569;
}

.leave-empty-state {
    text-align: center;
    padding: 50px 20px;
}

.leave-empty-state i {
    font-size: 42px;
    color: #cbd5e1;
    margin-bottom: 15px;
}

.leave-empty-state h6 {
    font-weight: 700;
    color: #334155;
}

.leave-empty-state p {
    color: #64748b;
    font-size: 13px;
}

.leave-reason-preview {
    max-width: 220px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.leave-remarks {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 10px;
    border-radius: 8px;
    font-size: 12px;
    min-width: 150px;
}

.leave-apply-button {
    background: #2563eb;
    color: white;
    border: 0;
    padding: 11px 18px;
    border-radius: 10px;
    font-weight: 600;
}

.leave-apply-button:hover {
    background: #1d4ed8;
    color: white;
}

@media(max-width:768px) {

    .leave-history-body {
        padding: 15px;
    }

    .leave-summary-card {
        padding: 18px;
    }
}
</style>

<div class="leave-page">

    <!-- HEADER -->
    <div class="leave-page-header">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

            <div>

                <h2>My Leave</h2>

                <p>
                    Submit leave requests and monitor their approval status.
                </p>

            </div>

            <button
                type="button"
                class="leave-apply-button"
                data-bs-toggle="modal"
                data-bs-target="#applyLeaveModal">

                <i class="bi bi-plus-circle me-1"></i>

                Apply for Leave

            </button>

        </div>

    </div>

    <!-- FLASH MESSAGE -->
    <?php if (!empty($leaveMessage)): ?>

        <div class="alert alert-<?= leave_escape($leaveMessageType) ?> alert-dismissible fade show">

            <i class="bi bi-info-circle me-2"></i>

            <?= leave_escape($leaveMessage) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- SUMMARY -->
    <div class="row g-3 mb-4">

        <div class="col-md-6 col-xl-3">

            <div class="leave-summary-card">

                <div class="leave-summary-icon bg-primary-subtle text-primary">
                    <i class="bi bi-file-earmark-text"></i>
                </div>

                <div class="leave-summary-label">
                    Total Requests
                </div>

                <div class="leave-summary-value">
                    <?= $totalRequests ?>
                </div>

            </div>

        </div>

        <div class="col-md-6 col-xl-3">

            <div class="leave-summary-card">

                <div class="leave-summary-icon bg-warning-subtle text-warning">
                    <i class="bi bi-hourglass-split"></i>
                </div>

                <div class="leave-summary-label">
                    Pending
                </div>

                <div class="leave-summary-value">
                    <?= $pendingRequests ?>
                </div>

            </div>

        </div>

        <div class="col-md-6 col-xl-3">

            <div class="leave-summary-card">

                <div class="leave-summary-icon bg-success-subtle text-success">
                    <i class="bi bi-check-circle"></i>
                </div>

                <div class="leave-summary-label">
                    Approved
                </div>

                <div class="leave-summary-value">
                    <?= $approvedRequests ?>
                </div>

            </div>

        </div>

        <div class="col-md-6 col-xl-3">

            <div class="leave-summary-card">

                <div class="leave-summary-icon bg-danger-subtle text-danger">
                    <i class="bi bi-x-circle"></i>
                </div>

                <div class="leave-summary-label">
                    Rejected
                </div>

                <div class="leave-summary-value">
                    <?= $rejectedRequests ?>
                </div>

            </div>

        </div>

    </div>

    <!-- LEAVE HISTORY -->
    <div class="leave-history-card">

        <div class="leave-history-header">

            <h5>
                <i class="bi bi-calendar2-check text-primary me-2"></i>
                My Leave Requests
            </h5>

            <span class="text-muted small">
                <?= $totalRequests ?> request(s)
            </span>

        </div>

        <div class="leave-history-body">

            <?php if (!empty($leaveRequests)): ?>

                <div class="table-responsive">

                    <table class="table leave-history-table align-middle mb-0">

                        <thead>

                            <tr>
                                <th>Leave Type</th>
                                <th>Date Filed</th>
                                <th>Leave Period</th>
                                <th>Days</th>
                                <th>Reason</th>
                                <th>Status</th>
                                <th>Admin Remarks</th>
                                <th>Action</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($leaveRequests as $request): ?>

                                <?php

                                $statusClass = 'leave-status-pending';

                                if ($request['status'] === 'Approved') {
                                    $statusClass = 'leave-status-approved';
                                } elseif ($request['status'] === 'Rejected') {
                                    $statusClass = 'leave-status-rejected';
                                } elseif ($request['status'] === 'Cancelled') {
                                    $statusClass = 'leave-status-cancelled';
                                }

                                ?>

                                <tr>

                                    <td class="fw-semibold">

                                        <?= leave_escape(
                                            $request['leave_type']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= leave_format_date(
                                            $request['created_at']
                                        ) ?>

                                    </td>

                                    <td>

                                        <div class="fw-semibold">

                                            <?= leave_format_date(
                                                $request['start_date']
                                            ) ?>

                                        </div>

                                        <div class="text-muted small">

                                            to

                                            <?= leave_format_date(
                                                $request['end_date']
                                            ) ?>

                                        </div>

                                    </td>

                                    <td>

                                        <?= number_format(
                                            (float)$request['total_days'],
                                            2
                                        ) ?>

                                    </td>

                                    <td>

                                        <div class="leave-reason-preview"
                                             title="<?= leave_escape($request['reason']) ?>">

                                            <?= leave_escape(
                                                $request['reason']
                                            ) ?>

                                        </div>

                                        <button
                                            type="button"
                                            class="btn btn-link btn-sm p-0 mt-1"
                                            data-bs-toggle="modal"
                                            data-bs-target="#reasonModal<?= (int)$request['leave_request_id'] ?>">

                                            View Reason

                                        </button>

                                    </td>

                                    <td>

                                        <span class="leave-status-badge <?= $statusClass ?>">

                                            <?= leave_escape(
                                                $request['status']
                                            ) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?php if (!empty($request['admin_remarks'])): ?>

                                            <div class="leave-remarks">

                                                <?= leave_escape(
                                                    $request['admin_remarks']
                                                ) ?>

                                            </div>

                                        <?php else: ?>

                                            <span class="text-muted small">
                                                No remarks
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?php if ($request['status'] === 'Pending'): ?>

                                            <button
                                                type="button"
                                                class="btn btn-outline-danger btn-sm rounded-3"
                                                data-bs-toggle="modal"
                                                data-bs-target="#cancelLeaveModal<?= (int)$request['leave_request_id'] ?>">

                                                <i class="bi bi-x-circle me-1"></i>

                                                Cancel

                                            </button>

                                        <?php else: ?>

                                            <span class="text-muted small">
                                                --
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                                <!-- REASON MODAL -->
                                <div class="modal fade"
                                     id="reasonModal<?= (int)$request['leave_request_id'] ?>"
                                     tabindex="-1">

                                    <div class="modal-dialog modal-dialog-centered">

                                        <div class="modal-content border-0 shadow rounded-4">

                                            <div class="modal-header">

                                                <h5 class="modal-title fw-bold">
                                                    Leave Request Reason
                                                </h5>

                                                <button
                                                    type="button"
                                                    class="btn-close"
                                                    data-bs-dismiss="modal">
                                                </button>

                                            </div>

                                            <div class="modal-body">

                                                <div class="mb-3">

                                                    <label class="small text-muted">
                                                        Leave Type
                                                    </label>

                                                    <div class="fw-semibold">

                                                        <?= leave_escape(
                                                            $request['leave_type']
                                                        ) ?>

                                                    </div>

                                                </div>

                                                <div class="mb-3">

                                                    <label class="small text-muted">
                                                        Leave Period
                                                    </label>

                                                    <div class="fw-semibold">

                                                        <?= leave_format_date(
                                                            $request['start_date']
                                                        ) ?>

                                                        to

                                                        <?= leave_format_date(
                                                            $request['end_date']
                                                        ) ?>

                                                    </div>

                                                </div>

                                                <div>

                                                    <label class="small text-muted">
                                                        Reason
                                                    </label>

                                                    <div class="border rounded-3 p-3 mt-1"
                                                         style="white-space:pre-wrap;">

                                                        <?= leave_escape(
                                                            $request['reason']
                                                        ) ?>

                                                    </div>

                                                </div>

                                            </div>

                                            <div class="modal-footer">

                                                <button
                                                    type="button"
                                                    class="btn btn-light rounded-3"
                                                    data-bs-dismiss="modal">

                                                    Close

                                                </button>

                                            </div>

                                        </div>

                                    </div>

                                </div>

                                <!-- CANCEL MODAL -->
                                <div class="modal fade"
                                     id="cancelLeaveModal<?= (int)$request['leave_request_id'] ?>"
                                     tabindex="-1">

                                    <div class="modal-dialog modal-dialog-centered">

                                        <div class="modal-content border-0 shadow rounded-4">

                                            <div class="modal-header border-0">

                                                <h5 class="modal-title fw-bold">

                                                    Cancel Leave Request

                                                </h5>

                                                <button
                                                    type="button"
                                                    class="btn-close"
                                                    data-bs-dismiss="modal">
                                                </button>

                                            </div>

                                            <div class="modal-body">

                                                <p>

                                                    Are you sure you want to cancel this leave request?

                                                </p>

                                                <div class="alert alert-warning border-0 rounded-3 small">

                                                    This action will change the request status to Cancelled.

                                                </div>

                                            </div>

                                            <div class="modal-footer border-0">

                                                <button
                                                    type="button"
                                                    class="btn btn-light rounded-3"
                                                    data-bs-dismiss="modal">

                                                    Keep Request

                                                </button>

                                                <form method="POST">

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= leave_escape($_SESSION['leave_csrf']) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="cancel_leave">

                                                    <input
                                                        type="hidden"
                                                        name="leave_request_id"
                                                        value="<?= (int)$request['leave_request_id'] ?>">

                                                    <button
                                                        type="submit"
                                                        class="btn btn-danger rounded-3">

                                                        Cancel Request

                                                    </button>

                                                </form>

                                            </div>

                                        </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="leave-empty-state">

                    <i class="bi bi-calendar2-x d-block"></i>

                    <h6>No Leave Requests Yet</h6>

                    <p>
                        You haven't submitted any leave requests.
                    </p>

                    <button
                        type="button"
                        class="leave-apply-button mt-2"
                        data-bs-toggle="modal"
                        data-bs-target="#applyLeaveModal">

                        <i class="bi bi-plus-circle me-1"></i>

                        Apply for Leave

                    </button>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<!-- APPLY FOR LEAVE MODAL -->
<div class="modal fade"
     id="applyLeaveModal"
     tabindex="-1"
     aria-labelledby="applyLeaveModalLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered modal-lg">

        <div class="modal-content border-0 shadow rounded-4">

            <div class="modal-header border-0 pb-0">

                <div>

                    <h5 class="modal-title fw-bold"
                        id="applyLeaveModalLabel">

                        Apply for Leave

                    </h5>

                    <small class="text-muted">
                        Submit a leave request for Admin review.
                    </small>

                </div>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal">
                </button>

            </div>

            <form method="POST" id="leaveApplicationForm">

                <div class="modal-body pt-4">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= leave_escape($_SESSION['leave_csrf']) ?>">

                    <input
                        type="hidden"
                        name="action"
                        value="submit_leave">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Leave Type <span class="text-danger">*</span>
                            </label>

                            <select
                                name="leave_type"
                                class="form-select"
                                required>

                                <option value="">
                                    Select leave type
                                </option>

                                <option value="Vacation Leave">
                                    Vacation Leave
                                </option>

                                <option value="Sick Leave">
                                    Sick Leave
                                </option>

                                <option value="Personal Leave">
                                    Personal Leave
                                </option>

                                <option value="Emergency Leave">
                                    Emergency Leave
                                </option>

                                <option value="Other">
                                    Other
                                </option>

                            </select>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Start Date <span class="text-danger">*</span>
                            </label>

                            <input
                                type="date"
                                name="start_date"
                                id="leaveStartDate"
                                class="form-control"
                                min="<?= date('Y-m-d') ?>"
                                required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                End Date <span class="text-danger">*</span>
                            </label>

                            <input
                                type="date"
                                name="end_date"
                                id="leaveEndDate"
                                class="form-control"
                                min="<?= date('Y-m-d') ?>"
                                required>

                        </div>

                        <div class="col-12">

                            <label class="form-label fw-semibold">
                                Reason for Leave <span class="text-danger">*</span>
                            </label>

                            <textarea
                                name="reason"
                                class="form-control"
                                rows="4"
                                maxlength="5000"
                                placeholder="Provide the reason for your leave request..."
                                required></textarea>

                        </div>

                    </div>

                    <div class="alert alert-info border-0 rounded-3 small mt-3 mb-0">

                        <i class="bi bi-info-circle me-2"></i>

                        Your request will be submitted for Admin approval. Submission does not automatically mean your leave has been approved.

                    </div>

                </div>

                <div class="modal-footer border-0">

                    <button
                        type="button"
                        class="btn btn-light rounded-3 px-4"
                        data-bs-dismiss="modal">

                        Cancel

                    </button>

                    <button
                        type="submit"
                        class="btn btn-primary rounded-3 px-4">

                        <i class="bi bi-send me-1"></i>

                        Submit Request

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script>
const leaveStartDate = document.getElementById('leaveStartDate');
const leaveEndDate = document.getElementById('leaveEndDate');

if (leaveStartDate && leaveEndDate) {

    leaveStartDate.addEventListener('change', function () {

        leaveEndDate.min = this.value;

        if (leaveEndDate.value && leaveEndDate.value < this.value) {
            leaveEndDate.value = this.value;
        }
    });
}
</script>

<?php require_once 'includes/layout_footer.php'; ?>
