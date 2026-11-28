
<?php
require_once 'includes/auth.php';

requireLogin();

$pageTitle = 'Employee Profile';
$currentPage = 'employees';
$basePath = '';

$employeeId = (int)($_GET['id'] ?? 0);

if ($employeeId <= 0) {
    header('Location: employees.php');
    exit;
}

/* =========================================
   FETCH EMPLOYEE
========================================= */

$stmt = $conn->prepare("
    SELECT
        e.*,
        d.department_name
    FROM employees e
    LEFT JOIN departments d
        ON e.department_id = d.department_id
    WHERE e.employee_id = ?
");

$stmt->bind_param('i', $employeeId);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    exit('Employee not found.');
}

$employee = $result->fetch_assoc();
$stmt->close();

/* =========================================
   FULL NAME
========================================= */

$fullName = trim(
    $employee['first_name'] . ' ' .
    ($employee['middle_name'] ?? '') . ' ' .
    $employee['last_name'] . ' ' .
    ($employee['suffix'] ?? '')
);

/* =========================================
   LAYOUT
========================================= */

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<div class="main-content">

    <?php include 'includes/navbar.php'; ?>

    <div class="content-area">

        <!-- BACK BUTTON -->

        <div class="mb-4">

            <a
                href="employees.php"
                class="text-decoration-none text-secondary"
            >

                <i class="bi bi-arrow-left"></i>
                Back to Employees

            </a>

        </div>

        <!-- SUCCESS MESSAGE -->

        <?php if (isset($_GET['saved'])): ?>

            <div class="alert alert-success alert-dismissible fade show">

                <i class="bi bi-check-circle me-2"></i>

                Employee record saved successfully.

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                ></button>

            </div>

        <?php endif; ?>

        <!-- PROFILE HEADER -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">

                    <div class="d-flex align-items-center gap-3">

                        <div
                            class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center"
                            style="width:75px;height:75px;"
                        >

                            <i class="bi bi-person-fill fs-1"></i>

                        </div>

                        <div>

                            <h3 class="page-title mb-1">

                                <?= htmlspecialchars($fullName) ?>

                            </h3>

                            <p class="text-muted mb-1">

                                <?= htmlspecialchars($employee['position'] ?? '-') ?>

                            </p>

                            <span class="badge text-bg-<?php

                                echo match ($employee['status']) {
                                    'Active' => 'success',
                                    'Inactive' => 'secondary',
                                    'Resigned' => 'warning',
                                    'Terminated' => 'danger',
                                    default => 'secondary'
                                };

                            ?>">

                                <?= htmlspecialchars($employee['status']) ?>

                            </span>

                        </div>

                    </div>

                    <div>

                        <a
                            href="employee_form.php?id=<?= $employeeId ?>"
                            class="btn btn-primary"
                        >

                            <i class="bi bi-pencil me-1"></i>
                            Edit Profile

                        </a>

                    </div>

                </div>

            </div>

        </div>

        <!-- PERSONAL INFORMATION -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <h5 class="section-title mb-0">

                    <i class="bi bi-person me-2"></i>
                    Personal Information

                </h5>

            </div>

            <div class="card-body">

                <div class="row g-4">

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Employee Code
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['employee_code']) ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            First Name
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['first_name']) ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Middle Name
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['middle_name'] ?? '-') ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Last Name
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['last_name']) ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Suffix
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['suffix'] ?? '-') ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Gender
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['gender'] ?? '-') ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Birth Date
                        </label>

                        <div class="fw-semibold">

                            <?= !empty($employee['birth_date'])
                                ? date('F d, Y', strtotime($employee['birth_date']))
                                : '-' ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Email
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['email'] ?? '-') ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Contact Number
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['contact_number'] ?? '-') ?>

                        </div>

                    </div>

                    <div class="col-12">

                        <label class="text-muted small">
                            Address
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['address'] ?? '-') ?>

                        </div>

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

                <div class="row g-4">

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Department
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['department_name'] ?? 'Unassigned') ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Position
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['position'] ?? '-') ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Employment Type
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['employment_type']) ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Hire Date
                        </label>

                        <div class="fw-semibold">

                            <?= date('F d, Y', strtotime($employee['hire_date'])) ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Salary Type
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['salary_type']) ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Basic Salary
                        </label>

                        <div class="fw-semibold text-primary">

                            ₱<?= number_format((float)$employee['basic_salary'], 2) ?>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <label class="text-muted small">
                            Employment Status
                        </label>

                        <div class="fw-semibold">

                            <?= htmlspecialchars($employee['status']) ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<?php include 'includes/footer.php'; ?>
