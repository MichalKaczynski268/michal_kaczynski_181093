<?php

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();

$projekt = 'VolleyShop v1.8';

try {
    require __DIR__ . '/cfg_admin.php';
    require __DIR__ . '/../cfg_auth.php';
} catch (PDOException $e) {
    error_log('admin: ' . $e->getMessage());
    http_response_code(500);
    exit('Wystąpił błąd serwera.');
}
require_once __DIR__ . '/oczyszczanie.php';

if (!isset($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

$akcje = ['login', 'logout', 'zapisz_edycje', 'zapisz_nowa', 'usun'];
$widoki = ['lista', 'nowa', 'edytuj', 'usun'];

function Odrzuc(int $kod, string $tekst): never
{
    http_response_code($kod);
    exit($tekst);
}

function H(string $tekst): string
{
    return htmlspecialchars($tekst, ENT_QUOTES, 'UTF-8');
}

function TokenPoprawny(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf_admin'])
        && is_string($_POST['csrf'])
        && is_string($_SESSION['csrf_admin'])
        && hash_equals($_SESSION['csrf_admin'], $_POST['csrf']);
}

function WyczyscLogowaniePanelu(): void
{
    unset($_SESSION['admin_zalogowany'], $_SESSION['admin_id'], $_SESSION['admin_wersja']);
}

/**
 * Sprawdza, czy sesja ma dostęp do panelu.
 *
 * @return bool True, gdy sesja jest oznaczona jako zalogowana, a
 *         session_version w bazie zgadza się z wartością w sesji.
 *         Skutek: gdy dostępu brak, usuwa tylko stan logowania panelu
 *         (wybór produktu w sesji zostaje). Wynik jest zapamiętany na
 *         czas żądania. Awaria bazy kończy żądanie kodem 500.
 */
function Zalogowany(): bool
{
    global $pdo_auth;
    static $wynik = null;

    if ($wynik !== null) {
        return $wynik;
    }

    $id = $_SESSION['admin_id'] ?? null;
    $wersja = $_SESSION['admin_wersja'] ?? null;

    if (($_SESSION['admin_zalogowany'] ?? false) !== true || !is_int($id) || !is_int($wersja)) {
        WyczyscLogowaniePanelu();
        return $wynik = false;
    }

    try {
        $zapytanie = $pdo_auth->prepare('SELECT session_version FROM admin_accounts WHERE id = :id');
        $zapytanie->bindValue(':id', $id, PDO::PARAM_INT);
        $zapytanie->execute();
        $konto = $zapytanie->fetch();
    } catch (PDOException $e) {
        error_log('admin: ' . $e->getMessage());
        Odrzuc(500, 'Wystąpił błąd serwera.');
    }

    if ($konto === false || (int) $konto['session_version'] !== $wersja) {
        WyczyscLogowaniePanelu();
        return $wynik = false;
    }

    return $wynik = true;
}

/**
 * Wymusza zalogowanie przed chronioną operacją.
 *
 * @return void Nie zwraca wartości. Gdy Zalogowany() daje false, kończy
 *         żądanie kodem 403 z komunikatem "Brak dostępu."
 */
function WymagajZalogowania(): void
{
    if (!Zalogowany()) {
        Odrzuc(403, 'Brak dostępu.');
    }
}

function PoprawneId(mixed $wartosc): ?int
{
    if (!is_string($wartosc) || !preg_match('/^[1-9][0-9]{0,9}$/', $wartosc)) {
        return null;
    }
    return (int) $wartosc;
}

function WalidujPodstrone(): array
{
    $tytul = $_POST['tytul'] ?? null;
    $tresc_wejscie = $_POST['tresc'] ?? null;
    if (!is_string($tytul) || !is_string($tresc_wejscie)) {
        Odrzuc(400, 'Nieprawidłowe dane.');
    }

    $tytul = trim($tytul);
    $dlugosc_tytulu = mb_strlen($tytul, 'UTF-8');
    if ($dlugosc_tytulu < 1 || $dlugosc_tytulu > 255) {
        Odrzuc(400, 'Nieprawidłowy tytuł.');
    }

    $status = 0;
    if (isset($_POST['publikacja'])) {
        if ($_POST['publikacja'] !== '1') {
            Odrzuc(400, 'Nieprawidłowa wartość publikacji.');
        }
        $status = 1;
    }

    $tresc = trim(OczyscHtml($tresc_wejscie));
    if ($tresc === '' || strlen($tresc) > 60000) {
        Odrzuc(400, 'Nieprawidłowa treść.');
    }

    return ['tytul' => $tytul, 'tresc' => $tresc, 'status' => $status];
}

function FormularzLogowania(string $csrf, string $blad = ''): void
{
    echo '<h1>Logowanie do panelu</h1>';
    if ($blad !== '') {
        echo '<p role="alert">' . H($blad) . '</p>';
    }
    echo '<form method="post" action="admin.php" class="formularz-admin">';
    echo '<input type="hidden" name="akcja" value="login">';
    echo '<input type="hidden" name="csrf" value="' . H($csrf) . '">';
    echo '<label for="login">Login</label>';
    echo '<input type="text" id="login" name="login" required>';
    echo '<label for="haslo">Hasło</label>';
    echo '<input type="password" id="haslo" name="haslo" required>';
    echo '<button type="submit">Zaloguj</button>';
    echo '</form>';
    echo '<p><a href="../reset_hasla.php">Nie pamiętam hasła</a></p>';
}

function PobierzPodstrone(PDO $pdo, int $id): array|false
{
    $zapytanie = $pdo->prepare('SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id');
    $zapytanie->bindValue(':id', $id, PDO::PARAM_INT);
    $zapytanie->execute();
    return $zapytanie->fetch();
}

function ListaPodstron(PDO $pdo): string
{
    $zapytanie = $pdo->query('SELECT id, alias, page_title, status FROM page_list ORDER BY id');

    $html = '<h1>Panel CMS</h1>';
    $html .= '<p><a href="admin.php?widok=nowa">Nowa podstrona</a> | <a href="../index.php">Wróć do sklepu</a></p>';
    $html .= '<table><thead><tr><th>ID</th><th>Alias</th><th>Tytuł</th><th>Status</th><th>Akcje</th></tr></thead><tbody>';

    while ($wiersz = $zapytanie->fetch()) {
        $id = (int) $wiersz['id'];
        $status = ((int) $wiersz['status'] === 1) ? 'opublikowana' : 'szkic';
        $html .= '<tr>';
        $html .= '<td>' . $id . '</td>';
        $html .= '<td>' . H($wiersz['alias']) . '</td>';
        $html .= '<td>' . H($wiersz['page_title']) . '</td>';
        $html .= '<td>' . $status . '</td>';
        $html .= '<td><a href="admin.php?widok=edytuj&amp;id=' . $id . '">Edytuj</a> | ';
        $html .= '<a href="admin.php?widok=usun&amp;id=' . $id . '">Usuń</a></td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    return $html;
}

function FormularzPodstrony(string $akcja, string $csrf, array $dane, bool $nowa): string
{
    $zaznaczone = ((int) $dane['status'] === 1) ? ' checked' : '';

    $html = '<h1>' . ($nowa ? 'Nowa podstrona' : 'Edycja podstrony') . '</h1>';
    $html .= '<p><a href="admin.php">Wróć do listy</a></p>';
    $html .= '<form method="post" action="admin.php" class="formularz-admin">';
    $html .= '<input type="hidden" name="akcja" value="' . H($akcja) . '">';
    $html .= '<input type="hidden" name="csrf" value="' . H($csrf) . '">';

    if ($nowa) {
        $html .= '<label for="alias">Alias (1-20 znaków: a-z, cyfry, łączniki)</label>';
        $html .= '<input type="text" id="alias" name="alias" maxlength="20" pattern="[a-z0-9\-]{1,20}" required value="' . H($dane['alias']) . '">';
    } else {
        $html .= '<input type="hidden" name="id" value="' . (int) $dane['id'] . '">';
        $html .= '<label for="alias">Alias (bez możliwości zmiany)</label>';
        $html .= '<input type="text" id="alias" value="' . H($dane['alias']) . '" readonly>';
    }

    $html .= '<label for="tytul">Tytuł</label>';
    $html .= '<input type="text" id="tytul" name="tytul" maxlength="255" required value="' . H($dane['page_title']) . '">';
    $html .= '<label for="tresc">Treść HTML</label>';
    $html .= '<textarea id="tresc" name="tresc" rows="15" required>' . H($dane['page_content']) . '</textarea>';
    $html .= '<label for="publikacja"><input type="checkbox" id="publikacja" name="publikacja" value="1"' . $zaznaczone . '> Opublikowana</label>';
    $html .= '<button type="submit">Zapisz</button>';
    $html .= '</form>';
    return $html;
}

function EdytujPodstrone(PDO $pdo, int $id, string $csrf): ?string
{
    $p = PobierzPodstrone($pdo, $id);
    if ($p === false) {
        return null;
    }
    return FormularzPodstrony('zapisz_edycje', $csrf, $p, false);
}

function DodajNowaPodstrone(string $csrf): string
{
    $puste = ['id' => 0, 'alias' => '', 'page_title' => '', 'page_content' => '', 'status' => 0];
    return FormularzPodstrony('zapisz_nowa', $csrf, $puste, true);
}

function UsunPodstrone(PDO $pdo, int $id, string $csrf): ?string
{
    $p = PobierzPodstrone($pdo, $id);
    if ($p === false) {
        return null;
    }

    $html = '<h1>Usuwanie podstrony</h1>';
    $html .= '<p>Czy na pewno usunąć podstronę o id <strong>' . (int) $p['id'] . '</strong> i tytule <strong>' . H($p['page_title']) . '</strong>?</p>';
    $html .= '<form method="post" action="admin.php" class="formularz-admin">';
    $html .= '<input type="hidden" name="akcja" value="usun">';
    $html .= '<input type="hidden" name="csrf" value="' . H($csrf) . '">';
    $html .= '<input type="hidden" name="id" value="' . (int) $p['id'] . '">';
    $html .= '<button type="submit">Usuń</button>';
    $html .= '</form>';
    $html .= '<p><a href="admin.php">Anuluj</a></p>';
    return $html;
}

$blad = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!TokenPoprawny()) {
        Odrzuc(403, 'Brak dostępu.');
    }

    $akcja = $_POST['akcja'] ?? '';
    if (!is_string($akcja) || !in_array($akcja, $akcje, true)) {
        Odrzuc(400, 'Nieprawidłowe żądanie.');
    }

    if ($akcja === 'login') {
        $login = $_POST['login'] ?? null;
        $haslo = $_POST['haslo'] ?? null;
        if (!is_string($login) || !is_string($haslo)) {
            Odrzuc(400, 'Nieprawidłowe żądanie.');
        }

        try {
            $zapytanie = $pdo_auth->prepare(
                'SELECT id, password_hash, session_version FROM admin_accounts WHERE login = :login'
            );
            $zapytanie->bindValue(':login', $login, PDO::PARAM_STR);
            $zapytanie->execute();
            $konto = $zapytanie->fetch();
        } catch (PDOException $e) {
            error_log('admin: ' . $e->getMessage());
            Odrzuc(500, 'Wystąpił błąd serwera.');
        }

        $skrot = ($konto !== false) ? $konto['password_hash'] : password_hash('brak-konta', PASSWORD_DEFAULT);
        $haslo_ok = password_verify($haslo, $skrot);

        if ($konto !== false && $haslo_ok) {
            session_regenerate_id(true);
            $_SESSION['admin_zalogowany'] = true;
            $_SESSION['admin_id'] = (int) $konto['id'];
            $_SESSION['admin_wersja'] = (int) $konto['session_version'];
            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
            header('Location: admin.php', true, 303);
            exit;
        }
        $blad = 'Nieprawidłowy login lub hasło';
    }

    if ($akcja === 'logout') {
        WymagajZalogowania();
        WyczyscLogowaniePanelu();
        unset($_SESSION['csrf_admin']);
        header('Location: admin.php', true, 303);
        exit;
    }

    if ($akcja === 'zapisz_edycje') {
        WymagajZalogowania();

        $id = PoprawneId($_POST['id'] ?? null);
        if ($id === null) {
            Odrzuc(400, 'Nieprawidłowe id.');
        }
        $dane = WalidujPodstrone();

        try {
            $podstrona = PobierzPodstrone($pdo_admin, $id);
            if ($podstrona === false) {
                Odrzuc(404, 'Nie znaleziono podstrony.');
            }
            if ($podstrona['alias'] === 'glowna' && $dane['status'] !== 1) {
                Odrzuc(409, 'Strony głównej nie można wyłączyć.');
            }

            $zapytanie = $pdo_admin->prepare(
                'UPDATE page_list SET page_title = :tytul, page_content = :tresc, status = :status WHERE id = :id'
            );
            $zapytanie->bindValue(':tytul', $dane['tytul'], PDO::PARAM_STR);
            $zapytanie->bindValue(':tresc', $dane['tresc'], PDO::PARAM_STR);
            $zapytanie->bindValue(':status', $dane['status'], PDO::PARAM_INT);
            $zapytanie->bindValue(':id', $id, PDO::PARAM_INT);
            $zapytanie->execute();
        } catch (PDOException $e) {
            error_log('admin: ' . $e->getMessage());
            Odrzuc(500, 'Wystąpił błąd serwera.');
        }

        $_SESSION['komunikat_admin'] = 'Zapisano zmiany.';
        header('Location: admin.php', true, 303);
        exit;
    }

    if ($akcja === 'zapisz_nowa') {
        WymagajZalogowania();

        $alias = $_POST['alias'] ?? null;
        if (!is_string($alias) || !preg_match('/^[a-z0-9-]{1,20}$/D', $alias)) {
            Odrzuc(400, 'Nieprawidłowy alias.');
        }
        $dane = WalidujPodstrone();

        try {
            $zapytanie = $pdo_admin->prepare(
                'INSERT INTO page_list (alias, page_title, page_content, status) VALUES (:alias, :tytul, :tresc, :status)'
            );
            $zapytanie->bindValue(':alias', $alias, PDO::PARAM_STR);
            $zapytanie->bindValue(':tytul', $dane['tytul'], PDO::PARAM_STR);
            $zapytanie->bindValue(':tresc', $dane['tresc'], PDO::PARAM_STR);
            $zapytanie->bindValue(':status', $dane['status'], PDO::PARAM_INT);
            $zapytanie->execute();
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                Odrzuc(409, 'Taki alias już istnieje.');
            }
            error_log('admin: ' . $e->getMessage());
            Odrzuc(500, 'Wystąpił błąd serwera.');
        }

        $_SESSION['komunikat_admin'] = 'Dodano podstronę.';
        header('Location: admin.php', true, 303);
        exit;
    }

    if ($akcja === 'usun') {
        WymagajZalogowania();

        $id = PoprawneId($_POST['id'] ?? null);
        if ($id === null) {
            Odrzuc(400, 'Nieprawidłowe id.');
        }

        try {
            $podstrona = PobierzPodstrone($pdo_admin, $id);
            if ($podstrona === false) {
                Odrzuc(404, 'Nie znaleziono podstrony.');
            }
            if ($podstrona['alias'] === 'glowna') {
                Odrzuc(409, 'Strony głównej nie można usunąć.');
            }

            $zapytanie = $pdo_admin->prepare('DELETE FROM page_list WHERE id = :id');
            $zapytanie->bindValue(':id', $id, PDO::PARAM_INT);
            $zapytanie->execute();
        } catch (PDOException $e) {
            error_log('admin: ' . $e->getMessage());
            Odrzuc(500, 'Wystąpił błąd serwera.');
        }

        $_SESSION['komunikat_admin'] = 'Usunięto podstronę.';
        header('Location: admin.php', true, 303);
        exit;
    }
}

if (!isset($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

$komunikat = '';
if (isset($_SESSION['komunikat_admin']) && is_string($_SESSION['komunikat_admin'])) {
    $komunikat = $_SESSION['komunikat_admin'];
    unset($_SESSION['komunikat_admin']);
}

$widok = $_GET['widok'] ?? 'lista';
if (!is_string($widok) || !in_array($widok, $widoki, true)) {
    $widok = 'lista';
}

$tresc = '';
if (Zalogowany()) {
    try {
        if ($widok === 'edytuj' || $widok === 'usun') {
            $id = PoprawneId($_GET['id'] ?? null);
            if ($id === null) {
                Odrzuc(400, 'Nieprawidłowe id.');
            }
            $tresc = ($widok === 'edytuj')
                ? EdytujPodstrone($pdo_admin, $id, $_SESSION['csrf_admin'])
                : UsunPodstrone($pdo_admin, $id, $_SESSION['csrf_admin']);
            if ($tresc === null) {
                Odrzuc(404, 'Nie znaleziono podstrony.');
            }
        } elseif ($widok === 'nowa') {
            $tresc = DodajNowaPodstrone($_SESSION['csrf_admin']);
        } else {
            $tresc = ListaPodstron($pdo_admin);
        }
    } catch (PDOException $e) {
        error_log('admin: ' . $e->getMessage());
        Odrzuc(500, 'Wystąpił błąd serwera.');
    }
}
?>
<!doctype html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel CMS — <?= H($projekt) ?></title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="admin.css">
</head>
<body>
<main>
<?php if (!Zalogowany()) { FormularzLogowania($_SESSION['csrf_admin'], $blad); } else { ?>
    <?php if ($komunikat !== '') { ?>
        <p role="status"><?= H($komunikat) ?></p>
    <?php } ?>
    <?= $tresc ?>
    <form method="post" action="admin.php" class="formularz-admin">
        <input type="hidden" name="akcja" value="logout">
        <input type="hidden" name="csrf" value="<?= H($_SESSION['csrf_admin']) ?>">
        <button type="submit">Wyloguj</button>
    </form>
<?php } ?>
</main>
</body>
</html>