<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['admin', 'kurikulum', 'kepsek']);
$pageTitle = 'Monitoring Presensi Guru';
$useDataTables = true;
$extraScripts = ['assets/js/monitoring_guru.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
  <div>
    <h4 class="mb-0">Monitoring Presensi Guru</h4>
    <div class="text-muted small">Pantau kehadiran harian maupun rekapitulasi bulanan seluruh guru.</div>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-success btn-sm" id="btnExport">
      <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV Bulanan
    </button>
    <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
      <i class="bi bi-printer me-1"></i> Cetak / PDF
    </button>
  </div>
</div>

<div class="d-none d-print-block mb-3 border-bottom pb-2">
  <h4 class="mb-0">Rekapitulasi Kehadiran Guru</h4>
  <div class="small text-muted" id="printSub"></div>
</div>

<div id="alertBox" class="no-print"></div>

<!-- Filter -->
<div class="card shadow-sm mb-3 no-print">
  <div class="card-body py-2">
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1">Mode Filter</label>
        <select id="fltMode" class="form-select form-select-sm">
          <option value="tanggal">Per Tanggal</option>
          <option value="bulan">Per Bulan</option>
        </select>
      </div>
      <div class="col-6 col-md-3" id="wrapTanggal">
        <label class="form-label small mb-1">Tanggal</label>
        <input type="date" id="fltTanggal" class="form-control form-control-sm" value="<?= e(date('Y-m-d')) ?>">
      </div>
      <div class="col-6 col-md-3 d-none" id="wrapBulan">
        <label class="form-label small mb-1">Bulan</label>
        <input type="month" id="fltBulan" class="form-control form-control-sm" value="<?= e(date('Y-m')) ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1">Status</label>
        <select id="fltStatus" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <option value="Hadir">Hadir</option>
          <option value="Izin">Izin</option>
          <option value="Sakit">Sakit</option>
          <option value="Dinas Luar">Dinas Luar</option>
          <option value="Belum Absen">Belum Absen</option>
        </select>
      </div>
      <div class="col-auto">
        <button class="btn btn-primary btn-sm" id="btnTampil">
          <i class="bi bi-search me-1"></i> Tampilkan
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Kartu Ringkasan -->
<div class="row g-2 mb-3" id="statCards"></div>

<!-- Panel Harian -->
<div id="panelHarian">
  <div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Kehadiran Guru Harian</div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="tblHarian">
          <thead class="table-light">
            <tr>
              <th style="width:40px">#</th>
              <th>NIP/NIS</th>
              <th>Nama Guru</th>
              <th>Status</th>
              <th>Jam Masuk</th>
              <th>Jam Pulang</th>
              <th>Lokasi GPS</th>
              <th>Keterangan</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Panel Bulanan -->
<div id="panelBulanan" class="d-none">
  <div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Rekapitulasi Bulanan per Guru</div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="tblBulanSum">
          <thead class="table-light">
            <tr>
              <th style="width:40px">#</th>
              <th>NIP/NIS</th>
              <th>Nama Guru</th>
              <th>Hadir</th>
              <th>Izin</th>
              <th>Sakit</th>
              <th>Dinas Luar</th>
              <th>Total Tercatat</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Detail Presensi Bulanan</div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="tblBulanDet">
          <thead class="table-light">
            <tr>
              <th>Tanggal</th>
              <th>Nama Guru</th>
              <th>Status</th>
              <th>Masuk</th>
              <th>Pulang</th>
              <th>Lokasi GPS</th>
              <th>Keterangan</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
window.MON_CFG = {
  api: <?= json_encode(base_url('api/presensi_guru.php')) ?>,
  exportApi: <?= json_encode(base_url('api/laporan.php')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
