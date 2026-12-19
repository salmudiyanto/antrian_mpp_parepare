@extends('layouts.base')
@section('body')
<header class="topbar">
    <a class="brand brand-link" href="{{ route('pemohon.index') }}"><img class="logo-mark" src="{{ asset('img/logo-mark.png') }}" width="36" height="36" alt=""><span>Antrean MPP Parepare</span></a>
</header>
<main class="pm">
    @if (session('galat'))
        <p class="banner banner-bad" role="alert">{{ session('galat') }}</p>
    @endif
    @if (session('ok'))
        <p class="banner banner-ok" role="status">{{ session('ok') }}</p>
    @endif
    @yield('isi')
</main>
<footer class="pm-foot">
    <span>Mal Pelayanan Publik Kota Parepare</span>
</footer>
@endsection
