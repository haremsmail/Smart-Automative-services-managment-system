import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import '../../core/i18n.dart';

import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';
import '../home/dashboard_screen.dart';
import 'repair_tracking_screen.dart';

/// 📜 مێژووی هەموو داواکارییەکانی چاککردنەوە
class RepairRequestsScreen extends StatefulWidget {
  const RepairRequestsScreen({super.key});

  @override
  State<RepairRequestsScreen> createState() => _RepairRequestsScreenState();
}

class _RepairRequestsScreenState extends State<RepairRequestsScreen> {
  late Future<List<RepairRequest>> _future = context.read<ApiService>().repairRequests();

  Future<void> _refresh() async {
    setState(() => _future = context.read<ApiService>().repairRequests());
    await _future;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(tr('داواکارییەکانم'))),
        body: FutureBuilder(
          future: _future,
          builder: (context, snap) {
            if (snap.connectionState != ConnectionState.done) return const LoadingView();
            if (snap.hasError) return ErrorView(error: snap.error!, onRetry: _refresh);
            final list = snap.data!;
            if (list.isEmpty) return EmptyState(emoji: '🛡️', title: tr('هیچ داواکارییەکت نییە'), subtitle: tr('هیوادارین هەرگیز پێویستت پێی نەبێت!'));

            return RefreshIndicator(
              onRefresh: _refresh,
              child: ListView.separated(
                padding: const EdgeInsets.all(20),
                itemCount: list.length,
                separatorBuilder: (_, _) => const SizedBox(height: 10),
                itemBuilder: (_, i) => RepairRequestCard(
                  request: list[i],
                  onTap: () async {
                    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => RepairTrackingScreen(requestId: list[i].id)));
                    _refresh();
                  },
                ),
              ),
            );
          },
        ),
      );
}
