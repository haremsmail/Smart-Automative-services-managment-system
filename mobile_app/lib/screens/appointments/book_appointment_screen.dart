import 'package:intl/intl.dart' show DateFormat;
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';

/// 📅 گرتنی نۆرە بە ٤ هەنگاو: خزمەتگوزاری ← ئۆتۆمبێل ← ڕۆژ و کات ← پشتڕاستکردنەوە
/// تەنها کاتە بەتاڵە ڕاستەقینەکان پیشان دەدرێن (شوێنی کار + وەستا لە شەفتدا).
class BookAppointmentScreen extends StatefulWidget {
  const BookAppointmentScreen({super.key});

  @override
  State<BookAppointmentScreen> createState() => _BookAppointmentScreenState();
}

class _BookAppointmentScreenState extends State<BookAppointmentScreen> {
  late Future<(List<Branch>, List<ServiceItem>, List<Vehicle>)> _future;
  int _step = 0;

  int? _branchId;
  final Set<int> _serviceIds = {};
  int? _vehicleId;
  DateTime _date = DateUtils.dateOnly(DateTime.now());
  Slot? _slot;
  final _notes = TextEditingController();

  Future<(List<Slot>, int, double)>? _slots;
  bool _booking = false;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<(List<Branch>, List<ServiceItem>, List<Vehicle>)> _load() async {
    final api = context.read<ApiService>();
    final r = await Future.wait([api.branches(), api.services(), api.vehicles()]);
    final branches = r[0] as List<Branch>;
    final vehicles = r[2] as List<Vehicle>;
    _branchId ??= branches.isNotEmpty ? branches.first.id : null;
    if (vehicles.length == 1) _vehicleId = vehicles.first.id;
    return (branches, r[1] as List<ServiceItem>, vehicles);
  }

  void _loadSlots() {
    _slot = null;
    _slots = context.read<ApiService>().slots(_branchId!, DateFormat('yyyy-MM-dd').format(_date), _serviceIds.toList());
  }

  bool get _canContinue => switch (_step) {
        0 => _branchId != null && _serviceIds.isNotEmpty,
        1 => _vehicleId != null,
        2 => _slot != null,
        _ => !_booking,
      };

  void _next() {
    if (_step == 1) setState(_loadSlots);
    if (_step < 3) {
      setState(() => _step++);
    } else {
      _book();
    }
  }

  Future<void> _book() async {
    setState(() => _booking = true);
    try {
      final a = await context.read<ApiService>().bookAppointment(
            vehicleId: _vehicleId!,
            branchId: _branchId!,
            serviceIds: _serviceIds.toList(),
            // کاتی گەراج (نەک کاتی مۆبایل)، ئەگەر مۆبایل لە ناوچەیەکی کاتی جیاواز بێت
            scheduledAt: '${DateFormat('yyyy-MM-dd').format(_date)} ${_slot!.time}',
            notes: _notes.text.trim(),
          );
      if (!mounted) return;
      await showDialog(
        context: context,
        builder: (ctx) => AlertDialog(
          icon: const Text('🎉', style: TextStyle(fontSize: 44)),
          title: Text(tr('نۆرەکەت نێردرا\n{ref}', {'ref': a.reference}), textAlign: TextAlign.center),
          content: Text(tr('گەراج بەم زووانە پشتڕاستی دەکاتەوە. دۆخەکەی لە بەشی «نۆرەکان» دەبینیت.'), textAlign: TextAlign.center),
          actions: [FilledButton(onPressed: () => Navigator.pop(ctx), child: Text(tr('باشە')))],
        ),
      );
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (!mounted) return;
      showMessage(context, e);
      // کاتەکە لەو کاتەدا گیرا؟ ← کاتەکان نوێ بکەرەوە
      setState(() {
        _step = 2;
        _loadSlots();
      });
    } finally {
      if (mounted) setState(() => _booking = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(tr('نۆرەی نوێ'))),
        body: FutureBuilder(
          future: _future,
          builder: (context, snap) {
            if (snap.connectionState != ConnectionState.done) return const LoadingView();
            if (snap.hasError) return ErrorView(error: snap.error!, onRetry: () => setState(() => _future = _load()));
            final (branches, services, vehicles) = snap.data!;

            return Column(children: [
              _StepBar(step: _step),
              Expanded(
                child: AnimatedSwitcher(
                  duration: const Duration(milliseconds: 220),
                  child: KeyedSubtree(
                    key: ValueKey(_step),
                    child: switch (_step) {
                      0 => _servicesStep(branches, services),
                      1 => _vehicleStep(vehicles),
                      2 => _timeStep(),
                      _ => _confirmStep(branches, services, vehicles),
                    },
                  ),
                ),
              ),
              SafeArea(
                top: false,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 8, 20, 12),
                  child: Row(children: [
                    if (_step > 0) ...[
                      Expanded(child: OutlinedButton(onPressed: _booking ? null : () => setState(() => _step--), child: Text(tr('گەڕانەوە')))),
                      const SizedBox(width: 12),
                    ],
                    Expanded(
                      flex: 2,
                      child: FilledButton(
                        onPressed: _canContinue ? _next : null,
                        child: _booking
                            ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                            : Text(_step == 3 ? tr('✓ ناردنی نۆرە') : tr('دواتر')),
                      ),
                    ),
                  ]),
                ),
              ),
            ]);
          },
        ),
      );

  // ------------------------------------------------------------ ١. خزمەتگوزاری
  Widget _servicesStep(List<Branch> branches, List<ServiceItem> services) {
    final byCategory = <String, List<ServiceItem>>{};
    for (final s in services) {
      byCategory.putIfAbsent(s.category, () => []).add(s);
    }
    final total = services.where((s) => _serviceIds.contains(s.id)).fold<double>(0, (a, s) => a + s.price);

    return ListView(padding: const EdgeInsets.all(20), children: [
      if (branches.length > 1) ...[
        DropdownButtonFormField<int>(
          initialValue: _branchId,
          decoration: InputDecoration(labelText: tr('لق'), prefixIcon: Icon(Icons.store_outlined)),
          items: branches.map((b) => DropdownMenuItem(value: b.id, child: Text(b.name))).toList(),
          onChanged: (v) => setState(() => _branchId = v),
        ),
        const SizedBox(height: 16),
      ],
      for (final entry in byCategory.entries) ...[
        SectionTitle(entry.key),
        for (final s in entry.value)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Card(
              child: CheckboxListTile(
                value: _serviceIds.contains(s.id),
                onChanged: (v) => setState(() => v! ? _serviceIds.add(s.id) : _serviceIds.remove(s.id)),
                title: Text(s.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(tr('~{hours} کاتژمێر · {price}', {'hours': s.hours, 'price': money(s.price)})),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
              ),
            ),
          ),
      ],
      if (_serviceIds.isNotEmpty)
        Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(color: AppTheme.primary.withValues(alpha: .08), borderRadius: BorderRadius.circular(16)),
          child: Text(tr('کۆی خەمڵێنراو: {total}', {'total': money(total)}), textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w800)),
        ),
    ]);
  }

  // ------------------------------------------------------------ ٢. ئۆتۆمبێل
  Widget _vehicleStep(List<Vehicle> vehicles) => vehicles.isEmpty
      ? EmptyState(emoji: '🚗', title: tr('سەرەتا ئۆتۆمبێلێک زیاد بکە'), subtitle: tr('لە بەشی «ئۆتۆمبێلەکانم»'))
      : ListView(padding: const EdgeInsets.all(20), children: [
          SectionTitle(tr('کام ئۆتۆمبێل؟')),
          for (final v in vehicles)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Card(
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(20),
                  side: BorderSide(color: _vehicleId == v.id ? AppTheme.primary : Theme.of(context).colorScheme.outlineVariant, width: _vehicleId == v.id ? 2 : 1),
                ),
                child: ListTile(
                  contentPadding: const EdgeInsets.all(12),
                  onTap: () => setState(() => _vehicleId = v.id),
                  leading: Icon(_vehicleId == v.id ? Icons.radio_button_checked : Icons.radio_button_off, color: AppTheme.primary),
                  title: Text(v.title, style: const TextStyle(fontWeight: FontWeight.w700)),
                  trailing: PlateBadge(v.plateNumber),
                ),
              ),
            ),
        ]);

  // ------------------------------------------------------------ ٣. ڕۆژ و کات
  Widget _timeStep() => ListView(padding: const EdgeInsets.all(20), children: [
        SectionTitle(tr('کام ڕۆژ؟')),
        SizedBox(
          height: 78,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            itemCount: 14,
            separatorBuilder: (_, _) => const SizedBox(width: 8),
            itemBuilder: (_, i) {
              final d = DateUtils.dateOnly(DateTime.now()).add(Duration(days: i));
              final selected = DateUtils.isSameDay(d, _date);
              return InkWell(
                borderRadius: BorderRadius.circular(16),
                onTap: () => setState(() {
                  _date = d;
                  _loadSlots();
                }),
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 180),
                  width: 66,
                  decoration: BoxDecoration(
                    color: selected ? AppTheme.primary : Theme.of(context).cardTheme.color,
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: selected ? AppTheme.primary : Theme.of(context).colorScheme.outlineVariant),
                  ),
                  child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                    Text(kuDay(d), style: TextStyle(fontSize: 10, color: selected ? Colors.white : null)),
                    Text('${d.day}', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900, color: selected ? Colors.white : null)),
                  ]),
                ),
              );
            },
          ),
        ),
        const SizedBox(height: 20),
        SectionTitle(tr('کام کات؟')),
        FutureBuilder(
          future: _slots,
          builder: (context, snap) {
            if (snap.connectionState != ConnectionState.done) return const Padding(padding: EdgeInsets.all(24), child: LoadingView());
            if (snap.hasError) return ErrorView(error: snap.error!, onRetry: () => setState(_loadSlots));
            final (slots, minutes, _) = snap.data!;
            if (slots.isEmpty) return EmptyState(emoji: '😔', title: tr('ئەم ڕۆژە پڕە'), subtitle: tr('تکایە ڕۆژێکی تر هەڵبژێرە'));

            return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(tr('ماوەی کار: {minutes} خولەک', {'minutes': minutes}), style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
              const SizedBox(height: 10),
              Wrap(spacing: 8, runSpacing: 8, children: [
                for (final s in slots)
                  ChoiceChip(
                    selected: _slot?.time == s.time,
                    onSelected: (_) => setState(() => _slot = s),
                    label: SizedBox(width: 52, child: Text(s.time, textAlign: TextAlign.center, textDirection: TextDirection.ltr, style: const TextStyle(fontWeight: FontWeight.w700))),
                  ),
              ]),
            ]);
          },
        ),
      ]);

  // ------------------------------------------------------------ ٤. پشتڕاستکردنەوە
  Widget _confirmStep(List<Branch> branches, List<ServiceItem> services, List<Vehicle> vehicles) {
    final chosen = services.where((s) => _serviceIds.contains(s.id)).toList();
    final vehicle = vehicles.firstWhere((v) => v.id == _vehicleId);
    final branch = branches.firstWhere((b) => b.id == _branchId);

    return ListView(padding: const EdgeInsets.all(20), children: [
      Card(
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(children: [
            const Text('📅', style: TextStyle(fontSize: 40)),
            Text('${kuDate(_date)} · ${_slot!.time}', style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
            const Divider(height: 28),
            _Row(tr('ئۆتۆمبێل'), '${vehicle.title} · ${vehicle.plateNumber}'),
            _Row(tr('لق'), branch.name),
            for (final s in chosen) _Row(s.name, money(s.price)),
            const Divider(height: 24),
            _Row(tr('کۆ'), money(chosen.fold<double>(0, (a, s) => a + s.price)), bold: true),
          ]),
        ),
      ),
      const SizedBox(height: 16),
      TextField(controller: _notes, maxLines: 3, maxLength: 1000, decoration: InputDecoration(labelText: tr('تێبینی بۆ گەراج (ئارەزوومەندانە)'), hintText: tr('بۆ نموونە: دەنگێک لە بریک دێت'))),
    ]);
  }
}

class _Row extends StatelessWidget {
  final String label;
  final String value;
  final bool bold;
  const _Row(this.label, this.value, {this.bold = false});

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.symmetric(vertical: 4),
        child: Row(children: [
          Expanded(child: Text(label, style: TextStyle(color: Theme.of(context).colorScheme.outline))),
          Text(value, style: TextStyle(fontWeight: bold ? FontWeight.w900 : FontWeight.w600)),
        ]),
      );
}

class _StepBar extends StatelessWidget {
  final int step;
  const _StepBar({required this.step});

  static List<String> get _labels => [tr('خزمەتگوزاری'), tr('ئۆتۆمبێل'), tr('کات'), tr('پشتڕاستکردنەوە')];

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 4, 20, 8),
        child: Row(children: [
          for (var i = 0; i < _labels.length; i++)
            Expanded(
              child: Column(children: [
                AnimatedContainer(
                  duration: const Duration(milliseconds: 300),
                  height: 5,
                  margin: const EdgeInsets.symmetric(horizontal: 2),
                  decoration: BoxDecoration(color: i <= step ? AppTheme.primary : Theme.of(context).colorScheme.outlineVariant, borderRadius: BorderRadius.circular(4)),
                ),
                const SizedBox(height: 4),
                Text(_labels[i], style: TextStyle(fontSize: 10, fontWeight: i == step ? FontWeight.w800 : FontWeight.w400)),
              ]),
            ),
        ]),
      );
}
