import 'dart:convert';
import 'dart:math';
import 'package:shared_preferences/shared_preferences.dart';
import 'offline_course_store.dart';

/// Secure token and session state storage manager.
class SecureStorage {
  static const String _keyToken = 'iaq_auth_token';
  static const String _keyUser = 'iaq_user_profile';
  static const String _keyLanguage = 'iaq_language_code';

  static SharedPreferences? _prefs;

  static Future<SharedPreferences> get _instance async {
    _prefs ??= await SharedPreferences.getInstance();
    return _prefs!;
  }

  // Token Management (with fast in-memory read cache to avoid repeated platform reads)
  static String? _cachedToken;
  static bool _tokenLoaded = false;

  static Future<void> saveToken(String token) async {
    _cachedToken = token;
    _tokenLoaded = true;
    final prefs = await _instance;
    await prefs.setString(_keyToken, token);
  }

  static Future<String?> getToken() async {
    if (_tokenLoaded) return _cachedToken;
    final prefs = await _instance;
    _cachedToken = prefs.getString(_keyToken);
    _tokenLoaded = true;
    return _cachedToken;
  }

  static Future<void> clearToken() async {
    _cachedToken = null;
    _tokenLoaded = true;
    final prefs = await _instance;
    await prefs.remove(_keyToken);
  }

  // User Profile
  static Future<void> saveUserProfile(Map<String, dynamic> user) async {
    final prefs = await _instance;
    await prefs.setString(_keyUser, jsonEncode(user));
  }

  static Future<Map<String, dynamic>?> getUserProfile() async {
    final prefs = await _instance;
    final raw = prefs.getString(_keyUser);
    if (raw == null) return null;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map) {
        return Map<String, dynamic>.from(decoded);
      }
      return null;
    } catch (_) {
      return null;
    }
  }

  static Future<void> clearAll() async {
    _cachedToken = null;
    _tokenLoaded = true;
    final prefs = await _instance;
    await prefs.remove(_keyToken);
    await prefs.remove(_keyUser);
    await OfflineCourseStore.clearAll();
  }

  // Language Preference
  static Future<void> saveLanguage(String langCode) async {
    final prefs = await _instance;
    await prefs.setString(_keyLanguage, langCode);
  }

  static Future<String?> getLanguage() async {
    final prefs = await _instance;
    return prefs.getString(_keyLanguage);
  }

  // Display Mode Preference ('study' | 'light' | 'dark')
  static const String _keyDisplayMode = 'iaq_display_mode';

  static Future<void> saveDisplayMode(String mode) async {
    final prefs = await _instance;
    await prefs.setString(_keyDisplayMode, mode);
  }

  static Future<String?> getDisplayMode() async {
    final prefs = await _instance;
    return prefs.getString(_keyDisplayMode);
  }

  // Remember Me Username
  static const String _keyRememberUsername = 'iaq_remember_username';

  static Future<void> saveRememberedUsername(String? username) async {
    final prefs = await _instance;
    if (username == null || username.trim().isEmpty) {
      await prefs.remove(_keyRememberUsername);
    } else {
      await prefs.setString(_keyRememberUsername, username.trim());
    }
  }

  static Future<String?> getRememberedUsername() async {
    final prefs = await _instance;
    return prefs.getString(_keyRememberUsername);
  }

  // Server Base URL Management
  static const String _keyBaseUrl = 'iaq_custom_base_url';

  static Future<void> saveBaseUrl(String url) async {
    final prefs = await _instance;
    await prefs.setString(_keyBaseUrl, url);
  }

  static Future<String?> getBaseUrl() async {
    final prefs = await _instance;
    return prefs.getString(_keyBaseUrl);
  }

  // Persistent per-device Install ID (tracks unique phones even when APK is shared via WhatsApp)
  static const String _keyInstallId = 'iaq_device_install_id';
  static String? _cachedInstallId;

  static Future<String> getOrCreateInstallId() async {
    if (_cachedInstallId != null && _cachedInstallId!.isNotEmpty) {
      return _cachedInstallId!;
    }
    final prefs = await _instance;
    var existing = prefs.getString(_keyInstallId);
    if (existing != null && existing.trim().length >= 8) {
      _cachedInstallId = existing.trim();
      return _cachedInstallId!;
    }

    final rand = Random.secure();
    final bytes = List<int>.generate(16, (_) => rand.nextInt(256));
    final generated = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
    await prefs.setString(_keyInstallId, generated);
    _cachedInstallId = generated;
    return generated;
  }
}
