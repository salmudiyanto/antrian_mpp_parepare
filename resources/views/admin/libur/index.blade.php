@extends('layouts.admin')
@section('title', 'Hari libur · Antrean MPP Parepare')
@section('isi')
<h1>Hari libur</h1>
<p class="muted">Pada tanggal libur, nomor tidak bisa diambil di kiosk maupun web. Pilih Semua layanan untuk libur nasional atau cuti bersama.</p>

<section class="ad-section">
    <form class="card ad-row" method="POST" action="{{ route('admin.libur.store') }}">
        @csrf
        <div class="field"><label for="closure_date">Tanggal</label>
            <input id="closure_date" name="closure_date" type="date" class="input" value="{{ old('closure_date') }}" required></div>
        <div class="field"><label for="service_id">Layanan</label>
            <select id="service_id" name="service_id" class="input">
                <option value="">Semua layanan</option>
                @foreach ($services as $s)<option value="{{ $s->id }}" @if (old('service_id') == $s->id) selected @endif>{{ $s->code }} · {{ $s->name }}</option>@endforeach
            </select></div>
        <div class="field"><label for="reason">Keterangan</label>
            <input id="reason" name="reason" class="input" maxlength="150" value="{{ old('reason') }}" placeholder="Contoh: Cuti bersama"></div>
        <div><button class="btn btn-primary" type="submit">Catat libur</button></div>
    </form>
</section>

<div class="card ad-table-wrap">
<table class="ad-table">
    <thead><tr><th>Tanggal</th><th>Layanan</th><th>Keterangan</th><th></th></tr></thead>
    <tbody>
    @forelse ($closures as $c)
        <tr>
            <td class="num">{{ $c->closure_date->format('d/m/Y') }}@if ($c->closure_date->format('Y-m-d') === $today) <span class="chip chip-warn">Hari ini</span>@endif</td>
            <td>{{ $c->service ? $c->service->code . ' · ' . $c->service->name : 'Semua layanan' }}</td>
            <td>{{ $c->reason ?: 'Tanpa keterangan' }}</td>
            <td class="r"><form method="POST" action="{{ route('admin.libur.destroy', $c) }}" onsubmit="return confirm('Hapus hari libur ini?');">@csrf @method('DELETE')<button class="btn btn-secondary btn-sm" type="submit">Hapus</button></form></td>
        </tr>
    @empty
        <tr><td colspan="4" class="muted">Belum ada hari libur tercatat dalam 30 hari terakhir atau ke depan.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
