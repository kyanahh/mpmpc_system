
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$currentPage = 'reports';

$pageTitle = 'Reports';
$basePath = '../';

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
                    <i class="bi bi-file-earmark-bar-graph text-primary me-2"></i>
                    Reports
                </h2>

                <p class="text-muted mb-0">
                    Generate, view, and print management reports.
                </p>
            </div>
        </div>

        <!-- REPORT OVERVIEW -->
        <div class="row g-3 mb-4">

            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-primary bg-opacity-10 rounded p-3 me-3">
                                <i class="bi bi-wallet2 text-primary fs-3"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-1">Payroll Reports</h5>
                                <small class="text-muted">Payroll information</small>
                            </div>
                        </div>

                        <p class="text-muted small mb-3">
                            Review payroll summaries, payroll registers,
                            gross pay, deductions, and net pay.
                        </p>

                        <a href="reports_payroll.php"
                           class="btn btn-primary w-100">
                            <i class="bi bi-arrow-right-circle me-1"></i>
                            View Payroll Reports
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-success bg-opacity-10 rounded p-3 me-3">
                                <i class="bi bi-people text-success fs-3"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-1">Employee Reports</h5>
                                <small class="text-muted">Workforce information</small>
                            </div>
                        </div>

                        <p class="text-muted small mb-3">
                            View employee profiles, departments,
                            positions, and employment status.
                        </p>

                        <a href="reports_employees.php"
                           class="btn btn-success w-100">
                            <i class="bi bi-arrow-right-circle me-1"></i>
                            View Employee Reports
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-warning bg-opacity-10 rounded p-3 me-3">
                                <i class="bi bi-clock-history text-warning fs-3"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-1">Attendance Reports</h5>
                                <small class="text-muted">Attendance monitoring</small>
                            </div>
                        </div>

                        <p class="text-muted small mb-3">
                            Monitor attendance, hours worked, late arrivals,
                            absences, and undertime.
                        </p>

                        <a href="reports_attendance.php"
                           class="btn btn-warning w-100">
                            <i class="bi bi-arrow-right-circle me-1"></i>
                            View Attendance Reports
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-danger bg-opacity-10 rounded p-3 me-3">
                                <i class="bi bi-cash-stack text-danger fs-3"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-1">Deduction Reports</h5>
                                <small class="text-muted">Payroll deductions</small>
                            </div>
                        </div>

                        <p class="text-muted small mb-3">
                            Review employee deductions, withholding tax,
                            and other payroll deductions.
                        </p>

                        <a href="reports_deductions.php"
                           class="btn btn-danger w-100">
                            <i class="bi bi-arrow-right-circle me-1"></i>
                            View Deduction Reports
                        </a>
                    </div>
                </div>
            </div>

        </div>

        <!-- SECOND ROW -->
        <div class="row g-3">

            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">

                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-info bg-opacity-10 rounded p-3 me-3">
                                <i class="bi bi-bank text-info fs-3"></i>
                            </div>

                            <div>
                                <h5 class="fw-bold mb-1">
                                    Government Contributions
                                </h5>

                                <small class="text-muted">
                                    Statutory contribution reports
                                </small>
                            </div>
                        </div>

                        <p class="text-muted small mb-3">
                            Consolidate employee and employer contributions
                            for SSS, PhilHealth, and Pag-IBIG.
                        </p>

                        <a href="reports_contributions.php"
                           class="btn btn-info w-100">
                            <i class="bi bi-arrow-right-circle me-1"></i>
                            View Contribution Reports
                        </a>

                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">

                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-secondary bg-opacity-10 rounded p-3 me-3">
                                <i class="bi bi-graph-up-arrow text-secondary fs-3"></i>
                            </div>

                            <div>
                                <h5 class="fw-bold mb-1">
                                    Payroll Analytics Reports
                                </h5>

                                <small class="text-muted">
                                    Payroll trends and analysis
                                </small>
                            </div>
                        </div>

                        <p class="text-muted small mb-3">
                            Analyze payroll expenses, employee compensation,
                            and payroll trends across periods.
                        </p>

                        <a href="../analytics/index.php"
                           class="btn btn-secondary w-100">
                            <i class="bi bi-arrow-right-circle me-1"></i>
                            View Payroll Analytics
                        </a>

                    </div>
                </div>
            </div>

        </div>

    </div>
</div>


<?php include __DIR__ . '/../includes/footer.php'; ?>
