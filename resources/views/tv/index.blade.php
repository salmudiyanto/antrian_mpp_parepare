<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Layar antrean · MPP Parepare</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('img/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('img/favicon-64.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/apple-touch-icon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tv.css') }}?v={{ filemtime(public_path('css/tv.css')) }}">
</head>
<body class="tv" data-url="{{ $dataUrl }}" data-audio="{{ asset('audio') }}" data-viewer="{{ $viewer ? '1' : '0' }}">
    <header class="tv-bar">
        <h2 class="tv-title"><img class="logo-mark" src="{{ asset('img/logo-mark.png') }}" width="44" height="44" alt=""><span>Mal Pelayanan Publik Kota Parepare</span></h2>
        <div class="tv-clock"><span id="tv-date"></span><strong id="tv-time">--.--</strong></div>
    </header>
    <div class="tv-main">
        <section class="tv-left" aria-label="Pengumuman">
            <div class="tv-media" id="media">
                <div class="tv-media-empty" id="media-empty">
                    <strong>Area pengumuman</strong>
                    <span>Gambar atau video yang diunggah admin tampil di sini.</span>
                    <small>Tunggu nomor Anda dipanggil di layar ini.</small>
                </div>
            </div>
            <div class="tv-caption" id="caption" hidden>
                <strong id="cap-title"></strong>
                <span id="cap-text"></span>
            </div>
        </section>

        <section class="tv-right">
            <div class="tv-call" id="call" aria-live="polite">
                <h1>Sedang dipanggil</h1>
                <div class="tv-call-empty" id="call-empty">Belum ada panggilan.</div>
                <div class="tv-call-main" id="call-main" hidden>
                    <span class="ticket-number tv-call-no" id="call-no"></span>
                    <span class="tv-call-svc" id="call-svc"></span>
                    <div class="tv-call-row">
                        <span class="tv-call-where" id="call-where"></span>
                        <span class="tv-prio" id="call-prio" hidden><span class="tv-star" aria-hidden="true">&#9733;</span> Prioritas</span>
                    </div>
                </div>
                <ul class="tv-call-more" id="call-more"></ul>
            </div>

            <div class="tv-cells" id="cells" aria-label="Status layanan"></div>
        </section>
    </div>

    <div class="tv-ticker" aria-label="Informasi">
        <div class="tv-ticker-track" id="ticker"></div>
    </div>

    <script>
    (function () {
        var t = document.getElementById('tv-time'), d = document.getElementById('tv-date');
        function tick() {
            var n = new Date();
            t.textContent = n.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Makassar' }).replace(':', '.');
            d.textContent = n.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Makassar' });
        }
        tick(); setInterval(tick, 10000);
    })();
    </script>
    <div class="tv-sound" id="sound-warn" hidden>Suara belum aktif. Sentuh atau klik layar satu kali.</div>
    <script src="{{ asset('js/tv.js') }}?v={{ filemtime(public_path('js/tv.js')) }}"></script>
</body>
</html>
