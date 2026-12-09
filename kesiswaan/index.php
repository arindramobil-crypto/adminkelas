<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['bk', 'kesiswaan', 'admin', 'kepsek']);
$pageTitle = 'Monitoring BK & Kesiswaan';
$extraScripts = ['assets/js/kesiswaan_monitoring.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0"><i class="bi bi-shield-exclamation text-danger me-2"></i>Monitoring BK &amp; Wakasek Kesiswaan</h4>
    <div class="text-muted small">Peringatan dini siswa Alpa/Bolos (&ge;3x) serta pembinaan kedisiplinan &amp; sikap siswa.</div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <select id="fltKelas" class="form-select form-select-sm" style="width:auto">
      <option value="0">Semua Kelas</option>
    </select>
    <input type="month" id="fltBulan" class="form-control form-control-sm" style="width:auto" value="<?= e(date('Y-m')) ?>">
    <button class="btn btn-outline-secondary btn-sm" id="btnRefresh" title="Segarkan">
      <i class="bi bi-arrow-clockwise"></i>
    </button>
  </div>
</div>

<div id="alertBox"></div>

<!-- KPI Kesiswaan & BK -->
<div class="row g-2 mb-4">
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-danger h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Peringatan Dini (Alpa &ge; 3x)</div>
        <div class="fs-3 fw-bold text-danger" id="kpiDini">0</div>
        <div class="text-muted" style="font-size:.73rem">Perlu panggilan / pembinaan segera</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-dark h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Siswa Tercatat Alpa / Bolos</div>
        <div class="fs-3 fw-bold" id="kpiSiswaAb">0</div>
        <div class="text-muted" style="font-size:.73rem">Bulan terpilih</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-warning h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Laporan Disiplin Aktif</div>
        <div class="fs-3 fw-bold text-warning" id="kpiDisiplinAktif">0</div>
        <div class="text-muted" style="font-size:.73rem">Status Baru / Diproses</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card shadow-sm border-start border-4 border-success h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Pembinaan Selesai</div>
        <div class="fs-3 fw-bold text-success" id="kpiDisiplinSelesai">0</div>
        <div class="text-muted" style="font-size:.73rem">Sudah ditindaklanjuti</div>
      </div>
    </div>
  </div>
</div>

<!-- 1. Daftar Siswa Alpa / Bolos Terbanyak (Peringatan Dini) -->
<div class="card shadow-sm mb-4">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-exclamation-triangle-fill text-danger me-1"></i> Siswa dengan Alpa / Bolos Terbanyak (Peringatan Dini)</span>
    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Alert otomatis jika Alpa &ge; 3x</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblAlpaBolos">
      <thead class="table-light">
        <tr>
          <th>#</th>
          <th>NIS / Nama Siswa</th>
          <th>Kelas &amp; Wali Kelas</th>
          <th class="text-center">Alpa (A)</th>
          <th class="text-center">Bolos (B)</th>
          <th class="text-center">S / I</th>
          <th>Status Peringatan</th>
          <th class="text-end">Kontak Ortu</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- 2. Kotak Masuk Permasalahan Kedisiplinan & Bolos -->
<div class="card shadow-sm">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-inbox-fill text-primary me-1"></i> Kotak Masuk Pembinaan (Kedisiplinan/Sikap &amp; Keterlambatan/Bolos)</span>
    <span class="badge text-bg-light border text-muted">Otomatis Terfilter</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblDisiplin">
      <thead class="table-light">
        <tr>
          <th>Tanggal</th>
          <th>Kelas &amp; Pelapor</th>
          <th>Kategori &amp; Urgensi</th>
          <th>Deskripsi Kejadian / Siswa</th>
          <th>Status</th>
          <th>Catatan Pembinaan</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- Modal Catatan Pembinaan BK / Kesiswaan -->
<div class="modal fade" id="modalBina" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="frmBina">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-person-check-fill text-success me-1"></i> Catat Pembinaan &amp; Update Status</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="binaId" name="id" value="0">
        <div id="binaInfo" class="alert alert-light border small mb-3"></div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Status Penanganan</label>
          <select name="status_penanganan" id="binaStatus" class="form-select" required>
            <option value="Diproses">Diproses (Dalam Pembinaan)</option>
            <option value="Selesai" selected>Selesai (Sudah Dibina)</option>
          </select>
        </div>
        <div class="mb-0">
          <label class="form-label small fw-semibold">Catatan Pembinaan BK / Kesiswaan <span class="text-danger">*</span></label>
          <textarea name="catatan_tindak_lanjut" id="binaCatatan" class="form-control" rows="4" required
            placeholder="Contoh: Siswa sudah dipanggil ke ruang BK, dilakukan konseling & surat pernyataan diketahui orang tua."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success" id="btnSimpanBina">Simpan Pembinaan</button>
      </div>
    </form>
  </div>
</div>

<script>
window.KESISWAAN_CFG = {
  api: <?= json_encode(base_url('api/kesiswaan_monitoring.php')) ?>,
  tindakApi: <?= json_encode(base_url('api/permasalahan.php')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
