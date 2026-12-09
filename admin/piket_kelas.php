<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['admin', 'kurikulum', 'kesiswaan', 'kepsek']);
$pageTitle = 'Piket Kelas & Guru Pengganti';
$extraScripts = ['assets/js/admin_piket.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Piket Kelas &amp; Guru Pengganti</h4>
    <div class="text-muted small">
      Catat guru pengganti, tugas mandiri/kelas kosong, dan pantau ketepatan waktu masuk kelas secara real-time.
    </div>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <input type="date" id="filterTanggal" class="form-control form-control-sm" style="width:auto" value="<?= e(date('Y-m-d')) ?>">
    <button class="btn btn-outline-secondary btn-sm" id="btnRefresh" title="Segarkan data">
      <i class="bi bi-arrow-clockwise"></i>
    </button>
    <button class="btn btn-primary btn-sm" id="btnTambahManual">
      <i class="bi bi-plus-lg me-1"></i> Input Piket Manual
    </button>
  </div>
</div>

<div id="alertBox"></div>

<!-- Ringkasan Status KBM Harian -->
<div class="row g-2 mb-3">
  <div class="col-6 col-md-2">
    <div class="card shadow-sm border-start border-4 border-secondary h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Total Sesi</div>
        <div class="fs-4 fw-bold" id="kpiTotal">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card shadow-sm border-start border-4 border-success h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Hadir Mengajar</div>
        <div class="fs-4 fw-bold text-success" id="kpiHadir">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card shadow-sm border-start border-4 border-warning h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Terlambat (&gt;15m)</div>
        <div class="fs-4 fw-bold text-warning" id="kpiTerlambat">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card shadow-sm border-start border-4 border-info h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Digantikan Piket</div>
        <div class="fs-4 fw-bold text-info" id="kpiDigantikan">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card shadow-sm border-start border-4 border-dark h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Tugas Mandiri</div>
        <div class="fs-4 fw-bold text-secondary" id="kpiKosong">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card shadow-sm border-start border-4 border-danger h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Belum Masuk</div>
        <div class="fs-4 fw-bold text-danger" id="kpiBelum">0</div>
      </div>
    </div>
  </div>
</div>

<!-- Tabel Jadwal & Status Piket -->
<div class="card shadow-sm">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <span class="fw-semibold"><i class="bi bi-clipboard2-check me-1 text-primary"></i> Daftar KBM &amp; Piket Kelas</span>
      <span class="badge text-bg-light border text-dark ms-1" id="badgeHariTanggal">-</span>
    </div>
    <div class="btn-group btn-group-sm flex-wrap" role="group" id="fltStatus">
      <button type="button" class="btn btn-outline-secondary active" data-filter="all">Semua</button>
      <button type="button" class="btn btn-outline-danger" data-filter="belum">Belum Masuk</button>
      <button type="button" class="btn btn-outline-warning" data-filter="terlambat">Terlambat</button>
      <button type="button" class="btn btn-outline-info" data-filter="digantikan">Digantikan</button>
      <button type="button" class="btn btn-outline-dark" data-filter="kosong">Tugas Mandiri</button>
      <button type="button" class="btn btn-outline-success" data-filter="hadir">Hadir</button>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblPiket">
      <thead class="table-light">
        <tr>
          <th style="width:90px">Jam Ke</th>
          <th style="width:115px">Waktu</th>
          <th>Kelas</th>
          <th>Mata Pelajaran</th>
          <th>Guru Utama</th>
          <th>Status Kehadiran KBM</th>
          <th>Pengganti / Tugas &amp; Catatan</th>
          <th class="text-end" style="width:140px">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="8" class="text-center text-muted py-4">Memuat data piket kelas...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Input Guru Piket / Guru Pengganti -->
<div class="modal fade" id="modalPiket" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="frmPiket">
      <div class="modal-header">
        <h5 class="modal-title" id="modalPiketTitle">Input Guru Piket / Guru Pengganti</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="pmg_id" id="inpPmgId" value="0">
        <input type="hidden" name="jadwal_id" id="inpJadwalId" value="0">

        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Tanggal</label>
            <input type="date" name="tanggal" id="inpTanggal" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Jam Ke-</label>
            <input type="text" name="jam_ke" id="inpJamKe" class="form-control" placeholder="1-2" required maxlength="20">
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Kelas</label>
            <select name="kelas_id" id="inpKelas" class="form-select" required></select>
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-semibold">Mata Pelajaran</label>
            <select name="mapel_id" id="inpMapel" class="form-select" required></select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Guru Pengampu Utama</label>
            <select name="guru_id" id="inpGuru" class="form-select" required></select>
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-semibold">Status Kehadiran Guru di Kelas</label>
            <select name="status_kehadiran_guru" id="inpStatus" class="form-select" required>
              <option value="Digantikan Guru Piket">Digantikan Guru Piket</option>
              <option value="Tugas Mandiri/Kosong">Tugas Mandiri/Kosong</option>
              <option value="Terlambat">Terlambat</option>
              <option value="Hadir Mengajar">Hadir Mengajar</option>
            </select>
          </div>

          <div class="col-md-6" id="wrapPengganti">
            <label class="form-label small fw-semibold">Guru Pengganti / Guru Piket <span class="text-danger">*</span></label>
            <select name="guru_pengganti_id" id="inpPengganti" class="form-select"></select>
          </div>

          <div class="col-md-6 d-none" id="wrapMenitTelat">
            <label class="form-label small fw-semibold">Keterlambatan (Menit)</label>
            <input type="number" name="menit_terlambat" id="inpMenitTelat" class="form-control" min="0" max="600" value="0" placeholder="Otomatis dari jam mulai jika 0">
            <div class="form-text">Isi 0 agar sistem menghitung otomatis dari jam mulai jadwal.</div>
          </div>

          <div class="col-12">
            <label class="form-label small fw-semibold" id="lblCatatanPiket">
              Tugas yang Diberikan / Keterangan Piket
            </label>
            <textarea name="catatan_piket" id="inpCatatanPiket" class="form-control" rows="3"
              placeholder="Contoh: Guru utama izin dinas luar. Siswa mengerjakan LKS Bab 3 halaman 42-45 didampingi guru piket."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSimpanPiket">
          <i class="bi bi-save me-1"></i> Simpan Catatan Piket
        </button>
      </div>
    </form>
  </div>
</div>

<script>
window.PIKET_CFG = {
  api: <?= json_encode(base_url('api/piket_kelas.php')) ?>,
  today: <?= json_encode(date('Y-m-d')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
