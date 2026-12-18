@extends('layouts.base')
@section('body')
<header class="topbar">
    <a class="brand brand-link" href="{{ route('pemohon.index') }}">Antrean MPP Parepare</a>
</header>
<main class="pm">
    @if (session('galat'))
        <p class="banner banner-bad" role="alert">{{ session('galat') }}</p>
    @endif
    @yield('isi')
</main>
<footer class="pm-foot">
    <span>Mal Pelayanan Publik Kota Parepare</span>
    <a href="{{ route('login') }}">Masuk petugas</a>
</footer>
@endsection
