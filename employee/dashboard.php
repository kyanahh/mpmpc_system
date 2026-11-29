
<?php
// employee/dashboard.php

require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['employee_id'])) {
    header("Location: ../login.php");
    exit;
}

$employeeId = (int) $_SESSION['employee_id'];

$pageTitle = 'Dashboard';
$currentPage = 'dashboard';

$employee = null;
$releasedPayroll = null;
$payrollCount = 0;
$payrollError = false;

// --------------------------------------------------
// EMPLOYEE INFORMATION
// --------------------------------------------------
$stmt = $conn->prepare("
    SELECT
        employee_id,
        employee_code,
        first_name,
        middle_name,
        last_name,
        suffix,
        position,
        department_id,
        employment_type,
        hire_date,
        status,
        profile_photo
    FROM employees
    WHERE employee_id = ?
    LIMIT 1
");

if ($stmt) {
    $stmt->bind_param("i", $employeeId);
    $stmt->execute();

    $result = $stmt->get_result();
    $employee = $result->fetch_assoc();

    $stmt->close();
}

// --------------------------------------------------
// RELEASED PAYROLL SUMMARY
// --------------------------------------------------
$payrollStmt = $conn->prepare("
    SELECT
        pr.payroll_period_id,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        pr.gross_pay,
        pr.total_deductions,
        pr.net_pay,
        pr.payroll_status
    FROM payroll_records pr
    LEFT JOIN payroll_periods pp
        ON pp.payroll_period_id = pr.payroll_period_id
    WHERE pr.employee_id = ?
      AND pr.payroll_status = 'Released'
    ORDER BY pp.end_date DESC, pr.generated_at DESC
    LIMIT 1
");

if ($payrollStmt) {
    $payrollStmt->bind_param("i", $employeeId);
    $payrollStmt->execute();

    $payrollResult = $payrollStmt->get_result();
    $releasedPayroll = $payrollResult->fetch_assoc();

    $payrollStmt->close();
} else {
    $payrollError = true;
}


/* --------------------------------------------------
   LATEST EMPLOYEE ANNOUNCEMENTS
-------------------------------------------------- */

$latestAnnouncements = [];
$announcementCount = 0;

$announcementStmt = $conn->prepare("
    SELECT
        announcement_id,
        title,
        content,
        category,
        is_pinned,
        publish_date
    FROM announcements
    WHERE status = 'Published'
      AND publish_date <= NOW()
    ORDER BY is_pinned DESC, publish_date DESC
    LIMIT 5
");

if ($announcementStmt) {

    $announcementStmt->execute();

    $announcementResult = $announcementStmt->get_result();

    while ($announcementRow = $announcementResult->fetch_assoc()) {
        $latestAnnouncements[] = $announcementRow;
    }

    $announcementStmt->close();
}

$announcementCount = count($latestAnnouncements);


// --------------------------------------------------
// COUNT RELEASED PAYROLL RECORDS
// --------------------------------------------------
$countStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM payroll_records
    WHERE employee_id = ?
      AND payroll_status = 'Released'
");

if ($countStmt) {
    $countStmt->bind_param("i", $employeeId);
    $countStmt->execute();

    $countResult = $countStmt->get_result();
    $countData = $countResult->fetch_assoc();

    $payrollCount = (int) ($countData['total'] ?? 0);

    $countStmt->close();
}

// --------------------------------------------------
// HELPERS
// --------------------------------------------------
function employee_dashboard_escape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function employee_dashboard_money($value) {
    return '₱' . number_format((float) $value, 2);
}

$employeeFullName = 'Employee';

if ($employee) {
    $employeeFullName = trim(
        ($employee['first_name'] ?? '') . ' ' .
        (!empty($employee['middle_name']) ? $employee['middle_name'] . ' ' : '') .
        ($employee['last_name'] ?? '') .
        (!empty($employee['suffix']) ? ' ' . $employee['suffix'] : '')
    );
}

$firstName = $employee['first_name'] ?? 'Employee';

require_once 'includes/layout_header.php';
?>

<!-- WELCOME SECTION -->
<div class="mb-4">
    <h2 class="employee-page-title">
        Welcome back, <?= employee_dashboard_escape($firstName) ?>!
    </h2>

    <p class="employee-page-subtitle">
        Here's your employee portal overview.
    </p>
</div>

<!-- EMPLOYEE INFORMATION -->
<div class="employee-card mb-4">
    <div class="employee-card-body">
        <div class="d-flex flex-column flex-md-row align-items-md-center gap-3">

            <div class="employee-user-avatar"
                 style="width:70px;height:70px;font-size:24px;">

                <?php if (!empty($employee['profile_photo'])): ?>
                    <img src="../<?= employee_dashboard_escape($employee['profile_photo']) ?>"
                         alt="Employee Photo">
                <?php else: ?>
                    <?= strtoupper(substr($firstName, 0, 1)) ?>
                <?php endif; ?>

            </div>

            <div class="flex-grow-1">
                <h4 class="mb-1 fw-bold">
                    <?= employee_dashboard_escape($employeeFullName) ?>
                </h4>

                <div class="text-muted mb-2">
                    <?= employee_dashboard_escape($employee['position'] ?? 'Employee') ?>
                </div>

                <div class="d-flex flex-wrap gap-2">

                    <span class="employee-badge employee-badge-info">
                        <i class="bi bi-person-badge me-1"></i>
                        <?= employee_dashboard_escape($employee['employee_code'] ?? 'N/A') ?>
                    </span>

                    <span class="employee-badge employee-badge-secondary">
                        <?= employee_dashboard_escape($employee['employment_type'] ?? 'N/A') ?>
                    </span>

                    <span class="employee-badge <?= ($employee['status'] ?? '') === 'Active' ? 'employee-badge-success' : 'employee-badge-warning' ?>">
                        <?= employee_dashboard_escape($employee['status'] ?? 'Unknown') ?>
                    </span>

                </div>
            </div>

            <div>
                <a href="profile.php" class="employee-btn-outline">
                    <i class="bi bi-person-gear me-1"></i>
                    View Profile
                </a>
            </div>

        </div>
    </div>
</div>

<!-- OVERVIEW CARDS -->
<div class="row g-3 mb-4">

    <!-- ATTENDANCE -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="employee-card employee-stat-card">
            <div class="d-flex justify-content-between align-items-start">

                <div>
                    <div class="employee-stat-label">
                        Attendance
                    </div>

                    <div class="employee-stat-value">
                        <span class="text-muted fs-6">View Records</span>
                    </div>

                    <small class="text-muted">
                        Monitor your attendance
                    </small>
                </div>

                <div class="employee-stat-icon blue">
                    <i class="bi bi-calendar-check"></i>
                </div>

            </div>

            <div class="mt-3">
                <a href="attendance.php" class="small fw-semibold">
                    View Attendance <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- LEAVE -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="employee-card employee-stat-card">
            <div class="d-flex justify-content-between align-items-start">

                <div>
                    <div class="employee-stat-label">
                        Leave Requests
                    </div>

                    <div class="employee-stat-value">
                        <span class="text-muted fs-6">Manage Leave</span>
                    </div>

                    <small class="text-muted">
                        Apply and track requests
                    </small>
                </div>

                <div class="employee-stat-icon orange">
                    <i class="bi bi-calendar2-plus"></i>
                </div>

            </div>

            <div class="mt-3">
                <a href="leave.php" class="small fw-semibold">
                    View Leave <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- RELEASED PAYROLL -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="employee-card employee-stat-card">
            <div class="d-flex justify-content-between align-items-start">

                <div>
                    <div class="employee-stat-label">
                        Released Payroll
                    </div>

                    <div class="employee-stat-value">
                        <?= $payrollCount ?>
                    </div>

                    <small class="text-muted">
                        Available payroll records
                    </small>
                </div>

                <div class="employee-stat-icon green">
                    <i class="bi bi-wallet2"></i>
                </div>

            </div>

            <div class="mt-3">
                <a href="payroll.php" class="small fw-semibold">
                    View Payroll <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- PAYSLIPS -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="employee-card employee-stat-card">
            <div class="d-flex justify-content-between align-items-start">

                <div>
                    <div class="employee-stat-label">
                        Payslips
                    </div>

                    <div class="employee-stat-value">
                        <span class="text-muted fs-6">Documents</span>
                    </div>

                    <small class="text-muted">
                        Access released payslips
                    </small>
                </div>

                <div class="employee-stat-icon purple">
                    <i class="bi bi-file-earmark-text"></i>
                </div>

            </div>

            <div class="mt-3">
                <a href="payslips.php" class="small fw-semibold">
                    View Payslips <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    </div>

</div>

<!-- MAIN DASHBOARD CONTENT -->
<div class="row g-3">

    <!-- LATEST PAYROLL -->
    <div class="col-12 col-xl-8">

        <div class="employee-card mb-4">

            <div class="employee-card-header">
                <h5>
                    <i class="bi bi-wallet2 me-2 text-primary"></i>
                    Latest Released Payroll
                </h5>

                <a href="payroll.php" class="small fw-semibold">
                    View All
                </a>
            </div>

            <div class="employee-card-body">

                <?php if ($releasedPayroll): ?>

                    <div class="row g-3 mb-3">

                        <div class="col-12 col-md-4">
                            <div class="employee-stat-label">
                                Gross Pay
                            </div>

                            <div class="fs-5 fw-bold">
                                <?= employee_dashboard_money($releasedPayroll['gross_pay']) ?>
                            </div>
                        </div>

                        <div class="col-12 col-md-4">
                            <div class="employee-stat-label">
                                Total Deductions
                            </div>

                            <div class="fs-5 fw-bold text-danger">
                                <?= employee_dashboard_money($releasedPayroll['total_deductions']) ?>
                            </div>
                        </div>

                        <div class="col-12 col-md-4">
                            <div class="employee-stat-label">
                                Net Pay
                            </div>

                            <div class="fs-5 fw-bold text-success">
                                <?= employee_dashboard_money($releasedPayroll['net_pay']) ?>
                            </div>
                        </div>

                    </div>

                    <hr>

                    <div class="d-flex flex-column flex-md-row justify-content-between gap-2">

                        <div>
                            <div class="fw-semibold">
                                <?= employee_dashboard_escape($releasedPayroll['period_name'] ?? 'Payroll Period') ?>
                            </div>

                            <small class="text-muted">
                                <?= !empty($releasedPayroll['start_date']) ? date('M d, Y', strtotime($releasedPayroll['start_date'])) : '' ?>
                                -
                                <?= !empty($releasedPayroll['end_date']) ? date('M d, Y', strtotime($releasedPayroll['end_date'])) : '' ?>
                            </small>
                        </div>

                        <span class="employee-badge employee-badge-success align-self-start">
                            <i class="bi bi-check-circle me-1"></i>
                            Released
                        </span>

                    </div>

                    <div class="mt-3">
                        <a href="payslips.php" class="employee-btn-primary">
                            <i class="bi bi-file-earmark-text me-1"></i>
                            View Payslip
                        </a>
                    </div>

                <?php else: ?>

                    <div class="employee-empty-state">
                        <i class="bi bi-wallet"></i>
                        <h6 class="fw-semibold">No Released Payroll Yet</h6>
                        <p class="mb-0">
                            Your payroll information will appear here once it has been released.
                        </p>
                    </div>

                <?php endif; ?>

            </div>
        </div>

        
        <!-- ANNOUNCEMENTS -->
        <div class="employee-card">

            <div class="employee-card-header">

                <h5>
                    <i class="bi bi-megaphone me-2 text-primary"></i>
                    Announcements
                </h5>

                <a href="announcements.php" class="small fw-semibold">
                    View All
                </a>

            </div>

            <div class="employee-card-body">

                <?php if (!empty($latestAnnouncements)): ?>

                    <div class="d-flex flex-column gap-3">

                        <?php foreach ($latestAnnouncements as $announcement): ?>

                            <div class="border rounded-3 p-3">

                                <!-- ANNOUNCEMENT HEADER -->
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">

                                    <div class="flex-grow-1">

                                        <h6 class="fw-bold mb-1">

                                            <?php if ($announcement['is_pinned']): ?>

                                                <i class="bi bi-pin-fill text-primary me-1"></i>

                                            <?php endif; ?>

                                            <?= employee_dashboard_escape($announcement['title']) ?>

                                        </h6>

                                        <div class="d-flex flex-wrap align-items-center gap-2">

                                            <span class="employee-badge employee-badge-info">

                                                <?= employee_dashboard_escape(
                                                    $announcement['category'] ?? 'General'
                                                ) ?>

                                            </span>

                                            <?php if ($announcement['is_pinned']): ?>

                                                <span class="employee-badge employee-badge-warning">
                                                    Pinned
                                                </span>

                                            <?php endif; ?>

                                        </div>

                                    </div>

                                </div>

                                <!-- ANNOUNCEMENT CONTENT -->
                                <p class="text-muted small mb-2"
                                style="white-space:pre-wrap;word-break:break-word;">

                                    <?= employee_dashboard_escape(
                                        mb_substr($announcement['content'], 0, 180)
                                    ) ?>

                                    <?php if (mb_strlen($announcement['content']) > 180): ?>
                                        ...
                                    <?php endif; ?>

                                </p>

                                <!-- DATE -->
                                <div class="small text-muted">

                                    <i class="bi bi-calendar3 me-1"></i>

                                    <?= !empty($announcement['publish_date'])
                                        ? date(
                                            'M d, Y h:i A',
                                            strtotime($announcement['publish_date'])
                                        )
                                        : 'Date unavailable' ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <div class="mt-3 text-center">

                        <a href="announcements.php" class="employee-btn-outline">

                            <i class="bi bi-megaphone me-1"></i>
                            View All Announcements

                        </a>

                    </div>

                <?php else: ?>

                    <div class="employee-empty-state">

                        <i class="bi bi-megaphone"></i>

                        <h6 class="fw-semibold">
                            No Announcements Yet
                        </h6>

                        <p class="mb-0">
                            Published company announcements will appear here.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>
        <!-- END ANNOUNCEMENTS -->

    </div>

    <!-- QUICK LINKS -->
    <div class="col-12 col-xl-4">

        <div class="employee-card mb-4">

            <div class="employee-card-header">
                <h5>
                    <i class="bi bi-lightning-charge me-2 text-primary"></i>
                    Quick Access
                </h5>
            </div>

            <div class="employee-card-body">

                <div class="d-grid gap-3">

                    <a href="attendance.php"
                       class="employee-btn-outline text-start">
                        <i class="bi bi-calendar-check me-2 text-primary"></i>
                        My Attendance
                        <i class="bi bi-arrow-right float-end"></i>
                    </a>

                    <a href="leave.php"
                       class="employee-btn-outline text-start">
                        <i class="bi bi-calendar2-plus me-2 text-warning"></i>
                        Apply for Leave
                        <i class="bi bi-arrow-right float-end"></i>
                    </a>

                    <a href="payroll.php"
                       class="employee-btn-outline text-start">
                        <i class="bi bi-wallet2 me-2 text-success"></i>
                        My Payroll
                        <i class="bi bi-arrow-right float-end"></i>
                    </a>

                    <a href="payslips.php"
                       class="employee-btn-outline text-start">
                        <i class="bi bi-file-earmark-text me-2 text-info"></i>
                        My Payslips
                        <i class="bi bi-arrow-right float-end"></i>
                    </a>

                    <a href="profile.php"
                       class="employee-btn-outline text-start">
                        <i class="bi bi-person-circle me-2 text-secondary"></i>
                        My Profile
                        <i class="bi bi-arrow-right float-end"></i>
                    </a>

                </div>

            </div>
        </div>

        <!-- EMPLOYMENT INFORMATION -->
        <div class="employee-card">

            <div class="employee-card-header">
                <h5>
                    <i class="bi bi-person-badge me-2 text-primary"></i>
                    Employment Information
                </h5>
            </div>

            <div class="employee-card-body">

                <?php if ($employee): ?>

                    <div class="mb-3">
                        <small class="text-muted d-block">Employee ID</small>
                        <strong>
                            <?= employee_dashboard_escape($employee['employee_code'] ?? 'N/A') ?>
                        </strong>
                    </div>

                    <div class="mb-3">
                        <small class="text-muted d-block">Position</small>
                        <strong>
                            <?= employee_dashboard_escape($employee['position'] ?? 'N/A') ?>
                        </strong>
                    </div>

                    <div class="mb-3">
                        <small class="text-muted d-block">Department ID</small>
                        <strong>
                            <?= employee_dashboard_escape($employee['department_id'] ?? 'N/A') ?>
                        </strong>
                    </div>

                    <div class="mb-3">
                        <small class="text-muted d-block">Employment Type</small>
                        <strong>
                            <?= employee_dashboard_escape($employee['employment_type'] ?? 'N/A') ?>
                        </strong>
                    </div>

                    <div>
                        <small class="text-muted d-block">Date Hired</small>
                        <strong>
                            <?= !empty($employee['hire_date']) ? date('F d, Y', strtotime($employee['hire_date'])) : 'N/A' ?>
                        </strong>
                    </div>

                <?php else: ?>

                    <p class="text-muted mb-0">
                        Employee information is unavailable.
                    </p>

                <?php endif; ?>

            </div>
        </div>

    </div>

</div>

<?php require_once 'includes/layout_footer.php'; ?>
