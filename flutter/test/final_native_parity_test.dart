import 'package:barokah_manifest/main.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('notifikasi punya tujuan native sesuai role dan data hidup', () {
    String? target(String role, String type, {bool deleted = false}) =>
        tujuanNotifikasiNative(role: role, type: type, tripId: 1,
          participantId: 2, tripDeleted: deleted);
    expect(target('marketing', 'sharelock_started'), 'sharelock');
    expect(target('owner', 'sos'), 'pantau');
    expect(target('operasional', 'pembayaran'), 'participant');
    expect(target('owner', 'reminder_h5'), 'reminder');
    expect(target('marketing', 'pembayaran'), isNull);
    expect(target('tour_leader', 'sos'), isNull);
    expect(target('owner', 'pembayaran', deleted: true), isNull);
    expect(target('owner', 'unknown'), isNull);
  });

  test('link denah tidak aktif atau host luar tidak ditampilkan', () {
    const valid = 'https://manifest.barokahevent.com/denah/tokenUji';
    expect(linkDenahPublikAman({'url': valid, 'share_expired': false}), valid);
    expect(linkDenahPublikAman({'url': valid, 'share_expired': true}), isNull);
    expect(linkDenahPublikAman({'url': 'https://example.test/denah/tokenUji'}), isNull);
    expect(linkDenahPublikAman({'url': 'https://manifest.barokahevent.com/api/denah'}), isNull);
  });

  test('native print hanya membentuk route dokumen dan ID dikenal', () {
    expect(jalurCetakKeuangan('participant-invoice', 2), '/api/participants/2/invoice/print');
    expect(jalurCetakKeuangan('manual-invoice', 3), '/api/manual-invoices/3/print');
    expect(jalurCetakKeuangan('estimates', 7), '/api/estimates/7/print');
    expect(jalurCetakKeuangan('purchase_orders', 8), '/api/purchase-orders/8/print');
    expect(jalurCetakKeuangan('receipts', 9), '/api/receipts/9/print');
    expect(jalurCetakKeuangan('invalid', 4), isNull);
    expect(jalurCetakKeuangan('receipts', 0), isNull);
  });

  testWidgets('Owner melihat tombol cetak, Marketing tidak', (tester) async {
    final prev = peranPengguna;
    addTearDown(() => peranPengguna = prev);
    peranPengguna = 'owner';
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: TombolCetakKeuangan(module: 'receipts', id: 5))));
    expect(find.text('Cetak / Simpan PDF'), findsOneWidget);
    peranPengguna = 'marketing';
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: TombolCetakKeuangan(key: ValueKey('marketing'), module: 'receipts', id: 5))));
    expect(find.text('Cetak / Simpan PDF'), findsNothing);
  });

  test('form marketing mempertahankan skrip, ide, link, audio, status dari server', () {
    final k = KontenLive.dariApi({'title':'Konten uji','status_label':'Terposting',
      'idea':'Ide uji','script':'Skrip uji','post_url':'https://example.test/post','notes':'Catatan uji'});
    expect([k.idea, k.script, k.postUrl, k.notes], ['Ide uji','Skrip uji','https://example.test/post','Catatan uji']);
    final i = IdeLive.dariApi({'type':'audio','description':'','audio_name':'Audio uji','source_url':'https://example.test/audio','status':'arsip'});
    expect(i.jenis, 'Audio');
    expect(i.isi, isEmpty);
    expect(i.audioName, 'Audio uji');
    expect(i.sourceUrl, 'https://example.test/audio');
    expect(i.status, 'arsip');
  });
}
