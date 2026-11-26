<?php
$rootDir = dirname(__DIR__);
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = ltrim($requestPath, '/');

if ($file === '' || $file === 'index.php') {
    $file = 'index.php';
}

if ($file === 'styles.css') {
    header('Content-Type: text/css; charset=UTF-8');
    readfile($rootDir . '/styles.css');
    exit;
}

if (strpos($file, 'assets/images/') === 0 && preg_match('/^assets\/images\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/', $file)) {
    $imgPath = $rootDir . '/' . $file;
    if (is_file($imgPath)) {
        $ext = strtolower(pathinfo($imgPath, PATHINFO_EXTENSION));
        $mimeMap = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];
        header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
        header('Cache-Control: public, max-age=86400');
        readfile($imgPath);
        exit;
    }
}

$allowedPages = [
    'index.php',
    'login.php',
    'register.php',
    'logout.php',
    'users.php',
    'properties.php',
    'rentals.php',
    'payments.php',
    'maintenance.php',
    'reviews.php',
];

if (!in_array($file, $allowedPages, true)) {
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

$_SERVER['PHP_SELF'] = '/' . $file;
chdir($rootDir);
require $rootDir . '/' . $file;
