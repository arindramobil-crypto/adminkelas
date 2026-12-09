<?php
/** @var array $user  @var string $pageTitle */
$titleText = $pageTitle ?? 'Administrasi Kelas';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($titleText) ?> - Administrasi Kelas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<?php if (!empty($useDataTables)): ?>
<link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<?php endif; ?>
<link href="<?= e(base_url('assets/css/style.css?v=5')) ?>" rel="stylesheet">
</head>
<body class="bg-light">
<div class="app-shell d-flex min-vh-100">
  <?php require __DIR__ . '/sidebar.php'; ?>

  <div class="app-content d-flex flex-column flex-grow-1 min-w-0">
    <header class="app-topbar navbar bg-white border-bottom sticky-top px-3 no-print">
      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebar" aria-controls="appSidebar" aria-label="Buka menu">
          <i class="bi bi-list fs-5"></i>
        </button>
        <span class="fw-semibold text-dark"><?= e($titleText) ?></span>
      </div>
      <div class="d-flex align-items-center gap-2 small text-muted">
        <span class="d-none d-sm-inline"><i class="bi bi-calendar3 me-1"></i><?= e(date('d M Y')) ?></span>
        <span class="badge rounded-pill text-bg-primary"><?= e(function_exists('role_label') ? role_label((string)$user['role']) : (string)$user['role']) ?></span>
      </div>
    </header>

    <main class="app-main flex-grow-1 p-3 p-lg-4">
      <div class="container-fluid px-0">
