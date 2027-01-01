import 'package:barokah_manifest/main.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('Owner missing seat map is honest without creating placeholder seats', (tester) async {
    final role=peranPengguna;
    peranPengguna='owner';
    addTearDown(()=>peranPengguna=role);
    final gets=<String>[];
    await tester.pumpWidget(MaterialApp(home:OwnerSeatMapPage(tripId:12,title:'Trip Uji',get:(path) async {
      gets.add(path);return {'data':null,'configured':false};
    })));
    await tester.pumpAndSettle();
    expect(gets,['/api/trips/12/seat-map']);
    expect(find.textContaining('Denah belum dibuat oleh Admin'),findsOneWidget);
    expect(find.text('Simpan'),findsNothing);
    expect(find.text('Kosongkan Semua'),findsNothing);
  });

  testWidgets('Owner saved denah shows server seat/label and name without editing', (tester) async {
    final role=peranPengguna;
    peranPengguna='owner';
    addTearDown(()=>peranPengguna=role);
    await tester.pumpWidget(MaterialApp(home:OwnerSeatMapPage(tripId:1,title:'Trip Uji',get:(_) async =>{
      'configured':true,'data':{'trip_id':1,'total_seats':2,'occupied_count':1,
        'rows':[{'left':[2],'right':[1],'back':false}],
        'seats':[{'seat_number':1,'label':'1A','occupant_name':'Nama Uji','color':'#00AAFF'}]}
    })));
    await tester.pumpAndSettle();
    expect(find.text('1A'),findsOneWidget);
    expect(find.text('Nama Uji'),findsOneWidget);
    expect(find.text('Kosong'),findsOneWidget);
    await tester.tap(find.text('1A'));
    await tester.pumpAndSettle();
    expect(find.text('Kursi 1A'),findsOneWidget);
    expect(find.text('Hapus'),findsNothing);
    expect(tester.takeException(),isNull);
  });

  testWidgets('Owner invoice defaults read-only label and no save control', (tester) async {
    final role=peranPengguna;
    peranPengguna='owner';
    addTearDown(()=>peranPengguna=role);
    await tester.pumpWidget(MaterialApp(home:OwnerOperationalReadPage(module:'settings',get:(path) async {
      expect(path,'/api/invoice-settings');
      return {'initialized':false,'data':{'company_name':'Perusahaan Uji'}};
    })));
    await tester.pumpAndSettle();
    expect(find.textContaining('Pengaturan belum disimpan'),findsOneWidget);
    expect(find.text('Perusahaan Uji'),findsOneWidget);
    expect(find.text('Simpan'),findsNothing);
  });

  testWidgets('Owner can mark exact own notification and reload list', (tester) async {
    final role=peranPengguna;
    peranPengguna='owner';
    addTearDown(()=>peranPengguna=role);
    var unread=true;
    final posts=<String>[];
    await tester.pumpWidget(MaterialApp(home:OwnerDocumentsPage(module:'notifications',
      get:(path) async=>{'unread_count':unread?1:0,'data':[{
        'id':7,'title':'Notifikasi Uji','body':'Isi uji','type':'sos','is_unread':unread,
      }],'meta':{'last_page':1}},
      post:(path,body) async {posts.add(path);unread=false;return {'ok':true};},
    )));
    await tester.pumpAndSettle();
    expect(find.text('Tandai dibaca'),findsOneWidget);
    await tester.tap(find.text('Tandai dibaca'));
    await tester.pumpAndSettle();
    expect(posts,['/api/notifications/7/read']);
    expect(find.text('Sudah dibaca'),findsOneWidget);
    expect(find.text('Tandai dibaca'),findsNothing);
  });
}
