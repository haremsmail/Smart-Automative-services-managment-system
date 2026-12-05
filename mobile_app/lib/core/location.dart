import 'package:geolocator/geolocator.dart';

import 'i18n.dart';

/// 📍 وەرگرتنی شوێنی GPS ی مۆبایل، لەگەڵ پرسینی مۆڵەت.
///
/// 🔐 تایبەتمەندی: شوێن تەنها کاتێک وەردەگیرێت کە بەکارهێنەر خۆی دوگمەکە دابگرێت،
/// هەرگیز لە پشتەوە (background) شوێن وەرناگیرێت.
class LocationService {
  static Future<Position> current() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      throw LocationException(tr('GPS کوژاوەتەوە. تکایە لە ڕێکخستنەکانی مۆبایل Location داگیرسێنە.'));
    }

    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }

    if (permission == LocationPermission.denied) {
      throw LocationException(tr('مۆڵەتی شوێن نەدرا. بۆ ئەوەی وەستا بزانێت لە کوێیت، پێویستە.'));
    }
    if (permission == LocationPermission.deniedForever) {
      throw LocationException(tr('مۆڵەتی شوێن بە هەمیشەیی ڕەتکراوەتەوە. لە ڕێکخستنەکانی ئەپ چالاکی بکە.'), openSettings: true);
    }

    return Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 20)),
    );
  }

  static Future<void> openSettings() => Geolocator.openAppSettings();
}

class LocationException implements Exception {
  final String message;
  final bool openSettings;
  LocationException(this.message, {this.openSettings = false});

  @override
  String toString() => message;
}
