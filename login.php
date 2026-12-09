<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth_check.php';

if ($u = current_user()) {
    header('Location: ' . base_url(role_home_url((string)$u['role'])));
    exit;
}

$flash   = get_flash();
$sekolah = require __DIR__ . '/config/sekolah.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk - Sistem Informasi Administrasi Kelas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= e(base_url('assets/css/style.css?v=2')) ?>" rel="stylesheet">
</head>
<body class="login-page d-flex align-items-center min-vh-100 py-4">
<div class="container">
  <div class="card border-0 shadow-lg login-card mx-auto">
    <div class="card-body p-4 p-sm-5">
      <div class="text-center mb-4">
        <?php if (!empty($sekolah['logo'])): ?>
          <img src="<?= e(base_url('uploads/logo/' . $sekolah['logo'])) ?>" alt="Logo Sekolah" class="mb-3" style="height:68px;width:auto;object-fit:contain">
        <?php else: ?>
          <div class="login-brand-icon mx-auto mb-3">
            <i class="bi bi-journal-check"></i>
          </div>
        <?php endif; ?>
        <h4 class="fw-bold mb-1"><?= e($sekolah['nama_sekolah']) ?></h4>
        <p class="text-muted small mb-0">Sistem Informasi Administrasi Kelas</p>
      </div>

      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> py-2 small d-flex align-items-center gap-2">
          <i class="bi bi-exclamation-circle-fill"></i>
          <span><?= e($flash['message']) ?></span>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('proses_login.php')) ?>" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <div class="mb-3">
          <label class="form-label small fw-semibold" for="inpUser">Username</label>
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
            <input type="text" id="inpUser" name="username" class="form-control" placeholder="Masukkan username" required autofocus>
          </div>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold" for="inpPass">Password</label>
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
            <input type="password" id="inpPass" name="password" class="form-control" placeholder="Masukkan password" required>
            <button type="button" class="btn btn-outline-secondary" id="togglePass" aria-label="Tampilkan password">
              <i class="bi bi-eye"></i>
            </button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
          <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
        </button>
      </form>

      <hr class="my-4">
      <div class="text-center">
        <div class="small text-muted mb-2">Siswa atau ingin cek jadwal pelajaran tanpa login?</div>
        <a href="<?= e(base_url('jadwal.php')) ?>" class="btn btn-outline-primary w-100 py-2 fw-semibold">
          <i class="bi bi-calendar-week me-1"></i> Lihat Jadwal Pelajaran (Siswa &amp; Guru)
        </a>
      </div>
    </div>
  </div>
</div>
<script>
document.getElementById('togglePass').addEventListener('click', function () {
  const inp = document.getElementById('inpPass');
  const icon = this.querySelector('i');
  const show = inp.type === 'password';
  inp.type = show ? 'text' : 'password';
  icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
});
</script>
</body>
</html>
