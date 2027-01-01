@extends('layouts.app')
@section('title', $trip->name)
@section('content')
@php
    use App\Support\Rupiah;
    $badge = ['Belum DP' => 'belum', 'Sudah DP' => 'dp', 'Lunas' => 'lunas', 'Refund' => 'refund'];
    $meetingPoints = array_filter(array_map('trim', explode("\n", (string) $trip->meeting_points)));
@endphp

<p class="muted" style="margin:0"><a href="{{ route('trips.index') }}">← Semua trip</a></p>
<h1>{{ $trip->name }}</h1>
<p class="muted">{{ $trip->departure_date->translatedFormat('l, d F Y') }} • {{ Rupiah::format($trip->price_per_person) }}/orang
@if ($trip->destination) <br>Tujuan: {{ $trip->destination }} @endif
@if ($trip->notes) <br>{{ $trip->notes }} @endif</p>
@if ($trip->photoUrl())
<div class="trip-hero">
    <img src="{{ $trip->photoUrl() }}" alt="Foto {{ $trip->name }}" onerror="this.closest('.trip-hero').style.display='none'">
    <span class="hero-caption">{{ $trip->name }}</span>
</div>
@endif

<div class="grid trip-summary-grid">
    <div class="stat"><div class="label">Peserta</div><div class="value">{{ $trip->seatsTaken() }} <small>org / {{ $stats->participants_count }} nama</small></div></div>
    <div class="stat"><div class="label">Sisa kursi</div><div class="value">{{ $trip->seatsLeft() }} <small>dari {{ $trip->seat_quota }}</small></div></div>
    <div class="stat trip-money-stat"><div class="label">Uang masuk</div><div class="value money-value">{{ Rupiah::format($trip->moneyIn()) }}</div></div>
    <div class="stat trip-money-stat"><div class="label">Belum lunas</div><div class="value money-value">{{ Rupiah::format($trip->moneyOutstanding()) }}</div></div>
</div>

<noscript><style>details.participant-actions:not([open]){display:block}</style></noscript>
<style>@media(max-width:480px){.trip-summary-grid .trip-money-stat{grid-column:1/-1}.trip-summary-grid .money-value{font-size:clamp(20px,5vw,25px);white-space:nowrap}}</style>
<div class="row" style="margin:14px 0">
    <a class="btn" href="#tambah-peserta" data-open-disclosure>+ Tambah Peserta</a>
    <a class="btn ghost" href="#impor-peserta" data-open-disclosure>Impor Excel / CSV</a>
    <a class="btn ghost" href="{{ route('seat-maps.show', $trip) }}">Denah Duduk</a>
    <a class="btn ghost" href="{{ route('trips.report', $trip) }}">Laporan</a>
</div>
<details class="card ops-disclosure">
    <summary>Pengaturan dan tindakan trip lainnya</summary>
    <div class="row" style="margin-top:8px">
        <a class="btn ghost small" href="{{ route('trips.csv', $trip) }}">Unduh CSV</a>
        <a class="btn ghost small" href="{{ route('trips.edit', $trip) }}">Edit Trip</a>
        <a class="btn ghost small" href="{{ route('reminders.index') }}">Pengingat Belum Lunas</a>
    </div>
    <form method="POST" action="{{ route('trips.destroy', $trip) }}" data-confirm="Hapus trip ini? Trip masuk Sampah dan bisa dipulihkan." style="margin-top:16px">
        @csrf @method('DELETE')
        <button class="btn danger small" type="submit">Hapus Trip</button>
    </form>
</details>

<details class="card ops-disclosure" id="tambah-peserta">
    <summary>Tambah Peserta</summary>
    <form method="POST" action="{{ route('participants.store', $trip) }}">
        @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
        <div class="grid">
            <div><label for="add-name">Nama peserta</label><input id="add-name" name="name" required placeholder="Nama lengkap"></div>
            <div><label for="add-whatsapp">No WhatsApp</label><input id="add-whatsapp" name="whatsapp" type="tel" inputmode="tel" autocomplete="tel" pattern="(\+62|0062|62|0)[0-9\s\(\)\-]{7,18}" title="Format 08xxxxxxxxxx (9-15 digit), boleh +62, spasi, atau strip" maxlength="20" required placeholder="08xxxxxxxxxx"></div>
            <div><label for="add-pax">Jumlah orang</label><input id="add-pax" type="number" name="pax" min="1" max="100" value="1" required></div>
            <div><label for="add-meeting_point">Titik kumpul</label><input id="add-meeting_point" name="meeting_point" list="meeting-points" placeholder="Pilih / ketik"></div>
            <div><label for="add-lead_source">Sumber pelanggan</label><select id="add-lead_source" name="lead_source">@foreach (\App\Models\Participant::LEAD_SOURCES as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach</select></div>
        </div>
        <datalist id="meeting-points">
            @foreach ($meetingPoints as $point)
                <option value="{{ $point }}"></option>
            @endforeach
        </datalist>
        <div style="margin-top:14px"><button class="btn yellow" type="submit">Tambah ke Manifest</button></div>
    </form>
</details>

<details class="card ops-disclosure" id="impor-peserta">
    <summary>Impor Peserta dari Excel (.xlsx) atau CSV</summary>
    <p class="muted">1. Unduh template Excel atau CSV. 2. Isi nama, WhatsApp, jumlah orang, titik kumpul, dan sumber pelanggan pada lembar pertama. Atur kolom WhatsApp menjadi Teks sebelum mengetik, agar angka nol di depan tidak hilang; jangan gunakan rumus. 3. Simpan sebagai .xlsx atau CSV, lalu pilih file. Periksa hasil pratinjau sebelum impor.</p>
    <div class="row"><a class="btn ghost small" href="{{ route('participants.import.template', ['trip' => $trip, 'format' => 'xlsx']) }}">Unduh template Excel</a><a class="btn ghost small" href="{{ route('participants.import.template', $trip) }}">Unduh template CSV</a></div>
    <form method="POST" action="{{ route('participants.import.preview', $trip) }}" enctype="multipart/form-data" style="margin-top:10px">
        @csrf<label for="import-file">File peserta (.xlsx atau CSV)</label><input id="import-file" type="file" name="file" accept=".xlsx,.csv,.txt" required>
        <div style="margin-top:10px"><button class="btn small" type="submit">Pratinjau Impor</button></div>
    </form>
</details>

<div class="card" id="manifest-peserta">
    <h2 style="margin-top:0">Manifest Peserta</h2>
    <form method="GET" action="{{ route('trips.show', $trip) }}#manifest-peserta" class="ops-filter" aria-label="Cari dan saring peserta">
        <div class="grid">
            <div><label for="participant-search">Cari peserta atau nomor WhatsApp</label><input id="participant-search" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Nama atau nomor WA"></div>
            <div><label for="participant-status">Status pembayaran</label><select id="participant-status" name="status">
                <option value="">Semua peserta</option>
                <option value="outstanding" @selected($statusFilter === 'outstanding')>Belum lunas (semua)</option>
                <option value="belum" @selected($statusFilter === 'belum')>Belum DP</option>
                <option value="dp" @selected($statusFilter === 'dp')>Sudah DP, belum lunas</option>
                <option value="lunas" @selected($statusFilter === 'lunas')>Lunas</option>
                <option value="refund" @selected($statusFilter === 'refund')>Pengembalian dana</option>
            </select></div>
        </div>
        <div class="row" style="margin-top:12px"><button class="btn" type="submit">Cari Peserta</button>
            @if ($search !== '' || $statusFilter !== '')<a class="btn ghost" href="{{ route('trips.show', $trip) }}#manifest-peserta">Reset filter</a>@endif
            <span class="muted">{{ $participants->total() }} nama ditemukan</span>
        </div>
    </form>
    @forelse ($participants as $p)
        <div class="participant">
            <div class="row between">
                <div>
                    <strong>{{ $p->name }}</strong>
                    <span class="badge {{ $badge[$p->status()] }}">{{ $p->status() }}</span>
                    @if ($p->importantNotesCount() > 0)<span class="badge important">★ {{ $p->importantNotesCount() }} catatan penting</span>@endif
                    <div class="muted">{{ $p->whatsapp }} • {{ $p->pax }} orang{{ $p->meeting_point ? ' • '.$p->meeting_point : '' }} • Sumber pelanggan: {{ $p->lead_source }}{{ $p->seatNumbers() ? ' • Kursi '.$p->seatNumbers() : '' }}</div>
                </div>
                <div class="row">
                @if ($p->balance() > 0)
                    <button class="btn small" type="button" data-toggle-participant-actions
                        aria-expanded="false" aria-controls="participant-actions-{{ $p->id }}">Catat pembayaran</button>
                @endif
                <a class="btn ghost small" href="{{ route('participants.invoice', $p) }}">Lihat Invoice</a>
                @if (! $p->isRefunded())
                <a class="btn {{ $p->netPaid() > 0 ? 'yellow' : 'ghost' }} small" href="{{ route('participants.seats.pick', $p) }}">{{ $p->seatNumbers() ? 'Kursi '.$p->seatNumbers().' • Ganti' : 'Pilih Kursi' }}{{ $p->netPaid() <= 0 ? ' ⚠ Belum DP' : '' }}</a>
                @endif
                </div>
            </div>
            <div class="money">
                <span>Tagihan <b>{{ Rupiah::format($p->totalDue()) }}</b></span>
                <span>Terbayar <b>{{ Rupiah::format($p->netPaid()) }}</b></span>
                <span>Sisa <b>{{ Rupiah::format($p->balance()) }}</b></span>
            </div>


            @if ($p->payments->isNotEmpty())
                <details class="ops-disclosure participant-more">
                <summary>Riwayat pembayaran</summary>
                <div class="muted">
                    @foreach ($p->payments as $payment)
                        <span>{{ $payment->paid_at->translatedFormat('d M Y') }} — {{ Rupiah::format($payment->amount) }}{{ $payment->method ? ' ('.$payment->method.')' : '' }}{{ $payment->note ? ' · '.$payment->note : '' }}
                        <form method="POST" action="{{ route('payments.destroy', $payment) }}" style="display:inline" data-confirm="Hapus catatan pembayaran {{ Rupiah::format($payment->amount) }} ({{ $payment->paid_at->translatedFormat('d M Y') }}) untuk {{ $p->name }}? Sisa tagihan peserta bertambah lagi sebesar nominal itu.">
                            @csrf @method('DELETE')
                            <button type="submit" style="border:0;background:none;color:var(--bad);cursor:pointer;font-family:inherit;font-size:13px;padding:0 10px;min-height:44px">hapus</button>
                        </form></span>@if (! $loop->last) • @endif
                    @endforeach
                </div>
                </details>
            @endif

            @if ($p->balance() > 0)
            <details class="participant-actions ops-disclosure" id="participant-actions-{{ $p->id }}">
                <summary>Catat pembayaran — {{ $p->name }}</summary>
                <form method="POST" action="{{ route('payments.store', $p) }}" data-confirm-summary="Catat pembayaran untuk {{ $p->name }}? Sisa saat ini {{ Rupiah::format($p->balance()) }}.">
                    @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                    <div class="grid">
                        <div><label>Nominal (Rp)</label><input type="number" name="amount" min="1" step="1" required placeholder="cth. 200000"></div>
                        <div><label>Tanggal bayar</label><input type="date" name="paid_at" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required></div>
                        <div><label>Metode</label><input name="method" placeholder="Transfer / tunai"></div>
                        <div><label>Catatan</label><input name="note" placeholder="DP / cicilan"></div>
                    </div>
                    <div style="margin-top:10px"><button class="btn small" type="submit">Simpan Pembayaran</button></div>
                </form>
                <p class="muted" style="margin:14px 0 0">Jika sisa pembayaran sudah diterima seluruhnya:</p>
                    <form method="POST" action="{{ route('payments.payOff', $p) }}" style="margin:10px 0" data-financial data-confirm="Catat pelunasan penuh {{ Rupiah::format($p->balance()) }} untuk {{ $p->name }}? Pastikan dana sudah diterima.">
                        @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                        <button class="btn ghost small" type="submit">Catat pelunasan penuh {{ Rupiah::format($p->balance()) }}</button>
                    </form>
            </details>
            @endif
            <details class="ops-disclosure participant-more">
                <summary>Catatan, edit data dan tindakan lainnya</summary>
                <div class="row" style="margin-top:8px">
                @if ($p->netPaid() > 0)
                    <a class="btn wa small" target="_blank" rel="noopener" href="{{ $p->invoiceLink() }}"
                       @unless ($p->invoice_no) data-confirm-link="Invoice {{ $p->name }} BELUM TERBIT (masih draft tanpa nomor). Tetap kirim via WA?" @endunless>Kirim Invoice WA{{ $p->invoice_no ? '' : ' (draft)' }}</a>
                @endif
                <button class="btn ghost small" type="button" data-preview-invoice
                        data-preview-url="{{ route('participants.invoice', $p) }}?embed=1"
                        data-preview-name="{{ $p->name }}"
                        data-preview-wa="{{ $p->invoiceLink() }}"
                        data-preview-open="{{ route('participants.invoice', $p) }}"
                        data-preview-draft="{{ $p->invoice_no ? '' : '1' }}">Pratinjau Invoice</button>
                @if ($p->balance() > 0)
                    <a class="btn wa small" target="_blank" rel="noopener" href="{{ $p->billingLink() }}">Tagih via WA</a>
                @endif
                </div>
            {{-- Catatan peserta: permintaan khusus, alergi, janji pelunasan, dll --}}
            <div style="margin-top:12px">
                <strong>Catatan Peserta</strong>
                @forelse ($p->notes as $note)
                    <div class="note {{ $note->is_important ? 'important' : '' }}">
                        @if ($note->is_important)<span class="badge important">★ Penting</span> @endif
                        <span>{{ $note->body }}</span>
                        <div class="note-meta">{{ $note->author_name ? $note->author_name.' • ' : '' }}{{ $note->created_at->translatedFormat('d M Y, H:i') }}</div>
                        <details>
                            <summary>Edit catatan</summary>
                            <form method="POST" action="{{ route('notes.update', $note) }}" style="margin-top:8px">
                                @csrf @method('PUT')
                                <div><label>Isi catatan</label><textarea name="body" rows="2" required maxlength="2000">{{ $note->body }}</textarea></div>
                                <label class="checkline" style="margin-top:8px"><input type="checkbox" name="is_important" value="1" @checked($note->is_important)> Tandai penting</label>
                                <div class="row" style="margin-top:8px">
                                    <button class="btn ghost small" type="submit">Simpan Catatan</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('notes.destroy', $note) }}" style="margin-top:8px" data-confirm="Hapus catatan ini?">
                                @csrf @method('DELETE')
                                <button class="btn danger small" type="submit">Hapus Catatan</button>
                            </form>
                        </details>
                    </div>
                @empty
                    <div class="muted">Belum ada catatan. Contoh: alergi udang, minta kursi depan, janji pelunasan tanggal 10.</div>
                @endforelse
                <form method="POST" action="{{ route('participants.notes.store', $p) }}" style="margin-top:10px">
                    @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                    <div><label>Tambah catatan untuk {{ $p->name }}</label>
                    <textarea name="body" rows="2" required maxlength="2000" placeholder="Permintaan khusus / alergi / janji pelunasan tanggal berapa"></textarea></div>
                    <label class="checkline" style="margin-top:8px"><input type="checkbox" name="is_important" value="1"> Tandai penting</label>
                    <div style="margin-top:8px"><button class="btn small" type="submit">Tambah Catatan</button></div>
                </form>
            </div>
                <form method="POST" action="{{ route('participants.update', $p) }}" style="margin-top:16px" data-financial data-confirm-if-changed="pax" data-change-warning="Tagihan peserta (harga x pax) dan sisa pembayaran ikut berubah.">
                    @csrf @method('PUT')
                    <div class="grid">
                        <div><label>Nama</label><input name="name" value="{{ $p->name }}" required></div>
                        <div><label>No WhatsApp</label><input name="whatsapp" type="tel" inputmode="tel" autocomplete="tel" pattern="(\+62|0062|62|0)[0-9\s\(\)\-]{7,18}" title="Format 08xxxxxxxxxx (9-15 digit), boleh +62, spasi, atau strip" maxlength="20" value="{{ $p->whatsapp }}" required></div>
                        <div><label>Jumlah orang</label><input type="number" name="pax" min="1" max="100" step="1" value="{{ $p->pax }}" data-original-value="{{ $p->pax }}" data-change-label="jumlah orang (pax)" required></div>
                        <div><label>Titik kumpul</label><input name="meeting_point" value="{{ $p->meeting_point }}" list="meeting-points"></div>
                        <div><label>Sumber pelanggan</label><select name="lead_source">@foreach (\App\Models\Participant::LEAD_SOURCES as $s)<option value="{{ $s }}" @selected($p->lead_source===$s)>{{ $s }}</option>@endforeach</select></div>
                    </div>
                    <div class="row" style="margin-top:10px">
                        <button class="btn ghost small" type="submit">Simpan Data Peserta</button>
                    </div>
                </form>
                @if ($p->histories->isNotEmpty())
                <div class="muted" style="margin-top:12px">Riwayat refund/reschedule:
                @foreach ($p->histories as $h)<div>• {{ $h->created_at->translatedFormat('d M Y') }} — {{ $h->type === 'refund' ? 'Refund '.Rupiah::format($h->amount) : 'Reschedule '.($h->fromTrip->name ?? '?').' → '.($h->toTrip->name ?? '?') }}{{ $h->note ? ' · '.$h->note : '' }}</div>@endforeach</div>
                @endif
                <div class="ops-risk-zone">
                    <p class="muted"><strong>Perubahan penting:</strong> pengembalian dana, pindah jadwal, atau hapus peserta. Pastikan nama dan nominal benar.</p>
                @if (! $p->isRefunded())
                <form method="POST" action="{{ route('participants.refund', $p) }}" style="margin-top:14px" data-confirm-summary="Catat refund untuk {{ $p->name }}? Total terbayar {{ Rupiah::format($p->netPaid()) }}, kursi akan dibebaskan.">
                    @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><div class="grid">
                    <div><label>Nominal pengembalian (Rp)</label><input type="number" name="refund_amount" min="0" step="1" max="{{ $p->netPaid() }}" value="{{ $p->netPaid() }}" required></div>
                    <div><label>Alasan pengembalian dana</label><input name="refund_note" placeholder="Batal ikut / sakit"></div></div>
                    <div style="margin-top:8px"><button class="btn danger small" type="submit">Catat pengembalian dana</button></div>
                </form>
                @endif
                @if ($otherTrips->isNotEmpty())
                <form method="POST" action="{{ route('participants.reschedule', $p) }}" style="margin-top:14px" data-financial data-confirm-reschedule data-participant-name="{{ $p->name }}">
                    @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><div class="grid">
                    <div><label>Pindah ke trip</label><select name="to_trip_id">@foreach ($otherTrips as $ot)<option value="{{ $ot->id }}">{{ $ot->name }} — {{ $ot->departure_date->translatedFormat('d M Y') }}</option>@endforeach</select></div>
                    <div><label>Catatan</label><input name="note" placeholder="Pindah tanggal"></div></div>
                    <div style="margin-top:8px"><button class="btn ghost small" type="submit">Pindah jadwal peserta</button></div>
                </form>
                @endif
                <form method="POST" action="{{ route('participants.destroy', $p) }}" style="margin-top:10px" data-confirm="Hapus {{ $p->name }} dari manifest? Peserta masuk Sampah dan bisa dipulihkan.">
                    @csrf @method('DELETE')
                    <button class="btn danger small" type="submit">Hapus Peserta</button>
                </form>
                </div>
            </details>
        </div>
    @empty
        @if ($search !== '' || $statusFilter !== '')
            <p class="muted">Tidak ada peserta yang cocok dengan filter ini. <a href="{{ route('trips.show', $trip) }}#manifest-peserta">Tampilkan semua peserta</a>.</p>
        @else
            <p class="muted">Belum ada peserta. <a href="#tambah-peserta" data-open-disclosure>Tambahkan peserta pertama.</a></p>
        @endif
    @endforelse
    {{ $participants->links() }}
</div>

<dialog class="invoice-preview" id="invoice-preview" aria-label="Pratinjau invoice">
    <div class="invoice-preview-head">
        <div><strong>Pratinjau Invoice</strong><div class="muted" id="invoice-preview-name"></div></div>
        <button class="btn ghost small" type="button" onclick="document.getElementById('invoice-preview').close()">Tutup</button>
    </div>
    <iframe class="invoice-preview-frame" id="invoice-preview-frame" title="Pratinjau invoice"></iframe>
    <div class="invoice-preview-actions">
        <button class="btn small" type="button" onclick="refreshInvoicePreview()">Muat Ulang Pratinjau</button>
        <a class="btn wa small" id="invoice-preview-wa" target="_blank" rel="noopener" href="#">Kirim Invoice via WA</a>
        <a class="btn yellow small" id="invoice-preview-open" href="#">Buka / Cetak Invoice</a>
    </div>
</dialog>
<script>
// Konfirmasi data-confirm ditangani partials.frontend-guard
// (teks dari data-attribute, bukan interpolasi JS — anti stored XSS).
document.querySelectorAll('[data-open-disclosure]').forEach(function (link) {
    link.addEventListener('click', function () {
        var panel = document.getElementById(link.hash.slice(1));
        if (panel instanceof HTMLDetailsElement) panel.open = true;
    });
});
document.querySelectorAll('[data-toggle-participant-actions]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var panel = document.getElementById(btn.getAttribute('aria-controls'));
        if (!panel) return;
        panel.open = !panel.open;
        btn.setAttribute('aria-expanded', panel.open ? 'true' : 'false');
        if (panel.open) panel.scrollIntoView({behavior: 'smooth', block: 'nearest'});
    });
    var panel = document.getElementById(btn.getAttribute('aria-controls'));
    if (panel) panel.addEventListener('toggle', function () {
        btn.setAttribute('aria-expanded', panel.open ? 'true' : 'false');
    });
});
document.querySelectorAll('[data-preview-invoice]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        previewInvoice(btn.dataset.previewUrl, btn.dataset.previewName,
            btn.dataset.previewWa, btn.dataset.previewOpen, btn.dataset.previewDraft);
    });
});
let invoicePreviewUrl = '';
var btnDraft = false;
function previewInvoice(url, nama, waUrl, openUrl, draft) {
    btnDraft = draft === '1';
    invoicePreviewUrl = url;
    document.getElementById('invoice-preview-name').textContent = nama;
    document.getElementById('invoice-preview-wa').href = waUrl;
    var waBtn = document.getElementById('invoice-preview-wa');
    if (btnDraft) waBtn.dataset.confirmLink = 'Invoice ini BELUM TERBIT (masih draft tanpa nomor). Tetap kirim via WA?';
    else delete waBtn.dataset.confirmLink;
    document.getElementById('invoice-preview-open').href = openUrl;
    refreshInvoicePreview();
    document.getElementById('invoice-preview').showModal();
}
function refreshInvoicePreview() {
    // Cache-bust: preview selalu data/custom invoice terbaru.
    var fresh = invoicePreviewUrl + (invoicePreviewUrl.includes('?') ? '&' : '?') + 't=' + Date.now();
    document.getElementById('invoice-preview-frame').src = fresh;
    // Tautan WA ikut diambil segar dari revisi yang sama, supaya
    // pelunasan di tab lain tidak meninggalkan pesan menagih lama.
    fetch(fresh, {credentials: 'same-origin'}).then(function (r) { return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var wa = doc.querySelector('a[href^="https://wa.me/"]');
        var btn = document.getElementById('invoice-preview-wa');
        if (wa && btn) btn.href = wa.href;
        if (btn) {
          if (html.indexOf('BELUM TERBIT') >= 0) btn.dataset.confirmLink = 'Invoice ini BELUM TERBIT (masih draft tanpa nomor). Tetap kirim via WA?';
          else delete btn.dataset.confirmLink;
        }
      }).catch(function () {});
}
</script>
@endsection
