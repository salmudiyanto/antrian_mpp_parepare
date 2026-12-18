<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    const MAX_ATTEMPTS = 5;
    const DECAY_SECONDS = 60;

    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:100',
            'password' => 'required|string|max:200',
        ], [
            'username.required' => 'Isi username Anda.',
            'password.required' => 'Isi kata sandi Anda.',
        ]);

        $key = Str::lower($data['username']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->withInput($request->only('username'))->withErrors([
                'username' => 'Terlalu banyak percobaan. Coba lagi dalam ' . $seconds . ' detik.',
            ]);
        }

        $credentials = [
            'username' => $data['username'],
            'password' => $data['password'],
            'is_active' => 1,
        ];

        if (!Auth::attempt($credentials)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            // Pesan sengaja sama untuk username salah, kata sandi salah, dan akun nonaktif.
            return back()->withInput($request->only('username'))->withErrors([
                'username' => 'Username atau kata sandi salah, atau akun tidak aktif. Periksa huruf besar-kecil, lalu coba lagi.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route(Auth::user()->homeRoute()));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
