(() => {
  const cfg = window.SISWA_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modalSiswa  = new bootstrap.Modal($el('#modalSiswa'));
  const modalImport = new bootstrap.Modal($el('#modalImport'));
  const modalGenEl  = $el('#modalGenAkun');
  const modalGen    = modalGenEl ? new bootstrap.Modal(modalGenEl) : null;
  let dt = null;
  let kelasOpts = [];

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function api(params, body) {
    const url = cfg.api + '?' + new URLSearchParams({ e: 'siswa', ...params });
    const opt = body ? {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ e: 'siswa', ...params, ...body })
    } : {};
    const res = await fetch(url, opt);
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal.');
    return json;
  }

  async function loadKelasOptions() {
    const { options } = await api({ action: 'meta' });
    kelasOpts = options.kelas_id || [];
    const htmlOpts = kelasOpts.map(k => `<option value="${k.id}">${esc(k.label)}</option>`).join('');
    $el('#fltKelas').innerHTML = '<option value="0">Semua Kelas</option>' + htmlOpts;
    $el('#inpKelas').innerHTML = '<option value="">- Pilih Kelas -</option>' + htmlOpts;
    $el('#impDefaultKelas').innerHTML = '<option value="0">- Ikuti kolom nama_kelas di CSV -</option>' + htmlOpts;
    if ($el('#genKelas')) {
      $el('#genKelas').innerHTML = '<option value="0">Semua Kelas</option>' + htmlOpts;
    }
  }

  async function loadTable() {
    try {
      const kelasId = $el('#fltKelas').value;
      const params = { action: 'list' };
      if (kelasId && kelasId !== '0') params.kelas_id = kelasId;
      const { data } = await api(params);

      if (dt) { dt.destroy(); dt = null; }
      $el('#tblSiswa tbody').innerHTML = data.map((r, i) => {
        const stBadge = Number(r.status_aktif) === 1
          ? '<span class="badge text-bg-success">Aktif</span>'
          : '<span class="badge text-bg-secondary">Nonaktif</span>';
        const pengurusTag = Number(r.is_pengurus_kelas) === 1
          ? ' <span class="badge bg-info text-dark" title="Pengurus Kelas">Pengurus</span>'
          : '';
        const akunBadge = r.user_id
          ? `<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check-circle me-1"></i>${esc(r.akun_username || r.nis)}</span>`
          : '<span class="badge text-bg-light border text-muted">Belum Ada</span>';
        return `<tr>
          <td>${i + 1}</td>
          <td><code>${esc(r.nis)}</code></td>
          <td class="fw-medium">${esc(r.nama_siswa)}${pengurusTag}</td>
          <td>${esc(r.jenis_kelamin)}</td>
          <td>${r.nama_kelas ? esc(r.nama_kelas) : '<span class="text-muted">-</span>'}</td>
          <td class="small">${r.no_wa_ortu ? esc(r.no_wa_ortu) : '<span class="text-muted">-</span>'}</td>
          <td class="text-nowrap">${akunBadge}</td>
          <td>${stBadge}</td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary" data-edit="${r.id}"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger" data-del="${r.id}"><i class="bi bi-trash"></i></button>
          </td>
        </tr>`;
      }).join('');

      dt = $('#tblSiswa').DataTable({
        pageLength: 10,
        order: [[4, 'asc'], [2, 'asc']],
        columnDefs: [{ orderable: false, targets: [0, 8] }],
        language: {
          search: 'Cari:',
          lengthMenu: 'Tampilkan _MENU_ siswa',
          info: 'Menampilkan _START_ - _END_ dari _TOTAL_ siswa',
          infoEmpty: 'Belum ada data siswa',
          zeroRecords: 'Siswa tidak ditemukan',
          paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
        }
      });
    } catch (e) { alertMsg(e.message); }
  }

  $el('#fltKelas').addEventListener('change', loadTable);

  $el('#btnAdd').addEventListener('click', () => {
    $el('#frmSiswa').reset();
    $el('#siswaId').value = '0';
    $el('#titleSiswa').textContent = 'Tambah Siswa';
    const curKelas = $el('#fltKelas').value;
    if (curKelas && curKelas !== '0') $el('#inpKelas').value = curKelas;
    modalSiswa.show();
  });

  $el('#btnImport').addEventListener('click', () => {
    $el('#frmImport').reset();
    $el('#importResult').innerHTML = '';
    const curKelas = $el('#fltKelas').value;
    if (curKelas && curKelas !== '0') $el('#impDefaultKelas').value = curKelas;
    modalImport.show();
  });

  $el('#btnGenAkun')?.addEventListener('click', () => {
    $el('#frmGenAkun').reset();
    $el('#genResult').innerHTML = '';
    const curKelas = $el('#fltKelas').value;
    if (curKelas && curKelas !== '0') $el('#genKelas').value = curKelas;
    modalGen?.show();
  });

  $el('#frmGenAkun')?.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = $el('#btnDoGen');
    btn.disabled = true;
    $el('#genResult').innerHTML = '<div class="text-muted small">Membuat akun siswa...</div>';
    try {
      const payload = {
        target: $el('#genTarget').value,
        kelas_id: parseInt($el('#genKelas').value || '0', 10),
        reset_password: $el('#genResetPass').checked
      };
      const res = await fetch(cfg.generateApi, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal generate akun.');
      const errList = (json.errors && json.errors.length)
        ? '<ul class="mb-0 mt-2 ps-3">' + json.errors.map(e => `<li>${esc(e)}</li>`).join('') + '</ul>'
        : '';
      $el('#genResult').innerHTML = `<div class="alert alert-success small mb-0"><strong>${esc(json.message)}</strong>${errList}</div>`;
      loadTable();
    } catch (e) {
      $el('#genResult').innerHTML = `<div class="alert alert-danger small mb-0">${esc(e.message)}</div>`;
    } finally {
      btn.disabled = false;
    }
  });

  $el('#tblSiswa').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.edit) {
      try {
        const { data } = await api({ action: 'get', id: +b.dataset.edit });
        $el('#siswaId').value = b.dataset.edit;
        $el('#titleSiswa').textContent = 'Ubah Siswa';
        $el('#inpNis').value = data.nis || '';
        $el('#inpNama').value = data.nama_siswa || '';
        $el('#inpJk').value = data.jenis_kelamin || 'L';
        $el('#inpStatus').value = String(data.status_aktif ?? '1');
        $el('#inpKelas').value = data.kelas_id ? String(data.kelas_id) : '';
        $el('#inpWaOrtu').value = data.no_wa_ortu || '';
        if ($el('#inpPengurus')) $el('#inpPengurus').value = String(data.is_pengurus_kelas ?? '0');
        modalSiswa.show();
      } catch (e) { alertMsg(e.message); }
    }
    if (b.dataset.del && confirm('Hapus data siswa ini?')) {
      try {
        await api({ action: 'delete' }, { id: +b.dataset.del });
        alertMsg('Data siswa dihapus.', 'success');
        loadTable();
      } catch (e) { alertMsg(e.message); }
    }
  });

  $el('#frmSiswa').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try {
      await api({ action: 'save' }, {
        id: +$el('#siswaId').value,
        data: Object.fromEntries(new FormData(ev.target))
      });
      modalSiswa.hide();
      alertMsg('Data siswa tersimpan.', 'success');
      loadTable();
    } catch (e) { alertMsg(e.message); }
  });

  $el('#frmImport').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = $el('#btnDoImport');
    btn.disabled = true;
    $el('#importResult').innerHTML = '<div class="text-muted small">Memproses impor...</div>';
    try {
      const res = await fetch(cfg.importApi, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: new FormData(ev.target)
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal mengimpor.');

      let detail = '';
      if (json.errors && json.errors.length) {
        detail = '<ul class="mb-0 mt-2 ps-3">' + json.errors.map(e => `<li>${esc(e)}</li>`).join('') + '</ul>';
      }
      $el('#importResult').innerHTML = `<div class="alert alert-${json.skipped > 0 ? 'warning' : 'success'} small mb-0">
        <strong>${esc(json.message)}</strong>${detail}
      </div>`;
      loadTable();
    } catch (e) {
      $el('#importResult').innerHTML = `<div class="alert alert-danger small mb-0">${esc(e.message)}</div>`;
    } finally {
      btn.disabled = false;
    }
  });

  (async () => {
    try {
      await loadKelasOptions();
      await loadTable();
    } catch (e) { alertMsg(e.message); }
  })();
})();
