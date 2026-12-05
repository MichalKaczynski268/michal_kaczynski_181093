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

function WyslijMailKontakt(mixed $email, mixed $temat, mixed $tresc): array
{
    require __DIR__ . '/cfg_mail.php';

    $wartosci = ['email' => '', 'temat' => '', 'tresc' => ''];

    if (!is_string($email) || !is_string($temat) || !is_string($tresc)) {
        return ['kod' => 400, 'komunikat' => 'Nieprawidłowe dane.', 'wartosci' => $wartosci];
    }

    $email = trim($email);
    $temat = trim($temat);
    $tresc = trim($tresc);
    $wartosci = ['email' => $email, 'temat' => $temat, 'tresc' => $tresc];

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return ['kod' => 400, 'komunikat' => 'Podaj poprawny adres e-mail.', 'wartosci' => $wartosci];
    }
    $dTemat = mb_strlen($temat, 'UTF-8');
    if ($dTemat < 3 || $dTemat > 120) {
        return ['kod' => 400, 'komunikat' => 'Temat musi mieć od 3 do 120 znaków.', 'wartosci' => $wartosci];
    }
    $dTresc = mb_strlen($tresc, 'UTF-8');
    if ($dTresc < 10 || $dTresc > 2000) {
        return ['kod' => 400, 'komunikat' => 'Treść musi mieć od 10 do 2000 znaków.', 'wartosci' => $wartosci];
    }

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