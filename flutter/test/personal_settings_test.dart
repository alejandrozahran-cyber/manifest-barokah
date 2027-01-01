import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/personal_settings.dart';

void main() {
  test('dock cannot grant a role or remove settings', () {
    expect(
      nativeDockKeys('tour_leader', [
        'trips',
        'sharelock',
        'sharelock',
        'pantau',
      ]),
      ['sharelock', '_more'],
    );
    expect(nativeDockKeys('owner', ['invoice', 'pantau']), ['invoice', 'pantau', '_more']);
    expect(nativeDockKeys('owner', ['packages', 'guidebooks', 'penawaran', 'trash']), ['packages','guidebooks','penawaran','trash','_more']);
    expect(nativeDockKeys('marketing', ['packages','invoice','marketing']), ['marketing','_more']);
    expect(nativeDockKeys('owner', ['trips', 'invoice-advance', 'marketing', 'report']),
        ['trips', 'invoice-advance', 'marketing', 'report', '_more']);
    expect(nativeDockKeys('tour_leader', ['tour-leader', 'trips']), ['tour-leader', '_more']);
    expect(nativeDockKeys('operasional', []), [
      'dashboard',
      'trips',
      '_participants',
      '_reminder',
      '_more',
    ]);
    expect(nativeDockKeys('unknown', ['sharelock']), ['_invalid']);
  });

  for (final role in ['operasional', 'owner', 'marketing', 'tour_leader']) {
    testWidgets(
      'own avatar appears for every role; TL alone edits details: $role',
      (tester) async {
        await tester.pumpWidget(
          MaterialApp(
            home: ProfilSayaPage(
              role: role,
              username: 'synthetic',
              load: () async => {
                'data': {
                  'role': role,
                  'name': 'Synthetic',
                  'username': 'synthetic',
                  'role_label': role,
                  'has_photo': false,
                },
              },
              loadPhoto: () async => Uint8List(0),
              save: (_, _, _) async =>
                  throw StateError('No upload should occur'),
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(find.text('Profil Saya'), findsOneWidget);
        expect(find.text('Tambah foto profil'), findsOneWidget);
        expect(
          find.byKey(const Key('tl-profile-name')),
          role == 'tour_leader' ? findsOneWidget : findsNothing,
        );
        if (role != 'tour_leader') {
          final save = tester.widget<FilledButton>(
            find.widgetWithText(FilledButton, 'Simpan Profil'),
          );
          expect(save.onPressed, isNull);
        }
      },
    );
  }

  test('menu parser denies unrelated role', () {
    expect(
      () => PersonalMenuSnapshot.fromResponse({
        'data': {
          'role': 'owner',
          'items': [],
          'main_keys': [],
          'defaults': [],
          'customized': false,
          'max_main': 4,
        },
      }, 'tour_leader'),
      throwsFormatException,
    );
  });
}
