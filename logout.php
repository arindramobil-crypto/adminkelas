<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth_check.php';

destroy_session();
header('Location: ' . base_url('login.php'));
exit;
