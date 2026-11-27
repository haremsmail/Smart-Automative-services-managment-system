import 'dart:async';
import '../../core/i18n.dart';

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api_client.dart';
import '../../core/config.dart';
import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import 'package:latlong2/latlong.dart';

import '../../widgets/live_tracking_map.dart';
import '../../widgets/location_map.dart';
import '../../widgets/ui.dart';

/// 📡 بەدواداچوونی ڕاستەوخۆی داواکاری: هەر ١٥ چرکە دۆخەکە نوێ دەبێتەوە.
class RepairTrackingScreen extends StatefulWidget {
  final int requestId;
  const RepairTrackingScreen({super.key, required this.requestId});

  @override
  State<RepairTrackingScreen> createState() => _RepairTrackingScreenState();
}

class _RepairTrackingScreenState extends State<RepairTrackingScreen> {
  RepairRequest? _request;
  Object? _error;
  Timer? _timer;
  bool _cancelling = false;

  static List<String> get _steps => [tr('نێردرا'), tr('وەرگیرا'), tr('لە ڕێگادایە'), tr('گەیشت'), tr('تەواو')];

  @override
  void initState() {
    super.initState();
    _fetch();
    _timer = Timer.periodic(AppConfig.trackingRefresh, (_) => _fetch(silent: true));
  }

  @override
  void dispose() {
    _timer?.cancel(); // 🔋 کاتێک شاشەکە داخرا، نوێکردنەوە ڕادەگیرێت
    super.dispose();
  }

  Future<void> _fetch({bool silent = false}) async {
    try {
      final r = await context.read<ApiService>().repairRequest(widget.requestId);
      if (!mounted) return;
      final changed = _request != null && _request!.status != r.status;
      setState(() {
        _request = r;
        _error = null;
      });
      if (changed) showMessage(context, '🔔 ${r.statusLabel}');
      if (!r.isOpen) _timer?.cancel(); // داخرا ← چیتر پێویست نییە
    } catch (e) {
      if (mounted && !silent) setState(() => _error = e);
    }
  }

  Future<void> _call(String? phone) async {
    if (phone == null || phone.isEmpty) return;
    final uri = Uri(scheme: 'tel', path: phone);
    if (!await launchUrl(uri) && mounted) showMessage(context, tr('نەتوانرا پەیوەندی بکرێت.'), error: true);
  }

  Future<void> _cancel() async {
    final ok = await confirmDialog(context, tr('هەڵوەشاندنەوە'), tr('دڵنیایت دەتەوێت داواکارییەکە هەڵبوەشێنیتەوە؟'), confirm: tr('هەڵوەشاندنەوە'), danger: true);
    if (!ok || !mounted) return;
    setState(() => _cancelling = true);
    try {
      final r = await context.read<ApiService>().cancelRepairRequest(widget.requestId);
      if (mounted) setState(() => _request = r);
      _timer?.cancel();
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e);
    } finally {
      if (mounted) setState(() => _cancelling = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final r = _request;

    return Scaffold(
      appBar: AppBar(title: Text(r?.reference ?? tr('داواکاری'))),
      body: r == null
          ? (_error != null ? ErrorView(error: _error!, onRetry: _fetch) : const LoadingView())
          : RefreshIndicator(
              onRefresh: _fetch,
              child: ListView(padding: const EdgeInsets.all(20), children: [
                // دۆخی ئێستا
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(children: [
                      Text(_statusEmoji(r.status), style: const TextStyle(fontSize: 48)),
                      const SizedBox(height: 8),
                      Text(r.statusLabel, textAlign: TextAlign.center, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800, color: statusColor(r.status))),
                      const SizedBox(height: 4),
                      Text('${r.issueLabel} · ${r.vehiclePlate ?? ''}', style: TextStyle(color: Theme.of(context).colorScheme.outline)),
                      if (r.step >= 0) ...[const SizedBox(height: 20), _Progress(step: r.step, steps: _steps)],
                      if (r.isOpen)
                        Padding(
                          padding: const EdgeInsets.only(top: 14),
                          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                            SizedBox(width: 12, height: 12, child: CircularProgressIndicator(strokeWidth: 2, color: Theme.of(context).colorScheme.outline)),
                            const SizedBox(width: 8),
                            Text(tr('خۆکارانە نوێ دەبێتەوە'), style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
                          ]),
                        ),
                    ]),
                  ),
                ),
                const SizedBox(height: 14),

                // 👨‍🔧 وەستا (تەنها پاش ناردن)
                if (r.technicianName != null)
                  Card(
                    color: const Color(0xFF7C3AED).withValues(alpha: .08),
                    child: ListTile(
                      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                      leading: const CircleAvatar(radius: 24, child: Text('👨‍🔧', style: TextStyle(fontSize: 22))),
                      title: Text(r.technicianName!, style: const TextStyle(fontWeight: FontWeight.w800)),
                      subtitle: Text(r.status == 'dispatched' ? tr('لە ڕێگادایە بۆ لات 🚗') : tr('وەستای تۆ')),
                      trailing: r.technicianPhone == null
                          ? null
                          : IconButton.filled(onPressed: () => _call(r.technicianPhone), icon: const Icon(Icons.call), tooltip: tr('پەیوەندی')),
                    ),
                  ),

                if (r.resolutionNotes != null) ...[
                  const SizedBox(height: 14),
                  Card(color: AppTheme.success.withValues(alpha: .08), child: ListTile(leading: const Icon(Icons.check_circle, color: AppTheme.success), title: Text(tr('چی کرا')), subtitle: Text(r.resolutionNotes!))),
                ],
                if (r.cancelReason != null) ...[
                  const SizedBox(height: 14),
                  Card(child: ListTile(leading: const Icon(Icons.info_outline), title: Text(tr('هۆکار')), subtitle: Text(r.cancelReason!))),
                ],
                const SizedBox(height: 14),

                // 📡 وەستا لە ڕێگادایە ← نەخشەی ڕاستەوخۆ (🚗 تۆ + 👨‍🔧 وەستا)
                if (r.technicianLocation != null) ...[
                  LiveTrackingMap(
                    customer: LatLng(r.location.latitude, r.location.longitude),
                    technician: LatLng(r.technicianLocation!.latitude, r.technicianLocation!.longitude),
                  ),
                  const SizedBox(height: 10),
                  Card(
                    color: const Color(0xFF7C3AED).withValues(alpha: .08),
                    child: ListTile(
                      leading: const Text('📡', style: TextStyle(fontSize: 26)),
                      title: Text(
                        r.status == 'arrived' ? tr('وەستا گەیشتە لات ✅') : tr('وەستا {km} کم لێتەوە دوورە', {'km': r.technicianDistanceKm?.toStringAsFixed(1) ?? '?'}),
                        style: const TextStyle(fontWeight: FontWeight.w800),
                      ),
                      subtitle: Text(r.technicianLocationAt == null ? tr('شوێنی ڕاستەوخۆ') : tr('دوایین نوێکردنەوە: {time}', {'time': kuDateTime(r.technicianLocationAt)})),
                    ),
                  ),
                ] else ...[
                  // 📍 تەنها شوێنی ئۆتۆمبێل
                  LocationMap(latitude: r.location.latitude, longitude: r.location.longitude, height: 180),
                  if (r.status == 'dispatched')
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: Text(tr('📡 چاوەڕێی شوێنی وەستا...'), textAlign: TextAlign.center, style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
                    ),
                ],
                const SizedBox(height: 10),
                Card(
                  child: Column(children: [
                    if (r.branchName != null)
                      ListTile(
                        leading: const Icon(Icons.store_outlined),
                        title: Text(r.branchName!),
                        subtitle: Text(r.distanceKm == null ? tr('لقی گەراج') : tr('نزیکترین لق · {km} کم', {'km': r.distanceKm!.toStringAsFixed(1)})),
                        trailing: r.branchPhone == null ? null : IconButton(onPressed: () => _call(r.branchPhone), icon: const Icon(Icons.call_outlined)),
                      ),
                    if (r.locationNote != null) ListTile(leading: const Icon(Icons.place_outlined), title: Text(r.locationNote!)),
                    if (r.description != null) ListTile(leading: const Icon(Icons.notes), title: Text(r.description!)),
                    ListTile(leading: const Icon(Icons.schedule), title: Text(kuDateTime(r.createdAt)), subtitle: Text(tr('کاتی ناردن'))),
                  ]),
                ),

                if (r.canCancel) ...[
                  const SizedBox(height: 20),
                  OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(foregroundColor: AppTheme.danger, side: const BorderSide(color: AppTheme.danger)),
                    onPressed: _cancelling ? null : _cancel,
                    icon: const Icon(Icons.close),
                    label: Text(tr('هەڵوەشاندنەوەی داواکاری')),
                  ),
                ],
              ]),
            ),
    );
  }

  String _statusEmoji(String s) => switch (s) {
        'pending' => '⏳',
        'accepted' => '✅',
        'dispatched' => '🚗',
        'arrived' => '📍',
        'resolved' => '🎉',
        'towed' => '🚛',
        'rejected' => '❌',
        _ => '🚫',
      };
}

/// هێڵی پێشکەوتن: نێردرا ← وەرگیرا ← لە ڕێگادایە ← گەیشت ← تەواو
class _Progress extends StatelessWidget {
  final int step;
  final List<String> steps;
  const _Progress({required this.step, required this.steps});

  @override
  Widget build(BuildContext context) => Row(children: [
        for (var i = 0; i < steps.length; i++)
          Expanded(
            child: Column(children: [
              AnimatedContainer(
                duration: const Duration(milliseconds: 400),
                height: 6,
                margin: const EdgeInsets.symmetric(horizontal: 2),
                decoration: BoxDecoration(color: i <= step ? AppTheme.success : Theme.of(context).colorScheme.outlineVariant, borderRadius: BorderRadius.circular(4)),
              ),
              const SizedBox(height: 6),
              Text(steps[i], textAlign: TextAlign.center, style: TextStyle(fontSize: 10, fontWeight: i == step ? FontWeight.w800 : FontWeight.w400, color: i <= step ? AppTheme.success : Theme.of(context).colorScheme.outline)),
            ]),
          ),
      ]);
}
