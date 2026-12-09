<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['sarpras', 'admin', 'kepsek']);
$pageTitle = 'Inventaris Masalah Sarana & Prasarana';
$extraScripts = ['assets/js/sarpras_masalah.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0"><i class="bi bi-tools text-warning me-2"></i>Dashboard Wakasek Sarana &amp; Prasarana</h4>
    <div class="text-muted small">Daftar kerusakan &amp; kendala sarana prasarana kelas lengkap dengan foto bukti dan estimasi penyelesaian.</div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <select id="fltKelas" class="form-select form-select-sm" style="width:auto">
      <option value="0">Semua Kelas</option>
    </select>
    <select id="fltStatus" class="form-select form-select-sm" style="width:auto">
      <option value="">Semua Status</option>
      <option value="Baru">Baru</option>
      <option value="Diproses">Diproses</option>
      <option value="Selesai">Selesai</option>
    </select>
    <button class="btn btn-outline-secondary btn-sm" id="btnRefresh" title="Segarkan">
      <i class="bi bi-arrow-clockwise"></i>
    </button>
  </div>
</div>

<div id="alertBox"></div>

<!-- KPI Sarpras -->
<div class="row g-2 mb-4">
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-secondary">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Total Laporan Sarpras</div>
        <div class="fs-3 fw-bold" id="kpiTotal">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-danger">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Baru (Belum Dicek)</div>
        <div class="fs-3 fw-bold text-danger" id="kpiBaru">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-warning">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Dalam Perbaikan</div>
        <div class="fs-3 fw-bold text-warning" id="kpiDiproses">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-success">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Selesai Diperbaiki</div>
        <div class="fs-3 fw-bold text-success" id="kpiSelesai">0</div>
      </div>
    </div>
  </div>
</div>

<!-- Daftar Laporan Sarpras -->
<div class="card shadow-sm">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="bi bi-wrench-adjustable-circle text-primary me-1"></i> Laporan Kerusakan Sarana &amp; Prasarana Kelas</span>
    <span class="badge text-bg-light border text-muted">Otomatis Terfilter: Sarana &amp; Prasarana</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblSarpras">
      <thead class="table-light">
        <tr>
          <th>Tanggal</th>
          <th>Kelas &amp; Pelapor</th>
          <th>Urgensi</th>
          <th>Deskripsi Kerusakan</th>
          <th>Foto Bukti</th>
          <th>Status &amp; Estimasi</th>
          <th>Catatan Perbaikan</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- Modal Update Perbaikan & Estimasi -->
<div class="modal fade" id="modalPerbaikan" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="frmPerbaikan">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-tools text-primary me-1"></i> Update Tindak Lanjut Perbaikan Sarpras</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="sarId" name="id" value="0">
        <div id="sarInfo" class="alert alert-light border small mb-3"></div>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Status Perbaikan</label>
            <select name="status_penanganan" id="sarStatus" class="form-select" required>
              <option value="Baru">Baru</option>
              <option value="Diproses">Diproses (Sedang Diperbaiki / Menunggu Sparepart)</option>
              <option value="Selesai">Selesai (Sudah Diperbaiki)</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Estimasi Tanggal Penyelesaian</label>
            <input type="date" name="estimasi_selesai" id="sarEstimasi" class="form-control">
          </div>
        </div>
        <div class="mb-0">
          <label class="form-label small fw-semibold">Catatan Tindak Lanjut Perbaikan <span class="text-danger">*</span></label>
          <textarea name="catatan_tindak_lanjut" id="sarCatatan" class="form-control" rows="4" required
            placeholder="Contoh: Kabel HDMI proyektor sudah diganti baru dan diuji normal, atau Pengadaan kipas angin baru dijadwalkan minggu ini."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success" id="btnSimpanSar">Simpan Update Perbaikan</button>
      </div>
    </form>
  </div>
</div>

<script>
window.SARPRAS_CFG = {
  api: <?= json_encode(base_url('api/sarpras_masalah.php')) ?>,
  tindakApi: <?= json_encode(base_url('api/permasalahan.php')) ?>,
  fotoMasalahBase: <?= json_encode(base_url('uploads/masalah/')) ?>,
  fotoJurnalBase: <?= json_encode(base_url('uploads/dokumentasi/')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
