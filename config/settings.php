<?php

function getAppConfig(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $configPath =
        dirname(__DIR__, 2)
        . '/timserwis_config/config.php';

    $realPath = realpath($configPath);

    $publicRoot = realpath(__DIR__ . '/..');

    if (
        $realPath === false
        || $publicRoot === false
        || !is_readable($realPath)
    ) {
        throw new RuntimeException(
            'Nie znaleziono konfiguracji aplikacji.'
        );
    }

    // Dane dostępowe nie mogą znajdować się
    // wewnątrz katalogu publicznego.

    if (
        $realPath === $publicRoot
        || str_starts_with(
            $realPath,
            $publicRoot . DIRECTORY_SEPARATOR
        )
    ) {
        throw new RuntimeException(
            'Nieprawidłowa lokalizacja konfiguracji.'
        );
    }

    $loadedConfig = require $realPath;

    if (!is_array($loadedConfig)) {
        throw new RuntimeException(
            'Nieprawidłowy format konfiguracji.'
        );
    }

    $required = [
        'db_host',
        'db_port',
        'db_name',
        'db_user',
        'db_password',
        'media_storage_dir'
    ];

    foreach ($required as $key) {

        if (!isset($loadedConfig[$key])) {
            throw new RuntimeException(
                'Brak wymaganych ustawień aplikacji.'
            );
        }
    }

    $config = $loadedConfig;

    return $config;
}