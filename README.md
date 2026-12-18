# Restorant "Sofra" — Aplikacion Ueb për Porosi Ushqimesh dhe Pijesh

## 1. Përshkrimi i Projektit

**Restorant "Sofra"** është një aplikacion ueb i plotë i ndërtuar me **PHP 8.2 (vanilla)**, **MySQL / MariaDB (përmes PDO)**, **HTML5** dhe **CSS3**. Klientët mund të shfletojnë menynë sipas kategorive (*Ushqime Tradicionale*, *Pica*, *Sallata*, *Pije të Ftohta*, *Pije të Ngrohta*, *Ëmbëlsira*), të kërkojnë artikuj, të menaxhojnë shportën, të kryejnë porosi dhe të shikojnë/shkarkojnë faturat tekstuale (`.txt`).

Paneli i administratorit ofron statistika, redaktimin e njoftimit ditor (`data/njoftime.txt`), menaxhimin e plotë të menysë me ngarkim të sigurt të fotove, përditësimin e statusit të porosive përmes Stored Procedures dhe shikimin e historikut automatik të ndryshimeve (`audit_log`) të mbushur nga MySQL Triggers.

- **URL Live (Railway):** https://sofra-production-afca4f46.up.railway.app
- **Ambienti lokal (XAMPP):** PHP 8.x + Apache + MariaDB/MySQL (`http://localhost/Sofra/index.php`)
- **Ambienti në produksion (Railway):** `php:8.2-apache` (`pdo_mysql`, `mod_rewrite`, port dinamik `${PORT:-80}` i rutuar në `8080`) + **MySQL `9.7.4`** (`mysql.railway.internal`, volumi `mysql-volume`, skema `railway`)

---

## 2. Struktura e Dosjeve (Skedarët e Gjurmuar në Git)

```text
Sofra/
├── .dockerignore                 # Përjashton .git, database.sql, .env*, README.md, logs/*.log, porosia_3.txt nga imazhi Docker
├── .env.example                  # Shembull i variablave të mjedisit (pa vlera sekrete)
├── .gitattributes                # Normalizim automatik i fundit të rreshtave në LF
├── .gitignore                    # Përjashton .env, .vscode/, *.log, ngarkimet dhe faturat e gjeneruara runtime
├── Dockerfile                    # Imazhi php:8.2-apache, pdo_mysql, mod_rewrite, sofra.ini, sofra.conf, port dinamik
├── README.md                     # Dokumentacioni i projektit dhe udhëzuesi i deployment-it në Railway
├── database.sql                  # Burimi i vetëm i skemës DB, 3 Stored Procedures, 3 Triggers dhe të dhënave demo
├── index.php                     # Ballina (statusi Hapur/Mbyllur, njoftimi ditor, pjata të veçuara, orari javor)
├── menu.php                      # Menyja dinamike sipas kategorive (Stored Procedure) dhe kërkimi me fjalë kyçe
├── cart.php                      # Shporta e blerjeve ($_SESSION['cart']) — shtim, përditësim, heqje, zbrazje
├── checkout.php                  # Përfundimi i porosisë (transaksion PDO, cookie i enkriptuar, faturë .txt, log)
├── my_orders.php                 # Historiku i porosive të klientit (Stored Procedure) dhe lidhjet e faturave
├── download_receipt.php          # Shikimi/shkarkimi i faturës .txt me kontroll pronësie dhe basename()
├── login.php                     # Kyçja me password_verify(), CSRF, session_regenerate_id dhe cookie "Mbaj mend"
├── register.php                  # Regjistrimi i klientit të ri me filtra të avancuar dhe password_hash(BCRYPT)
├── logout.php                    # Çkyçja, pastrimi i sesionit, skadimi i cookie-t dhe session_destroy()
├── admin/
│   ├── audit_log.php             # Pamje vetëm-lexim e tabelës audit_log me filtrim sipas tabelës
│   ├── dashboard.php             # Statistikat e sistemit, porositë e fundit dhe redaktimi i data/njoftime.txt
│   ├── manage_menu.php           # CRUD i menysë dhe ngarkimi i fotove në uploads/menu/
│   └── manage_orders.php         # Filtrimi i porosive dhe ndryshimi i statusit përmes sp_update_order_status
├── assets/
│   ├── css/
│   │   └── style.css             # Stili responsiv CSS3
│   └── img/
│       └── placeholder.svg       # Imazhi parazgjedhur kur një artikull nuk ka foto
├── config/
│   ├── config.php                # Konstantet, APP_SECRET_KEY (nga env me fallback lokal), limitet dhe detectBaseUrl()
│   └── db.php                    # Helper envValue(), variablat DB_*/MYSQL* dhe lidhja singleton PDO
├── data/
│   ├── .htaccess                 # Require all denied (Apache 2.4)
│   └── njoftime.txt              # Teksti i njoftimit ditor të restorantit
├── includes/
│   ├── crypto.php                # Enkriptim/Dekriptim AES-256-CBC + HMAC-SHA256 + Base64
│   ├── error_handler.php         # OrderException, UploadException dhe trajtuesit globalë të gabimeve/përjashtimeve
│   ├── footer.php                # Pjesa e poshtme e përbashkët (orari ditor, kontakti, koha aktuale)
│   ├── functions.php             # XSS, CSRF, auth/RBAC, cookie të enkriptuara, shporta, orari dhe puna me skedarë
│   ├── header.php                # Struktura HTML5, CSS dhe shfaqja e flash messages
│   ├── init.php                  # Bootstrap qendror (konfigurim, error handlers, timezone, sesion, PDO, module)
│   ├── nav.php                   # Navigimi dinamik sipas rolit dhe faqes aktive
│   └── validators.php            # Filtrat standardë dhe të avancuar të PHP-së
├── logs/
│   ├── .gitkeep                  # Mban dosjen logs/ në Git
│   └── .htaccess                 # Require all denied (Apache 2.4)
├── receipts/
│   ├── .gitkeep                  # Mban dosjen receipts/ në Git
│   ├── .htaccess                 # Require all denied (Apache 2.4)
│   ├── porosia_1.txt             # Faturë shembull #1 (për porosinë seed #1)
│   └── porosia_2.txt             # Faturë shembull #2 (për porosinë seed #2)
└── uploads/
    └── menu/
        ├── .gitkeep              # Mban dosjen uploads/menu/ në Git
        └── .htaccess             # Bllokon ekzekutimin e skripteve php/phtml/php3/php4/php5/phar
```

*Skedarë runtime të injoruar nga `.gitignore` (nuk futen në Git):* `logs/app_errors.log`, `logs/orders.log`, `receipts/porosia_3.txt`, fotot e ngarkuara në `uploads/menu/*`, `.env`, `.vscode/`.

---

## 3. Arkitektura & Rrjedha e Kërkesave

### Zinxhiri i Bootstrap-it (`includes/init.php`)
Çdo faqe ekzekuton `require_once __DIR__ . '/includes/init.php'` (ose `../includes/init.php` në `admin/`):
1. `config/config.php` — cakton `ROOT_PATH`, `APP_NAME`, `APP_TIMEZONE` (`Europe/Belgrade`), `APP_SECRET_KEY` (nga env me fallback lokal), rrugët e dosjeve, limitet e upload-it dhe `BASE_URL` përmes `detectBaseUrl()`.
2. `includes/error_handler.php` — thërret `registerErrorHandlers()` (`display_errors=0`, `log_errors=0`, `error_reporting(E_ALL)`), regjistron `sofraErrorHandler`, `sofraExceptionHandler` dhe `sofraShutdownHandler`.
3. `date_default_timezone_set(APP_TIMEZONE)` dhe inicializimi i sesionit (`use_strict_mode=1`, `use_only_cookies=1`, `httponly=true`, `samesite=Lax`), plus `$_SESSION['cart']` dhe `$_SESSION['csrf_token']`.
4. `config/db.php` — lexon variablat `DB_*` / `MYSQL*` përmes `envValue()` dhe krijon lidhjen globale `$pdo = getDBConnection()`.
5. `includes/crypto.php`, `includes/validators.php`, `includes/functions.php`.

### Përmbledhje e Rrugëve (Routes)

| Rruga | Metodat | Qasja | Operacionet Kryesore (DB / Skedarë / Sesion) |
|---|---|---|---|
| `index.php` | `GET` | Publike | `readDailyNotice()` (`data/njoftime.txt`), `CALL sp_get_menu_by_category(0)`, orari javor |
| `menu.php` | `GET` | Publike | `SELECT` nga `categories`, `CALL sp_get_menu_by_category(?)`, filtrim PHP me `q` |
| `cart.php` | `GET`, `POST` | Publike | `POST` (`csrf`, `add`/`update`/`remove`/`clear`) mbi `$_SESSION['cart']` dhe `SELECT` nga `menu_items` |
| `checkout.php` | `GET`, `POST` | `requireLogin()` | Lexon cookie `last_delivery_info`; transaksion PDO (`orders`, `order_items`), `createOrderReceipt()`, `appendOrderLog()`, ruan cookie të enkriptuar |
| `my_orders.php` | `GET` | `requireLogin()` | `CALL sp_get_user_orders(?)`, `SELECT` nga `order_items` |
| `download_receipt.php` | `GET` | `requireLogin()` + pronësi/admin | `SELECT` nga `orders`, lexim nga `receipts/<basename>` (`view` ose `download`) |
| `login.php` | `GET`, `POST` | Vizitor (ridrejton nëse i kyçur) | Lexon cookie `remember_email`, `password_verify()`, `session_regenerate_id(true)`, vendos/fshin `remember_email` |
| `register.php` | `GET`, `POST` | Vizitor (ridrejton nëse i kyçur) | Kontroll email unik, `password_hash(PASSWORD_BCRYPT)`, `INSERT` në `users` (`customer`) |
| `logout.php` | `GET` | Publike | Pastron `$_SESSION`, skadon cookie-n e sesionit, `session_destroy()` |
| `admin/dashboard.php` | `GET`, `POST` | `requireAdmin()` | Statistika (`orders`, `menu_items`, `audit_log`), `saveDailyNotice()` në `data/njoftime.txt` |
| `admin/manage_menu.php` | `GET`, `POST` | `requireAdmin()` | `save`/`toggle`/`delete` në `menu_items`, `handleMenuImageUpload()`/`deleteMenuImage()` në `uploads/menu/` |
| `admin/manage_orders.php` | `GET`, `POST` | `requireAdmin()` | Filtrim sipas `status`, `CALL sp_update_order_status(?, ?)` (aktivizon trigger-in e auditimit) |
| `admin/audit_log.php` | `GET` | `requireAdmin()` | Pamje vetëm-lexim e `audit_log` me filtrim `?table=orders\|menu_items` |

---

## 4. Harta e Veçorive Teknike (Feature Map)

| # | Veçoria Teknike | Skedarët Kryesorë | Funksionet / Procedurat / Variablat |
|---|---|---|---|
| 1 | **PHP Include & File Handling (Lexim/Shkrim)** | `includes/init.php`, `includes/header.php`, `includes/functions.php`, `index.php`, `admin/dashboard.php`, `data/njoftime.txt` | `require_once`, `include`, `readDailyNotice()`, `saveDailyNotice()`, `file_exists()`, `fopen()`, `fgets()`, `fwrite()`, `fclose()` |
| 2 | **Vargje Shumëdimensionale & Data/Ora** | `includes/functions.php`, `includes/init.php`, `index.php`, `menu.php`, `checkout.php` | `$menuByCategory`, `$_SESSION['cart']`, `$orariJavor`, `getWeeklySchedule()`, `isRestaurantOpen()`, `getEstimatedDeliveryTime()`, `formatAlbanianDateTime()`, `formatCurrentAlbanianDateTime()`, `date_default_timezone_set()`, `DateTime`, `strtotime()` |
| 3 | **File Create-Write, Download & Upload** | `includes/functions.php`, `checkout.php`, `download_receipt.php`, `admin/manage_menu.php` | `createOrderReceipt()`, `appendOrderLog()`, `handleMenuImageUpload()`, `deleteMenuImage()`, `getMenuImageUrl()`, `finfo_open()`, `finfo_file()`, `getimagesize()`, `uniqid()`, `move_uploaded_file()`, `fread()` |
| 4 | **MySQL Stored Procedures** | `database.sql`, `index.php`, `menu.php`, `my_orders.php`, `admin/manage_orders.php` | `sp_get_menu_by_category`, `sp_get_user_orders`, `sp_update_order_status`, `$pdo->prepare('CALL ...')`, `$stmt->closeCursor()` |
| 5 | **MySQL Triggers & Audit Log** | `database.sql`, `admin/audit_log.php` | Tabela `audit_log`, `trg_menu_items_after_update`, `trg_menu_items_after_delete`, `trg_orders_after_update` |
| 6 | **Cookies & Enkriptim/Dekriptim** | `config/config.php`, `includes/crypto.php`, `includes/functions.php`, `login.php`, `checkout.php` | `APP_SECRET_KEY`, `SOFRA_CIPHER_METHOD` (`AES-256-CBC`), `getCryptoBinaryKey()`, `encryptData()`, `decryptData()`, `random_bytes()`, `hash_hmac()`, `hash_equals()`, `setEncryptedCookie()`, `getEncryptedCookie()`, `deleteAppCookie()`, cookie `remember_email` & `last_delivery_info` |
| 7 | **Sesione, Auth/RBAC & SQLi Protection** | `includes/init.php`, `includes/functions.php`, `config/db.php`, `login.php`, `register.php`, `logout.php` | `session_start()`, `session_regenerate_id(true)`, `session_destroy()`, `password_hash()`, `password_verify()`, `requireLogin()`, `requireAdmin()`, `PDO::ATTR_EMULATE_PREPARES => false`, `$pdo->prepare()` |
| 8 | **PHP Filters, XSS & CSRF** | `includes/validators.php`, `includes/functions.php`, faqet me formularë | `filter_input()`, `filter_var()`, `filter_input_array()`, `FILTER_VALIDATE_EMAIL`, `FILTER_VALIDATE_INT`, `FILTER_VALIDATE_FLOAT`, `FILTER_SANITIZE_SPECIAL_CHARS`, `FILTER_VALIDATE_REGEXP`, `FILTER_FLAG_STRIP_LOW`, `min_range`/`max_range`, `e()`, `csrfField()`, `verifyCsrfToken()`, `requireValidCsrf()` |
| 9 | **Error & Exception Handling** | `includes/error_handler.php`, `checkout.php`, `admin/manage_menu.php` | `set_error_handler()`, `set_exception_handler()`, `register_shutdown_function()`, `sofraErrorHandler()`, `sofraExceptionHandler()`, `sofraShutdownHandler()`, `logAppError()`, `renderFriendlyErrorPage()`, `OrderException`, `UploadException`, `try / catch / finally` |
| 10 | **Navigimi Dinamik** | `includes/nav.php`, `menu.php` | `$navItems`, `$currentPage` (`basename($_SERVER['PHP_SELF'])`), `getCartCount()`, kategori dinamike nga `categories` |

---

## 5. Skema e Bazës së të Dhënave (`database.sql`)

Të gjitha tabelat përdorin `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`.

### Tabelat & Çelësat e Huaj (6 tabela)
| Tabela | Rreshta Seed | Detajet Kryesore & Lidhjet (FK) |
|---|---:|---|
| `users` | 2 | `id` PK, `email` UNIQUE (`uk_users_email`), `password_hash` (bcrypt `$2y$12$`), `role` `ENUM('customer', 'admin')` |
| `categories` | 6 | `id` PK, `name`, `type` `ENUM('ushqim', 'pije')` |
| `menu_items` | 16 | `id` PK, `category_id` FK -> `categories.id` (`ON UPDATE CASCADE ON DELETE RESTRICT`), `price DECIMAL(10,2)`, `image_path` (seed: `NULL`), `is_available` (`1`) |
| `orders` | 2 | `id` PK, `user_id` FK -> `users.id` (`ON UPDATE CASCADE ON DELETE CASCADE`), `status` `ENUM('Në pritje', 'Në përgatitje', 'E dorëzuar', 'E anuluar')`, `receipt_file` |
| `order_items` | 7 | `id` PK, `order_id` FK -> `orders.id` (`ON UPDATE CASCADE ON DELETE CASCADE`), `menu_item_id` FK -> `menu_items.id` (`ON UPDATE CASCADE ON DELETE SET NULL`) |
| `audit_log` | 2 | `id` PK, indeks `idx_audit_table_record (table_name, record_id)`, pa FK (plotësohet nga triggers) |

### Stored Procedures (3)
- `sp_get_menu_by_category(IN p_category_id INT)` — kthen artikujt e disponueshëm (`is_available = 1`) me emrin dhe tipin e kategorisë (`0` = të gjitha kategoritë).
- `sp_get_user_orders(IN p_user_id INT)` — kthen porositë e një klienti me `COUNT(oi.id) AS item_count` dhe `COALESCE(SUM(oi.quantity), 0) AS total_qty` (përputhet me `ONLY_FULL_GROUP_BY`).
- `sp_update_order_status(IN p_order_id INT, IN p_status VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci)` — përditëson `orders.status` dhe aktivizon `trg_orders_after_update`.

### Triggers (3)
- `trg_menu_items_after_update` (`AFTER UPDATE ON menu_items`) — shton rresht `UPDATE` në `audit_log` kur ndryshon `price`, `is_available` ose `name`.
- `trg_menu_items_after_delete` (`AFTER DELETE ON menu_items`) — shton rresht `DELETE` në `audit_log`.
- `trg_orders_after_update` (`AFTER UPDATE ON orders`) — shton rresht `UPDATE_STATUS` në `audit_log` kur ndryshon `status`.

### Shënime për të Dhënat Seed
- Llogaritë demo në `database.sql` (`admin@sofra.ks` dhe `klient@sofra.ks`) janë **llogari shembull për testim akademik**; kredencialet demo shfaqen në `login.php` dhe në komentet e `database.sql` (nuk ripërsëriten në këtë README).
- **Enkriptim në seed data:** Asnjë rresht në `database.sql` nuk përmban tekst të enkriptuar me `APP_SECRET_KEY`. Fjalëkalimet në `users.password_hash` janë hash-e bcrypt (`$2y$12$`), prandaj ndërrimi i `APP_SECRET_KEY` në Railway nuk prish asnjë të dhënë në databazë (invalidon vetëm cookie-t ekzistuese të shfletuesit `remember_email` / `last_delivery_info`).

---

## 6. Instalimi Lokal (XAMPP)

1. Kopjoni projektin te `C:\xampp\htdocs\Sofra`.
2. Nisni **Apache** dhe **MySQL** nga paneli i XAMPP.
3. Hapni `http://localhost/phpmyadmin`, zgjidhni **Import**, ngarkoni `database.sql` dhe ekzekutojeni (krijon automatikisht `sofra_db`, 6 tabela, 3 Stored Procedures, 3 Triggers dhe të dhënat demo).
4. Konfigurimi i lidhjes (`config/db.php`) përdor automatikisht parazgjedhjet e XAMPP kur variablat e mjedisit nuk janë vendosur:
   - `DB_HOST`: `localhost`
   - `DB_PORT`: `3306`
   - `DB_NAME`: `sofra_db`
   - `DB_USER`: `root`
   - `DB_PASS`: `''` (bosh)
   - `DB_CHARSET`: `utf8mb4`
5. `config/config.php` lexon `APP_SECRET_KEY` nga mjedisi (`getenv`, pastaj `$_ENV`/`$_SERVER`) dhe ruan një vlerë fallback vetëm për zhvillimin lokal në XAMPP. Për produksion vendosni gjithmonë `APP_SECRET_KEY` në variablat e mjedisit (shihni `.env.example`).
6. Hapni aplikacionin te `http://localhost/Sofra/index.php`.

---

## 7. Udhëzuesi i Deployment-it në Railway

### Arkitektura e Shërbimeve
- **Shërbimi ueb `Sofra`:** Ndërtohet nga `Dockerfile` (`php:8.2-apache`, shton vetëm `pdo_mysql`, aktivizon `mod_rewrite`, shkruan `sofra.ini` me `upload_max_filesize=8M`, `post_max_size=10M`, `date.timezone=Europe/Belgrade`, `expose_php=Off`, vendos `chown -R www-data:www-data` mbi `data`, `logs`, `receipts`, `uploads`, bllokon `/config` dhe `/includes` në `sofra.conf`, dhe dëgjon në `${PORT:-80}`). Domeni publik është rutuar në portin `8080`.
- **Shërbimi `MySQL`:** `MySQL 9.7.4 Community Server - GPL`, host i brendshëm `mysql.railway.internal`, volumi persistent `mysql-volume`, skema parazgjedhur `railway`.

### Variablat e Mjedisit në Shërbimin `Sofra`
Vendosni vetëm emrat/referencat e mëposhtme në panelin *Variables* të shërbimit `Sofra` (shihni edhe `.env.example`):
- **Referencuar nga shërbimi `MySQL`:** `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD`
- **Sekreti i aplikacionit:** `APP_SECRET_KEY` (gjeneroni një vlerë të gjatë e unike për produksion)
- **Opsionale (mbishkruajnë `MYSQL*`):** `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_CHARSET`
  - *Shënim:* `envValue()` për `DB_PASS` ka `allowEmpty: true`, prandaj mos e caktoni `DB_PASS` bosh nëse dëshironi të përdoret `MYSQLPASSWORD`.

### Importimi i Sigurt i `database.sql` në Railway
`database.sql` mbetet burimi i vetëm në Git (mos krijoni `sofra_railway.sql` brenda repos).

1. Kopjoni `database.sql` në një skedar të përkohshëm **jashtë** repos (p.sh. `Desktop\sofra_railway.sql`).
2. Në atë kopje të përkohshme, hiqni rreshtat **8–12** (`CREATE DATABASE IF NOT EXISTS \`sofra_db\` ...;` dhe `USE \`sofra_db\`;`) që objektet të krijohen brenda skemës `railway`.
3. Aktivizoni përkohësisht **Public Access (TCP Proxy)** në shërbimin `MySQL` në Railway dhe merrni `<PUBLIC_PROXY_HOST>` dhe `<PUBLIC_PROXY_PORT>`.
4. Lidhuni dhe importoni përmes **MySQL Shell (`mysqlsh` 8.4+)** — mos përdorni `mysql.exe` të XAMPP-it, sepse klienti MariaDB i XAMPP-it dështon ndaj MySQL `9.7.4` me `ERROR 1045: Plugin caching_sha2_password could not be loaded`:
   ```powershell
   & "C:\Program Files\MySQL\MySQL Shell 8.4\bin\mysqlsh.exe" --sqlc -h <PUBLIC_PROXY_HOST> -P <PUBLIC_PROXY_PORT> -u root -p -D railway
   ```
   Brenda sesionit SQL:
   ```sql
   source C:/path/to/temp/sofra_railway.sql;
   SHOW TABLES;
   SHOW PROCEDURE STATUS WHERE Db = DATABASE();
   SHOW TRIGGERS;
   ```
   Konfirmoni **6 tabela**, **3 stored procedures** dhe **3 triggers**.
5. Fshini kopjen e përkohshme `sofra_railway.sql` nga disku dhe, nëse nuk ju nevojitet më, çaktivizoni **Public Access** në shërbimin `MySQL` (shërbimi `Sofra` përdor rrjetin e brendshëm `mysql.railway.internal`).

### Shënime Operative
- **Sistemi i skedarëve ephemeral në `Sofra`:** `mysql-volume` përdor volumin e vetëm të përfshirë në plan, prandaj shkrimet runtime në kontejnerin `Sofra` (`logs/`, faturat e reja në `receipts/`, fotot e ngarkuara në `uploads/menu/` dhe ndryshimet runtime te `data/njoftime.txt`) fshihen në çdo redeploy. Skedarët e ruajtur në Git (`data/njoftime.txt`, `receipts/porosia_1.txt`, `receipts/porosia_2.txt`) ruhen.
- **Collation (`utf8mb4_0900_ai_ci` vs `utf8mb4_unicode_ci`):** Në Railway `MySQL 9.7.4`, `Database Collation` dhe `collation_connection` janë `utf8mb4_0900_ai_ci`, ndërsa tabelat dhe parametri `p_status` i `sp_update_order_status` përdorin `utf8mb4_unicode_ci`. `trg_menu_items_after_update` dhe `trg_menu_items_after_delete` përdorin `CAST(... AS CHAR)` pa `COLLATE utf8mb4_unicode_ci` brenda `CONCAT()`; testoni përditësimin dhe fshirjen e artikujve të menysë nëse ndryshoni logjikën e triggers.
- **Zona kohore (PHP vs MySQL):** PHP përdor `Europe/Belgrade` (`orders.created_at` në `checkout.php` dërgohet me `date()`), ndërsa `CURRENT_TIMESTAMP` në MySQL (`audit_log.changed_at`) përdor zonën kohore të serverit (UTC në Railway si parazgjedhje), duke krijuar diferencë 1–2 orë ndërmjet tyre.

---

## 8. Siguria & Kufizimet e Njohura

**Çfarë mbrohet aktualisht:**
- Qasje direkte HTTP e bllokuar (`403 Forbidden`) për `config/`, `includes/` (`Dockerfile` / `sofra.conf`), `data/`, `logs/`, `receipts/` (`.htaccess` Apache 2.4) dhe bllokim ekzekutimi PHP në `uploads/menu/.htaccess`.
- Prepared statements reale (`PDO::ATTR_EMULATE_PREPARES => false`), validim me PHP Filters, dalje e koduar me `e()` (`htmlspecialchars`), token CSRF (`hash_equals`) në çdo `POST`, `password_hash`/`password_verify` me bcrypt, `session_regenerate_id(true)`, cookie të enkriptuara `AES-256-CBC` + `HMAC-SHA256`, kontroll pronësie dhe `basename()` në `download_receipt.php`, `display_errors=0` dhe `expose_php=Off`.

**Kufizime të verifikuara (të pranueshme për projekt universitar, të rëndësishme për produksion të plotë):**
- Cookie-t e sesionit (`includes/init.php`) dhe cookie-t e enkriptuara (`includes/functions.php`) nuk vendosin flag-un `secure => true` kur trafiku vjen përmes proxy-t HTTPS të Railway.
- `login.php` shfaq publikisht kredencialet e llogarive demo; nuk ka kufizim të tentativave të kyçjes (rate limiting) dhe gjatësia minimale e fjalëkalimit në `register.php` është 6 karaktere.
- `includes/error_handler.php` çaktivizon `log_errors=0` dhe regjistron vetëm në `logs/app_errors.log` (ephemeral në Railway, nuk del në stdout/stderr).
- Mungojnë header-at shtesë të sigurisë HTTP (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `CSP`, `HSTS`).
- `logout.php` ekzekutohet me `GET` pa token CSRF.
- `requireValidCsrf()` në `includes/functions.php` pranon `HTTP_REFERER` me path që fillon me `/` kur `BASE_URL === ''` (duhet të bllokohen path-et `//`).
- Në `cart.php`, një sasi jo-numerike si `"abc"` konvertohet në `(int) 0` dhe e heq artikullin në vend që të kthejë gabim validimi.
- Në `data/njoftime.txt` përmendet dërgesa falas mbi `10 €`, ndërsa `checkout.php` e shfaq dërgesën falas për çdo shumë.
- `finfo_close()` në `includes/functions.php` është i vjetëruar (*deprecated*) në PHP 8.5 (XAMPP lokal), por funksionon pa paralajmërime në PHP 8.2 (Railway).
- Skedarët `.txt` të faturave nuk rigjenerohen kur ndryshon statusi i porosisë nga paneli i administratorit.

---

## 9. Lista e Shpejtë e Kontrollit (Smoke Test Checklist)

1. **Faqet publike (`200 OK`, pa gabime PHP/SQL):** `/`, `/menu.php`, `/login.php`.
2. **Rrugët e mbrojtura (`403 Forbidden`):** `/config/db.php`, `/includes/init.php`, `/data/njoftime.txt`, `/logs/`, `/logs/.htaccess`, `/receipts/porosia_1.txt`, `/uploads/menu/.htaccess`.
3. **Autentikimi & sesioni:** kyçje/çkyçje e klientit dhe administratorit, opsioni *"Mbaj mend"* (`remember_email`).
4. **Porositë & faturat:** shtim në shportë, `checkout.php` (krijon `orders`, `order_items`, faturë `.txt`, `logs/orders.log`), shikim/shkarkim nga `my_orders.php` dhe `download_receipt.php`.
5. **Paneli admin & objektet MySQL:** ndryshim statusi në `admin/manage_orders.php` (thërret `sp_update_order_status` dhe `trg_orders_after_update`), ndryshim çmimi/disponueshmërie në `admin/manage_menu.php` (aktivizon `trg_menu_items_after_update`) dhe verifikim në `admin/audit_log.php`.
