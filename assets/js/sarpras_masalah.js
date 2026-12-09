(() => {
  const cfg  = window.SARPRAS_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modal = new bootstrap.Modal($el('#modalPerbaikan'));

  let kelasLoaded = false;
  let rowsCache = [];

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  function resolveFotoUrl(r) {
    if (r.foto_bukti) return cfg.fotoMasalahBase + encodeURIComponent(r.foto_bukti);
    if (r.jurnal_foto) return cfg.fotoJurnalBase + encodeURIComponent(r.jurnal_foto);
    return '';
  }

  function renderTable() {
    const tb = $el('#tblSarpras tbody');
    if (!rowsCache.length) {
      tb.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">Tidak ada laporan kerusakan sarana &amp; prasarana saat ini.</td></tr>';
      return;
    }

    const urgCls = { Kritis: 'bg-danger', Tinggi: 'bg-warning text-dark', Sedang: 'bg-info text-dark', Rendah: 'bg-secondary' };
    const stCls  = { Baru: 'bg-danger', Diproses: 'bg-warning text-dark', Selesai: 'bg-success' };

    tb.innerHTML = rowsCache.map((r, idx) => {
      const fUrl = resolveFotoUrl(r);
      const fotoHtml = fUrl
        ? `<a href="${fUrl}" target="_blank" rel="noopener" title="Klik untuk perbesar foto bukti">
             <img src="${fUrl}" alt="Foto Bukti" class="rounded border" style="width:54px;height:40px;object-fit:cover">
           </a>`
        : '<span class="text-muted small">-</span>';
      const estHtml = r.estimasi_selesai
        ? `<div class="small text-muted mt-1"><i class="bi bi-calendar-check me-1"></i>Est: <strong>${esc(r.estimasi_selesai)}</strong></div>`
        : '';

      return `<tr class="${r.tingkat_urgensi === 'Kritis' && r.status_penanganan !== 'Selesai' ? 'table-danger' : ''}">
        <td class="small text-nowrap">${esc(r.tanggal)}</td>
        <td><div class="fw-semibold">${esc(r.nama_kelas)}</div><div class="small text-muted">${esc(r.pelapor_nama)}</div></td>
        <td><span class="badge ${urgCls[r.tingkat_urgensi] || 'bg-secondary'}">${esc(r.tingkat_urgensi)}</span></td>
        <td class="small" style="white-space:pre-line;min-width:200px">${esc(r.deskripsi_masalah)}</td>
        <td class="text-center">${fotoHtml}</td>
        <td class="text-nowrap">
          <span class="badge ${stCls[r.status_penanganan] || 'bg-secondary'}">${esc(r.status_penanganan)}</span>
          ${estHtml}
        </td>
        <td class="small" style="min-width:180px">
          ${r.catatan_tindak_lanjut ? `${esc(r.catatan_tindak_lanjut)}<div class="text-muted" style="font-size:.72rem">Oleh: ${esc(r.penindak_nama || '-')}</div>` : '<span class="text-muted">Belum ada catatan</span>'}
        </td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-primary" data-edit="${idx}"><i class="bi bi-tools me-1"></i>Update</button>
        </td>
      </tr>`;
    }).join('');
  }

  async function loadData() {
    try {
      const res = await fetch(cfg.api + '?' + new URLSearchParams({
        kelas_id: $el('#fltKelas').value || '0',
        status_penanganan: $el('#fltStatus').value || ''
      }), { cache: 'no-store' });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);

      if (!kelasLoaded && json.kelas) {
        $el('#fltKelas').innerHTML = '<option value="0">Semua Kelas</option>'
          + json.kelas.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
        kelasLoaded = true;
      }

      const s = json.summary;
      $el('#kpiTotal').textContent    = s.total;
      $el('#kpiBaru').textContent     = s.baru;
      $el('#kpiDiproses').textContent = s.diproses;
      $el('#kpiSelesai').textContent  = s.selesai;

      rowsCache = json.data || [];
      renderTable();
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#tblSarpras').addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-edit]');
    if (!b) return;
    const r = rowsCache[parseInt(b.dataset.edit, 10)];
    if (!r) return;
    $el('#sarId').value       = String(r.id);
    $el('#sarStatus').value   = r.status_penanganan === 'Baru' ? 'Diproses' : r.status_penanganan;
    $el('#sarEstimasi').value = r.estimasi_selesai || '';
    $el('#sarCatatan').value  = r.catatan_tindak_lanjut || '';
    const fUrl = resolveFotoUrl(r);
    $el('#sarInfo').innerHTML = `<strong>${esc(r.nama_kelas)}</strong> (${esc(r.tanggal)}) &mdash; ${esc(r.deskripsi_masalah)}`
      + (fUrl ? `<div class="mt-2"><a href="${fUrl}" target="_blank" rel="noopener"><img src="${fUrl}" class="img-thumbnail" style="max-height:130px"></a></div>` : '');
    modal.show();
  });

  $el('#frmPerbaikan').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const payload = Object.fromEntries(new FormData(ev.target).entries());
    payload.action = 'tindak_lanjut';
    const btn = $el('#btnSimpanSar');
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

  $el('#fltKelas').addEventListener('change', loadData);
  $el('#fltStatus').addEventListener('change', loadData);
  $el('#btnRefresh').addEventListener('click', loadData);

  loadData();
})();
