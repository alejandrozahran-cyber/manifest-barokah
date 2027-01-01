import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/team_chat_page.dart';

void main() {
  test('chat transport IDs are unique RFC4122 v4', () {
    final ids = List.generate(50, (_) => chatUuid());
    expect(ids.toSet().length, 50);
    expect(
      ids.every(
        (v) => RegExp(
          r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
        ).hasMatch(v),
      ),
      isTrue,
    );
  });
  testWidgets(
    'native chat opens group, displays messages, sends text through shared API',
    (tester) async {
      final posts = <String>[];
      final body = <String, dynamic>{};
      final api = TeamChatApi(
        identity: () => 'owner:uji',
        get: (path) async {
          if (path.endsWith('/groups'))
            return {
              'me': 1,
              'data': [
                {'id': 3, 'name': 'Tim Uji', 'unread': 1},
              ],
            };
          if (path.endsWith('/groups/3'))
            return {
              'id': 3,
              'name': 'Tim Uji',
              'members': [
                {'id': 1, 'name': 'Saya'},
                {'id': 2, 'name': 'Uji'},
              ],
            };
          if (path.contains('/messages'))
            return {
              'data': [
                {
                  'id': 4,
                  'kind': 'text',
                  'body': 'Halo tim',
                  'sender_name': 'Uji',
                  'mine': false,
                  'created_at': '2027-01-01T13:00:00Z',
                },
              ],
              'more': false,
            };
          throw StateError(path);
        },
        post: (path, value) async {
          posts.add(path);
          if (path.endsWith('/messages')) body.addAll(value);
          return {'id': 5};
        },
        put: (_, __) async => {},
        upload: (_, __, ___) async => {},
        openSnap: (_) async => Uint8List(0),
      );
      await tester.pumpWidget(MaterialApp(home: TeamChatPage(api: api)));
      await tester.pump();
      await tester.pump();
      expect(find.text('Tim Uji'), findsOneWidget);
      await tester.tap(find.text('Tim Uji'));
      await tester.pump();
      await tester.pump();
      await tester.pump();
      expect(find.text('Halo tim'), findsOneWidget);
      await tester.enterText(find.byType(TextField), 'Pesan baru');
      await tester.tap(find.byTooltip('Kirim'));
      await tester.pump();
      await tester.pump();
      expect(posts, contains('/api/team-chat/groups/3/messages'));
      expect(body['body'], 'Pesan baru');
      expect(body['kind'], 'text');
      expect(body['client_id'], isNotEmpty);
      await tester.pumpWidget(const SizedBox());
    },
  );
}
