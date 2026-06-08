<?php

namespace App;

class FileCache {
    private $cacheDir;
    private $ttl;

    public function __construct(int $ttlHours = 24) {
        // Usa a raiz do projeto (php-version) para criar a pasta cache
        $this->cacheDir = __DIR__ . '/../cache';
        $this->ttl = $ttlHours * 3600;
        
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0777, true);
        }
    }

    private function getFilePath(string $key): string {
        return $this->cacheDir . '/' . md5($key) . '.json';
    }

    public function get(string $key) {
        $file = $this->getFilePath($key);
        if (file_exists($file) && (time() - filemtime($file)) < $this->ttl) {
            $data = file_get_contents($file);
            return json_decode($data, true);
        }
        return null;
    }

    public function set(string $key, array $data): void {
        $file = $this->getFilePath($key);
        // Salva as barras de forma legível e suporta UTF-8
        file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
