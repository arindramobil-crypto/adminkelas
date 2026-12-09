(() => {
  const cfg = window.LAPORAN_CFG;
  const $el = (s) => document.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  let activeTab = 'presensi_siswa';
  let kelasList = [];

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function apiGet(params) {
    const res = await fetch(cfg.api + '?' + new URLSearchParams(params));
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal memuat laporan.');
    return json;
  }

  function currentParams() {
    if (activeTab === 'presensi_siswa') {
      return {
        type: 'presensi_siswa',
        bulan: $el('#fltBulan').value,
        kelas_id: $el('#fltKelas').value || '0'
      };
    }
    if (activeTab === 'jurnal') {
      return {
        type: 'jurnal',
        tgl_mulai: $el('#fltTglMulai').value,
        tgl_selesai: $el('#fltTglSelesai').value,
        kelas_id: $el('#fltKelas').value || '0',
        guru_id: $el('#fltGuru').value || '0'
      };
    }
    if (activeTab === 'permasalahan') {
      return {
        type: 'permasalahan',
        tgl_mulai: $el('#fltTglMulai').value,
        tgl_selesai: $el('#fltTglSelesai').value,
        kelas_id: $el('#fltKelas').value || '0',
        kategori_masalah: $el('#fltKategoriMasalah').value || '',
        status_penanganan: $el('#fltStatusMasalah').value || ''
      };
    }
    return {
      type: 'presensi_guru',
      bulan: $el('#fltBulan').value,
      guru_id: cfg.isAdmin ? ($el('#fltGuru').value || '0') : '0'
    };
  }

  function updateFilterUI() {
    const isSiswa   = activeTab === 'presensi_siswa';
    const isJurnal  = activeTab === 'jurnal';
    const isGuru    = activeTab === 'presensi_guru';
    const isMasalah = activeTab === 'permasalahan';

    $el('#wrapBulan').classList.toggle('d-none', isJurnal || isMasalah);
    $el('#wrapTglMulai').classList.toggle('d-none', !(isJurnal || isMasalah));
    $el('#wrapTglSelesai').classList.toggle('d-none', !(isJurnal || isMasalah));
    $el('#wrapKelas').classList.toggle('d-none', isGuru);
    $el('#wrapGuru').classList.toggle('d-none', isSiswa || isMasalah || (isGuru && !cfg.isAdmin));
    $el('#wrapKategoriMasalah').classList.toggle('d-none', !isMasalah);
    $el('#wrapStatusMasalah').classList.toggle('d-none', !isMasalah);

    $el('#panelPresensiSiswa').classList.toggle('d-none', !isSiswa);
    $el('#panelJurnal').classList.toggle('d-none', !isJurnal);
    $el('#panelPresensiGuru').classList.toggle('d-none', !isGuru);
    $el('#panelPermasalahan').classList.toggle('d-none', !isMasalah);

    // Atur opsi dropdown kelas
    const selKelas = $el('#fltKelas');
    const prev = selKelas.value;
    if (isSiswa) {
      selKelas.innerHTML = kelasList.length
        ? kelasList.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('')
        : '<option value="0">- Belum ada kelas -</option>';
      if (prev && prev !== '0' && kelasList.some(k => String(k.id) === String(prev))) {
        selKelas.value = prev;
      }
    } else if (isJurnal || isMasalah) {
      selKelas.innerHTML = '<option value="0">Semua Kelas</option>' +
        kelasList.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
      if (prev) selKelas.value = prev;
    }
  }

  function setPrintMeta(title, sub, kananJabatan, kananNama, kananNip) {
    $el('#printTitle').textContent = title;
    $el('#printSub').textContent = sub;
    $el('#ttdKananJabatan').textContent = kananJabatan;
    $el('#ttdKananNama').textContent = kananNama || cfg.userName;
    $el('#ttdKananNip').textContent = 'NIP. ' + (kananNip || cfg.userNip || '-');
  }

  const cellClass = {
    H: 'text-success fw-bold',
    S: 'bg-warning-subtle text-dark fw-bold',
    I: 'bg-primary-subtle text-primary fw-bold',
    A: 'bg-danger-subtle text-danger fw-bold'
  };

  async function loadData() {
    $el('#alertBox').innerHTML = '';
    try {
      const p = currentParams();

      if (activeTab === 'presensi_siswa') {
        const res = await apiGet(p);
        const kelasNama = res.kelas?.nama_kelas || '-';
        const waliNama  = res.kelas?.wali_nama || cfg.userName;
        const waliNip   = res.kelas?.wali_nip || cfg.userNip;
        setPrintMeta(
          'REKAPITULASI PRESENSI SISWA BULANAN',
          `Kelas: ${kelasNama}  |  Bulan: ${res.bulan}`,
          `Wali Kelas ${kelasNama}`,
          waliNama,
          waliNip
        );

        const rows = res.data || [];
        $el('#tblMatriks tbody').innerHTML = rows.length ? rows.map((r, i) => {
          let tds = '';
          for (let d = 1; d <= 31; d++) {
            const code = r.days?.[d] || '';
            const cls = cellClass[code] || (d > res.days_in_month ? 'bg-light text-muted' : '');
            tds += `<td class="text-center col-day ${cls}">${esc(code)}</td>`;
          }
          return `<tr>
            <td class="text-center">${i + 1}</td>
            <td class="text-nowrap"><code>${esc(r.nis)}</code></td>
            <td class="text-nowrap fw-medium">${esc(r.nama_siswa)}</td>
            <td class="text-center">${esc(r.jenis_kelamin)}</td>
            ${tds}
            <td class="text-center fw-semibold">${r.jml_h}</td>
            <td class="text-center fw-semibold">${r.jml_s}</td>
            <td class="text-center fw-semibold">${r.jml_i}</td>
            <td class="text-center fw-semibold">${r.jml_a}</td>
            <td class="text-center fw-bold">${r.persen_hadir}%</td>
          </tr>`;
        }).join('') : '<tr><td colspan="40" class="text-center text-muted py-4">Tidak ada data siswa pada kelas ini.</td></tr>';
      }

      else if (activeTab === 'jurnal') {
        const res = await apiGet(p);
        const kLabel = $el('#fltKelas').selectedOptions[0]?.textContent || 'Semua Kelas';
        const gLabel = $el('#fltGuru').selectedOptions[0]?.textContent || 'Semua Guru';
        setPrintMeta(
          'REKAPITULASI JURNAL MENGAJAR GURU',
          `Periode: ${res.tgl_mulai} s/d ${res.tgl_selesai}  |  Kelas: ${kLabel}  |  Guru: ${gLabel}`,
          cfg.isAdmin ? 'Administrator / Waka Kurikulum' : (cfg.isWaliKelas ? 'Wali Kelas' : 'Guru Mata Pelajaran'),
          cfg.userName,
          cfg.userNip
        );

        const rows = res.data || [];
        $el('#tblLapJurnal tbody').innerHTML = rows.length ? rows.map((r, i) => {
          const foto = r.dokumentasi_foto
            ? `<a href="${cfg.uploadBase + encodeURIComponent(r.dokumentasi_foto)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-image"></i></a>`
            : '-';
          const ket = [r.kegiatan_pembelajaran, r.catatan_kejadian ? 'Catatan: ' + r.catatan_kejadian : ''].filter(Boolean).join('\n');
          return `<tr>
            <td class="text-center">${i + 1}</td>
            <td class="text-nowrap">${esc(r.tanggal)}</td>
            <td class="text-center">${esc(r.jam_ke)}</td>
            <td class="text-nowrap">${esc(r.nama_kelas)}</td>
            <td>${esc(r.nama_mapel)}</td>
            <td>${esc(r.nama_guru)}</td>
            <td>${esc(r.materi_pokok)}</td>
            <td style="white-space:pre-line">${esc(ket || '-')}</td>
            <td class="text-center text-nowrap">${r.jml_h || 0}/${r.jml_s || 0}/${r.jml_i || 0}/${r.jml_a || 0}</td>
            <td class="text-center no-print">${foto}</td>
          </tr>`;
        }).join('') : '<tr><td colspan="10" class="text-center text-muted py-4">Belum ada jurnal pada rentang tanggal ini.</td></tr>';
      }

      else if (activeTab === 'presensi_guru') {
        const res = await apiGet(p);
        setPrintMeta(
          'REKAPITULASI PRESENSI GURU BULANAN',
          `Periode Bulan: ${res.bulan}`,
          cfg.isAdmin ? 'Administrator / Tata Usaha' : 'Guru',
          cfg.userName,
          cfg.userNip
        );

        const sum = res.summary || [];
        $el('#tblGuruSum tbody').innerHTML = sum.length ? sum.map((r, i) => `
          <tr>
            <td class="text-center">${i + 1}</td>
            <td>${esc(r.nip_nis || '-')}</td>
            <td class="fw-medium">${esc(r.nama_lengkap)}</td>
            <td class="text-center">${r.hadir || 0}</td>
            <td class="text-center">${r.izin || 0}</td>
            <td class="text-center">${r.sakit || 0}</td>
            <td class="text-center">${r.dinas_luar || 0}</td>
            <td class="text-center fw-bold">${r.total || 0}</td>
          </tr>`).join('') : '<tr><td colspan="8" class="text-center text-muted py-3">Belum ada data guru.</td></tr>';

        const det = res.detail || [];
        $el('#tblGuruDet tbody').innerHTML = det.length ? det.map(r => {
          const lok = r.lokasi_lat_long
            ? `<a href="https://maps.google.com/?q=${encodeURIComponent(r.lokasi_lat_long)}" target="_blank" rel="noopener">${esc(r.lokasi_lat_long)}</a>`
            : '-';
          return `<tr>
            <td class="text-nowrap">${esc(r.tanggal)}</td>
            <td>${esc(r.nama_lengkap)}</td>
            <td>${esc(r.status)}</td>
            <td>${esc(r.jam_masuk || '-')}</td>
            <td>${esc(r.jam_keluar || '-')}</td>
            <td class="no-print small">${lok}</td>
            <td>${esc(r.keterangan || '-')}</td>
          </tr>`;
        }).join('') : '<tr><td colspan="7" class="text-center text-muted py-3">Belum ada catatan presensi pada bulan ini.</td></tr>';
      }

      else if (activeTab === 'permasalahan') {
        const res = await apiGet(p);
        const kLabel  = $el('#fltKelas').selectedOptions[0]?.textContent || 'Semua Kelas';
        const ktLabel = $el('#fltKategoriMasalah').value || 'Semua Kategori';
        const stLabel = $el('#fltStatusMasalah').value || 'Semua Status';
        setPrintMeta(
          'LAPORAN PERMASALAHAN & PENANGANAN KELAS',
          `Periode: ${res.tgl_mulai} s/d ${res.tgl_selesai}  |  Kelas: ${kLabel}  |  Kategori: ${ktLabel}  |  Status: ${stLabel}`,
          cfg.isAdmin ? 'Administrator / Waka Kesiswaan' : (cfg.isWaliKelas ? 'Wali Kelas' : 'Guru Pelapor'),
          cfg.userName,
          cfg.userNip
        );

        const sum = res.summary || { total: 0, baru: 0, diproses: 0, selesai: 0 };
        $el('#lapMasalahSum').innerHTML =
          `Total: <strong>${sum.total}</strong> &bull; ` +
          `<span class="badge bg-danger">Baru: ${sum.baru}</span> ` +
          `<span class="badge bg-warning text-dark">Diproses: ${sum.diproses}</span> ` +
          `<span class="badge bg-success">Selesai: ${sum.selesai}</span>`;

        const urgBadge = { Kritis: 'bg-danger', Tinggi: 'bg-warning text-dark', Sedang: 'bg-info text-dark', Rendah: 'bg-secondary' };
        const stBadge  = { Baru: 'bg-danger', Diproses: 'bg-warning text-dark', Selesai: 'bg-success' };

        const rows = res.data || [];
        $el('#tblLapMasalah tbody').innerHTML = rows.length ? rows.map((r, i) => {
          const siswaInfo = r.nama_siswa ? `\n[Siswa: ${r.nama_siswa} (${r.siswa_nis || '-'})]` : '';
          const tindakInfo = r.catatan_tindak_lanjut
            ? `${r.catatan_tindak_lanjut}\n— ${r.penindak_nama || '-'} (${r.waktu_tindak_lanjut || '-'})`
            : '-';
          return `<tr>
            <td class="text-center">${i + 1}</td>
            <td class="text-nowrap">${esc(r.tanggal)}</td>
            <td class="text-nowrap fw-medium">${esc(r.nama_kelas)}</td>
            <td>${esc(r.pelapor_nama)}</td>
            <td>${esc(r.kategori_masalah)}</td>
            <td class="text-center"><span class="badge ${urgBadge[r.tingkat_urgensi] || 'bg-secondary'}">${esc(r.tingkat_urgensi)}</span></td>
            <td style="white-space:pre-line">${esc(r.deskripsi_masalah + siswaInfo)}</td>
            <td class="text-center"><span class="badge ${stBadge[r.status_penanganan] || 'bg-secondary'}">${esc(r.status_penanganan)}</span></td>
            <td style="white-space:pre-line">${esc(tindakInfo)}</td>
          </tr>`;
        }).join('') : '<tr><td colspan="9" class="text-center text-muted py-4">Tidak ada laporan permasalahan kelas pada periode ini.</td></tr>';
      }
    } catch (e) {
      alertMsg(e.message);
    }
  }

  async function init() {
    try {
      const meta = await apiGet({ type: 'meta' });
      kelasList = meta.kelas || [];
      $el('#fltGuru').innerHTML = (cfg.isAdmin || cfg.isWaliKelas ? '<option value="0">Semua Guru</option>' : '') +
        (meta.guru || []).map(g => `<option value="${g.id}">${esc(g.nama_lengkap)}</option>`).join('');
      updateFilterUI();
      loadData();
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#lapTabs').addEventListener('click', (ev) => {
    const btn = ev.target.closest('button[data-tab]');
    if (!btn) return;
    activeTab = btn.dataset.tab;
    document.querySelectorAll('#lapTabs .nav-link').forEach(b => b.classList.toggle('active', b === btn));
    updateFilterUI();
    loadData();
  });

  ['#btnTerapkan', '#fltBulan', '#fltTglMulai', '#fltTglSelesai', '#fltKelas', '#fltGuru', '#fltKategoriMasalah', '#fltStatusMasalah'].forEach(sel => {
    const el = $el(sel);
    if (el) el.addEventListener(sel === '#btnTerapkan' ? 'click' : 'change', loadData);
  });

  $el('#btnExportXls').addEventListener('click', () => {
    const p = { ...currentParams(), format: 'xls' };
    window.location.href = cfg.api + '?' + new URLSearchParams(p);
  });

  $el('#btnPrint').addEventListener('click', () => window.print());

  init();
})();
