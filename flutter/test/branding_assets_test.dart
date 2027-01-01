import 'dart:io';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('My Team Barokah launcher uses dedicated adaptive and legacy resources', () {
    const root = 'android/app/src/main';
    final manifest = File('$root/AndroidManifest.xml').readAsStringSync();
    expect(manifest, contains('android:label="My Team Barokah"'));
    expect(manifest, contains('android:icon="@mipmap/ic_my_team"'));
    expect(manifest, contains('android:roundIcon="@mipmap/ic_my_team"'));
    final adaptive = File('$root/res/mipmap-anydpi-v26/ic_my_team.xml')
        .readAsStringSync();
    expect(adaptive, contains('@drawable/my_team_icon_foreground'));
    expect(adaptive, contains('@color/my_team_icon_background'));
    final foreground = File('$root/res/drawable/my_team_icon_foreground.xml')
        .readAsStringSync();
    expect(foreground, contains('@drawable/my_team_icon_art'));
    expect(foreground, contains('android:inset="20dp"'));
    final dimensions = <String, int>{
      'mipmap-mdpi/ic_my_team.png': 48,
      'mipmap-hdpi/ic_my_team.png': 72,
      'mipmap-xhdpi/ic_my_team.png': 96,
      'mipmap-xxhdpi/ic_my_team.png': 144,
      'mipmap-xxxhdpi/ic_my_team.png': 192,
      'drawable-nodpi/my_team_icon_art.png': 432,
    };
    for (final entry in dimensions.entries) {
      final bytes = File('$root/res/${entry.key}').readAsBytesSync();
      expect(bytes.sublist(0, 8), [137, 80, 78, 71, 13, 10, 26, 10]);
      final data = ByteData.sublistView(bytes);
      expect(data.getUint32(16, Endian.big), entry.value);
      expect(data.getUint32(20, Endian.big), entry.value);
    }
  });
}
