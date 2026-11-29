<?php
require_once '../config/database.php';

$pageTitle = 'Payroll Processing';
$currentPage = 'payroll_processing_payroll';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   SECURITY / SESSION
========================================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$message = '';
$messageType = 'info';

$selectedPeriodId = (int)(
    $_GET['period_id']
    ?? $_POST['period_id']
    ?? 0
);

/* =========================================================
   HELPER FUNCTIONS
========================================================= */

function psproc_e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function psproc_money($value)
{
    return '₱' . number_format((float)$value, 2);
}

function psproc_get_period(mysqli $conn, int $periodId)
{
    $stmt = $conn->prepare("
        SELECT *
        FROM payroll_periods
        WHERE payroll_period_id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $periodId);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $result ?: null;
}

/* =========================================================
   GET CONTRIBUTION SETTINGS
========================================================= */

function psproc_get_setting(
    mysqli $conn,
    string $table,
    string $date
) {

    $allowedTables = [
        'philhealth_contribution_settings',
        'pagibig_contribution_settings'
    ];

    if (!in_array($table, $allowedTables, true)) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT *
        FROM `$table`
        WHERE status = 'Active'
          AND effective_date <= ?
        ORDER BY effective_date DESC
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('s', $date);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $result ?: null;
}

/* =========================================================
   GET SSS CONTRIBUTION
========================================================= */

function psproc_get_sss(
    mysqli $conn,
    float $salary,
    string $date
) {

    $stmt = $conn->prepare("
        SELECT *
        FROM sss_contribution_table
        WHERE status = 'Active'
          AND effective_date <= ?
          AND salary_range_from <= ?
          AND (
                salary_range_to IS NULL
                OR salary_range_to >= ?
              )
        ORDER BY effective_date DESC,
                 salary_range_from DESC
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param(
        'sdd',
        $date,
        $salary,
        $salary
    );

    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $result ?: null;
}

/* =========================================================
   GET ATTENDANCE
========================================================= */

function psproc_get_attendance(
    mysqli $conn,
    int $employeeId,
    string $startDate,
    string $endDate
) {

    $stmt = $conn->prepare("
        SELECT

            COUNT(
                CASE
                    WHEN attendance_status IN (
                        'Present',
                        'Late',
                        'Incomplete'
                    )
                    AND total_hours > 0
                    THEN 1
                END
            ) AS days_worked,

            COALESCE(SUM(total_hours), 0)
                AS hours_worked,

            COALESCE(SUM(overtime_hours), 0)
                AS overtime_hours,

            COALESCE(SUM(late_minutes), 0)
                AS late_minutes,

            COALESCE(SUM(undertime_minutes), 0)
                AS undertime_minutes,

            COUNT(
                CASE
                    WHEN attendance_status = 'Absent'
                    THEN 1
                END
            ) AS absent_days

        FROM attendance

        WHERE employee_id = ?
          AND attendance_date BETWEEN ? AND ?
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param(
        'iss',
        $employeeId,
        $startDate,
        $endDate
    );

    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $result ?: null;
}

/* =========================================================
   AUDIT LOG
========================================================= */

function psproc_log(mysqli $conn, string $description)
{
    if (function_exists('logActivity')) {

        try {

            logActivity(
                $_SESSION['user_id'] ?? null,
                'Create',
                'Payroll',
                null,
                $description
            );

        } catch (Throwable $e) {

            // Audit logging should not interrupt payroll generation.

        }
    }
}

/* =========================================================
   LOAD PAYROLL PERIODS
========================================================= */

$periods = [];

$periodResult = $conn->query("
    SELECT *
    FROM payroll_periods
    ORDER BY start_date DESC
");

if ($periodResult) {

    while ($row = $periodResult->fetch_assoc()) {
        $periods[] = $row;
    }
}

$selectedPeriod = $selectedPeriodId > 0
    ? psproc_get_period($conn, $selectedPeriodId)
    : null;

/* =========================================================
   GENERATE PAYROLL
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['generate_payroll'])
) {

    if (
        empty($_POST['csrf_token'])
        || !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        )
    ) {

        $message = 'Invalid security token. Please refresh the page.';
        $messageType = 'danger';

    } else {

        $periodId = (int)($_POST['period_id'] ?? 0);

        $period = psproc_get_period(
            $conn,
            $periodId
        );

        if (!$period) {

            $message = 'The selected payroll period could not be found.';
            $messageType = 'danger';

        } elseif (
            !in_array(
                $period['payroll_status'],
                ['Draft', 'Processing'],
                true
            )
        ) {

            $message =
                'Payroll generation is only allowed for Draft or Processing periods.';

            $messageType = 'danger';

        } else {

            $startDate = $period['start_date'];
            $endDate = $period['end_date'];

            $generatedCount = 0;
            $skippedCount = 0;

            $errors = [];

            $philhealthSettings = psproc_get_setting(
                $conn,
                'philhealth_contribution_settings',
                $endDate
            );

            $pagibigSettings = psproc_get_setting(
                $conn,
                'pagibig_contribution_settings',
                $endDate
            );

            $conn->begin_transaction();

            try {

                /* =========================================
                   LOAD ACTIVE EMPLOYEES
                ========================================= */

                $employeeResult = $conn->query("
                    SELECT
                        employee_id,
                        employee_code,
                        first_name,
                        middle_name,
                        last_name,
                        suffix,
                        salary_type,
                        basic_salary,
                        status

                    FROM employees

                    WHERE status = 'Active'

                    ORDER BY last_name, first_name
                ");

                if (!$employeeResult) {
                    throw new Exception(
                        'Unable to retrieve employees.'
                    );
                }

                /* =========================================
                   PREPARE PAYROLL INSERT
                ========================================= */

                $insertPayroll = $conn->prepare("
                    INSERT INTO payroll_records (
                        payroll_period_id,
                        employee_id,
                        salary_type,
                        basic_salary,
                        days_worked,
                        hours_worked,
                        overtime_hours,
                        late_minutes,
                        undertime_minutes,
                        gross_pay,
                        total_deductions,
                        net_pay,
                        payroll_status,
                        generated_by,
                        generated_at
                    )

                    VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        'Draft', ?, NOW()
                    )
                ");

                if (!$insertPayroll) {
                    throw new Exception(
                        'Unable to prepare payroll insertion.'
                    );
                }

                /* =========================================
                   PREPARE STATUTORY INSERT
                ========================================= */

                $insertStatutory = $conn->prepare("
                    INSERT INTO payroll_statutory_deductions (
                        payroll_id,
                        employee_id,
                        sss_employee_share,
                        sss_employer_share,
                        sss_employer_ec_share,
                        philhealth_employee_share,
                        philhealth_employer_share,
                        pagibig_employee_share,
                        pagibig_employer_share,
                        bir_withholding_tax,
                        total_employee_deductions,
                        total_employer_contributions
                    )

                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                if (!$insertStatutory) {
                    throw new Exception(
                        'Unable to prepare statutory deduction insertion.'
                    );
                }

                /* =========================================
                   PROCESS EMPLOYEES
                ========================================= */

                while ($employee = $employeeResult->fetch_assoc()) {

                    $employeeId = (int)$employee['employee_id'];

                    $salaryType = $employee['salary_type'];

                    $basicSalary = (float)$employee['basic_salary'];

                    /* =====================================
                       CHECK EXISTING PAYROLL
                    ===================================== */

                    $check = $conn->prepare("
                        SELECT payroll_id

                        FROM payroll_records

                        WHERE payroll_period_id = ?
                          AND employee_id = ?

                        LIMIT 1
                    ");

                    if (!$check) {
                        throw new Exception(
                            'Unable to check existing payroll.'
                        );
                    }

                    $check->bind_param(
                        'ii',
                        $periodId,
                        $employeeId
                    );

                    $check->execute();

                    $existing = $check
                        ->get_result()
                        ->fetch_assoc();

                    $check->close();

                    if ($existing) {
                        $skippedCount++;
                        continue;
                    }

                    /* =====================================
                       ATTENDANCE
                    ===================================== */

                    $attendance = psproc_get_attendance(
                        $conn,
                        $employeeId,
                        $startDate,
                        $endDate
                    );

                    if (!$attendance) {

                        throw new Exception(
                            'Unable to retrieve attendance for '
                            . $employee['employee_code']
                        );
                    }

                    $daysWorked = (float)$attendance['days_worked'];

                    $hoursWorked = (float)$attendance['hours_worked'];

                    $overtimeHours = (float)$attendance['overtime_hours'];

                    $lateMinutes = (int)$attendance['late_minutes'];

                    $undertimeMinutes =
                        (int)$attendance['undertime_minutes'];

                    $absentDays = (float)$attendance['absent_days'];

                    /* =====================================
                       BASIC PAY
                    ===================================== */

                    $basePay = 0;
                    $hourlyRate = 0;
                    $dailyRate = 0;

                    if ($salaryType === 'Monthly') {

                        /*
                        Semi-monthly basic salary.
                        */

                        $basePay = $basicSalary / 2;

                        /*
                        Preliminary hourly rate.
                        */

                        $dailyRate = $basicSalary / 26;

                        $hourlyRate = $dailyRate / 8;

                    } elseif ($salaryType === 'Daily') {

                        $dailyRate = $basicSalary;

                        $basePay = $dailyRate * $daysWorked;

                        $hourlyRate = $dailyRate / 8;

                    } elseif ($salaryType === 'Hourly') {

                        $hourlyRate = $basicSalary;

                        $basePay = $hourlyRate * $hoursWorked;

                    } else {

                        $skippedCount++;
                        continue;
                    }

                    /* =====================================
                       OVERTIME
                    ===================================== */

                    $overtimePay =
                        $overtimeHours
                        * $hourlyRate
                        * 1.25;

                    /* =====================================
                       GROSS PAY
                    ===================================== */

                    $grossPay = $basePay + $overtimePay;

                    /* =====================================
                       ATTENDANCE DEDUCTIONS
                    ===================================== */

                    $absenceDeduction = 0;

                    if ($salaryType === 'Monthly') {

                        $absenceDeduction =
                            $absentDays
                            * ($basicSalary / 26);
                    }

                    $lateDeduction =
                        ($lateMinutes / 60)
                        * $hourlyRate;

                    $undertimeDeduction =
                        ($undertimeMinutes / 60)
                        * $hourlyRate;

                    /* =====================================
                       SSS
                    ===================================== */

                    $sssEmployee = 0;
                    $sssEmployer = 0;
                    $sssEC = 0;

                    $sssSalaryBasis = $salaryType === 'Monthly'
                        ? $basicSalary
                        : $grossPay;

                    $sss = psproc_get_sss(
                        $conn,
                        $sssSalaryBasis,
                        $endDate
                    );

                    if ($sss) {

                        /*
                        Split monthly contribution
                        between two cutoffs.
                        */

                        $sssEmployee = round(
                            (float)(
                                $sss['employee_share'] ?? 0
                            ) / 2,
                            2
                        );

                        $sssEmployer = round(
                            (float)(
                                $sss['employer_share'] ?? 0
                            ) / 2,
                            2
                        );

                        $sssEC = round(
                            (float)(
                                $sss['employer_ec_share'] ?? 0
                            ) / 2,
                            2
                        );
                    }

                    /* =====================================
                       PHILHEALTH
                    ===================================== */

                    $philhealthEmployee = 0;
                    $philhealthEmployer = 0;

                    if ($philhealthSettings) {

                        $premiumRate = (float)$philhealthSettings[
                            'premium_rate'
                        ];

                        $employeeRate = (float)$philhealthSettings[
                            'employee_share_rate'
                        ];

                        $employerRate = (float)$philhealthSettings[
                            'employer_share_rate'
                        ];

                        $salaryBase = $salaryType === 'Monthly'
                            ? $basicSalary
                            : $grossPay;

                        /* Salary limits */

                        if (
                            $philhealthSettings[
                                'minimum_monthly_salary'
                            ] !== null
                        ) {

                            $salaryBase = max(
                                $salaryBase,
                                (float)$philhealthSettings[
                                    'minimum_monthly_salary'
                                ]
                            );
                        }

                        if (
                            $philhealthSettings[
                                'maximum_monthly_salary'
                            ] !== null
                        ) {

                            $salaryBase = min(
                                $salaryBase,
                                (float)$philhealthSettings[
                                    'maximum_monthly_salary'
                                ]
                            );
                        }

                        /* Monthly premium */

                        $philhealthTotal =
                            $salaryBase
                            * ($premiumRate / 100);

                        /* Contribution limits */

                        if (
                            $philhealthSettings[
                                'minimum_contribution'
                            ] !== null
                        ) {

                            $philhealthTotal = max(
                                $philhealthTotal,
                                (float)$philhealthSettings[
                                    'minimum_contribution'
                                ]
                            );
                        }

                        if (
                            $philhealthSettings[
                                'maximum_contribution'
                            ] !== null
                        ) {

                            $philhealthTotal = min(
                                $philhealthTotal,
                                (float)$philhealthSettings[
                                    'maximum_contribution'
                                ]
                            );
                        }

                        /* Monthly employee and employer shares */

                        $philhealthEmployeeMonthly =
                            $salaryBase
                            * ($employeeRate / 100);

                        $philhealthEmployerMonthly =
                            $salaryBase
                            * ($employerRate / 100);

                        /* Apply contribution caps proportionally */

                        if ($premiumRate > 0) {

                            $philhealthEmployeeMonthly =
                                $philhealthTotal
                                * ($employeeRate / $premiumRate);

                            $philhealthEmployerMonthly =
                                $philhealthTotal
                                * ($employerRate / $premiumRate);
                        }

                        /* Semi-monthly shares */

                        $philhealthEmployee = round(
                            $philhealthEmployeeMonthly / 2,
                            2
                        );

                        $philhealthEmployer = round(
                            $philhealthEmployerMonthly / 2,
                            2
                        );
                    }

                    /* =====================================
                       PAG-IBIG
                    ===================================== */

                    $pagibigEmployee = 0;
                    $pagibigEmployer = 0;

                    if ($pagibigSettings) {

                        $threshold = (float)$pagibigSettings[
                            'salary_threshold'
                        ];

                        $employeeBelow = (float)$pagibigSettings[
                            'employee_rate_below_threshold'
                        ];

                        $employeeAbove = (float)$pagibigSettings[
                            'employee_rate_above_threshold'
                        ];

                        $employerRate = (float)$pagibigSettings[
                            'employer_rate'
                        ];

                        $maxFundSalary = (float)$pagibigSettings[
                            'maximum_fund_salary'
                        ];

                        $pagibigBase = $salaryType === 'Monthly'
                            ? $basicSalary
                            : $grossPay;

                        if (
                            $maxFundSalary > 0
                            && $pagibigBase > $maxFundSalary
                        ) {

                            $pagibigBase = $maxFundSalary;
                        }

                        $employeeRate = $pagibigBase <= $threshold
                            ? $employeeBelow
                            : $employeeAbove;

                        /* Semi-monthly employee share */

                        $pagibigEmployee = round(
                            ($pagibigBase * $employeeRate) / 2,
                            2
                        );

                        /* Semi-monthly employer share */

                        $pagibigEmployer = round(
                            ($pagibigBase * $employerRate) / 2,
                            2
                        );
                    }

                    /* =====================================
                       BIR WITHHOLDING TAX
                    ===================================== */

                    $withholdingTax = 0;

                    /*
                    Taxable compensation:
                    Gross pay less mandatory employee contributions.
                    */

                    $taxableCompensation = max(
                        0,
                        $grossPay
                        - $sssEmployee
                        - $philhealthEmployee
                        - $pagibigEmployee
                    );

                    /* Retrieve semi-monthly tax bracket */

                    $taxStmt = $conn->prepare("
                        SELECT *
                        FROM bir_tax_tables
                        WHERE status = 'Active'
                          AND tax_period = 'Semi-Monthly'
                          AND effective_date <= ?
                          AND compensation_from <= ?
                          AND (
                                compensation_to IS NULL
                                OR compensation_to >= ?
                              )
                        ORDER BY effective_date DESC,
                                 compensation_from DESC
                        LIMIT 1
                    ");

                    if ($taxStmt) {

                        $taxStmt->bind_param(
                            'sdd',
                            $endDate,
                            $taxableCompensation,
                            $taxableCompensation
                        );

                        $taxStmt->execute();

                        $taxBracket = $taxStmt
                            ->get_result()
                            ->fetch_assoc();

                        $taxStmt->close();

                        if ($taxBracket) {

                            $baseTax = (float)$taxBracket[
                                'base_tax'
                            ];

                            $excessRate = (float)$taxBracket[
                                'excess_rate'
                            ];

                            $excessOver = (float)$taxBracket[
                                'excess_over'
                            ];

                            $excessAmount = max(
                                0,
                                $taxableCompensation
                                - $excessOver
                            );

                            $withholdingTax = round(
                                $baseTax
                                + ($excessAmount * $excessRate),
                                2
                            );
                        }
                    }

                    /* =====================================
                       TOTAL EMPLOYEE DEDUCTIONS
                    ===================================== */

                    $totalEmployeeDeductions =

                        $sssEmployee
                        + $philhealthEmployee
                        + $pagibigEmployee
                        + $withholdingTax
                        + $absenceDeduction
                        + $lateDeduction
                        + $undertimeDeduction;

                    /* =====================================
                       TOTAL EMPLOYER CONTRIBUTIONS
                    ===================================== */

                    $totalEmployerContributions =

                        $sssEmployer
                        + $sssEC
                        + $philhealthEmployer
                        + $pagibigEmployer;

                    /* =====================================
                       NET PAY
                    ===================================== */

                    $netPay = max(
                        0,
                        $grossPay - $totalEmployeeDeductions
                    );

                    /* =====================================
                       INSERT PAYROLL RECORD
                    ===================================== */

                    $generatedBy = (int)(
                        $_SESSION['user_id'] ?? 0
                    );

                    $insertPayroll->bind_param(
                        'iisddddiidddi',
                        $periodId,
                        $employeeId,
                        $salaryType,
                        $basicSalary,
                        $daysWorked,
                        $hoursWorked,
                        $overtimeHours,
                        $lateMinutes,
                        $undertimeMinutes,
                        $grossPay,
                        $totalEmployeeDeductions,
                        $netPay,
                        $generatedBy
                    );

                    if (!$insertPayroll->execute()) {

                        throw new Exception(
                            'Payroll insertion failed: '
                            . $insertPayroll->error
                        );
                    }

                    $payrollId = $insertPayroll->insert_id;

                    /* =====================================
                       INSERT STATUTORY RECORD
                    ===================================== */

                    $insertStatutory->bind_param(
                        'iidddddddddd',
                        $payrollId,
                        $employeeId,
                        $sssEmployee,
                        $sssEmployer,
                        $sssEC,
                        $philhealthEmployee,
                        $philhealthEmployer,
                        $pagibigEmployee,
                        $pagibigEmployer,
                        $withholdingTax,
                        $totalEmployeeDeductions,
                        $totalEmployerContributions
                    );

                    if (!$insertStatutory->execute()) {

                        throw new Exception(
                            'Statutory insertion failed: '
                            . $insertStatutory->error
                        );
                    }

                    $generatedCount++;
                }

                /* =====================================
                   UPDATE PAYROLL PERIOD
                ===================================== */

                $updatePeriod = $conn->prepare("
                    UPDATE payroll_periods
                    SET payroll_status = 'Processing'
                    WHERE payroll_period_id = ?
                ");

                if (!$updatePeriod) {

                    throw new Exception(
                        'Unable to update payroll period.'
                    );
                }

                $updatePeriod->bind_param(
                    'i',
                    $periodId
                );

                $updatePeriod->execute();
                $updatePeriod->close();

                $insertPayroll->close();
                $insertStatutory->close();

                $conn->commit();

                /* =====================================
                   SUCCESS MESSAGE
                ===================================== */

                $message =
                    "Payroll generation completed. "
                    . "Generated: {$generatedCount} employee(s). "
                    . "Skipped: {$skippedCount} employee(s).";

                if (!$philhealthSettings) {

                    $message .=
                        ' PhilHealth settings were not found.';
                }

                if (!$pagibigSettings) {

                    $message .=
                        ' Pag-IBIG settings were not found.';
                }

                $message .=
                    ' BIR withholding tax was calculated using the configured semi-monthly tax brackets.';

                $messageType = 'success';

                psproc_log(
                    $conn,
                    'Generated payroll for '
                    . $period['period_name']
                );

                $selectedPeriodId = $periodId;

                $selectedPeriod = psproc_get_period(
                    $conn,
                    $periodId
                );

            } catch (Throwable $e) {

                $conn->rollback();

                $message =
                    'Payroll generation failed: '
                    . $e->getMessage();

                $messageType = 'danger';
            }
        }
    }
}

/* =========================================================
   LOAD GENERATED PAYROLL RECORDS
========================================================= */

$payrollList = [];

if ($selectedPeriod) {

    $stmt = $conn->prepare("
        SELECT
            pr.*,

            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.suffix,

            psd.sss_employee_share,
            psd.sss_employer_share,
            psd.sss_employer_ec_share,

            psd.philhealth_employee_share,
            psd.philhealth_employer_share,

            psd.pagibig_employee_share,
            psd.pagibig_employer_share,

            psd.bir_withholding_tax,

            psd.total_employee_deductions
                AS statutory_employee_deductions,

            psd.total_employer_contributions

        FROM payroll_records pr

        INNER JOIN employees e
            ON e.employee_id = pr.employee_id

        LEFT JOIN payroll_statutory_deductions psd
            ON psd.payroll_id = pr.payroll_id

        WHERE pr.payroll_period_id = ?

        ORDER BY e.last_name, e.first_name
    ");

    if ($stmt) {

        $stmt->bind_param(
            'i',
            $selectedPeriodId
        );

        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            // Retrieve absent days within the selected payroll period
            $attendanceStmt = $conn->prepare("
                SELECT
                    COUNT(
                        CASE
                            WHEN attendance_status = 'Absent'
                            THEN 1
                        END
                    ) AS absent_days
                FROM attendance
                WHERE employee_id = ?
                AND attendance_date BETWEEN ? AND ?
            ");

            $attendanceStmt->bind_param(
                'iss',
                $row['employee_id'],
                $selectedPeriod['start_date'],
                $selectedPeriod['end_date']
            );

            $attendanceStmt->execute();

            $attendanceData = $attendanceStmt
                ->get_result()
                ->fetch_assoc();

            $attendanceStmt->close();

            $absentDays = (float)(
                $attendanceData['absent_days'] ?? 0
            );

            // Calculate rates based on the employee's salary type
            $dailyRate = 0;
            $hourlyRate = 0;

            if ($row['salary_type'] === 'Monthly') {

                $dailyRate = (float)$row['basic_salary'] / 26;
                $hourlyRate = $dailyRate / 8;

            } elseif ($row['salary_type'] === 'Daily') {

                $dailyRate = (float)$row['basic_salary'];
                $hourlyRate = $dailyRate / 8;

            } elseif ($row['salary_type'] === 'Hourly') {

                $hourlyRate = (float)$row['basic_salary'];
            }

            // Absence deduction
            $absenceDeduction = 0;

            if ($row['salary_type'] === 'Monthly') {

                $absenceDeduction =
                    $absentDays * $dailyRate;
            }

            // Late deduction
            $lateDeduction = (
                (float)$row['late_minutes'] / 60
            ) * $hourlyRate;

            // Undertime deduction
            $undertimeDeduction = (
                (float)$row['undertime_minutes'] / 60
            ) * $hourlyRate;

            // Attach breakdown values to the payroll record
            $row['absent_days'] = $absentDays;
            $row['daily_rate'] = $dailyRate;
            $row['hourly_rate'] = $hourlyRate;

            $row['absence_deduction'] = $absenceDeduction;
            $row['late_deduction'] = $lateDeduction;
            $row['undertime_deduction'] = $undertimeDeduction;

            $payrollList[] = $row;
        }
        $stmt->close();
    }
}

/* =========================================================
   TOTALS
========================================================= */

$totalGross = 0;
$totalDeductions = 0;
$totalNet = 0;
$totalEmployerContributions = 0;

foreach ($payrollList as $row) {

    $totalGross += (float)$row['gross_pay'];

    $totalDeductions += (float)$row['total_deductions'];

    $totalNet += (float)$row['net_pay'];

    $totalEmployerContributions += (float)(
        $row['total_employer_contributions'] ?? 0
    );
}

/* =========================================================
   LOAD PAYROLL STAFF LAYOUT
========================================================= */

require_once 'includes/layout_header.php';
?>

<style>
.payroll-processing-card {
    border: 1px solid #e5eaf2;
    border-radius: 14px;
    box-shadow: 0 3px 10px rgba(15, 23, 42, .04);
}

.payroll-processing-stat {
    background: #fff;
    border: 1px solid #e5eaf2;
    border-radius: 12px;
    padding: 20px;
    height: 100%;
}

.payroll-processing-stat .stat-label {
    font-size: .85rem;
    color: #64748b;
}

.payroll-processing-stat .stat-value {
    font-size: 1.35rem;
    font-weight: 700;
    color: #16365c;
    margin-top: 6px;
}

.payroll-processing-table {
    min-width: 1100px;
}

.payroll-processing-table th {
    white-space: nowrap;
    background: #f8fafc;
    font-size: .85rem;
}

.payroll-processing-table td {
    vertical-align: middle;
    font-size: .88rem;
}

.payroll-processing-info {
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1e40af;
    border-radius: 10px;
    padding: 16px;
}

.payroll-processing-warning {
    background: #fff8e7;
    border: 1px solid #f5d58a;
    color: #7c5700;
    border-radius: 10px;
    padding: 16px;
}
</style>

<!-- =========================================================
     PAGE HEADER
========================================================= -->

<div class="mb-4">

    <h2 class="fw-bold mb-1">
        <i class="bi bi-calculator text-primary me-2"></i>
        Payroll Processing
    </h2>

    <p class="text-muted mb-0">
        Generate employee payroll based on attendance,
        statutory contributions, and configured withholding tax.
    </p>

</div>

<!-- =========================================================
     ALERTS
========================================================= -->

<?php if ($message !== ''): ?>

    <div class="alert alert-<?= psproc_e($messageType) ?> alert-dismissible fade show">

        <i class="bi bi-info-circle-fill me-2"></i>

        <?= psproc_e($message) ?>

        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert">
        </button>

    </div>

<?php endif; ?>

<!-- =========================================================
     COMPUTATION NOTICE
========================================================= -->

<div class="payroll-processing-info mb-4">

    <div class="d-flex gap-3">

        <i class="bi bi-info-circle-fill fs-4"></i>

        <div>

            <strong>Payroll Computation</strong>

            <p class="mb-0 mt-1">

                This module follows the same payroll generation
                computations as the Administrator payroll generator,
                including SSS, PhilHealth, Pag-IBIG, attendance
                deductions, and configured semi-monthly BIR tax brackets.

            </p>

        </div>

    </div>

</div>

<!-- =========================================================
     PAYROLL PERIOD SELECTOR
========================================================= -->

<div class="card payroll-processing-card mb-4">

    <div class="card-body p-4">

        <h5 class="fw-bold mb-3">

            <i class="bi bi-calendar-range text-primary me-2"></i>
            Select Payroll Period

        </h5>

        <form method="GET" class="row g-3 align-items-end">

            <div class="col-lg-9">

                <label class="form-label fw-semibold">
                    Payroll Period
                </label>

                <select
                    name="period_id"
                    class="form-select"
                    required>

                    <option value="">
                        -- Select Payroll Period --
                    </option>

                    <?php foreach ($periods as $periodOption): ?>

                        <option
                            value="<?= (int)$periodOption['payroll_period_id'] ?>"
                            <?= $selectedPeriodId === (int)$periodOption['payroll_period_id'] ? 'selected' : '' ?>>

                            <?= psproc_e($periodOption['period_name']) ?>

                            (
                            <?= psproc_e(
                                date(
                                    'M d, Y',
                                    strtotime($periodOption['start_date'])
                                )
                            ) ?>

                            -

                            <?= psproc_e(
                                date(
                                    'M d, Y',
                                    strtotime($periodOption['end_date'])
                                )
                            ) ?>
                            )

                            | <?= psproc_e($periodOption['payroll_status']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="col-lg-3">

                <button
                    type="submit"
                    class="btn btn-primary w-100">

                    <i class="bi bi-search me-2"></i>
                    Load Period

                </button>

            </div>

        </form>

    </div>

</div>

<?php if ($selectedPeriod): ?>

<!-- =========================================================
     SELECTED PERIOD
========================================================= -->

<div class="card payroll-processing-card mb-4">

    <div class="card-body p-4">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">

            <div>

                <h4 class="fw-bold mb-1">

                    <?= psproc_e($selectedPeriod['period_name']) ?>

                </h4>

                <p class="text-muted mb-0">
                    Selected payroll period
                </p>

            </div>

            <span class="badge bg-<?=

                $selectedPeriod['payroll_status'] === 'Draft'
                ? 'warning text-dark'
                : 'primary'

            ?> px-3 py-2">

                <?= psproc_e($selectedPeriod['payroll_status']) ?>

            </span>

        </div>

        <div class="row g-3">

            <div class="col-md-4">

                <div class="border rounded-3 p-3 h-100">

                    <div class="text-muted small mb-1">
                        Start Date
                    </div>

                    <h5 class="fw-bold mb-0">

                        <?= psproc_e(
                            date(
                                'F d, Y',
                                strtotime($selectedPeriod['start_date'])
                            )
                        ) ?>

                    </h5>

                </div>

            </div>

            <div class="col-md-4">

                <div class="border rounded-3 p-3 h-100">

                    <div class="text-muted small mb-1">
                        End Date
                    </div>

                    <h5 class="fw-bold mb-0">

                        <?= psproc_e(
                            date(
                                'F d, Y',
                                strtotime($selectedPeriod['end_date'])
                            )
                        ) ?>

                    </h5>

                </div>

            </div>

            <div class="col-md-4">

                <div class="border rounded-3 p-3 h-100">

                    <div class="text-muted small mb-1">
                        Payroll Status
                    </div>

                    <h5 class="fw-bold mb-0">

                        <?= psproc_e(
                            $selectedPeriod['payroll_status']
                        ) ?>

                    </h5>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- =========================================================
     GENERATE PAYROLL ACTION
========================================================= -->

<?php if (

    empty($payrollList)

    && in_array(
        $selectedPeriod['payroll_status'],
        ['Draft', 'Processing'],
        true
    )

): ?>

<div class="card payroll-processing-card mb-4">

    <div class="card-body p-4">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">

            <div>

                <h5 class="fw-bold mb-1">

                    <i class="bi bi-gear text-primary me-2"></i>
                    Generate Payroll

                </h5>

                <p class="text-muted mb-0">

                    Generate payroll records for active employees
                    using the selected payroll period.

                </p>

            </div>

            <button
                type="button"
                class="btn btn-primary btn-lg"
                data-bs-toggle="modal"
                data-bs-target="#generatePayrollModal">

                <i class="bi bi-calculator me-2"></i>
                Generate Payroll

            </button>

        </div>

    </div>

</div>

<!-- =========================================================
     GENERATION CONFIRMATION MODAL
========================================================= -->

<div
    class="modal fade"
    id="generatePayrollModal"
    tabindex="-1"
    aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content border-0 shadow">

            <div class="modal-header">

                <h5 class="modal-title fw-bold">

                    <i class="bi bi-calculator text-primary me-2"></i>
                    Confirm Payroll Generation

                </h5>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal">
                </button>

            </div>

            <div class="modal-body">

                <div class="text-center mb-3">

                    <i class="bi bi-exclamation-circle text-primary display-4"></i>

                </div>

                <p class="text-center">

                    Are you sure you want to generate payroll
                    for the selected payroll period?

                </p>

                <div class="alert alert-light border">

                    <div class="fw-semibold mb-1">

                        <?= psproc_e(
                            $selectedPeriod['period_name']
                        ) ?>

                    </div>

                    <small class="text-muted">

                        <?= psproc_e(
                            date(
                                'F d, Y',
                                strtotime($selectedPeriod['start_date'])
                            )
                        ) ?>

                        -

                        <?= psproc_e(
                            date(
                                'F d, Y',
                                strtotime($selectedPeriod['end_date'])
                            )
                        ) ?>

                    </small>

                </div>

                <div class="alert alert-info mb-0">

                    Payroll generation will calculate basic pay,
                    overtime, attendance deductions, statutory
                    contributions, and withholding tax based on
                    the configured semi-monthly tax tables.

                </div>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-secondary"
                    data-bs-dismiss="modal">

                    Cancel

                </button>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= psproc_e($csrfToken) ?>">

                    <input
                        type="hidden"
                        name="period_id"
                        value="<?= (int)$selectedPeriodId ?>">

                    <button
                        type="submit"
                        name="generate_payroll"
                        value="1"
                        class="btn btn-primary">

                        <i class="bi bi-calculator me-1"></i>
                        Confirm & Generate

                    </button>

                </form>

            </div>

        </div>

    </div>

</div>

<?php endif; ?>

<!-- =========================================================
     SUMMARY CARDS
========================================================= -->

<div class="row g-3 mb-4">

    <div class="col-md-6 col-xl-3">

        <div class="payroll-processing-stat">

            <div class="stat-label">
                Employees Generated
            </div>

            <div class="stat-value">
                <?= number_format(count($payrollList)) ?>
            </div>

        </div>

    </div>

    <div class="col-md-6 col-xl-3">

        <div class="payroll-processing-stat">

            <div class="stat-label">
                Total Gross Pay
            </div>

            <div class="stat-value text-success">
                <?= psproc_money($totalGross) ?>
            </div>

        </div>

    </div>

    <div class="col-md-6 col-xl-3">

        <div class="payroll-processing-stat">

            <div class="stat-label">
                Total Deductions
            </div>

            <div class="stat-value text-danger">
                <?= psproc_money($totalDeductions) ?>
            </div>

        </div>

    </div>

    <div class="col-md-6 col-xl-3">

        <div class="payroll-processing-stat">

            <div class="stat-label">
                Total Net Pay
            </div>

            <div class="stat-value text-primary">
                <?= psproc_money($totalNet) ?>
            </div>

        </div>

    </div>

</div>

<!-- =========================================================
     GENERATED PAYROLL RECORDS
========================================================= -->

<div class="card payroll-processing-card mb-4">

    <div class="card-body p-0">

        <div class="p-4 border-bottom">

            <h5 class="fw-bold mb-1">

                <i class="bi bi-table text-primary me-2"></i>
                Generated Payroll Records

            </h5>

            <p class="text-muted mb-0">

                Payroll records generated for the selected period.

            </p>

        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle mb-0 payroll-processing-table">

                <thead>

                    <tr>

                        <th>Employee Code</th>
                        <th>Employee</th>
                        <th>Salary Type</th>
                        <th>Basic Salary</th>
                        <th>Days</th>
                        <th>Hours</th>
                        <th>Gross Pay</th>
                        <th>Deductions</th>
                        <th>Net Pay</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (empty($payrollList)): ?>

                        <tr>

                            <td colspan="11" class="text-center py-5">

                                <i class="bi bi-inbox fs-1 text-muted"></i>

                                <p class="text-muted mt-2 mb-0">

                                    No payroll records generated
                                    for this period.

                                </p>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($payrollList as $row): ?>

                            <tr>

                                <td class="fw-semibold">

                                    <?= psproc_e(
                                        $row['employee_code']
                                    ) ?>

                                </td>

                                <td>

                                    <?= psproc_e(
                                        trim(
                                            $row['first_name']
                                            . ' '
                                            . ($row['middle_name'] ?? '')
                                            . ' '
                                            . $row['last_name']
                                            . ' '
                                            . ($row['suffix'] ?? '')
                                        )
                                    ) ?>

                                </td>

                                <td>

                                    <span class="badge bg-light text-dark border">

                                        <?= psproc_e(
                                            $row['salary_type']
                                        ) ?>

                                    </span>

                                </td>

                                <td>

                                    <?= psproc_money(
                                        $row['basic_salary']
                                    ) ?>

                                </td>

                                <td>

                                    <?= number_format(
                                        (float)$row['days_worked'],
                                        2
                                    ) ?>

                                </td>

                                <td>

                                    <?= number_format(
                                        (float)$row['hours_worked'],
                                        2
                                    ) ?>

                                </td>

                                <td class="fw-semibold text-success">

                                    <?= psproc_money(
                                        $row['gross_pay']
                                    ) ?>

                                </td>

                                <td>

                                    <?= psproc_money(
                                        $row['total_deductions']
                                    ) ?>

                                </td>

                                <td class="fw-semibold text-primary">

                                    <?= psproc_money(
                                        $row['net_pay']
                                    ) ?>

                                </td>

                                <td>
                                    <span class="badge bg-secondary">
                                        <?= psproc_e(
                                            $row['payroll_status']
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#payrollBreakdownModal<?= (int)$row['payroll_id'] ?>">

                                        <i class="bi bi-eye me-1"></i>
                                        View

                                    </button>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

                <?php if (!empty($payrollList)): ?>

                    <tfoot class="table-light">

                        <tr class="fw-bold">

                            <td colspan="6" class="text-end">
                                TOTAL
                            </td>

                            <td class="text-success">

                                <?= psproc_money(
                                    $totalGross
                                ) ?>

                            </td>

                            <td>

                                <?= psproc_money(
                                    $totalDeductions
                                ) ?>

                            </td>

                            <td class="text-primary">

                                <?= psproc_money(
                                    $totalNet
                                ) ?>

                            </td>

                            <td></td>
                            <td></td>


                        </tr>

                    </tfoot>

                <?php endif; ?>

            </table>

        </div>

    </div>

</div>

<!-- =========================================================
     EMPLOYEE PAYROLL BREAKDOWN MODALS
========================================================= -->

<?php foreach ($payrollList as $row): ?>

    <?php
        $employeeFullName = trim(
            $row['first_name']
            . ' '
            . ($row['middle_name'] ?? '')
            . ' '
            . $row['last_name']
            . ' '
            . ($row['suffix'] ?? '')
        );
    ?>

    <div
        class="modal fade"
        id="payrollBreakdownModal<?= (int)$row['payroll_id'] ?>"
        tabindex="-1"
        aria-hidden="true">

        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">

            <div class="modal-content border-0 shadow">

                <!-- HEADER -->

                <div class="modal-header bg-primary text-white">

                    <div>

                        <h5 class="modal-title fw-bold mb-1">
                            <i class="bi bi-receipt me-2"></i>
                            Payroll Breakdown
                        </h5>

                        <small>
                            Employee payroll computation details
                        </small>

                    </div>

                    <button
                        type="button"
                        class="btn-close btn-close-white"
                        data-bs-dismiss="modal">
                    </button>

                </div>

                <!-- BODY -->

                <div class="modal-body p-4">

                    <!-- EMPLOYEE INFORMATION -->

                    <div class="border rounded-3 p-3 mb-4">

                        <div class="row g-3">

                            <div class="col-md-6">

                                <div class="text-muted small">
                                    Employee Name
                                </div>

                                <div class="fw-bold">
                                    <?= psproc_e($employeeFullName) ?>
                                </div>

                            </div>

                            <div class="col-md-6">

                                <div class="text-muted small">
                                    Employee Code
                                </div>

                                <div class="fw-bold">
                                    <?= psproc_e($row['employee_code']) ?>
                                </div>

                            </div>

                            <div class="col-md-6">

                                <div class="text-muted small">
                                    Salary Type
                                </div>

                                <div class="fw-semibold">
                                    <?= psproc_e($row['salary_type']) ?>
                                </div>

                            </div>

                            <div class="col-md-6">

                                <div class="text-muted small">
                                    Payroll Status
                                </div>

                                <span class="badge bg-secondary">
                                    <?= psproc_e($row['payroll_status']) ?>
                                </span>

                            </div>

                        </div>

                    </div>

                    <!-- PAYROLL PERIOD -->

                    <div class="mb-4">

                        <h6 class="fw-bold mb-2">
                            <i class="bi bi-calendar-range text-primary me-2"></i>
                            Payroll Period
                        </h6>

                        <div class="border rounded-3 p-3">

                            <div class="fw-semibold">

                                <?= psproc_e(
                                    $selectedPeriod['period_name']
                                ) ?>

                            </div>

                            <small class="text-muted">

                                <?= psproc_e(
                                    date(
                                        'F d, Y',
                                        strtotime(
                                            $selectedPeriod['start_date']
                                        )
                                    )
                                ) ?>

                                -

                                <?= psproc_e(
                                    date(
                                        'F d, Y',
                                        strtotime(
                                            $selectedPeriod['end_date']
                                        )
                                    )
                                ) ?>

                            </small>

                        </div>

                    </div>

                    <!-- ATTENDANCE SUMMARY -->

                    <h6 class="fw-bold mb-3">

                        <i class="bi bi-clock-history text-primary me-2"></i>
                        Attendance Summary

                    </h6>

                    <div class="table-responsive mb-4">

                        <table class="table table-bordered align-middle">

                            <tbody>

                                <tr>

                                    <th class="bg-light">
                                        Days Worked
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['days_worked'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Hours Worked
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['hours_worked'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Overtime Hours
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['overtime_hours'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Late Minutes
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['late_minutes']
                                        ) ?>
                                        minutes
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Undertime Minutes
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['undertime_minutes']
                                        ) ?>
                                        minutes
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Absent Days
                                    </th>

                                    <td>
                                        <?= number_format(
                                            (float)$row['absent_days'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- EARNINGS -->

                    <h6 class="fw-bold mb-3">

                        <i class="bi bi-cash-stack text-success me-2"></i>
                        Earnings

                    </h6>

                    <div class="table-responsive mb-4">

                        <table class="table table-bordered align-middle">

                            <tbody>

                                <tr>

                                    <th class="bg-light">
                                        Basic Salary
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['basic_salary']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Gross Pay
                                    </th>

                                    <td class="text-end fw-bold text-success">
                                        <?= psproc_money(
                                            $row['gross_pay']
                                        ) ?>
                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- DEDUCTIONS -->

                    <h6 class="fw-bold mb-3">

                        <i class="bi bi-dash-circle text-danger me-2"></i>
                        Employee Deduction Breakdown

                    </h6>

                    <div class="table-responsive mb-4">

                        <table class="table table-bordered align-middle">

                            <tbody>

                                <tr>

                                    <th class="bg-light">
                                        SSS Employee Share
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['sss_employee_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        PhilHealth Employee Share
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['philhealth_employee_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Pag-IBIG Employee Share
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['pagibig_employee_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        BIR Withholding Tax
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['bir_withholding_tax'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Absence Deduction
                                    </th>

                                    <td class="text-end text-danger">
                                        <?= psproc_money(
                                            $row['absence_deduction']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Late Deduction
                                    </th>

                                    <td class="text-end text-danger">
                                        <?= psproc_money(
                                            $row['late_deduction']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Undertime Deduction
                                    </th>

                                    <td class="text-end text-danger">
                                        <?= psproc_money(
                                            $row['undertime_deduction']
                                        ) ?>
                                    </td>

                                </tr>

                                <tr class="table-danger">

                                    <th>
                                        <strong>Total Employee Deductions</strong>
                                    </th>

                                    <td class="text-end fw-bold">

                                        <?= psproc_money(
                                            $row['total_deductions']
                                        ) ?>

                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- EMPLOYER CONTRIBUTIONS -->

                    <h6 class="fw-bold mb-3">

                        <i class="bi bi-building text-primary me-2"></i>
                        Employer Contributions
                        <small class="text-muted fw-normal">
                            (Not deducted from employee net pay)
                        </small>

                    </h6>

                    <div class="table-responsive mb-4">

                        <table class="table table-bordered align-middle">

                            <tbody>

                                <tr>

                                    <th class="bg-light">
                                        SSS Employer Share
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['sss_employer_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        SSS EC Employer Share
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['sss_employer_ec_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        PhilHealth Employer Share
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['philhealth_employer_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr>

                                    <th class="bg-light">
                                        Pag-IBIG Employer Share
                                    </th>

                                    <td class="text-end">
                                        <?= psproc_money(
                                            $row['pagibig_employer_share'] ?? 0
                                        ) ?>
                                    </td>

                                </tr>

                                <tr class="table-primary">

                                    <th>
                                        <strong>Total Employer Contributions</strong>
                                    </th>

                                    <td class="text-end fw-bold">

                                        <?= psproc_money(
                                            $row['total_employer_contributions'] ?? 0
                                        ) ?>

                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <!-- NET PAY SUMMARY -->

                    <div class="rounded-3 border border-primary p-3">

                        <div class="d-flex justify-content-between mb-2">

                            <span class="fw-semibold">
                                Gross Pay
                            </span>

                            <span>
                                <?= psproc_money(
                                    $row['gross_pay']
                                ) ?>
                            </span>

                        </div>

                        <div class="d-flex justify-content-between mb-2">

                            <span class="fw-semibold text-danger">
                                Total Deductions
                            </span>

                            <span class="text-danger">
                                - <?= psproc_money(
                                    $row['total_deductions']
                                ) ?>
                            </span>

                        </div>

                        <hr>

                        <div class="d-flex justify-content-between align-items-center">

                            <span class="fw-bold fs-5">
                                NET PAY
                            </span>

                            <span class="fw-bold fs-4 text-primary">

                                <?= psproc_money(
                                    $row['net_pay']
                                ) ?>

                            </span>

                        </div>

                    </div>

                </div>

                <!-- FOOTER -->

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                        <i class="bi bi-x-lg me-1"></i>
                        Close

                    </button>

                </div>

            </div>

        </div>

    </div>

<?php endforeach; ?>

<!-- =========================================================
     COMPUTATION NOTES
========================================================= -->

<div class="card payroll-processing-card mb-4">

    <div class="card-body p-4">

        <h5 class="fw-bold mb-3">

            <i class="bi bi-info-circle text-primary me-2"></i>
            Payroll Computation Notes

        </h5>

        <ul class="mb-0">

            <li>
                Attendance records are retrieved using the
                selected payroll period's start and end dates.
            </li>

            <li>
                Existing payroll records are not duplicated.
            </li>

            <li>
                Monthly employees receive half of their monthly
                basic salary for the semi-monthly cutoff.
            </li>

            <li>
                Daily employees are computed using recorded
                qualifying attendance days.
            </li>

            <li>
                Hourly employees are computed using recorded
                attendance hours.
            </li>

            <li>
                Overtime uses the same preliminary 1.25 multiplier
                as the Administrator payroll generator.
            </li>

            <li>
                Monthly absence deductions use monthly salary
                divided by 26.
            </li>

            <li>
                Late and undertime deductions use the computed
                hourly rate.
            </li>

            <li>
                SSS contributions are retrieved from the configured
                SSS contribution table.
            </li>

            <li>
                PhilHealth and Pag-IBIG contributions are retrieved
                from the applicable active contribution settings.
            </li>

            <li>
                Employer contributions are recorded separately
                from employee deductions.
            </li>

            <li>
                BIR withholding tax uses the configured
                semi-monthly tax table.
            </li>

            <li>
                Generated payroll records are initially saved
                as Draft.
            </li>

        </ul>

    </div>

</div>

<?php endif; ?>

<?php require_once 'includes/layout_footer.php'; ?>