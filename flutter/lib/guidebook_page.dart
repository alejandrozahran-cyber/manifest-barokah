part of 'parity_pages.dart';

/// Payload gambar khusus Guidebook; foto dikirim bersamaan dengan seluruh
/// isi panduan agar rujukan foto crew tetap konsisten dengan urutan crew.
class GuidebookUpload {
  const GuidebookUpload(this.field, this.bytes, this.filename);
  final String field;
  final Uint8List bytes;
  final String filename;
}

typedef ParitasSimpanPanduan = Future<dynamic> Function(
  String path,
  bool edit,
  Map<String, dynamic> body,
  List<GuidebookUpload> files,
);

/// PHP membaca array multipart dengan bracket notation. Gunakan indeks
/// eksplisit, termasuk kursi kosong, agar posisi tidak ikut bergeser.
Map<String, String> guidebookMultipartFields(
  Map<String, dynamic> body, {
  required bool edit,
}) {
  final result = <String, String>{if (edit) '_method': 'PUT'};
  void add(String key, Object? value) {
    if (value is Map) {
      for (final e in value.entries) {
        add('$key[${e.key}]', e.value);
      }
    } else if (value is List) {
      for (var i = 0; i < value.length; i++) {
        add('$key[$i]', value[i]);
      }
    } else {
      result[key] = value is bool ? (value ? '1' : '0') : '${value ?? ''}';
    }
  }

  for (final e in body.entries) {
    add(e.key, e.value);
  }
  return result;
}

const guidebookEditableFields = <String, String>{
  'cover_title': 'Judul sampul',
  'cover_subtitle': 'Nama rombongan',
  'destination': 'Destinasi',
  'date_text': 'Tanggal perjalanan (teks)',
  'itinerary_title': 'Label itinerary',
  'itinerary_route': 'Rute itinerary',
  'itinerary': 'Agenda perjalanan',
  'itinerary_note': 'Catatan itinerary',
  'total_seats': 'Jumlah kursi (1–80)',
  'seat_start': 'Nomor kursi awal (1–99)',
  'seats_left': 'Kursi kiri lorong (0–4)',
  'seats_right': 'Kursi kanan lorong (0–4)',
  'back_row_seats': 'Kursi belakang (0–8)',
  'bus_facilities': 'Fasilitas bus',
  'bus_name': 'Nama bus',
  'hotel_name': 'Nama hotel (opsional)',
  'rooms': 'Denah kamar (opsional)',
};

/// Kunci crew/participants berasal dari editor terstruktur, bukan teks
/// yang ditimpa saat staf mengubah field lain.
List<List<String>> guidebookCrewRows(String text) {
  return [
    for (final line in text.split(RegExp(r'\r\n|\r|\n')))
      if (line.trim().isNotEmpty)
        [
          for (var i = 0; i < 3; i++)
            i < line.split('|').length ? line.split('|')[i].trim() : '',
        ],
  ].take(6).toList();
}

List<String> guidebookSeatNames(String text, int total) {
  final raw = text.split(RegExp(r'\r\n|\r|\n'));
  return [
    for (var i = 0; i < total.clamp(0, 80); i++)
      i < raw.length ? raw[i].trim() : '',
  ];
}

String? guidebookPhotoUrl(String path) {
  if (!RegExp(
    r'^images/guidebooks/[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp)$',
    caseSensitive: false,
  ).hasMatch(path)) {
    return null;
  }
  return 'https://manifest.barokahevent.com/$path';
}

/// Do not forward arbitrary file paths/HTML to the sharing sheet.
bool guidebookDocxValid(Uint8List bytes) {
  if (bytes.length < 22) return false;
  int u16(int offset) => bytes[offset] | (bytes[offset + 1] << 8);
  int u32(int offset) => u16(offset) | (u16(offset + 2) << 16);
  if (u32(0) != 0x04034b50) return false;
  // ZIP end-of-central-directory is in the last 65,557 bytes. The
  // server writes ordinary bounded ZIP, so reject truncated/ZIP64
  // or unrecognized content instead of sharing it as a DOCX.
  final lower = (bytes.length - 65557).clamp(0, bytes.length).toInt();
  int? end;
  for (var i = bytes.length - 22; i >= lower; i--) {
    if (u32(i) == 0x06054b50 && i + 22 + u16(i + 20) == bytes.length) {
      end = i;
      break;
    }
  }
  if (end == null || u16(end + 4) != 0 || u16(end + 6) != 0) return false;
  final count = u16(end + 10);
  final directorySize = u32(end + 12);
  final directoryOffset = u32(end + 16);
  if (count <= 0 ||
      count > 1024 ||
      u16(end + 8) != count ||
      directoryOffset + directorySize != end) {
    return false;
  }
  var cursor = directoryOffset;
  var contentTypes = false;
  var document = false;
  for (var i = 0; i < count; i++) {
    if (cursor + 46 > end || u32(cursor) != 0x02014b50) return false;
    final nameLength = u16(cursor + 28);
    final extraLength = u16(cursor + 30);
    final commentLength = u16(cursor + 32);
    final localOffset = u32(cursor + 42);
    final next = cursor + 46 + nameLength + extraLength + commentLength;
    if (next > end ||
        localOffset + 30 > directoryOffset ||
        u32(localOffset) != 0x04034b50)
      return false;
    final name = String.fromCharCodes(
      bytes.sublist(cursor + 46, cursor + 46 + nameLength),
    );
    if (name == '[Content_Types].xml') contentTypes = true;
    if (name == 'word/document.xml') document = true;
    cursor = next;
  }
  return cursor == end && contentTypes && document;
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
        builder: (_) => BukuPanduanFormPage(api: widget.api, awal: awal),
      ),
    );
    if (berubah == true && mounted) _kunci.currentState?.muatUlang();
  }

  @override
  Widget build(BuildContext context) {
    final w = _warna(context);
    if (!widget.api.admin && !widget.api.owner) {
      return _Layar(
        judul: 'Buku Panduan',
        child: _kosong(context, 'Akses ditolak', 'Hubungi Admin Manifest.'),
      );
    }
    return _Layar(
      judul: 'Buku Panduan',
      keterangan: 'Panduan, denah, cetak dan DOCX',
      child: Column(
        children: [
          if (widget.api.admin)
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 8, 18, 4),
              child: SizedBox(
                width: double.infinity,
                child: _Tombol(
                  'Panduan baru',
                  ikon: CupertinoIcons.add,
                  utama: true,
                  onTap: () => _bukaForm(),
                ),
              ),
            ),
          Expanded(
            child: _IsiApi(
              key: _kunci,
              muat: () => widget.api.get('/api/guidebooks'),
              bangun: (context, data) {
                final daftar = daftarParitas(data, ['guidebooks']);
                if (daftar.isEmpty) {
                  return _kosong(
                    context,
                    'Belum ada buku panduan',
                    'Panduan perjalanan akan ditampilkan di sini.',
                  );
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
                                teksDari(g, ['title']),
                                style: _judul(w, 16),
                              ),
                              const SizedBox(height: 5),
                              Text(
                                [
                                  teksDari(petaParitas(g['content']), [
                                    'destination',
                                  ]),
                                  teksDari(petaParitas(g['content']), [
                                    'date_text',
                                  ]),
                                ].where((s) => s.isNotEmpty).join(' • '),
                                style: _kecil(w, 13),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

class _PanduanFoto {
  _PanduanFoto(this.oldPath);
  final String oldPath;
  Uint8List? bytes;
  String? filename;
  bool removed = false;

  bool get ada => bytes != null || (!removed && oldPath.isNotEmpty);

  void remove() {
    bytes = null;
    filename = null;
    removed = true;
  }
}

class _PanduanCrew {
  _PanduanCrew(List<String> row, this.oldIndex, String photo)
    : nama = TextEditingController(text: row[0]),
      telepon = TextEditingController(text: row[1]),
      peran = TextEditingController(text: row[2]),
      foto = _PanduanFoto(photo);
  final TextEditingController nama, telepon, peran;
  final int oldIndex;
  final _PanduanFoto foto;
  void dispose() {
    nama.dispose();
    telepon.dispose();
    peran.dispose();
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
  final _content = {
    for (final key in guidebookEditableFields.keys)
      key: TextEditingController(),
  };
  final _seats = List.generate(80, (_) => TextEditingController());
  final _crew = <_PanduanCrew>[];
  final _photos = <String, _PanduanFoto>{};
  bool _loading = true;
  bool _sibuk = false;
  bool _dirty = false;
  String? _galat;
  int get _id => angkaDari(widget.awal ?? {}, ['id']);
  bool get _edit => _id > 0;
  bool get _admin => widget.api.admin;
  bool get _read => _admin || widget.api.owner;
  bool get _ubah => _admin && !_sibuk && !_loading && _galat == null;

  static const _photoLabels = {
    'cover_photo_1': 'Foto sampul 1 (besar)',
    'cover_photo_2': 'Foto sampul 2 (kecil)',
    'bus_photo': 'Foto bus',
    'hotel_photo': 'Foto hotel',
  };

  @override
  void initState() {
    super.initState();
    if (!_read || (!_edit && !_admin)) {
      _loading = false;
      _galat = 'Akses ditolak.';
    } else {
      _muat();
    }
  }

  Future<void> _muat() async {
    setState(() {
      _loading = true;
      _galat = null;
    });
    try {
      final defaults = isiParitas(
        await widget.api.get('/api/guidebooks/defaults'),
      );
      final defaultIsi = petaParitas(defaults['content']);
      if (defaults['title'] is! String ||
          !guidebookEditableFields.keys.every(defaultIsi.containsKey) ||
          !defaultIsi.containsKey('crew') ||
          !defaultIsi.containsKey('participants')) {
        throw const FormatException(
          'Isian bawaan panduan dari server tidak lengkap.',
        );
      }
      if (!mounted) return;
      final data = _edit
          ? isiParitas(await widget.api.get('/api/guidebooks/$_id'))
          : defaults;
      if (data['title'] is! String ||
          data['content'] is! Map ||
          (_edit && angkaDari(data, ['id']) != _id)) {
        throw const FormatException('Isi panduan dari server tidak lengkap.');
      }
      // Rekaman lama mungkin belum punya semua field. Persis web
      // Guidebook::field(), gunakan default hanya untuk kunci yang hilang,
      // bukan menimpa string kosong yang sengaja diisi pengguna.
      final isi = {...defaultIsi, ...petaParitas(data['content'])};
      if (!mounted) return;
      _judulCtrl.text = teksParitas(data['title']);
      for (final e in _content.entries) {
        e.value.text = teksParitas(isi[e.key]);
      }
      final seatNames = guidebookSeatNames('${isi['participants'] ?? ''}', 80);
      for (var i = 0; i < 80; i++) {
        _seats[i].text = seatNames[i];
      }
      for (final c in _crew) {
        c.dispose();
      }
      _crew.clear();
      final crewPhotos = isi['crew_photos'];
      final rows = guidebookCrewRows('${isi['crew'] ?? ''}');
      for (var i = 0; i < rows.length; i++) {
        final oldPath = crewPhotos is List && i < crewPhotos.length
            ? teksParitas(crewPhotos[i])
            : teksParitas(petaParitas(crewPhotos)['$i']);
        _crew.add(_PanduanCrew(rows[i], _edit ? i : -1, oldPath));
      }
      if (_crew.isEmpty) _crew.add(_PanduanCrew(['', '', ''], -1, ''));
      _photos.clear();
      for (final key in _photoLabels.keys) {
        _photos[key] = _PanduanFoto(teksParitas(isi[key]));
      }
      setState(() {
        _loading = false;
        _dirty = false;
      });
    } catch (e) {
      if (mounted) {
        setState(() {
          _loading = false;
          _galat = _pesanGalat(e);
        });
      }
    }
  }

  @override
  void dispose() {
    _judulCtrl.dispose();
    for (final c in [..._content.values, ..._seats]) {
      c.dispose();
    }
    for (final c in _crew) {
      c.dispose();
    }
    super.dispose();
  }

  int? _angka(String k) => int.tryParse(_content[k]!.text.trim());
  int get _total => (_angka('total_seats') ?? 0).clamp(0, 80).toInt();
  int get _awalKursi => (_angka('seat_start') ?? 1).clamp(1, 99).toInt();

  void _ubahIsi([String? _]) {
    if (!_ubah) return;
    setState(() => _dirty = true);
  }

  String? _validasi() {
    if (_judulCtrl.text.trim().isEmpty)
      return 'Judul buku panduan wajib diisi.';
    if (_judulCtrl.text.length > 200) return 'Judul maksimal 200 karakter.';
    if (_crew.isEmpty ||
        _crew.length > 6 ||
        _crew.any((c) => c.nama.text.trim().isEmpty)) {
      return 'Isi nama setiap crew (minimal 1, maksimal 6 orang).';
    }
    const batas = {
      'total_seats': (1, 80),
      'seat_start': (1, 99),
      'seats_left': (0, 4),
      'seats_right': (0, 4),
      'back_row_seats': (0, 8),
    };
    for (final e in batas.entries) {
      final value = _angka(e.key);
      if (value == null || value < e.value.$1 || value > e.value.$2) {
        return '${guidebookEditableFields[e.key]} harus berupa angka sesuai batas.';
      }
    }
    if (_angka('seats_left')! + _angka('seats_right')! < 1) {
      return 'Kursi kiri dan kanan lorong minimal 1.';
    }
    return null;
  }

  Map<String, dynamic> _body() => {
    'title': _judulCtrl.text.trim(),
    'content': {for (final e in _content.entries) e.key: e.value.text.trim()},
    'seat_names': [for (var i = 0; i < _total; i++) _seats[i].text.trim()],
    'crew_members': [
      for (final c in _crew)
        {
          'name': c.nama.text.trim(),
          'phone': c.telepon.text.trim(),
          'role': c.peran.text.trim(),
        },
    ],
    'crew_photo_refs': [for (final c in _crew) c.oldIndex],
    'crew_photo_remove': [for (final c in _crew) c.foto.removed],
    'remove_photos': {for (final e in _photos.entries) e.key: e.value.removed},
  };

  List<GuidebookUpload> _files() => [
    for (final e in _photos.entries)
      if (e.value.bytes != null)
        GuidebookUpload(e.key, e.value.bytes!, e.value.filename!),
    for (var i = 0; i < _crew.length; i++)
      if (_crew[i].foto.bytes != null)
        GuidebookUpload(
          'crew_photos[$i]',
          _crew[i].foto.bytes!,
          _crew[i].foto.filename!,
        ),
  ];

  Future<void> _simpan() async {
    if (!_ubah) return;
    final galat = _validasi();
    if (galat != null) {
      _snack(context, galat);
      return;
    }
    final simpan = widget.api.simpanPanduan;
    if (simpan == null) {
      _snack(context, 'Simpan buku panduan belum tersedia. Hubungi Admin.');
      return;
    }
    setState(() => _sibuk = true);
    try {
      if (_seats.skip(_total).any((c) => c.text.trim().isNotEmpty)) {
        final ok = await _konfirmasi(
          context,
          'Jumlah kursi dikurangi?',
          'Nama peserta di luar jumlah kursi baru tidak ikut tersimpan.',
          tombol: 'Lanjut simpan',
        );
        if (!ok || !mounted) return;
      }
      final files = _files();
      final totalBytes = files.fold<int>(0, (n, f) => n + f.bytes.length);
      if (totalBytes > 16 * 1024 * 1024) {
        _snack(
          context,
          'Total foto maksimal 16 MB. Perkecil beberapa foto terlebih dahulu.',
        );
        return;
      }
      await simpan(
        _edit ? '/api/guidebooks/$_id' : '/api/guidebooks',
        _edit,
        _body(),
        files,
      );
      if (!mounted) return;
      _snack(context, 'Buku panduan tersimpan.');
      Navigator.pop(context, true);
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _ambilFoto(_PanduanFoto foto) async {
    if (!_ubah) return;
    setState(() => _sibuk = true);
    try {
      final file = await ImagePicker().pickImage(
        source: ImageSource.gallery,
        maxWidth: 2048,
        maxHeight: 2048,
        imageQuality: 85,
      );
      if (file == null || !mounted) return;
      if (await file.length() > 5 * 1024 * 1024) {
        throw const FormatException('Foto maksimal 5 MB.');
      }
      final bytes = await file.readAsBytes();
      final ext = _ekstensiFoto(bytes);
      if (ext == null || bytes.length > 5 * 1024 * 1024) {
        throw const FormatException(
          'Gunakan foto JPG, PNG, atau WebP yang valid (maksimal 5 MB).',
        );
      }
      if (!mounted) return;
      setState(() {
        foto.bytes = bytes;
        foto.filename = 'panduan.$ext';
        foto.removed = false;
        _dirty = true;
      });
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  String? _ekstensiFoto(Uint8List b) {
    if (b.length > 3 && b[0] == 0xff && b[1] == 0xd8 && b[2] == 0xff) {
      return 'jpg';
    }
    if (b.length > 8 &&
        const [
          137,
          80,
          78,
          71,
          13,
          10,
          26,
          10,
        ].asMap().entries.every((e) => b[e.key] == e.value)) {
      return 'png';
    }
    if (b.length > 12 &&
        String.fromCharCodes(b.take(4)) == 'RIFF' &&
        String.fromCharCodes(b.skip(8).take(4)) == 'WEBP') {
      return 'webp';
    }
    return null;
  }

  Future<void> _export(bool docx) async {
    if (!_edit || !_read || _sibuk || _loading || _galat != null) return;
    if (_dirty) {
      _snack(context, 'Simpan perubahan sebelum mencetak atau mengunduh.');
      return;
    }
    setState(() => _sibuk = true);
    try {
      if (docx) {
        final unduh = widget.api.unduh;
        final bagikan = widget.api.bagikanBerkas;
        if (unduh == null || bagikan == null) {
          throw const FormatException('Unduhan DOCX belum tersedia.');
        }
        final bytes = await unduh('/api/guidebooks/$_id/docx');
        if (!guidebookDocxValid(bytes)) {
          throw const FormatException(
            'Server tidak mengirim berkas DOCX yang valid.',
          );
        }
        if (!mounted) return;
        await bagikan(
          bytes,
          'buku-panduan-$_id.docx',
          'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        );
      } else {
        final cetak = widget.api.cetak;
        if (cetak == null) {
          throw const FormatException(
            'Cetak PDF belum tersedia di perangkat ini.',
          );
        }
        await cetak('/api/guidebooks/$_id/print?native=1', 'Buku Panduan $_id');
      }
    } catch (e) {
      if (mounted) _snack(context, _pesanGalat(e));
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _hapus() async {
    if (!_ubah || !_edit) return;
    setState(() => _sibuk = true);
    try {
      final ok = await _konfirmasi(
        context,
        'Hapus buku panduan ini?',
        '"${_judulCtrl.text.trim()}" akan dihapus.',
        tombol: 'Hapus',
      );
      if (!ok || !mounted) return;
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

  Widget _field(
    TextEditingController c,
    String label, {
    String? hint,
    int lines = 1,
    int max = 20000,
    bool number = false,
    TextInputType? keyboard,
  }) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: TextField(
      controller: c,
      readOnly: !_ubah,
      maxLength: max,
      maxLines: lines,
      keyboardType: keyboard ?? (number ? TextInputType.number : null),
      inputFormatters: number ? [FilteringTextInputFormatter.digitsOnly] : null,
      onChanged: _ubahIsi,
      decoration: InputDecoration(
        labelText: label,
        hintText: hint,
        counterText: '',
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)),
      ),
    ),
  );

  Widget _isi(String key, {int lines = 1, bool number = false, String? hint}) =>
      _field(
        _content[key]!,
        guidebookEditableFields[key]!,
        lines: lines,
        number: number,
        hint: hint,
      );

  Widget _foto(String label, _PanduanFoto foto) {
    final url = guidebookPhotoUrl(foto.oldPath);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(label, style: _judul(_warna(context), 14)),
          const SizedBox(height: 8),
          if (foto.bytes != null)
            Image.memory(
              foto.bytes!,
              height: 140,
              fit: BoxFit.contain,
              errorBuilder: (_, _, _) =>
                  const Text('Foto tidak bisa dipratinjau.'),
            )
          else if (foto.ada && url != null)
            Image.network(
              url,
              height: 140,
              fit: BoxFit.contain,
              errorBuilder: (_, _, _) =>
                  const Text('Foto tersimpan (pratinjau tidak tersedia).'),
            )
          else
            Text(
              foto.removed
                  ? 'Foto akan dihapus saat disimpan.'
                  : 'Belum ada foto.',
              style: _kecil(_warna(context), 12),
            ),
          if (_admin)
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                OutlinedButton.icon(
                  onPressed: _ubah ? () => _ambilFoto(foto) : null,
                  icon: const Icon(Icons.photo_library_outlined),
                  label: Text(foto.ada ? 'Ganti foto' : 'Pilih foto'),
                ),
                if (foto.ada)
                  TextButton.icon(
                    onPressed: _ubah
                        ? () {
                            setState(() {
                              foto.remove();
                              _dirty = true;
                            });
                          }
                        : null,
                    icon: const Icon(Icons.delete_outline),
                    label: const Text('Hapus foto'),
                  ),
              ],
            ),
        ],
      ),
    );
  }

  Widget _section(String title, List<Widget> children) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: _Kartu(
      child: Material(
        color: Colors.transparent,
        child: ExpansionTile(
          tilePadding: EdgeInsets.zero,
          childrenPadding: const EdgeInsets.only(top: 10),
          title: Text(title, style: _judul(_warna(context), 15)),
          children: children,
        ),
      ),
    ),
  );

  Future<void> _preview() async {
    final body = _body();
    await showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Pratinjau isi panduan'),
        content: SizedBox(
          width: double.maxFinite,
          child: ListView(
            shrinkWrap: true,
            children: [
              Text(teksParitas(body['title'])),
              for (final e in _content.entries)
                if (e.value.text.trim().isNotEmpty)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(guidebookEditableFields[e.key]!),
                    subtitle: Text(e.value.text),
                  ),
              const Divider(),
              const Text('Crew on duty'),
              for (final c in _crew)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(c.nama.text),
                  subtitle: Text('${c.telepon.text} • ${c.peran.text}'),
                ),
              const Divider(),
              const Text('Denah kursi (nomor — nama)'),
              for (var i = 0; i < _total; i++)
                Text('${_awalKursi + i} — ${_seats[i].text}'),
              const SizedBox(height: 10),
              const Text(
                'Ini ringkasan isi. Simpan untuk melihat tata letak lengkap lewat Cetak / Simpan PDF.',
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Tutup'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    if (_loading || _galat != null) {
      return _Layar(
        judul: 'Buku Panduan',
        child: Center(
          child: _loading
              ? const CircularProgressIndicator()
              : Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_galat!, textAlign: TextAlign.center),
                      if (_read && (_edit || _admin))
                        TextButton(
                          onPressed: _muat,
                          child: const Text('Coba lagi'),
                        ),
                    ],
                  ),
                ),
        ),
      );
    }
    return _Layar(
      judul: _edit ? 'Buku Panduan' : 'Panduan Baru',
      keterangan: _admin ? 'Isi dan foto perjalanan' : 'Lihat saja',
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 12, 18, 120),
        children: [
          if (!_edit)
            const Padding(
              padding: EdgeInsets.only(bottom: 12),
              child: Text(
                'Isian awal adalah contoh dari server. Periksa dan sesuaikan dengan perjalanan sebenarnya.',
              ),
            ),
          if (_edit) ...[
            _Tombol(
              'Cetak / Simpan PDF',
              ikon: CupertinoIcons.printer_fill,
              utama: true,
              onTap: _sibuk || _dirty ? null : () => _export(false),
            ),
            const SizedBox(height: 8),
            _Tombol(
              'Unduh DOCX',
              ikon: CupertinoIcons.doc_fill,
              onTap: _sibuk || _dirty ? null : () => _export(true),
            ),
            if (_dirty)
              const Padding(
                padding: EdgeInsets.only(top: 8),
                child: Text(
                  'Simpan perubahan agar dokumen sesuai isian terakhir.',
                ),
              ),
            const SizedBox(height: 16),
          ],
          _field(_judulCtrl, 'Judul panduan *', max: 200),
          _isi('cover_title', lines: 2),
          _isi('cover_subtitle'),
          _isi('destination'),
          _isi('date_text'),
          _section('Foto sampul', [
            _foto(_photoLabels['cover_photo_1']!, _photos['cover_photo_1']!),
            _foto(_photoLabels['cover_photo_2']!, _photos['cover_photo_2']!),
          ]),
          _section('Crew On Duty (${_crew.length}/6)', [
            for (var i = 0; i < _crew.length; i++)
              Column(
                key: ObjectKey(_crew[i]),
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('Crew ${i + 1}', style: _judul(_warna(context), 14)),
                  const SizedBox(height: 6),
                  _field(_crew[i].nama, 'Nama Crew', max: 100),
                  _field(
                    _crew[i].telepon,
                    'No HP Crew',
                    max: 30,
                    keyboard: TextInputType.phone,
                  ),
                  _field(_crew[i].peran, 'Jabatan Crew', max: 60),
                  _foto('Foto Crew ${i + 1}', _crew[i].foto),
                  if (_admin && _crew.length > 1)
                    OutlinedButton(
                      onPressed: _ubah
                          ? () {
                              final c = _crew.removeAt(i);
                              WidgetsBinding.instance.addPostFrameCallback(
                                (_) => c.dispose(),
                              );
                              _ubahIsi();
                            }
                          : null,
                      child: const Text('Hapus crew'),
                    ),
                  const Divider(),
                ],
              ),
            if (_admin)
              OutlinedButton.icon(
                onPressed: _ubah && _crew.length < 6
                    ? () {
                        _crew.add(_PanduanCrew(['', '', ''], -1, ''));
                        _ubahIsi();
                      }
                    : null,
                icon: const Icon(Icons.add),
                label: const Text('Tambah Crew'),
              ),
          ]),
          _section('Itinerary perjalanan', [
            _isi('itinerary_title'),
            _isi('itinerary_route', lines: 3),
            _isi('itinerary', lines: 8, hint: 'Waktu | Agenda | Keterangan'),
            _isi('itinerary_note', lines: 3),
          ]),
          _section('Bus, nomor kursi dan fasilitas', [
            _isi('bus_name'),
            _isi('bus_facilities', lines: 4, hint: 'Satu fasilitas per baris'),
            _foto(_photoLabels['bus_photo']!, _photos['bus_photo']!),
            for (final k in [
              'total_seats',
              'seat_start',
              'seats_left',
              'seats_right',
              'back_row_seats',
            ])
              _isi(k, number: true),
          ]),
          _section('Nama peserta per kursi ($_total)', [
            const Padding(
              padding: EdgeInsets.only(bottom: 10),
              child: Text(
                'Biarkan kursi kosong jika belum ada peserta. Nomor tidak akan bergeser.',
              ),
            ),
            for (var i = 0; i < _total; i++)
              _field(_seats[i], 'Kursi ${_awalKursi + i}', max: 100),
          ]),
          _section('Hotel dan pembagian kamar', [
            _isi('hotel_name'),
            _isi('rooms', lines: 6, hint: 'Kamar | Penghuni, satu per baris'),
            _foto(_photoLabels['hotel_photo']!, _photos['hotel_photo']!),
          ]),
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 10),
            child: Text(
              'Halaman tetap (About, doa, tata tertib, kontak) mengikuti dokumen web dan tidak bisa diubah.',
            ),
          ),
          _Tombol(
            'Pratinjau isi',
            ikon: CupertinoIcons.eye,
            onTap: _sibuk ? null : _preview,
          ),
          if (_admin) ...[
            const SizedBox(height: 10),
            _Tombol(
              _sibuk
                  ? 'Memproses…'
                  : _edit
                  ? 'Simpan perubahan'
                  : 'Buat panduan',
              ikon: CupertinoIcons.checkmark_circle_fill,
              utama: true,
              onTap: _ubah ? _simpan : null,
            ),
            if (_edit) ...[
              const SizedBox(height: 10),
              _Tombol(
                'Hapus panduan ini',
                ikon: CupertinoIcons.trash_fill,
                bahaya: true,
                onTap: _ubah ? _hapus : null,
              ),
            ],
          ],
        ],
      ),
    );
  }
}
