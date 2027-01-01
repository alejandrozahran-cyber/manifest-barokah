import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geolocator/geolocator.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:barokah_manifest/sharelock_session.dart';

Position sample({DateTime? timestamp}) => Position(
  longitude: 107.1,
  latitude: -6.9,
  timestamp: timestamp ?? DateTime.now(),
  accuracy: 10,
  altitude: 0,
  altitudeAccuracy: 0,
  heading: 0,
  headingAccuracy: 0,
  speed: 0,
  speedAccuracy: 0,
);

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  // This is a session/service test, not a widget test. Real asynchronous
  // stream cancellation must complete outside the widget test fake clock.
  test(
    'location session outlives page listener and app background, stops explicitly',
    () async {
      SharedPreferences.setMockInitialValues({});
      final calls = <String>[];
      final payloads = <Map<String, dynamic>>[];
      var cancelled = false;
      final stream = StreamController<Position>(
        onCancel: () => cancelled = true,
      );
      final session = SharelockSession(
        locationEnabled: () async => true,
        permission: () async => LocationPermission.whileInUse,
        accuracy: () async => LocationAccuracyStatus.precise,
        positions: (_) => stream.stream,
        freshPosition: () async => sample(),
      );
      session.bind(
        identity: () => 'role:uji',
        post: (path, body) async {
          calls.add(path);
          payloads.add(body);
          if (path == '/api/sharelock/stop')
            return {'ok': true, 'sharing': false};
          return {
            'expires_at': DateTime.now()
                .add(const Duration(minutes: 15))
                .toIso8601String(),
          };
        },
      );
      var pageTicks = 0;
      void listener() => pageTicks++;
      session.addListener(listener);
      await session.start(minutes: 15);
      expect(session.sharing, isTrue);
      stream.add(sample());
      await Future<void>.delayed(Duration.zero);
      await Future<void>.delayed(Duration.zero);
      expect(calls, contains('/api/sharelock/location'));
      expect(payloads.first['start'], isTrue);
      final id = payloads.first['session_id'];
      expect(id, matches(RegExp(r'^[0-9a-f-]{36}$')));
      session.removeListener(
        listener,
      ); // leaving the map page, not stopping sharing
      final previous = pageTicks;
      session.didChangeAppLifecycleState(AppLifecycleState.paused);
      expect(session.sharing, isTrue);
      expect(cancelled, isFalse);
      stream.add(sample());
      await Future<void>.delayed(Duration.zero);
      expect(pageTicks, previous);
      await session.stop();
      expect(session.sharing, isFalse);
      expect(cancelled, isTrue);
      expect(calls.last, '/api/sharelock/stop');
      expect(payloads.last['session_id'], id);
      await session.clear();
      await stream.close();
      session.dispose();
    },
  );
  test('account change ends stream and rejects old-account location', () async {
    SharedPreferences.setMockInitialValues({});
    var actor = 'one';
    var cancelled = false;
    final calls = <String>[];
    final stream = StreamController<Position>(onCancel: () => cancelled = true);
    final session = SharelockSession(
      locationEnabled: () async => true,
      permission: () async => LocationPermission.whileInUse,
      accuracy: () async => LocationAccuracyStatus.precise,
      positions: (_) => stream.stream,
    );
    session.bind(
      identity: () => actor,
      post: (path, body) async {
        calls.add(path);
        return {};
      },
    );
    await session.start(minutes: 15);
    actor = 'two';
    stream.add(sample());
    await Future<void>.delayed(Duration.zero);
    expect(calls, isEmpty);
    await session.clear();
    expect(cancelled, isTrue);
    expect(session.sharing, isFalse);
    await stream.close();
    session.dispose();
  });
  test(
    'rejected ping does not claim live; stop retry preserves UUID and never restarts GPS',
    () async {
      SharedPreferences.setMockInitialValues({});
      final stream = StreamController<Position>();
      final bodies = <Map<String, dynamic>>[];
      var stops = 0;
      String? id;
      final session = SharelockSession(
        locationEnabled: () async => true,
        permission: () async => LocationPermission.whileInUse,
        accuracy: () async => LocationAccuracyStatus.precise,
        positions: (_) => stream.stream,
        freshPosition: () async => sample(),
      );
      session.bind(
        identity: () => 'role:retry',
        post: (path, body) async {
          bodies.add(body);
          if (path == '/api/sharelock/location') {
            id ??= body['session_id'] as String;
            return {
              'ok': true,
              'sharing': true,
              'session_id': id,
              'position_accepted': false,
            };
          }
          if (path == '/api/sharelock/extend')
            return {'ok': true, 'sharing': true, 'session_id': id};
          if (++stops == 1) throw StateError('offline');
          return {'ok': true, 'sharing': false};
        },
      );
      await session.start(minutes: 15);
      stream.add(sample());
      await Future<void>.delayed(const Duration(milliseconds: 20));
      expect(session.lastSuccess, isNull);
      expect(session.error, contains('Posisi lama'));
      await session.extend(15, 'add');
      expect(bodies.last['session_id'], id);
      await session.stop();
      expect(session.stopPending, isTrue);
      expect(session.sharing, isFalse);
      expect(session.error, contains('belum mengonfirmasi'));
      final sent = bodies.length;
      await session.start(minutes: 15);
      expect(bodies.length, sent);
      expect(session.sharing, isFalse);
      await session.stop();
      expect(session.stopPending, isFalse);
      expect(bodies.last['session_id'], id);
      expect(session.error, isNull);
      await session.clear();
      await stream.close();
      session.dispose();
    },
  );

  test(
    'cold authenticated bind offers exact previous-session stop, never starts GPS',
    () async {
      const old = 'a3e45f60-9e12-4bd7-8123-90aabbccddef';
      SharedPreferences.setMockInitialValues({
        'sharelock_server_session_v1': '{"account":"role:same","id":"$old"}',
      });
      var calls = 0;
      final session = SharelockSession(locationEnabled: () async => true);
      session.bind(
        identity: () => 'role:same',
        getStatus: () async => {
          'statuses': [
            {'username': 'same', 'session_id': old},
          ],
        },
        post: (path, body) async {
          calls++;
          expect(path, '/api/sharelock/stop');
          expect(body['session_id'], old);
          return {'ok': true, 'sharing': false};
        },
      );
      await session.start(minutes: 15);
      expect(calls, 0);
      expect(session.stopPending, isTrue);
      expect(session.sharing, isFalse);
      await session.stop();
      expect(calls, 1);
      expect(session.stopPending, isFalse);
      await session.clear();
      session.dispose();
    },
  );

  test(
    'lost first start response persists exact UUID, recovered stop checks scoped server',
    () async {
      SharedPreferences.setMockInitialValues({});
      final stream = StreamController<Position>();
      String? id;
      final first = SharelockSession(
        locationEnabled: () => Future.value(true),
        permission: () => Future.value(LocationPermission.whileInUse),
        accuracy: () => Future.value(LocationAccuracyStatus.precise),
        positions: (_) => stream.stream,
        freshPosition: () async => sample(),
      );
      first.bind(
        identity: () => 'role:same',
        post: (path, body) async {
          id = body['session_id'] as String;
          throw StateError('response lost');
        },
      );
      await first.start(minutes: 15);
      stream.add(sample());
      await Future<void>.delayed(const Duration(milliseconds: 20));
      expect(id, isNotNull);
      final prefs = await SharedPreferences.getInstance();
      expect(prefs.getString('sharelock_server_session_v1'), contains(id!));
      await first.clear();
      await stream.close();
      first.dispose();
      var supported = false, attempts = 0;
      final recovered = SharelockSession(
        locationEnabled: () => Future.value(true),
      );
      recovered.bind(
        identity: () => 'role:same',
        getStatus: () async => {
          'statuses': [
            {'username': 'same', if (supported) 'session_id': id},
          ],
        },
        post: (path, body) async {
          attempts++;
          expect(path, '/api/sharelock/stop');
          expect(body['session_id'], id);
          return {'ok': true, 'sharing': false};
        },
      );
      await recovered.start(minutes: 15);
      expect(recovered.sharing, isFalse);
      expect(recovered.stopPending, isTrue);
      await recovered
          .stop(); // legacy backend: no session_id field, do not POST.
      expect(attempts, 0);
      expect(recovered.stopPending, isTrue);
      supported = true;
      await recovered.stop();
      expect(attempts, 1);
      expect(recovered.stopPending, isFalse);
      expect(prefs.getString('sharelock_server_session_v1'), isNull);
      await recovered.clear();
      recovered.dispose();
    },
  );
}
