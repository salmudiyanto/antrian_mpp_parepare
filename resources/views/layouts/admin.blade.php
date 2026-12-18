@extends('layouts.base')
@php
    $nav = [
        'Pantau' => [['admin.monitor', 'Monitor live', 'admin.monitor*'], ['laporan.index', 'Laporan', 'laporan.*']],
        'Data layanan' => [
            ['admin.layanan.index', 'Layanan dan jadwal', 'admin.layanan.*'],
            ['admin.libur.index', 'Hari libur', 'admin.libur.*'],
        ],
        'Layar dan pesan' => [
            ['admin.pengumuman.index', 'Pengumuman TV', 'admin.pengumuman.*'],
            ['admin.walog.index', 'Log WhatsApp', 'admin.walog.*'],
        ],
        'Sistem' => [
            ['admin.pengguna.index', 'Pengguna', 'admin.pengguna.*'],
            ['admin.pengaturan.index', 'Pengaturan', 'admin.pengaturan.*'],
        ],
    ];
@endphp
@section('body')
<div class="ad" id="ad">
    <header class="ad-bar">
        <a class="ad-brand" href="{{ route('admin.monitor') }}"><img class="logo-mark" src="{{ asset('img/logo-mark.png') }}" width="36" height="36" alt=""><span>Antrean MPP Parepare</span></a>
        <button class="btn btn-secondary btn-sm ad-burger" type="button" id="ad-burger" aria-expanded="false" aria-controls="ad-nav">Menu</button>
    </header>
    <div class="ad-scrim" id="ad-scrim" hidden></div>
    <nav class="ad-nav" id="ad-nav" aria-label="Menu admin">
        <a class="ad-brand" href="{{ route('admin.monitor') }}"><img class="logo-mark" src="{{ asset('img/logo-mark.png') }}" width="40" height="40" alt=""><span>Antrean MPP Parepare</span></a>
        @foreach ($nav as $group => $links)
            <p class="ad-nav-group">{{ $group }}</p>
            @foreach ($links as $l)
                <a href="{{ route($l[0]) }}" class="ad-link @if (request()->routeIs($l[2])) is-current @endif" @if (request()->routeIs($l[2])) aria-current="page" @endif>{{ $l[1] }}</a>
            @endforeach
        @endforeach
        <div class="ad-who">
            <span>{{ auth()->user()->name }}</span>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-secondary btn-sm" type="submit">Keluar</button></form>
        </div>
    </nav>
    <main class="ad-main">
        @if (session('galat'))<p class="banner banner-bad" role="alert">{{ session('galat') }}</p>@endif
        @if (session('info'))<p class="banner banner-ok" role="status">{{ session('info') }}</p>@endif
        @if ($errors->any() && !isset($hideErrors))
            <div class="banner banner-bad" role="alert">
                <ul class="ad-errors">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('isi')
    </main>
</div>
<script>
(function () {
    var root = document.getElementById('ad'), btn = document.getElementById('ad-burger'), scrim = document.getElementById('ad-scrim');
    function set(open) {
        root.classList.toggle('is-nav-open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.textContent = open ? 'Tutup' : 'Menu';
        scrim.hidden = !open;
    }
    btn.addEventListener('click', function () { set(!root.classList.contains('is-nav-open')); });
    scrim.addEventListener('click', function () { set(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') set(false); });
})();
</script>
@endsection
