# Restorant "Sofra"

Aplikacion ueb për porosi online ushqimesh dhe pijesh ku klientët shfletojnë menynë, menaxhojnë shportën, përfundojnë porosinë dhe shkarkojnë faturat `.txt`. Paneli i administratorit mundëson menaxhimin e menysë dhe porosive, përditësimin e njoftimit ditor dhe ndjekjen e historikut të ndryshimeve.

- **Live demo:** https://sofra-production-afca4f46.up.railway.app
- **Teknologjitë:** PHP 8.2, Apache, MySQL / MariaDB, HTML5, CSS3

## Veçoritë kryesore

- Shfletim i menysë sipas kategorive dhe kërkim i artikujve.
- Shportë blerjesh, përfundim porosie dhe statusi hapur/mbyllur i restorantit.
- Llogari klienti me historik të porosive dhe shikim/shkarkim të faturave `.txt`.
- Panel administratori për menaxhimin e menysë (me fotografi), porosive dhe njoftimit ditor.
- Regjistrim automatik i ndryshimeve në menynë dhe statuset e porosive.

## Ekzekutimi lokal (XAMPP)

1. Kopjoni projektin në `C:\xampp\htdocs\Sofra`.
2. Nisni **Apache** dhe **MySQL** nga paneli i XAMPP.
3. Importoni `database.sql` përmes `http://localhost/phpmyadmin`.
4. Hapni `http://localhost/Sofra` në shfletues.

## Publikimi

Projekti publikohet në Railway përmes `Dockerfile` dhe shërbimit **MySQL** të Railway. Emrat e variablave të mjedisit të nevojshëm listohen në [`.env.example`](.env.example).
