@extends('layouts.admin')
@section('title', 'Tambah layanan · Antrean MPP Parepare')
@section('isi')
<h1>Tambah layanan</h1>
<form class="card ad-section" method="POST" action="{{ route('admin.layanan.store') }}">
    @csrf
    @include('admin.layanan._data')
    <div class="ad-actions">
        <button class="btn btn-primary" type="submit">Simpan layanan</button>
        <a class="btn btn-secondary" href="{{ route('admin.layanan.index') }}">Batal</a>
    </div>
</form>
@endsection
