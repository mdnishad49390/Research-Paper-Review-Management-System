<?php
/**
 * Oracle connection helper.
 *
 * Credentials and the connection string come from api/config.php so they can
 * be supplied through environment variables or config.local.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Create and return an Oracle connection.
 *
 * @return resource|object
 */
function get_db_connection()
{
    $config = rpms_config();

    $conn = @oci_connect(
        $config['db_user'],
        $config['db_password'],
        $config['db_connection'],
        $config['db_charset']
    );

    if ($conn === false) {
        $error = oci_error();
        error_log('[RPRMS] Oracle connection failed: ' . ($error['message'] ?? 'unknown error'));

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode([
            'success' => false,
            'error'   => 'Database connection failed.',
        ]);

        exit;
    }

    // Keep date/time representations consistent across endpoints.
    $sessionStmt = @oci_parse($conn, "ALTER SESSION SET NLS_DATE_FORMAT = 'YYYY-MM-DD HH24:MI:SS'");
    if ($sessionStmt !== false) {
        @oci_execute($sessionStmt);
        @oci_free_statement($sessionStmt);
    }

    return $conn;
}
