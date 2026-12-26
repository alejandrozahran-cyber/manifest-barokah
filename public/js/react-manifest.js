/* Barokah Manifest — React island bertahap (bukan SPA penuh).
   Dashboard Daftar Trip dirender React; Blade tetap fallback bila CDN
   gagal, semua link/form/backend Laravel tidak berubah. */
(function () {
  var mount = document.getElementById('react-trip-dashboard');
  var dataEl = document.getElementById('react-trip-data');
  if (!mount || !dataEl || !window.React || !window.ReactDOM || !window.htm) return;
  var data;
  try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }
  var html = window.htm.bind(window.React.createElement);
  function rp(n) { return 'Rp' + Number(n || 0).toLocaleString('id-ID'); }
  function Stat(props) {
    return html`<div class="stat"><div class="label">${props.label}</div>
      <div class="value">${props.value}</div></div>`;
  }
  function TripCard(props) {
    var t = props.trip;
    return html`<div class="card trip-card">
      ${t.photo ? html`<img class="trip-photo" src=${t.photo} alt=${'Foto ' + t.name} loading="lazy"
        onError=${function (e) { e.currentTarget.style.display = 'none'; }} />` : null}
      <div class="row between flex items-center justify-between gap-4">
        <div class="min-w-0"><strong class="text-lg font-semibold">${t.name}</strong>
          <div class="muted">${t.date} • ${rp(t.price)}/orang</div></div>
        <a class="btn small" href=${t.url}>Buka Manifest</a>
      </div>
      <div class="money">
        <span>Peserta <b>${t.participants}</b></span>
        <span>Sisa kursi <b>${t.seatsLeft} dari ${t.quota}</b></span>
        <span>Masuk <b>${rp(t.moneyIn)}</b></span>
        <span>Belum lunas <b>${rp(t.outstanding)}</b></span>
      </div>
    </div>`;
  }
  function Dashboard() {
    return html`<div>
      <div class="grid">
        <${Stat} label="Total uang masuk" value=${rp(data.totalMoneyIn)} />
        <${Stat} label="Total belum lunas" value=${rp(data.totalOutstanding)} />
        <${Stat} label="Jumlah trip" value=${data.totalTrips} />
      </div>
      ${data.trips.length
        ? data.trips.map(function (t) { return html`<${TripCard} key=${t.id} trip=${t} />`; })
        : html`<div class="card empty"><strong>Belum ada trip</strong>
            <p class="muted">Buat trip pertama dari template di bawah, atau trip baru dari nol.</p></div>`}
    </div>`;
  }
  window.ReactDOM.createRoot(mount).render(html`<${Dashboard} />`);
})();
