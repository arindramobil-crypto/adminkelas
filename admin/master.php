<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
$user = require_login('admin');
$entities = require __DIR__ . '/../includes/entities.php';
$key = $_GET['e'] ?? 'guru';
$ent = $entities[$key] ?? null;
if (!$ent) { http_response_code(404); exit('Halaman tidak ditemukan.'); }
$pageTitle = $ent['title'];
$extraScripts = ['assets/js/master.js'];
require __DIR__ . '/../includes/header.php';

$cfg = [
    'entity'  => $key,
    'api'     => base_url('api/crud.php'),
    'columns' => $ent['columns'],
    'fields'  => $ent['fields'],
];
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="mb-0"><?= e($ent['title']) ?></h4>
  <button class="btn btn-primary" id="btnAdd">+ Tambah</button>
</div>
<div id="alertBox"></div>
<div class="card shadow-sm"><div class="table-responsive">
  <table class="table table-hover mb-0" id="tbl"><thead></thead><tbody></tbody></table>
</div></div>

<div class="modal fade" id="modalForm" tabindex="-1">
  <div class="modal-dialog"><form class="modal-content" id="frm">
    <div class="modal-header"><h5 class="modal-title" id="modalTitle"></h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" id="frmBody"></div>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
      <button class="btn btn-primary">Simpan</button>
    </div>
  </form></div>
</div>
<script>window.MASTER_CFG = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
