import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart' show kIsWeb, defaultTargetPlatform, TargetPlatform, debugPrint;
import 'package:material_ui/material_ui.dart';

import '../data/api_service.dart';
import '../screens/repair/repair_tracking_screen.dart';
import '../screens/reports/estimate_screen.dart';
import '../screens/reports/inspection_report_screen.dart';
import 'i18n.dart';

/// 🔔 ئاگادارکردنەوەی Push بە Firebase Cloud Messaging
///
/// چۆن کار دەکات:
///   ١. کاتێک ئەپ دەکرێتەوە: Firebase دەست پێدەکات (google-services.json)
///   ٢. دوای چوونەژوورەوە: مۆڵەت دەپرسێت ← Firebase «ناونیشانێک» (Token) دەداتە ئەم مۆبایلە
///      ← دەنێردرێت بۆ Laravel (POST /device-token)
///   ٣. Laravel ئاگادارکردنەوە دەنێرێت ← Google ← ئەم مۆبایلە 📳
///      • ئەپ داخراوە یان لە پشتەوەیە ← Android خۆی پیشانی دەدات
///      • ئەپ کراوەیە ← لە خوارەوەی شاشە پەیامێک دەردەکەوێت
///   ٤. کرتە لەسەر ئاگادارکردنەوە ← شاشەی پەیوەندیدار دەکرێتەوە (خەمڵاندن، ڕاپۆرت، بەدواداچوون)
///
/// ⚠️ ئەگەر Firebase ڕێکنەخرابێت (بۆ نموونە iOS بەبێ GoogleService-Info.plist)، هیچ شتێک تێکناچێت:
///    ئەپ وەک پێشوو کار دەکات، تەنها بەبێ ئاگادارکردنەوەی Push.
class PushNotifications {
  PushNotifications._();
  static final PushNotifications instance = PushNotifications._();

  /// بۆ کردنەوەی شاشە و پیشاندانی پەیام لە هەر شوێنێکی ئەپەوە
  final navigatorKey = GlobalKey<NavigatorState>();
  final messengerKey = GlobalKey<ScaffoldMessengerState>();

  bool _ready = false;
  String? _token;
  StreamSubscription<String>? _refreshSub;

  bool get isReady => _ready;

  /// ١. لە main.dart، پێش کردنەوەی ئەپ
  Future<void> init() async {
    if (kIsWeb || defaultTargetPlatform != TargetPlatform.android) return; // ئێستا تەنها Android
    try {
      await Firebase.initializeApp();
      _ready = true;
    } catch (e) {
      debugPrint('🔔 Firebase not configured: $e');
      return;
    }

    // ئەپ کراوەیە ← پەیامێک لە خوارەوە
    FirebaseMessaging.onMessage.listen(_showInApp);
    // ئەپ لە پشتەوە بوو و کڕیار کرتەی لەسەر ئاگادارکردنەوە کرد
    FirebaseMessaging.onMessageOpenedApp.listen(_open);
    // ئەپ بە تەواوی داخرابوو و بە کرتە لەسەر ئاگادارکردنەوە کرایەوە
    final initial = await FirebaseMessaging.instance.getInitialMessage();
    if (initial != null) {
      // چاوەڕێ بکە تا شاشەی سەرەکی دروست دەبێت
      Future.delayed(const Duration(seconds: 2), () => _open(initial));
    }
  }

  /// ٢. دوای چوونەژوورەوە: مۆڵەت + ناردنی Token بۆ سێرڤەر
  Future<void> register(ApiService api) async {
    if (!_ready) return;
    try {
      final settings = await FirebaseMessaging.instance.requestPermission();
      if (settings.authorizationStatus == AuthorizationStatus.denied) return; // کڕیار ڕەتی کردەوە

      // getToken = ناونیشانی تاقیکراوەی FCM کە API ی ناردنی سێرڤەر (HTTP v1) قبووڵی دەکات.
      // ignore: deprecated_member_use
      _token = await FirebaseMessaging.instance.getToken();
      if (_token != null) await api.registerDevice(_token!, 'android');

      // Firebase هەندێک جار Token دەگۆڕێت ← نوێکەی بنێرە
      await _refreshSub?.cancel();
      // ignore: deprecated_member_use
      _refreshSub = FirebaseMessaging.instance.onTokenRefresh.listen((t) {
        _token = t;
        api.registerDevice(t, 'android').catchError((_) {});
      });
    } catch (e) {
      debugPrint('🔔 push register failed: $e'); // ئینتەرنێت نەبوو ← جاری داهاتوو
    }
  }

  /// پێش دەرچوون: سێرڤەر ئیتر ئاگادارکردنەوە بۆ ئەم مۆبایلە نانێرێت
  Future<void> unregister(ApiService api) async {
    await _refreshSub?.cancel();
    _refreshSub = null;
    final t = _token;
    _token = null;
    if (!_ready || t == null) return;
    try {
      await api.unregisterDevice(t);
    } catch (_) {}
  }

  void _showInApp(RemoteMessage m) {
    final n = m.notification;
    if (n == null) return;
    messengerKey.currentState?.showSnackBar(SnackBar(
      duration: const Duration(seconds: 6),
      content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(n.title ?? '', style: const TextStyle(fontWeight: FontWeight.w800)),
        if ((n.body ?? '').isNotEmpty) Text(n.body!),
      ]),
      action: _screenFor(m.data) == null ? null : SnackBarAction(label: tr('بینین'), onPressed: () => _open(m)),
    ));
  }

  void _open(RemoteMessage m) {
    final screen = _screenFor(m.data);
    if (screen != null) navigatorKey.currentState?.push(MaterialPageRoute(builder: (_) => screen));
  }

  /// جۆری ئاگادارکردنەوە ← شاشە. ئەوانی تر (فەرمانی کار، پسوولە، نۆرە) لە شاشەی سەرەکیدان.
  Widget? _screenFor(Map<String, dynamic> data) {
    final id = int.tryParse('${data['ref_id'] ?? ''}');
    if (id == null) return null;
    return switch (data['type']) {
      'estimate' => EstimateScreen(estimateId: id),
      'inspection' => InspectionReportScreen(inspectionId: id),
      'repair_request' => RepairTrackingScreen(requestId: id),
      _ => null,
    };
  }
}
