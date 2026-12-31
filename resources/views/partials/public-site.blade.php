<style>
.public-links{max-width:960px;margin:24px auto;padding:22px 26px;color:var(--ink);background:var(--glass-top);border:1px solid var(--line);border-radius:var(--radius-sm)}
.public-links nav{display:flex;flex-wrap:wrap;gap:4px 20px}
.public-links a{display:inline-flex;align-items:center;min-height:44px;color:var(--azure-deep);text-decoration:underline;text-underline-offset:3px}
.public-links a:hover{color:var(--navy)}
.public-links a:focus-visible{outline:3px solid var(--azure-deep);outline-offset:3px}
.public-links a:active{transform:translateY(1px)}
.public-links p{font-size:13px;margin:12px 0 0}
.public-document{padding:28px;max-width:960px;margin:24px auto;line-height:1.75}
.public-document h1{font-size:clamp(24px,5vw,36px)}
.public-document p{max-width:70ch}
</style>
<footer class="public-links" aria-label="Informasi publik Barokah Manifest">
    <nav aria-label="Halaman publik">
        @foreach (\App\Support\PublicSite::pages() as $path => $page)
            <a href="{{ $path }}">{{ $page['title'] }}</a>
        @endforeach
        <a href="/login">Masuk sebagai Admin</a>
    </nav>
    <p>Barokah Tour Indonesia · <a href="tel:+6285930005544">0859-3000-5544</a> · <a href="mailto:admbarokahtour@gmail.com">admbarokahtour@gmail.com</a></p>
</footer>
@if (isset($publicPath) && $publicPath === '/')
<script id="public-site-info" type="application/json">{!! json_encode(\App\Support\PublicSite::info(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/public-webmcp.js') }}" defer></script>
@endif
