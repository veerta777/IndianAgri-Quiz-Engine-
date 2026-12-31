import 'dart:convert';
import 'package:shared_preferences/shared_preferences.dart';
import '../api/api_client.dart';
import '../api/api_endpoints.dart';
import 'secure_storage.dart';

/// Private in-app offline storage for courses, syllabi, and downloaded chapters.
///
/// Safety guarantees:
/// - Stored strictly inside the app's private sandbox (never exported as PDF/HTML
///   to Downloads or visible in the phone's File Manager).
/// - Obfuscated on disk using a per-device key derived from the install ID.
/// - Automatically wiped on logout (`clearAll()`).
/// - Paid chapters are removed immediately if a live check returns `access_denied`.
class OfflineCourseStore {
  static const String _keyCatalog = 'iaq_off_catalog';
  static const String _keyCoursePrefix = 'iaq_off_crs_';
  static const String _keyTopicPrefix = 'iaq_off_tp_';
  static const String _keyDownloadedIds = 'iaq_off_dl_ids';
  static const String _keyPendingComplete = 'iaq_off_pending_complete';
  static const String _keyBookmarkIds = 'iaq_off_bookmark_ids';
  static const String _keyScrollMap = 'iaq_off_scroll_map';

  static SharedPreferences? _prefs;
  static Set<int>? _cachedDownloadedIds;
  static Set<int>? _cachedBookmarkIds;
  static Map<String, double>? _cachedScrollMap;

  static Future<SharedPreferences> get _instance async {
    _prefs ??= await SharedPreferences.getInstance();
    return _prefs!;
  }

  /// Light per-device XOR + Base64 obfuscation so raw chapter HTML is not stored
  /// in plaintext on disk.
  static Future<String> _encodePayload(Object data) async {
    final jsonStr = jsonEncode(data);
    final rawBytes = utf8.encode(jsonStr);
    final keyStr = await SecureStorage.getOrCreateInstallId();
    final keyBytes = utf8.encode(keyStr);
    final out = List<int>.generate(
      rawBytes.length,
      (i) => rawBytes[i] ^ keyBytes[i % keyBytes.length],
    );
    return base64Encode(out);
  }

  static Future<dynamic> _decodePayload(String? encoded) async {
    if (encoded == null || encoded.isEmpty) return null;
    try {
      final encBytes = base64Decode(encoded);
      final keyStr = await SecureStorage.getOrCreateInstallId();
      final keyBytes = utf8.encode(keyStr);
      final out = List<int>.generate(
        encBytes.length,
        (i) => encBytes[i] ^ keyBytes[i % keyBytes.length],
      );
      return jsonDecode(utf8.decode(out));
    } catch (_) {
      return null;
    }
  }

  // ── Catalog ────────────────────────────────────────────────────────────────

  static Future<void> saveCatalog(List<dynamic> courses) async {
    final prefs = await _instance;
    final encoded = await _encodePayload(courses);
    await prefs.setString(_keyCatalog, encoded);
  }

  static Future<List<dynamic>?> getCatalog() async {
    final prefs = await _instance;
    final decoded = await _decodePayload(prefs.getString(_keyCatalog));
    return decoded is List<dynamic> ? decoded : null;
  }

  // ── Course Details / Syllabus ──────────────────────────────────────────────

  static Future<void> saveCourseDetails(int courseId, Map<String, dynamic> details) async {
    if (courseId <= 0) return;
    final prefs = await _instance;
    final encoded = await _encodePayload(details);
    await prefs.setString('$_keyCoursePrefix$courseId', encoded);
  }

  static Future<Map<String, dynamic>?> getCourseDetails(int courseId) async {
    if (courseId <= 0) return null;
    final prefs = await _instance;
    final decoded = await _decodePayload(prefs.getString('$_keyCoursePrefix$courseId'));
    return decoded is Map ? Map<String, dynamic>.from(decoded) : null;
  }

  // ── Chapters / Topics ──────────────────────────────────────────────────────

  static Future<Set<int>> getDownloadedTopicIds() async {
    if (_cachedDownloadedIds != null) return Set<int>.from(_cachedDownloadedIds!);
    final prefs = await _instance;
    final raw = prefs.getStringList(_keyDownloadedIds) ?? const [];
    _cachedDownloadedIds = raw.map((e) => int.tryParse(e) ?? 0).where((id) => id > 0).toSet();
    return Set<int>.from(_cachedDownloadedIds!);
  }

  static Future<void> saveTopic(
    int topicId,
    Map<String, dynamic> response, {
    bool markDownloaded = true,
  }) async {
    if (topicId <= 0) return;
    // Never cache access-denied responses
    if (response['access_denied'] == true) {
      await deleteTopic(topicId);
      return;
    }
    final prefs = await _instance;
    final encoded = await _encodePayload(response);
    await prefs.setString('$_keyTopicPrefix$topicId', encoded);
    if (markDownloaded) {
      final ids = await getDownloadedTopicIds();
      if (ids.add(topicId)) {
        _cachedDownloadedIds = ids;
        await prefs.setStringList(_keyDownloadedIds, ids.map((e) => '$e').toList());
      }
    }
  }

  static Future<Map<String, dynamic>?> getTopic(int topicId) async {
    if (topicId <= 0) return null;
    final prefs = await _instance;
    final decoded = await _decodePayload(prefs.getString('$_keyTopicPrefix$topicId'));
    return decoded is Map ? Map<String, dynamic>.from(decoded) : null;
  }

  static Future<void> deleteTopic(int topicId) async {
    if (topicId <= 0) return;
    final prefs = await _instance;
    await prefs.remove('$_keyTopicPrefix$topicId');
    final ids = await getDownloadedTopicIds();
    if (ids.remove(topicId)) {
      _cachedDownloadedIds = ids;
      await prefs.setStringList(_keyDownloadedIds, ids.map((e) => '$e').toList());
    }
  }

  // ── Offline Progress Queue ─────────────────────────────────────────────────

  static Future<void> queueCompletion(int topicId, bool completed) async {
    if (topicId <= 0) return;
    final prefs = await _instance;
    final raw = prefs.getString(_keyPendingComplete);
    Map<String, dynamic> pending = {};
    if (raw != null && raw.isNotEmpty) {
      try {
        final decoded = jsonDecode(raw);
        if (decoded is Map) pending = Map<String, dynamic>.from(decoded);
      } catch (_) {}
    }
    pending['$topicId'] = completed;
    await prefs.setString(_keyPendingComplete, jsonEncode(pending));

    // Also update local cached topic flag immediately so offline UI stays consistent
    final saved = await getTopic(topicId);
    if (saved != null && saved['topic'] is Map) {
      final tp = Map<String, dynamic>.from(saved['topic'] as Map);
      tp['is_completed'] = completed;
      saved['topic'] = tp;
      await saveTopic(topicId, saved, markDownloaded: (await getDownloadedTopicIds()).contains(topicId));
    }
  }

  static Future<void> flushPendingCompletions() async {
    final prefs = await _instance;
    final raw = prefs.getString(_keyPendingComplete);
    if (raw == null || raw.isEmpty) return;

    Map<String, dynamic> pending;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! Map || decoded.isEmpty) return;
      pending = Map<String, dynamic>.from(decoded);
    } catch (_) {
      return;
    }

    final remaining = <String, dynamic>{};
    for (final entry in pending.entries) {
      final tId = int.tryParse(entry.key) ?? 0;
      if (tId <= 0) continue;
      final flag = entry.value == true;
      try {
        await ApiClient.post(
          ApiEndpoints.courseTopicComplete(tId),
          body: {'completed': flag},
        );
      } catch (_) {
        remaining[entry.key] = flag;
      }
    }

    if (remaining.isEmpty) {
      await prefs.remove(_keyPendingComplete);
    } else {
      await prefs.setString(_keyPendingComplete, jsonEncode(remaining));
    }
  }

  // ── Bookmarks ──────────────────────────────────────────────────────────────

  static Future<Set<int>> getBookmarkedTopicIds() async {
    if (_cachedBookmarkIds != null) return Set<int>.from(_cachedBookmarkIds!);
    final prefs = await _instance;
    final raw = prefs.getStringList(_keyBookmarkIds) ?? const [];
    _cachedBookmarkIds = raw.map((e) => int.tryParse(e) ?? 0).where((id) => id > 0).toSet();
    return Set<int>.from(_cachedBookmarkIds!);
  }

  static Future<bool> toggleBookmark(int topicId) async {
    if (topicId <= 0) return false;
    final prefs = await _instance;
    final ids = await getBookmarkedTopicIds();
    final bool nowBookmarked;
    if (ids.contains(topicId)) {
      ids.remove(topicId);
      nowBookmarked = false;
    } else {
      ids.add(topicId);
      nowBookmarked = true;
    }
    _cachedBookmarkIds = ids;
    await prefs.setStringList(_keyBookmarkIds, ids.map((e) => '$e').toList());
    return nowBookmarked;
  }

  // ── Exact Reading Scroll Position ──────────────────────────────────────────

  static Future<Map<String, double>> _loadScrollMap() async {
    if (_cachedScrollMap != null) return _cachedScrollMap!;
    final prefs = await _instance;
    final raw = prefs.getString(_keyScrollMap);
    final map = <String, double>{};
    if (raw != null && raw.isNotEmpty) {
      try {
        final decoded = jsonDecode(raw);
        if (decoded is Map) {
          decoded.forEach((k, v) {
            final numVal = (v is num) ? v.toDouble() : double.tryParse('$v');
            if (numVal != null) map['$k'] = numVal.clamp(0.0, 1.0);
          });
        }
      } catch (_) {}
    }
    _cachedScrollMap = map;
    return map;
  }

  static Future<double> getScrollProgress(int topicId) async {
    if (topicId <= 0) return 0.0;
    final map = await _loadScrollMap();
    return map['$topicId'] ?? 0.0;
  }

  static Future<void> saveScrollProgress(int topicId, double fraction) async {
    if (topicId <= 0) return;
    final map = await _loadScrollMap();
    final clamped = fraction.clamp(0.0, 1.0);
    map['$topicId'] = clamped;
    final prefs = await _instance;
    await prefs.setString(_keyScrollMap, jsonEncode(map));
  }

  // ── Logout / Expiry Wipe ───────────────────────────────────────────────────

  /// Wipes all offline course/chapter data and queued updates (called on logout).
  static Future<void> clearAll() async {
    final prefs = await _instance;
    final keysToRemove = prefs
        .getKeys()
        .where((k) =>
            k == _keyCatalog ||
            k == _keyDownloadedIds ||
            k == _keyPendingComplete ||
            k == _keyBookmarkIds ||
            k == _keyScrollMap ||
            k.startsWith(_keyCoursePrefix) ||
            k.startsWith(_keyTopicPrefix))
        .toList();
    for (final k in keysToRemove) {
      await prefs.remove(k);
    }
    _cachedDownloadedIds = <int>{};
    _cachedBookmarkIds = <int>{};
    _cachedScrollMap = <String, double>{};
  }
}
