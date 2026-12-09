(() => {
  const cfg = window.MASTER_CFG;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const $ = (s) => document.querySelector(s);
  const modal = new bootstrap.Modal($('#modalForm'));
  let options = {}, editId = 0;

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  function alertMsg(msg, type = 'danger') {
    $('#alertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible">${esc(msg)}<button class="btn-close" data-bs-dismiss="alert"></button></div>`;
  }

  async function api(params, body) {
    const url = cfg.api + '?' + new URLSearchParams({ e: cfg.entity, ...params });
    const opt = body ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                         body: JSON.stringify({ e: cfg.entity, ...params, ...body }) } : {};
    const res = await fetch(url, opt);
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons tidak valid.' }));
    if (!json.ok) throw new Error(json.message || 'Gagal.');
    return json;
  }

  async function load() {
    try {
      const { data } = await api({ action: 'list' });
      $('#tbl thead').innerHTML = '<tr><th>#</th>' + Object.values(cfg.columns).map(l => `<th>${esc(l)}</th>`).join('') + '<th class="text-end">Aksi</th></tr>';
      $('#tbl tbody').innerHTML = data.length ? data.map((r, i) =>
        `<tr><td>${i + 1}</td>` + Object.keys(cfg.columns).map(k => `<td>${esc(r[k])}</td>`).join('') +
        `<td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-primary" data-edit="${r.id}">Ubah</button>
         <button class="btn btn-sm btn-outline-danger" data-del="${r.id}">Hapus</button></td></tr>`).join('')
        : `<tr><td colspan="${Object.keys(cfg.columns).length + 2}" class="text-center text-muted py-4">Belum ada data.</td></tr>`;
    } catch (e) { alertMsg(e.message); }
  }

  function buildForm(values = {}) {
    $('#frmBody').innerHTML = Object.entries(cfg.fields).map(([name, f]) => {
      const v = values[name] ?? '';
      let input;
      if (f.type === 'enum') {
        input = `<select class="form-select" name="${name}">` + Object.entries(f.options).map(([k, l]) =>
          `<option value="${esc(k)}" ${String(v) === k ? 'selected' : ''}>${esc(l)}</option>`).join('') + '</select>';
      } else if (f.type === 'select') {
        input = `<select class="form-select" name="${name}"><option value="">- Pilih -</option>` + (options[name] || []).map(o =>
          `<option value="${o.id}" ${String(v) === String(o.id) ? 'selected' : ''}>${esc(o.label)}</option>`).join('') + '</select>';
      } else {
        input = `<input class="form-control" name="${name}" type="${f.type === 'password' ? 'password' : 'text'}" value="${f.type === 'password' ? '' : esc(v)}" ${f.required ? 'required' : ''} autocomplete="off">`;
      }
      return `<div class="mb-3"><label class="form-label">${esc(f.label)}</label>${input}</div>`;
    }).join('');
  }

  async function openForm(id) {
    editId = id;
    try {
      options = (await api({ action: 'meta' })).options;
      const values = id ? (await api({ action: 'get', id })).data : {};
      $('#modalTitle').textContent = (id ? 'Ubah ' : 'Tambah ') + document.title.split(' - ')[0];
      buildForm(values);
      modal.show();
    } catch (e) { alertMsg(e.message); }
  }

  $('#btnAdd').addEventListener('click', () => openForm(0));
  $('#tbl').addEventListener('click', async (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.edit) return openForm(+b.dataset.edit);
    if (b.dataset.del && confirm('Hapus data ini?')) {
      try { await api({ action: 'delete' }, { id: +b.dataset.del }); alertMsg('Data dihapus.', 'success'); load(); }
      catch (e) { alertMsg(e.message); }
    }
  });
  $('#frm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const data = Object.fromEntries(new FormData(ev.target));
    try {
      await api({ action: 'save' }, { id: editId, data });
      modal.hide(); alertMsg('Data tersimpan.', 'success'); load();
    } catch (e) { alertMsg(e.message); }
  });

  load();
})();
