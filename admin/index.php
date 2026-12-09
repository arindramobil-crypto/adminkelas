<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['admin', 'kurikulum', 'kesiswaan', 'bk', 'sarpras', 'kepsek']);
$pageTitle = 'Dashboard Operasional';
$extraScripts = ['assets/js/admin_dashboard.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Dashboard Operasional Sekolah</h4>
    <div class="text-muted small">
      <span id="infoTanggal">-</span> &bull; Pembaruan terakhir: <strong id="lastUpdated">-</strong>
    </div>
  </div>
  <div class="d-flex align-items-center gap-2">
    <span class="badge text-bg-light border text-muted"><i class="bi bi-arrow-repeat me-1"></i>Auto 60 dtk</span>
    <button class="btn btn-outline-primary btn-sm" id="btnRefresh">
      <i class="bi bi-arrow-clockwise me-1"></i> Segarkan
    </button>
  </div>
</div>

<div id="alertBox"></div>

<!-- Statistik Card Real-Time -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="card shadow-sm h-100 border-start border-4 border-success">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Guru Hadir Hari Ini</div>
            <div class="display-6 fw-bold text-success mt-1" id="stGuruHadir">0</div>
            <div class="small text-muted">dari <strong id="stTotalGuru">0</strong> total guru terdaftar</div>
          </div>
          <span class="badge bg-success-subtle text-success p-2 fs-4"><i class="bi bi-person-check"></i></span>
        </div>
        <div class="mt-2">
          <a href="<?= e(base_url('admin/monitoring_guru.php')) ?>" class="small text-decoration-none">Lihat monitoring guru &rarr;</a>
        </div>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card shadow-sm h-100 border-start border-4 border-primary">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Jurnal KBM Terisi Hari Ini</div>
            <div class="display-6 fw-bold text-primary mt-1">
              <span id="stJadwalTerisi">0</span><span class="fs-4 text-muted fw-normal"> / <span id="stTotalJadwal">0</span></span>
            </div>
            <div class="small text-muted">
              <strong id="stKelasTerisi">0</strong> dari <strong id="stTotalKelas">0</strong> kelas sudah terisi jurnal
            </div>
          </div>
          <span class="badge bg-primary-subtle text-primary p-2 fs-4"><i class="bi bi-journal-check"></i></span>
        </div>
        <div class="progress mt-2" style="height:6px">
          <div class="progress-bar" id="barJurnal" style="width:0%"></div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card shadow-sm h-100 border-start border-4 border-danger">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Siswa Tidak Hadir Hari Ini</div>
            <div class="display-6 fw-bold text-danger mt-1" id="stSiswaAbsen">0</div>
            <div class="small mt-1">
              <span class="badge bg-warning text-dark">S: <span id="stSakit">0</span></span>
              <span class="badge bg-primary ms-1">I: <span id="stIzin">0</span></span>
              <span class="badge bg-danger ms-1">A: <span id="stAlpa">0</span></span>
            </div>
          </div>
          <span class="badge bg-danger-subtle text-danger p-2 fs-4"><i class="bi bi-person-x"></i></span>
        </div>
        <div class="mt-2 small text-muted">Total siswa aktif: <strong id="stTotalSiswa">0</strong></div>
      </div>
    </div>
  </div>
</div>

<!-- Tabel Monitoring KBM Real-Time -->
<div class="card shadow-sm mb-4">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <span class="fw-semibold"><i class="bi bi-broadcast text-danger me-1"></i> Monitoring KBM Real-Time Hari Ini</span>
      <span class="badge text-bg-light border text-dark ms-1" id="badgeHari">-</span>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <a href="<?= e(base_url('admin/piket_kelas.php')) ?>" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-person-lines-fill me-1"></i> Input Piket / Pengganti
      </a>
      <div class="btn-group btn-group-sm" role="group" id="fltKbm">
        <button type="button" class="btn btn-outline-secondary active" data-filter="all">Semua</button>
        <button type="button" class="btn btn-outline-danger" data-filter="belum">Belum Diisi</button>
        <button type="button" class="btn btn-outline-success" data-filter="sudah">Sudah Diisi</button>
      </div>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblKbm">
      <thead class="table-light">
        <tr>
          <th style="width:90px">Jam Ke</th>
          <th style="width:120px">Waktu</th>
          <th>Kelas</th>
          <th>Mata Pelajaran</th>
          <th>Guru Pengampu</th>
          <th>Materi Pokok</th>
          <th class="text-center" style="width:165px">Status Jurnal</th>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="7" class="text-center text-muted py-4">Memuat jadwal KBM hari ini...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Grafik Tren Kehadiran 30 Hari Terakhir -->
<div class="card shadow-sm">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-graph-up text-primary me-1"></i> Tren Persentase Kehadiran Siswa &amp; Guru (30 Hari Terakhir)</span>
    <span class="small text-muted">Skala 0% – 100%</span>
  </div>
  <div class="card-body">
    <div style="position:relative;height:300px">
      <canvas id="chartKehadiran"></canvas>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
window.DASH_CFG = {
  api: <?= json_encode(base_url('api/dashboard_admin.php')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
