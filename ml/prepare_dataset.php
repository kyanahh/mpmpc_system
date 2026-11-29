<?php
/**
 * MPMPC Attendance ML Dataset Preparation
 * CLI-only script.
 *
 * Target:
 *   Absent = 1
 *   Present/Late = 0
 *
 * Features are calculated strictly from records BEFORE target date.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be executed through Command Prompt.\n");
}

require_once __DIR__ . '/../config/database.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    exit("Database connection variable \$conn was not found.\n");
}

$conn->set_charset("utf8mb4");

$sql = "
    SELECT
        a.attendance_id,
        a.employee_id,
        a.attendance_date,
        a.attendance_status,
        a.late_minutes,
        a.undertime_minutes,
        e.employee_code,
        e.department_id,
        e.employment_type,
        esa.effective_from,
        esa.effective_until,
        ws.days_of_week
    FROM attendance a
    INNER JOIN employees e
        ON a.employee_id = e.employee_id
    INNER JOIN employee_schedule_assignments esa
        ON esa.employee_id = e.employee_id
        AND a.attendance_date >= esa.effective_from
        AND (
            esa.effective_until IS NULL
            OR a.attendance_date <= esa.effective_until
        )
    INNER JOIN work_schedules ws
        ON esa.schedule_id = ws.schedule_id
    WHERE a.attendance_status IN ('Present', 'Late', 'Absent')
      AND ws.status = 'Active'
      AND e.status = 'Active'
    ORDER BY a.employee_id, a.attendance_date, a.attendance_id
";

$result = $conn->query($sql);

if (!$result) {
    exit("Query failed: " . $conn->error . "\n");
}

$records = [];

while ($row = $result->fetch_assoc()) {
    $records[] = $row;
}

if (empty($records)) {
    exit("No qualifying attendance records were found.\n");
}

/**
 * Determine whether the date is a scheduled working day.
 */
function isScheduledWorkingDay($date, $daysOfWeek)
{
    $weekday = date('l', strtotime($date));

    $scheduledDays = array_map(
        'trim',
        explode(',', (string)$daysOfWeek)
    );

    return in_array($weekday, $scheduledDays, true);
}

/**
 * Return the number of calendar days between two dates.
 */
function daysBetween($earlierDate, $laterDate)
{
    $earlier = new DateTime($earlierDate);
    $later = new DateTime($laterDate);

    return (int)$earlier->diff($later)->days;
}

/**
 * Calculate historical features for one employee and target date.
 */
function calculateHistoryFeatures(
    $employeeRecords,
    $targetDate
) {
    $history7 = [];
    $history30 = [];
    $history90 = [];
    $priorRecords = [];

    foreach ($employeeRecords as $record) {

        // Strictly exclude target date and future dates.
        if ($record['attendance_date'] >= $targetDate) {
            continue;
        }

        $daysAgo = daysBetween(
            $record['attendance_date'],
            $targetDate
        );

        $priorRecords[] = $record;

        if ($daysAgo <= 7) {
            $history7[] = $record;
        }

        if ($daysAgo <= 30) {
            $history30[] = $record;
        }

        if ($daysAgo <= 90) {
            $history90[] = $record;
        }
    }

    // Sort prior records newest first.
    usort($priorRecords, function ($a, $b) {
        return strcmp(
            $b['attendance_date'],
            $a['attendance_date']
        );
    });

    // Sort historical window records by date ascending.
    $history7 = array_values($history7);
    $history30 = array_values($history30);
    $history90 = array_values($history90);

    $countStatus = function ($records, $status) {
        return count(array_filter(
            $records,
            function ($record) use ($status) {
                return $record['attendance_status'] === $status;
            }
        ));
    };

    $present7 = $countStatus($history7, 'Present');
    $late7 = $countStatus($history7, 'Late');
    $absent7 = $countStatus($history7, 'Absent');

    $present30 = $countStatus($history30, 'Present');
    $late30 = $countStatus($history30, 'Late');
    $absent30 = $countStatus($history30, 'Absent');

    $present90 = $countStatus($history90, 'Present');
    $late90 = $countStatus($history90, 'Late');
    $absent90 = $countStatus($history90, 'Absent');

    $records7 = count($history7);
    $records30 = count($history30);
    $records90 = count($history90);

    $attendanceRate30 = $records30 > 0
        ? ($present30 + $late30) / $records30
        : 0;

    $attendanceRate90 = $records90 > 0
        ? ($present90 + $late90) / $records90
        : 0;

    // Previous recorded attendance status.
    $previousStatus = !empty($priorRecords)
        ? $priorRecords[0]['attendance_status']
        : 'Unknown';

    // Consecutive absences among immediately preceding
    // recorded attendance outcomes.
    $consecutiveAbsences = 0;

    foreach ($priorRecords as $record) {
        if ($record['attendance_status'] === 'Absent') {
            $consecutiveAbsences++;
        } else {
            break;
        }
    }

    $lateMinutes30 = 0;
    $undertimeMinutes30 = 0;

    foreach ($history30 as $record) {
        $lateMinutes30 += (int)$record['late_minutes'];
        $undertimeMinutes30 += (int)$record['undertime_minutes'];
    }

    return [
        'history_records_7d' => $records7,
        'history_present_7d' => $present7,
        'history_late_7d' => $late7,
        'history_absent_7d' => $absent7,

        'history_records_30d' => $records30,
        'history_present_30d' => $present30,
        'history_late_30d' => $late30,
        'history_absent_30d' => $absent30,

        'history_records_90d' => $records90,
        'history_present_90d' => $present90,
        'history_late_90d' => $late90,
        'history_absent_90d' => $absent90,

        'attendance_rate_30d' => round(
            $attendanceRate30,
            4
        ),

        'attendance_rate_90d' => round(
            $attendanceRate90,
            4
        ),

        'history_late_minutes_30d' => $lateMinutes30,
        'history_undertime_minutes_30d' => $undertimeMinutes30,

        'previous_status' => $previousStatus,
        'consecutive_absences' => $consecutiveAbsences
    ];
}

// Group records by employee.
$employeeRecordsMap = [];

foreach ($records as $record) {
    $employeeRecordsMap[$record['employee_id']][] = $record;
}

// Dataset rows.
$dataset = [];
$skipped = 0;

foreach ($records as $target) {

    $targetDate = $target['attendance_date'];

    if (!isScheduledWorkingDay(
        $targetDate,
        $target['days_of_week']
    )) {
        $skipped++;
        continue;
    }

    if (
        !in_array(
            $target['attendance_status'],
            ['Present', 'Late', 'Absent'],
            true
        )
    ) {
        $skipped++;
        continue;
    }

    $employeeRecords = $employeeRecordsMap[
        $target['employee_id']
    ] ?? [];

    $features = calculateHistoryFeatures(
        $employeeRecords,
        $targetDate
    );

    $label = $target['attendance_status'] === 'Absent'
        ? 1
        : 0;

    $dataset[] = array_merge(
        [
            'employee_code' => $target['employee_code'],
            'attendance_date' => $targetDate,
            'department_id' => $target['department_id'] ?? '',
            'employment_type' => $target['employment_type'],
            'weekday' => date(
                'l',
                strtotime($targetDate)
            ),
            'month' => (int)date('n', strtotime($targetDate))
        ],
        $features,
        [
            'target_absent' => $label
        ]
    );
}

// CSV output.
$outputPath = __DIR__ . '/attendance_training_dataset.csv';

$headers = [
    'employee_code',
    'attendance_date',
    'department_id',
    'employment_type',
    'weekday',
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

    'previous_status',
    'consecutive_absences',

    'target_absent'
];

$file = fopen($outputPath, 'w');

if (!$file) {
    exit("Unable to create CSV file.\n");
}

fputcsv($file, $headers);

foreach ($dataset as $row) {

    $csvRow = [];

    foreach ($headers as $header) {
        $csvRow[] = $row[$header];
    }

    fputcsv($file, $csvRow);
}

fclose($file);

$totalExamples = count($dataset);
$absentExamples = 0;
$nonAbsentExamples = 0;

foreach ($dataset as $row) {

    if ($row['target_absent'] === 1) {
        $absentExamples++;
    } else {
        $nonAbsentExamples++;
    }
}

echo "Enhanced dataset preparation completed!\n\n";
echo "Total examples: {$totalExamples}\n";
echo "Absent examples: {$absentExamples}\n";
echo "Non-absent examples: {$nonAbsentExamples}\n";
echo "Skipped records: {$skipped}\n";
echo "Output file: {$outputPath}\n";