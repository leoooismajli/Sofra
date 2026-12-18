# Restorant "Sofra"

Aplikacion ueb për porosi ushqimesh dhe pijesh, i ndërtuar me **PHP 8.2 (vanilla)**, **Apache**, **MySQL (PDO)**, **HTML5** dhe **CSS3**. Klientët shfletojnë menynë, menaxhojnë shportën, kryejnë porosi dhe shkarkojnë faturat `.txt`, ndërsa administratorët menaxhojnë menynë, porositë, njoftimin ditor dhe historikun automatik (`audit_log`).

- **Live (Railway):** https://sofra-production-afca4f46.up.railway.app
- **Teknologjitë:** PHP 8.2, Apache, MySQL / MariaDB (lokal: XAMPP; produksion: Railway Docker + MySQL)

## Struktura e projektit

```text
Sofra/
├── index.php, menu.php, cart.php, checkout.php
├── my_orders.php, download_receipt.php
├── login.php, register.php, logout.php
├── admin/          # dashboard.php, manage_menu.php, manage_orders.php, audit_log.php
├── config/         # config.php, db.php
├── includes/       # init.php, functions.php, crypto.php, validators.php, error_handler.php, header.php, nav.php, footer.php
├── assets/         # css/style.css, img/placeholder.svg
├── data/           # njoftime.txt (njoftimi ditor)
├── logs/           # regjistra runtime (injorohen në Git)
├── receipts/       # faturat .txt (porosia_1.txt, porosia_2.txt)
├── uploads/menu/   # fotot e ngarkuara të menysë
├── database.sql    # skema DB, stored procedures, triggers dhe seed data
└── Dockerfile, .dockerignore, .env.example
```

Skedarët `.htaccess` (Apache 2.4) dhe konfigurimi në `Dockerfile` bllokojnë qasjen direkte HTTP në `config/`, `includes/`, `data/`, `logs/`, `receipts/` dhe ekzekutimin e PHP-së në `uploads/menu/`.

## Harta e funksionaliteteve

| Funksionaliteti | Skedarët | Simbolet / objektet kryesore |
|---|---|---|
| PHP Includes | `includes/init.php`, `includes/header.php`, `includes/nav.php`, `includes/footer.php` | `require_once`, `include` |
| Lexim / shkrim skedarësh | `includes/functions.php`, `admin/dashboard.php`, `checkout.php`, `download_receipt.php` | `readDailyNotice()`, `saveDailyNotice()`, `createOrderReceipt()`, `appendOrderLog()`, `fopen()`, `fgets()`, `fwrite()`, `fread()` |
| Vargje shumëdimensionale | `menu.php`, `index.php`, `includes/functions.php` | `$menuByCategory`, `$_SESSION['cart']`, `$orariJavor` |
| Data & ora (`Europe/Belgrade`) | `config/config.php`, `includes/init.php`, `includes/functions.php` | `APP_TIMEZONE`, `date_default_timezone_set()`, `isRestaurantOpen()`, `getEstimatedDeliveryTime()`, `formatAlbanianDateTime()` |
| Ngarkim i fotove | `admin/manage_menu.php`, `includes/functions.php` | `handleMenuImageUpload()`, `deleteMenuImage()`, `getMenuImageUrl()`, `finfo_file()`, `getimagesize()` |
| Stored Procedures | `database.sql`, `index.php`, `menu.php`, `my_orders.php`, `admin/manage_orders.php` | `sp_get_menu_by_category`, `sp_get_user_orders`, `sp_update_order_status`, `closeCursor()` |
| Triggers & audit log | `database.sql`, `admin/audit_log.php` | `audit_log`, `trg_menu_items_after_update`, `trg_menu_items_after_delete`, `trg_orders_after_update` |
| Cookies | `includes/functions.php`, `login.php`, `checkout.php` | `setEncryptedCookie()`, `getEncryptedCookie()`, `deleteAppCookie()`, `remember_email`, `last_delivery_info` |
| Enkriptim / dekriptim | `config/config.php`, `includes/crypto.php` | `APP_SECRET_KEY`, `SOFRA_CIPHER_METHOD` (`AES-256-CBC`), `encryptData()`, `decryptData()`, `random_bytes()`, `hash_hmac()` |
| Sesione, Auth & RBAC | `includes/init.php`, `includes/functions.php`, `login.php`, `register.php`, `logout.php` | `session_start()`, `session_regenerate_id()`, `session_destroy()`, `password_hash()`, `password_verify()`, `requireLogin()`, `requireAdmin()` |
| Prepared statements | `config/db.php` | `PDO::ATTR_EMULATE_PREPARES => false`, `$pdo->prepare()` |
| Validim, XSS & CSRF | `includes/validators.php`, `includes/functions.php` | `filter_input()`, `filter_var()`, `filter_input_array()`, `FILTER_VALIDATE_EMAIL`, `FILTER_VALIDATE_INT`, `FILTER_VALIDATE_FLOAT`, `FILTER_VALIDATE_REGEXP`, `e()`, `csrfField()`, `requireValidCsrf()` |
| Error & exception handling | `includes/error_handler.php`, `checkout.php`, `admin/manage_menu.php` | `sofraErrorHandler()`, `sofraExceptionHandler()`, `sofraShutdownHandler()`, `OrderException`, `UploadException`, `try / catch / finally` |
| Navigimi dinamik | `includes/nav.php`, `menu.php` | `$navItems`, `basename($_SERVER['PHP_SELF'])`, `getCartCount()`, tabela `categories` |

## Baza e të dhënave (`database.sql`)

**Tabelat (6):**
- `users` — llogaritë e klientëve dhe administratorëve (fjalëkalimet ruhen si hash bcrypt).
- `categories` — kategoritë e ushqimeve dhe pijeve.
- `menu_items` — artikujt e menysë, çmimet, fotot dhe disponueshmëria.
- `orders` — porositë, të dhënat e dërgesës, totali, statusi dhe skedari i faturës.
- `order_items` — artikujt dhe nëntotalet për çdo porosi.
- `audit_log` — historiku automatik i ndryshimeve i mbushur nga triggers.

**Stored Procedures (3):**
- `sp_get_menu_by_category(p_category_id)` — kthen artikujt e disponueshëm (`0` = të gjitha kategoritë).
- `sp_get_user_orders(p_user_id)` — kthen porositë e një klienti me numrin e artikujve dhe sasinë totale.
- `sp_update_order_status(p_order_id, p_status)` — përditëson statusin e porosisë.

**Triggers (3):**
- `trg_menu_items_after_update` — regjistron ndryshimet e emrit, çmimit ose disponueshmërisë në `audit_log`.
- `trg_menu_items_after_delete` — regjistron fshirjen e artikujve nga menyja në `audit_log`.
- `trg_orders_after_update` — regjistron çdo ndryshim të statusit të porosisë në `audit_log`.

`database.sql` krijon edhe llogari demo të gatshme (klient dhe administrator) për testim akademik; kredencialet përkatëse referencohen në `login.php`.

## Ekzekutimi lokal (XAMPP)

1. Vendoseni projektin në `C:\xampp\htdocs\Sofra`.
2. Nisni **Apache** dhe **MySQL** nga paneli i XAMPP.
3. Importoni `database.sql` përmes `http://localhost/phpmyadmin` (krijon `sofra_db` dhe të dhënat fillestare).
4. Hapni `http://localhost/Sofra` në shfletues.

`config/config.php` dhe `config/db.php` ofrojnë vlera parazgjedhur për XAMPP lokal, të cilat mbishkruhen nga variablat e mjedisit në produksion.

## Publikimi në Railway

- Shërbimi ueb ekzekutohet me `Dockerfile` (`php:8.2-apache`, `pdo_mysql`, `mod_rewrite`, port dinamik) i lidhur me shërbimin **MySQL** të Railway.
- Emrat e variablave të mjedisit të nevojshëm listohen te [`.env.example`](.env.example).
- Për importimin e databazës, krijoni një kopje të përkohshme të `database.sql` **jashtë** repos, hiqni rreshtat 8–12 (`CREATE DATABASE` / `USE sofra_db;`) dhe importojeni në databazën `railway` përmes **MySQL Shell (`mysqlsh`)** ose **MySQL Workbench** (pastaj fshijeni kopjen).
- Klienti MariaDB i integruar në XAMPP dështon me `caching_sha2_password` ndaj serverëve më të rinj MySQL, prandaj përdorni `mysqlsh` ose Workbench.
- Ngarkimet në `uploads/menu/`, regjistrat në `logs/` dhe faturat e reja në `receipts/` brenda kontejnerit ueb janë të përkohshme dhe rivendosen në redeploy, ndërsa databaza MySQL ruhet.
