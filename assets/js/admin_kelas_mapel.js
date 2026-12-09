(() => {
  const API = window.KM_CFG.api;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modalKelas = new bootstrap.Modal($el('#modalKelas'));
  const modalMapel = new bootstrap.Modal($el('#modalMapel'));
  let dtKelas = null, dtMapel = null;

  const dtLang = {
    search: 'Cari:',
    lengthMenu: 'Tampilkan _MENU_ data',
    info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
    infoEmpty: 'Belum ada data',
    zeroRecords: 'Data tidak ditemukan',
    paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
  };

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function api(entity, params, body) {
    const url = API + '?' + new URLSearchParams({ e: entity, ...params });
    const opt = body ? {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ e: entity, ...params, ...body })
    } : {};
    const res = await fetch(url, opt);
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal.');
    return json;
  }

  async function loadWaliOptions(selectedId = '') {
    const { options } = await api('kelas', { action: 'meta' });
    const list = options.wali_kelas_id || [];
    $el('#inpWali').innerHTML = '<option value="">- Belum ditetapkan -</option>' +
      list.map(g => `<option value="${g.id}" ${String(selectedId) === String(g.id) ? 'selected' : ''}>${esc(g.label)}</option>`).join('');
  }

  async function loadKelas() {
    try {
      const { data } = await api('kelas', { action: 'list' });
      if (dtKelas) { dtKelas.destroy(); dtKelas = null; }
      $el('#tblKelas tbody').innerHTML = data.map((r, i) => `
        <tr>
          <td>${i + 1}</td>
          <td class="fw-medium">${esc(r.nama_kelas)}</td>
          <td>${r.wali_kelas ? esc(r.wali_kelas) : '<span class="text-muted">- Belum ditetapkan -</span>'}</td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary" data-edit="${r.id}"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger" data-del="${r.id}"><i class="bi bi-trash"></i></button>
          </td>
        </tr>`).join('');
      dtKelas = $('#tblKelas').DataTable({
        pageLength: 10,
        order: [[1, 'asc']],
        columnDefs: [{ orderable: false, targets: [0, 3] }],
        language: dtLang
      });
    } catch (e) { alertMsg(e.message); }
  }

  async function loadMapel() {
    try {
      const { data } = await api('mapel', { action: 'list' });
      if (dtMapel) { dtMapel.destroy(); dtMapel = null; }
      $el('#tblMapel tbody').innerHTML = data.map((r, i) => `
        <tr>
          <td>${i + 1}</td>
          <td><code>${esc(r.kode_mapel)}</code></td>
          <td class="fw-medium">${esc(r.nama_mapel)}</td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary" data-edit="${r.id}"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger" data-del="${r.id}"><i class="bi bi-trash"></i></button>
          </td>
        </tr>`).join('');
      dtMapel = $('#tblMapel').DataTable({
        pageLength: 10,
        order: [[1, 'asc']],
        columnDefs: [{ orderable: false, targets: [0, 3] }],
        language: dtLang
      });
    } catch (e) { alertMsg(e.message); }
  }

  // Event Kelas
  $el('#btnAddKelas').addEventListener('click', async () => {
    $el('#frmKelas').reset();
    $el('#kelasId').value = '0';
    $el('#titleKelas').textContent = 'Tambah Kelas';
    await loadWaliOptions('');
    modalKelas.show();
  });

  $el('#tblKelas').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.edit) {
      try {
        const { data } = await api('kelas', { action: 'get', id: +b.dataset.edit });
        $el('#kelasId').value = b.dataset.edit;
        $el('#titleKelas').textContent = 'Ubah Kelas';
        $el('#inpNamaKelas').value = data.nama_kelas || '';
        await loadWaliOptions(data.wali_kelas_id || '');
        modalKelas.show();
      } catch (e) { alertMsg(e.message); }
    }
    if (b.dataset.del && confirm('Hapus kelas ini?')) {
      try {
        await api('kelas', { action: 'delete' }, { id: +b.dataset.del });
        alertMsg('Kelas dihapus.', 'success');
        loadKelas();
      } catch (e) { alertMsg(e.message); }
    }
  });

  $el('#frmKelas').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try {
      await api('kelas', { action: 'save' }, {
        id: +$el('#kelasId').value,
        data: Object.fromEntries(new FormData(ev.target))
      });
      modalKelas.hide();
      alertMsg('Data kelas tersimpan.', 'success');
      loadKelas();
    } catch (e) { alertMsg(e.message); }
  });

  // Event Mapel
  $el('#btnAddMapel').addEventListener('click', () => {
    $el('#frmMapel').reset();
    $el('#mapelId').value = '0';
    $el('#titleMapel').textContent = 'Tambah Mata Pelajaran';
    modalMapel.show();
  });

  $el('#tblMapel').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.edit) {
      try {
        const { data } = await api('mapel', { action: 'get', id: +b.dataset.edit });
        $el('#mapelId').value = b.dataset.edit;
        $el('#titleMapel').textContent = 'Ubah Mata Pelajaran';
        $el('#inpKodeMapel').value = data.kode_mapel || '';
        $el('#inpNamaMapel').value = data.nama_mapel || '';
        modalMapel.show();
      } catch (e) { alertMsg(e.message); }
    }
    if (b.dataset.del && confirm('Hapus mata pelajaran ini?')) {
      try {
        await api('mapel', { action: 'delete' }, { id: +b.dataset.del });
        alertMsg('Mata pelajaran dihapus.', 'success');
        loadMapel();
      } catch (e) { alertMsg(e.message); }
    }
  });

  $el('#frmMapel').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try {
      await api('mapel', { action: 'save' }, {
        id: +$el('#mapelId').value,
        data: Object.fromEntries(new FormData(ev.target))
      });
      modalMapel.hide();
      alertMsg('Data mata pelajaran tersimpan.', 'success');
      loadMapel();
    } catch (e) { alertMsg(e.message); }
  });

  loadKelas();
  loadMapel();
})();
