      </div>
    </main>

    <footer class="app-footer text-center text-muted small py-2 border-top bg-white no-print">
      Sistem Informasi Administrasi Kelas &copy; <?= date('Y') ?>
    </footer>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($useDataTables)): ?>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<?php endif; ?>
<?php foreach (($extraScripts ?? []) as $s): ?>
<script src="<?= e(base_url($s)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
