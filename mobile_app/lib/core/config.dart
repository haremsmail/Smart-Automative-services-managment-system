import 'package:flutter/foundation.dart';

/// ڕێکخستنەکانی ئەپ: هەمان کۆد بۆ Android، iOS و Web.
///
/// ناونیشانی API لە کاتی ڕاکردن یان دروستکردندا دەگۆڕدرێت، بەبێ گۆڕینی کۆد:
///   flutter run --dart-define=API_URL=http://192.168.1.10:8000/api/v1
///
/// ئەگەر دیاری نەکرا، بە پێی پلاتفۆرم:
///   🤖 Android Emulator ← 10.0.2.2   (کۆمپیوتەرەکەت لە ناو Emulator ەوە)
///   🍎 iOS Simulator   ← localhost  (Simulator هەمان تۆڕی Mac بەکاردەهێنێت)
///   🌐 Web / Chrome     ← localhost
/// 📱 بۆ مۆبایلی ڕاستەقینە (Android یان iPhone): IP ی کۆمپیوتەرەکەت بە --dart-define بنێرە.
/// ⚠️ لە سێرڤەری ڕاستەقینەدا هەمیشە https بەکاربهێنە.
class AppConfig {
  static const String _fromBuild = String.fromEnvironment('API_URL');

  static String get apiUrl {
    if (_fromBuild.isNotEmpty) return _fromBuild;
    if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
      return 'http://10.0.2.2:8000/api/v1';
    }
    return 'http://localhost:8000/api/v1';
  }

  /// ماوەی چاوەڕوانی بۆ هەر داواکارییەک
  static const Duration requestTimeout = Duration(seconds: 20);

  /// هەر چەند چرکە جارێک دۆخی داواکاری چاککردنەوە نوێ دەکرێتەوە
  static const Duration trackingRefresh = Duration(seconds: 10); // 📡 بۆ بینینی جووڵەی وەستا
  static const Duration homeRefresh = Duration(seconds: 20); // 🔄 نوێکردنەوەی خۆکاری شاشەی سەرەکی
}
