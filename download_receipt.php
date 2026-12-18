<?php
/**
 * Shfaqja dhe shkarkimi i faturës tekstuale (.txt) me kontroll pronësie.
 */

require_once __DIR__ . '/includes/init.php';
requireLogin();

$orderId = validatePositiveInt(filter_input(INPUT_GET, 'id', FILTER_UNSAFE_RAW));
$mode = filter_input(INPUT_GET, 'mode', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_FLAG_STRIP_LOW) ?? 'view';

if ($orderId === null) {
    setFlash('error', 'Numri i porosisë është i pavlefshëm.');
    redirectTo('my_orders.php');
}

$stmt = $pdo->prepare('SELECT id, user_id, receipt_file FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    setFlash('error', 'Porosia nuk u gjet.');
    redirectTo('my_orders.php');
}

// Kontrolli i pronësisë: vetëm pronari i porosisë ose administratori mund ta shohë faturën
if ((int) $order['user_id'] !== (int) $_SESSION['user_id'] && !isAdmin()) {
    setFlash('error', 'Nuk keni qasje në faturën e kësaj porosie.');
    redirectTo('my_orders.php');
}

$receiptName = basename((string) ($order['receipt_file'] ?? ''));
$receiptPath = RECEIPTS_DIR . '/' . $receiptName;

if ($receiptName === '' || !is_file($receiptPath)) {
    setFlash('error', 'Skedari i faturës nuk u gjet në server.');
    redirectTo(isAdmin() ? 'admin/manage_orders.php' : 'my_orders.php');
}

// Lexon përmbajtjen e faturës me fopen/fread/fclose
$handle = fopen($receiptPath, 'r');
if ($handle === false) {
    setFlash('error', 'Fatura nuk mundi të lexohet.');
    redirectTo('my_orders.php');
}
$fileSize = filesize($receiptPath);
$receiptContent = $fileSize > 0 ? fread($handle, $fileSize) : '';
fclose($handle);

if ($mode === 'download') {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $receiptName . '"');
    header('Content-Length: ' . strlen((string) $receiptContent));
    echo $receiptContent;
    exit;
}

$pageTitle = "Fatura #{$orderId}";
$backUrl = isAdmin() && ((int) $order['user_id'] !== (int) $_SESSION['user_id'])
    ? 'admin/manage_orders.php'
    : 'my_orders.php';

include __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Fatura e Porosisë #<?= e($orderId) ?></h1>
        <p>Pamja e skedarit tekstual të ruajtur në sistem (<code><?= e($receiptName) ?></code>).</p>
    </div>
    <div class="receipt-top-actions">
        <a href="<?= e(url($backUrl)) ?>" class="btn btn-outline">← Kthehu prapa</a>
        <a href="<?= e(url('download_receipt.php?id=' . $orderId . '&mode=download')) ?>" class="btn btn-primary">
            Shkarko (.txt)
        </a>
    </div>
</section>

<div class="card">
    <pre class="receipt-preview"><?= e($receiptContent) ?></pre>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
