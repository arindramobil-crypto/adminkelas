(() => {
  const cfg = window.JURNAL_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $ = (s) => document.querySelector(s);
  const modal = new bootstrap.Modal($('#modalJurnal'));
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  let metaLoaded = false;

  function alertMsg(msg, type = 'danger') {
    $('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function apiGet(params) {
    const res = await fetch(cfg.api + '?' + new URLSearchParams(params));
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal.');
    return json;
  }

  async function ensureMeta() {
    if (metaLoaded) return;
    const { kelas, mapel } = await apiGet({ action: 'meta' });
    $('#inpKelas').innerHTML = '<option value="">- Pilih Kelas -</option>' +
      kelas.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
    $('#inpMapel').innerHTML = '<option value="">- Pilih Mapel -</option>' +
      mapel.map(m => `<option value="${m.id}">${esc(m.kode_mapel)} - ${esc(m.nama_mapel)}</option>`).join('');
    metaLoaded = true;
  }

  function renderSiswaRows(rows) {
    const tb = $('#tblPresensiSiswa tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Tidak ada siswa aktif di kelas ini.</td></tr>';
      return;
    }
    tb.innerHTML = rows.map((s, i) => {
      const sid = s.siswa_id ?? s.id;
      const st = s.status || 'H';
      const ket = s.keterangan || '';
      const opts = ['H', 'S', 'I', 'A'].map(code => `
        <input type="radio" class="btn-check" name="ps_${sid}" id="ps_${sid}_${code}" value="${code}" ${st === code ? 'checked' : ''}>
        <label class="btn btn-outline-${code === 'H' ? 'success' : (code === 'A' ? 'danger' : 'warning')} btn-sm" for="ps_${sid}_${code}">${code}</label>
      `).join('');
      return `<tr data-siswa-id="${sid}">
        <td>${i + 1}</td>
        <td>${esc(s.nis)}</td>
        <td>${esc(s.nama_siswa)}</td>
        <td><div class="btn-group" role="group">${opts}</div></td>
        <td><input type="text" class="form-control form-control-sm ps-ket" value="${esc(ket)}" placeholder="Keterangan"></td>
      </tr>`;
    }).join('');
  }

  async function loadSiswaByKelas(kelasId) {
    if (!kelasId) {
      $('#tblPresensiSiswa tbody').innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Pilih kelas terlebih dahulu untuk memuat daftar siswa.</td></tr>';
      return;
    }
    $('#tblPresensiSiswa tbody').innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Memuat daftar siswa...</td></tr>';
    try {
      const { data } = await apiGet({ action: 'siswa', kelas_id: kelasId });
      renderSiswaRows(data);
    } catch (e) { alertMsg(e.message); }
  }

  async function loadList() {
    try {
      const bulan = $('#filterBulan').value;
      const { data } = await apiGet({ action: 'list', bulan });
      $('#tblJurnal tbody').innerHTML = data.length ? data.map(r => {
        const foto = r.dokumentasi_foto
          ? `<a href="${cfg.uploadBase + encodeURIComponent(r.dokumentasi_foto)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">Lihat</a>`
          : '<span class="text-muted">-</span>';
        const rekap = `<span class="badge bg-success">${r.jml_h || 0}</span> `
                    + `<span class="badge bg-warning text-dark">${r.jml_s || 0}</span> `
                    + `<span class="badge bg-info text-dark">${r.jml_i || 0}</span> `
                    + `<span class="badge bg-danger">${r.jml_a || 0}</span>`;
        return `<tr>
          <td class="text-nowrap">${esc(r.tanggal)}</td>
          <td>${esc(r.jam_ke)}</td>
          <td class="text-nowrap">${esc(r.nama_kelas)}</td>
          <td>${esc(r.nama_mapel)}</td>
          <td>${esc(r.materi_pokok)}</td>
          <td class="text-nowrap">${rekap}</td>
          <td>${foto}</td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary" data-edit="${r.id}">Ubah</button>
            <button class="btn btn-sm btn-outline-danger" data-del="${r.id}">Hapus</button>
          </td>
        </tr>`;
      }).join('') : '<tr><td colspan="8" class="text-center text-muted py-4">Belum ada jurnal pada bulan ini.</td></tr>';
    } catch (e) { alertMsg(e.message); }
  }

  async function openForm(id) {
    try {
      await ensureMeta();
      $('#frmJurnal').reset();
      $('#inpId').value = String(id);
      $('#inpTanggal').value = cfg.today;
      $('#fotoPreview').innerHTML = '';

      if (id === 0) {
        $('#modalTitle').textContent = 'Tambah Jurnal Kelas';
        renderSiswaRows([]);
        $('#tblPresensiSiswa tbody').innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Pilih kelas terlebih dahulu untuk memuat daftar siswa.</td></tr>';
      } else {
        $('#modalTitle').textContent = 'Ubah Jurnal Kelas';
        const { data, presensi } = await apiGet({ action: 'get', id });
        $('#inpTanggal').value = data.tanggal;
        $('#inpJamKe').value = data.jam_ke;
        $('#inpKelas').value = String(data.kelas_id);
        $('#inpMapel').value = String(data.mapel_id);
        $('#inpMateri').value = data.materi_pokok;
        $('#inpKegiatan').value = data.kegiatan_pembelajaran || '';
        $('#inpCatatan').value = data.catatan_kejadian || '';
        if (data.dokumentasi_foto) {
          $('#fotoPreview').innerHTML = `Foto saat ini: <a href="${cfg.uploadBase + encodeURIComponent(data.dokumentasi_foto)}" target="_blank" rel="noopener">${esc(data.dokumentasi_foto)}</a> (unggah baru untuk mengganti)`;
        }
        renderSiswaRows(presensi);
      }
      modal.show();
    } catch (e) { alertMsg(e.message); }
  }

  $('#btnAdd').addEventListener('click', () => openForm(0));
  $('#filterBulan').addEventListener('change', loadList);
  $('#inpKelas').addEventListener('change', (ev) => loadSiswaByKelas(ev.target.value));
  $('#btnAllHadir').addEventListener('click', () => {
    document.querySelectorAll('#tblPresensiSiswa tbody tr[data-siswa-id]').forEach(tr => {
      const sid = tr.dataset.siswaId;
      const rH = $(`#ps_${sid}_H`);
      if (rH) rH.checked = true;
    });
  });

  $('#tblJurnal').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.edit) return openForm(+b.dataset.edit);
    if (b.dataset.del && confirm('Hapus jurnal beserta presensi siswanya?')) {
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

  $('#frmJurnal').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const presensi = [];
    document.querySelectorAll('#tblPresensiSiswa tbody tr[data-siswa-id]').forEach(tr => {
      const sid = +tr.dataset.siswaId;
      const checked = tr.querySelector(`input[name="ps_${sid}"]:checked`);
      const ket = tr.querySelector('.ps-ket')?.value || '';
      presensi.push({ siswa_id: sid, status: checked ? checked.value : 'H', keterangan: ket });
    });

    const fd = new FormData(ev.target);
    fd.append('action', 'save');
    fd.append('presensi', JSON.stringify(presensi));

    const btn = $('#btnSimpan');
    btn.disabled = true;
    try {
      const res = await fetch(cfg.api + '?action=save', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd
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
