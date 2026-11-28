
<?php
require_once 'includes/auth.php';

requireLogin();

$pageTitle = 'Employee Management';
$currentPage = 'employees';
$basePath = '';

/* =========================================
   SEARCH AND FILTER
========================================= */

$search = trim($_GET['search'] ?? '');
$departmentFilter = $_GET['department'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

/* =========================================
   DEPARTMENT LIST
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

/* =========================================
   BUILD FILTER CONDITIONS
========================================= */

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(
        e.employee_code LIKE ?
        OR e.first_name LIKE ?
        OR e.last_name LIKE ?
        OR e.middle_name LIKE ?
    )";

    $searchTerm = "%{$search}%";

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= 'ssss';
}

if ($departmentFilter !== '') {
    $where[] = "e.department_id = ?";

    $params[] = (int)$departmentFilter;
    $types .= 'i';
}

if ($statusFilter !== '') {
    $where[] = "e.status = ?";

    $params[] = $statusFilter;
    $types .= 's';
}

$whereSQL = '';

if (!empty($where)) {
    $whereSQL = 'WHERE ' . implode(' AND ', $where);
}

/* =========================================
   COUNT EMPLOYEES
========================================= */

$countSQL = "
    SELECT COUNT(*) AS total
    FROM employees e
    $whereSQL
";

$countStmt = $conn->prepare($countSQL);

if (!empty($params)) {
    $countStmt->bind_param($types, ...$params);
}

$countStmt->execute();

$totalEmployees = $countStmt->get_result()->fetch_assoc()['total'];

$countStmt->close();

$totalPages = max(1, (int)ceil($totalEmployees / $limit));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

/* =========================================
   FETCH EMPLOYEES
========================================= */

$sql = "
    SELECT
        e.*,
        d.department_name
    FROM employees e
    LEFT JOIN departments d
        ON e.department_id = d.department_id
    $whereSQL
    ORDER BY e.employee_id DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);

$finalParams = $params;
$finalTypes = $types . 'ii';

$finalParams[] = $limit;
$finalParams[] = $offset;

$stmt->bind_param($finalTypes, ...$finalParams);

$stmt->execute();

$result = $stmt->get_result();

/* =========================================
   PAGE LAYOUT
========================================= */

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<div class="main-content">

    <?php include 'includes/navbar.php'; ?>

    <div class="content-area">

        <!-- PAGE HEADER -->

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">

            <div>
                <h3 class="page-title mb-1">
                    Employee Management
                </h3>

                <p class="text-muted mb-0">
                    Manage employee information and records.
                </p>
            </div>

            <a href="employee_form.php"
               class="btn btn-primary">

                <i class="bi bi-person-plus me-1"></i>
                Add Employee

            </a>

        </div>

        <!-- EMPLOYEE COUNT -->

        <div class="row g-3 mb-4">

            <div class="col-md-4">

                <div class="stat-card">

                    <h6>Total Employees</h6>

                    <h3>
                        <?= number_format((int)$totalEmployees) ?>
                    </h3>

                </div>

            </div>

        </div>

        <!-- SEARCH AND FILTER -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <form method="GET">

                    <div class="row g-3">

                        <div class="col-md-5">

                            <label class="form-label">
                                Search Employee
                            </label>

                            <input
                                type="text"
                                name="search"
                                class="form-control"
                                placeholder="Employee code or name"
                                value="<?= htmlspecialchars($search) ?>"
                            >

                        </div>

                        <div class="col-md-3">

                            <label class="form-label">
                                Department
                            </label>

                            <select
                                name="department"
                                class="form-select"
                            >

                                <option value="">
                                    All Departments
                                </option>

                                <?php foreach ($departments as $department): ?>

                                    <option
                                        value="<?= $department['department_id'] ?>"
                                        <?= $departmentFilter == $department['department_id'] ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($department['department_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-2">

                            <label class="form-label">
                                Status
                            </label>

                            <select
                                name="status"
                                class="form-select"
                            >

                                <option value="">
                                    All Status
                                </option>

                                <?php
                                $statuses = [
                                    'Active',
                                    'Inactive',
                                    'Resigned',
                                    'Terminated'
                                ];
                                ?>

                                <?php foreach ($statuses as $status): ?>

                                    <option
                                        value="<?= htmlspecialchars($status) ?>"
                                        <?= $statusFilter === $status ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($status) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-2 d-flex align-items-end">

                            <div class="d-flex gap-2 w-100">

                                <button
                                    type="submit"
                                    class="btn btn-primary w-100"
                                >

                                    <i class="bi bi-search"></i>
                                    Search

                                </button>

                                <a
                                    href="employees.php"
                                    class="btn btn-outline-secondary"
                                    title="Reset filters"
                                >

                                    <i class="bi bi-arrow-counterclockwise"></i>

                                </a>

                            </div>

                        </div>

                    </div>

                </form>

            </div>

        </div>

        <!-- EMPLOYEE TABLE -->

        <div class="card border-0 shadow-sm">

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead>

                            <tr>

                                <th>Employee Code</th>
                                <th>Employee Name</th>
                                <th>Department</th>
                                <th>Position</th>
                                <th>Employment Type</th>
                                <th>Status</th>
                                <th class="text-center">Actions</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if ($result->num_rows > 0): ?>

                                <?php while ($employee = $result->fetch_assoc()): ?>

                                    <?php

                                    $fullName = trim(
                                        $employee['first_name'] . ' ' .
                                        ($employee['middle_name'] ?? '') . ' ' .
                                        $employee['last_name'] . ' ' .
                                        ($employee['suffix'] ?? '')
                                    );

                                    $statusClass = match ($employee['status']) {
                                        'Active' => 'success',
                                        'Inactive' => 'secondary',
                                        'Resigned' => 'warning',
                                        'Terminated' => 'danger',
                                        default => 'secondary'
                                    };

                                    ?>

                                    <tr>

                                        <td>

                                            <span class="fw-semibold">
                                                <?= htmlspecialchars($employee['employee_code']) ?>
                                            </span>

                                        </td>

                                        <td>

                                            <?= htmlspecialchars($fullName) ?>

                                        </td>

                                        <td>

                                            <?= htmlspecialchars($employee['department_name'] ?? 'Unassigned') ?>

                                        </td>

                                        <td>

                                            <?= htmlspecialchars($employee['position'] ?? '-') ?>

                                        </td>

                                        <td>

                                            <?= htmlspecialchars($employee['employment_type']) ?>

                                        </td>

                                        <td>

                                            <span class="badge text-bg-<?= $statusClass ?>">

                                                <?= htmlspecialchars($employee['status']) ?>

                                            </span>

                                        </td>

                                        <td class="text-center">

                                            <div class="btn-group">

                                                <a
                                                    href="employee_view.php?id=<?= $employee['employee_id'] ?>"
                                                    class="btn btn-sm btn-outline-primary"
                                                    title="View"
                                                >

                                                    <i class="bi bi-eye"></i>

                                                </a>

                                                <a
                                                    href="employee_form.php?id=<?= $employee['employee_id'] ?>"
                                                    class="btn btn-sm btn-outline-secondary"
                                                    title="Edit"
                                                >

                                                    <i class="bi bi-pencil"></i>

                                                </a>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="7" class="text-center py-5">

                                        <i class="bi bi-people fs-1 text-muted"></i>

                                        <p class="mt-2 mb-0">
                                            No employee records found.
                                        </p>

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PAGINATION -->

                <?php if ($totalPages > 1): ?>

                    <nav aria-label="Employee pagination">

                        <ul class="pagination justify-content-end mb-0">

                            <?php

                            $queryParams = $_GET;
                            $queryParams['page'] = max(1, $page - 1);

                            ?>

                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="?<?= http_build_query($queryParams) ?>"
                                >

                                    Previous

                                </a>

                            </li>

                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                                <?php

                                $queryParams = $_GET;
                                $queryParams['page'] = $i;

                                ?>

                                <li class="page-item <?= $i == $page ? 'active' : '' ?>">

                                    <a
                                        class="page-link"
                                        href="?<?= http_build_query($queryParams) ?>"
                                    >

                                        <?= $i ?>

                                    </a>

                                </li>

                            <?php endfor; ?>

                            <?php

                            $queryParams = $_GET;
                            $queryParams['page'] = min($totalPages, $page + 1);

                            ?>

                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="?<?= http_build_query($queryParams) ?>"
                                >

                                    Next

                                </a>

                            </li>

                        </ul>

                    </nav>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>

<?php
$stmt->close();

include 'includes/footer.php';
?>
