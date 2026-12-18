<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // RefreshDatabase menghapus semua tabel. Tolak database selain database uji (mis. antrian_mpp).
        $db = (string) $app['config']->get('database.connections.mysql.database');
        if (substr($db, -5) !== '_test') {
            throw new \RuntimeException('Tes dibatalkan: database "' . $db . '" bukan database uji (nama harus berakhiran _test). Jalankan dengan DB_DATABASE=antrian_mpp_test.');
        }

        return $app;
    }
}
