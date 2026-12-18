<section class="card op-list" aria-labelledby="h-menunggu">
    <div class="op-list-head">
        <h2 id="h-menunggu">Menunggu</h2>
        <span class="muted">{{ $lists['waitingTotal'] }} tiket · {{ $lists['done'] }} selesai hari ini</span>
    </div>
    @forelse ($lists['waiting'] as $i => $t)
        <div class="op-row">
            <span class="op-pos">{{ $i + 1 }}</span>
            <span class="num op-row-no">{{ $t->ticket_number }}</span>
            <span class="op-row-name">{{ $t->customer_name ?: 'nama belum diisi' }}</span>
            @if ($t->is_priority)<span class="chip chip-prio">Prioritas · {{ $t->priority_category }}</span>@endif
            <span class="chip chip-neutral">{{ $t->source === 'online' ? 'Online' : 'Kiosk' }}</span>
        </div>
    @empty
        <p class="op-empty-text">Tidak ada yang menunggu. Tiket baru muncul di sini begitu pemohon mengambil nomor.</p>
    @endforelse
    @if ($lists['waitingTotal'] > $lists['waiting']->count())
        <p class="muted op-more">dan {{ $lists['waitingTotal'] - $lists['waiting']->count() }} tiket lagi</p>
    @endif
</section>

<section class="card op-list" aria-labelledby="h-terlewat">
    <div class="op-list-head"><h2 id="h-terlewat">Terlewat</h2><span class="muted">{{ $lists['skipped']->count() }} tiket</span></div>
    @forelse ($lists['skipped'] as $t)
        <div class="op-row">
            <span class="num op-row-no">{{ $t->ticket_number }}</span>
            <span class="op-row-name">{{ $t->customer_name ?: 'nama belum diisi' }}</span>
            <form method="POST" action="{{ route('operator.tiket.sisipkan', $t) }}">
                @csrf
                <button class="btn btn-secondary btn-sm" type="submit">Sisipkan kembali</button>
            </form>
        </div>
    @empty
        <p class="op-empty-text">Belum ada tiket yang terlewat.</p>
    @endforelse
</section>
