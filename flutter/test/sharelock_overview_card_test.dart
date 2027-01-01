import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/sharelock_overview_card.dart';

void main() {
  test(
    'local GPS session never claims server live before confirmation or when stale',
    () {
      final now = DateTime(2027, 1, 1, 12);
      SharelockVisualStatus status({
        bool sharing = true,
        bool stopPending = false,
        bool busy = false,
        bool needsStart = false,
        DateTime? lastSuccess,
        String? error,
      }) => sharelockVisualStatus(
        sharing: sharing,
        stopPending: stopPending,
        busy: busy,
        needsStart: needsStart,
        lastSuccess: lastSuccess,
        error: error,
        now: now,
      );
      expect(status(sharing: false), SharelockVisualStatus.off);
      expect(
        status(sharing: false, stopPending: true),
        SharelockVisualStatus.stopUnconfirmed,
      );
      expect(
        status(sharing: false, busy: true),
        SharelockVisualStatus.starting,
      );
      expect(
        status(needsStart: true, lastSuccess: now),
        SharelockVisualStatus.starting,
      );
      expect(status(), SharelockVisualStatus.starting);
      expect(status(lastSuccess: now), SharelockVisualStatus.live);
      expect(
        status(lastSuccess: now.subtract(const Duration(seconds: 91))),
        SharelockVisualStatus.live,
      );
      expect(
        status(lastSuccess: now.subtract(const Duration(seconds: 121))),
        SharelockVisualStatus.delayed,
      );
      expect(
        status(lastSuccess: now, error: 'gagal'),
        SharelockVisualStatus.delayed,
      );
    },
  );
  testWidgets(
    'compact action card supports 320 wide, large text and safe start/stop',
    (tester) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      int toggle = 0, extend = 0;
      Future<void> render(
        SharelockVisualStatus status,
        bool sharing, {
        bool busy = false,
      }) async {
        await tester.pumpWidget(
          MaterialApp(
            home: Scaffold(
              body: MediaQuery(
                data: const MediaQueryData(
                  size: Size(320, 640),
                  textScaler: TextScaler.linear(1.3),
                ),
                child: ListView(
                  padding: const EdgeInsets.all(14),
                  children: [
                    SharelockOverviewCard(
                      status: status,
                      sharing: sharing,
                      busy: busy,
                      remaining: sharing ? 'sisa 22 menit' : '',
                      detail: sharing
                          ? 'Posisi diterima • ±15 m • baru saja'
                          : 'Bagikan lokasi hanya saat diperlukan.',
                      onToggle: () => toggle++,
                      onExtend: sharing ? () => extend++ : null,
                    ),
                  ],
                ),
              ),
            ),
          ),
        );
        await tester.pump();
        expect(tester.takeException(), isNull);
      }

      await render(SharelockVisualStatus.off, false);
      expect(find.text('Lokasi tidak dibagikan'), findsOneWidget);
      await tester.tap(find.text('Bagikan lokasi'));
      expect(toggle, 1);
      await render(SharelockVisualStatus.starting, true, busy: true);
      expect(find.text('Menunggu konfirmasi'), findsOneWidget);
      expect(
        tester
            .widget<FilledButton>(
              find.byKey(const ValueKey('sharelock-overview-toggle')),
            )
            .onPressed,
        isNull,
      );
      await render(SharelockVisualStatus.delayed, true);
      expect(find.text('Pembaruan tertunda'), findsOneWidget);
      await render(SharelockVisualStatus.live, true);
      expect(find.text('Sharelock aktif'), findsOneWidget);
      await tester.tap(find.text('Berhenti berbagi'));
      await tester.tap(find.text('Ubah durasi'));
      expect(toggle, 2);
      expect(extend, 1);
    },
  );
}
