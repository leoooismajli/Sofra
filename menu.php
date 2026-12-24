<?php
/**
 * Faqja e Menysë së plotë (ushqime dhe pije).
 * Ngarkon kategoritë dinamikisht nga MySQL dhe artikujt me gjendjen aktuale të stokut,
 * duke i grupuar në vargun shumëdimensional $menuByCategory.
 */

require_once __DIR__ . '/includes/init.php';

$pageTitle = 'Menyja';

// Ngarkon kategoritë dinamike nga databaza për shiritin e filtrimit
$catStmt = $pdo->query('SELECT id, name, type FROM categories ORDER BY id ASC');
$categories = $catStmt->fetchAll();

// Lexon dhe filtron parametrat GET me PHP Filters
$rawCategoryId = filter_input(INPUT_GET, 'category', FILTER_UNSAFE_RAW);
$selectedCategoryId = validatePositiveInt($rawCategoryId) ?? 0;

$rawSearch = filter_input(INPUT_GET, 'q', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_FLAG_STRIP_LOW) ?? '';
$searchQuery = decodeSanitizedText($rawSearch);

// Merr artikujt e disponueshëm së bashku me sasinë aktuale të stokut përmes PDO Prepared Statement
if ($selectedCategoryId > 0) {
    $stmt = $pdo->prepare(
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
           AND m.category_id = ?
         ORDER BY c.id ASC, m.id ASC'
    );
    $stmt->execute([$selectedCategoryId]);
} else {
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
}
$items = $stmt->fetchAll();

// Filtrim shtesë sipas fjalës kyçe nëse përdoruesi ka kërkuar diçka
if ($searchQuery !== '') {
    $items = array_filter($items, static function (array $item) use ($searchQuery): bool {
        return mb_stripos((string) $item['name'], $searchQuery) !== false
            || mb_stripos((string) $item['description'], $searchQuery) !== false
            || mb_stripos((string) $item['category_name'], $searchQuery) !== false;
    });
}

// Vargu shumëdimensional: grupimi i artikujve sipas emrit të kategorisë
$menuByCategory = [];
foreach ($items as $item) {
    $menuByCategory[$item['category_name']][] = $item;
}

include __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Menyja e Restorant "Sofra"</h1>
        <p>Zgjidhni pjatat tradicionale, picat, sallatat, ëmbëlsirat dhe pijet tona të freskëta.</p>
    </div>
</section>

<section class="menu-controls card">
    <form action="<?= e(url('menu.php')) ?>" method="get" class="search-form">
        <?php if ($selectedCategoryId > 0): ?>
            <input type="hidden" name="category" value="<?= e($selectedCategoryId) ?>">
        <?php endif; ?>
        <div class="search-input-group">
            <input type="text"
                   name="q"
                   value="<?= e($rawSearch) ?>"
                   placeholder="Kërko ushqim ose pije (p.sh. Tavë Kosi, Pica, Limonadë)...">
            <button type="submit" class="btn btn-primary">Kërko</button>
            <?php if ($searchQuery !== '' || $selectedCategoryId > 0): ?>
                <a href="<?= e(url('menu.php')) ?>" class="btn btn-outline">Pastro filtrat</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="category-tabs" role="navigation" aria-label="Kategoritë e menysë">
        <a href="<?= e(url('menu.php' . ($searchQuery !== '' ? '?q=' . urlencode($searchQuery) : ''))) ?>"
           class="category-tab <?= $selectedCategoryId === 0 ? 'active' : '' ?>">
            Të gjitha
        </a>
        <?php foreach ($categories as $category): ?>
            <?php
            $catUrl = 'menu.php?category=' . (int) $category['id'];
            if ($searchQuery !== '') {
                $catUrl .= '&q=' . urlencode($searchQuery);
            }
            $isActiveTab = ($selectedCategoryId === (int) $category['id']);
            ?>
            <a href="<?= e(url($catUrl)) ?>"
               class="category-tab <?= $isActiveTab ? 'active' : '' ?>">
                <?= e($category['name']) ?>
                <small>(<?= $category['type'] === 'pije' ? 'Pije' : 'Ushqim' ?>)</small>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if (empty($menuByCategory)): ?>
    <div class="empty-state card">
        <h3>Nuk u gjet asnjë artikull</h3>
        <p>Provoni të ndryshoni kategorinë ose fjalën e kërkimit.</p>
        <a href="<?= e(url('menu.php')) ?>" class="btn btn-primary">Shfaq gjithë menynë</a>
    </div>
<?php else: ?>
    <?php foreach ($menuByCategory as $categoryName => $categoryItems): ?>
        <section class="section">
            <h2 class="category-heading"><?= e($categoryName) ?></h2>
            <div class="menu-grid">
                <?php foreach ($categoryItems as $item): ?>
                    <?php
                    $stockQty = (int) $item['stock_qty'];
                    $maxAddQty = min(50, max(1, $stockQty));
                    ?>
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
                                    <input type="hidden" name="redirect" value="<?= e('menu.php' . ($selectedCategoryId > 0 ? '?category=' . $selectedCategoryId : '')) ?>">
                                    <div class="qty-add-row">
                                        <label class="sr-only" for="qty-<?= e($item['id']) ?>">Sasia</label>
                                        <input id="qty-<?= e($item['id']) ?>"
                                               type="number"
                                               name="qty"
                                               value="1"
                                               min="1"
                                               max="<?= e($maxAddQty) ?>"
                                               class="qty-input">
                                        <button type="submit" class="btn btn-primary btn-grow">Shto në shportë</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
