@extends('layouts.base')
@section('title', 'Cetak ulang struk · Kiosk MPP Parepare')
@section('body')
<div class="kiosk">
    <header class="k-head">
        <h1>Cetak ulang struk</h1>
        <p>Untuk struk yang tidak keluar atau hilang. Nomor Anda tidak berubah. QR pendaftaran online juga bisa dipindai lagi di layar awal.</p>
    </header>

    @if (session('galat'))
        <p class="banner banner-bad k-banner" role="alert">{{ session('galat') }}</p>
    @endif

    <form method="POST" action="{{ route('kiosk.ulang.proses', ['key' => $key]) }}" id="u-form" class="k-ulang">
        @csrf
        <input type="hidden" name="service_id" id="u-service">
        <input type="hidden" name="number" id="u-number">

        <div class="k-ulang-cols">
        <section>
        <h2>1. Layanan</h2>
        <div class="k-ulang-svc" role="radiogroup" aria-label="Layanan">
            @foreach ($services as $s)
                <button type="button" class="k-ulang-key" data-service="{{ $s->id }}" role="radio" aria-checked="false"><span class="num">{{ $s->code }}</span><small>{{ $s->name }}</small></button>
            @endforeach
        </div>
        </section>

        <section>
        <h2>2. Nomor di struk</h2>
        <div class="k-ulang-show" id="u-show" aria-live="polite">Pilih layanan dulu</div>
        <div class="k-ulang-pad">
            @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $d)
                <button type="button" class="k-ulang-key" data-digit="{{ $d }}">{{ $d }}</button>
            @endforeach
            <button type="button" class="k-ulang-key" data-act="del">Hapus</button>
            <button type="button" class="k-ulang-key" data-digit="0">0</button>
            <button type="submit" class="k-ulang-key k-ulang-go" id="u-go" disabled>Cetak</button>
        </div>
        </section>
        </div>
    </form>

    <a class="k-back" href="{{ route('kiosk.index', ['key' => $key]) }}">Kembali</a>
</div>
<script>
(function () {
    var back = {!! json_encode(route('kiosk.index', ['key' => $key])) !!};
    var svc = document.getElementById('u-service'), num = document.getElementById('u-number');
    var show = document.getElementById('u-show'), go = document.getElementById('u-go'), form = document.getElementById('u-form');
    var code = '', digits = '', timer;

    function idle() { clearTimeout(timer); timer = setTimeout(function () { location.href = back; }, 60000); }
    function refresh() {
        num.value = digits;
        show.textContent = code ? code + '-' + (digits ? digits.padStart(3, '0') : '___') : 'Pilih layanan dulu';
        go.disabled = !(svc.value && digits.length > 0);
    }
    document.querySelectorAll('[data-service]').forEach(function (b) {
        b.addEventListener('click', function () {
            svc.value = b.getAttribute('data-service');
            code = b.querySelector('.num').textContent;
            document.querySelectorAll('[data-service]').forEach(function (o) {
                var on = o === b; o.classList.toggle('is-on', on); o.setAttribute('aria-checked', on ? 'true' : 'false');
            });
            idle(); refresh();
        });
    });
    document.querySelectorAll('[data-digit]').forEach(function (b) {
        b.addEventListener('click', function () { if (digits.length < 3) digits += b.getAttribute('data-digit'); idle(); refresh(); });
    });
    document.querySelector('[data-act="del"]').addEventListener('click', function () { digits = digits.slice(0, -1); idle(); refresh(); });
    // Cegah dobel tekan: satu sentuhan, satu cetak.
    form.addEventListener('submit', function () { setTimeout(function () { go.disabled = true; }, 0); });
    idle(); refresh();
})();
</script>
@endsection
