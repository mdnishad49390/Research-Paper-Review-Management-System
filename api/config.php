<?php
/**
 * RPRMS runtime configuration.
 *
 * Values are read from environment variables so credentials do not have to be
 * committed. The existing local Oracle XE values are kept as development
 * defaults; override them in production:
 *
 *   RPRMS_DB_USER, RPRMS_DB_PASSWORD, RPRMS_DB_CONNECTION, RPRMS_DB_CHARSET
 *
 * You can also create api/config.local.php returning an array of overrides;
 * that file is ignored by git.
 */

declare(strict_types=1);

function rpms_config(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $config = [
        'db_user'       => getenv('RPRMS_DB_USER') ?: 'rpms',
        'db_password'   => getenv('RPRMS_DB_PASSWORD') ?: 'rpms123',
        'db_connection' => getenv('RPRMS_DB_CONNECTION') ?: 'Nishad:1521/XE',
        'db_charset'    => getenv('RPRMS_DB_CHARSET') ?: 'AL32UTF8',

        'upload_dir'                 => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads',
        'upload_max_bytes'           => 10 * 1024 * 1024, // 10 MB
        'upload_allowed_extensions'  => ['pdf', 'docx'],
        'upload_allowed_mime_types'  => [
            'application/pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
    ];

    $localConfig = __DIR__ . '/config.local.php';
    if (is_file($localConfig)) {
        $overrides = require $localConfig;
        if (is_array($overrides)) {
            $config = array_merge($config, $overrides);
        }
    }

    return $config;
}
