<?php

function getAppConfig(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    // Główny katalog aplikacji

    $appRoot = realpath(dirname(__DIR__));

    if ($appRoot === false) {
        throw new RuntimeException(
            'Nie znaleziono katalogu aplikacji.'
        );
    }

    $parentDirectory = dirname($appRoot);

    // Rozpoznanie struktury hostingu LH.pl

    if (basename($parentDirectory) === 'public_html') {

        // Środowisko produkcyjne

        $publicRoot = $parentDirectory;
        $privateRoot = dirname($parentDirectory);

    } else {

        // Środowisko lokalne

        $publicRoot = $appRoot;
        $privateRoot = $parentDirectory;

    }

    // Lokalizacja prywatnej konfiguracji

    $configPath = $privateRoot
        . '/timserwis_config/config.php';

    $realPath = realpath($configPath);

    if (
        $realPath === false
        || !is_readable($realPath)
        || !is_file($realPath)
    ) {
        throw new RuntimeException(
            'Nie znaleziono konfiguracji aplikacji.'
        );
    }

    // Zabezpieczenie przed dostępem publicznym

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

    // Wczytanie konfiguracji

    $loadedConfig = require $realPath;

    if (!is_array($loadedConfig)) {
        throw new RuntimeException(
            'Nieprawidłowy format konfiguracji.'
        );
    }

    // Wymagane ustawienia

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

    // Sprawdzenie katalogu multimediów

    if (!is_string($loadedConfig['media_storage_dir'])) {
        throw new RuntimeException(
            'Nieprawidłowa konfiguracja multimediów.'
        );
    }

    $mediaPath = realpath(
        $loadedConfig['media_storage_dir']
    );

    if (
        $mediaPath === false
        || !is_dir($mediaPath)
    ) {
        throw new RuntimeException(
            'Nie znaleziono katalogu multimediów.'
        );
    }

    // Multimedia również muszą znajdować się
    // poza katalogiem publicznym.

    if (
        $mediaPath === $publicRoot
        || str_starts_with(
            $mediaPath,
            $publicRoot . DIRECTORY_SEPARATOR
        )
    ) {
        throw new RuntimeException(
            'Nieprawidłowa lokalizacja multimediów.'
        );
    }

    $loadedConfig['media_storage_dir'] = $mediaPath;

    $config = $loadedConfig;

    return $config;
}