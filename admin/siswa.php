<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['admin', 'kurikulum', 'kesiswaan']);
$canGenerateAkun = has_role($user, ['admin', 'kurikulum']);
$pageTitle = 'Manajemen Data Siswa';
$useDataTables = true;
$extraScripts = ['assets/js/admin_siswa.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Manajemen Data Siswa</h4>
    <div class="text-muted small">Kelola siswa per kelas atau impor sekaligus melalui file CSV/Excel.</div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <select id="fltKelas" class="form-select form-select-sm" style="width:auto">
      <option value="0">Semua Kelas</option>
    </select>
    <button class="btn btn-success btn-sm" id="btnImport">
      <i class="bi bi-file-earmark-spreadsheet me-1"></i> Import CSV
    </button>
    <?php if ($canGenerateAkun): ?>
      <button class="btn btn-warning btn-sm text-dark fw-semibold" id="btnGenAkun">
        <i class="bi bi-person-plus-fill me-1"></i> Auto-Generate Akun Siswa
      </button>
    <?php endif; ?>
    <button class="btn btn-primary btn-sm" id="btnAdd">
      <i class="bi bi-plus-lg me-1"></i> Tambah Siswa
    </button>
  </div>
</div>

<div id="alertBox"></div>

<div class="card shadow-sm">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle w-100" id="tblSiswa">
        <thead class="table-light">
          <tr>
            <th style="width:45px">#</th>
            <th>NIS</th>
            <th>Nama Siswa</th>
            <th>L/P</th>
            <th>Kelas</th>
            <th>No. WA Ortu</th>
            <th>Akun Login</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tambah / Ubah Siswa -->
<div class="modal fade" id="modalSiswa" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmSiswa">
      <div class="modal-header">
        <h5 class="modal-title" id="titleSiswa">Tambah Siswa</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="siswaId" value="0">
        <div class="mb-3">
          <label class="form-label">NIS</label>
          <input type="text" name="nis" id="inpNis" class="form-control" required maxlength="30">
        </div>
        <div class="mb-3">
          <label class="form-label">Nama Siswa</label>
          <input type="text" name="nama_siswa" id="inpNama" class="form-control" required maxlength="100">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label">Jenis Kelamin</label>
            <select name="jenis_kelamin" id="inpJk" class="form-select" required>
              <option value="L">Laki-laki (L)</option>
              <option value="P">Perempuan (P)</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label">Status</label>
            <select name="status_aktif" id="inpStatus" class="form-select" required>
              <option value="1">Aktif</option>
              <option value="0">Nonaktif</option>
            </select>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label">Kelas</label>
          <select name="kelas_id" id="inpKelas" class="form-select">
            <option value="">- Pilih Kelas -</option>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">No. WhatsApp Orang Tua <span class="text-muted small">(opsional, untuk notifikasi presensi)</span></label>
          <input type="text" name="no_wa_ortu" id="inpWaOrtu" class="form-control" placeholder="081234567890" maxlength="20">
        </div>
        <div class="mb-0">
          <label class="form-label">Pengurus Kelas <span class="text-muted small">(Ketua / Sekretaris Kelas)</span></label>
          <select name="is_pengurus_kelas" id="inpPengurus" class="form-select">
            <option value="0">Siswa Reguler</option>
            <option value="1">Pengurus Kelas</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Import CSV Siswa -->
<div class="modal fade" id="modalImport" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmImport" enctype="multipart/form-data">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Import Data Siswa (CSV)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info small py-2">
          <div class="fw-semibold mb-1">Format kolom CSV:</div>
          <code>nis, nama_siswa, jenis_kelamin (L/P), nama_kelas, status_aktif (1/0), no_wa_ortu</code>
          <div class="mt-1">Dari Excel, pilih <strong>Save As &rarr; CSV UTF-8</strong> (pemisah koma <code>,</code> maupun titik koma <code>;</code> didukung otomatis). NIS yang sudah ada akan diperbarui.</div>
        </div>
        <div class="mb-3">
          <a href="<?= e(base_url('api/import_siswa.php?template=1')) ?>" class="btn btn-outline-success btn-sm">
            <i class="bi bi-download me-1"></i> Download Template CSV
          </a>
        </div>
        <div class="mb-3">
          <label class="form-label">Kelas Default <span class="text-muted small">(dipakai jika kolom nama_kelas di CSV kosong)</span></label>
          <select name="default_kelas_id" id="impDefaultKelas" class="form-select">
            <option value="0">- Ikuti kolom nama_kelas di CSV -</option>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label">Pilih File CSV</label>
          <input type="file" name="file_csv" id="inpFileCsv" class="form-control" accept=".csv,text/csv" required>
        </div>
        <div id="importResult" class="mt-3"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
        <button type="submit" class="btn btn-success" id="btnDoImport">Mulai Import</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Auto-Generate Akun Siswa -->
<div class="modal fade" id="modalGenAkun" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmGenAkun">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-person-plus-fill text-warning me-1"></i> Auto-Generate Akun Siswa</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info small py-2 mb-3">
          Akun login akan dibuat otomatis dengan role <strong>siswa</strong> menggunakan <strong>NIS</strong> sebagai <em>username</em> dan <em>password default</em>, serta terhubung langsung ke profil siswa.
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Target Pembuatan Akun</label>
          <select name="target" id="genTarget" class="form-select">
            <option value="all">Seluruh Siswa Aktif</option>
            <option value="pengurus">Khusus Pengurus Kelas (Ketua/Sekretaris)</option>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Filter Kelas</label>
          <select name="kelas_id" id="genKelas" class="form-select">
            <option value="0">Semua Kelas</option>
          </select>
        </div>
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" id="genResetPass" name="reset_password" value="1">
          <label class="form-check-label small" for="genResetPass">
            Reset password akun siswa yang sudah ada kembali ke NIS
          </label>
        </div>
        <div id="genResult" class="mt-3"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
        <button type="submit" class="btn btn-warning text-dark fw-semibold" id="btnDoGen">
          <i class="bi bi-lightning-charge-fill me-1"></i> Generate Akun Sekarang
        </button>
      </div>
    </form>
  </div>
</div>

<script>
window.SISWA_CFG = {
  api: <?= json_encode(base_url('api/crud.php')) ?>,
  importApi: <?= json_encode(base_url('api/import_siswa.php')) ?>,
  generateApi: <?= json_encode(base_url('api/generate_akun_siswa.php')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
