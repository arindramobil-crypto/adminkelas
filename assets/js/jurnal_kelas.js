(() => {
  const cfg  = window.JURNAL_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  const modalForm   = new bootstrap.Modal($el('#modalJurnal'));
  const modalDetail = new bootstrap.Modal($el('#modalDetail'));

  let metaLoaded     = false;
  let compressedBlob = null;
  let detailJurnalId = 0;

  function renderKbmBadge(status, menitTelat, pengganti) {
    if (!status) return '<span class="badge text-bg-light border text-muted">-</span>';
    if (status === 'Terlambat') {
      return `<span class="badge bg-warning text-dark"><i class="bi bi-clock-history me-1"></i>Terlambat +${Number(menitTelat || 0)} mnt</span>`;
    }
    if (status === 'Digantikan Guru Piket') {
      const sub = pengganti ? ` (${esc(pengganti)})` : '';
      return `<span class="badge bg-info text-dark"><i class="bi bi-person-lines-fill me-1"></i>Digantikan${sub}</span>`;
    }
    if (status === 'Tugas Mandiri/Kosong') {
      return '<span class="badge bg-secondary"><i class="bi bi-file-earmark-text me-1"></i>Tugas Mandiri</span>';
    }
    return '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Hadir Mengajar</span>';
  }

  function captureClassGps() {
    const badge = $el('#gpsStatusBadge');
    const inp   = $el('#inpGpsKelas');
    if (!navigator.geolocation) {
      badge.className = 'badge text-bg-light border text-muted';
      badge.innerHTML = '<i class="bi bi-geo-alt-fill me-1"></i>GPS tidak didukung';
      return;
    }
    badge.className = 'badge text-bg-light border text-muted';
    badge.innerHTML = '<i class="bi bi-geo-alt me-1"></i>Mencari GPS kelas...';
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        const coords = `${pos.coords.latitude.toFixed(6)},${pos.coords.longitude.toFixed(6)}`;
        inp.value = coords;
        badge.className = 'badge bg-success-subtle text-success border border-success-subtle';
        badge.innerHTML = `<i class="bi bi-geo-alt-fill me-1"></i>GPS: ${coords}`;
      },
      () => {
        badge.className = 'badge text-bg-light border text-muted';
        badge.innerHTML = '<i class="bi bi-geo-alt me-1"></i>GPS tidak aktif (opsional)';
      },
      { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 }
    );
  }

  async function runScanCheck() {
    const id = parseInt($el('#inpId').value || '0', 10);
    if (id > 0) return; // Saat edit, gunakan data scan yang sudah tersimpan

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
        banner.className = 'alert alert-info border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3 small';
        evalText.innerHTML = `<i class="bi bi-person-lines-fill me-1"></i><strong>Digantikan Guru Piket</strong>`
          + (json.existing_piket.guru_pengganti_nama ? ` (${esc(json.existing_piket.guru_pengganti_nama)})` : '')
          + ` &bull; Scan: <strong>${esc(scanJam)} WIB</strong>`;
      } else if (ev.is_terlambat) {
        banner.className = 'alert alert-warning border-warning d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3 small';
        evalText.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1 text-danger"></i>`
          + `<strong>Terdeteksi Terlambat ${Number(ev.menit_terlambat)} menit</strong> `
          + `(Jadwal mulai ${esc(ev.jam_mulai)} WIB, toleransi ${Number(ev.toleransi_menit)} mnt &bull; Scan: ${esc(scanJam)} WIB)`;
      } else if (ev.jam_mulai) {
        banner.className = 'alert alert-success border-success-subtle d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3 small';
        evalText.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>`
          + `<strong>Hadir Mengajar (Tepat Waktu)</strong> `
          + `(Jadwal mulai ${esc(ev.jam_mulai)} WIB &bull; Scan: ${esc(scanJam)} WIB)`;
      } else {
        banner.className = 'alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3 small';
        evalText.innerHTML = `<i class="bi bi-clock-history me-1 text-primary"></i>`
          + `Waktu scan masuk: <strong>${esc(scanJam || '-')} WIB</strong> (isi Tanggal, Jam Ke, &amp; Kelas untuk deteksi keterlambatan jadwal).`;
      }
    } catch (_) {
      // Abaikan error sementara saat mengetik
    }
  }

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  function formatBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1024 * 1024) return (b / 1024).toFixed(0) + ' KB';
    return (b / (1024 * 1024)).toFixed(2) + ' MB';
  }

  async function apiGet(params) {
    const res = await fetch(cfg.api + '?' + new URLSearchParams(params));
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal memuat data.');
    return json;
  }

  // Kompresi gambar di browser menggunakan HTML5 Canvas (maks 1280px, kualitas JPEG 0.75)
  function compressImage(file, maxDim = 1280, quality = 0.75) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onerror = () => reject(new Error('Gagal membaca file gambar.'));
      reader.onload = () => {
        const img = new Image();
        img.onerror = () => reject(new Error('File bukan gambar yang valid.'));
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

  async function ensureMeta() {
    if (metaLoaded) return;
    const { kelas, mapel } = await apiGet({ action: 'meta' });
    $el('#inpKelas').innerHTML = '<option value="">- Pilih Kelas -</option>' +
      kelas.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
    $el('#inpMapel').innerHTML = '<option value="">- Pilih Mapel -</option>' +
      mapel.map(m => `<option value="${m.id}">${esc(m.kode_mapel)} - ${esc(m.nama_mapel)}</option>`).join('');
    metaLoaded = true;
  }

  function updateLiveSummary() {
    const cnt = { H: 0, S: 0, I: 0, A: 0, B: 0 };
    document.querySelectorAll('#tblPresensiSiswa tbody tr[data-siswa-id]').forEach(tr => {
      const sid = tr.dataset.siswaId;
      const checked = tr.querySelector(`input[name="ps_${sid}"]:checked`);
      if (checked && cnt[checked.value] !== undefined) cnt[checked.value]++;
    });
    $el('#liveSummary').innerHTML =
      `<span class="badge bg-success">H: ${cnt.H}</span> ` +
      `<span class="badge bg-warning text-dark">S: ${cnt.S}</span> ` +
      `<span class="badge bg-primary">I: ${cnt.I}</span> ` +
      `<span class="badge bg-danger">A: ${cnt.A}</span> ` +
      `<span class="badge bg-dark">B: ${cnt.B}</span>`;
  }

  // Warna radio sesuai spesifikasi: H = Hijau, S = Kuning, I = Biru, A = Merah
  const btnColors = { H: 'success', S: 'warning', I: 'primary', A: 'danger', B: 'dark' };

  function renderSiswaRows(rows) {
    const selMasalahSiswa = $el('#inpMasalahSiswa');
    if (selMasalahSiswa) {
      selMasalahSiswa.innerHTML = '<option value="0">- Umum / Tidak spesifik siswa -</option>'
        + rows.map(s => `<option value="${s.siswa_id ?? s.id}">${esc(s.nis)} - ${esc(s.nama_siswa)}</option>`).join('');
    }
    const tb = $el('#tblPresensiSiswa tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Tidak ada siswa aktif di kelas ini.</td></tr>';
      updateLiveSummary();
      return;
    }
    tb.innerHTML = rows.map((s, i) => {
      const sid = s.siswa_id ?? s.id;
      const st  = s.status || 'H';
      const ket = s.keterangan || '';
      const opts = ['H', 'S', 'I', 'A', 'B'].map(code => `
        <input type="radio" class="btn-check ps-radio" name="ps_${sid}" id="ps_${sid}_${code}" value="${code}" ${st === code ? 'checked' : ''}>
        <label class="btn btn-outline-${btnColors[code]} btn-sm fw-semibold" for="ps_${sid}_${code}">${code}</label>
      `).join('');
      return `<tr data-siswa-id="${sid}">
        <td>${i + 1}</td>
        <td><code>${esc(s.nis)}</code></td>
        <td class="fw-medium">${esc(s.nama_siswa)}</td>
        <td><div class="btn-group w-100" role="group">${opts}</div></td>
        <td><input type="text" class="form-control form-control-sm ps-ket" value="${esc(ket)}" placeholder="Catatan"></td>
      </tr>`;
    }).join('');
    updateLiveSummary();
  }

  async function loadSiswaByKelas(kelasId) {
    if (!kelasId) {
      $el('#tblPresensiSiswa tbody').innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Pilih kelas terlebih dahulu untuk memuat daftar siswa.</td></tr>';
      updateLiveSummary();
      return;
    }
    $el('#tblPresensiSiswa tbody').innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Memuat daftar siswa...</td></tr>';
    try {
      const { data } = await apiGet({ action: 'siswa', kelas_id: kelasId });
      renderSiswaRows(data);
    } catch (e) { alertMsg(e.message); }
  }

  async function loadList() {
    try {
      const bulan = $el('#filterBulan').value;
      const { data } = await apiGet({ action: 'list', bulan });
      $el('#tblJurnal tbody').innerHTML = data.length ? data.map(r => {
        const foto = r.dokumentasi_foto
          ? `<a href="${cfg.uploadBase + encodeURIComponent(r.dokumentasi_foto)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Lihat foto"><i class="bi bi-image"></i></a>`
          : '<span class="text-muted">-</span>';
        const rekap = `<span class="badge bg-success">${r.jml_h || 0}</span> `
                    + `<span class="badge bg-warning text-dark">${r.jml_s || 0}</span> `
                    + `<span class="badge bg-primary">${r.jml_i || 0}</span> `
                    + `<span class="badge bg-danger">${r.jml_a || 0}</span>`
                    + (Number(r.jml_b || 0) > 0 ? ` <span class="badge bg-dark" title="Bolos">B:${r.jml_b}</span>` : '');
        const kbmBadge = renderKbmBadge(r.status_kehadiran_guru, r.menit_terlambat, r.guru_pengganti_nama);
        const scanJam  = r.waktu_scan_masuk ? `<div class="text-muted" style="font-size:.72rem">${esc(String(r.waktu_scan_masuk).slice(11, 16))} WIB</div>` : '';
        return `<tr>
          <td class="text-nowrap">${esc(r.tanggal)}</td>
          <td>${esc(r.jam_ke)}</td>
          <td class="text-nowrap fw-medium">${esc(r.nama_kelas)}</td>
          <td>${esc(r.nama_mapel)}</td>
          <td>${esc(r.materi_pokok)}</td>
          <td class="text-nowrap">${kbmBadge}${scanJam}</td>
          <td class="text-nowrap">${rekap}</td>
          <td>${foto}</td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-info" data-view="${r.id}" title="Lihat Detail"><i class="bi bi-eye"></i></button>
            <button class="btn btn-sm btn-outline-primary" data-edit="${r.id}" title="Edit"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger" data-del="${r.id}" title="Hapus"><i class="bi bi-trash"></i></button>
          </td>
        </tr>`;
      }).join('') : '<tr><td colspan="9" class="text-center text-muted py-4">Belum ada jurnal pada bulan ini.</td></tr>';
    } catch (e) { alertMsg(e.message); }
  }

  async function openDetail(id) {
    detailJurnalId = id;
    $el('#detailBody').innerHTML = '<p class="text-muted mb-0">Memuat detail jurnal...</p>';
    modalDetail.show();
    try {
      const { data, presensi } = await apiGet({ action: 'get', id });
      const badgeMap = { H: 'success', S: 'warning text-dark', I: 'primary', A: 'danger', B: 'dark' };
      const fotoHtml = data.dokumentasi_foto
        ? `<div class="mt-2"><a href="${cfg.uploadBase + encodeURIComponent(data.dokumentasi_foto)}" target="_blank" rel="noopener">
             <img src="${cfg.uploadBase + encodeURIComponent(data.dokumentasi_foto)}" alt="Dokumentasi KBM" class="img-fluid rounded border" style="max-height:240px">
           </a></div>`
        : '<span class="text-muted">Tidak ada foto dokumentasi.</span>';

      const rowsHtml = presensi.length ? presensi.map((p, i) => `
        <tr>
          <td>${i + 1}</td>
          <td><code>${esc(p.nis)}</code></td>
          <td>${esc(p.nama_siswa)}</td>
          <td><span class="badge bg-${badgeMap[p.status] || 'secondary'}">${esc(p.status)}</span></td>
          <td>${esc(p.keterangan || '-')}</td>
        </tr>`).join('') : '<tr><td colspan="5" class="text-center text-muted">Tidak ada data presensi siswa.</td></tr>';

      const gpsHtml = data.lokasi_kelas_gps
        ? `<a href="https://maps.google.com/?q=${encodeURIComponent(data.lokasi_kelas_gps)}" target="_blank" rel="noopener" class="text-decoration-none"><i class="bi bi-geo-alt-fill text-danger me-1"></i>${esc(data.lokasi_kelas_gps)}</a>`
        : '<span class="text-muted">-</span>';

      $el('#detailBody').innerHTML = `
        <div class="row g-2 small mb-3">
          <div class="col-sm-6"><strong>Tanggal:</strong> ${esc(data.tanggal)} (Jam ke-${esc(data.jam_ke)})</div>
          <div class="col-sm-6"><strong>Kelas:</strong> ${esc(data.nama_kelas)}</div>
          <div class="col-sm-6"><strong>Status Kehadiran KBM:</strong> ${renderKbmBadge(data.status_kehadiran_guru, data.menit_terlambat, data.guru_pengganti_nama)}</div>
          <div class="col-sm-6"><strong>Waktu Scan Masuk:</strong> ${esc(data.waktu_scan_masuk || '-')}</div>
          <div class="col-sm-6"><strong>Lokasi GPS Kelas:</strong> ${gpsHtml}</div>
          <div class="col-sm-6"><strong>Mata Pelajaran:</strong> ${esc(data.kode_mapel)} - ${esc(data.nama_mapel)}</div>
          ${data.catatan_piket ? `<div class="col-sm-12"><strong>Catatan Piket:</strong> <span class="text-muted">${esc(data.catatan_piket)}</span></div>` : ''}
          <div class="col-sm-12"><strong>Materi Pokok:</strong> ${esc(data.materi_pokok)}</div>
          <div class="col-sm-12"><strong>Kegiatan Pembelajaran:</strong><div class="text-muted" style="white-space:pre-line">${esc(data.kegiatan_pembelajaran || '-')}</div></div>
          <div class="col-sm-12"><strong>Catatan Kejadian Khusus:</strong><div class="text-muted" style="white-space:pre-line">${esc(data.catatan_kejadian || '-')}</div></div>
          <div class="col-sm-12"><strong>Dokumentasi KBM:</strong> ${fotoHtml}</div>
        </div>
        <h6 class="mb-2">Daftar Presensi Siswa</h6>
        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light"><tr><th>#</th><th>NIS</th><th>Nama Siswa</th><th>Status</th><th>Keterangan</th></tr></thead>
            <tbody>${rowsHtml}</tbody>
          </table>
        </div>`;
    } catch (e) {
      $el('#detailBody').innerHTML = `<div class="alert alert-danger mb-0">${esc(e.message)}</div>`;
    }
  }

  async function openForm(id) {
    try {
      await ensureMeta();
      $el('#frmJurnal').reset();
      $el('#inpId').value = String(id);
      $el('#inpJadwalId').value = '0';
      $el('#inpWaktuScan').value = '';
      $el('#inpGpsKelas').value = '';
      $el('#inpTanggal').value = cfg.today;
      $el('#fotoInfo').textContent = '';
      $el('#fotoPreview').innerHTML = '';
      if ($el('#chkLaporMasalah')) {
        $el('#chkLaporMasalah').checked = false;
        $el('#wrapMasalahJurnal').classList.add('d-none');
      }
      compressedBlob = null;

      if (id === 0) {
        $el('#modalTitle').textContent = 'Isi Jurnal Kelas & Presensi Siswa';
        $el('#tblPresensiSiswa tbody').innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Pilih kelas terlebih dahulu untuk memuat daftar siswa.</td></tr>';
        updateLiveSummary();
        captureClassGps();
        runScanCheck();
      } else {
        $el('#modalTitle').textContent = 'Edit Jurnal Kelas & Presensi Siswa';
        const { data, presensi } = await apiGet({ action: 'get', id });
        $el('#inpJadwalId').value = String(data.jadwal_id || 0);
        $el('#inpWaktuScan').value = data.waktu_scan_masuk || '';
        $el('#inpGpsKelas').value = data.lokasi_kelas_gps || '';
        $el('#inpTanggal').value = data.tanggal;
        $el('#inpJamKe').value = data.jam_ke;
        $el('#inpKelas').value = String(data.kelas_id);
        $el('#inpMapel').value = String(data.mapel_id);
        $el('#inpMateri').value = data.materi_pokok;
        $el('#inpKegiatan').value = data.kegiatan_pembelajaran || '';
        $el('#inpCatatan').value = data.catatan_kejadian || '';
        $el('#kbmStatusBanner').className = 'alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3 small';
        $el('#kbmEvalText').innerHTML = `${renderKbmBadge(data.status_kehadiran_guru, data.menit_terlambat, data.guru_pengganti_nama)} `
          + (data.waktu_scan_masuk ? `<span class="ms-2 text-muted">Scan masuk: <strong>${esc(data.waktu_scan_masuk)}</strong></span>` : '');
        if (data.lokasi_kelas_gps) {
          $el('#gpsStatusBadge').className = 'badge bg-success-subtle text-success border border-success-subtle';
          $el('#gpsStatusBadge').innerHTML = `<i class="bi bi-geo-alt-fill me-1"></i>GPS: ${esc(data.lokasi_kelas_gps)}`;
        } else {
          $el('#gpsStatusBadge').className = 'badge text-bg-light border text-muted';
          $el('#gpsStatusBadge').innerHTML = '<i class="bi bi-geo-alt me-1"></i>GPS belum tercatat';
        }
        if (data.dokumentasi_foto) {
          $el('#fotoPreview').innerHTML = `<div class="small text-muted mb-1">Foto saat ini (unggah baru untuk mengganti):</div>
            <img src="${cfg.uploadBase + encodeURIComponent(data.dokumentasi_foto)}" class="img-thumbnail" style="max-height:110px">`;
        }
        renderSiswaRows(presensi);
      }
      modalForm.show();
    } catch (e) { alertMsg(e.message); }
  }

  $el('#inpFoto').addEventListener('change', async (ev) => {
    const file = ev.target.files?.[0];
    compressedBlob = null;
    $el('#fotoInfo').textContent = '';
    if (!file) return;
    $el('#fotoInfo').textContent = 'Mengompresi gambar...';
    try {
      const blob = await compressImage(file, 1280, 0.75);
      compressedBlob = blob;
      $el('#fotoInfo').textContent = `Dikompresi: ${formatBytes(file.size)} → ${formatBytes(blob.size)}`;
      const url = URL.createObjectURL(blob);
      $el('#fotoPreview').innerHTML = `<img src="${url}" class="img-thumbnail" style="max-height:110px">`;
    } catch (e) {
      $el('#fotoInfo').textContent = 'Gagal kompresi: ' + e.message;
      ev.target.value = '';
    }
  });

  $el('#btnAdd').addEventListener('click', () => openForm(0));
  $el('#chkLaporMasalah')?.addEventListener('change', (ev) => {
    $el('#wrapMasalahJurnal').classList.toggle('d-none', !ev.target.checked);
  });
  $el('#filterBulan').addEventListener('change', loadList);
  $el('#btnRefreshGps').addEventListener('click', captureClassGps);
  $el('#inpTanggal').addEventListener('change', runScanCheck);
  $el('#inpJamKe').addEventListener('change', runScanCheck);
  $el('#inpKelas').addEventListener('change', (ev) => {
    loadSiswaByKelas(ev.target.value);
    runScanCheck();
  });

  $el('#tblPresensiSiswa').addEventListener('change', (ev) => {
    if (ev.target.classList.contains('ps-radio')) updateLiveSummary();
  });

  $el('#btnAllHadir').addEventListener('click', () => {
    document.querySelectorAll('#tblPresensiSiswa tbody tr[data-siswa-id]').forEach(tr => {
      const sid = tr.dataset.siswaId;
      const rH = $el(`#ps_${sid}_H`);
      if (rH) rH.checked = true;
    });
    updateLiveSummary();
  });

  $el('#btnDetailEdit').addEventListener('click', () => {
    modalDetail.hide();
    if (detailJurnalId) openForm(detailJurnalId);
  });

  $el('#tblJurnal').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.view) return openDetail(+b.dataset.view);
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

  $el('#frmJurnal').addEventListener('submit', async (ev) => {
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
    if (compressedBlob) {
      fd.append('dokumentasi_foto', compressedBlob, 'dokumentasi_kbm.jpg');
    }

    const btn = $el('#btnSimpan');
    btn.disabled = true;
    try {
      const res = await fetch(cfg.api + '?action=save', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal menyimpan.');
      modalForm.hide();
      alertMsg(json.message, 'success');
      loadList();
    } catch (e) {
      alertMsg(e.message);
    } finally {
      btn.disabled = false;
    }
  });

  async function openFromJadwal(jadwalId) {
    try {
      await ensureMeta();
      const res = await fetch(cfg.jadwalApi + '?' + new URLSearchParams({ action: 'get', id: jadwalId }));
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons jadwal tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Jadwal tidak ditemukan.');
      const jd = json.data;

      $el('#frmJurnal').reset();
      $el('#inpId').value = '0';
      $el('#inpJadwalId').value = String(jd.id || jadwalId);
      $el('#inpWaktuScan').value = '';
      $el('#inpGpsKelas').value = '';
      $el('#inpTanggal').value = cfg.today;
      $el('#inpJamKe').value = jd.jam_ke || '';
      $el('#inpKelas').value = String(jd.kelas_id);
      $el('#inpMapel').value = String(jd.mapel_id);
      $el('#fotoInfo').textContent = '';
      $el('#fotoPreview').innerHTML = '';
      if ($el('#chkLaporMasalah')) {
        $el('#chkLaporMasalah').checked = false;
        $el('#wrapMasalahJurnal').classList.add('d-none');
      }
      compressedBlob = null;
      $el('#modalTitle').textContent = `Isi Jurnal — ${jd.nama_kelas} (${jd.nama_mapel})`;

      modalForm.show();
      captureClassGps();
      await Promise.all([
        loadSiswaByKelas(String(jd.kelas_id)),
        runScanCheck()
      ]);

      // Bersihkan parameter ?jadwal_id di URL agar tidak berulang saat refresh
      if (window.history && window.history.replaceState) {
        const cleanUrl = window.location.pathname;
        window.history.replaceState({}, document.title, cleanUrl);
      }
    } catch (e) {
      alertMsg(e.message);
    }
  }

  loadList();

  const urlParams = new URLSearchParams(window.location.search);
  const jadwalIdParam = parseInt(urlParams.get('jadwal_id') || '0', 10);
  if (jadwalIdParam > 0) {
    openFromJadwal(jadwalIdParam);
  }
})();
