<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR sebagai SVG (tanpa GD/Imagick; butuh ekstensi xmlwriter). Hitam di atas putih, dengan zona tenang. */
class Qr
{
    public static function svg($text, $size = 320)
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($text);

        // Buang deklarasi XML agar bisa disisipkan langsung di HTML.
        return trim(preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg));
    }
}
