<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole(['Administrator', 'Payroll Staff']);

date_default_timezone_set('Asia/Manila');

/* =========================================================
   VALIDATE REQUEST METHOD
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../attendance_predictions.php');
    exit;
}

/* =========================================================
   VALIDATE CSRF
========================================================= */

if (
    empty($_POST['csrf_token']) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    $_SESSION['prediction_error'] = 'Invalid security token.';
    header('Location: ../attendance_predictions.php');
    exit;
}

/* =========================================================
   VALIDATE DATE
========================================================= */

$predictionDate = $_POST['prediction_date'] ?? '';

$dateObject = DateTime::createFromFormat('Y-m-d', $predictionDate);

if (
    !$dateObject ||
    $dateObject->format('Y-m-d') !== $predictionDate
) {
    $_SESSION['prediction_error'] = 'Invalid prediction date.';
    header('Location: ../attendance_predictions.php');
    exit;
}

/* =========================================================
   PHP CLI PATH
========================================================= */

$phpExecutable = 'C:\\xampp\\php\\php.exe';

$scriptPath = realpath(
    __DIR__ . '/live_attendance_prediction.php'
);

if (
    !file_exists($phpExecutable) ||
    !$scriptPath ||
    !file_exists($scriptPath)
) {
    $_SESSION['prediction_error'] =
        'PHP executable or prediction script was not found.';
    header(
        'Location: ../attendance_predictions.php?date=' .
        urlencode($predictionDate)
    );
    exit;
}

/* =========================================================
   EXECUTE PREDICTION SCRIPT
========================================================= */

$command = escapeshellarg($phpExecutable) .
    ' ' .
    escapeshellarg($scriptPath) .
    ' ' .
    escapeshellarg($predictionDate);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w']
];

$process = proc_open(
    $command,
    $descriptors,
    $pipes,
    __DIR__
);

if (!is_resource($process)) {

    $_SESSION['prediction_error'] =
        'Unable to start the prediction process.';

    header(
        'Location: ../attendance_predictions.php?date=' .
        urlencode($predictionDate)
    );

    exit;
}

/* =========================================================
   READ OUTPUT
========================================================= */

fclose($pipes[0]);

$output = stream_get_contents($pipes[1]);
$errorOutput = stream_get_contents($pipes[2]);

fclose($pipes[1]);
fclose($pipes[2]);

$exitCode = proc_close($process);

/* =========================================================
   PROCESS RESULT
========================================================= */

if ($exitCode !== 0) {

    $_SESSION['prediction_error'] =
        'Prediction generation failed. ' .
        trim($errorOutput ?: $output);

} else {

    $jsonResult = json_decode($output, true);

    if (
        !is_array($jsonResult) ||
        empty($jsonResult['success'])
    ) {

        $_SESSION['prediction_error'] =
            'The prediction script did not return a valid success result.';

    } else {

        $scheduledEmployees =
            (int)($jsonResult['scheduled_employees'] ?? 0);

        $_SESSION['prediction_success'] =
            'Prediction generation completed successfully. ' .
            $scheduledEmployees .
            ' employee(s) processed for ' .
            $predictionDate . '.';

    }
}

/* =========================================================
   REDIRECT
========================================================= */

header(
    'Location: ../attendance_predictions.php?date=' .
    urlencode($predictionDate)
);

exit;