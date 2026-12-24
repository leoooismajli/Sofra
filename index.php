<?php
/**
 * Faqja kryesore (Ballina) e Restorant "Sofra".
 * Shfaq statusin Hapur/Mbyllur, datën/orën aktuale, njoftimin ditor nga skedari,
 * disa pjata të veçuara dhe orarin javor.
 */

require_once __DIR__ . '/includes/init.php';

$pageTitle = 'Ballina';

// Lexon njoftimin ditor nga data/njoftime.txt (fopen, fgets, fclose)
$dailyNotice = readDailyNotice();

// Vargu shumëdimensional për orarin javor dhe statusin aktual Hapur/Mbyllur
$orariJavor = getWeeklySchedule();
$openStatus = isRestaurantOpen();
$currentDateTimeSq = formatCurrentAlbanianDateTime();

// Merr artikujt e disponueshëm me sasinë e stokut dhe i grupon sipas kategorisë
$menuByCategory = [];
$featuredItems = [];

$stmt = $pdo->query(
    'SELECT
        m.id,
        m.category_id,
        c.name AS category_name,
        c.type AS category_type,
        m.name,
        m.description,
        m.price,
        m.image_path,
        m.is_available,
        m.stock_qty,
        m.created_at
     FROM menu_items m
     INNER JOIN categories c ON c.id = m.category_id
     WHERE m.is_available = 1
     ORDER BY c.id ASC, m.id ASC'
);
$allItems = $stmt->fetchAll();

foreach ($allItems as $item) {
    $menuByCategory[$item['category_name']][] = $item;
}

// Përzgjedh 1 artikull nga secila kategori (deri në 6) si pjata të veçuara në ballinë
foreach ($menuByCategory as $catItems) {
    if (!empty($catItems) && count($featuredItems) < 6) {
        $featuredItems[] = $catItems[0];
    }
}

include __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <div class="hero-content">
        <span class="hero-tag">Mirë se vini në Restorant "Sofra"</span>
        <h1>Shije autentike e traditës shqiptare, drejt e në tryezën tuaj</h1>
        <p>
            Përgatitim çdo ditë ushqime tradicionale të ngrohta, pica artizanale në furrë druri,
            sallata të freskëta dhe pije të përzgjedhura. Porositni online në pak sekonda!
        </p>
        <div class="hero-actions">
            <a href="<?= e(url('menu.php')) ?>" class="btn btn-primary">Shiko Menynë e Plotë</a>
            <a href="<?= e(url('cart.php')) ?>" class="btn btn-outline">Shporta ime (<?= e(getCartCount()) ?>)</a>
        </div>
    </div>
    <div class="hero-info-card">
        <div class="hero-status-row">
            <span>Statusi aktual:</span>
            <strong class="status-pill <?= $openStatus['is_open'] ? 'status-open' : 'status-closed' ?>">
                <?= e($openStatus['status_label']) ?>
            </strong>
        </div>
        <p class="hero-clock">
            <strong>Data dhe Ora:</strong><br>
            <?= e($currentDateTimeSq) ?>
        </p>
        <p class="hero-hours-today">
            <strong>Orari sot (<?= e($openStatus['today_name']) ?>):</strong><br>
            <?= e($openStatus['today_hours']['hapja']) ?> – <?= e($openStatus['today_hours']['mbyllja']) ?>
        </p>
        <p class="hero-delivery-note">
            Koha mesatare e dërgesës: <strong>~35 minuta</strong>
        </p>
    </div>
</section>

<section class="notice-banner" aria-label="Njoftimi ditor i restorantit">
    <div class="notice-icon" aria-hidden="true">📢</div>
    <div>
        <h2>Njoftimi Ditor i Restorantit</h2>
        <p><?= nl2br(e($dailyNotice)) ?></p>
    </div>
</section>

<section class="section">
    <div class="section-header">
        <div>
            <h2>Pjata &amp; Pije të Veçuara</h2>
            <p class="section-subtitle">Përzgjedhje nga kategoritë tona më të pëlqyera</p>
        </div>
        <a href="<?= e(url('menu.php')) ?>" class="btn btn-secondary">Të gjitha kategoritë →</a>
    </div>

    <?php if (empty($featuredItems)): ?>
        <div class="empty-state">
            <p>Aktualisht nuk ka artikuj të disponueshëm në meny.</p>
        </div>
    <?php else: ?>
        <div class="menu-grid">
            <?php foreach ($featuredItems as $item): ?>
                <?php $stockQty = (int) $item['stock_qty']; ?>
                <article class="menu-card">
                    <div class="menu-card-image">
                        <img src="<?= e(getMenuImageUrl($item['image_path'])) ?>"
                             alt="<?= e($item['name']) ?>"
                             loading="lazy"
                             decoding="async">
                        <span class="category-badge"><?= e($item['category_name']) ?></span>
                        <?php if ($stockQty <= 0): ?>
                            <span class="stock-badge stock-badge-out">Pa stok</span>
                        <?php elseif ($stockQty <= 5): ?>
                            <span class="stock-badge stock-badge-low">Edhe <?= e($stockQty) ?> në stok</span>
                        <?php endif; ?>
                    </div>
                    <div class="menu-card-body">
                        <div class="menu-card-top">
                            <h3><?= e($item['name']) ?></h3>
                            <span class="price-tag"><?= e(formatPrice($item['price'])) ?></span>
                        </div>
                        <p class="menu-desc"><?= e($item['description']) ?></p>
                        <?php if ($stockQty <= 0): ?>
                            <button type="button" class="btn btn-secondary btn-block" disabled>Pa stok</button>
                        <?php else: ?>
                            <form action="<?= e(url('cart.php')) ?>" method="post" class="add-cart-form">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="item_id" value="<?= e($item['id']) ?>">
                                <input type="hidden" name="qty" value="1">
                                <input type="hidden" name="redirect" value="index.php">
                                <button type="submit" class="btn btn-primary btn-block">Shto në shportë</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="section schedule-section">
    <div class="section-header">
        <div>
            <h2>Orari Javor i Punës</h2>
            <p class="section-subtitle">Jemi të hapur çdo ditë të javës për shërbim në restorant dhe dërgesa</p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Dita e Javës</th>
                    <th>Ora e Hapjes</th>
                    <th>Ora e Mbylljes</th>
                    <th>Shënim</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orariJavor as $dita => $oret): ?>
                    <?php $isToday = ($dita === $openStatus['today_name']); ?>
                    <tr class="<?= $isToday ? 'row-highlight' : '' ?>">
                        <td>
                            <strong><?= e($dita) ?></strong>
                            <?php if ($isToday): ?>
                                <span class="badge badge-preparing">Sot</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($oret['hapja']) ?></td>
                        <td><?= e($oret['mbyllja']) ?></td>
                        <td><?= $isToday ? e($openStatus['status_label']) : 'Shërbim i rregullt' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
