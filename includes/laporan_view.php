<?php
/** @var array $user */
$isAdmin = $user['role'] === 'admin';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
  <h4 class="mb-0">Laporan &amp; Rekapitulasi</h4>
  <div class="d-flex gap-2">
    <button class="btn btn-success btn-sm" id="btnExport">Export CSV (Excel)</button>
    <button class="btn btn-outline-secondary btn-sm" id="btnPrint">Cetak / PDF</button>
  </div>
</div>

<div class="d-none d-print-block mb-3 border-bottom pb-2">
  <h4 class="mb-0" id="printTitle">Laporan Administrasi Kelas</h4>
  <div class="small text-muted" id="printSub"></div>
</div>

<div id="alertBox" class="no-print"></div>

<ul class="nav nav-tabs mb-3 no-print" id="lapTabs" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-tab="presensi_guru" type="button">Presensi Guru</button></li>
  <li class="nav-item"><button class="nav-link" data-tab="presensi_siswa" type="button">Presensi Siswa</button></li>
  <li class="nav-item"><button class="nav-link" data-tab="jurnal" type="button">Jurnal Kelas</button></li>
</ul>

<div class="card shadow-sm mb-3 no-print">
  <div class="card-body py-2">
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1">Bulan</label>
        <input type="month" id="fltBulan" class="form-control form-control-sm" value="<?= e(date('Y-m')) ?>">
      </div>
      <?php if ($isAdmin): ?>
      <div class="col-6 col-md-3" id="wrapGuru">
        <label class="form-label small mb-1">Guru</label>
        <select id="fltGuru" class="form-select form-select-sm"><option value="0">Semua Guru</option></select>
      </div>
      <?php endif; ?>
      <div class="col-6 col-md-3 d-none" id="wrapKelas">
        <label class="form-label small mb-1">Kelas</label>
        <select id="fltKelas" class="form-select form-select-sm"><option value="0">Semua Kelas</option></select>
      </div>
      <div class="col-6 col-md-3 d-none" id="wrapMapel">
        <label class="form-label small mb-1">Mata Pelajaran</label>
        <select id="fltMapel" class="form-select form-select-sm"><option value="0">Semua Mapel</option></select>
      </div>
      <div class="col-auto">
        <button class="btn btn-primary btn-sm" id="btnTerapkan">Tampilkan</button>
      </div>
    </div>
  </div>
</div>

<div id="panelPresensiGuru">
  <div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Ringkasan Presensi Guru</div>
    <div class="table-responsive">
      <table class="table table-sm table-hover mb-0" id="tblGuruSum">
        <thead>
          <tr><th>#</th><th>NIP/NIS</th><th>Nama Guru</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Dinas Luar</th><th>Total</th></tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
  <div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Detail Harian Presensi Guru</div>
    <div class="table-responsive">
      <table class="table table-sm table-hover mb-0" id="tblGuruDet">
        <thead>
          <tr><th>Tanggal</th><th>Nama Guru</th><th>Status</th><th>Masuk</th><th>Keluar</th><th>Lokasi</th><th>Keterangan</th></tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<div id="panelPresensiSiswa" class="d-none">
  <div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Rekap Kehadiran Siswa</div>
    <div class="table-responsive">
      <table class="table table-sm table-hover mb-0" id="tblSiswaRekap">
        <thead>
          <tr><th>#</th><th>NIS</th><th>Nama Siswa</th><th>L/P</th><th>Hadir</th><th>Sakit</th><th>Izin</th><th>Alpa</th><th>% Hadir</th></tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<div id="panelJurnal" class="d-none">
  <div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Laporan Jurnal Kelas</div>
    <div class="table-responsive">
      <table class="table table-sm table-hover mb-0" id="tblLapJurnal">
        <thead>
          <tr><th>Tanggal</th><th>Jam</th><th>Kelas</th><th>Mapel</th><th>Guru</th><th>Materi Pokok</th><th>Kegiatan &amp; Catatan</th><th>H/S/I/A</th><th class="no-print">Foto</th></tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

<script>
window.LAPORAN_CFG = {
  api: <?= json_encode(base_url('api/laporan.php')) ?>,
  uploadBase: <?= json_encode(base_url('uploads/dokumentasi/')) ?>,
  isAdmin: <?= $isAdmin ? 'true' : 'false' ?>
};
</script>
