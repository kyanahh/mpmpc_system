
<?php

require_once 'includes/auth.php';

if (isset($_SESSION['user_id'])) {

    logActivity(
        $_SESSION['user_id'],
        'Logout',
        'Authentication',
        $_SESSION['user_id'],
        'User logged out of the system.'
    );
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

header("Location: login.php");
exit;

?>
