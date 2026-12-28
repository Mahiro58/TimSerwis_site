<?php

const LOGIN_ACCOUNT_LIMIT = 5;
const LOGIN_IP_LIMIT = 20;
const LOGIN_WINDOW_SECONDS = 15 * 60;

/**
 * Pobranie adresu IP użytkownika.
 */
function getClientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    return filter_var($ip, FILTER_VALIDATE_IP)
        ? $ip
        : 'unknown';
}

/**
 * Sprawdzenie i zarejestrowanie kolejnej próby logowania.
 */
function reserveLoginAttempt(
    PDO $db,
    string $accountKey
): bool
{
    $limits = [
        hash('sha256', 'ip:' . getClientIp())
            => LOGIN_IP_LIMIT,

        hash('sha256', 'account:' . $accountKey)
            => LOGIN_ACCOUNT_LIMIT
    ];

    // Stała kolejność blokowania rekordów

    ksort($limits);

    $now = time();

    $db->beginTransaction();

    try {

        // Utworzenie liczników, jeśli jeszcze nie istnieją

        $insert = $db->prepare(
            'INSERT INTO login_limits
                (bucket, attempts, expires_at)
             VALUES (?, 0, ?)
             ON DUPLICATE KEY UPDATE bucket = bucket'
        );

        $select = $db->prepare(
            'SELECT attempts, expires_at
             FROM login_limits
             WHERE bucket = ?
             FOR UPDATE'
        );

        $update = $db->prepare(
            'UPDATE login_limits
             SET attempts = ?,
                 expires_at = ?
             WHERE bucket = ?'
        );

        $states = [];

        foreach ($limits as $bucket => $limit) {

            $insert->execute([
                $bucket,
                $now + LOGIN_WINDOW_SECONDS
            ]);

            $select->execute([$bucket]);

            $row = $select->fetch();

            if (!$row) {
                throw new RuntimeException(
                    'Nie udało się odczytać limitu logowania.'
                );
            }

            $attempts = (int)$row['attempts'];
            $expiresAt = (int)$row['expires_at'];

            // Reset po upływie okna czasowego

            if ($expiresAt <= $now) {

                $attempts = 0;

                $expiresAt =
                    $now + LOGIN_WINDOW_SECONDS;
            }

            // Sprawdzenie limitu

            if ($attempts >= $limit) {

                $db->rollBack();

                return false;
            }

            $states[$bucket] = [
                'attempts' => $attempts + 1,
                'expires_at' => $expiresAt
            ];
        }

        // Zapisanie prób w obu licznikach

        foreach ($states as $bucket => $state) {

            $update->execute([
                $state['attempts'],
                $state['expires_at'],
                $bucket
            ]);
        }

        $db->commit();

        return true;

    } catch (Throwable $e) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $e;
    }
}