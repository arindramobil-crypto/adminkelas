<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
header('Location: ' . base_url('laporan.php'));
exit;
