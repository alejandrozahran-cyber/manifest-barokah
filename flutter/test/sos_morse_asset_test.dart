import 'dart:io';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('alarm PCM berisi SOS internasional, bukan nada notifikasi biasa', () {
    final bytes = File('android/app/src/main/res/raw/sos_morse.wav')
        .readAsBytesSync();
    final data = ByteData.sublistView(bytes);
    expect(String.fromCharCodes(bytes.sublist(0, 4)), 'RIFF');
    expect(String.fromCharCodes(bytes.sublist(8, 12)), 'WAVE');
    expect(String.fromCharCodes(bytes.sublist(12, 16)), 'fmt ');
    expect(data.getUint16(20, Endian.little), 1); // PCM
    expect(data.getUint16(22, Endian.little), 1); // mono
    expect(data.getUint32(24, Endian.little), 16000);
    expect(data.getUint16(34, Endian.little), 16);
    expect(String.fromCharCodes(bytes.sublist(36, 40)), 'data');
    expect(data.getUint32(40, Endian.little), bytes.length - 44);

    // Setiap unit 120 ms. Dash 3 unit, jeda antarelemen 1 unit,
    // trailing silence 7 unit. Baca sampel aktual, bukan nama file.
    const unit = 1920;
    const pola = [1, 1, 1, 3, 3, 3, 1, 1, 1];
    var frame = 0;
    for (var i = 0; i < pola.length; i++) {
      for (var u = 0; u < pola[i]; u++) {
        var peak = 0;
        for (var k = 0; k < unit; k++) {
          final v = data.getInt16(44 + frame++ * 2, Endian.little).abs();
          if (v > peak) peak = v;
        }
        expect(peak, inInclusiveRange(20000, 28000));
      }
      final jeda = i == pola.length - 1 ? 7 : 1;
      for (var k = 0; k < unit * jeda; k++) {
        expect(data.getInt16(44 + frame++ * 2, Endian.little), 0);
      }
    }
    expect(44 + frame * 2, bytes.length);
  });

  test('channel SOS baru konsisten untuk polling, FCM dan manifest', () {
    final kotlin = File(
      'android/app/src/main/kotlin/id/barokahtour/barokah_manifest/ManifestNotif.kt',
    ).readAsStringSync();
    final manifest = File('android/app/src/main/AndroidManifest.xml')
        .readAsStringSync();
    final dart = File('lib/fcm_sos.dart').readAsStringSync();
    expect(kotlin, contains('CHANNEL_SOS_ID = "manifest_sos_darurat_v2"'));
    expect(kotlin, contains('R.raw.sos_morse'));
    expect(manifest, contains('android:value="manifest_sos_darurat_v2"'));
    expect(dart, contains("channelSosFcmId = 'manifest_sos_darurat_v2'"));
    expect(kotlin, contains('CHANNEL_SOS_LEGACY_ID = "manifest_sos_darurat_v1"'));
  });
}
