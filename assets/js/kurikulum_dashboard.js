(() => {
  const cfg  = window.KURIKULUM_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modal = new bootstrap.Modal($el('#modalTindak'));

  let kbmRows = [];
  let masalahRows = [];
  let kbmFilter = 'kosong';

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  function renderKbm() {
    const list = kbmFilter === 'kosong'
      ? kbmRows.filter(r => r.is_kosong || r.status_kehadiran_guru === 'Terlambat' || r.status_kehadiran_guru === 'Digantikan Guru Piket')
      : kbmRows;
    const tb = $el('#tblKbm tbody');
    if (!list.length) {
      tb.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-4">${
        kbmFilter === 'kosong' ? 'Tidak ada kelas kosong atau kendala KBM saat ini.' : 'Tidak ada jadwal KBM hari ini.'
      }</td></tr>`;
      return;
    }
    tb.innerHTML = list.map(r => {
      const st = r.status_kehadiran_guru;
      let badge;
      if (st === 'Terlambat') badge = `<span class="badge bg-warning text-dark">Terlambat +${Number(r.menit_terlambat || 0)}m</span>`;
      else if (st === 'Digantikan Guru Piket') badge = `<span class="badge bg-info text-dark">Digantikan: ${esc(r.guru_pengganti_nama || 'Piket')}</span>`;
      else if (st === 'Tugas Mandiri/Kosong') badge = '<span class="badge bg-secondary">Tugas Mandiri/Kosong</span>';
      else if (st === 'Hadir Mengajar' || r.jurnal_id) badge = '<span class="badge bg-success">Hadir Mengajar</span>';
      else if (r.sudah_lewat_15) badge = '<span class="badge bg-danger">Belum Masuk (&gt;15m)</span>';
      else badge = '<span class="badge bg-danger-subtle text-danger border">Belum Masuk</span>';

      return `<tr class="${r.is_kosong ? 'table-danger' : ''}">
        <td class="fw-semibold">Jam ${esc(r.jam_ke)}</td>
        <td class="small text-nowrap">${esc(r.jam_mulai)} - ${esc(r.jam_selesai)}</td>
        <td class="fw-medium">${esc(r.nama_kelas)}</td>
        <td>${esc(r.nama_mapel)}</td>
        <td>${esc(r.nama_guru)}</td>
        <td class="text-nowrap">${badge}</td>
        <td class="text-end"><a href="${cfg.piketUrl}" class="btn btn-sm btn-outline-primary">Atur Piket</a></td>
      </tr>`;
    }).join('');
  }

  function renderKepatuhan(rows) {
    const tb = $el('#tblKepatuhan tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Belum ada data guru.</td></tr>';
      return;
    }
    tb.innerHTML = rows.map((g, i) => {
      const pct = Number(g.persen_kepatuhan || 0);
      const barCls = pct >= 80 ? 'bg-success' : (pct >= 50 ? 'bg-warning' : 'bg-danger');
      return `<tr>
        <td>${i + 1}</td>
        <td class="fw-medium">${esc(g.nama_lengkap)}<div class="text-muted small">${esc(g.nip_nis || '-')}</div></td>
        <td class="text-center">${g.sesi_per_minggu}</td>
        <td class="text-center fw-bold">${g.jurnal_terisi} <span class="text-muted fw-normal small">/ ${g.target_sesi}</span></td>
        <td class="text-center">${g.jml_terlambat > 0 ? `<span class="badge bg-warning text-dark">${g.jml_terlambat}x</span>` : '0'}</td>
        <td class="text-center">${g.jml_diganti_kosong > 0 ? `<span class="badge bg-info text-dark">${g.jml_diganti_kosong}x</span>` : '0'}</td>
        <td>
          <div class="d-flex align-items-center gap-2">
            <div class="progress flex-grow-1" style="height:8px">
              <div class="progress-bar ${barCls}" style="width:${pct}%"></div>
            </div>
            <span class="small fw-semibold">${pct}%</span>
          </div>
        </td>
      </tr>`;
    }).join('');
  }

  function renderMasalah() {
    const tb = $el('#tblMasalahBelajar tbody');
    if (!masalahRows.length) {
      tb.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Tidak ada laporan masalah kesulitan belajar.</td></tr>';
      return;
    }
    const urgCls = { Kritis: 'bg-danger', Tinggi: 'bg-warning text-dark', Sedang: 'bg-info text-dark', Rendah: 'bg-secondary' };
    const stCls  = { Baru: 'bg-danger', Diproses: 'bg-warning text-dark', Selesai: 'bg-success' };

    tb.innerHTML = masalahRows.map((m, idx) => `<tr>
      <td class="small text-nowrap">${esc(m.tanggal)}</td>
      <td><div class="fw-semibold">${esc(m.nama_kelas)}</div><div class="small text-muted">${esc(m.pelapor_nama)}</div></td>
      <td><span class="badge ${urgCls[m.tingkat_urgensi] || 'bg-secondary'}">${esc(m.tingkat_urgensi)}</span></td>
      <td class="small" style="white-space:pre-line">${esc(m.deskripsi_masalah)}${m.nama_siswa ? `<div class="text-primary mt-1">Siswa: ${esc(m.nama_siswa)}</div>` : ''}</td>
      <td><span class="badge ${stCls[m.status_penanganan] || 'bg-secondary'}">${esc(m.status_penanganan)}</span></td>
      <td class="small">${m.catatan_tindak_lanjut ? esc(m.catatan_tindak_lanjut) : '<span class="text-muted">-</span>'}</td>
      <td class="text-end"><button class="btn btn-sm btn-primary" data-tindak="${idx}">Tindak Lanjuti</button></td>
    </tr>`).join('');
  }

  async function loadData() {
    try {
      const bulan = $el('#fltBulan').value;
      const res = await fetch(cfg.api + '?' + new URLSearchParams({ bulan }), { cache: 'no-store' });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);

      const s = json.stats;
      $el('#kpiKosong').textContent      = s.kelas_kosong;
      $el('#kpiTerisi').textContent      = s.jurnal_terisi_hari;
      $el('#kpiTotalJadwal').textContent = s.total_jadwal_hari_ini;
      $el('#kpiTelat').textContent       = s.terlambat_hari_ini;
      $el('#kpiGanti').textContent       = s.digantikan_hari_ini;
      $el('#kpiMasalah').textContent     = s.masalah_belajar_aktif;
      $el('#infoHari').textContent       = `${json.hari_ini}, ${json.tanggal}`;

      kbmRows     = json.kbm_hari_ini || [];
      masalahRows = json.masalah_belajar || [];
      renderKbm();
      renderKepatuhan(json.kepatuhan_guru || []);
      renderMasalah();
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#fltKbm').addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-filter]');
    if (!b) return;
    kbmFilter = b.dataset.filter;
    document.querySelectorAll('#fltKbm button').forEach(x => x.classList.toggle('active', x === b));
    renderKbm();
  });

  $el('#tblMasalahBelajar').addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-tindak]');
    if (!b) return;
    const m = masalahRows[parseInt(b.dataset.tindak, 10)];
    if (!m) return;
    $el('#tindakId').value = String(m.id);
    $el('#tindakStatus').value = m.status_penanganan === 'Baru' ? 'Selesai' : m.status_penanganan;
    $el('#tindakCatatan').value = m.catatan_tindak_lanjut || '';
    $el('#tindakInfo').innerHTML = `<strong>${esc(m.nama_kelas)}</strong> (${esc(m.tanggal)}) &mdash; ${esc(m.deskripsi_masalah)}`;
    modal.show();
  });

  $el('#frmTindak').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const payload = Object.fromEntries(new FormData(ev.target).entries());
    payload.action = 'tindak_lanjut';
    const btn = $el('#btnSimpanTindak');
    btn.disabled = true;
    try {
      const res = await fetch(cfg.tindakApi + '?action=tindak_lanjut', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);
      modal.hide();
      alertMsg(json.message, 'success');
      loadData();
    } catch (e) { alertMsg(e.message); }
    finally { btn.disabled = false; }
  });

  $el('#fltBulan').addEventListener('change', loadData);
  $el('#btnRefresh').addEventListener('click', loadData);

  loadData();
  setInterval(loadData, 60000);
})();
