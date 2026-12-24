<?php
/**
 * Shiriti dinamik i navigimit (PHP Dynamic Menus / Navigation).
 * Gjenerohet nga një varg PHP sipas rolit të përdoruesit,
 * highlights faqen aktive me basename($_SERVER['PHP_SELF']) dhe shfaq numrin e artikujve në shportë.
 */

$currentPage = basename($_SERVER['PHP_SELF']);
$currentRole = isLoggedIn() ? ($_SESSION['role'] ?? 'customer') : 'guest';
$cartCount = getCartCount();
$openStatus = isRestaurantOpen();

$navItems = [
    [
        'label' => 'Ballina',
        'url'   => 'index.php',
        'roles' => ['all'],
    ],
    [
        'label' => 'Menyja',
        'url'   => 'menu.php',
        'roles' => ['all'],
    ],
    [
        'label'   => "Shporta ({$cartCount})",
        'url'     => 'cart.php',
        'roles'   => ['all'],
        'is_cart' => true,
    ],
    [
        'label' => 'Porositë e mia',
        'url'   => 'my_orders.php',
        'roles' => ['customer', 'admin'],
    ],
    [
        'label' => 'Paneli Admin',
        'url'   => 'admin/dashboard.php',
        'roles' => ['admin'],
    ],
    [
        'label' => 'Menaxho Menynë',
        'url'   => 'admin/manage_menu.php',
        'roles' => ['admin'],
    ],
    [
        'label' => 'Stoku & Furnizimi',
        'url'   => 'admin/manage_stock.php',
        'roles' => ['admin'],
    ],
    [
        'label' => 'Menaxho Porositë',
        'url'   => 'admin/manage_orders.php',
        'roles' => ['admin'],
    ],
    [
        'label' => 'Historiku',
        'url'   => 'admin/audit_log.php',
        'roles' => ['admin'],
    ],
    [
        'label' => 'Kyçu',
        'url'   => 'login.php',
        'roles' => ['guest'],
    ],
    [
        'label' => 'Regjistrohu',
        'url'   => 'register.php',
        'roles' => ['guest'],
    ],
];
?>
<header class="site-header">
    <div class="container header-inner">
        <a href="<?= e(url('index.php')) ?>" class="brand">
            <span class="brand-icon" aria-hidden="true">🍽</span>
            <span class="brand-text">
                <strong>Restorant "Sofra"</strong>
                <small>Shije tradicionale &amp; moderne</small>
            </span>
        </a>

        <div class="header-status">
            <span class="status-pill <?= $openStatus['is_open'] ? 'status-open' : 'status-closed' ?>">
                <?= e($openStatus['status_label']) ?>
            </span>
        </div>

        <nav class="main-nav" aria-label="Navigimi kryesor">
            <ul class="nav-list">
                <?php foreach ($navItems as $item): ?>
                    <?php
                    $allowed = in_array('all', $item['roles'], true)
                        || in_array($currentRole, $item['roles'], true);
                    if (!$allowed) {
                        continue;
                    }
                    $isActive = ($currentPage === basename($item['url']));
                    $classes = 'nav-link';
                    if ($isActive) {
                        $classes .= ' active';
                    }
                    if (!empty($item['is_cart'])) {
                        $classes .= ' nav-cart';
                    }
                    ?>
                    <li>
                        <a href="<?= e(url($item['url'])) ?>" class="<?= e($classes) ?>">
                            <?= e($item['label']) ?>
                        </a>
                    </li>
                <?php endforeach; ?>

                <?php if (isLoggedIn()): ?>
                    <li class="nav-user">
                        <span class="user-greeting">
                            <?= e($_SESSION['user_name'] ?? 'Përdorues') ?>
                        </span>
                        <a href="<?= e(url('logout.php')) ?>" class="nav-link nav-logout">Dil</a>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
</header>
