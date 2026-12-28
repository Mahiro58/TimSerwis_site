<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';

requireAdmin();

if (empty($_SESSION['password_csrf'])) {
    $_SESSION['password_csrf'] = bin2hex(random_bytes(32));
}

$error = '';

$success = $_SESSION['password_success'] ?? '';

unset($_SESSION['password_success']);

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
        || !hash_equals($_SESSION['password_csrf'], $token)
    ) {
        http_response_code(403);
        exit('Nieprawidłowy token CSRF.');
    }

    // Pobranie danych

    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Walidacja

    if (
        !is_string($currentPassword)
        || !is_string($newPassword)
        || !is_string($confirmPassword)
    ) {

        $error = 'Nieprawidłowe dane formularza.';

    } elseif (
        $currentPassword === ''
        || $newPassword === ''
        || $confirmPassword === ''
    ) {

        $error = 'Wszystkie pola są wymagane.';

    } elseif (mb_strlen($newPassword, 'UTF-8') < 12) {

        $error = 'Nowe hasło musi mieć minimum 12 znaków.';

    } elseif (
        strlen($newPassword) > 72
        || str_contains($newPassword, "\0")
    ) {

        $error = 'Nowe hasło przekracza dopuszczalny rozmiar lub zawiera niedozwolony znak.';

    } elseif ($newPassword !== $confirmPassword) {

        $error = 'Nowe hasła nie są identyczne.';

    } else {

        try {

            $db = getDatabaseConnection();

            // Pobranie obecnego hasha

            $stmt = $db->prepare(
                'SELECT password_hash
                 FROM admins
                 WHERE id = :id'
            );

            $stmt->execute([
                'id' => $_SESSION['admin_id']
            ]);

            $admin = $stmt->fetch();

            // Sprawdzenie obecnego hasła

            if (
                !$admin
                || !password_verify(
                    $currentPassword,
                    $admin['password_hash']
                )
            ) {

                $error = 'Obecne hasło jest nieprawidłowe.';

            } elseif (
                password_verify(
                    $newPassword,
                    $admin['password_hash']
                )
            ) {

                $error = 'Nowe hasło musi różnić się od obecnego.';

            } else {

                // Wygenerowanie nowego hasha

                $newHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                // Aktualizacja hasła

                $stmt = $db->prepare(
                    'UPDATE admins
                     SET password_hash = :password_hash
                     WHERE id = :id
                       AND BINARY password_hash = BINARY :old_hash'
                );

                $stmt->execute([
                    'password_hash' => $newHash,
                    'id' => $_SESSION['admin_id'],
                    'old_hash' => $admin['password_hash']
                ]);

                if ($stmt->rowCount() !== 1) {

                    $error = 'Hasło zostało zmienione w innej sesji. Spróbuj ponownie.';

                } else {

                    // Zmiana identyfikatora sesji

                    // Zachowanie aktualnej sesji po zmianie hasła

                    $_SESSION['password_fingerprint'] = hash(
                        'sha256',
                        $newHash
                    );

                    if (!session_regenerate_id(true)) {

                        clearAdminSession();

                        header(
                            'Location: /admin/login.php',
                            true,
                            303
                        );

                        exit;
                    }

                    // Odnowienie tokena CSRF

                    unset($_SESSION['password_csrf']);

                    $_SESSION['password_success'] =
                        'Hasło zostało pomyślnie zmienione.';

                    header(
                        'Location: /admin/change-password.php',
                        true,
                        303
                    );

                    exit;
                }
            }

        } catch (Throwable $e) {

            error_log(
                'Błąd zmiany hasła: ' . $e->getMessage()
            );

            $error = 'Nie udało się zmienić hasła.';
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

    <title>Zmiana hasła - TimSerwis</title>

    <link rel="stylesheet" href="/admin/admin.css">

</head>

<body>

<main class="admin-container">

    <header class="admin-header">

        <h1>Zmiana hasła</h1>

        <a href="/admin/dashboard.php">
            Panel główny
        </a>

    </header>

    <?php if ($error !== ''): ?>

        <p class="form-error" role="alert">
            <?= escapeValue($error) ?>
        </p>

    <?php endif; ?>

    <?php if ($success !== ''): ?>

        <p class="form-success" role="status">
            <?= escapeValue($success) ?>
        </p>

    <?php endif; ?>

    <form method="POST" class="post-form password-form">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeValue($_SESSION['password_csrf']) ?>"
        >

        <label for="current-password">
            Obecne hasło
        </label>

        <input
            type="password"
            id="current-password"
            name="current_password"
            autocomplete="current-password"
            required
        >

        <label for="new-password">
            Nowe hasło
        </label>

        <input
            type="password"
            id="new-password"
            name="new_password"
            autocomplete="new-password"
            minlength="12"
            required
        >

        <small>
            Hasło musi zawierać minimum 12 znaków.
        </small>

        <label for="confirm-password">
            Powtórz nowe hasło
        </label>

        <input
            type="password"
            id="confirm-password"
            name="confirm_password"
            autocomplete="new-password"
            minlength="12"
            required
        >

        <button type="submit" class="admin-button">
            Zmień hasło
        </button>

    </form>

</main>

</body>
</html>