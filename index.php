<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth_check.php';

if ($u = current_user()) {
    header('Location: ' . base_url(role_home_url((string)$u['role'])));
    exit;
}

header('Location: ' . base_url('login.php'));
exit;
