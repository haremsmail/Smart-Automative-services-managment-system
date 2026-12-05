import 'package:intl/intl.dart' show NumberFormat;
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';
import 'vehicle_care_card.dart';
import 'vehicle_form_screen.dart';

/// 🚗 وردەکاری ئۆتۆمبێل + 🔧 مێژووی دیجیتاڵی چاککردنەوە (Timeline)
class VehicleDetailScreen extends StatefulWidget {
  final Vehicle vehicle;
  const VehicleDetailScreen({super.key, required this.vehicle});

  @override
  State<VehicleDetailScreen> createState() => _VehicleDetailScreenState();
}

class _VehicleDetailScreenState extends State<VehicleDetailScreen> {
  late Vehicle _vehicle = widget.vehicle;
  late Future<List<HistoryItem>> _history = context.read<ApiService>().history(_vehicle.id);
  final _careKey = GlobalKey<VehicleCareCardState>();

  static Map<String, (String, String, Color)> get _types => {
    'work_order': ('🔧', tr('کارنامە'), Color(0xFF2563EB)),
    'inspection': ('🔍', tr('پشکنین'), Color(0xFFD97706)),
    'warranty': ('🛡️', tr('گەرەنتی'), Color(0xFF059669)),
    'appointment': ('📅', tr('نۆرە'), Color(0xFF7C3AED)),
    'repair_request': ('🚨', tr('فریاکەوتن'), Color(0xFFE11D48)),
  };

  Future<void> _edit() async {
    final updated = await Navigator.of(context).push<Vehicle>(MaterialPageRoute(builder: (_) => VehicleFormScreen(vehicle: _vehicle)));
    if (updated != null && mounted) setState(() => _vehicle = updated);
  }

  @override
  Widget build(BuildContext context) {
    final v = _vehicle;
    final outline = Theme.of(context).colorScheme.outline;

    return Scaffold(
      appBar: AppBar(title: Text(v.title), actions: [IconButton(onPressed: _edit, icon: const Icon(Icons.edit_outlined), tooltip: tr('دەستکاری'))]),
      body: RefreshIndicator(
        onRefresh: () async {
          setState(() => _history = context.read<ApiService>().history(v.id));
          await Future.wait([_history, if (_careKey.currentState != null) _careKey.currentState!.reload()]);
        },
        child: ListView(padding: const EdgeInsets.all(20), children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Column(children: [
                PlateBadge(v.plateNumber),
                const SizedBox(height: 16),
                GridView.count(
                  crossAxisCount: 3,
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  childAspectRatio: 1.6,
                  children: [
                    _Spec(tr('کیلۆمەتر'), NumberFormat('#,###').format(v.currentMileage)),
                    _Spec(tr('ساڵ'), '${v.year ?? '—'}'),
                    _Spec(tr('ڕەنگ'), v.color ?? '—'),
                    _Spec(tr('سووتەمەنی'), v.engineLabel ?? '—'),
                    _Spec(tr('گێڕ'), v.transmissionLabel ?? '—'),
                    _Spec('VIN', v.vin == null ? '—' : '…${v.vin!.substring(v.vin!.length - 6)}'),
                  ],
                ),
              ]),
            ),
          ),
          VehicleCareCard(key: _careKey, vehicleId: v.id), // 🛡️📡 گەرەنتی، کێشە و چاککردنەوەی داهاتوو
          const SizedBox(height: 20),
          SectionTitle(tr('🔧 مێژووی چاککردنەوە')),
          FutureBuilder(
            future: _history,
            builder: (context, snap) {
              if (snap.connectionState != ConnectionState.done) return const Padding(padding: EdgeInsets.all(24), child: LoadingView());
              if (snap.hasError) return ErrorView(error: snap.error!, onRetry: () => setState(() => _history = context.read<ApiService>().history(v.id)));
              final items = snap.data!;
              if (items.isEmpty) return EmptyState(emoji: '✨', title: tr('هێشتا هیچ مێژوویەک نییە'), subtitle: tr('هەموو چاککردنەوە و نۆرەکان لێرە تۆمار دەکرێن'));

              return Column(children: [
                for (var i = 0; i < items.length; i++)
                  IntrinsicHeight(
                    child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                      // هێڵی Timeline
                      SizedBox(
                        width: 36,
                        child: Column(children: [
                          Container(
                            width: 34,
                            height: 34,
                            alignment: Alignment.center,
                            decoration: BoxDecoration(color: (_types[items[i].type]?.$3 ?? outline).withValues(alpha: .12), shape: BoxShape.circle),
                            child: Text(_types[items[i].type]?.$1 ?? '•'),
                          ),
                          if (i < items.length - 1) Expanded(child: Container(width: 2, color: Theme.of(context).colorScheme.outlineVariant)),
                        ]),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Padding(
                          padding: const EdgeInsets.only(bottom: 18),
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text(items[i].title, style: const TextStyle(fontWeight: FontWeight.w800)),
                            const SizedBox(height: 2),
                            Text(
                              [kuDate(items[i].date), if (items[i].status != null) items[i].status!, if (items[i].mileage != null) tr('{km} کم', {'km': NumberFormat('#,###').format(items[i].mileage)})].join(' · '),
                              style: TextStyle(fontSize: 12, color: outline),
                            ),
                            if (items[i].details != null && items[i].details!.isNotEmpty) ...[
                              const SizedBox(height: 4),
                              Text(items[i].details!, style: const TextStyle(fontSize: 13)),
                            ],
                          ]),
                        ),
                      ),
                    ]),
                  ),
              ]);
            },
          ),
        ]),
      ),
    );
  }
}

class _Spec extends StatelessWidget {
  final String label;
  final String value;
  const _Spec(this.label, this.value);

  @override
  Widget build(BuildContext context) => Column(mainAxisAlignment: MainAxisAlignment.center, children: [
        Text(label, style: TextStyle(fontSize: 11, color: Theme.of(context).colorScheme.outline)),
        const SizedBox(height: 2),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w800), maxLines: 1, overflow: TextOverflow.ellipsis),
      ]);
}
