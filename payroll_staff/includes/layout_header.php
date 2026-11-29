
<?php

/* =====================================================
   PAYROLL STAFF REUSABLE LAYOUT HEADER
===================================================== */

require_once __DIR__ . '/auth.php';

$pageTitle = $pageTitle ?? 'Payroll Staff';
$currentPage = $currentPage ?? '';

/* Load Payroll Staff document header */
require_once __DIR__ . '/header.php';

/* Load Payroll Staff sidebar */
require_once __DIR__ . '/sidebar.php';

?>

<div class="main-content">

    <!-- Payroll Staff Navbar -->
    <?php require_once __DIR__ . '/../../includes/navbar.php'; ?>

    <div class="content-area">
