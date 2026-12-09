(() => {
  const cfg = window.MON_CFG;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let dtHarian = null, dtSum = null, dtDet = null;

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

  function statusBadge(st) {
    const map = {
      'Hadir': 'success',
      'Izin': 'info text-dark',
      'Sakit': 'warning text-dark',
      'Dinas Luar': 'primary',
      'Belum Absen': 'secondary'
    };
    return `<span class="badge bg-${map[st] || 'secondary'}">${esc(st)}</span>`;
  }

  function lokasiHtml(lok) {
    if (!lok) return '<span class="text-muted">-</span>';
    return `<a href="https://maps.google.com/?q=${encodeURIComponent(lok)}" target="_blank" rel="noopener" class="text-decoration-none"><i class="bi bi-geo-alt"></i> ${esc(lok)}</a>`;
  }

  function renderStats(stats) {
    const colors = { 'Hadir': 'success', 'Izin': 'info', 'Sakit': 'warning', 'Dinas Luar': 'primary', 'Belum Absen': 'secondary', 'Total Guru': 'dark' };
    $el('#statCards').innerHTML = Object.entries(stats).map(([k, v]) => `
      <div class="col-6 col-md">
        <div class="card shadow-sm border-start border-4 border-${colors[k] || 'secondary'}">
          <div class="card-body py-2 px-3">
            <div class="small text-muted">${esc(k)}</div>
            <div class="fs-4 fw-bold">${v}</div>
          </div>
        </div>
      </div>
    `).join('');
  }

  function toggleMode() {
    const mode = $el('#fltMode').value;
    $el('#wrapTanggal').classList.toggle('d-none', mode !== 'tanggal');
    $el('#wrapBulan').classList.toggle('d-none', mode !== 'bulan');
    $el('#panelHarian').classList.toggle('d-none', mode !== 'tanggal');
    $el('#panelBulanan').classList.toggle('d-none', mode !== 'bulan');
  }

  async function loadData() {
    $el('#alertBox').innerHTML = '';
    const mode    = $el('#fltMode').value;
    const tanggal = $el('#fltTanggal').value;
    const bulan   = $el('#fltBulan').value;
    const status  = $el('#fltStatus').value;

    $el('#printSub').textContent = mode === 'tanggal' ? ('Tanggal: ' + tanggal) : ('Periode Bulan: ' + bulan);

    try {
      const qs = new URLSearchParams({ action: 'admin_monitor', mode, tanggal, bulan, status });
      const res = await fetch(cfg.api + '?' + qs);
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal memuat data.');

      renderStats(json.stats || {});

      if (mode === 'tanggal') {
        if (dtHarian) { dtHarian.destroy(); dtHarian = null; }
        $el('#tblHarian tbody').innerHTML = (json.data || []).map((r, i) => `
          <tr>
            <td>${i + 1}</td>
            <td>${esc(r.nip_nis || '-')}</td>
            <td class="fw-medium">${esc(r.nama_lengkap)}</td>
            <td>${statusBadge(r.status)}</td>
            <td>${esc(r.jam_masuk || '-')}</td>
            <td>${esc(r.jam_keluar || '-')}</td>
            <td class="small">${lokasiHtml(r.lokasi_lat_long)}</td>
            <td>${esc(r.keterangan || '-')}</td>
          </tr>`).join('');
        dtHarian = $('#tblHarian').DataTable({
          pageLength: 25,
          order: [[2, 'asc']],
          columnDefs: [{ orderable: false, targets: [0] }],
          language: dtLang
        });
      } else {
        if (dtSum) { dtSum.destroy(); dtSum = null; }
        if (dtDet) { dtDet.destroy(); dtDet = null; }

        $el('#tblBulanSum tbody').innerHTML = (json.summary || []).map((r, i) => `
          <tr>
            <td>${i + 1}</td>
            <td>${esc(r.nip_nis || '-')}</td>
            <td class="fw-medium">${esc(r.nama_lengkap)}</td>
            <td><span class="badge bg-success">${r.hadir || 0}</span></td>
            <td><span class="badge bg-info text-dark">${r.izin || 0}</span></td>
            <td><span class="badge bg-warning text-dark">${r.sakit || 0}</span></td>
            <td><span class="badge bg-primary">${r.dinas_luar || 0}</span></td>
            <td><strong>${r.total || 0}</strong></td>
          </tr>`).join('');
        dtSum = $('#tblBulanSum').DataTable({
          pageLength: 25,
          order: [[2, 'asc']],
          columnDefs: [{ orderable: false, targets: [0] }],
          language: dtLang
        });

        $el('#tblBulanDet tbody').innerHTML = (json.detail || []).map(r => `
          <tr>
            <td class="text-nowrap">${esc(r.tanggal)}</td>
            <td class="fw-medium">${esc(r.nama_lengkap)}</td>
            <td>${statusBadge(r.status)}</td>
            <td>${esc(r.jam_masuk || '-')}</td>
            <td>${esc(r.jam_keluar || '-')}</td>
            <td class="small">${lokasiHtml(r.lokasi_lat_long)}</td>
            <td>${esc(r.keterangan || '-')}</td>
          </tr>`).join('');
        dtDet = $('#tblBulanDet').DataTable({
          pageLength: 10,
          order: [[0, 'desc']],
          language: dtLang
        });
      }
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#fltMode').addEventListener('change', () => { toggleMode(); loadData(); });
  $el('#fltTanggal').addEventListener('change', loadData);
  $el('#fltBulan').addEventListener('change', loadData);
  $el('#fltStatus').addEventListener('change', loadData);
  $el('#btnTampil').addEventListener('click', loadData);

  $el('#btnExport').addEventListener('click', () => {
    const bulan = $el('#fltMode').value === 'bulan'
      ? $el('#fltBulan').value
      : $el('#fltTanggal').value.slice(0, 7);
    window.location.href = cfg.exportApi + '?' + new URLSearchParams({
      type: 'presensi_guru',
      bulan,
      format: 'csv'
    });
  });

  toggleMode();
  loadData();
})();
