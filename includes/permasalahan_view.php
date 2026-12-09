<?php
/**
 * Shared view untuk Monitoring & Penyelesaian Permasalahan Kelas
 * Digunakan oleh:
 * - admin/permasalahan.php (/admin/permasalahan) -> mode 'admin'
 * - guru/masalah_kelas_binaan.php (/guru/masalah-kelas-binaan) -> mode 'wali_kelas'
 *
 * @var array  $user
 * @var string $masalahMode ('admin' | 'wali_kelas')
 * @var array  $kelasBinaan (opsional, untuk mode wali_kelas)
 */
$isAdminMode = ($masalahMode ?? 'admin') === 'admin';
$kelasBinaan = $kelasBinaan ?? [];
$isWali      = !$isAdminMode && count($kelasBinaan) > 0;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">
      <?= $isAdminMode ? 'Monitoring &amp; Penyelesaian Permasalahan Kelas' : 'Permasalahan Kelas Binaan (Wali Kelas)' ?>
    </h4>
    <div class="text-muted small">
      <?php if ($isAdminMode): ?>
        Pantau laporan kendala KBM, disiplin siswa, dan sarana kelas dari seluruh guru serta catat tindak lanjutnya.
      <?php elseif ($isWali): ?>
        Kelas binaan Anda: <strong><?= e(implode(', ', array_column($kelasBinaan, 'nama_kelas'))) ?></strong>. Tindak lanjuti masalah yang dilaporkan guru pengajar.
      <?php else: ?>
        Anda belum ditugaskan sebagai Wali Kelas. Anda tetap dapat melaporkan permasalahan kelas dan memantau status laporan Anda.
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(base_url('laporan.php')) ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-printer me-1"></i> Cetak / Ekspor Laporan
    </a>
    <button class="btn btn-primary btn-sm" id="btnTambahMasalah">
      <i class="bi bi-plus-lg me-1"></i> Lapor Masalah Baru
    </button>
  </div>
</div>

<div id="alertBox"></div>

<?php if (!$isAdminMode): ?>
  <ul class="nav nav-pills nav-fill mb-3 bg-white p-1 rounded border" id="scopeTabs" style="max-width:460px">
    <li class="nav-item">
      <button type="button" class="nav-link py-1 <?= $isWali ? 'active' : '' ?>" data-scope="binaan">
        <i class="bi bi-shield-check me-1"></i> Masalah Kelas Binaan
      </button>
    </li>
    <li class="nav-item">
      <button type="button" class="nav-link py-1 <?= !$isWali ? 'active' : '' ?>" data-scope="pelapor">
        <i class="bi bi-send me-1"></i> Laporan yang Saya Kirim
      </button>
    </li>
  </ul>
<?php endif; ?>

<!-- KPI Summary -->
<div class="row g-2 mb-3">
  <div class="col-6 col-md">
    <div class="card shadow-sm border-start border-4 border-secondary h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Total Laporan</div>
        <div class="fs-4 fw-bold" id="kpiTotal">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md">
    <div class="card shadow-sm border-start border-4 border-danger h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Status Baru</div>
        <div class="fs-4 fw-bold text-danger" id="kpiBaru">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md">
    <div class="card shadow-sm border-start border-4 border-warning h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Sedang Diproses</div>
        <div class="fs-4 fw-bold text-warning" id="kpiDiproses">0</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md">
    <div class="card shadow-sm border-start border-4 border-success h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Selesai</div>
        <div class="fs-4 fw-bold text-success" id="kpiSelesai">0</div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md">
    <div class="card shadow-sm border-start border-4 border-dark h-100">
      <div class="card-body py-2 px-3">
        <div class="text-muted" style="font-size:.75rem">Urgensi Tinggi/Kritis (Aktif)</div>
        <div class="fs-4 fw-bold text-danger" id="kpiKritis">0</div>
      </div>
    </div>
  </div>
</div>

<!-- Filter Bar -->
<div class="card shadow-sm mb-3">
  <div class="card-body py-2">
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1">Bulan <span class="text-muted">(opsional)</span></label>
        <input type="month" id="fltBulan" class="form-control form-control-sm" value="">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1">Kelas</label>
        <select id="fltKelas" class="form-select form-select-sm"><option value="0">Semua Kelas</option></select>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1">Kategori Masalah</label>
        <select id="fltKategori" class="form-select form-select-sm"><option value="">Semua Kategori</option></select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1">Status Penanganan</label>
        <select id="fltStatus" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <option value="Baru">Baru</option>
          <option value="Diproses">Diproses</option>
          <option value="Selesai">Selesai</option>
        </select>
      </div>
      <div class="col-12 col-md-2 d-flex gap-1">
        <button class="btn btn-primary btn-sm flex-grow-1" id="btnFilter">
          <i class="bi bi-funnel me-1"></i> Filter
        </button>
        <button class="btn btn-outline-secondary btn-sm" id="btnResetFilter" title="Reset filter">
          <i class="bi bi-arrow-counterclockwise"></i>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Tabel Daftar Permasalahan Kelas -->
<div class="card shadow-sm">
  <div class="card-header bg-white fw-semibold">
    <i class="bi bi-exclamation-octagon me-1 text-danger"></i> Daftar Permasalahan Kelas
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tblMasalah">
      <thead class="table-light">
        <tr>
          <th style="width:100px">Tanggal</th>
          <th>Kelas &amp; Pelapor</th>
          <th>Kategori &amp; Urgensi</th>
          <th>Deskripsi Permasalahan</th>
          <th style="width:125px">Status</th>
          <th>Catatan Tindak Lanjut</th>
          <th class="text-end" style="width:165px">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="7" class="text-center text-muted py-4">Memuat data permasalahan...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Tindak Lanjuti / Update Status -->
<div class="modal fade" id="modalTindak" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="frmTindak">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-check2-square me-1 text-primary"></i> Tindak Lanjuti / Update Status</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="tindakId" value="0">
        <div id="tindakRingkasan" class="alert alert-light border small mb-3"></div>

        <div class="mb-3">
          <label class="form-label small fw-semibold">Status Penanganan</label>
          <select name="status_penanganan" id="tindakStatus" class="form-select" required>
            <option value="Baru">Baru (Belum Ditangani)</option>
            <option value="Diproses">Diproses (Sedang Ditindaklanjuti)</option>
            <option value="Selesai">Selesai (Sudah Tertangani)</option>
          </select>
        </div>

        <div class="mb-0">
          <label class="form-label small fw-semibold">Catatan Tindak Lanjut <span class="text-danger">*</span></label>
          <textarea name="catatan_tindak_lanjut" id="tindakCatatan" class="form-control" rows="4" required
            placeholder="Contoh: Siswa sudah dipanggil dan dilakukan pembinaan bersama orang tua, atau Kabel HDMI proyektor sudah diganti teknisi sarpras."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success" id="btnSimpanTindak">
          <i class="bi bi-check-circle me-1"></i> Simpan Tindak Lanjut
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Lapor Permasalahan Baru -->
<div class="modal fade" id="modalBaru" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="frmBaru">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-1 text-warning"></i> Lapor Permasalahan Kelas</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Tanggal</label>
            <input type="date" name="tanggal" id="baruTanggal" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Kelas</label>
            <select name="kelas_id" id="baruKelas" class="form-select" required></select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Siswa Terkait <span class="text-muted fw-normal">(opsional)</span></label>
            <select name="siswa_id" id="baruSiswa" class="form-select">
              <option value="0">- Umum / Tidak spesifik siswa -</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Kategori Masalah</label>
            <select name="kategori_masalah" id="baruKategori" class="form-select" required></select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Tingkat Urgensi</label>
            <select name="tingkat_urgensi" id="baruUrgensi" class="form-select" required></select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Deskripsi Permasalahan</label>
            <textarea name="deskripsi_masalah" id="baruDeskripsi" class="form-control" rows="3" required
              placeholder="Jelaskan kronologi kejadian, kendala sarana/prasarana, atau permasalahan siswa secara ringkas dan jelas..."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSimpanBaru">
          <i class="bi bi-send me-1"></i> Kirim Laporan
        </button>
      </div>
    </form>
  </div>
</div>

<script>
window.MASALAH_CFG = <?= json_encode([
  'api'          => base_url('api/permasalahan.php'),
  'mode'         => $isAdminMode ? 'admin' : 'wali_kelas',
  'isAdmin'      => $isAdminMode,
  'userRole'     => (string)($user['role'] ?? ''),
  'readOnly'     => !$isAdminMode ? false : (($user['role'] ?? '') === 'kepsek'),
  'isWali'       => $isWali,
  'defaultScope' => $isAdminMode ? 'all' : ($isWali ? 'binaan' : 'pelapor'),
  'today'        => date('Y-m-d'),
], JSON_UNESCAPED_UNICODE) ?>;
</script>
