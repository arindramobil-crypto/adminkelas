(() => {
  const cfg = window.JADWAL_VIEW_CFG;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  let kelasMeta = [];
  let rawRows   = [];
  let guruSubMode = 'saya'; // 'saya' | 'kelas'

  function alertMsg(msg, type = 'danger') {
    const box = $el('#alertBox');
    if (box) box.innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function apiGet(params) {
    const res = await fetch(cfg.api + '?' + new URLSearchParams(params), { cache: 'no-store' });
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal memuat jadwal.');
    return json;
  }

  function updateWaliInfo() {
    const badge = $el('#waliInfo');
    const sub   = $el('#printSubTitle');
    const sel   = $el('#fltKelas');
    if (!sel) return;
    const kid = parseInt(sel.value || '0', 10);
    const k   = kelasMeta.find(x => Number(x.id) === kid);
    if (badge) {
      badge.innerHTML = k
        ? `<i class="bi bi-person-check me-1"></i>Wali Kelas ${esc(k.nama_kelas)}: <strong>${esc(k.wali_kelas || '-')}</strong>`
        : 'Menampilkan seluruh kelas';
    }
    if (sub) {
      sub.textContent = k ? `Kelas ${k.nama_kelas}` : 'Semua Kelas';
    }
  }

  function renderPiketNote(r) {
    if (!r.is_today || !r.status_kehadiran_guru) return '';
    if (r.status_kehadiran_guru === 'Digantikan Guru Piket') {
      return `<div class="mt-1 small text-info-emphasis">
        <i class="bi bi-person-lines-fill me-1"></i><strong>Digantikan:</strong> ${esc(r.guru_pengganti_nama || 'Guru Piket')}
        ${r.catatan_piket ? ` &mdash; ${esc(r.catatan_piket)}` : ''}
      </div>`;
    }
    if (r.status_kehadiran_guru === 'Tugas Mandiri/Kosong') {
      return `<div class="mt-1 small text-secondary">
        <i class="bi bi-file-earmark-text me-1"></i><strong>Tugas Mandiri:</strong> ${esc(r.catatan_piket || 'Kerjakan tugas di kelas')}
      </div>`;
    }
    return '';
  }

  function renderSchedule() {
    const q   = ($el('#fltCari')?.value || '').trim().toLowerCase();
    const fltHari = $el('#fltHari')?.value || '';
    const filtered = rawRows.filter(r => {
      if (!q) return true;
      const hay = `${r.nama_mapel} ${r.kode_mapel} ${r.nama_guru} ${r.nama_kelas} jam ${r.jam_ke}`.toLowerCase();
      return hay.includes(q);
    });

    const container = $el('#jadwalContainer');
    if (!filtered.length) {
      container.innerHTML = `<div class="col-12"><div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5">
        <i class="bi bi-calendar-x fs-1 d-block mb-2"></i>
        Tidak ada jadwal pelajaran yang ditemukan untuk filter ini.
      </div></div></div>`;
      return;
    }

    // Kelompokkan berdasarkan hari
    const grouped = {};
    filtered.forEach(r => {
      if (!grouped[r.hari]) grouped[r.hari] = [];
      grouped[r.hari].push(r);
    });

    const daysToShow = fltHari ? [fltHari] : DAYS.filter(d => grouped[d]?.length);
    const colClass   = daysToShow.length === 1 ? 'col-12' : 'col-12 col-lg-6';

    container.innerHTML = daysToShow.map(day => {
      const items   = grouped[day] || [];
      const isToday = day === cfg.hariIni;
      const todayBadge = isToday ? '<span class="badge bg-primary ms-2">Hari Ini</span>' : '';

      const listHtml = items.length ? items.map(r => {
        const liveTag = r.sedang_berlangsung
          ? '<span class="badge bg-warning text-dark ms-1">Berlangsung</span>'
          : '';
        const isiBtn = (cfg.mode === 'guru' && guruSubMode === 'saya' && isToday && cfg.createUrl)
          ? `<a href="${cfg.createUrl}?jadwal_id=${r.id}" class="btn btn-sm btn-primary no-print text-nowrap">
               <i class="bi bi-lightning-charge-fill me-1"></i>Isi KBM
             </a>`
          : '';
        const showKelas = (cfg.mode === 'guru' && guruSubMode === 'saya') || parseInt($el('#fltKelas')?.value || '0', 10) === 0;
        return `<div class="list-group-item py-2 px-3 ${r.sedang_berlangsung ? 'slot-live' : ''}">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <div>
              <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                <span class="badge text-bg-primary">Jam ${esc(r.jam_ke)}</span>
                <span class="small text-muted font-monospace">${esc(r.jam_mulai)} - ${esc(r.jam_selesai)}</span>
                ${showKelas ? `<span class="badge text-bg-light border text-dark">${esc(r.nama_kelas)}</span>` : ''}
                ${liveTag}
              </div>
              <div class="fw-semibold">${esc(r.nama_mapel)} <span class="text-muted small fw-normal">(${esc(r.kode_mapel)})</span></div>
              <div class="small text-muted"><i class="bi bi-person me-1"></i>${esc(r.nama_guru)}</div>
              ${renderPiketNote(r)}
            </div>
            ${isiBtn}
          </div>
        </div>`;
      }).join('') : '<div class="p-3 text-center text-muted small">Tidak ada jadwal pada hari ini.</div>';

      return `<div class="${colClass}">
        <div class="card border-0 shadow-sm h-100 ${isToday ? 'day-card-today' : ''}">
          <div class="card-header bg-white d-flex justify-content-between align-items-center py-2 px-3">
            <div class="fw-bold">${esc(day)}${todayBadge}</div>
            <span class="badge rounded-pill text-bg-light border text-dark">${items.length} sesi</span>
          </div>
          <div class="list-group list-group-flush">${listHtml}</div>
        </div>
      </div>`;
    }).join('');
  }

  async function loadSchedule() {
    $el('#jadwalContainer').innerHTML = '<div class="col-12 text-center text-muted py-5">Memuat jadwal...</div>';
    try {
      const params = { action: 'list' };
      const hari   = $el('#fltHari')?.value || '';
      if (hari) params.hari = hari;

      if (cfg.mode === 'guru' && guruSubMode === 'saya') {
        params.guru_id = cfg.guruId;
      } else {
        const kid = parseInt($el('#fltKelas')?.value || '0', 10);
        if (kid > 0) params.kelas_id = kid;
      }

      const json = await apiGet(params);
      rawRows = json.data || [];
      updateWaliInfo();
      renderSchedule();
    } catch (e) {
      alertMsg(e.message);
    }
  }

  async function init() {
    try {
      const meta = await apiGet({ action: 'meta' });
      kelasMeta = meta.kelas || [];
      const selKelas = $el('#fltKelas');
      if (selKelas) {
        const savedKelas = localStorage.getItem('adminkelas_siswa_kelas_id') || '';
        selKelas.innerHTML = '<option value="0">Semua Kelas</option>'
          + kelasMeta.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
        if (cfg.mode === 'siswa') {
          if (savedKelas && kelasMeta.some(k => String(k.id) === savedKelas)) {
            selKelas.value = savedKelas;
          } else if (kelasMeta.length > 0) {
            selKelas.value = String(kelasMeta[0].id);
          }
        }
      }
      await loadSchedule();
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#fltKelas')?.addEventListener('change', (ev) => {
    if (cfg.mode === 'siswa') {
      localStorage.setItem('adminkelas_siswa_kelas_id', ev.target.value);
    }
    loadSchedule();
  });
  $el('#fltHari')?.addEventListener('change', loadSchedule);
  $el('#fltCari')?.addEventListener('input', renderSchedule);

  $el('#btnHariIni')?.addEventListener('click', () => {
    const sel = $el('#fltHari');
    if (!sel) return;
    sel.value = DAYS.includes(cfg.hariIni) ? cfg.hariIni : '';
    loadSchedule();
  });

  $el('#btnPrintJadwal')?.addEventListener('click', () => window.print());

  $el('#guruJadwalTabs')?.addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-gmode]');
    if (!b) return;
    guruSubMode = b.dataset.gmode;
    document.querySelectorAll('#guruJadwalTabs button').forEach(x => x.classList.toggle('active', x === b));
    $el('#wrapFltKelas')?.classList.toggle('d-none', guruSubMode === 'saya');
    loadSchedule();
  });

  init();
})();
