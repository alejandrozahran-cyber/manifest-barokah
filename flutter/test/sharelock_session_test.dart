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
}
