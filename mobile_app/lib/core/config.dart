/// ڕێکخستنەکانی ئەپ.
///
/// ناونیشانی API لە کاتی ڕاکردندا دەگۆڕدرێت، بەبێ گۆڕینی کۆد:
///   flutter run --dart-define=API_URL=http://192.168.1.10:8000/api/v1
///
/// بنەڕەت: 10.0.2.2 = کۆمپیوتەرەکەت لە ناو Android Emulator ەوە.
/// بۆ Chrome (وێب): http://localhost:8000/api/v1
/// ⚠️ لە سێرڤەری ڕاستەقینەدا هەمیشە https بەکاربهێنە.
class AppConfig {
  static const String apiUrl = String.fromEnvironment(
    'API_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  /// ماوەی چاوەڕوانی بۆ هەر داواکارییەک
  static const Duration requestTimeout = Duration(seconds: 20);

  /// هەر چەند چرکە جارێک دۆخی داواکاری چاککردنەوە نوێ دەکرێتەوە
  static const Duration trackingRefresh = Duration(seconds: 15);
}
