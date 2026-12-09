(() => {
  const cfg  = window.SISWA_PORTAL_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  const modalKonf  = new bootstrap.Modal($el('#modalKonfirmasi'));
  const modalLapor = new bootstrap.Modal($el('#modalLapor'));

  let jadwalCache = [];

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  function renderStatusKbm(jd) {
    const st = jd.status_kehadiran_guru;
    if (st === 'Hadir Mengajar' || jd.jurnal_id) {
      return '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Guru Hadir</span>';
    }
    if (st === 'Terlambat') {
      return `<span class="badge bg-warning text-dark"><i class="bi bi-clock-history me-1"></i>Terlambat +${Number(jd.menit_terlambat || 0)}m</span>`;
    }
    if (st === 'Digantikan Guru Piket') {
      return `<span class="badge bg-info text-dark"><i class="bi bi-person-lines-fill me-1"></i>Digantikan: ${esc(jd.guru_pengganti_nama || 'Piket')}</span>`;
    }
    if (st === 'Tugas Mandiri/Kosong') {
      return '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Kelas Kosong / Tugas Mandiri</span>';
    }
    return '<span class="badge text-bg-light border text-muted">Belum Dikonfirmasi</span>';
  }

  function renderJadwal(rows, hariIni) {
    const box = $el('#jadwalHariIniBox');
    if (hariIni === 'Minggu') {
      box.innerHTML = '<div class="p-4 text-center text-muted small">Hari Minggu — tidak ada jadwal pelajaran.</div>';
      return;
    }
    if (!rows.length) {
      box.innerHTML = '<div class="p-4 text-center text-muted small">Belum ada jadwal pelajaran terdaftar untuk kelas Anda hari ini.</div>';
      return;
    }

    box.innerHTML = '<div class="list-group list-group-flush">' + rows.map((jd, idx) => {
      const liveTag = jd.sedang_berlangsung ? ' <span class="badge bg-warning text-dark ms-1">Berlangsung</span>' : '';
      const note = jd.catatan_piket ? `<div class="small text-muted mt-1"><i class="bi bi-info-circle me-1"></i>${esc(jd.catatan_piket)}</div>` : '';
      const konfBtn = !jd.jurnal_id
        ? `<button type="button" class="btn btn-sm btn-outline-primary text-nowrap" data-konf="${idx}">
             <i class="bi bi-person-check me-1"></i>Konfirmasi Kehadiran Guru
           </button>`
        : '<span class="small text-success fw-semibold"><i class="bi bi-journal-check me-1"></i>Jurnal Terisi</span>';

      return `<div class="list-group-item py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <div class="fw-semibold">
              <span class="badge text-bg-primary me-1">Jam ${esc(jd.jam_ke)}</span>
              ${esc(jd.nama_mapel)} <span class="text-muted small fw-normal">(${esc(jd.kode_mapel)})</span>${liveTag}
            </div>
            <div class="small text-muted mt-1">
              <i class="bi bi-clock me-1"></i>${esc(jd.jam_mulai)} - ${esc(jd.jam_selesai)} WIB
              &bull; <i class="bi bi-person me-1"></i>${esc(jd.nama_guru)}
              <span class="ms-2">${renderStatusKbm(jd)}</span>
            </div>
            ${note}
          </div>
          <div>${konfBtn}</div>
        </div>
      </div>`;
    }).join('') + '</div>';
  }

  function renderLaporan(rows) {
    const tb = $el('#tblLaporanSarpras tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Belum ada laporan kendala fasilitas dari kelas Anda.</td></tr>';
      return;
    }
    const urgCls = { Kritis: 'bg-danger', Tinggi: 'bg-warning text-dark', Sedang: 'bg-info text-dark', Rendah: 'bg-secondary' };
    const stCls  = { Baru: 'bg-danger', Diproses: 'bg-warning text-dark', Selesai: 'bg-success' };

    tb.innerHTML = rows.map(r => {
      const foto = r.foto_bukti
        ? `<a href="${cfg.fotoBase + encodeURIComponent(r.foto_bukti)}" target="_blank" rel="noopener"><img src="${cfg.fotoBase + encodeURIComponent(r.foto_bukti)}" class="rounded border" style="width:46px;height:36px;object-fit:cover"></a>`
        : '<span class="text-muted">-</span>';
      const est = r.estimasi_selesai ? `<div class="small text-muted">Est: ${esc(r.estimasi_selesai)}</div>` : '';
      return `<tr>
        <td class="small text-nowrap">${esc(r.tanggal)}</td>
        <td><span class="badge ${urgCls[r.tingkat_urgensi] || 'bg-secondary'}">${esc(r.tingkat_urgensi)}</span></td>
        <td class="small">${esc(r.deskripsi_masalah)}</td>
        <td>${foto}</td>
        <td><span class="badge ${stCls[r.status_penanganan] || 'bg-secondary'}">${esc(r.status_penanganan)}</span>${est}</td>
        <td class="small">${r.catatan_tindak_lanjut ? esc(r.catatan_tindak_lanjut) : '<span class="text-muted">Menunggu tindak lanjut Sarpras</span>'}</td>
      </tr>`;
    }).join('');
  }

  async function loadDashboard() {
    try {
      const bulan = $el('#fltBulan').value;
      const res = await fetch(cfg.api + '?' + new URLSearchParams({ action: 'dashboard', bulan }), { cache: 'no-store' });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);

      const s = json.siswa;
      $el('#profilSiswaInfo').innerHTML =
        `NIS: <strong>${esc(s.nis)}</strong> &bull; Kelas: <strong>${esc(s.nama_kelas)}</strong> &bull; Wali Kelas: <strong>${esc(s.wali_kelas)}</strong>`
        + (s.is_pengurus_kelas ? ' <span class="badge bg-info text-dark ms-1">Pengurus Kelas</span>' : '');

      const r = json.rekap;
      $el('#stH').textContent = r.H;
      $el('#stS').textContent = r.S;
      $el('#stI').textContent = r.I;
      $el('#stA').textContent = r.A;
      $el('#stB').textContent = r.B;
      $el('#stPersen').textContent = `${json.persen_hadir}% kehadiran`;

      jadwalCache = json.jadwal || [];
      renderJadwal(jadwalCache, json.hari_ini);
      renderLaporan(json.laporan_kelas || []);
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#jadwalHariIniBox').addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-konf]');
    if (!b) return;
    const jd = jadwalCache[parseInt(b.dataset.konf, 10)];
    if (!jd) return;
    $el('#frmKonfirmasi').reset();
    $el('#konfJadwalId').value = String(jd.jadwal_id);
    $el('#konfInfo').innerHTML = `<strong>Jam ${esc(jd.jam_ke)} (${esc(jd.jam_mulai)} - ${esc(jd.jam_selesai)})</strong><br>${esc(jd.nama_mapel)} &mdash; ${esc(jd.nama_guru)}`;
    modalKonf.show();
  });

  $el('#frmKonfirmasi').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const payload = Object.fromEntries(new FormData(ev.target).entries());
    payload.action = 'konfirmasi_guru';
    const btn = $el('#btnSimpanKonf');
    btn.disabled = true;
    try {
      const res = await fetch(cfg.api + '?action=konfirmasi_guru', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);
      modalKonf.hide();
      alertMsg(json.message, 'success');
      loadDashboard();
    } catch (e) { alertMsg(e.message); }
    finally { btn.disabled = false; }
  });

  $el('#btnLaporSarpras').addEventListener('click', () => {
    $el('#frmLapor').reset();
    modalLapor.show();
  });

  $el('#frmLapor').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const fd = new FormData(ev.target);
    fd.append('action', 'lapor_sarpras');
    const btn = $el('#btnKirimLapor');
    btn.disabled = true;
    try {
      const res = await fetch(cfg.api + '?action=lapor_sarpras', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);
      modalLapor.hide();
      alertMsg(json.message, 'success');
      loadDashboard();
    } catch (e) { alertMsg(e.message); }
    finally { btn.disabled = false; }
  });

  $el('#fltBulan').addEventListener('change', loadDashboard);

  loadDashboard();
})();
