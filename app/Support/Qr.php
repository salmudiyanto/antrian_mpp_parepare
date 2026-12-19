<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR sebagai SVG (tanpa GD/Imagick; butuh ekstensi xmlwriter) atau PNG (butuh GD). Hitam di atas putih, dengan zona tenang. */
class Qr
{
    /**
     * QR sebagai PNG (untuk dikirim lewat WhatsApp). Digambar dengan GD karena penulis PNG bawaan pustaka butuh Imagick.
     * Hitam di atas putih, zona tenang 4 modul, $scale piksel per modul.
     */
    public static function png($text, $scale = 12)
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
            throw new \RuntimeException('Ekstensi GD dengan dukungan PNG belum aktif.');
        }

        $matrix = Encoder::encode((string) $text, ErrorCorrectionLevel::M(), Encoder::DEFAULT_BYTE_MODE_ECODING)->getMatrix();
        $modules = $matrix->getWidth();
        $quiet = 4;
        $pixels = ($modules + 2 * $quiet) * $scale;

        $im = imagecreatetruecolor($pixels, $pixels);
        $white = imagecolorallocate($im, 255, 255, 255);
        $black = imagecolorallocate($im, 0, 0, 0);
        imagefill($im, 0, 0, $white);
        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    imagefilledrectangle($im, ($x + $quiet) * $scale, ($y + $quiet) * $scale, ($x + $quiet + 1) * $scale - 1, ($y + $quiet + 1) * $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);

        return $png;
    }

    public static function svg($text, $size = 320)
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($text);

        // Buang deklarasi XML agar bisa disisipkan langsung di HTML.
        return trim(preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg));
    }
}
