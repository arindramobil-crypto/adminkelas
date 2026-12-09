<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['admin', 'kurikulum', 'kesiswaan', 'bk', 'sarpras', 'kepsek']);
$pageTitle = 'Permasalahan Kelas';
$extraScripts = ['assets/js/permasalahan.js'];
$masalahMode = 'admin';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/permasalahan_view.php';
require __DIR__ . '/../includes/footer.php';
