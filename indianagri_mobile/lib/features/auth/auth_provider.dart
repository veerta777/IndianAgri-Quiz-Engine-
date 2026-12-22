import 'dart:async';
import 'package:app_links/app_links.dart';
import 'package:flutter/material.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/api/api_client.dart';
import '../../core/api/api_endpoints.dart';
import '../../core/storage/secure_storage.dart';

/// Authentication state and user profile management provider.
class AuthProvider extends ChangeNotifier with WidgetsBindingObserver {
  bool _isLoading = false;
  bool _isGoogleLoading = false;
  Map<String, dynamic>? _user;
  List<dynamic> _subscriptions = [];
  String? _errorMessage;

  AppLinks? _appLinks;
  StreamSubscription<Uri>? _linkSubscription;
  Timer? _googlePollTimer;
  String? _pendingGoogleState;
  String? _pendingGooglePollSecret;
  bool _googleExchangeInFlight = false;
  bool _observerRegistered = false;
  Completer<bool>? _googleAuthCompleter;

  bool get isLoading => _isLoading;
  bool get isGoogleLoading => _isGoogleLoading;
  bool get isAuthenticated => _user != null;
  Map<String, dynamic>? get user => _user;
  List<dynamic> get subscriptions => _subscriptions;
  String? get errorMessage => _errorMessage;

  /// Persist token, student profile, and subscriptions from an auth response.
  Future<bool> _persistAuthenticatedSession(
    Map res, {
    Map<String, dynamic>? fallbackUser,
  }) async {
    if (!res.containsKey('token') || res['token'] == null) {
      return false;
    }

    final token = res['token'].toString();
    if (res['user'] is Map) {
      _user = Map<String, dynamic>.from(res['user'] as Map);
    } else if (fallbackUser != null) {
      _user = fallbackUser;
    }

    if (res['subscriptions'] is List) {
      _subscriptions = List<dynamic>.from(res['subscriptions'] as List);
    } else {
      _subscriptions = [];
    }

    await SecureStorage.saveToken(token);
    if (_user != null) {
      await SecureStorage.saveUserProfile(_user!);
    }
    return true;
  }

  /// Format API or network exceptions cleanly for UI snackbars.
  String _formatAuthError(Object e) {
    if (e is ApiException) {
      return e.message;
    }
    final errStr = e.toString().replaceFirst('Exception: ', '');
    if (errStr.contains('ClientException') || errStr.contains('SocketException')) {
      return 'Cannot connect to server. Please check your internet connection.';
    }
    if (errStr.contains('HandshakeException')) {
      return 'SSL connection failed. Please check network security settings.';
    }
    return errStr;
  }

  /// Check persisted token upon app launch.
  Future<bool> checkInitialAuth() async {
    final token = await SecureStorage.getToken();
    if (token == null || token.isEmpty) {
      return false;
    }

    try {
      final res = await ApiClient.get(ApiEndpoints.me);
      if (res is Map && res.containsKey('user') && res['user'] != null) {
        _user = Map<String, dynamic>.from(res['user'] as Map);
        if (res['subscriptions'] is List) {
          _subscriptions = List<dynamic>.from(res['subscriptions'] as List);
        } else {
          _subscriptions = [];
        }
        await SecureStorage.saveUserProfile(_user!);
        notifyListeners();
        return true;
      }
    } on ApiException catch (e) {
      // If unauthorized or forbidden, token is expired/invalid; force login
      if (e.statusCode == 401 || e.statusCode == 403) {
        await SecureStorage.clearAll();
        _user = null;
        return false;
      }
      // For network errors (status 0), fallback to cached offline profile
      final cached = await SecureStorage.getUserProfile();
      if (cached != null) {
        _user = cached;
        notifyListeners();
        return true;
      }
    } catch (_) {
      final cached = await SecureStorage.getUserProfile();
      if (cached != null) {
        _user = cached;
        notifyListeners();
        return true;
      }
    }

    await SecureStorage.clearToken();
    return false;
  }

  /// Student Login.
  Future<bool> login(String username, String password) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final res = await ApiClient.post(
        ApiEndpoints.login,
        body: {
          'username': username,
          'password': password,
        },
      );

      if (res is Map &&
          await _persistAuthenticatedSession(
            res,
            fallbackUser: {'username': username},
          )) {
        _isLoading = false;
        notifyListeners();
        return true;
      }

      _errorMessage = 'Invalid response format received from server.';
    } catch (e) {
      debugPrint('Auth login exception: $e');
      _errorMessage = _formatAuthError(e);
    }

    _isLoading = false;
    notifyListeners();
    return false;
  }

  /// Student Registration.
  Future<bool> register(String username, String email, String password, String displayName) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final res = await ApiClient.post(
        ApiEndpoints.register,
        body: {
          'username': username,
          'email': email,
          'password': password,
          'display_name': displayName,
        },
      );

      if (res is Map && res.containsKey('token') && res['token'] != null) {
        final token = res['token'].toString();
        if (res['user'] is Map) {
          _user = Map<String, dynamic>.from(res['user'] as Map);
        } else {
          _user = {'username': username, 'email': email, 'display_name': displayName};
        }

        await SecureStorage.saveToken(token);
        await SecureStorage.saveUserProfile(_user!);

        _isLoading = false;
        notifyListeners();
        return true;
      }

      _errorMessage = 'Registration failed. Please check your details.';
    } on ApiException catch (e) {
      _errorMessage = e.message;
    } catch (e) {
      debugPrint('Auth registration exception: $e');
      final errStr = e.toString().replaceFirst('Exception: ', '');
      if (errStr.contains('ClientException') || errStr.contains('SocketException')) {
        _errorMessage = 'Cannot connect to server. Please check your internet connection.';
      } else {
        _errorMessage = errStr;
      }
    }

    _isLoading = false;
    notifyListeners();
    return false;
  }

  /// Register deep-link listener and lifecycle observer once when needed.
  void _ensureGoogleOAuthListeners() {
    if (!_observerRegistered) {
      WidgetsBinding.instance.addObserver(this);
      _observerRegistered = true;
    }

    if (_linkSubscription != null) return;
    try {
      _appLinks = AppLinks();
      _linkSubscription = _appLinks!.uriLinkStream.listen(
        _handleIncomingDeepLink,
        onError: (err) {
          debugPrint('Deep link stream error: $err');
        },
      );
    } catch (e) {
      debugPrint('AppLinks initialization error: $e');
    }
  }

  void _handleIncomingDeepLink(Uri uri) {
    if (uri.scheme != 'indianagriexam' || uri.host != 'auth') return;
    if (_pendingGoogleState == null) return;

    final state = uri.queryParameters['state'];
    if (state != null && state.isNotEmpty && state != _pendingGoogleState) {
      return;
    }

    try {
      closeInAppWebView();
    } catch (_) {}

    final code = uri.queryParameters['code'];
    _tryCompleteGoogleExchange(code: code);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && _pendingGoogleState != null) {
      Future.delayed(const Duration(milliseconds: 500), () async {
        if (_pendingGoogleState == null) return;
        await _tryCompleteGoogleExchange(allowCancelIfPending: true);
      });
    }
  }

  /// Primary Google Sign-In flow: Native Android Google Sign-In first,
  /// with automatic fallback to Browser-based Google OAuth when unavailable.
  Future<bool> signInWithGoogle() async {
    _isGoogleLoading = true;
    _errorMessage = null;
    notifyListeners();

    String webClientId = '';
    bool webFallbackAllowed = true;

    try {
      final cfg = await ApiClient.get(ApiEndpoints.googleAuthConfig);
      if (cfg is Map) {
        if (cfg['enabled'] != true ||
            cfg['web_client_id'] == null ||
            cfg['web_client_id'].toString().trim().isEmpty) {
          _errorMessage =
              'Google Sign-In is not configured yet. Please ask admin to enter the Google Web Client ID in Quiz Engine → Settings.';
          _isGoogleLoading = false;
          notifyListeners();
          return false;
        }
        webClientId = cfg['web_client_id'].toString().trim();
        webFallbackAllowed = cfg['web_fallback'] == true;
      }
    } catch (e) {
      debugPrint('Google config fetch warning: $e');
      // If config endpoint fails with network/SSL error, report clearly; otherwise allow browser fallback.
      if (e is! ApiException) {
        _errorMessage = _formatAuthError(e);
        _isGoogleLoading = false;
        notifyListeners();
        return false;
      }
    }

    // 1. Try Native Google Sign-In when Web Client ID is available.
    if (webClientId.isNotEmpty) {
      try {
        final googleSignIn = GoogleSignIn(
          scopes: const ['email', 'profile'],
          serverClientId: webClientId,
        );

        try {
          await googleSignIn.signOut();
        } catch (_) {}

        final account = await googleSignIn.signIn();
        if (account == null) {
          // User explicitly dismissed the native Google account chooser.
          _isGoogleLoading = false;
          notifyListeners();
          return false;
        }

        final googleAuth = await account.authentication;
        final idToken = googleAuth.idToken;
        if (idToken != null && idToken.isNotEmpty) {
          final res = await ApiClient.post(
            ApiEndpoints.googleAuthNative,
            body: {'id_token': idToken},
          );
          if (res is Map && await _persistAuthenticatedSession(res)) {
            _isGoogleLoading = false;
            notifyListeners();
            return true;
          }
        }
        debugPrint('Native Google Sign-In returned empty idToken; attempting browser fallback.');
      } catch (e) {
        debugPrint('Native Google Sign-In unavailable ($e); attempting browser fallback.');
        if (!webFallbackAllowed) {
          _errorMessage = _formatAuthError(e);
          _isGoogleLoading = false;
          notifyListeners();
          return false;
        }
      }
    }

    // 2. Browser-based Google OAuth fallback (when native Play Services / ID token is unavailable).
    if (!webFallbackAllowed) {
      _errorMessage ??= 'Google Sign-In failed. Please try again.';
      _isGoogleLoading = false;
      notifyListeners();
      return false;
    }

    return _signInWithGoogleBrowser();
  }

  /// Fallback: Browser-based Google OAuth 2.0 Sign-In flow.
  Future<bool> _signInWithGoogleBrowser() async {
    _ensureGoogleOAuthListeners();
    if (_googleAuthCompleter != null && !_googleAuthCompleter!.isCompleted) {
      _finishGoogleAttempt(false);
    }

    _isGoogleLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final res = await ApiClient.post(ApiEndpoints.googleAuthInit);
      if (res is! Map || res['auth_url'] == null || res['state'] == null || res['poll_secret'] == null) {
        _errorMessage = 'Invalid Google OAuth response received from server.';
        _isGoogleLoading = false;
        notifyListeners();
        return false;
      }

      _pendingGoogleState = res['state'].toString();
      _pendingGooglePollSecret = res['poll_secret'].toString();
      _googleAuthCompleter = Completer<bool>();

      final authUri = Uri.parse(res['auth_url'].toString());
      var launched = false;
      try {
        launched = await launchUrl(authUri, mode: LaunchMode.inAppBrowserView);
      } catch (_) {
        launched = false;
      }
      if (!launched) {
        launched = await launchUrl(authUri, mode: LaunchMode.externalApplication);
      }

      if (!launched) {
        _finishGoogleAttempt(false, 'Unable to open browser for Google Sign-In.');
        return false;
      }

      var pollCount = 0;
      _googlePollTimer?.cancel();
      _googlePollTimer = Timer.periodic(const Duration(seconds: 2), (_) {
        pollCount++;
        if (pollCount > 60) {
          _finishGoogleAttempt(false, 'Google Sign-In timed out. Please try again.');
          return;
        }
        _tryCompleteGoogleExchange();
      });

      return await _googleAuthCompleter!.future;
    } catch (e) {
      debugPrint('Google Sign-In init exception: $e');
      _finishGoogleAttempt(false, _formatAuthError(e));
      return false;
    }
  }

  Future<void> _tryCompleteGoogleExchange({
    String? code,
    bool allowCancelIfPending = false,
  }) async {
    final state = _pendingGoogleState;
    final pollSecret = _pendingGooglePollSecret;
    if (state == null || pollSecret == null || _googleExchangeInFlight) {
      return;
    }

    _googleExchangeInFlight = true;
    try {
      final body = <String, dynamic>{
        'state': state,
        'poll_secret': pollSecret,
      };
      if (code != null && code.isNotEmpty) {
        body['code'] = code;
      }

      final res = await ApiClient.post(ApiEndpoints.googleAuthExchange, body: body);
      if (res is Map) {
        final status = res['status']?.toString();
        if (status == 'pending') {
          if (allowCancelIfPending) {
            await Future.delayed(const Duration(milliseconds: 1100));
            if (_pendingGoogleState == state) {
              final retryRes = await ApiClient.post(
                ApiEndpoints.googleAuthExchange,
                body: body,
              );
              if (retryRes is Map &&
                  await _persistAuthenticatedSession(retryRes)) {
                try {
                  await closeInAppWebView();
                } catch (_) {}
                _finishGoogleAttempt(true);
                return;
              }
              _finishGoogleAttempt(false, 'Google Sign-In was cancelled.');
            }
          }
          return;
        }

        if (await _persistAuthenticatedSession(res)) {
          try {
            await closeInAppWebView();
          } catch (_) {}
          _finishGoogleAttempt(true);
          return;
        }
      }
    } catch (e) {
      debugPrint('Google OAuth exchange exception: $e');
      _finishGoogleAttempt(false, _formatAuthError(e));
    } finally {
      _googleExchangeInFlight = false;
    }
  }

  void _finishGoogleAttempt(bool success, [String? errorMsg]) {
    _googlePollTimer?.cancel();
    _googlePollTimer = null;
    _pendingGoogleState = null;
    _pendingGooglePollSecret = null;
    _isGoogleLoading = false;
    if (!success && errorMsg != null && errorMsg.isNotEmpty) {
      _errorMessage = errorMsg;
    }
    notifyListeners();
    if (_googleAuthCompleter != null && !_googleAuthCompleter!.isCompleted) {
      _googleAuthCompleter!.complete(success);
    }
  }

  @override
  void dispose() {
    _googlePollTimer?.cancel();
    _linkSubscription?.cancel();
    if (_observerRegistered) {
      WidgetsBinding.instance.removeObserver(this);
      _observerRegistered = false;
    }
    super.dispose();
  }

  /// Forgot Password.
  Future<String> forgotPassword(String loginInput) async {
    try {
      final res = await ApiClient.post(
        ApiEndpoints.forgotPassword,
        body: {'user_login': loginInput},
      );
      if (res is Map<String, dynamic> && res.containsKey('message')) {
        return res['message'].toString();
      }
      return 'Password reset link sent to your registered email.';
    } on ApiException catch (e) {
      throw e.message;
    }
  }

  /// Student Logout.
  Future<void> logout() async {
    try {
      await ApiClient.post(ApiEndpoints.logout);
    } catch (_) {}

    try {
      await GoogleSignIn().signOut();
    } catch (_) {}

    await SecureStorage.clearAll();
    ApiClient.clearCache();
    _user = null;
    _subscriptions = [];
    notifyListeners();
  }
}
