<?php
/** @var array $user */
$role        = strtolower((string)($user['role'] ?? 'guru'));
$roleLabel   = function_exists('role_label') ? role_label($role) : ucfirst($role);
$homeUrl     = function_exists('role_home_url') ? role_home_url($role) : 'guru/index.php';
$sekolahSide = require __DIR__ . '/../config/sekolah.php';

/**
 * Definisi menu navigasi dinamis berdasarkan 8 role pengguna:
 * admin, guru, siswa, bk, kurikulum, kesiswaan, sarpras, kepsek.
 */
$menuByRole = [
    'admin' => [
        ['url' => 'admin/index.php',           'label' => 'Dashboard',          'icon' => 'bi-speedometer2'],
        ['url' => 'admin/guru.php',            'label' => 'Manajemen User',     'icon' => 'bi-person-badge'],
        ['url' => 'admin/kelas_mapel.php',     'label' => 'Kelas & Mapel',      'icon' => 'bi-journal-bookmark'],
        ['url' => 'admin/siswa.php',           'label' => 'Data Siswa',         'icon' => 'bi-people'],
        ['url' => 'admin/jadwal.php',          'label' => 'Jadwal Mengajar',    'icon' => 'bi-calendar-week'],
        ['url' => 'admin/piket_kelas.php',         'label' => 'Piket & Pengganti',  'icon' => 'bi-person-lines-fill'],
        ['url' => 'admin/permasalahan.php',        'label' => 'Permasalahan Kelas', 'icon' => 'bi-exclamation-octagon'],
        ['url' => 'admin/monitoring_guru.php', 'label' => 'Monitoring Guru',    'icon' => 'bi-geo-alt'],
        ['url' => 'laporan.php',               'label' => 'Laporan & Rekap',    'icon' => 'bi-file-earmark-bar-graph'],
        ['url' => 'admin/pengaturan.php',      'label' => 'Pengaturan Sekolah', 'icon' => 'bi-gear'],
    ],
    'kurikulum' => [
        ['url' => 'kurikulum/index.php',       'label' => 'Dashboard Kurikulum', 'icon' => 'bi-mortarboard'],
        ['url' => 'admin/kelas_mapel.php',     'label' => 'Kelas & Mapel',       'icon' => 'bi-journal-bookmark'],
        ['url' => 'admin/siswa.php',           'label' => 'Data Siswa & Akun',   'icon' => 'bi-people'],
        ['url' => 'admin/jadwal.php',          'label' => 'Jadwal Mengajar',     'icon' => 'bi-calendar-week'],
        ['url' => 'admin/piket_kelas.php',         'label' => 'Piket & Pengganti',   'icon' => 'bi-person-lines-fill'],
        ['url' => 'admin/monitoring_guru.php', 'label' => 'Monitoring Guru',     'icon' => 'bi-geo-alt'],
        ['url' => 'laporan.php',               'label' => 'Laporan & Rekap',     'icon' => 'bi-file-earmark-bar-graph'],
    ],
    'kesiswaan' => [
        ['url' => 'kesiswaan/index.php',      'label' => 'Monitoring Kesiswaan','icon' => 'bi-shield-exclamation'],
        ['url' => 'admin/siswa.php',           'label' => 'Data Siswa',          'icon' => 'bi-people'],
        ['url' => 'admin/piket_kelas.php',         'label' => 'Piket & Pengganti',   'icon' => 'bi-person-lines-fill'],
        ['url' => 'admin/permasalahan.php',        'label' => 'Semua Permasalahan',  'icon' => 'bi-exclamation-octagon'],
        ['url' => 'laporan.php',               'label' => 'Laporan & Rekap',     'icon' => 'bi-file-earmark-bar-graph'],
    ],
    'bk' => [
        ['url' => 'kesiswaan/index.php',      'label' => 'Monitoring BK',       'icon' => 'bi-shield-exclamation'],
        ['url' => 'admin/permasalahan.php',        'label' => 'Semua Permasalahan',  'icon' => 'bi-exclamation-octagon'],
        ['url' => 'laporan.php',               'label' => 'Laporan & Rekap',     'icon' => 'bi-file-earmark-bar-graph'],
    ],
    'sarpras' => [
        ['url' => 'sarpras/index.php','label' => 'Inventaris Masalah',  'icon' => 'bi-tools'],
        ['url' => 'laporan.php',               'label' => 'Laporan & Rekap',     'icon' => 'bi-file-earmark-bar-graph'],
    ],
    'kepsek' => [
        ['url' => 'kepsek/index.php',          'label' => 'Dashboard Eksekutif', 'icon' => 'bi-award'],
        ['url' => 'kurikulum/index.php',       'label' => 'Ringkasan Kurikulum', 'icon' => 'bi-mortarboard'],
        ['url' => 'kesiswaan/index.php',      'label' => 'Monitoring BK/Siswa', 'icon' => 'bi-shield-exclamation'],
        ['url' => 'sarpras/index.php','label' => 'Masalah Sarpras',     'icon' => 'bi-tools'],
        ['url' => 'admin/piket_kelas.php',         'label' => 'Piket & Pengganti',   'icon' => 'bi-person-lines-fill'],
        ['url' => 'admin/monitoring_guru.php', 'label' => 'Monitoring Guru',     'icon' => 'bi-geo-alt'],
        ['url' => 'laporan.php',               'label' => 'Laporan & Rekap',     'icon' => 'bi-file-earmark-bar-graph'],
    ],
    'guru' => [
        ['url' => 'guru/index.php',            'label' => 'Dashboard',               'icon' => 'bi-speedometer2'],
        ['url' => 'guru/jadwal.php',           'label' => 'Jadwal Pelajaran',        'icon' => 'bi-calendar-week'],
        ['url' => 'guru/presensi.php',         'label' => 'Presensi Saya',           'icon' => 'bi-geo-alt'],
        ['url' => 'guru/jurnal_kelas.php',     'label' => 'Jurnal & Presensi Siswa', 'icon' => 'bi-journal-text'],
        ['url' => 'guru/masalah_kelas_binaan.php', 'label' => 'Masalah Kelas Binaan',    'icon' => 'bi-exclamation-octagon'],
        ['url' => 'laporan.php',               'label' => 'Laporan & Rekap',         'icon' => 'bi-file-earmark-bar-graph'],
    ],
    'siswa' => [
        ['url' => 'siswa/index.php',           'label' => 'Portal Siswa',       'icon' => 'bi-speedometer2'],
        ['url' => 'jadwal.php',                    'label' => 'Jadwal Pelajaran',   'icon' => 'bi-calendar-week'],
    ],
];

$menus    = $menuByRole[$role] ?? $menuByRole['guru'];
$curUri   = $_SERVER['REQUEST_URI'] ?? '';
$uriPath  = parse_url($curUri, PHP_URL_PATH) ?: $curUri;
$initials = strtoupper(mb_substr(trim($user['nama_lengkap'] ?? 'U'), 0, 1));
?>
<aside class="offcanvas-lg offcanvas-start app-sidebar no-print" tabindex="-1" id="appSidebar" aria-labelledby="appSidebarLabel">
  <div class="offcanvas-header border-bottom border-white border-opacity-10">
    <a class="d-flex align-items-center gap-2 text-white text-decoration-none fw-bold" href="<?= e(base_url($homeUrl)) ?>" id="appSidebarLabel">
      <span class="sidebar-logo"><i class="bi bi-journal-check"></i></span>
      <span>Admin Kelas</span>
    </a>
    <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="Tutup menu"></button>
  </div>

  <div class="offcanvas-body d-flex flex-column p-0">
    <div class="d-none d-lg-flex align-items-center gap-2 px-3 py-3 border-bottom border-white border-opacity-10">
      <a class="d-flex align-items-center gap-2 text-white text-decoration-none fw-bold fs-6 overflow-hidden" href="<?= e(base_url($homeUrl)) ?>">
        <?php if (!empty($sekolahSide['logo'])): ?>
          <img src="<?= e(base_url('uploads/logo/' . $sekolahSide['logo'])) ?>" alt="Logo" style="width:34px;height:34px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;flex-shrink:0">
        <?php else: ?>
          <span class="sidebar-logo flex-shrink-0"><i class="bi bi-journal-check"></i></span>
        <?php endif; ?>
        <span class="text-truncate"><?= e($sekolahSide['nama_sekolah']) ?></span>
      </a>
    </div>

    <div class="px-3 pt-3 pb-1 text-uppercase small text-white-50 fw-semibold" style="font-size:.7rem;letter-spacing:.06em">
      Menu <?= e($roleLabel) ?>
    </div>

    <nav class="nav flex-column px-2 gap-1 flex-grow-1">
      <?php foreach ($menus as $m): ?>
        <?php
          // Alias clean URL -> file asli, agar menu tetap menyala di kedua bentuk URL
          $aliases = [
            '/jadwal' => '/jadwal.php', '/guru/jadwal' => '/guru/jadwal.php',
            '/siswa/dashboard' => '/siswa/index.php', '/kepsek/dashboard' => '/kepsek/index.php',
            '/kurikulum/dashboard' => '/kurikulum/index.php', '/kesiswaan/monitoring' => '/kesiswaan/index.php',
            '/sarpras/inventaris-masalah' => '/sarpras/index.php', '/admin/piket-kelas' => '/admin/piket_kelas.php',
            '/admin/permasalahan' => '/admin/permasalahan.php', '/guru/masalah-kelas-binaan' => '/guru/masalah_kelas_binaan.php',
            '/guru/jurnal/create' => '/guru/jurnal_create.php', '/profil' => '/profil.php',
          ];
          $normPath = rtrim($uriPath, '/');
          foreach ($aliases as $alias => $file) {
              if (str_ends_with($normPath, $alias)) { $normPath = substr($normPath, 0, -strlen($alias)) . $file; break; }
          }
          $isAct = str_ends_with($normPath, '/' . $m['url'])
              || ($m['url'] === 'guru/jurnal_kelas.php' && str_ends_with($normPath, '/guru/jurnal_create.php'));
          $active = $isAct ? ' active' : '';
        ?>
        <a class="nav-link sidebar-link<?= $active ?>" href="<?= e(base_url($m['url'])) ?>">
          <i class="bi <?= e($m['icon']) ?>"></i>
          <span><?= e($m['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="p-2 px-3 mt-auto border-top border-white border-opacity-10 flex-shrink-0">
      <a href="<?= e(base_url('profil.php')) ?>" class="d-flex align-items-center gap-2 mb-2 text-decoration-none sidebar-link px-2 py-1<?= str_ends_with($normPath ?? $uriPath, '/profil.php') ? ' active' : '' ?>" title="Ubah Profil &amp; Password">
        <?php if (!empty($user['foto'])): ?>
          <img src="<?= e(base_url('uploads/profil/' . $user['foto'])) ?>" alt="Foto" class="rounded-circle flex-shrink-0" style="width:34px;height:34px;object-fit:cover">
        <?php else: ?>
          <div class="avatar-circle flex-shrink-0"><?= e($initials) ?></div>
        <?php endif; ?>
        <div class="overflow-hidden flex-grow-1">
          <div class="text-white small fw-semibold text-truncate sidebar-user-name"><?= e($user['nama_lengkap']) ?></div>
          <div class="text-white-50" style="font-size:.75rem"><?= e($roleLabel) ?></div>
        </div>
        <i class="bi bi-pencil-square text-white-50 small"></i>
      </a>
      <div class="d-flex gap-1">
        <a class="btn btn-outline-light btn-sm flex-grow-1" href="<?= e(base_url('profil.php')) ?>">
          <i class="bi bi-person-gear me-1"></i> Profil
        </a>
        <a class="btn btn-outline-light btn-sm flex-grow-1" href="<?= e(base_url('logout.php')) ?>">
          <i class="bi bi-box-arrow-left me-1"></i> Keluar
        </a>
      </div>
    </div>
  </div>
</aside>
