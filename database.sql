-- ============================================================================
-- Baza e të dhënave për aplikacionin: Restorant "Sofra"
-- E përputhshme me MySQL 8.x dhe MariaDB 10.x (XAMPP / Laragon / WAMP)
-- ============================================================================

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `sofra_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `sofra_db`;

-- Fshirja e objekteve ekzistuese për ri-importim të sigurt
DROP TRIGGER IF EXISTS `trg_menu_items_after_update`;
DROP TRIGGER IF EXISTS `trg_menu_items_after_delete`;
DROP TRIGGER IF EXISTS `trg_orders_after_update`;

DROP PROCEDURE IF EXISTS `sp_get_menu_by_category`;
DROP PROCEDURE IF EXISTS `sp_get_user_orders`;
DROP PROCEDURE IF EXISTS `sp_update_order_status`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `stock_movements`;
DROP TABLE IF EXISTS `audit_log`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `menu_items`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- 1. Tabela e përdoruesve (Klientët dhe Administratorët)
-- ============================================================================
CREATE TABLE `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. Tabela e kategorive të menysë (Ushqime dhe Pije)
-- ============================================================================
CREATE TABLE `categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(80) NOT NULL,
    `type` ENUM('ushqim', 'pije') NOT NULL DEFAULT 'ushqim',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. Tabela e artikujve të menysë
-- ============================================================================
CREATE TABLE `menu_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `category_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `description` TEXT NOT NULL,
    `price` DECIMAL(10, 2) NOT NULL,
    `image_path` VARCHAR(255) DEFAULT NULL,
    `is_available` TINYINT(1) NOT NULL DEFAULT 1,
    `stock_qty` INT UNSIGNED NOT NULL DEFAULT 20,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_menu_category` (`category_id`),
    CONSTRAINT `fk_menu_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. Tabela e porosive
-- ============================================================================
CREATE TABLE `orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `customer_name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `delivery_address` VARCHAR(255) NOT NULL,
    `notes` TEXT DEFAULT NULL,
    `total_price` DECIMAL(10, 2) NOT NULL,
    `status` ENUM('Në pritje', 'Në përgatitje', 'E dorëzuar', 'E anuluar') NOT NULL DEFAULT 'Në pritje',
    `receipt_file` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_orders_user` (`user_id`),
    CONSTRAINT `fk_orders_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. Tabela e artikujve brenda çdo porosie
-- ============================================================================
CREATE TABLE `order_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` INT UNSIGNED NOT NULL,
    `menu_item_id` INT UNSIGNED DEFAULT NULL,
    `item_name` VARCHAR(120) NOT NULL,
    `unit_price` DECIMAL(10, 2) NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `subtotal` DECIMAL(10, 2) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_order_items_order` (`order_id`),
    CONSTRAINT `fk_order_items_order`
        FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_order_items_menu_item`
        FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 6. Tabela e historikut automatik të ndryshimeve (mbushet nga Triggers)
-- ============================================================================
CREATE TABLE `audit_log` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `table_name` VARCHAR(50) NOT NULL,
    `record_id` INT UNSIGNED NOT NULL,
    `action_type` VARCHAR(30) NOT NULL,
    `old_value` TEXT DEFAULT NULL,
    `new_value` TEXT DEFAULT NULL,
    `changed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_table_record` (`table_name`, `record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 7. Tabela e lëvizjeve të stokut (furnizime, zbritje nga porosi, rikthime, rregullime)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `stock_movements` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `menu_item_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `order_id` INT UNSIGNED DEFAULT NULL,
    `movement_type` ENUM('restock', 'order_deduction', 'order_cancel_restore', 'adjustment') NOT NULL,
    `quantity_change` INT NOT NULL,
    `stock_before` INT UNSIGNED NOT NULL,
    `stock_after` INT UNSIGNED NOT NULL,
    `supplier_name` VARCHAR(120) DEFAULT NULL,
    `note` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_stock_movements_item_created` (`menu_item_id`, `created_at`),
    KEY `idx_stock_movements_order` (`order_id`),
    CONSTRAINT `fk_stock_movements_menu_item`
        FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_stock_movements_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT `fk_stock_movements_order`
        FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Të dhëna fillestare (Seed Data)
-- Llogaritë demo:
--   Admin:  admin@sofra.ks  / Admin123!
--   Klient: klient@sofra.ks / Klient123!
-- ============================================================================
INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `phone`, `role`) VALUES
(1, 'Administrator Sofra', 'admin@sofra.ks', '$2y$12$/rbnhTq0RfRBJA3GYlulA.bvNz.yBEaleTQnhTmUFGViQg2xWde/.', '+383 44 100 200', 'admin'),
(2, 'Arbër Krasniqi', 'klient@sofra.ks', '$2y$12$VnFcwiVcQoZCJ.fUNBFmI.LFhu3nqaV5UtmdAogHEZZ/FkFA6UGHm', '+383 49 200 300', 'customer');

INSERT INTO `categories` (`id`, `name`, `type`) VALUES
(1, 'Ushqime Tradicionale', 'ushqim'),
(2, 'Pica', 'ushqim'),
(3, 'Sallata', 'ushqim'),
(4, 'Pije të Ftohta', 'pije'),
(5, 'Pije të Ngrohta', 'pije'),
(6, 'Ëmbëlsira', 'ushqim');

INSERT INTO `menu_items` (`id`, `category_id`, `name`, `description`, `price`, `image_path`, `is_available`, `stock_qty`) VALUES
(1, 1, 'Tavë Kosi Tradicionale', 'Mish qengji i pjekur ngadalë me kos shtëpie dhe erëza aromatike në enë balte.', 7.50, 'tave-kosi.jpg', 1, 18),
(2, 1, 'Flija e Shtëpisë', 'Flija tradicionale me shtresa të pjekura në saç, e shërbyer me djathë të freskët dhe turshi.', 6.00, 'flija-e-shtepise.jpg', 1, 15),
(3, 1, 'Qebapë të Shtëpisë (10 copë)', 'Qebapë të përgatitur me mish viçi të zgjedhur, samun të ngrohtë, qepë dhe kajmak.', 5.50, 'qebape-te-shtepise.jpg', 1, 25),
(4, 1, 'Pleskavicë e Mbushur', 'Pleskavicë e pjekur në skarë qymyri, e mbushur me kaçkavall dhe shoqëruar me patate të pjekura.', 6.80, 'pleskavice-e-mbushur.jpg', 1, 22),
(5, 2, 'Pica Margherita', 'Brumë i freskët i fermentuar 24 orë, salcë domatesh San Marzano, mocarela dhe borzilok.', 5.00, 'pica-margherita.jpg', 1, 30),
(6, 2, 'Pica Sofra Speciale', 'Salcë domatesh, mocarela, suxhuk shtëpie, kërpudha të freskëta dhe speca të pjekur.', 7.20, 'pica-sofra-speciale.jpg', 1, 24),
(7, 2, 'Pica Proshutë & Kërpudha', 'Brumë krokant në furrë druri me salcë domatesh, mocarela, proshutë viçi dhe kërpudha.', 6.50, 'pica-proshute-kerpudha.jpg', 1, 26),
(8, 3, 'Sallatë Shope', 'Domate të freskëta, kastravecë, speca jeshilë, qepë e kuqe dhe djathë i bardhë i grirë.', 3.50, 'sallate-shope.jpg', 1, 25),
(9, 3, 'Sallatë Greke me Ullinj', 'Perime të freskëta të stinës me ullinj Kalamata, djathë feta, rigon dhe vaj ulliri ekstra të virgjër.', 4.20, 'sallate-greke.jpg', 1, 20),
(10, 4, 'Limonadë Shtëpie me Mente', 'Limon i shtrydhur i freskët me gjethe menteje dhe akull.', 2.20, 'limonade-me-mente.jpg', 1, 35),
(11, 4, 'Ujë Natyral / i Gazuar 0.5L', 'Shishe qelqi e ftohur nga burimet malore.', 1.20, 'uje-natyral-gazuar.jpg', 1, 40),
(12, 4, 'Lëng Molle i Freskët', 'Lëng natyral 100% prej mollëve vendore pa sheqer të shtuar.', 2.50, 'leng-molle.jpg', 1, 30),
(13, 5, 'Kafe Ekspres / Makiato', 'Përzierje arabika e pjekur fllad me shkumë të butë qumështi.', 1.50, 'kafe-ekspres-makiato.jpg', 1, 40),
(14, 5, 'Çaj Mali i Ngrohtë', 'Çaj bimor tradicional malor i shërbyer me limon dhe mjaltë.', 1.60, 'caj-mali.jpg', 1, 32),
(15, 6, 'Bakllava me Arra', 'Petë të holla të punuara me dorë, arra të grimcuara dhe sherbet të lehtë.', 3.20, 'bakllava-me-arra.jpg', 1, 20),
(16, 6, 'Trileçe e Freskët', 'Ëmbëlsirë e butë me tre lloje qumështi dhe shtresë karameli shtëpie.', 2.80, 'trilece.jpg', 1, 18);

-- Porosi shembull për llogarinë e klientit demo
INSERT INTO `orders` (`id`, `user_id`, `customer_name`, `phone`, `delivery_address`, `notes`, `total_price`, `status`, `receipt_file`, `created_at`) VALUES
(1, 2, 'Arbër Krasniqi', '+383 49 200 300', 'Rr. Nënë Tereza Nr. 24, Prishtinë', 'Ju lutem shtoni bukë të ngrohtë.', 15.70, 'E dorëzuar', 'porosia_1.txt', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 2, 'Arbër Krasniqi', '+383 49 200 300', 'Rr. Nënë Tereza Nr. 24, Prishtinë', 'Pa qepë në sallatë.', 12.20, 'Në pritje', 'porosia_2.txt', DATE_SUB(NOW(), INTERVAL 1 HOUR));

INSERT INTO `order_items` (`order_id`, `menu_item_id`, `item_name`, `unit_price`, `quantity`, `subtotal`) VALUES
(1, 1, 'Tavë Kosi Tradicionale', 7.50, 1, 7.50),
(1, 3, 'Qebapë të Shtëpisë (10 copë)', 5.50, 1, 5.50),
(1, 11, 'Ujë Natyral / i Gazuar 0.5L', 1.20, 1, 1.20),
(1, 13, 'Kafe Ekspres / Makiato', 1.50, 1, 1.50),
(2, 6, 'Pica Sofra Speciale', 7.20, 1, 7.20),
(2, 8, 'Sallatë Shope', 3.50, 1, 3.50),
(2, 13, 'Kafe Ekspres / Makiato', 1.50, 1, 1.50);

-- ============================================================================
-- STORED PROCEDURES (Procedura të Ruajtura)
-- ============================================================================
DELIMITER //

-- 1. Merr artikujt e disponueshëm të menysë (të gjithë nëse p_category_id = 0)
CREATE PROCEDURE `sp_get_menu_by_category`(IN `p_category_id` INT)
BEGIN
    SELECT
        m.id,
        m.category_id,
        c.name AS category_name,
        c.type AS category_type,
        m.name,
        m.description,
        m.price,
        m.image_path,
        m.is_available,
        m.created_at
    FROM `menu_items` m
    INNER JOIN `categories` c ON c.id = m.category_id
    WHERE m.is_available = 1
      AND (p_category_id = 0 OR m.category_id = p_category_id)
    ORDER BY c.id ASC, m.id ASC;
END //

-- 2. Merr historikun e porosive të një klienti me numrin e artikujve dhe totalin
CREATE PROCEDURE `sp_get_user_orders`(IN `p_user_id` INT)
BEGIN
    SELECT
        o.id,
        o.user_id,
        o.customer_name,
        o.phone,
        o.delivery_address,
        o.notes,
        o.total_price,
        o.status,
        o.receipt_file,
        o.created_at,
        COUNT(oi.id) AS item_count,
        COALESCE(SUM(oi.quantity), 0) AS total_qty
    FROM `orders` o
    LEFT JOIN `order_items` oi ON oi.order_id = o.id
    WHERE o.user_id = p_user_id
    GROUP BY
        o.id, o.user_id, o.customer_name, o.phone,
        o.delivery_address, o.notes, o.total_price,
        o.status, o.receipt_file, o.created_at
    ORDER BY o.created_at DESC, o.id DESC;
END //

-- 3. Përditëson statusin e porosisë në mënyrë të sigurt nga Paneli i Administratorit
CREATE PROCEDURE `sp_update_order_status`(
    IN `p_order_id` INT,
    IN `p_status` VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
)
BEGIN
    UPDATE `orders`
    SET `status` = p_status
    WHERE `id` = p_order_id;
END //

-- ============================================================================
-- TRIGGERS (Këmbëzuesit Automatikë për Historikun e Ndryshimeve)
-- ============================================================================

-- 1. Regjistron ndryshimet e çmimit, emrit ose disponueshmërisë në menu_items
CREATE TRIGGER `trg_menu_items_after_update`
AFTER UPDATE ON `menu_items`
FOR EACH ROW
BEGIN
    IF OLD.price <> NEW.price OR OLD.is_available <> NEW.is_available OR OLD.name <> NEW.name THEN
        INSERT INTO `audit_log` (`table_name`, `record_id`, `action_type`, `old_value`, `new_value`)
        VALUES (
            'menu_items',
            NEW.id,
            'UPDATE',
            CONCAT(
                'Emri: ', OLD.name,
                ' | Çmimi: ', CAST(OLD.price AS CHAR), ' €',
                ' | Disponueshëm: ', IF(OLD.is_available = 1, 'Po', 'Jo')
            ),
            CONCAT(
                'Emri: ', NEW.name,
                ' | Çmimi: ', CAST(NEW.price AS CHAR), ' €',
                ' | Disponueshëm: ', IF(NEW.is_available = 1, 'Po', 'Jo')
            )
        );
    END IF;
END //

-- 2. Regjistron fshirjen e artikujve nga menyja
CREATE TRIGGER `trg_menu_items_after_delete`
AFTER DELETE ON `menu_items`
FOR EACH ROW
BEGIN
    INSERT INTO `audit_log` (`table_name`, `record_id`, `action_type`, `old_value`, `new_value`)
    VALUES (
        'menu_items',
        OLD.id,
        'DELETE',
        CONCAT('Emri: ', OLD.name, ' | Çmimi: ', CAST(OLD.price AS CHAR), ' €'),
        'Artikulli u fshi nga menyja'
    );
END //

-- 3. Regjistron automatikisht çdo ndryshim të statusit të porosisë
CREATE TRIGGER `trg_orders_after_update`
AFTER UPDATE ON `orders`
FOR EACH ROW
BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO `audit_log` (`table_name`, `record_id`, `action_type`, `old_value`, `new_value`)
        VALUES (
            'orders',
            NEW.id,
            'UPDATE_STATUS',
            CAST(OLD.status AS CHAR CHARACTER SET utf8mb4),
            CAST(NEW.status AS CHAR CHARACTER SET utf8mb4)
        );
    END IF;
END //

DELIMITER ;

-- Shembull i një regjistrimi fillestar në historik (si pasojë e dorëzimit të porosisë #1)
INSERT INTO `audit_log` (`table_name`, `record_id`, `action_type`, `old_value`, `new_value`, `changed_at`) VALUES
('orders', 1, 'UPDATE_STATUS', 'Në pritje', 'Në përgatitje', DATE_SUB(NOW(), INTERVAL 47 HOUR)),
('orders', 1, 'UPDATE_STATUS', 'Në përgatitje', 'E dorëzuar', DATE_SUB(NOW(), INTERVAL 46 HOUR));
