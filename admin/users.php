<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$currentPage = 'users';

requireLogin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// CSRF token
if (empty($_SESSION['user_management_csrf'])) {
    $_SESSION['user_management_csrf'] = bin2hex(random_bytes(32));
}

// Flash message
$userManagementMessage = $_SESSION['user_management_message'] ?? '';
$userManagementMessageType = $_SESSION['user_management_message_type'] ?? 'success';

unset(
    $_SESSION['user_management_message'],
    $_SESSION['user_management_message_type']
);

$pageTitle = 'User Management';
$basePath = '../';

// --------------------------------------------------
// HELPERS
// --------------------------------------------------
function umEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// --------------------------------------------------
// FILTERS
// --------------------------------------------------
$search = trim($_GET['search'] ?? '');
$roleFilter = trim($_GET['role'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

// --------------------------------------------------
// STATISTICS
// --------------------------------------------------
$totalUsers = 0;
$activeUsers = 0;
$inactiveUsers = 0;
$administratorUsers = 0;

$statsQuery = "
    SELECT
        COUNT(*) AS total_users,
        SUM(account_status = 'Active') AS active_users,
        SUM(account_status = 'Inactive') AS inactive_users,
        SUM(role = 'Administrator') AS administrators
    FROM users
";

$statsResult = $conn->query($statsQuery);

if ($statsResult && $statsResult->num_rows > 0) {
    $stats = $statsResult->fetch_assoc();

    $totalUsers = (int)$stats['total_users'];
    $activeUsers = (int)$stats['active_users'];
    $inactiveUsers = (int)$stats['inactive_users'];
    $administratorUsers = (int)$stats['administrators'];
}

// --------------------------------------------------
// USER LIST QUERY
// --------------------------------------------------
$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(
        u.full_name LIKE ?
        OR u.username LIKE ?
        OR u.email LIKE ?
        OR e.employee_code LIKE ?
    )";

    $searchTerm = '%' . $search . '%';

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= 'ssss';
}

if ($roleFilter !== '') {
    $where[] = "u.role = ?";
    $params[] = $roleFilter;
    $types .= 's';
}

if ($statusFilter !== '') {
    $where[] = "u.account_status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$whereSQL = '';

if (!empty($where)) {
    $whereSQL = 'WHERE ' . implode(' AND ', $where);
}

$sql = "
    SELECT
        u.user_id,
        u.employee_id,
        u.full_name,
        u.username,
        u.email,
        u.role,
        u.account_status,
        u.last_login,
        u.created_at,
        e.employee_code
    FROM users u
    LEFT JOIN employees e
        ON u.employee_id = e.employee_id
    $whereSQL
    ORDER BY u.created_at DESC
";

$stmt = $conn->prepare($sql);

if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $usersResult = $stmt->get_result();
} else {
    $usersResult = false;
}

// --------------------------------------------------
// PAGE INCLUDES
// --------------------------------------------------
include '../includes/header.php';


// --------------------------------------------------
// EMPLOYEE LIST FOR USER MODALS
// --------------------------------------------------
$employeeOptions = [];

$employeeQuery = $conn->query("
    SELECT
        employee_id,
        employee_code,
        first_name,
        middle_name,
        last_name,
        suffix
    FROM employees
    ORDER BY last_name ASC, first_name ASC
");

if ($employeeQuery) {
    while ($employeeRow = $employeeQuery->fetch_assoc()) {
        $employeeOptions[] = $employeeRow;
    }
}
?>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

        <?php if (!empty($userManagementMessage)): ?>

        <div class="alert alert-<?= umEscape($userManagementMessageType) === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show" role="alert">

            <i class="bi <?= $userManagementMessageType === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>

            <?= umEscape($userManagementMessage) ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

        <!-- HEADER -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">

        <div>
            <h2 class="fw-bold mb-1">User Management</h2>
            <p class="text-muted mb-0">
                Manage system accounts, user roles, and account status.
            </p>
        </div>

        <div>
            <button
                class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#addUserModal"
            >
                <i class="bi bi-person-plus me-1"></i>
                Add User
            </button>
        </div>

    </div>

    <!-- STATISTICS -->
    <div class="row g-3 mb-4">

        <!-- TOTAL USERS -->
        <div class="col-xl-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <p class="text-muted mb-1">Total Users</p>
                            <h3 class="fw-bold mb-0">
                                <?= $totalUsers ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-primary bg-opacity-10 p-3">
                            <i class="bi bi-people fs-3 text-primary"></i>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <!-- ACTIVE USERS -->
        <div class="col-xl-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <p class="text-muted mb-1">Active Users</p>
                            <h3 class="fw-bold mb-0">
                                <?= $activeUsers ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-success bg-opacity-10 p-3">
                            <i class="bi bi-person-check fs-3 text-success"></i>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <!-- INACTIVE USERS -->
        <div class="col-xl-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <p class="text-muted mb-1">Inactive Users</p>
                            <h3 class="fw-bold mb-0">
                                <?= $inactiveUsers ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-danger bg-opacity-10 p-3">
                            <i class="bi bi-person-x fs-3 text-danger"></i>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <!-- ADMINISTRATORS -->
        <div class="col-xl-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <p class="text-muted mb-1">Administrators</p>
                            <h3 class="fw-bold mb-0">
                                <?= $administratorUsers ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-warning bg-opacity-10 p-3">
                            <i class="bi bi-shield-lock fs-3 text-warning"></i>
                        </div>

                    </div>

                </div>
            </div>
        </div>

    </div>

    <!-- USER MANAGEMENT TABLE -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">

                <div>
                    <h5 class="fw-bold mb-0">System Users</h5>
                    <small class="text-muted">
                        List of registered system accounts
                    </small>
                </div>

            </div>

        </div>

        <div class="card-body">

            <!-- FILTERS -->
            <form method="GET" class="row g-3 mb-4">

                <div class="col-lg-5 col-md-6">

                    <label class="form-label">Search</label>

                    <div class="input-group">

                        <span class="input-group-text">
                            <i class="bi bi-search"></i>
                        </span>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Name, username, email, employee code..."
                            value="<?= umEscape($search) ?>"
                        >

                    </div>

                </div>

                <div class="col-lg-3 col-md-6">

                    <label class="form-label">Role</label>

                    <select name="role" class="form-select">

                        <option value="">All Roles</option>

                        <option value="Administrator"
                            <?= $roleFilter === 'Administrator' ? 'selected' : '' ?>>
                            Administrator
                        </option>

                        <option value="Payroll Staff"
                            <?= $roleFilter === 'Payroll Staff' ? 'selected' : '' ?>>
                            Payroll Staff
                        </option>

                        <option value="Management"
                            <?= $roleFilter === 'Management' ? 'selected' : '' ?>>
                            Management
                        </option>

                    </select>

                </div>

                <div class="col-lg-2 col-md-6">

                    <label class="form-label">Account Status</label>

                    <select name="status" class="form-select">

                        <option value="">All Status</option>

                        <option value="Active"
                            <?= $statusFilter === 'Active' ? 'selected' : '' ?>>
                            Active
                        </option>

                        <option value="Inactive"
                            <?= $statusFilter === 'Inactive' ? 'selected' : '' ?>>
                            Inactive
                        </option>

                    </select>

                </div>

                <div class="col-lg-2 col-md-6 d-flex align-items-end gap-2">

                    <button type="submit" class="btn btn-primary flex-fill">
                        <i class="bi bi-funnel me-1"></i>
                        Filter
                    </button>

                    <a href="users.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>

                </div>

            </form>

            <!-- TABLE -->
            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">

                        <tr>
                            <th>#</th>
                            <th>User</th>
                            <th>Employee ID</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($usersResult && $usersResult->num_rows > 0): ?>

                            <?php $counter = 1; ?>

                            <?php while ($user = $usersResult->fetch_assoc()): ?>

                                <tr>

                                    <td><?= $counter++ ?></td>

                                    <td>
                                        <div class="fw-semibold">
                                            <?= umEscape($user['full_name']) ?>
                                        </div>

                                        <?php if (!empty($user['employee_code'])): ?>
                                            <small class="text-muted">
                                                <?= umEscape($user['employee_code']) ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= !empty($user['employee_code'])
                                            ? umEscape($user['employee_code'])
                                            : '<span class="text-muted">Not linked</span>' ?>
                                    </td>

                                    <td>
                                        <?= umEscape($user['username']) ?>
                                    </td>

                                    <td>
                                        <?= umEscape($user['email']) ?>
                                    </td>

                                    <td>

                                        <?php
                                        $roleClass = 'bg-secondary';

                                        if ($user['role'] === 'Administrator') {
                                            $roleClass = 'bg-primary';
                                        } elseif ($user['role'] === 'Payroll Staff') {
                                            $roleClass = 'bg-info text-dark';
                                        } elseif ($user['role'] === 'Management') {
                                            $roleClass = 'bg-warning text-dark';
                                        }
                                        ?>

                                        <span class="badge <?= $roleClass ?>">
                                            <?= umEscape($user['role']) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <?php if ($user['account_status'] === 'Active'): ?>

                                            <span class="badge bg-success">
                                                Active
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-danger">
                                                Inactive
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?php if (!empty($user['last_login'])): ?>

                                            <?= date(
                                                'M d, Y h:i A',
                                                strtotime($user['last_login'])
                                            ) ?>

                                        <?php else: ?>

                                            <span class="text-muted">
                                                Never
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?= !empty($user['created_at'])
                                            ? date('M d, Y', strtotime($user['created_at']))
                                            : '—' ?>

                                    </td>

                                    <td>

                                        <div class="d-flex gap-1">

                                            <!-- EDIT USER -->
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary edit-user-btn"
                                                title="Edit User"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editUserModal"

                                                data-user-id="<?= (int)$user['user_id'] ?>"
                                                data-full-name="<?= umEscape($user['full_name']) ?>"
                                                data-employee-id="<?= (int)($user['employee_id'] ?? 0) ?>"
                                                data-username="<?= umEscape($user['username']) ?>"
                                                data-email="<?= umEscape($user['email']) ?>"
                                                data-role="<?= umEscape($user['role']) ?>"
                                                data-status="<?= umEscape($user['account_status']) ?>"
                                            >
                                                <i class="bi bi-pencil"></i>
                                            </button>

                                            <!-- ACTIVATE / DEACTIVATE -->
                                            <button
                                                type="button"
                                                class="btn btn-sm <?= $user['account_status'] === 'Active' ? 'btn-outline-danger' : 'btn-outline-success' ?> toggle-user-btn"

                                                title="<?= $user['account_status'] === 'Active' ? 'Deactivate User' : 'Activate User' ?>"

                                                data-user-id="<?= (int)$user['user_id'] ?>"
                                                data-user-name="<?= umEscape($user['full_name']) ?>"
                                                data-current-status="<?= umEscape($user['account_status']) ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#toggleUserModal"
                                            >

                                                <i class="bi <?= $user['account_status'] === 'Active' ? 'bi-person-x' : 'bi-person-check' ?>"></i>

                                            </button>

                                            <button
                                                type="button"
                                                class="btn btn-sm btn-warning reset-password-btn"
                                                data-user-id="<?= (int)$user['user_id'] ?>"
                                                data-user-name="<?= htmlspecialchars($user['full_name']) ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#resetPasswordModal"
                                                title="Reset Password"
                                            >
                                                <i class="bi bi-key"></i>
                                            </button>

                                        </div>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="10" class="text-center py-5">

                                    <i class="bi bi-person-x fs-1 text-muted"></i>

                                    <h6 class="mt-3 mb-1">
                                        No users found
                                    </h6>

                                    <p class="text-muted mb-0">
                                        Try changing your search or filter criteria.
                                    </p>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <div class="card-footer bg-white text-muted small">

            <i class="bi bi-info-circle me-1"></i>
            User account management is restricted to authorized administrators.

        </div>

    </div>

</div>

</div>

<!-- ADD USER MODAL -->
<div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content border-0 shadow">

            <form action="users_add.php" method="POST">

                <div class="modal-header">

                    <div>
                        <h5 class="modal-title fw-bold" id="addUserModalLabel">
                            <i class="bi bi-person-plus me-2"></i>
                            Add System User
                        </h5>

                        <small class="text-muted">
                            Create a new MPMPC system account.
                        </small>
                    </div>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close"
                    ></button>

                </div>

                <div class="modal-body">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= umEscape($_SESSION['user_management_csrf']) ?>"
                    >

                    <div class="row g-3">

                        <!-- FULL NAME -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Full Name <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="full_name"
                                class="form-control"
                                required
                                maxlength="150"
                                placeholder="Enter full name"
                            >

                        </div>

                        <!-- EMPLOYEE -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Link Employee
                            </label>

                            <select name="employee_id" class="form-select">

                                <option value="">
                                    -- No Employee Link --
                                </option>

                                <?php foreach ($employeeOptions as $emp): ?>

                                    <?php
                                    $employeeFullName = trim(
                                        $emp['first_name'] . ' ' .
                                        ($emp['middle_name'] ? $emp['middle_name'] . ' ' : '') .
                                        $emp['last_name'] . ' ' .
                                        ($emp['suffix'] ? $emp['suffix'] : '')
                                    );
                                    ?>

                                    <option value="<?= (int)$emp['employee_id'] ?>">
                                        <?= umEscape($emp['employee_code'] . ' - ' . $employeeFullName) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <small class="text-muted">
                                Optional. An employee can only be linked to one account.
                            </small>

                        </div>

                        <!-- USERNAME -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Username <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="username"
                                class="form-control"
                                required
                                minlength="3"
                                maxlength="50"
                                placeholder="Enter username"
                            >

                        </div>

                        <!-- EMAIL -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Email <span class="text-danger">*</span>
                            </label>

                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                required
                                maxlength="150"
                                placeholder="Enter email address"
                            >

                        </div>

                        <!-- PASSWORD -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Password <span class="text-danger">*</span>
                            </label>

                            <input
                                type="password"
                                name="password"
                                class="form-control"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Minimum 8 characters"
                            >

                        </div>

                        <!-- CONFIRM PASSWORD -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Confirm Password <span class="text-danger">*</span>
                            </label>

                            <input
                                type="password"
                                name="confirm_password"
                                class="form-control"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Re-enter password"
                            >

                        </div>

                        <!-- ROLE -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                User Role <span class="text-danger">*</span>
                            </label>

                            <select name="role" class="form-select" required>

                                <option value="">-- Select Role --</option>

                                <option value="Administrator">
                                    Administrator
                                </option>

                                <option value="Payroll Staff">
                                    Payroll Staff
                                </option>

                                <option value="Management">
                                    Management
                                </option>

                            </select>

                        </div>

                        <!-- STATUS -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Account Status
                            </label>

                            <select name="account_status" class="form-select">

                                <option value="Active" selected>
                                    Active
                                </option>

                                <option value="Inactive">
                                    Inactive
                                </option>

                            </select>

                        </div>

                    </div>

                    <div class="alert alert-light border mt-4 mb-0">

                        <i class="bi bi-shield-lock text-primary me-2"></i>

                        <small>
                            Passwords will be securely hashed before being stored.
                            User accounts will be created using the selected role.
                        </small>

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        data-bs-dismiss="modal"
                    >
                        Cancel
                    </button>

                    <button type="submit" class="btn btn-primary">

                        <i class="bi bi-person-check me-1"></i>
                        Create User

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- EDIT USER MODAL -->
<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content border-0 shadow">

            <form action="users_edit.php" method="POST">

                <div class="modal-header">

                    <div>
                        <h5 class="modal-title fw-bold" id="editUserModalLabel">
                            <i class="bi bi-pencil-square me-2"></i>
                            Edit System User
                        </h5>

                        <small class="text-muted">
                            Update user information and account settings.
                        </small>
                    </div>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close"
                    ></button>

                </div>

                <div class="modal-body">

                    <input type="hidden" name="csrf_token"
                        value="<?= umEscape($_SESSION['user_management_csrf']) ?>">

                    <input type="hidden" name="user_id" id="edit_user_id">

                    <div class="row g-3">

                        <!-- FULL NAME -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Full Name <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="full_name"
                                id="edit_full_name"
                                class="form-control"
                                required
                                maxlength="150"
                            >

                        </div>

                        <!-- EMPLOYEE -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Link Employee
                            </label>

                            <select
                                name="employee_id"
                                id="edit_employee_id"
                                class="form-select"
                            >

                                <option value="">
                                    -- No Employee Link --
                                </option>

                                <?php foreach ($employeeOptions as $emp): ?>

                                    <?php
                                    $employeeFullName = trim(
                                        $emp['first_name'] . ' ' .
                                        ($emp['middle_name'] ? $emp['middle_name'] . ' ' : '') .
                                        $emp['last_name'] . ' ' .
                                        ($emp['suffix'] ? $emp['suffix'] : '')
                                    );
                                    ?>

                                    <option value="<?= (int)$emp['employee_id'] ?>">
                                        <?= umEscape($emp['employee_code'] . ' - ' . $employeeFullName) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <!-- USERNAME -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Username <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="username"
                                id="edit_username"
                                class="form-control"
                                required
                                minlength="3"
                                maxlength="50"
                            >

                        </div>

                        <!-- EMAIL -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Email <span class="text-danger">*</span>
                            </label>

                            <input
                                type="email"
                                name="email"
                                id="edit_email"
                                class="form-control"
                                required
                                maxlength="150"
                            >

                        </div>

                        <!-- PASSWORD -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                New Password
                            </label>

                            <input
                                type="password"
                                name="password"
                                id="edit_password"
                                class="form-control"
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Leave blank to keep current password"
                            >

                        </div>

                        <!-- CONFIRM PASSWORD -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Confirm New Password
                            </label>

                            <input
                                type="password"
                                name="confirm_password"
                                id="edit_confirm_password"
                                class="form-control"
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Confirm new password"
                            >

                        </div>

                        <!-- ROLE -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                User Role <span class="text-danger">*</span>
                            </label>

                            <select
                                name="role"
                                id="edit_role"
                                class="form-select"
                                required
                            >

                                <option value="Administrator">
                                    Administrator
                                </option>

                                <option value="Payroll Staff">
                                    Payroll Staff
                                </option>

                                <option value="Management">
                                    Management
                                </option>

                            </select>

                        </div>

                        <!-- STATUS -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Account Status <span class="text-danger">*</span>
                            </label>

                            <select
                                name="account_status"
                                id="edit_account_status"
                                class="form-select"
                                required
                            >

                                <option value="Active">
                                    Active
                                </option>

                                <option value="Inactive">
                                    Inactive
                                </option>

                            </select>

                        </div>

                    </div>

                    <div class="alert alert-light border mt-4 mb-0">

                        <i class="bi bi-info-circle text-primary me-2"></i>

                        <small>
                            Leave both password fields blank to retain the current password.
                            Updating this account will not automatically log the user out.
                        </small>

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        data-bs-dismiss="modal"
                    >
                        Cancel
                    </button>

                    <button type="submit" class="btn btn-primary">

                        <i class="bi bi-save me-1"></i>
                        Save Changes

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- ACTIVATE / DEACTIVATE USER MODAL -->
<div class="modal fade" id="toggleUserModal" tabindex="-1" aria-labelledby="toggleUserModalLabel" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content border-0 shadow">

            <form action="users_toggle.php" method="POST">

                <div class="modal-header">

                    <h5 class="modal-title fw-bold" id="toggleUserModalLabel">
                        Manage User Status
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close"
                    ></button>

                </div>

                <div class="modal-body">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= umEscape($_SESSION['user_management_csrf']) ?>"
                    >

                    <input
                        type="hidden"
                        name="user_id"
                        id="toggle_user_id"
                    >

                    <input
                        type="hidden"
                        name="new_status"
                        id="toggle_new_status"
                    >

                    <div class="text-center py-3">

                        <div id="toggleUserIcon" class="mb-3">
                            <i class="bi bi-person-gear fs-1"></i>
                        </div>

                        <h5 id="toggleUserTitle" class="fw-bold"></h5>

                        <p id="toggleUserMessage" class="text-muted mb-0"></p>

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        data-bs-dismiss="modal"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        id="toggleUserSubmit"
                        class="btn"
                    >
                        Confirm
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form action="users_reset_password.php" method="POST">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-key me-2"></i>Reset User Password
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Close">
                    </button>
                </div>

                <div class="modal-body">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= umEscape($_SESSION['user_management_csrf'] ?? '') ?>">

                    <input type="hidden"
                           name="user_id"
                           id="reset_password_user_id">

                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        You are resetting the password for:
                        <strong id="reset_password_user_name"></strong>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label">
                            New Password
                        </label>

                        <input type="password"
                               class="form-control"
                               id="new_password"
                               name="new_password"
                               minlength="8"
                               required
                               autocomplete="new-password">

                        <small class="text-muted">
                            Minimum of 8 characters.
                        </small>
                    </div>

                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">
                            Confirm New Password
                        </label>

                        <input type="password"
                               class="form-control"
                               id="confirm_password"
                               name="confirm_password"
                               minlength="8"
                               required
                               autocomplete="new-password">
                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Cancel
                    </button>

                    <button type="submit"
                            class="btn btn-warning">
                        <i class="bi bi-key me-1"></i>
                        Reset Password
                    </button>

                </div>

            </form>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const toggleUserModal = document.getElementById('toggleUserModal');

    if (!toggleUserModal) return;

    toggleUserModal.addEventListener('show.bs.modal', function (event) {

        const button = event.relatedTarget;

        if (!button) return;

        const userId = button.getAttribute('data-user-id');
        const userName = button.getAttribute('data-user-name');
        const currentStatus = button.getAttribute('data-current-status');

        const newStatus = currentStatus === 'Active'
            ? 'Inactive'
            : 'Active';

        document.getElementById('toggle_user_id').value = userId;
        document.getElementById('toggle_new_status').value = newStatus;

        const title = document.getElementById('toggleUserTitle');
        const message = document.getElementById('toggleUserMessage');
        const icon = document.getElementById('toggleUserIcon');
        const submitButton = document.getElementById('toggleUserSubmit');

        if (newStatus === 'Inactive') {

            title.textContent = 'Deactivate Account?';

            message.textContent =
                'Are you sure you want to deactivate ' +
                userName +
                '? This account will be marked as inactive.';

            icon.innerHTML =
                '<i class="bi bi-person-x fs-1 text-danger"></i>';

            submitButton.textContent = 'Deactivate Account';
            submitButton.className = 'btn btn-danger';

        } else {

            title.textContent = 'Activate Account?';

            message.textContent =
                'Are you sure you want to activate ' +
                userName +
                '? This account will be marked as active.';

            icon.innerHTML =
                '<i class="bi bi-person-check fs-1 text-success"></i>';

            submitButton.textContent = 'Activate Account';
            submitButton.className = 'btn btn-success';

        }

    });

});

document.querySelectorAll('.reset-password-btn').forEach(button => {
    button.addEventListener('click', function () {

        document.getElementById('reset_password_user_id').value =
            this.dataset.userId;

        document.getElementById('reset_password_user_name').textContent =
            this.dataset.userName;

        document.getElementById('new_password').value = '';
        document.getElementById('confirm_password').value = '';

    });
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const editUserModal = document.getElementById('editUserModal');

    if (!editUserModal) return;

    editUserModal.addEventListener('show.bs.modal', function (event) {

        const button = event.relatedTarget;

        if (!button) return;

        document.getElementById('edit_user_id').value =
            button.getAttribute('data-user-id');

        document.getElementById('edit_full_name').value =
            button.getAttribute('data-full-name');

        document.getElementById('edit_employee_id').value =
            button.getAttribute('data-employee-id') || '';

        document.getElementById('edit_username').value =
            button.getAttribute('data-username');

        document.getElementById('edit_email').value =
            button.getAttribute('data-email');

        document.getElementById('edit_role').value =
            button.getAttribute('data-role');

        document.getElementById('edit_account_status').value =
            button.getAttribute('data-status');

        // Clear password fields every time modal opens
        document.getElementById('edit_password').value = '';
        document.getElementById('edit_confirm_password').value = '';

    });

});
</script>

<?php
if (isset($stmt) && $stmt) {
    $stmt->close();
}

include __DIR__ . '/../includes/footer.php';
?>