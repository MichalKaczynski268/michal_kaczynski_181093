# VolleyShop — Laboratorium 8 (v1.7)

CMS sklepu z formularzem kontaktowym, logowaniem administratora z bazy
i resetem hasła przez e-mail. Poczta jest testowa (Mailpit), wysyłka przez PHPMailer.

## Uruchomienie

1. Skopiuj projekt do `htdocs/lab8`, uruchom Apache i MySQL w XAMPP.
2. Zainstaluj zależności: `composer install` (lub `composer require phpmailer/phpmailer`,
   jeśli `vendor/` nie istnieje).
3. Skopiuj `cfg.example.php` do `cfg.php`, `cfg_mail.example.php` do `cfg_mail.php`,
   `cfg_auth.example.php` do `cfg_auth.php` oraz `admin/cfg_admin.example.php`
   do `admin/cfg_admin.php`, a potem uzupełnij dane lokalne.
4. Odtwórz bazę ze skryptów w `sql/` w phpMyAdmin (w tym `sql/08_admin.sql`).
5. Uruchom Mailpit w osobnym terminalu:
   `mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025`
6. Wiadomości wyświetlisz pod `http://127.0.0.1:8025`.
   Używaj wyłącznie fikcyjnych adresów, np. `kontakt@sklep.test`.
   Przekazywanie poczty na zewnątrz jest wyłączone.

## Konfiguracja

Pliki `cfg.php`, `cfg_mail.php`, `cfg_auth.php` i `admin/cfg_admin.php` zawierają dane
lokalne i są wykluczone z Git. W repozytorium są tylko pliki `*.example.php`.

- `cfg_mail.php`: adres nadawcy, odbiorca kontaktu, host i port SMTP oraz bazowy adres aplikacji.
- `cfg_auth.php`: połączenie PDO konta `lab8_auth`, które ma wyłącznie uprawnienia
  `SELECT` i `UPDATE` do tabeli `admin_accounts`.
- `admin/cfg_admin.php`: połączenie PDO używane przez edycję podstron.

## Wspólna funkcja SMTP

`WyslijMailSmtp()` w `contact.php` używa PHPMailer przez autoloader Composera.
Łączy się z `127.0.0.1:1025` bez logowania i bez szyfrowania,
wysyła tekst w UTF-8. Zwraca `true` po przyjęciu poczty przez SMTP albo `false`
przy błędzie, który trafia do logu bez treści wiadomości.
Używają jej formularz kontaktowy i reset hasła.

## Logowanie administratora

Dane konta są w tabeli `admin_accounts` (login, e-mail, `password_hash`,
pola resetu, `session_version`). Panel `admin/admin.php` sprawdza hasło przez
`password_verify()` na oddzielnym połączeniu PDO (`cfg_auth.php`).
W sesji zapisywana jest wersja `session_version`. Jej zwiększenie w bazie
unieważnia wszystkie wcześniejsze sesje administratora.

## Przebieg kontaktu i resetu hasła

### Zasady wspólne
- Każdy POST sprawdza token CSRF z sesji. Brak lub błąd: 403.
- Po poprawnym POST: przekierowanie 303, potwierdzenie po GET.
- Limit: jedna poprawna próba na 30 sekund w sesji,
  osobno dla kontaktu i prośby o link. Zbyt wczesna próba: 429.
- Zapytania SQL używają parametrów PDO.

### Kontakt
1. GET pokazuje formularz (`email`, `temat`, `tresc`, token CSRF).
2. POST: CSRF (403), limit (429), walidacja po przycięciu:
   e-mail przez `FILTER_VALIDATE_EMAIL`, temat 3–120 znaków, treść 10–2000 znaków,
   tablice odrzucane. Błąd: 400 i ponowne wyświetlenie wartości przez `htmlspecialchars()`.
3. `From` i `To` z konfiguracji, adres klienta tylko w `Reply-To`,
   stały temat w nagłówku, temat klienta w treści.
4. Sukces: 303 i potwierdzenie po GET. Awaria SMTP: 503 i ogólny komunikat.

### Prośba o link do resetu
1. GET pokazuje formularz z adresem e-mail.
2. POST: CSRF (403), poprawność adresu (400), limit (429).
3. Dalej zawsze 303 i ten sam komunikat, także dla nieznanego adresu i awarii SMTP;
   błąd SMTP trafia tylko do logu.
4. Dla znalezionego konta: kod `bin2hex(random_bytes(32))`, w bazie tylko skrót SHA-256
   i termin 15 minut (UTC). Nowa prośba zastępuje poprzedni kod.
5. Link `reset_hasla.php?token=KOD` jest wysyłany tylko na e-mail konta.
   Hasło nie jest wysyłane.

### Ustawienie nowego hasła
1. GET z ważnym kodem pokazuje dwa pola hasła i nie zużywa linku
   (`Cache-Control: no-store`, `Referrer-Policy: no-referrer`).
2. POST bez parametrów w adresie: CSRF (403), format kodu (64 znaki szesnastkowe),
   zgodność haseł, długość 12 znaków lub więcej i najwyżej 72 bajty. Błąd: 400.
3. Jeden `UPDATE` zapisuje `password_hash()`, zeruje pola resetu i zwiększa
   `session_version`. `WHERE` wymaga zgodnego skrótu kodu i terminu po `UTC_TIMESTAMP()`.
4. Sukces tylko przy jednym zmienionym wierszu: 303 do logowania.
   Kod niepoprawny, zużyty lub wygasły: 400.

## Testy

Środowisko: Apache/XAMPP, Mailpit, phpMyAdmin, przeglądarka.

### Zadanie 1 — poczta

| Próba | Oczekiwane | Rzeczywiste |
|---|---|---|
| Wywołanie `WyslijMailSmtp()` z polskimi znakami | `true`, jedna wiadomość w Mailpit, poprawne znaki | Zgodne |
| Odczyt podstron i panel admina w lab8 przed zmianami | Działa jak w lab7 | Zgodne |

### Zadanie 2 — kontakt

| Próba | Oczekiwane | Rzeczywiste |
|---|---|---|
| Poprawny formularz | 303, wiadomość w Mailpit, potwierdzenie | Zgodne |
| Nieprawidłowe dane | 400, wartości zachowane w formularzu | Zgodne |
| Druga wiadomość w ciągu 30 s | 429 | Zgodne |
| Wyłączony Mailpit (awaria SMTP) | 503, ogólny komunikat | Zgodne |

![Formularz kontaktowy](image.png)

### Zadanie 3 — logowanie z bazy

| Próba | Oczekiwane | Rzeczywiste |
|---|---|---|
| Logowanie poprawnym hasłem | Dostęp do panelu | Zgodne |
| Logowanie błędnym hasłem | Odmowa, brak dostępu do panelu | Zgodne |
| Edycja i zapis podstrony po zalogowaniu | Zmiana zapisana w bazie | Zgodne |
| Zwiększenie `session_version` w bazie, odświeżenie panelu | Wylogowanie, formularz logowania | Zgodne |

### Zadanie 4 — reset hasła

| Próba | Oczekiwane | Rzeczywiste |
|---|---|---|
| Prośba dla istniejącego adresu | Ogólny komunikat, wiadomość w Mailpit, skrót kodu i termin w bazie | Zgodne |
| Prośba dla nieistniejącego adresu | Ten sam komunikat, brak wiadomości | Zgodne |
| Nieprawidłowy adres e-mail | 400 | Zgodne |
| Dwie prośby w ciągu 30 s | 429 | Zgodne |
| Link z wiadomości | Formularz nowego hasła | Zgodne |
| Hasła różne lub krótsze niż 12 znaków | 400, ponowny formularz | Zgodne |
| Zmiana hasła | 303 do logowania, pola resetu `NULL`, `session_version` +1, logowanie nowym hasłem | Zgodne |
| Ponowne użycie linku | 400, „Link jest nieprawidłowy lub wygasł.” | Zgodne |
| Wygasły link (termin ustawiony godzinę wstecz) | 400, „Link jest nieprawidłowy lub wygasł.” | Zgodne |