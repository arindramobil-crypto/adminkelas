(() => {
  const cfg  = window.MASALAH_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  const modalTindak = new bootstrap.Modal($el('#modalTindak'));
  const modalBaru   = new bootstrap.Modal($el('#modalBaru'));

  let currentScope = cfg.defaultScope;
  let rowsCache = [];
  let metaData  = null;

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function apiGet(params) {
    const res = await fetch(cfg.api + '?' + new URLSearchParams(params), { cache: 'no-store' });
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal memuat data.');
    return json;
  }

  function urgensiBadge(u) {
    const map = {
      'Kritis': 'bg-danger',
      'Tinggi': 'bg-warning text-dark',
      'Sedang': 'bg-info text-dark',
      'Rendah': 'bg-secondary'
    };
    return `<span class="badge ${map[u] || 'bg-secondary'}">${esc(u)}</span>`;
  }

  function statusBadge(s) {
    const map = {
      'Baru':     'bg-danger-subtle text-danger border border-danger-subtle',
      'Diproses': 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
      'Selesai':  'bg-success-subtle text-success border border-success-subtle'
    };
    const icon = {
      'Baru': 'bi-bell-fill',
      'Diproses': 'bi-hourglass-split',
      'Selesai': 'bi-check-circle-fill'
    };
    return `<span class="badge ${map[s] || 'bg-secondary'}"><i class="bi ${icon[s] || 'bi-dot'} me-1"></i>${esc(s)}</span>`;
  }

  async function initMeta() {
    metaData = await apiGet({ action: 'meta' });

    const katOpts = metaData.kategori.map(k => `<option value="${esc(k)}">${esc(k)}</option>`).join('');
    $el('#fltKategori').innerHTML  = '<option value="">Semua Kategori</option>' + katOpts;
    $el('#baruKategori').innerHTML = katOpts;

    $el('#baruUrgensi').innerHTML = metaData.urgensi
      .map(u => `<option value="${esc(u)}" ${u === 'Sedang' ? 'selected' : ''}>${esc(u)}</option>`).join('');

    $el('#baruKelas').innerHTML = '<option value="">- Pilih Kelas -</option>'
      + metaData.semua_kelas.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');

    syncFilterKelas();
  }

  function syncFilterKelas() {
    if (!metaData) return;
    const list = (cfg.isAdmin || currentScope === 'pelapor') ? metaData.semua_kelas : metaData.kelas;
    $el('#fltKelas').innerHTML = '<option value="0">Semua Kelas</option>'
      + list.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
  }

  async function loadList() {
    try {
      const json = await apiGet({
        action: 'list',
        scope: currentScope,
        bulan: $el('#fltBulan').value || '',
        kelas_id: $el('#fltKelas').value || '0',
        kategori_masalah: $el('#fltKategori').value || '',
        status_penanganan: $el('#fltStatus').value || ''
      });

      const s = json.summary;
      $el('#kpiTotal').textContent    = s.total;
      $el('#kpiBaru').textContent     = s.baru;
      $el('#kpiDiproses').textContent = s.diproses;
      $el('#kpiSelesai').textContent  = s.selesai;
      $el('#kpiKritis').textContent   = s.kritis_tinggi;

      rowsCache = json.data || [];
      const tb = $el('#tblMasalah tbody');
      const canResolve = (cfg.isAdmin && !cfg.readOnly) || (currentScope === 'binaan' && cfg.isWali);

      if (!rowsCache.length) {
        const emptyMsg = (!cfg.isAdmin && currentScope === 'binaan' && !cfg.isWali)
          ? 'Anda belum ditugaskan sebagai Wali Kelas pada kelas manapun.'
          : 'Tidak ada data permasalahan kelas yang sesuai filter.';
        tb.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-4">${emptyMsg}</td></tr>`;
        return;
      }

      tb.innerHTML = rowsCache.map((r, idx) => {
        const siswaTag = r.nama_siswa
          ? `<div class="small text-primary mt-1"><i class="bi bi-person me-1"></i>${esc(r.nama_siswa)} (${esc(r.siswa_nis || '-')})</div>`
          : '';
        const jurnalTag = r.jurnal_id
          ? `<div class="text-muted" style="font-size:.72rem">Dari Jurnal Jam ${esc(r.jam_ke || '-')} (${esc(r.nama_mapel || '-')})</div>`
          : '';
        const tindakHtml = r.catatan_tindak_lanjut
          ? `<div style="white-space:pre-line">${esc(r.catatan_tindak_lanjut)}</div>
             <div class="text-muted mt-1" style="font-size:.72rem">Oleh: ${esc(r.penindak_nama || '-')} &bull; ${esc(r.waktu_tindak_lanjut || '')}</div>`
          : '<span class="text-muted small">Belum ada tindak lanjut</span>';

        const aksiBtns = [];
        if (canResolve) {
          const btnCls = r.status_penanganan === 'Selesai' ? 'btn-outline-secondary' : 'btn-primary';
          aksiBtns.push(`<button class="btn btn-sm ${btnCls}" data-tindak="${idx}"><i class="bi bi-check2-square me-1"></i>Tindak Lanjuti</button>`);
        }
        if (cfg.isAdmin && cfg.userRole === 'admin') {
          aksiBtns.push(`<button class="btn btn-sm btn-outline-danger ms-1" data-del="${r.id}" title="Hapus"><i class="bi bi-trash"></i></button>`);
        }

        const rowCls = (r.tingkat_urgensi === 'Kritis' && r.status_penanganan !== 'Selesai')
          ? 'table-danger'
          : (r.status_penanganan === 'Baru' && r.tingkat_urgensi === 'Tinggi' ? 'table-warning' : '');

        return `<tr class="${rowCls}">
          <td class="text-nowrap small">${esc(r.tanggal)}</td>
          <td>
            <div class="fw-semibold">${esc(r.nama_kelas)}</div>
            <div class="small text-muted">Pelapor: ${esc(r.pelapor_nama)}</div>
            ${jurnalTag}
          </td>
          <td class="text-nowrap">
            <div class="small fw-medium mb-1">${esc(r.kategori_masalah)}</div>
            ${urgensiBadge(r.tingkat_urgensi)}
          </td>
          <td class="small" style="min-width:220px">
            <div style="white-space:pre-line">${esc(r.deskripsi_masalah)}</div>
            ${siswaTag}
          </td>
          <td class="text-nowrap">${statusBadge(r.status_penanganan)}</td>
          <td class="small" style="min-width:200px">${tindakHtml}</td>
          <td class="text-end text-nowrap">${aksiBtns.length ? aksiBtns.join('') : '<span class="text-muted small">-</span>'}</td>
        </tr>`;
      }).join('');
    } catch (e) {
      alertMsg(e.message);
    }
  }

  function openTindakModal(r) {
    $el('#tindakId').value      = String(r.id);
    $el('#tindakStatus').value  = r.status_penanganan === 'Baru' ? 'Selesai' : r.status_penanganan;
    $el('#tindakCatatan').value = r.catatan_tindak_lanjut || '';
    $el('#tindakRingkasan').innerHTML = `
      <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
        <strong>${esc(r.nama_kelas)} &mdash; ${esc(r.kategori_masalah)}</strong>
        <span>${urgensiBadge(r.tingkat_urgensi)} ${statusBadge(r.status_penanganan)}</span>
      </div>
      <div class="text-muted mb-1">Tanggal: ${esc(r.tanggal)} &bull; Pelapor: ${esc(r.pelapor_nama)}${r.nama_siswa ? ' &bull; Siswa: ' + esc(r.nama_siswa) : ''}</div>
      <div class="bg-white border rounded p-2 mt-1" style="white-space:pre-line">${esc(r.deskripsi_masalah)}</div>
    `;
    modalTindak.show();
  }

  // Event listeners
  $el('#btnFilter').addEventListener('click', loadList);
  $el('#btnResetFilter').addEventListener('click', () => {
    $el('#fltBulan').value    = '';
    $el('#fltKelas').value    = '0';
    $el('#fltKategori').value = '';
    $el('#fltStatus').value   = '';
    loadList();
  });

  $el('#scopeTabs')?.addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-scope]');
    if (!b) return;
    currentScope = b.dataset.scope;
    document.querySelectorAll('#scopeTabs button').forEach(x => x.classList.toggle('active', x === b));
    syncFilterKelas();
    loadList();
  });

  $el('#btnTambahMasalah').addEventListener('click', () => {
    $el('#frmBaru').reset();
    $el('#baruTanggal').value = cfg.today;
    $el('#baruUrgensi').value = 'Sedang';
    $el('#baruSiswa').innerHTML = '<option value="0">- Umum / Tidak spesifik siswa -</option>';
    modalBaru.show();
  });

  $el('#baruKelas').addEventListener('change', async (ev) => {
    const kelasId = ev.target.value;
    const sel = $el('#baruSiswa');
    sel.innerHTML = '<option value="0">- Umum / Tidak spesifik siswa -</option>';
    if (!kelasId) return;
    try {
      const { data } = await apiGet({ action: 'siswa', kelas_id: kelasId });
      sel.innerHTML += data.map(s => `<option value="${s.id}">${esc(s.nis)} - ${esc(s.nama_siswa)}</option>`).join('');
    } catch (_) {}
  });

  $el('#tblMasalah').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.tindak !== undefined) {
      const r = rowsCache[parseInt(b.dataset.tindak, 10)];
      if (r) openTindakModal(r);
      return;
    }
    if (b.dataset.del && confirm('Hapus laporan permasalahan ini secara permanen?')) {
      try {
        const res = await fetch(cfg.api + '?action=delete', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ action: 'delete', id: +b.dataset.del })
        });
        const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
        if (!json.ok) throw new Error(json.message);
        alertMsg(json.message, 'success');
        loadList();
      } catch (e) { alertMsg(e.message); }
    }
  });

  $el('#frmTindak').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const payload = Object.fromEntries(new FormData(ev.target).entries());
    payload.action = 'tindak_lanjut';
    const btn = $el('#btnSimpanTindak');
    btn.disabled = true;
    try {
      const res = await fetch(cfg.api + '?action=tindak_lanjut', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);
      modalTindak.hide();
      alertMsg(json.message, 'success');
      loadList();
    } catch (e) { alertMsg(e.message); }
    finally { btn.disabled = false; }
  });

  $el('#frmBaru').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const payload = Object.fromEntries(new FormData(ev.target).entries());
    payload.action = 'create';
    const btn = $el('#btnSimpanBaru');
    btn.disabled = true;
    try {
      const res = await fetch(cfg.api + '?action=create', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);
      modalBaru.hide();
      alertMsg(json.message, 'success');
      loadList();
    } catch (e) { alertMsg(e.message); }
    finally { btn.disabled = false; }
  });

  initMeta().then(() => {
    if (cfg.readOnly) $el('#btnTambahMasalah')?.classList.add('d-none');
    return loadList();
  }).catch(e => alertMsg(e.message));
})();
