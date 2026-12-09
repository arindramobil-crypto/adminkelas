(() => {
  const API  = window.JADWAL_CFG.api;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modalJadwal = new bootstrap.Modal($el('#modalJadwal'));
  const modalImport = new bootstrap.Modal($el('#modalImport'));
  let dt = null;

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function api(params, body) {
    const url = API + '?' + new URLSearchParams(params);
    const opt = body ? {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ ...params, ...body })
    } : {};
    const res = await fetch(url, opt);
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal.');
    return json;
  }

  async function loadMeta() {
    const { kelas, mapel, guru } = await api({ action: 'meta' });
    $el('#inpKelas').innerHTML = '<option value="">- Pilih Kelas -</option>' +
      kelas.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
    $el('#inpMapel').innerHTML = '<option value="">- Pilih Mapel -</option>' +
      mapel.map(m => `<option value="${m.id}">${esc(m.kode_mapel)} - ${esc(m.nama_mapel)}</option>`).join('');
    const guruOpts = guru.map(g => `<option value="${g.id}">${esc(g.nama_lengkap)} (${esc(g.username)})</option>`).join('');
    $el('#inpGuru').innerHTML = '<option value="">- Pilih Guru -</option>' + guruOpts;
    $el('#fltGuru').innerHTML = '<option value="0">Semua Guru</option>' +
      guru.map(g => `<option value="${g.id}">${esc(g.nama_lengkap)}</option>`).join('');
  }

  async function loadTable() {
    try {
      const { data } = await api({
        action: 'list',
        hari: $el('#fltHari').value,
        guru_id: $el('#fltGuru').value
      });
      if (dt) { dt.destroy(); dt = null; }
      $el('#tblJadwal tbody').innerHTML = data.map((r, i) => `
        <tr>
          <td>${i + 1}</td>
          <td><span class="badge text-bg-light border text-dark">${esc(r.hari)}</span></td>
          <td class="text-center fw-semibold">${esc(r.jam_ke)}</td>
          <td class="text-nowrap small">${esc(r.jam_mulai)} - ${esc(r.jam_selesai)}</td>
          <td class="fw-medium">${esc(r.nama_kelas)}</td>
          <td>${esc(r.nama_mapel)} <span class="text-muted small">(${esc(r.kode_mapel)})</span></td>
          <td>${esc(r.nama_guru)}</td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary" data-edit="${r.id}"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger" data-del="${r.id}"><i class="bi bi-trash"></i></button>
          </td>
        </tr>`).join('');

      dt = $('#tblJadwal').DataTable({
        pageLength: 15,
        ordering: false,
        language: {
          search: 'Cari:',
          lengthMenu: 'Tampilkan _MENU_ jadwal',
          info: 'Menampilkan _START_ - _END_ dari _TOTAL_ jadwal',
          infoEmpty: 'Belum ada jadwal',
          zeroRecords: 'Jadwal tidak ditemukan',
          paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
        }
      });
    } catch (e) { alertMsg(e.message); }
  }

  $el('#fltHari').addEventListener('change', loadTable);
  $el('#fltGuru').addEventListener('change', loadTable);

  $el('#btnAdd').addEventListener('click', () => {
    $el('#frmJadwal').reset();
    $el('#jadwalId').value = '0';
    $el('#titleJadwal').textContent = 'Tambah Jadwal Mengajar';
    if ($el('#fltHari').value) $el('#inpHari').value = $el('#fltHari').value;
    if ($el('#fltGuru').value !== '0') $el('#inpGuru').value = $el('#fltGuru').value;
    modalJadwal.show();
  });

  $el('#btnImport').addEventListener('click', () => {
    $el('#frmImport').reset();
    $el('#importResult').innerHTML = '';
    modalImport.show();
  });

  $el('#tblJadwal').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.edit) {
      try {
        const { data } = await api({ action: 'get', id: +b.dataset.edit });
        $el('#jadwalId').value = b.dataset.edit;
        $el('#titleJadwal').textContent = 'Edit Jadwal Mengajar';
        $el('#inpHari').value    = data.hari;
        $el('#inpJamKe').value   = data.jam_ke;
        $el('#inpMulai').value   = (data.jam_mulai || '').slice(0, 5);
        $el('#inpSelesai').value = (data.jam_selesai || '').slice(0, 5);
        $el('#inpKelas').value   = String(data.kelas_id);
        $el('#inpMapel').value   = String(data.mapel_id);
        $el('#inpGuru').value    = String(data.guru_id);
        modalJadwal.show();
      } catch (e) { alertMsg(e.message); }
    }
    if (b.dataset.del && confirm('Hapus jadwal mengajar ini?')) {
      try {
        const r = await api({ action: 'delete' }, { id: +b.dataset.del });
        alertMsg(r.message, 'success');
        loadTable();
      } catch (e) { alertMsg(e.message); }
    }
  });

  $el('#frmJadwal').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try {
      const r = await api({ action: 'save' }, {
        id: +$el('#jadwalId').value,
        data: Object.fromEntries(new FormData(ev.target))
      });
      modalJadwal.hide();
      alertMsg(r.message, 'success');
      loadTable();
    } catch (e) { alertMsg(e.message); }
  });

  $el('#frmImport').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = $el('#btnDoImport');
    btn.disabled = true;
    $el('#importResult').innerHTML = '<div class="text-muted small">Memproses impor jadwal...</div>';
    try {
      const fd = new FormData(ev.target);
      fd.append('action', 'import');
      const res = await fetch(API + '?action=import', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal impor.');
      const detail = json.errors?.length
        ? '<ul class="mb-0 mt-2 ps-3">' + json.errors.map(e => `<li>${esc(e)}</li>`).join('') + '</ul>'
        : '';
      $el('#importResult').innerHTML = `<div class="alert alert-${json.skipped > 0 ? 'warning' : 'success'} small mb-0">
        <strong>${esc(json.message)}</strong>${detail}</div>`;
      loadTable();
    } catch (e) {
      $el('#importResult').innerHTML = `<div class="alert alert-danger small mb-0">${esc(e.message)}</div>`;
    } finally {
      btn.disabled = false;
    }
  });

  (async () => {
    try {
      await loadMeta();
      await loadTable();
    } catch (e) { alertMsg(e.message); }
  })();
})();
