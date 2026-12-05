import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';
import 'inspection_report_screen.dart';

/// ✅ M5: دوگمەی ڕەزامەندی دیجیتاڵی.
/// کڕیار هەر کار/پارچەیەک جیا «پەسەند» یان «نا» دەکات، ئینجا بڕیارەکە دەنێرێت.
class EstimateScreen extends StatefulWidget {
  final int estimateId;
  const EstimateScreen({super.key, required this.estimateId});

  @override
  State<EstimateScreen> createState() => _EstimateScreenState();
}

class _EstimateScreenState extends State<EstimateScreen> {
  Estimate? _estimate;
  Object? _error;
  bool _sending = false;
  final Map<int, String> _decisions = {};

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final e = await context.read<ApiService>().estimate(widget.estimateId);
      if (mounted) {
        setState(() {
          _estimate = e;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  double get _selectedTotal =>
      _estimate!.lines.where((l) => _decisions[l.id] == 'approved').fold(0, (sum, l) => sum + l.subtotal);

  bool get _allChosen => _estimate!.lines.every((l) => _decisions.containsKey(l.id));

  Future<void> _submit() async {
    final approved = _decisions.values.where((d) => d == 'approved').length;
    final ok = await confirmDialog(
      context,
      tr('ناردنی بڕیار'),
      tr('{approved} لە {count} کار پەسەند دەکەیت بە {total}. دڵنیایت؟', {'approved': approved, 'count': _estimate!.lines.length, 'total': money(_selectedTotal)}),
      confirm: tr('بەڵێ، بینێرە'),
    );
    if (!ok || !mounted) return;

    setState(() => _sending = true);
    try {
      final e = await context.read<ApiService>().decideEstimate(widget.estimateId, _decisions);
      if (!mounted) return;
      setState(() => _estimate = e);
      showMessage(context, tr('🙏 سوپاس! بڕیارەکەت گەیشتە گەراج'));
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final e = _estimate;

    return Scaffold(
      appBar: AppBar(title: Text(e?.number ?? tr('پەسەندکردن'))),
      body: e == null
          ? (_error != null ? ErrorView(error: _error!, onRetry: _load) : const LoadingView())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(padding: const EdgeInsets.all(20), children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(18),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Row(children: [
                        Expanded(child: Text('🚗 ${e.vehiclePlate ?? ''}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17))),
                        StatusChip(status: e.awaitingDecision ? 'pending' : (e.status == 'declined' || e.status == 'expired' ? 'cancelled' : 'completed'), label: e.statusLabel),
                      ]),
                      if (e.vehicleTitle != null) Text(e.vehicleTitle!, style: TextStyle(color: Theme.of(context).colorScheme.outline)),
                      const SizedBox(height: 12),
                      Row(children: [
                        _Stat(label: tr('کۆی گشتی'), value: money(e.grandTotal)),
                        if (e.totalHours > 0) _Stat(label: tr('کات'), value: tr('{hours} کاتژمێر', {'hours': _hours(e.totalHours)})),
                        if (!e.awaitingDecision) _Stat(label: tr('پەسەندکراو'), value: money(e.approvedTotal), color: AppTheme.success),
                      ]),
                      if (e.advisorNotes != null) ...[
                        const SizedBox(height: 12),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(color: AppTheme.primary.withValues(alpha: .08), borderRadius: BorderRadius.circular(14)),
                          child: Text('👨‍💼 ${e.advisorNotes!}'),
                        ),
                      ],
                      if (e.inspectionId != null)
                        TextButton.icon(
                          onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => InspectionReportScreen(inspectionId: e.inspectionId!))),
                          icon: const Icon(Icons.fact_check_outlined),
                          label: Text(tr('بینینی ڕاپۆرتی پشکنین و وێنەکان')),
                        ),
                      if (e.awaitingDecision && e.expiresAt != null)
                        Text(tr('⏳ تا {date} کارایە', {'date': kuDate(e.expiresAt)}), style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
                    ]),
                  ),
                ),
                const SizedBox(height: 12),
                Row(children: [
                  Expanded(child: SectionTitle(tr('🔧 کارە پێشنیارکراوەکان'))),
                  if (e.awaitingDecision)
                    TextButton(
                      onPressed: () => setState(() {
                        for (final l in e.lines) {
                          _decisions[l.id] = 'approved';
                        }
                      }),
                      child: Text(tr('✅ هەمووی')),
                    ),
                ]),
                for (final line in e.lines) ...[_LineCard(line: line, open: e.awaitingDecision, decision: _decisions[line.id], onChoose: (d) => setState(() => _decisions[line.id] = d)), const SizedBox(height: 10)],
                if (e.awaitingDecision) ...[
                  const SizedBox(height: 8),
                  Text(tr('کۆی پەسەندکراو: {total}', {'total': money(_selectedTotal)}), textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w800, color: AppTheme.success)),
                  const SizedBox(height: 10),
                  FilledButton(
                    onPressed: _allChosen && !_sending ? _submit : null,
                    style: FilledButton.styleFrom(padding: const EdgeInsets.symmetric(vertical: 16)),
                    child: Text(_sending ? tr('ناردن...') : tr('ناردنی بڕیارەکەم ✓')),
                  ),
                  if (!_allChosen) Padding(padding: const EdgeInsets.only(top: 8), child: Text(tr('بۆ هەموو کارەکان «پەسەند» یان «نا» هەڵبژێرە.'), textAlign: TextAlign.center, style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline))),
                ],
              ]),
            ),
    );
  }
}

String _hours(double h) => h == h.roundToDouble() ? h.toStringAsFixed(0) : h.toStringAsFixed(1);

class _Stat extends StatelessWidget {
  final String label;
  final String value;
  final Color? color;
  const _Stat({required this.label, required this.value, this.color});

  @override
  Widget build(BuildContext context) => Expanded(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: TextStyle(fontSize: 11, color: Theme.of(context).colorScheme.outline)),
          Text(value, style: TextStyle(fontWeight: FontWeight.w800, color: color)),
        ]),
      );
}

class _LineCard extends StatelessWidget {
  final EstimateLineItem line;
  final bool open;
  final String? decision;
  final ValueChanged<String> onChoose;
  const _LineCard({required this.line, required this.open, required this.decision, required this.onChoose});

  @override
  Widget build(BuildContext context) {
    final d = open ? decision : line.decision;
    final border = switch (d) { 'approved' => AppTheme.success, 'declined' => Theme.of(context).colorScheme.outline, _ => Theme.of(context).colorScheme.outlineVariant };

    return Card(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18), side: BorderSide(color: border, width: d == null || d == 'pending' ? 1 : 2)),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(line.description, style: const TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 4),
                Text(
                  '${line.isUrgent ? '🔴 پێویستە ئێستا' : '🟡 پێشنیار دەکرێت'}${line.hours != null ? ' · ⏱️ ${_hours(line.hours!)} کاتژمێر' : ''}',
                  style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline),
                ),
              ]),
            ),
            Text(money(line.subtotal), style: const TextStyle(fontWeight: FontWeight.w800)),
          ]),
          const SizedBox(height: 10),
          if (open)
            Row(children: [
              Expanded(
                child: d == 'approved'
                    ? FilledButton(onPressed: () => onChoose('approved'), style: FilledButton.styleFrom(backgroundColor: AppTheme.success), child: Text(tr('✅ پەسەند')))
                    : OutlinedButton(onPressed: () => onChoose('approved'), child: Text(tr('✅ پەسەند'))),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: d == 'declined'
                    ? FilledButton(onPressed: () => onChoose('declined'), style: FilledButton.styleFrom(backgroundColor: const Color(0xFF64748B)), child: Text(tr('❌ نا، سوپاس')))
                    : OutlinedButton(onPressed: () => onChoose('declined'), child: Text(tr('❌ نا، سوپاس'))),
              ),
            ])
          else
            Text(switch (line.decision) { 'approved' => tr('✅ پەسەندکرا'), 'declined' => tr('❌ ڕەتکرایەوە'), _ => tr('⏳ چاوەڕێ') }, style: const TextStyle(fontWeight: FontWeight.w700)),
        ]),
      ),
    );
  }
}
