@extends('layouts.admin')
@section('title', 'Pengguna · Antrean MPP Parepare')
@section('isi')
<div class="ad-head"><h1>Pengguna</h1><a class="btn btn-primary" href="{{ route('admin.pengguna.create') }}">Tambah pengguna</a></div>
<div class="card ad-table-wrap">
<table class="ad-table">
    <thead><tr><th>Nama</th><th>Nama pengguna</th><th>Peran</th><th>Layanan</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @foreach ($users as $u)
        <tr>
            <td>{{ $u->name }}@if ($u->position)<div class="muted ad-sub">{{ $u->position }}</div>@endif</td>
            <td class="num">{{ $u->username }}</td>
            <td>{{ $u->roleLabel() }}</td>
            <td>
                @if (in_array($u->role, ['operator', 'pimpinan'], true))
                    {{ $u->services->pluck('code')->implode(', ') ?: 'Belum ditugaskan' }}
                @else Semua layanan @endif
            </td>
            <td>@if ($u->is_active)<span class="chip chip-ok">Aktif</span>@else<span class="chip chip-neutral">Nonaktif</span>@endif</td>
            <td class="r"><a class="btn btn-secondary btn-sm" href="{{ route('admin.pengguna.edit', $u) }}">Ubah</a></td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@endsection
