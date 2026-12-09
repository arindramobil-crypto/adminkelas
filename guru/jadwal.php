<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

$user    = require_guru();
$hariIni = kbm_hari_indonesia(date('Y-m-d'));

$pageTitle    = 'Jadwal Mengajar & Kelas';
$extraScripts = ['assets/js/jadwal_viewer.js'];
require __DIR__ . '/../includes/header.php';
?>
<style>
  .day-card-today { border-top: 3px solid #0d6efd !important; }
  .slot-live { background: #fff9db; border-left: 4px solid #f59f00 !important; }
  @media print {
    .no-print { display: none !important; }
    .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; break-inside: avoid; }
  }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
  <div>
    <h4 class="mb-0">Jadwal Mengajar &amp; Jadwal Kelas</h4>
    <div class="text-muted small">
      Hari ini: <strong><?= e($hariIni . ', ' . date('d/m/Y')) ?></strong> &bull; Lihat jadwal mengajar mingguan Anda atau jadwal seluruh kelas.
    </div>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(base_url('jadwal.php')) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-box-arrow-up-right me-1"></i> Tampilan Siswa
    </a>
    <button type="button" class="btn btn-outline-primary btn-sm" id="btnPrintJadwal">
      <i class="bi bi-printer me-1"></i> Cetak Jadwal
    </button>
  </div>
</div>

<!-- Switch Mode: Jadwal Mengajar Saya vs Jadwal Per Kelas -->
<ul class="nav nav-pills mb-3 bg-white p-1 rounded border no-print" id="guruJadwalTabs" style="max-width:440px">
  <li class="nav-item flex-fill text-center">
    <button type="button" class="nav-link active w-100 py-1" data-gmode="saya">
      <i class="bi bi-person-badge me-1"></i> Jadwal Mengajar Saya
    </button>
  </li>
  <li class="nav-item flex-fill text-center">
    <button type="button" class="nav-link w-100 py-1" data-gmode="kelas">
      <i class="bi bi-building me-1"></i> Jadwal Per Kelas
    </button>
  </li>
</ul>

<!-- Filter Bar -->
<div class="card shadow-sm mb-3 no-print">
  <div class="card-body py-2">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-4 d-none" id="wrapFltKelas">
        <label class="form-label small fw-semibold mb-1">Pilih Kelas</label>
        <select id="fltKelas" class="form-select form-select-sm"></select>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small fw-semibold mb-1">Filter Hari</label>
        <select id="fltHari" class="form-select form-select-sm">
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
        <label class="form-label small fw-semibold mb-1">Cari Mapel / Kelas</label>
        <input type="search" id="fltCari" class="form-control form-control-sm" placeholder="Ketik kata kunci...">
      </div>
      <div class="col-12 col-md-2">
        <button type="button" class="btn btn-outline-primary btn-sm w-100" id="btnHariIni">
          <i class="bi bi-clock me-1"></i> Hari Ini
        </button>
      </div>
    </div>
  </div>
</div>

<div id="alertBox" class="no-print"></div>
<div id="jadwalContainer" class="row g-3">
  <div class="col-12 text-center text-muted py-5">Memuat jadwal...</div>
</div>

<script>
window.JADWAL_VIEW_CFG = <?= json_encode([
  'api'       => base_url('api/jadwal_publik.php'),
  'mode'      => 'guru',
  'guruId'    => (int)$user['id'],
  'hariIni'   => $hariIni,
  'createUrl' => base_url('guru/jurnal_create.php'),
], JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
