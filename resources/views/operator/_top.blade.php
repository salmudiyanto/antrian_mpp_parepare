<header class="topbar">
    @isset($counter)
        <span class="brand"><img class="logo-mark" src="{{ asset('img/logo-mark.png') }}" width="34" height="34" alt=""><span>Layanan {{ $service->code }} · {{ $service->name }} · {{ $counter->name }}</span></span>
    @else
        <span class="brand"><img class="logo-mark" src="{{ asset('img/logo-mark.png') }}" width="34" height="34" alt=""><span>Antrean MPP Parepare</span></span>
    @endisset
    <div class="who">
        <span>{{ auth()->user()->name }} · {{ now()->locale('id')->translatedFormat('D, j M Y') }} · {{ now()->format('H.i') }}</span>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="btn btn-secondary btn-sm" type="submit">Keluar</button>
        </form>
    </div>
</header>
@if (session('galat'))
    <div class="op-flash banner banner-bad" role="alert">{{ session('galat') }}</div>
@elseif (session('info'))
    <div class="op-flash banner banner-ok" role="status">{{ session('info') }}</div>
@endif
