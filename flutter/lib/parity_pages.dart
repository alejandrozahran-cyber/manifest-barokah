// Paritas aplikasi — layar yang sebelumnya hanya ada di web:
// Paket & Elena (chat + memori), Harga Vendor, Buku Panduan, dan
// Pantau Lapangan (kelola). File terpisah agar main.dart tidak makin
// raksasa; akses API lewat callback dari main.dart (ApiClient
// get/post/put/delete, token Bearer + host terkunci tetap di
// main.dart), jadi tidak ada circular import dan tidak ada jalur
// token kedua. Link keluar (cetak/DOCX/WA) dibuka lewat callback
// bukaLinkEksternal main.dart yang ber-allowlist.
//
// Kontrak API (semua di bawah /api, Bearer):
//   GET/POST /packages, GET/PUT/DELETE /packages/{id},
//   POST /packages/{id}/duplicate, GET /packages/{id}/whatsapp,
//   POST /packages/ai-chat (draft), POST /packages/{id}/ai-chat
//   GET/POST/PUT/DELETE /ai-memories, POST /ai-memories/{id}/toggle
//   GET/POST/PUT/DELETE /vendor-prices
//   GET/POST/PUT/DELETE /guidebooks, GET /guidebooks/{id}/print,
//   GET /guidebooks/{id}/docx
//   GET /pantau/data, POST /pantau/sos/{id}/ack,
//   POST /pantau/sos/{id}/resolve, POST /pantau/assign,
//   DELETE /pantau/assign/{trip}/{user}, POST /pantau/accounts,
//   POST /pantau/profile/{user}
// Bentuk respons diurai defensif (list polos, {data:[...]},
// {data:{...}}, kunci bernama) karena endpoint ini baru; total
// uang selalu dari server, aplikasi tidak menghitung ulang harga
// jual. Harga/fasilitas tidak dikarang: yang tampil hanya data
// server, harga vendor basi diberi badge dan sumber+tanggalnya
// selalu terlihat.

import 'dart:typed_data' show Uint8List;

import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';

part 'guidebook_page.dart';

typedef ParitasGet = Future<dynamic> Function(String path);
typedef ParitasKirim = Future<dynamic> Function(
    String path, Map<String, dynamic> body);
typedef ParitasHapus = Future<dynamic> Function(String path);
typedef ParitasBukaLink = Future<bool> Function(String link);
typedef ParitasCetak = Future<void> Function(String path, String namaDokumen);
typedef ParitasUnduh = Future<Uint8List> Function(String path);
typedef ParitasBagikanBerkas = Future<void> Function(
    Uint8List bytes, String namaFile, String mimeType);

/// Bundel callback API + peran, diteruskan ke semua layar paritas.
class ParitasApi {
  final ParitasGet get;
  final ParitasKirim post;
  final ParitasKirim put;
  final ParitasHapus delete;
  final ParitasBukaLink bukaLink;
  final ParitasSimpanPanduan? simpanPanduan;
  final ParitasCetak? cetak;
  final ParitasUnduh? unduh;
  final ParitasBagikanBerkas? bagikanBerkas;

  /// Role internal server: operasional | marketing | owner |
  /// tour_leader. Hanya untuk tampilan; server menegakkan akses.
  final String? peran;
  const ParitasApi({
    required this.get,
    required this.post,
    required this.put,
    required this.delete,
    required this.bukaLink,
    this.simpanPanduan,
    this.cetak,
    this.unduh,
    this.bagikanBerkas,
    required this.peran,
  });

  bool get admin => peran == 'operasional';
  bool get owner => peran == 'owner';
  bool get marketing => peran == 'marketing';

  /// Pantau: Admin + Owner mengelola; marketing lihat saja.
  bool get pantauKelola => admin || owner;
  bool get pantauLihat => admin || owner || marketing;
}

// ---------- Urai respons defensif ----------
Map<String, dynamic> petaParitas(dynamic v) {
  if (v is Map) {
    return v.map((k, nilai) => MapEntry(k.toString(), nilai));
  }
  return <String, dynamic>{};
}

/// Peta utama respons: {data:{...}} dibuka, selain itu apa adanya.
Map<String, dynamic> isiParitas(dynamic v) {
  final p = petaParitas(v);
  final data = p['data'];
  if (data is Map) return petaParitas(data);
  return p;
}

/// Daftar dari respons: list polos, {data:[...]}, atau kunci
/// bernama pertama yang berisi list (packages, items, dst).
List<Map<String, dynamic>> daftarParitas(dynamic v,
    [List<String> kunci = const []]) {
  dynamic mentah = v;
  if (v is Map) {
    // Respons API nyata memakai {data:{packages:[...]}}, bukan
    // hanya daftar polos (juga vendor, guidebook, dan memori).
    final p = isiParitas(v);
    if (p['data'] is List) {
      mentah = p['data'];
    } else {
      mentah = p;
      for (final k in [...kunci, 'data']) {
        if (p[k] is List) {
          mentah = p[k];
          break;
        }
      }
    }
  }
  if (mentah is! List) return const [];
  return [
    for (final e in mentah)
      if (e is Map) petaParitas(e),
  ];
}

String teksParitas(dynamic v) => (v ?? '').toString().trim();

/// Teks pertama yang tidak kosong dari beberapa kemungkinan kunci.
String teksDari(Map<String, dynamic> p, List<String> kunci) {
  for (final k in kunci) {
    final t = teksParitas(p[k]);
    if (t.isNotEmpty && t != 'null') return t;
  }
  return '';
}

int angkaParitas(dynamic v) {
  if (v is bool) return v ? 1 : 0;
  if (v is num) return v.isFinite ? v.toInt() : 0;
  var t = teksParitas(v).replaceAll(' ', '');
  if (t.toLowerCase().startsWith('rp')) t = t.substring(2);
  if (t.isEmpty) return 0;
  final negatif = t.startsWith('-');
  if (negatif || t.startsWith('+')) t = t.substring(1);
  int? hasil;
  if (RegExp(r'^\d+$').hasMatch(t)) {
    hasil = int.tryParse(t);
  } else if (RegExp(r'^\d{1,3}(\.\d{3})+([,]\d+)?$').hasMatch(t)) {
    hasil = int.tryParse(t.split(',').first.replaceAll('.', ''));
  } else if (RegExp(r'^\d+[.,]\d+$').hasMatch(t)) {
    hasil = int.tryParse(RegExp(r'^(\d+)[.,]').firstMatch(t)!.group(1)!);
  }
  if (hasil == null) return 0;
  return negatif ? -hasil : hasil;
}

int angkaDari(Map<String, dynamic> p, List<String> kunci) {
  for (final k in kunci) {
    if (p.containsKey(k) && teksParitas(p[k]).isNotEmpty) {
      return angkaParitas(p[k]);
    }
  }
  return 0;
}

bool boolParitas(dynamic v) {
  if (v is bool) return v;
  if (v is num) return v == 1;
  final t = teksParitas(v).toLowerCase();
  return t == '1' || t == 'true' || t == 'ya';
}

String rpParitas(int v) =>
    'Rp${v.toString().replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+$)'), (m) => '${m[1]}.')}';

const _bulanParitas = [
  'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
  'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

/// Tanggal tampil "28 Des 2026"; teks tak terbaca dikembalikan apa
/// adanya (tidak ditebak), kosong jadi "—".
String tanggalParitas(dynamic v) {
  final t = teksParitas(v);
  if (t.isEmpty) return '—';
  final d = DateTime.tryParse(t);
  if (d == null) return t;
  return '${d.day} ${_bulanParitas[d.month - 1]} ${d.year}';
}

/// Harga vendor basi: flag server (is_stale/stale) didahulukan;
/// tanpa flag, verified_at kosong atau >30 hari = basi (sama
/// seperti VendorPrice::isStale di server).
bool hargaBasiParitas(Map<String, dynamic> p, {DateTime? sekarang}) {
  for (final k in ['is_stale', 'stale', 'basi']) {
    if (p.containsKey(k)) return boolParitas(p[k]);
  }
  final t = teksDari(p, ['verified_at', 'source_date', 'tanggal_verifikasi']);
  final d = DateTime.tryParse(t);
  if (d == null) return true;
  final kini = sekarang ?? DateTime.now();
  return d.isBefore(DateTime(kini.year, kini.month, kini.day)
      .subtract(const Duration(days: 30)));
}

// ---------- Tema layar paritas (terang + gelap terbaca) ----------
const _azure = Color(0xFF00AAFF);
const _azureDeep = Color(0xFF0077CC);
const _gold = Color(0xFFFFBC11);
const _goldText = Color(0xFF9A6B00);
const _merah = Color(0xFFD63A55);
const _hijau = Color(0xFF0A9D74);

class _Warna {
  final bool gelap;
  const _Warna(this.gelap);
  Color get latar => gelap ? const Color(0xFF0B1B26) : const Color(0xFFF4F7FA);
  Color get kartu => gelap ? const Color(0xFF132A3A) : Colors.white;
  Color get teks => gelap ? const Color(0xFFF2F8FC) : const Color(0xFF12242E);
  Color get teksLembut =>
      gelap ? const Color(0xFFA9C2D4) : const Color(0xFF5B7180);
  Color get garis => gelap ? const Color(0xFF24455C) : const Color(0xFFDCE7EF);
  Color get aksenTeks => gelap ? const Color(0xFF5CC8FF) : _azureDeep;
}

_Warna _warna(BuildContext c) =>
    _Warna(Theme.of(c).brightness == Brightness.dark);

TextStyle _judul(_Warna w, [double ukuran = 17]) => TextStyle(
    fontFamily: 'Poppins',
    fontSize: ukuran,
    fontWeight: FontWeight.w800,
    color: w.teks,
    height: 1.2);
TextStyle _isi(_Warna w, [double ukuran = 14]) => TextStyle(
    fontFamily: 'Poppins', fontSize: ukuran, color: w.teks, height: 1.4);
TextStyle _kecil(_Warna w, [double ukuran = 12.5]) => TextStyle(
    fontFamily: 'Poppins',
    fontSize: ukuran,
    color: w.teksLembut,
    height: 1.4);

class _Layar extends StatelessWidget {
  final String judul;
  final String? keterangan;
  final Widget child;
  final List<Widget> aksi;
  const _Layar(
      {required this.judul,
      this.keterangan,
      required this.child,
      this.aksi = const []});

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return Scaffold(
      backgroundColor: w.latar,
      appBar: AppBar(
        backgroundColor: w.latar,
        foregroundColor: w.teks,
        elevation: 0,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(judul, style: _judul(w, 19)),
            if (keterangan != null)
              Text(keterangan!,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: _kecil(w, 12)),
          ],
        ),
        actions: aksi,
      ),
      body: SafeArea(top: false, child: child),
    );
  }
}

class _Kartu extends StatelessWidget {
  final Widget child;
  final VoidCallback? onTap;
  const _Kartu({required this.child, this.onTap});

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    final isi = Container(
      constraints: const BoxConstraints(minHeight: 48),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: w.kartu,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: w.garis),
      ),
      child: child,
    );
    if (onTap == null) return isi;
    return Material(
      color: Colors.transparent,
      child: InkWell(
          onTap: onTap, borderRadius: BorderRadius.circular(18), child: isi),
    );
  }
}

class _Badge extends StatelessWidget {
  final String teks;
  final Color warna;
  const _Badge(this.teks, this.warna);

  @override
  Widget build(BuildContext context) {
    // Di tema gelap warna teks badge diterangkan agar tetap terbaca.
    final gelap = Theme.of(context).brightness == Brightness.dark;
    final tampil = !gelap
        ? warna
        : warna == _goldText
            ? _gold
            : warna == _hijau
                ? const Color(0xFF3ED6A5)
                : warna == _azureDeep
                    ? const Color(0xFF5CC8FF)
                    : warna == _merah
                        ? const Color(0xFFFF8FA3)
                        : warna;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: tampil.withValues(alpha: 0.16),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: tampil.withValues(alpha: 0.45)),
      ),
      child: Text(teks,
          style: TextStyle(
              fontFamily: 'Poppins',
              fontSize: 11.5,
              fontWeight: FontWeight.w700,
              color: tampil)),
    );
  }
}

/// Tombol utama/sekunder, target sentuh >= 48.
class _Tombol extends StatelessWidget {
  final String teks;
  final IconData? ikon;
  final VoidCallback? onTap;
  final bool utama;
  final bool bahaya;
  const _Tombol(this.teks,
      {this.ikon, this.onTap, this.utama = false, this.bahaya = false});

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    final latar = bahaya
        ? _merah
        : utama
            ? _azure
            : w.kartu;
    final depan = (utama || bahaya) ? Colors.white : w.aksenTeks;
    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 48),
      child: ElevatedButton.icon(
        onPressed: onTap,
        icon: ikon == null
            ? const SizedBox.shrink()
            : Icon(ikon, size: 18, color: depan),
        label: Text(teks,
            style: TextStyle(
                fontFamily: 'Poppins',
                fontWeight: FontWeight.w700,
                color: depan)),
        style: ElevatedButton.styleFrom(
          backgroundColor: latar,
          foregroundColor: depan,
          elevation: 0,
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(14),
            side: (utama || bahaya)
                ? BorderSide.none
                : BorderSide(color: w.garis),
          ),
        ),
      ),
    );
  }
}

class _Kolom extends StatelessWidget {
  final TextEditingController kontrol;
  final String label;
  final String? petunjuk;
  final int baris;
  final TextInputType? keyboard;
  final bool sandi;
  const _Kolom(this.kontrol, this.label,
      {this.petunjuk, this.baris = 1, this.keyboard, this.sandi = false});

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextField(
        controller: kontrol,
        maxLines: sandi ? 1 : baris,
        obscureText: sandi,
        keyboardType: keyboard,
        style: _isi(w),
        decoration: InputDecoration(
          labelText: label,
          hintText: petunjuk,
          labelStyle: _kecil(w, 13),
          filled: true,
          fillColor: w.kartu,
          contentPadding:
              const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
          border: OutlineInputBorder(
              borderRadius: BorderRadius.circular(14),
              borderSide: BorderSide(color: w.garis)),
          enabledBorder: OutlineInputBorder(
              borderRadius: BorderRadius.circular(14),
              borderSide: BorderSide(color: w.garis)),
          focusedBorder: OutlineInputBorder(
              borderRadius: BorderRadius.circular(14),
              borderSide: const BorderSide(color: _azure, width: 1.6)),
        ),
      ),
    );
  }
}

/// Pilihan chip (status/role): semua opsi terlihat, target >=44.
class _PilihChip extends StatelessWidget {
  final String label;
  final List<(String, String)> opsi; // (nilai, tampil)
  final String terpilih;
  final ValueChanged<String> onPilih;
  const _PilihChip(
      {required this.label,
      required this.opsi,
      required this.terpilih,
      required this.onPilih});

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: _kecil(w, 13)),
        const SizedBox(height: 6),
        Wrap(spacing: 8, runSpacing: 8, children: [
          for (final o in opsi)
            ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 44),
              child: ChoiceChip(
                label: Text(o.$2),
                selected: terpilih == o.$1,
                onSelected: (_) => onPilih(o.$1),
                selectedColor: _azure.withValues(alpha: 0.25),
                backgroundColor: w.kartu,
                side: BorderSide(color: w.garis),
                labelStyle: TextStyle(
                    fontFamily: 'Poppins',
                    fontWeight: FontWeight.w700,
                    color: w.teks),
              ),
            ),
        ]),
      ]),
    );
  }
}

void _snack(BuildContext context, String pesan) {
  if (!context.mounted) return;
  ScaffoldMessenger.of(context)
      .showSnackBar(SnackBar(content: Text(pesan)));
}

String _pesanGalat(Object e) {
  final t = e.toString().trim();
  // ApiException main.dart: toString-nya pesan ramah server.
  final bersih = t.startsWith('Exception: ') ? t.substring(11) : t;
  return bersih.isEmpty ? 'Terjadi gangguan. Coba lagi.' : bersih;
}

Future<bool> _konfirmasi(BuildContext context, String judul, String isi,
    {String tombol = 'Ya, lanjut'}) async {
  final hasil = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: Text(judul),
      content: Text(isi),
      actions: [
        TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Batal')),
        TextButton(
            onPressed: () => Navigator.pop(ctx, true), child: Text(tombol)),
      ],
    ),
  );
  return hasil ?? false;
}

/// Pemuat API generik: memuat / galat jujur + coba lagi / isi.
/// [muatUlang] lewat GlobalKey sesudah aksi mengubah data.
class _IsiApi extends StatefulWidget {
  final Future<dynamic> Function() muat;
  final Widget Function(BuildContext context, dynamic data) bangun;
  const _IsiApi({super.key, required this.muat, required this.bangun});

  @override
  State<_IsiApi> createState() => _IsiApiState();
}

class _IsiApiState extends State<_IsiApi> {
  late Future<dynamic> _future;
  @override
  void initState() {
    super.initState();
    _future = widget.muat();
  }

  void muatUlang() {
    if (!mounted) return;
    final next = widget.muat();
    setState(() {
      _future = next;
    });
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return FutureBuilder<dynamic>(
      future: _future,
      builder: (context, snap) {
        if (snap.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator(color: _azure));
        }
        if (snap.hasError) {
          return ListView(
            padding: const EdgeInsets.fromLTRB(18, 24, 18, 120),
            children: [
              _Kartu(
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(children: [
                        const Icon(CupertinoIcons.exclamationmark_triangle_fill,
                            color: _goldText, size: 22),
                        const SizedBox(width: 10),
                        Expanded(
                            child: Text('Belum bisa dimuat',
                                style: _judul(w, 16))),
                      ]),
                      const SizedBox(height: 8),
                      Text(_pesanGalat(snap.error!), style: _isi(w)),
                      const SizedBox(height: 14),
                      _Tombol('Coba lagi',
                          ikon: CupertinoIcons.refresh,
                          utama: true,
                          onTap: muatUlang),
                    ]),
              ),
            ],
          );
        }
        return RefreshIndicator(
          color: _azure,
          onRefresh: () async => muatUlang(),
          child: widget.bangun(context, snap.data),
        );
      },
    );
  }
}

Widget _kosong(BuildContext context, String judul, String keterangan) {
  final w = _warna(context);
  return ListView(
    physics: const AlwaysScrollableScrollPhysics(),
    padding: const EdgeInsets.fromLTRB(18, 24, 18, 120),
    children: [
      _Kartu(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(judul, style: _judul(w, 16)),
          const SizedBox(height: 6),
          Text(keterangan, style: _isi(w)),
        ]),
      ),
    ],
  );
}

Widget _judulBagian(BuildContext context, String teks) {
  final w = _warna(context);
  return Padding(
    padding: const EdgeInsets.fromLTRB(2, 18, 2, 10),
    child: Row(children: [
      Container(
          width: 22,
          height: 3,
          decoration: BoxDecoration(
              color: _gold, borderRadius: BorderRadius.circular(99))),
      const SizedBox(width: 8),
      Text(teks, style: _judul(w, 16)),
    ]),
  );
}

// ---------- Paket & Elena ----------
String _judulPaket(Map<String, dynamic> p) {
  final t = teksDari(p, ['title', 'name', 'judul', 'nama']);
  return t.isEmpty ? 'Paket tanpa judul' : t;
}

int _hargaPerOrang(Map<String, dynamic> p) {
  final calc = petaParitas(p['calc']);
  if (calc.containsKey('price_per_pax')) return angkaParitas(calc['price_per_pax']);
  return angkaDari(p, [
      'price_per_person',
      'harga_per_orang',
      'per_person',
      'total_per_person',
      'selling_price_per_person',
      'price',
      'harga',
    ]);
}

class PaketPage extends StatefulWidget {
  final ParitasApi api;
  const PaketPage({super.key, required this.api});

  @override
  State<PaketPage> createState() => _PaketPageState();
}

class _PaketPageState extends State<PaketPage> {
  final _kunci = GlobalKey<_IsiApiState>();

  Future<void> _bukaForm([Map<String, dynamic>? awal]) async {
    if (!widget.api.admin) return;
    final berubah = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
          builder: (_) => PaketFormPage(api: widget.api, awal: awal)),
    );
    if (berubah == true) _kunci.currentState?.muatUlang();
  }

  bool _memuatTemplate = false;

  Future<void> _pilihTemplate() async {
    if (_memuatTemplate || !widget.api.admin) return;
    setState(() => _memuatTemplate = true);
    try {
      final data = isiParitas(await widget.api.get('/api/packages/meta'));
      final templates = petaParitas(data['templates']).values
          .whereType<Map>().map(petaParitas).toList();
      if (!mounted) return;
      if (templates.isEmpty) {
        _snack(context, 'Belum ada template dari server.');
        return;
      }
      final pilih = await showDialog<Map<String, dynamic>>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Template destinasi'),
          content: SizedBox(
            width: double.maxFinite,
            child: ListView(shrinkWrap: true, children: [
              const Text('Kerangka itinerary dan fasilitas, tanpa harga. Jumlah peserta wajib diisi dan biaya harus dipilih dari vendor terverifikasi.'),
              for (final t in templates)
                ListTile(title: Text(teksDari(t, ['label', 'title'])),
                  onTap: () => Navigator.pop(ctx, t)),
            ]),
          ),
          actions: [TextButton(
            onPressed: () => Navigator.pop(ctx), child: const Text('Batal'))],
        ),
      );
      if (!mounted || pilih == null) return;
      // Only known outline fields, not prices, IDs, or guessed headcount.
      await _bukaForm({
        for (final key in ['title', 'destination', 'duration_text', 'days',
          'nights', 'itinerary', 'includes', 'excludes'])
          if (pilih.containsKey(key)) key: pilih[key],
      });
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _memuatTemplate = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    if (!widget.api.admin && !widget.api.owner) return _Layar(
      judul: 'Paket & Elena', child: _kosong(context, 'Akses ditolak', 'Hubungi Admin Manifest.'));
    return _Layar(
      judul: 'Paket & Elena',
      keterangan: widget.api.owner ? 'Owner • lihat saja' : 'Buat paket dari harga vendor terverifikasi',
      child: Column(children: [
        if (widget.api.admin) Padding(
          padding: const EdgeInsets.fromLTRB(18, 8, 18, 4),
          child: Row(children: [
            Expanded(
              child: _Tombol('Paket baru',
                  ikon: CupertinoIcons.add,
                  utama: true,
                  onTap: () => _bukaForm()),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: _Tombol('Tanya Elena',
                  ikon: CupertinoIcons.sparkles,
                  onTap: () => Navigator.push(
                      context,
                      CupertinoPageRoute(
                          builder: (_) => ElenaChatPage(api: widget.api)))),
            ),
          ]),
        ),
        if (widget.api.admin) Padding(
          padding: const EdgeInsets.fromLTRB(18, 4, 18, 4),
          child: _Tombol('Pilih template destinasi',
            ikon: CupertinoIcons.doc_on_doc,
            onTap: _memuatTemplate ? null : _pilihTemplate),
        ),
        Expanded(
          child: _IsiApi(
            key: _kunci,
            muat: () => widget.api.get('/api/packages'),
            bangun: (context, data) {
              final daftar = daftarParitas(data, ['packages', 'paket']);
              if (daftar.isEmpty) {
                return _kosong(context, 'Belum ada paket',
                    widget.api.owner ? 'Paket yang tersimpan akan muncul di sini.' : 'Buat paket baru, atau minta Elena menyusun draft dari harga vendor yang sudah terverifikasi.');
              }
              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(18, 10, 18, 120),
                children: [
                  for (final p in daftar)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _Kartu(
                        onTap: () async {
                          final berubah = await Navigator.push<bool>(
                            context,
                            CupertinoPageRoute(
                                builder: (_) => PaketDetailPage(
                                    api: widget.api,
                                    id: angkaDari(p, ['id']))),
                          );
                          if (berubah == true) {
                            _kunci.currentState?.muatUlang();
                          }
                        },
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(children: [
                                Expanded(
                                    child: Text(_judulPaket(p),
                                        style: _judul(w, 16))),
                                if (teksDari(p, ['status']).isNotEmpty)
                                  _Badge(teksDari(p, ['status']), _azureDeep),
                              ]),
                              const SizedBox(height: 6),
                              Text(
                                [
                                  teksDari(p, ['destination', 'tujuan']),
                                  teksDari(p, ['duration_text', 'durasi']),
                                  if (angkaDari(p, ['participants']) > 0)
                                    '${angkaDari(p, ['participants'])} peserta',
                                ].where((s) => s.isNotEmpty).join(' • '),
                                style: _kecil(w),
                              ),
                              if (_hargaPerOrang(p) > 0) ...[
                                const SizedBox(height: 8),
                                Text('${rpParitas(_hargaPerOrang(p))}/orang',
                                    style: TextStyle(
                                        fontFamily: 'Poppins',
                                        fontSize: 15,
                                        fontWeight: FontWeight.w800,
                                        color: w.aksenTeks)),
                              ],
                            ]),
                      ),
                    ),
                ],
              );
            },
          ),
        ),
      ]),
    );
  }
}

/// Biner media dari endpoint API privat; tidak menggunakan URL gambar publik.
({String mime, String ext})? jenisMediaPromo(Uint8List bytes) {
  if (bytes.length < 12 || bytes.length > 8 * 1024 * 1024) return null;
  bool starts(List<int> header) {
    for (var i = 0; i < header.length; i++) {
      if (bytes[i] != header[i]) return false;
    }
    return true;
  }
  if (starts(const [0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A])) {
    return (mime: 'image/png', ext: 'png');
  }
  if (starts(const [0xFF, 0xD8, 0xFF])) return (mime: 'image/jpeg', ext: 'jpg');
  if (starts(const [0x52, 0x49, 0x46, 0x46]) &&
      bytes[8] == 0x57 && bytes[9] == 0x45 &&
      bytes[10] == 0x42 && bytes[11] == 0x50) {
    return (mime: 'image/webp', ext: 'webp');
  }
  return null;
}

class PaketDetailPage extends StatefulWidget {
  final ParitasApi api;
  final int id;
  const PaketDetailPage({super.key, required this.api, required this.id});

  @override
  State<PaketDetailPage> createState() => _PaketDetailPageState();
}

class _PaketDetailPageState extends State<PaketDetailPage> {
  final _kunci = GlobalKey<_IsiApiState>();
  bool _sibuk = false;

  Future<void> _aksi(Future<dynamic> Function() jalan, String sukses,
      {bool kembali = false}) async {
    if (_sibuk || !widget.api.admin) return;
    setState(() => _sibuk = true);
    try {
      await jalan();
      if (!mounted) return;
      _snack(context, sukses);
      if (kembali) {
        Navigator.pop(context, true);
      } else {
        _kunci.currentState?.muatUlang();
      }
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _teksWa() async {
    if (_sibuk) return;
    setState(() => _sibuk = true);
    try {
      final hasil = await widget.api.get('/api/packages/${widget.id}/whatsapp');
      if (!mounted) return;
      final p = isiParitas(hasil);
      final teks = hasil is String
          ? hasil
          : teksDari(p, ['text', 'whatsapp_text', 'message', 'teks']);
      final link = teksDari(p, ['url', 'link', 'whatsapp_url', 'wa_url']);
      if (teks.isEmpty && link.isEmpty) {
        _snack(context,
            'Server belum memberi teks WhatsApp untuk paket ini.');
        return;
      }
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Teks WhatsApp Paket'),
          content: SingleChildScrollView(
              child: SelectableText(teks.isEmpty ? link : teks)),
          actions: [
            if (teks.isNotEmpty)
              TextButton(
                onPressed: () async {
                  await Clipboard.setData(ClipboardData(text: teks));
                  if (ctx.mounted) Navigator.pop(ctx);
                  if (mounted) _snack(context, 'Teks WhatsApp disalin.');
                },
                child: const Text('Salin teks'),
              ),
            if (link.isNotEmpty)
              TextButton(
                onPressed: () async {
                  final ok = await widget.api.bukaLink(link);
                  if (!ok && mounted) {
                    _snack(context,
                        'Link tidak diizinkan atau gagal dibuka.');
                  }
                },
                child: const Text('Buka WhatsApp'),
              ),
            TextButton(
                onPressed: () => Navigator.pop(ctx),
                child: const Text('Tutup')),
          ],
        ),
      );
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _cetak() async {
    if (_sibuk) return;
    final cetak = widget.api.cetak;
    if (cetak == null) {
      _snack(context, 'Cetak native tidak tersedia pada perangkat ini.');
      return;
    }
    setState(() => _sibuk = true);
    try {
      // Server memeriksa ulang snapshot dan semua fasilitas sebelum
      // mengirim HTML. Jangan pernah mencetak dari cache detail.
      await cetak('/api/packages/${widget.id}/print?native=1',
          'Penawaran Paket ${widget.id}');
      if (mounted) _snack(context, 'Pilih printer atau Simpan sebagai PDF di dialog Android.');
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _buatGambar(bool sudahAda) async {
    if (_sibuk || !widget.api.admin) return;
    final yakin = await _konfirmasi(context, 'Buat gambar promosi AI?',
        sudahAda
            ? 'Gambar sebelumnya akan diganti jika gambar baru berhasil dibuat. Proses bisa memerlukan hingga sekitar 1–2 menit.'
            : 'Server akan meminta provider AI membuat ilustrasi promosi. Proses bisa memerlukan hingga sekitar 1–2 menit.',
        tombol: 'Buat gambar');
    if (!yakin || !mounted) return;
    await _aksi(() async {
      final data = isiParitas(await widget.api.post(
        '/api/packages/${widget.id}/ai-image', {}));
      if (!boolParitas(data['has_promo_image'])) {
        throw StateError('Server belum mengonfirmasi gambar baru.');
      }
    }, 'Gambar promosi dibuat. Ketuk Lihat / unduh gambar untuk memeriksanya.');
    // Timeout tidak berarti provider gagal. Muat kembali state server;
    // jangan pernah kirim generate ulang otomatis.
    if (mounted) _kunci.currentState?.muatUlang();
  }

  Future<void> _lihatGambar() async {
    if (_sibuk) return;
    final unduh = widget.api.unduh;
    if (unduh == null) {
      _snack(context, 'Unduhan media native tidak tersedia.');
      return;
    }
    setState(() => _sibuk = true);
    try {
      final bytes = await unduh('/api/packages/${widget.id}/promo-image');
      final jenis = jenisMediaPromo(bytes);
      if (jenis == null) throw StateError('Server tidak mengirim gambar PNG/JPEG/WebP yang valid.');
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Gambar promosi'),
          content: SizedBox(
            width: double.maxFinite,
            child: SingleChildScrollView(child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Image.memory(bytes, fit: BoxFit.contain, cacheWidth: 1024,
                    errorBuilder: (_, _, _) => const Text('Gambar tidak dapat ditampilkan pada perangkat ini.')),
                const SizedBox(height: 8),
                const Text('Ilustrasi AI. Periksa visual sebelum digunakan untuk promosi.'),
              ],
            )),
          ),
          actions: [
            if (widget.api.bagikanBerkas != null)
              TextButton(
                onPressed: () async {
                  try {
                    await widget.api.bagikanBerkas!(bytes,
                        'promo-paket-${widget.id}.${jenis.ext}', jenis.mime);
                  } catch (e) {
                    if (ctx.mounted) _snack(ctx, _pesanGalat(e));
                  }
                },
                child: const Text('Simpan / Bagikan')),
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Tutup')),
          ],
        ),
      );
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _tampilPrompt(String prompt) async {
    if (!mounted || prompt.trim().isEmpty) return;
    await showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Prompt video promosi'),
        content: SingleChildScrollView(child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Ini prompt siap pakai, bukan video yang sudah dihasilkan. Generate video otomatis belum aktif.'),
            const SizedBox(height: 12),
            SelectableText(prompt),
          ],
        )),
        actions: [
          TextButton(onPressed: () async {
            await Clipboard.setData(ClipboardData(text: prompt));
            if (ctx.mounted) Navigator.pop(ctx);
            if (mounted) _snack(context, 'Prompt disalin.');
          }, child: const Text('Salin prompt')),
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Tutup')),
        ],
      ),
    );
  }

  Future<void> _buatPrompt() async {
    if (_sibuk || !widget.api.admin) return;
    setState(() => _sibuk = true);
    try {
      final data = isiParitas(await widget.api.post(
          '/api/packages/${widget.id}/ai-video-prompt', {}));
      final prompt = teksDari(data, ['promo_video_prompt']);
      if (prompt.isEmpty) throw StateError('Server belum memberikan prompt video.');
      _kunci.currentState?.muatUlang();
      await _tampilPrompt(prompt);
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Widget _analisisPaket(Map<String, dynamic> p) {
    final w = _warna(context);
    final calc = petaParitas(p['calc']);
    final advisor = petaParitas(p['advisor']);
    final scenarios = petaParitas(calc['scenarios']);
    final variants = petaParitas(advisor['variants']);
    final warnings = [
      for (final key in ['warnings', 'schedule', 'savings'])
        if (advisor[key] is List)
          for (final text in advisor[key] as List)
            if (text is String && text.trim().isNotEmpty) text,
    ];
    if (calc.isEmpty && advisor.isEmpty) {
      return _Kartu(child: Text('Analisis harga belum tersedia dari server.', style: _isi(w)));
    }
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _Kartu(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('Perhitungan server (internal)', style: _judul(w, 15)),
        for (final (label, key) in [
          ('Modal / pax', 'cost_per_pax'), ('Total modal', 'total_cost'),
          ('Omzet', 'revenue'), ('Fee koordinator', 'fee_total'),
          ('Profit bersih', 'profit'), ('DP / pax', 'dp_per_pax'),
          ('Harga anak', 'child_price'), ('Single supplement', 'single_supplement'),
        ])
          if (calc[key] is num || num.tryParse(teksParitas(calc[key])) != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Row(children: [
                Expanded(child: Text(label, style: _kecil(w))),
                Text(rpParitas(angkaParitas(calc[key])), style: _judul(w, 13)),
              ]),
            ),
        if (calc.containsKey('bep')) Text(
            'BEP: ${calc['bep'] ?? '>500'} pax', style: _isi(w)),
      ])),
      if (scenarios.isNotEmpty) ...[
        const SizedBox(height: 10),
        _Kartu(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Skenario peserta', style: _judul(w, 15)),
          for (final s in scenarios.entries)
            Text('${s.key} pax: ${rpParitas(angkaParitas(s.value))}/pax', style: _isi(w)),
        ])),
      ],
      if (variants.isNotEmpty) ...[
        const SizedBox(height: 10),
        _Kartu(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Variasi margin', style: _judul(w, 15)),
          for (final v in variants.entries)
            if (v.value is Map)
              Text('${v.key} (margin ${teksParitas(v.value['margin'])}%): ${rpParitas(angkaParitas(v.value['price_per_pax']))}/pax • profit ${rpParitas(angkaParitas(v.value['profit']))}', style: _isi(w)),
        ])),
      ],
      if (warnings.isNotEmpty) ...[
        const SizedBox(height: 10),
        _Kartu(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Peringatan & saran Elena', style: _judul(w, 15)),
          for (final warning in warnings)
            Padding(padding: const EdgeInsets.only(top: 8), child: Text('• $warning', style: _isi(w))),
        ])),
      ],
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    if (!widget.api.admin && !widget.api.owner) return _Layar(
      judul: 'Detail Paket', child: _kosong(context, 'Akses ditolak', 'Hubungi Admin Manifest.'));
    return _Layar(
      judul: 'Detail Paket',
      keterangan: widget.api.owner ? 'Owner • lihat saja' : '',
      child: _IsiApi(
        key: _kunci,
        muat: () => widget.api.get('/api/packages/${widget.id}'),
        bangun: (context, data) {
          final p = isiParitas(data);
          final items = daftarParitas(p['items'] ?? p['package_items'],
              ['items']);
          return ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(18, 12, 18, 120),
            children: [
              _Kartu(
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(children: [
                        Expanded(
                            child: Text(_judulPaket(p), style: _judul(w, 19))),
                        if (teksDari(p, ['status']).isNotEmpty)
                          _Badge(teksDari(p, ['status']), _azureDeep),
                      ]),
                      const SizedBox(height: 8),
                      Text(
                        [
                          teksDari(p, ['destination', 'tujuan']),
                          teksDari(p, ['departure_city', 'kota_berangkat']),
                          teksDari(p, ['duration_text', 'durasi']),
                          if (angkaDari(p, ['participants']) > 0)
                            '${angkaDari(p, ['participants'])} peserta',
                          if (teksDari(p, ['customer_name']).isNotEmpty)
                            'untuk ${teksDari(p, ['customer_name'])}',
                        ].where((s) => s.isNotEmpty).join(' • '),
                        style: _kecil(w, 13.5),
                      ),
                      if (_hargaPerOrang(p) > 0) ...[
                        const SizedBox(height: 12),
                        Text('${rpParitas(_hargaPerOrang(p))}/orang',
                            style: TextStyle(
                                fontFamily: 'Poppins',
                                fontSize: 20,
                                fontWeight: FontWeight.w800,
                                color: w.aksenTeks)),
                        Text('Harga dihitung server dari item di bawah.',
                            style: _kecil(w)),
                        if (p['can_export'] == false)
                          Text('Harga internal saja — penawaran belum dapat diekspor.',
                              style: _kecil(w)),
                      ],
                    ]),
              ),
              if (p['can_export'] == false)
                _Kartu(
                  child: Text(
                    'Penawaran diblokir: ${(p['export_problems'] is List ? p['export_problems'] as List : const []).join('; ')}',
                    style: _isi(w),
                  ),
                ),
              const SizedBox(height: 14),
              Row(children: [
                if (widget.api.admin) Expanded(
                  child: _Tombol('Edit',
                      ikon: CupertinoIcons.pencil,
                      utama: true,
                      onTap: _sibuk
                          ? null
                          : () async {
                              final berubah = await Navigator.push<bool>(
                                context,
                                CupertinoPageRoute(
                                    builder: (_) => PaketFormPage(
                                        api: widget.api, awal: p)),
                              );
                              if (berubah == true) {
                                _kunci.currentState?.muatUlang();
                              }
                            }),
                ),
                if (widget.api.admin) const SizedBox(width: 10),
                Expanded(
                  child: _Tombol('Teks WA',
                      ikon: CupertinoIcons.chat_bubble_text_fill,
                      onTap: _sibuk ? null : _teksWa),
                ),
              ]),
              const SizedBox(height: 10),
              if (widget.api.admin) _Tombol('Tanya Elena soal paket ini',
                  ikon: CupertinoIcons.sparkles,
                  onTap: () => Navigator.push(
                      context,
                      CupertinoPageRoute(
                          builder: (_) => ElenaChatPage(
                              api: widget.api,
                              packageId: widget.id,
                              judulPaket: _judulPaket(p))))),
              const SizedBox(height: 10),
              _Tombol('Cetak / Simpan PDF',
                  ikon: CupertinoIcons.printer_fill,
                  utama: true,
                  onTap: _sibuk ? null : _cetak),
              _judulBagian(context, 'Analisis harga & saran'),
              _analisisPaket(p),
              _judulBagian(context, 'Item biaya'),
              if (items.isEmpty)
                _Kartu(
                    child: Text(
                        'Belum ada item. Tambahkan lewat Edit dari harga vendor terverifikasi.',
                        style: _isi(w)))
              else
                for (final (idx, it) in items.indexed)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: _Kartu(
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(children: [
                              Expanded(
                                  child: Text(
                                      teksDari(it, ['name', 'nama']).isEmpty
                                          ? 'Item'
                                          : teksDari(it, ['name', 'nama']),
                                      style: _judul(w, 15))),
                              if (angkaDari(it, ['unit_price', 'price']) > 0)
                                Text(
                                    rpParitas(
                                        angkaDari(it, ['unit_price', 'price'])),
                                    style: TextStyle(
                                        fontFamily: 'Poppins',
                                        fontWeight: FontWeight.w800,
                                        color: w.aksenTeks)),
                            ]),
                            const SizedBox(height: 4),
                            Text(
                              [
                                teksDari(it, ['category', 'kategori']),
                                if (teksDari(it, ['quantity', 'qty']).isNotEmpty)
                                  '${teksDari(it, ['quantity', 'qty'])} ${teksDari(it, ['unit', 'satuan'])}',
                                if (teksDari(it, ['source_vendor']).isNotEmpty)
                                  'sumber: ${teksDari(it, ['source_vendor'])}',
                                if (teksDari(it, ['source_date']).isNotEmpty)
                                  tanggalParitas(it['source_date']),
                              ].where((s) => s.isNotEmpty).join(' • '),
                              style: _kecil(w),
                            ),
                            if (teksDari(it, ['problem']).isNotEmpty)
                              Text(teksDari(it, ['problem']), style: const TextStyle(color: _merah)),
                            if (petaParitas(p['calc'])['item_costs'] is List &&
                                idx < (petaParitas(p['calc'])['item_costs'] as List).length)
                              Text('Biaya: ${rpParitas(angkaParitas((petaParitas(p['calc'])['item_costs'] as List)[idx]))}',
                                  style: _isi(w)),
                          ]),
                    ),
                  ),
              const SizedBox(height: 8),
              _Kartu(
                child: Material(type: MaterialType.transparency, child: ExpansionTile(
                  tilePadding: EdgeInsets.zero,
                  childrenPadding: const EdgeInsets.only(bottom: 8),
                  title: Text('Termasuk, tidak termasuk & catatan',
                      style: _judul(w, 15)),
                  children: [
                    for (final (label, kunci) in [
                      ('Termasuk', 'includes'),
                      ('Tidak termasuk', 'excludes'),
                      ('Itinerary', 'itinerary'),
                      ('Catatan', 'notes'),
                    ])
                      if (teksDari(p, [kunci]).isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 10),
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(label,
                                    style: TextStyle(
                                        fontFamily: 'Poppins',
                                        fontWeight: FontWeight.w800,
                                        color: w.aksenTeks)),
                                Text(teksDari(p, [kunci]), style: _isi(w)),
                              ]),
                        ),
                  ],
                )),
              ),
              _judulBagian(context, 'Media promosi Elena'),
              _Kartu(child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Text('Ilustrasi AI, dan prompt video untuk Flow/Veo. Video belum dibuat otomatis.', style: _kecil(w)),
                const SizedBox(height: 10),
                if (widget.api.admin) ...[
                  _Tombol('Buat gambar promosi AI', ikon: CupertinoIcons.photo,
                    onTap: _sibuk || p['ai_image_configured'] == false
                        ? null : () => _buatGambar(boolParitas(p['has_promo_image']))),
                  if (p['ai_image_configured'] == false)
                    Text('Provider gambar belum dikonfigurasi oleh admin.', style: _kecil(w)),
                  const SizedBox(height: 10),
                  _Tombol('Buat prompt video', ikon: CupertinoIcons.film,
                    onTap: _sibuk ? null : _buatPrompt),
                ],
                if (boolParitas(p['has_promo_image'])) ...[
                  const SizedBox(height: 10),
                  _Tombol('Lihat / unduh gambar', ikon: CupertinoIcons.arrow_down_doc,
                    onTap: _sibuk ? null : _lihatGambar),
                ],
                if (teksDari(p, ['promo_video_prompt']).isNotEmpty) ...[
                  const SizedBox(height: 10),
                  _Tombol('Lihat / salin prompt video', ikon: CupertinoIcons.doc_text,
                    onTap: _sibuk ? null : () => _tampilPrompt(teksDari(p, ['promo_video_prompt']))),
                ],
              ])),
              const SizedBox(height: 14),
              if (widget.api.admin) _Kartu(
                child: Material(type: MaterialType.transparency, child: ExpansionTile(
                  tilePadding: EdgeInsets.zero,
                  childrenPadding: const EdgeInsets.only(bottom: 8),
                  title: Text('Lanjutan', style: _judul(w, 15)),
                  children: [
                    _Tombol('Duplikat paket',
                        ikon: CupertinoIcons.doc_on_doc_fill,
                        onTap: _sibuk
                            ? null
                            : () => _aksi(
                                () => widget.api.post(
                                    '/api/packages/${widget.id}/duplicate', {}),
                                'Paket diduplikat. Lihat di daftar paket.')),
                    const SizedBox(height: 10),
                    _Tombol('Hapus paket',
                        ikon: CupertinoIcons.trash_fill,
                        bahaya: true,
                        onTap: _sibuk
                            ? null
                            : () async {
                                final ok = await _konfirmasi(
                                    context,
                                    'Hapus paket ini?',
                                    '"${_judulPaket(p)}" akan dihapus dari daftar paket.',
                                    tombol: 'Hapus');
                                if (!ok || !mounted) return;
                                await _aksi(
                                    () => widget.api
                                        .delete('/api/packages/${widget.id}'),
                                    'Paket dihapus.',
                                    kembali: true);
                              }),
                  ],
                )),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _BarisItem {
  final nama = TextEditingController();
  final jumlah = TextEditingController(text: '1');
  final kapasitas = TextEditingController();
  final isiKamar = TextEditingController();
  final pengali = TextEditingController(text: '1');
  String kategori = 'lainnya';
  String satuan = 'per_pax';
  int? snapshotId;
  int? vendorId;
  int harga = 0; // hanya dari server
  String sumber = '';
  String masalah = '';
  void buang() {
    nama.dispose();
    jumlah.dispose();
    kapasitas.dispose();
    isiKamar.dispose();
    pengali.dispose();
  }
}

class PaketFormPage extends StatefulWidget {
  final ParitasApi api;
  final Map<String, dynamic>? awal;
  const PaketFormPage({super.key, required this.api, this.awal});

  @override
  State<PaketFormPage> createState() => _PaketFormPageState();
}

class _PaketFormPageState extends State<PaketFormPage> {
  final _judulCtrl = TextEditingController();
  final _tujuan = TextEditingController();
  final _kota = TextEditingController();
  final _pelanggan = TextEditingController();
  final _durasi = TextEditingController();
  final _peserta = TextEditingController();
  final _hari = TextEditingController(text: '3');
  final _malam = TextEditingController(text: '1');
  final _foc = TextEditingController(text: '0');
  final _crew = TextEditingController(text: '0');
  final _margin = TextEditingController(text: '10');
  final _fee = TextEditingController(text: '0');
  final _dp = TextEditingController(text: '30');
  final _anak = TextEditingController(text: '75');
  final _single = TextEditingController();
  final _rounding = TextEditingController(text: '5000');
  final _termasuk = TextEditingController();
  final _tidakTermasuk = TextEditingController();
  final _itinerary = TextEditingController();
  final _catatan = TextEditingController();
  final _items = <_BarisItem>[];
  String _status = 'draft';
  String _marginType = 'percent_price';
  String _feeType = 'none';
  String _dpType = 'percent';
  bool _sibuk = false;
  bool _muatVendor = false;
  int get _id => angkaDari(widget.awal ?? {}, ['id']);
  bool get _edit => _id > 0;
  static const _kategori = ['tiket', 'hotel', 'kendaraan', 'kapal', 'makan',
    'guide', 'dokumentasi', 'asuransi', 'lainnya'];
  static const _satuan = ['per_pax', 'per_group', 'per_room_night', 'per_vehicle_day', 'per_unit'];
  static const _jenisMargin = [
    ('percent_price', '% harga jual'), ('percent_cost', '% modal'),
    ('per_pax', 'Rp/peserta'), ('total', 'Rp total'), ('none', 'Tidak ada'),
  ];
  String? _angkaOpsional(TextEditingController c) =>
      c.text.trim().isEmpty ? null : c.text.trim();

  @override
  void initState() {
    super.initState();
    final p = widget.awal ?? {};
    for (final (ctrl, key) in [
      (_judulCtrl, 'title'), (_tujuan, 'destination'),
      (_kota, 'departure_city'), (_pelanggan, 'customer_name'),
      (_durasi, 'duration_text'), (_peserta, 'participants'),
      (_hari, 'days'), (_malam, 'nights'), (_foc, 'foc'), (_crew, 'crew'),
      (_margin, 'margin_value'), (_fee, 'fee_value'), (_dp, 'dp_value'),
      (_anak, 'child_percent'), (_single, 'single_supplement'), (_rounding, 'rounding'),
      (_termasuk, 'includes'), (_tidakTermasuk, 'excludes'),
      (_itinerary, 'itinerary'), (_catatan, 'notes'),
    ]) {
      if (p.containsKey(key)) ctrl.text = teksParitas(p[key]);
    }
    final status = teksDari(p, ['status']);
    if (['draft', 'sent', 'deal'].contains(status)) _status = status;
    final margin = teksDari(p, ['margin_type']);
    final fee = teksDari(p, ['fee_type']);
    final dp = teksDari(p, ['dp_type']);
    if (_jenisMargin.any((e) => e.$1 == margin)) _marginType = margin;
    if (_jenisMargin.any((e) => e.$1 == fee)) _feeType = fee;
    if (['percent', 'fixed'].contains(dp)) _dpType = dp;
    for (final it in daftarParitas(p['items'])) {
      final baris = _BarisItem();
      baris.nama.text = teksDari(it, ['name']);
      final kategori = teksDari(it, ['category']);
      final satuan = teksDari(it, ['unit']);
      if (_kategori.contains(kategori)) baris.kategori = kategori;
      if (_satuan.contains(satuan)) baris.satuan = satuan;
      final snapshotId = angkaDari(it, ['id']);
      final vendorId = angkaDari(it, ['vendor_price_id']);
      baris.snapshotId = _edit && snapshotId > 0 ? snapshotId : null;
      baris.vendorId = vendorId > 0 ? vendorId : null;
      baris.harga = angkaDari(it, ['unit_price']);
      baris.sumber = teksDari(it, ['source_vendor']);
      baris.masalah = teksDari(it, ['problem']);
      baris.jumlah.text = teksDari(it, ['quantity']).isEmpty ? '1' : teksDari(it, ['quantity']);
      baris.kapasitas.text = teksDari(it, ['capacity']);
      baris.isiKamar.text = teksDari(it, ['occupancy']);
      baris.pengali.text = teksDari(it, ['multiplier']).isEmpty ? '1' : teksDari(it, ['multiplier']);
      _items.add(baris);
    }
  }

  @override
  void dispose() {
    for (final c in [
      _judulCtrl, _tujuan, _kota, _pelanggan, _durasi, _peserta, _hari,
      _malam, _foc, _crew, _margin, _fee, _dp, _anak, _single, _rounding,
      _termasuk, _tidakTermasuk, _itinerary, _catatan,
    ]) {
      c.dispose();
    }
    for (final i in _items) {
      i.buang();
    }
    super.dispose();
  }

  Future<void> _pilihVendor(_BarisItem? baris) async {
    if (_muatVendor || _sibuk) return;
    setState(() => _muatVendor = true);
    try {
      final response = await widget.api.get('/api/packages/meta');
      final all = daftarParitas(response, ['vendors']);
      final vendor = all.where((v) => angkaDari(v, ['id']) > 0 &&
          boolParitas(v['is_verified']) && boolParitas(v['is_active']) &&
          !hargaBasiParitas(v)).toList();
      if (!mounted) return;
      if (vendor.isEmpty) {
        _snack(context, 'Belum ada harga vendor terverifikasi. Verifikasi di Harga Vendor terlebih dahulu.');
        return;
      }
      final pilihan = await showDialog<Map<String, dynamic>>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Pilih harga vendor terverifikasi'),
          content: SizedBox(
            width: double.maxFinite,
            child: ListView.builder(
              shrinkWrap: true,
              itemCount: vendor.length,
              itemBuilder: (_, i) {
                final v = vendor[i];
                return ListTile(
                  title: Text(teksDari(v, ['name'])),
                  subtitle: Text('${rpParitas(angkaDari(v, ['price']))} • ${teksDari(v, ['unit'])} • ${teksDari(v, ['vendor_name'])} • ${tanggalParitas(v['verified_at'])}'),
                  onTap: () => Navigator.pop(ctx, v),
                );
              },
            ),
          ),
          actions: [TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal'))],
        ),
      );
      if (!mounted || pilihan == null) return;
      setState(() {
        final item = baris ?? _BarisItem();
        item.snapshotId = null; // refresh harga eksplisit
        item.vendorId = angkaDari(pilihan, ['id']);
        item.nama.text = teksDari(pilihan, ['name']);
        item.kategori = teksDari(pilihan, ['category']);
        item.satuan = teksDari(pilihan, ['unit']);
        item.harga = angkaDari(pilihan, ['price']);
        item.sumber = '${teksDari(pilihan, ['vendor_name'])} • ${tanggalParitas(pilihan['verified_at'])}';
        item.masalah = '';
        if (baris == null) _items.add(item);
      });
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _muatVendor = false);
    }
  }

  Future<void> _simpan() async {
    if (!widget.api.admin) return;
    if (_judulCtrl.text.trim().isEmpty ||
        (int.tryParse(_peserta.text.trim()) ?? 0) < 1 ||
        (int.tryParse(_hari.text.trim()) ?? 0) < 1) {
      _snack(context, 'Judul, jumlah peserta bayar, dan jumlah hari wajib diisi.');
      return;
    }
    if (_items.any((i) => i.nama.text.trim().isEmpty)) {
      _snack(context, 'Nama item biaya wajib diisi; hapus item yang belum diperlukan.');
      return;
    }
    if (_sibuk || _muatVendor) return;
    setState(() => _sibuk = true);
    final body = <String, dynamic>{
      'title': _judulCtrl.text.trim(), 'destination': _tujuan.text.trim(),
      'departure_city': _kota.text.trim(), 'customer_name': _pelanggan.text.trim(),
      'duration_text': _durasi.text.trim(), 'participants': _peserta.text.trim(),
      'days': _hari.text.trim(), 'nights': _angkaOpsional(_malam),
      'foc': _angkaOpsional(_foc), 'crew': _angkaOpsional(_crew),
      'status': _status,
      'margin_type': _marginType, 'margin_value': _angkaOpsional(_margin),
      'fee_type': _feeType, 'fee_value': _angkaOpsional(_fee),
      'dp_type': _dpType, 'dp_value': _angkaOpsional(_dp),
      'child_percent': _angkaOpsional(_anak), 'single_supplement': _angkaOpsional(_single),
      'rounding': _angkaOpsional(_rounding),
      'includes': _termasuk.text.trim(), 'excludes': _tidakTermasuk.text.trim(),
      'itinerary': _itinerary.text.trim(), 'notes': _catatan.text.trim(),
      'items': [
        for (final i in _items)
          {
            'name': i.nama.text.trim(), 'category': i.kategori,
            'unit': i.satuan,
            // Tidak mengirim nominal harga/sumber dari aplikasi.
            if (i.snapshotId != null) 'preserve_item_id': i.snapshotId,
            if (i.snapshotId == null && i.vendorId != null) 'vendor_price_id': i.vendorId,
            'capacity': _angkaOpsional(i.kapasitas), 'occupancy': _angkaOpsional(i.isiKamar),
            'quantity': _angkaOpsional(i.jumlah), 'multiplier': _angkaOpsional(i.pengali),
          },
      ],
    };
    try {
      if (_edit) {
        await widget.api.put('/api/packages/$_id', body);
      } else {
        await widget.api.post('/api/packages', body);
      }
      if (!mounted) return;
      _snack(context, _edit ? 'Paket diperbarui.' : 'Paket dibuat.');
      Navigator.pop(context, true);
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    const desimal = TextInputType.numberWithOptions(decimal: true);
    return _Layar(
      judul: _edit ? 'Edit Paket' : 'Paket Baru',
      keterangan: 'Total harga dihitung ulang di server',
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 12, 18, 120),
        children: [
          _Kolom(_judulCtrl, 'Judul paket *'),
          _Kolom(_tujuan, 'Tujuan'),
          _Kolom(_durasi, 'Durasi'),
          Row(children: [
            Expanded(child: _Kolom(_peserta, 'Peserta bayar *', keyboard: TextInputType.number)),
            const SizedBox(width: 10),
            Expanded(child: _Kolom(_foc, 'FOC (gratis)', keyboard: TextInputType.number)),
          ]),
          Row(children: [
            Expanded(child: _Kolom(_hari, 'Hari *', keyboard: TextInputType.number)),
            const SizedBox(width: 10),
            Expanded(child: _Kolom(_malam, 'Malam', keyboard: TextInputType.number)),
          ]),
          _Kolom(_crew, 'Crew / tour leader', keyboard: TextInputType.number),
          _PilihChip(label: 'Status', opsi: const [
            ('draft', 'Draft'), ('sent', 'Terkirim'), ('deal', 'Deal'),
          ], terpilih: _status, onPilih: (v) => setState(() => _status = v)),
          _judulBagian(context, 'Item biaya'),
          Text('Ambil harga dari Harga Vendor terverifikasi. Snapshot lama hanya diperbarui bila Anda memilih vendor ulang.', style: _kecil(w)),
          for (final i in _items)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: _Kartu(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Expanded(child: Text(i.nama.text.isEmpty ? 'Item tanpa harga' : i.nama.text, style: _judul(w, 15))),
                  IconButton(tooltip: 'Hapus item', onPressed: _sibuk || _muatVendor ? null : () => setState(() {
                    _items.remove(i); i.buang();
                  }), icon: const Icon(CupertinoIcons.trash, color: _merah)),
                ]),
                if (i.vendorId == null && i.snapshotId == null) ...[
                  _Kolom(i.nama, 'Nama item tanpa harga'),
                  _PilihChip(label: 'Kategori', opsi: _kategori.map((k) => (k,k)).toList(),
                    terpilih: i.kategori, onPilih: (v) => setState(() => i.kategori = v)),
                  _PilihChip(label: 'Satuan', opsi: _satuan.map((k) => (k,k)).toList(),
                    terpilih: i.satuan, onPilih: (v) => setState(() => i.satuan = v)),
                  Text('Harga belum terverifikasi — penawaran diblokir.', style: _kecil(w)),
                ] else ...[
                  Text('${rpParitas(i.harga)} • ${i.satuan} • ${i.kategori}', style: _isi(w)),
                  if (i.sumber.isNotEmpty) Text('Sumber: ${i.sumber}', style: _kecil(w)),
                  if (i.masalah.isNotEmpty) Text(i.masalah, style: const TextStyle(color: _merah)),
                  if (i.snapshotId != null) Text('Snapshot tersimpan (tidak diubah otomatis).', style: _kecil(w)),
                ],
                _Tombol('Pilih / perbarui harga vendor', ikon: CupertinoIcons.tag_fill,
                    onTap: _sibuk || _muatVendor ? null : () => _pilihVendor(i)),
                const SizedBox(height: 10),
                Row(children: [
                  Expanded(child: _Kolom(i.jumlah, 'Qty', keyboard: desimal)),
                  const SizedBox(width: 10),
                  Expanded(child: _Kolom(i.pengali, 'Pengali', keyboard: TextInputType.number)),
                ]),
                Row(children: [
                  Expanded(child: _Kolom(i.kapasitas, 'Kapasitas kendaraan', keyboard: TextInputType.number)),
                  const SizedBox(width: 10),
                  Expanded(child: _Kolom(i.isiKamar, 'Isi kamar', keyboard: TextInputType.number)),
                ]),
              ])),
            ),
          _Tombol('Tambah dari Harga Vendor', ikon: CupertinoIcons.add,
              utama: true, onTap: _sibuk || _muatVendor ? null : () => _pilihVendor(null)),
          const SizedBox(height: 8),
          _Tombol('Tambah item belum ada harga', ikon: CupertinoIcons.add,
              onTap: _sibuk || _muatVendor ? null : () => setState(() => _items.add(_BarisItem()))),
          _judulBagian(context, 'Margin, fee & DP'),
          _PilihChip(label: 'Jenis margin', opsi: _jenisMargin,
            terpilih: _marginType, onPilih: (v) => setState(() => _marginType = v)),
          _Kolom(_margin, 'Nilai margin', keyboard: desimal),
          _PilihChip(label: 'Jenis fee koordinator', opsi: _jenisMargin,
            terpilih: _feeType, onPilih: (v) => setState(() => _feeType = v)),
          _Kolom(_fee, 'Nilai fee', keyboard: desimal),
          _PilihChip(label: 'Jenis DP', opsi: const [('percent', '% harga'), ('fixed', 'Rp tetap')],
            terpilih: _dpType, onPilih: (v) => setState(() => _dpType = v)),
          _Kolom(_dp, 'Nilai DP', keyboard: desimal),
          _Kolom(_anak, 'Harga anak (% dewasa)', keyboard: desimal),
          _Kolom(_single, 'Single supplement (Rp, kosong = otomatis)', keyboard: TextInputType.number),
          _Kolom(_rounding, 'Pembulatan harga (Rp)', keyboard: TextInputType.number),
          _Kartu(child: Material(
            type: MaterialType.transparency,
            child: ExpansionTile(
              tilePadding: EdgeInsets.zero,
              title: Text('Detail lain (opsional)', style: _judul(w, 15)),
              children: [
                _Kolom(_kota, 'Kota berangkat'), _Kolom(_pelanggan, 'Pelanggan / rombongan'),
                _Kolom(_termasuk, 'Termasuk', baris: 4), _Kolom(_tidakTermasuk, 'Tidak termasuk', baris: 4),
                _Kolom(_itinerary, 'Itinerary', baris: 5), _Kolom(_catatan, 'Catatan', baris: 3),
              ],
            ),
          )),
          const SizedBox(height: 16),
          _Tombol(_edit ? 'Simpan perubahan' : 'Buat paket',
              ikon: CupertinoIcons.checkmark_circle_fill, utama: true,
              onTap: _sibuk || _muatVendor ? null : _simpan),
        ],
      ),
    );
  }
}

// ---------- Elena (chat) ----------
class _PesanElena {
  final bool dariSaya;
  final String teks;
  const _PesanElena(this.dariSaya, this.teks);
}

/// Chat Elena: tanpa [packageId] menyusun draft paket baru
/// (POST /packages/ai-chat), dengan [packageId] membahas paket
/// tersimpan. Bila provider AI sedang down, error ditampilkan
/// jujur — tidak ada balasan karangan dan tidak diklaim berhasil.
class ElenaChatPage extends StatefulWidget {
  final ParitasApi api;
  final int? packageId;
  final String? judulPaket;
  const ElenaChatPage(
      {super.key, required this.api, this.packageId, this.judulPaket});

  @override
  State<ElenaChatPage> createState() => _ElenaChatPageState();
}

class _ElenaChatPageState extends State<ElenaChatPage> {
  final _input = TextEditingController();
  final _pesan = <_PesanElena>[];
  bool _mengirim = false;
  String _galat = '';
  String _terakhirGagal = '';
  Map<String, dynamic>? _draft;

  @override
  void dispose() {
    _input.dispose();
    super.dispose();
  }

  Future<void> _kirim([String? ulang]) async {
    final teks = (ulang ?? _input.text).trim();
    if (teks.isEmpty || _mengirim) return;
    setState(() {
      _mengirim = true;
      _galat = '';
      if (ulang == null) {
        _pesan.add(_PesanElena(true, teks));
        _input.clear();
      }
    });
    try {
      final path = widget.packageId == null
          ? '/api/packages/ai-chat'
          : '/api/packages/${widget.packageId}/ai-chat';
      final hasil = await widget.api.post(path, {
        'message': teks,
        'messages': [
          for (final p in _pesan)
            {'role': p.dariSaya ? 'user' : 'assistant', 'content': p.teks},
        ],
      });
      if (!mounted) return;
      final p = isiParitas(hasil);
      final balasan = hasil is String
          ? hasil.trim()
          : teksDari(p, ['reply', 'message', 'content', 'answer', 'text']);
      final draftMentah = p['draft'] ?? p['package'] ?? p['paket'];
      setState(() {
        _mengirim = false;
        _terakhirGagal = '';
        if (draftMentah is Map) _draft = petaParitas(draftMentah);
        _pesan.add(_PesanElena(
            false,
            balasan.isEmpty
                ? 'Elena menjawab tanpa teks. Periksa draft di bawah bila ada, atau tanya lagi lebih spesifik.'
                : balasan));
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _mengirim = false;
        _terakhirGagal = teks;
        _galat = 'Elena belum bisa menjawab sekarang. '
            '${_pesanGalat(e)} Pesanmu tersimpan di layar ini — '
            'coba lagi nanti, atau buat paket manual dari tombol Paket baru.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return _Layar(
      judul: 'Elena Travel',
      keterangan: widget.packageId == null
          ? 'Susun draft paket dari harga vendor'
          : 'Soal paket: ${widget.judulPaket ?? ''}',
      aksi: [
        IconButton(
          tooltip: 'Memori Elena',
          constraints: const BoxConstraints(minWidth: 48, minHeight: 48),
          onPressed: () => Navigator.push(
              context,
              CupertinoPageRoute(
                  builder: (_) => MemoriElenaPage(api: widget.api))),
          icon: const Icon(CupertinoIcons.book_fill),
        ),
      ],
      child: Column(children: [
        Expanded(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(18, 12, 18, 16),
            children: [
              if (_pesan.isEmpty)
                _Kartu(
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Halo, aku Elena ✈️', style: _judul(w, 16)),
                        const SizedBox(height: 6),
                        Text(
                            widget.packageId == null
                                ? 'Ceritakan kebutuhan rombongan: tujuan, tanggal/durasi, jumlah peserta, dan kota berangkat. Aku susun draft hanya dari harga vendor terverifikasi — kalau harganya belum ada atau basi, aku bilang terus terang.'
                                : 'Tanya soal paket ini: rincian biaya, yang kurang, atau minta ubahan. Harga tetap dari data vendor, tidak kukarang.',
                            style: _isi(w)),
                      ]),
                ),
              for (final p in _pesan)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Align(
                    alignment: p.dariSaya
                        ? Alignment.centerRight
                        : Alignment.centerLeft,
                    child: Container(
                      constraints: BoxConstraints(
                          maxWidth: MediaQuery.of(context).size.width * 0.86),
                      padding: const EdgeInsets.symmetric(
                          horizontal: 14, vertical: 11),
                      decoration: BoxDecoration(
                        color: p.dariSaya ? _azure : w.kartu,
                        borderRadius: BorderRadius.circular(16),
                        border: p.dariSaya
                            ? null
                            : Border.all(color: w.garis),
                      ),
                      child: SelectableText(p.teks,
                          style: TextStyle(
                              fontFamily: 'Poppins',
                              fontSize: 14,
                              height: 1.4,
                              color: p.dariSaya ? Colors.white : w.teks)),
                    ),
                  ),
                ),
              if (_mengirim)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Row(children: [
                    const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(
                            strokeWidth: 2.4, color: _azure)),
                    const SizedBox(width: 10),
                    Text('Elena sedang menyusun…', style: _kecil(w, 13.5)),
                  ]),
                ),
              if (_galat.isNotEmpty)
                _Kartu(
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(children: [
                          const Icon(
                              CupertinoIcons.exclamationmark_triangle_fill,
                              color: _goldText,
                              size: 20),
                          const SizedBox(width: 8),
                          Expanded(
                              child: Text('Elena belum bisa menjawab',
                                  style: _judul(w, 15))),
                        ]),
                        const SizedBox(height: 6),
                        Text(_galat, style: _isi(w)),
                        const SizedBox(height: 12),
                        _Tombol('Coba kirim lagi',
                            ikon: CupertinoIcons.refresh,
                            utama: true,
                            onTap: _mengirim
                                ? null
                                : () => _kirim(_terakhirGagal)),
                      ]),
                ),
              if (_draft != null) ...[
                const SizedBox(height: 6),
                _Kartu(
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(children: [
                          Expanded(
                              child: Text('Draft dari Elena',
                                  style: _judul(w, 16))),
                          const _Badge('belum tersimpan', _goldText),
                        ]),
                        const SizedBox(height: 6),
                        Text(_judulPaket(_draft!), style: _isi(w, 15)),
                        Text(
                          [
                            teksDari(_draft!, ['destination', 'tujuan']),
                            teksDari(_draft!, ['duration_text', 'durasi']),
                            if (_hargaPerOrang(_draft!) > 0)
                              '${rpParitas(_hargaPerOrang(_draft!))}/orang (perkiraan draft, server menghitung ulang saat disimpan)',
                          ].where((s) => s.isNotEmpty).join(' • '),
                          style: _kecil(w, 13),
                        ),
                        const SizedBox(height: 12),
                        _Tombol('Periksa & simpan sebagai paket',
                            ikon: CupertinoIcons.checkmark_circle_fill,
                            utama: true,
                            onTap: () async {
                              final draft = Map<String, dynamic>.of(_draft!)
                                ..remove('id');
                              final berubah = await Navigator.push<bool>(
                                context,
                                CupertinoPageRoute(
                                    builder: (_) => PaketFormPage(
                                        api: widget.api, awal: draft)),
                              );
                              if (berubah == true && mounted) {
                                setState(() => _draft = null);
                                _snack(context,
                                    'Draft tersimpan sebagai paket.');
                              }
                            }),
                      ]),
                ),
              ],
            ],
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(14, 6, 14, 14),
          child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Expanded(
              child: TextField(
                controller: _input,
                minLines: 1,
                maxLines: 4,
                style: _isi(w),
                decoration: InputDecoration(
                  hintText: 'Tulis kebutuhan / pertanyaan…',
                  hintStyle: _kecil(w, 13.5),
                  filled: true,
                  fillColor: w.kartu,
                  contentPadding: const EdgeInsets.symmetric(
                      horizontal: 14, vertical: 14),
                  border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(16),
                      borderSide: BorderSide(color: w.garis)),
                  enabledBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(16),
                      borderSide: BorderSide(color: w.garis)),
                  focusedBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(16),
                      borderSide:
                          const BorderSide(color: _azure, width: 1.6)),
                ),
              ),
            ),
            const SizedBox(width: 10),
            ConstrainedBox(
              constraints: const BoxConstraints(minWidth: 52, minHeight: 52),
              child: ElevatedButton(
                onPressed: _mengirim ? null : () => _kirim(),
                style: ElevatedButton.styleFrom(
                  backgroundColor: _azure,
                  foregroundColor: Colors.white,
                  elevation: 0,
                  shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(16)),
                ),
                child: const Icon(CupertinoIcons.paperplane_fill, size: 20),
              ),
            ),
          ]),
        ),
      ]),
    );
  }
}

// ---------- Memori Elena ----------
class MemoriElenaPage extends StatefulWidget {
  final ParitasApi api;
  const MemoriElenaPage({super.key, required this.api});

  @override
  State<MemoriElenaPage> createState() => _MemoriElenaPageState();
}

class _MemoriElenaPageState extends State<MemoriElenaPage> {
  final _kunci = GlobalKey<_IsiApiState>();

  Future<void> _form([Map<String, dynamic>? awal]) async {
    if (!widget.api.admin) return;
    final isi = TextEditingController(
        text: teksDari(awal ?? {}, ['content', 'isi', 'text']));
    final kategori =
        TextEditingController(text: teksDari(awal ?? {}, ['category']));
    var lingkup = teksDari(awal ?? {}, ['scope']);
    if (lingkup.isEmpty) lingkup = 'global';
    final simpan = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlg) => AlertDialog(
          title: Text(awal == null ? 'Memori baru' : 'Edit memori'),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              _Kolom(isi, 'Isi memori *', baris: 4,
                  petunjuk: 'mis. Rombongan sekolah biasanya minta lunch box'),
              _Kolom(kategori, 'Kategori', petunjuk: 'mis. preferensi'),
              _PilihChip(
                label: 'Lingkup',
                opsi: const [
                  ('global', 'Semua'),
                  ('user', 'Saya'),
                  ('package', 'Paket'),
                ],
                terpilih: lingkup,
                onPilih: (v) => setDlg(() => lingkup = v),
              ),
            ]),
          ),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(ctx, false),
                child: const Text('Batal')),
            TextButton(
                onPressed: () => Navigator.pop(ctx, true),
                child: const Text('Simpan')),
          ],
        ),
      ),
    );
    if (simpan != true || !mounted) return;
    if (isi.text.trim().isEmpty) {
      _snack(context, 'Isi memori wajib diisi.');
      return;
    }
    final body = {
      'content': isi.text.trim(),
      'category': kategori.text.trim(),
      'scope': lingkup,
    };
    try {
      final id = angkaDari(awal ?? {}, ['id']);
      if (id > 0) {
        await widget.api.put('/api/ai-memories/$id', body);
      } else {
        await widget.api.post('/api/ai-memories', body);
      }
      if (!mounted) return;
      _snack(context, 'Memori Elena tersimpan.');
      _kunci.currentState?.muatUlang();
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    }
  }

  Future<void> _aksi(Future<dynamic> Function() jalan, String sukses) async {
    if (!widget.api.admin) return;
    try {
      await jalan();
      if (!mounted) return;
      _snack(context, sukses);
      _kunci.currentState?.muatUlang();
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    if (!widget.api.admin && !widget.api.owner) return _Layar(
      judul: 'Memori Elena', child: _kosong(context,'Akses ditolak','Hubungi Admin Manifest.'));
    return _Layar(
      judul: 'Memori Elena',
      keterangan: 'Yang Elena ingat saat menyusun paket',
      child: Column(children: [
        if(widget.api.admin) Padding(
          padding: const EdgeInsets.fromLTRB(18, 8, 18, 4),
          child: Row(children: [
            Expanded(
              child: _Tombol('Memori baru',
                  ikon: CupertinoIcons.add,
                  utama: true,
                  onTap: () => _form()),
            ),
          ]),
        ),
        Expanded(
          child: _IsiApi(
            key: _kunci,
            muat: () => widget.api.get('/api/ai-memories'),
            bangun: (context, data) {
              final daftar = daftarParitas(data, ['memories', 'ai_memories']);
              if (daftar.isEmpty) {
                return _kosong(context, 'Belum ada memori',
                    'Tambahkan hal yang perlu Elena ingat, misalnya preferensi rombongan atau aturan harga internal.');
              }
              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(18, 10, 18, 120),
                children: [
                  for (final m in daftar)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _Kartu(
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                  teksDari(m, ['content', 'isi', 'text']),
                                  style: _isi(w, 15)),
                              const SizedBox(height: 8),
                              Wrap(spacing: 6, runSpacing: 6, children: [
                                if (teksDari(m, ['category']).isNotEmpty)
                                  _Badge(teksDari(m, ['category']), _azureDeep),
                                if (teksDari(m, ['scope']).isNotEmpty)
                                  _Badge(teksDari(m, ['scope']), _goldText),
                                _Badge(
                                    boolParitas(m['is_active'] ?? true)
                                        ? 'aktif'
                                        : 'nonaktif',
                                    boolParitas(m['is_active'] ?? true)
                                        ? _hijau
                                        : _merah),
                              ]),
                              const SizedBox(height: 10),
                              if(widget.api.admin) Row(children: [
                                Expanded(
                                  child: Row(children: [
                                    Switch(
                                      value: boolParitas(m['is_active'] ?? true),
                                      activeTrackColor: _azure,
                                      onChanged: (_) => _aksi(
                                          () => widget.api.post(
                                              '/api/ai-memories/${angkaDari(m, ['id'])}/toggle',
                                              {}),
                                          'Status memori diubah.'),
                                    ),
                                    Text(
                                        boolParitas(m['is_active'] ?? true)
                                            ? 'Dipakai Elena'
                                            : 'Tidak dipakai',
                                        style: _kecil(w, 13)),
                                  ]),
                                ),
                                IconButton(
                                  tooltip: 'Edit memori',
                                  constraints: const BoxConstraints(
                                      minWidth: 44, minHeight: 44),
                                  onPressed: () => _form(m),
                                  icon: Icon(CupertinoIcons.pencil,
                                      color: w.aksenTeks, size: 20),
                                ),
                                IconButton(
                                  tooltip: 'Hapus memori',
                                  constraints: const BoxConstraints(
                                      minWidth: 44, minHeight: 44),
                                  onPressed: () async {
                                    final ok = await _konfirmasi(
                                        context,
                                        'Hapus memori ini?',
                                        'Elena tidak akan mengingatnya lagi.',
                                        tombol: 'Hapus');
                                    if (!ok || !mounted) return;
                                    await _aksi(
                                        () => widget.api.delete(
                                            '/api/ai-memories/${angkaDari(m, ['id'])}'),
                                        'Memori dihapus.');
                                  },
                                  icon: const Icon(CupertinoIcons.trash,
                                      color: _merah, size: 20),
                                ),
                              ]),
                            ]),
                      ),
                    ),
                ],
              );
            },
          ),
        ),
      ]),
    );
  }
}

// ---------- Harga Vendor ----------
class HargaVendorPage extends StatefulWidget {
  final ParitasApi api;
  const HargaVendorPage({super.key, required this.api});

  @override
  State<HargaVendorPage> createState() => _HargaVendorPageState();
}

class _HargaVendorPageState extends State<HargaVendorPage> {
  final _kunci = GlobalKey<_IsiApiState>();

  Future<void> _bukaForm([Map<String, dynamic>? awal]) async {
    if (!widget.api.admin) return;
    final berubah = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
          builder: (_) => HargaVendorFormPage(api: widget.api, awal: awal)),
    );
    if (berubah == true) _kunci.currentState?.muatUlang();
  }

  Future<void> _lihat(Map<String,dynamic> price) async {
    if (widget.api.admin) { await _bukaForm(price); return; }
    if (!widget.api.owner) return;
    try {
      final data = isiParitas(await widget.api.get('/api/vendor-prices/${angkaDari(price, ['id'])}'));
      if (!mounted || angkaDari(data, ['id']) != angkaDari(price, ['id'])) return;
      await showDialog<void>(context:context,builder:(ctx)=>AlertDialog(
        title:Text(teksDari(data,['name'])),
        content:SingleChildScrollView(child:Column(crossAxisAlignment:CrossAxisAlignment.start,mainAxisSize:MainAxisSize.min,children:[
          Text('${rpParitas(angkaDari(data,['price']))}/${teksDari(data,['unit'])}'),
          for(final e in {'category':'Kategori','destination':'Destinasi','vendor_name':'Vendor',
            'source_note':'Sumber','verified_at':'Terverifikasi','updater_name':'Diperbarui oleh',
            'problem':'Masalah harga'}.entries)
            if(teksDari(data,[e.key]).isNotEmpty)
              Text('${e.value}: ${teksDari(data,[e.key])}'),
          Text(boolParitas(data['is_verified']) ? 'Harga terverifikasi' : 'Harga belum terverifikasi'),
          if(!boolParitas(data['is_active'])) const Text('Nonaktif'),
        ])), actions:[TextButton(onPressed:()=>Navigator.pop(ctx),child:const Text('Tutup'))]));
    } catch(e) { if(mounted) _snack(context,_pesanGalat(e)); }
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    if (!widget.api.admin && !widget.api.owner) return _Layar(
      judul: 'Harga Vendor', child: _kosong(context, 'Akses ditolak', 'Hubungi Admin Manifest.'));
    return _Layar(
      judul: 'Harga Vendor',
      keterangan: widget.api.owner ? 'Owner • lihat saja' : 'Sumber harga paket — cek tanggal verifikasinya',
      child: Column(children: [
        if (widget.api.admin) Padding(
          padding: const EdgeInsets.fromLTRB(18, 8, 18, 4),
          child: Row(children: [
            Expanded(
              child: _Tombol('Harga baru',
                  ikon: CupertinoIcons.add,
                  utama: true,
                  onTap: () => _bukaForm()),
            ),
          ]),
        ),
        Expanded(
          child: _IsiApi(
            key: _kunci,
            muat: () => widget.api.get('/api/vendor-prices'),
            bangun: (context, data) {
              final daftar =
                  daftarParitas(data, ['vendor_prices', 'prices', 'harga']);
              if (daftar.isEmpty) {
                return _kosong(context, 'Belum ada harga vendor',
                    'Tambahkan harga asli dari vendor beserta sumber dan tanggal verifikasinya. Tanpa itu Elena tidak bisa menyusun paket.');
              }
              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(18, 10, 18, 120),
                children: [
                  for (final h in daftar)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _Kartu(
                        onTap: () => _lihat(h),
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(children: [
                                Expanded(
                                    child: Text(
                                        teksDari(h, ['name', 'nama']).isEmpty
                                            ? 'Harga vendor'
                                            : teksDari(h, ['name', 'nama']),
                                        style: _judul(w, 16))),
                                Text(
                                    '${rpParitas(angkaDari(h, ['price', 'harga']))}'
                                    '${teksDari(h, ['unit', 'satuan']).isEmpty ? '' : '/${teksDari(h, ['unit', 'satuan'])}'}',
                                    style: TextStyle(
                                        fontFamily: 'Poppins',
                                        fontSize: 15,
                                        fontWeight: FontWeight.w800,
                                        color: w.aksenTeks)),
                              ]),
                              const SizedBox(height: 6),
                              Text(
                                [
                                  teksDari(h, ['category', 'kategori']),
                                  teksDari(h, ['vendor_name', 'vendor']),
                                  teksDari(h, ['destination', 'tujuan']),
                                ].where((s) => s.isNotEmpty).join(' • '),
                                style: _kecil(w, 13),
                              ),
                              const SizedBox(height: 6),
                              Text(
                                'Sumber: ${teksDari(h, ['source_note', 'source', 'sumber']).isEmpty ? 'belum dicatat' : teksDari(h, ['source_note', 'source', 'sumber'])}'
                                ' • terverifikasi ${tanggalParitas(h['verified_at'] ?? h['source_date'])}',
                                style: _kecil(w, 12.5),
                              ),
                              const SizedBox(height: 8),
                              Wrap(spacing: 6, runSpacing: 6, children: [
                                if (hargaBasiParitas(h))
                                  const _Badge(
                                      'BASI — cek lagi ke vendor', _merah)
                                else
                                  const _Badge('masih segar', _hijau),
                                if (!boolParitas(h['is_active'] ?? true))
                                  const _Badge('nonaktif', _goldText),
                              ]),
                            ]),
                      ),
                    ),
                ],
              );
            },
          ),
        ),
      ]),
    );
  }
}

class HargaVendorFormPage extends StatefulWidget {
  final ParitasApi api;
  final Map<String, dynamic>? awal;
  const HargaVendorFormPage({super.key, required this.api, this.awal});

  @override
  State<HargaVendorFormPage> createState() => _HargaVendorFormPageState();
}

class _HargaVendorFormPageState extends State<HargaVendorFormPage> {
  final _nama = TextEditingController();
  final _kategori = TextEditingController();
  final _tujuan = TextEditingController();
  final _vendor = TextEditingController();
  final _satuan = TextEditingController();
  final _harga = TextEditingController();
  final _sumber = TextEditingController();
  final _terverifikasi = TextEditingController();
  bool _aktif = true;
  bool _sibuk = false;

  int get _id => angkaDari(widget.awal ?? {}, ['id']);
  bool get _edit => _id > 0;

  @override
  void initState() {
    super.initState();
    final h = widget.awal ?? {};
    _nama.text = teksDari(h, ['name', 'nama']);
    _kategori.text = teksDari(h, ['category', 'kategori']);
    _tujuan.text = teksDari(h, ['destination', 'tujuan']);
    _vendor.text = teksDari(h, ['vendor_name', 'vendor']);
    _satuan.text = teksDari(h, ['unit', 'satuan']);
    final harga = angkaDari(h, ['price', 'harga']);
    if (harga > 0) _harga.text = '$harga';
    _sumber.text = teksDari(h, ['source_note', 'source', 'sumber']);
    final tgl = teksDari(h, ['verified_at', 'source_date']);
    _terverifikasi.text =
        tgl.length >= 10 ? tgl.substring(0, 10) : tgl;
    _aktif = boolParitas(h['is_active'] ?? true);
  }

  @override
  void dispose() {
    for (final c in [
      _nama, _kategori, _tujuan, _vendor, _satuan, _harga, _sumber,
      _terverifikasi,
    ]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _simpan() async {
    if (!widget.api.admin) return;
    if (_nama.text.trim().isEmpty || angkaParitas(_harga.text) <= 0) {
      _snack(context, 'Nama dan harga (lebih dari 0) wajib diisi.');
      return;
    }
    if (_sibuk) return;
    setState(() => _sibuk = true);
    final body = <String, dynamic>{
      'name': _nama.text.trim(),
      'category': _kategori.text.trim(),
      'destination': _tujuan.text.trim(),
      'vendor_name': _vendor.text.trim(),
      'unit': _satuan.text.trim(),
      'price': angkaParitas(_harga.text),
      'source_note': _sumber.text.trim(),
      'verified_at': _terverifikasi.text.trim().isEmpty
          ? null
          : _terverifikasi.text.trim(),
      'is_active': _aktif,
    };
    try {
      if (_edit) {
        await widget.api.put('/api/vendor-prices/$_id', body);
      } else {
        await widget.api.post('/api/vendor-prices', body);
      }
      if (!mounted) return;
      _snack(context, _edit ? 'Harga vendor diperbarui.' : 'Harga vendor ditambah.');
      Navigator.pop(context, true);
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _hapus() async {
    final ok = await _konfirmasi(context, 'Hapus harga ini?',
        '"${_nama.text.trim()}" akan dihapus dari daftar harga vendor.',
        tombol: 'Hapus');
    if (!ok || !mounted || _sibuk) return;
    setState(() => _sibuk = true);
    try {
      await widget.api.delete('/api/vendor-prices/$_id');
      if (!mounted) return;
      _snack(context, 'Harga vendor dihapus.');
      Navigator.pop(context, true);
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return _Layar(
      judul: _edit ? 'Edit Harga Vendor' : 'Harga Vendor Baru',
      keterangan: 'Harga asli vendor + sumbernya, jangan dikarang',
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 12, 18, 120),
        children: [
          _Kolom(_nama, 'Nama *', petunjuk: 'mis. Bus pariwisata 51 seat'),
          Row(children: [
            Expanded(child: _Kolom(_kategori, 'Kategori',
                petunjuk: 'transportasi/hotel/tiket…')),
            const SizedBox(width: 10),
            Expanded(child: _Kolom(_tujuan, 'Tujuan')),
          ]),
          _Kolom(_vendor, 'Nama vendor'),
          Row(children: [
            Expanded(
                child: _Kolom(_harga, 'Harga (Rp) *',
                    keyboard: TextInputType.number)),
            const SizedBox(width: 10),
            Expanded(child: _Kolom(_satuan, 'Satuan',
                petunjuk: 'orang/unit/hari…')),
          ]),
          _Kolom(_sumber, 'Sumber harga',
              petunjuk: 'mis. WA vendor 28 Des, pricelist resmi'),
          _Kolom(_terverifikasi, 'Terverifikasi tanggal',
              petunjuk: 'YYYY-MM-DD, mis. 2026-12-28',
              keyboard: TextInputType.datetime),
          Row(children: [
            Switch(
                value: _aktif,
                activeTrackColor: _azure,
                onChanged: (v) => setState(() => _aktif = v)),
            Text(_aktif ? 'Aktif dipakai Elena' : 'Nonaktif',
                style: _isi(w, 14)),
          ]),
          const SizedBox(height: 14),
          _Tombol(_edit ? 'Simpan perubahan' : 'Tambah harga',
              ikon: CupertinoIcons.checkmark_circle_fill,
              utama: true,
              onTap: _sibuk ? null : _simpan),
          if (_edit) ...[
            const SizedBox(height: 10),
            _Tombol('Hapus harga ini',
                ikon: CupertinoIcons.trash_fill,
                bahaya: true,
                onTap: _sibuk ? null : _hapus),
          ],
        ],
      ),
    );
  }
}

// ---------- Pantau Lapangan (kelola / lihat) ----------
List<Map<String, dynamic>> _bagianPantau(
    Map<String, dynamic> akar, List<String> kunci) {
  for (final k in kunci) {
    final v = akar[k];
    if (v is List) return daftarParitas(v);
    if (v is Map && petaParitas(v)['data'] is List) {
      return daftarParitas(v);
    }
  }
  return const [];
}

/// Kontrak server sebenarnya: tiap trip membawa tour_leaders sendiri.
List<Map<String, dynamic>> penugasanPantau(Map<String, dynamic> akar) {
  final hasil = <Map<String, dynamic>>[];
  for (final trip in daftarParitas(akar['trips'])) {
    final tripId = angkaDari(trip, ['id']);
    if (tripId <= 0) continue;
    for (final leader in daftarParitas(trip['tour_leaders'])) {
      final leaderId = angkaDari(leader, ['id']);
      if (leaderId <= 0) continue;
      hasil.add({
        'trip_id': tripId,
        'trip_title': teksDari(trip, ['name']),
        'user_id': leaderId,
        'user_name': teksDari(leader, ['name', 'username']),
      });
    }
  }
  return hasil;
}

String _namaOrang(Map<String, dynamic> p) {
  final n = teksDari(p, ['name', 'nama', 'username']);
  return n.isEmpty ? 'Tanpa nama' : n;
}

class PantauPage extends StatefulWidget {
  final ParitasApi api;
  const PantauPage({super.key, required this.api});

  @override
  State<PantauPage> createState() => _PantauPageState();
}

class _PantauPageState extends State<PantauPage> {
  final _kunci = GlobalKey<_IsiApiState>();
  bool _sibuk = false;

  bool get _kelola => widget.api.pantauKelola;

  Future<void> _aksi(Future<dynamic> Function() jalan, String sukses) async {
    if (_sibuk) return;
    setState(() => _sibuk = true);
    try {
      await jalan();
      if (!mounted) return;
      _snack(context, sukses);
      _kunci.currentState?.muatUlang();
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<Map<String, dynamic>?> _pilih(
      String judul, List<Map<String, dynamic>> opsi,
      String Function(Map<String, dynamic>) label) async {
    if (opsi.isEmpty) {
      _snack(context, 'Belum ada pilihan dari server.');
      return null;
    }
    return showDialog<Map<String, dynamic>>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(judul),
        content: SizedBox(
          width: double.maxFinite,
          child: ListView.builder(
            shrinkWrap: true,
            itemCount: opsi.length,
            itemBuilder: (_, i) => ListTile(
              minTileHeight: 52,
              title: Text(label(opsi[i])),
              onTap: () => Navigator.pop(ctx, opsi[i]),
            ),
          ),
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(ctx),
              child: const Text('Batal')),
        ],
      ),
    );
  }

  Future<void> _tugaskan(List<Map<String, dynamic>> trips,
      List<Map<String, dynamic>> leaders) async {
    final trip = await _pilih('Pilih trip', trips,
        (t) => teksDari(t, ['title', 'name', 'nama', 'destination']));
    if (trip == null || !mounted) return;
    final leader = await _pilih('Pilih tour leader', leaders, _namaOrang);
    if (leader == null || !mounted) return;
    await _aksi(
        () => widget.api.post('/api/pantau/assign', {
              'trip_id': angkaDari(trip, ['id']),
              'user_id': angkaDari(leader, ['id', 'user_id']),
            }),
        '${_namaOrang(leader)} ditugaskan.');
  }

  Future<void> _buatAkun() async {
    final nama = TextEditingController();
    final username = TextEditingController();
    final sandi = TextEditingController();
    final sandiUlang = TextEditingController();
    var role = 'tour_leader';
    final simpan = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlg) => AlertDialog(
          title: const Text('Akun permanen baru'),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              _Kolom(nama, 'Nama tampil *', petunjuk: 'mis. Risman'),
              _Kolom(username, 'Username *',
                  petunjuk: 'tanpa email, mis. Risman'),
              _PilihChip(
                label: 'Role',
                opsi: const [
                  ('tour_leader', 'Tour Leader'),
                  ('owner', 'Owner'),
                ],
                terpilih: role,
                onPilih: (v) => setDlg(() => role = v),
              ),
              _Kolom(sandi, 'Password awal *', sandi: true),
              _Kolom(sandiUlang, 'Ulangi password awal *', sandi: true),
              const Text(
                'Password awal diinput admin dan wajib diganti pemilik akun pada login pertama. Sampaikan langsung ke orangnya, jangan lewat grup.',
                style: TextStyle(fontSize: 12.5),
              ),
            ]),
          ),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(ctx, false),
                child: const Text('Batal')),
            TextButton(
                onPressed: () => Navigator.pop(ctx, true),
                child: const Text('Buat akun')),
          ],
        ),
      ),
    );
    if (simpan != true || !mounted) return;
    if (nama.text.trim().isEmpty ||
        username.text.trim().isEmpty ||
        sandi.text.isEmpty) {
      _snack(context, 'Nama, username, dan password awal wajib diisi.');
      return;
    }
    if (sandi.text != sandiUlang.text) {
      _snack(context, 'Password awal dan ulangannya tidak sama.');
      return;
    }
    await _aksi(
        () => widget.api.post('/api/pantau/accounts', {
              'name': nama.text.trim(),
              'username': username.text.trim(),
              'role': role,
              'password': sandi.text,
              'password_confirmation': sandiUlang.text,
            }),
        'Akun ${username.text.trim()} dibuat. Wajib ganti password saat login pertama.');
  }

  Future<void> _editProfil(Map<String, dynamic> leader) async {
    final nama = TextEditingController(text: teksDari(leader, ['name']));
    final wa = TextEditingController(
        text: teksDari(leader, ['whatsapp', 'wa', 'phone']));
    final pengalaman =
        TextEditingController(text: teksDari(leader, ['experience']));
    final simpan = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Profil ${_namaOrang(leader)}'),
        content: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            _Kolom(nama, 'Nama tampil'),
            _Kolom(wa, 'Nomor WhatsApp',
                keyboard: TextInputType.phone),
            _Kolom(pengalaman, 'Pengalaman', baris: 3),
          ]),
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: const Text('Batal')),
          TextButton(
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Simpan')),
        ],
      ),
    );
    if (simpan != true || !mounted) return;
    await _aksi(
        () => widget.api.post(
            '/api/pantau/profile/${angkaDari(leader, ['id', 'user_id'])}', {
              'name': nama.text.trim(),
              'whatsapp': wa.text.trim(),
              'experience': pengalaman.text.trim(),
            }),
        'Profil ${_namaOrang(leader)} diperbarui.');
  }

  Future<void> _resetPassword(int id, String nama) async {
    final sandi = TextEditingController();
    final ulang = TextEditingController();
    try {
      final simpan = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text('Reset password $nama'),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              const Text('Semua sesi akun ini dicabut. Pemilik wajib mengganti password saat login berikutnya. Sampaikan password baru langsung kepada orangnya.'),
              _Kolom(sandi, 'Password awal baru (min. 8)', sandi: true),
              _Kolom(ulang, 'Ulangi password awal', sandi: true),
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false),
                child: const Text('Batal')),
            TextButton(onPressed: () => Navigator.pop(ctx, true),
                child: const Text('Reset password')),
          ],
        ),
      );
      if (simpan != true || !mounted) return;
      if (sandi.text.length < 8 || sandi.text != ulang.text) {
        _snack(context, 'Password minimal 8 karakter dan harus sama dengan ulangannya.');
        return;
      }
      await _aksi(
          () => widget.api.post('/api/pantau/accounts/$id/reset-password', {
                'password': sandi.text,
                'password_confirmation': ulang.text,
              }),
          'Password awal $nama direset. Pemilik wajib menggantinya saat login berikutnya.');
    } finally {
      sandi.dispose();
      ulang.dispose();
    }
  }

  Future<void> _rapikanAkun(int id, String lama, String baru) async {
    final yakin = await _konfirmasi(context, 'Rapikan username akun?',
        'Username $lama akan menjadi $baru. Sesi dan token akun itu dicabut, termasuk HP ini apabila akun sendiri.',
        tombol: 'Rapikan');
    if (!yakin || !mounted) return;
    await _aksi(
        () => widget.api.post('/api/pantau/accounts/$id/rename', {}),
        'Username dirapikan menjadi $baru.');
  }

  Widget _badgeStatus(String status) {
    final s = status.toLowerCase();
    if (s.contains('sos')) return const _Badge('SOS', _merah);
    if (s == 'nyala' || s == 'online' || s == 'aktif') {
      return const _Badge('nyala', _hijau);
    }
    if (s == 'basi' || s == 'stale') return const _Badge('basi', _goldText);
    return const _Badge('mati', _merah);
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    if (!widget.api.pantauLihat) {
      return _Layar(
        judul: 'Pantau Lapangan',
        child: _kosong(context, 'Tidak ada akses',
            'Layar pengelolaan Pantau hanya untuk Admin, Owner, dan Digital Marketing (lihat saja).'),
      );
    }
    return _Layar(
      judul: 'Pantau Lapangan',
      keterangan: _kelola
          ? 'Status tim, SOS, penugasan & akun lapangan'
          : 'Lihat saja — pengelolaan oleh Admin/Owner',
      child: _IsiApi(
        key: _kunci,
        muat: () => widget.api.get('/api/pantau/data'),
        bangun: (context, data) {
          final akar = isiParitas(data);
          final status = _bagianPantau(
              akar, ['statuses', 'people', 'users', 'status', 'tim']);
          final sos = _bagianPantau(
              akar, ['sos', 'sos_alerts', 'active_sos', 'alerts']);
          final trips = _bagianPantau(akar, ['all_trips', 'trips']);
          final permanen = daftarParitas(akar['permanent_accounts']);
          final me = petaParitas(akar['me']);
          final myId = angkaDari(me, ['id']);
          var leaders = _bagianPantau(
              akar, ['leaders', 'tour_leaders', 'accounts', 'akun']);
          if (leaders.isEmpty) {
            // Cadangan: saring tour leader dari daftar status.
            leaders = [
              for (final s in status)
                if (teksDari(s, ['role']).toLowerCase() == 'tour_leader' ||
                    teksDari(s, ['role_label'])
                        .toLowerCase()
                        .contains('tour leader'))
                  s,
            ];
          }
          final tugas = penugasanPantau(akar);
          final kelola = _kelola && boolParitas(akar['can_manage']);
          return ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(18, 12, 18, 120),
            children: [
              if (!kelola)
                _Kartu(
                  child: Row(children: [
                    const Icon(CupertinoIcons.eye_fill,
                        color: _goldText, size: 20),
                    const SizedBox(width: 10),
                    Expanded(
                        child: Text(
                            'Mode lihat saja. SOS, penugasan, dan akun dikelola Admin/Owner.',
                            style: _isi(w, 13.5))),
                  ]),
                ),
              if (sos.isNotEmpty) ...[
                _judulBagian(context, 'SOS aktif'),
                for (final s in sos)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: _Kartu(
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(children: [
                              const Icon(
                                  CupertinoIcons.exclamationmark_triangle_fill,
                                  color: _merah,
                                  size: 22),
                              const SizedBox(width: 10),
                              Expanded(
                                  child: Text(
                                      teksDari(s, [
                                        'name',
                                        'sender_name',
                                        'username'
                                      ]).isEmpty
                                          ? 'SOS'
                                          : teksDari(s, [
                                              'name',
                                              'sender_name',
                                              'username'
                                            ]),
                                      style: _judul(w, 16))),
                              _Badge(
                                  teksDari(s, ['status']).isEmpty
                                      ? 'aktif'
                                      : teksDari(s, ['status']),
                                  _merah),
                            ]),
                            const SizedBox(height: 6),
                            Text(
                              [
                                teksDari(s, ['message', 'pesan', 'note']),
                                teksDari(s, ['ago', 'created_at']),
                              ].where((t) => t.isNotEmpty).join(' • '),
                              style: _kecil(w, 13),
                            ),
                            if (kelola) ...[
                              const SizedBox(height: 12),
                              Row(children: [
                                Expanded(
                                  child: _Tombol('Tangani (ack)',
                                      ikon: CupertinoIcons.hand_raised_fill,
                                      utama: true,
                                      onTap: _sibuk
                                          ? null
                                          : () => _aksi(
                                              () => widget.api.post(
                                                  '/api/pantau/sos/${angkaDari(s, ['id'])}/ack',
                                                  {}),
                                              'SOS ditandai ditangani.')),
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: _Tombol('Selesai',
                                      ikon:
                                          CupertinoIcons.checkmark_circle_fill,
                                      onTap: _sibuk
                                          ? null
                                          : () => _aksi(
                                              () => widget.api.post(
                                                  '/api/pantau/sos/${angkaDari(s, ['id'])}/resolve',
                                                  {}),
                                              'SOS diselesaikan.')),
                                ),
                              ]),
                            ],
                          ]),
                    ),
                  ),
              ],
              _judulBagian(context, 'Status tim'),
              if (status.isEmpty)
                _Kartu(
                    child: Text('Belum ada status tim dari server.',
                        style: _isi(w)))
              else
                for (final s in status)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: _Kartu(
                      child: Row(children: [
                        Expanded(
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(_namaOrang(s), style: _judul(w, 15)),
                                Text(
                                  [
                                    teksDari(s, ['role_label', 'role']),
                                    teksDari(s, ['trip', 'trip_title']),
                                    teksDari(s, ['ago']),
                                  ].where((t) => t.isNotEmpty).join(' • '),
                                  style: _kecil(w, 12.5),
                                ),
                              ]),
                        ),
                        _badgeStatus(boolParitas(s['sos'])
                            ? 'sos'
                            : teksDari(s, ['state', 'status', 'sharelock_state'])),
                      ]),
                    ),
                  ),
              if (kelola) ...[
                _judulBagian(context, 'Penugasan trip'),
                _Tombol('Tugaskan tour leader',
                    ikon: CupertinoIcons.person_add_solid,
                    utama: true,
                    onTap: _sibuk ? null : () => _tugaskan(trips, leaders)),
                const SizedBox(height: 12),
                if (tugas.isEmpty)
                  _Kartu(
                      child: Text('Belum ada penugasan tercatat.',
                          style: _isi(w)))
                else
                  for (final t in tugas)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 10),
                      child: _Kartu(
                        child: Row(children: [
                          Expanded(
                            child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                      teksDari(t, [
                                        'trip_title',
                                        'trip',
                                        'title'
                                      ]).isEmpty
                                          ? 'Trip #${angkaDari(t, ['trip_id'])}'
                                          : teksDari(t,
                                              ['trip_title', 'trip', 'title']),
                                      style: _judul(w, 15)),
                                  Text(
                                      teksDari(t, [
                                        'user_name',
                                        'leader_name',
                                        'name'
                                      ]).isEmpty
                                          ? 'Leader #${angkaDari(t, ['user_id'])}'
                                          : teksDari(t, [
                                              'user_name',
                                              'leader_name',
                                              'name'
                                            ]),
                                      style: _kecil(w, 13)),
                                ]),
                          ),
                          IconButton(
                            tooltip: 'Lepas penugasan',
                            constraints: const BoxConstraints(
                                minWidth: 44, minHeight: 44),
                            onPressed: _sibuk
                                ? null
                                : () async {
                                    final ok = await _konfirmasi(
                                        context,
                                        'Lepas penugasan?',
                                        'Tour leader dilepas dari trip ini.',
                                        tombol: 'Lepas');
                                    if (!ok || !mounted) return;
                                    await _aksi(
                                        () => widget.api.delete(
                                            '/api/pantau/assign/${angkaDari(t, ['trip_id'])}/${angkaDari(t, ['user_id'])}'),
                                        'Penugasan dilepas.');
                                  },
                            icon: const Icon(CupertinoIcons.trash,
                                color: _merah, size: 20),
                          ),
                        ]),
                      ),
                    ),
                _judulBagian(context, 'Akun & profil lapangan'),
                _Tombol('Buat akun permanen',
                    ikon: CupertinoIcons.person_crop_circle_badge_plus,
                    utama: true,
                    onTap: _sibuk ? null : _buatAkun),
                const SizedBox(height: 12),
                if (leaders.isEmpty)
                  _Kartu(
                      child: Text(
                          'Daftar akun lapangan belum dikirim server.',
                          style: _isi(w)))
                else
                  for (final l in leaders)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 10),
                      child: _Kartu(
                        child: Row(children: [
                          Expanded(
                            child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(_namaOrang(l), style: _judul(w, 15)),
                                  Text(
                                    [
                                      teksDari(l, ['username']),
                                      teksDari(l, ['role_label', 'role']),
                                      teksDari(l, ['whatsapp', 'wa']),
                                    ].where((t) => t.isNotEmpty).join(' • '),
                                    style: _kecil(w, 12.5),
                                  ),
                                ]),
                          ),
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              _Tombol('Profil',
                                  ikon: CupertinoIcons.pencil,
                                  onTap: _sibuk ? null : () => _editProfil(l)),
                              if (angkaDari(l, ['id', 'user_id']) > 0 &&
                                  angkaDari(l, ['id', 'user_id']) != myId)
                                TextButton(
                                  onPressed: _sibuk ? null : () => _resetPassword(
                                      angkaDari(l, ['id', 'user_id']), _namaOrang(l)),
                                  child: const Text('Reset password'),
                                ),
                            ],
                          ),
                        ]),
                      ),
                    ),
                if (permanen.isNotEmpty) ...[
                  _judulBagian(context, 'Akun permanen'),
                  for (final a in permanen)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 10),
                      child: _Kartu(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(teksDari(a, ['name', 'username']), style: _judul(w, 15)),
                            Text(
                              boolParitas(a['exists'])
                                  ? 'Username: ${teksDari(a, ['current_username'])}'
                                  : 'Belum dibuat — gunakan Buat akun permanen di atas.',
                              style: _kecil(w),
                            ),
                            if (boolParitas(a['exists']) &&
                                angkaDari(a, ['user_id']) > 0) ...[
                              if (boolParitas(a['needs_rename']))
                                TextButton(
                                  onPressed: _sibuk ? null : () => _rapikanAkun(
                                      angkaDari(a, ['user_id']),
                                      teksDari(a, ['current_username']),
                                      teksDari(a, ['username'])),
                                  child: const Text('Rapikan username'),
                                ),
                              if (teksDari(a, ['role']) == 'owner' &&
                                  angkaDari(a, ['user_id']) != myId)
                                TextButton(
                                  onPressed: _sibuk ? null : () => _resetPassword(
                                      angkaDari(a, ['user_id']), teksDari(a, ['username'])),
                                  child: const Text('Reset password'),
                                ),
                            ],
                          ],
                        ),
                      ),
                    ),
                ],
              ],
            ],
          );
        },
      ),
    );
  }
}
