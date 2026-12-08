<?php
// Gera config/config.local.php a partir das variáveis de ambiente (Secrets do GitHub).
declare(strict_types=1);

$required = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'APP_KEY', 'SETUP_TOKEN'];
$missing = array_values(array_filter($required, fn ($k) => (string) getenv($k) === ''));
if ($missing) {
    fwrite(STDERR, '::error::Secrets ausentes no GitHub: ' . implode(', ', $missing) . PHP_EOL);
    exit(1);
}
if (strlen((string) getenv('APP_KEY')) < 32) {
    fwrite(STDERR, "::error::APP_KEY precisa ter pelo menos 32 caracteres.\n");
    exit(1);
}

$config = [
    'debug'       => getenv('APP_DEBUG') === 'true',
    'timezone'    => 'America/Sao_Paulo',
    'pretty_urls' => getenv('PRETTY_URLS') !== 'false',
    'app_key'     => getenv('APP_KEY'),
    'setup_token' => getenv('SETUP_TOKEN'),
    'tuya' => [
        'access_id'     => getenv('TUYA_ACCESS_ID') ?: '',
        'access_secret' => getenv('TUYA_ACCESS_SECRET') ?: '',
        'endpoint'      => getenv('TUYA_ENDPOINT') ?: 'https://openapi.tuyaus.com',
    ],
    'db' => [
        'host'     => getenv('DB_HOST'),
        'port'     => (int) (getenv('DB_PORT') ?: 3306),
        'name'     => getenv('DB_NAME'),
        'user'     => getenv('DB_USER'),
        'password' => getenv('DB_PASSWORD'),
    ],
];

echo "<?php\n// Gerado automaticamente no deploy. Não edite.\nreturn " . var_export($config, true) . ";\n";
