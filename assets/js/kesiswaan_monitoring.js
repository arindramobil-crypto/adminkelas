(() => {
  const cfg  = window.KESISWAAN_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modal = new bootstrap.Modal($el('#modalBina'));

  let kelasLoaded = false;
  let disiplinRows = [];

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  function waUrl(phone, namaSiswa) {
    const clean = String(phone || '').replace(/[^0-9]/g, '');
    if (!clean) return '';
    const intl = clean.startsWith('0') ? '62' + clean.slice(1) : clean;
    const text = encodeURIComponent(`Assalamu'alaikum / Selamat pagi Yth. Orang Tua/Wali dari ${namaSiswa}, kami dari BK/Kesiswaan ingin berkoordinasi terkait kehadiran putra/putri Bapak/Ibu.`);
    return `https://wa.me/${intl}?text=${text}`;
  }

  function renderAlpaBolos(rows) {
    const tb = $el('#tblAlpaBolos tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">Tidak ada siswa dengan catatan Alpa atau Bolos pada periode ini.</td></tr>';
      return;
    }
    tb.innerHTML = rows.map((s, i) => {
      const warn = s.peringatan_dini
        ? '<span class="badge bg-danger"><i class="bi bi-exclamation-octagon-fill me-1"></i>PERINGATAN DINI (Alpa &ge; 3x)</span>'
        : '<span class="badge bg-warning text-dark">Pantauan</span>';
      const waBtn = s.no_wa_ortu
        ? `<a href="${waUrl(s.no_wa_ortu, s.nama_siswa)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success"><i class="bi bi-whatsapp me-1"></i>Hubungi Ortu</a>`
        : '<span class="text-muted small">-</span>';
      return `<tr class="${s.peringatan_dini ? 'table-danger' : ''}">
        <td>${i + 1}</td>
        <td><div class="fw-semibold">${esc(s.nama_siswa)}</div><code class="small">${esc(s.nis)}</code></td>
        <td><div>${esc(s.nama_kelas || '-')}</div><div class="small text-muted">Wali: ${esc(s.wali_kelas || '-')}</div></td>
        <td class="text-center"><span class="badge ${s.jml_alpa >= 3 ? 'bg-danger' : 'bg-danger-subtle text-danger'} fs-6">${s.jml_alpa}</span></td>
        <td class="text-center"><span class="badge ${s.jml_bolos > 0 ? 'bg-dark' : 'text-bg-light text-muted'}">${s.jml_bolos}</span></td>
        <td class="text-center small text-muted">${s.jml_sakit} / ${s.jml_izin}</td>
        <td class="text-nowrap">${warn}</td>
        <td class="text-end text-nowrap">${waBtn}</td>
      </tr>`;
    }).join('');
  }

  function renderDisiplin() {
    const tb = $el('#tblDisiplin tbody');
    if (!disiplinRows.length) {
      tb.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Tidak ada laporan permasalahan kedisiplinan / bolos.</td></tr>';
      return;
    }
    const urgCls = { Kritis: 'bg-danger', Tinggi: 'bg-warning text-dark', Sedang: 'bg-info text-dark', Rendah: 'bg-secondary' };
    const stCls  = { Baru: 'bg-danger', Diproses: 'bg-warning text-dark', Selesai: 'bg-success' };

    tb.innerHTML = disiplinRows.map((m, idx) => `<tr>
      <td class="small text-nowrap">${esc(m.tanggal)}</td>
      <td><div class="fw-semibold">${esc(m.nama_kelas)}</div><div class="small text-muted">${esc(m.pelapor_nama)}</div></td>
      <td>
        <div class="small fw-medium mb-1">${esc(m.kategori_masalah)}</div>
        <span class="badge ${urgCls[m.tingkat_urgensi] || 'bg-secondary'}">${esc(m.tingkat_urgensi)}</span>
      </td>
      <td class="small" style="white-space:pre-line">${esc(m.deskripsi_masalah)}${m.nama_siswa ? `<div class="text-primary mt-1 fw-medium"><i class="bi bi-person me-1"></i>${esc(m.nama_siswa)} (${esc(m.siswa_nis || '-')})</div>` : ''}</td>
      <td><span class="badge ${stCls[m.status_penanganan] || 'bg-secondary'}">${esc(m.status_penanganan)}</span></td>
      <td class="small">${m.catatan_tindak_lanjut ? `${esc(m.catatan_tindak_lanjut)}<div class="text-muted" style="font-size:.72rem">Oleh: ${esc(m.penindak_nama || '-')}</div>` : '<span class="text-muted">Belum dibina</span>'}</td>
      <td class="text-end text-nowrap"><button class="btn btn-sm btn-primary" data-bina="${idx}"><i class="bi bi-check2-square me-1"></i>Catat Pembinaan</button></td>
    </tr>`).join('');
  }

  async function loadData() {
    try {
      const res = await fetch(cfg.api + '?' + new URLSearchParams({
        bulan: $el('#fltBulan').value,
        kelas_id: $el('#fltKelas').value || '0'
      }), { cache: 'no-store' });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);

      if (!kelasLoaded && json.kelas) {
        $el('#fltKelas').innerHTML = '<option value="0">Semua Kelas</option>'
          + json.kelas.map(k => `<option value="${k.id}">${esc(k.nama_kelas)}</option>`).join('');
        kelasLoaded = true;
      }

      const s = json.stats;
      $el('#kpiDini').textContent            = s.peringatan_dini;
      $el('#kpiSiswaAb').textContent         = s.total_siswa_ab;
      $el('#kpiDisiplinAktif').textContent   = s.masalah_baru + s.masalah_diproses;
      $el('#kpiDisiplinSelesai').textContent = s.masalah_selesai;

      renderAlpaBolos(json.siswa_alpa_bolos || []);
      disiplinRows = json.masalah_disiplin || [];
      renderDisiplin();
    } catch (e) {
      alertMsg(e.message);
    }
  }

  $el('#tblDisiplin').addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-bina]');
    if (!b) return;
    const m = disiplinRows[parseInt(b.dataset.bina, 10)];
    if (!m) return;
    $el('#binaId').value = String(m.id);
    $el('#binaStatus').value = m.status_penanganan === 'Baru' ? 'Selesai' : m.status_penanganan;
    $el('#binaCatatan').value = m.catatan_tindak_lanjut || '';
    $el('#binaInfo').innerHTML = `<strong>${esc(m.nama_kelas)}</strong> &mdash; ${esc(m.kategori_masalah)} (${esc(m.tanggal)})<div class="mt-1">${esc(m.deskripsi_masalah)}</div>`;
    modal.show();
  });

  $el('#frmBina').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const payload = Object.fromEntries(new FormData(ev.target).entries());
    payload.action = 'tindak_lanjut';
    const btn = $el('#btnSimpanBina');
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
  $el('#fltBulan').addEventListener('change', loadData);
  $el('#btnRefresh').addEventListener('click', loadData);

  loadData();
})();
