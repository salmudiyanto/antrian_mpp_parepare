<?php

namespace App\Services\Printing;

use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;

/** Membuka sambungan ke printer sesuai config/printer.php. Satu sambungan per pekerjaan. */
class ConnectorFactory
{
    public static function make()
    {
        $driver = config('printer.driver');

        if ($driver === 'network') {
            $host = (string) config('printer.host');
            if ($host === '') {
                throw new \RuntimeException('KIOSK_PRINTER_HOST belum diisi di .env.');
            }

            return new NetworkPrintConnector($host, (int) config('printer.port'), (int) config('printer.timeout'));
        }
        if ($driver === 'windows') {
            return new WindowsPrintConnector((string) config('printer.name'));
        }

        throw new \RuntimeException('KIOSK_PRINTER_DRIVER tidak dikenal: ' . $driver . ' (pakai network atau windows).');
    }

    public static function describe()
    {
        return config('printer.driver') === 'network'
            ? 'network ' . config('printer.host') . ':' . config('printer.port')
            : 'windows ' . config('printer.name');
    }
}
