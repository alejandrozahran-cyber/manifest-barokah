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

import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

typedef ParitasGet = Future<dynamic> Function(String path);
typedef ParitasKirim = Future<dynamic> Function(
    String path, Map<String, dynamic> body);
typedef ParitasHapus = Future<dynamic> Function(String path);
typedef ParitasBukaLink = Future<bool> Function(String link);

/// Bundel callback API + peran, diteruskan ke semua layar paritas.
class ParitasApi {
  final ParitasGet get;
  final ParitasKirim post;
  final ParitasKirim put;
  final ParitasHapus delete;
  final ParitasBukaLink bukaLink;

  /// Role internal server: operasional | marketing | owner |
  /// tour_leader. Hanya untuk tampilan; server menegakkan akses.
  final String? peran;
  const ParitasApi({
    required this.get,
    required this.post,
    required this.put,
    required this.delete,
    required this.bukaLink,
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
    final p = petaParitas(v);
    if (p['data'] is List) {
      mentah = p['data'];
    } else {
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
    if (mounted) setState(() => _future = widget.muat());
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

int _hargaPerOrang(Map<String, dynamic> p) => angkaDari(p, [
      'price_per_person',
      'harga_per_orang',
      'per_person',
      'total_per_person',
      'selling_price_per_person',
      'price',
      'harga',
    ]);

class PaketPage extends StatefulWidget {
  final ParitasApi api;
  const PaketPage({super.key, required this.api});

  @override
  State<PaketPage> createState() => _PaketPageState();
}

class _PaketPageState extends State<PaketPage> {
  final _kunci = GlobalKey<_IsiApiState>();

  Future<void> _bukaForm([Map<String, dynamic>? awal]) async {
    final berubah = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
          builder: (_) => PaketFormPage(api: widget.api, awal: awal)),
    );
    if (berubah == true) _kunci.currentState?.muatUlang();
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return _Layar(
      judul: 'Paket & Elena',
      keterangan: 'Buat paket dari harga vendor terverifikasi',
      child: Column(children: [
        Padding(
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
        Expanded(
          child: _IsiApi(
            key: _kunci,
            muat: () => widget.api.get('/api/packages'),
            bangun: (context, data) {
              final daftar = daftarParitas(data, ['packages', 'paket']);
              if (daftar.isEmpty) {
                return _kosong(context, 'Belum ada paket',
                    'Buat paket baru, atau minta Elena menyusun draft dari harga vendor yang sudah terverifikasi.');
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
    if (_sibuk) return;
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

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return _Layar(
      judul: 'Detail Paket',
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
                      ],
                    ]),
              ),
              const SizedBox(height: 14),
              Row(children: [
                Expanded(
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
                const SizedBox(width: 10),
                Expanded(
                  child: _Tombol('Teks WA',
                      ikon: CupertinoIcons.chat_bubble_text_fill,
                      onTap: _sibuk ? null : _teksWa),
                ),
              ]),
              const SizedBox(height: 10),
              _Tombol('Tanya Elena soal paket ini',
                  ikon: CupertinoIcons.sparkles,
                  onTap: () => Navigator.push(
                      context,
                      CupertinoPageRoute(
                          builder: (_) => ElenaChatPage(
                              api: widget.api,
                              packageId: widget.id,
                              judulPaket: _judulPaket(p))))),
              _judulBagian(context, 'Item biaya'),
              if (items.isEmpty)
                _Kartu(
                    child: Text(
                        'Belum ada item. Tambahkan lewat Edit dari harga vendor terverifikasi.',
                        style: _isi(w)))
              else
                for (final it in items)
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
                                if (angkaDari(it, ['quantity', 'qty']) > 0)
                                  '${angkaDari(it, ['quantity', 'qty'])} ${teksDari(it, ['unit', 'satuan'])}',
                                if (teksDari(it, ['source_vendor']).isNotEmpty)
                                  'sumber: ${teksDari(it, ['source_vendor'])}',
                                if (teksDari(it, ['source_date']).isNotEmpty)
                                  tanggalParitas(it['source_date']),
                              ].where((s) => s.isNotEmpty).join(' • '),
                              style: _kecil(w),
                            ),
                          ]),
                    ),
                  ),
              const SizedBox(height: 8),
              _Kartu(
                child: ExpansionTile(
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
                ),
              ),
              const SizedBox(height: 14),
              _Kartu(
                child: ExpansionTile(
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
                ),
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
  final kategori = TextEditingController();
  final satuan = TextEditingController();
  final harga = TextEditingController();
  final jumlah = TextEditingController(text: '1');
  void buang() {
    nama.dispose();
    kategori.dispose();
    satuan.dispose();
    harga.dispose();
    jumlah.dispose();
  }
}

class PaketFormPage extends StatefulWidget {
  final ParitasApi api;

  /// Data awal: paket tersimpan (edit, ada id) atau draft Elena.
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
  final _hari = TextEditingController();
  final _malam = TextEditingController();
  final _termasuk = TextEditingController();
  final _tidakTermasuk = TextEditingController();
  final _itinerary = TextEditingController();
  final _catatan = TextEditingController();
  final _items = <_BarisItem>[];
  String _status = 'draft';
  bool _sibuk = false;

  int get _id => angkaDari(widget.awal ?? {}, ['id']);
  bool get _edit => _id > 0;

  @override
  void initState() {
    super.initState();
    final p = widget.awal ?? {};
    _judulCtrl.text = teksDari(p, ['title', 'name', 'judul']);
    _tujuan.text = teksDari(p, ['destination', 'tujuan']);
    _kota.text = teksDari(p, ['departure_city', 'kota_berangkat']);
    _pelanggan.text = teksDari(p, ['customer_name', 'pelanggan']);
    _durasi.text = teksDari(p, ['duration_text', 'durasi']);
    if (angkaDari(p, ['participants', 'peserta']) > 0) {
      _peserta.text = '${angkaDari(p, ['participants', 'peserta'])}';
    }
    if (angkaDari(p, ['days', 'hari']) > 0) {
      _hari.text = '${angkaDari(p, ['days', 'hari'])}';
    }
    if (angkaDari(p, ['nights', 'malam']) > 0) {
      _malam.text = '${angkaDari(p, ['nights', 'malam'])}';
    }
    _termasuk.text = teksDari(p, ['includes']);
    _tidakTermasuk.text = teksDari(p, ['excludes']);
    _itinerary.text = teksDari(p, ['itinerary']);
    _catatan.text = teksDari(p, ['notes']);
    final status = teksDari(p, ['status']).toLowerCase();
    if (status.isNotEmpty) _status = status;
    for (final it in daftarParitas(p['items'] ?? p['package_items'])) {
      final baris = _BarisItem();
      baris.nama.text = teksDari(it, ['name', 'nama']);
      baris.kategori.text = teksDari(it, ['category', 'kategori']);
      baris.satuan.text = teksDari(it, ['unit', 'satuan']);
      final harga = angkaDari(it, ['unit_price', 'price', 'harga']);
      if (harga > 0) baris.harga.text = '$harga';
      final jumlah = angkaDari(it, ['quantity', 'qty', 'jumlah']);
      if (jumlah > 0) baris.jumlah.text = '$jumlah';
      _items.add(baris);
    }
  }

  @override
  void dispose() {
    for (final c in [
      _judulCtrl, _tujuan, _kota, _pelanggan, _durasi, _peserta, _hari,
      _malam, _termasuk, _tidakTermasuk, _itinerary, _catatan,
    ]) {
      c.dispose();
    }
    for (final i in _items) {
      i.buang();
    }
    super.dispose();
  }

  Future<void> _simpan() async {
    if (_judulCtrl.text.trim().isEmpty) {
      _snack(context, 'Judul paket wajib diisi.');
      return;
    }
    if (_sibuk) return;
    setState(() => _sibuk = true);
    final body = <String, dynamic>{
      'title': _judulCtrl.text.trim(),
      'destination': _tujuan.text.trim(),
      'departure_city': _kota.text.trim(),
      'customer_name': _pelanggan.text.trim(),
      'duration_text': _durasi.text.trim(),
      'participants': angkaParitas(_peserta.text),
      'days': angkaParitas(_hari.text),
      'nights': angkaParitas(_malam.text),
      'status': _status,
      'includes': _termasuk.text.trim(),
      'excludes': _tidakTermasuk.text.trim(),
      'itinerary': _itinerary.text.trim(),
      'notes': _catatan.text.trim(),
      'items': [
        for (final i in _items)
          if (i.nama.text.trim().isNotEmpty)
            {
              'name': i.nama.text.trim(),
              'category': i.kategori.text.trim(),
              'unit': i.satuan.text.trim(),
              'unit_price': angkaParitas(i.harga.text),
              'quantity': angkaParitas(i.jumlah.text),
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
    return _Layar(
      judul: _edit ? 'Edit Paket' : 'Paket Baru',
      keterangan: 'Total harga dihitung ulang di server',
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 12, 18, 120),
        children: [
          _Kolom(_judulCtrl, 'Judul paket *',
              petunjuk: 'mis. Open Trip Dufan — 17 Jan 2027'),
          _Kolom(_tujuan, 'Tujuan', petunjuk: 'mis. Pangalengan, Bandung'),
          Row(children: [
            Expanded(child: _Kolom(_durasi, 'Durasi', petunjuk: '2H1M')),
            const SizedBox(width: 10),
            Expanded(
                child: _Kolom(_peserta, 'Peserta',
                    keyboard: TextInputType.number)),
          ]),
          Row(children: [
            Expanded(
                child:
                    _Kolom(_hari, 'Hari', keyboard: TextInputType.number)),
            const SizedBox(width: 10),
            Expanded(
                child:
                    _Kolom(_malam, 'Malam', keyboard: TextInputType.number)),
          ]),
          _PilihChip(
            label: 'Status',
            opsi: const [
              ('draft', 'Draft'),
              ('sent', 'Terkirim'),
              ('confirmed', 'Terkonfirmasi'),
            ],
            terpilih: _status,
            onPilih: (v) => setState(() => _status = v),
          ),
          _judulBagian(context, 'Item biaya'),
          Text(
              'Isi dari Harga Vendor yang terverifikasi. Harga basi/tidak ada sumbernya jangan dipakai untuk penawaran.',
              style: _kecil(w, 13)),
          const SizedBox(height: 10),
          for (var idx = 0; idx < _items.length; idx++)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: _Kartu(
                child: Column(children: [
                  Row(children: [
                    Expanded(
                        child: Text('Item ${idx + 1}', style: _judul(w, 15))),
                    IconButton(
                      tooltip: 'Hapus item',
                      constraints:
                          const BoxConstraints(minWidth: 44, minHeight: 44),
                      onPressed: () => setState(() {
                        _items[idx].buang();
                        _items.removeAt(idx);
                      }),
                      icon: const Icon(CupertinoIcons.trash,
                          color: _merah, size: 20),
                    ),
                  ]),
                  _Kolom(_items[idx].nama, 'Nama item',
                      petunjuk: 'mis. Bus pariwisata 51 seat'),
                  Row(children: [
                    Expanded(child: _Kolom(_items[idx].kategori, 'Kategori')),
                    const SizedBox(width: 10),
                    Expanded(child: _Kolom(_items[idx].satuan, 'Satuan')),
                  ]),
                  Row(children: [
                    Expanded(
                        child: _Kolom(_items[idx].harga, 'Harga satuan (Rp)',
                            keyboard: TextInputType.number)),
                    const SizedBox(width: 10),
                    Expanded(
                        child: _Kolom(_items[idx].jumlah, 'Jumlah',
                            keyboard: TextInputType.number)),
                  ]),
                ]),
              ),
            ),
          _Tombol('Tambah item',
              ikon: CupertinoIcons.add,
              onTap: () => setState(() => _items.add(_BarisItem()))),
          const SizedBox(height: 8),
          _Kartu(
            child: ExpansionTile(
              tilePadding: EdgeInsets.zero,
              childrenPadding: const EdgeInsets.only(bottom: 8),
              title: Text('Detail lain (opsional)', style: _judul(w, 15)),
              children: [
                _Kolom(_kota, 'Kota berangkat'),
                _Kolom(_pelanggan, 'Nama pelanggan / rombongan'),
                _Kolom(_termasuk, 'Termasuk', baris: 4),
                _Kolom(_tidakTermasuk, 'Tidak termasuk', baris: 4),
                _Kolom(_itinerary, 'Itinerary', baris: 5),
                _Kolom(_catatan, 'Catatan', baris: 3),
              ],
            ),
          ),
          const SizedBox(height: 16),
          _Tombol(_edit ? 'Simpan perubahan' : 'Buat paket',
              ikon: CupertinoIcons.checkmark_circle_fill,
              utama: true,
              onTap: _sibuk ? null : _simpan),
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
    return _Layar(
      judul: 'Memori Elena',
      keterangan: 'Yang Elena ingat saat menyusun paket',
      child: Column(children: [
        Padding(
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
                              Row(children: [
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
    final berubah = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
          builder: (_) => HargaVendorFormPage(api: widget.api, awal: awal)),
    );
    if (berubah == true) _kunci.currentState?.muatUlang();
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return _Layar(
      judul: 'Harga Vendor',
      keterangan: 'Sumber harga paket — cek tanggal verifikasinya',
      child: Column(children: [
        Padding(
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
                        onTap: () => _bukaForm(h),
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

// ---------- Buku Panduan ----------
Map<String, dynamic> _kontenPanduan(Map<String, dynamic> g) {
  final c = g['content'];
  if (c is Map) return petaParitas(c);
  return g;
}

class BukuPanduanPage extends StatefulWidget {
  final ParitasApi api;
  const BukuPanduanPage({super.key, required this.api});

  @override
  State<BukuPanduanPage> createState() => _BukuPanduanPageState();
}

class _BukuPanduanPageState extends State<BukuPanduanPage> {
  final _kunci = GlobalKey<_IsiApiState>();

  Future<void> _bukaForm([Map<String, dynamic>? awal]) async {
    final berubah = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
          builder: (_) =>
              BukuPanduanFormPage(api: widget.api, awal: awal)),
    );
    if (berubah == true) _kunci.currentState?.muatUlang();
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    return _Layar(
      judul: 'Buku Panduan',
      keterangan: 'Panduan trip peserta: edit, cetak, DOCX',
      child: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(18, 8, 18, 4),
          child: Row(children: [
            Expanded(
              child: _Tombol('Panduan baru',
                  ikon: CupertinoIcons.add,
                  utama: true,
                  onTap: () => _bukaForm()),
            ),
          ]),
        ),
        Expanded(
          child: _IsiApi(
            key: _kunci,
            muat: () => widget.api.get('/api/guidebooks'),
            bangun: (context, data) {
              final daftar = daftarParitas(data, ['guidebooks', 'panduan']);
              if (daftar.isEmpty) {
                return _kosong(context, 'Belum ada buku panduan',
                    'Buat panduan baru untuk rombongan berikutnya.');
              }
              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(18, 10, 18, 120),
                children: [
                  for (final g in daftar)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _Kartu(
                        onTap: () => _bukaForm(g),
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                  teksDari(g, ['title', 'judul']).isEmpty
                                      ? 'Buku panduan'
                                      : teksDari(g, ['title', 'judul']),
                                  style: _judul(w, 16)),
                              const SizedBox(height: 5),
                              Text(
                                [
                                  teksDari(_kontenPanduan(g),
                                      ['destination', 'cover_subtitle']),
                                  teksDari(_kontenPanduan(g), ['date_text']),
                                ].where((s) => s.isNotEmpty).join(' • '),
                                style: _kecil(w, 13),
                              ),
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

class BukuPanduanFormPage extends StatefulWidget {
  final ParitasApi api;
  final Map<String, dynamic>? awal;
  const BukuPanduanFormPage({super.key, required this.api, this.awal});

  @override
  State<BukuPanduanFormPage> createState() => _BukuPanduanFormPageState();
}

class _BukuPanduanFormPageState extends State<BukuPanduanFormPage> {
  final _judulCtrl = TextEditingController();
  final _sampulJudul = TextEditingController();
  final _sampulSub = TextEditingController();
  final _tujuan = TextEditingController();
  final _tanggal = TextEditingController();
  final _crew = TextEditingController();
  final _itinerary = TextEditingController();
  final _bus = TextEditingController();
  final _hotel = TextEditingController();
  final _totalKursi = TextEditingController();
  final _kursiAwal = TextEditingController();
  final _fasilitasBus = TextEditingController();
  final _kamar = TextEditingController();
  bool _sibuk = false;

  int get _id => angkaDari(widget.awal ?? {}, ['id']);
  bool get _edit => _id > 0;

  @override
  void initState() {
    super.initState();
    final g = widget.awal ?? {};
    final c = _kontenPanduan(g);
    _judulCtrl.text = teksDari(g, ['title', 'judul']);
    _sampulJudul.text = teksDari(c, ['cover_title']);
    _sampulSub.text = teksDari(c, ['cover_subtitle']);
    _tujuan.text = teksDari(c, ['destination']);
    _tanggal.text = teksDari(c, ['date_text']);
    _crew.text = teksDari(c, ['crew']);
    _itinerary.text = teksDari(c, ['itinerary']);
    _bus.text = teksDari(c, ['bus_name']);
    _hotel.text = teksDari(c, ['hotel_name']);
    _totalKursi.text = teksDari(c, ['total_seats']);
    _kursiAwal.text = teksDari(c, ['seat_start']);
    _fasilitasBus.text = teksDari(c, ['bus_facilities']);
    _kamar.text = teksDari(c, ['rooms']);
  }

  @override
  void dispose() {
    for (final c in [
      _judulCtrl, _sampulJudul, _sampulSub, _tujuan, _tanggal, _crew,
      _itinerary, _bus, _hotel, _totalKursi, _kursiAwal, _fasilitasBus,
      _kamar,
    ]) {
      c.dispose();
    }
    super.dispose();
  }

  Map<String, dynamic> get _body => {
        'title': _judulCtrl.text.trim(),
        'content': {
          'cover_title': _sampulJudul.text.trim(),
          'cover_subtitle': _sampulSub.text.trim(),
          'destination': _tujuan.text.trim(),
          'date_text': _tanggal.text.trim(),
          'crew': _crew.text.trim(),
          'itinerary': _itinerary.text.trim(),
          'bus_name': _bus.text.trim(),
          'hotel_name': _hotel.text.trim(),
          'total_seats': _totalKursi.text.trim(),
          'seat_start': _kursiAwal.text.trim(),
          'bus_facilities': _fasilitasBus.text.trim(),
          'rooms': _kamar.text.trim(),
        },
      };

  Future<void> _simpan() async {
    if (_judulCtrl.text.trim().isEmpty) {
      _snack(context, 'Judul buku panduan wajib diisi.');
      return;
    }
    if (_sibuk) return;
    setState(() => _sibuk = true);
    try {
      if (_edit) {
        await widget.api.put('/api/guidebooks/$_id', _body);
      } else {
        await widget.api.post('/api/guidebooks', _body);
      }
      if (!mounted) return;
      _snack(context, _edit ? 'Buku panduan diperbarui.' : 'Buku panduan dibuat.');
      Navigator.pop(context, true);
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  /// Cetak/DOCX: minta URL ke API dulu; URL yang dikembalikan
  /// server dibuka lewat allowlist main.dart. Bila server tidak
  /// memberi URL, buka alamat API-nya langsung (host yang sama,
  /// tetap lewat allowlist) — browser mungkin meminta login web.
  Future<void> _bukaBerkas(String jenis) async {
    if (_sibuk) return;
    setState(() => _sibuk = true);
    try {
      var link = '';
      try {
        final hasil = await widget.api.get('/api/guidebooks/$_id/$jenis');
        final p = isiParitas(hasil);
        link = hasil is String
            ? hasil.trim()
            : teksDari(p, ['url', 'link', 'download_url', '${jenis}_url']);
      } catch (_) {
        link = '';
      }
      if (link.isEmpty) {
        link = 'https://manifest.barokahevent.com/buku-panduan/$_id/' +
            (jenis == 'print' ? 'cetak' : 'docx');
      }
      final ok = await widget.api.bukaLink(link);
      if (!ok && mounted) {
        _snack(context,
            'Link ${jenis == 'print' ? 'cetak' : 'DOCX'} tidak diizinkan atau gagal dibuka. Coba dari web Manifest.');
      }
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _hapus() async {
    final ok = await _konfirmasi(context, 'Hapus buku panduan ini?',
        '"${_judulCtrl.text.trim()}" akan dihapus.', tombol: 'Hapus');
    if (!ok || !mounted || _sibuk) return;
    setState(() => _sibuk = true);
    try {
      await widget.api.delete('/api/guidebooks/$_id');
      if (!mounted) return;
      _snack(context, 'Buku panduan dihapus.');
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
      judul: _edit ? 'Buku Panduan' : 'Panduan Baru',
      keterangan: 'Halaman tetap (About, doa, tata tertib) terkunci',
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 12, 18, 120),
        children: [
          if (_edit) ...[
            Row(children: [
              Expanded(
                child: _Tombol('Cetak / PDF',
                    ikon: CupertinoIcons.printer_fill,
                    utama: true,
                    onTap: _sibuk ? null : () => _bukaBerkas('print')),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _Tombol('Unduh DOCX',
                    ikon: CupertinoIcons.doc_fill,
                    onTap: _sibuk ? null : () => _bukaBerkas('docx')),
              ),
            ]),
            const SizedBox(height: 16),
          ],
          _Kolom(_judulCtrl, 'Judul panduan *',
              petunjuk: 'mis. Panduan SDN Suryakencana — Pangalengan'),
          _Kolom(_sampulSub, 'Nama rombongan (sampul)'),
          Row(children: [
            Expanded(child: _Kolom(_tujuan, 'Tujuan')),
            const SizedBox(width: 10),
            Expanded(child: _Kolom(_tanggal, 'Tanggal (teks)',
                petunjuk: 'Senin, 28 Desember 2026')),
          ]),
          _Kolom(_crew, 'Crew (satu baris per orang)', baris: 3,
              petunjuk: 'Nama | 08xx-xxxx-xxxx | TOUR GUIDE'),
          _Kolom(_itinerary, 'Itinerary (satu baris per agenda)', baris: 6,
              petunjuk: '03.00 – 03.30 | Check In Peserta | Titik Kumpul'),
          Row(children: [
            Expanded(child: _Kolom(_bus, 'Nama bus')),
            const SizedBox(width: 10),
            Expanded(child: _Kolom(_hotel, 'Nama hotel')),
          ]),
          _Kartu(
            child: ExpansionTile(
              tilePadding: EdgeInsets.zero,
              childrenPadding: const EdgeInsets.only(bottom: 8),
              title: Text('Lanjutan: kursi, fasilitas, kamar',
                  style: _judul(w, 15)),
              children: [
                _Kolom(_sampulJudul, 'Judul sampul', baris: 2),
                Row(children: [
                  Expanded(
                      child: _Kolom(_totalKursi, 'Total kursi',
                          keyboard: TextInputType.number)),
                  const SizedBox(width: 10),
                  Expanded(
                      child: _Kolom(_kursiAwal, 'Nomor kursi awal',
                          keyboard: TextInputType.number)),
                ]),
                _Kolom(_fasilitasBus, 'Fasilitas bus (satu per baris)',
                    baris: 4),
                _Kolom(_kamar, 'Pembagian kamar', baris: 4),
              ],
            ),
          ),
          const SizedBox(height: 16),
          _Tombol(_edit ? 'Simpan perubahan' : 'Buat panduan',
              ikon: CupertinoIcons.checkmark_circle_fill,
              utama: true,
              onTap: _sibuk ? null : _simpan),
          if (_edit) ...[
            const SizedBox(height: 10),
            _Tombol('Hapus panduan ini',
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
          final trips = _bagianPantau(akar, ['trips', 'trip']);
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
          final tugas = _bagianPantau(
              akar, ['assignments', 'penugasan', 'assigned']);
          return ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(18, 12, 18, 120),
            children: [
              if (!_kelola)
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
                            if (_kelola) ...[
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
                        _badgeStatus(teksDari(
                            s, ['state', 'status', 'sharelock_state'])),
                      ]),
                    ),
                  ),
              if (_kelola) ...[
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
                          _Tombol('Profil',
                              ikon: CupertinoIcons.pencil,
                              onTap: _sibuk ? null : () => _editProfil(l)),
                        ]),
                      ),
                    ),
              ],
            ],
          );
        },
      ),
    );
  }
}
