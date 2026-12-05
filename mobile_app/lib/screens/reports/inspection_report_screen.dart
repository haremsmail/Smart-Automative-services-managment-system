import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/i18n.dart';

import '../../core/theme.dart';
import '../../data/api_service.dart';
import '../../models/models.dart';
import '../../widgets/ui.dart';

/// 🔍 M4: ڕاپۆرتی تەندروستی ئۆتۆمبێل (Digital Health Report)
/// نمرە ٠–١٠٠ · 🟢🟡🔴 · وێنە و ڤیدیۆ · 🤖 تێبینی AI
class InspectionReportScreen extends StatefulWidget {
  final int inspectionId;
  const InspectionReportScreen({super.key, required this.inspectionId});

  @override
  State<InspectionReportScreen> createState() => _InspectionReportScreenState();
}

class _InspectionReportScreenState extends State<InspectionReportScreen> {
  late Future<InspectionReport> _future;

  @override
  void initState() {
    super.initState();
    _future = context.read<ApiService>().inspection(widget.inspectionId);
  }

  Color _scoreColor(int s) => s >= 80 ? AppTheme.success : (s >= 50 ? AppTheme.warning : AppTheme.danger);

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(tr('ڕاپۆرتی تەندروستی'))),
        body: FutureBuilder(
          future: _future,
          builder: (context, snap) {
            if (snap.connectionState != ConnectionState.done) return const LoadingView();
            if (snap.hasError) {
              return ErrorView(error: snap.error!, onRetry: () => setState(() => _future = context.read<ApiService>().inspection(widget.inspectionId)));
            }
            final r = snap.data!;
            final score = r.healthScore ?? 0;
            final attention = r.items.where((i) => i.needsAttention).toList()..sort((a, b) => a.condition == 'poor' ? -1 : (b.condition == 'poor' ? 1 : 0));
            // 📸 خاڵە 🟢 ـەکانیش کە وێنەیان هەیە (پێشتر شاردرابوونەوە)
            final goodWithMedia = r.items.where((i) => !i.needsAttention && i.media.isNotEmpty).toList();

            return ListView(padding: const EdgeInsets.all(20), children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(20),
                  child: Column(children: [
                    Text('${r.reference} · ${r.vehiclePlate ?? ''}', style: TextStyle(color: Theme.of(context).colorScheme.outline)),
                    const SizedBox(height: 10),
                    Text('$score', style: TextStyle(fontSize: 56, fontWeight: FontWeight.w900, color: _scoreColor(score))),
                    Text(tr('نمرەی تەندروستی لە ١٠٠'), style: TextStyle(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 12),
                    Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                      _Count('🟢', r.good, AppTheme.success),
                      _Count('🟡', r.fair, AppTheme.warning),
                      _Count('🔴', r.poor, AppTheme.danger),
                    ]),
                    if (r.summary != null) ...[
                      const SizedBox(height: 14),
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(color: AppTheme.primary.withValues(alpha: .08), borderRadius: BorderRadius.circular(14)),
                        child: Text('📝 ${r.summary!}'),
                      ),
                    ],
                  ]),
                ),
              ),
              if (attention.isNotEmpty) ...[
                const SizedBox(height: 16),
                SectionTitle(tr('⚠️ پێویستیان بە سەرنجە')),
                for (final item in attention) ...[_AttentionCard(item: item), const SizedBox(height: 10)],
              ],
              if (goodWithMedia.isNotEmpty) ...[
                const SizedBox(height: 16),
                SectionTitle(tr('📸 وێنە و ڤیدیۆکانی تر')),
                for (final item in goodWithMedia) ...[_AttentionCard(item: item), const SizedBox(height: 10)],
              ],
              const SizedBox(height: 8),
              Card(
                child: ExpansionTile(
                  title: Text(tr('📋 هەموو خاڵەکان ({count})', {'count': r.items.length}), style: const TextStyle(fontWeight: FontWeight.w700)),
                  children: [for (final i in r.items) ListTile(dense: true, title: Text(i.name), subtitle: i.category == null ? null : Text(i.category!), trailing: Row(mainAxisSize: MainAxisSize.min, children: [if (i.media.isNotEmpty) Icon(Icons.photo_camera_outlined, size: 18, color: Theme.of(context).colorScheme.outline), const SizedBox(width: 6), Text(i.emoji)]))],
                ),
              ),
              if (r.inspector != null)
                Padding(padding: const EdgeInsets.only(top: 12), child: Text(tr('پشکنەر: {name}', {'name': r.inspector}), textAlign: TextAlign.center, style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.outline))),
            ]);
          },
        ),
      );
}

class _Count extends StatelessWidget {
  final String emoji;
  final int count;
  final Color color;
  const _Count(this.emoji, this.count, this.color);

  @override
  Widget build(BuildContext context) => Container(
        margin: const EdgeInsets.symmetric(horizontal: 5),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
        decoration: BoxDecoration(color: color.withValues(alpha: .12), borderRadius: BorderRadius.circular(20)),
        child: Text('$emoji $count', style: TextStyle(fontWeight: FontWeight.w800, color: color)),
      );
}

class _AttentionCard extends StatelessWidget {
  final InspectionReportItem item;
  const _AttentionCard({required this.item});

  @override
  Widget build(BuildContext context) {
    final color = switch (item.condition) { 'poor' => AppTheme.danger, 'fair' => AppTheme.warning, _ => AppTheme.success };

    return Card(
      color: color.withValues(alpha: .06),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${item.emoji} ${item.name}', style: const TextStyle(fontWeight: FontWeight.w800)),
          Text(item.conditionLabel, style: TextStyle(fontSize: 12, color: color, fontWeight: FontWeight.w700)),
          if (item.notes != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text('💬 ${item.notes!}')),
          if (item.media.isNotEmpty) ...[
            const SizedBox(height: 10),
            SizedBox(
              height: 140,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                itemCount: item.media.length,
                separatorBuilder: (_, _) => const SizedBox(width: 8),
                itemBuilder: (context, i) => _MediaThumb(media: item.media[i]),
              ),
            ),
          ],
        ]),
      ),
    );
  }
}

class _MediaThumb extends StatelessWidget {
  final InspectionMediaItem media;
  const _MediaThumb({required this.media});

  @override
  Widget build(BuildContext context) => SizedBox(
        width: 180,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(14),
          child: media.isVideo
              ? InkWell(
                  // 🎥 ڤیدیۆ لە ڤیدیۆ پلەیەری مۆبایل دەکرێتەوە
                  onTap: () => launchUrl(Uri.parse(media.url), mode: LaunchMode.externalApplication),
                  child: Container(color: Colors.black87, alignment: Alignment.center, child: Column(mainAxisSize: MainAxisSize.min, children: [Icon(Icons.play_circle_fill, color: Colors.white, size: 46), Text(tr('ڤیدیۆ'), style: TextStyle(color: Colors.white))])),
                )
              : Stack(fit: StackFit.expand, children: [
                  Image.network(media.url, fit: BoxFit.cover, errorBuilder: (_, _, _) => const ColoredBox(color: Color(0x11000000), child: Icon(Icons.broken_image_outlined))),
                  // 🔍 کلیک ← وێنەی گەورە (بە دوو پەنجە زووم)
                  Positioned.fill(child: Material(color: Colors.transparent, child: InkWell(onTap: () => _openPhoto(context, media)))),
                  if (media.aiSummary != null)
                    Positioned(
                      left: 0,
                      right: 0,
                      bottom: 0,
                      child: Container(
                        color: Colors.black54,
                        padding: const EdgeInsets.all(6),
                        child: Text('🤖 ${media.aiSummary!}', maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 11)),
                      ),
                    ),
                ]),
        ),
      );
}

/// 🔍 وێنەی گەورە: بە دوو پەنجە زووم دەکرێت
void _openPhoto(BuildContext context, InspectionMediaItem media) => Navigator.of(context).push(MaterialPageRoute(
      fullscreenDialog: true,
      builder: (_) => Scaffold(
        backgroundColor: Colors.black,
        appBar: AppBar(backgroundColor: Colors.black, foregroundColor: Colors.white),
        body: Column(children: [
          Expanded(
            child: InteractiveViewer(
              minScale: 1,
              maxScale: 5,
              child: Center(child: Image.network(media.url, fit: BoxFit.contain)),
            ),
          ),
          if (media.aiSummary != null)
            Container(
              width: double.infinity,
              color: Colors.white10,
              padding: const EdgeInsets.all(14),
              child: SafeArea(top: false, child: Text('🤖 ${media.aiSummary!}', style: const TextStyle(color: Colors.white))),
            ),
        ]),
      ),
    ));