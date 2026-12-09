(() => {
  const cfg  = window.PIKET_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  const modal = new bootstrap.Modal($el('#modalPiket'));
  let metaLoaded = false;
  let allRows = [];
  let activeFilter = 'all';

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function apiGet(params) {
    const res = await fetch(cfg.api + '?' + new URLSearchParams(params), { cache: 'no-store' });
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal memuat data.');
    return json;
  }

  async function ensureMeta() {
    if (metaLoaded) return;
    const { guru, kelas, mapel } = await apiGet({ action: 'meta' });
    const guruOpts = '<option value="">- Pilih Guru -</option>'
      + guru.map(g => `<option value="${g.id}">${esc(g.nama_lengkap)}${g.nip_nis ? ' (' + esc(g.nip_nis) + ')' : ''}</option>`).join('');
    $el('#inpGuru').innerHTML      = guruOpts;
    $el('#inpPengganti').innerHTML = guruOpts;
    $el('#inpKelas').innerHTML     = '<option value="">- Pilih Kelas -</option>'
      + kelas.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
    $el('#inpMapel').innerHTML     = '<option value="">- Pilih Mapel -</option>'
      + mapel.map(m => `<option value="${m.id}">${esc(m.kode_mapel)} - ${esc(m.nama_mapel)}</option>`).join('');
    metaLoaded = true;
  }

  function syncFormVisibility() {
    const st = $el('#inpStatus').value;
    const wrapPengganti  = $el('#wrapPengganti');
    const wrapMenitTelat = $el('#wrapMenitTelat');
    const inpPengganti   = $el('#inpPengganti');
    const inpCatatan     = $el('#inpCatatanPiket');
    const lblCatatan     = $el('#lblCatatanPiket');

    if (st === 'Digantikan Guru Piket') {
      wrapPengganti.classList.remove('d-none');
      inpPengganti.required = true;
      wrapMenitTelat.classList.add('d-none');
      inpCatatan.required = false;
      lblCatatan.innerHTML = 'Keterangan Penggantian / Tugas di Kelas';
    } else if (st === 'Tugas Mandiri/Kosong') {
      wrapPengganti.classList.add('d-none');
      inpPengganti.required = false;
      inpPengganti.value = '';
      wrapMenitTelat.classList.add('d-none');
      inpCatatan.required = true;
      lblCatatan.innerHTML = 'Instruksi Tugas Mandiri / Alasan Kelas Kosong <span class="text-danger">*</span>';
    } else if (st === 'Terlambat') {
      wrapPengganti.classList.add('d-none');
      inpPengganti.required = false;
      inpPengganti.value = '';
      wrapMenitTelat.classList.remove('d-none');
      inpCatatan.required = false;
      lblCatatan.innerHTML = 'Catatan Keterlambatan (opsional)';
    } else {
      wrapPengganti.classList.add('d-none');
      inpPengganti.required = false;
      inpPengganti.value = '';
      wrapMenitTelat.classList.add('d-none');
      inpCatatan.required = false;
      lblCatatan.innerHTML = 'Catatan Piket (opsional)';
    }
  }

  function rowCategory(r) {
    const st = r.status_kehadiran_guru;
    if (st === 'Hadir Mengajar') return 'hadir';
    if (st === 'Terlambat') return 'terlambat';
    if (st === 'Digantikan Guru Piket') return 'digantikan';
    if (st === 'Tugas Mandiri/Kosong') return 'kosong';
    if (r.jurnal_id) return 'hadir';
    return 'belum';
  }

  function renderStatusBadge(r) {
    const st = r.status_kehadiran_guru;
    const scanJam = r.waktu_scan_masuk ? `<div class="text-muted" style="font-size:.72rem">Scan: ${esc(String(r.waktu_scan_masuk).slice(11, 16))} WIB</div>` : '';
    if (st === 'Hadir Mengajar') {
      return `<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Hadir Mengajar</span>${scanJam}`;
    }
    if (st === 'Terlambat') {
      return `<span class="badge bg-warning text-dark"><i class="bi bi-clock-history me-1"></i>Terlambat +${Number(r.menit_terlambat || 0)} mnt</span>${scanJam}`;
    }
    if (st === 'Digantikan Guru Piket') {
      return `<span class="badge bg-info text-dark"><i class="bi bi-person-lines-fill me-1"></i>Digantikan Piket</span>${scanJam}`;
    }
    if (st === 'Tugas Mandiri/Kosong') {
      return `<span class="badge bg-secondary"><i class="bi bi-file-earmark-text me-1"></i>Tugas Mandiri/Kosong</span>${scanJam}`;
    }
    if (r.jurnal_id) {
      return `<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Jurnal Terisi</span>`;
    }
    if (r.sudah_lewat_15) {
      return `<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Belum Masuk (&gt;15m)</span>`;
    }
    return `<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Belum Masuk</span>`;
  }

  function renderTable() {
    const filtered = allRows.filter(r => activeFilter === 'all' || rowCategory(r) === activeFilter);
    const tb = $el('#tblPiket tbody');

    if (!filtered.length) {
      tb.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-4">${
        allRows.length === 0
          ? 'Tidak ada jadwal KBM pada tanggal ini. Gunakan tombol "Input Piket Manual" jika ada jam tambahan.'
          : 'Tidak ada sesi KBM untuk filter ini.'
      }</td></tr>`;
      return;
    }

    tb.innerHTML = filtered.map((r, idx) => {
      const liveTag = r.sedang_berlangsung ? ' <span class="badge bg-warning text-dark">Live</span>' : '';
      const waktu   = r.jam_mulai ? `${esc(r.jam_mulai)} - ${esc(r.jam_selesai)}` : '<span class="text-muted">Manual</span>';
      const infoParts = [];
      if (r.guru_pengganti_nama) {
        infoParts.push(`<div><strong>Pengganti:</strong> ${esc(r.guru_pengganti_nama)}</div>`);
      }
      if (r.catatan_piket) {
        infoParts.push(`<div class="text-muted">${esc(r.catatan_piket)}</div>`);
      }
      if (r.materi_pokok) {
        infoParts.push(`<div class="text-success small"><i class="bi bi-journal-check me-1"></i>${esc(r.materi_pokok)}</div>`);
      }
      const infoHtml = infoParts.length ? infoParts.join('') : '<span class="text-muted">-</span>';

      const rowClass = r.sudah_lewat_15 ? 'table-danger'
        : (r.status_kehadiran_guru === 'Terlambat' ? 'table-warning' : '');

      const realIdx = allRows.indexOf(r);
      const delBtn = r.pmg_id
        ? `<button class="btn btn-sm btn-outline-danger ms-1" data-del="${r.pmg_id}" title="Hapus catatan piket"><i class="bi bi-trash"></i></button>`
        : '';

      return `<tr class="${rowClass}">
        <td class="fw-semibold text-nowrap">Jam ${esc(r.jam_ke)}</td>
        <td class="small text-nowrap">${waktu}${liveTag}</td>
        <td class="fw-medium text-nowrap">${esc(r.nama_kelas)}</td>
        <td>${esc(r.nama_mapel)}</td>
        <td>${esc(r.nama_guru)}</td>
        <td class="text-nowrap">${renderStatusBadge(r)}</td>
        <td class="small">${infoHtml}</td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-outline-primary" data-edit-idx="${realIdx}">
            <i class="bi bi-person-gear me-1"></i>${r.pmg_id ? 'Ubah' : 'Input Piket'}
          </button>${delBtn}
        </td>
      </tr>`;
    }).join('');
  }

  async function loadList() {
    try {
      const tanggal = $el('#filterTanggal').value || cfg.today;
      const json = await apiGet({ action: 'list', tanggal });

      $el('#badgeHariTanggal').textContent = `${json.hari}, ${json.tanggal}`;
      const s = json.summary;
      $el('#kpiTotal').textContent      = s.total;
      $el('#kpiHadir').textContent      = s.hadir;
      $el('#kpiTerlambat').textContent  = s.terlambat;
      $el('#kpiDigantikan').textContent = s.digantikan;
      $el('#kpiKosong').textContent     = s.kosong;
      $el('#kpiBelum').textContent      = s.belum;

      allRows = json.data || [];
      renderTable();
    } catch (e) {
      alertMsg(e.message);
    }
  }

  async function openModalForRow(r) {
    try {
      await ensureMeta();
      $el('#frmPiket').reset();
      const tgl = $el('#filterTanggal').value || cfg.today;

      if (r) {
        $el('#modalPiketTitle').textContent = `Piket Kelas — ${r.nama_kelas} (Jam ${r.jam_ke})`;
        $el('#inpPmgId').value        = String(r.pmg_id || 0);
        $el('#inpJadwalId').value     = String(r.jadwal_id || 0);
        $el('#inpTanggal').value      = tgl;
        $el('#inpJamKe').value        = r.jam_ke || '';
        $el('#inpKelas').value        = String(r.kelas_id || '');
        $el('#inpMapel').value        = String(r.mapel_id || '');
        $el('#inpGuru').value         = String(r.guru_id || '');
        $el('#inpStatus').value       = r.status_kehadiran_guru || 'Digantikan Guru Piket';
        $el('#inpPengganti').value    = r.guru_pengganti_id ? String(r.guru_pengganti_id) : '';
        $el('#inpMenitTelat').value   = String(r.menit_terlambat || 0);
        $el('#inpCatatanPiket').value = r.catatan_piket || '';
      } else {
        $el('#modalPiketTitle').textContent = 'Input Piket / Guru Pengganti Manual';
        $el('#inpPmgId').value        = '0';
        $el('#inpJadwalId').value     = '0';
        $el('#inpTanggal').value      = tgl;
        $el('#inpStatus').value       = 'Digantikan Guru Piket';
        $el('#inpMenitTelat').value   = '0';
      }

      syncFormVisibility();
      modal.show();
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#inpStatus').addEventListener('change', syncFormVisibility);
  $el('#filterTanggal').addEventListener('change', loadList);
  $el('#btnRefresh').addEventListener('click', loadList);
  $el('#btnTambahManual').addEventListener('click', () => openModalForRow(null));

  $el('#fltStatus').addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-filter]');
    if (!b) return;
    activeFilter = b.dataset.filter;
    document.querySelectorAll('#fltStatus button').forEach(x => x.classList.toggle('active', x === b));
    renderTable();
  });

  $el('#tblPiket').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.editIdx !== undefined) {
      const row = allRows[parseInt(b.dataset.editIdx, 10)];
      if (row) openModalForRow(row);
      return;
    }
    if (b.dataset.del && confirm('Hapus catatan piket ini?')) {
      try {
        const res = await fetch(cfg.api + '?action=delete', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ action: 'delete', pmg_id: +b.dataset.del })
        });
        const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
        if (!json.ok) throw new Error(json.message);
        alertMsg(json.message, 'success');
        loadList();
      } catch (e) {
        alertMsg(e.message);
      }
    }
  });

  $el('#frmPiket').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const payload = Object.fromEntries(new FormData(ev.target).entries());
    payload.action = 'save';

    const btn = $el('#btnSimpanPiket');
    btn.disabled = true;
    try {
      const res = await fetch(cfg.api + '?action=save', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal menyimpan.');
      modal.hide();
      alertMsg(json.message, 'success');
      loadList();
    } catch (e) {
      alertMsg(e.message);
    } finally {
      btn.disabled = false;
    }
  });

  loadList();
})();
