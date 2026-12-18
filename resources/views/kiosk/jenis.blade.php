@extends('layouts.base')
@section('title', $service->name . ' · Kiosk MPP Parepare')
@section('body')
<div class="kiosk">
    <header class="k-head">
        <h1>{{ $service->name }}</h1>
        <p>{{ $status['label'] }}. Pilih jenis nomor.</p>
    </header>

    <form method="POST" action="{{ route('kiosk.ambil', ['service' => $service->id, 'key' => $key]) }}" class="k-choices" id="k-form">
        @csrf
        <button class="k-btn k-btn-main" type="submit" name="category" value="">
            <span>Ambil nomor</span>
            <small>Antrean umum</small>
        </button>

        <div class="k-prio">
            <h2>Nomor prioritas</h2>
            <p>Untuk lansia, penyandang disabilitas, dan ibu hamil. Tekan bersama petugas yang mendampingi.</p>
            <div class="k-prio-row">
                <button class="k-btn k-btn-prio" type="submit" name="category" value="LANSIA"><span class="k-star" aria-hidden="true">&#9733;</span>Lansia</button>
                <button class="k-btn k-btn-prio" type="submit" name="category" value="DISABILITAS"><span class="k-star" aria-hidden="true">&#9733;</span>Penyandang disabilitas</button>
                <button class="k-btn k-btn-prio" type="submit" name="category" value="IBU_HAMIL"><span class="k-star" aria-hidden="true">&#9733;</span>Ibu hamil</button>
            </div>
        </div>
        <p class="k-note"><strong>Nomor prioritas dipanggil lebih dulu.</strong>Petugas loket dapat memindahkan nomor ke antrian biasa bila tidak sesuai.</p>    </form>

    <a class="k-back" href="{{ route('kiosk.index', ['key' => $key]) }}">Kembali</a>
</div>
<script>
(function () {
    var back = {!! json_encode(route('kiosk.index', ['key' => $key])) !!};
    // Tanpa sentuhan 60 detik: kembali ke awal untuk pengunjung berikutnya.
    setTimeout(function () { location.href = back; }, 60000);
    // Cegah dobel tekan: satu sentuhan, satu nomor.
    document.getElementById('k-form').addEventListener('submit', function () {
        setTimeout(function () {
            document.querySelectorAll('#k-form button').forEach(function (b) { b.disabled = true; });
        }, 0);
    });
})();
</script>
@endsection
