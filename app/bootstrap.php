<?php
declare(strict_types=1);

/*
 * Inicialização do SuperaHome: carrega configuração, classes e sessão.
 */

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config/config.local.php';
if (!is_file($configFile)) {
    http_response_code(500);
    echo 'Configuração ausente: config/config.local.php não encontrado.';
    exit;
}

/** @var array<string,mixed> $CONFIG */
$CONFIG = require $configFile;

if (!empty($CONFIG['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

date_default_timezone_set($CONFIG['timezone'] ?? 'America/Sao_Paulo');

require APP_ROOT . '/app/helpers.php';
require APP_ROOT . '/app/Database.php';
require APP_ROOT . '/app/Crypto.php';
require APP_ROOT . '/app/Csrf.php';
require APP_ROOT . '/app/Auth.php';
require APP_ROOT . '/app/Homes.php';
require APP_ROOT . '/app/connectors/Connector.php';
require APP_ROOT . '/app/Cache.php';
require APP_ROOT . '/app/connectors/DemoConnector.php';
require APP_ROOT . '/app/connectors/TuyaConnector.php';
require APP_ROOT . '/app/connectors/registry.php';

// Sessão segura
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('superahome_sid');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => base_path() . '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// Cabeçalhos de segurança
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
