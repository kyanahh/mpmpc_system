
<?php
/**
 * MPMPC Attendance Prediction Engine
 * Initial standalone prediction endpoint.
 *
 * Uses historical training data to train a Random Forest,
 * then accepts a feature vector for a future prediction.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Rubix\ML\Classifiers\RandomForest;
use Rubix\ML\Classifiers\ClassificationTree;
use Rubix\ML\Datasets\Labeled;

// --------------------------------------------------
// CONFIGURATION
// --------------------------------------------------

$datasetFile = __DIR__ . '/attendance_training_dataset.csv';

// Provisional experimental decision threshold.
$threshold = 0.15;

// --------------------------------------------------
// FEATURES
// --------------------------------------------------

$categoricalFields = [
    'department_id',
    'employment_type',
    'weekday',
    'previous_status'
];

$numericFields = [
    'month',

    'history_records_7d',
    'history_present_7d',
    'history_late_7d',
    'history_absent_7d',

    'history_records_30d',
    'history_present_30d',
    'history_late_30d',
    'history_absent_30d',

    'history_records_90d',
    'history_present_90d',
    'history_late_90d',
    'history_absent_90d',

    'attendance_rate_30d',
    'attendance_rate_90d',

    'history_late_minutes_30d',
    'history_undertime_minutes_30d',

    'consecutive_absences'
];

// --------------------------------------------------
// JSON RESPONSE HELPER
// --------------------------------------------------

function sendResponse($statusCode, $data)
{
    // HTTP headers are only needed when running through a web server.
    if (PHP_SAPI !== 'cli') {
        http_response_code($statusCode);
        header('Content-Type: application/json');
    }

    echo json_encode(
        $data,
        JSON_PRETTY_PRINT
    );

    exit;
}

// --------------------------------------------------
// LOAD DATASET
// --------------------------------------------------

if (!file_exists($datasetFile)) {
    sendResponse(500, [
        'success' => false,
        'message' => 'Training dataset not found.'
    ]);
}

$handle = fopen($datasetFile, 'r');

if (!$handle) {
    sendResponse(500, [
        'success' => false,
        'message' => 'Unable to open training dataset.'
    ]);
}

$headers = fgetcsv($handle);
$rows = [];

while (($data = fgetcsv($handle)) !== false) {

    if (count($data) !== count($headers)) {
        continue;
    }

    $row = array_combine($headers, $data);

    if (!$row) {
        continue;
    }

    $rows[] = $row;
}

fclose($handle);

if (empty($rows)) {
    sendResponse(500, [
        'success' => false,
        'message' => 'Training dataset is empty.'
    ]);
}

// --------------------------------------------------
// BUILD CATEGORY MAPS
// --------------------------------------------------

$categoryMaps = [];

foreach ($categoricalFields as $field) {

    $values = [];

    foreach ($rows as $row) {
        $values[] = (string) ($row[$field] ?? '');
    }

    $values = array_values(array_unique($values));

    sort($values);

    $categoryMaps[$field] = $values;
}

// --------------------------------------------------
// FEATURE ENCODING FUNCTION
// --------------------------------------------------

function encodeSample(
    $row,
    $categoricalFields,
    $numericFields,
    $categoryMaps
) {
    $sample = [];

    // Numeric features
    foreach ($numericFields as $field) {
        $sample[] = (float) ($row[$field] ?? 0);
    }

    // One-hot categorical encoding
    foreach ($categoricalFields as $field) {

        $categories = $categoryMaps[$field] ?? [];

        foreach ($categories as $category) {

            $sample[] = (
                (string) ($row[$field] ?? '') ===
                (string) $category
            ) ? 1 : 0;
        }
    }

    return $sample;
}

// --------------------------------------------------
// PREPARE TRAINING DATA
// --------------------------------------------------

$trainingSamples = [];
$trainingLabels = [];

foreach ($rows as $row) {

    $trainingSamples[] = encodeSample(
        $row,
        $categoricalFields,
        $numericFields,
        $categoryMaps
    );

    $trainingLabels[] = (int) $row['target_absent'];
}

// --------------------------------------------------
// TRAIN RANDOM FOREST
// --------------------------------------------------

$forest = new RandomForest(
    new ClassificationTree(10),
    100,
    0.1,
    false
);

$trainingDataset = new Labeled(
    $trainingSamples,
    $trainingLabels
);

$forest->train($trainingDataset);

// --------------------------------------------------
// REQUEST INPUT
// --------------------------------------------------

$inputData = $_POST;

// Also allow JSON request bodies.
if (empty($inputData)) {

    $rawInput = file_get_contents('php://input');

    if (!empty($rawInput)) {

        $jsonInput = json_decode(
            $rawInput,
            true
        );

        if (is_array($jsonInput)) {
            $inputData = $jsonInput;
        }
    }
}

// --------------------------------------------------
// IF NO INPUT, RETURN REQUIRED FEATURE FIELDS
// --------------------------------------------------

if (empty($inputData)) {

    sendResponse(200, [
        'success' => true,
        'message' => 'Prediction engine initialized and model trained.',
        'model' => 'Random Forest',
        'training_records' => count($rows),
        'provisional_threshold' => $threshold,
        'required_features' => array_merge(
            $numericFields,
            $categoricalFields
        ),
        'instructions' =>
            'Submit feature values using POST or JSON to generate a prediction.'
    ]);
}

// --------------------------------------------------
// VALIDATE INPUT
// --------------------------------------------------

foreach (
    array_merge($numericFields, $categoricalFields)
    as $field
) {

    if (!array_key_exists($field, $inputData)) {

        sendResponse(400, [
            'success' => false,
            'message' => 'Missing required feature.',
            'missing_field' => $field
        ]);
    }
}

// --------------------------------------------------
// ENCODE PREDICTION INPUT
// --------------------------------------------------

$predictionSample = encodeSample(
    $inputData,
    $categoricalFields,
    $numericFields,
    $categoryMaps
);

// --------------------------------------------------
// GENERATE PREDICTION
// --------------------------------------------------

$predictionDataset = new \Rubix\ML\Datasets\Unlabeled(
    [$predictionSample]
);

$probabilities = $forest->proba(
    $predictionDataset
);

$probabilityRow = $probabilities[0] ?? [];

// Class 1 = absence
$absenceProbability = (float) (
    $probabilityRow[1] ?? 0
);

$prediction = (
    $absenceProbability >= $threshold
) ? 1 : 0;

// --------------------------------------------------
// RESPONSE
// --------------------------------------------------

sendResponse(200, [
    'success' => true,
    'model' => 'Random Forest',
    'absence_probability' => round(
        $absenceProbability,
        4
    ),
    'absence_probability_percentage' => round(
        $absenceProbability * 100,
        2
    ),
    'threshold' => $threshold,
    'threshold_percentage' => round(
        $threshold * 100,
        2
    ),
    'prediction' => $prediction,
    'prediction_label' => $prediction === 1
        ? 'Flagged for review'
        : 'Not flagged',
    'warning' =>
        'Experimental decision-support prediction. ' .
        'This is not a determination that an employee will be absent.'
]);
