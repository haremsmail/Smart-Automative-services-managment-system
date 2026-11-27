import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../core/i18n.dart';
import '../core/theme.dart';

/// 🌍 هەڵبژاردنی زمان: کوردی · العربية · English
/// پەنجەرەیەک لە خوارەوە دەکرێتەوە؛ کاتێک زمانێک هەڵدەبژێردرێت، هەموو ئەپ دەگۆڕێت.
Future<void> showLanguagePicker(BuildContext context) => showModalBottomSheet(
      context: context,
      showDragHandle: true,
      builder: (sheet) {
        final current = context.read<I18n>().lang;

        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Text('🌍  ${tr('زمان')} · Language · اللغة', textAlign: TextAlign.center, style: Theme.of(sheet).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
              const SizedBox(height: 16),
              for (final lang in AppLang.values) ...[
                _LangTile(
                  lang: lang,
                  selected: lang == current,
                  onTap: () {
                    Navigator.of(sheet).pop();
                    context.read<I18n>().set(lang);
                  },
                ),
                const SizedBox(height: 10),
              ],
            ]),
          ),
        );
      },
    );

class _LangTile extends StatelessWidget {
  final AppLang lang;
  final bool selected;
  final VoidCallback onTap;
  const _LangTile({required this.lang, required this.selected, required this.onTap});

  static const _hints = {AppLang.ku: 'سۆرانی · ڕاست بۆ چەپ', AppLang.ar: 'من اليمين إلى اليسار', AppLang.en: 'Left to right'};
  static const _badges = {AppLang.ku: 'KU', AppLang.ar: 'ع', AppLang.en: 'EN'};

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Material(
      color: selected ? AppTheme.primary.withValues(alpha: .10) : scheme.surfaceContainerHighest.withValues(alpha: .4),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(18),
        side: BorderSide(color: selected ? AppTheme.primary : Colors.transparent, width: 2),
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
          child: Row(children: [
            CircleAvatar(
              radius: 20,
              backgroundColor: selected ? AppTheme.primary : scheme.outlineVariant,
              child: Text(_badges[lang]!, style: TextStyle(color: selected ? Colors.white : scheme.onSurface, fontWeight: FontWeight.w900)),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(lang.nativeName, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
                Text(_hints[lang]!, style: TextStyle(fontSize: 12, color: scheme.outline)),
              ]),
            ),
            if (selected) const Icon(Icons.check_circle, color: AppTheme.primary),
          ]),
        ),
      ),
    );
  }
}

/// دوگمەی بچووکی زمان (بۆ سەرەوەی شاشەی چوونەژوورەوە): 🌐 کوردی
class LanguageButton extends StatelessWidget {
  final Color? color;
  const LanguageButton({super.key, this.color});

  @override
  Widget build(BuildContext context) {
    final lang = context.watch<I18n>().lang;

    return TextButton.icon(
      onPressed: () => showLanguagePicker(context),
      style: TextButton.styleFrom(foregroundColor: color),
      icon: const Icon(Icons.language, size: 20),
      label: Text(lang.nativeName, style: const TextStyle(fontWeight: FontWeight.w700)),
    );
  }
}
