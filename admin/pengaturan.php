<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
require_once __DIR__ . '/../includes/WhatsappService.php';
$user = require_admin();

$sekolah   = require __DIR__ . '/../config/sekolah.php';
$uploadDir = __DIR__ . '/../uploads/logo';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        set_flash('danger', 'Token CSRF tidak valid. Silakan muat ulang halaman.');
        header('Location: ' . base_url('admin/pengaturan.php'));
        exit;
    }

    // Aksi Tes Kirim WA
    if (($_POST['form_action'] ?? '') === 'test_wa') {
        $noTes = trim((string)($_POST['test_wa_number'] ?? ''));
        if ($noTes === '') {
            set_flash('warning', 'Masukkan nomor WhatsApp tujuan tes terlebih dahulu.');
        } elseif (empty($sekolah['wa_api_url'])) {
            set_flash('warning', 'Simpan URL Endpoint API WhatsApp terlebih dahulu sebelum mengirim tes.');
        } else {
            $wa  = new WhatsappService((string)$sekolah['wa_api_url'], (string)($sekolah['wa_api_token'] ?? ''));
            $msg = "*TES NOTIFIKASI WHATSAPP*\n"
                 . $sekolah['nama_sekolah'] . "\n"
                 . "Koneksi gateway WhatsApp berhasil pada " . date('d/m/Y H:i:s') . " WIB.";
            $res = $wa->send($noTes, $msg);
            if ($res['ok']) {
                set_flash('success', 'Pesan tes berhasil dikirim ke ' . WhatsappService::normalizeNumber($noTes) . '.');
            } else {
                set_flash('danger', 'Gagal mengirim pesan tes: ' . ($res['error'] ?? ('HTTP ' . ($res['http_code'] ?? 0))));
            }
        }
        header('Location: ' . base_url('admin/pengaturan.php'));
        exit;
    }

    $instansi     = trim((string)($_POST['instansi'] ?? ''));
    $namaSekolah  = trim((string)($_POST['nama_sekolah'] ?? ''));
    $alamat       = trim((string)($_POST['alamat'] ?? ''));
    $websiteEmail = trim((string)($_POST['website_email'] ?? ''));
    $kota         = trim((string)($_POST['kota'] ?? ''));
    $kepsekNama   = trim((string)($_POST['kepsek_nama'] ?? ''));
    $kepsekNip    = trim((string)($_POST['kepsek_nip'] ?? ''));
    $hapusLogo    = !empty($_POST['hapus_logo']);

    $waAktif   = !empty($_POST['wa_aktif']) ? 1 : 0;
    $waApiUrl  = trim((string)($_POST['wa_api_url'] ?? ''));
    $waToken   = trim((string)($_POST['wa_api_token'] ?? ''));
    $waTrigger = ($_POST['wa_status_trigger'] ?? 'A') === 'A,S,I' ? 'A,S,I' : 'A';

    if ($namaSekolah === '' || $alamat === '' || $kepsekNama === '') {
        set_flash('danger', 'Nama Sekolah, Alamat, dan Nama Kepala Sekolah wajib diisi.');
        header('Location: ' . base_url('admin/pengaturan.php'));
        exit;
    }

    if ($waApiUrl !== '' && !filter_var($waApiUrl, FILTER_VALIDATE_URL)) {
        set_flash('danger', 'Format URL Endpoint API WhatsApp tidak valid.');
        header('Location: ' . base_url('admin/pengaturan.php'));
        exit;
    }

    $logoName = $sekolah['logo'] ?? null;
    $oldLogo  = $logoName;

    if ($hapusLogo && $logoName) {
        $oldPath = $uploadDir . DIRECTORY_SEPARATOR . basename($logoName);
        if (is_file($oldPath)) @unlink($oldPath);
        $logoName = null;
        $oldLogo  = null;
    }

    if (!empty($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['logo'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            set_flash('danger', 'Gagal mengunggah logo sekolah.');
            header('Location: ' . base_url('admin/pengaturan.php'));
            exit;
        }
        if ($f['size'] > 2 * 1024 * 1024) {
            set_flash('danger', 'Ukuran logo maksimal 2 MB.');
            header('Location: ' . base_url('admin/pengaturan.php'));
            exit;
        }
        $finfo  = new finfo(FILEINFO_MIME_TYPE);
        $mime   = $finfo->file($f['tmp_name']);
        $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        if (!isset($extMap[$mime])) {
            set_flash('danger', 'Format logo harus PNG, JPG, atau WEBP.');
            header('Location: ' . base_url('admin/pengaturan.php'));
            exit;
        }
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $newLogo = 'logo_sekolah_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $extMap[$mime];
        if (!move_uploaded_file($f['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $newLogo)) {
            set_flash('danger', 'Tidak dapat menyimpan file logo di server.');
            header('Location: ' . base_url('admin/pengaturan.php'));
            exit;
        }
        $logoName = $newLogo;
    }

    $st = db()->prepare(
        'UPDATE pengaturan_sekolah
         SET instansi = ?, nama_sekolah = ?, alamat = ?, website_email = ?,
             kota = ?, kepsek_nama = ?, kepsek_nip = ?, logo = ?,
             wa_api_url = ?, wa_api_token = ?, wa_aktif = ?, wa_status_trigger = ?
         WHERE id = 1'
    );
    $st->execute([
        mb_substr($instansi !== '' ? $instansi : 'PEMERINTAH PROVINSI / YAYASAN PENDIDIKAN', 0, 150),
        mb_substr($namaSekolah, 0, 150),
        mb_substr($alamat, 0, 255),
        $websiteEmail !== '' ? mb_substr($websiteEmail, 0, 150) : null,
        mb_substr($kota !== '' ? $kota : 'Jakarta', 0, 80),
        mb_substr($kepsekNama, 0, 120),
        mb_substr($kepsekNip !== '' ? $kepsekNip : '-', 0, 50),
        $logoName,
        $waApiUrl !== '' ? mb_substr($waApiUrl, 0, 255) : null,
        $waToken !== '' ? mb_substr($waToken, 0, 255) : null,
        $waAktif,
        $waTrigger,
    ]);

    if ($logoName !== $oldLogo && !empty($oldLogo)) {
        $oldPath = $uploadDir . DIRECTORY_SEPARATOR . basename($oldLogo);
        if (is_file($oldPath)) @unlink($oldPath);
    }

    set_flash('success', 'Pengaturan sekolah dan konfigurasi WhatsApp berhasil disimpan.');
    header('Location: ' . base_url('admin/pengaturan.php'));
    exit;
}

$sekolah   = get_sekolah(true);
$flash     = get_flash();
$pageTitle = 'Pengaturan Sekolah';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
  <h4 class="mb-0">Pengaturan Identitas Sekolah &amp; WhatsApp Gateway</h4>
  <div class="text-muted small">Kelola identitas kop laporan, logo sekolah, dan notifikasi WhatsApp otomatis ke orang tua siswa.</div>
</div>

<?php if ($flash): ?>
  <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible">
    <?= e($flash['message']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <form method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

          <h6 class="fw-bold mb-3 text-primary"><i class="bi bi-building me-1"></i> Identitas Sekolah</h6>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Instansi / Dinas / Yayasan</label>
            <input type="text" name="instansi" class="form-control" value="<?= e($sekolah['instansi']) ?>" maxlength="150">
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Nama Sekolah</label>
            <input type="text" name="nama_sekolah" class="form-control" value="<?= e($sekolah['nama_sekolah']) ?>" required maxlength="150">
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Alamat Lengkap</label>
            <textarea name="alamat" class="form-control" rows="2" required maxlength="255"><?= e($sekolah['alamat']) ?></textarea>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-md-8">
              <label class="form-label small fw-semibold">Website / Email</label>
              <input type="text" name="website_email" class="form-control" value="<?= e($sekolah['website_email'] ?? '') ?>" maxlength="150">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Kota (tanggal TTD)</label>
              <input type="text" name="kota" class="form-control" value="<?= e($sekolah['kota']) ?>" maxlength="80">
            </div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-md-7">
              <label class="form-label small fw-semibold">Nama Kepala Sekolah</label>
              <input type="text" name="kepsek_nama" class="form-control" value="<?= e($sekolah['kepsek_nama']) ?>" required maxlength="120">
            </div>
            <div class="col-md-5">
              <label class="form-label small fw-semibold">NIP Kepala Sekolah</label>
              <input type="text" name="kepsek_nip" class="form-control" value="<?= e($sekolah['kepsek_nip'] ?? '-') ?>" maxlength="50">
            </div>
          </div>

          <div class="mb-4">
            <label class="form-label small fw-semibold">Logo Sekolah (PNG/JPG/WEBP, maks 2 MB)</label>
            <input type="file" name="logo" class="form-control" accept="image/png,image/jpeg,image/webp">
            <?php if (!empty($sekolah['logo'])): ?>
              <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="hapus_logo" value="1" id="chkHapusLogo">
                <label class="form-check-label small text-danger" for="chkHapusLogo">Hapus logo saat ini</label>
              </div>
            <?php endif; ?>
          </div>

          <hr>

          <h6 class="fw-bold mb-3 text-success"><i class="bi bi-whatsapp me-1"></i> Notifikasi WhatsApp Otomatis</h6>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" role="switch" id="swWaAktif" name="wa_aktif" value="1" <?= !empty($sekolah['wa_aktif']) ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="swWaAktif">Aktifkan Notifikasi WhatsApp Otomatis ke Orang Tua</label>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">URL Endpoint API WhatsApp</label>
            <input type="url" name="wa_api_url" class="form-control" value="<?= e($sekolah['wa_api_url'] ?? '') ?>" placeholder="https://api.fonnte.com/send" maxlength="255">
            <div class="form-text">Mendukung Fonnte, Wablas, maupun server Baileys / WA-Gateway mandiri milik sekolah.</div>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">API Token / Secret Key</label>
            <input type="password" name="wa_api_token" class="form-control" value="<?= e($sekolah['wa_api_token'] ?? '') ?>" placeholder="Masukkan token gateway WA" maxlength="255" autocomplete="new-password">
          </div>

          <div class="mb-4">
            <label class="form-label small fw-semibold">Kirim Notifikasi Untuk Status</label>
            <select name="wa_status_trigger" class="form-select">
              <option value="A" <?= ($sekolah['wa_status_trigger'] ?? 'A') === 'A' ? 'selected' : '' ?>>Hanya Alpa (A)</option>
              <option value="A,S,I" <?= ($sekolah['wa_status_trigger'] ?? 'A') === 'A,S,I' ? 'selected' : '' ?>>Semua Tidak Hadir: Alpa (A), Sakit (S), dan Izin (I)</option>
            </select>
          </div>

          <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i> Simpan Semua Pengaturan
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- Kolom Kanan: Pratinjau Kop & Tes WA -->
  <div class="col-lg-5">
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-eye me-1"></i> Pratinjau Kop Surat Laporan
      </div>
      <div class="card-body">
        <div class="d-flex align-items-center gap-3 border-bottom border-dark border-2 pb-2 mb-3">
          <?php if (!empty($sekolah['logo'])): ?>
            <img src="<?= e(base_url('uploads/logo/' . $sekolah['logo'])) ?>" alt="Logo Sekolah" style="height:64px;width:64px;object-fit:contain">
          <?php else: ?>
            <div class="bg-light border rounded d-flex align-items-center justify-content-center text-muted" style="height:64px;width:64px;flex-shrink:0">
              <i class="bi bi-building fs-3"></i>
            </div>
          <?php endif; ?>
          <div class="text-center flex-grow-1">
            <div class="text-uppercase" style="font-size:.7rem"><?= e($sekolah['instansi']) ?></div>
            <div class="fw-bold text-uppercase"><?= e($sekolah['nama_sekolah']) ?></div>
            <div class="text-muted" style="font-size:.72rem"><?= e($sekolah['alamat']) ?></div>
            <?php if (!empty($sekolah['website_email'])): ?>
              <div class="text-muted" style="font-size:.68rem"><?= e($sekolah['website_email']) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <div class="small text-muted">
          <div><strong>Kepala Sekolah:</strong> <?= e($sekolah['kepsek_nama']) ?></div>
          <div><strong>NIP:</strong> <?= e($sekolah['kepsek_nip'] ?? '-') ?></div>
          <div><strong>Status WA Gateway:</strong>
            <?= !empty($sekolah['wa_aktif']) ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Nonaktif</span>' ?>
          </div>
        </div>
      </div>
    </div>

    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-send-check me-1 text-success"></i> Tes Koneksi WhatsApp Gateway
      </div>
      <div class="card-body">
        <form method="post">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="form_action" value="test_wa">
          <div class="mb-2">
            <label class="form-label small fw-semibold">Nomor WA Tujuan Tes</label>
            <input type="text" name="test_wa_number" class="form-control form-control-sm" placeholder="081234567890" required>
            <div class="form-text">Otomatis dikonversi ke format <code>628xxx</code>.</div>
          </div>
          <button type="submit" class="btn btn-outline-success btn-sm w-100">
            <i class="bi bi-whatsapp me-1"></i> Kirim Pesan Tes
          </button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
