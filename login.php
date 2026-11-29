
<?php

session_start();

require_once 'includes/auth.php';

/* =====================================================
   ROLE-BASED REDIRECTION
===================================================== */

function redirectByRole($role)
{
    switch ($role) {

        case 'Administrator':
            header("Location: dashboard.php");
            exit;

        case 'Payroll Staff':
            header("Location: payroll_staff/dashboard.php");
            exit;

        case 'Management':
            header("Location: employee/dashboard.php");
            exit;

        default:
            header("Location: login.php");
            exit;
    }
}

/* =====================================================
   REDIRECT IF ALREADY LOGGED IN
===================================================== */

if (isset($_SESSION['user_id'])) {

    redirectByRole($_SESSION['role'] ?? '');

}

$error = "";

/* =====================================================
   LOGIN PROCESS
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /* =================================================
       CSRF VALIDATION
    ================================================== */

    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        )
    ) {

        $error = "Invalid request. Please refresh the page and try again.";

    } else {

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        /* =================================================
           INPUT VALIDATION
        ================================================== */

        if ($username === '' || $password === '') {

            $error = "Please enter your username and password.";

        } else {

            /* =================================================
               FETCH USER
            ================================================== */

            $stmt = $conn->prepare("
                SELECT
                    user_id,
                    employee_id,
                    full_name,
                    username,
                    password,
                    role,
                    account_status
                FROM users
                WHERE username = ?
                LIMIT 1
            ");

            if (!$stmt) {

                $error = "A system error occurred. Please try again.";

            } else {

                $stmt->bind_param("s", $username);
                $stmt->execute();

                $result = $stmt->get_result();

                /* =================================================
                   VERIFY USER
                ================================================== */

                if ($result->num_rows === 1) {

                    $user = $result->fetch_assoc();

                    if (
                        $user['account_status'] === 'Active' &&
                        password_verify(
                            $password,
                            $user['password']
                        )
                    ) {

                        /* =================================================
                           REGENERATE SESSION
                        ================================================== */

                        session_regenerate_id(true);

                        /* =================================================
                           SESSION DATA
                        ================================================== */

                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['employee_id'] = $user['employee_id'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['account_status'] = $user['account_status'];

                        $_SESSION['csrf_token'] = bin2hex(
                            random_bytes(32)
                        );

                        /* =================================================
                           UPDATE LAST LOGIN
                        ================================================== */

                        $updateLogin = $conn->prepare("
                            UPDATE users
                            SET last_login = NOW()
                            WHERE user_id = ?
                        ");

                        if ($updateLogin) {

                            $updateLogin->bind_param(
                                "i",
                                $user['user_id']
                            );

                            $updateLogin->execute();
                            $updateLogin->close();

                        }

                        /* =================================================
                           ACTIVITY LOG
                        ================================================== */

                        if (function_exists('logActivity')) {

                            logActivity(
                                $user['user_id'],
                                'Login',
                                'Authentication',
                                $user['user_id'],
                                'User logged into the system.'
                            );

                        }

                        $stmt->close();

                        /* =================================================
                           ROLE-BASED REDIRECTION
                        ================================================== */

                        redirectByRole($user['role']);

                    } else {

                        $error = "Invalid username or password.";

                    }

                } else {

                    $error = "Invalid username or password.";

                }

                $stmt->close();

            }

        }

    }

}

/* =====================================================
   CSRF TOKEN GENERATION
===================================================== */

if (!isset($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] = bin2hex(
        random_bytes(32)
    );

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | MPMPC Management System</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <link href="assets/css/style.css" rel="stylesheet">

</head>

<body class="login-page">

<div class="container">

    <div class="row justify-content-center align-items-center min-vh-100">

        <div class="col-md-6 col-lg-4">

            <div class="card shadow-sm border-0">

                <div class="card-body p-4 p-lg-5">

                    <div class="text-center mb-4">

                        <img
                            src="assets/images/mpmpc-logo.png"
                            alt="Mapag-Ampon Parish Multi-Purpose Cooperative"
                            class="login-logo"
                        >

                        <h4 class="login-title mt-3">
                            MPMPC Management System
                        </h4>

                        <p class="login-subtitle mb-0">
                            Mapag-Ampon Parish Multi-Purpose Cooperative
                        </p>

                    </div>

                    <?php if ($error !== ''): ?>

                        <div class="alert alert-danger small">

                            <i class="bi bi-exclamation-circle me-2"></i>

                            <?= htmlspecialchars(
                                $error,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>

                        </div>

                    <?php endif; ?>

                    <form method="POST" action="login.php">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars(
                                $_SESSION['csrf_token'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >

                        <div class="mb-3">

                            <label class="form-label">
                                Username
                            </label>

                            <div class="input-group">

                                <span class="input-group-text">
                                    <i class="bi bi-person"></i>
                                </span>

                                <input
                                    type="text"
                                    name="username"
                                    class="form-control"
                                    placeholder="Enter username"
                                    required
                                    autocomplete="username"
                                >

                            </div>

                        </div>

                        <div class="mb-4">

                            <label class="form-label">
                                Password
                            </label>

                            <div class="input-group">

                                <span class="input-group-text">
                                    <i class="bi bi-lock"></i>
                                </span>

                                <input
                                    type="password"
                                    name="password"
                                    class="form-control"
                                    placeholder="Enter password"
                                    required
                                    autocomplete="current-password"
                                >

                            </div>

                        </div>

                        <button
                            type="submit"
                            class="btn btn-primary w-100"
                        >

                            <i class="bi bi-box-arrow-in-right me-2"></i>

                            Sign In

                        </button>

                    </form>

                </div>

            </div>

            <div class="text-center mt-3 text-muted small">

                &copy; <?= date('Y') ?> MPMPC

            </div>

        </div>

    </div>

</div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>
