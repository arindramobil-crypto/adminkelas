<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth_check.php';

$user         = require_login();
$pageTitle    = 'Profil & Keamanan Akun';
$extraScripts = ['assets/js/profil.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0"><i class="bi bi-person-circle text-primary me-2"></i>Profil &amp; Keamanan Akun</h4>
    <div class="text-muted small">Perbarui data diri, foto profil, username, dan password akun Anda secara mandiri.</div>
  </div>
  <a href="<?= e(base_url(role_home_url((string)$user['role']))) ?>" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
  </a>
</div>

<div id="alertBox"></div>

<div class="row g-3">
  <!-- Kartu 1: Data Profil -->
  <div class="col-lg-7">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-person-lines-fill text-primary me-1"></i> Data Profil Akun
      </div>
      <div class="card-body">
        <form id="frmProfil" enctype="multipart/form-data">
          <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
            <div id="avatarPreviewWrap" class="flex-shrink-0">
              <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold fs-3" style="width:72px;height:72px" id="avatarInitials">
                <?= e(strtoupper(mb_substr(trim($user['nama_lengkap'] ?? 'U'), 0, 1))) ?>
              </div>
            </div>
            <div class="flex-grow-1 min-w-0">
              <div class="fw-bold fs-5 text-truncate" id="dispNama"><?= e($user['nama_lengkap']) ?></div>
              <div class="small text-muted mb-2">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="dispRole"><?= e(role_label((string)$user['role'])) ?></span>
                <span class="ms-1" id="dispKelasInfo"></span>
              </div>
              <label for="inpFoto" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-camera me-1"></i> Ganti Foto Profil
              </label>
              <input type="file" name="foto" id="inpFoto" class="d-none" accept="image/jpeg,image/png,image/webp">
              <span class="small text-muted ms-2 d-none d-sm-inline">JPG/PNG/WEBP maks 3 MB</span>
            </div>
          </div>

          <div class="row g-3">
            <div class="col-12">
              <label class="form-label small fw-semibold" for="inpNama">Nama Lengkap <span class="text-danger">*</span></label>
              <input type="text" name="nama_lengkap" id="inpNama" class="form-control" required maxlength="100">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold" for="inpUsername">Username Login <span class="text-danger">*</span></label>
              <input type="text" name="username" id="inpUsername" class="form-control" required minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}">
              <div class="form-text">Huruf, angka, titik, <code>_</code>, atau <code>-</code> (tanpa spasi).</div>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold" for="inpNip">NIP / NIS</label>
              <input type="text" name="nip_nis" id="inpNip" class="form-control" maxlength="30" placeholder="Opsional">
            </div>
            <div class="col-12 d-none" id="wrapWaOrtu">
              <label class="form-label small fw-semibold" for="inpWaOrtu">No. WhatsApp Orang Tua / Wali</label>
              <input type="text" name="no_wa_ortu" id="inpWaOrtu" class="form-control" maxlength="20" placeholder="081234567890">
            </div>
          </div>

          <div class="mt-4 d-flex justify-content-end">
            <button type="submit" class="btn btn-primary" id="btnSimpanProfil">
              <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan Profil
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Kartu 2: Ubah Password -->
  <div class="col-lg-5">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-shield-lock text-warning me-1"></i> Ubah Password
      </div>
      <div class="card-body">
        <div class="alert alert-light border small py-2 mb-3">
          Gunakan password minimal <strong>6 karakter</strong> yang sulit ditebak dan berbeda dari password default.
        </div>
        <form id="frmPassword" autocomplete="off">
          <div class="mb-3">
            <label class="form-label small fw-semibold" for="inpPassLama">Password Saat Ini <span class="text-danger">*</span></label>
            <div class="input-group">
              <input type="password" name="password_lama" id="inpPassLama" class="form-control" required autocomplete="current-password">
              <button type="button" class="btn btn-outline-secondary btn-toggle-pass" data-target="inpPassLama" aria-label="Tampilkan password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold" for="inpPassBaru">Password Baru <span class="text-danger">*</span></label>
            <div class="input-group">
              <input type="password" name="password_baru" id="inpPassBaru" class="form-control" required minlength="6" autocomplete="new-password">
              <button type="button" class="btn btn-outline-secondary btn-toggle-pass" data-target="inpPassBaru" aria-label="Tampilkan password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <div class="mb-4">
            <label class="form-label small fw-semibold" for="inpPassKonf">Konfirmasi Password Baru <span class="text-danger">*</span></label>
            <div class="input-group">
              <input type="password" name="password_konfirmasi" id="inpPassKonf" class="form-control" required minlength="6" autocomplete="new-password">
              <button type="button" class="btn btn-outline-secondary btn-toggle-pass" data-target="inpPassKonf" aria-label="Tampilkan password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <button type="submit" class="btn btn-warning text-dark fw-semibold w-100" id="btnSimpanPass">
            <i class="bi bi-key-fill me-1"></i> Perbarui Password
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
window.PROFIL_CFG = {
  api: <?= json_encode(base_url('api/profil.php')) ?>,
  fotoBase: <?= json_encode(base_url('uploads/profil/')) ?>
};
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
