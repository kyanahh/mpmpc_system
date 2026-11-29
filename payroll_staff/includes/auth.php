<?php

require_once __DIR__ . '/../../includes/auth.php';

/* =====================================================
   PAYROLL STAFF ACCESS CONTROL
===================================================== */

requireLogin();

requireRole(['Payroll Staff']);

/* =====================================================
   PAYROLL STAFF PAGE DEFAULTS
===================================================== */

$basePath = '../';