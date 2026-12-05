import 'package:intl/intl.dart' show NumberFormat;
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';
import 'vehicle_detail_screen.dart';
import 'vehicle_form_screen.dart';

/// 🚗 ئۆتۆمبێلەکانم
class VehiclesScreen extends StatefulWidget {
  const VehiclesScreen({super.key});

  @override
  State<VehiclesScreen> createState() => _VehiclesScreenState();
}

class _VehiclesScreenState extends State<VehiclesScreen> {
  late Future<List<Vehicle>> _future = context.read<ApiService>().vehicles();

  Future<void> _refresh() async {
    setState(() => _future = context.read<ApiService>().vehicles());
    await _future;
  }

  Future<void> _open(Widget screen) async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen));
    _refresh();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(tr('ئۆتۆمبێلەکانم'))),
        floatingActionButton: FloatingActionButton.extended(
          onPressed: () => _open(const VehicleFormScreen()),
          icon: const Icon(Icons.add),
          label: Text(tr('ئۆتۆمبێلی نوێ')),
        ),
        body: FutureBuilder(
          future: _future,
          builder: (context, snap) {
            if (snap.connectionState != ConnectionState.done) return const LoadingView();
            if (snap.hasError) return ErrorView(error: snap.error!, onRetry: _refresh);
            final list = snap.data!;
            if (list.isEmpty) {
              return EmptyState(emoji: '🚗', title: tr('هێشتا ئۆتۆمبێلت نییە'), subtitle: tr('ئۆتۆمبێلەکەت زیاد بکە بۆ گرتنی نۆرە و بینینی مێژووی چاککردنەوە'));
            }

            return RefreshIndicator(
              onRefresh: _refresh,
              child: ListView.separated(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 96),
                itemCount: list.length,
                separatorBuilder: (_, _) => const SizedBox(height: 12),
                itemBuilder: (_, i) => _VehicleCard(vehicle: list[i], onTap: () => _open(VehicleDetailScreen(vehicle: list[i]))),
              ),
            );
          },
        ),
      );
}

class _VehicleCard extends StatelessWidget {
  final Vehicle vehicle;
  final VoidCallback onTap;
  const _VehicleCard({required this.vehicle, required this.onTap});

  @override
  Widget build(BuildContext context) => Card(
        child: InkWell(
          borderRadius: BorderRadius.circular(20),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(18),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Expanded(child: Text(vehicle.title, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800))),
                PlateBadge(vehicle.plateNumber),
              ]),
              const SizedBox(height: 12),
              Wrap(spacing: 16, runSpacing: 6, children: [
                _Info(Icons.speed, tr('{km} کم', {'km': NumberFormat('#,###').format(vehicle.currentMileage)})),
                if (vehicle.color != null) _Info(Icons.palette_outlined, vehicle.color!),
                if (vehicle.engineLabel != null) _Info(Icons.local_gas_station_outlined, vehicle.engineLabel!),
              ]),
            ]),
          ),
        ),
      );
}

class _Info extends StatelessWidget {
  final IconData icon;
  final String text;
  const _Info(this.icon, this.text);

  @override
  Widget build(BuildContext context) => Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(icon, size: 16, color: Theme.of(context).colorScheme.outline),
        const SizedBox(width: 4),
        Text(text, style: TextStyle(fontSize: 13, color: Theme.of(context).colorScheme.outline)),
      ]);
}
