import 'package:intl/intl.dart' show NumberFormat;
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/i18n.dart';
import '../../data/api_service.dart';
import '../../widgets/ui.dart';

/// 🛡️📡 تەندروستی ئۆتۆمبێل: گەرەنتی (M10) + کۆدی کێشە لە ئامێری IoT (M11) + چاککردنەوەی داهاتوو (M11)
/// داتا: GET /vehicles/{id}/care — دەقەکان لە سێرڤەرەوە بە زمانی ئەپ دێن.
class VehicleCareCard extends StatefulWidget {
  final int vehicleId;
  const VehicleCareCard({super.key, required this.vehicleId});

  @override
  State<VehicleCareCard> createState() => VehicleCareCardState();
}

class VehicleCareCardState extends State<VehicleCareCard> {
  late Future<Map<String, dynamic>> _care = context.read<ApiService>().vehicleCare(widget.vehicleId);

  /// بۆ «ڕاکێشان بۆ نوێکردنەوە» لە شاشەی ئۆتۆمبێل
  Future<void> reload() async {
    setState(() => _care = context.read<ApiService>().vehicleCare(widget.vehicleId));
    await _care.catchError((_) => <String, dynamic>{});
  }

  static const _sevColor = {'critical': Color(0xFFE11D48), 'high': Color(0xFFF97316), 'medium': Color(0xFFD97706), 'low': Color(0xFF64748B)};

  @override
  Widget build(BuildContext context) {
    final outline = Theme.of(context).colorScheme.outline;
    final km = NumberFormat('#,###');

    return FutureBuilder(
      future: _care,
      builder: (context, snap) {
        if (snap.connectionState != ConnectionState.done || snap.hasError) return const SizedBox.shrink(); // بەشی لاوەکییە، هەڵە پیشان نادات
        final d = snap.data!;
        final codes = (d['codes'] as List? ?? const []).cast<Map<String, dynamic>>();
        final warranties = (d['warranties'] as List? ?? const []).cast<Map<String, dynamic>>();
        final reminders = (d['reminders'] as List? ?? const []).cast<Map<String, dynamic>>();
        if (codes.isEmpty && warranties.isEmpty && reminders.isEmpty) return const SizedBox.shrink();

        return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          const SizedBox(height: 20),
          if (codes.isNotEmpty) ...[
            SectionTitle(tr('📡 کێشەی دۆزراوە')),
            for (final c in codes)
              Card(
                color: (_sevColor[c['severity']] ?? outline).withValues(alpha: .08),
                child: ListTile(
                  leading: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                    decoration: BoxDecoration(color: _sevColor[c['severity']] ?? outline, borderRadius: BorderRadius.circular(8)),
                    child: Text('${c['code']}', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontFamily: 'monospace')),
                  ),
                  title: Text('${c['description']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text('${c['severity_label']}${c['urgent'] == true ? ' · ${tr('تکایە نۆرە بگرە')}' : ''}'),
                ),
              ),
            const SizedBox(height: 12),
          ],
          if (reminders.isNotEmpty) ...[
            SectionTitle(tr('⏰ چاککردنەوەی داهاتوو')),
            Card(
              child: Column(children: [
                for (final r in reminders)
                  ListTile(
                    leading: Text(r['overdue'] == true ? '🔴' : '🔧', style: const TextStyle(fontSize: 22)),
                    title: Text('${r['service']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text([
                      if (r['due_date'] != null) kuDate(DateTime.parse(r['due_date'])),
                      if (r['due_mileage'] != null) tr('{km} کم', {'km': km.format(r['due_mileage'])}),
                    ].join(' · ${tr('یان')} ')),
                  ),
              ]),
            ),
            const SizedBox(height: 12),
          ],
          if (warranties.isNotEmpty) ...[
            SectionTitle(tr('🛡️ گەرەنتییەکانم')),
            Card(
              child: Column(children: [
                for (final w in warranties)
                  ListTile(
                    leading: Text(w['valid'] == true ? '✅' : '⛔', style: const TextStyle(fontSize: 22)),
                    title: Text('${w['description']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text([
                      '${w['status_text']}',
                      if (w['end_mileage'] != null) tr('تا {km} کم', {'km': km.format(w['end_mileage'])}),
                    ].join(' · ')),
                    trailing: w['valid'] == true ? Text(tr('{n} ڕۆژ', {'n': '${w['days_left']}'}), style: TextStyle(color: outline, fontSize: 12)) : null,
                  ),
              ]),
            ),
          ],
        ]);
      },
    );
  }
}
