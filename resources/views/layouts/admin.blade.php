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
<div class="ad">
    <nav class="ad-nav" aria-label="Menu admin">
        <a class="ad-brand" href="{{ route('admin.monitor') }}">Antrean MPP Parepare</a>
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
@endsection
