<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/admin/media.php';
require_once __DIR__ . '/admin/auth.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

// Dozwolone metody HTTP

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'HEAD'], true)) {

    http_response_code(405);

    header('Allow: GET, HEAD');

    exit;
}

// Pobranie nazwy pliku

$filename = $_GET['file'] ?? '';

if (
    !is_string($filename)
    || !preg_match(
        '~\A[a-f0-9]{32}\.(jpg|png|webp|mp4|webm)\z~',
        $filename
    )
) {

    http_response_code(404);

    exit;
}

// Identyfikator pliku zapisany w MySQL

$storedPath = '/uploads/posts/' . $filename;

try {

    $db = getDatabaseConnection();

    // Sprawdzenie aktualności przypisanej do pliku

    $stmt = $db->prepare(
        "SELECT
            CASE
                WHEN p.status = 'published'
                    AND p.published_at IS NOT NULL
                    AND p.published_at <= NOW()
                THEN 1
                ELSE 0
            END AS is_public
         FROM post_media m
         INNER JOIN posts p ON p.id = m.post_id
         WHERE m.file_path = :file_path
           AND m.media_type IN ('image', 'video')
         ORDER BY is_public DESC
         LIMIT 1"
    );

    $stmt->execute([
        'file_path' => $storedPath
    ]);

    $media = $stmt->fetch();

    // Plik nie jest przypisany do żadnej aktualności

    if (!$media) {

        http_response_code(404);

        exit;
    }

    // Dostęp do szkiców tylko dla administratora

    if ((int)$media['is_public'] !== 1) {

        $allowed = isAdminLoggedIn();

        if (session_status() === PHP_SESSION_ACTIVE) {

            session_write_close();
        }

        if (!$allowed) {

            http_response_code(404);

            exit;
        }
    }

    // Pobranie rzeczywistej ścieżki

    $filePath = getPostMediaDirectory() . $filename;

    if (
        !is_file($filePath)
        || is_link($filePath)
        || !is_readable($filePath)
    ) {

        http_response_code(404);

        exit;
    }

} catch (Throwable $e) {

    error_log(
        'Błąd dostępu do pliku: ' . $e->getMessage()
    );

    http_response_code(500);

    exit;
}

// Ustalenie formatu pliku

$extension = strtolower(
    pathinfo($filename, PATHINFO_EXTENSION)
);

$mimeTypes = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'mp4' => 'video/mp4',
    'webm' => 'video/webm'
];

$mimeType = $mimeTypes[$extension] ?? null;

if ($mimeType === null) {

    http_response_code(404);

    exit;
}

// Otwarcie pliku

$file = @fopen($filePath, 'rb');

if ($file === false) {

    http_response_code(404);

    exit;
}

$stat = fstat($file);

if ($stat === false || $stat['size'] <= 0) {

    fclose($file);

    http_response_code(404);

    exit;
}

$fileSize = $stat['size'];

// Domyślnie przesyłamy cały plik

$start = 0;
$end = $fileSize - 1;

$partial = false;

// Obsługa żądań fragmentów pliku HTTP Range

$range = $_SERVER['HTTP_RANGE'] ?? '';

if (
    $method === 'GET'
    && !isset($_SERVER['HTTP_IF_RANGE'])
    && preg_match(
        '/\Abytes=(\d*)-(\d*)\z/i',
        $range,
        $matches
    )
) {

    if ($matches[1] === '') {

        // Żądanie końcowych bajtów pliku

        $suffixLength = (int)$matches[2];

        if ($suffixLength <= 0) {

            fclose($file);

            http_response_code(416);

            header("Content-Range: bytes */$fileSize");

            exit;
        }

        $start = max(0, $fileSize - $suffixLength);

    } else {

        $start = (int)$matches[1];

        if ($matches[2] !== '') {

            $end = min(
                (int)$matches[2],
                $fileSize - 1
            );
        }
    }

    // Walidacja zakresu

    if (
        $start >= $fileSize
        || $start < 0
        || $end < $start
    ) {

        fclose($file);

        http_response_code(416);

        header("Content-Range: bytes */$fileSize");

        exit;
    }

    $partial = true;
}

$length = $end - $start + 1;

if (fseek($file, $start) !== 0) {

    fclose($file);

    http_response_code(500);

    exit;
}

// Przygotowanie odpowiedzi

ini_set('zlib.output_compression', '0');

while (ob_get_level() > 0) {

    if (!@ob_end_clean()) {
        break;
    }
}

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

header('Content-Type: ' . $mimeType);

header('Accept-Ranges: bytes');

header('Content-Length: ' . $length);

header(
    'Content-Disposition: inline; filename="' . $filename . '"'
);

// Odpowiedź częściowa

if ($partial) {

    http_response_code(206);

    header(
        "Content-Range: bytes $start-$end/$fileSize"
    );

} else {

    http_response_code(200);
}

// HEAD zwraca jedynie nagłówki

if ($method === 'HEAD') {

    fclose($file);

    exit;
}

// Przesyłanie pliku fragmentami po 1 MB

$remaining = $length;

while (
    $remaining > 0
    && !feof($file)
    && !connection_aborted()
) {

    $chunk = fread(
        $file,
        min(1024 * 1024, $remaining)
    );

    if ($chunk === false || $chunk === '') {
        break;
    }

    echo $chunk;

    $remaining -= strlen($chunk);

    flush();
}

fclose($file);

exit;