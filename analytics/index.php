
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$currentPage = 'analytics';

$pageTitle = 'Attendance Analytics';
$basePath = '../';

/* =========================================================
   DATE FILTER
========================================================= */

$startDate = isset($_GET['start_date']) && $_GET['start_date'] !== ''
    ? $_GET['start_date']
    : date('Y-m-01');

$endDate = isset($_GET['end_date']) && $_GET['end_date'] !== ''
    ? $_GET['end_date']
    : date('Y-m-d');

/* =========================================================
   INITIALIZE DATA
========================================================= */

$totalRecords = 0;
$totalPresent = 0;
$totalLate = 0;
$totalAbsent = 0;
$totalIncomplete = 0;
$totalRestDays = 0;
$totalHoliday = 0;
$totalLateMinutes = 0;
$totalUndertimeMinutes = 0;
$totalHours = 0;

$attendanceTrend = [];
$statusDistribution = [];
$departmentData = [];
$employeePatterns = [];
$weekdayData = [];
$insights = [];

/* =========================================================
   ATTENDANCE SUMMARY
========================================================= */

$summaryQuery = "
    SELECT
        COUNT(*) AS total_records,

        SUM(CASE
            WHEN attendance_status = 'Present'
            THEN 1 ELSE 0
        END) AS present_count,

        SUM(CASE
            WHEN attendance_status = 'Late'
            THEN 1 ELSE 0
        END) AS late_count,

        SUM(CASE
            WHEN attendance_status = 'Absent'
            THEN 1 ELSE 0
        END) AS absent_count,

        SUM(CASE
            WHEN attendance_status = 'Incomplete'
            THEN 1 ELSE 0
        END) AS incomplete_count,

        SUM(CASE
            WHEN attendance_status = 'On Rest Day'
            THEN 1 ELSE 0
        END) AS restday_count,

        SUM(CASE
            WHEN attendance_status = 'Holiday'
            THEN 1 ELSE 0
        END) AS holiday_count,

        COALESCE(SUM(late_minutes), 0) AS total_late_minutes,

        COALESCE(SUM(undertime_minutes), 0) AS total_undertime_minutes,

        COALESCE(SUM(total_hours), 0) AS total_hours

    FROM attendance

    WHERE attendance_date BETWEEN ? AND ?
";

$stmt = $conn->prepare($summaryQuery);

if ($stmt) {

    $stmt->bind_param("ss", $startDate, $endDate);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {

        $summary = $result->fetch_assoc();

        $totalRecords = (int)$summary['total_records'];
        $totalPresent = (int)$summary['present_count'];
        $totalLate = (int)$summary['late_count'];
        $totalAbsent = (int)$summary['absent_count'];
        $totalIncomplete = (int)$summary['incomplete_count'];
        $totalRestDays = (int)$summary['restday_count'];
        $totalHoliday = (int)$summary['holiday_count'];

        $totalLateMinutes = (int)$summary['total_late_minutes'];
        $totalUndertimeMinutes = (int)$summary['total_undertime_minutes'];
        $totalHours = (float)$summary['total_hours'];
    }

    $stmt->close();
}

/* =========================================================
   ATTENDANCE TREND
========================================================= */

$trendQuery = "
    SELECT
        attendance_date,

        SUM(CASE
            WHEN attendance_status IN ('Present', 'Late')
            THEN 1 ELSE 0
        END) AS attended,

        SUM(CASE
            WHEN attendance_status = 'Late'
            THEN 1 ELSE 0
        END) AS late_count,

        SUM(CASE
            WHEN attendance_status = 'Absent'
            THEN 1 ELSE 0
        END) AS absent_count,

        SUM(CASE
            WHEN attendance_status = 'Incomplete'
            THEN 1 ELSE 0
        END) AS incomplete_count

    FROM attendance

    WHERE attendance_date BETWEEN ? AND ?

    GROUP BY attendance_date

    ORDER BY attendance_date ASC
";

$stmt = $conn->prepare($trendQuery);

if ($stmt) {

    $stmt->bind_param("ss", $startDate, $endDate);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $attendanceTrend[] = $row;
    }

    $stmt->close();
}

/* =========================================================
   STATUS DISTRIBUTION
========================================================= */

$statusQuery = "
    SELECT
        attendance_status,
        COUNT(*) AS total

    FROM attendance

    WHERE attendance_date BETWEEN ? AND ?

    GROUP BY attendance_status

    ORDER BY total DESC
";

$stmt = $conn->prepare($statusQuery);

if ($stmt) {

    $stmt->bind_param("ss", $startDate, $endDate);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $statusDistribution[] = $row;
    }

    $stmt->close();
}

/* =========================================================
   DEPARTMENT ATTENDANCE ANALYSIS
========================================================= */

$departmentQuery = "
    SELECT
        COALESCE(d.department_name, 'Unassigned') AS department_name,

        COUNT(*) AS total_records,

        SUM(CASE
            WHEN a.attendance_status IN ('Present', 'Late')
            THEN 1 ELSE 0
        END) AS attended,

        SUM(CASE
            WHEN a.attendance_status = 'Late'
            THEN 1 ELSE 0
        END) AS late_count,

        SUM(CASE
            WHEN a.attendance_status = 'Absent'
            THEN 1 ELSE 0
        END) AS absent_count,

        COALESCE(SUM(a.late_minutes), 0) AS late_minutes

    FROM attendance a

    INNER JOIN employees e
        ON e.employee_id = a.employee_id

    LEFT JOIN departments d
        ON d.department_id = e.department_id

    WHERE a.attendance_date BETWEEN ? AND ?

    GROUP BY d.department_name

    ORDER BY absent_count DESC, late_count DESC
";

$stmt = $conn->prepare($departmentQuery);

if ($stmt) {

    $stmt->bind_param("ss", $startDate, $endDate);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $departmentData[] = $row;
    }

    $stmt->close();
}

/* =========================================================
   EMPLOYEE ATTENDANCE PATTERNS
========================================================= */

$employeeQuery = "
    SELECT

        e.employee_id,
        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix,

        COALESCE(d.department_name, 'Unassigned') AS department_name,

        COUNT(*) AS total_records,

        SUM(CASE
            WHEN a.attendance_status = 'Late'
            THEN 1 ELSE 0
        END) AS late_count,

        SUM(CASE
            WHEN a.attendance_status = 'Absent'
            THEN 1 ELSE 0
        END) AS absent_count,

        SUM(CASE
            WHEN a.attendance_status = 'Incomplete'
            THEN 1 ELSE 0
        END) AS incomplete_count,

        COALESCE(SUM(a.late_minutes), 0) AS late_minutes,

        COALESCE(SUM(a.undertime_minutes), 0) AS undertime_minutes

    FROM attendance a

    INNER JOIN employees e
        ON e.employee_id = a.employee_id

    LEFT JOIN departments d
        ON d.department_id = e.department_id

    WHERE a.attendance_date BETWEEN ? AND ?

    GROUP BY
        e.employee_id,
        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix,
        d.department_name

    ORDER BY
    absent_count DESC,
    late_count DESC,
    late_minutes DESC
";

$stmt = $conn->prepare($employeeQuery);

if ($stmt) {

    $stmt->bind_param("ss", $startDate, $endDate);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $employeePatterns[] = $row;
    }

    $stmt->close();
}

/* =========================================================
   WEEKDAY ATTENDANCE ANALYSIS
========================================================= */

$weekdayQuery = "
    SELECT

        DAYNAME(attendance_date) AS weekday_name,

        DAYOFWEEK(attendance_date) AS weekday_number,

        COUNT(*) AS total_records,

        SUM(CASE
            WHEN attendance_status = 'Late'
            THEN 1 ELSE 0
        END) AS late_count,

        SUM(CASE
            WHEN attendance_status = 'Absent'
            THEN 1 ELSE 0
        END) AS absent_count,

        SUM(CASE
            WHEN attendance_status IN ('Present', 'Late')
            THEN 1 ELSE 0
        END) AS attended

    FROM attendance

    WHERE attendance_date BETWEEN ? AND ?

    GROUP BY DAYOFWEEK(attendance_date), DAYNAME(attendance_date)

    ORDER BY weekday_number ASC
";

$stmt = $conn->prepare($weekdayQuery);

if ($stmt) {

    $stmt->bind_param("ss", $startDate, $endDate);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $weekdayData[] = $row;
    }

    $stmt->close();
}

/* =========================================================
   PREPARE TREND CHART DATA
========================================================= */

$trendLabels = [];
$trendAttended = [];
$trendLate = [];
$trendAbsent = [];
$trendIncomplete = [];

foreach ($attendanceTrend as $row) {

    $trendLabels[] = date(
        'M d',
        strtotime($row['attendance_date'])
    );

    $trendAttended[] = (int)$row['attended'];
    $trendLate[] = (int)$row['late_count'];
    $trendAbsent[] = (int)$row['absent_count'];
    $trendIncomplete[] = (int)$row['incomplete_count'];
}

/* =========================================================
   PREPARE STATUS CHART DATA
========================================================= */

$statusLabels = [];
$statusValues = [];

foreach ($statusDistribution as $row) {

    $statusLabels[] = $row['attendance_status'];
    $statusValues[] = (int)$row['total'];
}

/* =========================================================
   PREPARE DEPARTMENT CHART DATA
========================================================= */

$departmentLabels = [];
$departmentLate = [];
$departmentAbsent = [];

foreach ($departmentData as $row) {

    $departmentLabels[] = $row['department_name'];
    $departmentLate[] = (int)$row['late_count'];
    $departmentAbsent[] = (int)$row['absent_count'];
}

/* =========================================================
   PREPARE WEEKDAY CHART DATA
========================================================= */

$weekdayLabels = [];
$weekdayLate = [];
$weekdayAbsent = [];

foreach ($weekdayData as $row) {

    $weekdayLabels[] = $row['weekday_name'];
    $weekdayLate[] = (int)$row['late_count'];
    $weekdayAbsent[] = (int)$row['absent_count'];
}

/* =========================================================
   CALCULATE ATTENDANCE RATE

   Present and Late are treated as attended.
   Absent records are counted separately.
========================================================= */

$attendanceRate = 0;

$attendanceDenominator = $totalPresent
    + $totalLate
    + $totalAbsent;

if ($attendanceDenominator > 0) {

    $attendanceRate = (
        ($totalPresent + $totalLate)
        / $attendanceDenominator
    ) * 100;
}

/* =========================================================
   GENERATE RULE-BASED INSIGHTS
========================================================= */

if ($totalRecords > 0) {

    if ($totalLate > 0) {

        $insights[] = [
            'type' => 'warning',
            'title' => 'Late Attendance Recorded',
            'message' =>
                $totalLate . ' late attendance record(s) were recorded during the selected period. ' .
                'Management may review recurring late-arrival patterns.'
        ];
    }

    if ($totalAbsent > 0) {

        $insights[] = [
            'type' => 'danger',
            'title' => 'Absences Recorded',
            'message' =>
                $totalAbsent . ' absence record(s) were recorded during the selected period. ' .
                'Review attendance records to identify recurrence and operational impact.'
        ];
    }

    if ($totalIncomplete > 0) {

        $insights[] = [
            'type' => 'info',
            'title' => 'Incomplete Attendance',
            'message' =>
                $totalIncomplete . ' incomplete attendance record(s) were found. ' .
                'These records may require verification.'
        ];
    }

    if ($attendanceRate >= 95) {

        $insights[] = [
            'type' => 'success',
            'title' => 'High Recorded Attendance Rate',
            'message' =>
                'The attendance rate for the selected records is ' .
                number_format($attendanceRate, 2) .
                '%. This reflects the records included in the selected date range.'
        ];

    } elseif ($attendanceDenominator > 0) {

        $insights[] = [
            'type' => 'warning',
            'title' => 'Attendance Rate Review',
            'message' =>
                'The attendance rate is ' .
                number_format($attendanceRate, 2) .
                '%. Management may review the attendance data for recurring patterns.'
        ];
    }
}

/* =========================================================
   EMPLOYEE ATTENDANCE RISK SCORE

   Rule-based attendance risk assessment:
   - Late records: Maximum 30 points
   - Absences: Maximum 30 points
   - Incomplete records: Maximum 15 points
   - Late minutes: Maximum 15 points
   - Undertime minutes: Maximum 10 points

   Maximum score: 100

   This is a screening tool, not a disciplinary decision
   or a validated predictive machine-learning model.
========================================================= */

foreach ($employeePatterns as &$employee) {

    $employee['pattern_flags'] = [];

    $lateCount = (int)$employee['late_count'];
    $absentCount = (int)$employee['absent_count'];
    $incompleteCount = (int)$employee['incomplete_count'];
    $lateMinutes = (int)$employee['late_minutes'];
    $undertimeMinutes = (int)$employee['undertime_minutes'];

    /* =========================================
       1. LATE RECORD SCORE - MAXIMUM 30
    ========================================= */

    if ($lateCount >= 4) {
        $lateRecordScore = 30;
    } elseif ($lateCount == 3) {
        $lateRecordScore = 20;
    } elseif ($lateCount == 2) {
        $lateRecordScore = 10;
    } elseif ($lateCount == 1) {
        $lateRecordScore = 5;
    } else {
        $lateRecordScore = 0;
    }

    /* =========================================
       2. ABSENCE SCORE - MAXIMUM 30
    ========================================= */

    if ($absentCount >= 3) {
        $absenceScore = 30;
    } elseif ($absentCount == 2) {
        $absenceScore = 25;
    } elseif ($absentCount == 1) {
        $absenceScore = 15;
    } else {
        $absenceScore = 0;
    }

    /* =========================================
       3. INCOMPLETE ATTENDANCE - MAXIMUM 15
    ========================================= */

    if ($incompleteCount >= 3) {
        $incompleteScore = 15;
    } elseif ($incompleteCount == 2) {
        $incompleteScore = 10;
    } elseif ($incompleteCount == 1) {
        $incompleteScore = 5;
    } else {
        $incompleteScore = 0;
    }

    /* =========================================
       4. LATE MINUTES SCORE - MAXIMUM 15
    ========================================= */

    if ($lateMinutes > 60) {
        $lateMinutesScore = 15;
    } elseif ($lateMinutes > 30) {
        $lateMinutesScore = 10;
    } elseif ($lateMinutes > 0) {
        $lateMinutesScore = 5;
    } else {
        $lateMinutesScore = 0;
    }

    /* =========================================
       5. UNDERTIME SCORE - MAXIMUM 10
    ========================================= */

    if ($undertimeMinutes > 60) {
        $undertimeScore = 10;
    } elseif ($undertimeMinutes > 0) {
        $undertimeScore = 5;
    } else {
        $undertimeScore = 0;
    }

    /* =========================================
       COMPUTE TOTAL RISK SCORE
    ========================================= */

    $totalRiskScore =
        $lateRecordScore +
        $absenceScore +
        $incompleteScore +
        $lateMinutesScore +
        $undertimeScore;

    $totalRiskScore = min(100, $totalRiskScore);

    $employee['risk_score'] = $totalRiskScore;

    /* =========================================
       CLASSIFY ATTENDANCE RISK
    ========================================= */

    if ($totalRiskScore >= 60) {

        $employee['risk_level'] = 'Critical';
        $employee['risk_color'] = 'danger';

    } elseif ($totalRiskScore >= 40) {

        $employee['risk_level'] = 'High';
        $employee['risk_color'] = 'warning';

    } elseif ($totalRiskScore >= 20) {

        $employee['risk_level'] = 'Moderate';
        $employee['risk_color'] = 'info';

    } else {

        $employee['risk_level'] = 'Low';
        $employee['risk_color'] = 'success';
    }

    /* =========================================
       EXISTING PATTERN INDICATORS
    ========================================= */

    if ($lateCount >= 3) {

        $employee['pattern_flags'][] =
            'Repeated lateness (' .
            $lateCount .
            ' records)';
    }

    if ($absentCount >= 2) {

        $employee['pattern_flags'][] =
            'Repeated absences (' .
            $absentCount .
            ' records)';
    }

    if ($incompleteCount >= 3) {

        $employee['pattern_flags'][] =
            'Repeated incomplete attendance';
    }

    if ($lateMinutes > 60) {

        $employee['pattern_flags'][] =
            'Accumulated late minutes exceed 60';
    }

    if ($undertimeMinutes > 60) {

        $employee['pattern_flags'][] =
            'Accumulated undertime exceeds 60 minutes';
    }

    /* =========================================
       RISK SCORE BREAKDOWN
    ========================================= */

    $employee['risk_breakdown'] = [
        'late_records' => $lateRecordScore,
        'absences' => $absenceScore,
        'incomplete' => $incompleteScore,
        'late_minutes' => $lateMinutesScore,
        'undertime' => $undertimeScore
    ];
}

unset($employee);

/* =========================================================
   SORT EMPLOYEES BY ATTENDANCE RISK SCORE
========================================================= */

usort($employeePatterns, function ($a, $b) {

    return $b['risk_score'] <=> $a['risk_score'];
});


/* =========================================================
   ATTENDANCE RISK SUMMARY
========================================================= */

$riskSummary = [
    'Low' => 0,
    'Moderate' => 0,
    'High' => 0,
    'Critical' => 0
];

foreach ($employeePatterns as $employee) {

    $riskLevel = $employee['risk_level'] ?? 'Low';

    if (isset($riskSummary[$riskLevel])) {
        $riskSummary[$riskLevel]++;
    }
}

$totalRiskEmployees = array_sum($riskSummary);

/* =========================================================
   AUTOMATED ATTENDANCE RISK INSIGHTS
========================================================= */

$riskInsights = [];

/* =========================================================
   1. OVERALL RISK DISTRIBUTION
========================================================= */

if ($totalRiskEmployees > 0) {

    $highRiskTotal =
        $riskSummary['High'] +
        $riskSummary['Critical'];

    $highRiskPercentage = round(
        ($highRiskTotal / $totalRiskEmployees) * 100,
        2
    );

    if ($highRiskTotal > 0) {

        $riskInsights[] = [

            'type' => 'warning',

            'title' => 'Employees Requiring Attendance Attention',

            'message' =>
                $highRiskTotal .
                ' employee(s) are classified as High or Critical risk, representing ' .
                $highRiskPercentage .
                '% of the employees assessed. Management may review their attendance records and provide appropriate support.'
        ];

    } else {

        $riskInsights[] = [

            'type' => 'success',

            'title' => 'Low High-Risk Employee Count',

            'message' =>
                'No employees are currently classified as High or Critical risk within the selected attendance period. Continue monitoring attendance patterns.'
        ];
    }
}

/* =========================================================
   2. CRITICAL RISK EMPLOYEES
========================================================= */

$criticalEmployees = [];

foreach ($employeePatterns as $employee) {

    if (($employee['risk_level'] ?? '') === 'Critical') {

        $criticalEmployees[] = $employee;
    }
}

if (!empty($criticalEmployees)) {

    $criticalNames = [];

    foreach ($criticalEmployees as $employee) {

        $criticalNames[] = attendanceAnalyticsName($employee);
    }

    $riskInsights[] = [

        'type' => 'danger',

        'title' => 'Critical Attendance Risk Detected',

        'message' =>
            'The following employee(s) have Critical attendance risk scores: ' .
            implode(', ', $criticalNames) .
            '. Management may prioritize reviewing their attendance records and the circumstances surrounding these patterns.'
    ];
}

/* =========================================================
   3. HIGH RISK EMPLOYEES
========================================================= */

$highRiskEmployees = [];

foreach ($employeePatterns as $employee) {

    if (($employee['risk_level'] ?? '') === 'High') {

        $highRiskEmployees[] = $employee;
    }
}

if (!empty($highRiskEmployees)) {

    $highNames = [];

    foreach ($highRiskEmployees as $employee) {

        $highNames[] = attendanceAnalyticsName($employee);
    }

    $riskInsights[] = [

        'type' => 'warning',

        'title' => 'High Attendance Risk Detected',

        'message' =>
            'Employees classified as High risk include: ' .
            implode(', ', $highNames) .
            '. Consider monitoring their attendance and discussing possible attendance-related concerns.'
    ];
}

/* =========================================================
   4. REPEATED LATENESS
========================================================= */

$repeatedLateEmployees = [];

foreach ($employeePatterns as $employee) {

    if ((int)$employee['late_count'] >= 3) {

        $repeatedLateEmployees[] = $employee;
    }
}

if (!empty($repeatedLateEmployees)) {

    $lateNames = [];

    foreach ($repeatedLateEmployees as $employee) {

        $lateNames[] =
            attendanceAnalyticsName($employee) .
            ' (' .
            (int)$employee['late_count'] .
            ' late records)';
    }

    $riskInsights[] = [

        'type' => 'info',

        'title' => 'Repeated Lateness Pattern',

        'message' =>
            count($repeatedLateEmployees) .
            ' employee(s) recorded at least three late attendance records: ' .
            implode(', ', $lateNames) .
            '. Management may review their attendance schedules and identify possible causes.'
    ];
}

/* =========================================================
   5. REPEATED ABSENCES
========================================================= */

$repeatedAbsentEmployees = [];

foreach ($employeePatterns as $employee) {

    if ((int)$employee['absent_count'] >= 2) {

        $repeatedAbsentEmployees[] = $employee;
    }
}

if (!empty($repeatedAbsentEmployees)) {

    $absentNames = [];

    foreach ($repeatedAbsentEmployees as $employee) {

        $absentNames[] =
            attendanceAnalyticsName($employee) .
            ' (' .
            (int)$employee['absent_count'] .
            ' absences)';
    }

    $riskInsights[] = [

        'type' => 'danger',

        'title' => 'Repeated Absence Pattern',

        'message' =>
            count($repeatedAbsentEmployees) .
            ' employee(s) recorded at least two absences within the selected period: ' .
            implode(', ', $absentNames) .
            '. Management may verify the records and review any documented reasons for these absences.'
    ];
}

/* =========================================================
   6. INCOMPLETE ATTENDANCE
========================================================= */

$repeatedIncompleteEmployees = [];

foreach ($employeePatterns as $employee) {

    if ((int)$employee['incomplete_count'] >= 3) {

        $repeatedIncompleteEmployees[] = $employee;
    }
}

if (!empty($repeatedIncompleteEmployees)) {

    $incompleteNames = [];

    foreach ($repeatedIncompleteEmployees as $employee) {

        $incompleteNames[] =
            attendanceAnalyticsName($employee) .
            ' (' .
            (int)$employee['incomplete_count'] .
            ' incomplete records)';
    }

    $riskInsights[] = [

        'type' => 'info',

        'title' => 'Incomplete Attendance Records',

        'message' =>
            count($repeatedIncompleteEmployees) .
            ' employee(s) have at least three incomplete attendance records: ' .
            implode(', ', $incompleteNames) .
            '. Verify missing time-in or time-out entries and ensure attendance records are properly completed.'
    ];
}

/* =========================================================
   7. MANAGEMENT RECOMMENDATION
========================================================= */

if ($riskSummary['Critical'] > 0) {

    $riskInsights[] = [

        'type' => 'danger',

        'title' => 'Recommended Management Action',

        'message' =>
            'Prioritize reviewing Critical risk attendance records, verify the accuracy of the records, and consider confidential discussions with affected employees to identify possible causes and appropriate support.'
    ];

} elseif ($riskSummary['High'] > 0) {

    $riskInsights[] = [

        'type' => 'warning',

        'title' => 'Recommended Management Action',

        'message' =>
            'Monitor High risk employees regularly, review recurring attendance patterns, and consider appropriate preventive measures before the patterns become more frequent.'
    ];

} elseif ($totalRiskEmployees > 0) {

    $riskInsights[] = [

        'type' => 'success',

        'title' => 'Recommended Management Action',

        'message' =>
            'Maintain regular attendance monitoring, recognize employees with consistent attendance, and continue reviewing attendance data for emerging patterns.'
    ];
}

/* =========================================================
   HELPER
========================================================= */

function attendanceAnalyticsName($row) {

    $name = $row['first_name'] . ' ';

    if (!empty($row['middle_name'])) {
        $name .= $row['middle_name'] . ' ';
    }

    $name .= $row['last_name'];

    if (!empty($row['suffix'])) {
        $name .= ' ' . $row['suffix'];
    }

    return trim($name);
}

include '../includes/header.php';
?>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

        <!-- PAGE HEADER -->

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">

            <div>

                <h2 class="fw-bold mb-1">

                    <i class="bi bi-graph-up-arrow text-primary me-2"></i>
                    Attendance Analytics

                </h2>

                <p class="text-muted mb-0">

                    Attendance patterns, workforce trends, and management insights.

                </p>

            </div>

        </div>

        <!-- =================================================
            AI ATTENDANCE PREDICTION LINK
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <div class="d-flex align-items-center gap-3">

                        <div class="bg-primary bg-opacity-10 text-primary
                                    rounded p-3">

                            <i class="bi bi-robot fs-3"></i>

                        </div>

                        <div>

                            <h5 class="fw-bold mb-1">
                                AI Attendance Prediction
                            </h5>

                            <p class="text-muted mb-0">
                                View machine-learning-based absence risk
                                forecasts generated using historical attendance patterns.
                            </p>

                        </div>

                    </div>

                    <a href="../attendance_predictions.php"
                    class="btn btn-primary">

                        <i class="bi bi-graph-up-arrow me-2"></i>
                        View AI Predictions

                    </a>

                </div>

            </div>

        </div>

        <!-- FILTER -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-funnel text-primary me-2"></i>
                Analysis Period

            </div>

            <div class="card-body">

                <form method="GET">

                    <div class="row g-3 align-items-end">

                        <div class="col-md-4">

                            <label class="form-label fw-semibold">
                                Start Date
                            </label>

                            <input type="date"
                                   name="start_date"
                                   class="form-control"
                                   value="<?= htmlspecialchars($startDate) ?>"
                                   required>

                        </div>

                        <div class="col-md-4">

                            <label class="form-label fw-semibold">
                                End Date
                            </label>

                            <input type="date"
                                   name="end_date"
                                   class="form-control"
                                   value="<?= htmlspecialchars($endDate) ?>"
                                   required>

                        </div>

                        <div class="col-md-4">

                            <button type="submit"
                                    class="btn btn-primary w-100">

                                <i class="bi bi-search me-1"></i>
                                Analyze Attendance

                            </button>

                        </div>

                    </div>

                </form>

            </div>

        </div>

        <!-- KPI CARDS -->

        <div class="row g-3 mb-4">

            <div class="col-xl-3 col-md-6">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Attendance Rate
                        </small>

                        <h2 class="fw-bold text-success mt-2">

                            <?= number_format($attendanceRate, 2) ?>%

                        </h2>

                        <small class="text-muted">
                            Present and Late records
                        </small>

                    </div>

                </div>

            </div>

            <div class="col-xl-3 col-md-6">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Late Records
                        </small>

                        <h2 class="fw-bold text-warning mt-2">

                            <?= number_format($totalLate) ?>

                        </h2>

                        <small class="text-muted">
                            Recorded late attendance
                        </small>

                    </div>

                </div>

            </div>

            <div class="col-xl-3 col-md-6">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Absences
                        </small>

                        <h2 class="fw-bold text-danger mt-2">

                            <?= number_format($totalAbsent) ?>

                        </h2>

                        <small class="text-muted">
                            Recorded absence entries
                        </small>

                    </div>

                </div>

            </div>

            <div class="col-xl-3 col-md-6">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Hours
                        </small>

                        <h2 class="fw-bold text-primary mt-2">

                            <?= number_format($totalHours, 2) ?>

                        </h2>

                        <small class="text-muted">
                            Recorded working hours
                        </small>

                    </div>

                </div>

            </div>

        </div>

        <!-- ADDITIONAL METRICS -->

        <div class="row g-3 mb-4">

            <div class="col-md-3">

                <div class="card border-0 shadow-sm">

                    <div class="card-body">

                        <small class="text-muted">
                            Present Records
                        </small>

                        <h4 class="fw-bold text-success mt-2">
                            <?= number_format($totalPresent) ?>
                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm">

                    <div class="card-body">

                        <small class="text-muted">
                            Incomplete Records
                        </small>

                        <h4 class="fw-bold text-info mt-2">
                            <?= number_format($totalIncomplete) ?>
                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Late Minutes
                        </small>

                        <h4 class="fw-bold text-warning mt-2">
                            <?= number_format($totalLateMinutes) ?>
                        </h4>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card border-0 shadow-sm">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Undertime Minutes
                        </small>

                        <h4 class="fw-bold text-danger mt-2">
                            <?= number_format($totalUndertimeMinutes) ?>
                        </h4>

                    </div>

                </div>

            </div>

        </div>

        <!-- INSIGHTS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-lightbulb text-warning me-2"></i>
                Attendance Insights

            </div>

            <div class="card-body">

                <?php if (!empty($insights)): ?>

                    <?php foreach ($insights as $insight): ?>

                        <div class="alert alert-<?= htmlspecialchars($insight['type']) ?> mb-3">

                            <strong>
                                <?= htmlspecialchars($insight['title']) ?>
                            </strong>

                            <div class="mt-1">

                                <?= htmlspecialchars($insight['message']) ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="text-muted text-center py-3">

                        No attendance records found for the selected date range.

                    </div>

                <?php endif; ?>

                <div class="alert alert-light border mb-0">

                    <small>

                        <strong>Analytical limitation:</strong>

                        These insights are based on recorded attendance data
                        and predefined rules. They are not causal findings
                        or machine-learning predictions.

                    </small>

                </div>

            </div>

        </div>

        <!-- ATTENDANCE TREND -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-bar-chart-line text-primary me-2"></i>
                Attendance Trend

            </div>

            <div class="card-body">

                <div style="height:350px;">

                    <canvas id="attendanceTrendChart"></canvas>

                </div>

            </div>

        </div>

        <!-- STATUS AND WEEKDAY -->

        <div class="row g-4 mb-4">

            <div class="col-lg-6">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-header bg-white fw-bold py-3">

                        <i class="bi bi-pie-chart text-primary me-2"></i>
                        Attendance Status Distribution

                    </div>

                    <div class="card-body">

                        <div style="height:350px;">

                            <canvas id="statusChart"></canvas>

                        </div>

                    </div>

                </div>

            </div>

            <div class="col-lg-6">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-header bg-white fw-bold py-3">

                        <i class="bi bi-calendar-week text-primary me-2"></i>
                        Attendance by Weekday

                    </div>

                    <div class="card-body">

                        <div style="height:350px;">

                            <canvas id="weekdayChart"></canvas>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- DEPARTMENT ANALYSIS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-building text-primary me-2"></i>
                Department Attendance Comparison

            </div>

            <div class="card-body">

                <div style="height:350px;">

                    <canvas id="departmentChart"></canvas>

                </div>

            </div>

        </div>

        <!-- DEPARTMENT TABLE -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-table text-primary me-2"></i>
                Department Attendance Summary

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Department</th>
                                <th>Total Records</th>
                                <th>Attended</th>
                                <th>Late</th>
                                <th>Absent</th>
                                <th>Late Minutes</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (!empty($departmentData)): ?>

                                <?php foreach ($departmentData as $department): ?>

                                    <tr>

                                        <td class="fw-semibold">

                                            <?= htmlspecialchars(
                                                $department['department_name']
                                            ) ?>

                                        </td>

                                        <td class="text-center">

                                            <?= number_format(
                                                (int)$department['total_records']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-success">

                                            <?= number_format(
                                                (int)$department['attended']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-warning">

                                            <?= number_format(
                                                (int)$department['late_count']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-danger">

                                            <?= number_format(
                                                (int)$department['absent_count']
                                            ) ?>

                                        </td>

                                        <td class="text-center">

                                            <?= number_format(
                                                (int)$department['late_minutes']
                                            ) ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="6"
                                        class="text-center text-muted">

                                        No department data available.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

        <!-- =====================================================
            ATTENDANCE RISK SUMMARY
        ===================================================== -->

        <div class="row mb-4">

            <!-- LOW RISK -->

            <div class="col-md-3 mb-3">

                <div class="card border-start border-success border-4 shadow-sm h-100">

                    <div class="card-body">

                        <div class="text-muted small">
                            Low Risk
                        </div>

                        <h3 class="fw-bold text-success mb-1">

                            <?= (int)$riskSummary['Low'] ?>

                        </h3>

                        <small class="text-muted">
                            Score: 0–19
                        </small>

                    </div>

                </div>

            </div>

            <!-- MODERATE RISK -->

            <div class="col-md-3 mb-3">

                <div class="card border-start border-info border-4 shadow-sm h-100">

                    <div class="card-body">

                        <div class="text-muted small">
                            Moderate Risk
                        </div>

                        <h3 class="fw-bold text-info mb-1">

                            <?= (int)$riskSummary['Moderate'] ?>

                        </h3>

                        <small class="text-muted">
                            Score: 20–39
                        </small>

                    </div>

                </div>

            </div>

            <!-- HIGH RISK -->

            <div class="col-md-3 mb-3">

                <div class="card border-start border-warning border-4 shadow-sm h-100">

                    <div class="card-body">

                        <div class="text-muted small">
                            High Risk
                        </div>

                        <h3 class="fw-bold text-warning mb-1">

                            <?= (int)$riskSummary['High'] ?>

                        </h3>

                        <small class="text-muted">
                            Score: 40–59
                        </small>

                    </div>

                </div>

            </div>

            <!-- CRITICAL RISK -->

            <div class="col-md-3 mb-3">

                <div class="card border-start border-danger border-4 shadow-sm h-100">

                    <div class="card-body">

                        <div class="text-muted small">
                            Critical Risk
                        </div>

                        <h3 class="fw-bold text-danger mb-1">

                            <?= (int)$riskSummary['Critical'] ?>

                        </h3>

                        <small class="text-muted">
                            Score: 60–100
                        </small>

                    </div>

                </div>

            </div>

        </div>

        <!-- TOTAL EMPLOYEES ASSESSED -->

        <div class="alert alert-light border mb-4">

            <i class="bi bi-people me-2"></i>

            <strong>Total Employees Assessed:</strong>

            <?= (int)$totalRiskEmployees ?>

            <span class="text-muted ms-2">
                Based on the selected attendance date range.
            </span>

        </div>

                <!-- =====================================================
            ATTENDANCE RISK DISTRIBUTION CHART
        ===================================================== -->

        <div class="card shadow-sm mb-4">

            <div class="card-header bg-white">

                <h5 class="mb-0 fw-bold">

                    <i class="bi bi-bar-chart-fill me-2"></i>
                    Attendance Risk Distribution

                </h5>

            </div>

            <div class="card-body">

                <div style="height:350px;">

                    <canvas id="attendanceRiskChart"></canvas>

                </div>

            </div>

        </div>

        <!-- =====================================================
            AUTOMATED ATTENDANCE RISK INSIGHTS
        ===================================================== -->

        <div class="card shadow-sm mb-4">

            <div class="card-header bg-white">

                <h5 class="mb-0 fw-bold">

                    <i class="bi bi-lightbulb-fill me-2"></i>

                    Automated Attendance Risk Insights

                </h5>

            </div>

            <div class="card-body">

                <?php if (empty($riskInsights)): ?>

                    <div class="alert alert-light border mb-0">

                        <i class="bi bi-info-circle me-2"></i>

                        No attendance risk insights are available
                        for the selected date range.

                    </div>

                <?php else: ?>

                    <?php foreach ($riskInsights as $insight): ?>

                        <div class="alert alert-<?= htmlspecialchars(
                            $insight['type']
                        ) ?> mb-3">

                            <h6 class="fw-bold mb-2">

                                <i class="bi bi-exclamation-circle me-2"></i>

                                <?= htmlspecialchars(
                                    $insight['title']
                                ) ?>

                            </h6>

                            <div>

                                <?= htmlspecialchars(
                                    $insight['message']
                                ) ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>

        <!-- EMPLOYEE PATTERN ANALYSIS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-person-lines-fill text-primary me-2"></i>
                Employee Attendance Pattern Analysis

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered table-hover align-middle">

                        <thead class="table-light">
                            <tr>
                                <th>Employee Code</th>
                                <th>Employee Name</th>
                                <th>Department</th>
                                <th>Late</th>
                                <th>Absent</th>
                                <th>Incomplete</th>
                                <th>Late Minutes</th>
                                <th>Risk Score</th>
                                <th>Risk Level</th>
                                <th>Pattern Indicators</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (!empty($employeePatterns)): ?>

                                <?php foreach ($employeePatterns as $employee): ?>

                                    <tr>

                                        <td>

                                            <?= htmlspecialchars(
                                                $employee['employee_code']
                                            ) ?>

                                        </td>

                                        <td class="fw-semibold">

                                            <?= htmlspecialchars(
                                                attendanceAnalyticsName($employee)
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= htmlspecialchars(
                                                $employee['department_name']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-warning">

                                            <?= number_format(
                                                (int)$employee['late_count']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-danger">

                                            <?= number_format(
                                                (int)$employee['absent_count']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-info">

                                            <?= number_format(
                                                (int)$employee['incomplete_count']
                                            ) ?>

                                        </td>

                                        <td class="text-center">

                                            <?= number_format(
                                                (int)$employee['late_minutes']
                                            ) ?>

                                        </td>

                                        <!-- ATTENDANCE RISK SCORE -->

                                        <td class="text-center">

                                            <span class="fw-bold">

                                                <?= (int)$employee['risk_score'] ?>/100

                                            </span>

                                        </td>

                                        <!-- RISK LEVEL -->

                                        <td class="text-center">

                                            <span class="badge bg-<?= htmlspecialchars(
                                                $employee['risk_color']
                                            ) ?>">

                                                <?= htmlspecialchars(
                                                    $employee['risk_level']
                                                ) ?>

                                            </span>

                                        </td>

                                        <td>

                                            <?php if (!empty($employee['pattern_flags'])): ?>

                                                <?php foreach ($employee['pattern_flags'] as $flag): ?>

                                                    <span class="badge bg-warning text-dark mb-1">

                                                        <?= htmlspecialchars($flag) ?>

                                                    </span>

                                                <?php endforeach; ?>

                                            <?php else: ?>

                                                <span class="text-muted">
                                                    No threshold-based flag
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="10"
                                        class="text-center text-muted">

                                        No employee attendance records available.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <div class="alert alert-light border mt-3 mb-0">

                    <small>

                        Pattern indicators are based on predefined thresholds:
                        at least 3 late records, 2 absent records, or 3
                        incomplete attendance records. They are intended
                        for review only and are not automatic employment
                        or disciplinary decisions.

                    </small>

                </div>

            </div>

        </div>

        <!-- WEEKDAY SUMMARY -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">

                <i class="bi bi-calendar3 text-primary me-2"></i>
                Weekday Pattern Summary

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Weekday</th>
                                <th>Total Records</th>
                                <th>Attended</th>
                                <th>Late</th>
                                <th>Absent</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (!empty($weekdayData)): ?>

                                <?php foreach ($weekdayData as $weekday): ?>

                                    <tr>

                                        <td class="fw-semibold">

                                            <?= htmlspecialchars(
                                                $weekday['weekday_name']
                                            ) ?>

                                        </td>

                                        <td class="text-center">

                                            <?= number_format(
                                                (int)$weekday['total_records']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-success">

                                            <?= number_format(
                                                (int)$weekday['attended']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-warning">

                                            <?= number_format(
                                                (int)$weekday['late_count']
                                            ) ?>

                                        </td>

                                        <td class="text-center text-danger">

                                            <?= number_format(
                                                (int)$weekday['absent_count']
                                            ) ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="5"
                                        class="text-center text-muted">

                                        No weekday data available.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- CHART.JS -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>

/* =========================================================
   CHART DATA
========================================================= */

const trendLabels = <?= json_encode($trendLabels) ?>;
const trendAttended = <?= json_encode($trendAttended) ?>;
const trendLate = <?= json_encode($trendLate) ?>;
const trendAbsent = <?= json_encode($trendAbsent) ?>;
const trendIncomplete = <?= json_encode($trendIncomplete) ?>;

const statusLabels = <?= json_encode($statusLabels) ?>;
const statusValues = <?= json_encode($statusValues) ?>;

const departmentLabels = <?= json_encode($departmentLabels) ?>;
const departmentLate = <?= json_encode($departmentLate) ?>;
const departmentAbsent = <?= json_encode($departmentAbsent) ?>;

const weekdayLabels = <?= json_encode($weekdayLabels) ?>;
const weekdayLate = <?= json_encode($weekdayLate) ?>;
const weekdayAbsent = <?= json_encode($weekdayAbsent) ?>;

/* =========================================================
   ATTENDANCE TREND
========================================================= */

const trendCanvas = document.getElementById('attendanceTrendChart');

if (trendCanvas) {

    new Chart(trendCanvas, {

        type: 'line',

        data: {

            labels: trendLabels,

            datasets: [

                {
                    label: 'Attended',
                    data: trendAttended,
                    borderWidth: 3,
                    tension: 0.3
                },

                {
                    label: 'Late',
                    data: trendLate,
                    borderWidth: 2,
                    tension: 0.3
                },

                {
                    label: 'Absent',
                    data: trendAbsent,
                    borderWidth: 2,
                    tension: 0.3
                },

                {
                    label: 'Incomplete',
                    data: trendIncomplete,
                    borderWidth: 2,
                    tension: 0.3
                }

            ]

        },

        options: {

            responsive: true,
            maintainAspectRatio: false,

            interaction: {
                intersect: false,
                mode: 'index'
            },

            plugins: {

                legend: {
                    position: 'top'
                }

            },

            scales: {

                y: {
                    beginAtZero: true
                }

            }

        }

    });

}

/* =========================================================
   STATUS DISTRIBUTION
========================================================= */

const statusCanvas = document.getElementById('statusChart');

if (statusCanvas) {

    new Chart(statusCanvas, {

        type: 'doughnut',

        data: {

            labels: statusLabels,

            datasets: [

                {
                    data: statusValues
                }

            ]

        },

        options: {

            responsive: true,
            maintainAspectRatio: false,

            plugins: {

                legend: {
                    position: 'bottom'
                }

            }

        }

    });

}

/* =========================================================
   WEEKDAY ANALYSIS
========================================================= */

const weekdayCanvas = document.getElementById('weekdayChart');

if (weekdayCanvas) {

    new Chart(weekdayCanvas, {

        type: 'bar',

        data: {

            labels: weekdayLabels,

            datasets: [

                {
                    label: 'Late',
                    data: weekdayLate
                },

                {
                    label: 'Absent',
                    data: weekdayAbsent
                }

            ]

        },

        options: {

            responsive: true,
            maintainAspectRatio: false,

            plugins: {

                legend: {
                    position: 'top'
                }

            },

            scales: {

                y: {
                    beginAtZero: true
                }

            }

        }

    });

}

/* =========================================================
   DEPARTMENT ANALYSIS
========================================================= */

const departmentCanvas = document.getElementById('departmentChart');

if (departmentCanvas) {

    new Chart(departmentCanvas, {

        type: 'bar',

        data: {

            labels: departmentLabels,

            datasets: [

                {
                    label: 'Late Records',
                    data: departmentLate
                },

                {
                    label: 'Absent Records',
                    data: departmentAbsent
                }

            ]

        },

        options: {

            responsive: true,
            maintainAspectRatio: false,

            plugins: {

                legend: {
                    position: 'top'
                }

            },

            scales: {

                y: {
                    beginAtZero: true
                }

            }

        }

    });

}

</script>

<!-- =====================================================
     ATTENDANCE RISK DISTRIBUTION CHART
===================================================== -->

<script>

const attendanceRiskLabels = [
    'Low Risk',
    'Moderate Risk',
    'High Risk',
    'Critical Risk'
];

const attendanceRiskData = [
    <?= (int)$riskSummary['Low'] ?>,
    <?= (int)$riskSummary['Moderate'] ?>,
    <?= (int)$riskSummary['High'] ?>,
    <?= (int)$riskSummary['Critical'] ?>
];

const attendanceRiskCanvas =
    document.getElementById('attendanceRiskChart');

if (attendanceRiskCanvas) {

    new Chart(attendanceRiskCanvas, {

        type: 'bar',

        data: {

            labels: attendanceRiskLabels,

            datasets: [{

                label: 'Number of Employees',

                data: attendanceRiskData,

                backgroundColor: [
                    '#198754',
                    '#0dcaf0',
                    '#ffc107',
                    '#dc3545'
                ],

                borderWidth: 1,

                borderRadius: 6

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            plugins: {

                legend: {

                    display: false

                },

                tooltip: {

                    callbacks: {

                        label: function(context) {

                            return context.parsed.y +
                                ' employee(s)';

                        }

                    }

                }

            },

            scales: {

                y: {

                    beginAtZero: true,

                    ticks: {

                        precision: 0

                    },

                    title: {

                        display: true,

                        text: 'Number of Employees'

                    }

                },

                x: {

                    title: {

                        display: true,

                        text: 'Attendance Risk Level'

                    }

                }

            }

        }

    });

}

</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
