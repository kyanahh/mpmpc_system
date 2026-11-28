
<?php

session_start();

require_once '../config/database.php';

$error = "";
$success = "";

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Administrator'
");

$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$adminExists = (int)$row['total'] > 0;

$stmt->close();

if (!isset($_SESSION['setup_csrf'])) {
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$adminExists) {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['setup_csrf'], $_POST['csrf_token'])
    ) {

        $error = "Invalid request.";

    } else {

        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (
            $fullName === '' ||
            $username === '' ||
            $email === '' ||
            $password === '' ||
            $confirmPassword === ''
        ) {

            $error = "All fields are required.";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $error = "Please enter a valid email address.";

        } elseif ($password !== $confirmPassword) {

            $error = "Passwords do not match.";

        } elseif (strlen($password) < 8) {

            $error = "Password must be at least 8 characters.";

        } else {

            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $conn->prepare("
                INSERT INTO users (
                    full_name,
                    username,
                    email,
                    password,
                    role,
                    account_status
                )
                VALUES (?, ?, ?, ?, 'Administrator', 'Active')
            ");

            $stmt->bind_param(
                "ssss",
                $fullName,
                $username,
                $email,
                $passwordHash
            );

            if ($stmt->execute()) {

                $success = "Administrator account created successfully.";

                $adminExists = true;

            } else {

                if ($conn->errno === 1062) {
                    $error = "Username or email already exists.";
                } else {
                    $error = "Unable to create administrator account.";
                }

            }

            $stmt->close();

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Administrator Setup | MPMPC</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <link href="../assets/css/style.css" rel="stylesheet">

</head>

<body class="login-page">

<div class="container">

    <div class="row justify-content-center align-items-center min-vh-100">

        <div class="col-md-6 col-lg-5">

            <div class="card shadow-sm border-0">

                <div class="card-body p-4">

                    <div class="text-center mb-4">

                        <div class="login-logo mb-3">
                            <i class="bi bi-person-gear"></i>
                        </div>

                        <h4 class="fw-bold">
                            Administrator Setup
                        </h4>

                        <p class="text-muted small">
                            Create the initial system administrator
                        </p>

                    </div>

                    <?php if ($adminExists && $success === ''): ?>

                        <div class="alert alert-warning">

                            <i class="bi bi-shield-lock me-2"></i>

                            An Administrator account already exists.
                            Initial setup is disabled.

                        </div>

                        <a
                            href="../login.php"
                            class="btn btn-primary w-100"
                        >
                            Go to Login
                        </a>

                    <?php else: ?>

                        <?php if ($error !== ''): ?>

                            <div class="alert alert-danger">
                                <?= htmlspecialchars($error) ?>
                            </div>

                        <?php endif; ?>

                        <?php if ($success !== ''): ?>

                            <div class="alert alert-success">
                                <?= htmlspecialchars($success) ?>
                            </div>

                            <a
                                href="../login.php"
                                class="btn btn-primary w-100"
                            >
                                Go to Login
                            </a>

                        <?php else: ?>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION['setup_csrf']) ?>"
                                >

                                <div class="mb-3">

                                    <label class="form-label">
                                        Full Name
                                    </label>

                                    <input
                                        type="text"
                                        name="full_name"
                                        class="form-control"
                                        required
                                    >

                                </div>

                                <div class="mb-3">

                                    <label class="form-label">
                                        Username
                                    </label>

                                    <input
                                        type="text"
                                        name="username"
                                        class="form-control"
                                        required
                                    >

                                </div>

                                <div class="mb-3">

                                    <label class="form-label">
                                        Email
                                    </label>

                                    <input
                                        type="email"
                                        name="email"
                                        class="form-control"
                                        required
                                    >

                                </div>

                                <div class="mb-3">

                                    <label class="form-label">
                                        Password
                                    </label>

                                    <input
                                        type="password"
                                        name="password"
                                        class="form-control"
                                        minlength="8"
                                        required
                                    >

                                    <div class="form-text">
                                        Minimum of 8 characters.
                                    </div>

                                </div>

                                <div class="mb-4">

                                    <label class="form-label">
                                        Confirm Password
                                    </label>

                                    <input
                                        type="password"
                                        name="confirm_password"
                                        class="form-control"
                                        minlength="8"
                                        required
                                    >

                                </div>

                                <button
                                    type="submit"
                                    class="btn btn-primary w-100"
                                >
                                    <i class="bi bi-person-plus me-2"></i>
                                    Create Administrator
                                </button>

                            </form>

                        <?php endif; ?>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>

</div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>
</html>
