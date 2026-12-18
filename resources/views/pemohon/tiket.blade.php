@extends('layouts.pemohon')
@section('title', $ticket->ticket_number . ' · Antrean MPP Parepare')
@section('isi')
<div class="pm-two" id="tiket" data-url="{{ route('pemohon.tiket.data', $ticket->public_token) }}" data-status="{{ $status }}">
    <section class="card pm-ticket @if ($status === 'CALLED') is-called @endif" aria-live="polite">
        <span class="pm-ticket-svc">{{ $service->name }}</span>
        <span class="ticket-number pm-ticket-no">{{ $ticket->ticket_number }}</span>
        @if ($ticket->is_priority)<span class="chip chip-prio">Prioritas · {{ $ticket->priority_category }}</span>@endif
        <div class="pm-perf" aria-hidden="true"></div>

        @if ($status === 'WAITING')
            <span class="pm-state">Menunggu</span>
            <span class="pm-ahead">Di depan Anda: <strong id="ahead">{{ $ahead }}</strong> orang</span>
            <span class="pm-near" id="near" @if ($ahead > $near) hidden @endif>Giliran Anda hampir tiba. Mohon bersiap di dekat loket.</span>
        @elseif ($status === 'CALLED')
            <span class="pm-state">Giliran Anda</span>
            <span class="pm-where">Silakan menuju {{ $counter_name }}</span>
            <span class="pm-ahead">Panggilan ke {{ $call_count }} dari {{ $max_recall }}</span>
        @elseif ($status === 'SERVING')
            <span class="pm-state">Sedang dilayani</span>
            <span class="pm-where">{{ $counter_name }}</span>
        @elseif ($status === 'DONE')
            <span class="pm-state">Selesai</span>
            <span class="pm-ahead">Terima kasih sudah menggunakan layanan MPP.</span>
        @elseif ($status === 'SKIPPED')
            <span class="pm-state">Nomor dilewati</span>
            <span class="pm-ahead">Anda tidak hadir saat dipanggil. Temui petugas di loket, atau ambil nomor baru.</span>
        @else
            <span class="pm-state">Dibatalkan</span>
            <span class="pm-ahead">Nomor ini sudah tidak berlaku. Anda bisa mengambil nomor baru.</span>
        @endif
    </section>

    <aside class="card pm-side">
        <h2>Sedang dipanggil di layanan ini</h2>
        <p class="num pm-now" id="now">{{ $now_calling ?: 'Belum ada' }}</p>
        <p class="muted">Halaman ini diperbarui otomatis. Anda juga akan mendengar panggilan dan melihat nomor di layar TV ruang tunggu.</p>
        <p class="muted pm-hint">Simpan tautan halaman ini untuk membukanya lagi.</p>
        @if (in_array($status, ['DONE', 'SKIPPED', 'CANCELLED'], true))
            <a class="btn btn-secondary btn-block" href="{{ route('pemohon.index') }}">Ambil nomor lagi</a>
        @endif
    </aside>
</div>
@if (in_array($status, ['WAITING', 'CALLED', 'SERVING'], true))
<script>
(function () {
    var box = document.getElementById('tiket');
    var status = box.dataset.status;
    function tick() {
        if (document.hidden) return;
        fetch(box.dataset.url, { cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) return;
                if (d.status !== status) {
                    if (d.status === 'CALLED' && navigator.vibrate) navigator.vibrate([300, 150, 300]);
                    location.reload();
                    return;
                }
                var a = document.getElementById('ahead');
                if (a && d.ahead !== null) {
                    a.textContent = d.ahead;
                    var n = document.getElementById('near');
                    if (n) n.hidden = d.ahead > d.near;
                }
                document.getElementById('now').textContent = d.now_calling || 'Belum ada';
            })
            .catch(function () {});
    }
    setInterval(tick, 5000);
})();
</script>
@endif
@endsection
