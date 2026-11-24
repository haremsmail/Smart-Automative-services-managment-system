import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// 🔐 هەڵگرتنی Token بە شێوەیەکی پارێزراو، بۆ هەردوو پلاتفۆرم:
///
///   🤖 Android ← Android Keystore (کۆدکراو)
///   🍎 iOS     ← Keychain، تەنها لەسەر ئەم iPhone ە (هەرگیز ناچێتە iCloud یان مۆبایلی تر)
///
/// هەرگیز Token لە SharedPreferences یان فایلی ئاسایی هەڵناگیرێت.
class TokenStorage {
  static const _key = 'auth_token';

  static const _defaultStorage = FlutterSecureStorage(
    iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock_this_device),
  );

  final FlutterSecureStorage _storage;

  TokenStorage([FlutterSecureStorage? storage]) : _storage = storage ?? _defaultStorage;

  Future<String?> read() => _storage.read(key: _key);

  Future<void> write(String token) => _storage.write(key: _key, value: token);

  Future<void> clear() => _storage.delete(key: _key);
}
