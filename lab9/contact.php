<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/vendor/autoload.php';

function WyslijMailSmtp(string $do, string $temat, string $tresc, ?string $replyTo = null): bool
{
    require __DIR__ . '/cfg_mail.php';

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $mail_smtp_host;
        $mail->Port = $mail_smtp_port;
        $mail->SMTPAuth = false;
        $mail->SMTPAutoTLS = false;
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);

        $mail->setFrom($mail_od, $mail_od_nazwa);
        $mail->addAddress($do);
        if ($replyTo !== null) {
            $mail->addReplyTo($replyTo);
        }

        $mail->Subject = $temat;
        $mail->Body = $tresc;
        $mail->send();

        return true;
    } catch (Exception $e) {
        error_log('SMTP: ' . $e->getMessage());
        return false;
    }
}

function KontaktToken(): string
{
    if (!isset($_SESSION['csrf_kontakt']) || !is_string($_SESSION['csrf_kontakt'])) {
        $_SESSION['csrf_kontakt'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_kontakt'];
}

function KontaktTokenPoprawny(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf_kontakt'])
        && is_string($_POST['csrf'])
        && is_string($_SESSION['csrf_kontakt'])
        && hash_equals($_SESSION['csrf_kontakt'], $_POST['csrf']);
}

function PokazKontakt(array $wartosci = [], string $komunikat = '', bool $sukces = false): string
{
    $h = fn(string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
    $email = (string) ($wartosci['email'] ?? '');
    $temat = (string) ($wartosci['temat'] ?? '');
    $tresc = (string) ($wartosci['tresc'] ?? '');

    $html = '';
    if ($komunikat !== '') {
        $rola = $sukces ? 'status' : 'alert';
        $html .= '<p role="' . $rola . '">' . $h($komunikat) . '</p>';
    }

    $html .= '<form method="post" action="index.php?idp=kontakt" class="formularz-kontakt">';
    $html .= '<input type="hidden" name="csrf" value="' . $h(KontaktToken()) . '">';
    $html .= '<label for="kontakt-email">Adres e-mail</label>';
    $html .= '<input type="email" id="kontakt-email" name="email" required value="' . $h($email) . '">';
    $html .= '<label for="kontakt-temat">Temat (3–120 znaków)</label>';
    $html .= '<input type="text" id="kontakt-temat" name="temat" minlength="3" maxlength="120" required value="' . $h($temat) . '">';
    $html .= '<label for="kontakt-tresc">Treść (10–2000 znaków)</label>';
    $html .= '<textarea id="kontakt-tresc" name="tresc" rows="8" minlength="10" maxlength="2000" required>' . $h($tresc) . '</textarea>';
    $html .= '<button type="submit">Wyślij</button>';
    $html .= '</form>';

    return $html;
}

/**
 * Sprawdza pola formularza kontaktowego.
 *
 * @param mixed $email Wartość pola e-mail z $_POST.
 * @param mixed $temat Wartość pola temat z $_POST.
 * @param mixed $tresc Wartość pola treść z $_POST.
 * @return array{dane: array<string, string>, blad: ?string} Przycięte
 *         wartości oraz komunikat błędu albo null, gdy dane są poprawne.
 *         Nie wysyła poczty i nie zmienia sesji.
 */
function WalidujPolaKontaktu(mixed $email, mixed $temat, mixed $tresc): array
{
    $puste = ['email' => '', 'temat' => '', 'tresc' => ''];

    if (!is_string($email) || !is_string($temat) || !is_string($tresc)) {
        return ['dane' => $puste, 'blad' => 'Nieprawidłowe dane.'];
    }

    $dane = [
        'email' => trim($email),
        'temat' => trim($temat),
        'tresc' => trim($tresc),
    ];

    if (filter_var($dane['email'], FILTER_VALIDATE_EMAIL) === false) {
        return ['dane' => $dane, 'blad' => 'Podaj poprawny adres e-mail.'];
    }

    $dlugoscTematu = mb_strlen($dane['temat'], 'UTF-8');
    if ($dlugoscTematu < 3 || $dlugoscTematu > 120) {
        return ['dane' => $dane, 'blad' => 'Temat musi mieć od 3 do 120 znaków.'];
    }

    $dlugoscTresci = mb_strlen($dane['tresc'], 'UTF-8');
    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        return ['dane' => $dane, 'blad' => 'Treść musi mieć od 10 do 2000 znaków.'];
    }

    return ['dane' => $dane, 'blad' => null];
}

/**
 * Obsługuje wysyłkę formularza kontaktowego.
 *
 * @param mixed $email Wartość pola e-mail z $_POST.
 * @param mixed $temat Wartość pola temat z $_POST.
 * @param mixed $tresc Wartość pola treść z $_POST.
 * @return array{kod: int, komunikat: string, wartosci: array<string, string>}
 *         Kod 400 (błędne dane), 429 (zbyt szybko), 503 (awaria SMTP)
 *         albo 303 (wysłano). Skutki: zapisuje czas próby w sesji,
 *         wysyła wiadomość przez SMTP i ustawia potwierdzenie w sesji.
 */
function WyslijMailKontakt(mixed $email, mixed $temat, mixed $tresc): array
{
    require __DIR__ . '/cfg_mail.php';

    $wynik = WalidujPolaKontaktu($email, $temat, $tresc);
    $wartosci = $wynik['dane'];

    if ($wynik['blad'] !== null) {
        return ['kod' => 400, 'komunikat' => $wynik['blad'], 'wartosci' => $wartosci];
    }

    $email = $wartosci['email'];
    $temat = $wartosci['temat'];
    $tresc = $wartosci['tresc'];

    $teraz = time();
    $ostatnia = $_SESSION['kontakt_ostatnia'] ?? 0;
    if (is_int($ostatnia) && $teraz - $ostatnia < 30) {
        return ['kod' => 429, 'komunikat' => 'Poczekaj 30 sekund przed kolejną wiadomością.', 'wartosci' => $wartosci];
    }
    $_SESSION['kontakt_ostatnia'] = $teraz;

    $trescMaila = "Temat od klienta: " . $temat . "\nAdres klienta: " . $email . "\n\n" . $tresc;

    if (!WyslijMailSmtp($mail_kontakt_do, 'Nowa wiadomość z formularza kontaktowego', $trescMaila, $email)) {
        return ['kod' => 503, 'komunikat' => 'Nie udało się wysłać wiadomości. Spróbuj ponownie później.', 'wartosci' => $wartosci];
    }

    $_SESSION['kontakt_potwierdzenie'] = true;
    return ['kod' => 303, 'komunikat' => '', 'wartosci' => []];
}

function PrzypomnijHaslo(mixed $email): array
{
    require __DIR__ . '/cfg_mail.php';

    if (!is_string($email)) {
        return ['kod' => 400, 'komunikat' => 'Podaj poprawny adres e-mail.'];
    }

    $email = trim($email);
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return ['kod' => 400, 'komunikat' => 'Podaj poprawny adres e-mail.'];
    }

    $teraz = time();
    $ostatnia = $_SESSION['reset_ostatnia'] ?? 0;
    if (is_int($ostatnia) && $teraz - $ostatnia < 30) {
        return ['kod' => 429, 'komunikat' => 'Poczekaj 30 sekund przed kolejną prośbą.'];
    }
    $_SESSION['reset_ostatnia'] = $teraz;

    try {
        require __DIR__ . '/cfg_auth.php';

        $zapytanie = $pdo_auth->prepare('SELECT id, email FROM admin_accounts WHERE email = :email');
        $zapytanie->bindValue(':email', $email, PDO::PARAM_STR);
        $zapytanie->execute();
        $konto = $zapytanie->fetch();

        if ($konto !== false) {
            $kod = bin2hex(random_bytes(32));
            $skrot = hash('sha256', $kod);

            $zapis = $pdo_auth->prepare(
                'UPDATE admin_accounts
                 SET reset_token_hash = :skrot,
                     reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
                 WHERE id = :id'
            );
            $zapis->bindValue(':skrot', $skrot, PDO::PARAM_STR);
            $zapis->bindValue(':id', (int) $konto['id'], PDO::PARAM_INT);
            $zapis->execute();

            $link = rtrim($mail_adres_bazowy, '/') . '/reset_hasla.php?token=' . $kod;
            $tresc = "Otrzymaliśmy prośbę o zmianę hasła do panelu.\n\n"
                . "Aby ustawić nowe hasło, otwórz link (ważny 15 minut):\n"
                . $link . "\n\n"
                . "Jeśli to nie Ty, zignoruj tę wiadomość.";

            if (!WyslijMailSmtp($konto['email'], 'Zmiana hasła do panelu', $tresc)) {
                error_log('reset hasla: nie udalo sie wyslac wiadomosci');
            }
        }
    } catch (Throwable $e) {
        error_log('reset hasla: ' . $e->getMessage());
    }

    $_SESSION['reset_potwierdzenie'] = true;
    return ['kod' => 303, 'komunikat' => ''];
}