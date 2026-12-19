@extends('layouts.admin')
@section('title', 'Layanan dan jadwal · Antrean MPP Parepare')
@section('isi')
<div class="ad-head">
    <h1>Layanan dan jadwal</h1>
    <a class="btn btn-primary" href="{{ route('admin.layanan.create') }}">Tambah layanan</a>
</div>
<div class="card ad-table-wrap">
<table class="ad-table">
    <thead><tr><th>Layanan</th><th>Status</th><th class="r">Hari buka</th><th class="r">Loket</th><th></th></tr></thead>
    <tbody>
    @forelse ($services as $s)
        <tr>
            <td><span class="num ad-code">{{ $s->code }}</span> {{ $s->name }} @if ($s->short_name !== '')<span class="muted">({{ $s->short_name }})</span>@endif</td>
            <td>@if ($s->is_active)<span class="chip chip-ok">Aktif</span>@else<span class="chip chip-neutral">Nonaktif</span>@endif</td>
            <td class="r num">{{ $days->get($s->id, 0) }} dari 7</td>
            <td class="r num">{{ $s->counters_count }}</td>
            <td class="r"><a class="btn btn-secondary btn-sm" href="{{ route('admin.layanan.edit', $s) }}">Atur</a></td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">Belum ada layanan. Tekan Tambah layanan untuk membuat yang pertama.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
