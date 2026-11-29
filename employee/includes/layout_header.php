
<?php
// employee/includes/layout_header.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Employee authentication check
if (!isset($_SESSION['employee_id'])) {
    header("Location: ../login.php");
    exit;
}

$pageTitle = $pageTitle ?? 'Employee Portal';
$currentPage = $currentPage ?? '';

$employeeName = $_SESSION['employee_name'] ?? $_SESSION['name'] ?? 'Employee';
$employeePhoto = $_SESSION['profile_photo'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> | MPMPC Employee Portal</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <!-- Shared Employee UI -->
    <style>
        :root {
            --employee-primary: #1e3a8a;
            --employee-primary-dark: #172554;
            --employee-primary-light: #eaf1ff;
            --employee-sidebar-width: 260px;
            --employee-bg: #f5f7fb;
            --employee-text: #1f2937;
            --employee-muted: #6b7280;
            --employee-border: #e5e7eb;
            --employee-card-radius: 16px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--employee-bg);
            color: var(--employee-text);
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            font-size: 14px;
        }

        a {
            text-decoration: none;
        }

        .employee-layout {
            min-height: 100vh;
        }

        .employee-sidebar {
            position: fixed;
            left: 0;
            top: 0;
            bottom: 0;
            width: var(--employee-sidebar-width);
            background: #ffffff;
            border-right: 1px solid var(--employee-border);
            display: flex;
            flex-direction: column;
            z-index: 1040;
            transition: transform .25s ease;
            overflow-y: auto;
        }

        .employee-sidebar-brand {
            height: 78px;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 22px;
            border-bottom: 1px solid var(--employee-border);
        }

        .employee-brand-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: var(--employee-primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .employee-brand-text {
            display: flex;
            flex-direction: column;
        }

        .employee-brand-text strong {
            font-size: 16px;
            color: var(--employee-primary-dark);
            letter-spacing: .3px;
        }

        .employee-brand-text span {
            font-size: 11px;
            color: var(--employee-muted);
        }

        .employee-sidebar-section-label {
            padding: 22px 22px 10px;
            color: #9ca3af;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .employee-sidebar-nav {
            padding: 0 12px;
        }

        .employee-nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 14px;
            margin-bottom: 5px;
            border-radius: 10px;
            color: #4b5563;
            font-weight: 500;
            transition: .2s;
        }

        .employee-nav-link i {
            font-size: 17px;
            width: 22px;
            text-align: center;
        }

        .employee-nav-link:hover {
            background: #f3f6fc;
            color: var(--employee-primary);
        }

        .employee-nav-link.active {
            background: var(--employee-primary-light);
            color: var(--employee-primary);
            font-weight: 600;
        }

        .employee-sidebar-bottom {
            margin: auto 14px 18px;
            padding: 14px;
            background: #f8fafc;
            border: 1px solid var(--employee-border);
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .employee-sidebar-bottom-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #e0f2fe;
            color: #0369a1;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .employee-sidebar-bottom strong {
            display: block;
            font-size: 12px;
        }

        .employee-sidebar-bottom span {
            font-size: 11px;
            color: var(--employee-muted);
        }

        .employee-main {
            margin-left: var(--employee-sidebar-width);
            min-height: 100vh;
        }

        .employee-topbar {
            height: 78px;
            background: #fff;
            border-bottom: 1px solid var(--employee-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
            position: sticky;
            top: 0;
            z-index: 1020;
        }

        .employee-topbar-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .employee-page-heading {
            font-size: 17px;
            font-weight: 650;
            margin: 0;
            color: #111827;
        }

        .employee-topbar-right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .employee-user-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .employee-user-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: var(--employee-primary-light);
            color: var(--employee-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            font-weight: 700;
        }

        .employee-user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .employee-user-info-text strong {
            display: block;
            font-size: 13px;
        }

        .employee-user-info-text span {
            font-size: 11px;
            color: var(--employee-muted);
        }

        .employee-menu-toggle {
            border: 1px solid var(--employee-border);
            background: #fff;
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: none;
            align-items: center;
            justify-content: center;
            color: #374151;
        }

        .employee-content {
            padding: 28px 30px;
            max-width: 1800px;
            margin: 0 auto;
        }

        .employee-page-title {
            font-size: 24px;
            font-weight: 700;
            color: #111827;
            margin-bottom: 6px;
        }

        .employee-page-subtitle {
            color: var(--employee-muted);
            margin-bottom: 24px;
        }

        .employee-card {
            background: #fff;
            border: 1px solid var(--employee-border);
            border-radius: var(--employee-card-radius);
            box-shadow: 0 2px 8px rgba(15, 23, 42, .025);
        }

        .employee-card-header {
            padding: 18px 20px;
            border-bottom: 1px solid var(--employee-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .employee-card-header h5 {
            font-size: 15px;
            font-weight: 650;
            margin: 0;
        }

        .employee-card-body {
            padding: 20px;
        }

        .employee-stat-card {
            padding: 20px;
            height: 100%;
        }

        .employee-stat-label {
            color: var(--employee-muted);
            font-size: 12px;
            font-weight: 500;
            margin-bottom: 10px;
        }

        .employee-stat-value {
            font-size: 25px;
            font-weight: 700;
            color: #111827;
        }

        .employee-stat-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .employee-stat-icon.blue {
            background: #eaf1ff;
            color: #1d4ed8;
        }

        .employee-stat-icon.green {
            background: #e8f8ef;
            color: #15803d;
        }

        .employee-stat-icon.orange {
            background: #fff4e5;
            color: #c2410c;
        }

        .employee-stat-icon.purple {
            background: #f3e8ff;
            color: #7e22ce;
        }

        .employee-table {
            margin: 0;
        }

        .employee-table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .4px;
            padding: 13px 15px;
            border-bottom: 1px solid var(--employee-border);
            white-space: nowrap;
        }

        .employee-table tbody td {
            padding: 14px 15px;
            vertical-align: middle;
            border-color: #f1f5f9;
        }

        .employee-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .employee-badge-success {
            background: #dcfce7;
            color: #166534;
        }

        .employee-badge-warning {
            background: #fef3c7;
            color: #92400e;
        }

        .employee-badge-danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .employee-badge-info {
            background: #dbeafe;
            color: #1e40af;
        }

        .employee-badge-secondary {
            background: #f1f5f9;
            color: #475569;
        }

        .employee-btn-primary {
            background: var(--employee-primary);
            color: #fff;
            border: 1px solid var(--employee-primary);
            border-radius: 9px;
            padding: 9px 15px;
            font-size: 13px;
            font-weight: 600;
        }

        .employee-btn-primary:hover {
            background: var(--employee-primary-dark);
            color: white;
        }

        .employee-btn-outline {
            background: #fff;
            color: #374151;
            border: 1px solid var(--employee-border);
            border-radius: 9px;
            padding: 9px 15px;
            font-size: 13px;
            font-weight: 600;
        }

        .employee-empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--employee-muted);
        }

        .employee-empty-state i {
            font-size: 35px;
            display: block;
            margin-bottom: 12px;
            color: #cbd5e1;
        }

        .employee-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .45);
            z-index: 1035;
        }

        @media (max-width: 991px) {
            .employee-sidebar {
                transform: translateX(-100%);
            }

            .employee-sidebar.show {
                transform: translateX(0);
            }

            .employee-overlay.show {
                display: block;
            }

            .employee-main {
                margin-left: 0;
            }

            .employee-menu-toggle {
                display: flex;
            }

            .employee-topbar {
                padding: 0 20px;
            }

            .employee-content {
                padding: 24px 20px;
            }
        }

        @media (max-width: 576px) {
            .employee-topbar {
                height: 65px;
                padding: 0 14px;
            }

            .employee-content {
                padding: 20px 14px;
            }

            .employee-page-title {
                font-size: 21px;
            }

            .employee-user-info-text {
                display: none;
            }

            .employee-card-header,
            .employee-card-body {
                padding: 15px;
            }
        }

        .employee-logout-link {
            color: #dc2626 !important;
            margin-top: 8px;
        }

        .employee-logout-link:hover {
            background: #fef2f2 !important;
            color: #b91c1c !important;
        }

    </style>
</head>

<body>
<div class="employee-layout">

    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="employee-overlay" id="employeeOverlay"></div>

    <main class="employee-main">

        <header class="employee-topbar">
            <div class="employee-topbar-left">
                <button type="button" class="employee-menu-toggle" id="employeeMenuToggle"
                        aria-label="Toggle navigation">
                    <i class="bi bi-list"></i>
                </button>

                <h1 class="employee-page-heading">
                    <?= htmlspecialchars($pageTitle) ?>
                </h1>
            </div>

            <div class="employee-topbar-right">
                <div class="employee-user-info">
                    <div class="employee-user-avatar">
                        <?php if (!empty($employeePhoto)): ?>
                            <img src="../<?= htmlspecialchars($employeePhoto) ?>"
                                 alt="Employee Profile">
                        <?php else: ?>
                            <?= strtoupper(substr($employeeName, 0, 1)) ?>
                        <?php endif; ?>
                    </div>

                    <div class="employee-user-info-text">
                        <strong><?= htmlspecialchars($employeeName) ?></strong>
                        <span>Employee</span>
                    </div>
                </div>
            </div>
        </header>

        <div class="employee-content">
