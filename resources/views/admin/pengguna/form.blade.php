@extends('layouts.admin')
@section('title', ($user ? 'Ubah pengguna' : 'Tambah pengguna') . ' · Antrean MPP Parepare')
@section('isi')
<h1>{{ $user ? 'Ubah pengguna' : 'Tambah pengguna' }}</h1>
<form class="card ad-section" method="POST" action="{{ $user ? route('admin.pengguna.update', $user) : route('admin.pengguna.store') }}">
    @csrf
    @if ($user) @method('PUT') @endif
    @php($val = function ($k, $d = '') use ($user) { return old($k, $user ? $user->$k : $d); })
    <div class="ad-row">
        <div class="field"><label for="name">Nama lengkap</label><input id="name" name="name" class="input" maxlength="100" value="{{ $val('name') }}" required></div>
        <div class="field"><label for="username">Nama pengguna</label><input id="username" name="username" class="input" maxlength="50" value="{{ $val('username') }}" autocomplete="off" required></div>
        <div class="field"><label for="position">Jabatan (boleh kosong)</label><input id="position" name="position" class="input" maxlength="100" value="{{ $val('position') }}"></div>
    </div>
    <div class="ad-row" style="margin-top: var(--space-4)">
        <div class="field"><label for="role">Peran</label>
            <select id="role" name="role" class="input">
                @foreach (['operator' => 'Petugas loket', 'admin' => 'Admin', 'pimpinan' => 'Pimpinan', 'kepala_mpp' => 'Kepala MPP'] as $k => $l)
                    <option value="{{ $k }}" @if ($val('role', 'operator') === $k) selected @endif>{{ $l }}</option>
                @endforeach
            </select></div>
        <div class="field"><label for="password">{{ $user ? 'Kata sandi baru (kosongkan bila tidak diganti)' : 'Kata sandi (minimal 8 karakter)' }}</label>
            <input id="password" name="password" type="password" class="input" autocomplete="new-password" @unless ($user) required @endunless></div>
        <label class="ad-check"><input type="checkbox" name="is_active" value="1" @if (old('is_active', $user ? $user->is_active : true)) checked @endif> Akun aktif</label>
    </div>
    <fieldset class="reasons" style="margin-top: var(--space-6)">
        <legend>Layanan yang ditugaskan (untuk petugas loket dan pimpinan)</legend>
        @php($mine = old('services', $user ? $user->services->pluck('id')->all() : []))
        @forelse ($services as $s)
            <label class="reason"><input type="checkbox" name="services[]" value="{{ $s->id }}" @if (in_array($s->id, (array) $mine)) checked @endif> {{ $s->code }} · {{ $s->name }}</label>
        @empty
            <p class="muted">Belum ada layanan. Buat layanan lebih dulu.</p>
        @endforelse
        <p class="muted ad-sub">Admin dan Kepala MPP melihat semua layanan, jadi tidak perlu penugasan.</p>
    </fieldset>
    <div class="ad-actions">
        <button class="btn btn-primary" type="submit">Simpan</button>
        <a class="btn btn-secondary" href="{{ route('admin.pengguna.index') }}">Batal</a>
    </div>
</form>
@endsection
