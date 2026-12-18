@extends('layouts.admin')
@section('title', $service->name . ' · Antrean MPP Parepare')
@section('isi')
<div class="ad-head">
    <h1>{{ $service->code }} · {{ $service->name }}</h1>
    <a class="ad-link-inline" href="{{ route('admin.layanan.index') }}">Kembali ke daftar</a>
</div>

<section class="ad-section">
    <h2>Data layanan</h2>
    <form class="card" method="POST" action="{{ route('admin.layanan.update', $service) }}">
        @csrf @method('PUT')
        @include('admin.layanan._data')
        <div class="ad-actions"><button class="btn btn-primary" type="submit">Simpan data</button></div>
    </form>
</section>

<section class="ad-section">
    <h2>Jadwal mingguan</h2>
    <form class="card" method="POST" action="{{ route('admin.layanan.jadwal', $service) }}">
        @csrf @method('PUT')
        <p class="muted">Kosongkan jam buka dan tutup untuk hari libur. Jam tutup adalah batas pengaman: nomor berhenti terbit di jam itu bila petugas lupa menekan Tutup nomor. Istirahat hanya menjeda panggilan.</p>
        <table class="ad-sched">
            <thead><tr><th>Hari</th><th>Buka</th><th>Tutup</th><th>Istirahat mulai</th><th>Istirahat selesai</th></tr></thead>
            <tbody>
            @foreach ($days as $wd => $label)
                @php($s = $schedules->get($wd))
                @php($v = function ($k, $col) use ($s, $wd) { $o = old('d.' . $wd . '.' . $k); return $o !== null ? $o : ($s && $s->$col ? substr($s->$col, 0, 5) : ''); })
                <tr>
                    <th scope="row">{{ $label }}</th>
                    <td><input class="input" type="time" name="d[{{ $wd }}][open]" value="{{ $v('open', 'open_time') }}" aria-label="{{ $label }} buka"></td>
                    <td><input class="input" type="time" name="d[{{ $wd }}][close]" value="{{ $v('close', 'close_time') }}" aria-label="{{ $label }} tutup"></td>
                    <td><input class="input" type="time" name="d[{{ $wd }}][bs]" value="{{ $v('bs', 'break_start') }}" aria-label="{{ $label }} istirahat mulai"></td>
                    <td><input class="input" type="time" name="d[{{ $wd }}][be]" value="{{ $v('be', 'break_end') }}" aria-label="{{ $label }} istirahat selesai"></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="ad-actions"><button class="btn btn-primary" type="submit">Simpan jadwal</button></div>
    </form>
</section>

<section class="ad-section">
    <h2>Loket</h2>
    <div class="card">
        @forelse ($counters as $c)
            <form class="ad-row" method="POST" action="{{ route('admin.loket.update', $c) }}" style="margin-bottom: var(--space-3)">
                @csrf @method('PUT')
                <div class="field"><label for="c{{ $c->id }}">Loket {{ $c->number }}</label>
                    <input id="c{{ $c->id }}" name="name" class="input" maxlength="50" value="{{ $c->name }}" required></div>
                <label class="ad-check"><input type="checkbox" name="is_active" value="1" @if ($c->is_active) checked @endif> Aktif</label>
                <div><button class="btn btn-secondary" type="submit">Simpan loket</button></div>
            </form>
        @empty
            <p class="muted">Belum ada loket. Tanpa loket, layanan ini tidak bisa memanggil antrean.</p>
        @endforelse
        <form class="ad-row" method="POST" action="{{ route('admin.loket.store', $service) }}" style="margin-top: var(--space-6)">
            @csrf
            <div class="field"><label for="newname">Loket baru (nama boleh kosong)</label>
                <input id="newname" name="name" class="input" maxlength="50" placeholder="Loket {{ $counters->max('number') + 1 }}"></div>
            <div><button class="btn btn-primary" type="submit">Tambah loket</button></div>
        </form>
    </div>
</section>
@endsection
