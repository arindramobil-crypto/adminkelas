<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

$user      = require_siswa();
$hariIni   = kbm_hari_indonesia(date('Y-m-d'));
$pageTitle = 'Portal Siswa';
$extraScripts = ['assets/js/siswa_portal.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Halo, <?= e($user['nama_lengkap']) ?></h4>
    <div class="text-muted small" id="profilSiswaInfo">Memuat profil siswa...</div>
  </div>
  <div class="d-flex align-items-center gap-2">
    <input type="month" id="fltBulan" class="form-control form-control-sm" style="width:auto" value="<?= e(date('Y-m')) ?>">
    <button class="btn btn-warning btn-sm text-dark fw-semibold" id="btnLaporSarpras">
      <i class="bi bi-tools me-1"></i> Lapor Kendala Kelas
    </button>
  </div>
</div>

<div id="alertBox"></div>

<!-- Rekap Kehadiran Pribadi -->
<div class="row g-2 mb-4">
  <div class="col-6 col-md">
    <div class="card shadow-sm border-start border-4 border-success h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Hadir (H)</div>
        <div class="fs-4 fw-bold text-success" id="stH">0</div>
        <div class="text-muted" style="font-size:.72rem" id="stPersen">100% kehadiran</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md">
    <div class="card shadow-sm border-start border-4 border-warning h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Sakit (S)</div>
        <div class="fs-4 fw-bold text-warning" id="stS">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md">
    <div class="card shadow-sm border-start border-4 border-primary h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Izin (I)</div>
        <div class="fs-4 fw-bold text-primary" id="stI">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md">
    <div class="card shadow-sm border-start border-4 border-danger h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Alpa (A)</div>
        <div class="fs-4 fw-bold text-danger" id="stA">0</div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md">
    <div class="card shadow-sm border-start border-4 border-dark h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted small">Bolos (B)</div>
        <div class="fs-4 fw-bold" id="stB">0</div>
      </div>
    </div>
  </div>
</div>

<!-- Jadwal Pelajaran Hari Ini + Konfirmasi Kehadiran Guru -->
<div class="card shadow-sm mb-4">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold">
      <i class="bi bi-calendar-week text-primary me-1"></i> Jadwal Pelajaran Hari Ini (<?= e($hariIni . ', ' . date('d/m/Y')) ?>)
    </span>
    <a href="<?= e(base_url('jadwal.php')) ?>" class="btn btn-outline-primary btn-sm">Lihat Jadwal Mingguan</a>
  </div>
  <div class="card-body p-0" id="jadwalHariIniBox">
    <div class="p-4 text-center text-muted small">Memuat jadwal pelajaran hari ini...</div>
  </div>
</div>

<!-- Riwayat Laporan Kendala Fasilitas Kelas -->
<div class="card shadow-sm">
  <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-wrench-adjustable text-warning me-1"></i> Status Laporan Kendala Fasilitas Kelas</span>
    <span class="badge text-bg-light border text-muted">Diteruskan ke Wakasek Sarpras</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblLaporanSarpras">
      <thead class="table-light">
        <tr>
          <th>Tanggal</th>
          <th>Urgensi</th>
          <th>Deskripsi Kendala</th>
          <th>Foto</th>
          <th>Status &amp; Estimasi</th>
          <th>Catatan Perbaikan Sarpras</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- Modal Konfirmasi Kehadiran Guru -->
<div class="modal fade" id="modalKonfirmasi" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmKonfirmasi">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-person-check text-primary me-1"></i> Konfirmasi Kehadiran Guru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="konfJadwalId" name="jadwal_id" value="0">
        <div id="konfInfo" class="alert alert-light border small mb-3"></div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Kondisi di Kelas Saat Ini</label>
          <div class="d-grid gap-2">
            <input type="radio" class="btn-check" name="kondisi" id="kondHadir" value="hadir" checked>
            <label class="btn btn-outline-success text-start" for="kondHadir">
              <i class="bi bi-check-circle-fill me-1"></i> <strong>Guru Sudah Hadir di Kelas</strong>
              <div class="small fw-normal">Kegiatan belajar mengajar sedang berlangsung.</div>
            </label>
            <input type="radio" class="btn-check" name="kondisi" id="kondKosong" value="kosong">
            <label class="btn btn-outline-danger text-start" for="kondKosong">
              <i class="bi bi-exclamation-triangle-fill me-1"></i> <strong>Kelas Kosong / Guru Belum Hadir</strong>
              <div class="small fw-normal">Akan langsung diteruskan ke Petugas Piket &amp; Kurikulum.</div>
            </label>
          </div>
        </div>
        <div class="mb-0">
          <label class="form-label small fw-semibold">Catatan Tambahan <span class="text-muted fw-normal">(opsional)</span></label>
          <input type="text" name="catatan" id="konfCatatan" class="form-control form-control-sm" placeholder="Contoh: Guru sudah memberi tugas lewat ketua kelas">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSimpanKonf">Kirim Konfirmasi</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Lapor Kendala Kelas (Fasilitas / Sarpras) -->
<div class="modal fade" id="modalLapor" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmLapor" enctype="multipart/form-data">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-tools text-warning me-1"></i> Lapor Kendala Fasilitas Kelas</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info small py-2 mb-3">
          Laporan ini akan langsung masuk ke <strong>Dashboard Wakasek Sarana &amp; Prasarana</strong> untuk ditindaklanjuti.
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Tingkat Urgensi</label>
          <select name="tingkat_urgensi" id="lapUrgensi" class="form-select" required>
            <option value="Rendah">Rendah</option>
            <option value="Sedang" selected>Sedang</option>
            <option value="Tinggi">Tinggi (Mengganggu KBM)</option>
            <option value="Kritis">Kritis (Bahaya / Segera)</option>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Deskripsi Kerusakan / Kendala <span class="text-danger">*</span></label>
          <textarea name="deskripsi_masalah" id="lapDeskripsi" class="form-control" rows="3" required
            placeholder="Contoh: Proyektor kelas mati tidak mau menyala, 2 kursi patah, atau kipas angin/AC mati."></textarea>
        </div>
        <div class="mb-0">
          <label class="form-label small fw-semibold">Foto Bukti Kerusakan <span class="text-muted fw-normal">(opsional, disarankan)</span></label>
          <input type="file" name="foto_bukti" id="lapFoto" class="form-control" accept="image/*" capture="environment">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-warning text-dark fw-semibold" id="btnKirimLapor">
          <i class="bi bi-send me-1"></i> Kirim ke Sarpras
        </button>
      </div>
    </form>
  </div>
</div>

<script>
window.SISWA_PORTAL_CFG = {
  api: <?= json_encode(base_url('api/siswa_portal.php')) ?>,
  fotoBase: <?= json_encode(base_url('uploads/masalah/')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
