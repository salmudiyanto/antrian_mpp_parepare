@extends('layouts.base')

@section('title', $judul . ' · Antrean MPP Parepare')

@section('body')
<header class="topbar">
    <span class="brand">Antrean MPP Parepare</span>
    <div class="who">
        <span>{{ auth()->user()->name }} · {{ auth()->user()->roleLabel() }}</span>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="btn btn-secondary btn-sm" type="submit">Keluar</button>
        </form>
    </div>
</header>
<main class="page">
    <h1>{{ $judul }}</h1>
    <p class="muted">Halaman ini belum dibangun. Autentikasi dan pembatasan peran sudah aktif: Anda masuk sebagai {{ auth()->user()->roleLabel() }}.</p>
</main>
@endsection
