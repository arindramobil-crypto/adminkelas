<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
$user = require_guru();
$pageTitle = 'Dashboard Guru';

$pdo    = db();
$guruId = (int)$user['id'];
$today  = date('Y-m-d');
$bulan  = date('Y-m');

// Konversi nama hari Inggris ke Indonesia secara otomatis
$mapHari = [
    'Monday'    => 'Senin',
    'Tuesday'   => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday'  => 'Kamis',
    'Friday'    => 'Jumat',
    'Saturday'  => 'Sabtu',
    'Sunday'    => 'Minggu',
];
$hariIni = $mapHari[date('l')] ?? 'Senin';

$stP = $pdo->prepare('SELECT * FROM presensi_guru WHERE guru_id = ? AND tanggal = ?');
$stP->execute([$guruId, $today]);
$presensiHariIni = $stP->fetch();

$stJml = $pdo->prepare('SELECT COUNT(*) FROM jurnal_kelas WHERE guru_id = ? AND tanggal LIKE ?');
$stJml->execute([$guruId, $bulan . '-%']);
$jmlJurnalBulan = (int)$stJml->fetchColumn();

// Jadwal mengajar hari ini (sekaligus cek apakah jurnal hari ini sudah terisi)
$jadwalHariIni = [];
if ($hariIni !== 'Minggu') {
    try {
        $stJad = $pdo->prepare(
            "SELECT jm.id, jm.jam_ke,
                    TIME_FORMAT(jm.jam_mulai, '%H:%i') AS jam_mulai,
                    TIME_FORMAT(jm.jam_selesai, '%H:%i') AS jam_selesai,
                    k.nama_kelas, m.kode_mapel, m.nama_mapel,
                    jk.id AS jurnal_id,
                    pmg.status_kehadiran_guru, pmg.menit_terlambat,
                    up.nama_lengkap AS guru_pengganti_nama
             FROM jadwal_mengajar jm
             JOIN kelas k ON k.id = jm.kelas_id
             JOIN mapel m ON m.id = jm.mapel_id
             LEFT JOIN jurnal_kelas jk
               ON jk.tanggal = ? AND jk.jam_ke = jm.jam_ke AND jk.kelas_id = jm.kelas_id AND jk.guru_id = jm.guru_id
             LEFT JOIN presensi_mengajar_guru pmg
               ON pmg.tanggal = ? AND pmg.jam_ke = jm.jam_ke AND pmg.kelas_id = jm.kelas_id
             LEFT JOIN users up ON up.id = pmg.guru_pengganti_id
             WHERE jm.guru_id = ? AND jm.hari = ?
             ORDER BY jm.jam_mulai ASC"
        );
        $stJad->execute([$today, $today, $guruId, $hariIni]);
        $jadwalHariIni = $stJad->fetchAll();
    } catch (PDOException $e) {
        $jadwalHariIni = [];
    }
}

$stRecent = $pdo->prepare(
    'SELECT j.tanggal, j.jam_ke, j.materi_pokok, k.nama_kelas, m.nama_mapel
     FROM jurnal_kelas j
     JOIN kelas k ON k.id = j.kelas_id
     JOIN mapel m ON m.id = j.mapel_id
     WHERE j.guru_id = ?
     ORDER BY j.tanggal DESC, j.id DESC
     LIMIT 5'
);
$stRecent->execute([$guruId]);
$jurnalTerbaru = $stRecent->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h4 class="mb-0">Halo, <?= e($user['nama_lengkap']) ?></h4>
  <span class="text-muted"><i class="bi bi-calendar-event me-1"></i><?= e($hariIni . ', ' . date('d/m/Y')) ?></span>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-6">
    <div class="card shadow-sm h-100">
      <div class="card-body">
        <h6 class="text-muted">Presensi Hari Ini</h6>
        <?php if (!$presensiHariIni): ?>
          <p class="mb-3">Anda belum mengisi presensi hari ini.</p>
          <a href="<?= e(base_url('guru/presensi.php')) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-geo-alt me-1"></i> Isi Presensi Sekarang
          </a>
        <?php else: ?>
          <div class="mb-2">
            <span class="badge bg-success"><?= e($presensiHariIni['status']) ?></span>
            <span class="ms-2">Masuk: <strong><?= e($presensiHariIni['jam_masuk'] ?? '-') ?></strong></span>
            <span class="ms-2">Pulang: <strong><?= e($presensiHariIni['jam_keluar'] ?? '-') ?></strong></span>
          </div>
          <a href="<?= e(base_url('guru/presensi.php')) ?>" class="btn btn-outline-primary btn-sm">
            <?= empty($presensiHariIni['jam_keluar']) ? 'Catat Absen Pulang' : 'Lihat Riwayat Presensi' ?>
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card shadow-sm h-100">
      <div class="card-body">
        <h6 class="text-muted">Jurnal Mengajar Bulan Ini</h6>
        <div class="display-6 mb-2"><?= $jmlJurnalBulan ?></div>
        <a href="<?= e(base_url('guru/jurnal_kelas.php')) ?>" class="btn btn-primary btn-sm">
          <i class="bi bi-journal-text me-1"></i> Kelola Jurnal &amp; Presensi Siswa
        </a>
      </div>
    </div>
  </div>
</div>

<!-- Card Jadwal Mengajar Hari Ini -->
<div class="card shadow-sm mb-4">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="bi bi-calendar-week me-1 text-primary"></i> Jadwal Mengajar Hari Ini (<?= e($hariIni) ?>)</span>
    <span class="badge rounded-pill text-bg-light border text-dark"><?= count($jadwalHariIni) ?> sesi</span>
  </div>
  <div class="card-body p-0">
    <?php if ($hariIni === 'Minggu'): ?>
      <div class="p-4 text-center text-muted small">Hari Minggu — tidak ada jadwal KBM reguler.</div>
    <?php elseif (!$jadwalHariIni): ?>
      <div class="p-4 text-center text-muted small">Tidak ada jadwal mengajar untuk Anda pada hari <?= e($hariIni) ?>.</div>
    <?php else: ?>
      <div class="list-group list-group-flush">
        <?php foreach ($jadwalHariIni as $jd): ?>
          <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
            <div>
              <div class="fw-semibold">
                <span class="badge text-bg-primary me-1">Jam <?= e($jd['jam_ke']) ?></span>
                <?= e($jd['nama_kelas']) ?> &mdash; <?= e($jd['nama_mapel']) ?>
              </div>
              <div class="small text-muted mt-1">
                <i class="bi bi-clock me-1"></i><?= e($jd['jam_mulai']) ?> - <?= e($jd['jam_selesai']) ?> WIB
                <span class="ms-2">(<?= e($jd['kode_mapel']) ?>)</span>
              </div>
            </div>
            <div>
              <?php if (!empty($jd['jurnal_id'])): ?>
                <?php if (($jd['status_kehadiran_guru'] ?? '') === 'Terlambat'): ?>
                  <span class="badge bg-warning text-dark me-2"><i class="bi bi-clock-history me-1"></i>Terlambat +<?= (int)$jd['menit_terlambat'] ?> mnt</span>
                <?php elseif (($jd['status_kehadiran_guru'] ?? '') === 'Digantikan Guru Piket'): ?>
                  <span class="badge bg-info text-dark me-2"><i class="bi bi-person-lines-fill me-1"></i>Digantikan <?= e($jd['guru_pengganti_nama'] ?? 'Piket') ?></span>
                <?php else: ?>
                  <span class="badge bg-success me-2"><i class="bi bi-check-circle me-1"></i>Hadir Mengajar</span>
                <?php endif; ?>
                <a href="<?= e(base_url('guru/jurnal_kelas.php')) ?>" class="btn btn-sm btn-outline-secondary">Lihat Riwayat</a>
              <?php elseif (!empty($jd['status_kehadiran_guru']) && $jd['status_kehadiran_guru'] !== 'Hadir Mengajar'): ?>
                <span class="badge bg-info text-dark me-2">
                  <?= e($jd['status_kehadiran_guru']) ?><?= !empty($jd['guru_pengganti_nama']) ? ' (' . e($jd['guru_pengganti_nama']) . ')' : '' ?>
                </span>
                <a href="<?= e(base_url('guru/jurnal_create.php?jadwal_id=' . (int)$jd['id'])) ?>" class="btn btn-sm btn-outline-primary">
                  <i class="bi bi-pencil-square me-1"></i> Isi Jurnal
                </a>
              <?php else: ?>
                <a href="<?= e(base_url('guru/jurnal_create.php?jadwal_id=' . (int)$jd['id'])) ?>" class="btn btn-sm btn-primary">
                  <i class="bi bi-lightning-charge-fill me-1"></i> Isi KBM Sekarang
                </a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-header bg-white fw-semibold">5 Jurnal Terbaru</div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr><th>Tanggal</th><th>Jam Ke</th><th>Kelas</th><th>Mapel</th><th>Materi Pokok</th></tr>
      </thead>
      <tbody>
        <?php if (!$jurnalTerbaru): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">Belum ada jurnal mengajar.</td></tr>
        <?php else: foreach ($jurnalTerbaru as $j): ?>
          <tr>
            <td><?= e($j['tanggal']) ?></td>
            <td><?= e($j['jam_ke']) ?></td>
            <td><?= e($j['nama_kelas']) ?></td>
            <td><?= e($j['nama_mapel']) ?></td>
            <td><?= e($j['materi_pokok']) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
