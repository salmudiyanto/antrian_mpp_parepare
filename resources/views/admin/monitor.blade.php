@extends('layouts.admin')
@section('title', 'Monitor live · Antrean MPP Parepare')
@section('isi')
<div class="ad-head">
    <h1>Monitor live</h1>
    <span class="ad-meta">Diperbarui otomatis tiap 3 detik · {{ $time }} · {{ auth()->user()->name }}</span>
</div>
<p>{{ $summary }}</p>

@if ($print['failed'] > 0 || $print['late'] > 0)
    <p class="banner banner-warn" role="alert">Cetak struk kiosk bermasalah: {{ $print['late'] }} menunggu lebih dari 1 menit, {{ $print['failed'] }} gagal hari ini. Periksa printer dan pekerja cetak di PC kiosk (php artisan kiosk:print-jobs).</p>
@endif

<div class="card ad-table-wrap">
<table class="ad-table">
    <thead><tr>
        <th>Layanan</th><th>Status</th><th class="r">Menunggu</th><th class="r">Sedang dilayani</th><th class="r">Selesai</th><th class="r">Loket aktif</th><th>Nomor</th>
    </tr></thead>
    <tbody>
    @forelse ($rows as $r)
        @php($s = $r['service'])
        <tr>
            <td><span class="num ad-code">{{ $s->code }}</span> {{ $s->name }}</td>
            <td>
                @if (!$s->is_active)
                    <span class="ad-state is-off">Nonaktif</span>
                @elseif ($r['closed'])
                    <span class="ad-state is-bad">Nomor ditutup {{ $r['closed_by_role'] === 'admin' ? 'admin' : 'petugas' }}</span>
                    @if ($r['closed_reason'])<div class="muted ad-sub">{{ $r['closed_reason'] }}</div>@endif
                @elseif ($r['status']['code'] === 'OPEN')
                    <span class="ad-state is-ok">{{ $r['status']['label'] }}</span>
                @elseif ($r['status']['code'] === 'BREAK')
                    <span class="ad-state is-warn">{{ $r['status']['label'] }}</span>
                @else
                    <span class="ad-state is-off">{{ $r['status']['label'] }}</span>
                @endif
            </td>            <td class="r num">{{ $r['waiting'] }}</td>
            <td class="r num">{{ $r['serving_numbers'] !== '' ? $r['serving_numbers'] : '-' }}</td>
            <td class="r num">{{ $r['done'] }}</td>
            <td class="r">{{ $r['desks'] }} dari {{ $r['desks_total'] }}</td>
            <td>
                @if (!$s->is_active)
                    <span class="muted">Nonaktif</span>
                @elseif ($r['closed'])
                    <form method="POST" action="{{ route('admin.monitor.buka', $s) }}">@csrf<button class="btn btn-secondary btn-sm" type="submit">Buka nomor</button></form>
                @else
                    <button class="btn btn-secondary btn-sm" type="button" data-close-svc="{{ $s->id }}" data-name="{{ $s->name }}" data-action="{{ route('admin.monitor.tutup', $s) }}">Tutup nomor</button>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">Belum ada layanan. Tambahkan di menu Layanan dan jadwal.</td></tr>
    @endforelse
    </tbody>
</table>
</div>

<dialog id="dlg" class="dlg">
    <form method="POST" id="dlg-form">
        @csrf
        <h2>Tutup nomor <span id="dlg-name"></span>?</h2>
        <p class="muted">Pemohon tidak bisa mengambil nomor baru. Antrean yang sudah ada tetap dilayani.</p>
        <fieldset class="reasons">
            <legend>Alasan (wajib)</legend>
            @foreach ($reasons as $code => $label)
                <label class="reason"><input type="radio" name="reason" value="{{ $code }}" required> {{ $label }}</label>
            @endforeach
        </fieldset>
        <label class="field"><span>Catatan (boleh kosong)</span><input class="input" type="text" name="note" maxlength="100" autocomplete="off"></label>
        <div class="dlg-actions">
            <button class="btn btn-secondary" type="button" id="dlg-cancel">Batal</button>
            <button class="btn btn-danger" type="submit">Tutup nomor</button>
        </div>
    </form>
</dialog>
<script>
(function () {
    var dlg = document.getElementById('dlg');
    document.querySelectorAll('[data-close-svc]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.getElementById('dlg-form').action = b.dataset.action;
            document.getElementById('dlg-name').textContent = b.dataset.name;
            dlg.showModal();
        });
    });
    document.getElementById('dlg-cancel').addEventListener('click', function () { dlg.close(); });
    // Muat ulang tiap 3 detik selama tidak ada dialog terbuka.
    setInterval(function () { if (!dlg.open && !document.hidden) location.reload(); }, 3000);
})();
</script>
@endsection
