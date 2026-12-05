import 'package:intl/intl.dart' show DateFormat, NumberFormat;
import 'package:material_ui/material_ui.dart';
import '../core/i18n.dart';

import '../core/api_client.dart';
import '../core/theme.dart';

// ------------------------------------------------------------ 📅 بەروار بە کوردی

Map<int, String> get _weekdays => {1: tr('دووشەممە'), 2: tr('سێشەممە'), 3: tr('چوارشەممە'), 4: tr('پێنجشەممە'), 5: tr('هەینی'), 6: tr('شەممە'), 7: tr('یەکشەممە')};

String kuDay(DateTime d) {
  final today = DateUtils.dateOnly(DateTime.now());
  final diff = DateUtils.dateOnly(d).difference(today).inDays;
  if (diff == 0) return tr('ئەمڕۆ');
  if (diff == 1) return tr('سبەینێ');
  if (diff == -1) return tr('دوێنێ');
  return _weekdays[d.weekday]!;
}

String kuDate(DateTime? d) => d == null ? '—' : '${kuDay(d)} ${DateFormat('yyyy/MM/dd').format(d)}';

String kuDateTime(DateTime? d) => d == null ? '—' : '${kuDate(d)} · ${DateFormat('HH:mm').format(d)}';

String money(num v) => '${NumberFormat('#,###').format(v)} ${tr('د.ع')}';

// ------------------------------------------------------------ 🏷️ دۆخەکان بە ڕەنگ

Color statusColor(String status) => switch (status) {
      'pending' => AppTheme.warning,
      'accepted' || 'scheduled' => AppTheme.primary,
      'dispatched' || 'arrived' => const Color(0xFF7C3AED),
      'resolved' || 'towed' || 'completed' => AppTheme.success,
      'rejected' || 'cancelled' || 'no_show' => const Color(0xFF64748B),
      _ => const Color(0xFF64748B),
    };

class StatusChip extends StatelessWidget {
  final String status;
  final String label;
  const StatusChip({super.key, required this.status, required this.label});

  @override
  Widget build(BuildContext context) {
    final c = statusColor(status);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: c.withValues(alpha: .12), borderRadius: BorderRadius.circular(20)),
      child: Text(label, style: TextStyle(color: c, fontWeight: FontWeight.w700, fontSize: 12)),
    );
  }
}

// ------------------------------------------------------------ 🔲 دۆخەکانی شاشە

class LoadingView extends StatelessWidget {
  const LoadingView({super.key});

  @override
  Widget build(BuildContext context) => const Center(child: CircularProgressIndicator());
}

class ErrorView extends StatelessWidget {
  final Object error;
  final VoidCallback onRetry;
  const ErrorView({super.key, required this.error, required this.onRetry});

  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(32),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            const Text('😕', style: TextStyle(fontSize: 48)),
            const SizedBox(height: 12),
            Text(error is ApiException ? error.toString() : tr('هەڵەیەک ڕوویدا.'), textAlign: TextAlign.center),
            const SizedBox(height: 16),
            OutlinedButton.icon(onPressed: onRetry, icon: const Icon(Icons.refresh), label: Text(tr('دووبارە هەوڵ بدەرەوە'))),
          ]),
        ),
      );
}

class EmptyState extends StatelessWidget {
  final String emoji;
  final String title;
  final String? subtitle;
  final Widget? action;
  const EmptyState({super.key, required this.emoji, required this.title, this.subtitle, this.action});

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 48, horizontal: 24),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(emoji, style: const TextStyle(fontSize: 52)),
          const SizedBox(height: 12),
          Text(title, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700), textAlign: TextAlign.center),
          if (subtitle != null) ...[
            const SizedBox(height: 6),
            Text(subtitle!, textAlign: TextAlign.center, style: TextStyle(color: Theme.of(context).colorScheme.outline)),
          ],
          if (action != null) ...[const SizedBox(height: 20), action!],
        ]),
      );
}

class SectionTitle extends StatelessWidget {
  final String text;
  final Widget? trailing;
  const SectionTitle(this.text, {super.key, this.trailing});

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.only(top: 8, bottom: 10),
        child: Row(children: [
          Expanded(child: Text(text, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800))),
          ?trailing,
        ]),
      );
}

/// پلەیتی تابلۆی ئۆتۆمبێل، وەک ماڵپەڕ
class PlateBadge extends StatelessWidget {
  final String plate;
  const PlateBadge(this.plate, {super.key});

  @override
  Widget build(BuildContext context) => Container(
        padding: EdgeInsets.symmetric(horizontal: 10, vertical: 4),
        decoration: BoxDecoration(
          color: Colors.white,
          border: Border.all(color: Color(0xFF1E293B), width: 2),
          borderRadius: BorderRadius.circular(8),
        ),
        child: Text(plate, style: TextStyle(fontWeight: FontWeight.w900, color: Color(0xFF0F172A), letterSpacing: .5)),
      );
}

// ------------------------------------------------------------ 💬 پەیام

void showMessage(BuildContext context, Object messageOrError, {bool error = false}) {
  final text = messageOrError is ApiException ? messageOrError.message : messageOrError.toString();
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(
      content: Text(text),
      behavior: SnackBarBehavior.floating,
      backgroundColor: error || messageOrError is ApiException ? AppTheme.danger : AppTheme.success,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
    ));
}

Future<bool> confirmDialog(BuildContext context, String title, String body, {String? confirm, bool danger = false}) async =>
    await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(title),
        content: Text(body),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(tr('نەخێر'))),
          FilledButton(
            style: danger ? FilledButton.styleFrom(backgroundColor: AppTheme.danger, minimumSize: const Size(88, 44)) : FilledButton.styleFrom(minimumSize: const Size(88, 44)),
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(confirm ?? tr('بەڵێ')),
          ),
        ],
      ),
    ) ??
    false;
