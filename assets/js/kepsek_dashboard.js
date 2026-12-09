(() => {
  const cfg = window.KEPSEK_CFG;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  let chartInst = null;

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  function renderChart(c) {
    const ctx = $el('#chartJurusan').getContext('2d');
    const labels = c.labels || [];
    const dataHadir = c.hadir || [];

    if (chartInst) {
      chartInst.data.labels = labels;
      chartInst.data.datasets[0].data = dataHadir;
      chartInst.update();
      return;
    }

    chartInst = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [{
          label: 'Kehadiran Siswa (%)',
          data: dataHadir,
          backgroundColor: dataHadir.map(v => v >= 90 ? '#16a34a' : (v >= 75 ? '#2563eb' : '#dc2626')),
          borderRadius: 6,
          maxBarThickness: 48
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: { beginAtZero: true, max: 100, ticks: { callback: v => v + '%' } }
        },
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: item => `Kehadiran: ${item.parsed.y}%` } }
        }
      }
    });
  }

  function renderMasalah(rows) {
    const tb = $el('#tblMasalahTinggi tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="7" class="text-center text-success py-4"><i class="bi bi-check-circle me-1"></i>Tidak ada masalah kelas berstatus Urgensi Tinggi/Kritis yang belum terselesaikan.</td></tr>';
      return;
    }
    tb.innerHTML = rows.map(r => {
      const urg = r.tingkat_urgensi === 'Kritis'
        ? '<span class="badge bg-danger">Kritis</span>'
        : '<span class="badge bg-warning text-dark">Tinggi</span>';
      const st = r.status_penanganan === 'Diproses'
        ? '<span class="badge bg-warning-subtle text-warning-emphasis border">Diproses</span>'
        : '<span class="badge bg-danger-subtle text-danger border">Baru</span>';
      const est = r.estimasi_selesai ? `<div class="small text-muted">Est: ${esc(r.estimasi_selesai)}</div>` : '';
      const cat = r.catatan_tindak_lanjut ? `<div class="small text-muted mt-1">${esc(r.catatan_tindak_lanjut)}</div>` : '';
      return `<tr class="${r.tingkat_urgensi === 'Kritis' ? 'table-danger' : ''}">
        <td class="small text-nowrap">${esc(r.tanggal)}</td>
        <td class="fw-semibold text-nowrap">${esc(r.nama_kelas)}</td>
        <td class="small">${esc(r.kategori_masalah)}</td>
        <td>${urg}</td>
        <td class="small" style="white-space:pre-line">${esc(r.deskripsi_masalah)}</td>
        <td class="small">${esc(r.pelapor_nama)}</td>
        <td>${st}${est}${cat}</td>
      </tr>`;
    }).join('');
  }

  async function loadData() {
    try {
      const bulan = $el('#fltBulan').value;
      const res = await fetch(cfg.api + '?' + new URLSearchParams({ bulan }), { cache: 'no-store' });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);

      $el('#infoTanggal').textContent = `${json.hari_ini}, ${json.tanggal}`;
      $el('#lastUpdated').textContent = json.updated_at + ' WIB';

      const k = json.kpi;
      $el('#kpiGuruToday').textContent      = k.pct_guru_today + '%';
      $el('#kpiGuruBulan').textContent      = k.pct_guru_bulan + '%';
      $el('#kpiGuruTelat').textContent      = k.guru_telat_bulan;
      $el('#kpiJurnalToday').textContent    = k.pct_jurnal_today + '%';
      $el('#kpiJurnalTodaySub').textContent = `(${k.jurnal_today}/${k.jadwal_today})`;
      $el('#kpiJurnalBulan').textContent    = k.pct_jurnal_bulan + '%';
      $el('#kpiJurnalBulanSub').textContent = `${k.jurnal_bulan}/${k.target_jurnal_bln}`;
      $el('#kpiSiswaToday').textContent     = k.pct_siswa_today + '%';
      $el('#kpiSiswaBulan').textContent     = k.pct_siswa_bulan + '%';
      $el('#kpiMasalahTinggi').textContent  = k.masalah_tinggi;

      renderChart(json.chart_jurusan || { labels: [], hadir: [] });
      renderMasalah(json.masalah_tinggi || []);
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#fltBulan').addEventListener('change', loadData);
  $el('#btnRefresh').addEventListener('click', loadData);

  loadData();
  setInterval(loadData, 60000);
})();
