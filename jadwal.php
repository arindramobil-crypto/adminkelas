<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth_check.php';
require_once __DIR__ . '/includes/kbm_helper.php';

$user    = current_user();
$sekolah = require __DIR__ . '/config/sekolah.php';
$hariIni = kbm_hari_indonesia(date('Y-m-d'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Jadwal Pelajaran — <?= e($sekolah['nama_sekolah']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= e(base_url('assets/css/style.css?v=2')) ?>" rel="stylesheet">
<style>
  body { background: #f4f6fb; }
  .jadwal-navbar { background: linear-gradient(135deg, #0d6efd 0%, #1d4ed8 100%); }
  .day-card-today { border-top: 3px solid #0d6efd !important; }
  .slot-live { background: #fff9db; border-left: 4px solid #f59f00 !important; }
  @media print {
    .no-print { display: none !important; }
    body { background: #fff; }
    .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; break-inside: avoid; }
  }
</style>
</head>
<body>

<nav class="navbar jadwal-navbar text-white shadow-sm no-print">
  <div class="container py-1">
    <a class="navbar-brand text-white d-flex align-items-center gap-2 fw-bold" href="<?= e(base_url('jadwal.php')) ?>">
      <?php if (!empty($sekolah['logo'])): ?>
        <img src="<?= e(base_url('uploads/logo/' . $sekolah['logo'])) ?>" alt="Logo" style="height:34px;width:34px;object-fit:contain;background:#fff;border-radius:8px;padding:2px">
      <?php else: ?>
        <i class="bi bi-calendar-week fs-4"></i>
      <?php endif; ?>
      <div>
        <div class="lh-1" style="font-size:1rem"><?= e($sekolah['nama_sekolah']) ?></div>
        <div class="small text-white-50 fw-normal" style="font-size:.75rem">Portal Jadwal Pelajaran Siswa &amp; Guru</div>
      </div>
    </a>
    <div class="d-flex align-items-center gap-2">
      <button type="button" class="btn btn-light btn-sm" id="btnPrintJadwal">
        <i class="bi bi-printer me-1"></i> Cetak
      </button>
      <?php if ($user): ?>
        <a href="<?= e(base_url($user['role'] === 'admin' ? 'admin/index.php' : 'guru/index.php')) ?>" class="btn btn-outline-light btn-sm">
          <i class="bi bi-speedometer2 me-1"></i> Dashboard
        </a>
      <?php else: ?>
        <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline-light btn-sm">
          <i class="bi bi-box-arrow-in-right me-1"></i> Login Guru/Admin
        </a>
      <?php endif; ?>
    </div>
  </div>
</nav>

<main class="container py-4">
  <!-- Header Cetak -->
  <div class="d-none d-print-block text-center border-bottom border-dark pb-2 mb-3">
    <h4 class="fw-bold text-uppercase mb-0"><?= e($sekolah['nama_sekolah']) ?></h4>
    <div class="small">JADWAL PELAJARAN &mdash; <span id="printSubTitle">Semua Kelas</span></div>
  </div>

  <!-- Info Hari Ini + Filter -->
  <div class="card border-0 shadow-sm mb-3 no-print">
    <div class="card-body">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h5 class="mb-0 fw-bold"><i class="bi bi-calendar3 text-primary me-2"></i>Jadwal Pelajaran</h5>
          <div class="small text-muted">Hari ini: <strong><?= e($hariIni . ', ' . date('d/m/Y')) ?></strong> &bull; Pilih kelas untuk melihat jadwal mingguan Anda.</div>
        </div>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2" id="waliInfo">
          Pilih kelas untuk melihat Wali Kelas
        </span>
      </div>

      <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
          <label class="form-label small fw-semibold mb-1">Pilih Kelas</label>
          <select id="fltKelas" class="form-select">
            <option value="0">Memuat daftar kelas...</option>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label small fw-semibold mb-1">Filter Hari</label>
          <select id="fltHari" class="form-select">
            <option value="">Semua Hari (Senin–Sabtu)</option>
            <option value="Senin">Senin</option>
            <option value="Selasa">Selasa</option>
            <option value="Rabu">Rabu</option>
            <option value="Kamis">Kamis</option>
            <option value="Jumat">Jumat</option>
            <option value="Sabtu">Sabtu</option>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label small fw-semibold mb-1">Cari Mapel / Guru</label>
          <input type="search" id="fltCari" class="form-control" placeholder="Ketik nama mapel atau guru...">
        </div>
        <div class="col-12 col-md-2">
          <button type="button" class="btn btn-outline-primary w-100" id="btnHariIni">
            <i class="bi bi-clock me-1"></i> Hari Ini
          </button>
        </div>
      </div>
    </div>
  </div>

  <div id="alertBox" class="no-print"></div>
  <div id="jadwalContainer" class="row g-3">
    <div class="col-12 text-center text-muted py-5">Memuat jadwal pelajaran...</div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
window.JADWAL_VIEW_CFG = <?= json_encode([
  'api'       => base_url('api/jadwal_publik.php'),
  'mode'      => 'siswa',
  'guruId'    => 0,
  'hariIni'   => $hariIni,
  'createUrl' => '',
], JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= e(base_url('assets/js/jadwal_viewer.js')) ?>"></script>
</body>
</html>
