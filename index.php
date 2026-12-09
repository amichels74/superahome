<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

// Rota atual: via reescrita de URL (/entrar) ou via ?r=entrar
$route = $_GET['r'] ?? null;
if ($route === null) {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = base_path();
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    $route = $path;
}
$route = trim((string) $route, '/');
if ($route === 'index.php') {
    $route = '';
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    // ---------- Rotas públicas ----------
    if ($route === 'saude') {
        // Diagnóstico sem expor dados sensíveis: só extensões e códigos de erro.
        $check = [
            'app'       => 'SuperaHome',
            'php'       => PHP_VERSION,
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'openssl'   => extension_loaded('openssl'),
            'curl'      => extension_loaded('curl'),
            'tuya'      => TuyaConnector::configured() ? 'configurada' : 'não configurada',
            'banco'     => 'ok',
        ];
        try {
            Database::one('SELECT 1');
        } catch (Throwable $e) {
            $code = $e instanceof PDOException ? (string) ($e->errorInfo[1] ?? $e->getCode()) : get_class($e);
            $hints = [
                '2002' => 'servidor do banco não encontrado ou recusou a conexão (confira DB_HOST)',
                '2005' => 'endereço do servidor do banco desconhecido (confira DB_HOST)',
                '1045' => 'usuário ou senha do banco incorretos (confira DB_USER e DB_PASSWORD)',
                '1044' => 'usuário sem permissão neste banco',
                '1049' => 'banco não existe (confira DB_NAME)',
            ];
            $check['banco'] = 'erro ' . $code . (isset($hints[$code]) ? ': ' . $hints[$code] : '');
        }
        json_response(['status' => $check['banco'] === 'ok' ? 'ok' : 'erro'] + $check, $check['banco'] === 'ok' ? 200 : 503);
    }

    if ($route === 'instalar') {
        $token = (string) config('setup_token', '');
        $given = (string) ($_POST['token'] ?? '');
        $result = null;
        if ($method === 'POST') {
            Csrf::check();
            if (strlen($token) < 16 || !hash_equals($token, $given)) {
                $result = ['ok' => false, 'msg' => 'Código de instalação incorreto.'];
            } else {
                $n = Database::migrate(APP_ROOT . '/database/schema.sql');
                $result = ['ok' => true, 'msg' => "Banco de dados preparado ({$n} comandos executados)."];
            }
        }
        view('install', ['result' => $result], 'Instalação');
        exit;
    }

    if ($route === 'entrar') {
        if (Auth::user()) {
            redirect('');
        }
        $error = null;
        if ($method === 'POST') {
            Csrf::check();
            $error = Auth::attempt((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
            if ($error === null) {
                redirect('');
            }
        }
        view('login', ['error' => $error, 'email' => $_POST['email'] ?? ''], 'Entrar');
        exit;
    }

    if ($route === 'cadastrar') {
        if (Auth::user()) {
            redirect('');
        }
        $error = null;
        if ($method === 'POST') {
            Csrf::check();
            $error = Auth::register(
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['password'] ?? '')
            );
            if ($error === null) {
                flash('Conta criada! Bem-vinda ao SuperaHome.', 'success');
                redirect('');
            }
        }
        view('register', ['error' => $error, 'old' => $_POST], 'Criar conta');
        exit;
    }

    // ---------- Rotas autenticadas ----------
    $user = Auth::require();
    $home = Homes::current((int) $user['id']);

    if ($route === 'sair' && $method === 'POST') {
        Csrf::check();
        Auth::logout();
        redirect('entrar');
    }

    if ($route === '') {
        if ($home) {
            Connectors::refreshIfStale((int) $home['id']);
        }
        view('dashboard', [
            'user'        => $user,
            'home'        => $home,
            'devices'     => $home ? Homes::devices((int) $home['id']) : [],
            'connections' => $home ? Homes::connections((int) $home['id']) : [],
            'upcoming'    => Connectors::upcoming($user),
            'connectable' => Connectors::connectable($user),
        ], 'Painel');
        exit;
    }

    if ($route === 'hubs/conectar' && $method === 'POST') {
        Csrf::check();
        $provider = (string) ($_POST['provider'] ?? '');
        try {
            Connectors::connect($user, (int) $home['id'], $provider);
            flash('Hub conectado e dispositivos importados.', 'success');
        } catch (RuntimeException $e) {
            error_log('[SuperaHome] Falha ao conectar ' . $provider . ': ' . $e->getMessage());
            flash('Não foi possível conectar: ' . $e->getMessage(), 'error');
        }
        redirect('');
    }

    if ($route === 'hubs/desconectar' && $method === 'POST') {
        Csrf::check();
        Connectors::disconnect((int) $home['id'], (int) ($_POST['id'] ?? 0));
        flash('Hub desconectado.', 'info');
        redirect('');
    }

    if ($route === 'diagnostico/tuya') {
        if (!Auth::isAdmin($user) || !TuyaConnector::configured()) {
            http_response_code(404);
            view('notfound', [], 'Página não encontrada');
            exit;
        }
        try {
            $diag = (new TuyaConnector())->diagnostics();
            $diagError = null;
        } catch (RuntimeException $e) {
            $diag = ['devices' => [], 'room_errors' => [], 'calls' => TuyaConnector::callStats()];
            $diagError = $e->getMessage();
        }
        view('diagnostico', ['diag' => $diag, 'error' => $diagError], 'Diagnóstico Tuya');
        exit;
    }

    // API usada pela dashboard (JavaScript)
    if ($route === 'api/dispositivos' && $method === 'GET') {
        Connectors::refreshIfStale((int) $home['id']);
        json_response(['devices' => Homes::devices((int) $home['id'])]);
    }

    if (preg_match('#^api/dispositivos/(\d+)/comando$#', $route, $m) && $method === 'POST') {
        Csrf::check();
        $device = Homes::deviceForUser((int) $m[1], (int) $user['id']);
        if (!$device) {
            json_response(['error' => 'Dispositivo não encontrado.'], 404);
        }
        if (!$device['online']) {
            json_response(['error' => 'Dispositivo offline.'], 409);
        }
        $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
        try {
            $state = Connectors::command($device, [
                'action' => (string) ($body['action'] ?? ''),
                'value'  => $body['value'] ?? null,
            ]);
        } catch (RuntimeException $e) {
            error_log('[SuperaHome] Comando falhou: ' . $e->getMessage());
            json_response(['error' => 'O hub não respondeu. Tente de novo.'], 502);
        }
        json_response(['state' => $state]);
    }

    http_response_code(404);
    view('notfound', [], 'Página não encontrada');
} catch (InvalidArgumentException $e) {
    if (str_starts_with($route, 'api/')) {
        json_response(['error' => $e->getMessage()], 422);
    }
    flash($e->getMessage(), 'error');
    redirect('');
} catch (Throwable $e) {
    error_log('[SuperaHome] ' . $e);
    http_response_code(500);
    if (str_starts_with($route, 'api/')) {
        json_response(['error' => 'Erro interno.'], 500);
    }
    echo config('debug') ? '<pre>' . e((string) $e) . '</pre>' : 'Ocorreu um erro. Tente novamente em instantes.';
}
