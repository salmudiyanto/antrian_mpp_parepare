@extends('layouts.base')
@section('title', 'Nomor Anda · Kiosk MPP Parepare')
@section('body')
<div class="kiosk k-ticket-screen">
    <p class="k-ticket-label">{{ $copy > 0 ? 'Cetak ulang struk. Nomor antrian Anda' : 'Nomor antrian Anda' }}</p>
    <span class="ticket-number k-ticket-no">{{ $ticket->ticket_number }}</span>
    <span class="k-ticket-service">{{ $service->name }}</span>
    @if ($ticket->is_priority)<span class="k-chip"><span class="k-star" aria-hidden="true">&#9733;</span> Prioritas · {{ $ticket->priority_category }}</span>@endif
    <span class="k-ticket-ahead">Di depan Anda: {{ $ahead }} orang</span>
    <p class="k-info"><strong>Ambil struk di bawah layar ini dan simpan.</strong>Duduk di ruang tunggu. Nomor Anda akan tampil di layar TV dan dipanggil lewat pengeras suara. Bila struk tidak keluar, hubungi petugas.</p>
    <p class="k-auto">Layar kembali ke daftar layanan dalam <span id="k-count">10</span> detik</p>
    <a class="k-back" href="{{ route('kiosk.index', ['key' => $key]) }}">Selesai</a>
</div>
@if ($printMode === 'chrome')
{{-- Jalur Chrome (--kiosk-printing): struk 80 mm hanya tampil saat dicetak. Hitam di atas putih, tanpa warna.
     Isi dari App\Support\Receipt, sama dengan jalur ESC/POS. --}}
<div class="receipt" aria-hidden="true">
    @foreach ($receipt as $r)
        @switch($r['type'])
            @case('rule')<div class="r-rule"></div>@break
            @case('title')<div class="r-line r-title">{{ $r['text'] }}</div>@break
            @case('sub')<div class="r-line r-sub">{{ $r['text'] }}</div>@break
            @case('label')<div class="r-line r-label">{{ $r['text'] }}</div>@break
            @case('number')<div class="r-no">{{ $r['text'] }}</div>@break
            @case('service')<div class="r-line r-service">{{ $r['text'] }}</div>@break
            @case('chip')<div class="r-chip">&#9733; {{ $r['text'] }}</div>@break
            @case('bold')<div class="r-line r-strong">{{ $r['text'] }}</div>@break
            @default<div class="r-line">{{ $r['text'] }}</div>
        @endswitch
    @endforeach    <div class="r-feed"></div>
</div>
@endif

<script>
(function () {
    var back = {!! json_encode(route('kiosk.index', ['key' => $key])) !!};
    var PRINT_CHROME = {!! json_encode($printMode === 'chrome') !!};
    var id = 'printed-' + {!! json_encode($ticket->public_token . '-' . $copy) !!};
    // Jalur Chrome saja. Cetak sekali per tiket; muat ulang halaman tidak mencetak ulang.
    // Jalur ESC/POS dicetak pekerja di PC kiosk, halaman ini tidak memanggil window.print().
    if (PRINT_CHROME && !sessionStorage.getItem(id)) {
        sessionStorage.setItem(id, '1');
        window.print();
    }
    var left = 10, el = document.getElementById('k-count');
    setInterval(function () {
        left -= 1;
        el.textContent = Math.max(left, 0);
        if (left <= 0) location.href = back;
    }, 1000);
})();
</script>
@endsection
