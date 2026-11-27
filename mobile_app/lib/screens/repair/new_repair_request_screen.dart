import 'package:geolocator/geolocator.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../core/api_client.dart';
import '../../core/location.dart';
import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/location_map.dart';
import '../../widgets/ui.dart';
import '../vehicles/vehicle_form_screen.dart';
import 'repair_tracking_screen.dart';

/// 🚨 «ئۆتۆمبێلەکەم تێکچووە»: ٣ هەنگاو: ئۆتۆمبێل ← کێشە ← 📍 شوێن ← ناردن
class NewRepairRequestScreen extends StatefulWidget {
  const NewRepairRequestScreen({super.key});

  @override
  State<NewRepairRequestScreen> createState() => _NewRepairRequestScreenState();
}

class _NewRepairRequestScreenState extends State<NewRepairRequestScreen> {
  late Future<(List<Vehicle>, List<IssueType>)> _future;
  int? _vehicleId;
  String? _issue;
  Position? _position;
  bool _locating = false;
  bool _sending = false;
  final _description = TextEditingController();
  final _note = TextEditingController();

  static const _issueEmoji = {
    'battery': '🔋', 'flat_tire': '🛞', 'overheating': '🔥', 'wont_start': '🔑',
    'brakes': '🛑', 'accident': '💥', 'other': '❓',
  };

  @override
  void initState() {
    super.initState();
    _future = _load();
    _locate(); // یەکسەر هەوڵی وەرگرتنی شوێن بدە
  }

  @override
  void dispose() {
    _description.dispose();
    _note.dispose();
    super.dispose();
  }

  Future<(List<Vehicle>, List<IssueType>)> _load() async {
    final api = context.read<ApiService>();
    final r = await Future.wait([api.vehicles(), api.issueTypes()]);
    final vehicles = r[0] as List<Vehicle>;
    if (vehicles.length == 1) _vehicleId = vehicles.first.id;
    return (vehicles, r[1] as List<IssueType>);
  }

  Future<void> _locate() async {
    setState(() => _locating = true);
    try {
      final p = await LocationService.current();
      if (mounted) setState(() => _position = p);
    } on LocationException catch (e) {
      if (!mounted) return;
      showMessage(context, e.message, error: true);
      if (e.openSettings) LocationService.openSettings();
    } catch (_) {
      if (mounted) showMessage(context, tr('نەتوانرا شوێنەکەت وەربگیرێت. دووبارە هەوڵ بدەرەوە.'), error: true);
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  bool get _ready => _vehicleId != null && _issue != null && _position != null && !_sending;

  Future<void> _send() async {
    final ok = await confirmDialog(context, tr('🚨 ناردنی داواکاری'), tr('داواکارییەکەت دەنێردرێت بۆ نزیکترین لقی گەراج. دڵنیایت؟'), confirm: tr('ناردن'), danger: true);
    if (!ok || !mounted) return;

    setState(() => _sending = true);
    try {
      final request = await context.read<ApiService>().sendRepairRequest(
            vehicleId: _vehicleId!,
            issueType: _issue!,
            latitude: _position!.latitude,
            longitude: _position!.longitude,
            description: _description.text.trim(),
            locationNote: _note.text.trim(),
          );
      if (!mounted) return;
      Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => RepairTrackingScreen(requestId: request.id)));
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(tr('🚨 داواکاری چاککردنەوە'))),
        body: FutureBuilder(
          future: _future,
          builder: (context, snap) {
            if (snap.connectionState != ConnectionState.done) return const LoadingView();
            if (snap.hasError) return ErrorView(error: snap.error!, onRetry: () => setState(() => _future = _load()));

            final (vehicles, issues) = snap.data!;

            if (vehicles.isEmpty) {
              return EmptyState(
                emoji: '🚗',
                title: tr('سەرەتا ئۆتۆمبێلەکەت زیاد بکە'),
                subtitle: tr('بۆ ناردنی داواکاری، پێویستە ئۆتۆمبێلێکت تۆمار کردبێت.'),
                action: FilledButton.icon(
                  onPressed: () async {
                    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const VehicleFormScreen()));
                    setState(() => _future = _load());
                  },
                  icon: const Icon(Icons.add),
                  label: Text(tr('زیادکردنی ئۆتۆمبێل')),
                ),
              );
            }

            return ListView(padding: const EdgeInsets.all(20), children: [
              // ١. ئۆتۆمبێل
              SectionTitle(tr('١. کام ئۆتۆمبێل؟')),
              Wrap(spacing: 8, runSpacing: 8, children: [
                for (final v in vehicles)
                  ChoiceChip(
                    selected: _vehicleId == v.id,
                    onSelected: (_) => setState(() => _vehicleId = v.id),
                    avatar: Icon(Icons.directions_car, size: 18),
                    label: Text('${v.plateNumber} · ${v.make}'),
                  ),
              ]),
              SizedBox(height: 20),

              // ٢. کێشە
              SectionTitle(tr('٢. کێشەکە چییە؟')),
              GridView.count(
                crossAxisCount: 3,
                shrinkWrap: true,
                physics: NeverScrollableScrollPhysics(),
                mainAxisSpacing: 10,
                crossAxisSpacing: 10,
                childAspectRatio: 1.05,
                children: [
                  for (final i in issues)
                    _IssueTile(
                      emoji: _issueEmoji[i.key] ?? '❓',
                      label: i.label,
                      selected: _issue == i.key,
                      onTap: () => setState(() => _issue = i.key),
                    ),
                ],
              ),
              SizedBox(height: 12),
              TextField(controller: _description, maxLines: 2, maxLength: 1000, decoration: InputDecoration(labelText: tr('وەسف (ئارەزوومەندانە)'), hintText: tr('بۆ نموونە: بزوێنەر دەست پێناکات، دەنگی کلیک دێت'))),
              SizedBox(height: 8),

              // ٣. شوێن
              SectionTitle(tr('٣. 📍 شوێنەکەت'), trailing: TextButton.icon(onPressed: _locating ? null : _locate, icon: Icon(Icons.my_location, size: 18), label: Text(tr('نوێکردنەوە')))),
              if (_locating)
                Card(child: Padding(padding: EdgeInsets.all(28), child: Column(children: [CircularProgressIndicator(), SizedBox(height: 12), Text(tr('دۆزینەوەی شوێنەکەت...'))])))
              else if (_position == null)
                Card(child: ListTile(leading: Icon(Icons.location_off, color: AppTheme.danger), title: Text(tr('شوێنەکەت دیاری نەکراوە')), trailing: FilledButton(style: FilledButton.styleFrom(minimumSize: Size(80, 40)), onPressed: _locate, child: Text(tr('دۆزینەوە')))))
              else ...[
                LocationMap(latitude: _position!.latitude, longitude: _position!.longitude),
                Padding(
                  padding: const EdgeInsets.only(top: 6),
                  child: Text(tr('وردی: ±{meters} مەتر', {'meters': _position!.accuracy.round()}), style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline)),
                ),
              ],
              const SizedBox(height: 12),
              TextField(controller: _note, maxLength: 255, decoration: InputDecoration(labelText: tr('نیشانەی شوێن (ئارەزوومەندانە)'), hintText: tr('بۆ نموونە: نزیک پردی سەرچنار، لای بەنزینخانە'), prefixIcon: Icon(Icons.place_outlined))),
              const SizedBox(height: 16),

              FilledButton.icon(
                style: FilledButton.styleFrom(backgroundColor: AppTheme.danger),
                onPressed: _ready ? _send : null,
                icon: _sending ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white)) : const Icon(Icons.send),
                label: Text(tr('ناردنی داواکاری')),
              ),
              if (!_ready && !_sending)
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text(
                    _vehicleId == null ? tr('ئۆتۆمبێل هەڵبژێرە') : _issue == null ? tr('جۆری کێشە هەڵبژێرە') : tr('چاوەڕێی شوێنەکەت بە'),
                    textAlign: TextAlign.center,
                    style: TextStyle(color: Theme.of(context).colorScheme.outline, fontSize: 12),
                  ),
                ),
            ]);
          },
        ),
      );
}

class _IssueTile extends StatelessWidget {
  final String emoji;
  final String label;
  final bool selected;
  final VoidCallback onTap;
  const _IssueTile({required this.emoji, required this.label, required this.selected, required this.onTap});

  @override
  Widget build(BuildContext context) => AnimatedContainer(
        duration: const Duration(milliseconds: 180),
        decoration: BoxDecoration(
          color: selected ? AppTheme.danger.withValues(alpha: .1) : Theme.of(context).cardTheme.color,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: selected ? AppTheme.danger : Theme.of(context).colorScheme.outlineVariant, width: selected ? 2 : 1),
        ),
        child: InkWell(
          borderRadius: BorderRadius.circular(18),
          onTap: onTap,
          child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
            Text(emoji, style: const TextStyle(fontSize: 30)),
            const SizedBox(height: 6),
            Text(label, textAlign: TextAlign.center, maxLines: 2, style: TextStyle(fontSize: 12, fontWeight: selected ? FontWeight.w800 : FontWeight.w500)),
          ]),
        ),
      );
}
