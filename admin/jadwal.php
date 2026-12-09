<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['admin', 'kurikulum']);
$pageTitle = 'Jadwal Mengajar Guru';
$useDataTables = true;
$extraScripts = ['assets/js/admin_jadwal.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Jadwal Mengajar Guru</h4>
    <div class="text-muted small">Kelola jadwal pelajaran per hari &amp; guru, atau impor sekaligus via CSV.</div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <select id="fltHari" class="form-select form-select-sm" style="width:auto">
      <option value="">Semua Hari</option>
      <option value="Senin">Senin</option>
      <option value="Selasa">Selasa</option>
      <option value="Rabu">Rabu</option>
      <option value="Kamis">Kamis</option>
      <option value="Jumat">Jumat</option>
      <option value="Sabtu">Sabtu</option>
    </select>
    <select id="fltGuru" class="form-select form-select-sm" style="width:auto">
      <option value="0">Semua Guru</option>
    </select>
    <button class="btn btn-success btn-sm" id="btnImport">
      <i class="bi bi-file-earmark-spreadsheet me-1"></i> Import CSV
    </button>
    <button class="btn btn-primary btn-sm" id="btnAdd">
      <i class="bi bi-plus-lg me-1"></i> Tambah Jadwal
    </button>
  </div>
</div>

<div id="alertBox"></div>

<div class="card shadow-sm">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle w-100" id="tblJadwal">
        <thead class="table-light">
          <tr>
            <th style="width:40px">#</th>
            <th>Hari</th>
            <th>Jam Ke</th>
            <th>Waktu</th>
            <th>Kelas</th>
            <th>Mata Pelajaran</th>
            <th>Guru Pengampu</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tambah / Edit Jadwal -->
<div class="modal fade" id="modalJadwal" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmJadwal">
      <div class="modal-header">
        <h5 class="modal-title" id="titleJadwal">Tambah Jadwal</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="jadwalId" value="0">
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Hari</label>
            <select name="hari" id="inpHari" class="form-select" required>
              <option value="Senin">Senin</option>
              <option value="Selasa">Selasa</option>
              <option value="Rabu">Rabu</option>
              <option value="Kamis">Kamis</option>
              <option value="Jumat">Jumat</option>
              <option value="Sabtu">Sabtu</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Jam Ke-</label>
            <input type="text" name="jam_ke" id="inpJamKe" class="form-control" placeholder="1-2" required maxlength="20">
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Jam Mulai</label>
            <input type="time" name="jam_mulai" id="inpMulai" class="form-control" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Jam Selesai</label>
            <input type="time" name="jam_selesai" id="inpSelesai" class="form-control" required>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Kelas</label>
          <select name="kelas_id" id="inpKelas" class="form-select" required></select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Mata Pelajaran</label>
          <select name="mapel_id" id="inpMapel" class="form-select" required></select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Guru Pengampu</label>
          <select name="guru_id" id="inpGuru" class="form-select" required></select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Import CSV Jadwal -->
<div class="modal fade" id="modalImport" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmImport" enctype="multipart/form-data">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Import Jadwal Mengajar (CSV)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info small py-2">
          <div class="fw-semibold mb-1">Format kolom CSV:</div>
          <code>hari, jam_ke, jam_mulai, jam_selesai, nama_kelas, kode_mapel, username_guru</code>
          <div class="mt-1">Kolom mapel menerima <strong>kode atau nama mapel</strong>; kolom guru menerima <strong>username atau nama lengkap</strong>. Pemisah <code>,</code> dan <code>;</code> didukung otomatis.</div>
        </div>
        <div class="mb-3">
          <a href="<?= e(base_url('api/jadwal.php?action=template')) ?>" class="btn btn-outline-success btn-sm">
            <i class="bi bi-download me-1"></i> Download Template CSV
          </a>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Pilih File CSV</label>
          <input type="file" name="file_csv" class="form-control" accept=".csv,text/csv" required>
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

<script>
window.JADWAL_CFG = {
  api: <?= json_encode(base_url('api/jadwal.php')) ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
