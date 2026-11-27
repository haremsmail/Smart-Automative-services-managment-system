import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';
import 'book_appointment_screen.dart';

/// 📅 نۆرەکانم: داهاتوو و پێشوو
class AppointmentsScreen extends StatefulWidget {
  const AppointmentsScreen({super.key});

  @override
  State<AppointmentsScreen> createState() => _AppointmentsScreenState();
}

class _AppointmentsScreenState extends State<AppointmentsScreen> {
  late Future<List<Appointment>> _future = context.read<ApiService>().appointments();

  Future<void> _refresh() async {
    setState(() => _future = context.read<ApiService>().appointments());
    await _future;
  }

  Future<void> _book() async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => BookAppointmentScreen()));
    _refresh();
  }

  Future<void> _cancel(Appointment a) async {
    final ok = await confirmDialog(context, tr('هەڵوەشاندنەوەی نۆرە'), tr('نۆرەی {ref} هەڵبوەشێنرێتەوە؟', {'ref': a.reference}), confirm: tr('هەڵوەشاندنەوە'), danger: true);
    if (!ok || !mounted) return;
    try {
      await context.read<ApiService>().cancelAppointment(a.id);
      if (mounted) showMessage(context, tr('نۆرە هەڵوەشێنرایەوە.'));
      _refresh();
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(tr('نۆرەکانم'))),
        floatingActionButton: FloatingActionButton.extended(onPressed: _book, icon: Icon(Icons.add), label: Text(tr('نۆرەی نوێ'))),
        body: FutureBuilder(
          future: _future,
          builder: (context, snap) {
            if (snap.connectionState != ConnectionState.done) return LoadingView();
            if (snap.hasError) return ErrorView(error: snap.error!, onRetry: _refresh);
            final all = snap.data!;
            if (all.isEmpty) {
              return EmptyState(emoji: '📅', title: tr('هیچ نۆرەیەکت نییە'), subtitle: tr('نۆرە بگرە و کاتی چاوەڕوانی لە گەراج کەم بکەرەوە'), action: FilledButton(onPressed: _book, child: Text(tr('گرتنی نۆرە'))));
            }
            final upcoming = all.where((a) => a.isActive).toList();
            final past = all.where((a) => !a.isActive).toList();

            return RefreshIndicator(
              onRefresh: _refresh,
              child: ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 96), children: [
                if (upcoming.isNotEmpty) ...[
                  SectionTitle(tr('داهاتوو')),
                  for (final a in upcoming) ...[_AppointmentCard(a, onCancel: a.canCancel ? () => _cancel(a) : null), const SizedBox(height: 12)],
                ],
                if (past.isNotEmpty) ...[
                  SectionTitle(tr('پێشوو')),
                  for (final a in past) ...[Opacity(opacity: .75, child: _AppointmentCard(a)), const SizedBox(height: 12)],
                ],
              ]),
            );
          },
        ),
      );
}

class _AppointmentCard extends StatelessWidget {
  final Appointment a;
  final VoidCallback? onCancel;
  const _AppointmentCard(this.a, {this.onCancel});

  @override
  Widget build(BuildContext context) {
    final outline = Theme.of(context).colorScheme.outline;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Text(a.reference, style: const TextStyle(fontWeight: FontWeight.w900, letterSpacing: .5)),
            const Spacer(),
            StatusChip(status: a.status, label: a.statusLabel),
          ]),
          const SizedBox(height: 12),
          Row(children: [
            const Icon(Icons.event, size: 18, color: AppTheme.primary),
            const SizedBox(width: 6),
            Text(kuDateTime(a.scheduledAt), style: const TextStyle(fontWeight: FontWeight.w700)),
          ]),
          const SizedBox(height: 6),
          Text('${a.vehiclePlate ?? ''} · ${a.branchName ?? ''}${a.technician != null ? ' · 👨‍🔧 ${a.technician}' : ''}', style: TextStyle(fontSize: 13, color: outline)),
          const SizedBox(height: 10),
          Wrap(spacing: 6, runSpacing: 6, children: [
            for (final s in a.services) Chip(label: Text('${s['name']}'), visualDensity: VisualDensity.compact),
          ]),
          if (a.totalPrice != null) ...[
            const SizedBox(height: 8),
            Text(tr('کۆی خەمڵێنراو: {total}', {'total': money(a.totalPrice!)}), style: const TextStyle(fontWeight: FontWeight.w700)),
          ],
          if (a.status == 'pending')
            Padding(padding: const EdgeInsets.only(top: 8), child: Text(tr('⏳ چاوەڕێی پشتڕاستکردنەوەی گەراجە'), style: TextStyle(fontSize: 12, color: AppTheme.warning))),
          if (onCancel != null) ...[
            const SizedBox(height: 8),
            Align(alignment: AlignmentDirectional.centerEnd, child: TextButton.icon(onPressed: onCancel, icon: const Icon(Icons.close, size: 18), label: Text(tr('هەڵوەشاندنەوە')), style: TextButton.styleFrom(foregroundColor: AppTheme.danger))),
          ],
        ]),
      ),
    );
  }
}
