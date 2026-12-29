<?php

function getAppConfig(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $appRoot = realpath(dirname(__DIR__));

    if ($appRoot === false) {
        throw new RuntimeException(
            'Nie znaleziono katalogu aplikacji.'
        );
    }

    $parentDirectory = dirname($appRoot);

    $isProduction =
        PHP_SAPI !== 'cli-server'
        && basename($parentDirectory) === 'public_html';

    // Wybór środowiska

    if ($isProduction) {

        $privateRoot = $appRoot . '/private';

        $configPath = $privateRoot . '/config.php';

        $expectedMediaPath = $privateRoot . '/media';

    } else {

        $configPath = $parentDirectory
            . '/timserwis_config/config.php';

        $expectedMediaPath = $parentDirectory
            . '/timserwis_media';
    }

    // Sprawdzenie konfiguracji

    $realPath = realpath($configPath);

    if (
        $realPath === false
        || !is_file($realPath)
        || !is_readable($realPath)
    ) {
        throw new RuntimeException(
            'Nie znaleziono konfiguracji aplikacji.'
        );
    }

    // Sprawdzenie lokalizacji

    if ($isProduction) {

        if ($realPath !== $privateRoot . '/config.php') {
            throw new RuntimeException(
                'Nieprawidłowa lokalizacja konfiguracji.'
            );
        }

    } else {

        if (
            str_starts_with(
                $realPath,
                $appRoot . DIRECTORY_SEPARATOR
            )
        ) {
            throw new RuntimeException(
                'Konfiguracja znajduje się w katalogu publicznym.'
            );
        }
    }

    // Wczytanie ustawień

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

    // Sprawdzenie katalogu multimediów

    if (!is_string($loadedConfig['media_storage_dir'])) {
        throw new RuntimeException(
            'Nieprawidłowa konfiguracja multimediów.'
        );
    }

    $mediaPath = realpath(
        $loadedConfig['media_storage_dir']
    );

    $expectedMediaPath = realpath($expectedMediaPath);

    if (
        $mediaPath === false
        || $expectedMediaPath === false
        || !is_dir($mediaPath)
        || $mediaPath !== $expectedMediaPath
    ) {
        throw new RuntimeException(
            'Nieprawidłowy katalog multimediów.'
        );
    }

    if (
        $isProduction
        && $mediaPath !== $privateRoot . '/media'
    ) {
        throw new RuntimeException(
            'Nieprawidłowa lokalizacja multimediów.'
        );
    }

    if (
        !$isProduction
        && str_starts_with(
            $mediaPath,
            $appRoot . DIRECTORY_SEPARATOR
        )
    ) {
        throw new RuntimeException(
            'Multimedia znajdują się w katalogu publicznym.'
        );
    }

    $loadedConfig['media_storage_dir'] = $mediaPath;

    $config = $loadedConfig;

    return $config;
}