
<?php

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function redirect($url) {
    header("Location: " . $url);
    exit;
}

function log_action(
    $conn,
    $user_id,
    $action,
    $module,
    $record_id = null,
    $description = null
) {

    $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;

    $stmt = $conn->prepare("
        INSERT INTO audit_logs
        (
            user_id,
            action,
            module,
            record_id,
            description,
            ip_address
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "ississ",
        $user_id,
        $action,
        $module,
        $record_id,
        $description,
        $ip_address
    );

    $stmt->execute();

    $stmt->close();
}

function format_date($date) {

    if (!$date) {
        return "N/A";
    }

    return date("M d, Y", strtotime($date));
}

function format_datetime($date) {

    if (!$date) {
        return "N/A";
    }

    return date("M d, Y h:i A", strtotime($date));
}

function format_currency($amount) {

    return "₱" . number_format(
        (float)$amount,
        2
    );
}

?>
