@extends('layouts.pemohon')
@section('title', 'QR pendaftaran · Antrean MPP Parepare')
@section('isi')
<div class="pm-two" id="daftar" data-url="{{ route('pemohon.daftar.data', $reg->token) }}">
    <section class="card pm-qr" aria-live="polite">
        @if ($expired)
            <h1>QR sudah kedaluwarsa</h1>
            <p>QR untuk {{ $service->name }} hanya berlaku pada hari pendaftaran, sampai layanan tutup. Daftar ulang untuk mendapatkan QR baru, atau ambil nomor langsung di kiosk.</p>
            <a class="btn btn-primary btn-block" href="{{ route('pemohon.index') }}">Daftar ulang</a>
        @else
            <h1>Pendaftaran berhasil</h1>
            <p class="pm-qr-lead">Tunjukkan QR ini ke pemindai di mesin kiosk MPP untuk mendapatkan <strong>nomor antrean</strong>.</p>
            <div class="pm-qr-box" role="img" aria-label="QR pendaftaran atas nama {{ $reg->customer_name }}">{!! $qr !!}</div>
            <p class="pm-qr-name"><strong>{{ $reg->customer_name }}</strong><br><span class="muted">{{ $service->name }}</span></p>
            <p class="muted pm-hint">Berlaku hari ini sampai pukul {{ \App\Services\Queue\Availability::hm($reg->expires_at->format('H:i')) }}. Naikkan kecerahan layar HP agar mudah dipindai.</p>
            @if ($waLink)
                <div class="pm-wa" id="wa">
                    <h2>Kirim QR ke WhatsApp</h2>
                    <div id="wa-idle" @if (in_array($waStatus, ['SENT', 'QUEUED'], true)) hidden @endif>
                        <a class="btn btn-primary btn-block" href="{{ $waLink }}" target="_blank" rel="noopener">Kirim QR ke WhatsApp saya</a>
                        <p class="muted pm-hint">Tombol membuka WhatsApp dengan pesan yang sudah terisi. Kirim pesan itu dari nomor <strong>{{ $maskedPhone }}</strong>, lalu QR dibalas ke nomor tersebut. Dengan menekan tombol ini Anda setuju dibalas lewat WhatsApp.</p>
                        <p class="banner banner-warn pm-wa-fail" id="wa-failed" role="status" @if ($waStatus !== 'FAILED') hidden @endif>QR gagal dikirim. Coba kirim pesannya lagi, atau gunakan QR di halaman ini.</p>
                    </div>
                    <div id="wa-done" @unless (in_array($waStatus, ['SENT', 'QUEUED'], true)) hidden @endunless>
                        <p class="banner banner-ok" id="wa-done-text" role="status">{{ $waStatus === 'SENT' ? 'QR sudah dikirim ke WhatsApp Anda.' : 'QR sedang dikirim ke WhatsApp Anda.' }}</p>
                        <form method="POST" action="{{ route('pemohon.daftar.kirim-ulang', $reg->token) }}" id="wa-resend" class="pm-wa-resend" @unless ($waResend) hidden @endunless>
                            @csrf
                            <button type="submit" class="pm-link">Kirim ulang</button>
                        </form>
                    </div>
                </div>
            @endif
            @if ($reg->phoneChangesLeft() > 0)
                <details class="pm-fix" @if ($errors->has('phone')) open @endif>
                    <summary>Salah nomor WhatsApp? Ubah nomor</summary>
                    <form method="POST" action="{{ route('pemohon.daftar.nomor', $reg->token) }}">
                        @csrf
                        <div class="field">
                            <label for="phone">Nomor WhatsApp yang benar</label>
                            <input id="phone" name="phone" type="tel" inputmode="tel" class="input @error('phone') is-error @enderror" value="{{ old('phone') }}" maxlength="20" autocomplete="tel" required placeholder="08xxxxxxxxxx">
                            @error('phone')<p class="error-text">{{ $message }}</p>@enderror
                            <p class="muted pm-hint">Nomor sekarang {{ $maskedPhone }}. Bisa diubah {{ $reg->phoneChangesLeft() }} kali lagi.</p>
                        </div>
                        <button type="submit" class="btn btn-secondary btn-block">Simpan nomor</button>
                    </form>
                </details>
            @endif
        @endif
    </section>

    <aside class="card pm-side">
        <h2>Langkah berikutnya</h2>
        <ol class="pm-steps">
            <li>Datang ke MPP Kota Parepare.</li>
            <li>Arahkan QR ini ke pemindai di mesin kiosk.</li>
            <li>Ambil struk bernomor antrean, lalu tunggu panggilan di layar TV.</li>
        </ol>
        <p class="muted">Anda belum masuk antrean sampai QR dipindai. Nomor ditentukan menurut waktu pemindaian, dan setelah itu halaman ini otomatis berubah menjadi tiket digital.</p>
        <p class="muted pm-hint">Simpan tautan halaman ini. QR hanya bisa dipakai satu kali.</p>
    </aside>
</div>
@unless ($expired)
<script>
(function () {
    var box = document.getElementById('daftar');
    setInterval(function () {
        if (document.hidden) return;
        fetch(box.dataset.url, { cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) return;
                var wa = document.getElementById('wa');
                if (wa && d.wa_status) {
                    var done = d.wa_status === 'SENT' || d.wa_status === 'QUEUED';
                    document.getElementById('wa-idle').hidden = done;
                    document.getElementById('wa-done').hidden = !done;
                    document.getElementById('wa-failed').hidden = d.wa_status !== 'FAILED';
                    document.getElementById('wa-done-text').textContent = d.wa_status === 'SENT' ? 'QR sudah dikirim ke WhatsApp Anda.' : 'QR sedang dikirim ke WhatsApp Anda.';
                    document.getElementById('wa-resend').hidden = !d.wa_resend;
                }
                if (d.status === 'CLAIMED' && d.url) { location.href = d.url; }
                else if (d.status === 'EXPIRED') { location.reload(); }
            })
            .catch(function () {});
    }, 4000);
})();
</script>
@endunless
@endsection
