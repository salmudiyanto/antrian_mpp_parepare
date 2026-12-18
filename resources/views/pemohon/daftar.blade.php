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
                if (d.status === 'CLAIMED' && d.url) { location.href = d.url; }
                else if (d.status === 'EXPIRED') { location.reload(); }
            })
            .catch(function () {});
    }, 4000);
})();
</script>
@endunless
@endsection
