<?php
/**
 * Shared API bootstrap.
 *
 * - Starts the PHP session.
 * - Emits JSON headers.
 * - Suppresses raw PHP/Oracle errors from clients while logging them.
 * - Provides small helpers used by every endpoint.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

/**
 * Send a JSON response and terminate.
 */
function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send a JSON error response and terminate.
 */
function json_error(string $message, int $status = 400): void
{
    json_response(['success' => false, 'error' => $message], $status);
}

/**
 * Enforce an HTTP method.
 */
function require_method(string $method): void
{
    $actual = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $expected = strtoupper($method);

    if ($actual !== $expected) {
        header('Allow: ' . $expected);
        json_error('Method not allowed.', 405);
    }
}

/**
 * Parse a JSON request body. Returns an empty array for an empty body.
 */
function read_json_body(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);

    if (!is_array($data)) {
        json_error('Invalid JSON request body.', 400);
    }

    return $data;
}

/**
 * Return the authenticated user, or null.
 */
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    return [
        'user_id'      => (int) $_SESSION['user_id'],
        'username'     => (string) ($_SESSION['username'] ?? ''),
        'email'        => (string) ($_SESSION['email'] ?? ''),
        'role'         => strtoupper((string) ($_SESSION['role'] ?? '')),
        'display_name' => (string) ($_SESSION['display_name'] ?? ''),
        'author_id'    => isset($_SESSION['author_id']) ? (int) $_SESSION['author_id'] : null,
        'reviewer_id'  => isset($_SESSION['reviewer_id']) ? (int) $_SESSION['reviewer_id'] : null,
    ];
}

/**
 * Require an authenticated user, optionally restricted to roles.
 */
function require_auth(array $roles = []): array
{
    $user = current_user();

    if ($user === null) {
        json_error('Authentication required.', 401);
    }

    if ($roles !== [] && !in_array($user['role'], $roles, true)) {
        json_error('You do not have permission to perform this action.', 403);
    }

    return $user;
}

/**
 * Current CSRF token.
 */
function csrf_token(): string
{
    return (string) ($_SESSION['csrf_token'] ?? '');
}

/**
 * Validate the CSRF token on state-changing requests.
 */
function require_csrf(): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    $expected = csrf_token();

    if ($expected === '' || !is_string($sent) || !hash_equals($expected, $sent)) {
        json_error('Invalid or missing CSRF token. Refresh the page and try again.', 419);
    }
}

/**
 * Parse an Oracle statement, converting failures into exceptions.
 *
 * @return resource|object
 */
function oci_parse_or_throw($conn, string $sql)
{
    $stmt = @oci_parse($conn, $sql);

    if ($stmt === false) {
        $error = oci_error($conn);
        throw new RuntimeException($error['message'] ?? 'Oracle parse failed.');
    }

    return $stmt;
}

/**
 * Execute an Oracle statement, converting failures into exceptions.
 *
 * @param resource|object $stmt
 */
function oci_execute_or_throw($stmt, int $mode = OCI_COMMIT_ON_SUCCESS): void
{
    if (!@oci_execute($stmt, $mode)) {
        $error = oci_error($stmt);
        throw new RuntimeException($error['message'] ?? 'Oracle execution failed.');
    }
}

/**
 * Log an exception and return a generic server error.
 */
function fail_server(Throwable $e): void
{
    error_log('[RPRMS] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_error('A server error occurred. Please try again.', 500);
}

set_exception_handler(static function (Throwable $e): void {
    error_log(
        '[RPRMS] Unhandled exception: ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine()
    );

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode([
        'success' => false,
        'error'   => 'A server error occurred. Please try again.',
    ]);
});
