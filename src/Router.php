<?php

namespace App;

class Router {
    private $cache;
    private $service;
    private $encoder;

    public function __construct() {
        $this->cache = new FileCache();
        $this->service = new LinkPreviewService();
        $this->encoder = new PngEncoder();
    }

    private function getPreviewData(string $url) {
        $key = 'preview_' . md5($url);
        $data = $this->cache->get($key);
        
        if (!$data) {
            $data = $this->service->fetch($url);
            if ($data && $data['title']) {
                $this->cache->set($key, $data);
            }
        }
        return $data;
    }

    public function handle(string $route, string $url) {
        // --- INÍCIO DO HACK ANTI-CDN ---
        // CDNs (LiteSpeed, Cloudflare) estão apagando a variável ?url= da rota .png
        // Mas o WPPConnect SEMPRE chama a rota .json milissegundos antes da .png!
        // Então vamos salvar a URL solicitada por este IP e reaproveitá-la logo em seguida.
        
        $clientIp = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $clientIp = explode(',', $clientIp)[0]; // Pega o IP real
        $memoryFile = __DIR__ . '/../cache/last_ip_url_' . md5($clientIp) . '.txt';

        if ($route === 'fetch-data.json' && !empty($url)) {
            // Memoriza a última URL que esse IP consultou
            file_put_contents($memoryFile, $url);
        }

        if ($route === 'fetch-data.png' && empty($url)) {
            // O CDN apagou a URL! Vamos tentar resgatar da memória do IP
            if (file_exists($memoryFile)) {
                $url = file_get_contents($memoryFile);
            }
        }
        // --- FIM DO HACK ---

        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
            $this->sendJson(400, "Invalid or missing url parameter", [
                "debug" => [
                    "error" => "CDN bloqueou a Query String e a Memoria IP falhou.",
                    "received_route" => $route
                ]
            ]);
            return;
        }

        switch ($route) {
            case 'fetch-data.json':
                $data = $this->getPreviewData($url);
                if (!$data || !$data['title']) {
                    $this->sendJson(404, "Preview link not found for \"$url\"");
                    return;
                }
                $this->sendJson(200, null, $data);
                break;

            case 'fetch-data.png':
                $data = $this->getPreviewData($url);
                if (!$data || !$data['title']) {
                    $response_data = ["status" => 404, "message" => "Preview link not found for \"$url\"", "error" => true];
                } else {
                    $response_data = array_merge(["status" => 200], $data);
                }
                
                $png_data = $this->encoder->encode($response_data);
                header('Content-Type: image/png');
                header('Content-Length: ' . strlen($png_data));
                echo $png_data;
                break;

            case 'download-image':
                $this->handleDownloadImage($url);
                break;

            default:
                $this->sendJson(400, "Invalid route. Valid routes: fetch-data.json, fetch-data.png, download-image");
        }
    }

    private function sendJson(int $status, ?string $message = null, array $data = []) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        $response = ["status" => $status];
        if ($message) {
            $response["message"] = $message;
            $response["error"] = $status >= 400;
        }
        if (!empty($data)) {
            $response = array_merge($response, $data);
        }
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function handleDownloadImage(string $url) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'WhatsApp/2.21.12.21 A');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $content = curl_exec($ch);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$content || $httpCode !== 200) {
            $this->sendJson(404, "Image not found for \"$url\"");
            return;
        }

        header('Content-Type: ' . ($contentType ?: 'application/octet-stream'));
        header('Content-Length: ' . strlen($content));
        echo $content;
    }
}
