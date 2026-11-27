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
                        title: Text('${r.vehiclePlate ?? ''} · ${r.reference}', style: const TextStyle(fontWeight: FontWeight.w700)),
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
