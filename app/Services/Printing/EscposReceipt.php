<?php

namespace App\Services\Printing;

use Mike42\Escpos\Printer;

/** Menggambar daftar baris App\Support\Receipt ke printer ESC/POS. */
class EscposReceipt
{
    /** @param array $lines hasil App\Support\Receipt::lines() */
    public static function render(Printer $printer, array $lines, $columns = 48, $cut = true)
    {
        $columns = max(16, (int) $columns);
        $printer->initialize();
        $printer->setJustification(Printer::JUSTIFY_CENTER);

        foreach ($lines as $line) {
            $text = self::ascii($line['text']);
            switch ($line['type']) {
                case 'title':
                    $printer->setEmphasis(true);
                    $printer->setTextSize(2, 2);
                    $printer->text(self::wrap($text, intdiv($columns, 2)) . "\n");
                    $printer->setTextSize(1, 1);
                    $printer->setEmphasis(false);
                    break;
                case 'number':
                    $printer->feed(1);
                    $printer->setEmphasis(true);
                    $printer->setTextSize(5, 5);
                    $printer->text($text . "\n");
                    $printer->setTextSize(1, 1);
                    $printer->setEmphasis(false);
                    $printer->feed(1);
                    break;
                case 'sub':
                case 'label':
                    $printer->text(self::wrap($text, $columns) . "\n");
                    break;
                case 'service':
                    $printer->setEmphasis(true);
                    $printer->setTextSize(2, 2);
                    $printer->text(self::wrap($text, intdiv($columns, 2)) . "\n");
                    $printer->setTextSize(1, 1);
                    $printer->setEmphasis(false);
                    break;
                case 'chip':
                    $printer->setReverseColors(true);
                    $printer->text(' * ' . $text . ' ' . "\n");
                    $printer->setReverseColors(false);
                    break;
                case 'strong':
                case 'bold':
                    $printer->setEmphasis(true);
                    $printer->text(self::wrap($text, $columns) . "\n");
                    $printer->setEmphasis(false);
                    break;                case 'rule':
                    $printer->text(str_repeat('-', $columns) . "\n");
                    break;
                default:
                    $printer->text(self::wrap($text, $columns) . "\n");
            }
        }

        // Ruang kosong di bawah isi agar potongan tidak memotong teks terakhir.
        $printer->feed(4);
        if ($cut) {
            $printer->cut();
        }
    }

    /** Struk uji untuk memeriksa printer (kiosk:print-test). */
    public static function testLines()
    {
        return [
            ['type' => 'title', 'text' => 'Uji Cetak'],
            ['type' => 'sub', 'text' => 'Mal Pelayanan Publik'],
            ['type' => 'rule', 'text' => ''],
            ['type' => 'label', 'text' => 'Nomor antrian'],
            ['type' => 'number', 'text' => 'A-012'],
            ['type' => 'service', 'text' => 'Perizinan Usaha'],
            ['type' => 'chip', 'text' => 'Prioritas · Lansia'],
            ['type' => 'bold', 'text' => 'Di depan Anda: 4 orang'],
            ['type' => 'line', 'text' => now()->format('d/m/Y H.i') . ' WITA'],
            ['type' => 'rule', 'text' => ''],
            ['type' => 'line', 'text' => 'Cek: judul tebal, nomor besar, rata tengah, penanda hitam terbalik, garis, dan potongan tidak memotong teks.'],
        ];
    }
    /** Printer thermal umumnya hanya menerima ASCII pada code page bawaan. */
    public static function ascii($text)
    {
        // intl (wajib bagi escpos-php) memberi hasil yang sama di semua platform; iconv//TRANSLIT tidak.
        $converted = \Transliterator::create('Any-Latin; Latin-ASCII')->transliterate((string) $text);

        return preg_replace('/[^\x20-\x7E]/', '', $converted === false ? (string) $text : $converted);
    }

    private static function wrap($text, $width)
    {
        return wordwrap($text, $width, "\n", true);
    }
}
