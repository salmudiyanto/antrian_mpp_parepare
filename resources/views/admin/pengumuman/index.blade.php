@extends('layouts.admin')
@section('title', 'Pengumuman TV · Antrean MPP Parepare')
@section('isi')
<h1>Pengumuman TV</h1>
<p class="muted">Gambar dan video yang tayang bergantian di layar ruang tunggu, sesuai urutan. Video diputar tanpa suara sampai selesai agar tidak menabrak suara panggilan.</p>

<section class="ad-section">
    <h2>Unggah baru</h2>
    <form class="card" method="POST" action="{{ route('admin.pengumuman.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="ad-row">
            <div class="field"><label for="media">Berkas (JPG, PNG, WEBP, MP4, WEBM)</label>
                <input id="media" name="media" type="file" class="input" accept=".jpg,.jpeg,.png,.webp,.mp4,.webm" required style="padding-top:8px"></div>
            <div class="field"><label for="title">Judul</label>
                <input id="title" name="title" class="input" maxlength="100" value="{{ old('title') }}" required></div>
            <div class="field" id="durasi-wrap"><label for="duration_seconds">Lama tayang gambar (detik)</label>
                <input id="duration_seconds" name="duration_seconds" type="number" min="3" max="120" class="input" value="{{ old('duration_seconds', 10) }}"></div>
        </div>
        <div class="field"><label for="caption">Keterangan di bawah media (boleh kosong)</label>
            <input id="caption" name="caption" class="input" maxlength="200" value="{{ old('caption') }}"></div>
        <p class="muted ad-sub" id="durasi-video" hidden>Video tayang selama durasinya sendiri, jadi lama tayang tidak perlu diisi.</p>
        <p class="muted ad-sub">Batas unggah server saat ini {{ $maxUpload }}. Untuk video besar, naikkan upload_max_filesize dan post_max_size di php.ini.</p>
        <div class="ad-actions"><button class="btn btn-primary" type="submit">Unggah</button></div>
    </form>
</section>

<section class="ad-section">
    <h2>Daftar tayang</h2>
    @forelse ($items as $it)
        @php($a = $it['a'])
        <form class="card" style="margin-bottom: var(--space-4)" method="POST" action="{{ route('admin.pengumuman.update', $a) }}">
            @csrf @method('PUT')
            <div class="ad-head" style="margin-bottom: var(--space-3)">
                <div style="display:flex; gap: var(--space-4); align-items:center">
                    @if ($a->media_type === 'IMAGE')<img class="ad-thumb" src="{{ $it['url'] }}" alt="Pratinjau {{ $a->title }}" width="96" height="54">
                    @else<video class="ad-thumb" src="{{ $it['url'] }}" muted preload="metadata" width="96" height="54"></video>@endif
                    <div><strong>{{ $a->original_name }}</strong><br><span class="muted ad-sub">{{ $a->media_type === 'IMAGE' ? 'Gambar' : 'Video' }} · {{ number_format($a->file_size / 1048576, 1) }} MB</span></div>
                </div>
                <span class="chip {{ $it['state'][1] }}">{{ $it['state'][0] }}</span>
            </div>
            <div class="ad-row">
                <div class="field"><label>Judul</label><input name="title" class="input" maxlength="100" value="{{ $a->title }}" required></div>
                <div class="field"><label>Keterangan</label><input name="caption" class="input" maxlength="200" value="{{ $a->caption }}"></div>
                @if ($a->media_type === 'VIDEO')
                    <div class="field"><label>Lama tayang</label><input class="input" value="Sesuai durasi video" disabled></div>
                @else
                    <div class="field"><label>Lama tayang (detik)</label><input name="duration_seconds" type="number" min="3" max="120" class="input" value="{{ $a->duration_seconds }}" required></div>
                @endif
                <div class="field"><label>Urutan</label><input name="sort_order" type="number" min="0" class="input" value="{{ $a->sort_order }}" required></div>
            </div>
            <div class="ad-row" style="margin-top: var(--space-3)">
                <div class="field"><label>Mulai tayang (boleh kosong)</label><input name="starts_at" type="datetime-local" class="input" value="{{ $a->starts_at ? $a->starts_at->format('Y-m-d\TH:i') : '' }}"></div>
                <div class="field"><label>Berakhir (boleh kosong)</label><input name="ends_at" type="datetime-local" class="input" value="{{ $a->ends_at ? $a->ends_at->format('Y-m-d\TH:i') : '' }}"></div>
                <label class="ad-check"><input type="checkbox" name="is_active" value="1" @if ($a->is_active) checked @endif> Aktif</label>
            </div>
            <div class="ad-actions">
                <button class="btn btn-primary" type="submit">Simpan</button>
                <button class="btn btn-secondary" type="submit" form="del-{{ $a->id }}">Hapus</button>
            </div>
        </form>
        <form id="del-{{ $a->id }}" method="POST" action="{{ route('admin.pengumuman.destroy', $a) }}" onsubmit="return confirm('Hapus pengumuman ini beserta berkasnya?');">@csrf @method('DELETE')</form>
    @empty
        <div class="card"><h3>Belum ada pengumuman</h3><p class="muted">TV menampilkan kartu "Mal Pelayanan Publik Kota Parepare" sampai ada media yang diunggah.</p></div>
    @endforelse
</section>
<script>
(function () {
    var f = document.getElementById('media'), w = document.getElementById('durasi-wrap'), n = document.getElementById('durasi-video');
    f.addEventListener('change', function () {
        var v = /\.(mp4|webm)$/i.test(f.value);
        w.hidden = v; n.hidden = !v;
        document.getElementById('duration_seconds').disabled = v;
    });
})();
</script>
@endsection
