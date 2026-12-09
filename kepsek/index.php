<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['kepsek', 'admin']);
$pageTitle = 'Dashboard Eksekutif Kepala Sekolah';
$extraScripts = ['assets/js/kepsek_dashboard.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
  <div>
    <h4 class="mb-0"><i class="bi bi-award-fill text-primary me-2"></i>Dashboard Eksekutif Kepala Sekolah</h4>
    <div class="text-muted small">
      Ringkasan kinerja KBM sekolah (Read-Only) &bull; <span id="infoTanggal">-</span> &bull; Diperbarui: <strong id="lastUpdated">-</strong>
    </div>
  </div>
  <div class="d-flex align-items-center gap-2">
    <input type="month" id="fltBulan" class="form-control form-control-sm" style="width:auto" value="<?= e(date('Y-m')) ?>">
    <button class="btn btn-outline-primary btn-sm" id="btnRefresh" title="Segarkan">
      <i class="bi bi-arrow-clockwise me-1"></i> Segarkan
    </button>
    <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
      <i class="bi bi-printer me-1"></i> Cetak
    </button>
  </div>
</div>

<div id="alertBox" class="no-print"></div>

<!-- KPI Eksekutif Hari Ini & Bulan Berjalan -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="card shadow-sm border-0 border-top border-4 border-success h-100">
      <div class="card-body">
        <div class="text-muted small fw-semibold">Kehadiran Guru Mengajar</div>
        <div class="d-flex align-items-baseline gap-2 mt-1">
          <div class="display-6 fw-bold text-success" id="kpiGuruToday">0%</div>
          <span class="small text-muted">hari ini</span>
        </div>
        <div class="small text-muted mt-1">
          Bulan berjalan: <strong id="kpiGuruBulan">0%</strong> &bull; Terlambat: <strong id="kpiGuruTelat">0</strong>x
        </div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="card shadow-sm border-0 border-top border-4 border-primary h-100">
      <div class="card-body">
        <div class="text-muted small fw-semibold">Keterlaksanaan Jurnal KBM</div>
        <div class="d-flex align-items-baseline gap-2 mt-1">
          <div class="display-6 fw-bold text-primary" id="kpiJurnalToday">0%</div>
          <span class="small text-muted" id="kpiJurnalTodaySub">(0/0)</span>
        </div>
        <div class="small text-muted mt-1">
          Bulan berjalan: <strong id="kpiJurnalBulan">0%</strong> (<span id="kpiJurnalBulanSub">0/0</span>)
        </div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="card shadow-sm border-0 border-top border-4 border-info h-100">
      <div class="card-body">
        <div class="text-muted small fw-semibold">Kehadiran Siswa</div>
        <div class="d-flex align-items-baseline gap-2 mt-1">
          <div class="display-6 fw-bold text-info" id="kpiSiswaToday">0%</div>
          <span class="small text-muted">hari ini</span>
        </div>
        <div class="small text-muted mt-1">
          Rata-rata bulan berjalan: <strong id="kpiSiswaBulan">0%</strong>
        </div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="card shadow-sm border-0 border-top border-4 border-danger h-100">
      <div class="card-body">
        <div class="text-muted small fw-semibold">Masalah Urgensi Tinggi/Kritis</div>
        <div class="d-flex align-items-baseline gap-2 mt-1">
          <div class="display-6 fw-bold text-danger" id="kpiMasalahTinggi">0</div>
          <span class="small text-muted">belum selesai</span>
        </div>
        <div class="small text-muted mt-1">Memerlukan perhatian pimpinan/bidang</div>
      </div>
    </div>
  </div>
</div>

<!-- Grafik Kehadiran Siswa per Jurusan / Tingkat -->
<div class="card shadow-sm border-0 mb-4">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-bar-chart-fill text-primary me-1"></i> Grafik Kehadiran Siswa per Tingkat / Jurusan</span>
    <span class="small text-muted">Persentase Hadir (%) pada bulan terpilih</span>
  </div>
  <div class="card-body">
    <div style="position:relative;height:300px">
      <canvas id="chartJurusan"></canvas>
    </div>
  </div>
</div>

<!-- Daftar Masalah Kelas Urgensi Tinggi / Kritis Belum Terselesaikan (Read-Only) -->
<div class="card shadow-sm border-0">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-exclamation-octagon-fill text-danger me-1"></i> Masalah Kelas Urgensi Tinggi &amp; Kritis (Belum Terselesaikan)</span>
    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Read-Only Monitoring</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblMasalahTinggi">
      <thead class="table-light">
        <tr>
          <th>Tanggal</th>
          <th>Kelas</th>
          <th>Kategori</th>
          <th>Urgensi</th>
          <th>Deskripsi Permasalahan</th>
          <th>Pelapor</th>
          <th>Status &amp; Tindak Lanjut</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
window.KEPSEK_CFG = {
  api: <?= json_encode(base_url('api/kepsek_dashboard.php')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
