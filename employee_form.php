
<?php
require_once 'includes/auth.php';

requireRole(['Administrator', 'Payroll Staff']);

$pageTitle = 'Employee Form';
$currentPage = 'employees';
$basePath = '';

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/* =========================================
   DETERMINE MODE
========================================= */

$employeeId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isEdit = $employeeId > 0;

$employee = [
    'employee_code' => '',
    'first_name' => '',
    'middle_name' => '',
    'last_name' => '',
    'suffix' => '',
    'gender' => '',
    'birth_date' => '',
    'email' => '',
    'contact_number' => '',
    'address' => '',
    'department_id' => '',
    'position' => '',
    'employment_type' => 'Regular',
    'hire_date' => '',
    'salary_type' => 'Monthly',
    'basic_salary' => '',
    'status' => 'Active'
];

$error = '';

/* =========================================
   LOAD EMPLOYEE FOR EDITING
========================================= */

if ($isEdit) {

    $stmt = $conn->prepare("
        SELECT *
        FROM employees
        WHERE employee_id = ?
    ");

    $stmt->bind_param('i', $employeeId);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $stmt->close();
        exit('Employee record not found.');
    }

    $employee = $result->fetch_assoc();
    $stmt->close();
}

/* =========================================
   PROCESS FORM
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {

        // Preserve the existing employee code when editing.
        // New employee codes are generated after inserting the record.
        $employee['employee_code'] = $isEdit
            ? $employee['employee_code']
            : '';
        $employee['first_name'] = trim($_POST['first_name'] ?? '');
        $employee['middle_name'] = trim($_POST['middle_name'] ?? '');
        $employee['last_name'] = trim($_POST['last_name'] ?? '');
        $employee['suffix'] = trim($_POST['suffix'] ?? '');
        $employee['gender'] = $_POST['gender'] ?? '';
        $employee['birth_date'] = $_POST['birth_date'] ?? '';
        $employee['email'] = trim($_POST['email'] ?? '');
        $employee['contact_number'] = trim($_POST['contact_number'] ?? '');
        $employee['address'] = trim($_POST['address'] ?? '');
        $employee['department_id'] = $_POST['department_id'] ?? '';
        $employee['position'] = trim($_POST['position'] ?? '');
        $employee['employment_type'] = $_POST['employment_type'] ?? '';
        $employee['hire_date'] = $_POST['hire_date'] ?? '';
        $employee['salary_type'] = $_POST['salary_type'] ?? '';
        $employee['basic_salary'] = $_POST['basic_salary'] ?? '';
        $employee['status'] = $_POST['status'] ?? '';

        /* =================================
           VALIDATION
        ================================= */

        if (
            $employee['first_name'] === '' ||
            $employee['last_name'] === '' ||
            $employee['position'] === '' ||
            $employee['hire_date'] === '' ||
            $employee['salary_type'] === '' ||
            $employee['basic_salary'] === ''
        ) {

            $error = 'Please complete all required fields.';

        } elseif (
            !is_numeric($employee['basic_salary']) ||
            (float)$employee['basic_salary'] < 0
        ) {

            $error = 'Please enter a valid salary amount.';

        } elseif (
            $employee['email'] !== '' &&
            !filter_var($employee['email'], FILTER_VALIDATE_EMAIL)
        ) {

            $error = 'Please enter a valid email address.';

        } else {


/* =========================================
   INSERT OR UPDATE EMPLOYEE
========================================= */

if ($error === '') {

    $departmentId = $employee['department_id'] !== ''
        ? (int)$employee['department_id']
        : null;

    $middleName = $employee['middle_name'] !== ''
        ? $employee['middle_name']
        : null;

    $suffix = $employee['suffix'] !== ''
        ? $employee['suffix']
        : null;

    $birthDate = $employee['birth_date'] !== ''
        ? $employee['birth_date']
        : null;

    $email = $employee['email'] !== ''
        ? $employee['email']
        : null;

    $contactNumber = $employee['contact_number'] !== ''
        ? $employee['contact_number']
        : null;

    $address = $employee['address'] !== ''
        ? $employee['address']
        : null;

    $basicSalary = (float)$employee['basic_salary'];

    if ($isEdit) {

        /* =================================
           UPDATE EXISTING EMPLOYEE
        ================================= */

        $stmt = $conn->prepare("
            UPDATE employees
            SET
                employee_code = ?,
                first_name = ?,
                middle_name = ?,
                last_name = ?,
                suffix = ?,
                gender = ?,
                birth_date = ?,
                email = ?,
                contact_number = ?,
                address = ?,
                department_id = ?,
                position = ?,
                employment_type = ?,
                hire_date = ?,
                salary_type = ?,
                basic_salary = ?,
                status = ?
            WHERE employee_id = ?
        ");

        $stmt->bind_param(
            'ssssssssssissssdsi',
            $employee['employee_code'],
            $employee['first_name'],
            $middleName,
            $employee['last_name'],
            $suffix,
            $employee['gender'],
            $birthDate,
            $email,
            $contactNumber,
            $address,
            $departmentId,
            $employee['position'],
            $employee['employment_type'],
            $employee['hire_date'],
            $employee['salary_type'],
            $basicSalary,
            $employee['status'],
            $employeeId
        );

        if ($stmt->execute()) {

            logActivity(
                $_SESSION['user_id'],
                'UPDATE',
                'Employee Management',
                $employeeId,
                'Updated employee record.'
            );

            $stmt->close();

            header(
                "Location: employee_view.php?id=" .
                $employeeId .
                "&saved=1"
            );

            exit;

        } else {

            $error = 'Unable to update employee: ' . $stmt->error;
            $stmt->close();

        }

    } else {

            /* =================================
            INSERT NEW EMPLOYEE
            ================================= */

            // Temporary unique code used during insertion.
            // The final employee code will be based on the employee ID.
            $temporaryCode = 'TEMP-' . bin2hex(random_bytes(8));

            $stmt = $conn->prepare("
                INSERT INTO employees (
                    employee_code,
                    first_name,
                    middle_name,
                    last_name,
                    suffix,
                    gender,
                    birth_date,
                    email,
                    contact_number,
                    address,
                    department_id,
                    position,
                    employment_type,
                    hire_date,
                    salary_type,
                    basic_salary,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                'ssssssssssissssds',
                $temporaryCode,
                $employee['first_name'],
                $middleName,
                $employee['last_name'],
                $suffix,
                $employee['gender'],
                $birthDate,
                $email,
                $contactNumber,
                $address,
                $departmentId,
                $employee['position'],
                $employee['employment_type'],
                $employee['hire_date'],
                $employee['salary_type'],
                $basicSalary,
                $employee['status']
            );

            if ($stmt->execute()) {

                $savedEmployeeId = $stmt->insert_id;
                $stmt->close();

                /* =================================
                GENERATE FINAL EMPLOYEE CODE
                ================================= */

                $generatedCode = 'MPMPC-EMP-' .
                    str_pad($savedEmployeeId, 4, '0', STR_PAD_LEFT);

                $updateCodeStmt = $conn->prepare("
                    UPDATE employees
                    SET employee_code = ?
                    WHERE employee_id = ?
                ");

                $updateCodeStmt->bind_param(
                    'si',
                    $generatedCode,
                    $savedEmployeeId
                );

                if ($updateCodeStmt->execute()) {

                    $updateCodeStmt->close();

                    logActivity(
                        $_SESSION['user_id'],
                        'CREATE',
                        'Employee Management',
                        $savedEmployeeId,
                        'Created employee record with code ' . $generatedCode
                    );

                    header(
                        "Location: employee_view.php?id=" .
                        $savedEmployeeId .
                        "&saved=1"
                    );

                    exit;

                } else {

                    $error = 'Employee was inserted but employee code could not be generated.';

                    $updateCodeStmt->close();

                }

            } else {

                $error = 'Unable to save employee: ' . $stmt->error;
                $stmt->close();

            }

        }

    }

        }

    }

}

/* =========================================
   DEPARTMENTS
========================================= */

$departments = [];

$departmentQuery = $conn->query("
    SELECT department_id, department_name
    FROM departments
    ORDER BY department_name ASC
");

if ($departmentQuery) {
    while ($row = $departmentQuery->fetch_assoc()) {
        $departments[] = $row;
    }
}

if ($departmentQuery) {

    while ($row = $departmentQuery->fetch_assoc()) {
        $departments[] = $row;
    }

}

/* =========================================
   LAYOUT
========================================= */

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<div class="main-content">

    <?php include 'includes/navbar.php'; ?>

    <div class="content-area">

        <div class="mb-4">

            <a
                href="employees.php"
                class="text-decoration-none text-secondary"
            >

                <i class="bi bi-arrow-left"></i>
                Back to Employees

            </a>

        </div>

        <div class="d-flex justify-content-between align-items-center mb-4">

            <div>

                <h3 class="page-title">

                    <?= $isEdit ? 'Edit Employee' : 'Add Employee' ?>

                </h3>

                <p class="text-muted mb-0">

                    <?= $isEdit
                        ? 'Update employee information.'
                        : 'Register a new employee.' ?>

                </p>

            </div>

        </div>

        <?php if ($error !== ''): ?>

            <div class="alert alert-danger">

                <i class="bi bi-exclamation-circle me-2"></i>

                <?= htmlspecialchars($error) ?>

            </div>

        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($csrfToken) ?>"
            >

            <!-- PERSONAL INFORMATION -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">

                    <h5 class="section-title mb-0">

                        <i class="bi bi-person me-2"></i>
                        Personal Information

                    </h5>

                </div>

                <div class="card-body">

                    <div class="row g-3">

                        <div class="col-md-4">

                            <label class="form-label">
                                Employee Code
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                value="<?= $isEdit
                                    ? htmlspecialchars($employee['employee_code'])
                                    : 'Automatically generated upon saving' ?>"
                                readonly
                            >

                            <small class="text-muted">
                                Employee code is automatically assigned by the system.
                            </small>

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                First Name <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="first_name"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['first_name']) ?>"
                                required
                            >

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Middle Name
                            </label>

                            <input
                                type="text"
                                name="middle_name"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['middle_name'] ?? '') ?>"
                            >

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Last Name <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="last_name"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['last_name']) ?>"
                                required
                            >

                        </div>

                        <div class="col-md-2">

                            <label class="form-label">
                                Suffix
                            </label>

                            <input
                                type="text"
                                name="suffix"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['suffix'] ?? '') ?>"
                                placeholder="Jr., Sr., III"
                            >

                        </div>

                        <div class="col-md-3">

                            <label class="form-label">
                                Gender
                            </label>

                            <select
                                name="gender"
                                class="form-select"
                            >

                                <option value="">
                                    Select Gender
                                </option>

                                <option
                                    value="Male"
                                    <?= ($employee['gender'] ?? '') === 'Male' ? 'selected' : '' ?>
                                >
                                    Male
                                </option>

                                <option
                                    value="Female"
                                    <?= ($employee['gender'] ?? '') === 'Female' ? 'selected' : '' ?>
                                >
                                    Female
                                </option>

                            </select>

                        </div>

                        <div class="col-md-3">

                            <label class="form-label">
                                Birth Date
                            </label>

                            <input
                                type="date"
                                name="birth_date"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['birth_date'] ?? '') ?>"
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Email
                            </label>

                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['email'] ?? '') ?>"
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Contact Number
                            </label>

                            <input
                                type="text"
                                name="contact_number"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['contact_number'] ?? '') ?>"
                            >

                        </div>

                        <div class="col-12">

                            <label class="form-label">
                                Address
                            </label>

                            <textarea
                                name="address"
                                class="form-control"
                                rows="3"
                            ><?= htmlspecialchars($employee['address'] ?? '') ?></textarea>

                        </div>

                    </div>

                </div>

            </div>

            <!-- EMPLOYMENT INFORMATION -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">

                    <h5 class="section-title mb-0">

                        <i class="bi bi-briefcase me-2"></i>
                        Employment Information

                    </h5>

                </div>

                <div class="card-body">

                    <div class="row g-3">

                        <div class="col-md-4">

                            <label class="form-label">
                                Department
                            </label>

                            <select
                                name="department_id"
                                class="form-select"
                            >

                                <option value="">
                                    Select Department
                                </option>

                                <?php foreach ($departments as $department): ?>

                                    <option
                                        value="<?= $department['department_id'] ?>"
                                        <?= ($employee['department_id'] ?? '') == $department['department_id'] ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($department['department_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Position <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="position"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['position'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Employment Type
                            </label>

                            <select
                                name="employment_type"
                                class="form-select"
                            >

                                <?php
                                $employmentTypes = [
                                    'Regular',
                                    'Probationary',
                                    'Contractual',
                                    'Part-Time',
                                    'Other'
                                ];
                                ?>

                                <?php foreach ($employmentTypes as $type): ?>

                                    <option
                                        value="<?= htmlspecialchars($type) ?>"
                                        <?= ($employee['employment_type'] ?? '') === $type ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($type) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Hire Date <span class="text-danger">*</span>
                            </label>

                            <input
                                type="date"
                                name="hire_date"
                                class="form-control"
                                value="<?= htmlspecialchars($employee['hire_date'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Salary Type <span class="text-danger">*</span>
                            </label>

                            <select
                                name="salary_type"
                                class="form-select"
                                required
                            >

                                <?php
                                $salaryTypes = [
                                    'Monthly',
                                    'Daily',
                                    'Hourly'
                                ];
                                ?>

                                <?php foreach ($salaryTypes as $type): ?>

                                    <option
                                        value="<?= htmlspecialchars($type) ?>"
                                        <?= ($employee['salary_type'] ?? '') === $type ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($type) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Basic Salary <span class="text-danger">*</span>
                            </label>

                            <div class="input-group">

                                <span class="input-group-text">
                                    ₱
                                </span>

                                <input
                                    type="number"
                                    name="basic_salary"
                                    class="form-control"
                                    step="0.01"
                                    min="0"
                                    value="<?= htmlspecialchars((string)$employee['basic_salary']) ?>"
                                    required
                                >

                            </div>

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Employment Status
                            </label>

                            <select
                                name="status"
                                class="form-select"
                            >

                                <?php
                                $employeeStatuses = [
                                    'Active',
                                    'Inactive',
                                    'Resigned',
                                    'Terminated'
                                ];
                                ?>

                                <?php foreach ($employeeStatuses as $status): ?>

                                    <option
                                        value="<?= htmlspecialchars($status) ?>"
                                        <?= ($employee['status'] ?? '') === $status ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($status) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>

                </div>

            </div>

            <!-- BUTTONS -->

            <div class="d-flex justify-content-end gap-2 mb-4">

                <a
                    href="employees.php"
                    class="btn btn-outline-secondary"
                >

                    Cancel

                </a>

                <button
                    type="submit"
                    class="btn btn-primary"
                >

                    <i class="bi bi-save me-1"></i>

                    <?= $isEdit ? 'Update Employee' : 'Save Employee' ?>

                </button>

            </div>

        </form>

    </div>

</div>

<?php include 'includes/footer.php'; ?>
