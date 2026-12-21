import 'package:flutter/material.dart';

/// App color palette matching IndianAgriExam branding.
class AppColors {
  // Brand colors
  static const Color primary = Color(0xFF117E3A); // IndianAgri Forest Green
  static const Color primaryLight = Color(0xFF16A34A);
  static const Color primaryDark = Color(0xFF0E632E);
  static const Color primarySubtle = Color(0xFFE8F5E9);
  static const Color accent = Color(0xFFD97706); // Warm Amber Accent
  static const Color accentSubtle = Color(0xFFFFFBEB);

  // Status & Feedback colors
  static const Color correctGreen = Color(0xFF059669); // Emerald correct
  static const Color correctGreenBg = Color(0xFFECFDF5);
  static const Color incorrectRed = Color(0xFFDC2626); // Ruby incorrect
  static const Color incorrectRedBg = Color(0xFFFEF2F2);
  static const Color reviewPurple = Color(0xFF7C3AED); // Review purple
  static const Color reviewPurpleBg = Color(0xFFF5F3FF);
  static const Color warningAmber = Color(0xFFD97706);
  static const Color warningAmberBg = Color(0xFFFFFBEB);

  // CBT Question Palette Exact Specification Colors
  static const Color cbtAnswered = Color(0xFF168443); // Green (#168443)
  static const Color cbtNotAnswered = Color(0xFFF0640A); // Orange (#F0640A)
  static const Color cbtNotVisited = Color(0xFFCBD5E1); // Light Grey (#CBD5E1)
  static const Color cbtMarked = Color(0xFF8B5CF6); // Purple (#8B5CF6)
  static const Color cbtCurrentOutline = Color(0xFF2563EB); // Blue outline for active question

  // Backgrounds & Surfaces (Light)
  static const Color backgroundLight = Color(0xFFF8FAF9);
  static const Color surfaceLight = Color(0xFFFFFFFF);
  static const Color cardBorderLight = Color(0xFFE2E8F0);
  static const Color dividerLight = Color(0xFFE5E7EB);

  // Backgrounds & Surfaces (Dark)
  static const Color backgroundDark = Color(0xFF0F172A);
  static const Color surfaceDark = Color(0xFF1E293B);
  static const Color cardBorderDark = Color(0xFF334155);
  static const Color dividerDark = Color(0xFF334155);

  // Backgrounds & Surfaces (Study — warm eye-comfort sepia)
  static const Color backgroundStudy = Color(0xFFFBF6EA);
  static const Color surfaceStudy = Color(0xFFFFFDF7);
  static const Color cardBorderStudy = Color(0xFFE5DAC2);
  static const Color studyTintBg = Color(0xFFF3EAD6);
  static const Color textPrimaryStudy = Color(0xFF292524);
  static const Color textSecondaryStudy = Color(0xFF57534E);

  static bool isDark(BuildContext context) =>
      Theme.of(context).brightness == Brightness.dark;

  static bool isStudy(BuildContext context) =>
      Theme.of(context).scaffoldBackgroundColor == backgroundStudy;

  static Color canvasOf(BuildContext context) {
    if (isDark(context)) return backgroundDark;
    if (isStudy(context)) return backgroundStudy;
    return Colors.white;
  }

  static Color surfaceOf(BuildContext context) {
    if (isDark(context)) return surfaceDark;
    if (isStudy(context)) return surfaceStudy;
    return surfaceLight;
  }

  static Color borderOf(BuildContext context) {
    if (isDark(context)) return cardBorderDark;
    if (isStudy(context)) return cardBorderStudy;
    return cardBorderLight;
  }

  static Color textPrimaryOf(BuildContext context) {
    if (isDark(context)) return textPrimaryDark;
    if (isStudy(context)) return textPrimaryStudy;
    return textPrimaryLight;
  }

  static Color textSecondaryOf(BuildContext context) {
    if (isDark(context)) return textSecondaryDark;
    if (isStudy(context)) return textSecondaryStudy;
    return textSecondaryLight;
  }

  // Text Colors
  static const Color textPrimaryLight = Color(0xFF0F172A);
  static const Color textSecondaryLight = Color(0xFF64748B);
  static const Color textMutedLight = Color(0xFF94A3B8);

  static const Color textPrimaryDark = Color(0xFFF8FAFC);
  static const Color textSecondaryDark = Color(0xFF94A3B8);
  static const Color textMutedDark = Color(0xFF64748B);

  // Premium Glassmorphism & Specular Colors
  static const Color glassWhite = Color(0xE6FFFFFF);
  static const Color glassBorder = Color(0x66FFFFFF);
  static const Color glassBorderSubtle = Color(0x1F000000);
  static const Color glassDark = Color(0xD91E293B);
  static const Color glassDarkBorder = Color(0x33FFFFFF);

  // Brand Gradients
  static const LinearGradient primaryGradient = LinearGradient(
    colors: [Color(0xFF117E3A), Color(0xFF0E632E)],
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
  );

  static const LinearGradient heroEmeraldGradient = LinearGradient(
    colors: [Color(0xFF0A4D24), Color(0xFF117E3A), Color(0xFF16A34A)],
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
  );

  static const LinearGradient goldGradient = LinearGradient(
    colors: [Color(0xFFF59E0B), Color(0xFFD97706)],
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
  );

  static const LinearGradient glassGradient = LinearGradient(
    colors: [Color(0xF0FFFFFF), Color(0xE0F8FAF9)],
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
  );

  static const LinearGradient darkGlassGradient = LinearGradient(
    colors: [Color(0xF01E293B), Color(0xE00F172A)],
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
  );
}
