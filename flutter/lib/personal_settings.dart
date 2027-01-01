import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

Map<String, dynamic> _data(dynamic raw) {
  if (raw is! Map || raw['data'] is! Map) {
    throw const FormatException('Jawaban server tidak lengkap.');
  }
  return Map<String, dynamic>.from(raw['data'] as Map);
}

/// Menu web yang punya padanan native dan akses role yang aman.
/// Owner hanya halaman pemantauan dan daftar yang eksplisit baca-saja;
/// Settings/Lainnya tetap permanen dan tidak boleh disembunyikan.
const nativeMenuByRole = <String, List<String>>{
  'operasional': [
    'dashboard',
    'trips',
    'guidebooks',
    'packages',
    'keuangan',
    'notifications',
    'invoice',
    'invoice-advance',
    'penawaran',
    'trash',
    'laporan-trip',
    'pantau',
    'sharelock',
    'team-chat',
  ],
  'marketing': [
    'marketing',
    'ideas',
    'strategy',
    'report',
    'laporan-trip',
    'pantau',
    'sharelock',
    'team-chat',
  ],
  'owner': ['trips', 'invoice-advance', 'marketing', 'ideas', 'report',
    'keuangan', 'laporan-trip', 'pantau', 'sharelock', 'packages', 'guidebooks',
    'invoice', 'penawaran', 'notifications', 'trash', 'dashboard', 'strategy', 'team-chat'],
  'tour_leader': ['tour-leader', 'laporan-trip', 'sharelock', 'team-chat'],
};

/// Default lokal tetap sama seperti sebelum preferensi tersinkronisasi.
/// _more bukan menu web: akses Settings dan Logout wajib selalu tersedia.
List<String> nativeDockKeys(String? role, Iterable<String> chosen) {
  final allowed = nativeMenuByRole[role] ?? const [];
  if (allowed.isEmpty) return const ['_invalid'];
  final selected = <String>[];
  for (final key in chosen) {
    if (allowed.contains(key) &&
        !selected.contains(key) &&
        selected.length < 4) {
      selected.add(key);
    }
  }
  if (selected.isNotEmpty) return [...selected, '_more'];
  return switch (role) {
    'operasional' => const [
      'dashboard',
      'trips',
      '_participants',
      '_reminder',
      '_more',
    ],
    'marketing' => const ['marketing', '_more'],
    _ => const ['sharelock', 'laporan-trip', '_more'],
  };
}

class PersonalMenuSnapshot {
  const PersonalMenuSnapshot({
    required this.role,
    required this.items,
    required this.mainKeys,
    required this.defaults,
    required this.customized,
    required this.maxMain,
  });
  final String role;
  final Map<String, String> items;
  final List<String> mainKeys, defaults;
  final bool customized;
  final int maxMain;

  factory PersonalMenuSnapshot.fromResponse(dynamic raw, String expectedRole) {
    final data = _data(raw);
    if (data['role'] != expectedRole ||
        !nativeMenuByRole.containsKey(expectedRole) ||
        data['items'] is! List ||
        data['main_keys'] is! List ||
        data['defaults'] is! List ||
        data['customized'] is! bool ||
        data['max_main'] != 4) {
      throw const FormatException('Menu akun dari server tidak sesuai.');
    }
    final items = <String, String>{};
    for (final item in data['items'] as List) {
      if (item is Map && item['key'] is String && item['label'] is String) {
        items[item['key'] as String] = item['label'] as String;
      }
    }
    List<String> keys(dynamic raw) => [
      for (final k in raw as List)
        if (k is String && items.containsKey(k)) k,
    ];
    return PersonalMenuSnapshot(
      role: expectedRole,
      items: items,
      mainKeys: keys(data['main_keys']),
      defaults: keys(data['defaults']),
      customized: data['customized'] as bool,
      maxMain: 4,
    );
  }

  Map<String, String> get nativeItems => {
    for (final e in items.entries)
      if (nativeMenuByRole[role]!.contains(e.key)) e.key: e.value,
  };

  List<String> get nativeSelected => [
    for (final key in mainKeys)
      if (nativeItems.containsKey(key)) key,
  ];
}

class MenuUtamaPage extends StatefulWidget {
  const MenuUtamaPage({
    super.key,
    required this.role,
    required this.load,
    required this.save,
    required this.reset,
    required this.onChanged,
  });
  final String role;
  final Future<dynamic> Function() load, reset;
  final Future<dynamic> Function(List<String>) save;
  final ValueChanged<PersonalMenuSnapshot> onChanged;
  @override
  State<MenuUtamaPage> createState() => _MenuUtamaPageState();
}

class _MenuUtamaPageState extends State<MenuUtamaPage> {
  PersonalMenuSnapshot? _snapshot;
  final _picked = <String>{};
  bool _busy = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final snapshot = PersonalMenuSnapshot.fromResponse(
        await widget.load(),
        widget.role,
      );
      if (!mounted) return;
      setState(() {
        _snapshot = snapshot;
        _picked
          ..clear()
          ..addAll(snapshot.nativeSelected);
      });
    } catch (e) {
      if (mounted)
        setState(
          () => _error =
              'Menu belum dapat dimuat. Periksa koneksi lalu coba lagi.',
        );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _apply({bool reset = false}) async {
    final snapshot = _snapshot;
    if (_busy || snapshot == null) return;
    if (!reset && (_picked.isEmpty || _picked.length > snapshot.maxMain)) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Pilih minimal 1 menu utama dan maksimal 4.'),
        ),
      );
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final updated = PersonalMenuSnapshot.fromResponse(
        reset
            ? await widget.reset()
            : await widget.save([
                for (final key in snapshot.nativeItems.keys)
                  if (_picked.contains(key)) key,
              ]),
        widget.role,
      );
      if (!mounted) return;
      setState(() {
        _snapshot = updated;
        _picked
          ..clear()
          ..addAll(updated.nativeSelected);
      });
      widget.onChanged(updated);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            reset ? 'Menu bawaan dikembalikan.' : 'Menu utama tersimpan.',
          ),
        ),
      );
    } catch (e) {
      if (mounted)
        setState(
          () => _error = 'Perubahan belum terkonfirmasi. Periksa kembali setelah koneksi stabil.',
        );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final snapshot = _snapshot;
    return Scaffold(
      appBar: AppBar(title: const Text('Menu utama')),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(18, 16, 18, 36),
          children: [
            const Text(
              'Pilih hingga 4 menu untuk navigasi cepat. Lainnya dan pengaturan akun selalu tersedia.',
            ),
            const SizedBox(height: 8),
            const Text(
              'Pilihan disimpan pada akun dan juga mengatur menu utama di web. Aplikasi hanya menampilkan menu native yang sesuai peran.',
            ),
            if (_busy) const LinearProgressIndicator(),
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(
                _error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
              TextButton(
                onPressed: _busy ? null : _load,
                child: const Text('Muat ulang'),
              ),
            ],
            if (snapshot != null) ...[
              const SizedBox(height: 12),
              Text('${_picked.length}/${snapshot.maxMain} dipilih'),
              if (snapshot.mainKeys.any(
                (k) => !snapshot.nativeItems.containsKey(k),
              ))
                const Text(
                  'Sebagian menu pilihan web tidak dapat dipasang di dock aplikasi; simpan untuk menyelaraskan pilihan native.',
                ),
              for (final entry in snapshot.nativeItems.entries)
                CheckboxListTile(
                  key: ValueKey('menu-${entry.key}'),
                  title: Text(entry.value),
                  value: _picked.contains(entry.key),
                  onChanged:
                      _busy ||
                          (!_picked.contains(entry.key) &&
                              _picked.length >= snapshot.maxMain)
                      ? null
                      : (value) => setState(() {
                          if (value == true) {
                            _picked.add(entry.key);
                          } else {
                            _picked.remove(entry.key);
                          }
                        }),
                ),
              const SizedBox(height: 16),
              FilledButton(
                onPressed: _busy || _picked.isEmpty ? null : () => _apply(),
                child: const Text('Simpan menu utama'),
              ),
              OutlinedButton(
                onPressed: _busy ? null : () => _apply(reset: true),
                child: const Text('Kembali ke menu bawaan'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

typedef SimpanProfilTl = Future<dynamic> Function(
  Map<String, String> fields,
  Uint8List? photo,
  String? filename,
);

class ProfilSayaPage extends StatefulWidget {
  const ProfilSayaPage({
    super.key,
    required this.role,
    required this.load,
    required this.loadPhoto,
    required this.save,
    this.username,
  });
  final String? role, username;
  final Future<dynamic> Function() load;
  final Future<Uint8List> Function() loadPhoto;
  final SimpanProfilTl save;
  @override
  State<ProfilSayaPage> createState() => _ProfilSayaPageState();
}

class _ProfilSayaPageState extends State<ProfilSayaPage> {
  final _nama = TextEditingController();
  final _wa = TextEditingController();
  final _pengalaman = TextEditingController();
  String _username = '', _roleLabel = '';
  Uint8List? _oldPhoto, _newPhoto;
  String? _filename;
  bool _hasPhoto = false, _loading = true, _busy = false, _ready = false;
  String? _error;

  bool get _allowed => nativeMenuByRole.containsKey(widget.role);
  bool get _tl => widget.role == 'tour_leader';

  @override
  void initState() {
    super.initState();
    if (_allowed) {
      _load();
    } else {
      _loading = false;
      _error = 'Profil hanya tersedia untuk akun yang sudah login.';
    }
  }

  @override
  void dispose() {
    _nama.dispose();
    _wa.dispose();
    _pengalaman.dispose();
    super.dispose();
  }

  void _applyData(dynamic raw) {
    final data = _data(raw);
    if (data['role'] != widget.role ||
        data['name'] is! String ||
        data['username'] is! String ||
        (widget.username != null && data['username'] != widget.username) ||
        data['has_photo'] is! bool) {
      throw const FormatException('Profil akun dari server tidak sesuai.');
    }
    _nama.text = data['name'] as String;
    _username = data['username'] as String;
    _roleLabel = (data['role_label'] ?? '').toString();
    _wa.text = (data['whatsapp'] ?? '').toString();
    _pengalaman.text = (data['experience'] ?? '').toString();
    _hasPhoto = data['has_photo'] as bool;
    _newPhoto = null;
    _filename = null;
    _oldPhoto = null;
  }

  Future<void> _load() async {
    if (!_allowed) return;
    setState(() {
      _loading = true;
      _error = null;
      _ready = false;
    });
    try {
      final raw = await widget.load();
      if (!mounted) return;
      setState(() {
        _applyData(raw);
        _ready = true;
      });
      await _fetchPhoto();
    } catch (e) {
      if (mounted)
        setState(
          () => _error =
              'Profil belum dapat dimuat. Periksa koneksi lalu coba lagi.',
        );
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _fetchPhoto() async {
    if (!_hasPhoto) return;
    try {
      final bytes = await widget.loadPhoto();
      if (_photoExtension(bytes) == null || bytes.length > 10 * 1024 * 1024)
        return;
      if (mounted) setState(() => _oldPhoto = bytes);
    } catch (_) {
      // Data profil tetap dapat dibuka; avatar menggunakan fallback.
    }
  }

  String? _photoExtension(Uint8List b) {
    if (b.length > 3 && b[0] == 255 && b[1] == 216 && b[2] == 255) return 'jpg';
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
        ].asMap().entries.every((e) => b[e.key] == e.value))
      return 'png';
    if (b.length > 12 &&
        String.fromCharCodes(b.take(4)) == 'RIFF' &&
        String.fromCharCodes(b.skip(8).take(4)) == 'WEBP')
      return 'webp';
    return null;
  }

  Future<void> _choosePhoto() async {
    if (_busy || !_ready) return;
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.camera_alt_outlined),
              title: const Text('Ambil foto'),
              onTap: () => Navigator.pop(ctx, ImageSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.image_outlined),
              title: const Text('Pilih dari galeri'),
              onTap: () => Navigator.pop(ctx, ImageSource.gallery),
            ),
          ],
        ),
      ),
    );
    if (source == null || !mounted || _busy) return;
    setState(() => _busy = true);
    try {
      final result = await ImagePicker().pickImage(
        source: source,
        maxWidth: 2048,
        maxHeight: 2048,
        imageQuality: 85,
      );
      if (result == null || !mounted) return;
      if (await result.length() > 10 * 1024 * 1024) {
        throw const FormatException('Foto maksimal 10 MB.');
      }
      final bytes = await result.readAsBytes();
      final ext = _photoExtension(bytes);
      if (ext == null || bytes.length > 10 * 1024 * 1024)
        throw const FormatException(
          'Gunakan foto JPG, PNG, atau WebP maksimal 10 MB.',
        );
      if (!mounted) return;
      setState(() {
        _newPhoto = bytes;
        _filename = 'profil.$ext';
      });
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              e is FormatException
                  ? e.message
                  : 'Foto gagal dibuka. Coba lagi.',
            ),
          ),
        );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _save() async {
    if (!_allowed || !_ready || _busy) return;
    if (!_tl && _newPhoto == null) return;
    if (_tl && _nama.text.trim().isEmpty) {
      ScaffoldMessenger.of(context)
          .showSnackBar(const SnackBar(content: Text('Nama wajib diisi.')));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final saved = await widget.save(
        {
          if (_tl) ...{
            'name': _nama.text.trim(),
            'whatsapp': _wa.text.trim(),
            'experience': _pengalaman.text.trim(),
          },
        },
        _newPhoto,
        _filename,
      );
      if (!mounted) return;
      setState(() => _applyData(saved));
      await _fetchPhoto();
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(const SnackBar(content: Text('Profil kamu tersimpan.')));
    } catch (e) {
      if (mounted) setState(() => _error = 'Profil belum terkonfirmasi: $e');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final foto = _newPhoto ?? _oldPhoto;
    return Scaffold(
      appBar: AppBar(title: const Text('Profil Saya')),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(18, 16, 18, 40),
          children: [
            Text(
              _tl
                  ? 'Foto, nama, WhatsApp, dan pengalaman tampil pada Pantau Lapangan untuk tim Barokah.'
                  : 'Ubah foto profil akun sendiri. Nama dan identitas akun tidak dapat diubah di sini.',
            ),
            if (_loading) const LinearProgressIndicator(),
            if (_error != null) ...[
              const SizedBox(height: 10),
              Text(
                _error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
              if (!_ready && _allowed)
                TextButton(
                  onPressed: _loading ? null : _load,
                  child: const Text('Muat ulang'),
                ),
            ],
            if (_ready) ...[
              const SizedBox(height: 20),
              Center(
                child: SizedBox(
                  width: 104,
                  height: 104,
                  child: ClipOval(
                    child: foto == null
                        ? const ColoredBox(
                            color: Color(0xFFE5F5FF),
                            child: Icon(
                              Icons.person,
                              size: 52,
                              color: Color(0xFF006AA8),
                            ),
                          )
                        : Image.memory(
                            foto,
                            fit: BoxFit.cover,
                            errorBuilder: (_, _, _) =>
                                const Icon(Icons.person, size: 52),
                          ),
                  ),
                ),
              ),
              if (_hasPhoto && foto == null)
                const Center(
                  child: Text('Foto tersimpan; pratinjau belum tersedia.'),
                ),
              const SizedBox(height: 12),
              Center(child: Text('$_roleLabel • $_username')),
              OutlinedButton.icon(
                icon: const Icon(Icons.add_a_photo_outlined),
                onPressed: _busy ? null : _choosePhoto,
                label: Text(
                  foto != null || _hasPhoto
                      ? 'Ganti foto profil'
                      : 'Tambah foto profil',
                ),
              ),
              if (_newPhoto != null)
                TextButton(
                  onPressed: _busy
                      ? null
                      : () => setState(() {
                          _newPhoto = null;
                          _filename = null;
                        }),
                  child: const Text('Batalkan foto baru'),
                ),
              const SizedBox(height: 16),
              if (_tl) ...[
                TextField(
                  key: const Key('tl-profile-name'),
                  controller: _nama,
                  enabled: !_busy,
                  maxLength: 255,
                  decoration: const InputDecoration(
                    labelText: 'Nama',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                TextField(
                  key: const Key('tl-profile-wa'),
                  controller: _wa,
                  enabled: !_busy,
                  maxLength: 20,
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(
                    labelText: 'Nomor WhatsApp',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                TextField(
                  key: const Key('tl-profile-experience'),
                  controller: _pengalaman,
                  enabled: !_busy,
                  maxLength: 2000,
                  maxLines: 4,
                  decoration: const InputDecoration(
                    labelText: 'Pengalaman',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 16),
              ] else ...[
                Text(
                  _nama.text,
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 16),
              ],
              FilledButton(
                onPressed: _busy || (!_tl && _newPhoto == null) ? null : _save,
                child: Text(_busy ? 'Memproses…' : 'Simpan Profil'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
