(() => {
  const API = window.DASH_CFG.api;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  let kbmRows = [];
  let kbmFilter = 'all';
  let chartInstance = null;

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  function renderKbmTable() {
    const filtered = kbmRows.filter(r => {
      if (kbmFilter === 'sudah') return r.sudah_diisi;
      if (kbmFilter === 'belum') return !r.sudah_diisi;
      return true;
    });

    const tb = $el('#tblKbm tbody');
    if (!filtered.length) {
      tb.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-4">${
        kbmRows.length === 0
          ? 'Belum ada jadwal pelajaran terdaftar untuk hari ini.'
          : 'Tidak ada data untuk filter ini.'
      }</td></tr>`;
      return;
    }

    tb.innerHTML = filtered.map(r => {
      const liveTag = r.sedang_berlangsung
        ? ' <span class="badge bg-warning text-dark ms-1">Berlangsung</span>'
        : '';
      let statusBadge;
      const st = r.status_kehadiran_guru;
      if (st === 'Terlambat') {
        statusBadge = `<span class="badge bg-warning text-dark"><i class="bi bi-clock-history me-1"></i>Terlambat +${Number(r.menit_terlambat || 0)}m</span>`;
      } else if (st === 'Digantikan Guru Piket') {
        statusBadge = `<span class="badge bg-info text-dark"><i class="bi bi-person-lines-fill me-1"></i>Digantikan${r.guru_pengganti_nama ? ': ' + esc(r.guru_pengganti_nama) : ''}</span>`;
      } else if (st === 'Tugas Mandiri/Kosong') {
        statusBadge = '<span class="badge bg-secondary"><i class="bi bi-file-earmark-text me-1"></i>Tugas Mandiri/Kosong</span>';
      } else if (st === 'Hadir Mengajar' || r.jurnal_id) {
        statusBadge = '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Hadir Mengajar</span>';
      } else if (r.sudah_lewat_15) {
        statusBadge = '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Belum Masuk (&gt;15m)</span>';
      } else {
        statusBadge = '<span class="badge bg-danger"><i class="bi bi-exclamation-circle me-1"></i>Belum Diisi</span>';
      }
      const materiOrPiket = r.materi_pokok
        ? esc(r.materi_pokok)
        : (r.catatan_piket ? `<span class="text-info-emphasis">${esc(r.catatan_piket)}</span>` : '<span class="text-muted">-</span>');
      const rowCls = (r.sedang_berlangsung && !r.sudah_diisi) || r.sudah_lewat_15
        ? 'table-danger'
        : (st === 'Terlambat' ? 'table-warning' : '');
      return `<tr class="${rowCls}">
        <td class="fw-semibold">Jam ${esc(r.jam_ke)}</td>
        <td class="text-nowrap small">${esc(r.jam_mulai)} - ${esc(r.jam_selesai)}${liveTag}</td>
        <td class="fw-medium text-nowrap">${esc(r.nama_kelas)}</td>
        <td>${esc(r.nama_mapel)}</td>
        <td>${esc(r.nama_guru)}</td>
        <td class="small">${materiOrPiket}</td>
        <td class="text-center text-nowrap">${statusBadge}</td>
      </tr>`;
    }).join('');
  }

  function renderChart(chartData) {
    const ctx = $el('#chartKehadiran').getContext('2d');
    if (chartInstance) {
      chartInstance.data.labels = chartData.labels;
      chartInstance.data.datasets[0].data = chartData.siswa;
      chartInstance.data.datasets[1].data = chartData.guru;
      chartInstance.update();
      return;
    }

    chartInstance = new Chart(ctx, {
      type: 'line',
      data: {
        labels: chartData.labels,
        datasets: [
          {
            label: 'Kehadiran Siswa (%)',
            data: chartData.siswa,
            borderColor: '#2563eb',
            backgroundColor: 'rgba(37, 99, 235, 0.12)',
            fill: true,
            tension: 0.3,
            spanGaps: true,
            pointRadius: 3
          },
          {
            label: 'Kehadiran Guru (%)',
            data: chartData.guru,
            borderColor: '#16a34a',
            backgroundColor: 'rgba(22, 163, 74, 0.10)',
            fill: true,
            tension: 0.3,
            spanGaps: true,
            pointRadius: 3
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
          y: {
            beginAtZero: true,
            max: 100,
            ticks: { callback: (v) => v + '%' }
          }
        },
        plugins: {
          tooltip: {
            callbacks: {
              label: (item) => `${item.dataset.label}: ${item.parsed.y !== null ? item.parsed.y + '%' : 'Tidak ada data'}`
            }
          }
        }
      }
    });
  }

  async function loadDashboard() {
    try {
      const res = await fetch(API, { cache: 'no-store' });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal memuat dashboard.');

      $el('#infoTanggal').textContent = `${json.hari_ini}, ${json.tanggal}`;
      $el('#badgeHari').textContent   = json.hari_ini;
      $el('#lastUpdated').textContent = json.updated_at + ' WIB';

      const s = json.stats;
      $el('#stGuruHadir').textContent    = s.guru_hadir;
      $el('#stTotalGuru').textContent    = s.total_guru;
      $el('#stJadwalTerisi').textContent = s.jadwal_terisi;
      $el('#stTotalJadwal').textContent  = s.total_jadwal_hari_ini;
      $el('#stKelasTerisi').textContent  = s.kelas_terisi_jurnal;
      $el('#stTotalKelas').textContent   = s.total_kelas;
      $el('#stSiswaAbsen').textContent   = s.siswa_tidak_hadir;
      $el('#stSakit').textContent        = s.siswa_sakit;
      $el('#stIzin').textContent         = s.siswa_izin;
      $el('#stAlpa').textContent         = s.siswa_alpa;
      $el('#stTotalSiswa').textContent   = s.total_siswa;

      const pct = s.total_jadwal_hari_ini > 0
        ? Math.round((s.jadwal_terisi / s.total_jadwal_hari_ini) * 100)
        : 0;
      $el('#barJurnal').style.width = pct + '%';

      kbmRows = json.monitoring_kbm || [];
      renderKbmTable();
      renderChart(json.chart);
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#fltKbm').addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-filter]');
    if (!b) return;
    kbmFilter = b.dataset.filter;
    document.querySelectorAll('#fltKbm button').forEach(x => x.classList.toggle('active', x === b));
    renderKbmTable();
  });

  $el('#btnRefresh').addEventListener('click', loadDashboard);

  loadDashboard();
  setInterval(loadDashboard, 60000);
})();
