import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:material_ui/material_ui.dart';

import 'translations.dart';

/// 🌍 زمانەکانی ئەپ
enum AppLang {
  ku('ku', 'کوردی', '🟡'),
  ar('ar', 'العربية', '🟢'),
  en('en', 'English', '🔵');

  final String code;
  final String nativeName;
  final String dot;
  const AppLang(this.code, this.nativeName, this.dot);

  /// کوردی و عەرەبی ← ڕاست بۆ چەپ، ئینگلیزی ← چەپ بۆ ڕاست
  bool get isRtl => this != AppLang.en;

  /// Material کوردی (ckb) ی نییە، بۆیە بۆ دوگمە بنەڕەتییەکان عەرەبی بەکاردێت
  Locale get materialLocale => this == AppLang.en ? const Locale('en') : const Locale('ar');

  static AppLang fromCode(String? code) => AppLang.values.firstWhere((l) => l.code == code, orElse: () => AppLang.ku);
}

/// 🌍 زمانی ئێستا. بە Provider دابەش دەکرێت؛ کاتێک دەگۆڕێت هەموو ئەپ دووبارە دروست دەبێتەوە.
class I18n extends ChangeNotifier {
  static const _key = 'app_lang';
  static AppLang current = AppLang.ku;

  final FlutterSecureStorage _storage;
  I18n([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  AppLang get lang => current;

  /// لە کاتی کردنەوەی ئەپ: زمانی پێشوو بخوێنەرەوە
  Future<void> load() async {
    try {
      current = AppLang.fromCode(await _storage.read(key: _key));
    } catch (_) {
      current = AppLang.ku;
    }
    notifyListeners();
  }

  Future<void> set(AppLang lang) async {
    if (lang == current) return;
    current = lang;
    notifyListeners();
    try {
      await _storage.write(key: _key, value: lang.code);
    } catch (_) {
      // ئەگەر هەڵنەگیرا، تەنها بۆ ئەم جارە دەگۆڕێت
    }
  }
}

/// وەرگێڕان: tr('دەقی کوردی') یان tr('سڵاو {name}', {'name': x})
/// ئەگەر وەرگێڕان نەبوو، دەقە کوردییەکە دەگەڕێتەوە.
String tr(String ku, [Map<String, Object?> args = const {}]) {
  var text = I18n.current == AppLang.ku ? ku : (translations[ku]?[I18n.current.code] ?? ku);
  args.forEach((k, v) => text = text.replaceAll('{$k}', '${v ?? ''}'));
  return text;
}
