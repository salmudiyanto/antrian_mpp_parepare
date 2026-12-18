@extends('layouts.base')
@section('title', 'Laporan · Antrean MPP Parepare')
@php
    $min = function ($sec) { return $sec === null ? '-' : max(0, (int) round($sec / 60)) . ' menit'; };
    $user = auth()->user();
@endphp
@section('body')
<header class="topbar">
    <span class="brand">Antrean MPP Parepare · Laporan</span>
    <div class="who">
        <span>{{ $user->name }} · {{ $user->roleLabel() }}</span>
        @if ($user->isAdmin())<a class="btn btn-secondary btn-sm" href="{{ route('admin.monitor') }}">Ke admin</a>@endif
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-secondary btn-sm" type="submit">Keluar</button></form>
    </div>
</header>
<main class="lp">
    @if (session('galat'))<p class="banner banner-bad" role="alert">{{ session('galat') }}</p>@endif

    <section aria-labelledby="h-hari-ini">
        <h2 id="h-hari-ini">Hari ini</h2>
        <div class="card ad-table-wrap">
        <table class="ad-table">
            <thead><tr><th>Layanan</th><th>Status</th><th class="r">Menunggu</th><th class="r">Sedang dilayani</th><th class="r">Selesai</th><th class="r">Loket aktif</th></tr></thead>
            <tbody>
            @forelse ($live as $l)
                <tr>
                    <td><span class="num ad-code">{{ $l['service']->code }}</span> {{ $l['service']->name }}</td>
                    <td>@if ($l['status']['code'] === 'OPEN')<span class="chip chip-ok">Buka</span>@elseif ($l['status']['code'] === 'BREAK')<span class="chip chip-warn">Istirahat</span>@else<span class="chip chip-neutral">{{ $l['status']['label'] }}</span>@endif</td>
                    <td class="r num">{{ $l['waiting'] }}</td><td class="r num">{{ $l['active'] }}</td><td class="r num">{{ $l['done'] }}</td><td class="r num">{{ $l['desks'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">Belum ada layanan yang ditetapkan untuk akun Anda. Hubungi admin.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>

    <section class="lp-sec" aria-labelledby="h-rekap">
        <h2 id="h-rekap">Rekap periode</h2>
        <form class="card ad-row" method="GET" action="{{ route('laporan.index') }}">
            <div class="field"><label for="from">Dari tanggal</label><input id="from" name="from" type="date" class="input" value="{{ $f['from'] }}"></div>
            <div class="field"><label for="to">Sampai tanggal</label><input id="to" name="to" type="date" class="input" value="{{ $f['to'] }}"></div>
            <div class="field"><label for="service_id">Layanan</label>
                <select id="service_id" name="service_id" class="input">
                    <option value="">{{ $user->seesAllServices() ? 'Semua layanan' : 'Semua layanan saya' }}</option>
                    @foreach ($services as $s)<option value="{{ $s->id }}" @if ($f['service_id'] == $s->id) selected @endif>{{ $s->code }} · {{ $s->name }}</option>@endforeach
                </select></div>
            <div class="ad-actions" style="margin:0">
                <button class="btn btn-primary" type="submit">Tampilkan</button>
                <a class="btn btn-secondary" href="{{ route('laporan.unduh', $query) }}">Unduh CSV</a>
            </div>
        </form>
        <p class="muted ad-sub">Periode {{ \Carbon\Carbon::parse($f['from'])->format('d/m/Y') }} sampai {{ \Carbon\Carbon::parse($f['to'])->format('d/m/Y') }}.
            @if ($masked) Nomor WhatsApp ditampilkan tersamar untuk akun Anda.@endif
            CSV memakai pemisah titik koma dan terbuka langsung di Excel.</p>

        @if (!$sum->total)
            <div class="card"><h3>Tidak ada tiket pada periode ini</h3><p class="muted">Ubah rentang tanggal atau pilih layanan lain.</p></div>
        @else
            <div class="lp-kpi">
                <div class="card"><span class="muted">Tiket terbit</span><strong class="num">{{ $sum->total }}</strong></div>
                <div class="card"><span class="muted">Selesai</span><strong class="num">{{ (int) $sum->done }}</strong></div>
                <div class="card"><span class="muted">Terlewat</span><strong class="num">{{ (int) $sum->skipped }}</strong></div>
                <div class="card"><span class="muted">Rata-rata menunggu</span><strong class="num">{{ $min($sum->avg_wait) }}</strong></div>
                <div class="card"><span class="muted">Rata-rata dilayani</span><strong class="num">{{ $min($sum->avg_service) }}</strong></div>
            </div>
            <p class="muted ad-sub">Online {{ (int) $sum->online }} · Kiosk {{ (int) $sum->kiosk }} · Prioritas {{ (int) $sum->priority }} · Belum selesai {{ (int) $sum->unfinished }} · Dibatalkan {{ (int) $sum->cancelled }}.
                Waktu menunggu dihitung dari terbit sampai panggilan pertama.</p>

            <h3 class="lp-h3">Per layanan</h3>
            <div class="card ad-table-wrap"><table class="ad-table">
                <thead><tr><th>Layanan</th><th class="r">Tiket</th><th class="r">Selesai</th><th class="r">Terlewat</th><th class="r">Prioritas</th><th class="r">Menunggu (rata-rata)</th><th class="r">Dilayani (rata-rata)</th></tr></thead>
                <tbody>@foreach ($perService as $r)
                    <tr><td><span class="num ad-code">{{ $r->code }}</span> {{ $r->name }}</td><td class="r num">{{ $r->total }}</td><td class="r num">{{ (int) $r->done }}</td><td class="r num">{{ (int) $r->skipped }}</td><td class="r num">{{ (int) $r->priority }}</td><td class="r num">{{ $min($r->avg_wait) }}</td><td class="r num">{{ $min($r->avg_service) }}</td></tr>
                @endforeach</tbody>
            </table></div>

            <h3 class="lp-h3">Per hari</h3>
            <div class="card ad-table-wrap"><table class="ad-table">
                <thead><tr><th>Tanggal</th><th class="r">Tiket</th><th class="r">Selesai</th><th class="r">Terlewat</th><th class="r">Online</th><th class="r">Kiosk</th><th class="r">Menunggu (rata-rata)</th></tr></thead>
                <tbody>@foreach ($perDay as $r)
                    <tr><td class="num">{{ \Carbon\Carbon::parse($r->day)->format('d/m/Y') }}</td><td class="r num">{{ $r->total }}</td><td class="r num">{{ (int) $r->done }}</td><td class="r num">{{ (int) $r->skipped }}</td><td class="r num">{{ (int) $r->online }}</td><td class="r num">{{ (int) $r->kiosk }}</td><td class="r num">{{ $min($r->avg_wait) }}</td></tr>
                @endforeach</tbody>
            </table></div>

            <h3 class="lp-h3">Rincian tiket</h3>
            <div class="card ad-table-wrap"><table class="ad-table">
                <thead><tr><th>Tanggal</th><th>Nomor</th><th>Nama pemohon</th><th>Nomor WA</th><th>Sumber</th><th>Status</th><th class="r">Menunggu</th><th class="r">Dilayani</th><th>Loket</th></tr></thead>
                <tbody>@foreach ($rows as $r)
                    <tr>
                        <td class="num">{{ \Carbon\Carbon::parse($r->queue_date)->format('d/m/Y') }}</td>
                        <td class="num">{{ $r->ticket_number }}@if ($r->priority_category) <span class="chip chip-prio">{{ $r->priority_category }}</span>@endif</td>
                        <td>{{ $r->customer_name ?: 'nama belum diisi' }}</td>
                        <td class="num">{{ $r->phone_view ?: '-' }}</td>
                        <td>{{ $r->source === 'online' ? 'Online' : 'Kiosk' }}</td>
                        <td>{{ $statusLabel[$r->status] }}</td>
                        <td class="r num">{{ $min($r->wait_sec) }}</td><td class="r num">{{ $min($r->service_sec) }}</td>
                        <td>{{ $r->counter_name ?: '-' }}</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <nav class="ad-actions" aria-label="Halaman rincian">
                @if ($rows->previousPageUrl())<a class="btn btn-secondary btn-sm" href="{{ $rows->previousPageUrl() }}">Sebelumnya</a>@endif
                @if ($rows->nextPageUrl())<a class="btn btn-secondary btn-sm" href="{{ $rows->nextPageUrl() }}">Berikutnya</a>@endif
            </nav>
        @endif
    </section>
</main>
@endsection
