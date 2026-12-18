@extends('layouts.pemohon')
@section('title', 'Ambil nomor antrean · MPP Parepare')
@section('isi')
<h1>Ambil nomor antrean</h1>
<p class="muted pm-sub">Mal Pelayanan Publik Kota Parepare · {{ $today }}</p>

@if ($items->isEmpty())
    <div class="card"><h2>Belum ada layanan aktif</h2><p class="muted">Layanan belum dibuka untuk antrean online. Silakan datang ke MPP dan ambil nomor di kiosk.</p></div>
@else
<div class="pm-grid">
    @foreach ($items as $it)
        @php($s = $it['service'])
        @php($st = $it['status'])
        @if ($st['can_issue'])
            <a class="pm-svc @if ($st['code'] === 'BREAK') is-break @endif" href="{{ route('pemohon.form', $s) }}">
                <span class="svc-badge svc-badge-sm num">{{ $s->code }}</span>
                <span class="pm-svc-text">
                    <strong>{{ $s->name }}</strong>
                    <span class="pm-status @if ($st['code'] === 'BREAK') is-break @else is-open @endif">{{ $st['label'] }} · {{ $it['waiting'] }} orang menunggu</span>
                </span>
            </a>
        @else
            <div class="pm-svc is-off" aria-disabled="true">
                <span class="svc-badge svc-badge-sm num">{{ $s->code }}</span>
                <span class="pm-svc-text">
                    <strong>{{ $s->name }}</strong>
                    <span class="pm-status">{{ $st['label'] }}</span>
                </span>
            </div>
        @endif
    @endforeach
</div>
@endif

<aside class="pm-prio">
    <strong>Lansia, penyandang disabilitas, atau ibu hamil?</strong>
    <p>Ambil nomor prioritas di kiosk MPP bersama petugas. Nomor prioritas tidak tersedia lewat web.</p>
    <p>Mendaftar lewat web menghasilkan QR. Nomor antrean terbit saat QR dipindai di kiosk MPP.</p>
</aside>
@endsection