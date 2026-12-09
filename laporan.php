<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth_check.php';

$user    = require_roles(['admin', 'kurikulum', 'kesiswaan', 'bk', 'sarpras', 'kepsek', 'guru']);
$pdo     = db();
$sekolah = require __DIR__ . '/config/sekolah.php';

$isAdmin = has_role($user, ['admin', 'kurikulum', 'kesiswaan', 'bk', 'sarpras', 'kepsek']);
$stWali  = $pdo->prepare('SELECT id, nama_kelas FROM kelas WHERE wali_kelas_id = ? ORDER BY nama_kelas');
$stWali->execute([(int)$user['id']]);
$kelasWali   = $stWali->fetchAll();
$isWaliKelas = !$isAdmin && count($kelasWali) > 0;

$pageTitle    = 'Laporan & Rekapitulasi';
$extraScripts = ['assets/js/laporan.js'];

$bulanIndo = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];
$tglCetakIndo = date('j') . ' ' . $bulanIndo[(int)date('n')] . ' ' . date('Y');

require __DIR__ . '/includes/header.php';
?>
<!-- Header layar (tersembunyi saat cetak) -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
  <div>
    <h4 class="mb-0">Laporan &amp; Rekapitulasi</h4>
    <div class="text-muted small">
      <?php if ($isAdmin): ?>
        Akses penuh Administrator (seluruh kelas &amp; guru).
      <?php elseif ($isWaliKelas): ?>
        Akses Wali Kelas: <strong><?= e(implode(', ', array_column($kelasWali, 'nama_kelas'))) ?></strong>.
      <?php else: ?>
        Menampilkan laporan jurnal dan presensi Anda.
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-success btn-sm" id="btnExportXls">
      <i class="bi bi-file-earmark-excel me-1"></i> Export Excel (.xls)
    </button>
    <button class="btn btn-danger btn-sm" id="btnPrint">
      <i class="bi bi-printer me-1"></i> Cetak PDF
    </button>
  </div>
</div>

<!-- Kop Surat Sekolah (hanya tampil saat Cetak / PDF) -->
<div class="d-none d-print-block kop-surat mb-3">
  <div class="d-flex align-items-center justify-content-center gap-3 border-bottom border-dark border-3 pb-2 mb-3">
    <?php if (!empty($sekolah['logo'])): ?>
      <img src="<?= e(base_url('uploads/logo/' . $sekolah['logo'])) ?>" alt="Logo" style="height:72px;width:72px;object-fit:contain">
    <?php endif; ?>
    <div class="text-center flex-grow-1">
      <div class="small fw-semibold text-uppercase"><?= e($sekolah['instansi']) ?></div>
      <h4 class="fw-bold text-uppercase mb-1"><?= e($sekolah['nama_sekolah']) ?></h4>
      <div class="small"><?= e($sekolah['alamat']) ?></div>
      <?php if (!empty($sekolah['website_email'])): ?>
        <div class="small text-muted"><?= e($sekolah['website_email']) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="text-center mb-2">
    <h5 class="fw-bold text-uppercase mb-0" id="printTitle">REKAPITULASI PRESENSI SISWA</h5>
    <div class="small" id="printSub"></div>
  </div>
</div>

<div id="alertBox" class="no-print"></div>

<!-- Navigasi Tab Laporan -->
<ul class="nav nav-tabs mb-3 no-print" id="lapTabs" role="tablist">
  <li class="nav-item">
    <button class="nav-link active" data-tab="presensi_siswa" type="button">
      <i class="bi bi-grid-3x3 me-1"></i> Presensi Siswa (1–31)
    </button>
  </li>
  <li class="nav-item">
    <button class="nav-link" data-tab="jurnal" type="button">
      <i class="bi bi-journal-text me-1"></i> Jurnal Mengajar Guru
    </button>
  </li>
  <li class="nav-item">
    <button class="nav-link" data-tab="presensi_guru" type="button">
      <i class="bi bi-person-check me-1"></i> Presensi Guru
    </button>
  </li>
  <li class="nav-item">
    <button class="nav-link" data-tab="permasalahan" type="button">
      <i class="bi bi-exclamation-octagon me-1"></i> Permasalahan &amp; Penanganan Kelas
    </button>
  </li>
</ul>

<!-- Baris Filter Dinamis -->
<div class="card shadow-sm mb-3 no-print">
  <div class="card-body py-2">
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2" id="wrapBulan">
        <label class="form-label small mb-1">Bulan</label>
        <input type="month" id="fltBulan" class="form-control form-control-sm" value="<?= e(date('Y-m')) ?>">
      </div>
      <div class="col-6 col-md-2 d-none" id="wrapTglMulai">
        <label class="form-label small mb-1">Dari Tanggal</label>
        <input type="date" id="fltTglMulai" class="form-control form-control-sm" value="<?= e(date('Y-m-01')) ?>">
      </div>
      <div class="col-6 col-md-2 d-none" id="wrapTglSelesai">
        <label class="form-label small mb-1">Sampai Tanggal</label>
        <input type="date" id="fltTglSelesai" class="form-control form-control-sm" value="<?= e(date('Y-m-d')) ?>">
      </div>
      <div class="col-6 col-md-3" id="wrapKelas">
        <label class="form-label small mb-1">Kelas</label>
        <select id="fltKelas" class="form-select form-select-sm"></select>
      </div>
      <div class="col-6 col-md-3 d-none" id="wrapGuru">
        <label class="form-label small mb-1">Guru</label>
        <select id="fltGuru" class="form-select form-select-sm"><option value="0">Semua Guru</option></select>
      </div>
      <div class="col-6 col-md-2 d-none" id="wrapKategoriMasalah">
        <label class="form-label small mb-1">Kategori Masalah</label>
        <select id="fltKategoriMasalah" class="form-select form-select-sm">
          <option value="">Semua Kategori</option>
          <option value="Kedisiplinan/Sikap Siswa">Kedisiplinan/Sikap Siswa</option>
          <option value="Keterlambatan/Bolos Jam Pelajaran">Keterlambatan/Bolos Jam Pelajaran</option>
          <option value="Kesulitan Belajar">Kesulitan Belajar</option>
          <option value="Sarana &amp; Prasarana">Sarana &amp; Prasarana</option>
          <option value="Kebersihan/Lingkungan">Kebersihan/Lingkungan</option>
          <option value="Lainnya">Lainnya</option>
        </select>
      </div>
      <div class="col-6 col-md-2 d-none" id="wrapStatusMasalah">
        <label class="form-label small mb-1">Status Penanganan</label>
        <select id="fltStatusMasalah" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <option value="Baru">Baru</option>
          <option value="Diproses">Diproses</option>
          <option value="Selesai">Selesai</option>
        </select>
      </div>
      <div class="col-auto">
        <button class="btn btn-primary btn-sm" id="btnTerapkan">
          <i class="bi bi-search me-1"></i> Tampilkan
        </button>
      </div>
    </div>
  </div>
</div>

<!-- 1. PANEL MATRIKS PRESENSI SISWA 1-31 -->
<div id="panelPresensiSiswa">
  <div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
      <span class="fw-semibold">Matriks Kehadiran Siswa (Tanggal 1–31)</span>
      <span class="small">
        <span class="badge bg-success">H</span> Hadir
        <span class="badge bg-warning text-dark ms-1">S</span> Sakit
        <span class="badge bg-primary ms-1">I</span> Izin
        <span class="badge bg-danger ms-1">A</span> Alpa
      </span>
    </div>
    <div class="table-responsive">
      <table class="table table-sm table-bordered align-middle mb-0 table-matrix" id="tblMatriks">
        <thead class="table-light text-center">
          <tr>
            <th>No</th>
            <th>NIS</th>
            <th class="text-start" style="min-width:160px">Nama Siswa</th>
            <th>L/P</th>
            <?php for ($d = 1; $d <= 31; $d++): ?>
              <th class="col-day"><?= $d ?></th>
            <?php endfor; ?>
            <th class="table-success">H</th>
            <th class="table-warning">S</th>
            <th class="table-primary">I</th>
            <th class="table-danger">A</th>
            <th>%</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- 2. PANEL JURNAL MENGAJAR GURU -->
<div id="panelJurnal" class="d-none">
  <div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold no-print">Rekapitulasi Jurnal Mengajar Guru</div>
    <div class="table-responsive">
      <table class="table table-sm table-bordered table-hover align-middle mb-0" id="tblLapJurnal">
        <thead class="table-light">
          <tr>
            <th>No</th>
            <th>Tanggal</th>
            <th>Jam</th>
            <th>Kelas</th>
            <th>Mapel</th>
            <th>Guru</th>
            <th>Materi Pokok</th>
            <th>Kegiatan &amp; Catatan</th>
            <th>H/S/I/A</th>
            <th class="no-print">Foto</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- 3. PANEL REKAP PRESENSI GURU -->
<div id="panelPresensiGuru" class="d-none">
  <div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Ringkasan Presensi Guru Bulanan</div>
    <div class="table-responsive">
      <table class="table table-sm table-bordered table-hover align-middle mb-0" id="tblGuruSum">
        <thead class="table-light">
          <tr><th>No</th><th>NIP/NIS</th><th>Nama Guru</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Dinas Luar</th><th>Total</th></tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
  <div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Detail Harian Presensi Guru</div>
    <div class="table-responsive">
      <table class="table table-sm table-bordered table-hover align-middle mb-0" id="tblGuruDet">
        <thead class="table-light">
          <tr><th>Tanggal</th><th>Nama Guru</th><th>Status</th><th>Masuk</th><th>Pulang</th><th class="no-print">Lokasi</th><th>Keterangan</th></tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- 4. PANEL LAPORAN PERMASALAHAN & PENANGANAN KELAS -->
<div id="panelPermasalahan" class="d-none">
  <div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
      <span class="fw-semibold">Rekapitulasi Permasalahan &amp; Penanganan Kelas</span>
      <span class="small" id="lapMasalahSum"></span>
    </div>
    <div class="table-responsive">
      <table class="table table-sm table-bordered table-hover align-middle mb-0" id="tblLapMasalah">
        <thead class="table-light">
          <tr>
            <th>No</th>
            <th>Tanggal</th>
            <th>Kelas</th>
            <th>Pelapor</th>
            <th>Kategori</th>
            <th>Urgensi</th>
            <th>Deskripsi Permasalahan</th>
            <th>Status</th>
            <th>Catatan Tindak Lanjut &amp; Penindak</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Blok Tanda Tangan (hanya tampil saat Cetak / PDF) -->
<div class="d-none d-print-block mt-4 ttd-block">
  <div class="row text-center">
    <div class="col-6">
      <div>Mengetahui,</div>
      <div>Kepala Sekolah</div>
      <div style="height:68px"></div>
      <div class="fw-bold text-decoration-underline"><?= e($sekolah['kepsek_nama']) ?></div>
      <div class="small">NIP. <?= e($sekolah['kepsek_nip']) ?></div>
    </div>
    <div class="col-6">
      <div><?= e($sekolah['kota']) ?>, <?= e($tglCetakIndo) ?></div>
      <div id="ttdKananJabatan">Wali Kelas / Guru</div>
      <div style="height:68px"></div>
      <div class="fw-bold text-decoration-underline" id="ttdKananNama"><?= e($user['nama_lengkap']) ?></div>
      <div class="small" id="ttdKananNip">NIP. <?= e($user['nip_nis'] ?: '-') ?></div>
    </div>
  </div>
</div>

<script>
window.LAPORAN_CFG = <?= json_encode([
  'api'         => base_url('api/laporan.php'),
  'uploadBase'  => base_url('uploads/dokumentasi/'),
  'isAdmin'     => $isAdmin,
  'isWaliKelas' => $isWaliKelas,
  'userName'    => $user['nama_lengkap'],
  'userNip'     => $user['nip_nis'] ?: '-',
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
