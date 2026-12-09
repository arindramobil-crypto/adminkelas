(() => {
  const cfg = window.GURU_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modalUser  = new bootstrap.Modal($el('#modalUser'));
  const modalReset = new bootstrap.Modal($el('#modalReset'));
  let dt = null;

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function api(params, body) {
    const url = cfg.api + '?' + new URLSearchParams({ e: 'guru', ...params });
    const opt = body ? {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ e: 'guru', ...params, ...body })
    } : {};
    const res = await fetch(url, opt);
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal.');
    return json;
  }

  async function loadTable() {
    try {
      const { data } = await api({ action: 'list' });
      if (dt) { dt.destroy(); dt = null; }
      $el('#tblGuru tbody').innerHTML = data.map((r, i) => {
        const roleBadge = r.role === 'admin'
          ? '<span class="badge text-bg-primary">Admin</span>'
          : '<span class="badge text-bg-success">Guru</span>';
        const delBtn = Number(r.id) === cfg.myId
          ? ''
          : `<button class="btn btn-sm btn-outline-danger" data-del="${r.id}" title="Hapus"><i class="bi bi-trash"></i></button>`;
        return `<tr>
          <td>${i + 1}</td>
          <td class="fw-medium">${esc(r.nama_lengkap)}</td>
          <td>${esc(r.nip_nis || '-')}</td>
          <td><code>${esc(r.username)}</code></td>
          <td>${roleBadge}</td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary" data-edit="${r.id}" title="Ubah"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-warning" data-reset="${r.id}" data-nama="${esc(r.nama_lengkap)}" title="Reset Password"><i class="bi bi-key"></i></button>
            ${delBtn}
          </td>
        </tr>`;
      }).join('');

      dt = $('#tblGuru').DataTable({
        pageLength: 10,
        order: [[1, 'asc']],
        columnDefs: [{ orderable: false, targets: [0, 5] }],
        language: {
          search: 'Cari:',
          lengthMenu: 'Tampilkan _MENU_ data',
          info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
          infoEmpty: 'Belum ada data',
          zeroRecords: 'Data tidak ditemukan',
          paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
        }
      });
    } catch (e) { alertMsg(e.message); }
  }

  async function openForm(id) {
    $el('#frmUser').reset();
    $el('#inpId').value = String(id);
    if (id === 0) {
      $el('#modalUserTitle').textContent = 'Tambah Pengguna';
      $el('#inpPassword').required = true;
      $el('#passHint').textContent = '(wajib, min. 6 karakter)';
      modalUser.show();
      return;
    }
    try {
      const { data } = await api({ action: 'get', id });
      $el('#modalUserTitle').textContent = 'Ubah Pengguna';
      $el('#inpNama').value = data.nama_lengkap || '';
      $el('#inpNip').value = data.nip_nis || '';
      $el('#inpUsername').value = data.username || '';
      $el('#inpRole').value = data.role || 'guru';
      $el('#inpPassword').required = false;
      $el('#passHint').textContent = '(kosongkan jika tidak diubah)';
      modalUser.show();
    } catch (e) { alertMsg(e.message); }
  }

  $el('#btnAdd').addEventListener('click', () => openForm(0));
  $el('#btnDefaultPass').addEventListener('click', () => { $el('#resetPass').value = 'guru123'; });

  $el('#tblGuru').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.edit) return openForm(+b.dataset.edit);
    if (b.dataset.reset) {
      $el('#resetId').value = b.dataset.reset;
      $el('#resetNama').textContent = b.dataset.nama || '';
      $el('#resetPass').value = '';
      modalReset.show();
      return;
    }
    if (b.dataset.del && confirm('Hapus pengguna ini?')) {
      try {
        await api({ action: 'delete' }, { id: +b.dataset.del });
        alertMsg('Pengguna berhasil dihapus.', 'success');
        loadTable();
      } catch (e) { alertMsg(e.message); }
    }
  });

  $el('#frmUser').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const id = +$el('#inpId').value;
    const data = Object.fromEntries(new FormData(ev.target));
    try {
      await api({ action: 'save' }, { id, data });
      modalUser.hide();
      alertMsg('Data pengguna tersimpan.', 'success');
      loadTable();
    } catch (e) { alertMsg(e.message); }
  });

  $el('#frmReset').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try {
      const r = await api({ action: 'reset_password' }, {
        id: +$el('#resetId').value,
        password: $el('#resetPass').value
      });
      modalReset.hide();
      alertMsg(r.message, 'success');
    } catch (e) { alertMsg(e.message); }
  });

  loadTable();
})();
