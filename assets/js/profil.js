(() => {
  const cfg  = window.PROFIL_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $el  = (s) => document.querySelector(s);
  const esc  = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  function alertMsg(msg, type = 'danger') {
    $el('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible shadow-sm">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function renderAvatar(fotoUrl, nama) {
    const wrap = $el('#avatarPreviewWrap');
    if (fotoUrl) {
      wrap.innerHTML = `<img src="${fotoUrl}" alt="Foto Profil" class="rounded-circle border" style="width:72px;height:72px;object-fit:cover">`;
    } else {
      const init = (nama || 'U').trim().charAt(0).toUpperCase() || 'U';
      wrap.innerHTML = `<div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold fs-3" style="width:72px;height:72px">${esc(init)}</div>`;
    }
  }

  async function loadProfile() {
    try {
      const res = await fetch(cfg.api + '?action=get', { cache: 'no-store' });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message);

      const d = json.data;
      $el('#dispNama').textContent = d.nama_lengkap || '';
      $el('#dispRole').textContent = json.role_label || d.role || '';
      $el('#inpNama').value        = d.nama_lengkap || '';
      $el('#inpUsername').value    = d.username || '';
      $el('#inpNip').value         = d.nip_nis || '';

      if (d.foto) {
        renderAvatar(cfg.fotoBase + encodeURIComponent(d.foto), d.nama_lengkap);
      } else {
        renderAvatar('', d.nama_lengkap);
      }

      if (json.siswa) {
        $el('#wrapWaOrtu').classList.remove('d-none');
        $el('#inpWaOrtu').value = json.siswa.no_wa_ortu || '';
        const kls = json.siswa.nama_kelas ? `Kelas ${json.siswa.nama_kelas}` : '';
        const peng = Number(json.siswa.is_pengurus_kelas) === 1 ? ' • Pengurus Kelas' : '';
        $el('#dispKelasInfo').textContent = kls + peng;
      }
    } catch (e) {
      alertMsg(e.message);
    }
  }

  // Preview foto instan sebelum upload
  $el('#inpFoto').addEventListener('change', (ev) => {
    const file = ev.target.files?.[0];
    if (!file) return;
    const url = URL.createObjectURL(file);
    renderAvatar(url, $el('#inpNama').value);
  });

  // Toggle tampil/sembunyi password
  document.querySelectorAll('.btn-toggle-pass').forEach(btn => {
    btn.addEventListener('click', () => {
      const inp = document.getElementById(btn.dataset.target);
      if (!inp) return;
      const show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
  });

  // Simpan perubahan profil
  $el('#frmProfil').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = $el('#btnSimpanProfil');
    btn.disabled = true;
    try {
      const fd = new FormData(ev.target);
      fd.append('action', 'update_profile');
      const res = await fetch(cfg.api + '?action=update_profile', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal memperbarui profil.');

      const newNama = $el('#inpNama').value.trim();
      $el('#dispNama').textContent = newNama;
      const sideName = document.querySelector('#appSidebar .sidebar-user-name');
      if (sideName) sideName.textContent = newNama;

      alertMsg(json.message, 'success');
      loadProfile();
    } catch (e) {
      alertMsg(e.message);
    } finally {
      btn.disabled = false;
    }
  });

  // Simpan perubahan password
  $el('#frmPassword').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const pBaru = $el('#inpPassBaru').value;
    const pKonf = $el('#inpPassKonf').value;
    if (pBaru !== pKonf) {
      alertMsg('Konfirmasi password baru tidak cocok.');
      return;
    }

    const btn = $el('#btnSimpanPass');
    btn.disabled = true;
    try {
      const payload = Object.fromEntries(new FormData(ev.target).entries());
      payload.action = 'change_password';
      const res = await fetch(cfg.api + '?action=change_password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
      if (!json.ok) throw new Error(json.message || 'Gagal mengubah password.');
      ev.target.reset();
      alertMsg(json.message, 'success');
    } catch (e) {
      alertMsg(e.message);
    } finally {
      btn.disabled = false;
    }
  });

  loadProfile();
})();
