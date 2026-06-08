<?php

// Autoloader fallback caso o composer install não seja executado (ideal para FTP simples)
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
} else {
    spl_autoload_register(function ($class) {
        $prefix = 'App\\';
        $base_dir = __DIR__ . '/../src/';
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) return;
        $relative_class = substr($class, $len);
        $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
        if (file_exists($file)) require $file;
    });
}

use App\Router;

header('Access-Control-Allow-Origin: *');

// Pega os parâmetros
$route = $_GET['route'] ?? '';
$url = $_GET['url'] ?? '';

// Fallback: alguns proxies (Cloudflare, Nginx de hospedagem) removem a Query String
// das requisições que terminam com ".png" (achando que são arquivos estáticos).
// Para contornar, vamos forçar a leitura direto da URI original:
if (empty($url) && isset($_SERVER['REQUEST_URI'])) {
    $parsedUri = parse_url($_SERVER['REQUEST_URI']);
    if (isset($parsedUri['query'])) {
        parse_str($parsedUri['query'], $queryVars);
        if (!empty($queryVars['url'])) {
            $url = $queryVars['url'];
        }
    }
}

// Passa pro router cuidar da lógica
$router = new Router();
$router->handle($route, $url);
