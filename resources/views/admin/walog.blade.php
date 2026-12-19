@extends('layouts.admin')
@section('title', 'Log WhatsApp · Antrean MPP Parepare')
@section('isi')
<h1>Log WhatsApp</h1>
<nav class="ad-actions" aria-label="Jenis log" style="margin-top:0">
    <a class="btn btn-sm btn-primary" href="{{ route('admin.walog.index') }}" aria-current="page">Pesan keluar</a>
    <a class="btn btn-sm btn-secondary" href="{{ route('admin.walog.index', ['tab' => 'masuk']) }}">Pesan masuk</a>
</nav>
<p class="muted">Pesan ke pemohon online. WhatsApp hanya tambahan: antrean, TV, dan suara tetap berjalan saat pesan gagal.</p>

@if ($gateway === 'null')
    <p class="banner banner-warn">Gateway WhatsApp nonaktif. Pesan menumpuk dan tidak dikirim; pesan yang lewat batas waktu ditandai kedaluwarsa. Aktifkan di Pengaturan setelah .env gateway diisi.</p>
@endif

<div class="ad-row" style="margin: var(--space-4) 0">
    @foreach (['PENDING' => 'Menunggu', 'SENT' => 'Terkirim', 'FAILED' => 'Gagal'] as $k => $label)
        <div class="card"><span class="muted">{{ $label }} hari ini</span><div class="num" style="font-size:36px">{{ $counts->get($k, 0) }}</div></div>
    @endforeach
</div>

<nav class="ad-actions" aria-label="Saring status" style="margin-top:0">
    <a class="btn btn-sm {{ $status ? 'btn-secondary' : 'btn-primary' }}" href="{{ route('admin.walog.index') }}">Semua</a>
    @foreach (['PENDING' => 'Menunggu', 'SENT' => 'Terkirim', 'FAILED' => 'Gagal'] as $k => $label)
        <a class="btn btn-sm {{ $status === $k ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('admin.walog.index', ['status' => $k]) }}">{{ $label }}</a>
    @endforeach
</nav>

<div class="card ad-table-wrap">
<table class="ad-table">
    <thead><tr><th>Waktu</th><th>Tiket</th><th>Nomor WA</th><th>Jenis</th><th>Status</th><th>Keterangan</th><th></th></tr></thead>
    <tbody>
    @forelse ($rows as $m)
        <tr>
            <td class="num">{{ $m->created_at->format('d/m H.i.s') }}</td>
            <td class="num">{{ $m->ticket ? $m->ticket->ticket_number : '-' }}</td>
            <td class="num">{{ substr($m->phone, 0, 4) . str_repeat('*', max(0, strlen($m->phone) - 7)) . substr($m->phone, -3) }}</td>
            <td>{{ ['TICKET_ISSUED' => 'Tiket terbit', 'NEAR_TURN' => 'Hampir giliran', 'CALLED' => 'Dipanggil', 'QR_REQUEST' => 'Kirim QR', 'QR_INFO' => 'Info QR'][$m->message_type] ?? $m->message_type }}</td>
            <td>
                @if ($m->status === 'SENT')<span class="chip chip-ok">Terkirim</span>
                @elseif ($m->status === 'FAILED')<span class="chip chip-bad">Gagal</span>
                @else<span class="chip chip-warn">{{ $m->status === 'PROCESSING' ? 'Dikirim' : 'Menunggu' }}</span>@endif
            </td>
            <td class="ad-sub">{{ $m->last_error }}@if ($m->retry_count) <span class="muted">(percobaan {{ $m->retry_count }})</span>@endif</td>
            <td class="r">
                @if ($m->status === 'FAILED')
                    <form method="POST" action="{{ route('admin.walog.ulang', $m) }}">@csrf<button class="btn btn-secondary btn-sm" type="submit">Kirim ulang</button></form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">Belum ada pesan{{ $status ? ' dengan status ini' : '' }}. Pesan muncul saat pemohon online mengambil nomor.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<p class="muted ad-sub">Menampilkan 100 pesan terbaru. Nomor WA disamarkan.</p>
@endsection
