<?php

require_once __DIR__ . '/../config/database.php';

// Maksymalny czas nieaktywności: 30 minut
const ADMIN_IDLE_TIMEOUT = 30 * 60;

// Maksymalny czas sesji: 8 godzin
const ADMIN_ABSOLUTE_TIMEOUT = 8 * 60 * 60;


/**
 * Uruchomienie zabezpieczonej sesji.
 */
function startAdminSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string)ADMIN_ABSOLUTE_TIMEOUT);

    $isHttps =
        !empty($_SERVER['HTTPS'])
        && strtolower($_SERVER['HTTPS']) !== 'off'
        && $_SERVER['HTTPS'] !== '0';

    session_name('TIMSERWIS_ADMIN');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    if (!session_start()) {

        http_response_code(503);

        exit('Nie udało się uruchomić sesji.');
    }
}


/**
 * Unieważnienie dotychczasowej sesji.
 */
function clearAdminSession(): void
{
    startAdminSession();

    $_SESSION = [];

    if (!session_regenerate_id(true)) {

        session_destroy();

        http_response_code(503);

        exit('Nie udało się odnowić sesji.');
    }
}


/**
 * Sprawdzenie, czy administrator jest zalogowany.
 */
function isAdminLoggedIn(): bool
{
    startAdminSession();

    if (!isset($_SESSION['admin_id'])) {
        return false;
    }

    $now = time();

    $adminId = $_SESSION['admin_id'];

    $loginTime = $_SESSION['login_time'] ?? null;

    $lastActivity = $_SESSION['last_activity'] ?? null;

    $fingerprint = $_SESSION['password_fingerprint'] ?? null;

    // Sprawdzenie danych sesji

    if (
        !is_int($adminId)
        || $adminId < 1
        || !is_int($loginTime)
        || !is_int($lastActivity)
        || !is_string($fingerprint)
        || $loginTime > $now
        || $lastActivity > $now
    ) {

        clearAdminSession();

        return false;
    }

    // Limit nieaktywności

    if ($now - $lastActivity >= ADMIN_IDLE_TIMEOUT) {

        clearAdminSession();

        return false;
    }

    // Maksymalny czas sesji

    if ($now - $loginTime >= ADMIN_ABSOLUTE_TIMEOUT) {

        clearAdminSession();

        return false;
    }

    // Sprawdzenie aktualności konta i hasła

    try {

        $db = getDatabaseConnection();

        $stmt = $db->prepare(
            'SELECT password_hash
             FROM admins
             WHERE id = :id'
        );

        $stmt->execute([
            'id' => $adminId
        ]);

        $admin = $stmt->fetch();

        if (!$admin) {

            clearAdminSession();

            return false;
        }

        $currentFingerprint = hash(
            'sha256',
            $admin['password_hash']
        );

        // Jeżeli hasło zostało zmienione,
        // stara sesja przestaje być ważna.

        if (!hash_equals(
            $currentFingerprint,
            $fingerprint
        )) {

            clearAdminSession();

            return false;
        }

    } catch (Throwable $e) {

        error_log(
            'Błąd weryfikacji sesji: ' . $e->getMessage()
        );

        http_response_code(503);

        exit('Panel administratora jest chwilowo niedostępny.');
    }

    // Aktualizacja czasu ostatniej aktywności

    $_SESSION['last_activity'] = $now;

    return true;
}


/**
 * Ochrona stron panelu administratora.
 */
function requireAdmin(): void
{
    header('Cache-Control: no-store');

    if (!isAdminLoggedIn()) {

        header(
            'Location: /admin/login.php',
            true,
            303
        );

        exit;
    }
}


/**
 * Token CSRF przeznaczony do wylogowania.
 */
function getLogoutToken(): string
{
    startAdminSession();

    if (empty($_SESSION['logout_csrf'])) {

        $_SESSION['logout_csrf'] =
            bin2hex(random_bytes(32));
    }

    return $_SESSION['logout_csrf'];
}