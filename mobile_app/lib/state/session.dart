import 'package:material_ui/material_ui.dart';

import '../core/api_client.dart';
import '../core/push.dart';
import '../core/token_storage.dart';
import '../data/api_service.dart';
import '../models/models.dart';

enum SessionStatus { loading, signedOut, signedIn }

/// 👤 دانیشتنی کڕیار: کێ هاتووەتە ژوورەوە؟
///
/// هەموو شاشەکان گوێ لەمە دەگرن؛ کاتێک دەرچوو یان Token بەسەرچوو،
/// ئەپ خۆکارانە دەگەڕێتەوە بۆ شاشەی چوونەژوورەوە.
class Session extends ChangeNotifier {
  final TokenStorage tokens;
  final ApiService api;

  SessionStatus status = SessionStatus.loading;
  Customer? customer;

  Session(this.tokens, this.api) {
    // ئەگەر سێرڤەر وتی 401 (Token بەسەرچوو) ← دەرچوون
    api.client.onUnauthorized = () {
      customer = null;
      status = SessionStatus.signedOut;
      notifyListeners();
    };
  }

  /// لە کاتی کردنەوەی ئەپ: ئایا Token ی هەڵگیراو هەیە و هێشتا کاردەکات؟
  Future<void> restore() async {
    final token = await tokens.read();
    if (token == null) {
      status = SessionStatus.signedOut;
    } else {
      try {
        customer = await api.me();
        status = SessionStatus.signedIn;
        PushNotifications.instance.register(api); // 🔔 بەبێ چاوەڕوانی
      } on ApiException catch (e) {
        // ئینتەرنێت نییە ← Token نامێنێتەوە بەڵام بەکارهێنەر دەردەکرێت تا دووبارە هەوڵ بداتەوە
        if (e.isUnauthorized) await tokens.clear();
        status = SessionStatus.signedOut;
      }
    }
    notifyListeners();
  }

  Future<void> login(String phone, String password) async {
    final res = await api.login(phone, password);
    await _signIn(res);
  }

  Future<void> register({
    required String fullName,
    required String phone,
    required String password,
    String? email,
    String? plateNumber,
  }) async {
    final res = await api.register(fullName: fullName, phone: phone, password: password, email: email, plateNumber: plateNumber);
    await _signIn(res);
  }

  Future<void> _signIn(Map<String, dynamic> res) async {
    await tokens.write(res['token'] as String);
    customer = Customer.fromJson(res['customer'] as Map<String, dynamic>);
    status = SessionStatus.signedIn;
    notifyListeners();
    PushNotifications.instance.register(api); // 🔔 مۆڵەت + ناردنی ناونیشانی مۆبایل بۆ سێرڤەر
  }

  void updateCustomer(Customer c) {
    customer = c;
    notifyListeners();
  }

  Future<void> logout() async {
    await PushNotifications.instance.unregister(api); // 🔔 ئیتر ئاگادارکردنەوە بۆ ئەم مۆبایلە نایەت
    try {
      await api.logout(); // Token لە سێرڤەریش دەسووتێت
    } catch (_) {
      // ئەگەر ئینتەرنێت نەبوو، لانیکەم لە مۆبایلەکە دەسڕێتەوە
    }
    await tokens.clear();
    customer = null;
    status = SessionStatus.signedOut;
    notifyListeners();
  }
}
