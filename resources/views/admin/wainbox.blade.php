@extends('layouts.admin')
@section('title', 'Pesan masuk WhatsApp · Antrean MPP Parepare')
@section('isi')
<h1>Log WhatsApp</h1>
<nav class="ad-actions" aria-label="Jenis log" style="margin-top:0">
    <a class="btn btn-sm btn-secondary" href="{{ route('admin.walog.index') }}">Pesan keluar</a>
    <a class="btn btn-sm btn-primary" href="{{ route('admin.walog.index', ['tab' => 'masuk']) }}" aria-current="page">Pesan masuk</a>
</nav>
<p class="muted">Pesan yang diteruskan bot dari pemohon. Hanya pesan berformat <code>QR kode</code> yang dibalas; pesan lain dicatat tanpa balasan. Disimpan 30 hari. Halaman ini hanya untuk dibaca.</p>

@if ($gateway === 'null')
    <p class="banner banner-warn">Gateway WhatsApp nonaktif. Pesan masuk tidak diproses dan tidak dibalas.</p>
@endif

@php
    $labels = [
        'MATCHED' => ['QR dikirim', 'chip-ok'],
        'NO_CODE' => ['Bukan permintaan QR', 'chip-warn'],
        'UNKNOWN_CODE' => ['Kode tidak dikenal', 'chip-bad'],
        'PHONE_MISMATCH' => ['Nomor tidak cocok', 'chip-bad'],
        'EXPIRED' => ['QR kedaluwarsa', 'chip-warn'],
        'CLAIMED' => ['QR sudah dipakai', 'chip-warn'],
        'LIMIT' => ['Jatah habis', 'chip-warn'],
        'RATE' => ['Terlalu sering', 'chip-bad'],
    ];
    $ditolak = ['UNKNOWN_CODE', 'PHONE_MISMATCH', 'RATE'];
@endphp

<div class="ad-row" style="margin: var(--space-4) 0">
    <div class="card"><span class="muted">QR dikirim hari ini</span><div class="num" style="font-size:36px">{{ $counts->get('MATCHED', 0) }}</div></div>
    <div class="card"><span class="muted">Ditolak hari ini</span><div class="num" style="font-size:36px">{{ collect($ditolak)->sum(function ($k) use ($counts) { return $counts->get($k, 0); }) }}</div></div>
    <div class="card"><span class="muted">Semua pesan masuk hari ini</span><div class="num" style="font-size:36px">{{ $counts->sum() }}</div></div>
</div>

<div class="card ad-table-wrap">
<table class="ad-table">
    <thead><tr><th>Waktu</th><th>Nomor WA</th><th>Isi pesan</th><th>Hasil</th><th>Dibalas</th><th>Pendaftaran</th></tr></thead>
    <tbody>
    @forelse ($rows as $m)
        @php [$text, $chip] = $labels[$m->result] ?? [$m->result, 'chip-warn']; @endphp
        <tr>
            <td class="num">{{ $m->created_at->format('d/m H.i.s') }}</td>
            <td class="num">{{ \App\Services\Queue\PhoneNumber::mask($m->phone) }}</td>
            <td class="ad-sub">{{ \Illuminate\Support\Str::limit($m->body, 60) }}</td>
            <td><span class="chip {{ $chip }}">{{ $text }}</span></td>
            <td>{{ $m->replied ? 'Ya' : 'Tidak' }}</td>
            <td class="ad-sub">{{ $m->registration ? $m->registration->customer_name : '-' }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">Belum ada pesan masuk. Pesan muncul saat pemohon menekan tombol "Kirim QR ke WhatsApp" dan bot meneruskannya.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<p class="muted ad-sub">Menampilkan 100 pesan terbaru. Nomor WA disamarkan.</p>
@endsection
