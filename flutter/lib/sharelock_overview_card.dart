import 'package:flutter/material.dart';

enum SharelockVisualStatus { off, starting, live, delayed, stopUnconfirmed }

SharelockVisualStatus sharelockVisualStatus({
  required bool sharing,
  bool stopPending = false,
  required bool busy,
  required bool needsStart,
  required DateTime? lastSuccess,
  required String? error,
  required DateTime now,
}) {
  if (stopPending) return SharelockVisualStatus.stopUnconfirmed;
  if (!sharing)
    return busy ? SharelockVisualStatus.starting : SharelockVisualStatus.off;
  if (needsStart || lastSuccess == null) return SharelockVisualStatus.starting;
  if (error != null ||
      now.difference(lastSuccess) > const Duration(minutes: 2)) {
    return SharelockVisualStatus.delayed;
  }
  return SharelockVisualStatus.live;
}

class SharelockOverviewCard extends StatelessWidget {
  const SharelockOverviewCard({
    super.key,
    required this.status,
    required this.sharing,
    this.stopPending = false,
    required this.busy,
    required this.remaining,
    required this.detail,
    required this.onToggle,
    this.onExtend,
  });

  final SharelockVisualStatus status;
  final bool sharing;
  final bool stopPending;
  final bool busy;
  final String remaining;
  final String detail;
  final VoidCallback onToggle;
  final VoidCallback? onExtend;

  static const ink = Color(0xFF12242E);
  static const soft = Color(0xFF5B7180);
  static const line = Color(0xFFDCE7EF);
  static const azure = Color(0xFF0077CC);

  @override
  Widget build(BuildContext context) {
    final (color, background, icon, title) = switch (status) {
      SharelockVisualStatus.off => (
        const Color(0xFF536779),
        const Color(0xFFEDF3F7),
        Icons.location_off_outlined,
        'Lokasi tidak dibagikan',
      ),
      SharelockVisualStatus.starting => (
        const Color(0xFF996400),
        const Color(0xFFFFF3D8),
        Icons.gps_not_fixed_rounded,
        'Menunggu konfirmasi',
      ),
      SharelockVisualStatus.live => (
        const Color(0xFF087F5B),
        const Color(0xFFE3F6EE),
        Icons.my_location_rounded,
        'Sharelock aktif',
      ),
      SharelockVisualStatus.stopUnconfirmed => (
        const Color(0xFF996400),
        const Color(0xFFFFF3D8),
        Icons.sync_problem_rounded,
        'Berhenti belum dikonfirmasi',
      ),
      SharelockVisualStatus.delayed => (
        const Color(0xFF996400),
        const Color(0xFFFFF3D8),
        Icons.sync_problem_rounded,
        'Pembaruan tertunda',
      ),
    };
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        border: Border.all(color: line),
        borderRadius: BorderRadius.circular(22),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: background,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Icon(icon, color: color, size: 24),
              ),
              const SizedBox(width: 11),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'LOKASI SAYA',
                      style: Theme.of(context).textTheme.labelSmall?.copyWith(
                        color: soft,
                        letterSpacing: 1.1,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      title,
                      style: TextStyle(
                        color: color,
                        fontWeight: FontWeight.w800,
                        fontSize: 16,
                        height: 1.15,
                      ),
                    ),
                    if (sharing && remaining.isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 3),
                        child: Text(
                          remaining,
                          style: const TextStyle(
                            color: ink,
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            detail,
            style: const TextStyle(fontSize: 12, color: soft, height: 1.35),
          ),
          const SizedBox(height: 13),
          FilledButton.icon(
            key: const ValueKey('sharelock-overview-toggle'),
            onPressed: busy ? null : onToggle,
            icon: busy
                ? const SizedBox(
                    width: 16,
                    height: 16,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : Icon(
                    sharing || stopPending
                        ? Icons.stop_circle_outlined
                        : Icons.share_location_rounded,
                    size: 20,
                  ),
            label: Text(
              busy
                  ? 'Memproses…'
                  : stopPending
                  ? 'Coba hentikan lagi'
                  : sharing
                  ? 'Berhenti berbagi'
                  : 'Bagikan lokasi',
              textAlign: TextAlign.center,
            ),
            style: FilledButton.styleFrom(
              backgroundColor: sharing || stopPending
                  ? const Color(0xFFBD3530)
                  : azure,
              foregroundColor: Colors.white,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
              minimumSize: const Size.fromHeight(48),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(14),
              ),
              textStyle: const TextStyle(
                fontFamily: 'Poppins',
                fontSize: 14,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
          if (sharing && onExtend != null)
            TextButton.icon(
              onPressed: busy ? null : onExtend,
              icon: const Icon(Icons.schedule_rounded, size: 18),
              label: const Text('Ubah durasi'),
              style: TextButton.styleFrom(
                foregroundColor: azure,
                minimumSize: const Size.fromHeight(44),
                textStyle: const TextStyle(
                  fontFamily: 'Poppins',
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
        ],
      ),
    );
  }
}
