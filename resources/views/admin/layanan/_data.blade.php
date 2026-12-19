<div class="ad-row">
    <div class="field">
        <label for="code">Kode (huruf A-Z, tidak bisa diubah)</label>
        @if (isset($service))
            <input id="code" class="input" value="{{ $service->code }}" disabled>
        @else
            <input id="code" name="code" class="input" maxlength="2" value="{{ old('code') }}" required placeholder="A" style="text-transform:uppercase">
        @endif
    </div>
    <div class="field">
        <label for="name">Nama layanan</label>
        <input id="name" name="name" class="input" maxlength="100" value="{{ old('name', isset($service) ? $service->name : '') }}" required>
    </div>
    <div class="field">
        <label for="short_name">Singkatan (maks. 14, tampil di layar TV)</label>
        <input id="short_name" name="short_name" class="input" maxlength="14" value="{{ old('short_name', isset($service) ? $service->short_name : '') }}" required>
    </div>
    <div class="field">
        <label for="priority_ratio">Rasio prioritas</label>
        <input id="priority_ratio" name="priority_ratio" type="number" min="1" max="10" class="input" value="{{ old('priority_ratio', isset($service) ? $service->priority_ratio : 3) }}" required>
    </div>
    <div class="field">
        <label for="sort_order">Urutan tampil</label>
        <input id="sort_order" name="sort_order" type="number" min="0" class="input" value="{{ old('sort_order', isset($service) ? $service->sort_order : 0) }}">
    </div>
</div>
<p class="muted ad-sub">Rasio prioritas: setelah sekian panggilan prioritas berturut-turut, satu tiket reguler dipanggil.</p>
<div class="field">
    <label for="description">Keterangan singkat (tampil di web pemohon)</label>
    <input id="description" name="description" class="input" maxlength="1000" value="{{ old('description', isset($service) ? $service->description : '') }}">
</div>
<div class="field">
    <label for="requirements">Persyaratan (satu per baris)</label>
    <textarea id="requirements" name="requirements" class="input" maxlength="2000">{{ old('requirements', isset($service) ? $service->requirements : '') }}</textarea>
</div>
<label class="ad-check"><input type="checkbox" name="is_active" value="1" @if (old('is_active', isset($service) ? $service->is_active : true)) checked @endif> Layanan aktif</label>
