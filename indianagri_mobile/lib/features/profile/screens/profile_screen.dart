import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/api/api_client.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/services/app_update_service.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/display_mode_toggle.dart';
import '../../../core/widgets/language_toggle.dart';
import '../../auth/auth_provider.dart';
import '../../auth/screens/login_screen.dart';
import '../../courses/screens/my_doubts_screen.dart';
import '../../subscriptions/screens/subscription_plans_screen.dart';

class ProfileScreen extends StatefulWidget {
  final VoidCallback? onBackPressed;

  const ProfileScreen({super.key, this.onBackPressed});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  static const Color _creamCanvas = Color(0xFFFAF9F0);
  static const Color _cardBorder = Color(0xFFE7EAE0);
  String _whatsappNumber = '';

  @override
  void initState() {
    super.initState();
    _loadSupportInfo();
  }

  Future<void> _loadSupportInfo() async {
    final info = await AppUpdateService.checkForUpdate(forceRefresh: false);
    if (mounted && info != null && info.whatsappSupportNumber.isNotEmpty) {
      setState(() => _whatsappNumber = info.whatsappSupportNumber);
    }
  }

  Future<void> _openWhatsAppSupport(AuthProvider auth) async {
    if (_whatsappNumber.isEmpty) return;
    final user = auth.user;
    final name = (user?['display_name'] ?? user?['username'] ?? 'Student').toString().trim();
    final email = (user?['email'] ?? '').toString().trim();
    final uid = (user?['id'] ?? '').toString().trim();
    final msg = 'Hi IndianAgriExam Team! I am $name${uid.isNotEmpty ? ' (ID: #$uid)' : ''}${email.isNotEmpty ? ', email: $email' : ''}. I need help with ';
    final uri = Uri.parse('https://wa.me/$_whatsappNumber?text=${Uri.encodeComponent(msg)}');
    if (await canLaunchUrl(uri)) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }
  static const Color _dividerColor = Color(0xFFECEFE6);
  static const Color _forestGreen = Color(0xFF08783F);
  static const Color _forestGreenDark = Color(0xFF055A2E);

  Future<void> _refreshProfileAndSubscriptions() async {
    if (!mounted) return;
    ApiClient.clearCache();
    await Provider.of<AuthProvider>(context, listen: false).checkInitialAuth();
  }

  Future<void> _openSubscriptionPlans() async {
    final purchased = await Navigator.push<bool>(
      context,
      MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()),
    );
    if (purchased == true && mounted) {
      await _refreshProfileAndSubscriptions();
    }
  }

  void _showPrivacyAndIntegritySheet(BuildContext context, bool isDark) {
    final surfaceBg = isDark ? AppColors.surfaceOf(context) : Colors.white;
    final textPrimary = AppColors.textPrimaryOf(context);
    final textSecondary = AppColors.textSecondaryOf(context);

    showModalBottomSheet<void>(
      context: context,
      backgroundColor: surfaceBg,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 22),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(Icons.security_rounded, color: _forestGreen, size: 22),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      'Privacy & Academic Integrity',
                      style: TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w700,
                        color: textPrimary,
                      ),
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close_rounded, size: 20),
                    onPressed: () => Navigator.pop(ctx),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Text(
                '• Fair Exam Conduct: Mock tests and practice records are tracked strictly for your personal preparation and leaderboard integrity.\n'
                '• Device Access Policy: Active Single Device or Two Devices memberships remain locked to your registered device tier.\n'
                '• Account Privacy: Your email, attempt history, and payment records are encrypted over HTTPS.',
                style: TextStyle(fontSize: 13.5, height: 1.5, color: textSecondary),
              ),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: OutlinedButton.icon(
                  onPressed: () async {
                    Navigator.pop(ctx);
                    final uri = Uri.parse('https://indianagriexam.com/privacy-policy/');
                    await launchUrl(uri, mode: LaunchMode.externalApplication);
                  },
                  icon: const Icon(Icons.open_in_new_rounded, size: 17, color: _forestGreen),
                  label: const Text(
                    'View Full Privacy Policy',
                    style: TextStyle(color: _forestGreen, fontWeight: FontWeight.w600),
                  ),
                  style: OutlinedButton.styleFrom(
                    side: const BorderSide(color: _forestGreen),
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final auth = Provider.of<AuthProvider>(context);
    final user = auth.user;
    final subscriptions = auth.subscriptions;

    final isDark = AppColors.isDark(context);
    final isStudy = AppColors.isStudy(context);
    final bgColor = isDark
        ? AppColors.canvasOf(context)
        : (isStudy ? AppColors.backgroundStudy : _creamCanvas);
    final surfaceBg = isDark ? AppColors.surfaceOf(context) : Colors.white;
    final borderClr = isDark ? AppColors.borderOf(context) : _cardBorder;
    final textPrimary = isDark ? AppColors.textPrimaryOf(context) : const Color(0xFF1E293B);
    final textSecondary = isDark ? AppColors.textSecondaryOf(context) : const Color(0xFF64748B);

    final displayName = (user?['display_name']?.toString().trim().isNotEmpty == true)
        ? user!['display_name'].toString().trim()
        : ((user?['username']?.toString().trim().isNotEmpty == true)
            ? user!['username'].toString().trim()
            : 'Candidate');
    final email = (user?['email'] ?? '').toString().trim();
    final username = (user?['username'] ?? '').toString().trim();
    final avatarUrl = (user?['avatar'] ?? '').toString().trim();

    return Scaffold(
      backgroundColor: bgColor,
      appBar: AppBar(
        backgroundColor: bgColor,
        foregroundColor: textPrimary,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0,
        leading: IconButton(
          icon: Icon(
            Icons.arrow_back_rounded,
            color: isDark ? textPrimary : _forestGreenDark,
            size: 24,
          ),
          onPressed: () {
            if (Navigator.canPop(context)) {
              Navigator.pop(context);
            } else {
              widget.onBackPressed?.call();
            }
          },
        ),
        title: Text(
          'Student Profile',
          style: TextStyle(
            fontSize: 20,
            fontWeight: FontWeight.w600,
            color: textPrimary,
            letterSpacing: -0.2,
          ),
        ),
        actions: const [
          Padding(
            padding: EdgeInsets.only(right: 14.0),
            child: Center(child: LanguageToggle()),
          ),
        ],
      ),
      body: RefreshIndicator(
        color: _forestGreen,
        onRefresh: _refreshProfileAndSubscriptions,
        child: SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // 1. Live Student Profile Card
              _buildCard(
                surfaceBg: surfaceBg,
                borderClr: borderClr,
                isDark: isDark,
                padding: const EdgeInsets.all(18),
                child: Row(
                  children: [
                    Container(
                      width: 72,
                      height: 72,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: isDark ? const Color(0xFF143322) : const Color(0xFFD9EFE1),
                      ),
                      clipBehavior: Clip.antiAlias,
                      child: (avatarUrl.isNotEmpty && !avatarUrl.contains('d=mm'))
                          ? Image.network(
                              avatarUrl,
                              fit: BoxFit.cover,
                              errorBuilder: (_, __, ___) => const Icon(
                                Icons.person_rounded,
                                size: 42,
                                color: _forestGreen,
                              ),
                            )
                          : const Icon(
                              Icons.person_rounded,
                              size: 42,
                              color: _forestGreen,
                            ),
                    ),
                    const SizedBox(width: 16),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            displayName,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 19,
                              color: textPrimary,
                              letterSpacing: -0.2,
                            ),
                          ),
                          if (email.isNotEmpty) ...[
                            const SizedBox(height: 3),
                            Text(
                              email,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontSize: 14,
                                color: textSecondary,
                              ),
                            ),
                          ],
                          if (username.isNotEmpty) ...[
                            const SizedBox(height: 3),
                            Text(
                              '@$username',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontSize: 13.5,
                                fontWeight: FontWeight.w600,
                                color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 20),

              // 2. Active Subscriptions & Entitlements
              Text(
                'Active Subscriptions & Entitlements',
                style: TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 16.5,
                  color: textPrimary,
                ),
              ),
              const SizedBox(height: 10),

              if (subscriptions.isEmpty) ...[
                _buildCard(
                  surfaceBg: surfaceBg,
                  borderClr: borderClr,
                  isDark: isDark,
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    children: [
                      const Icon(Icons.lock_outline_rounded, size: 36, color: AppColors.warningAmber),
                      const SizedBox(height: 8),
                      Text(
                        'No Active Subscriptions',
                        style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: textPrimary),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Subscribe to unlock premium mock test series, PYQs, courses and practice sets.',
                        textAlign: TextAlign.center,
                        style: TextStyle(fontSize: 12.5, color: textSecondary, height: 1.4),
                      ),
                      const SizedBox(height: 14),
                      AppButton(
                        label: 'Explore Membership Plans',
                        icon: Icons.star_outline_rounded,
                        onPressed: _openSubscriptionPlans,
                      ),
                    ],
                  ),
                ),
              ] else ...[
                ...subscriptions.map((sub) {
                  final planName = (sub is Map && sub['plan_name'] != null && sub['plan_name'].toString().trim().isNotEmpty)
                      ? sub['plan_name'].toString().trim()
                      : 'Active Membership';
                  final expiry = (sub is Map && sub['expiry_date'] != null && sub['expiry_date'].toString().trim().isNotEmpty)
                      ? sub['expiry_date'].toString().trim()
                      : 'Active';

                  return Container(
                    margin: const EdgeInsets.only(bottom: 12),
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
                    decoration: BoxDecoration(
                      color: isDark ? const Color(0xFF102A1D) : const Color(0xFFE7F6EE),
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(
                        color: isDark ? const Color(0xFF1E5E3E) : const Color(0xFF9DD9B6),
                        width: 1.2,
                      ),
                    ),
                    child: Row(
                      children: [
                        const Icon(
                          Icons.verified_rounded,
                          color: _forestGreen,
                          size: 26,
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                planName,
                                style: TextStyle(
                                  fontWeight: FontWeight.w700,
                                  fontSize: 15.5,
                                  color: textPrimary,
                                ),
                              ),
                              const SizedBox(height: 3),
                              Text(
                                'Valid until: $expiry',
                                style: TextStyle(
                                  fontSize: 12.5,
                                  color: textSecondary,
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  );
                }),
                SizedBox(
                  height: 48,
                  child: OutlinedButton.icon(
                    onPressed: _openSubscriptionPlans,
                    icon: Icon(
                      Icons.vertical_align_top_rounded,
                      size: 19,
                      color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                    ),
                    label: Text(
                      'Upgrade or Renew Plan',
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                        color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                      ),
                    ),
                    style: OutlinedButton.styleFrom(
                      backgroundColor: surfaceBg,
                      side: BorderSide(
                        color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                        width: 1.4,
                      ),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(14),
                      ),
                    ),
                  ),
                ),
              ],
              const SizedBox(height: 22),

              // 3. App Settings Section
              Text(
                'App Settings',
                style: TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 16.5,
                  color: textPrimary,
                ),
              ),
              const SizedBox(height: 10),

              _buildCard(
                surfaceBg: surfaceBg,
                borderClr: borderClr,
                isDark: isDark,
                padding: EdgeInsets.zero,
                child: Column(
                  children: [
                    // Display Mode Selector (Study / Light / Dark persisted)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 16, 16, 16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(Icons.contrast_rounded, color: _forestGreen, size: 22),
                              const SizedBox(width: 14),
                              Text(
                                'Display Mode',
                                style: TextStyle(
                                  fontSize: 15.5,
                                  fontWeight: FontWeight.w600,
                                  color: textPrimary,
                                ),
                              ),
                              const Spacer(),
                              Text(
                                'Study • Light • Dark',
                                style: TextStyle(fontSize: 12, color: textSecondary),
                              ),
                            ],
                          ),
                          const SizedBox(height: 12),
                          const DisplayModeToggle(compact: false),
                        ],
                      ),
                    ),
                    Divider(height: 1, color: isDark ? borderClr : _dividerColor),

                    // Language Toggle Row
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                      child: Row(
                        children: [
                          const Icon(Icons.translate_rounded, color: _forestGreen, size: 22),
                          const SizedBox(width: 14),
                          Expanded(
                            child: Text(
                              'Language\n(English / हिन्दी)',
                              style: TextStyle(
                                fontSize: 15,
                                fontWeight: FontWeight.w500,
                                color: textPrimary,
                                height: 1.3,
                              ),
                            ),
                          ),
                          const LanguageToggle(),
                        ],
                      ),
                    ),
                    Divider(height: 1, color: isDark ? borderClr : _dividerColor),

                    // App Updates & Release Notes Row
                    InkWell(
                      onTap: () {
                        AppUpdateService.showUpdateDialog(context, forceShow: true);
                      },
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                        child: Row(
                          children: [
                            Container(
                              width: 24,
                              height: 24,
                              decoration: BoxDecoration(
                                borderRadius: BorderRadius.circular(6),
                                border: Border.all(color: _forestGreen, width: 1.6),
                              ),
                              child: const Icon(
                                Icons.arrow_downward_rounded,
                                color: _forestGreen,
                                size: 15,
                              ),
                            ),
                            const SizedBox(width: 14),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    'App Updates & Release Notes',
                                    style: TextStyle(
                                      fontSize: 15,
                                      fontWeight: FontWeight.w500,
                                      color: textPrimary,
                                      height: 1.25,
                                    ),
                                  ),
                                  const SizedBox(height: 3),
                                  Text(
                                    'v${AppUpdateService.currentAppVersion} • Tap to check for latest updates',
                                    style: TextStyle(
                                      fontSize: 12,
                                      color: textSecondary,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(width: 10),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
                              decoration: BoxDecoration(
                                color: isDark ? const Color(0xFF143322) : const Color(0xFFE7F5EC),
                                borderRadius: BorderRadius.circular(14),
                              ),
                              child: Text(
                                'Check',
                                style: TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w700,
                                  color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    Divider(height: 1, color: isDark ? borderClr : _dividerColor),

                    // Privacy & Academic Integrity Row
                    InkWell(
                      borderRadius: const BorderRadius.vertical(bottom: Radius.circular(18)),
                      onTap: () => _showPrivacyAndIntegritySheet(context, isDark),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
                        child: Row(
                          children: [
                            Icon(Icons.security_rounded, color: textSecondary, size: 22),
                            const SizedBox(width: 14),
                            Expanded(
                              child: Text(
                                'Privacy & Academic Integrity',
                                style: TextStyle(
                                  fontSize: 15,
                                  fontWeight: FontWeight.w500,
                                  color: textPrimary,
                                ),
                              ),
                            ),
                            Icon(Icons.chevron_right_rounded, color: textSecondary, size: 22),
                          ],
                        ),
                      ),
                    ),
                    Divider(height: 1, color: isDark ? borderClr : _dividerColor),
                    InkWell(
                      onTap: () => Navigator.push(
                        context,
                        MaterialPageRoute(builder: (_) => const MyDoubtsScreen()),
                      ),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                        child: Row(
                          children: [
                            const Icon(Icons.question_answer_outlined, color: AppColors.primary, size: 21),
                            const SizedBox(width: 14),
                            Expanded(
                              child: Text(
                                'My Doubts & Reports',
                                style: TextStyle(
                                  fontSize: 15,
                                  fontWeight: FontWeight.w500,
                                  color: textPrimary,
                                ),
                              ),
                            ),
                            Icon(Icons.chevron_right_rounded, color: textSecondary, size: 22),
                          ],
                        ),
                      ),
                    ),
                    if (_whatsappNumber.isNotEmpty) ...[
                      Divider(height: 1, color: isDark ? borderClr : _dividerColor),
                      InkWell(
                        onTap: () => _openWhatsAppSupport(auth),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                          child: Row(
                            children: [
                              const Icon(Icons.support_agent_rounded, color: Color(0xFF16A34A), size: 21),
                              const SizedBox(width: 14),
                              Expanded(
                                child: Text(
                                  'Chat on WhatsApp',
                                  style: TextStyle(
                                    fontSize: 15,
                                    fontWeight: FontWeight.w600,
                                    color: isDark ? const Color(0xFF4ADE80) : const Color(0xFF15803D),
                                  ),
                                ),
                              ),
                              Icon(Icons.open_in_new_rounded, color: textSecondary, size: 18),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: 20),

              // 4. Outlined Red Log Out Button
              SizedBox(
                height: 48,
                child: OutlinedButton.icon(
                  onPressed: () async {
                    await auth.logout();
                    if (context.mounted) {
                      Navigator.pushAndRemoveUntil(
                        context,
                        MaterialPageRoute(builder: (_) => const LoginScreen()),
                        (route) => false,
                      );
                    }
                  },
                  icon: const Icon(Icons.logout_rounded, color: AppColors.incorrectRed, size: 20),
                  label: const Text(
                    'Log Out',
                    style: TextStyle(
                      color: AppColors.incorrectRed,
                      fontSize: 15.5,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  style: OutlinedButton.styleFrom(
                    backgroundColor: surfaceBg,
                    side: const BorderSide(color: AppColors.incorrectRed, width: 1.4),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(14),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildCard({
    required Color surfaceBg,
    required Color borderClr,
    required bool isDark,
    required EdgeInsetsGeometry padding,
    required Widget child,
  }) {
    return Container(
      padding: padding,
      decoration: BoxDecoration(
        color: surfaceBg,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: borderClr, width: 1.1),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(isDark ? 0.22 : 0.035),
            blurRadius: 12,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: child,
    );
  }
}
