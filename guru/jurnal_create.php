<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_guru();

$pdo      = db();
$guruId   = (int)$user['id'];
$jadwalId = (int)($_GET['jadwal_id'] ?? 0);
$editId   = (int)($_GET['id'] ?? 0);

$kelasList = $pdo->query('SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll();
$mapelList = $pdo->query('SELECT id, kode_mapel, nama_mapel FROM mapel ORDER BY nama_mapel')->fetchAll();

// Pre-fill dari jadwal_mengajar jika datang dari tombol "Isi Jurnal Sekarang"
$prefillJadwal = null;
if ($jadwalId > 0 && $editId === 0) {
    $stJ = $pdo->prepare(
        "SELECT jm.id, jm.hari, jm.jam_ke,
                TIME_FORMAT(jm.jam_mulai, '%H:%i') AS jam_mulai,
                TIME_FORMAT(jm.jam_selesai, '%H:%i') AS jam_selesai,
                jm.kelas_id, jm.mapel_id, k.nama_kelas, m.kode_mapel, m.nama_mapel
         FROM jadwal_mengajar jm
         JOIN kelas k ON k.id = jm.kelas_id
         JOIN mapel m ON m.id = jm.mapel_id
         WHERE jm.id = ? AND jm.guru_id = ?
         LIMIT 1"
    );
    $stJ->execute([$jadwalId, $guruId]);
    $prefillJadwal = $stJ->fetch() ?: null;
}

$pageTitle    = $editId > 0 ? 'Edit Administrasi KBM' : 'Form KBM Terpadu';
$extraScripts = ['assets/js/jurnal_kbm_create.js'];
require __DIR__ . '/../includes/header.php';
?>
<style>
  .kbm-wrap { max-width: 820px; margin: 0 auto; padding-bottom: 92px; }
  .kbm-step-badge {
    width: 28px; height: 28px; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: .85rem; flex-shrink: 0;
  }
  .kbm-siswa-item {
    border-bottom: 1px solid #eef1f5;
    padding: .65rem .85rem;
    transition: background-color .15s ease;
  }
  .kbm-siswa-item:last-child { border-bottom: 0; }
  .kbm-siswa-item.is-flagged { background-color: #fff8e6; }
  .kbm-status-group .btn {
    min-width: 40px; padding: .38rem .5rem; font-weight: 700; font-size: .85rem;
  }
  .kbm-camera-btn {
    border: 2px dashed #0d6efd; background: #f4f8ff; border-radius: .75rem;
    padding: .9rem; text-align: center; cursor: pointer; display: block;
    transition: background-color .15s ease;
  }
  .kbm-camera-btn:hover { background: #e8f1ff; }
  .kbm-sticky-bar {
    position: fixed; bottom: 0; left: 0; right: 0; z-index: 1030;
    background: rgba(255,255,255,.96); backdrop-filter: blur(8px);
    border-top: 1px solid #dee2e6; padding: .65rem 1rem;
    box-shadow: 0 -4px 16px rgba(15,23,42,.08);
  }
  @media (min-width: 992px) {
    .kbm-sticky-bar { left: 260px; }
  }
</style>

<div class="kbm-wrap">
  <!-- Header Ringkas -->
  <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
    <div>
      <h5 class="mb-0 fw-bold">
        <i class="bi bi-lightning-charge-fill text-primary me-1"></i>
        <?= $editId > 0 ? 'Edit Administrasi KBM' : 'Form KBM Terpadu' ?>
      </h5>
      <div class="text-muted small">Isi presensi guru, jurnal, presensi siswa &amp; kendala kelas dalam 1 layar.</div>
    </div>
    <a href="<?= e(base_url('guru/jurnal_kelas.php')) ?>" class="btn btn-outline-secondary btn-sm text-nowrap">
      <i class="bi bi-arrow-left me-1"></i> Riwayat
    </a>
  </div>

  <div id="alertBox"></div>

  <form id="frmKbmTerpadu" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="id" id="inpId" value="<?= $editId ?>">
    <input type="hidden" name="jadwal_id" id="inpJadwalId" value="<?= $prefillJadwal ? (int)$prefillJadwal['id'] : 0 ?>">
    <input type="hidden" name="waktu_scan_masuk" id="inpWaktuScan" value="">
    <input type="hidden" name="lokasi_kelas_gps" id="inpGpsKelas" value="">

    <!-- =================================================================== -->
    <!-- KARTU 1: PRESENSI GURU PENGAJAR                                     -->
    <!-- =================================================================== -->
    <div class="card shadow-sm mb-3 border-0">
      <div class="card-header bg-white d-flex justify-content-between align-items-center py-2 px-3">
        <div class="d-flex align-items-center gap-2">
          <span class="kbm-step-badge bg-primary text-white">1</span>
          <span class="fw-semibold">Presensi Guru Pengajar</span>
        </div>
        <span class="badge text-bg-light border text-dark font-monospace" id="liveClock">--:--:-- WIB</span>
      </div>
      <div class="card-body p-3">
        <!-- Info Guru + Status Check-in Real-time -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-2 px-3 rounded bg-light border mb-3">
          <div>
            <div class="small text-muted">Guru Pengajar</div>
            <div class="fw-semibold"><?= e($user['nama_lengkap']) ?></div>
          </div>
          <div class="text-sm-end">
            <div class="small text-muted">Lokasi GPS Kelas</div>
            <div class="d-flex align-items-center gap-1 justify-content-sm-end">
              <span id="gpsStatusBadge" class="badge text-bg-light border text-muted">
                <i class="bi bi-geo-alt me-1"></i>Mencari GPS...
              </span>
              <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="btnRefreshGps" title="Segarkan GPS">
                <i class="bi bi-crosshair"></i>
              </button>
            </div>
          </div>
        </div>

        <!-- Banner Evaluasi Keterlambatan Otomatis -->
        <div id="kbmStatusBanner" class="alert alert-light border py-2 px-3 mb-3 small">
          <span id="kbmEvalText"><i class="bi bi-clock-history text-primary me-1"></i>Waktu check-in tercatat otomatis saat halaman dibuka.</span>
        </div>

        <div class="row g-2">
          <div class="col-6 col-sm-4">
            <label class="form-label small fw-semibold mb-1">Tanggal</label>
            <input type="date" name="tanggal" id="inpTanggal" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
          </div>
          <div class="col-6 col-sm-3">
            <label class="form-label small fw-semibold mb-1">Jam Ke-</label>
            <input type="text" name="jam_ke" id="inpJamKe" class="form-control" placeholder="1-2" required maxlength="20"
                   value="<?= e($prefillJadwal['jam_ke'] ?? '') ?>">
          </div>
          <div class="col-12 col-sm-5">
            <label class="form-label small fw-semibold mb-1">Kelas</label>
            <select name="kelas_id" id="inpKelas" class="form-select" required>
              <option value="">- Pilih Kelas -</option>
              <?php foreach ($kelasList as $k): ?>
                <option value="<?= (int)$k['id'] ?>" <?= ($prefillJadwal && (int)$prefillJadwal['kelas_id'] === (int)$k['id']) ? 'selected' : '' ?>>
                  <?= e($k['nama_kelas']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold mb-1">Mata Pelajaran</label>
            <select name="mapel_id" id="inpMapel" class="form-select" required>
              <option value="">- Pilih Mata Pelajaran -</option>
              <?php foreach ($mapelList as $m): ?>
                <option value="<?= (int)$m['id'] ?>" <?= ($prefillJadwal && (int)$prefillJadwal['mapel_id'] === (int)$m['id']) ? 'selected' : '' ?>>
                  <?= e($m['kode_mapel'] . ' - ' . $m['nama_mapel']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>
    </div>

    <!-- =================================================================== -->
    <!-- KARTU 2: JURNAL MENGAJAR & KAMERA DOKUMENTASI                       -->
    <!-- =================================================================== -->
    <div class="card shadow-sm mb-3 border-0">
      <div class="card-header bg-white d-flex align-items-center gap-2 py-2 px-3">
        <span class="kbm-step-badge bg-primary text-white">2</span>
        <span class="fw-semibold">Jurnal Mengajar</span>
      </div>
      <div class="card-body p-3">
        <div class="mb-3">
          <label class="form-label small fw-semibold mb-1">Materi Pokok <span class="text-danger">*</span></label>
          <input type="text" name="materi_pokok" id="inpMateri" class="form-control" required maxlength="255"
                 placeholder="Contoh: Konfigurasi Routing Statis / Persamaan Kuadrat">
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold mb-1">Ringkasan Kegiatan Belajar</label>
          <textarea name="kegiatan_pembelajaran" id="inpKegiatan" class="form-control" rows="2"
                    placeholder="Contoh: Penjelasan konsep, praktik kelompok, dan kuis singkat..."></textarea>
        </div>

        <div class="mb-0">
          <label class="form-label small fw-semibold mb-1">Foto Dokumentasi Kelas <span class="text-muted fw-normal">(otomatis dikompres)</span></label>
          <input type="file" id="inpFoto" class="d-none" accept="image/*" capture="environment">
          <label for="inpFoto" class="kbm-camera-btn mb-1">
            <i class="bi bi-camera-fill fs-3 text-primary d-block mb-1"></i>
            <span class="fw-semibold text-primary">Ambil Foto Dokumentasi KBM</span>
            <span class="d-block small text-muted">Ketuk untuk membuka kamera smartphone</span>
          </label>
          <div id="fotoInfo" class="small text-muted"></div>
          <div id="fotoPreview" class="mt-2"></div>
        </div>
      </div>
    </div>

    <!-- =================================================================== -->
    <!-- KARTU 3: PRESENSI SISWA CEPAT (H / S / I / A / B)                   -->
    <!-- =================================================================== -->
    <div class="card shadow-sm mb-3 border-0">
      <div class="card-header bg-white py-2 px-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="d-flex align-items-center gap-2">
            <span class="kbm-step-badge bg-primary text-white">3</span>
            <span class="fw-semibold">Presensi Siswa</span>
          </div>
          <button type="button" class="btn btn-success btn-sm fw-semibold" id="btnAllHadir">
            <i class="bi bi-check2-all me-1"></i> Semua Hadir
          </button>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
          <div class="small" id="liveSummary">
            <span class="badge bg-success">H: 0</span>
            <span class="badge bg-warning text-dark">S: 0</span>
            <span class="badge bg-primary">I: 0</span>
            <span class="badge bg-danger">A: 0</span>
            <span class="badge bg-dark">B: 0</span>
          </div>
          <div class="input-group input-group-sm" style="max-width:220px">
            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
            <input type="search" id="cariSiswa" class="form-control" placeholder="Cari nama siswa...">
          </div>
        </div>
        <div class="text-muted mt-1" style="font-size:.73rem">
          <strong>H</strong>=Hadir &bull; <strong>S</strong>=Sakit &bull; <strong>I</strong>=Izin &bull; <strong>A</strong>=Alpa &bull; <strong>B</strong>=Bolos jam pelajaran. Cukup tekan tombol selain <strong>H</strong> pada siswa yang tidak hadir/bolos.
        </div>
      </div>
      <div class="card-body p-0" id="listPresensiSiswa">
        <div class="text-center text-muted py-4 small">Pilih kelas pada Kartu 1 untuk memuat daftar siswa.</div>
      </div>
    </div>

    <!-- =================================================================== -->
    <!-- KARTU 4: PERMASALAHAN DI KELAS (TOGGLE SWITCH)                      -->
    <!-- =================================================================== -->
    <div class="card shadow-sm mb-3 border-0">
      <div class="card-header bg-white d-flex justify-content-between align-items-center py-2 px-3">
        <div class="d-flex align-items-center gap-2">
          <span class="kbm-step-badge bg-warning text-dark">4</span>
          <span class="fw-semibold">Permasalahan di Kelas</span>
        </div>
        <div class="form-check form-switch mb-0 d-flex align-items-center gap-2">
          <input class="form-check-input" type="checkbox" role="switch" id="chkLaporMasalah" name="lapor_masalah" value="1" style="width:2.6em;height:1.35em;cursor:pointer">
          <label class="form-check-label small fw-semibold" for="chkLaporMasalah" id="lblSwitchMasalah">Tidak</label>
        </div>
      </div>
      <div class="card-body p-3">
        <div class="small text-muted" id="hintMasalahOff">
          Geser tombol ke <strong>Ya</strong> jika ada kendala disiplin siswa, sarana prasarana (proyektor/AC/kursi), atau kejadian khusus yang perlu ditindaklanjuti Admin/Wali Kelas.
        </div>

        <div id="wrapMasalahDinamis" class="d-none">
          <div class="row g-2">
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">Kategori Masalah <span class="text-danger">*</span></label>
              <select name="masalah_kategori" id="inpMasalahKategori" class="form-select">
                <option value="Kedisiplinan/Sikap Siswa">Kedisiplinan/Sikap Siswa</option>
                <option value="Keterlambatan/Bolos Jam Pelajaran">Keterlambatan/Bolos Jam Pelajaran</option>
                <option value="Kesulitan Belajar">Kesulitan Belajar</option>
                <option value="Sarana &amp; Prasarana">Sarana &amp; Prasarana</option>
                <option value="Kebersihan/Lingkungan">Kebersihan/Lingkungan</option>
                <option value="Lainnya">Lainnya</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">Siswa Terkait <span class="text-muted fw-normal">(opsional)</span></label>
              <select name="masalah_siswa_id" id="inpMasalahSiswa" class="form-select">
                <option value="0">- Umum / Tidak spesifik siswa -</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold mb-1">Tingkat Urgensi <span class="text-danger">*</span></label>
              <div class="btn-group w-100" role="group">
                <input type="radio" class="btn-check" name="masalah_urgensi" id="urgRendah" value="Rendah">
                <label class="btn btn-outline-secondary btn-sm fw-semibold" for="urgRendah">Rendah</label>
                <input type="radio" class="btn-check" name="masalah_urgensi" id="urgSedang" value="Sedang" checked>
                <label class="btn btn-outline-info btn-sm fw-semibold" for="urgSedang">Sedang</label>
                <input type="radio" class="btn-check" name="masalah_urgensi" id="urgTinggi" value="Tinggi">
                <label class="btn btn-outline-warning btn-sm fw-semibold" for="urgTinggi">Tinggi</label>
                <input type="radio" class="btn-check" name="masalah_urgensi" id="urgKritis" value="Kritis">
                <label class="btn btn-outline-danger btn-sm fw-semibold" for="urgKritis">Kritis</label>
              </div>
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold mb-1">Deskripsi Masalah <span class="text-danger">*</span></label>
              <textarea name="masalah_deskripsi" id="inpMasalahDeskripsi" class="form-control" rows="3"
                        placeholder="Jelaskan masalah secara ringkas, misal: Kabel HDMI proyektor rusak / Siswa X keluar kelas tanpa izin..."></textarea>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Sticky Bottom Bar: 1 Klik Simpan Semua 4 Kartu -->
    <div class="kbm-sticky-bar">
      <div class="kbm-wrap p-0 d-flex align-items-center justify-content-between gap-2">
        <div class="d-none d-sm-block small text-muted" id="stickyInfo">
          Pastikan 4 kartu telah diperiksa sebelum menyimpan.
        </div>
        <button type="submit" class="btn btn-primary btn-lg fw-semibold flex-grow-1 flex-sm-grow-0 px-4" id="btnSimpanKbm">
          <i class="bi bi-check2-circle me-1"></i> Simpan Administrasi KBM
        </button>
      </div>
    </div>
  </form>
</div>

<script>
window.KBM_CREATE_CFG = <?= json_encode([
  'api'         => base_url('api/jurnal.php'),
  'uploadBase'  => base_url('uploads/dokumentasi/'),
  'riwayatUrl'  => base_url('guru/jurnal_kelas.php'),
  'dashboardUrl'=> base_url('guru/index.php'),
  'editId'      => $editId,
  'jadwalId'    => $prefillJadwal ? (int)$prefillJadwal['id'] : 0,
  'today'       => date('Y-m-d'),
], JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
