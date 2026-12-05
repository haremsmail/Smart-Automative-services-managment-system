import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

import 'config.dart';
import 'i18n.dart';
import 'token_storage.dart';

/// هەڵەیەک لە API. `message` بە کوردی و ئامادەیە بۆ پیشاندان.
class ApiException implements Exception {
  final int? statusCode;
  final String message;

  /// هەڵەی هەر خانەیەک: {'phone': 'ژمارەی تەلەفۆن...'}
  final Map<String, String> fieldErrors;

  ApiException(this.message, {this.statusCode, this.fieldErrors = const {}});

  bool get isUnauthorized => statusCode == 401;

  @override
  String toString() => message;
}

/// 🔌 پەیوەندی بە API ی Laravel ەوە.
///
/// - Token خۆکارانە لە هەموو داواکارییەکدا دەنێردرێت
/// - هەڵەکان دەکرێن بە ApiException بە کوردی
/// - ئەگەر 401 هات (Token بەسەرچوو) ← `onUnauthorized` بانگ دەکرێت ← دەرچوون
class ApiClient {
  final TokenStorage tokens;
  final http.Client _http;
  void Function()? onUnauthorized;

  ApiClient(this.tokens, [http.Client? client]) : _http = client ?? http.Client();

  Future<dynamic> get(String path, {Map<String, dynamic>? query}) => _send('GET', path, query: query);

  Future<dynamic> post(String path, [Map<String, dynamic>? body]) => _send('POST', path, body: body);

  Future<dynamic> put(String path, Map<String, dynamic> body) => _send('PUT', path, body: body);

  Future<dynamic> delete(String path, [Map<String, dynamic>? body]) => _send('DELETE', path, body: body);

  Future<dynamic> _send(String method, String path, {Map<String, dynamic>? body, Map<String, dynamic>? query}) async {
    final uri = Uri.parse('${AppConfig.apiUrl}$path').replace(queryParameters: query);
    final token = await tokens.read();

    final headers = {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
      'Accept-Language': I18n.current.code, // 🌍 سێرڤەر بە هەمان زمان وەڵام دەداتەوە
    };

    http.Response res;
    try {
      final request = http.Request(method, uri)..headers.addAll(headers);
      if (body != null) request.body = jsonEncode(body);
      res = await http.Response.fromStream(await _http.send(request).timeout(AppConfig.requestTimeout));
    } on TimeoutException {
      throw ApiException(tr('سێرڤەر وەڵامی نەدایەوە. ئینتەرنێتەکەت بپشکنە و دووبارە هەوڵ بدەرەوە.'));
    } on http.ClientException {
      // ئینتەرنێت نییە، یان سێرڤەر کار ناکات
      throw ApiException(tr('ناتوانرێت پەیوەندی بە سێرڤەرەوە بکرێت. ئینتەرنێتەکەت بپشکنە.'));
    }

    final decoded = res.body.isEmpty ? null : _tryDecode(res.body);

    if (res.statusCode >= 200 && res.statusCode < 300) {
      return decoded;
    }

    if (res.statusCode == 401) {
      await tokens.clear();
      onUnauthorized?.call();
      throw ApiException(tr('کاتی چوونەژوورەوەت بەسەرچوو. تکایە دووبارە وەرە ژوورەوە.'), statusCode: 401);
    }

    throw _toException(res.statusCode, decoded);
  }

  dynamic _tryDecode(String body) {
    try {
      return jsonDecode(body);
    } catch (_) {
      return null;
    }
  }

  ApiException _toException(int status, dynamic data) {
    final fieldErrors = <String, String>{};
    String? message;

    if (data is Map) {
      message = data['message'] as String?;
      final errors = data['errors'];
      if (errors is Map) {
        errors.forEach((k, v) {
          if (v is List && v.isNotEmpty) fieldErrors[k.toString()] = v.first.toString();
        });
      }
    }

    message = switch (status) {
      403 => message ?? tr('ڕێگەت پێنەدراوە.'),
      404 => tr('نەدۆزرایەوە.'),
      429 => tr('زۆر هەوڵت دا. تکایە خولەکێک چاوەڕێ بکە.'),
      >= 500 => tr('کێشەیەک لە سێرڤەر هەیە. دواتر هەوڵ بدەرەوە.'),
      _ => message ?? tr('هەڵەیەک ڕوویدا.'),
    };

    return ApiException(message, statusCode: status, fieldErrors: fieldErrors);
  }
}
