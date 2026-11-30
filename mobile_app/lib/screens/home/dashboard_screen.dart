import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/i18n.dart';

import '../../core/config.dart';
import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../state/session.dart';
import '../../widgets/ui.dart';
import '../appointments/book_appointment_screen.dart';
import '../repair/new_repair_request_screen.dart';
import '../repair/repair_requests_screen.dart';
import '../repair/repair_tracking_screen.dart';
import '../reports/estimate_screen.dart';
import '../reports/inspection_report_screen.dart';
import '../reports/reports_screen.dart';

typedef _DashData = (List<RepairRequest>, List<Appointment>, List<Estimate>, List<InspectionReport>, List<WorkOrderProgress>, List<CustomerInvoice>);

/// 🏠 شاشەی سەرەکی: دوگمەی گەورەی 🚨، داواکارییە کراوەکان، نۆرەی داهاتوو
class DashboardScreen extends StatefulWidget {
  final void Function(int tab) onOpenTab;
  const DashboardScreen({super.key, required this.onOpenTab});

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> with WidgetsBindingObserver {
  /// 🔄 هەر ٢٠ چرکە بێدەنگ نوێ دەبێتەوە (تەنها کاتێک ئەپ کراوەیە، بۆ پاراستنی باتری)
  Timer? _timer;
  _DashData? _last;
  late Future<(List<RepairRequest>, List<Appointment>, List<Estimate>, List<InspectionReport>, List<WorkOrderProgress>, List<CustomerInvoice>)> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
    WidgetsBinding.instance.addObserver(this);
    _startTimer();
  }

  void _startTimer() {
    _timer?.cancel();
    _timer = Timer.periodic(AppConfig.homeRefresh, (_) => _silentRefresh());
  }

  Future<void> _silentRefresh() async {
    try {
      final data = await _load();
      if (mounted) setState(() => _future = Future.value(data));
    } catch (_) {
      // ئینتەرنێت نەبوو: داتای پێشوو دەمێنێت، جاری داهاتوو هەوڵ دەدرێتەوە
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _silentRefresh(); // گەڕایەوە بۆ ئەپ ← یەکسەر نوێ بکەرەوە
      _startTimer();
    } else if (state == AppLifecycleState.paused) {
      _timer?.cancel();
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  Future<(List<RepairRequest>, List<Appointment>, List<Estimate>, List<InspectionReport>, List<WorkOrderProgress>, List<CustomerInvoice>)> _load() async {
    final api = context.read<ApiService>();
    final results = await Future.wait([api.repairRequests(), api.appointments(), api.estimates(), api.inspections(), api.workOrders(), api.invoices()]);
    return (results[0] as List<RepairRequest>, results[1] as List<Appointment>, results[2] as List<Estimate>, results[3] as List<InspectionReport>, results[4] as List<WorkOrderProgress>, results[5] as List<CustomerInvoice>);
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
  Widget build(BuildContext context) {
    final name = context.watch<Session>().customer?.firstName ?? '';

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _refresh,
          child: ListView(padding: const EdgeInsets.all(20), children: [
            Text(tr('سڵاو {name} 👋', {'name': name}), style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
            Text(tr('ئەمڕۆ چۆن یارمەتیت بدەین؟'), style: TextStyle(color: Theme.of(context).colorScheme.outline)),
            const SizedBox(height: 20),

            // 🚨 دوگمەی گەورەی فریاکەوتن
            _SosCard(onTap: () => _open(const NewRepairRequestScreen())),
            const SizedBox(height: 14),

            Row(children: [
              Expanded(child: _QuickAction(icon: Icons.event_available, label: tr('نۆرە بگرە'), color: AppTheme.primary, onTap: () => _open(const BookAppointmentScreen()))),
              const SizedBox(width: 12),
              Expanded(child: _QuickAction(icon: Icons.directions_car, label: tr('ئۆتۆمبێلەکانم'), color: AppTheme.success, onTap: () => widget.onOpenTab(1))),
              const SizedBox(width: 12),
              Expanded(child: _QuickAction(icon: Icons.fact_check_outlined, label: tr('ڕاپۆرتەکان'), color: AppTheme.warning, onTap: () => _open(const ReportsScreen()))),
            ]),
            SizedBox(height: 24),

            FutureBuilder(
              future: _future,
              builder: (context, snap) {
                if (snap.hasData) _last = snap.data;
                // لە کاتی نوێکردنەوەی بێدەنگدا داتای پێشوو پیشان دەدرێت (بێ لەرزین)
                if (snap.connectionState != ConnectionState.done && _last == null) return Padding(padding: EdgeInsets.all(32), child: LoadingView());
                if (snap.hasError) return ErrorView(error: snap.error!, onRetry: _refresh);

                final (requests, appointments, estimates, reports, workOrders, invoices) = snap.data ?? _last!;
                final activeOrders = workOrders.where((w) => w.isActive).toList();
                final waiting = estimates.where((e) => e.awaitingDecision).toList();
                final newReports = reports.where((r) => r.isNew).toList();
                final open = requests.where((r) => r.isOpen).toList();
                final upcoming = appointments.where((a) => a.isActive).toList()
                  ..sort((a, b) => (a.scheduledAt ?? DateTime(0)).compareTo(b.scheduledAt ?? DateTime(0)));

                return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  // 💬 M5: گەراج چاوەڕێی پەسەندکردنی کڕیارە
                  // 🔧 M6: ئۆتۆمبێلەکەت لە چاککردندایە / ✅ ئامادەیە
                  for (final w in activeOrders) ...[RepairProgressCard(order: w), const SizedBox(height: 10)],
                  // 🔍 M4: ڕاپۆرتی نوێی پشکنین (هێشتا نەبینراوە)
                  for (final r in newReports) ...[NewReportCard(report: r, onTap: () => _open(InspectionReportScreen(inspectionId: r.id))), const SizedBox(height: 10)],
                  if (newReports.isNotEmpty && waiting.isEmpty) const SizedBox(height: 14),
                  if (waiting.isNotEmpty) ...[
                    for (final e in waiting) ...[EstimateCard(estimate: e, onTap: () => _open(EstimateScreen(estimateId: e.id))), SizedBox(height: 10)],
                    SizedBox(height: 14),
                  ],
                  if (open.isNotEmpty) ...[
                    SectionTitle(tr('🚨 داواکارییە کراوەکان')),
                    for (final r in open) ...[RepairRequestCard(request: r, onTap: () => _open(RepairTrackingScreen(requestId: r.id))), SizedBox(height: 10)],
                    SizedBox(height: 14),
                  ],
                  SectionTitle(tr('📅 نۆرەی داهاتوو'), trailing: TextButton(onPressed: () => widget.onOpenTab(2), child: Text(tr('هەموو')))),
                  if (upcoming.isEmpty)
                    Card(child: ListTile(leading: Text('🗓️', style: TextStyle(fontSize: 26)), title: Text(tr('هیچ نۆرەیەکت نییە')), subtitle: Text(tr('کلیک بکە بۆ گرتنی نۆرە')), onTap: () => _open(const BookAppointmentScreen())))
                  else
                    _AppointmentTile(upcoming.first),
                  const SizedBox(height: 14),
                  // 🧾 M8: پسوولەکانم
                  if (invoices.isNotEmpty) ...[InvoicesSection(invoices: invoices), const SizedBox(height: 14)],
                  if (requests.any((r) => !r.isOpen))
                    TextButton.icon(onPressed: () => _open(const RepairRequestsScreen()), icon: const Icon(Icons.history), label: Text(tr('مێژووی داواکارییەکانی چاککردنەوە'))),
                ]);
              },
            ),
          ]),
        ),
      ),
    );
  }
}

class _SosCard extends StatelessWidget {
  final VoidCallback onTap;
  const _SosCard({required this.onTap});

  @override
  Widget build(BuildContext context) => Material(
        borderRadius: BorderRadius.circular(24),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Ink(
            padding: const EdgeInsets.all(22),
            decoration: const BoxDecoration(gradient: LinearGradient(colors: [Color(0xFFE11D48), Color(0xFFF97316)], begin: Alignment.topRight, end: Alignment.bottomLeft)),
            child: Row(children: [
              Container(
                width: 60,
                height: 60,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: Colors.white.withValues(alpha: .2), shape: BoxShape.circle),
                child: const Text('🚨', style: TextStyle(fontSize: 30)),
              ),
              const SizedBox(width: 16),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(tr('ئۆتۆمبێلەکەم تێکچووە'), style: TextStyle(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w800)),
                  SizedBox(height: 4),
                  Text(tr('شوێنەکەت بنێرە، نزیکترین وەستا دێت'), style: TextStyle(color: Colors.white, fontSize: 13)),
                ]),
              ),
              const Icon(Icons.chevron_right, color: Colors.white, size: 30),
            ]),
          ),
        ),
      );
}

class _QuickAction extends StatelessWidget {
  final IconData icon;
  final String label;
  final Color color;
  final VoidCallback onTap;
  const _QuickAction({required this.icon, required this.label, required this.color, required this.onTap});

  @override
  Widget build(BuildContext context) => Card(
        child: InkWell(
          borderRadius: BorderRadius.circular(20),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 18),
            child: Column(children: [
              CircleAvatar(radius: 22, backgroundColor: color.withValues(alpha: .12), child: Icon(icon, color: color)),
              const SizedBox(height: 8),
              Text(label, style: const TextStyle(fontWeight: FontWeight.w700)),
            ]),
          ),
        ),
      );
}

class _AppointmentTile extends StatelessWidget {
  final Appointment a;
  const _AppointmentTile(this.a);

  @override
  Widget build(BuildContext context) => Card(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(children: [
            Container(
              width: 56,
              padding: const EdgeInsets.symmetric(vertical: 8),
              decoration: BoxDecoration(color: AppTheme.primary.withValues(alpha: .1), borderRadius: BorderRadius.circular(14)),
              child: Column(children: [
                Text('${a.scheduledAt?.day ?? ''}', style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w900, color: AppTheme.primary)),
                Text(a.scheduledAt == null ? '' : '${a.scheduledAt!.hour.toString().padLeft(2, '0')}:${a.scheduledAt!.minute.toString().padLeft(2, '0')}', style: const TextStyle(fontSize: 12, color: AppTheme.primary)),
              ]),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(a.services.map((s) => s['name']).join(I18n.current == AppLang.en ? ', ' : '، '), maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 4),
                Text('${kuDate(a.scheduledAt)} · ${a.vehiclePlate ?? ''}', style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
              ]),
            ),
            StatusChip(status: a.status, label: a.statusLabel),
          ]),
        ),
      );
}

/// کارتی داواکاری چاککردنەوە (لە سەرەکی و لیستی مێژوو بەکاردێت)
class RepairRequestCard extends StatelessWidget {
  final RepairRequest request;
  final VoidCallback onTap;
  const RepairRequestCard({super.key, required this.request, required this.onTap});

  @override
  Widget build(BuildContext context) => Card(
        child: InkWell(
          borderRadius: BorderRadius.circular(20),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Row(children: [
              CircleAvatar(backgroundColor: statusColor(request.status).withValues(alpha: .12), child: Icon(Icons.car_crash_outlined, color: statusColor(request.status))),
              const SizedBox(width: 14),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('${request.issueLabel} · ${request.vehiclePlate ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 4),
                  Text('${request.reference} · ${kuDateTime(request.createdAt)}', style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
                ]),
              ),
              StatusChip(status: request.status, label: request.statusLabel),
            ]),
          ),
        ),
      );
}

/// 🔧 کارتی پێشکەوتنی چاککردنەوە (M6): «٢ لە ٣ کار تەواو بوو» یان «✅ ئامادەیە»
class RepairProgressCard extends StatelessWidget {
  final WorkOrderProgress order;
  const RepairProgressCard({super.key, required this.order});

  @override
  Widget build(BuildContext context) {
    final ready = order.isReady;
    final colors = ready ? const [Color(0xFF059669), Color(0xFF10B981)] : const [Color(0xFF0F172A), Color(0xFF334155)];

    return Material(
      borderRadius: BorderRadius.circular(22),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => _showJobs(context),
        child: Ink(
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(gradient: LinearGradient(colors: colors, begin: AlignmentDirectional.topStart, end: AlignmentDirectional.bottomEnd)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Text(ready ? '✅' : '🔧', style: const TextStyle(fontSize: 28)),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(ready ? tr('ئۆتۆمبێلەکەت ئامادەیە بۆ وەرگرتن') : tr('ئۆتۆمبێلەکەت لە چاککردندایە'),
                      style: const TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w800)),
                  Text('🚗 ${order.vehiclePlate ?? ''} · ${order.statusLabel}', style: TextStyle(color: Colors.white.withValues(alpha: .85), fontSize: 12)),
                ]),
              ),
              const Icon(Icons.chevron_right, color: Colors.white),
            ]),
            const SizedBox(height: 14),
            ClipRRect(
              borderRadius: BorderRadius.circular(8),
              child: LinearProgressIndicator(value: order.ratio, minHeight: 8, backgroundColor: Colors.white24, valueColor: const AlwaysStoppedAnimation(Colors.white)),
            ),
            const SizedBox(height: 6),
            Text(tr('{done} لە {total} کار تەواو بوو', {'done': order.done, 'total': order.total}), style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)),
          ]),
        ),
      ),
    );
  }

  void _showJobs(BuildContext context) => showModalBottomSheet(
        context: context,
        showDragHandle: true,
        builder: (sheet) => SafeArea(
          child: ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(20, 0, 20, 20), children: [
            Text('🔧 ${order.number} · ${order.vehiclePlate ?? ''}', style: Theme.of(sheet).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
            const SizedBox(height: 12),
            for (final j in order.jobs)
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: Text(switch (j.status) { 'done' => '✅', 'in_progress' => '🔧', 'paused' => '⏸️', _ => '⏳' }, style: const TextStyle(fontSize: 22)),
                title: Text(j.title, style: const TextStyle(fontWeight: FontWeight.w700)),
                subtitle: Text([j.statusLabel, if (j.technician != null) '👨‍🔧 ${j.technician}'].join(' · ')),
              ),
          ]),
        ),
      );
}
/// 🧾 پسوولەکانم (M8): قەرزی ماوە + دوایین پسوولەکان. کرتە ← پسوولەی ئەلیکترۆنی دەکرێتەوە
class InvoicesSection extends StatelessWidget {
  final List<CustomerInvoice> invoices;
  const InvoicesSection({super.key, required this.invoices});

  static String _money(double v) => v.round().toString().replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+$)'), (m) => '${m[1]},');

  @override
  Widget build(BuildContext context) {
    final balance = invoices.fold<double>(0, (sum, i) => sum + i.balance);
    final overdue = invoices.any((i) => i.overdue);

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      SectionTitle(tr('🧾 پسوولەکانم')),
      if (balance > 0)
        Container(
          margin: const EdgeInsets.only(bottom: 10),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: overdue ? const Color(0xFFFFE4E6) : const Color(0xFFFEF3C7),
            borderRadius: BorderRadius.circular(16),
          ),
          child: Row(children: [
            Text(overdue ? '⏰' : '💳', style: const TextStyle(fontSize: 24)),
            const SizedBox(width: 10),
            Expanded(child: Text(overdue ? tr('پارەدانت دواکەوتووە') : tr('قەرزی ماوە'), style: const TextStyle(fontWeight: FontWeight.w700, color: Color(0xFF7C2D12)))),
            Text('${_money(balance)} ${tr('د.ع')}', style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 16, color: Color(0xFF9F1239))),
          ]),
        ),
      for (final i in invoices.take(4))
        Card(
          child: ListTile(
            leading: Text(i.type == 'workshop' ? '🔧' : '🛒', style: const TextStyle(fontSize: 24)),
            title: Text('${i.number}${i.vehiclePlate != null ? ' · ${i.vehiclePlate}' : ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
            subtitle: Text(i.balance > 0 ? '${i.statusLabel} · ${tr('ماوە')}: ${_money(i.balance)}' : i.statusLabel),
            trailing: Text(_money(i.total), style: TextStyle(fontWeight: FontWeight.w900, color: i.isPaid ? const Color(0xFF059669) : const Color(0xFFE11D48))),
            onTap: i.receiptUrl == null ? null : () => launchUrl(Uri.parse(i.receiptUrl!), mode: LaunchMode.externalApplication),
          ),
        ),
    ]);
  }
}
