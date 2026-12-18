<?php
/**
 * Faqja e Menysë së plotë (ushqime dhe pije).
 * Ngarkon kategoritë dinamikisht nga MySQL dhe artikujt përmes Stored Procedure
 * sp_get_menu_by_category(p_category_id), duke i grupuar në vargun shumëdimensional $menuByCategory.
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

// Thirrja e Stored Procedure përmes PDO Prepared Statement
$stmt = $pdo->prepare('CALL sp_get_menu_by_category(?)');
try {
    $stmt->execute([$selectedCategoryId]);
    $items = $stmt->fetchAll();
} finally {
    $stmt->closeCursor();
}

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
                    <article class="menu-card">
                        <div class="menu-card-image">
                            <img src="<?= e(getMenuImageUrl($item['image_path'])) ?>"
                                 alt="<?= e($item['name']) ?>"
                                 loading="lazy"
                                 decoding="async">
                            <span class="category-badge"><?= e($item['category_name']) ?></span>
                        </div>
                        <div class="menu-card-body">
                            <div class="menu-card-top">
                                <h3><?= e($item['name']) ?></h3>
                                <span class="price-tag"><?= e(formatPrice($item['price'])) ?></span>
                            </div>
                            <p class="menu-desc"><?= e($item['description']) ?></p>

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
                                           max="50"
                                           class="qty-input">
                                    <button type="submit" class="btn btn-primary btn-grow">Shto në shportë</button>
                                </div>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
