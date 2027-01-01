import 'dart:math';
import 'dart:typed_data';

import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'kalkulator_glass.dart';

// Laporan pengeluaran trip tour leader — HANYA mencatat
// pengeluaran saat trip: kepala laporan tanggal + trip apa,
// lalu baris pengeluaran TANPA kategori: keterangan bebas
// (mis. "parkir bus", "tol"), nominal, foto bukti opsional. Tanpa narasi kegiatan, tanpa penugasan
// admin. Tour leader membuat/mengubah/menghapus laporannya
// sendiri; Owner/Admin/marketing melihat semua (marketing
// read-only, ditegakkan server + can_edit/can_create).
// Akses API lewat callback dari main.dart (ApiClient,
// token + host terkunci tetap di sana).

typedef LaporanGet = Future<dynamic> Function(String path);
typedef LaporanPost = Future<dynamic> Function(
    String path, Map<String, dynamic> body);
typedef LaporanPut = Future<dynamic> Function(
    String path, Map<String, dynamic> body);
typedef LaporanDelete = Future<dynamic> Function(String path);
typedef LaporanAmbilFoto = Future<XFile?> Function(ImageSource sumber);
typedef LaporanUnduhFoto = Future<Uint8List> Function(String path);

Future<XFile?> _kameraStruk(ImageSource sumber) => ImagePicker().pickImage(
      source: sumber,
      preferredCameraDevice: CameraDevice.rear,
      imageQuality: 82,
      maxWidth: 1800,
      maxHeight: 1800,
    );
typedef LaporanUpload = Future<dynamic> Function(
  String path, {
  required Map<String, String> fields,
  required String fileField,
  required Uint8List fileBytes,
  required String filename,
});

// One key per form instance, including retries after timeouts. The
// server compares the full payload, including receipt bytes, and never
// executes an ambiguous retry twice with this key.
String _kunciKirimLaporan() {
  final random = Random.secure();
  final value = List.generate(
      16, (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
  return 'tl-$value';
}

/// Only whole, unambiguous Indonesian rupiah amounts; matches Rupiah.php.
int? parseNominalTl(String value) {
  final text = value.trim().replaceFirst(
      RegExp(r'^Rp\.?\s*', caseSensitive: false), '');
  final match = RegExp(r'^(\d{1,3}(?:\.\d{3})+|\d+)(?:,0{1,2})?$')
      .firstMatch(text);
  if (match == null || match.end != text.length) return null;
  final nominal = int.tryParse(match.group(1)!.replaceAll('.', ''));
  return nominal != null && nominal > 0 && nominal <= 1000000000
      ? nominal
      : null;
}

typedef LaporanPenolakanPasti = bool Function(Object error);

/// Durable opaque request keys only; no receipt, description, or token.
class JurnalKirimTl {
  final int? akunId;
  final bool _lokal;
  final _memori = <String, String>{};
  late final _prefs = SharedPreferencesAsync();

  JurnalKirimTl(this.akunId) : _lokal = false;
  JurnalKirimTl.memori() : akunId = null, _lokal = true;

  String _nama(String scope) {
    if (akunId == null || akunId! <= 0) {
      throw StateError('Akun belum terverifikasi.');
    }
    return 'tl_pending_v1.$akunId.$scope';
  }

  Future<String?> _bacaMentah(String scope) async =>
      _lokal ? _memori[scope] : _prefs.getString(_nama(scope));

  Future<String?> baca(String scope) async =>
      (await _bacaMentah(scope))?.split('|').first;

  Future<bool> cukupLama(String scope) async {
    final bagian = (await _bacaMentah(scope))?.split('|');
    final timestamp = bagian?.length == 2
        ? int.tryParse(bagian![1]) : null;
    return timestamp != null &&
        DateTime.now().millisecondsSinceEpoch - timestamp >= 600000;
  }

  Future<void> simpan(String scope, String key) async {
    final previous = await baca(scope);
    if (previous != null && previous != key) {
      throw StateError('Kiriman lain belum diperiksa.');
    }
    final record = '$key|${DateTime.now().millisecondsSinceEpoch}';
    if (_lokal) {
      _memori[scope] = record;
    } else {
      await _prefs.setString(_nama(scope), record);
    }
  }

  Future<void> hapus(String scope) async {
    if (_lokal) {
      _memori.remove(scope);
    } else {
      await _prefs.remove(_nama(scope));
    }
  }
}

String _scopePengeluaran(int id) => 'expense.$id';

/// Check the exact previous request, never infer duplicates from equal values.
/// A missing server record is NOT proof that a mutation never happened.
Future<bool> _bolehBukaForm(BuildContext context, JurnalKirimTl jurnal,
    LaporanGet get, String scope, {int? reportId, required Future<void> Function() refresh}) async {
  try {
    final key = await jurnal.baca(scope);
    if (key == null) return true;
    final query = Uri(queryParameters: {
      'key': key,
      'operation': reportId == null ? 'report' : 'expense',
      if (reportId != null) 'report_id': '$reportId',
    }).query;
    final response = await get('/api/tour-leader-reports/submission-status?$query');
    final data = response is Map ? response['data'] : null;
    final status = data is Map ? data['status'] : null;
    if (!context.mounted) return false;
    if (status == 'completed') {
      await jurnal.hapus(scope);
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('Kiriman sebelumnya sudah tercatat. Daftar diperbarui.')));
      }
      return false;
    }
    final missing = status == 'missing' && await jurnal.cukupLama(scope);
    await refresh();
    if (!context.mounted) return false;
    final lanjut = await showCupertinoDialog<bool>(
      context: context,
      builder: (ctx) => CupertinoAlertDialog(
        title: const Text('Periksa kiriman sebelumnya'),
        content: Text(missing
            ? 'Server tidak menemukan status kiriman lama. Ini bukan jaminan data belum tersimpan. Kembali dan periksa daftar terlebih dahulu. Mulai kiriman baru hanya jika Anda yakin transaksi sebelumnya belum tercatat.'
            : 'Status kiriman sebelumnya belum pasti. Jangan kirim ulang dengan kunci baru. Periksa kembali beberapa menit lagi atau hubungi Admin.'),
        actions: [
          CupertinoDialogAction(
              onPressed: () => Navigator.pop(ctx, false),
              child: const Text('Kembali dan periksa')),
          if (missing)
            CupertinoDialogAction(
                isDestructiveAction: true,
                onPressed: () => Navigator.pop(ctx, true),
                child: const Text('Saya sudah periksa, mulai baru')),
        ],
      ),
    );
    if (missing && lanjut == true) {
      await jurnal.hapus(scope);
      return context.mounted;
    }
  } catch (_) {
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
          content: Text('Status kiriman belum bisa diperiksa. Coba lagi saat online.')));
    }
  }
  return false;
}

const _azure = Color(0xFF00AAFF);
const _ink = Color(0xFF12242E);
const _inkSoft = Color(0xFF5B7180);
const _line = Color(0xFFDCE7EF);
const _merah = Color(0xFFE53935);

String _rp(dynamic v) {
  final n = v is num ? v.round() : int.tryParse('$v') ?? 0;
  final teks = n.abs().toString();
  final buf = StringBuffer(n < 0 ? '-Rp' : 'Rp');
  for (var i = 0; i < teks.length; i++) {
    if (i > 0 && (teks.length - i) % 3 == 0) buf.write('.');
    buf.write(teks[i]);
  }
  return buf.toString();
}

String _tanggalTeks(String iso) {
  final d = DateTime.tryParse(iso);
  if (d == null) return iso;
  const bulan = [
    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
  ];
  return '${d.day} ${bulan[d.month - 1]} ${d.year}';
}

String _isoTanggal(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-'
    '${d.month.toString().padLeft(2, '0')}-'
    '${d.day.toString().padLeft(2, '0')}';

class LaporanTlPage extends StatefulWidget {
  final LaporanGet get;
  final LaporanPost post;
  final LaporanPut put;
  final LaporanDelete delete;
  final LaporanUpload upload;
  final LaporanAmbilFoto ambilFoto;
  final LaporanUnduhFoto unduhFoto;
  final bool dariTab;
  final String? tripAwal, tanggalAwal;
  final int? reportIdAwal;
  final JurnalKirimTl? jurnal;
  final LaporanPenolakanPasti? penolakanPasti;

  const LaporanTlPage({
    super.key,
    required this.get,
    required this.post,
    required this.put,
    required this.delete,
    required this.upload,
    this.ambilFoto = _kameraStruk,
    required this.unduhFoto,
    this.dariTab = false,
    this.tripAwal, this.tanggalAwal, this.reportIdAwal,
    this.jurnal,
    this.penolakanPasti,
  });

  @override
  State<LaporanTlPage> createState() => _LaporanTlPageState();
}

class _LaporanTlPageState extends State<LaporanTlPage> {
  late final _jurnal = widget.jurnal ?? JurnalKirimTl.memori();
  bool _membukaForm = false;
  bool _memuat = true;
  String? _error;
  List<Map<String, dynamic>> _laporan = const [];
  List<Map<String, dynamic>> _lama = const [];
  List<Map<String, dynamic>> _saranTrip = const [];
  bool _bisaBuat = false;
  final _cari = TextEditingController();
  DateTime? _dari;
  DateTime? _sampai;

  @override
  void initState() {
    super.initState();
    _muat().then((_) {
      if (!mounted) return;
      if (widget.reportIdAwal != null) {
        _bukaDetail({'id': widget.reportIdAwal});
      } else if (widget.tripAwal != null && _bisaBuat) {
        _buatLaporan();
      }
    });
  }

  @override
  void dispose() {
    _cari.dispose();
    super.dispose();
  }

  String get _query {
    final params = <String, String>{
      if (_dari != null) 'date_from': _isoTanggal(_dari!),
      if (_sampai != null) 'date_to': _isoTanggal(_sampai!),
      if (_cari.text.trim().isNotEmpty) 'q': _cari.text.trim(),
    };
    if (params.isEmpty) return '';
    return '?${Uri(queryParameters: params).query}';
  }

  Future<void> _muat() async {
    setState(() {
      _memuat = true;
      _error = null;
    });
    try {
      final r = await widget.get('/api/tour-leader-reports$_query');
      final map = r is Map ? Map<String, dynamic>.from(r) : const {};
      List<Map<String, dynamic>> daftar(dynamic v) => [
            if (v is List)
              for (final item in v)
                if (item is Map) Map<String, dynamic>.from(item),
          ];
      if (!mounted) return;
      setState(() {
        _laporan = daftar(map['data']);
        _lama = daftar(map['legacy_expenses']);
        _saranTrip = daftar(map['trip_suggestions']);
        _bisaBuat = map['can_create'] == true;
        _memuat = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuat = false;
        _error = 'Laporan gagal dimuat: $e';
      });
    }
  }

  Future<void> _pilihTanggal(bool dari) async {
    final awal = (dari ? _dari : _sampai) ?? DateTime.now();
    final hasil = await showDatePicker(
      context: context,
      initialDate: awal,
      firstDate: DateTime(2024),
      lastDate: DateTime(2030),
    );
    if (hasil == null) return;
    setState(() => dari ? _dari = hasil : _sampai = hasil);
    _muat();
  }

  Future<void> _buatLaporan() async {
    if (_membukaForm) return;
    _membukaForm = true;
    try {
      if (!await _bolehBukaForm(context, _jurnal, widget.get, 'report', refresh: _muat)) {
        if (mounted) await _muat();
        return;
      }
      if (!mounted) return;
      await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
        builder: (_) => _FormLaporanPage(
          post: widget.post,
          put: widget.put,
          saranTrip: _saranTrip,
          tripAwal: widget.tripAwal, tanggalAwal: widget.tanggalAwal,
          jurnal: _jurnal,
          penolakanPasti: widget.penolakanPasti,
        ),
      ),
    );
    if (mounted) await _muat();
    } finally {
      _membukaForm = false;
    }
  }

  Future<void> _bukaDetail(Map<String, dynamic> laporan) async {
    await Navigator.push<void>(
      context,
      CupertinoPageRoute(
        builder: (_) => _DetailLaporanPage(
          id: (laporan['id'] as num).toInt(),
          get: widget.get,
          post: widget.post,
          put: widget.put,
          delete: widget.delete,
          upload: widget.upload,
          ambilFoto: widget.ambilFoto,
          unduhFoto: widget.unduhFoto,
          saranTrip: _saranTrip,
          jurnal: _jurnal,
          penolakanPasti: widget.penolakanPasti,
        ),
      ),
    );
    _muat();
  }

  @override
  Widget build(BuildContext context) {
    final isi = RefreshIndicator(
      onRefresh: _muat,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.fromLTRB(16, 14, 16, widget.dariTab ? 120 : 32),
        children: [
          Row(children: [
            const Expanded(
              child: Text('Laporan Pengeluaran Trip',
                  style: TextStyle(
                      fontSize: 24,
                      fontWeight: FontWeight.w800,
                      color: _ink)),
            ),
            GestureDetector(
              onTap: () => bukaKalkulatorGlass(context),
              child: Container(
                padding: const EdgeInsets.symmetric(
                    horizontal: 15, vertical: 10),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(999),
                  border: Border.all(color: _line),
                ),
                child: const Text('🧮 Kalkulator',
                    style: TextStyle(
                        fontSize: 13.5,
                        fontWeight: FontWeight.w800,
                        color: _ink)),
              ),
            ),
          ]),
          const SizedBox(height: 4),
          Text(
            _bisaBuat
                ? 'Catat pengeluaran saat trip: tanggal, trip apa, lalu '
                    'pengeluaran + foto struk. Total otomatis.'
                : 'Pengeluaran trip semua tour leader per tanggal/trip/orang.',
            style: const TextStyle(fontSize: 13, height: 1.4, color: _inkSoft),
          ),
          if (_bisaBuat) ...[
            const SizedBox(height: 14),
            SizedBox(
              height: 56,
              child: CupertinoButton(
                color: _azure,
                borderRadius: BorderRadius.circular(16),
                onPressed: _buatLaporan,
                child: const Text('＋ Buat Laporan',
                    style: TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                        color: Colors.white)),
              ),
            ),
          ],
          const SizedBox(height: 14),
          CupertinoSearchTextField(
            controller: _cari,
            placeholder: 'Cari trip / orang',
            onSubmitted: (_) => _muat(),
            onChanged: (v) {
              if (v.trim().isEmpty) _muat();
            },
          ),
          const SizedBox(height: 10),
          Row(children: [
            Expanded(child: _tombolTanggal(
                _dari == null ? 'Dari tanggal' : _tanggalTeks(_isoTanggal(_dari!)),
                () => _pilihTanggal(true))),
            const SizedBox(width: 8),
            Expanded(child: _tombolTanggal(
                _sampai == null
                    ? 'Sampai tanggal'
                    : _tanggalTeks(_isoTanggal(_sampai!)),
                () => _pilihTanggal(false))),
            if (_dari != null || _sampai != null || _cari.text.isNotEmpty)
              IconButton(
                tooltip: 'Reset filter',
                onPressed: () {
                  setState(() {
                    _dari = null;
                    _sampai = null;
                    _cari.clear();
                  });
                  _muat();
                },
                icon: const Icon(CupertinoIcons.xmark_circle_fill,
                    color: _inkSoft),
              ),
          ]),
          const SizedBox(height: 14),
          if (_memuat)
            const Center(
                child: Padding(
                    padding: EdgeInsets.all(28),
                    child: CupertinoActivityIndicator()))
          else if (_error != null)
            _kartuPesan(_error!, _merah)
          else if (_laporan.isEmpty)
            _kartuPesan(
                _bisaBuat
                    ? 'Belum ada laporan. Tekan Buat Laporan di atas.'
                    : 'Belum ada laporan untuk filter ini.',
                _inkSoft)
          else
            for (final laporan in _laporan) _kartuLaporan(laporan),
          if (_lama.isNotEmpty) ...[
            const SizedBox(height: 18),
            const Text('Pengeluaran lama (trip penugasan)',
                style: TextStyle(
                    fontSize: 15, fontWeight: FontWeight.w800, color: _ink)),
            const SizedBox(height: 8),
            for (final e in _lama)
              Container(
                margin: const EdgeInsets.only(bottom: 8),
                padding: const EdgeInsets.all(13),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(color: _line),
                ),
                child: Row(children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('${e['description']}',
                            style: const TextStyle(
                                fontWeight: FontWeight.w700, color: _ink)),
                        Text(
                            '${_tanggalTeks('${e['expense_date']}')} • '
                            '${e['trip_name'] ?? ''} • ${e['user_name'] ?? ''}',
                            style: const TextStyle(
                                fontSize: 12.5, color: _inkSoft)),
                      ],
                    ),
                  ),
                  Text(_rp(e['amount']),
                      style: const TextStyle(
                          fontWeight: FontWeight.w800, color: _ink)),
                ]),
              ),
          ],
        ],
      ),
    );
    if (widget.dariTab) return SafeArea(bottom: false, child: isi);
    return Scaffold(
      backgroundColor: const Color(0xFFF4F7FA),
      appBar: AppBar(
        backgroundColor: Colors.white,
        foregroundColor: _ink,
        elevation: 0,
        title: const Text('Laporan Pengeluaran Trip',
            style: TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
      ),
      body: SafeArea(top: false, child: isi),
    );
  }

  Widget _tombolTanggal(String teks, VoidCallback onTap) => GestureDetector(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 11),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: _line),
          ),
          child: Row(children: [
            const Icon(CupertinoIcons.calendar, size: 17, color: _azure),
            const SizedBox(width: 7),
            Flexible(
                child: Text(teks,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 13, color: _ink))),
          ]),
        ),
      );

  Widget _kartuPesan(String teks, Color warna) => Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: _line),
        ),
        child: Text(teks,
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 13.5, color: warna)),
      );

  Widget _kartuLaporan(Map<String, dynamic> laporan) => Padding(
        padding: const EdgeInsets.only(bottom: 10),
        child: GestureDetector(
          onTap: () => _bukaDetail(laporan),
          child: Container(
            padding: const EdgeInsets.all(15),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: _line),
              boxShadow: const [
                BoxShadow(
                    color: Color(0x14000000),
                    blurRadius: 14,
                    offset: Offset(0, 5))
              ],
            ),
            child: Row(children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('${laporan['trip_name']}',
                        style: const TextStyle(
                            fontSize: 16,
                            fontWeight: FontWeight.w800,
                            color: _ink)),
                    const SizedBox(height: 3),
                    Text(
                        '${_tanggalTeks('${laporan['report_date']}')} • '
                        '${laporan['user_name'] ?? ''} • '
                        '${laporan['expenses_count'] ?? 0} pengeluaran',
                        style: const TextStyle(
                            fontSize: 12.5, color: _inkSoft)),
                  ],
                ),
              ),
              Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                Text(_rp(laporan['total']),
                    style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w800,
                        color: _ink)),
                const Icon(CupertinoIcons.chevron_right,
                    size: 17, color: _inkSoft),
              ]),
            ]),
          ),
        ),
      );
}

class _FormLaporanPage extends StatefulWidget {
  final LaporanPost post;
  final LaporanPut put;
  final List<Map<String, dynamic>> saranTrip;
  final Map<String, dynamic>? laporan;
  final String? tripAwal, tanggalAwal;
  final JurnalKirimTl? jurnal;
  final LaporanPenolakanPasti? penolakanPasti;

  const _FormLaporanPage({
    required this.post,
    required this.put,
    required this.saranTrip,
    this.laporan,
    this.tripAwal, this.tanggalAwal,
    this.jurnal,
    this.penolakanPasti,
  });

  @override
  State<_FormLaporanPage> createState() => _FormLaporanPageState();
}

class _FormLaporanPageState extends State<_FormLaporanPage> {
  late DateTime _tanggal;
  final _trip = TextEditingController();
  String _kunciKirim = _kunciKirimLaporan();
  bool _terkunci = false;
  final _dibuatPada = Stopwatch()..start();
  bool _sibuk = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _tanggal = DateTime.tryParse('${widget.laporan?['report_date'] ?? widget.tanggalAwal ?? ''}') ??
        DateTime.now();
    _trip.text = '${widget.laporan?['trip_name'] ?? widget.tripAwal ?? ''}';
  }

  @override
  void dispose() {
    _trip.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
    if (_sibuk) return;
    if (_terkunci && _dibuatPada.elapsed > const Duration(minutes: 10)) {
      setState(() => _error = 'Kembali dan periksa status kiriman lama sebelum mencoba lagi.');
      return;
    }
    final sudahAmbigu = _terkunci;
    if (_trip.text.trim().isEmpty) {
      setState(() => _error = 'Nama trip wajib diisi.');
      return;
    }
    setState(() {
      _sibuk = true;
      _error = null;
    });
    try {
      int? tripId;
      for (final saran in widget.saranTrip) {
        if ('${saran['name']}'.toLowerCase() ==
            _trip.text.trim().toLowerCase()) {
          tripId = (saran['id'] as num?)?.toInt();
        }
      }
      final body = {
        'report_date': _isoTanggal(_tanggal),
        'trip_name': _trip.text.trim(),
        'idempotency_key': _kunciKirim,
        if (tripId != null) 'trip_id': tripId,
      };
      if (widget.laporan == null) {
        await widget.jurnal!.simpan('report', _kunciKirim);
        if (!mounted) return;
        await widget.post('/api/tour-leader-reports', body);
        await widget.jurnal!.hapus('report');
      } else {
        await widget.put(
            '/api/tour-leader-reports/${widget.laporan!['id']}', body);
      }
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      var pasti = !sudahAmbigu && widget.penolakanPasti?.call(e) == true;
      if (pasti && widget.laporan == null) {
        try {
          await widget.jurnal!.hapus('report');
          _kunciKirim = _kunciKirimLaporan();
        } catch (_) {
          pasti = false;
        }
      }
      if (mounted) {
        setState(() {
          _sibuk = false;
          _terkunci = !pasti && widget.laporan == null;
          _error = pasti || widget.laporan != null
              ? 'Gagal menyimpan: $e'
              : 'Gagal menyimpan: status belum pasti. Coba kirim ulang data yang sama atau kembali untuk periksa status.';
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(canPop: !_sibuk, child: Scaffold(
      backgroundColor: const Color(0xFFF4F7FA),
      appBar: AppBar(
        backgroundColor: Colors.white,
        foregroundColor: _ink,
        elevation: 0,
        title: Text(widget.laporan == null ? 'Buat Laporan' : 'Ubah Laporan',
            style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const Text('Tanggal berapa, trip apa. Sesudah ini tambahkan '
              'pengeluaran + foto struk.',
              style: TextStyle(fontSize: 13.5, height: 1.45, color: _inkSoft)),
          const SizedBox(height: 16),
          const Text('Tanggal trip',
              style: TextStyle(fontWeight: FontWeight.w800, color: _ink)),
          const SizedBox(height: 7),
          GestureDetector(
            onTap: _sibuk || _terkunci ? null : () async {
              final hasil = await showDatePicker(
                context: context,
                initialDate: _tanggal,
                firstDate: DateTime(2024),
                lastDate: DateTime(2030),
              );
              if (hasil != null) setState(() => _tanggal = hasil);
            },
            child: Container(
              padding: const EdgeInsets.all(15),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: _line),
              ),
              child: Row(children: [
                const Icon(CupertinoIcons.calendar, color: _azure),
                const SizedBox(width: 10),
                Text(_tanggalTeks(_isoTanggal(_tanggal)),
                    style: const TextStyle(
                        fontSize: 16, fontWeight: FontWeight.w700, color: _ink)),
              ]),
            ),
          ),
          const SizedBox(height: 16),
          const Text('Trip apa',
              style: TextStyle(fontWeight: FontWeight.w800, color: _ink)),
          const SizedBox(height: 7),
          CupertinoTextField(
            controller: _trip,
            readOnly: _sibuk || _terkunci,
            placeholder: 'cth. Pangalengan — SDN Suryakencana',
            padding: const EdgeInsets.all(15),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: _line),
            ),
          ),
          if (widget.saranTrip.isNotEmpty) ...[
            const SizedBox(height: 10),
            Wrap(
              spacing: 7,
              runSpacing: 7,
              children: [
                for (final saran in widget.saranTrip.take(8))
                  GestureDetector(
                    onTap: _sibuk || _terkunci ? null : () => setState(() => _trip.text = '${saran['name']}'),
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                          horizontal: 12, vertical: 7),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(99),
                        border: Border.all(color: _line),
                      ),
                      child: Text('${saran['name']}',
                          style: const TextStyle(fontSize: 12.5, color: _ink)),
                    ),
                  ),
              ],
            ),
          ],
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(_error!, style: const TextStyle(color: _merah)),
          ],
          const SizedBox(height: 22),
          if (_terkunci)
            CupertinoButton(
              onPressed: _sibuk ? null : () => Navigator.pop(context),
              child: const Text('Kembali dan periksa status'),
            ),
          SizedBox(
            height: 56,
            child: CupertinoButton(
              color: _azure,
              borderRadius: BorderRadius.circular(16),
              onPressed: _sibuk ? null : _simpan,
              child: Text(
                  _sibuk
                      ? 'Menyimpan…'
                      : widget.laporan == null
                          ? 'Buat Laporan, Lanjut Tambah Pengeluaran'
                          : 'Simpan Laporan',
                  style: const TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w800,
                      color: Colors.white)),
            ),
          ),
        ],
      ),
    ));
  }
}

class _DetailLaporanPage extends StatefulWidget {
  final int id;
  final LaporanGet get;
  final LaporanPost post;
  final LaporanPut put;
  final LaporanDelete delete;
  final LaporanUpload upload;
  final LaporanAmbilFoto ambilFoto;
  final LaporanUnduhFoto unduhFoto;
  final List<Map<String, dynamic>> saranTrip;
  final JurnalKirimTl jurnal;
  final LaporanPenolakanPasti? penolakanPasti;

  const _DetailLaporanPage({
    required this.id,
    required this.get,
    required this.post,
    required this.put,
    required this.delete,
    required this.upload,
    required this.ambilFoto,
    required this.unduhFoto,
    required this.saranTrip,
    required this.jurnal,
    this.penolakanPasti,
  });

  @override
  State<_DetailLaporanPage> createState() => _DetailLaporanPageState();
}

class _DetailLaporanPageState extends State<_DetailLaporanPage> {
  bool _membukaForm = false;
  bool _memuat = true;
  String? _error;
  Map<String, dynamic>? _laporan;
  int _versiFoto = 0;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final r = await widget.get('/api/tour-leader-reports/${widget.id}');
      final data = r is Map ? r['data'] : null;
      if (!mounted) return;
      setState(() {
        _laporan =
            data is Map ? Map<String, dynamic>.from(data) : null;
        _versiFoto++;
        _memuat = false;
        _error = _laporan == null ? 'Laporan tidak terbaca.' : null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuat = false;
        _error = 'Detail gagal dimuat: $e';
      });
    }
  }

  bool get _bisaEdit => _laporan?['can_edit'] == true;

  Future<void> _tambahPengeluaran() async {
    if (_membukaForm) return;
    _membukaForm = true;
    try {
      if (!await _bolehBukaForm(context, widget.jurnal, widget.get,
          _scopePengeluaran(widget.id), reportId: widget.id, refresh: _muat)) {
        if (mounted) await _muat();
        return;
      }
      if (!mounted) return;
    await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      isDismissible: false,
      enableDrag: false,
      backgroundColor: Colors.transparent,
      builder: (_) => _FormPengeluaranSheet(
        reportId: widget.id,
        tanggalAwal: '${_laporan?['report_date'] ?? ''}',
        post: widget.post,
        upload: widget.upload,
        ambilFoto: widget.ambilFoto,
        jurnal: widget.jurnal,
        penolakanPasti: widget.penolakanPasti,
      ),
    );
    if (mounted) await _muat();
    } finally {
      _membukaForm = false;
    }
  }

  Future<void> _hapusPengeluaran(Map<String, dynamic> e) async {
    final yakin = await showCupertinoDialog<bool>(
      context: context,
      builder: (ctx) => CupertinoAlertDialog(
        title: const Text('Hapus pengeluaran ini?'),
        actions: [
          CupertinoDialogAction(
              child: const Text('Batal'),
              onPressed: () => Navigator.pop(ctx, false)),
          CupertinoDialogAction(
              isDestructiveAction: true,
              child: const Text('Hapus'),
              onPressed: () => Navigator.pop(ctx, true)),
        ],
      ),
    );
    if (yakin != true) return;
    try {
      await widget.delete(
          '/api/tour-leader-reports/${widget.id}/expenses/${e['id']}');
      _muat();
    } catch (err) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('Gagal menghapus: $err')));
      }
    }
  }

  Future<void> _hapusLaporan() async {
    final yakin = await showCupertinoDialog<bool>(
      context: context,
      builder: (ctx) => CupertinoAlertDialog(
        title: const Text('Hapus laporan ini?'),
        content: const Text('Semua pengeluaran di dalamnya ikut terhapus.'),
        actions: [
          CupertinoDialogAction(
              child: const Text('Batal'),
              onPressed: () => Navigator.pop(ctx, false)),
          CupertinoDialogAction(
              isDestructiveAction: true,
              child: const Text('Hapus'),
              onPressed: () => Navigator.pop(ctx, true)),
        ],
      ),
    );
    if (yakin != true) return;
    try {
      await widget.delete('/api/tour-leader-reports/${widget.id}');
      if (mounted) Navigator.pop(context);
    } catch (err) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('Gagal menghapus: $err')));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final laporan = _laporan;
    final pengeluaran = <Map<String, dynamic>>[
      if (laporan?['expenses'] is List)
        for (final e in laporan!['expenses'] as List)
          if (e is Map) Map<String, dynamic>.from(e),
    ];
    return Scaffold(
      backgroundColor: const Color(0xFFF4F7FA),
      appBar: AppBar(
        backgroundColor: Colors.white,
        foregroundColor: _ink,
        elevation: 0,
        title: Text('${laporan?['trip_name'] ?? 'Laporan'}',
            style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
        actions: [
          if (_bisaEdit)
            IconButton(
              tooltip: 'Ubah laporan',
              icon: const Icon(CupertinoIcons.pencil),
              onPressed: () async {
                final hasil = await Navigator.push<bool>(
                  context,
                  CupertinoPageRoute(
                    builder: (_) => _FormLaporanPage(
                      post: widget.post,
                      put: widget.put,
                      saranTrip: widget.saranTrip,
                      laporan: laporan,
                    ),
                  ),
                );
                if (hasil == true) _muat();
              },
            ),
          if (_bisaEdit)
            IconButton(
              tooltip: 'Hapus laporan',
              icon: const Icon(CupertinoIcons.trash, color: _merah),
              onPressed: _hapusLaporan,
            ),
        ],
      ),
      body: _memuat
          ? const Center(child: CupertinoActivityIndicator())
          : _error != null
              ? Center(
                  child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text(_error!,
                          textAlign: TextAlign.center,
                          style: const TextStyle(color: _merah))))
              : RefreshIndicator(
                  onRefresh: _muat,
                  child: ListView(
                    physics: const AlwaysScrollableScrollPhysics(),
                    padding: const EdgeInsets.fromLTRB(16, 14, 16, 36),
                    children: [
                      Text(
                          '${_tanggalTeks('${laporan!['report_date']}')} • '
                          'oleh ${laporan['user_name'] ?? ''}',
                          style: const TextStyle(
                              fontSize: 13.5, color: _inkSoft)),
                      const SizedBox(height: 12),
                      Container(
                        padding: const EdgeInsets.all(17),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(20),
                          border: Border.all(color: _line),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text('Total pengeluaran',
                                style: TextStyle(
                                    fontWeight: FontWeight.w700, color: _ink)),
                            Text(_rp(laporan['total']),
                                style: const TextStyle(
                                    fontSize: 21,
                                    fontWeight: FontWeight.w800,
                                    color: _ink)),
                          ],
                        ),
                      ),
                      if (_bisaEdit) ...[
                        const SizedBox(height: 14),
                        SizedBox(
                          height: 60,
                          child: CupertinoButton(
                            color: _azure,
                            borderRadius: BorderRadius.circular(17),
                            onPressed: _tambahPengeluaran,
                            child: const Text('＋ Tambah Pengeluaran',
                                style: TextStyle(
                                    fontSize: 18,
                                    fontWeight: FontWeight.w800,
                                    color: Colors.white)),
                          ),
                        ),
                      ],
                      const SizedBox(height: 18),
                      Text('Pengeluaran (${pengeluaran.length})',
                          style: const TextStyle(
                              fontSize: 16,
                              fontWeight: FontWeight.w800,
                              color: _ink)),
                      const SizedBox(height: 10),
                      if (pengeluaran.isEmpty)
                        const Text('Belum ada pengeluaran.',
                            style: TextStyle(color: _inkSoft))
                      else
                        for (final e in pengeluaran)
                          Container(
                            margin: const EdgeInsets.only(bottom: 10),
                            padding: const EdgeInsets.all(14),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(18),
                              border: Border.all(color: _line),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(children: [
                                  Expanded(
                                    child: Text(
                                        _rp(e['amount']),
                                        style: const TextStyle(
                                            fontSize: 15,
                                            fontWeight: FontWeight.w800,
                                            color: _ink)),
                                  ),
                                  if (_bisaEdit)
                                    IconButton(
                                      tooltip: 'Hapus pengeluaran',
                                      icon: const Icon(CupertinoIcons.trash,
                                          size: 19, color: _merah),
                                      onPressed: () => _hapusPengeluaran(e),
                                    ),
                                ]),
                                Text(
                                    '${e['description']} • '
                                    '${_tanggalTeks('${e['expense_date']}')}',
                                    style: const TextStyle(
                                        fontSize: 13, color: _inkSoft)),
                                const SizedBox(height: 8),
                                if ('${e['receipt_url'] ?? ''}'.isNotEmpty &&
                                    (int.tryParse('${e['id']}') ?? 0) > 0)
                                  _FotoStrukPrivat(
                                    key: ValueKey(
                                        'struk-${e['id']}-$_versiFoto'),
                                    expenseId: int.parse('${e['id']}'),
                                    unduhFoto: widget.unduhFoto,
                                  )
                                else
                                  const Text('tanpa bukti',
                                      style: TextStyle(
                                          fontSize: 12,
                                          color: _inkSoft)),
                              ],
                            ),
                          ),
                    ],
                  ),
                ),
    );
  }
}

/// Foto privat: hanya pakai ID pengeluaran dan endpoint API terkunci.
/// URL dari respons tidak dipakai sebagai tujuan request bearer.
/// Future disimpan per widget, bukan per build; cache gambar hanya di
/// memori dan dibuang ketika detail ditutup/dimuat ulang.
class _FotoStrukPrivat extends StatefulWidget {
  final int expenseId;
  final LaporanUnduhFoto unduhFoto;

  const _FotoStrukPrivat({
    super.key,
    required this.expenseId,
    required this.unduhFoto,
  });

  @override
  State<_FotoStrukPrivat> createState() => _FotoStrukPrivatState();
}

class _FotoStrukPrivatState extends State<_FotoStrukPrivat> {
  late Future<ImageProvider> _future;
  ImageProvider? _gambar;

  @override
  void initState() {
    super.initState();
    _future = _muatFoto();
  }

  Future<ImageProvider> _muatFoto() async {
    final bytes = await widget.unduhFoto(
      '/api/expenses/${widget.expenseId}/receipt',
    );
    if (bytes.isEmpty || bytes.length > 10 * 1024 * 1024) {
      throw const FormatException('Ukuran foto tidak valid.');
    }
    if (!mounted) throw StateError('Detail sudah ditutup.');
    return _gambar = ResizeImage.resizeIfNeeded(1200, null, MemoryImage(bytes));
  }

  void _ulang() {
    _gambar?.evict();
    _gambar = null;
    setState(() => _future = _muatFoto());
  }

  @override
  void dispose() {
    _gambar?.evict();
    _gambar = null;
    super.dispose();
  }

  Widget _gagal() => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Foto struk gagal dimuat.',
              style: TextStyle(color: _inkSoft)),
          CupertinoButton(
            padding: EdgeInsets.zero,
            onPressed: _ulang,
            child: const Text('Coba lagi'),
          ),
        ],
      );

  @override
  Widget build(BuildContext context) => FutureBuilder<ImageProvider>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const SizedBox(
              height: 90,
              child: Center(child: CupertinoActivityIndicator()),
            );
          }
          if (!snapshot.hasData) return _gagal();
          return ClipRRect(
            borderRadius: BorderRadius.circular(13),
            child: Image(
              image: snapshot.requireData,
              semanticLabel: 'Foto bukti pengeluaran',
              height: 170,
              width: double.infinity,
              fit: BoxFit.contain,
              errorBuilder: (_, __, ___) => _gagal(),
            ),
          );
        },
      );
}

class _FormPengeluaranSheet extends StatefulWidget {
  final int reportId;
  final String tanggalAwal;
  final LaporanPost post;
  final LaporanUpload upload;
  final LaporanAmbilFoto ambilFoto;
  final JurnalKirimTl jurnal;
  final LaporanPenolakanPasti? penolakanPasti;

  const _FormPengeluaranSheet({
    required this.reportId,
    required this.tanggalAwal,
    required this.post,
    required this.upload,
    required this.ambilFoto,
    required this.jurnal,
    this.penolakanPasti,
  });

  @override
  State<_FormPengeluaranSheet> createState() => _FormPengeluaranSheetState();
}

class _FormPengeluaranSheetState extends State<_FormPengeluaranSheet> {
  final _keterangan = TextEditingController();
  final _nominal = TextEditingController();
  String _kunciKirim = _kunciKirimLaporan();
  bool _terkunci = false;
  final _dibuatPada = Stopwatch()..start();
  late DateTime _tanggal;
  XFile? _struk;
  Uint8List? _strukBytes;
  bool _sibuk = false;
  bool _kameraSibuk = false;
  String? _error;
  String? _errorKamera;

  @override
  void initState() {
    super.initState();
    _tanggal = DateTime.tryParse(widget.tanggalAwal) ?? DateTime.now();
  }

  @override
  void dispose() {
    _keterangan.dispose();
    _nominal.dispose();
    super.dispose();
  }

  Future<void> _ambilStruk() async {
    if (_kameraSibuk || _sibuk || _terkunci) return;
    setState(() {
      _kameraSibuk = true;
      _errorKamera = null;
    });
    try {
      // Bukti struk hanya lewat kamera, bukan galeri. Jika pengguna
      // membatalkan kamera, foto sebelumnya tetap dipertahankan.
      final hasil = await widget.ambilFoto(ImageSource.camera);
      if (hasil == null || !mounted) return;
      const batasBytes = 10 * 1024 * 1024;
      if (await hasil.length() > batasBytes) {
        if (mounted) {
          setState(() => _errorKamera =
              'Foto terlalu besar (maks. 10 MB). Coba ambil ulang.');
        }
        return;
      }
      final bytes = await hasil.readAsBytes();
      if (!mounted) return;
      if (bytes.isEmpty || bytes.length > batasBytes) {
        setState(() => _errorKamera =
            'Foto tidak terbaca atau terlalu besar. Coba ambil ulang.');
        return;
      }
      setState(() {
        _struk = hasil;
        _strukBytes = bytes;
      });
    } catch (_) {
      if (mounted) {
        setState(() => _errorKamera =
            'Kamera tidak bisa dibuka. Periksa izin kamera di pengaturan HP, '
            'coba lagi, atau simpan tanpa foto.');
      }
    } finally {
      if (mounted) setState(() => _kameraSibuk = false);
    }
  }

  Future<void> _simpan() async {
    if (_kameraSibuk || _sibuk) return;
    if (_terkunci && _dibuatPada.elapsed > const Duration(minutes: 10)) {
      setState(() => _error = 'Kembali dan periksa status kiriman lama sebelum mencoba lagi.');
      return;
    }
    final sudahAmbigu = _terkunci;
    final nominal = parseNominalTl(_nominal.text);
    if (_keterangan.text.trim().isEmpty || nominal == null) {
      setState(() => _error =
          'Isi keterangan dan nominal Rp1–Rp1.000.000.000 (contoh 50.000). '
          'Foto bukti opsional.');
      return;
    }
    setState(() {
      _sibuk = true;
      _error = null;
    });
    try {
      final path = '/api/tour-leader-reports/${widget.reportId}/expenses';
      await widget.jurnal.simpan(_scopePengeluaran(widget.reportId), _kunciKirim);
      if (!mounted) return;
      if (_struk != null && _strukBytes != null) {
        await widget.upload(
          path,
          fields: {
            'description': _keterangan.text.trim(),
            'amount': '$nominal',
            'expense_date': _isoTanggal(_tanggal),
            'idempotency_key': _kunciKirim,
          },
          fileField: 'receipt',
          fileBytes: _strukBytes!,
          filename: _struk!.name,
        );
      } else {
        await widget.post(path, {
          'description': _keterangan.text.trim(),
          'amount': nominal,
          'expense_date': _isoTanggal(_tanggal),
          'idempotency_key': _kunciKirim,
        });
      }
      await widget.jurnal.hapus(_scopePengeluaran(widget.reportId));
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      var pasti = !sudahAmbigu && widget.penolakanPasti?.call(e) == true;
      if (pasti) {
        try {
          await widget.jurnal.hapus(_scopePengeluaran(widget.reportId));
          _kunciKirim = _kunciKirimLaporan();
        } catch (_) {
          pasti = false;
        }
      }
      if (mounted) {
        setState(() {
          _sibuk = false;
          _terkunci = !pasti;
          _error = pasti ? 'Gagal menyimpan pengeluaran: $e'
              : 'Gagal menyimpan pengeluaran: status belum pasti. Coba kirim ulang data yang sama atau kembali untuk periksa status.';
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final bawah = MediaQuery.of(context).viewInsets.bottom;
    return PopScope(canPop: !_sibuk && !_kameraSibuk, child: Container(
      margin: const EdgeInsets.only(top: 60),
      padding: EdgeInsets.fromLTRB(18, 12, 18, 20 + bawah),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            Center(
              child: Container(
                width: 44,
                height: 5,
                decoration: BoxDecoration(
                  color: _line,
                  borderRadius: BorderRadius.circular(99),
                ),
              ),
            ),
            const SizedBox(height: 14),
            const Text('Tambah Pengeluaran',
                style: TextStyle(
                    fontSize: 20, fontWeight: FontWeight.w800, color: _ink)),
            const SizedBox(height: 14),
            const Text('Nominal (Rp)',
                style: TextStyle(fontWeight: FontWeight.w800, color: _ink)),
            const SizedBox(height: 7),
            Row(children: [
              Expanded(
                child: CupertinoTextField(
                  controller: _nominal,
                  readOnly: _sibuk || _terkunci,
                  keyboardType: TextInputType.number,
                  placeholder: 'cth. 50000',
                  padding: const EdgeInsets.all(15),
                  decoration: BoxDecoration(
                    color: const Color(0xFFF4F7FA),
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: _line),
                  ),
                ),
              ),
              const SizedBox(width: 9),
              CupertinoButton(
                color: const Color(0xFFEAF7FF),
                borderRadius: BorderRadius.circular(999),
                padding:
                    const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                onPressed: _sibuk || _terkunci ? null : () async {
                  final hasil = await bukaKalkulatorGlass(context,
                      nilaiAwal: parseNominalTl(_nominal.text));
                  if (hasil != null && hasil > 0 && mounted) {
                    setState(() => _nominal.text = '$hasil');
                  }
                },
                child: const Text('🧮 Kalkulator',
                    style: TextStyle(
                        fontWeight: FontWeight.w800, color: _ink)),
              ),
            ]),
            const SizedBox(height: 15),
            const Text('Keterangan pengeluaran',
                style: TextStyle(fontWeight: FontWeight.w800, color: _ink)),
            const SizedBox(height: 7),
            CupertinoTextField(
              controller: _keterangan,
              readOnly: _sibuk || _terkunci,
              placeholder: 'cth. parkir bus / tol / BBM',
              padding: const EdgeInsets.all(15),
              decoration: BoxDecoration(
                color: const Color(0xFFF4F7FA),
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: _line),
              ),
            ),
            const SizedBox(height: 15),
            Row(children: [
              Expanded(
                child: GestureDetector(
                  onTap: _sibuk || _terkunci ? null : () async {
                    final hasil = await showDatePicker(
                      context: context,
                      initialDate: _tanggal,
                      firstDate: DateTime(2024),
                      lastDate: DateTime(2030),
                    );
                    if (hasil != null) setState(() => _tanggal = hasil);
                  },
                  child: Container(
                    padding: const EdgeInsets.all(14),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF4F7FA),
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: _line),
                    ),
                    child: Row(children: [
                      const Icon(CupertinoIcons.calendar, color: _azure),
                      const SizedBox(width: 8),
                      Text(_tanggalTeks(_isoTanggal(_tanggal)),
                          style: const TextStyle(
                              fontWeight: FontWeight.w700, color: _ink)),
                    ]),
                  ),
                ),
              ),
            ]),
            const SizedBox(height: 15),
            const Text('Foto bukti (opsional)',
                style: TextStyle(fontWeight: FontWeight.w800, color: _ink)),
            const SizedBox(height: 7),
            CupertinoButton(
              color: const Color(0xFFEAF7FF),
              borderRadius: BorderRadius.circular(15),
              onPressed: _kameraSibuk || _sibuk || _terkunci ? null : _ambilStruk,
              child: Text(
                _kameraSibuk
                    ? 'Membuka kamera…'
                    : _struk == null
                        ? '📷 Ambil Foto Struk'
                        : '📷 Foto Ulang',
                style: const TextStyle(
                    fontWeight: FontWeight.w800, color: _ink),
              ),
            ),
            if (_strukBytes != null) ...[
              const SizedBox(height: 9),
              ClipRRect(
                borderRadius: BorderRadius.circular(13),
                child: Image.memory(
                  _strukBytes!,
                  semanticLabel: 'Foto struk yang baru diambil',
                  height: 150,
                  width: double.infinity,
                  fit: BoxFit.contain,
                  errorBuilder: (_, __, ___) => const Text(
                    'Pratinjau tidak tersedia.',
                    style: TextStyle(color: _inkSoft),
                  ),
                ),
              ),
              CupertinoButton(
                padding: EdgeInsets.zero,
                onPressed: _kameraSibuk || _sibuk || _terkunci
                    ? null
                    : () => setState(() {
                          _struk = null;
                          _strukBytes = null;
                          _errorKamera = null;
                        }),
                child: const Text('Hapus foto'),
              ),
            ] else ...[
              const SizedBox(height: 9),
              const Text('Foto opsional. Bisa simpan tanpa foto.',
                  style: TextStyle(fontSize: 13, color: _inkSoft)),
            ],
            if (_errorKamera != null) ...[
              const SizedBox(height: 12),
              Text(_errorKamera!, style: const TextStyle(color: _merah)),
            ],
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(_error!, style: const TextStyle(color: _merah)),
            ],
            const SizedBox(height: 20),
            CupertinoButton(
              onPressed: _sibuk || _kameraSibuk ? null : () => Navigator.pop(context),
              child: const Text('Kembali'),
            ),
            SizedBox(
              height: 58,
              child: CupertinoButton(
                color: _azure,
                borderRadius: BorderRadius.circular(16),
                onPressed: _sibuk || _kameraSibuk ? null : _simpan,
                child: Text(_sibuk ? 'Menyimpan…' : '＋ Tambah Pengeluaran',
                    style: const TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                        color: Colors.white)),
              ),
            ),
          ],
        ),
      ),
    ));
  }
}
