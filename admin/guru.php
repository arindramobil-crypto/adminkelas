<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_admin();
$pageTitle = 'Manajemen Guru & Admin';
$useDataTables = true;
$extraScripts = ['assets/js/admin_guru.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Manajemen Guru &amp; Admin</h4>
    <div class="text-muted small">Kelola akun pengguna, role, dan reset password.</div>
  </div>
  <button class="btn btn-primary btn-sm" id="btnAdd">
    <i class="bi bi-plus-lg me-1"></i> Tambah Pengguna
  </button>
</div>

<div id="alertBox"></div>

<div class="card shadow-sm">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle w-100" id="tblGuru">
        <thead class="table-light">
          <tr>
            <th style="width:45px">#</th>
            <th>Nama Lengkap</th>
            <th>NIP / NIS</th>
            <th>Username</th>
            <th>Role</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tambah / Ubah Pengguna -->
<div class="modal fade" id="modalUser" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="frmUser" autocomplete="off">
      <div class="modal-header">
        <h5 class="modal-title" id="modalUserTitle">Tambah Pengguna</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="inpId" value="0">
        <div class="mb-3">
          <label class="form-label">Nama Lengkap</label>
          <input type="text" name="nama_lengkap" id="inpNama" class="form-control" required maxlength="100">
        </div>
        <div class="mb-3">
          <label class="form-label">NIP / NIS</label>
          <input type="text" name="nip_nis" id="inpNip" class="form-control" maxlength="30" placeholder="Opsional">
        </div>
        <div class="mb-3">
          <label class="form-label">Username</label>
          <input type="text" name="username" id="inpUsername" class="form-control" required maxlength="50">
        </div>
        <div class="mb-3">
          <label class="form-label">Role</label>
          <select name="role" id="inpRole" class="form-select" required>
            <option value="guru">Guru</option>
            <option value="admin">Administrator</option>
            <option value="kurikulum">Waka Kurikulum</option>
            <option value="kesiswaan">Waka Kesiswaan</option>
            <option value="bk">Guru BK</option>
            <option value="sarpras">Waka Sarpras</option>
            <option value="kepsek">Kepala Sekolah</option>
            <option value="siswa">Siswa</option>
          </select>
        </div>
        <div class="mb-3" id="wrapPassword">
          <label class="form-label">Password <span class="text-muted small" id="passHint">(minimal 6 karakter)</span></label>
          <input type="password" name="password" id="inpPassword" class="form-control" minlength="6" autocomplete="new-password">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Reset Password -->
<div class="modal fade" id="modalReset" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <form class="modal-content" id="frmReset" autocomplete="off">
      <div class="modal-header">
        <h5 class="modal-title">Reset Password</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="resetId" value="0">
        <p class="small text-muted mb-2">Pengguna: <strong id="resetNama"></strong></p>
        <div class="mb-2">
          <label class="form-label small">Password Baru</label>
          <div class="input-group input-group-sm">
            <input type="text" id="resetPass" class="form-control" required minlength="6" placeholder="Min. 6 karakter">
            <button type="button" class="btn btn-outline-secondary" id="btnDefaultPass" title="Isi guru123">guru123</button>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-warning btn-sm">Reset Sekarang</button>
      </div>
    </form>
  </div>
</div>

<script>
window.GURU_CFG = {
  api: <?= json_encode(base_url('api/crud.php')) ?>,
  myId: <?= (int)$user['id'] ?>
};
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
