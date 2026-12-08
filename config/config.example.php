<?php
// Modelo de configuração. O arquivo real (config.local.php) é gerado
// automaticamente pelo GitHub Actions a partir dos Secrets, e NUNCA vai para o Git.
// Para rodar localmente, copie este arquivo para config.local.php e preencha.
return [
    'debug'       => false,
    'timezone'    => 'America/Sao_Paulo',
    'pretty_urls' => true,   // false se o servidor não tiver reescrita de URL
    'app_key'     => 'troque-por-uma-frase-secreta-longa-com-pelo-menos-32-caracteres',
    'setup_token' => 'troque-por-um-codigo-de-instalacao',
    'tuya' => [               // Tuya / Smart Life (opcional)
        'access_id'     => '',
        'access_secret' => '',
        'endpoint'      => 'https://openapi.tuyaus.com', // data center Western America
    ],
    'db' => [
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'superahome',
        'user'     => 'usuario',
        'password' => 'senha',
    ],
];
