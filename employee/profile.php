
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

$currentPage = 'profile';
$pageTitle = 'My Profile';

/*
========================================================
FETCH EMPLOYEE PROFILE
========================================================
*/

$query = "
    SELECT
        e.*,
        d.department_name
    FROM employees e
    LEFT JOIN departments d
        ON e.department_id = d.department_id
    WHERE e.employee_id = ?
    LIMIT 1
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $employee_id);
$stmt->execute();

$result = $stmt->get_result();
$employee = $result->fetch_assoc();

$stmt->close();

if (!$employee) {
    die("Employee profile could not be found.");
}

/*
========================================================
HELPERS
========================================================
*/

function profileEscape($value)
{
    return htmlspecialchars((string)($value ?? 'N/A'), ENT_QUOTES, 'UTF-8');
}

function profileValue($employee, $key, $default = 'N/A')
{
    if (!isset($employee[$key]) || $employee[$key] === '') {
        return $default;
    }

    return $employee[$key];
}

function profileDate($date)
{
    if (empty($date) || $date === '0000-00-00') {
        return 'N/A';
    }

    $timestamp = strtotime($date);

    if (!$timestamp) {
        return 'N/A';
    }

    return date('F d, Y', $timestamp);
}

/*
========================================================
EMPLOYEE NAME
========================================================
*/

$fullName = trim(
    ($employee['first_name'] ?? '') . ' ' .
    ($employee['middle_name'] ?? '') . ' ' .
    ($employee['last_name'] ?? '') . ' ' .
    ($employee['suffix'] ?? '')
);

$fullName = preg_replace('/\s+/', ' ', $fullName);

/*
========================================================
PROFILE PHOTO
========================================================
*/

$profilePhoto = $employee['profile_photo'] ?? '';

require_once 'includes/layout_header.php';
?>

<style>
/* PROFILE PAGE */

.employee-profile-page {
    width: 100%;
}

.profile-page-heading {
    margin-bottom: 25px;
}

.profile-page-heading h2 {
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 6px;
}

.profile-page-heading p {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 0;
}

/* PROFILE HERO */

.profile-hero-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 28px;
    margin-bottom: 24px;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.profile-hero-content {
    display: flex;
    align-items: center;
    gap: 25px;
}

.profile-avatar {
    width: 115px;
    height: 115px;
    border-radius: 50%;
    background: #e8f0ff;
    color: #2563eb;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 40px;
    font-weight: 700;
    overflow: hidden;
    flex-shrink: 0;
    border: 4px solid #f1f5f9;
}

.profile-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.profile-hero-name {
    font-size: 23px;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 5px;
}

.profile-hero-position {
    color: #64748b;
    font-size: 14px;
    margin-bottom: 12px;
}

.profile-hero-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.profile-meta-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #f1f5f9;
    color: #475569;
    border-radius: 20px;
    padding: 7px 12px;
    font-size: 12px;
    font-weight: 500;
}

.profile-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #dcfce7;
    color: #15803d;
    border-radius: 20px;
    padding: 7px 12px;
    font-size: 12px;
    font-weight: 600;
}

/* INFORMATION CARDS */

.profile-section-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    margin-bottom: 24px;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
    overflow: hidden;
}

.profile-section-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
}

.profile-section-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
}

.profile-section-header h5 {
    font-size: 15px;
    font-weight: 700;
    margin: 0;
}

.profile-section-header p {
    color: #64748b;
    font-size: 12px;
    margin: 4px 0 0;
}

.profile-section-body {
    padding: 25px;
}

.profile-info-item {
    margin-bottom: 24px;
}

.profile-info-item:last-child {
    margin-bottom: 0;
}

.profile-info-label {
    color: #64748b;
    font-size: 12px;
    margin-bottom: 7px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.profile-info-value {
    font-size: 14px;
    font-weight: 600;
    color: #1e293b;
    word-break: break-word;
}

.profile-info-value.muted {
    color: #94a3b8;
    font-weight: 500;
}

.profile-notice {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    background: #eff6ff;
    border: 1px solid #dbeafe;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 24px;
}

.profile-notice-icon {
    font-size: 18px;
    color: #2563eb;
    margin-top: 1px;
}

.profile-notice-content {
    font-size: 13px;
    color: #1e40af;
    line-height: 1.7;
}

.profile-notice-content strong {
    display: block;
    margin-bottom: 3px;
}

@media (max-width: 768px) {

    .profile-hero-card {
        padding: 20px;
    }

    .profile-hero-content {
        flex-direction: column;
        align-items: flex-start;
        gap: 18px;
    }

    .profile-avatar {
        width: 95px;
        height: 95px;
        font-size: 32px;
    }

    .profile-hero-name {
        font-size: 20px;
    }

    .profile-section-body {
        padding: 20px;
    }
}
</style>

<div class="employee-profile-page">

    <!-- PAGE HEADER -->
    <div class="profile-page-heading">

        <h2>My Profile</h2>

        <p>
            View your personal information and employment details.
        </p>

    </div>

    <!-- PROFILE HERO -->
    <div class="profile-hero-card">

        <div class="profile-hero-content">

            <div class="profile-avatar">

                <?php if (!empty($profilePhoto)): ?>

                    <img
                        src="../<?= profileEscape($profilePhoto) ?>"
                        alt="Employee Profile Photo">

                <?php else: ?>

                    <?php
                    $initials = strtoupper(
                        substr($employee['first_name'] ?? 'E', 0, 1) .
                        substr($employee['last_name'] ?? '', 0, 1)
                    );
                    ?>

                    <?= profileEscape($initials) ?>

                <?php endif; ?>

            </div>

            <div class="flex-grow-1">

                <div class="profile-hero-name">

                    <?= profileEscape($fullName) ?>

                </div>

                <div class="profile-hero-position">

                    <?= profileEscape(
                        profileValue($employee, 'position')
                    ) ?>

                </div>

                <div class="profile-hero-meta">

                    <span class="profile-meta-badge">

                        <i class="bi bi-person-badge"></i>

                        <?= profileEscape(
                            profileValue($employee, 'employee_code')
                        ) ?>

                    </span>

                    <span class="profile-meta-badge">

                        <i class="bi bi-building"></i>

                        <?= profileEscape(
                            profileValue($employee, 'department_name')
                        ) ?>

                    </span>

                    <span class="profile-status-badge">

                        <i class="bi bi-check-circle-fill"></i>

                        <?= profileEscape(
                            profileValue($employee, 'status')
                        ) ?>

                    </span>

                </div>

            </div>

        </div>

    </div>

    <!-- NOTICE -->
    <div class="profile-notice">

        <div class="profile-notice-icon">
            <i class="bi bi-info-circle-fill"></i>
        </div>

        <div class="profile-notice-content">

            <strong>Employee Information</strong>

            This page displays the information currently recorded
            in the cooperative's employee records. If any information
            is incorrect or needs updating, please contact the HR
            department.

        </div>

    </div>

    <!-- PERSONAL INFORMATION -->
    <div class="profile-section-card">

        <div class="profile-section-header">

            <div class="profile-section-icon bg-primary-subtle text-primary">

                <i class="bi bi-person"></i>

            </div>

            <div>

                <h5>Personal Information</h5>

                <p>Basic employee identification information</p>

            </div>

        </div>

        <div class="profile-section-body">

            <div class="row">

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-person"></i>
                            First Name

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'first_name')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-person"></i>
                            Middle Name

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'middle_name')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-person"></i>
                            Last Name

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'last_name')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-person"></i>
                            Suffix

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'suffix')
                            ) ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- CONTACT INFORMATION -->
    <div class="profile-section-card">

        <div class="profile-section-header">

            <div class="profile-section-icon bg-success-subtle text-success">

                <i class="bi bi-telephone"></i>

            </div>

            <div>

                <h5>Contact Information</h5>

                <p>Employee contact details</p>

            </div>

        </div>

        <div class="profile-section-body">

            <div class="row">

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-envelope"></i>
                            Email Address

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'email')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-telephone"></i>
                            Contact Number

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'contact_number')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-12">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-geo-alt"></i>
                            Address

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'address')
                            ) ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- EMPLOYMENT INFORMATION -->
    <div class="profile-section-card">

        <div class="profile-section-header">

            <div class="profile-section-icon bg-warning-subtle text-warning">

                <i class="bi bi-briefcase"></i>

            </div>

            <div>

                <h5>Employment Information</h5>

                <p>Official employment details</p>

            </div>

        </div>

        <div class="profile-section-body">

            <div class="row">

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-person-badge"></i>
                            Employee Code

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'employee_code')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-building"></i>
                            Department

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'department_name')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-briefcase"></i>
                            Position

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'position')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-person-workspace"></i>
                            Employment Type

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'employment_type')
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-calendar-check"></i>
                            Date Hired

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileDate(
                                    $employee['hire_date'] ?? null
                                )
                            ) ?>

                        </div>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="profile-info-item">

                        <div class="profile-info-label">

                            <i class="bi bi-check-circle"></i>
                            Employment Status

                        </div>

                        <div class="profile-info-value">

                            <?= profileEscape(
                                profileValue($employee, 'status')
                            ) ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<?php require_once 'includes/layout_footer.php'; ?>
