import 'dart:typed_data';

import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/parity_pages.dart';

ParitasApi apiPalsu({
  String peran = 'operasional',
  Map<String, dynamic> jawabanGet = const {},
  Object? galatPost,
}) {
  return ParitasApi(
    get: (path) async => jawabanGet[path] ?? <String, dynamic>{},
    post: (path, body) async {
      if (galatPost != null) throw galatPost;
      return <String, dynamic>{'ok': true};
    },
    put: (path, body) async => <String, dynamic>{'ok': true},
    delete: (path) async => <String, dynamic>{'ok': true},
    bukaLink: (link) async => true,
    peran: peran,
  );
}

Widget bungkus(Widget anak, {Brightness terang = Brightness.light}) {
  return MaterialApp(
    theme: ThemeData(
      useMaterial3: true,
      fontFamily: 'Poppins',
      brightness: terang,
      colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xFF00AAFF), brightness: terang),
    ),
    home: anak,
  );
}

void main() {
  test('urai daftar/peta defensif + harga basi', () {
    expect(daftarParitas([
      {'id': 1}
    ]).length, 1);
    expect(
        daftarParitas({
          'data': [
            {'id': 2}
          ]
        }).single['id'],
        2);
    expect(
        daftarParitas({
          'packages': [
            {'id': 3}
          ]
        }, ['packages']).single['id'],
        3);
    expect(isiParitas({
      'data': {'id': 4}
    })['id'], 4);
    expect(angkaParitas('1.555.000'), 1555000);
    expect(rpParitas(345000), 'Rp345.000');
    final sekarang = DateTime(2026, 12, 30);
    expect(
        hargaBasiParitas({'verified_at': '2026-12-28'}, sekarang: sekarang),
        isFalse);
    expect(
        hargaBasiParitas({'verified_at': '2026-10-01'}, sekarang: sekarang),
        isTrue);
    expect(hargaBasiParitas({}, sekarang: sekarang), isTrue);
    expect(
        hargaBasiParitas({'is_stale': false, 'verified_at': '2020-01-01'},
            sekarang: sekarang),
        isFalse);
  });

  testWidgets('daftar paket tampil dari data palsu', (tester) async {
    await tester.pumpWidget(bungkus(PaketPage(
      api: apiPalsu(jawabanGet: {
        '/api/packages': {
          'data': [
            {
              'id': 7,
              'title': 'Open Trip Dufan',
              'destination': 'Ancol, Jakarta',
              'duration_text': '1 hari',
              'participants': 40,
              'status': 'draft',
              'price_per_person': 345000,
            },
          ],
        },
      }),
    )));
    await tester.pumpAndSettle();
    expect(find.text('Open Trip Dufan'), findsOneWidget);
    expect(find.text('Rp345.000/orang'), findsOneWidget);
    expect(find.text('Tanya Elena'), findsOneWidget);
  });

  testWidgets('harga vendor basi berbadge + sumber terlihat',
      (tester) async {
    await tester.pumpWidget(bungkus(HargaVendorPage(
      api: apiPalsu(jawabanGet: {
        '/api/vendor-prices': [
          {
            'id': 1,
            'name': 'Bus 51 seat',
            'category': 'transportasi',
            'vendor_name': 'Vendor Contoh',
            'unit': 'unit',
            'price': 2500000,
            'source_note': 'WA vendor',
            'verified_at': '2020-01-01',
            'is_active': true,
          },
        ],
      }),
    )));
    await tester.pumpAndSettle();
    expect(find.textContaining('BASI'), findsOneWidget);
    expect(find.textContaining('Sumber: WA vendor'), findsOneWidget);
  });

  testWidgets('pantau marketing lihat saja: tanpa tombol kelola',
      (tester) async {
    await tester.pumpWidget(bungkus(PantauPage(
      api: apiPalsu(peran: 'marketing', jawabanGet: {
        '/api/pantau/data': {
          'statuses': [
            {'name': 'Risman', 'role': 'Tour Leader', 'state': 'nyala'},
          ],
          'sos': [
            {'id': 3, 'name': 'Asep', 'status': 'aktif'},
          ],
        },
      }),
    )));
    await tester.pumpAndSettle();
    expect(find.textContaining('lihat saja'), findsWidgets);
    expect(find.text('Tangani (ack)'), findsNothing);
    expect(find.text('Buat akun permanen'), findsNothing);
    expect(find.text('Risman'), findsOneWidget);
  });

  testWidgets('pantau owner bisa ack SOS + buat akun', (tester) async {
    await tester.pumpWidget(bungkus(PantauPage(
      api: apiPalsu(peran: 'owner', jawabanGet: {
        '/api/pantau/data': {
          'can_manage': true,
          'statuses': [
            {'name': 'Risman', 'state': 'mati'},
          ],
          'sos': [
            {'id': 3, 'name': 'Asep', 'status': 'aktif'},
          ],
          'leaders': [
            {'id': 5, 'name': 'Risman', 'username': 'Risman'},
          ],
        },
      }),
    )));
    await tester.pumpAndSettle();
    expect(find.text('Tangani (ack)'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Buat akun permanen'), 200);
    expect(find.text('Buat akun permanen'), findsOneWidget);
  });

  testWidgets('elena error jujur saat provider down', (tester) async {
    await tester.pumpWidget(bungkus(ElenaChatPage(
      api: apiPalsu(galatPost: Exception('Provider AI tidak menjawab.')),
    )));
    await tester.pumpAndSettle();
    await tester.enterText(
        find.byType(TextField), 'Buatkan paket Pangalengan 40 orang');
    await tester.tap(find.byIcon(CupertinoIcons.paperplane_fill));
    await tester.pumpAndSettle();
    expect(find.textContaining('Elena belum bisa menjawab'), findsWidgets);
    expect(find.text('Coba kirim lagi'), findsOneWidget);
  });

  testWidgets('layar paket terbaca di tema gelap', (tester) async {
    await tester.pumpWidget(bungkus(
      PaketPage(api: apiPalsu(jawabanGet: {'/api/packages': []})),
      terang: Brightness.dark,
    ));
    await tester.pumpAndSettle();
    expect(find.text('Belum ada paket'), findsOneWidget);
  });
  test('penugasan Pantau memakai kontrak nested tour_leaders API', () {
    final data = {
      'trips': [
        {
          'id': 8, 'name': 'Trip Uji',
          'tour_leaders': [
            {'id': 2, 'name': 'Leader A'}, {'id': 3, 'name': 'Leader B'},
          ],
        },
        {'id': 9, 'name': 'Trip kosong', 'tour_leaders': []},
      ],
      'all_trips': [{'id': 10, 'name': 'Pilihan saja'}],
    };
    expect(penugasanPantau(data), [
      {'trip_id': 8, 'trip_title': 'Trip Uji', 'user_id': 2, 'user_name': 'Leader A'},
      {'trip_id': 8, 'trip_title': 'Trip Uji', 'user_id': 3, 'user_name': 'Leader B'},
    ]);
  });

  testWidgets('Pantau tampilkan penugasan asli dan role server fail closed',
      (tester) async {
    final data = {
      'data': {
        'can_manage': true,
        'trips': [
          {'id': 8, 'name': 'Trip Uji', 'tour_leaders': [
            {'id': 2, 'name': 'Leader A'},
          ]},
        ],
        'tour_leaders': [{'id': 2, 'name': 'Leader A'}],
        'permanent_accounts': [
          {'username': 'OwnerBarokah', 'name': 'Owner', 'role': 'owner',
            'user_id': 99, 'exists': true, 'current_username': 'pakrizal',
            'needs_rename': true},
        ],
      },
    };
    await tester.pumpWidget(bungkus(PantauPage(
      api: apiPalsu(jawabanGet: {'/api/pantau/data': data}),
    )));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Trip Uji'), 130);
    expect(find.text('Trip Uji'), findsOneWidget);
    expect(find.byTooltip('Lepas penugasan'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Rapikan username'), 130);
    expect(find.text('Rapikan username'), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    await tester.pumpAndSettle();
    await tester.pumpWidget(bungkus(PantauPage(
      api: apiPalsu(jawabanGet: {'/api/pantau/data': {'data': {'can_manage': false}}}),
    )));
    await tester.pumpAndSettle();
    expect(find.text('Buat akun permanen'), findsNothing);
    expect(find.textContaining('Mode lihat saja'), findsOneWidget);
  });

  test('daftar API memakai nested data map', () {
    expect(daftarParitas({'data': {'packages': [{'id': 1}]}}, ['packages']).single['id'], 1);
    expect(daftarParitas({'data': {'vendors': [{'id': 2}]}}, ['vendors']).single['id'], 2);
    expect(daftarParitas({'data': {'guidebooks': [{'id': 3}]}}, ['guidebooks']).single['id'], 3);
  });

  testWidgets('daftar paket tampil dari payload server asli dan calc', (tester) async {
    await tester.pumpWidget(bungkus(PaketPage(api: apiPalsu(jawabanGet: {
      '/api/packages': {'data': {'packages': [
        {'id': 9, 'title': 'Paket Server', 'calc': {'price_per_pax': 345000}},
      ]}},
    }))));
    await tester.pumpAndSettle();
    expect(find.text('Paket Server'), findsOneWidget);
    expect(find.text('Rp345.000/orang'), findsOneWidget);
  });

  testWidgets('edit paket kirim snapshot id dan semua jenis harga wajib',
      (tester) async {
    Map<String, dynamic>? submitted;
    final api = ParitasApi(
      get: (_) async => <String, dynamic>{},
      post: (_, _) async => <String, dynamic>{},
      put: (path, body) async {
        expect(path, '/api/packages/8');
        submitted = body;
        return <String, dynamic>{'ok': true};
      },
      delete: (_) async => <String, dynamic>{},
      bukaLink: (_) async => false,
      peran: 'operasional',
    );
    await tester.pumpWidget(bungkus(PaketFormPage(api: api, awal: {
      'id': 8, 'title': 'Paket Uji', 'participants': 30, 'days': 3,
      'nights': 0, 'foc': 2, 'crew': 3, 'status': 'deal',
      'margin_type': 'percent_cost', 'margin_value': '12.5',
      'fee_type': 'per_pax', 'fee_value': 15000,
      'dp_type': 'percent', 'dp_value': 25, 'rounding': 5000,
      'items': [
        {'id': 9, 'vendor_price_id': 4, 'name': 'Tiket Uji',
          'category': 'tiket', 'unit': 'per_pax', 'unit_price': 300000,
          'quantity': '1.25', 'multiplier': 2},
      ],
    })));
    await tester.pumpAndSettle();
    // Form contains scrollable text inputs too; scroll the outer ListView.
    final formScroll = find.descendant(
      of: find.byType(ListView),
      matching: find.byType(Scrollable),
    ).first;
    await tester.scrollUntilVisible(find.text('Simpan perubahan'), 250,
        scrollable: formScroll);
    await tester.tap(find.text('Simpan perubahan'));
    await tester.pumpAndSettle();
    expect(submitted?['margin_type'], 'percent_cost');
    expect(submitted?['margin_value'], '12.5');
    expect(submitted?['fee_type'], 'per_pax');
    expect(submitted?['dp_type'], 'percent');
    expect(submitted?['status'], 'deal');
    expect(submitted?['nights'], '0');
    final item = (submitted?['items'] as List).single as Map;
    expect(item['preserve_item_id'], 9);
    expect(item['quantity'], '1.25');
    expect(item.containsKey('unit_price'), isFalse);
  });

  test('promo payload accepts PNG/JPEG/WebP signatures only', () {
    expect(jenisMediaPromo(Uint8List.fromList([
      0x89,0x50,0x4e,0x47,0x0d,0x0a,0x1a,0x0a,0,0,0,0,
    ]))?.mime, 'image/png');
    expect(jenisMediaPromo(Uint8List.fromList([0xff,0xd8,0xff,0,0,0,0,0,0,0,0,0]))?.ext, 'jpg');
    expect(jenisMediaPromo(Uint8List.fromList([
      0x52,0x49,0x46,0x46,0,0,0,0,0x57,0x45,0x42,0x50,
    ]))?.mime, 'image/webp');
    expect(jenisMediaPromo(Uint8List.fromList(List.filled(15, 0x61))), isNull);
    expect(jenisMediaPromo(Uint8List(8 * 1024 * 1024 + 1)), isNull);
  });

  testWidgets('Paket detail cetak native pakai URL API dan tetap jujur bila diblokir',
      (tester) async {
    String? path;
    var calls = 0;
    final api = ParitasApi(
      get: (_) async => {
        'data': {
          'id': 8, 'title': 'Paket Uji', 'can_export': true,
          'calc': {'price_per_pax': 345000, 'total_cost': 5000000, 'dp_per_pax': 50000},
          'advisor': {'warnings': ['Peringatan server'], 'variants': {}},
          'items': <dynamic>[],
        },
      },
      post: (_, _) async => <String, dynamic>{},
      put: (_, _) async => <String, dynamic>{},
      delete: (_) async => <String, dynamic>{},
      bukaLink: (_) async => throw StateError('Cetak tidak boleh membuka browser'),
      cetak: (p, nama) async {
        calls++;
        path = p;
        expect(nama, 'Penawaran Paket 8');
        throw StateError('Export PDF diblokir: harga vendor berubah.');
      },
      peran: 'operasional',
    );
    await tester.pumpWidget(bungkus(PaketDetailPage(api: api, id: 8)));
    await tester.pumpAndSettle();
    expect(calls, 0);
    await tester.scrollUntilVisible(find.text('Cetak / Simpan PDF'), 100,
        scrollable: find.descendant(of: find.byType(ListView).first,
            matching: find.byType(Scrollable)).first);
    await tester.tap(find.text('Cetak / Simpan PDF'));
    await tester.pumpAndSettle();
    expect(path, '/api/packages/8/print?native=1');
    expect(calls, 1);
    expect(find.textContaining('Export PDF diblokir'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Peringatan & saran Elena'), 160,
        scrollable: find.descendant(of: find.byType(ListView).first,
            matching: find.byType(Scrollable)).first);
    expect(find.textContaining('Peringatan server'), findsOneWidget);
  });

  testWidgets('Paket template server membuka form tanpa peserta atau harga tebakan',
      (tester) async {
    await tester.pumpWidget(bungkus(PaketPage(api: apiPalsu(jawabanGet: {
      '/api/packages': {'data': {'packages': []}},
      '/api/packages/meta': {'data': {'templates': {
        'uji': {'label': 'Template Uji', 'title': 'Trip Uji', 'destination': 'Tujuan Uji',
          'days': 2, 'nights': 1, 'participants': 99, 'price': 1000},
      }}},
    }))));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pilih template destinasi'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Template Uji'));
    await tester.pumpAndSettle();
    final judul = tester.widget<TextField>(find.byWidgetPredicate((w) =>
        w is TextField && w.decoration?.labelText == 'Judul paket *'));
    final peserta = tester.widget<TextField>(find.byWidgetPredicate((w) =>
        w is TextField && w.decoration?.labelText == 'Peserta bayar *'));
    expect(judul.controller?.text, 'Trip Uji');
    expect(peserta.controller?.text, isEmpty);
  });

}
