import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/storage/secure_storage.dart';
import '../../../core/widgets/google_sign_in_button.dart';
import '../../../core/widgets/language_toggle.dart';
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

  void _showServerConfigDialog() {
    final urlController = TextEditingController(text: ApiEndpoints.activeBaseUrl);

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Row(
          children: [
            Icon(Icons.dns_outlined, color: AppColors.primary),
            SizedBox(width: 8),
            Text('Server Endpoint', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
          ],
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'Select or enter the REST API base URL for your IndianAgriExam backend:',
              style: TextStyle(fontSize: 13, color: AppColors.textSecondaryLight),
            ),
            const SizedBox(height: 14),
            TextField(
              controller: urlController,
              decoration: const InputDecoration(
                labelText: 'Base URL',
                hintText: 'https://indianagriexam.com/wp-json/iaq/v1',
                border: OutlineInputBorder(),
                isDense: true,
              ),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                ActionChip(
                  label: const Text('Production', style: TextStyle(fontSize: 11)),
                  onPressed: () {
                    urlController.text = ApiEndpoints.baseUrl;
                  },
                ),
                ActionChip(
                  label: const Text('Local (Emulator)', style: TextStyle(fontSize: 11)),
                  onPressed: () {
                    urlController.text = ApiEndpoints.localSandboxUrl;
                  },
                ),
              ],
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Cancel'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary),
            onPressed: () async {
              final newUrl = urlController.text.trim();
              if (newUrl.isNotEmpty) {
                ApiEndpoints.setBaseUrl(newUrl);
                await SecureStorage.saveBaseUrl(newUrl);
                setState(() {});
              }
              if (mounted) Navigator.pop(ctx);
            },
            child: const Text('Save & Apply', style: TextStyle(color: Colors.white)),
          ),
        ],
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
            return SingleChildScrollView(
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: constraints.maxHeight),
                child: IntrinsicHeight(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      // Top controls + Logo + Welcome Hero Stack
                      _buildTopBrandAndHero(
                        context: context,
                        screenWidth: screenWidth,
                        canvasBg: canvasBg,
                        isDark: isDark,
                        textPrimary: textPrimary,
                      ),

                      // Overlapping Rounded White Login Card
                      Transform.translate(
                        offset: const Offset(0, -18),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16),
                          child: Container(
                            padding: const EdgeInsets.fromLTRB(18, 22, 18, 22),
                            decoration: BoxDecoration(
                              color: surfaceBg,
                              borderRadius: BorderRadius.circular(24),
                              border: Border.all(color: borderClr),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withOpacity(isDark ? 0.25 : 0.08),
                                  blurRadius: 22,
                                  offset: const Offset(0, 8),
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
                                    validator: (val) {
                                      if (val == null || val.trim().isEmpty) {
                                        return 'Please enter your username or registered email.';
                                      }
                                      return null;
                                    },
                                  ),
                                  const SizedBox(height: 14),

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
                                    suffixWidget: IconButton(
                                      icon: Icon(
                                        _obscurePassword ? Icons.visibility_off_outlined : Icons.visibility_outlined,
                                        color: textSecondary,
                                        size: 20,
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
                                  const SizedBox(height: 10),

                                  // Remember Me + Forgot Password?
                                  Row(
                                    children: [
                                      InkWell(
                                        onTap: () => setState(() => _rememberMe = !_rememberMe),
                                        borderRadius: BorderRadius.circular(6),
                                        child: Padding(
                                          padding: const EdgeInsets.symmetric(vertical: 4),
                                          child: Row(
                                            mainAxisSize: MainAxisSize.min,
                                            children: [
                                              Container(
                                                width: 19,
                                                height: 19,
                                                decoration: BoxDecoration(
                                                  color: _rememberMe ? _forestGreen : Colors.transparent,
                                                  borderRadius: BorderRadius.circular(5),
                                                  border: Border.all(
                                                    color: _rememberMe ? _forestGreen : borderClr,
                                                    width: 1.5,
                                                  ),
                                                ),
                                                child: _rememberMe
                                                    ? const Icon(Icons.check_rounded, size: 14, color: Colors.white)
                                                    : null,
                                              ),
                                              const SizedBox(width: 8),
                                              Text(
                                                'Remember Me',
                                                style: TextStyle(
                                                  fontSize: 13,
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
                                          padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 4),
                                          minimumSize: Size.zero,
                                          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                        ),
                                        child: Text(
                                          'Forgot Password?',
                                          style: TextStyle(
                                            color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                                            fontWeight: FontWeight.w600,
                                            fontSize: 13,
                                            decoration: TextDecoration.underline,
                                            decorationColor: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 18),

                                  // Green Pill Log In Button
                                  SizedBox(
                                    height: 52,
                                    child: ElevatedButton(
                                      onPressed: (auth.isLoading || auth.isGoogleLoading) ? null : _handleLogin,
                                      style: ElevatedButton.styleFrom(
                                        backgroundColor: _forestGreen,
                                        foregroundColor: Colors.white,
                                        elevation: 3,
                                        shadowColor: _forestGreen.withOpacity(0.35),
                                        shape: RoundedRectangleBorder(
                                          borderRadius: BorderRadius.circular(28),
                                        ),
                                      ),
                                      child: auth.isLoading
                                          ? const SizedBox(
                                              width: 22,
                                              height: 22,
                                              child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2.5),
                                            )
                                          : const Row(
                                              mainAxisAlignment: MainAxisAlignment.center,
                                              children: [
                                                Icon(Icons.login_rounded, size: 20),
                                                SizedBox(width: 8),
                                                Text(
                                                  'Log In',
                                                  style: TextStyle(fontSize: 16.5, fontWeight: FontWeight.w700),
                                                ),
                                              ],
                                            ),
                                    ),
                                  ),
                                  const SizedBox(height: 16),

                                  // OR Divider + Continue with Google
                                  GoogleSignInSection(
                                    isLoading: auth.isGoogleLoading,
                                    onPressed: auth.isLoading ? null : _handleGoogleLogin,
                                  ),
                                  const SizedBox(height: 18),

                                  // Registration Prompt
                                  Row(
                                    mainAxisAlignment: MainAxisAlignment.center,
                                    children: [
                                      Text(
                                        "Don't have an account? ",
                                        style: TextStyle(fontSize: 13.5, color: textPrimary),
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
                                            fontSize: 13.5,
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
                          ),
                        ),
                      ),

                      // Trust Badges Row
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 18),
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
                            Container(width: 1, height: 28, color: borderClr),
                            Expanded(
                              child: _buildTrustItem(
                                icon: Icons.gpp_good_rounded,
                                label: 'Your Data\nis Safe',
                                textColor: textPrimary,
                                iconColor: _forestGreen,
                              ),
                            ),
                            Container(width: 1, height: 28, color: borderClr),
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

                      const Spacer(),
                      const SizedBox(height: 12),

                      // Rolling Green Hills Farm Footer Illustration
                      SizedBox(
                        height: 82,
                        width: double.infinity,
                        child: CustomPaint(painter: _FarmLandscapePainter()),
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

  Widget _buildTopBrandAndHero({
    required BuildContext context,
    required double screenWidth,
    required Color canvasBg,
    required bool isDark,
    required Color textPrimary,
  }) {
    return Container(
      color: canvasBg,
      child: Column(
        children: [
          // Top utility strip (Server Endpoint + Language Toggle) with prominent central logo below
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 4, 14, 0),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                IconButton(
                  icon: Icon(Icons.dns_outlined, size: 20, color: AppColors.textSecondaryOf(context)),
                  tooltip: 'Server Connection',
                  onPressed: _showServerConfigDialog,
                ),
                const LanguageToggle(),
              ],
            ),
          ),

          // Full Official Brand Logo Mark + Title + Tagline
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 24),
            child: Container(
              height: screenWidth < 360 ? 120 : 138,
              padding: const EdgeInsets.all(6),
              decoration: isDark
                  ? BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(18),
                    )
                  : null,
              child: Image.asset(
                'assets/images/indianagri_logo.jpg',
                fit: BoxFit.contain,
                errorBuilder: (_, __, ___) => const Center(
                  child: Icon(Icons.school, size: 60, color: _forestGreen),
                ),
              ),
            ),
          ),

          const SizedBox(height: 6),

          // Hero Welcome Banner ("Welcome Back!" left + Student holding books right)
          SizedBox(
            height: screenWidth < 360 ? 152 : 168,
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
                      stops: const [0.0, 0.42, 0.60, 1.0],
                      colors: [
                        canvasBg,
                        canvasBg.withOpacity(0.95),
                        canvasBg.withOpacity(isDark ? 0.45 : 0.25),
                        canvasBg.withOpacity(isDark ? 0.22 : 0.0),
                      ],
                    ),
                  ),
                ),
                Align(
                  alignment: Alignment.topCenter,
                  child: Container(
                    height: 28,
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
                  padding: const EdgeInsets.fromLTRB(20, 18, 16, 26),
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
                              fontSize: screenWidth < 360 ? 21 : 23.5,
                              fontWeight: FontWeight.w800,
                              color: isDark ? const Color(0xFF4ADE80) : _forestGreenDark,
                              letterSpacing: -0.4,
                              height: 1.15,
                            ),
                          ),
                          const SizedBox(height: 6),
                          Text(
                            'Sign in to continue\nyour learning journey',
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: 13.5,
                              fontWeight: FontWeight.w500,
                              color: textPrimary,
                              height: 1.32,
                            ),
                          ),
                          const SizedBox(height: 8),
                          SizedBox(
                            width: 118,
                            height: 8,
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
    bool obscureText = false,
    Widget? suffixWidget,
    String? Function(String?)? validator,
  }) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
      decoration: BoxDecoration(
        color: surfaceBg,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: borderClr, width: 1.2),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Icon(prefixIcon, color: _forestGreen, size: 22),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  label,
                  style: TextStyle(
                    fontSize: 11.5,
                    fontWeight: FontWeight.w600,
                    color: textSecondary,
                    height: 1.2,
                  ),
                ),
                const SizedBox(height: 2),
                TextFormField(
                  controller: controller,
                  obscureText: obscureText,
                  validator: validator,
                  style: TextStyle(
                    fontSize: 14,
                    color: textPrimary,
                    fontWeight: FontWeight.w500,
                    height: 1.3,
                  ),
                  decoration: InputDecoration(
                    hintText: hint,
                    hintStyle: TextStyle(
                      fontSize: 13.5,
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
                    contentPadding: const EdgeInsets.symmetric(vertical: 4),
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
        Icon(icon, size: 20, color: iconColor),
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
    final hill1 = Paint()..color = const Color(0xFFD1F2CE);
    final p1 = Path()
      ..moveTo(0, size.height * 0.55)
      ..quadraticBezierTo(size.width * 0.25, size.height * 0.12, size.width * 0.55, size.height * 0.45)
      ..quadraticBezierTo(size.width * 0.82, size.height * 0.72, size.width, size.height * 0.28)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(p1, hill1);

    // Mid emerald hill
    final hill2 = Paint()..color = const Color(0xFF7AD25A);
    final p2 = Path()
      ..moveTo(0, size.height * 0.38)
      ..quadraticBezierTo(size.width * 0.28, size.height * 0.08, size.width * 0.62, size.height * 0.42)
      ..quadraticBezierTo(size.width * 0.85, size.height * 0.62, size.width, size.height * 0.22)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(p2, hill2);

    // Foreground rich forest green hill
    final hill3 = Paint()..color = const Color(0xFF2B8E38);
    final p3 = Path()
      ..moveTo(0, size.height * 0.72)
      ..quadraticBezierTo(size.width * 0.35, size.height * 0.92, size.width * 0.68, size.height * 0.52)
      ..quadraticBezierTo(size.width * 0.88, size.height * 0.34, size.width, size.height * 0.48)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(p3, hill3);

    // Silhouettes (trees & simple tractor shape matching reference footer)
    final sil = Paint()..color = const Color(0xFF1A6828);
    canvas.drawCircle(Offset(size.width * 0.06, size.height * 0.42), 11, sil);
    canvas.drawRect(Rect.fromLTWH(size.width * 0.055, size.height * 0.48, 3, 14), sil);

    canvas.drawCircle(Offset(size.width * 0.93, size.height * 0.34), 12, sil);
    canvas.drawRect(Rect.fromLTWH(size.width * 0.925, size.height * 0.40, 3, 16), sil);

    // Stylized tiny tractor silhouette on left hill
    final tx = size.width * 0.18;
    final ty = size.height * 0.66;
    canvas.drawCircle(Offset(tx, ty), 9, sil);
    canvas.drawCircle(Offset(tx + 18, ty + 3), 5.5, sil);
    canvas.drawRect(Rect.fromLTWH(tx - 4, ty - 14, 11, 10), sil);
    canvas.drawRect(Rect.fromLTWH(tx + 5, ty - 9, 14, 8), sil);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}
