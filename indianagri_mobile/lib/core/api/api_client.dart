import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:http/http.dart' as http;
import '../services/app_update_service.dart';
import '../storage/secure_storage.dart';
import '../utils/citation_cleaner.dart';
import '../utils/safe_parse.dart';

/// Exception thrown for standard REST API communication failures.
class ApiException implements Exception {
  final String message;
  final int statusCode;
  final String? errorCode;

  ApiException(this.message, {this.statusCode = 500, this.errorCode});

  @override
  String toString() => message;
}

class _CacheItem {
  final dynamic data;
  final DateTime expiry;

  _CacheItem(this.data, Duration ttl) : expiry = DateTime.now().add(ttl);

  bool get isExpired => DateTime.now().isAfter(expiry);
}

/// Centralized REST API client for IndianAgriExam with connection pooling & fast caching.
class ApiClient {
  static const Duration timeoutDuration = Duration(seconds: 12);

  /// Shared persistent client to reuse TCP/TLS connections via Keep-Alive
  static final http.Client _httpClient = http.Client();

  /// Fast in-memory cache for catalogs, version, and dashboard summaries
  static final Map<String, _CacheItem> _cache = {};

  /// Deduplicates simultaneous identical in-flight GET requests to eliminate redundant traffic
  static final Map<String, Future<dynamic>> _inFlightGets = {};

  /// Invalidate entire cache or entries matching a given URL prefix.
  static void clearCache({String? prefix}) {
    if (prefix == null) {
      _cache.clear();
    } else {
      _cache.removeWhere((key, _) => key.contains(prefix));
    }
  }

  static String _appendCacheBuster(String url) {
    final ts = DateTime.now().millisecondsSinceEpoch;
    final uri = Uri.parse(url);
    final updatedParams = Map<String, String>.from(uri.queryParameters);
    updatedParams['_t'] = '$ts';
    return uri.replace(queryParameters: updatedParams).toString();
  }

  /// Instant read of any in-memory cached response (used for stale-while-revalidate UIs).
  static dynamic getCached(String url, {bool allowExpired = true}) {
    final item = _cache[url];
    if (item == null) return null;
    if (!allowExpired && item.isExpired) return null;
    return item.data;
  }

  /// Automatic TTL determination for cacheable catalog & course endpoints.
  /// Auth, quiz submit, dashboard summary, and app version remain strictly live (null TTL).
  static Duration? _defaultTtlForUrl(String url) {
    final lower = url.toLowerCase();
    if (lower.contains('/auth/') ||
        lower.contains('/submit') ||
        lower.contains('/start') ||
        lower.contains('/version') ||
        lower.contains('dashboard/summary') ||
        lower.contains('/subscriptions') ||
        lower.contains('/payments')) {
      return null;
    }
    if (lower.contains('/courses/topics/')) {
      return const Duration(minutes: 3);
    }
    if (lower.contains('/courses')) {
      return const Duration(seconds: 90);
    }
    if (lower.contains('practice-sets') ||
        lower.contains('mock-tests') ||
        lower.contains('/pyq') ||
        lower.contains('/examinations') ||
        lower.contains('/categories') ||
        lower.contains('/subjects')) {
      return const Duration(seconds: 60);
    }
    return null;
  }

  /// Build request headers with Bearer token authentication and device telemetry.
  static Future<Map<String, String>> _getHeaders({bool isJson = true, bool noCache = true}) async {
    final installId = await SecureStorage.getOrCreateInstallId();
    const appVer = AppUpdateService.currentAppVersion;
    final headers = <String, String>{
      'Accept': 'application/json',
      'User-Agent': 'IndianAgriExam-Mobile/$appVer (Android; Flutter)',
      'X-IAQ-Install-Id': installId,
      'X-IAQ-App-Version': appVer,
      'X-IAQ-Platform': Platform.isIOS ? 'ios' : 'android',
    };
    if (noCache) {
      headers['Cache-Control'] = 'no-cache, no-store, must-revalidate';
      headers['Pragma'] = 'no-cache';
    }
    if (isJson) {
      headers['Content-Type'] = 'application/json; charset=UTF-8';
    }

    final token = await SecureStorage.getToken();
    if (token != null && token.isNotEmpty) {
      headers['Authorization'] = 'Bearer $token';
    }

    return headers;
  }

  /// HTTP GET with instant cache return for static endpoints and live network
  /// fetch (plus cache-buster) for website-synced catalogs.
  static Future<dynamic> get(
    String url, {
    bool forceRefresh = false,
    Duration? ttl,
  }) async {
    final effectiveTtl = ttl ?? _defaultTtlForUrl(url);

    // 1. Return immediately from in-memory cache only for explicitly TTL-cached endpoints
    if (!forceRefresh && effectiveTtl != null && _cache.containsKey(url)) {
      final item = _cache[url]!;
      if (!item.isExpired) {
        return item.data;
      }
    }

    // 2. Deduplicate simultaneous identical in-flight GET requests
    final existing = _inFlightGets[url];
    if (existing != null) {
      return existing;
    }

    final future = _performGet(url, effectiveTtl);
    _inFlightGets[url] = future;
    try {
      return await future;
    } finally {
      _inFlightGets.remove(url);
    }
  }

  static Future<dynamic> _performGet(String url, Duration? effectiveTtl) async {
    final requestUrl = effectiveTtl == null
        ? _appendCacheBuster(url)
        : url;

    try {
      final headers = await _getHeaders(noCache: effectiveTtl == null);
      final response = await _httpClient
          .get(Uri.parse(requestUrl), headers: headers)
          .timeout(timeoutDuration);

      final result = _processResponse(response);

      // Always keep latest successful response for offline fallback;
      // use effectiveTtl (or short 15m fallback key) only when offline catches fire.
      if (result != null) {
        _cache[url] = _CacheItem(
          result,
          effectiveTtl ?? const Duration(minutes: 30),
        );
      }

      return result;
    } on SocketException {
      // Graceful offline fallback: if network drops, serve cached copy
      if (_cache.containsKey(url)) {
        return _cache[url]!.data;
      }
      throw ApiException('Network connection failed. Please check your internet connection.', statusCode: 0);
    } on TimeoutException {
      if (_cache.containsKey(url)) {
        return _cache[url]!.data;
      }
      throw ApiException('Request timed out. Please try again.', statusCode: 408);
    } on http.ClientException catch (e) {
      if (_cache.containsKey(url)) {
        return _cache[url]!.data;
      }
      throw ApiException('Unable to connect to server. Please check your internet connection (${e.message}).', statusCode: 0);
    } on HandshakeException catch (e) {
      if (_cache.containsKey(url)) {
        return _cache[url]!.data;
      }
      throw ApiException('Secure connection failed (${e.message}). Please verify network or SSL settings.', statusCode: 0);
    } catch (e) {
      if (e is ApiException) rethrow;
      if (_cache.containsKey(url)) {
        return _cache[url]!.data;
      }
      throw ApiException('Network error: ${e.toString().replaceFirst("Exception: ", "")}', statusCode: 0);
    }
  }

  /// HTTP POST with connection reuse and automatic cache invalidation
  static Future<dynamic> post(String url, {Map<String, dynamic>? body}) async {
    try {
      final hasBody = body != null && body.isNotEmpty;
      final headers = await _getHeaders(isJson: hasBody);
      final response = await _httpClient
          .post(
            Uri.parse(url),
            headers: headers,
            body: hasBody ? jsonEncode(body) : null,
          )
          .timeout(timeoutDuration);

      // Invalidate relevant cache on mutations
      if (url.contains('/submit') || url.contains('/save-answer')) {
        clearCache(prefix: 'dashboard/summary');
      }
      if (url.contains('/courses/topics/') && url.contains('/complete')) {
        clearCache(prefix: '/courses');
      }

      return _processResponse(response);
    } on SocketException {
      throw ApiException('Network connection failed. Please check your internet connection.', statusCode: 0);
    } on TimeoutException {
      throw ApiException('Request timed out. Please try again.', statusCode: 408);
    } on http.ClientException catch (e) {
      throw ApiException('Unable to connect to server. Please check your internet connection (${e.message}).', statusCode: 0);
    } on HandshakeException catch (e) {
      throw ApiException('Secure connection failed (${e.message}). Please verify network or SSL settings.', statusCode: 0);
    } catch (e) {
      if (e is ApiException) rethrow;
      throw ApiException('Network error: ${e.toString().replaceFirst("Exception: ", "")}', statusCode: 0);
    }
  }

  static const Set<String> _fieldsToCleanCitations = {
    'question_text',
    'question_text_hi',
    'question',
    'title',
    'option_a',
    'option_b',
    'option_c',
    'option_d',
    'option_a_hi',
    'option_b_hi',
    'option_c_hi',
    'option_d_hi',
    'text',
    'text_hi',
    'option_text',
    'content',
    'explanation',
    'explanation_hi',
    'demo_explanation',
    'feedback_message',
  };

  static final RegExp _integerRegex = RegExp(r'^-?\d+$');
  static final RegExp _floatRegex = RegExp(r'^-?\d+\.\d+$');

  static const Set<String> _numericFields = {
    'id',
    'quiz_id',
    'category_id',
    'subject_id',
    'examination_id',
    'exam_id',
    'state_id',
    'univ_id',
    'vacancy_id',
    'attempt_id',
    'question_id',
    'practice_sets_count',
    'duration_minutes',
    'time_spent_seconds',
    'display_order',
    'total_questions',
    'practice_set_number',
    'current_streak',
    'best_streak',
    'questions_solved',
    'attempts_count',
    'marks',
    'negative_marks',
    'total_marks',
    'correct_marks',
    'score',
    'percentage',
    'price',
    'accuracy',
    'avg_accuracy',
    'marks_awarded',
    'negative_deductions',
    'total_score',
    'rank',
  };

  /// Deeply normalize any decoded JSON structure so all Maps become Map<String, dynamic>
  /// and all nested lists/maps are safe from Dart subtype casting errors.
  /// Automatically strips unwanted citation markers like [cite: 5] from questions, options, and explanations.
  /// Automatically converts numeric strings returned by MySQL/wpdb into numbers.
  static dynamic _normalizeJson(dynamic value) {
    if (value is Map) {
      final Map<String, dynamic> normalized = {};
      value.forEach((key, val) {
        final keyStr = key.toString();
        final normVal = _normalizeJson(val);
        if (normVal is String) {
          final cleanStr = normVal.trim();
          if (_fieldsToCleanCitations.contains(keyStr)) {
            normalized[keyStr] = CitationCleaner.clean(normVal);
          } else if (_numericFields.contains(keyStr)) {
            if (_integerRegex.hasMatch(cleanStr)) {
              normalized[keyStr] = int.parse(cleanStr);
            } else if (_floatRegex.hasMatch(cleanStr)) {
              normalized[keyStr] = double.parse(cleanStr);
            } else {
              normalized[keyStr] = normVal;
            }
          } else {
            normalized[keyStr] = normVal;
          }
        } else {
          normalized[keyStr] = normVal;
        }
      });
      return normalized;
    } else if (value is List) {
      return value.map((item) => _normalizeJson(item)).toList();
    }
    return value;
  }

  /// Process HTTP Response and throw formatted ApiException on non-200.
  static dynamic _processResponse(http.Response response) {
    dynamic decoded;
    try {
      decoded = jsonDecode(utf8.decode(response.bodyBytes));
    } catch (_) {
      try {
        decoded = jsonDecode(response.body);
      } catch (_) {
        decoded = response.body;
      }
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return _normalizeJson(decoded);
    }

    String message = 'An error occurred (${response.statusCode})';
    String? code;

    if (decoded is Map) {
      if (decoded.containsKey('message') && decoded['message'] != null) {
        message = decoded['message'].toString();
      } else if (decoded.containsKey('error') && decoded['error'] != null) {
        message = decoded['error'].toString();
      }
      if (decoded.containsKey('code') && decoded['code'] != null) {
        code = decoded['code'].toString();
      }
    } else if (decoded is String && decoded.trim().isNotEmpty) {
      final cleanText = decoded.trim();
      if (!cleanText.contains('<html') && cleanText.length < 200) {
        message = cleanText;
      } else if (response.statusCode == 404) {
        message = 'Server endpoint not found (404).';
      } else if (response.statusCode == 401 || response.statusCode == 403) {
        message = 'Invalid credentials or access denied (${response.statusCode}).';
      } else if (response.statusCode >= 500) {
        message = 'Server error (${response.statusCode}). Please try again later.';
      }
    }

    throw ApiException(message, statusCode: response.statusCode, errorCode: code);
  }
}
