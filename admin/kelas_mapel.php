<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_roles(['admin', 'kurikulum']);
$pageTitle = 'Kelas & Mata Pelajaran';
$useDataTables = true;
$extraScripts = ['assets/js/admin_kelas_mapel.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
  <h4 class="mb-0">Manajemen Kelas &amp; Mata Pelajaran</h4>
  <div class="text-muted small">Kelola daftar kelas beserta wali kelas dan daftar mata pelajaran.</div>
</div>

<div id="alertBox"></div>

<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item">
    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabKelas" type="button">
      <i class="bi bi-door-open me-1"></i> Daftar Kelas
    </button>
  </li>
  <li class="nav-item">
    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMapel" type="button">
      <i class="bi bi-book me-1"></i> Mata Pelajaran
    </button>
  </li>
</ul>

<div class="tab-content">
  <!-- Tab Kelas -->
  <div class="tab-pane fade show active" id="tabKelas">
    <div class="card shadow-sm">
      <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Data Kelas</span>
        <button class="btn btn-primary btn-sm" id="btnAddKelas">
          <i class="bi bi-plus-lg me-1"></i> Tambah Kelas
        </button>
      </div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="tblKelas">
            <thead class="table-light">
              <tr>
                <th style="width:45px">#</th>
                <th>Nama Kelas</th>
                <th>Wali Kelas</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Tab Mapel -->
  <div class="tab-pane fade" id="tabMapel">
    <div class="card shadow-sm">
      <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Data Mata Pelajaran</span>
        <button class="btn btn-primary btn-sm" id="btnAddMapel">
          <i class="bi bi-plus-lg me-1"></i> Tambah Mapel
        </button>
      </div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="tblMapel">
            <thead class="table-light">
              <tr>
                <th style="width:45px">#</th>
                <th style="width:140px">Kode Mapel</th>
                <th>Nama Mata Pelajaran</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Modal Kelas -->
<div class="modal fade" id="modalKelas" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmKelas">
      <div class="modal-header">
        <h5 class="modal-title" id="titleKelas">Tambah Kelas</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="kelasId" value="0">
        <div class="mb-3">
          <label class="form-label">Nama Kelas</label>
          <input type="text" name="nama_kelas" id="inpNamaKelas" class="form-control" placeholder="Contoh: X TKJ 1" required maxlength="50">
        </div>
        <div class="mb-3">
          <label class="form-label">Wali Kelas</label>
          <select name="wali_kelas_id" id="inpWali" class="form-select">
            <option value="">- Belum ditetapkan -</option>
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

<!-- Modal Mapel -->
<div class="modal fade" id="modalMapel" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmMapel">
      <div class="modal-header">
        <h5 class="modal-title" id="titleMapel">Tambah Mata Pelajaran</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="mapelId" value="0">
        <div class="mb-3">
          <label class="form-label">Kode Mapel</label>
          <input type="text" name="kode_mapel" id="inpKodeMapel" class="form-control" placeholder="Contoh: MTK-X" required maxlength="20">
        </div>
        <div class="mb-3">
          <label class="form-label">Nama Mata Pelajaran</label>
          <input type="text" name="nama_mapel" id="inpNamaMapel" class="form-control" placeholder="Contoh: Matematika" required maxlength="100">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script>
window.KM_CFG = { api: <?= json_encode(base_url('api/crud.php')) ?> };
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
