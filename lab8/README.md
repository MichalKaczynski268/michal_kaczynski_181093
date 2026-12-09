# VolleyShop — Laboratorium 8 (v1.7)

CMS sklepu z kontaktem i resetem hasła. Etap obecny: poczta testowa,
PHPMailer i wspólna funkcja SMTP. Kontakt i reset hasła nie są jeszcze wdrożone.

## Uruchomienie

1. Skopiuj projekt do `htdocs/lab8`, uruchom Apache i MySQL w XAMPP.
2. Zainstaluj zależności: `composer install` (lub `composer require phpmailer/phpmailer`,
   jeśli `vendor/` nie istnieje).
3. Skopiuj `cfg.example.php` do `cfg.php`, `cfg_mail.example.php` do `cfg_mail.php`
   i `admin/cfg_admin.example.php` do `admin/cfg_admin.php`, a potem uzupełnij dane lokalne.
4. Odtwórz bazę ze skryptów w `sql/` w phpMyAdmin.
5. Uruchom Mailpit w osobnym terminalu:
   `mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025`
6. Wiadomości wyświetlisz pod `http://127.0.0.1:8025`.
   Używaj wyłącznie fikcyjnych adresów, np. `kontakt@sklep.test`.
   Przekazywanie poczty na zewnątrz jest wyłączone.

## Konfiguracja poczty

`cfg_mail.php` zawiera adres nadawcy, odbiorcę kontaktu, host i port SMTP
oraz bazowy adres aplikacji. Plik jest wykluczony z Git;
w repozytorium znajduje się tylko `cfg_mail.example.php`.

## Wspólna funkcja SMTP

`WyslijMailSmtp()` w `contact.php` używa PHPMailer przez autoloader Composera.
Łączy się z `127.0.0.1:1025` bez logowania i bez szyfrowania,
wysyła tekst w UTF-8. Zwraca `true` po przyjęciu poczty przez SMTP albo `false`
przy błędzie, który trafia do logu bez treści wiadomości.
Funkcja będzie używana przez formularz kontaktowy i reset hasła.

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

## Testy (Zadanie 1)

Środowisko: Apache/XAMPP, Mailpit, przeglądarka.

| Próba | Oczekiwane | Rzeczywiste |
|---|---|---|
| Wywołanie `WyslijMailSmtp()` z polskimi znakami | `true`, jedna wiadomość w Mailpit, poprawne znaki | Zgodne |
| Odczyt podstron i panel admina w lab8 przed zmianami | Działa jak w lab7 | Zgodne |

Plik testowy użyty do próby SMTP został usunięty.

## Ograniczenia etapu

Formularz kontaktowy, tabela `admin_accounts` i reset hasła zostaną
opisane i przetestowane po wdrożeniu w kolejnych krokach.
![alt text](image.png)