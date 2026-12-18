@extends('layouts.base')

@section('title', 'Masuk · Antrean MPP Parepare')

@section('body')
<main class="center-screen">
    <form class="card login-card" method="POST" action="{{ route('login.attempt') }}" novalidate>
        @csrf
        <img class="logo-mark login-logo" src="{{ asset('img/logo-mark.png') }}" width="96" height="96" alt="Logo Antrean MPP Kota Parepare">
        <h1>Masuk</h1>
        <p class="lead muted">Antrean MPP Kota Parepare · untuk petugas, pimpinan, dan admin</p>

        <div class="field">
            <label for="username">Username</label>
            <input class="input @error('username') is-error @enderror" id="username" name="username"
                   type="text" value="{{ old('username') }}" autocomplete="username" autofocus required
                   placeholder="Username Anda"
                   @error('username') aria-invalid="true" aria-describedby="username-error" @enderror>
            @error('username')
                <p class="error-text" id="username-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div class="field">
            <label for="password">Kata sandi</label>
            <input class="input @error('password') is-error @enderror" id="password" name="password"
                   type="password" autocomplete="current-password" required
                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password')
                <p class="error-text" id="password-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button class="btn btn-primary btn-block" type="submit">Masuk</button>
        <p class="help muted">Lupa kata sandi? Hubungi admin MPP untuk mengatur ulang.</p>
    </form>
</main>
@endsection
