<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Konteks tambahan pada setiap galat yang dicatat: alamat (tanpa query string, jadi kunci kios dan token tidak
     * ikut tercatat), metode, dan IP. Memudahkan mencari tahu halaman mana yang error 500.
     */
    protected function context()
    {
        $context = parent::context();

        try {
            $request = request();
            if ($request) {
                $context += ['url' => $request->url(), 'method' => $request->method(), 'ip' => $request->ip()];
            }
        } catch (Throwable $e) {
            // konteks tambahan tidak boleh membuat pencatatan galat ikut gagal
        }

        return $context;
    }

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }
}
