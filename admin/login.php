<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/login-security.php';

startAdminSession();

header('Cache-Control: no-store');

if (isAdminLoggedIn()) {

    header('Location: /admin/dashboard.php');
    exit;
}

$error = '';
$username = '';

if (empty($_SESSION['login_csrf'])) {

    $_SESSION['login_csrf'] =
        bin2hex(random_bytes(32));
}

function escapeValue(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Zabezpieczenie CSRF

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['login_csrf'], $token)
    ) {

        http_response_code(403);

        exit('Nieprawidłowy token formularza.');
    }

    // Dane logowania

    $usernameInput = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    $username = is_string($usernameInput)
        ? trim($usernameInput)
        : '';

    // Ogólny komunikat błędu
    // Nie ujawniamy, czy konto istnieje

    $error = 'Nieprawidłowy login lub hasło. '
        . 'Jeśli przekroczono limit prób, odczekaj 15 minut.';

    if (
        $username !== ''
        && mb_check_encoding($username, 'UTF-8')
        && mb_strlen($username, 'UTF-8') <= 50
        && is_string($password)
        && $password !== ''
        && strlen($password) <= 72
        && !str_contains($password, "\0")
    ) {

        try {

            $db = getDatabaseConnection();

            // Pobranie administratora

            $stmt = $db->prepare(
                'SELECT id, username, password_hash
                 FROM admins
                 WHERE username = :username'
            );

            $stmt->execute([
                'username' => $username
            ]);

            $admin = $stmt->fetch();

            // Dla istniejącego konta używamy jego ID.
            // Dla nieistniejącego - podanej nazwy.

            $accountKey = $admin
                ? 'id:' . $admin['id']
                : 'unknown:' . mb_strtolower(
                    $username,
                    'UTF-8'
                );

            // Sprawdzenie dostępnego limitu

            if (reserveLoginAttempt($db, $accountKey)) {

                // Hash zastępczy jest używany również
                // przy próbie logowania na nieistniejące konto.

                $dummyHash =
                    '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

                $hash = $admin
                    ? $admin['password_hash']
                    : $dummyHash;

                $passwordValid = password_verify(
                    $password,
                    $hash
                );

                if ($admin && $passwordValid) {

                    if (!session_regenerate_id(true)) {

                        throw new RuntimeException(
                            'Nie udało się odnowić sesji.'
                        );
                    }

                    $_SESSION['admin_id'] =
                        (int)$admin['id'];

                    $_SESSION['admin_username'] =
                        $admin['username'];

                    // Przygotowanie pod przyszłe wygaszanie sesji

                    $_SESSION['login_time'] = time();

                    $_SESSION['last_activity'] = time();

                    $_SESSION['password_fingerprint'] = hash('sha256', $admin['password_hash']);

                    unset($_SESSION['login_csrf']);

                    header(
                        'Location: /admin/dashboard.php',
                        true,
                        303
                    );

                    exit;
                }
            }

        } catch (Throwable $e) {

            error_log(
                'Błąd logowania: ' . $e->getMessage()
            );

            $error = 'Logowanie jest chwilowo niedostępne.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="pl">
<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Logowanie administratora - TimSerwis</title>

    <link rel="stylesheet" href="/admin/admin.css">

</head>

<body class="login-page">

<main class="login-container">

    <div class="login-brand">
        Tim<span>Serwis</span>
    </div>

    <section class="login-card">

        <h1>Panel administratora</h1>

        <p class="login-description">
            Zaloguj się, aby zarządzać stroną.
        </p>

        <?php if ($error !== ''): ?>

            <p class="form-error" role="alert">
                <?= escapeValue($error) ?>
            </p>

        <?php endif; ?>

        <form method="POST" class="login-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeValue($_SESSION['login_csrf']) ?>"
            >

            <label for="username">Login</label>

            <input
                type="text"
                id="username"
                name="username"
                maxlength="50"
                value="<?= escapeValue($username) ?>"
                autocomplete="username"
                required
            >

            <label for="password">Hasło</label>

            <input
                type="password"
                id="password"
                name="password"
                autocomplete="current-password"
                required
            >

            <button type="submit" class="admin-button">
                Zaloguj się
            </button>

        </form>

    </section>

    <a class="login-back" href="/">
        ← Powrót do strony głównej
    </a>

</main>

</body>
</html>