
<?php
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');

$pageTitle = 'My Profile';
$currentPage = 'profile';

function profile_e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function profile_date($date): string {
    if (empty($date) || $date === '0000-00-00') {
        return '—';
    }

    return date('F d, Y', strtotime($date));
}

$userId = (int)(
    $_SESSION['employee_id']
    ?? $_SESSION['user_id']
    ?? $_SESSION['id']
    ?? 0
);

if (!$userId) {
    header('Location: ../login.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| PROFILE ID
|--------------------------------------------------------------------------
| This assumes the Payroll Staff session ID corresponds to employee_id.
| If your login system stores employee_id separately, use that session key.
*/

$employeeId = $userId;

$errors = [];
$successMessage = '';

if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| FETCH EMPLOYEE
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT *
    FROM employees
    WHERE employee_id = ?
    LIMIT 1
");

$stmt->bind_param('i', $employeeId);
$stmt->execute();

$employee = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$employee) {
    die('Employee profile not found.');
}

/*
|--------------------------------------------------------------------------
| UPDATE PROFILE
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['update_profile'])) {

    if (!hash_equals(
        $_SESSION['profile_csrf'],
        $_POST['csrf_token'] ?? ''
    )) {
        $errors[] = 'Invalid form request. Please refresh the page.';
    }

    $firstName = trim($_POST['first_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $suffix = trim($_POST['suffix'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $birthDate = trim($_POST['birth_date'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $contactNumber = trim($_POST['contact_number'] ?? '');
    $address = trim($_POST['address'] ?? '');

    if ($firstName === '') {
        $errors[] = 'First name is required.';
    }

    if ($lastName === '') {
        $errors[] = 'Last name is required.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    /*
    |--------------------------------------------------------------------------
    | EMAIL VALIDATION
    |--------------------------------------------------------------------------
    */

    $emailCheck = $conn->prepare("
        SELECT employee_id
        FROM employees
        WHERE email = ?
        AND employee_id != ?
        LIMIT 1
    ");

    $emailCheck->bind_param('si', $email, $employeeId);
    $emailCheck->execute();

    $emailExists = $emailCheck->get_result()->num_rows > 0;
    $emailCheck->close();

    if ($emailExists) {
        $errors[] = 'Email address is already used by another employee.';
    }

    /*
    |--------------------------------------------------------------------------
    | PROFILE PHOTO UPLOAD
    |--------------------------------------------------------------------------
    */

    $profilePhoto = $employee['profile_photo'] ?? null;

    if (
        isset($_FILES['profile_photo'])
        && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Profile photo upload failed.';
        } else {

            $fileSize = $_FILES['profile_photo']['size'];

            if ($fileSize > 5 * 1024 * 1024) {
                $errors[] = 'Profile photo must not exceed 5MB.';
            }

            $allowedMimeTypes = [
                'image/jpeg',
                'image/png',
                'image/webp'
            ];

            $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file(
                $fileInfo,
                $_FILES['profile_photo']['tmp_name']
            );
            finfo_close($fileInfo);

            if (!in_array($mimeType, $allowedMimeTypes, true)) {
                $errors[] = 'Only JPG, PNG, and WEBP images are allowed.';
            }

            if (empty($errors)) {

                $uploadDirectory = '../uploads/profile/';

                if (!is_dir($uploadDirectory)) {
                    mkdir($uploadDirectory, 0755, true);
                }

                $extension = match ($mimeType) {
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => ''
                };

                $newFileName = 'employee_'
                    . $employeeId
                    . '_'
                    . time()
                    . '.'
                    . $extension;

                $uploadPath = $uploadDirectory . $newFileName;

                if (
                    move_uploaded_file(
                        $_FILES['profile_photo']['tmp_name'],
                        $uploadPath
                    )
                ) {

                    $profilePhoto = 'uploads/profile/' . $newFileName;

                } else {
                    $errors[] = 'Unable to save the uploaded profile photo.';
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE PROFILE
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        $stmt = $conn->prepare("
            UPDATE employees
            SET
                first_name = ?,
                middle_name = ?,
                last_name = ?,
                suffix = ?,
                gender = ?,
                birth_date = ?,
                email = ?,
                contact_number = ?,
                address = ?,
                profile_photo = ?,
                updated_at = NOW()
            WHERE employee_id = ?
        ");

        $stmt->bind_param(
            'ssssssssssi',
            $firstName,
            $middleName,
            $lastName,
            $suffix,
            $gender,
            $birthDate,
            $email,
            $contactNumber,
            $address,
            $profilePhoto,
            $employeeId
        );

        if ($stmt->execute()) {

            $stmt->close();

            $successMessage = 'Your profile has been updated successfully.';

            /*
            |--------------------------------------------------------------------------
            | REFRESH EMPLOYEE DATA
            |--------------------------------------------------------------------------
            */

            $stmt = $conn->prepare("
                SELECT *
                FROM employees
                WHERE employee_id = ?
                LIMIT 1
            ");

            $stmt->bind_param('i', $employeeId);
            $stmt->execute();

            $employee = $stmt->get_result()->fetch_assoc();
            $stmt->close();

        } else {

            $errors[] = 'Unable to update profile.';
            $stmt->close();
        }
    }
}

/*
|--------------------------------------------------------------------------
| EMPLOYEE DISPLAY DATA
|--------------------------------------------------------------------------
*/

$employeeName = trim(
    ($employee['first_name'] ?? '')
    . ' '
    . ($employee['middle_name'] ?? '')
    . ' '
    . ($employee['last_name'] ?? '')
    . ' '
    . ($employee['suffix'] ?? '')
);

$employeeName = preg_replace('/\s+/', ' ', $employeeName);

$photoPath = !empty($employee['profile_photo'])
    ? '../' . $employee['profile_photo']
    : '';

$initials = strtoupper(
    substr($employee['first_name'] ?? '', 0, 1)
    . substr($employee['last_name'] ?? '', 0, 1)
);

require_once 'includes/layout_header.php';
?>

<div class="container-fluid py-3">

    <!-- PAGE HEADER -->

    <div class="mb-4">
        <h2 class="fw-bold mb-1">
            <i class="bi bi-person-circle text-primary me-2"></i>
            My Profile
        </h2>

        <p class="text-muted mb-0">
            Manage your personal information and view your employment details.
        </p>
    </div>

    <!-- ALERTS -->

    <?php if (!empty($successMessage)): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle me-2"></i>
            <?php echo profile_e($successMessage); ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <div class="fw-bold mb-2">
                <i class="bi bi-exclamation-circle me-2"></i>
                Please check the following:
            </div>

            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo profile_e($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- PROFILE OVERVIEW -->

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">

            <div class="row align-items-center">

                <div class="col-md-auto text-center mb-3 mb-md-0">

                    <?php if ($photoPath): ?>

                        <img src="<?php echo profile_e($photoPath); ?>"
                             class="profile-avatar"
                             alt="Profile Photo">

                    <?php else: ?>

                        <div class="profile-avatar profile-initials">
                            <?php echo profile_e($initials); ?>
                        </div>

                    <?php endif; ?>

                </div>

                <div class="col">

                    <h3 class="fw-bold mb-1">
                        <?php echo profile_e($employeeName); ?>
                    </h3>

                    <div class="text-muted mb-2">
                        <?php echo profile_e($employee['position']); ?>
                    </div>

                    <div class="d-flex flex-wrap gap-2">

                        <span class="badge bg-primary-subtle text-primary">
                            <?php echo profile_e($employee['employee_code']); ?>
                        </span>

                        <span class="badge bg-success-subtle text-success">
                            <?php echo profile_e($employee['status']); ?>
                        </span>

                        <span class="badge bg-secondary-subtle text-secondary">
                            <?php echo profile_e($employee['employment_type']); ?>
                        </span>

                    </div>

                </div>

            </div>

        </div>
    </div>

    <!-- PROFILE CONTENT -->

    <div class="row g-4">

        <!-- PERSONAL INFORMATION -->

        <div class="col-lg-8">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-header bg-white py-3">
                    <h5 class="fw-bold mb-0">
                        <i class="bi bi-person-lines-fill text-primary me-2"></i>
                        Personal Information
                    </h5>
                </div>

                <div class="card-body p-4">

                    <form method="POST"
                          enctype="multipart/form-data">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?php echo profile_e($_SESSION['profile_csrf']); ?>">

                        <div class="row g-3">

                            <!-- FIRST NAME -->

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    First Name <span class="text-danger">*</span>
                                </label>

                                <input type="text"
                                       name="first_name"
                                       class="form-control"
                                       required
                                       value="<?php echo profile_e($employee['first_name']); ?>">
                            </div>

                            <!-- MIDDLE NAME -->

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Middle Name
                                </label>

                                <input type="text"
                                       name="middle_name"
                                       class="form-control"
                                       value="<?php echo profile_e($employee['middle_name']); ?>">
                            </div>

                            <!-- LAST NAME -->

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Last Name <span class="text-danger">*</span>
                                </label>

                                <input type="text"
                                       name="last_name"
                                       class="form-control"
                                       required
                                       value="<?php echo profile_e($employee['last_name']); ?>">
                            </div>

                            <!-- SUFFIX -->

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Suffix
                                </label>

                                <input type="text"
                                       name="suffix"
                                       class="form-control"
                                       value="<?php echo profile_e($employee['suffix']); ?>"
                                       placeholder="Jr., Sr., III">
                            </div>

                            <!-- GENDER -->

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Gender
                                </label>

                                <select name="gender"
                                        class="form-select">

                                    <option value="">Select Gender</option>

                                    <option value="Male"
                                        <?php echo ($employee['gender'] === 'Male') ? 'selected' : ''; ?>>
                                        Male
                                    </option>

                                    <option value="Female"
                                        <?php echo ($employee['gender'] === 'Female') ? 'selected' : ''; ?>>
                                        Female
                                    </option>

                                    <option value="Other"
                                        <?php echo ($employee['gender'] === 'Other') ? 'selected' : ''; ?>>
                                        Other
                                    </option>

                                </select>
                            </div>

                            <!-- BIRTH DATE -->

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Birth Date
                                </label>

                                <input type="date"
                                       name="birth_date"
                                       class="form-control"
                                       value="<?php echo profile_e($employee['birth_date']); ?>">
                            </div>

                            <!-- EMAIL -->

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Email Address <span class="text-danger">*</span>
                                </label>

                                <input type="email"
                                       name="email"
                                       class="form-control"
                                       required
                                       value="<?php echo profile_e($employee['email']); ?>">
                            </div>

                            <!-- CONTACT -->

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Contact Number
                                </label>

                                <input type="text"
                                       name="contact_number"
                                       class="form-control"
                                       value="<?php echo profile_e($employee['contact_number']); ?>">
                            </div>

                            <!-- ADDRESS -->

                            <div class="col-12">
                                <label class="form-label fw-semibold">
                                    Address
                                </label>

                                <textarea name="address"
                                          class="form-control"
                                          rows="3"><?php echo profile_e($employee['address']); ?></textarea>
                            </div>

                            <!-- PHOTO -->

                            <div class="col-12">

                                <label class="form-label fw-semibold">
                                    Profile Photo
                                </label>

                                <input type="file"
                                       name="profile_photo"
                                       class="form-control"
                                       accept=".jpg,.jpeg,.png,.webp">

                                <small class="text-muted">
                                    JPG, PNG, or WEBP. Maximum size: 5MB.
                                </small>

                            </div>

                            <!-- BUTTON -->

                            <div class="col-12 pt-3">

                                <button type="submit"
                                        name="update_profile"
                                        class="btn btn-primary px-4">

                                    <i class="bi bi-save me-2"></i>
                                    Save Changes

                                </button>

                            </div>

                        </div>

                    </form>

                </div>

            </div>

        </div>

        <!-- EMPLOYMENT INFORMATION -->

        <div class="col-lg-4">

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">
                    <h5 class="fw-bold mb-0">
                        <i class="bi bi-briefcase text-primary me-2"></i>
                        Employment Information
                    </h5>
                </div>

                <div class="card-body">

                    <div class="profile-info-item">
                        <small class="text-muted">Employee Code</small>
                        <div class="fw-semibold">
                            <?php echo profile_e($employee['employee_code']); ?>
                        </div>
                    </div>

                    <hr>

                    <div class="profile-info-item">
                        <small class="text-muted">Position</small>
                        <div class="fw-semibold">
                            <?php echo profile_e($employee['position']); ?>
                        </div>
                    </div>

                    <hr>

                    <div class="profile-info-item">
                        <small class="text-muted">Department ID</small>
                        <div class="fw-semibold">
                            <?php echo profile_e($employee['department_id']); ?>
                        </div>
                    </div>

                    <hr>

                    <div class="profile-info-item">
                        <small class="text-muted">Employment Type</small>
                        <div class="fw-semibold">
                            <?php echo profile_e($employee['employment_type']); ?>
                        </div>
                    </div>

                    <hr>

                    <div class="profile-info-item">
                        <small class="text-muted">Hire Date</small>
                        <div class="fw-semibold">
                            <?php echo profile_date($employee['hire_date']); ?>
                        </div>
                    </div>

                    <hr>

                    <div class="profile-info-item">
                        <small class="text-muted">Salary Type</small>
                        <div class="fw-semibold">
                            <?php echo profile_e($employee['salary_type']); ?>
                        </div>
                    </div>

                    <hr>

                    <div class="profile-info-item">
                        <small class="text-muted">Employment Status</small>
                        <div>
                            <span class="badge bg-success">
                                <?php echo profile_e($employee['status']); ?>
                            </span>
                        </div>
                    </div>

                </div>

            </div>

            <!-- ACCOUNT INFORMATION -->

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-white py-3">
                    <h5 class="fw-bold mb-0">
                        <i class="bi bi-shield-lock text-primary me-2"></i>
                        Profile Security
                    </h5>
                </div>

                <div class="card-body">

                    <p class="text-muted small mb-0">
                        Your employment details and compensation information
                        are managed by the authorized HR and Payroll
                        administrators. You may update your personal
                        contact information through this page.
                    </p>

                </div>

            </div>

        </div>

    </div>

</div>

<style>

.profile-avatar {
    width: 115px;
    height: 115px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid #f1f3f5;
}

.profile-initials {
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e9f2ff;
    color: #0d6efd;
    font-size: 32px;
    font-weight: bold;
}

.profile-info-item {
    padding: 4px 0;
}

.profile-info-item small {
    display: block;
    margin-bottom: 5px;
}

.card {
    border-radius: 12px;
}

.card-header {
    border-bottom: 1px solid #f0f0f0;
}

</style>

<?php
require_once 'includes/layout_footer.php';
?>
