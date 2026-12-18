@extends('layouts.pemohon')
@section('title', $service->name . ' · Antrean MPP Parepare')
@section('isi')
<a class="pm-back" href="{{ route('pemohon.index') }}">Kembali ke daftar layanan</a>
<h1>Data pemohon</h1>

<div class="pm-two">
    <form class="card" method="POST" action="{{ route('pemohon.ambil', $service) }}" novalidate>
        @csrf
        <div class="field">
            <label for="name">Nama lengkap</label>
            <input id="name" name="name" class="input @error('name') is-error @enderror" value="{{ old('name') }}"
                   maxlength="100" autocomplete="name" required aria-describedby="name-err" placeholder="Nama sesuai KTP">
            @error('name')<p class="error-text" id="name-err">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="phone">Nomor WhatsApp</label>
            <input id="phone" name="phone" type="tel" inputmode="tel" class="input @error('phone') is-error @enderror"
                   value="{{ old('phone') }}" maxlength="20" autocomplete="tel" required aria-describedby="phone-hint phone-err" placeholder="08xxxxxxxxxx">
            @error('phone')<p class="error-text" id="phone-err">{{ $message }}</p>@enderror
            <p class="muted pm-hint" id="phone-hint">Dipakai untuk mengirim nomor antrean dan pemberitahuan giliran setelah QR dipindai. Contoh: 081234567890.</p>
        </div>
        <button class="btn btn-primary btn-block pm-submit" type="submit">Buat QR pendaftaran</button>
    </form>

    <aside class="card pm-summary">
        <h2>{{ $service->name }}</h2>
        <p class="pm-status @if ($status['code'] === 'BREAK') is-break @else is-open @endif">{{ $status['label'] }}</p>
        @if ($service->requirements)
            <h3>Persyaratan</h3>
            <div class="muted">{!! nl2br(e($service->requirements)) !!}</div>
        @endif
        <p class="muted pm-hint">Setelah mendaftar, Anda mendapat QR. Datang ke MPP dan pindai QR di kiosk untuk mendapatkan nomor antrean. Satu nomor WhatsApp hanya bisa memiliki satu pendaftaran atau antrean aktif di layanan ini.</p>
    </aside>
</div>
<script>
document.querySelector('form').addEventListener('submit', function (e) {
    var b = e.target.querySelector('button[type=submit]');
    setTimeout(function () { b.disabled = true; }, 0);
});
</script>
@endsection
