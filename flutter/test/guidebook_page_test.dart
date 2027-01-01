import 'dart:convert';
import 'dart:typed_data';

import 'package:barokah_manifest/parity_pages.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const _sample = {
  'title': 'Panduan terbaru',
  'id': 7,
  'content': {
    'cover_title': 'KELUARGA BESAR',
    'cover_subtitle': 'Rombongan Uji',
    'destination': 'Pangalengan Uji',
    'date_text': 'Tanggal Uji',
    'crew': 'Crew Satu | 081 | GUIDE\nCrew Dua | 082 | CREW',
    'itinerary_title': 'Itinerary asli',
    'itinerary_route': 'Rute asli',
    'itinerary': '08.00 | Wisata | Keterangan',
    'itinerary_note': 'Catatan asli',
    'participants': 'Peserta 1\n\nPeserta 3',
    'total_seats': '3',
    'seat_start': '7',
    'seats_left': '1',
    'seats_right': '2',
    'back_row_seats': '0',
    'bus_facilities': 'AC',
    'bus_name': 'Bus Uji',
    'hotel_name': 'Hotel Uji',
    'rooms': 'Kamar 1 | Peserta Uji',
    'crew_photos': [],
  },
};

final _docx = base64Decode(
  'UEsDBBQAAAAAAMiYIV7HHBc8CAAAAAgAAAATAAAAW0NvbnRlbnRfVHlwZXNdLnhtbDxUeXBlcy8+UEsDBBQAAAAAAMiYIV5fW9FMCwAAAAsAAAARAAAAd29yZC9kb2N1bWVudC54bWw8ZG9jdW1lbnQvPlBLAQIUAxQAAAAAAMiYIV7HHBc8CAAAAAgAAAATAAAAAAAAAAAAAACAAQAAAABbQ29udGVudF9UeXBlc10ueG1sUEsBAhQDFAAAAAAAyJghXl9b0UwLAAAACwAAABEAAAAAAAAAAAAAAIABOQAAAHdvcmQvZG9jdW1lbnQueG1sUEsFBgAAAAACAAIAgAAAAHMAAAAAAA==',
);

ParitasApi _api({
  required Future<dynamic> Function(String) get,
  String role = 'operasional',
  ParitasSimpanPanduan? save,
  Future<void> Function(String, String)? print,
  Future<Uint8List> Function(String)? download,
  Future<void> Function(Uint8List, String, String)? share,
}) => ParitasApi(
  get: get,
  post: (path, body) async => fail('Unexpected JSON POST $path'),
  put: (path, body) async => fail('Unexpected JSON PUT $path'),
  delete: (path) async => fail('Unexpected DELETE $path'),
  bukaLink: (_) async => fail('Guidebook must not use browser fallback'),
  peran: role,
  simpanPanduan: save,
  cetak: print,
  unduh: download,
  bagikanBerkas: share,
);

Finder _field(String label) => find.byWidgetPredicate(
  (w) => w is TextField && w.decoration?.labelText == label,
);

void main() {
  test('multipart preserves seat holes and crew photo references', () {
    final fields = guidebookMultipartFields({
      'title': 'Panduan',
      'content': {'seat_start': '7'},
      'seat_names': ['Peserta 1', '', 'Peserta 3'],
      'crew_members': [
        {'name': 'Crew Dua', 'phone': '082', 'role': 'CREW'},
      ],
      'crew_photo_refs': [1],
      'crew_photo_remove': [false],
      'remove_photos': {'bus_photo': true},
    }, edit: true);
    expect(fields['_method'], 'PUT');
    expect(fields['content[seat_start]'], '7');
    expect(fields['seat_names[1]'], '');
    expect(fields['seat_names[2]'], 'Peserta 3');
    expect(fields['crew_members[0][name]'], 'Crew Dua');
    expect(fields['crew_photo_refs[0]'], '1');
    expect(fields['crew_photo_remove[0]'], '0');
    expect(fields['remove_photos[bus_photo]'], '1');
    expect(guidebookSeatNames('A\n\nC', 3), ['A', '', 'C']);
    expect(guidebookCrewRows('A | 081 | GUIDE\n\nB | 082'), [
      ['A', '081', 'GUIDE'],
      ['B', '082', ''],
    ]);
    expect(guidebookPhotoUrl('../../private.png'), isNull);
    expect(guidebookPhotoUrl('https://outside.invalid/a.png'), isNull);
    expect(
      guidebookPhotoUrl('images/guidebooks/photo.png'),
      'https://manifest.barokahevent.com/images/guidebooks/photo.png',
    );
  });

  test(
    'DOCX sharing requires intact ZIP central directory and Word entries',
    () {
      expect(guidebookDocxValid(_docx), isTrue);
      expect(
        guidebookDocxValid(Uint8List.fromList(_docx.take(50).toList())),
        isFalse,
      );
      expect(
        guidebookDocxValid(Uint8List.fromList('<html>Login</html>'.codeUnits)),
        isFalse,
      );
    },
  );

  testWidgets(
    'new guidebook loads server defaults instead of blanking content',
    (tester) async {
      final requests = <String>[];
      final api = _api(
        get: (path) async {
          requests.add(path);
          if (path == '/api/guidebooks/defaults') return {'data': _sample};
          return {
            'data': {'guidebooks': []},
          };
        },
      );
      await tester.pumpWidget(MaterialApp(home: BukuPanduanPage(api: api)));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Panduan baru'));
      await tester.pumpAndSettle();
      expect(requests, contains('/api/guidebooks/defaults'));
      expect(
        tester.widget<TextField>(_field('Judul panduan *')).controller!.text,
        'Panduan terbaru',
      );
      expect(
        tester.widget<TextField>(_field('Destinasi')).controller!.text,
        'Pangalengan Uji',
      );
    },
  );

  testWidgets(
    'edit reads fresh detail, preserves remaining crew reference and seat holes',
    (tester) async {
      final requests = <String>[];
      Map<String, dynamic>? submitted;
      final api = _api(
        get: (path) async {
          requests.add(path);
          if (path == '/api/guidebooks/7' || path == '/api/guidebooks/defaults')
            return {'data': _sample};
          return {
            'data': {
              'guidebooks': [
                {'id': 7, 'title': 'Panduan lama'},
              ],
            },
          };
        },
        save: (path, edit, body, files) async {
          expect(path, '/api/guidebooks/7');
          expect(edit, isTrue);
          expect(files, isEmpty);
          submitted = body;
          return {
            'data': {'id': 7},
          };
        },
      );
      await tester.pumpWidget(MaterialApp(home: BukuPanduanPage(api: api)));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Panduan lama'));
      await tester.pumpAndSettle();
      expect(requests, contains('/api/guidebooks/7'));
      expect(
        tester.widget<TextField>(_field('Judul panduan *')).controller!.text,
        'Panduan terbaru',
      );
      final scroll = find.byType(ListView).first;
      final crew = find.text('Crew On Duty (2/6)');
      await tester.scrollUntilVisible(
        crew,
        180,
        scrollable: find
            .descendant(of: scroll, matching: find.byType(Scrollable))
            .first,
      );
      await tester.tap(crew);
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(
        find.text('Hapus crew').first,
        180,
        scrollable: find
            .descendant(of: scroll, matching: find.byType(Scrollable))
            .first,
      );
      await tester.tap(find.text('Hapus crew').first);
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(
        find.text('Simpan perubahan'),
        350,
        scrollable: find
            .descendant(of: scroll, matching: find.byType(Scrollable))
            .first,
      );
      await tester.tap(find.text('Simpan perubahan'));
      await tester.pumpAndSettle();
      expect(submitted?['crew_photo_refs'], [1]);
      expect(submitted?['seat_names'], ['Peserta 1', '', 'Peserta 3']);
      expect(submitted?['content']['itinerary_note'], 'Catatan asli');
      expect(submitted?['content']['seats_right'], '2');
    },
  );

  testWidgets(
    'Owner read-only, PDF and DOCX use authenticated native callbacks',
    (tester) async {
      final paths = <String>[];
      final api = _api(
        role: 'owner',
        get: (path) async => {'data': _sample},
        print: (path, name) async => paths.add(path),
        download: (path) async {
          paths.add(path);
          return _docx;
        },
        share: (bytes, filename, mime) async {
          expect(filename, 'buku-panduan-7.docx');
          expect(mime, contains('wordprocessingml'));
          expect(bytes, same(_docx));
        },
      );
      await tester.pumpWidget(
        MaterialApp(
          home: BukuPanduanFormPage(api: api, awal: {'id': 7}),
        ),
      );
      await tester.pumpAndSettle();
      expect(
        tester.widget<TextField>(_field('Judul panduan *')).readOnly,
        isTrue,
      );
      expect(find.text('Simpan perubahan'), findsNothing);
      await tester.tap(find.text('Cetak / Simpan PDF'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Unduh DOCX'));
      await tester.pumpAndSettle();
      expect(paths, [
        '/api/guidebooks/7/print?native=1',
        '/api/guidebooks/7/docx',
      ]);
    },
  );
}
