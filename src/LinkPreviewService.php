<?php

namespace App;

use DOMDocument;

class LinkPreviewService {
    public function fetch(string $url): ?array {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        // Agent disfarçado para ser aceito na maioria dos sites sem captcha
        curl_setopt($ch, CURLOPT_USERAGENT, 'WhatsApp/2.21.12.21 A');
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $html = curl_exec($ch);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if (!$html) return null;

        libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        // Hack para corrigir falhas de encoding no PHP
        @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $title = '';
        $description = '';
        $image = '';
        $icon = '';

        // Tenta pegar tag title comum
        $nodes = $doc->getElementsByTagName('title');
        if ($nodes->length > 0) $title = $nodes->item(0)->nodeValue;

        // Pega as tags meta OpenGraph
        $metas = $doc->getElementsByTagName('meta');
        foreach ($metas as $meta) {
            $property = $meta->getAttribute('property');
            $name = $meta->getAttribute('name');
            $content = $meta->getAttribute('content');

            if ($property === 'og:title' && $content) $title = $content;
            if ($property === 'og:description' && $content) {
                $description = $content;
            } elseif ($name === 'description' && $content && !$description) {
                $description = $content;
            }
            if ($property === 'og:image' && $content) $image = $content;
        }

        // Pega o favicon
        $links = $doc->getElementsByTagName('link');
        foreach ($links as $link) {
            $rel = strtolower($link->getAttribute('rel'));
            if (strpos($rel, 'icon') !== false || strpos($rel, 'apple-touch-icon') !== false) {
                $href = $link->getAttribute('href');
                if ($href) {
                    $icon = $href;
                    if (substr($icon, 0, 4) !== 'http') {
                        $parsed = parse_url($url);
                        $base = $parsed['scheme'] . '://' . $parsed['host'];
                        if (isset($parsed['port'])) $base .= ':' . $parsed['port'];
                        $icon = rtrim($base, '/') . '/' . ltrim($icon, '/');
                    }
                }
            }
        }

        return [
            'url' => $url,
            'originalUrl' => $url,
            'title' => trim($title),
            'description' => trim($description),
            'mediaType' => 'website',
            'contentType' => $contentType ?: 'text/html',
            'image' => $image ?: $icon,
            'icon' => $icon
        ];
    }
}
