import 'dart:typed_data';

import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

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
typedef LaporanUpload = Future<dynamic> Function(
  String path, {
  required Map<String, String> fields,
  required String fileField,
  required Uint8List fileBytes,
  required String filename,
});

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
  final bool dariTab;

  const LaporanTlPage({
    super.key,
    required this.get,
    required this.post,
    required this.put,
    required this.delete,
    required this.upload,
    this.dariTab = false,
  });

  @override
  State<LaporanTlPage> createState() => _LaporanTlPageState();
}

class _LaporanTlPageState extends State<LaporanTlPage> {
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
    _muat();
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
    final dibuat = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
        builder: (_) => _FormLaporanPage(
          post: widget.post,
          put: widget.put,
          saranTrip: _saranTrip,
        ),
      ),
    );
    if (dibuat == true) _muat();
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
          saranTrip: _saranTrip,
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

  const _FormLaporanPage({
    required this.post,
    required this.put,
    required this.saranTrip,
    this.laporan,
  });

  @override
  State<_FormLaporanPage> createState() => _FormLaporanPageState();
}

class _FormLaporanPageState extends State<_FormLaporanPage> {
  late DateTime _tanggal;
  final _trip = TextEditingController();
  bool _sibuk = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _tanggal = DateTime.tryParse('${widget.laporan?['report_date'] ?? ''}') ??
        DateTime.now();
    _trip.text = '${widget.laporan?['trip_name'] ?? ''}';
  }

  @override
  void dispose() {
    _trip.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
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
        if (tripId != null) 'trip_id': tripId,
      };
      if (widget.laporan == null) {
        await widget.post('/api/tour-leader-reports', body);
      } else {
        await widget.put(
            '/api/tour-leader-reports/${widget.laporan!['id']}', body);
      }
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() {
          _sibuk = false;
          _error = 'Gagal menyimpan: $e';
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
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
            onTap: () async {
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
                    onTap: () => setState(() => _trip.text = '${saran['name']}'),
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
    );
  }
}

class _DetailLaporanPage extends StatefulWidget {
  final int id;
  final LaporanGet get;
  final LaporanPost post;
  final LaporanPut put;
  final LaporanDelete delete;
  final LaporanUpload upload;
  final List<Map<String, dynamic>> saranTrip;

  const _DetailLaporanPage({
    required this.id,
    required this.get,
    required this.post,
    required this.put,
    required this.delete,
    required this.upload,
    required this.saranTrip,
  });

  @override
  State<_DetailLaporanPage> createState() => _DetailLaporanPageState();
}

class _DetailLaporanPageState extends State<_DetailLaporanPage> {
  bool _memuat = true;
  String? _error;
  Map<String, dynamic>? _laporan;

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
    final hasil = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _FormPengeluaranSheet(
        reportId: widget.id,
        tanggalAwal: '${_laporan?['report_date'] ?? ''}',
        post: widget.post,
        upload: widget.upload,
      ),
    );
    if (hasil == true) _muat();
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
                                if ('${e['receipt_url'] ?? ''}'
                                    .startsWith('http'))
                                  ClipRRect(
                                    borderRadius: BorderRadius.circular(13),
                                    child: Image.network(
                                      '${e['receipt_url']}',
                                      height: 170,
                                      width: double.infinity,
                                      fit: BoxFit.cover,
                                      errorBuilder: (_, __, ___) => const Text(
                                          'Foto struk gagal dimuat',
                                          style: TextStyle(color: _inkSoft)),
                                    ),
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

class _FormPengeluaranSheet extends StatefulWidget {
  final int reportId;
  final String tanggalAwal;
  final LaporanPost post;
  final LaporanUpload upload;

  const _FormPengeluaranSheet({
    required this.reportId,
    required this.tanggalAwal,
    required this.post,
    required this.upload,
  });

  @override
  State<_FormPengeluaranSheet> createState() => _FormPengeluaranSheetState();
}

class _FormPengeluaranSheetState extends State<_FormPengeluaranSheet> {
  final _keterangan = TextEditingController();
  final _nominal = TextEditingController();
  late DateTime _tanggal;
  XFile? _struk;
  bool _sibuk = false;
  String? _error;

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

  Future<void> _pilihStruk(ImageSource sumber) async {
    final hasil = await ImagePicker().pickImage(
      source: sumber,
      imageQuality: 82,
      maxWidth: 1800,
    );
    if (hasil != null && mounted) setState(() => _struk = hasil);
  }

  Future<void> _simpan() async {
    final nominal =
        int.tryParse(_nominal.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;
    if (_keterangan.text.trim().isEmpty || nominal <= 0) {
      setState(() => _error =
          'Keterangan dan nominal lebih dari 0 wajib diisi. '
          'Foto bukti opsional.');
      return;
    }
    setState(() {
      _sibuk = true;
      _error = null;
    });
    try {
      final path = '/api/tour-leader-reports/${widget.reportId}/expenses';
      if (_struk != null) {
        await widget.upload(
          path,
          fields: {
            'description': _keterangan.text.trim(),
            'amount': '$nominal',
            'expense_date': _isoTanggal(_tanggal),
          },
          fileField: 'receipt',
          fileBytes: await _struk!.readAsBytes(),
          filename: _struk!.name,
        );
      } else {
        await widget.post(path, {
          'description': _keterangan.text.trim(),
          'amount': nominal,
          'expense_date': _isoTanggal(_tanggal),
        });
      }
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() {
          _sibuk = false;
          _error = 'Gagal menyimpan pengeluaran: $e';
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final bawah = MediaQuery.of(context).viewInsets.bottom;
    return Container(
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
                onPressed: () async {
                  final hasil = await bukaKalkulatorGlass(context,
                      nilaiAwal: int.tryParse(_nominal.text
                          .replaceAll(RegExp(r'[^0-9]'), '')));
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
                  onTap: () async {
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
            Row(children: [
              Expanded(
                child: CupertinoButton(
                  color: const Color(0xFFEAF7FF),
                  borderRadius: BorderRadius.circular(15),
                  onPressed: () => _pilihStruk(ImageSource.camera),
                  child: const Text('📷 Kamera',
                      style: TextStyle(
                          fontWeight: FontWeight.w800, color: _ink)),
                ),
              ),
              const SizedBox(width: 9),
              Expanded(
                child: CupertinoButton(
                  color: const Color(0xFFEAF7FF),
                  borderRadius: BorderRadius.circular(15),
                  onPressed: () => _pilihStruk(ImageSource.gallery),
                  child: const Text('🖼 Galeri',
                      style: TextStyle(
                          fontWeight: FontWeight.w800, color: _ink)),
                ),
              ),
            ]),
            if (_struk != null) ...[
              const SizedBox(height: 9),
              Text('Bukti dipilih: ${_struk!.name}',
                  style: const TextStyle(fontSize: 13, color: _inkSoft)),
            ],
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(_error!, style: const TextStyle(color: _merah)),
            ],
            const SizedBox(height: 20),
            SizedBox(
              height: 58,
              child: CupertinoButton(
                color: _azure,
                borderRadius: BorderRadius.circular(16),
                onPressed: _sibuk ? null : _simpan,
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
    );
  }
}
