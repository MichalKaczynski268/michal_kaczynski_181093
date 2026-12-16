# VolleyShop - lab9 (v1.8)

Projekt: sklep z CMS, katalogiem, formularzem kontaktowym i resetem hasła administratora.
Wersja stanu wyjściowego: v1.7 (po zmianach: v1.8).

## Uruchomienie

1. Skopiuj `lab8` do `htdocs/lab9`, uruchom Apache i MySQL w XAMPP.
2. Utwórz odrębną kopię bazy z danymi testowymi, zachowaj tabele `page_list` i `admin_accounts`.
3. Skopiuj pliki `*.example.php` do lokalnych konfiguracji i uzupełnij dane PDO oraz adres aplikacji dla poczty.
4. Uruchom Mailpit: `mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025` (interfejs: http://127.0.0.1:8025).
5. Zainstaluj zależności: `composer install`.

Lokalne konfiguracje, logi i kopie bazy z danymi są w `.gitignore`. W repozytorium nie ma haseł, skrótów haseł, kodów ani linków resetujących.

## Próby przed i po zmianach

Kody HTTP sprawdzano w panelu Sieć, wiadomości w Mailpit. Próby przed zmianami (v1.7): 12.12.2026. Próby po zmianach (v1.8): z tych samych danych testowych.

| # | Próba | Kroki | Oczekiwany wynik | Wynik przed (v1.7) | Wynik po (v1.8) | Różnica |
|---|-------|-------|------------------|--------------------|-----------------|---------|
| 1 | Widoki i katalog | Strona główna, Filmy, nieznany alias, AJAX do `status.php`, filtr w `lab4.php`, odświeżenie | Strony, style i AJAX działają; nieznany alias 404; katalog filtruje i zapamiętuje wybór | Zgodnie z oczekiwaniem | Zgodnie z oczekiwaniem | brak |
| 2 | Edycja i dostęp do CMS | Zapis szkicu, sprawdzenie menu, publikacja, wylogowanie, ten sam adres edycji | Szkic poza menu do publikacji; po publikacji w menu; po wylogowaniu brak formularza | Zgodnie z oczekiwaniem | Zgodnie z oczekiwaniem | brak |
| 3 | Kontakt i poczta | Poprawny POST, odświeżenie potwierdzenia, wyłączony Mailpit i ponowna wysyłka po limicie, ponowne włączenie Mailpit | POST 303 i potwierdzenie; 1 nowa wiadomość; odświeżenie bez nowej wiadomości; przy wyłączonym Mailpit 503 | Zgodnie z oczekiwaniem (303, 1 wiadomość, brak ponowienia, 503) | Zgodnie z oczekiwaniem (303, 1 wiadomość, brak ponowienia, 503) | brak |
| 4 | Reset hasła i sesja | Profil 1: logowanie i wybór w katalogu; profil 2: reset przez link z Mailpit; ponowne użycie linku; logowanie nowym hasłem; odświeżenie profilu 1 | Użyty link 400; nowe hasło działa; profil 1 traci dostęp do panelu, wybór w katalogu zostaje | Zgodnie z oczekiwaniem | Zgodnie z oczekiwaniem | brak |
| 5 | Błąd danych przy edycji | Zalogowany: `admin.php?widok=edytuj&id=0` | 400 i brak zmian w bazie | Zgodnie z oczekiwaniem (400, treści bez zmian) | Zgodnie z oczekiwaniem (400, treści bez zmian) | brak |

## Zadanie 2: refaktoryzacja (v1.8)

### Zmienione funkcje

- `contact.php`, `WalidujPolaKontaktu($email, $temat, $tresc)`: nowa funkcja. Sprawdza,
  czy pola są tekstem, przycina je i waliduje e-mail (`FILTER_VALIDATE_EMAIL`), temat
  (3-120 znaków) oraz treść (10-2000 znaków). Zwraca tablicę `dane` (przycięte wartości)
  i `blad` (komunikat albo `null`). Nie wysyła poczty i nie zmienia sesji.
- `contact.php`, `WyslijMailKontakt($email, $temat, $tresc)`: zmieniona. Zamiast
  własnych warunków wywołuje `WalidujPolaKontaktu()`. Przy błędzie zwraca kod 400
  z komunikatem i wpisanymi wartościami. Dalej pilnuje limitu 30 sekund (429), wysyła
  pocztę przez SMTP (503 przy awarii) i przy sukcesie zwraca 303.
- `admin/admin.php`, `WymagajZalogowania()`: nowa funkcja. Wywołuje `Zalogowany()` i przy
  braku dostępu kończy żądanie kodem 403 z komunikatem "Brak dostępu.". Używana w akcjach
  `logout`, `zapisz_edycje`, `zapisz_nowa` i `usun`.
- `admin/admin.php`, `Zalogowany()`: bez zmiany działania, dodany PHPDoc. Sprawdza flagę
  logowania i zgodność `session_version` z bazą. Gdy dostępu brak, czyści tylko stan
  logowania panelu, więc wybór produktu w sesji zostaje.
- `index.php` i `admin/admin.php`: oznaczenie wersji `v1.8` w stopce.

### Co stało się czytelniejsze

- Reguły walidacji kontaktu są w jednej funkcji bez zależności od poczty i sesji.
  `WyslijMailKontakt()` zajmuje się już tylko limitem, wysyłką i kodem wyniku.
- Cztery powtórzone bloki `if (!Zalogowany()) { Odrzuc(403, ...); }` w panelu zastąpiło
  jedno wywołanie `WymagajZalogowania()`. Zmiana komunikatu lub kodu wymaga teraz
  poprawki w jednym miejscu.
- Sprawdzanie tokenu CSRF pozostało przed zmianą danych, bez zmian.

### PHPDoc

Komentarze `/** ... */` z wejściem, wynikiem i skutkiem mają: `WalidujPolaKontaktu()`,
`WyslijMailKontakt()` (skutki: zapis czasu próby w sesji, wysłanie poczty, potwierdzenie
w sesji), `Zalogowany()` i `WymagajZalogowania()` (skutek: kończy żądanie kodem 403).

### Styl kodu (PHP-FIG)

W zmienianych funkcjach: 4 spacje na poziom wcięcia, bez tabulatorów, jedna instrukcja
w wierszu, klamra otwierająca deklaracji funkcji w następnym wierszu. Nowe funkcje mają
opisowe nazwy (`WalidujPolaKontaktu`, `WymagajZalogowania`).

### Uzasadnienie wyboru

W labie 8 `Zalogowany()` już łączyła sprawdzenie flagi logowania i `session_version`,
więc ta część nie wymagała wydzielania. Powtórzenie było w użyciu: każda chroniona akcja
POST miała własny blok `if` z kodem 403. Wydzieliłem go do `WymagajZalogowania()`.
W kontakcie `WyslijMailKontakt()` łączyła walidację z limitem i wysyłką, dlatego
walidację oddzieliłem do osobnej funkcji.

### Test potwierdzający

Różnicę dla jednej refaktoryzacji pokazują commity `dfad83b` (kontakt) i `e371a29` (panel).
Próba 3 potwierdza, że po wydzieleniu `WalidujPolaKontaktu()` wysyłka i kody odpowiedzi
działają jak wcześniej. Próba 2 potwierdza, że `WymagajZalogowania()` nadal blokuje dostęp
po wylogowaniu.


## Zadanie 3: przepływ danych

### 1. Odczyt podstrony

- Żądanie: `GET index.php?idp=<alias>`. Brak lub pusty `idp` oznacza alias `glowna`.
- Wejście: `$_GET['idp']`.
- Sprawdzenie: `index.php` wymaga tekstu o formacie `[a-z0-9-]{1,20}`. Dane trafiają do `PokazPodstrone()` w `showpage.php`.
- Baza: `SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1`
  przez `prepare()` i `execute()`. Menu: `SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id`.
- Wynik: znaleziony rekord daje stronę (200). Brak rekordu lub zły alias daje 404, a błąd bazy 500
  z ogólnym komunikatem. Tytuł i alias w HTML są kodowane przez `htmlspecialchars()`.

### 2. Zapis edycji w CMS

- Żądanie: `POST admin/admin.php`, `akcja=zapisz_edycje`.
- Wejście: `csrf`, `id`, `tytul`, `tresc`, opcjonalnie `publikacja`.
- Sprawdzenie, w kolejności: `TokenPoprawny()` (403), `WymagajZalogowania()` (403),
  `PoprawneId()` (400), `WalidujPodstrone()` (400; tytuł 1-255 znaków, `publikacja` tylko `1`,
  treść oczyszczona przez HTML Purifier, do 60000 bajtów).
- Baza: `PobierzPodstrone()` (SELECT po `id`), potem `UPDATE page_list SET page_title, page_content, status WHERE id = :id`
  przez `prepare()` i `execute()`.
- Wynik: sukces to 303 na `admin.php` z komunikatem „Zapisano zmiany.”. Błędy: 403, 400, 404 (brak rekordu),
  409 (próba wyłączenia strony głównej), 500 (błąd bazy).

### 3. Wysyłka formularza kontaktowego

- Żądanie: `POST index.php?idp=kontakt`.
- Wejście: `csrf`, `email`, `temat`, `tresc`.
- Sprawdzenie: `KontaktTokenPoprawny()` (403), `WalidujPolaKontaktu()` w `WyslijMailKontakt()` (400),
  limit 30 sekund między wiadomościami (429).
- Poczta: `WyslijMailSmtp()` wysyła przez SMTP. Nadawca i odbiorca pochodzą z `cfg_mail.php`,
  a e-mail klienta po walidacji służy tylko jako `Reply-To`. Baza nie jest używana.
- Wynik: sukces to 303 na `index.php?idp=kontakt` i potwierdzenie z sesji. Błędy: 403, 400, 429, 503 (awaria SMTP).

### 4. Ustawienie nowego hasła

- Żądania: `GET reset_hasla.php?token=<kod>` pokazuje formularz, a `POST reset_hasla.php`
  z `akcja=zmien` zapisuje hasło.
- Wejście POST: `csrf`, `token`, `haslo`, `haslo2`.
- Sprawdzenie: `ResetTokenPoprawny()` (403), `KodMaPoprawnyFormat()` (64 znaki szesnastkowe), zgodność haseł,
  długość 12 znaków, najwyżej 72 bajty (400).
- Baza: jedno `UPDATE admin_accounts SET password_hash = :hash, reset_token_hash = NULL, reset_expires_at = NULL,
  session_version = session_version + 1 WHERE reset_token_hash = :skrot AND reset_expires_at > UTC_TIMESTAMP()`.
  Kod jest zapisany w bazie jako skrót SHA-256.
- Wynik: gdy zmieniono dokładnie jeden wiersz, jest 303 na `admin/admin.php`. W innym razie 400
  „Link jest nieprawidłowy lub wygasł.”, a błąd bazy daje 500.
- Dlaczego GET nie zużywa kodu: otwarcie linku tylko sprawdza ważność kodu (`SELECT`) i pokazuje formularz.
  Kod zużywa dopiero POST z `UPDATE`, więc przypadkowe otwarcie linku (np. przez skaner poczty)
  nie unieważnia go.