import 'package:barokah_manifest/main.dart';
import 'package:barokah_manifest/parity_pages.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

ParitasApi ownerApi(Map<String, dynamic> responses, List<String> gets) => ParitasApi(
  peran:'owner',
  get:(path) async { gets.add(path); return responses[path] ?? (throw StateError('Unexpected GET $path')); },
  post:(_,__) async => throw StateError('Owner must not mutate'),
  put:(_,__) async => throw StateError('Owner must not mutate'),
  delete:(_) async => throw StateError('Owner must not mutate'),
  bukaLink:(_) async => false,
);

void main() {
  testWidgets('Owner Paket opens exact read-only detail, no creation or AI', (tester) async {
    final gets=<String>[];
    final api=ownerApi({
      '/api/packages':{'data':{'packages':[{'id':9,'title':'Paket Owner Uji','participants':5}]}},
      '/api/packages/9':{'data':{'id':9,'title':'Paket Owner Uji','participants':5,
        'items':[],'calc':{'price_per_pax':100000},'can_export':true}},
    },gets);
    await tester.pumpWidget(MaterialApp(home:PaketPage(api:api)));
    await tester.pumpAndSettle();
    expect(find.text('Paket baru'),findsNothing);
    expect(find.text('Tanya Elena'),findsNothing);
    expect(find.text('Pilih template destinasi'),findsNothing);
    await tester.tap(find.text('Paket Owner Uji'));
    await tester.pumpAndSettle();
    expect(gets,['/api/packages','/api/packages/9']);
    expect(find.text('Detail Paket'),findsOneWidget);
    expect(find.text('Edit'),findsNothing);
    expect(find.text('Tanya Elena soal paket ini'),findsNothing);
    expect(find.text('Cetak / Simpan PDF'),findsOneWidget);
    expect(tester.takeException(),isNull);
  });
  testWidgets('Owner vendor exact authenticated detail is not an edit form', (tester) async {
    final gets=<String>[];
    final row={'id':3,'name':'Vendor Uji','price':120000,'unit':'per_pax',
      'is_active':true,'is_verified':true,'source_note':'Sumber sintetis'};
    final api=ownerApi({'/api/vendor-prices':{'data':{'vendor_prices':[row]}},
      '/api/vendor-prices/3':{'data':row}},gets);
    await tester.pumpWidget(MaterialApp(home:HargaVendorPage(api:api)));
    await tester.pumpAndSettle();
    expect(find.text('Harga baru'),findsNothing);
    await tester.tap(find.text('Vendor Uji'));
    await tester.pumpAndSettle();
    expect(gets,['/api/vendor-prices','/api/vendor-prices/3']);
    expect(find.text('Sumber: Sumber sintetis'),findsOneWidget);
    expect(find.text('Simpan'),findsNothing);
    expect(tester.takeException(),isNull);
  });
  testWidgets('Owner financial document opens exact detail without mutation', (tester) async {
    final role=peranPengguna;
    peranPengguna='owner';
    addTearDown(()=>peranPengguna=role);
    final gets=<String>[];
    await tester.pumpWidget(MaterialApp(home:OwnerDocumentsPage(module:'estimates',
      get:(path) async {
        gets.add(path);
        if(path.startsWith('/api/estimates?')) return {'data':{'estimates':[
          {'id':17,'estimate_no':'EST-UJI','client_name':'Klien Uji','total':200000}
        ]},'meta':{'last_page':1}};
        expect(path,'/api/estimates/17');
        return {'data':{'id':17,'estimate_no':'EST-UJI','client_name':'Klien Uji','total':200000,
          'items':[{'description':'Jasa Uji','qty':2,'rate':100000,'amount':200000}]}};
      },
    )));
    await tester.pumpAndSettle();
    expect(find.text('EST-UJI'),findsOneWidget);
    expect(find.text('Buat Penawaran'),findsNothing);
    await tester.tap(find.text('Lihat detail'));
    await tester.pumpAndSettle();
    expect(gets,['/api/estimates?page=1&per_page=50','/api/estimates/17']);
    expect(find.text('Rincian item'),findsOneWidget);
    expect(find.text('Jasa Uji'),findsOneWidget);
    expect(find.text('Edit'),findsNothing);
    expect(find.text('Hapus'),findsNothing);
    expect(tester.takeException(),isNull);
  });
}
