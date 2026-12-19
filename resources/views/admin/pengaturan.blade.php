@extends('layouts.admin')
@section('title', 'Pengaturan · Antrean MPP Parepare')
@section('isi')
<h1>Pengaturan</h1>
<form class="card ad-section" method="POST" action="{{ route('admin.pengaturan.update') }}">
    @csrf @method('PUT')
    <div class="field"><label for="running_text">Teks berjalan di layar TV</label>
        <input id="running_text" name="running_text" class="input" maxlength="500" value="{{ $v('running_text') }}"></div>
    <div class="ad-row" style="margin-top: var(--space-4)">
        <div class="field"><label for="max_recall">Batas panggilan per tiket</label><input id="max_recall" name="max_recall" type="number" min="1" max="10" class="input" value="{{ $v('max_recall', 3) }}" required></div>
        <div class="field"><label for="near_turn_threshold">Kirim "giliran hampir tiba" pada urutan ke</label><input id="near_turn_threshold" name="near_turn_threshold" type="number" min="1" max="10" class="input" value="{{ $v('near_turn_threshold', 2) }}" required></div>
        <div class="field"><label for="online_rate_limit_per_hour">Batas nomor online per perangkat per jam</label><input id="online_rate_limit_per_hour" name="online_rate_limit_per_hour" type="number" min="1" max="100" class="input" value="{{ $v('online_rate_limit_per_hour', 10) }}" required></div>
    </div>
    <div class="ad-row" style="margin-top: var(--space-4)">
        <div class="field"><label for="default_break_start">Istirahat bawaan mulai</label><input id="default_break_start" name="default_break_start" type="time" class="input" value="{{ $v('default_break_start', '12:00') }}" required></div>
        <div class="field"><label for="default_break_end">Istirahat bawaan selesai</label><input id="default_break_end" name="default_break_end" type="time" class="input" value="{{ $v('default_break_end', '13:00') }}" required></div>
    </div>
    <div class="ad-row" style="margin-top: var(--space-4)">
        <div class="field"><label for="wa_gateway">Gateway WhatsApp</label>
            <select id="wa_gateway" name="wa_gateway" class="input">
                <option value="null" @if ($v('wa_gateway', 'null') === 'null') selected @endif>Nonaktif (pesan tidak dikirim)</option>
                <option value="http" @if ($v('wa_gateway', 'null') === 'http') selected @endif>Aktif (HTTP, diatur di .env)</option>
            </select></div>
        <div class="field"><label for="wa_throttle_ms">Jeda antar pesan WA (milidetik)</label><input id="wa_throttle_ms" name="wa_throttle_ms" type="number" min="0" max="60000" class="input" value="{{ $v('wa_throttle_ms', 1500) }}" required></div>
    </div>
    <p class="muted ad-sub">Istirahat bawaan hanya menjadi acuan saat mengisi jadwal; jam yang berlaku adalah yang tersimpan di jadwal tiap layanan.</p>
    <div class="ad-actions"><button class="btn btn-primary" type="submit">Simpan pengaturan</button></div>
</form>

<section class="ad-section">
    <h2>Permintaan QR lewat WhatsApp</h2>
    <div class="card">
        <p class="muted">Pemohon menekan tombol di halaman QR, WhatsApp terbuka dengan pesan <code>QR kode</code>, lalu server membalas dengan gambar QR. Pesan masuk diterima bot lalu diteruskan ke alamat di bawah.</p>
        <ul class="ad-checks">
            @foreach ($waChecks as [$label, $ok, $hint])
                <li>
                    @if ($ok)<span class="chip chip-ok">Siap</span>@else<span class="chip chip-warn">Belum</span>@endif
                    <span>{{ $label }}@unless ($ok) <span class="muted ad-sub">: {{ $hint }}</span>@endunless</span>
                </li>
            @endforeach
        </ul>
        <div class="field">
            <label for="wa_webhook_url">Alamat webhook (diteruskan oleh bot)</label>
            <input id="wa_webhook_url" class="input" readonly value="{{ $webhookUrl }}" onfocus="this.select()">
            <p class="muted ad-sub">Dikirim dengan metode POST dan header <code>X-Webhook-Secret</code>. Bot di server yang sama sebaiknya memakai alamat internal (mis. <code>http://localhost/.../wa/webhook</code>). Nilai rahasia tidak ditampilkan di sini.</p>
        </div>
        <p><a href="{{ route('admin.walog.index', ['tab' => 'masuk']) }}">Lihat pesan masuk</a></p>
    </div>
</section>

<section class="ad-section">
    <h2>Alamat kiosk</h2>
    <div class="card">
        @if ($kioskUrl)
            <p class="muted">Jadikan alamat ini halaman awal Chrome kiosk. Rahasiakan; siapa pun yang memilikinya bisa mengambil nomor.</p>
            <input class="input" style="width:100%" readonly value="{{ $kioskUrl }}" onfocus="this.select()" aria-label="Alamat kiosk">
            <p class="muted ad-sub">Untuk membuat kunci baru, jalankan <code>php artisan kiosk:key</code> di server.</p>
        @else
            <p class="muted">Kunci kiosk belum dibuat. Jalankan <code>php artisan kiosk:key</code> di server untuk membuatnya.</p>
        @endif
    </div>
</section>
@endsection
