<?php
/**
 * Pjesa e poshtme (Footer) e përbashkët për të gjitha faqet.
 */
$openInfo = isRestaurantOpen();
?>
    </main>

    <footer class="site-footer">
        <div class="container footer-grid">
            <div>
                <h3>Restorant "Sofra"</h3>
                <p>Kuzhinë autentike shqiptare, pica në furrë druri, sallata të freskëta dhe pije të përzgjedhura me shërbim të shpejtë të porosive.</p>
            </div>
            <div>
                <h4>Orari i Punës</h4>
                <p>
                    Sot (<?= e($openInfo['today_name']) ?>):
                    <strong><?= e($openInfo['today_hours']['hapja']) ?> – <?= e($openInfo['today_hours']['mbyllja']) ?></strong>
                </p>
                <p>Statusi aktual: <strong><?= e($openInfo['status_label']) ?></strong></p>
            </div>
            <div>
                <h4>Kontakti &amp; Porositë</h4>
                <p>Adresa: Rruga Kryesore Nr. 15, Prishtinë</p>
                <p>Telefoni: +383 44 100 200</p>
                <p class="footer-time">Koha aktuale: <?= e(formatCurrentAlbanianDateTime()) ?></p>
            </div>
        </div>
        <div class="footer-bottom">
            <div class="container">
                <p>&copy; <?= e(date('Y')) ?> Restorant "Sofra". Të gjitha të drejtat e rezervuara.</p>
            </div>
        </div>
    </footer>
</body>
</html>
