<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_guru();
$pageTitle = 'Jurnal Kelas & Presensi Siswa';
$extraScripts = ['assets/js/jurnal_kelas.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Jurnal Kelas &amp; Presensi Siswa</h4>
    <div class="text-muted small">Isi jurnal mengajar sekaligus presensi siswa dalam satu langkah.</div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <input type="month" id="filterBulan" class="form-control form-control-sm" style="width:auto" value="<?= e(date('Y-m')) ?>">
    <a href="<?= e(base_url('guru/jurnal_create.php')) ?>" class="btn btn-primary btn-sm">
      <i class="bi bi-lightning-charge-fill me-1"></i> Form KBM 1 Layar
    </a>
    <button class="btn btn-outline-primary btn-sm" id="btnAdd">
      <i class="bi bi-plus-lg me-1"></i> Modal Cepat
    </button>
  </div>
</div>

<div id="alertBox"></div>

<div class="card shadow-sm">
  <div class="card-header bg-white fw-semibold">
    <i class="bi bi-journal-text me-1"></i> Riwayat Jurnal Mengajar
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblJurnal">
      <thead class="table-light">
        <tr>
          <th>Tanggal</th>
          <th>Jam Ke</th>
          <th>Kelas</th>
          <th>Mapel</th>
          <th>Materi Pokok</th>
          <th>Status KBM</th>
          <th>H / S / I / A / B</th>
          <th>Foto</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- Modal Form Tambah / Edit Jurnal & Presensi Siswa -->
<div class="modal fade" id="modalJurnal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-fullscreen-md-down modal-dialog-scrollable">
    <form class="modal-content" id="frmJurnal" enctype="multipart/form-data">
      <div class="modal-header">
        <h5 class="modal-title" id="modalTitle">Isi Jurnal Kelas</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="inpId" value="0">
        <input type="hidden" name="jadwal_id" id="inpJadwalId" value="0">
        <input type="hidden" name="waktu_scan_masuk" id="inpWaktuScan" value="">
        <input type="hidden" name="lokasi_kelas_gps" id="inpGpsKelas" value="">

        <!-- Banner Real-Time Status Kehadiran Mengajar & GPS Kelas -->
        <div id="kbmStatusBanner" class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3 small">
          <div id="kbmEvalText">
            <i class="bi bi-clock-history me-1 text-primary"></i>
            <span>Waktu masuk tercatat otomatis saat form dibuka.</span>
          </div>
          <div class="d-flex align-items-center gap-2">
            <span id="gpsStatusBadge" class="badge text-bg-light border text-muted">
              <i class="bi bi-geo-alt me-1"></i>Mencari GPS kelas...
            </span>
            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="btnRefreshGps" title="Ambil ulang lokasi GPS">
              <i class="bi bi-crosshair"></i>
            </button>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-6 col-md-3">
            <label class="form-label small fw-semibold">Tanggal</label>
            <input type="date" name="tanggal" id="inpTanggal" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold">Jam Ke-</label>
            <input type="text" name="jam_ke" id="inpJamKe" class="form-control" placeholder="1-2" required maxlength="20">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Kelas</label>
            <select name="kelas_id" id="inpKelas" class="form-select" required></select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Mata Pelajaran</label>
            <select name="mapel_id" id="inpMapel" class="form-select" required></select>
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-semibold">Materi Pokok</label>
            <input type="text" name="materi_pokok" id="inpMateri" class="form-control" placeholder="Contoh: Konfigurasi Routing Statis" required maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Foto Dokumentasi KBM <span class="text-muted fw-normal">(otomatis dikompres)</span></label>
            <input type="file" id="inpFoto" class="form-control" accept="image/*" capture="environment">
            <div id="fotoInfo" class="small text-muted mt-1"></div>
            <div id="fotoPreview" class="mt-2"></div>
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-semibold">Kegiatan Pembelajaran</label>
            <textarea name="kegiatan_pembelajaran" id="inpKegiatan" class="form-control" rows="2" placeholder="Ringkasan aktivitas KBM di kelas..."></textarea>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Catatan Kejadian Khusus <span class="text-muted fw-normal">(opsional)</span></label>
            <textarea name="catatan_kejadian" id="inpCatatan" class="form-control" rows="2" placeholder="Kendala sarana, siswa perlu bimbingan, dll..."></textarea>
          </div>

          <div class="col-12">
            <div class="border rounded p-2 px-3 bg-light">
              <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" id="chkLaporMasalah" name="lapor_masalah" value="1">
                <label class="form-check-label small fw-semibold" for="chkLaporMasalah">
                  <i class="bi bi-exclamation-triangle text-warning me-1"></i>
                  Laporkan sebagai Permasalahan Kelas (diteruskan ke Admin &amp; Wali Kelas)
                </label>
              </div>
              <div class="row g-2 mt-2 d-none" id="wrapMasalahJurnal">
                <div class="col-md-4">
                  <label class="form-label small mb-1">Kategori Masalah</label>
                  <select name="masalah_kategori" id="inpMasalahKategori" class="form-select form-select-sm">
                    <option value="Kedisiplinan/Sikap Siswa">Kedisiplinan/Sikap Siswa</option>
                    <option value="Keterlambatan/Bolos Jam Pelajaran">Keterlambatan/Bolos Jam Pelajaran</option>
                    <option value="Kesulitan Belajar">Kesulitan Belajar</option>
                    <option value="Sarana &amp; Prasarana">Sarana &amp; Prasarana</option>
                    <option value="Kebersihan/Lingkungan">Kebersihan/Lingkungan</option>
                    <option value="Lainnya">Lainnya</option>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label small mb-1">Tingkat Urgensi</label>
                  <select name="masalah_urgensi" id="inpMasalahUrgensi" class="form-select form-select-sm">
                    <option value="Rendah">Rendah</option>
                    <option value="Sedang" selected>Sedang</option>
                    <option value="Tinggi">Tinggi</option>
                    <option value="Kritis">Kritis</option>
                  </select>
                </div>
                <div class="col-md-5">
                  <label class="form-label small mb-1">Siswa Terkait <span class="text-muted fw-normal">(opsional)</span></label>
                  <select name="masalah_siswa_id" id="inpMasalahSiswa" class="form-select form-select-sm">
                    <option value="0">- Umum / Tidak spesifik siswa -</option>
                  </select>
                </div>
                <div class="col-12">
                  <label class="form-label small mb-1">Deskripsi Permasalahan</label>
                  <textarea name="masalah_deskripsi" id="inpMasalahDeskripsi" class="form-control form-control-sm" rows="2" placeholder="Jelaskan kendala/masalah yang perlu ditindaklanjuti (jika kosong, otomatis menyalin Catatan Kejadian Khusus)..."></textarea>
                </div>
              </div>
            </div>
          </div>
        </div>

        <hr>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div>
            <h6 class="mb-0 d-inline">Presensi Siswa</h6>
            <span class="ms-2 small" id="liveSummary">
              <span class="badge bg-success">H: 0</span>
              <span class="badge bg-warning text-dark">S: 0</span>
              <span class="badge bg-primary">I: 0</span>
              <span class="badge bg-danger">A: 0</span>
              <span class="badge bg-dark">B: 0</span>
            </span>
          </div>
          <button type="button" class="btn btn-sm btn-outline-success" id="btnAllHadir">
            <i class="bi bi-check2-all me-1"></i> Semua Hadir
          </button>
        </div>

        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle mb-0" id="tblPresensiSiswa">
            <thead class="table-light">
              <tr>
                <th style="width:38px">#</th>
                <th style="width:105px">NIS</th>
                <th>Nama Siswa</th>
                <th style="width:205px">Status (H / S / I / A / B)</th>
                <th>Keterangan</th>
              </tr>
            </thead>
            <tbody>
              <tr><td colspan="5" class="text-center text-muted py-3">Pilih kelas terlebih dahulu untuk memuat daftar siswa.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSimpan">
          <i class="bi bi-save me-1"></i> Simpan Jurnal &amp; Presensi
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Lihat Detail Jurnal -->
<div class="modal fade" id="modalDetail" tabindex="-1">
  <div class="modal-dialog modal-lg modal-fullscreen-md-down modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-journal-check me-1"></i> Detail Jurnal Kelas</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="detailBody">
        <p class="text-muted">Memuat...</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-primary btn-sm" id="btnDetailEdit">
          <i class="bi bi-pencil me-1"></i> Edit Jurnal Ini
        </button>
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<script>
window.JURNAL_CFG = {
  api: <?= json_encode(base_url('api/jurnal.php')) ?>,
  jadwalApi: <?= json_encode(base_url('api/jadwal.php')) ?>,
  uploadBase: <?= json_encode(base_url('uploads/dokumentasi/')) ?>,
  today: <?= json_encode(date('Y-m-d')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
