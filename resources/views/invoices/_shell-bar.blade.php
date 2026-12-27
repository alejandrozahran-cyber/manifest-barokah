{{-- Bar shell halaman invoice mandiri (di luar layout utama):
     brand + pencarian + toggle terang/gelap yang sama dengan
     halaman lain. CSS & pengikat toggle ada di frontend-guard;
     lembar invoice (.sheet) tetap putih seperti kertas. --}}
<div class="invoice-shell-bar no-print flex items-center" @isset($shellMax) style="max-width:{{ $shellMax }}" @endisset>
    <span class="shell-brand min-w-0">Barokah Manifest<small>Barokah Tour Indonesia</small></span>
    <a class="shell-action" href="{{ route('search.index') }}" aria-label="Cari" title="Cari">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/></svg>
    </a>
    <button type="button" class="shell-action" data-theme-toggle aria-pressed="false" aria-label="Mode gelap" title="Mode terang/gelap">
        <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 14.5A8.5 8.5 0 1 1 9.5 3.5a7 7 0 0 0 11 11Z"/></svg>
        <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.4M12 19.1v2.4M2.5 12h2.4M19.1 12h2.4M5 5l1.7 1.7M17.3 17.3 19 19M19 5l-1.7 1.7M6.7 17.3 5 19"/></svg>
    </button>
</div>
