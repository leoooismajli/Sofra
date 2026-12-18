# Restorant "Sofra" — Aplikacion Ueb për Porosi Ushqimesh dhe Pijesh

## 1. Përshkrimi i Projektit

**Restorant "Sofra"** është një aplikacion ueb i plotë, i pastër dhe i lehtë për t'u kuptuar, i ndërtuar me **PHP 8.x (vanilla)**, **MySQL / MariaDB (përmes PDO)**, **HTML5** dhe **CSS3**. Aplikacioni u mundëson klientëve të shfletojnë menynë sipas kategorive (*Ushqime Tradicionale*, *Pica*, *Sallata*, *Pije të Ftohta*, *Pije të Ngrohta*, *Ëmbëlsira*), të shtojnë artikuj në shportë, të kryejnë porosi dhe të shkarkojnë faturat e tyre tekstuale (`.txt`).

Paneli i administratorit ofron menaxhimin e plotë të menysë (përfshirë ngarkimin e sigurt të fotografive), trajtimin e porosive përmes Stored Procedures në MySQL, përditësimin e njoftimit ditor dhe shikimin e historikut automatik të ndryshimeve të regjistruar nga MySQL Triggers.

---

## 2. Udhëzimet e Instalimit (XAMPP / Laragon / WAMP)

1. **Kopjoni skedarët e projektit:**
   - Për **XAMPP**, vendosni dosjen `Restaurant` brenda `C:\xampp\htdocs\Restaurant`.
   - Për **Laragon**, vendoseni brenda `C:\laragon\www\Restaurant`.
   - Për **WAMP**, vendoseni brenda `C:\wamp64\www\Restaurant`.

2. **Nisni shërbimet:**
   - Hapni panelin e XAMPP (ose Laragon/WAMP) dhe nisni **Apache** dhe **MySQL**.

3. **Importoni bazën e të dhënave (`database.sql`):**
   - Hapni **phpMyAdmin** (`http://localhost/phpmyadmin`).
   - Klikoni **Import** (ose **SQL**), zgjidhni skedarin `database.sql` nga dosja e projektit dhe ekzekutojeni.
   - Skripti `database.sql` krijon automatikisht bazën e të dhënave `sofra_db`, të gjitha tabelat, 3 **Stored Procedures**, 3 **MySQL Triggers** dhe të dhënat fillestare (seed data).

4. **Kontrolloni konfigurimin e lidhjes (`config/db.php`):**
   - Hapni `config/db.php` dhe verifikoni parametrat sipas serverit tuaj lokal (parazgjedhur për XAMPP):
     - `DB_HOST`: `localhost`
     - `DB_NAME`: `sofra_db`
     - `DB_USER`: `root`
     - `DB_PASS`: `''` (bosh në XAMPP)

5. **Hapni aplikacionin në shfletues:**
   - Vizitoni `http://localhost/Restaurant/index.php`.

6. **Llogaritë Demo për testim:**
   - **Klient:** `klient@sofra.ks` / Fjalëkalimi: `Klient123!`
   - **Administrator:** `admin@sofra.ks` / Fjalëkalimi: `Admin123!`

---

## 3. Struktura e Dosjeve

```text
Restaurant/
├── database.sql                  # Skema e DB, 3 Stored Procedures, 3 Triggers dhe të dhënat demo
├── README.md                     # Dokumentacioni i projektit në Shqip
├── index.php                     # Ballina (statusi Hapur/Mbyllur, njoftimi ditor, pjata të veçuara, orari)
├── menu.php                      # Menyja dinamike sipas kategorive (Stored Procedure) dhe kërkimi
├── cart.php                      # Shporta e blerjeve ($_SESSION['cart'])
├── checkout.php                  # Përfundimi i porosisë (transaksion PDO, cookie i enkriptuar, faturë .txt)
├── my_orders.php                 # Historiku i porosive të klientit (Stored Procedure)
├── download_receipt.php          # Shikimi dhe shkarkimi i faturës .txt me kontroll pronësie
├── login.php                     # Kyçja me CSRF, session_regenerate_id dhe cookie "Mbaj mend"
├── register.php                  # Regjistrimi i klientit të ri me filtra të avancuar
├── logout.php                    # Çkyçja dhe fshirja e plotë e sesionit
├── config/
│   ├── config.php                # Konstantet e aplikacionit, çelësi sekret, limitet dhe BASE_URL
│   └── db.php                    # Lidhja PDO me MySQL (ATTR_EMULATE_PREPARES => false)
├── includes/
│   ├── init.php                  # Inicializimi i sesionit të sigurt, timezone dhe moduleve
│   ├── error_handler.php         # Custom error & exception handlers, OrderException, UploadException
│   ├── crypto.php                # Enkriptim/Dekriptim AES-256-CBC (random_bytes + HMAC + Base64)
│   ├── validators.php            # Filtrat standardë dhe të avancuar të PHP-së
│   ├── functions.php             # Funksionet ndihmëse (XSS, CSRF, shporta, orari, skedarët)
│   ├── header.php                # Pjesa e sipërme HTML5 dhe njoftimet flash
│   ├── nav.php                   # Navigimi dinamik sipas rolit dhe faqes aktive
│   └── footer.php                # Pjesa e poshtme e përbashkët
├── admin/
│   ├── dashboard.php             # Paneli Admin (statistika dhe redaktimi i data/njoftime.txt)
│   ├── manage_menu.php           # CRUD i menysë dhe ngarkimi i fotove në uploads/menu/
│   ├── manage_orders.php         # Menaxhimi i porosive përmes sp_update_order_status
│   └── audit_log.php             # Historiku automatik i ndryshimeve (lexon audit_log)
├── assets/
│   ├── css/
│   │   └── style.css             # Stili responsiv CSS3
│   └── img/
│       └── placeholder.svg       # Imazhi default kur një pjatë nuk ka foto
├── data/
│   └── njoftime.txt              # Teksti i njoftimit ditor të restorantit
├── logs/
│   ├── app_errors.log            # Regjistri i gabimeve dhe exceptions
│   └── orders.log                # Regjistri një-rreshtor për çdo porosi
├── receipts/
│   ├── porosia_1.txt             # Faturë shembull #1
│   └── porosia_2.txt             # Faturë shembull #2
└── uploads/
    └── menu/                     # Fotot e ngarkuara të artikujve të menysë
```

---

## 4. Ku ndodhet secila veçori e kërkuar (Feature Map)

### Tabela Përmbledhëse

| # | Veçoria Teknike | Skedarët Kryesorë | Funksionet / Procedurat / Variablat |
|---|---|---|---|
| 1 | **PHP Include & File Handling (Lexim)** | `includes/init.php`, `includes/header.php`, `includes/functions.php`, `index.php`, `admin/dashboard.php`, `data/njoftime.txt` | `require_once`, `include`, `readDailyNotice()`, `saveDailyNotice()`, `file_exists()`, `fopen()`, `fgets()`, `fclose()` |
| 2 | **Vargje Shumëdimensionale & Data/Ora** | `includes/functions.php`, `includes/init.php`, `index.php`, `menu.php`, `checkout.php` | `$menuByCategory`, `$_SESSION['cart']`, `$orariJavor`, `getWeeklySchedule()`, `isRestaurantOpen()`, `getEstimatedDeliveryTime()`, `formatAlbanianDateTime()`, `date_default_timezone_set()`, `DateTime`, `strtotime()` |
| 3 | **File Create-Write & File Upload** | `includes/functions.php`, `checkout.php`, `download_receipt.php`, `admin/manage_menu.php` | `createOrderReceipt()`, `appendOrderLog()`, `handleMenuImageUpload()`, `fopen()`, `fwrite()`, `finfo_open()`, `getimagesize()`, `uniqid()`, `move_uploaded_file()` |
| 4 | **MySQL Stored Procedures** | `database.sql`, `menu.php`, `index.php`, `my_orders.php`, `admin/manage_orders.php` | `sp_get_menu_by_category`, `sp_get_user_orders`, `sp_update_order_status`, `$pdo->prepare('CALL ...')`, `$stmt->closeCursor()` |
| 5 | **MySQL Triggers & Historiku Automatik** | `database.sql`, `admin/audit_log.php` | Tabela `audit_log`, `trg_menu_items_after_update`, `trg_menu_items_after_delete`, `trg_orders_after_update` |
| 6 | **Cookies & Enkriptim/Dekriptim** | `config/config.php`, `includes/crypto.php`, `includes/functions.php`, `login.php`, `checkout.php` | `APP_SECRET_KEY`, `encryptData()`, `decryptData()`, `AES-256-CBC`, `random_bytes()`, `setEncryptedCookie()`, `getEncryptedCookie()`, cookie `remember_email` & `last_delivery_info` |
| 7 | **Sesione & Mbrojtje nga SQL Injection** | `includes/init.php`, `config/db.php`, `login.php`, `logout.php`, të gjitha faqet me DB | `session_start()`, `session_regenerate_id(true)`, `session_destroy()`, `PDO::ATTR_EMULATE_PREPARES => false`, `$pdo->prepare()` |
| 8 | **PHP Filters & Advanced Filters** | `includes/validators.php`, `register.php`, `login.php`, `checkout.php`, `admin/manage_menu.php` | `filter_input()`, `filter_var()`, `filter_input_array()`, `FILTER_VALIDATE_EMAIL`, `FILTER_VALIDATE_INT`, `FILTER_VALIDATE_FLOAT`, `FILTER_SANITIZE_SPECIAL_CHARS`, `FILTER_VALIDATE_REGEXP`, `FILTER_FLAG_STRIP_LOW`, `min_range`/`max_range` |
| 9 | **Error Handling & Exception Handling** | `includes/error_handler.php`, `checkout.php`, `admin/manage_menu.php` | `set_error_handler()`, `set_exception_handler()`, `sofraErrorHandler()`, `sofraExceptionHandler()`, `OrderException`, `UploadException`, `try / catch / finally`, `logs/app_errors.log` |
| 10 | **Navigimi Dinamik (Dynamic Menus)** | `includes/nav.php`, `menu.php` | `$navItems`, `$currentPage` me `basename($_SERVER['PHP_SELF'])`, `getCartCount()`, kategori dinamike nga tabela `categories` |

---

### Shpjegimi i Detajuar i Secilës Veçori

1. **PHP Include & PHP File Handling (`includes/init.php`, `includes/header.php`, `includes/functions.php`, `data/njoftime.txt`):**
   - Çdo faqe përfshin `includes/init.php`, `includes/header.php`, `includes/nav.php` dhe `includes/footer.php` përmes `require_once` dhe `include` për modularitet të pastër.
   - Funksioni `readDailyNotice()` në `includes/functions.php` kontrollon me `file_exists()` ekzistencën e `data/njoftime.txt`, e hap me `fopen(..., 'r')`, e lexon rresht pas rreshti me `fgets()` dhe e mbyll me `fclose()` për ta shfaqur në `index.php`. Administratori mund ta përditësojë këtë skedar nga `admin/dashboard.php` përmes `saveDailyNotice()`.

2. **PHP Multidimensional Arrays, Date dhe Time (`includes/functions.php`, `index.php`, `menu.php`, `checkout.php`):**
   - `$menuByCategory[$categoryName][]` në `menu.php` dhe `index.php` grupon pjatat dhe pijet sipas kategorisë; `$_SESSION['cart'][$itemId]` ruan të dhënat e shportës si varg shumëdimensional; `$orariJavor` në `getWeeklySchedule()` mban orarin e hapjes dhe mbylljes për çdo ditë të javës.
   - `date_default_timezone_set(APP_TIMEZONE)` cakton zonën kohore në `includes/init.php`, ndërsa `isRestaurantOpen()`, `formatCurrentAlbanianDateTime()`, `formatAlbanianDateTime()` dhe `getEstimatedDeliveryTime(35)` përdorin `date()`, `DateTime` dhe `strtotime()` për statusin **Hapur tani / Mbyllur**, kohën e dërgesës (+35 minuta) dhe datat në shqip.

3. **PHP File Create-Write & PHP File Upload (`includes/functions.php`, `checkout.php`, `download_receipt.php`, `admin/manage_menu.php`):**
   - Kur klienti konfirmon porosinë në `checkout.php`, `createOrderReceipt()` krijon faturën `receipts/porosia_<id>.txt` me `fopen(..., 'w')`, `fwrite()` dhe `fclose()`, ndërsa `appendOrderLog()` shton një rresht përmbledhës në `logs/orders.log`. Klienti mund t'i shohë ose shkarkojë faturat në `my_orders.php` përmes `download_receipt.php` (me kontroll pronësie).
   - Në `admin/manage_menu.php`, `handleMenuImageUpload()` validon prapashtesën (`jpg`, `jpeg`, `png`, `webp`), madhësinë (maks. 2 MB), llojin real MIME përmes `finfo_open()` dhe `getimagesize()`, dhe e ruan foton me emër unik (`uniqid()`) në `uploads/menu/`. Në mungesë të fotos shfaqet `assets/img/placeholder.svg`.

4. **PHP Stored Procedures (`database.sql`, `menu.php`, `index.php`, `my_orders.php`, `admin/manage_orders.php`):**
   - `database.sql` definon `sp_get_menu_by_category(p_category_id)`, `sp_get_user_orders(p_user_id)` dhe `sp_update_order_status(p_order_id, p_status)`.
   - Të tre procedurat thirren nga PHP me prepared statements (`$pdo->prepare('CALL ...')`) dhe mbyllin kursorin në bllokun `finally` përmes `$stmt->closeCursor()`.

5. **MySQL Triggers & Historiku Automatik (`database.sql`, `admin/audit_log.php`):**
   - Tabela `audit_log` mbushet automatikisht nga tre triggers: `trg_menu_items_after_update` (ndryshimet e çmimit, emrit ose disponueshmërisë), `trg_menu_items_after_delete` (fshirja e artikujve) dhe `trg_orders_after_update` (ndryshimet e statusit të porosisë).
   - Faqja vetëm-lexim `admin/audit_log.php` shfaq të gjitha këto regjistrime automatike në një tabelë me filtrim sipas tabelës burimore.

6. **PHP Cookies, Enkriptim dhe Dekriptim (`config/config.php`, `includes/crypto.php`, `includes/functions.php`, `login.php`, `checkout.php`):**
   - `includes/crypto.php` implementon `encryptData()` dhe `decryptData()` duke përdorur `openssl_encrypt()` / `openssl_decrypt()` me algoritmin `AES-256-CBC`, IV të rastësishëm me `random_bytes()`, nënshkrim HMAC-SHA256 dhe kodim Base64, me çelësin `APP_SECRET_KEY` në `config/config.php`.
   - Cookie i enkriptuar `remember_email` ruan email-in për opsionin *"Mbaj mend"* në `login.php`, ndërsa cookie `last_delivery_info` ruan të dhënat e fundit të dërgesës në `checkout.php` (me `httponly` dhe `samesite => 'Lax'`).

7. **PHP Sessions & Parandalimi i SQL Injection (`includes/init.php`, `config/db.php`, `login.php`, `logout.php`):**
   - `includes/init.php` nis sesionin me `session.use_strict_mode`, `httponly` dhe `samesite => 'Lax'`, inicializon `$_SESSION['cart']` dhe `$_SESSION['csrf_token']`. `login.php` thërret `session_regenerate_id(true)`, ndërsa `logout.php` pastron dhe shkatërron sesionin me `session_destroy()`.
   - `config/db.php` konfiguron PDO me `PDO::ATTR_EMULATE_PREPARES => false` dhe `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`; çdo query në të gjithë aplikacionin ekzekutohet me prepared statements dhe parametra të lidhur.

8. **PHP Filters & Advanced Filters (`includes/validators.php`, `register.php`, `login.php`, `checkout.php`, `admin/manage_menu.php`):**
   - `includes/validators.php` përdor `filter_input()`, `filter_var()` dhe `filter_input_array()` me filtrat standardë (`FILTER_VALIDATE_EMAIL`, `FILTER_VALIDATE_INT`, `FILTER_VALIDATE_FLOAT`, `FILTER_SANITIZE_SPECIAL_CHARS`) dhe filtrat e avancuar (`min_range`/`max_range` 1–50 për sasinë dhe 0.50–500.00 për çmimin, `FILTER_VALIDATE_REGEXP` për emrat shqip dhe telefonin `+383...`/`044...`/`049...`, si dhe `FILTER_FLAG_STRIP_LOW`).

9. **PHP Error Handling & Exception Handling (`includes/error_handler.php`, `checkout.php`, `admin/manage_menu.php`):**
   - `includes/error_handler.php` regjistron `sofraErrorHandler()` (`set_error_handler()`), `sofraExceptionHandler()` (`set_exception_handler()`) dhe `sofraShutdownHandler()` për të ruajtur çdo gabim me datë, skedar dhe rresht në `logs/app_errors.log`, duke shfaqur faqe miqësore gabimi në shqip.
   - Klasat e personalizuara `OrderException` dhe `UploadException` përdoren me `try / catch / finally` rreth transaksioneve të porosive në `checkout.php` dhe ngarkimit të fotove në `admin/manage_menu.php`.

10. **Navigimi Dinamik (`includes/nav.php`, `menu.php`):**
    - `includes/nav.php` ndërton menynë e navigimit nga vargu `$navItems` sipas rolit (`all`, `guest`, `customer`, `admin`), dallon faqen aktive përmes `basename($_SERVER['PHP_SELF'])` dhe shfaq në kohë reale numrin e artikujve në shportë (`Shporta (N)`).
    - `menu.php` ngarkon dinamikisht kategoritë nga tabela `categories` e MySQL-së për shiritin e filtrimit.
