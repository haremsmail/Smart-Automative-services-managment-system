import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';
import 'estimate_screen.dart';
import 'inspection_report_screen.dart';

/// 📄 ڕاپۆرت و پەسەندکردن: داواکارییەکانی پەسەندکردن (M5) + ڕاپۆرتەکانی پشکنین (M4)
class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key});

  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  late Future<(List<Estimate>, List<InspectionReport>)> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<(List<Estimate>, List<InspectionReport>)> _load() async {
    final api = context.read<ApiService>();
    final r = await Future.wait([api.estimates(), api.inspections()]);
    return (r[0] as List<Estimate>, r[1] as List<InspectionReport>);
  }

  Future<void> _refresh() async {
    setState(() => _future = _load());
    await _future;
  }

  Future<void> _open(Widget screen) async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen));
    if (mounted) _refresh();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(tr('ڕاپۆرت و پەسەندکردن'))),
        body: RefreshIndicator(
          onRefresh: _refresh,
          child: FutureBuilder(
            future: _future,
            builder: (context, snap) {
              if (snap.connectionState != ConnectionState.done) return const LoadingView();
              if (snap.hasError) return ErrorView(error: snap.error!, onRetry: _refresh);
              final (estimates, reports) = snap.data!;

              if (estimates.isEmpty && reports.isEmpty) {
                return ListView(children: [
                  SizedBox(height: 80),
                  EmptyState(emoji: '📄', title: tr('هێشتا هیچ ڕاپۆرتێک نییە'), subtitle: tr('کاتێک گەراج ئۆتۆمبێلەکەت دەپشکنێت، ڕاپۆرت و نرخ لێرە دەردەکەون.')),
                ]);
              }

              return ListView(padding: const EdgeInsets.all(20), children: [
                if (estimates.isNotEmpty) ...[
                  SectionTitle(tr('💬 خەمڵاندن و پەسەندکردن')),
                  for (final e in estimates) ...[EstimateCard(estimate: e, onTap: () => _open(EstimateScreen(estimateId: e.id))), const SizedBox(height: 10)],
                  const SizedBox(height: 14),
                ],
                if (reports.isNotEmpty) ...[
                  SectionTitle(tr('🔍 ڕاپۆرتی پشکنین')),
                  for (final r in reports)
                    Card(
                      child: ListTile(
                        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                        leading: CircleAvatar(
                          backgroundColor: AppTheme.primary.withValues(alpha: .12),
                          child: Text('${r.healthScore ?? '-'}', style: const TextStyle(fontWeight: FontWeight.w900, color: AppTheme.primary)),
                        ),
                        title: Row(children: [
                          Flexible(child: Text('${r.vehiclePlate ?? ''} · ${r.reference}', style: const TextStyle(fontWeight: FontWeight.w700))),
                          if (r.isNew) ...[
                            const SizedBox(width: 6),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
                              decoration: BoxDecoration(color: AppTheme.primary, borderRadius: BorderRadius.circular(8)),
                              child: Text(tr('نوێ'), style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.w800)),
                            ),
                          ],
                        ]),
                        subtitle: Text('🟢 ${r.good}  🟡 ${r.fair}  🔴 ${r.poor} · ${kuDate(r.sentAt)}'),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => _open(InspectionReportScreen(inspectionId: r.id)),
                      ),
                    ),
                ],
              ]);
            },
          ),
        ),
      );
}

/// کارتی خەمڵاندن (لە سەرەکی و لیستدا)
class EstimateCard extends StatelessWidget {
  final Estimate estimate;
  final VoidCallback onTap;
  const EstimateCard({super.key, required this.estimate, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final waiting = estimate.awaitingDecision;

    return Card(
      color: waiting ? AppTheme.warning.withValues(alpha: .10) : null,
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
        leading: Text(waiting ? '💬' : '🧾', style: const TextStyle(fontSize: 26)),
        title: Text(waiting ? tr('گەراج چاوەڕێی پەسەندکردنی تۆیە') : estimate.statusLabel, style: const TextStyle(fontWeight: FontWeight.w800)),
        subtitle: Text('${estimate.vehiclePlate ?? ''} · ${money(estimate.grandTotal)} · ${tr('{count} کار', {'count': estimate.lines.length})}'),
        trailing: const Icon(Icons.chevron_right),
        onTap: onTap,
      ),
    );
  }
}

/// 🔔 کارتی «ڕاپۆرتی نوێی پشکنین» لە سەرەکی (تا کڕیار دەیکاتەوە)
class NewReportCard extends StatelessWidget {
  final InspectionReport report;
  final VoidCallback onTap;
  const NewReportCard({super.key, required this.report, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final score = report.healthScore ?? 0;

    return Material(
      borderRadius: BorderRadius.circular(22),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Ink(
          padding: const EdgeInsets.all(18),
          decoration: const BoxDecoration(
            gradient: LinearGradient(colors: [Color(0xFF1D4ED8), Color(0xFF7C3AED)], begin: AlignmentDirectional.topStart, end: AlignmentDirectional.bottomEnd),
          ),
          child: Row(children: [
            Container(
              width: 58,
              height: 58,
              alignment: Alignment.center,
              decoration: BoxDecoration(color: Colors.white.withValues(alpha: .18), shape: BoxShape.circle),
              child: Text('$score', style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w900)),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                    decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(10)),
                    child: Text(tr('نوێ'), style: const TextStyle(color: Color(0xFF1D4ED8), fontSize: 11, fontWeight: FontWeight.w900)),
                  ),
                  const SizedBox(width: 8),
                  Flexible(child: Text(tr('ڕاپۆرتی پشکنین ئامادەیە'), overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w800))),
                ]),
                const SizedBox(height: 4),
                Text('🚗 ${report.vehiclePlate ?? ''} · 🟢 ${report.good}  🟡 ${report.fair}  🔴 ${report.poor}', style: TextStyle(color: Colors.white.withValues(alpha: .9), fontSize: 13)),
              ]),
            ),
            const Icon(Icons.chevron_right, color: Colors.white, size: 28),
          ]),
        ),
      ),
    );
  }
}
