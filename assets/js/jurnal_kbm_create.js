(() => {
  const cfg  = window.KBM_CREATE_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  let compressedBlob = null;
  let siswaList = [];

  function alertMsg(msg, type = 'danger', htmlExtra = '') {
    $el('#alertBox').innerHTML =
      `<div class="alert alert-${type} alert-dismissible shadow-sm">`
      + `<div>${esc(msg)}</div>${htmlExtra}`
      + `<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function formatBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1024 * 1024) return (b / 1024).toFixed(0) + ' KB';
    return (b / (1024 * 1024)).toFixed(2) + ' MB';
  }

  async function apiGet(params) {
    const res = await fetch(cfg.api + '?' + new URLSearchParams(params), { cache: 'no-store' });
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal memuat data.');
    return json;
  }

  // Jam real-time di Kartu 1
  function updateClock() {
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    $el('#liveClock').textContent = `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())} WIB`;
  }
  updateClock();
  setInterval(updateClock, 1000);

  // Tangkap GPS lokasi kelas otomatis
  function captureClassGps() {
    const badge = $el('#gpsStatusBadge');
    const inp   = $el('#inpGpsKelas');
    if (!navigator.geolocation) {
      badge.className = 'badge text-bg-light border text-muted';
      badge.innerHTML = '<i class="bi bi-geo-alt me-1"></i>GPS tidak didukung';
      return;
    }
    badge.className = 'badge text-bg-light border text-muted';
    badge.innerHTML = '<i class="bi bi-geo-alt me-1"></i>Mencari GPS...';
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        const coords = `${pos.coords.latitude.toFixed(6)},${pos.coords.longitude.toFixed(6)}`;
        inp.value = coords;
        badge.className = 'badge bg-success-subtle text-success border border-success-subtle';
        badge.innerHTML = `<i class="bi bi-geo-alt-fill me-1"></i>${coords}`;
      },
      () => {
        badge.className = 'badge text-bg-light border text-muted';
        badge.innerHTML = '<i class="bi bi-geo-alt me-1"></i>GPS tidak aktif';
      },
      { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 }
    );
  }

  // Cek jadwal & keterlambatan otomatis (> 15 menit dari jam_mulai)
  async function runScanCheck() {
    if (cfg.editId > 0) return;
    const banner   = $el('#kbmStatusBanner');
    const evalText = $el('#kbmEvalText');
    const jadwalId = parseInt($el('#inpJadwalId').value || '0', 10);
    const tanggal  = $el('#inpTanggal').value || cfg.today;
    const jamKe    = ($el('#inpJamKe').value || '').trim();
    const kelasId  = parseInt($el('#inpKelas').value || '0', 10);

    try {
      const json = await apiGet({
        action: 'scan_check',
        jadwal_id: jadwalId,
        tanggal,
        jam_ke: jamKe,
        kelas_id: kelasId
      });

      if (!$el('#inpWaktuScan').value) {
        $el('#inpWaktuScan').value = json.server_time || '';
      }
      if (json.jadwal && json.jadwal.id) {
        $el('#inpJadwalId').value = String(json.jadwal.id);
      }

      const ev = json.evaluasi || {};
      const scanJam = ($el('#inpWaktuScan').value || json.server_time || '').slice(11, 16);

      if (json.existing_piket && json.existing_piket.status_kehadiran_guru === 'Digantikan Guru Piket') {
        banner.className = 'alert alert-info border py-2 px-3 mb-3 small';
        evalText.innerHTML = `<strong>Digantikan Guru Piket</strong>`
          + (json.existing_piket.guru_pengganti_nama ? ` (${esc(json.existing_piket.guru_pengganti_nama)})` : '')
          + ` &bull; Check-in: <strong>${esc(scanJam)} WIB</strong>`;
      } else if (ev.is_terlambat) {
        banner.className = 'alert alert-warning border-warning py-2 px-3 mb-3 small';
        evalText.innerHTML = `<i class="bi bi-exclamation-triangle-fill text-danger me-1"></i>`
          + `<strong>Terlambat ${Number(ev.menit_terlambat)} menit</strong> `
          + `(Jadwal mulai ${esc(ev.jam_mulai)} WIB, toleransi ${Number(ev.toleransi_menit)} mnt &bull; Check-in: ${esc(scanJam)} WIB)`;
      } else if (ev.jam_mulai) {
        banner.className = 'alert alert-success border-success-subtle py-2 px-3 mb-3 small';
        evalText.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>`
          + `<strong>Hadir Mengajar (Tepat Waktu)</strong> `
          + `(Mulai ${esc(ev.jam_mulai)} WIB &bull; Check-in: ${esc(scanJam)} WIB)`;
      } else {
        banner.className = 'alert alert-light border py-2 px-3 mb-3 small';
        evalText.innerHTML = `Check-in: <strong>${esc(scanJam || '-')} WIB</strong>. Pilih kelas &amp; jam ke- untuk sinkronisasi jadwal.`;
      }
    } catch (_) {}
  }

  // Kompresi foto di sisi browser (maks 1280px, JPEG 0.75)
  function compressImage(file, maxDim = 1280, quality = 0.75) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onerror = () => reject(new Error('Gagal membaca file gambar.'));
      reader.onload = () => {
        const img = new Image();
        img.onerror = () => reject(new Error('File bukan gambar valid.'));
        img.onload = () => {
          let w = img.width, h = img.height;
          if (w > maxDim || h > maxDim) {
            const ratio = Math.min(maxDim / w, maxDim / h);
            w = Math.max(1, Math.round(w * ratio));
            h = Math.max(1, Math.round(h * ratio));
          }
          const canvas = document.createElement('canvas');
          canvas.width = w;
          canvas.height = h;
          const ctx = canvas.getContext('2d');
          ctx.fillStyle = '#ffffff';
          ctx.fillRect(0, 0, w, h);
          ctx.drawImage(img, 0, 0, w, h);
          canvas.toBlob(
            (blob) => blob ? resolve(blob) : reject(new Error('Gagal mengompresi gambar.')),
            'image/jpeg',
            quality
          );
        };
        img.src = reader.result;
      };
      reader.readAsDataURL(file);
    });
  }

  // Status presensi siswa: H, S, I, A, B (Bolos)
  const btnColors = { H: 'success', S: 'warning', I: 'primary', A: 'danger', B: 'dark' };

  function updateLiveSummary() {
    const cnt = { H: 0, S: 0, I: 0, A: 0, B: 0 };
    document.querySelectorAll('.kbm-siswa-item[data-siswa-id]').forEach(item => {
      const sid = item.dataset.siswaId;
      const checked = item.querySelector(`input[name="ps_${sid}"]:checked`);
      const val = checked ? checked.value : 'H';
      if (cnt[val] !== undefined) cnt[val]++;
      item.classList.toggle('is-flagged', val !== 'H');
      const ketWrap = item.querySelector('.ps-ket-wrap');
      if (ketWrap) ketWrap.classList.toggle('d-none', val === 'H');
    });
    $el('#liveSummary').innerHTML =
      `<span class="badge bg-success">H: ${cnt.H}</span> ` +
      `<span class="badge bg-warning text-dark">S: ${cnt.S}</span> ` +
      `<span class="badge bg-primary">I: ${cnt.I}</span> ` +
      `<span class="badge bg-danger">A: ${cnt.A}</span> ` +
      `<span class="badge bg-dark">B: ${cnt.B}</span>`;
  }

  function renderSiswaList(rows) {
    siswaList = rows || [];

    // Isi dropdown Siswa Terkait pada Kartu 4
    $el('#inpMasalahSiswa').innerHTML = '<option value="0">- Umum / Tidak spesifik siswa -</option>'
      + siswaList.map(s => `<option value="${s.siswa_id ?? s.id}">${esc(s.nis)} - ${esc(s.nama_siswa)}</option>`).join('');

    const box = $el('#listPresensiSiswa');
    if (!siswaList.length) {
      box.innerHTML = '<div class="text-center text-muted py-4 small">Tidak ada siswa aktif di kelas ini.</div>';
      updateLiveSummary();
      return;
    }

    box.innerHTML = siswaList.map((s, i) => {
      const sid = s.siswa_id ?? s.id;
      const st  = s.status || 'H';
      const ket = s.keterangan || '';
      const opts = ['H', 'S', 'I', 'A', 'B'].map(code => `
        <input type="radio" class="btn-check ps-radio" name="ps_${sid}" id="ps_${sid}_${code}" value="${code}" ${st === code ? 'checked' : ''}>
        <label class="btn btn-outline-${btnColors[code]}" for="ps_${sid}_${code}" title="${code === 'B' ? 'Bolos Jam Pelajaran' : code}">${code}</label>
      `).join('');

      return `<div class="kbm-siswa-item ${st !== 'H' ? 'is-flagged' : ''}" data-siswa-id="${sid}" data-nama="${esc((s.nama_siswa || '').toLowerCase())}">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="me-auto">
            <span class="text-muted small me-1">${i + 1}.</span>
            <span class="fw-semibold">${esc(s.nama_siswa)}</span>
            <span class="text-muted small ms-1">(${esc(s.nis)})</span>
          </div>
          <div class="btn-group kbm-status-group" role="group">${opts}</div>
        </div>
        <div class="ps-ket-wrap mt-2 ${st === 'H' ? 'd-none' : ''}">
          <input type="text" class="form-control form-control-sm ps-ket" value="${esc(ket)}"
                 placeholder="Keterangan singkat (misal: izin ke UKS, bolos setelah istirahat)...">
        </div>
      </div>`;
    }).join('');

    updateLiveSummary();
  }

  async function loadSiswaByKelas(kelasId) {
    if (!kelasId) {
      $el('#listPresensiSiswa').innerHTML = '<div class="text-center text-muted py-4 small">Pilih kelas pada Kartu 1 untuk memuat daftar siswa.</div>';
      $el('#inpMasalahSiswa').innerHTML = '<option value="0">- Umum / Tidak spesifik siswa -</option>';
      updateLiveSummary();
      return;
    }
    $el('#listPresensiSiswa').innerHTML = '<div class="text-center text-muted py-4 small">Memuat daftar siswa...</div>';
    try {
      const { data } = await apiGet({ action: 'siswa', kelas_id: kelasId });
      renderSiswaList(data);
    } catch (e) {
      alertMsg(e.message);
    }
  }

  // Event listeners
  $el('#btnRefreshGps').addEventListener('click', captureClassGps);
  $el('#inpTanggal').addEventListener('change', runScanCheck);
  $el('#inpJamKe').addEventListener('change', runScanCheck);
  $el('#inpKelas').addEventListener('change', (ev) => {
    loadSiswaByKelas(ev.target.value);
    runScanCheck();
  });

  $el('#inpFoto').addEventListener('change', async (ev) => {
    const file = ev.target.files?.[0];
    compressedBlob = null;
    $el('#fotoInfo').textContent = '';
    if (!file) return;
    $el('#fotoInfo').textContent = 'Mengompresi foto...';
    try {
      const blob = await compressImage(file, 1280, 0.75);
      compressedBlob = blob;
      $el('#fotoInfo').textContent = `Siap diunggah: ${formatBytes(file.size)} → ${formatBytes(blob.size)}`;
      const url = URL.createObjectURL(blob);
      $el('#fotoPreview').innerHTML = `<img src="${url}" class="img-thumbnail" style="max-height:160px">`;
    } catch (e) {
      $el('#fotoInfo').textContent = 'Gagal kompresi: ' + e.message;
      ev.target.value = '';
    }
  });

  $el('#listPresensiSiswa').addEventListener('change', (ev) => {
    if (ev.target.classList.contains('ps-radio')) updateLiveSummary();
  });

  $el('#btnAllHadir').addEventListener('click', () => {
    document.querySelectorAll('.kbm-siswa-item[data-siswa-id]').forEach(item => {
      const rH = $el(`#ps_${item.dataset.siswaId}_H`);
      if (rH) rH.checked = true;
    });
    updateLiveSummary();
  });

  $el('#cariSiswa').addEventListener('input', (ev) => {
    const q = (ev.target.value || '').trim().toLowerCase();
    document.querySelectorAll('.kbm-siswa-item[data-siswa-id]').forEach(item => {
      item.classList.toggle('d-none', q !== '' && !(item.dataset.nama || '').includes(q));
    });
  });

  // Kartu 4: Toggle Switch Permasalahan di Kelas
  $el('#chkLaporMasalah').addEventListener('change', (ev) => {
    const on = ev.target.checked;
    $el('#lblSwitchMasalah').textContent = on ? 'Ya' : 'Tidak';
    $el('#hintMasalahOff').classList.toggle('d-none', on);
    $el('#wrapMasalahDinamis').classList.toggle('d-none', !on);
    $el('#inpMasalahDeskripsi').required = on;
  });

  // Submit 4 Kartu sekaligus dalam 1 klik
  $el('#frmKbmTerpadu').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const form = ev.target;
    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }

    const presensi = [];
    document.querySelectorAll('.kbm-siswa-item[data-siswa-id]').forEach(item => {
      const sid = +item.dataset.siswaId;
      const checked = item.querySelector(`input[name="ps_${sid}"]:checked`);
      const ket = item.querySelector('.ps-ket')?.value || '';
      presensi.push({ siswa_id: sid, status: checked ? checked.value : 'H', keterangan: ket });
    });

    const fd = new FormData(form);
    fd.append('action', 'save');
    fd.append('presensi', JSON.stringify(presensi));
    if (compressedBlob) {
      fd.append('dokumentasi_foto', compressedBlob, 'dokumentasi_kbm.jpg');
    }

    const btn = $el('#btnSimpanKbm');
    btn.disabled = true;
    const origHtml = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Menyimpan...';

    try {
      const res = await fetch(cfg.api + '?action=save', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal menyimpan administrasi KBM.');

      // Setelah tersimpan, simpan ulang dianggap pembaruan (bukan data baru) agar tidak bentrok/duplikat
      if (json.id) {
        $el('#inpId').value = String(json.id);
      }

      const links = `<div class="mt-2 d-flex flex-wrap gap-2">`
        + `<a href="${cfg.dashboardUrl}" class="btn btn-sm btn-success"><i class="bi bi-speedometer2 me-1"></i>Kembali ke Dashboard</a>`
        + `<a href="${cfg.riwayatUrl}" class="btn btn-sm btn-outline-success"><i class="bi bi-journal-text me-1"></i>Lihat Riwayat Jurnal</a>`
        + `</div>`;
      alertMsg(json.message, 'success', links);
    } catch (e) {
      alertMsg(e.message);
    } finally {
      btn.disabled = false;
      btn.innerHTML = origHtml;
    }
  });

  // Inisialisasi halaman (Mode Baru / Dari Jadwal / Mode Edit)
  async function init() {
    if (cfg.editId > 0) {
      try {
        const { data, presensi } = await apiGet({ action: 'get', id: cfg.editId });
        $el('#inpJadwalId').value = String(data.jadwal_id || 0);
        $el('#inpWaktuScan').value = data.waktu_scan_masuk || '';
        $el('#inpGpsKelas').value = data.lokasi_kelas_gps || '';
        $el('#inpTanggal').value = data.tanggal;
        $el('#inpJamKe').value = data.jam_ke;
        $el('#inpKelas').value = String(data.kelas_id);
        $el('#inpMapel').value = String(data.mapel_id);
        $el('#inpMateri').value = data.materi_pokok;
        $el('#inpKegiatan').value = data.kegiatan_pembelajaran || '';
        if (data.lokasi_kelas_gps) {
          $el('#gpsStatusBadge').className = 'badge bg-success-subtle text-success border border-success-subtle';
          $el('#gpsStatusBadge').innerHTML = `<i class="bi bi-geo-alt-fill me-1"></i>${esc(data.lokasi_kelas_gps)}`;
        }
        $el('#kbmEvalText').innerHTML = `Status tercatat: <strong>${esc(data.status_kehadiran_guru || 'Hadir Mengajar')}</strong>`
          + (data.waktu_scan_masuk ? ` &bull; Check-in: <strong>${esc(data.waktu_scan_masuk)}</strong>` : '');
        if (data.dokumentasi_foto) {
          $el('#fotoPreview').innerHTML = `<div class="small text-muted mb-1">Foto saat ini (ambil foto baru untuk mengganti):</div>
            <img src="${cfg.uploadBase + encodeURIComponent(data.dokumentasi_foto)}" class="img-thumbnail" style="max-height:140px">`;
        }
        renderSiswaList(presensi);
      } catch (e) {
        alertMsg(e.message);
      }
      return;
    }

    captureClassGps();
    const initialKelas = $el('#inpKelas').value;
    if (initialKelas) {
      await loadSiswaByKelas(initialKelas);
    }
    await runScanCheck();
  }

  init();
})();
