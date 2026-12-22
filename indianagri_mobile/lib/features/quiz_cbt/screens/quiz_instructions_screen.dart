import 'package:flutter/material.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/utils/citation_cleaner.dart';
import '../../../core/utils/safe_parse.dart';
import '../../../core/widgets/state_views.dart';
import '../../subscriptions/screens/subscription_plans_screen.dart';
import 'cbt_exam_screen.dart';

class QuizInstructionsScreen extends StatefulWidget {
  final int quizId;

  const QuizInstructionsScreen({super.key, required this.quizId});

  @override
  State<QuizInstructionsScreen> createState() => _QuizInstructionsScreenState();
}

class _QuizInstructionsScreenState extends State<QuizInstructionsScreen> {
  static const Color _creamCanvas = Color(0xFFFAF9F0);
  static const Color _cardBorder = Color(0xFFE7EAE0);
  static const Color _dividerColor = Color(0xFFECEFE6);
  static const Color _forestGreen = Color(0xFF08783F);
  static const Color _forestGreenDark = Color(0xFF045A2D);
  static const Color _headingInk = Color(0xFF09321C);

  bool _isLoading = true;
  String? _errorMessage;
  Map<String, dynamic>? _quiz;
  Map<String, dynamic>? _entitlement;
  List<dynamic> _sampleQuestions = [];
  bool _hasAgreed = false;
  bool _showQuestionsPreview = false;
  bool _showConductDetails = false;

  @override
  void initState() {
    super.initState();
    _fetchInstructions();
  }

  Future<void> _fetchInstructions() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final res = await ApiClient.get(ApiEndpoints.quizInstructions(widget.quizId));
      if (res is Map<String, dynamic>) {
        var sampleQs = (res['sample_questions'] as List<dynamic>?) ?? [];
        if (sampleQs.isEmpty && res['questions'] is List) {
          sampleQs = res['questions'];
        }
        if (sampleQs.isEmpty) {
          try {
            final qRes = await ApiClient.get(ApiEndpoints.quizQuestions(widget.quizId));
            if (qRes is Map<String, dynamic> && qRes['questions'] is List) {
              sampleQs = qRes['questions'];
            }
          } catch (_) {}
        }

        setState(() {
          _quiz = res['quiz'] != null && res['quiz'] is Map
              ? Map<String, dynamic>.from(res['quiz'] as Map)
              : null;
          _entitlement = res['entitlement'] != null && res['entitlement'] is Map
              ? Map<String, dynamic>.from(res['entitlement'] as Map)
              : null;
          _sampleQuestions = sampleQs
              .where((e) => e is Map)
              .map((e) => CitationCleaner.cleanQuestionMap(Map<String, dynamic>.from(e as Map)))
              .toList();
          _isLoading = false;
        });
        return;
      }
      setState(() {
        _errorMessage = 'Could not load examination details.';
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _errorMessage = e.toString();
        _isLoading = false;
      });
    }
  }

  String _formatMark(double val) {
    return val.toStringAsFixed(val % 1 == 0 ? 1 : 2);
  }

  @override
  Widget build(BuildContext context) {
    final isDark = AppColors.isDark(context);
    final bgColor = isDark ? AppColors.canvasOf(context) : _creamCanvas;
    final appBarFg = isDark ? AppColors.textPrimaryOf(context) : _headingInk;

    return Scaffold(
      backgroundColor: bgColor,
      appBar: AppBar(
        backgroundColor: bgColor,
        foregroundColor: appBarFg,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back_rounded, size: 24),
          onPressed: () => Navigator.maybePop(context),
        ),
        title: Text(
          'Examination Instructions',
          style: TextStyle(
            fontWeight: FontWeight.w700,
            fontSize: 19.5,
            color: appBarFg,
            letterSpacing: -0.2,
          ),
        ),
      ),
      body: _buildBody(context, isDark, bgColor),
    );
  }

  Widget _buildBody(BuildContext context, bool isDark, Color bgColor) {
    if (_isLoading) {
      return const LoadingView(message: 'Loading examination instructions...');
    }

    if (_errorMessage != null) {
      return ErrorStateView(
        message: _errorMessage!,
        onRetry: _fetchInstructions,
      );
    }

    final q = _quiz ?? <String, dynamic>{};
    final title = (q['title'] ?? 'Examination').toString();
    final totalQ = SafeParse.toInt(q['total_questions'], 50);
    final totalMarks = SafeParse.toDouble(q['total_marks'], totalQ * 1.0);
    final duration = SafeParse.toInt(q['duration_minutes'], 0);
    final correctMarks = SafeParse.toDouble(q['correct_marks'], 1.0);
    final negMarks = SafeParse.toDouble(q['negative_marks'], 0.25);
    final rawInstructions = q['instructions']?.toString().trim() ?? '';
    final instructions = rawInstructions.isNotEmpty
        ? rawInstructions
        : '1. Attempt all questions with precision.\n'
            '2. In CBT mode, navigate using the bottom bar or Question Palette.\n'
            '3. Switching tabs or closing the exam window may trigger an integrity alert.\n'
            '4. The timer will automatically submit your attempt once duration expires.';
    final isAllowed = _entitlement?['allowed'] == true;
    final reason = (_entitlement?['reason'] ??
            'An active subscription is required to unlock the full examination.')
        .toString();

    final surfaceBg = isDark ? AppColors.surfaceOf(context) : Colors.white;
    final borderClr = isDark ? AppColors.borderOf(context) : _cardBorder;
    final textPrimary = isDark ? AppColors.textPrimaryOf(context) : const Color(0xFF111827);
    final textSecondary = isDark ? AppColors.textSecondaryOf(context) : const Color(0xFF6B7280);

    final durationBadge = duration > 0 ? '$duration Minutes' : 'Practice Drill';
    final durationDetail = duration > 0 ? '$duration Minutes' : 'Untimed Practice Drill';
    final maxMarksStr = _formatMark(totalMarks);

    return SafeArea(
      child: Column(
        children: [
          Expanded(
            child: SingleChildScrollView(
              physics: const ClampingScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // 1. Hero Green Banner Card
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 20),
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(18),
                      gradient: const LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: [Color(0xFF0A8B48), _forestGreenDark],
                      ),
                      boxShadow: [
                        BoxShadow(
                          color: _forestGreen.withOpacity(0.22),
                          blurRadius: 16,
                          offset: const Offset(0, 6),
                        ),
                      ],
                    ),
                    child: Column(
                      children: [
                        Text(
                          title,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            fontSize: 21,
                            fontWeight: FontWeight.w700,
                            color: Colors.white,
                            height: 1.25,
                            letterSpacing: -0.3,
                          ),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          '$totalQ Questions • $durationBadge • Max Marks: $maxMarksStr',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 13.5,
                            fontWeight: FontWeight.w500,
                            color: Colors.white.withOpacity(0.92),
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 14),

                  // 2. Test Metadata Summary Card
                  _buildRoundedCard(
                    surfaceBg: surfaceBg,
                    borderClr: borderClr,
                    isDark: isDark,
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    child: Column(
                      children: [
                        _buildDetailRow(
                          'Total Questions',
                          '$totalQ Multiple Choice Questions\n(MCQs)',
                          textPrimary,
                          textSecondary,
                        ),
                        Divider(height: 1, color: isDark ? borderClr : _dividerColor),
                        _buildDetailRow(
                          'Maximum Marks',
                          '$maxMarksStr Marks',
                          textPrimary,
                          textSecondary,
                        ),
                        Divider(height: 1, color: isDark ? borderClr : _dividerColor),
                        _buildDetailRow(
                          'Examination Duration',
                          durationDetail,
                          textPrimary,
                          textSecondary,
                        ),
                        Divider(height: 1, color: isDark ? borderClr : _dividerColor),
                        _buildDetailRow(
                          'Marking Scheme',
                          '+${_formatMark(correctMarks)} for Correct • -${_formatMark(negMarks)} for\nIncorrect',
                          textPrimary,
                          textSecondary,
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),

                  // 3. Expandable Preview Syllabus & Sample Questions Card
                  _buildRoundedCard(
                    surfaceBg: surfaceBg,
                    borderClr: borderClr,
                    isDark: isDark,
                    padding: EdgeInsets.zero,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        InkWell(
                          borderRadius: BorderRadius.circular(18),
                          onTap: () {
                            setState(() {
                              _showQuestionsPreview = !_showQuestionsPreview;
                            });
                          },
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
                            child: Row(
                              children: [
                                Container(
                                  width: 34,
                                  height: 34,
                                  decoration: BoxDecoration(
                                    color: isDark ? const Color(0xFF143322) : const Color(0xFFECF7F0),
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: const Icon(
                                    Icons.quiz_rounded,
                                    color: _forestGreen,
                                    size: 20,
                                  ),
                                ),
                                const SizedBox(width: 14),
                                Expanded(
                                  child: Text(
                                    'Preview Syllabus & Sample Questions',
                                    style: TextStyle(
                                      fontSize: 15,
                                      fontWeight: FontWeight.w600,
                                      color: textPrimary,
                                      height: 1.28,
                                    ),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Icon(
                                  _showQuestionsPreview
                                      ? Icons.keyboard_arrow_up_rounded
                                      : Icons.keyboard_arrow_down_rounded,
                                  color: textSecondary,
                                  size: 24,
                                ),
                              ],
                            ),
                          ),
                        ),
                        if (_showQuestionsPreview) ...[
                          Divider(height: 1, color: isDark ? borderClr : _dividerColor),
                          Padding(
                            padding: const EdgeInsets.all(16),
                            child: _sampleQuestions.isEmpty
                                ? Text(
                                    'This assessment contains $totalQ curated agricultural MCQs (${durationDetail.toLowerCase()}). Full questions unlock inside the examination hall.',
                                    style: TextStyle(
                                      fontSize: 13.5,
                                      height: 1.45,
                                      color: textSecondary,
                                    ),
                                  )
                                : Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: _sampleQuestions.map((sq) {
                                      final sIndex = sq['index'] ?? 1;
                                      final sText = CitationCleaner.clean(
                                        sq['question_text'] ?? sq['question'] ?? sq['text'] ?? '',
                                      );
                                      final sSub = (sq['subject_name'] ?? '').toString();

                                      return Padding(
                                        padding: const EdgeInsets.only(bottom: 12),
                                        child: Row(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Container(
                                              width: 24,
                                              height: 24,
                                              decoration: BoxDecoration(
                                                color: isDark
                                                    ? const Color(0xFF143322)
                                                    : const Color(0xFFE7F5EC),
                                                shape: BoxShape.circle,
                                              ),
                                              child: Center(
                                                child: Text(
                                                  '$sIndex',
                                                  style: const TextStyle(
                                                    fontSize: 11.5,
                                                    fontWeight: FontWeight.w700,
                                                    color: _forestGreen,
                                                  ),
                                                ),
                                              ),
                                            ),
                                            const SizedBox(width: 10),
                                            Expanded(
                                              child: Column(
                                                crossAxisAlignment: CrossAxisAlignment.start,
                                                children: [
                                                  Text(
                                                    sText,
                                                    style: TextStyle(
                                                      fontSize: 13.5,
                                                      fontWeight: FontWeight.w500,
                                                      color: textPrimary,
                                                      height: 1.38,
                                                    ),
                                                  ),
                                                  if (sSub.isNotEmpty) ...[
                                                    const SizedBox(height: 3),
                                                    Text(
                                                      sSub,
                                                      style: TextStyle(
                                                        fontSize: 11.5,
                                                        fontWeight: FontWeight.w600,
                                                        color: _forestGreen.withOpacity(0.85),
                                                      ),
                                                    ),
                                                  ],
                                                ],
                                              ),
                                            ),
                                          ],
                                        ),
                                      );
                                    }).toList(),
                                  ),
                          ),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),

                  // 4. Expandable Code of Conduct & Instructions Card
                  _buildRoundedCard(
                    surfaceBg: surfaceBg,
                    borderClr: borderClr,
                    isDark: isDark,
                    padding: EdgeInsets.zero,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        InkWell(
                          borderRadius: BorderRadius.circular(18),
                          onTap: () {
                            setState(() {
                              _showConductDetails = !_showConductDetails;
                            });
                          },
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
                            child: Row(
                              children: [
                                Container(
                                  width: 34,
                                  height: 34,
                                  decoration: BoxDecoration(
                                    color: isDark ? const Color(0xFF143322) : const Color(0xFFECF7F0),
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: const Icon(
                                    Icons.verified_user_rounded,
                                    color: _forestGreen,
                                    size: 20,
                                  ),
                                ),
                                const SizedBox(width: 14),
                                Expanded(
                                  child: Text(
                                    'Code of Conduct & Instructions',
                                    style: TextStyle(
                                      fontSize: 15,
                                      fontWeight: FontWeight.w600,
                                      color: textPrimary,
                                    ),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Icon(
                                  _showConductDetails
                                      ? Icons.keyboard_arrow_down_rounded
                                      : Icons.chevron_right_rounded,
                                  color: textSecondary,
                                  size: 24,
                                ),
                              ],
                            ),
                          ),
                        ),
                        if (_showConductDetails) ...[
                          Divider(height: 1, color: isDark ? borderClr : _dividerColor),
                          Padding(
                            padding: const EdgeInsets.all(16),
                            child: Text(
                              instructions,
                              style: TextStyle(
                                fontSize: 13.5,
                                height: 1.55,
                                color: textSecondary,
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),

                  // 5. Paywall Notice Card (shown when subscription is required)
                  if (!isAllowed) ...[
                    Container(
                      padding: const EdgeInsets.all(16),
                      decoration: BoxDecoration(
                        color: isDark ? const Color(0xFF2D2312) : AppColors.warningAmberBg,
                        borderRadius: BorderRadius.circular(18),
                        border: Border.all(
                          color: AppColors.warningAmber.withOpacity(0.45),
                        ),
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Row(
                            children: [
                              Icon(Icons.lock_outline_rounded, color: AppColors.warningAmber, size: 20),
                              SizedBox(width: 8),
                              Text(
                                'Full Examination Locked',
                                style: TextStyle(
                                  fontWeight: FontWeight.w700,
                                  fontSize: 14.5,
                                  color: AppColors.warningAmber,
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          Text(
                            reason,
                            style: TextStyle(fontSize: 13, height: 1.45, color: textPrimary),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 12),
                  ],

                  // 6. Mandatory Agreement Checkbox Card
                  if (isAllowed)
                    _buildRoundedCard(
                      surfaceBg: surfaceBg,
                      borderClr: _hasAgreed ? _forestGreen.withOpacity(0.55) : borderClr,
                      isDark: isDark,
                      padding: EdgeInsets.zero,
                      child: InkWell(
                        borderRadius: BorderRadius.circular(18),
                        onTap: () {
                          setState(() {
                            _hasAgreed = !_hasAgreed;
                          });
                        },
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.center,
                            children: [
                              AnimatedContainer(
                                duration: const Duration(milliseconds: 160),
                                width: 24,
                                height: 24,
                                decoration: BoxDecoration(
                                  color: _hasAgreed ? _forestGreen : Colors.transparent,
                                  borderRadius: BorderRadius.circular(6),
                                  border: Border.all(
                                    color: _hasAgreed
                                        ? _forestGreen
                                        : (isDark ? Colors.white54 : const Color(0xFF334155)),
                                    width: 1.8,
                                  ),
                                ),
                                child: _hasAgreed
                                    ? const Icon(Icons.check_rounded, size: 17, color: Colors.white)
                                    : null,
                              ),
                              const SizedBox(width: 14),
                              Expanded(
                                child: Text(
                                  'I have read and understood all the examination instructions and agree to adhere to the code of conduct.',
                                  style: TextStyle(
                                    fontSize: 13.5,
                                    fontWeight: FontWeight.w500,
                                    color: textPrimary,
                                    height: 1.42,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),

          // 7. Bottom Primary Action Button Area
          Container(
            color: bgColor,
            padding: const EdgeInsets.fromLTRB(22, 6, 22, 18),
            child: isAllowed
                ? _buildEnterHallButton()
                : SizedBox(
                    width: double.infinity,
                    height: 54,
                    child: ElevatedButton.icon(
                      onPressed: () async {
                        final unlocked = await Navigator.push<bool>(
                          context,
                          MaterialPageRoute(
                            builder: (_) => const SubscriptionPlansScreen(),
                          ),
                        );
                        if (unlocked == true && mounted) {
                          _fetchInstructions();
                        }
                      },
                      icon: const Icon(Icons.lock_open_rounded, size: 20, color: Colors.white),
                      label: const Text(
                        'Subscribe to Unlock',
                        style: TextStyle(
                          fontSize: 15.5,
                          fontWeight: FontWeight.w700,
                          color: Colors.white,
                        ),
                      ),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: _forestGreen,
                        foregroundColor: Colors.white,
                        elevation: 2,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(16),
                        ),
                      ),
                    ),
                  ),
          ),
        ],
      ),
    );
  }

  Widget _buildEnterHallButton() {
    final enabled = _hasAgreed;
    return AnimatedContainer(
      duration: const Duration(milliseconds: 180),
      width: double.infinity,
      height: 54,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(16),
        gradient: enabled
            ? const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [Color(0xFF0A8B48), _forestGreenDark],
              )
            : null,
        color: enabled ? null : const Color(0xFFE3E5E8),
        boxShadow: enabled
            ? [
                BoxShadow(
                  color: _forestGreen.withOpacity(0.28),
                  blurRadius: 12,
                  offset: const Offset(0, 5),
                ),
              ]
            : null,
      ),
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          borderRadius: BorderRadius.circular(16),
          onTap: enabled
              ? () {
                  Navigator.pushReplacement(
                    context,
                    MaterialPageRoute(
                      builder: (_) => CbtExamScreen(quizId: widget.quizId),
                    ),
                  );
                }
              : null,
          child: Center(
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(
                  Icons.play_arrow_rounded,
                  size: 22,
                  color: enabled ? Colors.white : const Color(0xFF8C929C),
                ),
                const SizedBox(width: 8),
                Text(
                  'Enter CBT Examination Hall',
                  style: TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.w700,
                    color: enabled ? Colors.white : const Color(0xFF8C929C),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildRoundedCard({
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

  Widget _buildDetailRow(
    String label,
    String value,
    Color textPrimary,
    Color textSecondary,
  ) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 13),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Text(
            label,
            style: TextStyle(
              color: textSecondary,
              fontSize: 14,
              fontWeight: FontWeight.w500,
            ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Text(
              value,
              textAlign: TextAlign.right,
              style: TextStyle(
                color: textPrimary,
                fontWeight: FontWeight.w700,
                fontSize: 14,
                height: 1.32,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
