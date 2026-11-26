<?php
define('IS_VERCEL_RUNTIME', (bool)(getenv('VERCEL') || getenv('VERCEL_ENV')));
define('COOKIE_SESSION_NAME', 'rentease_sess');

function sessionSecret(): string
{
    return getenv('APP_SECRET') ?: hash('sha256', __FILE__ . 'RentEaseSessionKey_2026');
}

function loadCookieSession(): void
{
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
    }
    $raw = $_COOKIE[COOKIE_SESSION_NAME] ?? '';
    if ($raw === '' || strpos($raw, '.') === false) {
        return;
    }
    [$payloadB64, $sig] = explode('.', $raw, 2);
    $expected = hash_hmac('sha256', $payloadB64, sessionSecret());
    if (!hash_equals($expected, $sig)) {
        return;
    }
    $decoded = json_decode(base64_decode(strtr($payloadB64, '-_', '+/')), true);
    if (is_array($decoded)) {
        $_SESSION = $decoded;
    }
}

function syncSessionCookie(): void
{
    if (!IS_VERCEL_RUNTIME || headers_sent()) {
        return;
    }
    if (empty($_SESSION)) {
        setcookie(COOKIE_SESSION_NAME, '', [
            'expires' => time() - 3600,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return;
    }
    $json = json_encode($_SESSION);
    $payloadB64 = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    $sig = hash_hmac('sha256', $payloadB64, sessionSecret());
    setcookie(COOKIE_SESSION_NAME, $payloadB64 . '.' . $sig, [
        'expires' => time() + 86400 * 7,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

if (IS_VERCEL_RUNTIME) {
    loadCookieSession();
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Escape output safely for HTML contexts.
 */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect to a given path and terminate execution.
 */
function redirect(string $path): void
{
    syncSessionCookie();
    header("Location: $path");
    exit;
}

/**
 * Store a one-time flash alert message in session.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
    syncSessionCookie();
}

/**
 * Retrieve and clear the current flash alert message.
 */
function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    syncSessionCookie();
    return $flash;
}

/**
 * Check if a user is currently authenticated.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

/**
 * Return current user's role or null when logged out.
 */
function currentUserRole(): ?string
{
    return $_SESSION['role'] ?? null;
}

/**
 * Return current user's ID or null when logged out.
 */
function currentUserId(): ?int
{
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

/**
 * Check if current user has one of the given roles.
 */
function hasRole(array $roles): bool
{
    return isLoggedIn() && in_array(currentUserRole(), $roles, true);
}

/**
 * Require authentication before viewing or submitting a protected page.
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        setFlash('error', 'Please sign in first to access that page.');
        redirect('login.php');
    }
}

/**
 * Format currency amounts consistently.
 */
function formatMoney($amount): string
{
    return '৳ ' . number_format((float)$amount, 2);
}

/**
 * Render a styled status/role badge.
 */
function statusBadge(string $status): string
{
    $normalized = strtolower(trim($status));
    $label = ucwords(str_replace('_', ' ', $normalized));
    $map = [
        'available'   => 'badge-success',
        'active'      => 'badge-success',
        'resolved'    => 'badge-success',
        'admin'       => 'badge-primary',
        'owner'       => 'badge-info',
        'tenant'      => 'badge-neutral',
        'rented'      => 'badge-warning',
        'pending'     => 'badge-warning',
        'in_progress' => 'badge-info',
        'completed'   => 'badge-neutral',
        'cancelled'   => 'badge-danger',
        'cash'        => 'badge-neutral',
        'bank'        => 'badge-info',
        'online'      => 'badge-primary',
    ];
    $cls = $map[$normalized] ?? 'badge-neutral';
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

/**
 * Render star rating visual from 1 to 5.
 */
function renderStars(int $rating): string
{
    $rating = max(0, min(5, $rating));
    $filled = str_repeat('★', $rating);
    $empty = str_repeat('☆', 5 - $rating);
    return '<span class="stars" title="' . $rating . ' / 5">' . $filled . '<span class="stars-empty">' . $empty . '</span></span>';
}

/**
 * Sync property availability status based on active rentals.
 */
function syncPropertyStatus(PDO $pdo, int $propertyId): void
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Rentals WHERE property_id = ? AND status = 'active'");
    $stmt->execute([$propertyId]);
    $hasActive = (int)$stmt->fetchColumn() > 0;
    $newStatus = $hasActive ? 'rented' : 'available';

    $upd = $pdo->prepare("UPDATE Properties SET status = ? WHERE property_id = ?");
    $upd->execute([$newStatus, $propertyId]);
}

/**
 * Return local cover photo path for a property card/thumbnail.
 */
function propertyImage(int $propertyId): string
{
    $images = [
        'assets/images/prop-1.jpg',
        'assets/images/prop-2.jpg',
        'assets/images/prop-3.jpg',
        'assets/images/prop-4.jpg',
    ];
    $idx = max(0, $propertyId - 1) % count($images);
    return $images[$idx];
}

/**
 * Return uppercase initials for avatar chips.
 */
function userInitials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    if (!$parts || $parts[0] === '') {
        return 'U';
    }
    $first = strtoupper(substr($parts[0], 0, 1));
    $second = isset($parts[1]) ? strtoupper(substr($parts[1], 0, 1)) : '';
    return $first . $second;
}
