(() => {
  const API = window.PRESENSI_CFG.api;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  let currentCoords = '';
  let todayRow = null;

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

  // Jam digital real-time + tanggal Indonesia
  const hariNama  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
  const bulanNama = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
  function updateClock() {
    const d = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    $el('#jamDigital').textContent = `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
    $el('#tglDigital').textContent = `${hariNama[d.getDay()]}, ${d.getDate()} ${bulanNama[d.getMonth()]} ${d.getFullYear()}`;
  }
  updateClock();
  setInterval(updateClock, 1000);

  // HTML5 Geolocation API
  function captureGps() {
    return new Promise((resolve) => {
      const st = $el('#gpsStatus');
      if (!navigator.geolocation) {
        st.textContent = 'Browser tidak mendukung Geolocation.';
        return resolve('');
      }
      st.textContent = 'Mengambil koordinat GPS...';
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          const lat = pos.coords.latitude.toFixed(6);
          const lng = pos.coords.longitude.toFixed(6);
          currentCoords = `${lat},${lng}`;
          st.textContent = `${currentCoords} (akurasi ±${Math.round(pos.coords.accuracy)} m)`;
          resolve(currentCoords);
        },
        (err) => {
          st.textContent = 'GPS belum aktif/diizinkan (' + err.message + ')';
          resolve(currentCoords);
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 }
      );
    });
  }

  function statusBadge(st) {
    const map = { 'Hadir': 'success', 'Izin': 'info text-dark', 'Sakit': 'warning text-dark', 'Dinas Luar': 'primary' };
    return `<span class="badge bg-${map[st] || 'secondary'}">${esc(st)}</span>`;
  }

  function renderState(row) {
    todayRow = row;
    const btnMasuk = $el('#btnMasuk');
    const btnPulang = $el('#btnPulang');
    const btnIzin = $el('#btnKirimIzin');
    const inpStatusIzin = $el('#inpStatusIzin');
    const inpKetIzin = $el('#inpKetIzin');
    const box = $el('#statusHariIni');

    if (!row) {
      btnMasuk.disabled = false;
      btnPulang.disabled = true;
      btnIzin.disabled = false;
      inpStatusIzin.disabled = false;
      inpKetIzin.disabled = false;
      box.innerHTML = `<div class="d-flex justify-content-between">
        <span>Status hari ini:</span>
        <span class="badge bg-secondary">Belum Absen</span>
      </div>`;
      return;
    }

    // Sudah melakukan presensi hari ini -> Absen Masuk & Form Izin dinonaktifkan
    btnMasuk.disabled = true;
    btnIzin.disabled = true;
    inpStatusIzin.disabled = true;
    inpKetIzin.disabled = true;

    const butuhPulang = (row.status === 'Hadir' || row.status === 'Dinas Luar') && !row.jam_keluar;
    btnPulang.disabled = !butuhPulang;

    const lokLink = row.lokasi_lat_long
      ? `<a href="https://maps.google.com/?q=${encodeURIComponent(row.lokasi_lat_long)}" target="_blank" rel="noopener">${esc(row.lokasi_lat_long)}</a>`
      : '-';

    box.innerHTML = `
      <div class="d-flex justify-content-between align-items-center mb-1">
        <span>Status hari ini:</span>
        ${statusBadge(row.status)}
      </div>
      <div class="d-flex justify-content-between">
        <span>Jam Masuk:</span><strong>${esc(row.jam_masuk || '-')}</strong>
      </div>
      <div class="d-flex justify-content-between">
        <span>Jam Pulang:</span><strong>${esc(row.jam_keluar || '-')}</strong>
      </div>
      <div class="d-flex justify-content-between">
        <span>Koordinat:</span><span>${lokLink}</span>
      </div>
      ${row.keterangan ? `<div class="mt-1 pt-1 border-top text-muted">Catatan: ${esc(row.keterangan)}</div>` : ''}
    `;
  }

  async function loadToday() {
    try {
      const r = await api({ action: 'today' });
      renderState(r.data);
    } catch (e) { alertMsg(e.message); }
  }

  async function loadHistory() {
    try {
      const bulan = $el('#filterBulan').value;
      const { data } = await api({ action: 'history', bulan });
      $el('#tblRiwayat tbody').innerHTML = data.length ? data.map(r => {
        const lok = r.lokasi_lat_long
          ? `<a href="https://maps.google.com/?q=${encodeURIComponent(r.lokasi_lat_long)}" target="_blank" rel="noopener" class="text-decoration-none"><i class="bi bi-geo-alt"></i> ${esc(r.lokasi_lat_long)}</a>`
          : '<span class="text-muted">-</span>';
        return `<tr>
          <td class="text-nowrap">${esc(r.tanggal)}</td>
          <td>${statusBadge(r.status)}</td>
          <td>${esc(r.jam_masuk || '-')}</td>
          <td>${esc(r.jam_keluar || '-')}</td>
          <td class="small">${lok}</td>
          <td>${esc(r.keterangan || '-')}</td>
        </tr>`;
      }).join('') : '<tr><td colspan="6" class="text-center text-muted py-4">Belum ada riwayat presensi pada bulan ini.</td></tr>';
    } catch (e) { alertMsg(e.message); }
  }

  $el('#btnRefreshGps').addEventListener('click', () => captureGps());

  $el('#btnMasuk').addEventListener('click', async () => {
    const btn = $el('#btnMasuk');
    btn.disabled = true;
    try {
      const coords = currentCoords || await captureGps();
      const r = await api({ action: 'checkin' }, {
        status: 'Hadir',
        lokasi_lat_long: coords,
        keterangan: ''
      });
      alertMsg(r.message, 'success');
      await loadToday();
      await loadHistory();
    } catch (e) {
      alertMsg(e.message);
      if (!todayRow) btn.disabled = false;
    }
  });

  $el('#btnPulang').addEventListener('click', async () => {
    const btn = $el('#btnPulang');
    btn.disabled = true;
    try {
      const r = await api({ action: 'checkout' }, {});
      alertMsg(r.message, 'success');
      await loadToday();
      await loadHistory();
    } catch (e) {
      alertMsg(e.message);
      btn.disabled = false;
    }
  });

  $el('#frmIzin').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = $el('#btnKirimIzin');
    btn.disabled = true;
    try {
      const coords = currentCoords || await captureGps();
      const fd = Object.fromEntries(new FormData(ev.target));
      const r = await api({ action: 'checkin' }, {
        status: fd.status,
        lokasi_lat_long: coords,
        keterangan: fd.keterangan
      });
      alertMsg(r.message, 'success');
      ev.target.reset();
      await loadToday();
      await loadHistory();
    } catch (e) {
      alertMsg(e.message);
      if (!todayRow) btn.disabled = false;
    }
  });

  $el('#filterBulan').addEventListener('change', loadHistory);

  captureGps();
  loadToday();
  loadHistory();
})();
