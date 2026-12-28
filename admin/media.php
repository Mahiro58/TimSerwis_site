<?php

const MAX_POST_IMAGES = 10;
const MAX_IMAGE_SIZE = 5 * 1024 * 1024;

class MediaUploadException extends RuntimeException
{
}

function uploadPostImage(array $file): string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new MediaUploadException(
            'Nie udało się przesłać zdjęcia.'
        );
    }

    if ($file['size'] > MAX_IMAGE_SIZE) {
        throw new MediaUploadException(
            'Każde zdjęcie może mieć maksymalnie 5 MB.'
        );
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mimeType = $finfo->file($file['tmp_name']);

    if (!isset($allowedTypes[$mimeType])) {
        throw new MediaUploadException(
            'Dozwolone formaty zdjęć: JPG, PNG, WEBP.'
        );
    }

    if (@getimagesize($file['tmp_name']) === false) {
        throw new MediaUploadException(
            'Przesłany plik nie jest poprawnym zdjęciem.'
        );
    }

    $filename = bin2hex(random_bytes(16))
        . '.'
        . $allowedTypes[$mimeType];

    $uploadDirectory = __DIR__ . '/../uploads/posts/';

    if (!is_dir($uploadDirectory)) {
        if (
            !mkdir($uploadDirectory, 0755, true)
            && !is_dir($uploadDirectory)
        ) {
            throw new RuntimeException(
                'Nie można utworzyć folderu multimediów.'
            );
        }
    }

    $destination = $uploadDirectory . $filename;

    if (!move_uploaded_file(
        $file['tmp_name'],
        $destination
    )) {
        throw new RuntimeException(
            'Nie udało się zapisać zdjęcia.'
        );
    }

    return '/uploads/posts/' . $filename;
}

function normalizeUploadedFiles(array $files): array
{
    $normalized = [];

    foreach ($files['error'] as $index => $error) {

        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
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

function deletePostMediaFile(string $path): void
{
    if (!preg_match(
        '~\A/uploads/posts/[a-f0-9]{32}\.(jpg|png|webp)\z~',
        $path
    )) {
        return;
    }

    $fullPath = __DIR__ . '/..' . $path;

    if (is_file($fullPath)) {
        if (!unlink($fullPath)) {
            error_log('Nie udało się usunąć pliku: ' . $path);
        }
    }
}