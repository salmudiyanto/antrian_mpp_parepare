@extends('layouts.base')
@section('title', 'Ambil nomor antrean · MPP Parepare')
@section('head')
<meta http-equiv="refresh" content="45">
@endsection
@section('body')
<div class="kiosk kiosk-fit">
    <div class="k-top">
        <header class="k-head k-head-logo">
            <img class="logo-mark" src="{{ asset('img/logo-mark.png') }}" width="112" height="112" alt="">
            <div>
                <h1>Ambil nomor antrian</h1>
                <p>Sentuh layanan yang Anda butuhkan. Struk tercetak otomatis.</p>
            </div>
        </header>
        <div class="k-clock" aria-live="off">
            <strong id="k-time">--.--</strong>
            <span id="k-date"></span>
        </div>
    </div>

    @if (session('galat'))
        <p class="banner banner-bad k-banner" role="alert">{{ session('galat') }}</p>
    @endif

    <div class="k-scan" id="k-scan">
        <div class="k-scan-text">
            <strong>Sudah daftar online?</strong>
            <span>Arahkan QR di layar HP Anda ke kamera. Nomor antrean akan tercetak.</span>
            <span class="k-scan-state" id="k-scan-state" role="status">Menyalakan kamera...</span>
        </div>
        <div class="k-scan-cam" id="k-scan-cam" hidden>
            <video id="k-video" playsinline muted></video>
        </div>
    </div>
    <canvas id="k-canvas" hidden></canvas>
    <form method="POST" action="{{ route('kiosk.scan', ['key' => $key]) }}" id="k-scan-form">
        @csrf
        <input type="hidden" name="code" id="k-scan-code">
    </form>

    @if ($tiles->isEmpty())
        <p class="k-empty">Belum ada layanan yang aktif. Mohon hubungi petugas.</p>
    @else
        <div class="k-grid">
            @foreach ($tiles as $t)
                @php($s = $t['service'])
                @if ($t['status']['can_issue'])
                    <a class="k-tile" href="{{ route('kiosk.jenis', ['service' => $s->id, 'key' => $key]) }}">
                        <span class="svc-badge num">{{ $loop->iteration }}</span>
                        <span class="k-tile-text">
                            <span class="k-name">{{ $s->name }}</span>
                            @if ($t['status']['code'] === 'BREAK')<span class="k-status is-break">{{ $t['status']['label'] }}</span>@endif
                            <span class="k-wait">Menunggu: {{ $t['waiting'] }} orang</span>
                        </span>
                    </a>
                @else
                    <div class="k-tile is-off" aria-disabled="true">
                        <span class="svc-badge num">{{ $loop->iteration }}</span>
                        <span class="k-tile-text">
                            <span class="k-name">{{ $s->name }}</span>
                            <span class="k-status">{{ $t['status']['label'] }}</span>
                        </span>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    <div class="k-foot">
        <span class="k-prio-chip"><span class="k-star" aria-hidden="true">&#9733;</span> Prioritas: lansia, disabilitas, ibu hamil</span>
        <span class="k-foot-help">Butuh bantuan? Petugas di meja informasi siap membantu Anda.</span>
        <a class="k-reprint" href="{{ route('kiosk.ulang', ['key' => $key]) }}">Struk tidak keluar? Cetak ulang</a>
    </div>
</div>
<script src="{{ asset('js/jsQR.js') }}"></script>
<script>
(function () {
    var t = document.getElementById('k-time'), d = document.getElementById('k-date');
    function tick() {
        var now = new Date();
        t.textContent = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Makassar' }).replace(':', '.');
        d.textContent = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Makassar' });
    }
    tick(); setInterval(tick, 10000);
})();
(function () {
    var form = document.getElementById('k-scan-form'), code = document.getElementById('k-scan-code');
    var box = document.getElementById('k-scan'), state = document.getElementById('k-scan-state');
    var cam = document.getElementById('k-scan-cam'), video = document.getElementById('k-video');
    var canvas = document.getElementById('k-canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });
    var PATTERN = /^MPP[A-Za-z0-9]{32}$/i, done = false;

    function submit(value) {
        if (done) return;
        done = true;
        code.value = value;
        box.classList.add('is-reading');
        state.textContent = 'QR terbaca. Mencetak nomor...';
        form.submit();
    }

    // Kamera: dibaca di peramban (jsQR), tanpa mengirim gambar ke server.
    function tick() {
        if (done) return;
        if (video.readyState === video.HAVE_ENOUGH_DATA && video.videoWidth) {
            var w = Math.min(640, video.videoWidth), h = Math.round(video.videoHeight * w / video.videoWidth);
            canvas.width = w; canvas.height = h;
            ctx.drawImage(video, 0, 0, w, h);
            var hit = jsQR(ctx.getImageData(0, 0, w, h).data, w, h, { inversionAttempts: 'attemptBoth' });
            if (hit && PATTERN.test(hit.data)) { submit(hit.data); return; }
        }
        setTimeout(tick, 120);
    }

    function fail(text) { state.textContent = text; box.classList.add('is-off'); }

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        fail('Kamera tidak dapat dipakai pada alamat ini. Mohon hubungi petugas.');
    } else {
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false })
            .then(function (stream) {
                video.srcObject = stream;
                cam.hidden = false;
                return video.play();
            })
            .then(function () { state.textContent = 'Kamera siap.'; tick(); })
            .catch(function () { fail('Kamera tidak tersedia. Mohon hubungi petugas, atau ambil nomor langsung di bawah.'); });
    }

    // Cadangan: pemindai USB (mengetik cepat lalu Enter), bila suatu saat dipasang.
    var buf = '', last = 0;
    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey || e.altKey || e.metaKey) return;
        var now = Date.now();
        if (now - last > 150) buf = '';
        last = now;
        if (e.key === 'Enter') {
            if (PATTERN.test(buf)) { e.preventDefault(); submit(buf); }
            buf = '';
            return;
        }
        if (e.key.length === 1) buf += e.key;
    });
})();
</script>
@endsection
