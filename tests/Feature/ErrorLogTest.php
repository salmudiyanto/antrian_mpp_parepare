<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class ErrorLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_galat_500_dicatat_dengan_alamat_tanpa_query_dan_metode()
    {
        Route::get('/uji-galat-500', function () {
            throw new \RuntimeException('galat uji');
        });

        $captured = null;
        $logger = \Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('error')->once()->andReturnUsing(function ($message, $context = []) use (&$captured) {
            $captured = $context;
        });
        $this->app->instance(LoggerInterface::class, $logger);

        $this->get('/uji-galat-500?key=RAHASIA&token=abc')->assertStatus(500);

        $this->assertSame('GET', $captured['method']);
        $this->assertStringEndsWith('/uji-galat-500', $captured['url']);
        $this->assertStringNotContainsString('RAHASIA', json_encode($captured));
        $this->assertArrayHasKey('ip', $captured);
    }

    public function test_log_memakai_saluran_harian()
    {
        $this->assertSame(['daily'], config('logging.channels.stack.channels'));
    }
}
