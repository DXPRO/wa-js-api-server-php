<?php

namespace App;

class PngEncoder {
    public function encode(array $data) {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $bytes = array_values(unpack('C*', $json));
        $length = count($bytes);

        // O cabeçalho usa 8 bytes (UInt64 Big Endian) para armazenar o tamanho dos dados
        // N2 preenche 64 bits garantindo que funcione de forma igual ao NodeJS
        $bufSize = array_values(unpack('C*', pack('N2', 0, $length)));

        $headerPixels = 3;
        $dataPixels = ceil($length / 3);
        $totalPixels = $headerPixels + $dataPixels;
        
        $width = max(1, (int) ceil(sqrt($totalPixels)));
        $height = $width;

        // Cria a imagem via GD
        $img = imagecreatetruecolor($width, $height);
        imagealphablending($img, false);
        imagesavealpha($img, true);

        $x = 0;
        $y = 0;

        // Função local para não sujar o namespace
        $setPixel = function($r, $g, $b) use (&$img, &$x, &$y, $width) {
            $color = imagecolorallocatealpha($img, $r, $g, $b, 0); 
            imagesetpixel($img, $x, $y, $color);
            $x++;
            if ($x >= $width) {
                $x = 0;
                $y++;
            }
        };

        // Cabeçalho dos pixels
        $setPixel(0, $bufSize[0], $bufSize[1]);
        $setPixel($bufSize[2], $bufSize[3], $bufSize[4]);
        $setPixel($bufSize[5], $bufSize[6], $bufSize[7]);

        // Dados de texto dentro dos pixels
        $i = 0;
        while ($i < $length) {
            $r = $bytes[$i] ?? 0;
            $g = $bytes[$i+1] ?? 0;
            $b = $bytes[$i+2] ?? 0;
            $setPixel($r, $g, $b);
            $i += 3;
        }

        ob_start();
        imagepng($img);
        $image_data = ob_get_contents();
        ob_end_clean();
        imagedestroy($img);
        
        return $image_data;
    }
}
