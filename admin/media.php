<?php

const MAX_POST_IMAGES = 10;
const MAX_POST_VIDEOS = 3;
const MAX_POST_YOUTUBE = 3;

const MAX_IMAGE_SIZE = 5 * 1024 * 1024;
const MAX_VIDEO_SIZE = 50 * 1024 * 1024;

class MediaUploadException extends RuntimeException
{
}

function getPostMediaDirectory(): string
{
    $configured = getenv('MEDIA_STORAGE_DIR');

    $directory = $configured !== false && $configured !== ''
        ? $configured
        : dirname(__DIR__, 2) . '/timserwis_media';

    if (!is_dir($directory)) {

        if (
            !mkdir($directory, 0750, true)
            && !is_dir($directory)
        ) {
            throw new RuntimeException(
                'Nie można utworzyć katalogu multimediów.'
            );
        }
    }

    $realDirectory = realpath($directory);

    $publicRoot = realpath(__DIR__ . '/..');

    if ($realDirectory === false || $publicRoot === false) {

        throw new RuntimeException(
            'Nieprawidłowa konfiguracja katalogu multimediów.'
        );
    }

    // Katalog nie może znajdować się wewnątrz strony

    if (
        $realDirectory === $publicRoot
        || str_starts_with(
            $realDirectory,
            $publicRoot . DIRECTORY_SEPARATOR
        )
    ) {
        throw new RuntimeException(
            'Multimedia muszą znajdować się poza katalogiem publicznym.'
        );
    }

    return $realDirectory . DIRECTORY_SEPARATOR;
}

function uploadPostMedia(array $file, string $mediaType): string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new MediaUploadException(
            'Nie udało się przesłać pliku. Sprawdź jego rozmiar.'
        );
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new MediaUploadException(
            'Nieprawidłowy przesłany plik.'
        );
    }

    if ($mediaType === 'image') {

        $maxSize = MAX_IMAGE_SIZE;

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

    } elseif ($mediaType === 'video') {

        $maxSize = MAX_VIDEO_SIZE;

        $allowedTypes = [
            'video/mp4' => 'mp4',
            'video/webm' => 'webm'
        ];

    } else {

        throw new MediaUploadException(
            'Nieobsługiwany rodzaj multimediów.'
        );

    }

    $size = filesize($file['tmp_name']);

    if ($size === false || $size === 0 || $size > $maxSize) {
        throw new MediaUploadException(
            'Nieprawidłowy rozmiar pliku. Maksymalnie: '
            . ($maxSize / 1024 / 1024)
            . ' MB.'
        );
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mimeType = $finfo->file($file['tmp_name']);

    if (!isset($allowedTypes[$mimeType])) {
        throw new MediaUploadException(
            'Niedozwolony format pliku.'
        );
    }

    if (
        $mediaType === 'image'
        && @getimagesize($file['tmp_name']) === false
    ) {
        throw new MediaUploadException(
            'Przesłany plik nie jest poprawnym zdjęciem.'
        );
    }

    $filename = bin2hex(random_bytes(16))
        . '.'
        . $allowedTypes[$mimeType];

    $uploadDirectory = __DIR__ . '/../uploads/posts/';

    $uploadDirectory = getPostMediaDirectory();

    if (!move_uploaded_file(
        $file['tmp_name'],
        $uploadDirectory . $filename
    )) {
        throw new RuntimeException(
            'Nie udało się zapisać pliku.'
        );
    }

    return '/uploads/posts/' . $filename;
}

function uploadPostImage(array $file): string
{
    return uploadPostMedia($file, 'image');
}

function uploadPostVideo(array $file): string
{
    return uploadPostMedia($file, 'video');
}

function normalizeUploadedFiles(array $files): array
{
    $normalized = [];

    if (!isset($files['error']) || !is_array($files['error'])) {
        throw new MediaUploadException(
            'Nieprawidłowa struktura przesłanych plików.'
        );
    }

    foreach ($files['error'] as $index => $error) {

        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        foreach (['name', 'type', 'tmp_name', 'size'] as $field) {

            if (
                !isset($files[$field][$index])
                || is_array($files[$field][$index])
            ) {
                throw new MediaUploadException(
                    'Nieprawidłowe dane przesłanego pliku.'
                );
            }
        }

        if (!is_int($error)) {
            throw new MediaUploadException(
                'Nieprawidłowy status przesłanego pliku.'
            );
        }

        $normalized[] = [
            'name' => $files['name'][$index],
            'type' => $files['type'][$index],
            'tmp_name' => $files['tmp_name'][$index],
            'error' => $error,
            'size' => $files['size'][$index]
        ];
    }

    return $normalized;
}

function extractYouTubeId(string $url): ?string
{
    $parts = parse_url(trim($url));

    if ($parts === false) {
        return null;
    }

    $scheme = strtolower($parts['scheme'] ?? '');
    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '';

    if (
        !in_array($scheme, ['http', 'https'], true)
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['port'])
    ) {
        return null;
    }

    $videoId = null;

    if ($host === 'youtu.be') {

        $videoId = trim($path, '/');

    } elseif (in_array($host, [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'youtube-nocookie.com',
        'www.youtube-nocookie.com'
    ], true)) {

        if ($path === '/watch') {

            parse_str($parts['query'] ?? '', $query);

            $videoId = $query['v'] ?? null;

        } elseif (preg_match(
            '~^/(?:shorts|embed|live)/([^/]+)/?$~',
            $path,
            $matches
        )) {

            $videoId = $matches[1];

        }
    }

    if (
        !is_string($videoId)
        || !preg_match('/\A[A-Za-z0-9_-]{11}\z/', $videoId)
    ) {
        return null;
    }

    return $videoId;
}

function normalizeYouTubeUrl(string $url): string
{
    $videoId = extractYouTubeId($url);

    if ($videoId === null) {
        throw new MediaUploadException(
            'Nieprawidłowy adres filmu YouTube.'
        );
    }

    return 'https://www.youtube.com/watch?v=' . $videoId;
}

function deletePostMediaFile(string $path): void
{
    if (!preg_match(
        '~\A/uploads/posts/([a-f0-9]{32}\.(jpg|png|webp|mp4|webm))\z~',
        $path,
        $matches
    )) {
        return;
    }

    try {

        $fullPath = getPostMediaDirectory() . $matches[1];

        if (is_file($fullPath)) {

            if (!unlink($fullPath)) {

                error_log(
                    'Nie udało się usunąć multimediów: ' . $path
                );
            }
        }

    } catch (Throwable $e) {

        error_log(
            'Błąd usuwania multimediów: ' . $e->getMessage()
        );
    }
}