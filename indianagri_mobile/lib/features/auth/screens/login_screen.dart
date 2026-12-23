import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/services/app_update_service.dart';
import '../../../core/storage/secure_storage.dart';
import '../../../core/widgets/google_sign_in_button.dart';
import '../../dashboard/screens/dashboard_screen.dart';
import '../auth_provider.dart';
import 'forgot_password_screen.dart';
import 'register_screen.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  static const Color _forestGreen = Color(0xFF08783F);
  static const Color _forestGreenDark = Color(0xFF065E31);

  final _formKey = GlobalKey<FormState>();
  final _usernameController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _obscurePassword = true;
  bool _rememberMe = true;

  @override
  void initState() {
    super.initState();
    _loadRememberedUsername();
    // Register device install & version telemetry smoothly on app open (including fresh WhatsApp-shared APKs).
    unawaited(AppUpdateService.checkForUpdate());
  }

  Future<void> _loadRememberedUsername() async {
    final saved = await SecureStorage.getRememberedUsername();
    if (saved != null && saved.isNotEmpty && mounted) {
      setState(() {
        _usernameController.text = saved;
        _rememberMe = true;
      });
    }
  }

  @override
  void dispose() {
    _usernameController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _handleLogin() async {
    if (!_formKey.currentState!.validate()) return;

    FocusScope.of(context).unfocus();

    final username = _usernameController.text.trim();
    if (_rememberMe) {
      await SecureStorage.saveRememberedUsername(username);
    } else {
      await SecureStorage.saveRememberedUsername(null);
    }

    if (!mounted) return;
    final auth = Provider.of<AuthProvider>(context, listen: false);
    final success = await auth.login(
      username,
      _passwordController.text,
    );

    if (!mounted) return;

    if (success) {
      Navigator.pushReplacement(
        context,
        MaterialPageRoute(builder: (_) => const DashboardScreen()),
      );
    } else if (auth.errorMessage != null) {
      _showAuthError(auth.errorMessage!);
    }
  }

  Future<void> _handleGoogleLogin() async {
    FocusScope.of(context).unfocus();
    final auth = Provider.of<AuthProvider>(context, listen: false);
    final success = await auth.signInWithGoogle();
    if (!mounted) return;

    if (success) {
      Navigator.pushReplacement(
        context,
        MaterialPageRoute(builder: (_) => const DashboardScreen()),
      );
    } else if (auth.errorMessage != null) {
      _showAuthError(auth.errorMessage!);
    }
  }

  void _showAuthError(String message) {
    ScaffoldMessenger.of(context).hideCurrentSnackBar();
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            const Icon(Icons.error_outline, color: Colors.white, size: 22),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                message,
                style: const TextStyle(fontWeight: FontWeight.w600, color: Colors.white, fontSize: 13.5),
              ),
            ),
          ],
        ),
        backgroundColor: AppColors.incorrectRed,
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        duration: const Duration(seconds: 5),
        action: SnackBarAction(
          label: 'DISMISS',
          textColor: Colors.white,
          onPressed: () {
            ScaffoldMessenger.of(context).hideCurrentSnackBar();
          },
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final auth = Provider.of<AuthProvider>(context);
    final canvasBg = AppColors.canvasOf(context);
    final surfaceBg = AppColors.surfaceOf(context);
    final borderClr = AppColors.borderOf(context);
    final textPrimary = AppColors.textPrimaryOf(context);
    final textSecondary = AppColors.textSecondaryOf(context);
    final isDark = AppColors.isDark(context);
    final screenWidth = MediaQuery.of(context).size.width;

    return Scaffold(
      backgroundColor: canvasBg,
      body: SafeArea(
        bottom: false,
        child: LayoutBuilder(
          builder: (context, constraints) {
            final viewportH = constraints.maxHeight;
            final logoH = (viewportH * 0.135).clamp(74.0, 112.0);
            final heroH = (viewportH * 0.19).clamp(112.0, 148.0);
            final footerH = (viewportH * 0.105).clamp(72.0, 108.0);
            const cardOverlap = 20.0;

            return SingleChildScrollView(
              physics: const ClampingScrollPhysics(),
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: viewportH),
                child: IntrinsicHeight(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      // Clean Centered Official Brand Header + Hero + Overlapping Card (zero layout gap below!)
                      Stack(
                        clipBehavior: Clip.none,
                        children: [
                          Column(
                            children: [
                              _buildTopBrandAndHero(
                                screenWidth: screenWidth,
                                logoHeight: logoH,
                                heroHeight: heroH,
                                canvasBg: canvasBg,
                                isDark: isDark,
                                textPrimary: textPrimary,
                              ),
                            ],
                          ),
                          Padding(
                            padding: EdgeInsets.only(
                              top: (logoH + 14) + heroH - cardOverlap,
                              left: 16,
                              right: 16,
                            ),
                            child: _buildLoginCard(
                              auth: auth,
                              surfaceBg: surfaceBg,
                              borderClr: borderClr,
                              textPrimary: textPrimary,
                              textSecondary: textSecondary,
                              isDark: isDark,
                            ),
                          ),
                        ],
                      ),

                      // Lower Section anchored neatly with soft meadow wash & lush hills footer
                      Expanded(
                        child: Container(
                          decoration: BoxDecoration(
                            gradient: isDark
                                ? null
                                : LinearGradient(
                                    begin: Alignment.topCenter,
                                    end: Alignment.bottomCenter,
                                    stops: const [0.0, 0.55, 1.0],
                                    colors: [
                                      canvasBg,
                                      const Color(0xFFF1FBF4),
                                      const Color(0xFFE0F7E6),
                                    ],
                                  ),
                          ),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.end,
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              const Spacer(),
                              // Premium Trust Badges Strip
                              Padding(
                                padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 10),
                                child: Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                                  decoration: BoxDecoration(
                                    color: isDark
                                        ? surfaceBg.withOpacity(0.8)
                                        : Colors.white.withOpacity(0.85),
                                    borderRadius: BorderRadius.circular(16),
                                    border: Border.all(
                                      color: isDark ? borderClr : const Color(0xFFD5EBD9),
                                    ),
                                  ),
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: _buildTrustItem(
                                          icon: Icons.verified_user_rounded,
                                          label: 'Secure\nLogin',
                                          textColor: textPrimary,
                                          iconColor: _forestGreen,
                                        ),
                                      ),
                                      Container(
                                        width: 1,
                                        height: 26,
                                        color: isDark ? borderClr : const Color(0xFFD5EBD9),
                                      ),
                                      Expanded(
                                        child: _buildTrustItem(
                                          icon: Icons.gpp_good_rounded,
                                          label: 'Your Data\nis Safe',
                                          textColor: textPrimary,
                                          iconColor: _forestGreen,
                                        ),
                                      ),
                                      Container(
                                        width: 1,
                                        height: 26,
                                        color: isDark ? borderClr : const Color(0xFFD5EBD9),
                                      ),
                                      Expanded(
                                        child: _buildTrustItem(
                                          icon: Icons.lock_rounded,
                                          label: 'Trusted\nPlatform',
                                          textColor: textPrimary,
                                          iconColor: _forestGreen,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                              const Spacer(),
                              // Rolling Green Hills Farm Footer Illustration
                              SizedBox(
                                height: footerH,
                                width: double.infinity,
                                child: CustomPaint(painter: _FarmLandscapePainter()),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            );
          },
        ),
      ),
    );
  }

  Widget _buildLoginCard({
    required AuthProvider auth,
    required Color surfaceBg,
    required Color borderClr,
    required Color textPrimary,
    required Color textSecondary,
    required bool isDark,
  }) {
    return Container(
      padding: const EdgeInsets.fromLTRB(18, 18, 18, 16),
      decoration: BoxDecoration(
        color: surfaceBg,
        borderRadius: BorderRadius.circular(24),
        border: Border.all(
          color: isDark ? borderClr : const Color(0xFFD9EAE0),
          width: 1.15,
        ),
        boxShadow: [
          BoxShadow(
            color: const Color(0xFF08783F).withOpacity(isDark ? 0.16 : 0.08),
            blurRadius: 24,
            spreadRadius: 1,
            offset: const Offset(0, 10),
          ),
          BoxShadow(
            color: Colors.black.withOpacity(isDark ? 0.25 : 0.04),
            blurRadius: 10,
            offset: const Offset(0, 3),
          ),
        ],
      ),
      child: Form(
        key: _formKey,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _buildLabeledField(
              label: 'Username or Email',
              hint: 'Enter your username or email',
              controller: _usernameController,
              prefixIcon: Icons.person_rounded,
              surfaceBg: surfaceBg,
              borderClr: borderClr,
              textPrimary: textPrimary,
              textSecondary: textSecondary,
              isDark: isDark,
              validator: (val) {
                if (val == null || val.trim().isEmpty) {
                  return 'Please enter your username or registered email.';
                }
                return null;
              },
            ),
            const SizedBox(height: 11),

            _buildLabeledField(
              label: 'Password',
              hint: 'Enter your password',
              controller: _passwordController,
              prefixIcon: Icons.lock_rounded,
              obscureText: _obscurePassword,
              surfaceBg: surfaceBg,
              borderClr: borderClr,
              textPrimary: textPrimary,
              textSecondary: textSecondary,
              isDark: isDark,
              suffixWidget: IconButton(
                padding: EdgeInsets.zero,
                constraints: const BoxConstraints(minWidth: 32, minHeight: 32),
                icon: Icon(
                  _obscurePassword ? Icons.visibility_off_outlined : Icons.visibility_outlined,
                  color: textSecondary,
                  size: 19,
                ),
                onPressed: () => setState(() => _obscurePassword = !_obscurePassword),
              ),
              validator: (val) {
                if (val == null || val.isEmpty) {
                  return 'Please enter your password.';
                }
                return null;
              },
            ),
            const SizedBox(height: 9),

            // Remember Me + Forgot Password?
            Row(
              children: [
                InkWell(
                  onTap: () => setState(() => _rememberMe = !_rememberMe),
                  borderRadius: BorderRadius.circular(6),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 2),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Container(
                          width: 18,
                          height: 18,
                          decoration: BoxDecoration(
                            color: _rememberMe ? _forestGreen : Colors.transparent,
                            borderRadius: BorderRadius.circular(5),
                            border: Border.all(
                              color: _rememberMe ? _forestGreen : borderClr,
                              width: 1.5,
                            ),
                          ),
                          child: _rememberMe
                              ? const Icon(Icons.check_rounded, size: 13, color: Colors.white)
                              : null,
                        ),
                        const SizedBox(width: 7),
                        Text(
                          'Remember Me',
                          style: TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w500,
                            color: textPrimary,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                const Spacer(),
                TextButton(
                  onPressed: () {
                    Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const ForgotPasswordScreen()),
                    );
                  },
                  style: TextButton.styleFrom(
                    padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 2),
                    minimumSize: Size.zero,
                    tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  ),
                  child: Text(
                    'Forgot Password?',
                    style: TextStyle(
                      color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                      fontWeight: FontWeight.w600,
                      fontSize: 12.5,
                      decoration: TextDecoration.underline,
                      decorationColor: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 14),

            // Premium Gradient Log In Pill Button
            Container(
              height: 49,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(26),
                gradient: (auth.isLoading || auth.isGoogleLoading)
                    ? null
                    : const LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: [Color(0xFF0A8E4B), Color(0xFF066334)],
                      ),
                color: (auth.isLoading || auth.isGoogleLoading)
                    ? _forestGreen.withOpacity(0.55)
                    : null,
                boxShadow: [
                  BoxShadow(
                    color: _forestGreen.withOpacity(0.28),
                    blurRadius: 12,
                    offset: const Offset(0, 5),
                  ),
                ],
              ),
              child: Material(
                color: Colors.transparent,
                child: InkWell(
                  borderRadius: BorderRadius.circular(26),
                  onTap: (auth.isLoading || auth.isGoogleLoading) ? null : _handleLogin,
                  child: Center(
                    child: auth.isLoading
                        ? const SizedBox(
                            width: 21,
                            height: 21,
                            child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2.5),
                          )
                        : const Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Icon(Icons.login_rounded, size: 19, color: Colors.white),
                              SizedBox(width: 8),
                              Text(
                                'Log In',
                                style: TextStyle(
                                  fontSize: 16,
                                  fontWeight: FontWeight.w700,
                                  color: Colors.white,
                                  letterSpacing: 0.2,
                                ),
                              ),
                            ],
                          ),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 13),

            // OR Divider + Continue with Google
            GoogleSignInSection(
              isLoading: auth.isGoogleLoading,
              onPressed: auth.isLoading ? null : _handleGoogleLogin,
            ),
            const SizedBox(height: 13),

            // Registration Prompt
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Text(
                  "Don't have an account? ",
                  style: TextStyle(fontSize: 13, color: textPrimary),
                ),
                GestureDetector(
                  onTap: () {
                    Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const RegisterScreen()),
                    );
                  },
                  child: Text(
                    'Create an Account',
                    style: TextStyle(
                      color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                      fontWeight: FontWeight.w700,
                      fontSize: 13,
                      decoration: TextDecoration.underline,
                      decorationColor: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildTopBrandAndHero({
    required double screenWidth,
    required double logoHeight,
    required double heroHeight,
    required Color canvasBg,
    required bool isDark,
    required Color textPrimary,
  }) {
    return Container(
      decoration: BoxDecoration(
        gradient: isDark
            ? null
            : LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                stops: const [0.0, 0.45, 1.0],
                colors: [const Color(0xFFF2FAF5), canvasBg, canvasBg],
              ),
        color: isDark ? canvasBg : null,
      ),
      child: Column(
        children: [
          // Centered Official Brand Logo (clean header with zero corner buttons)
          Padding(
            padding: const EdgeInsets.fromLTRB(24, 8, 24, 6),
            child: Center(
              child: Container(
                height: logoHeight,
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
                decoration: isDark
                    ? BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                      )
                    : null,
                child: Image.asset(
                  'assets/images/indianagri_logo.jpg',
                  fit: BoxFit.contain,
                  errorBuilder: (_, __, ___) => const Center(
                    child: Icon(Icons.school, size: 52, color: _forestGreen),
                  ),
                ),
              ),
            ),
          ),

          // Hero Welcome Banner ("Welcome Back!" left + Student holding books right)
          SizedBox(
            height: heroHeight,
            width: double.infinity,
            child: Stack(
              fit: StackFit.expand,
              children: [
                Positioned(
                  right: 0,
                  top: 0,
                  bottom: 0,
                  width: screenWidth * 0.94,
                  child: Image.asset(
                    'assets/images/home_student_hero.jpg',
                    fit: BoxFit.cover,
                    alignment: const Alignment(0.72, -0.25),
                    errorBuilder: (_, __, ___) => Container(color: canvasBg),
                  ),
                ),
                Container(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.centerLeft,
                      end: Alignment.centerRight,
                      stops: const [0.0, 0.42, 0.62, 1.0],
                      colors: [
                        canvasBg,
                        canvasBg.withOpacity(0.95),
                        canvasBg.withOpacity(isDark ? 0.45 : 0.22),
                        canvasBg.withOpacity(isDark ? 0.22 : 0.0),
                      ],
                    ),
                  ),
                ),
                Align(
                  alignment: Alignment.topCenter,
                  child: Container(
                    height: 20,
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        colors: [canvasBg, canvasBg.withOpacity(0.0)],
                      ),
                    ),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(20, 8, 16, 22),
                  child: Align(
                    alignment: Alignment.centerLeft,
                    child: SizedBox(
                      width: screenWidth * 0.56,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            'Welcome Back!',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: screenWidth < 360 ? 20.5 : 23,
                              fontWeight: FontWeight.w800,
                              color: isDark ? const Color(0xFF4ADE80) : _forestGreenDark,
                              letterSpacing: -0.4,
                              height: 1.15,
                            ),
                          ),
                          const SizedBox(height: 5),
                          Text(
                            'Sign in to continue\nyour learning journey',
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w500,
                              color: textPrimary,
                              height: 1.3,
                            ),
                          ),
                          const SizedBox(height: 7),
                          SizedBox(
                            width: 112,
                            height: 7,
                            child: CustomPaint(painter: _LoginSwoopPainter()),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildLabeledField({
    required String label,
    required String hint,
    required TextEditingController controller,
    required IconData prefixIcon,
    required Color surfaceBg,
    required Color borderClr,
    required Color textPrimary,
    required Color textSecondary,
    required bool isDark,
    bool obscureText = false,
    Widget? suffixWidget,
    String? Function(String?)? validator,
  }) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
      decoration: BoxDecoration(
        color: isDark ? surfaceBg : const Color(0xFFFAFDFB),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: isDark ? borderClr : const Color(0xFFD5E3DA),
          width: 1.2,
        ),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Container(
            width: 32,
            height: 32,
            decoration: BoxDecoration(
              color: isDark ? const Color(0xFF1E293B) : const Color(0xFFEAF5EE),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(prefixIcon, color: _forestGreen, size: 18),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  label,
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w600,
                    color: textSecondary,
                    height: 1.15,
                  ),
                ),
                TextFormField(
                  controller: controller,
                  obscureText: obscureText,
                  validator: validator,
                  style: TextStyle(
                    fontSize: 13.5,
                    color: textPrimary,
                    fontWeight: FontWeight.w500,
                    height: 1.25,
                  ),
                  decoration: InputDecoration(
                    hintText: hint,
                    hintStyle: TextStyle(
                      fontSize: 13,
                      color: textSecondary.withOpacity(0.75),
                      fontWeight: FontWeight.w400,
                    ),
                    border: InputBorder.none,
                    enabledBorder: InputBorder.none,
                    focusedBorder: InputBorder.none,
                    errorBorder: InputBorder.none,
                    focusedErrorBorder: InputBorder.none,
                    isDense: true,
                    filled: false,
                    contentPadding: const EdgeInsets.symmetric(vertical: 3),
                  ),
                ),
              ],
            ),
          ),
          if (suffixWidget != null) suffixWidget,
        ],
      ),
    );
  }

  Widget _buildTrustItem({
    required IconData icon,
    required String label,
    required Color textColor,
    required Color iconColor,
  }) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Icon(icon, size: 19, color: iconColor),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            label,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: textColor,
              height: 1.2,
            ),
          ),
        ),
      ],
    );
  }
}

class _LoginSwoopPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = const Color(0xFF16A34A)
      ..style = PaintingStyle.fill;

    final path = Path()
      ..moveTo(0, size.height * 0.9)
      ..quadraticBezierTo(size.width * 0.48, 0, size.width, size.height * 0.35)
      ..quadraticBezierTo(size.width * 0.48, size.height * 0.42, 0, size.height)
      ..close();

    canvas.drawPath(path, paint);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _FarmLandscapePainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    // Distant light meadow hill
    final hill1 = Paint()..color = const Color(0xFFC5EEBE);
    final p1 = Path()
      ..moveTo(0, size.height * 0.45)
      ..quadraticBezierTo(size.width * 0.25, size.height * 0.08, size.width * 0.55, size.height * 0.38)
      ..quadraticBezierTo(size.width * 0.82, size.height * 0.65, size.width, size.height * 0.22)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(p1, hill1);

    // Mid emerald hill
    final hill2 = Paint()..color = const Color(0xFF7AD25A);
    final p2 = Path()
      ..moveTo(0, size.height * 0.34)
      ..quadraticBezierTo(size.width * 0.28, size.height * 0.06, size.width * 0.62, size.height * 0.40)
      ..quadraticBezierTo(size.width * 0.85, size.height * 0.60, size.width, size.height * 0.20)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(p2, hill2);

    // Foreground rich forest green hill
    final hill3 = Paint()..color = const Color(0xFF2B8E38);
    final p3 = Path()
      ..moveTo(0, size.height * 0.68)
      ..quadraticBezierTo(size.width * 0.35, size.height * 0.88, size.width * 0.68, size.height * 0.50)
      ..quadraticBezierTo(size.width * 0.88, size.height * 0.32, size.width, size.height * 0.46)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(p3, hill3);

    // Silhouettes (trees & tractor silhouette matching reference footer)
    final sil = Paint()..color = const Color(0xFF1A6828);
    canvas.drawCircle(Offset(size.width * 0.06, size.height * 0.38), 11, sil);
    canvas.drawRect(Rect.fromLTWH(size.width * 0.055, size.height * 0.44, 3, 14), sil);

    canvas.drawCircle(Offset(size.width * 0.93, size.height * 0.30), 12, sil);
    canvas.drawRect(Rect.fromLTWH(size.width * 0.925, size.height * 0.36, 3, 16), sil);

    // Stylized tiny tractor silhouette on left hill
    final tx = size.width * 0.18;
    final ty = size.height * 0.64;
    canvas.drawCircle(Offset(tx, ty), 9, sil);
    canvas.drawCircle(Offset(tx + 18, ty + 3), 5.5, sil);
    canvas.drawRect(Rect.fromLTWH(tx - 4, ty - 14, 11, 10), sil);
    canvas.drawRect(Rect.fromLTWH(tx + 5, ty - 9, 14, 8), sil);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}
