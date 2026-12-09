<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_guru();

$pdo = db();
$stWali = $pdo->prepare('SELECT id, nama_kelas FROM kelas WHERE wali_kelas_id = ? ORDER BY nama_kelas');
$stWali->execute([(int)$user['id']]);
$kelasBinaan = $stWali->fetchAll();

$pageTitle = 'Permasalahan Kelas Binaan';
$extraScripts = ['assets/js/permasalahan.js'];
$masalahMode = 'wali_kelas';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/permasalahan_view.php';
require __DIR__ . '/../includes/footer.php';
