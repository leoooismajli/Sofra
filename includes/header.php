<?php
/**
 * Struktura kryesore e dokumentit HTML5 dhe përfshirja e shiritit të navigimit.
 */
$pageTitle = $pageTitle ?? APP_NAME;
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=<?= e(@filemtime(ROOT_PATH . '/assets/css/style.css') ?: '1') ?>">
</head>
<body>
    <?php include __DIR__ . '/nav.php'; ?>

    <main class="container main-content">
        <?php if ($flash !== null): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>
