import 'dart:async';
import 'dart:io';
import 'dart:math';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

const _blue = Color(0xFF008DCE);
const _ink = Color(0xFF123449);
const _line = Color(0xFFD7EAF4);

String chatUuid() {
  final random = Random.secure();
  final bytes = List<int>.generate(16, (_) => random.nextInt(256));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  final hex = bytes.map((e) => e.toRadixString(16).padLeft(2, '0')).join();
  return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
}

Map<String, dynamic> _map(dynamic x) =>
    x is Map ? Map<String, dynamic>.from(x) : {};
List<Map<String, dynamic>> _rows(dynamic x) => x is List
    ? x.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList()
    : [];
int _id(dynamic x) => int.tryParse('$x') ?? 0;

class TeamChatApi {
  const TeamChatApi({
    required this.get,
    required this.post,
    required this.put,
    required this.upload,
    required this.openSnap,
    required this.identity,
  });
  final Future<dynamic> Function(String) get;
  final Future<dynamic> Function(String, Map<String, dynamic>) post, put;
  final Future<dynamic> Function(String, Map<String, String>, Uint8List) upload;
  final Future<Uint8List> Function(String) openSnap;
  final String Function() identity;
}

class TeamChatPage extends StatefulWidget {
  const TeamChatPage({super.key, required this.api, this.inDock = false});
  final TeamChatApi api;
  final bool inDock;
  @override
  State<TeamChatPage> createState() => _TeamChatPageState();
}

class _TeamChatPageState extends State<TeamChatPage>
    with WidgetsBindingObserver {
  final _scroll = ScrollController();
  final _text = TextEditingController();
  String _query = '';
  final _messages = <int, Map<String, dynamic>>{};
  List<Map<String, dynamic>> _groups = [];
  Map<String, dynamic>? _group;
  Timer? _poll, _viewTimer;
  bool _loading = false,
      _sending = false,
      _active = true,
      _older = false,
      _loadingGroups = false;
  String _error = '', _identity = '';
  int _generation = 0, _me = 0;
  String? _pendingTextKey, _pendingText;
  MemoryImage? _viewImage, _previewImage;
  BuildContext? _snapContext;
  String get _root => '/api/team-chat';
  bool get _valid =>
      mounted && widget.api.identity() == _identity && _identity.isNotEmpty;

  @override
  void initState() {
    super.initState();
    _identity = widget.api.identity();
    WidgetsBinding.instance.addObserver(this);
    unawaited(_loadGroups());
    _poll = Timer.periodic(const Duration(seconds: 6), (_) {
      if (_valid &&
          _active &&
          (ModalRoute.of(context)?.isCurrent ?? true) &&
          TickerMode.of(context)) {
        unawaited(_refresh());
      }
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _active = state == AppLifecycleState.resumed;
    if (!_active) {
      _closeViewing();
    } else if (_valid)
      unawaited(_refresh());
  }

  @override
  void dispose() {
    _poll?.cancel();
    _viewTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    _text.dispose();
    _scroll.dispose();
    _viewImage?.evict();
    _previewImage?.evict();
    super.dispose();
  }

  void _fail(Object e) {
    if (_valid) setState(() => _error = '$e');
  }

  Future<void> _loadGroups() async {
    if (!_valid || _loadingGroups) return;
    _loadingGroups = true;
    try {
      final r = _map(await widget.api.get('$_root/groups'));
      if (!_valid) return;
      final items = _rows(r['data']);
      setState(() {
        _groups = items;
        _me = _id(r['me']);
        if (_group != null &&
            !items.any((g) => _id(g['id']) == _id(_group!['id']))) {
          _generation++;
          _group = null;
          _messages.clear();
          _error = 'Akses grup sudah berakhir.';
        }
      });
    } catch (e) {
      _fail(e);
    } finally {
      _loadingGroups = false;
    }
  }

  Future<void> _refresh() async {
    await _loadGroups();
    await _loadMessages();
  }

  Future<void> _openGroup(Map<String, dynamic> group) async {
    final id = _id(group['id']);
    if (id <= 0 || !_valid) return;
    final generation = ++_generation;
    setState(() {
      _group = group;
      _messages.clear();
      _older = false;
      _error = '';
      _text.clear();
      _pendingTextKey = null;
    });
    try {
      final detail = _map(await widget.api.get('$_root/groups/$id'));
      if (!_valid || generation != _generation) return;
      setState(() => _group = detail);
      await _loadMessages(initial: true);
    } catch (e) {
      _fail(e);
    }
  }

  Future<void> _loadMessages({bool initial = false, bool older = false}) async {
    if (!_valid || _group == null || _loading) return;
    final gen = _generation, id = _id(_group!['id']);
    _loading = true;
    try {
      final ids = _messages.keys.toList()..sort();
      final cursor = older && ids.isNotEmpty
          ? '?before=${ids.first}'
          : !initial && ids.isNotEmpty
          ? '?after=${ids.last}'
          : '';
      final r = _map(await widget.api.get('$_root/groups/$id/messages$cursor'));
      if (!_valid || gen != _generation) return;
      final rows = _rows(r['data']);
      setState(() {
        for (final m in rows) {
          if (_id(m['id']) > 0) _messages[_id(m['id'])] = m;
        }
        if (initial || older) _older = r['more'] == true;
      });
      if (!older && rows.isNotEmpty) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted && _scroll.hasClients)
            _scroll.jumpTo(_scroll.position.maxScrollExtent);
        });
        await widget.api.post('$_root/groups/$id/read', {
          'last_id': _messages.keys.reduce(max),
        });
      }
    } catch (e) {
      _fail(e);
    } finally {
      _loading = false;
    }
  }

  Future<void> _send() async {
    final text = _text.text.trim();
    if (!_valid || _group == null || _sending || text.isEmpty) return;
    final id = _id(_group!['id']), gen = _generation;
    final key = _pendingText == text && _pendingTextKey != null
        ? _pendingTextKey!
        : chatUuid();
    _pendingText = text;
    _pendingTextKey = key;
    setState(() {
      _sending = true;
      _error = '';
    });
    try {
      await widget.api.post('$_root/groups/$id/messages', {
        'kind': 'text',
        'body': text,
        'client_id': key,
      });
      if (!_valid || gen != _generation) return;
      _text.clear();
      _pendingTextKey = null;
      await _loadMessages();
    } catch (e) {
      _fail(e);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _groupDialog({bool editing = false}) async {
    try {
      final generation = _generation;
      final people = _rows(_map(await widget.api.get('$_root/people'))['data']);
      if (!_valid || generation != _generation) return;
      final detail = editing && _group != null
          ? _map(await widget.api.get('$_root/groups/${_id(_group!['id'])}'))
          : <String, dynamic>{};
      if (!_valid || generation != _generation) return;
      final selected = _rows(detail['members'])
          .map((e) => _id(e['id']))
          .where((id) => id != _me)
          .toSet();
      final name = TextEditingController(text: '${detail['name'] ?? ''}');
      if (editing && detail['can_manage'] != true) {
        await showDialog<void>(
          context: context,
          builder: (ctx) => AlertDialog(
            title: const Text('Anggota grup'),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  for (final p in _rows(detail['members']))
                    ListTile(title: Text('${p['name']}')),
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(ctx),
                child: const Text('Tutup'),
              ),
            ],
          ),
        );
        name.dispose();
        return;
      }
      bool saving = false;
      String error = '';
      final clientId = chatUuid();
      final saved = await showDialog<int>(
        context: context,
        builder: (ctx) => StatefulBuilder(
          builder: (ctx, setDialog) => AlertDialog(
            title: Text(editing ? 'Kelola anggota' : 'Buat grup'),
            content: SizedBox(
              width: 400,
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    if (!editing)
                      TextField(
                        controller: name,
                        maxLength: 100,
                        decoration: const InputDecoration(
                          labelText: 'Nama grup',
                          hintText: 'Contoh: Tim Operasional',
                        ),
                      ),
                    const Text(
                      'Anggota baru hanya melihat pesan setelah ditambahkan.',
                      style: TextStyle(fontSize: 12, color: Colors.blueGrey),
                    ),
                    for (final p in people.where((p) => _id(p['id']) != _me))
                      CheckboxListTile(
                        dense: true,
                        contentPadding: EdgeInsets.zero,
                        title: Text('${p['name']}'),
                        value: selected.contains(_id(p['id'])),
                        onChanged: saving
                            ? null
                            : (v) => setDialog(
                                () => v == true
                                    ? selected.add(_id(p['id']))
                                    : selected.remove(_id(p['id'])),
                              ),
                      ),
                    if (error.isNotEmpty)
                      Text(error, style: const TextStyle(color: Colors.red)),
                  ],
                ),
              ),
            ),
            actions: [
              TextButton(
                onPressed: saving ? null : () => Navigator.pop(ctx),
                child: const Text('Batal'),
              ),
              FilledButton(
                onPressed: saving
                    ? null
                    : () async {
                        if (!_valid ||
                            selected.isEmpty ||
                            (!editing && name.text.trim().isEmpty)) {
                          setDialog(
                            () => error =
                                'Isi nama dan pilih minimal satu anggota lain.',
                          );
                          return;
                        }
                        setDialog(() => saving = true);
                        try {
                          final result = _map(
                            editing
                                ? await widget.api.put(
                                    '$_root/groups/${_id(_group!['id'])}/members',
                                    {'members': selected.toList()},
                                  )
                                : await widget.api.post('$_root/groups', {
                                    'name': name.text.trim(),
                                    'members': selected.toList(),
                                    'client_id': clientId,
                                  }),
                          );
                          if (ctx.mounted && _valid)
                            Navigator.pop(ctx, _id(result['id']));
                        } catch (e) {
                          if (ctx.mounted) setDialog(() => error = '$e');
                        } finally {
                          if (ctx.mounted) setDialog(() => saving = false);
                        }
                      },
                child: Text(saving ? 'Menyimpan…' : 'Simpan'),
              ),
            ],
          ),
        ),
      );
      name.dispose();
      if (saved != null && saved > 0 && _valid) {
        await _loadGroups();
        final matches = _groups.where((g) => _id(g['id']) == saved);
        if (matches.isNotEmpty) await _openGroup(matches.first);
      }
    } catch (e) {
      _fail(e);
    }
  }

  void _closeViewing() {
    _viewTimer?.cancel();
    final ctx = _snapContext;
    if (ctx != null && ctx.mounted) Navigator.of(ctx).pop();
    _snapContext = null;
    _viewImage?.evict();
    _viewImage = null;
  }

  Future<void> _openSnap(Map<String, dynamic> message) async {
    if (!_valid ||
        _group == null ||
        message['can_open'] != true ||
        _expired(message))
      return;
    final once = message['kind'] == 'once',
        id = _id(_group!['id']),
        mid = _id(message['id']),
        gen = _generation;
    if (once) {
      final confirm = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Buka sekali lihat?'),
          content: const Text('Snap tidak bisa dibuka ulang setelah dibuka.'),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Buka'),
            ),
          ],
        ),
      );
      if (confirm != true || !_valid || gen != _generation) return;
    }
    if (message['can_open'] != true) return;
    setState(() => message['can_open'] = false);
    try {
      final bytes = await widget.api.openSnap('$_root/groups/$id/snaps/$mid');
      if (!_valid || gen != _generation || !_active) return;
      if (once) setState(() => message['opened'] = true);
      final image = MemoryImage(bytes);
      _viewImage = image;
      await showDialog<void>(
        context: context,
        barrierDismissible: false,
        builder: (ctx) {
          _snapContext = ctx;
          if (once)
            _viewTimer ??= Timer(const Duration(seconds: 10), _closeViewing);
          return AlertDialog(
            title: Text(once ? 'Snap sekali lihat' : 'Snap 24 jam'),
            content: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                SizedBox(
                  height: min(360.0, MediaQuery.sizeOf(ctx).height * .45),
                  child: Image(image: image, fit: BoxFit.contain),
                ),
                const SizedBox(height: 10),
                Text(
                  once
                      ? 'Ditutup otomatis setelah 10 detik. Tangkapan layar tidak dijamin terblokir.'
                      : 'Berlaku 24 jam dari waktu kirim.',
                  style: const TextStyle(fontSize: 12),
                ),
              ],
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(ctx),
                child: const Text('Tutup'),
              ),
            ],
          );
        },
      );
      if (!once && _valid && gen == _generation)
        setState(() => message['can_open'] = true);
    } catch (e) {
      _fail(e);
      await _loadMessages(initial: true);
    } finally {
      _viewTimer?.cancel();
      _viewTimer = null;
      _snapContext = null;
      _viewImage?.evict();
      _viewImage = null;
    }
  }

  Future<void> _capture() async {
    if (!_valid || _group == null || _sending) return;
    final groupId = _id(_group!['id']), gen = _generation;
    XFile? shot;
    try {
      shot = await ImagePicker().pickImage(
        source: ImageSource.camera,
        preferredCameraDevice: CameraDevice.rear,
        maxWidth: 1280,
        maxHeight: 1280,
        imageQuality: 85,
      );
      if (shot == null) return;
      final bytes = await shot.readAsBytes();
      if (!_valid ||
          gen != _generation ||
          bytes.isEmpty ||
          bytes.length > 6 * 1024 * 1024) {
        if (_valid) _fail('Foto terlalu besar atau sesi sudah berubah.');
        return;
      }
      final image = MemoryImage(bytes);
      _previewImage = image;
      String mode = 'once', error = '';
      bool sending = false;
      final key = chatUuid();
      final sent = await showDialog<bool>(
        context: context,
        barrierDismissible: false,
        builder: (ctx) => StatefulBuilder(
          builder: (ctx, ss) {
            return AlertDialog(
              title: const Text('Kirim Snap'),
              content: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Image(image: image, height: 250, fit: BoxFit.contain),
                    const SizedBox(height: 12),
                    Wrap(
                      spacing: 8,
                      children: [
                        ChoiceChip(
                          label: const Text('Sekali lihat'),
                          selected: mode == 'once',
                          onSelected: sending
                              ? null
                              : (_) => ss(() => mode = 'once'),
                        ),
                        ChoiceChip(
                          label: const Text('24 jam'),
                          selected: mode == 'snap24',
                          onSelected: sending
                              ? null
                              : (_) => ss(() => mode = 'snap24'),
                        ),
                      ],
                    ),
                    if (error.isNotEmpty)
                      Text(error, style: const TextStyle(color: Colors.red)),
                  ],
                ),
              ),
              actions: [
                TextButton(
                  onPressed: sending ? null : () => Navigator.pop(ctx, false),
                  child: const Text('Batal'),
                ),
                FilledButton(
                  onPressed: sending
                      ? null
                      : () async {
                          if (!_valid || gen != _generation) return;
                          ss(() => sending = true);
                          try {
                            await widget.api.upload(
                              '$_root/groups/$groupId/messages',
                              {'kind': mode, 'client_id': key},
                              bytes,
                            );
                            if (ctx.mounted && _valid) Navigator.pop(ctx, true);
                          } catch (e) {
                            if (ctx.mounted) ss(() => error = '$e (coba lagi)');
                          } finally {
                            if (ctx.mounted) ss(() => sending = false);
                          }
                        },
                  child: Text(sending ? 'Mengirim…' : 'Kirim Snap'),
                ),
              ],
            );
          },
        ),
      );
      if (sent == true && _valid && gen == _generation) await _loadMessages();
    } catch (e) {
      _fail(e);
    } finally {
      _previewImage?.evict();
      _previewImage = null;
      if (shot != null) {
        try {
          await File(shot.path).delete();
        } catch (_) {}
      }
    }
  }

  Widget _avatar(String name, {double radius = 22}) => CircleAvatar(
    radius: radius,
    backgroundColor: _blue,
    foregroundColor: Colors.white,
    child: Text(
      name
          .trim()
          .split(RegExp(r'\s+'))
          .where((s) => s.isNotEmpty)
          .take(2)
          .map((s) => s[0])
          .join()
          .toUpperCase(),
      style: const TextStyle(fontWeight: FontWeight.w700),
    ),
  );
  Widget _groupsView() => ListView(
    padding: const EdgeInsets.fromLTRB(16, 10, 16, 36),
    children: [
      Row(
        children: [
          const Expanded(
            child: Text(
              'Grup Anda',
              style: TextStyle(
                fontSize: 20,
                fontWeight: FontWeight.w800,
                color: _ink,
              ),
            ),
          ),
          FilledButton.icon(
            onPressed: () => _groupDialog(),
            icon: const Icon(Icons.add),
            label: const Text('Buat grup'),
          ),
        ],
      ),
      const SizedBox(height: 8),
      const Text(
        'Obrolan privat • Snap sekali lihat & 24 jam',
        style: TextStyle(color: Colors.blueGrey, fontSize: 12),
      ),
      const SizedBox(height: 14),
      TextField(
        onChanged: (value) => setState(() => _query = value),
        decoration: InputDecoration(
          prefixIcon: const Icon(Icons.search),
          hintText: 'Cari grup...',
          filled: true,
          fillColor: Colors.white,
          border: OutlineInputBorder(
            borderRadius: BorderRadius.circular(15),
            borderSide: const BorderSide(color: _line),
          ),
        ),
      ),
      const SizedBox(height: 10),
      if (_groups.isEmpty)
        const Card(
          child: Padding(
            padding: EdgeInsets.all(22),
            child: Text(
              'Belum ada grup. Buat grup pertama untuk mengobrol bersama tim.',
            ),
          ),
        ),
      for (final g in _groups.where(
        (g) => '${g['name']}'.toLowerCase().contains(_query.toLowerCase()),
      ))
        Card(
          color: Colors.white,
          elevation: 0,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(15),
            side: const BorderSide(color: _line),
          ),
          child: ListTile(
            onTap: () => _openGroup(g),
            leading: _avatar('${g['name']}'),
            title: Text(
              '${g['name']}',
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            subtitle: Text(
              '${g['preview'] ?? 'Belum ada pesan'}',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: Colors.blueGrey, fontSize: 12),
            ),
            trailing: _id(g['unread']) > 0
                ? Badge(label: Text('${g['unread']}'))
                : const Icon(Icons.chevron_right),
          ),
        ),
    ],
  );
  bool _expired(Map<String, dynamic> m) =>
      m['expired'] == true ||
      (DateTime.tryParse('${m['expires_at'] ?? ''}')
              ?.isBefore(DateTime.now()) ??
          false);
  String _time(Map<String, dynamic> m) {
    final d = DateTime.tryParse('${m['created_at'] ?? ''}');
    if (d == null) return '';
    final w = d.toUtc().add(const Duration(hours: 7));
    return '${w.hour.toString().padLeft(2, '0')}:${w.minute.toString().padLeft(2, '0')} WIB';
  }

  Widget _bubble(Map<String, dynamic> m) {
    final mine = m['mine'] == true;
    final text = m['kind'] == 'text';
    return Align(
      alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
      child: ConstrainedBox(
        constraints: BoxConstraints(
          maxWidth: MediaQuery.sizeOf(context).width * .80,
        ),
        child: Column(
          crossAxisAlignment: mine
              ? CrossAxisAlignment.end
              : CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 4),
              child: Text(
                mine ? 'Anda' : '${m['sender_name']}',
                style: const TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                  color: _blue,
                ),
              ),
            ),
            Container(
              margin: const EdgeInsets.symmetric(vertical: 3),
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              decoration: BoxDecoration(
                color: mine ? const Color(0xFFDDF4FF) : Colors.white,
                border: Border.all(color: _line),
                borderRadius: BorderRadius.circular(16),
              ),
              child: text
                  ? Text(
                      '${m['body']}',
                      style: const TextStyle(color: _ink, fontSize: 14),
                    )
                  : InkWell(
                      onTap: m['can_open'] == true && !_expired(m)
                          ? () => _openSnap(m)
                          : null,
                      borderRadius: BorderRadius.circular(12),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Container(
                            width: 39,
                            height: 39,
                            decoration: BoxDecoration(
                              color: m['kind'] == 'once'
                                  ? const Color(0xFFFFF3D8)
                                  : const Color(0xFFE2F5FF),
                              borderRadius: BorderRadius.circular(11),
                            ),
                            child: Icon(
                              Icons.photo_camera_outlined,
                              color: m['kind'] == 'once'
                                  ? const Color(0xFFA57400)
                                  : _blue,
                              size: 21,
                            ),
                          ),
                          const SizedBox(width: 10),
                          Flexible(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(
                                  m['kind'] == 'once'
                                      ? 'Snap sekali lihat'
                                      : 'Snap 24 jam',
                                  style: const TextStyle(
                                    color: _ink,
                                    fontWeight: FontWeight.w700,
                                    fontSize: 13,
                                  ),
                                ),
                                Text(
                                  _expired(m)
                                      ? 'Kedaluwarsa'
                                      : m['opened'] == true
                                      ? 'Sudah dibuka'
                                      : mine && m['kind'] == 'once'
                                      ? 'Terkirim'
                                      : 'Ketuk untuk melihat',
                                  style: const TextStyle(
                                    color: Colors.blueGrey,
                                    fontSize: 11,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
            ),
            Text(
              _time(m),
              style: const TextStyle(color: Colors.blueGrey, fontSize: 10),
            ),
            const SizedBox(height: 9),
          ],
        ),
      ),
    );
  }

  Widget _conversation() => Column(
    children: [
      Material(
        color: Colors.white,
        child: ListTile(
          leading: IconButton(
            icon: const Icon(
              Icons.arrow_back_ios_new_rounded,
              size: 20,
              color: _ink,
            ),
            onPressed: () => setState(() {
              _generation++;
              _group = null;
              _messages.clear();
              _text.clear();
            }),
          ),
          title: Row(
            children: [
              _avatar('${_group!['name']}', radius: 18),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '${_group!['name']}',
                      style: const TextStyle(
                        fontWeight: FontWeight.w800,
                        color: _ink,
                      ),
                    ),
                    Text(
                      '${_rows(_group!['members']).length} anggota • privat',
                      style: const TextStyle(
                        fontSize: 11,
                        color: Colors.blueGrey,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          trailing: IconButton(
            icon: const Icon(Icons.group_outlined),
            onPressed: () => _groupDialog(editing: true),
          ),
        ),
      ),
      if (_older)
        TextButton(
          onPressed: () => _loadMessages(older: true),
          child: const Text('Muat pesan sebelumnya'),
        ),
      const Divider(height: 1),
      Expanded(
        child: ListView(
          controller: _scroll,
          padding: const EdgeInsets.all(14),
          children: [
            if (_messages.isEmpty)
              const Center(
                child: Padding(
                  padding: EdgeInsets.all(22),
                  child: Text('Belum ada pesan. Sapa tim Anda!'),
                ),
              ),
            for (final m
                in (_messages.values.toList()
                  ..sort((a, b) => _id(a['id']).compareTo(_id(b['id'])))))
              _bubble(m),
          ],
        ),
      ),
      Container(
        padding: const EdgeInsets.all(8),
        color: Colors.white,
        child: Row(
          children: [
            IconButton(
              icon: const Icon(Icons.camera_alt_outlined, color: _blue),
              onPressed: _sending ? null : _capture,
              tooltip: 'Ambil Snap',
            ),
            Expanded(
              child: TextField(
                controller: _text,
                maxLength: 4000,
                minLines: 1,
                maxLines: 4,
                decoration: InputDecoration(
                  counterText: '',
                  hintText: 'Tulis pesan…',
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(25),
                  ),
                  filled: true,
                  fillColor: const Color(0xFFF4F8FB),
                ),
              ),
            ),
            const SizedBox(width: 6),
            IconButton.filled(
              onPressed: _sending ? null : _send,
              icon: const Icon(Icons.send_rounded),
              tooltip: 'Kirim',
            ),
          ],
        ),
      ),
    ],
  );
  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: const Color(0xFFF5FAFE),
    appBar: widget.inDock || _group != null
        ? null
        : AppBar(
            title: const Text('Obrolan Tim'),
            backgroundColor: Colors.white,
          ),
    body: SafeArea(
      child: Column(
        children: [
          if (_error.isNotEmpty)
            MaterialBanner(
              content: Text(_error),
              actions: [
                TextButton(
                  onPressed: () {
                    setState(() => _error = '');
                    unawaited(_refresh());
                  },
                  child: const Text('Coba lagi'),
                ),
              ],
            ),
          Expanded(child: _group == null ? _groupsView() : _conversation()),
        ],
      ),
    ),
  );
}
