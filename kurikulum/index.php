<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['kurikulum', 'admin', 'kepsek']);
$pageTitle = 'Dashboard Wakasek Kurikulum';
$extraScripts = ['assets/js/kurikulum_dashboard.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0"><i class="bi bi-mortarboard-fill text-primary me-2"></i>Dashboard Wakasek Kurikulum</h4>
    <div class="text-muted small">Monitoring kelas kosong real-time, kepatuhan jurnal guru, &amp; tindak lanjut kesulitan belajar.</div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(base_url('admin/jadwal.php')) ?>" class="btn btn-primary btn-sm">
      <i class="bi bi-calendar-week me-1"></i> Kelola Jadwal
    </a>
    <a href="<?= e(base_url('admin/piket_kelas.php')) ?>" class="btn btn-outline-primary btn-sm">
      <i class="bi bi-person-lines-fill me-1"></i> Input Piket / Pengganti
    </a>
    <button class="btn btn-outline-secondary btn-sm" id="btnRefresh" title="Segarkan">
      <i class="bi bi-arrow-clockwise"></i>
    </button>
  </div>
</div>

<div id="alertBox"></div>

<!-- KPI Kurikulum -->
<div class="row g-2 mb-4">
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-danger h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Kelas Kosong / Belum Masuk</div>
        <div class="fs-3 fw-bold text-danger" id="kpiKosong">0</div>
        <div class="text-muted" style="font-size:.73rem">Lewat &gt;15m atau Tugas Mandiri</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-primary h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Jurnal Terisi Hari Ini</div>
        <div class="fs-3 fw-bold text-primary"><span id="kpiTerisi">0</span><span class="fs-6 text-muted fw-normal"> / <span id="kpiTotalJadwal">0</span></span></div>
        <div class="text-muted" style="font-size:.73rem" id="infoHari">-</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-warning h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Terlambat / Digantikan</div>
        <div class="fs-3 fw-bold text-warning"><span id="kpiTelat">0</span> <span class="fs-6 text-info">/ <span id="kpiGanti">0</span></span></div>
        <div class="text-muted" style="font-size:.73rem">Evaluasi ketepatan KBM</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-info h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Masalah Kesulitan Belajar</div>
        <div class="fs-3 fw-bold text-info" id="kpiMasalah">0</div>
        <div class="text-muted" style="font-size:.73rem">Belum selesai ditindaklanjuti</div>
      </div>
    </div>
  </div>
</div>

<!-- 1. Monitoring Kelas Kosong Real-Time Hari Ini -->
<div class="card shadow-sm mb-4">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-broadcast text-danger me-1"></i> Monitoring Kelas Kosong &amp; KBM Real-Time</span>
    <div class="btn-group btn-group-sm" id="fltKbm">
      <button type="button" class="btn btn-outline-danger active" data-filter="kosong">Kelas Kosong / Bermasalah</button>
      <button type="button" class="btn btn-outline-secondary" data-filter="all">Semua Sesi Hari Ini</button>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblKbm">
      <thead class="table-light">
        <tr>
          <th>Jam Ke</th>
          <th>Waktu</th>
          <th>Kelas</th>
          <th>Mapel</th>
          <th>Guru Pengampu</th>
          <th>Status KBM</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- 2. Rekap Kepatuhan Pengisian Jurnal Guru -->
<div class="card shadow-sm mb-4">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-clipboard-data text-primary me-1"></i> Rekap Kepatuhan Pengisian Jurnal Guru</span>
    <input type="month" id="fltBulan" class="form-control form-control-sm" style="width:auto" value="<?= e(date('Y-m')) ?>">
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblKepatuhan">
      <thead class="table-light">
        <tr>
          <th>#</th>
          <th>Nama Guru</th>
          <th class="text-center">Sesi/Mgg</th>
          <th class="text-center">Jurnal Terisi</th>
          <th class="text-center">Terlambat (&gt;15m)</th>
          <th class="text-center">Diganti/Kosong</th>
          <th style="min-width:170px">Kepatuhan</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- 3. Tindak Lanjut Masalah Kategori Kesulitan Belajar -->
<div class="card shadow-sm">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="bi bi-book-half text-info me-1"></i> Tindak Lanjut Masalah: Kesulitan Belajar &amp; Akademik</span>
    <span class="badge text-bg-light border text-muted">Otomatis Terfilter</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblMasalahBelajar">
      <thead class="table-light">
        <tr>
          <th>Tanggal</th>
          <th>Kelas &amp; Pelapor</th>
          <th>Urgensi</th>
          <th>Deskripsi Kesulitan Belajar</th>
          <th>Status</th>
          <th>Catatan Tindak Lanjut</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- Modal Tindak Lanjut Kesulitan Belajar -->
<div class="modal fade" id="modalTindak" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="frmTindak">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-check2-square text-primary me-1"></i> Tindak Lanjut Kesulitan Belajar</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="tindakId" name="id" value="0">
        <div id="tindakInfo" class="alert alert-light border small mb-3"></div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Status Penanganan</label>
          <select name="status_penanganan" id="tindakStatus" class="form-select" required>
            <option value="Diproses">Diproses</option>
            <option value="Selesai" selected>Selesai</option>
          </select>
        </div>
        <div class="mb-0">
          <label class="form-label small fw-semibold">Catatan Tindak Lanjut Kurikulum <span class="text-danger">*</span></label>
          <textarea name="catatan_tindak_lanjut" id="tindakCatatan" class="form-control" rows="3" required
            placeholder="Contoh: Dijadwalkan kelas remedial tambahan / koordinasi dengan guru mapel & wali kelas."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success" id="btnSimpanTindak">Simpan Tindak Lanjut</button>
      </div>
    </form>
  </div>
</div>

<script>
window.KURIKULUM_CFG = {
  api: <?= json_encode(base_url('api/kurikulum_dashboard.php')) ?>,
  tindakApi: <?= json_encode(base_url('api/permasalahan.php')) ?>,
  piketUrl: <?= json_encode(base_url('admin/piket_kelas.php')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
