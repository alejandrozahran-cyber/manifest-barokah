@auth
@if (auth()->user()->hasValidRole())
<div id="sharelock-global" hidden data-user="{{ auth()->id() }}" data-csrf="{{ csrf_token() }}" data-status="{{ route('sharelock.data') }}"
    data-send="{{ auth()->user()->isTourLeader() ? route('tour-leader.location.own') : route('pantau.location') }}"
    data-stop="{{ auth()->user()->isTourLeader() ? route('tour-leader.location.own.stop') : route('pantau.location.stop') }}">
    <span aria-hidden="true">●</span><span id="sharelock-global-text" role="status">Sharelock aktif • tab tetap terbuka</span><button type="button" id="sharelock-global-stop">Matikan</button>
</div>
<style>#sharelock-global[hidden]{display:none!important}#sharelock-global{position:fixed;z-index:70;top:6px;left:50%;transform:translateX(-50%);width:max-content;max-width:90vw;padding:6px 12px;border-radius:100px;background:#e1f6e9;color:#106c3d;border:1px solid #b4e2c5;display:flex;gap:8px;align-items:center;font-size:11px;box-shadow:0 3px 10px #0002}#sharelock-global button{border:0;background:#12673e;color:white;padding:5px 9px;border-radius:12px;font-size:11px;cursor:pointer}@media print{#sharelock-global{display:none!important}}</style>
<script src="{{ asset('js/sharelock-global.js') }}" defer></script>
@endif
@endauth
