<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_guru();
$pageTitle = 'Presensi Guru';
$extraScripts = ['assets/js/presensi_guru.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
  <h4 class="mb-0">Presensi Guru</h4>
  <div class="text-muted small">Absen masuk, absen pulang, atau pengajuan izin/sakit/dinas luar (1 kali per hari).</div>
</div>

<div id="alertBox"></div>

<div class="row g-3 mb-4">
  <!-- Kartu Jam Digital & Tombol Absen Masuk / Pulang -->
  <div class="col-lg-7">
    <div class="card shadow-sm h-100">
      <div class="card-body p-4 text-center">
        <div class="text-muted small fw-semibold text-uppercase" id="tglDigital">-</div>
        <div class="display-4 fw-bold font-monospace text-primary my-2" id="jamDigital">00:00:00</div>
        <div class="small text-muted mb-3">
          <i class="bi bi-geo-alt-fill text-danger"></i>
          <span id="gpsStatus">Mendeteksi lokasi GPS...</span>
          <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-decoration-none" id="btnRefreshGps">Perbarui GPS</button>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <button type="button" class="btn btn-primary btn-lg w-100 py-3" id="btnMasuk" disabled>
              <i class="bi bi-box-arrow-in-right d-block fs-4"></i>
              <span class="fw-semibold">Absen Masuk</span>
            </button>
          </div>
          <div class="col-6">
            <button type="button" class="btn btn-warning btn-lg w-100 py-3" id="btnPulang" disabled>
              <i class="bi bi-box-arrow-right d-block fs-4"></i>
              <span class="fw-semibold">Absen Pulang</span>
            </button>
          </div>
        </div>

        <div id="statusHariIni" class="text-start bg-light rounded p-3 small">
          <span class="text-muted">Memuat status presensi hari ini...</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Kartu Pengajuan Izin / Sakit / Dinas Luar -->
  <div class="col-lg-5">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-envelope-paper me-1"></i> Pengajuan Izin / Sakit / Dinas Luar
      </div>
      <div class="card-body">
        <form id="frmIzin">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Jenis Pengajuan</label>
            <select name="status" id="inpStatusIzin" class="form-select" required>
              <option value="Izin">Izin</option>
              <option value="Sakit">Sakit</option>
              <option value="Dinas Luar">Dinas Luar</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Catatan Keterangan</label>
            <textarea name="keterangan" id="inpKetIzin" class="form-control" rows="3" placeholder="Tuliskan alasan izin, sakit, atau surat tugas dinas luar..." required maxlength="255"></textarea>
          </div>
          <button type="submit" class="btn btn-outline-primary w-100" id="btnKirimIzin" disabled>
            <i class="bi bi-send me-1"></i> Kirim Pengajuan Hari Ini
          </button>
          <div class="form-text mt-2" id="izinHint">
            Pengajuan menggantikan Absen Masuk untuk hari ini dan hanya dapat dikirim 1 kali per hari.
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Riwayat Presensi Bulan Berjalan -->
<div class="card shadow-sm">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-clock-history me-1"></i> Riwayat Presensi Bulan Berjalan</span>
    <input type="month" id="filterBulan" class="form-control form-control-sm" style="width:auto" value="<?= e(date('Y-m')) ?>">
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblRiwayat">
      <thead class="table-light">
        <tr>
          <th>Tanggal</th>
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

<script>
window.PRESENSI_CFG = {
  api: <?= json_encode(base_url('api/presensi_guru.php')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
