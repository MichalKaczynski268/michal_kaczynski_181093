# VolleyShop — Laboratorium 7

CMS sklepu z panelem administratora. Po zalogowaniu można dodawać,
edytować, publikować i usuwać podstrony zapisane w tabeli `page_list`.
Publiczna część strony nadal korzysta z adresów `index.php?idp=alias`.

Wersja projektu: **v1.6**

## Uruchomienie

1. Umieść katalog `lab7` w `htdocs` XAMPP i uruchom Apache oraz MySQL.
2. Zaimportuj do bazy `moja_strona` pliki `sql/schema.sql` i `sql/seed.sql`.
3. Utwórz konta MySQL:

```sql
CREATE USER 'volley_reader'@'localhost' IDENTIFIED BY 'haslo_publiczne';
GRANT SELECT ON moja_strona.* TO 'volley_reader'@'localhost';

CREATE USER 'moja_strona_admin'@'localhost' IDENTIFIED BY 'haslo_admina';
GRANT SELECT, INSERT, UPDATE, DELETE
ON moja_strona.page_list TO 'moja_strona_admin'@'localhost';
```

4. Skopiuj `cfg.example.php` do `cfg.php`, a `admin/cfg_admin.example.php`
   do `admin/cfg_admin.php` i uzupełnij lokalne dane dostępu.
5. Ustaw hasło panelu w `admin/cfg_admin.php`. Hash wygeneruj poleceniem:

```bash
php -r "echo password_hash('twoje-haslo', PASSWORD_DEFAULT);"
```

6. Zainstaluj HTML Purifier:

```bash
composer install
```

7. Sklep: `http://localhost/lab7/index.php`
8. Panel: `http://localhost/lab7/admin/admin.php`

## Jak to działa

- `index.php` — publiczny sklep, menu podstron i odczyt treści z bazy.
- `showpage.php` — wyświetlanie pojedynczej podstrony.
- `admin/admin.php` — logowanie, lista podstron, edycja, dodawanie i usuwanie.
- `cfg.php` — publiczne połączenie PDO tylko do odczytu.
- `admin/cfg_admin.php` — osobne połączenie PDO z prawami
  `SELECT`, `INSERT`, `UPDATE`, `DELETE` tylko do `page_list`.
- `sql/schema.sql` — schemat tabeli `page_list`.
- `sql/seed.sql` — kopia danych wyeksportowana przed testami.

Publiczna część używa konta z prawem `SELECT`. Panel korzysta
z osobnego konta MySQL, które ma uprawnienia wyłącznie do tabeli
`page_list`. Pliki konfiguracyjne są w `.gitignore`; w repozytorium
są tylko pliki `*.example.php` bez haseł i danych dostępu.

## Logowanie i bezpieczeństwo

Hasło panelu jest zapisane jako skrót `password_hash()` z
`PASSWORD_DEFAULT` i sprawdzane przez `password_verify()`.
Po poprawnym logowaniu sesja jest regenerowana przez
`session_regenerate_id()` i ustawiana jest flaga
`$_SESSION['admin_zalogowany']`.

Każdy POST wymaga tokenu CSRF. Token jest tworzony przez
`bin2hex(random_bytes(32))`, zapisywany w sesji i sprawdzany przez
`hash_equals()`. Brak lub błędny token daje kod `403` i nie zmienia danych.

Zapytania SQL używają `prepare()` i parametrów PDO, więc nie ma
bezpośredniego wstawiania danych z formularza do zapytania.
Treść HTML jest oczyszczana przez HTML Purifier. Skrypty, atrybuty
zdarzeń i adresy `javascript:` są blokowane.

## Pseudokod zapisu

```text
Sesja → sprawdzenie flagi admin_zalogowany
Brak flagi → 403, brak zmian w bazie

POST → sprawdzenie tokenu CSRF
Brak lub błąd tokenu → 403, brak zmian w bazie

Walidacja danych z formularza
Błąd → 400, brak zmian w bazie

Operacja na glowna (usunięcie lub wyłączenie) → 409

Oczyszczenie treści HTML Purifierem

Dodawanie:
- powtórzony alias → 409
- INSERT przez prepare() i execute()

Edycja:
- brak rekordu → 404
- UPDATE przez prepare() i execute() z WHERE id = :id

Usuwanie:
- brak rekordu → 404
- DELETE przez prepare() i execute() z WHERE id = :id

Sukces → przekierowanie 303 → exit
```

Uprawnienia są sprawdzane w dwóch miejscach: przed operacją sprawdzam
sesję i token CSRF, a samo konto MySQL używane przez panel ma prawa
tylko do tabeli `page_list`.

## Testy

Środowisko: Apache/XAMPP, MySQL, Chrome i DevTools.
Wyniki sprawdzałem w panelu Network oraz w phpMyAdmin.

| Próba | Oczekiwany wynik | Rzeczywisty wynik |
|---|---|---|
| Panel bez logowania | Formularz logowania, brak listy i edytora | Zgodne |
| POST bez logowania | 403, brak zmian w bazie | Zgodne |
| Złe hasło | Formularz i komunikat, brak flagi sesji | Zgodne |
| Poprawne logowanie | Zmiana `PHPSESSID`, panel dostępny | Zgodne |
| Wylogowanie | Zapis zablokowany, wybór produktu w `lab4.php` zostaje | Zgodne |
| Dodanie i publikacja | Zmiana menu, dostępność adresu publicznego | Zgodne |
| Powtórzony alias | 409, brak nowego rekordu | Zgodne |
| Edycja | POST 303, GET 200, `id` i alias bez zmian | Zgodne |
| Zapis bez zmian | Sukces | Zgodne |
| Usuwanie | GET i Anuluj nie usuwają, potwierdzony POST usuwa rekord | Zgodne |
| Strona główna | Usunięcie lub wyłączenie `glowna` daje 409 | Zgodne |
| Walidacja | Pusty tytuł, `id=0`, tablica, zły alias → 400 | Zgodne |
| Nieistniejące id | 404, brak zmian w bazie | Zgodne |
| CSRF | Brak lub zmieniony token → 403 | Zgodne |
| Treść HTML | Skrypt, `onclick` i zamknięcie `textarea` nie działają | Zgodne |
| Stare funkcje | Polskie znaki, trzy filmy, AJAX i katalog z sesją działają | Zgodne |
| Awaria połączenia | Zły port w `cfg_admin.php` → 500, sklep nadal działa | Zgodne |
| Przywrócenie portu | Panel znowu działa | Zgodne |
| Uprawnienia konta | Tylko `SELECT`, `INSERT`, `UPDATE`, `DELETE` na `page_list` | Zgodne |

Po testach przywróciłem poprawny port MySQL w `admin/cfg_admin.php`.
Szczegóły błędu połączenia trafiają do logu PHP, a przeglądarka widzi
tylko kod `500` bez technicznych informacji.

## Repozytorium

Projekt znajduje się w publicznym repozytorium GitHub:

https://github.com/MichalKaczynski268/michal_kaczynski_181093

W repozytorium są kod, zasoby, pliki SQL, przykładowe konfiguracje,
`composer.json`, `composer.lock` oraz `README.md`. Katalog `vendor/`
oraz pliki `cfg.php` i `admin/cfg_admin.php` nie są commitowane.