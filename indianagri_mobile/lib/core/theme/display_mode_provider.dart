import 'package:flutter/material.dart';
import '../storage/secure_storage.dart';
import 'app_theme.dart';

/// Supported display themes across the IndianAgriExam mobile application.
enum AppDisplayMode {
  study,
  light,
  dark,
}

/// Persisted controller for switching between Study (warm sepia), Light, and Dark display modes.
class DisplayModeProvider extends ChangeNotifier {
  AppDisplayMode _mode = AppDisplayMode.light;

  AppDisplayMode get mode => _mode;
  bool get isStudy => _mode == AppDisplayMode.study;
  bool get isLight => _mode == AppDisplayMode.light;
  bool get isDark => _mode == AppDisplayMode.dark;

  ThemeData get themeData {
    switch (_mode) {
      case AppDisplayMode.study:
        return AppTheme.studyTheme;
      case AppDisplayMode.dark:
        return AppTheme.darkTheme;
      case AppDisplayMode.light:
        return AppTheme.lightTheme;
    }
  }

  String get label {
    switch (_mode) {
      case AppDisplayMode.study:
        return 'Study';
      case AppDisplayMode.dark:
        return 'Dark';
      case AppDisplayMode.light:
        return 'Light';
    }
  }

  IconData get icon {
    switch (_mode) {
      case AppDisplayMode.study:
        return Icons.menu_book_rounded;
      case AppDisplayMode.dark:
        return Icons.dark_mode_rounded;
      case AppDisplayMode.light:
        return Icons.light_mode_rounded;
    }
  }

  Future<void> loadSavedMode() async {
    final saved = await SecureStorage.getDisplayMode();
    if (saved == 'study') {
      _mode = AppDisplayMode.study;
    } else if (saved == 'dark') {
      _mode = AppDisplayMode.dark;
    } else {
      _mode = AppDisplayMode.light;
    }
    notifyListeners();
  }

  Future<void> setMode(AppDisplayMode newMode) async {
    if (_mode == newMode) return;
    _mode = newMode;
    notifyListeners();
    await SecureStorage.saveDisplayMode(newMode.name);
  }

  Future<void> cycleMode() async {
    switch (_mode) {
      case AppDisplayMode.light:
        await setMode(AppDisplayMode.study);
        break;
      case AppDisplayMode.study:
        await setMode(AppDisplayMode.dark);
        break;
      case AppDisplayMode.dark:
        await setMode(AppDisplayMode.light);
        break;
    }
  }
}
