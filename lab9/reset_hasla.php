<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/contact.php';

try {
    require __DIR__ . '/cfg_auth.php';
} catch (PDOException $e) {
    error_log('reset: ' . $e->getMessage());
    http_response_code(500);
    exit('Wystąpił błąd serwera.');
}

if (!isset($_SESSION['csrf_reset']) || !is_string($_SESSION['csrf_reset'])) {
    $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));
}

function H(string $tekst): string
{
    return htmlspecialchars($tekst, ENT_QUOTES, 'UTF-8');
}

function ResetTokenPoprawny(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf_reset'])
        && is_string($_POST['csrf'])
        && is_string($_SESSION['csrf_reset'])
        && hash_equals($_SESSION['csrf_reset'], $_POST['csrf']);
}

function KodMaPoprawnyFormat(mixed $kod): bool
{
    return is_string($kod) && preg_match('/\A[0-9a-f]{64}\z/D', $kod) === 1;
}

function KodJestWazny(PDO $pdo, string $kod): bool
{
    $zapytanie = $pdo->prepare(
        'SELECT id FROM admin_accounts
         WHERE reset_token_hash = :skrot AND reset_expires_at > UTC_TIMESTAMP()'
    );
    $zapytanie->bindValue(':skrot', hash('sha256', $kod), PDO::PARAM_STR);
    $zapytanie->execute();
    return $zapytanie->fetch() !== false;
}

function FormularzProsby(string $csrf, string $email = ''): string
{
    $html = '<form method="post" action="reset_hasla.php" class="formularz-reset">';
    $html .= '<input type="hidden" name="akcja" value="prosba">';
    $html .= '<input type="hidden" name="csrf" value="' . H($csrf) . '">';
    $html .= '<label for="reset-email">Adres e-mail konta</label>';
    $html .= '<input type="email" id="reset-email" name="email" required value="' . H($email) . '">';
    $html .= '<button type="submit">Wyślij link</button>';
    $html .= '</form>';
    return $html;
}

function FormularzNowegoHasla(string $csrf, string $kod): string
{
    $html = '<form method="post" action="reset_hasla.php" class="formularz-reset">';
    $html .= '<input type="hidden" name="akcja" value="zmien">';
    $html .= '<input type="hidden" name="csrf" value="' . H($csrf) . '">';
    $html .= '<input type="hidden" name="token" value="' . H($kod) . '">';
    $html .= '<label for="nowe-haslo">Nowe hasło (min. 12 znaków)</label>';
    $html .= '<input type="password" id="nowe-haslo" name="haslo" minlength="12" autocomplete="new-password" required>';
    $html .= '<label for="nowe-haslo2">Powtórz hasło</label>';
    $html .= '<input type="password" id="nowe-haslo2" name="haslo2" minlength="12" autocomplete="new-password" required>';
    $html .= '<button type="submit">Zapisz hasło</button>';
    $html .= '</form>';
    return $html;
}

$csrf = $_SESSION['csrf_reset'];
$tytul = 'Reset hasła';
$tresc = '';
$kodHttp = 200;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!ResetTokenPoprawny()) {
        http_response_code(403);
        exit('Brak dostępu.');
    }

    $akcja = $_POST['akcja'] ?? '';

    if ($akcja === 'prosba') {
        $wynik = PrzypomnijHaslo($_POST['email'] ?? null);

        if ($wynik['kod'] === 303) {
            header('Location: reset_hasla.php', true, 303);
            exit;
        }

        $kodHttp = $wynik['kod'];
        $email = is_string($_POST['email'] ?? null) ? $_POST['email'] : '';
        $tresc = '<p role="alert">' . H($wynik['komunikat']) . '</p>' . FormularzProsby($csrf, $email);
    } elseif ($akcja === 'zmien') {
        $kod = $_POST['token'] ?? null;
        $haslo = $_POST['haslo'] ?? null;
        $haslo2 = $_POST['haslo2'] ?? null;

        if (!KodMaPoprawnyFormat($kod)) {
            $kodHttp = 400;
            $tresc = '<p role="alert">Link jest nieprawidłowy lub wygasł.</p>';
        } elseif (!is_string($haslo) || !is_string($haslo2)) {
            $kodHttp = 400;
            $tresc = '<p role="alert">Nieprawidłowe dane.</p>' . FormularzNowegoHasla($csrf, $kod);
        } elseif ($haslo !== $haslo2) {
            $kodHttp = 400;
            $tresc = '<p role="alert">Hasła nie są takie same.</p>' . FormularzNowegoHasla($csrf, $kod);
        } elseif (mb_strlen($haslo, 'UTF-8') < 12 || strlen($haslo) > 72) {
            $kodHttp = 400;
            $tresc = '<p role="alert">Hasło musi mieć co najmniej 12 znaków i najwyżej 72 bajty.</p>'
                . FormularzNowegoHasla($csrf, $kod);
        } else {
            try {
                $zapytanie = $pdo_auth->prepare(
                    'UPDATE admin_accounts
                     SET password_hash = :hash,
                         reset_token_hash = NULL,
                         reset_expires_at = NULL,
                         session_version = session_version + 1
                     WHERE reset_token_hash = :skrot AND reset_expires_at > UTC_TIMESTAMP()'
                );
                $zapytanie->bindValue(':hash', password_hash($haslo, PASSWORD_DEFAULT), PDO::PARAM_STR);
                $zapytanie->bindValue(':skrot', hash('sha256', $kod), PDO::PARAM_STR);
                $zapytanie->execute();
                $zmienione = $zapytanie->rowCount();
            } catch (PDOException $e) {
                error_log('reset: ' . $e->getMessage());
                http_response_code(500);
                exit('Wystąpił błąd serwera.');
            }

            if ($zmienione === 1) {
                header('Location: admin/admin.php', true, 303);
                exit;
            }

            $kodHttp = 400;
            $tresc = '<p role="alert">Link jest nieprawidłowy lub wygasł.</p>';
        }
    } else {
        http_response_code(400);
        exit('Nieprawidłowe żądanie.');
    }
} else {
    // GET tylko sprawdza, czy kod jest ważny (SELECT w KodJestWazny()) i pokazuje formularz.
    // Nie zużywa kodu: robi to dopiero POST z UPDATE, który zeruje reset_token_hash.
    // Dzięki temu samo otwarcie linku (np. przez skaner poczty lub podgląd linku)
    // nie unieważnia kodu przed ustawieniem hasła.
    $kod = $_GET['token'] ?? null;

    if ($kod !== null) {
        $wazny = false;
        if (KodMaPoprawnyFormat($kod)) {
            try {
                $wazny = KodJestWazny($pdo_auth, $kod);
            } catch (PDOException $e) {
                error_log('reset: ' . $e->getMessage());
                http_response_code(500);
                exit('Wystąpił błąd serwera.');
            }
        }

        if ($wazny) {
            $tresc = FormularzNowegoHasla($csrf, $kod);
        } else {
            $kodHttp = 400;
            $tresc = '<p role="alert">Link jest nieprawidłowy lub wygasł.</p>';
        }
    } elseif (isset($_SESSION['reset_potwierdzenie'])) {
        unset($_SESSION['reset_potwierdzenie']);
        $tresc = '<p role="status">Jeśli adres należy do konta, sprawdź skrzynkę.</p>';
    } else {
        $tresc = FormularzProsby($csrf);
    }
}

http_response_code($kodHttp);
?>
<!doctype html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= H($tytul) ?> — VolleyShop v1.8</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<main>
    <h1><?= H($tytul) ?></h1>
    <?= $tresc ?>
    <p><a href="admin/admin.php">Wróć do logowania</a></p>
</main>
</body>
</html>