@extends('layouts.base')
@section('title', 'Pilih meja · Antrean MPP Parepare')
@section('body')
@include('operator._top')
<main class="page">
    <h1>Pilih meja Anda</h1>
    <p class="muted">Satu meja hanya bisa dipakai satu petugas pada satu waktu.</p>

    @if ($counters->isEmpty())
        <div class="card op-empty">
            <h2>Belum ada meja untuk Anda</h2>
            <p class="muted">Akun Anda belum ditugaskan ke layanan yang memiliki meja aktif. Hubungi admin untuk penugasan.</p>
        </div>
    @else
        <div class="desk-grid">
            @foreach ($counters as $c)
                @php($owner = $taken->get($c->id))
                <form method="POST" action="{{ route('operator.loket.pilih') }}" class="card desk">
                    @csrf
                    <input type="hidden" name="counter_id" value="{{ $c->id }}">
                    <span class="muted">{{ $c->service->name }}</span>
                    <strong class="desk-name">{{ $c->label }}</strong>
                    @if ($owner)
                        <span class="chip chip-neutral">Dipakai petugas lain</span>
                        <button class="btn btn-secondary" type="submit" disabled>Pilih meja ini</button>
                    @else
                        <span class="chip chip-ok">Kosong</span>
                        <button class="btn btn-primary" type="submit">Pilih meja ini</button>
                    @endif
                </form>
            @endforeach
        </div>
    @endif
</main>
@endsection
