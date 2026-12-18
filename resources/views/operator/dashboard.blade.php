@extends('layouts.base')
@section('title', 'Operator · ' . $counter->name . ' · Antrean MPP Parepare')
@section('body')
@include('operator._top')

<main class="op">
    <div class="op-controls">
        <div class="op-status">
            @if ($issuingClosed)
                <span class="chip chip-bad">Nomor ditutup</span>
            @else
                <span class="chip chip-ok">Nomor dibuka</span>
            @endif
            @if ($counterClosed)
                <span class="chip chip-bad">Loket ditutup</span>
            @else
                <span class="chip chip-ok">Loket aktif</span>
            @endif
            @if ($onBreak)
                <span class="chip chip-warn">Panggilan dijeda</span>
            @endif
        </div>
        <div class="op-actions">
            @if ($issuingClosed)
                <form method="POST" action="{{ route('operator.nomor.buka') }}">@csrf
                    <button class="btn btn-secondary btn-sm" type="submit" @if ($closedByAdmin) disabled title="Ditutup oleh admin" @endif>Buka nomor</button>
                </form>
            @else
                <button class="btn btn-secondary btn-sm" type="button" data-open="dlg-nomor">Tutup nomor</button>
            @endif
            @if ($counterClosed)
                <form method="POST" action="{{ route('operator.loket.buka') }}">@csrf
                    <button class="btn btn-secondary btn-sm" type="submit">Buka loket</button>
                </form>
            @else
                <button class="btn btn-secondary btn-sm" type="button" data-open="dlg-loket" @if ($current) disabled title="Masih ada tiket aktif" @endif>Tutup loket</button>
            @endif
            <form method="POST" action="{{ route('operator.loket.akhiri') }}">@csrf
                <button class="btn btn-secondary btn-sm" type="submit" @if ($current) disabled title="Masih ada tiket aktif" @endif>Ganti loket</button>
            </form>
        </div>
    </div>

    @if ($issuingClosed)
        <p class="banner banner-warn">Nomor antrean ditutup: {{ $issuingReason }}.@if ($closedByAdmin) Hanya admin yang bisa membukanya.@endif</p>
    @endif
    @if ($counterClosed)
        <p class="banner banner-warn">Loket ini ditutup: {{ $counterReason }}. Buka loket untuk memanggil.</p>
    @endif
    @if ($onBreak)
        <p class="banner banner-warn">Jam istirahat layanan. Pemohon tetap bisa mengambil nomor. Panggilan aktif lagi pukul {{ $breakEnd }}.</p>
    @endif

    <div class="op-grid">
        <div class="op-left">
            <section class="card op-now" aria-labelledby="h-now">
                <h2 id="h-now">Sedang dilayani</h2>
                @if ($current)
                    <div class="op-ticket @if ($current->status === 'CALLED') is-called @endif">
                        <span class="ticket-number op-no">{{ $current->ticket_number }}</span>
                        <div>
                            <span class="chip @if ($current->status === 'CALLED') chip-called @else chip-ok @endif">
                                {{ $current->status === 'CALLED' ? 'Dipanggil' : 'Dilayani' }}
                            </span>
                            @if ($current->is_priority)<span class="chip chip-prio">Prioritas · {{ $current->priority_category }}</span>@endif
                            <span class="chip chip-neutral">{{ $current->source === 'online' ? 'Online' : 'Kiosk' }}</span>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('operator.tiket.nama', $current) }}" class="op-name">
                        @csrf
                        <label for="customer_name">Nama pemohon (wajib sebelum selesai)</label>
                        <div class="op-name-row">
                            <input id="customer_name" name="customer_name" class="input" maxlength="100" autocomplete="off"
                                   value="{{ $current->customer_name }}" placeholder="Nama sesuai KTP">
                            <button class="btn btn-secondary" type="submit">Simpan nama</button>
                        </div>
                    </form>

                    <div class="op-buttons">
                        @if ($current->status === 'CALLED')
                            <form method="POST" action="{{ route('operator.tiket.mulai', $current) }}">@csrf
                                <button class="btn btn-primary" type="submit">Pemohon hadir, mulai layani</button>
                            </form>
                            <form method="POST" action="{{ route('operator.tiket.ulang', $current) }}">@csrf
                                <button class="btn btn-secondary" type="submit" @if ($current->call_count >= $maxRecall) disabled @endif>
                                    Panggil ulang ({{ $current->call_count }} dari {{ $maxRecall }})
                                </button>
                            </form>
                            <button class="btn btn-danger" type="button" data-open="dlg-lewati">Lewati</button>
                        @else
                            <form method="POST" action="{{ route('operator.tiket.selesai', $current) }}">@csrf
                                <button class="btn btn-primary" type="submit" @if (trim((string) $current->customer_name) === '') disabled title="Simpan nama pemohon dulu" @endif>Selesai</button>
                            </form>
                        @endif
                        @if ($current->is_priority)
                            <button class="btn btn-secondary" type="button" data-open="dlg-turun">Turunkan ke reguler</button>
                        @endif
                    </div>
                    @if ($current->status === 'SERVING' && trim((string) $current->customer_name) === '')
                        <p class="muted op-hint">Tombol Selesai aktif setelah nama pemohon disimpan.</p>
                    @endif
                @else
                    <p class="op-empty-text">Belum ada tiket di loket ini. Tekan Panggil berikutnya untuk memulai.</p>
                @endif
            </section>

            <form method="POST" action="{{ route('operator.panggil') }}">
                @csrf
                <button class="btn btn-primary op-call" id="btn-call" type="submit" @if (!$canCall) disabled @endif>Panggil berikutnya</button>
                <p class="muted op-hint" id="call-hint">{{ $callHint }}</p>
            </form>
        </div>

        <div class="op-right" id="op-daftar" data-url="{{ route('operator.daftar') }}">
            @include('operator._daftar')
        </div>
    </div>
</main>

<dialog id="dlg-nomor" class="dlg">
    <form method="POST" action="{{ route('operator.nomor.tutup') }}">
        @csrf
        <h2>Tutup nomor antrean?</h2>
        <p class="muted">Pemohon tidak bisa mengambil nomor baru. Antrean yang sudah ada tetap dilayani.</p>
        @include('operator._alasan')
        <div class="dlg-actions">
            <button class="btn btn-secondary" type="button" data-close>Batal</button>
            <button class="btn btn-danger" type="submit">Tutup nomor</button>
        </div>
    </form>
</dialog>
<dialog id="dlg-loket" class="dlg">
    <form method="POST" action="{{ route('operator.loket.tutup') }}">
        @csrf
        <h2>Tutup loket ini?</h2>
        <p class="muted">Loket tidak akan memanggil sampai Anda membukanya lagi.</p>
        @include('operator._alasan')
        <div class="dlg-actions">
            <button class="btn btn-secondary" type="button" data-close>Batal</button>
            <button class="btn btn-danger" type="submit">Tutup loket</button>
        </div>
    </form>
</dialog>

@if ($current)
@if ($current->status === 'CALLED')
<dialog id="dlg-lewati" class="dlg">
    <form method="POST" action="{{ route('operator.tiket.lewati', $current) }}">
        @csrf
        <h2>Lewati {{ $current->ticket_number }}?</h2>
        <p>Pemohon dianggap tidak hadir. Nomor ini ditandai dilewati dan loket lanjut ke nomor berikutnya. Pemohon perlu menemui petugas atau mengambil nomor baru.</p>
        <div class="dlg-actions">
            <button class="btn btn-secondary" type="button" data-close>Batal</button>
            <button class="btn btn-danger" type="submit">Lewati nomor</button>
        </div>
    </form>
</dialog>
@endif
@if ($current->is_priority)
<dialog id="dlg-turun" class="dlg">
    <form method="POST" action="{{ route('operator.tiket.turunkan', $current) }}">
        @csrf
        <h2>Turunkan {{ $current->ticket_number }} menjadi reguler?</h2>
        <p>Dipakai bila pemohon tidak memenuhi syarat prioritas. Nomor kembali ke urutan reguler.</p>
        <div class="dlg-actions">
            <button class="btn btn-secondary" type="button" data-close>Batal</button>
            <button class="btn btn-primary" type="submit">Turunkan ke reguler</button>
        </div>
    </form>
</dialog>
@endif
@endif

<script>
(function () {
    document.querySelectorAll('[data-open]').forEach(function (b) {
        b.addEventListener('click', function () { document.getElementById(b.dataset.open).showModal(); });
    });
    document.querySelectorAll('[data-close]').forEach(function (b) {
        b.addEventListener('click', function () { b.closest('dialog').close(); });
    });
    // Tiap 5 detik: perbarui daftar kanan DAN tombol Panggil (antrean baru, jeda, loket ditutup).
    // Panel kiri tidak diganti agar isian nama aman. Bila keadaan kontrol berubah (jeda mulai/selesai,
    // loket atau nomor ditutup) halaman dimuat ulang, kecuali nama sedang diketik.
    var box = document.getElementById('op-daftar');
    var signature = {!! json_encode($signature) !!};
    var nameInput = document.getElementById('customer_name');
    var nameStart = nameInput ? nameInput.value : '';
    function poll() {
        if (document.hidden) return;
        fetch(box.dataset.url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) return;
                box.innerHTML = d.html;
                var btn = document.getElementById('btn-call');
                if (btn) btn.disabled = !d.can_call;
                var hint = document.getElementById('call-hint');
                if (hint) hint.textContent = d.hint;
                if (d.signature !== signature) {
                    var typing = nameInput && nameInput.value !== nameStart;
                    if (!typing) { location.reload(); } else { signature = d.signature; }
                }
            })
            .catch(function () {});
    }
    setInterval(poll, 5000);})();
</script>
@endsection
