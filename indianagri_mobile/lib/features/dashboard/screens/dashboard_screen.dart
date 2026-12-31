import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_styles.dart';
import '../../../core/models/app_update_info.dart';
import '../../../core/services/app_update_service.dart';
import '../../../core/storage/offline_course_store.dart';
import '../../../core/utils/safe_parse.dart';
import '../../../core/widgets/display_mode_toggle.dart';
import '../../../core/widgets/language_toggle.dart';
import '../../../core/widgets/state_views.dart';
import '../../auth/auth_provider.dart';
import '../../auth/screens/login_screen.dart';
import '../../courses/screens/courses_screen.dart';
import '../../courses/screens/quick_charts_screen.dart';
import '../../examinations/screens/examinations_screen.dart';
import '../../learning/screens/bookmarks_screen.dart';
import '../../learning/screens/custom_practice_screen.dart';
import '../../learning/screens/leaderboard_screen.dart';
import '../../learning/screens/study_streaks_screen.dart';
import '../../learning/screens/wrong_notebook_screen.dart';
import '../../mock_tests/screens/mock_tests_screen.dart';
import '../../practice_sets/screens/practice_sets_screen.dart';
import '../../profile/screens/profile_screen.dart';
import '../../pyq/screens/pyq_screen.dart';
import '../../quiz_cbt/screens/cbt_exam_screen.dart';
import '../../quiz_cbt/screens/quiz_instructions_screen.dart';
import '../../subscriptions/screens/subscription_plans_screen.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key});

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> with WidgetsBindingObserver {
  static const Color _forestGreen = Color(0xFF08783F);
  static const Color _forestGreenDark = Color(0xFF065E31);
  static const Color _softMintBg = Color(0xFFEAF7EF);
  static const Color _softMintBorder = Color(0xFFC8E8D4);
  static const Color _cardBorder = Color(0xFFE6ECE8);

  int _currentNavIndex = 0;
  final Set<int> _visitedTabs = {0};
  DateTime? _lastDashboardFetch;
  DateTime? _lastSubscriptionsFetch;
  static const Duration _autoRefreshCooldown = Duration(seconds: 20);
  bool _isLoading = true;
  String? _errorMessage;
  Map<String, dynamic>? _summary;
  List<Map<String, dynamic>> _liveSubscriptions = [];
  AppUpdateInfo? _appUpdateInfo;
  Map<String, dynamic>? _lastReadChapter;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _fetchDashboardSummary();
    _fetchLiveSubscriptions();
    _loadLastReadChapter();
    _checkForAppUpdates(forceRefresh: true);
  }

  Future<void> _loadLastReadChapter() async {
    final last = await OfflineCourseStore.getLastReadChapter();
    if (mounted) {
      setState(() => _lastReadChapter = last);
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && mounted && _currentNavIndex == 0) {
      _refreshIfStale(forceDashboard: true);
      _loadLastReadChapter();
    }
  }

  void _refreshIfStale({bool forceDashboard = false, bool forceSubscriptions = false}) {
    final now = DateTime.now();
    if (forceDashboard &&
        (_lastDashboardFetch == null || now.difference(_lastDashboardFetch!) > _autoRefreshCooldown)) {
      _fetchDashboardSummary(forceRefresh: true);
    }
    if (forceSubscriptions &&
        (_lastSubscriptionsFetch == null || now.difference(_lastSubscriptionsFetch!) > _autoRefreshCooldown)) {
      _fetchLiveSubscriptions();
    }
  }

  Future<void> _checkForAppUpdates({bool forceRefresh = false}) async {
    final info = await AppUpdateService.checkForUpdate(forceRefresh: forceRefresh);
    if (mounted && info != null) {
      setState(() {
        _appUpdateInfo = info;
      });
      if (info.isForceUpdate) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted) {
            AppUpdateService.showUpdateDialog(context, updateInfo: info);
          }
        });
      }
    }
  }

  Future<void> _fetchLiveSubscriptions() async {
    _lastSubscriptionsFetch = DateTime.now();
    try {
      final res = await ApiClient.get(ApiEndpoints.mySubscriptions, forceRefresh: true);
      if (res is Map<String, dynamic> && res['active'] is List) {
        final active = (res['active'] as List)
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        if (mounted) {
          setState(() {
            _liveSubscriptions = active;
          });
        }
      }
    } catch (_) {}
  }

  Future<void> _fetchDashboardSummary({bool forceRefresh = false}) async {
    _lastDashboardFetch = DateTime.now();
    if (_summary == null) {
      setState(() {
        _isLoading = true;
        _errorMessage = null;
      });
    }

    try {
      final res = await ApiClient.get(
        ApiEndpoints.dashboardSummary,
        forceRefresh: forceRefresh,
      ).timeout(
        const Duration(seconds: 8),
        onTimeout: () => throw ApiException('Dashboard load timed out. Please tap retry.', statusCode: 408),
      );
      if (res is Map<String, dynamic>) {
        if (mounted) {
          setState(() {
            _summary = res;
            _isLoading = false;
            _errorMessage = null;
          });
        }
        return;
      }
      if (mounted) {
        setState(() {
          if (_summary == null) {
            _errorMessage = 'Could not load dashboard data.';
          }
          _isLoading = false;
        });
      }
    } on ApiException catch (e) {
      if (e.statusCode == 401 || e.statusCode == 403) {
        if (!mounted) return;
        final auth = Provider.of<AuthProvider>(context, listen: false);
        await auth.logout();
        if (mounted) {
          Navigator.of(context).pushAndRemoveUntil(
            MaterialPageRoute(builder: (_) => const LoginScreen()),
            (route) => false,
          );
        }
        return;
      }
      if (mounted) {
        setState(() {
          _errorMessage = e.message;
          _isLoading = false;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _errorMessage = e.toString().replaceFirst('Exception: ', '');
          _isLoading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = Provider.of<AuthProvider>(context);
    final user = auth.user;

    final pages = [
      _buildHomeView(user, auth.subscriptions),
      _visitedTabs.contains(1) ? const PracticeSetsScreen() : const SizedBox.shrink(),
      _visitedTabs.contains(2) ? const MockTestsScreen() : const SizedBox.shrink(),
      _visitedTabs.contains(3) ? _buildLearningView() : const SizedBox.shrink(),
      _visitedTabs.contains(4)
          ? ProfileScreen(
              onBackPressed: () {
                setState(() {
                  _currentNavIndex = 0;
                });
              },
            )
          : const SizedBox.shrink(),
    ];

    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      body: IndexedStack(
        index: _currentNavIndex,
        children: pages,
      ),
      bottomNavigationBar: _buildBottomNavBar(),
    );
  }

  Widget _buildBottomNavBar() {
    const items = [
      (icon: Icons.home_outlined, activeIcon: Icons.home_rounded, label: 'Home'),
      (icon: Icons.school_outlined, activeIcon: Icons.school_rounded, label: 'Practice'),
      (icon: Icons.assignment_outlined, activeIcon: Icons.assignment_rounded, label: 'Mocks &\nPYQ'),
      (icon: Icons.psychology_outlined, activeIcon: Icons.psychology_rounded, label: 'Learning'),
      (icon: Icons.person_outline_rounded, activeIcon: Icons.person_rounded, label: 'Profile'),
    ];

    final navAccent = AppColors.isDark(context) ? const Color(0xFF4ADE80) : _forestGreen;
    final navMuted = AppColors.textPrimaryOf(context);

    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceOf(context),
        border: Border(top: BorderSide(color: AppColors.borderOf(context), width: 1)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.04),
            blurRadius: 10,
            offset: const Offset(0, -3),
          ),
        ],
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 68,
          child: Row(
            children: List.generate(items.length, (idx) {
              final item = items[idx];
              final isSelected = _currentNavIndex == idx;
              final color = isSelected ? navAccent : navMuted;

              return Expanded(
                child: InkWell(
                  onTap: () {
                    setState(() {
                      _visitedTabs.add(idx);
                      _currentNavIndex = idx;
                    });
                    if (idx == 0) {
                      _refreshIfStale(forceDashboard: true, forceSubscriptions: true);
                    } else if (idx == 4) {
                      _refreshIfStale(forceSubscriptions: true);
                    }
                  },
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      const SizedBox(height: 4),
                      Icon(
                        isSelected ? item.activeIcon : item.icon,
                        size: 24,
                        color: color,
                      ),
                      const SizedBox(height: 3),
                      SizedBox(
                        height: 24,
                        child: Center(
                          child: Text(
                            item.label,
                            textAlign: TextAlign.center,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: 10.5,
                              height: 1.1,
                              fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
                              color: color,
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(height: 3),
                      AnimatedContainer(
                        duration: const Duration(milliseconds: 180),
                        height: 3,
                        width: isSelected ? 46 : 0,
                        decoration: BoxDecoration(
                          color: navAccent,
                          borderRadius: BorderRadius.circular(2),
                        ),
                      ),
                    ],
                  ),
                ),
              );
            }),
          ),
        ),
      ),
    );
  }

  Widget _buildHomeView(Map<String, dynamic>? user, List<dynamic> authSubscriptions) {
    final canvasBg = AppColors.canvasOf(context);
    if (_isLoading && _summary == null) {
      return Scaffold(
        backgroundColor: canvasBg,
        body: const LoadingView(message: 'Loading student dashboard...'),
      );
    }

    if (_errorMessage != null && _summary == null) {
      return Scaffold(
        backgroundColor: canvasBg,
        appBar: AppBar(title: const Text('Indianagriexam.com')),
        body: ErrorStateView(
          message: _errorMessage!,
          onRetry: () {
            _fetchDashboardSummary(forceRefresh: true);
            _fetchLiveSubscriptions();
          },
        ),
      );
    }

    final stats = _summary?['stats'] != null && _summary!['stats'] is Map
        ? Map<String, dynamic>.from(_summary!['stats'] as Map)
        : null;
    final streaks = _summary?['streaks'] != null && _summary!['streaks'] is Map
        ? Map<String, dynamic>.from(_summary!['streaks'] as Map)
        : null;
    final activeAttempt = _summary?['active_attempt'] != null && _summary!['active_attempt'] is Map
        ? Map<String, dynamic>.from(_summary!['active_attempt'] as Map)
        : null;
    final continueQuizzes = (_summary?['continue_quizzes'] as List<dynamic>?) ?? [];
    final subjectMastery = (_summary?['subject_mastery'] as List<dynamic>?) ?? [];
    final activeCourse = _summary?['active_course'] is Map
        ? Map<String, dynamic>.from(_summary!['active_course'] as Map)
        : (_summary?['course_progress'] is Map ? Map<String, dynamic>.from(_summary!['course_progress'] as Map) : null);

    final effectiveSubscriptions = _liveSubscriptions.isNotEmpty
        ? _liveSubscriptions
        : authSubscriptions.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();

    final firstName = _resolveFirstName(user);

    return Scaffold(
      backgroundColor: canvasBg,
      body: SafeArea(
        bottom: false,
        child: RefreshIndicator(
          onRefresh: () async {
            await Future.wait([
              _fetchDashboardSummary(forceRefresh: true),
              _fetchLiveSubscriptions(),
              _checkForAppUpdates(forceRefresh: true),
            ]);
          },
          color: _forestGreen,
          child: SingleChildScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Seamless Top Brand Header + Welcoming Hero Banner + Overlapping Membership Strip
                _buildHeroHeaderAndMembership(firstName, effectiveSubscriptions),

                // Main Content Sections on Clean White Canvas
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (_appUpdateInfo != null &&
                          _appUpdateInfo!.isUpdateAvailable &&
                          !AppUpdateService.hasDismissedBanner) ...[
                        _buildUpdateBanner(_appUpdateInfo!),
                        const SizedBox(height: 14),
                      ],

                      // 2. Continue Learning Card
                      _buildContinueLearningCard(
                        activeCourse: activeCourse,
                        activeAttempt: activeAttempt,
                        continueQuizzes: continueQuizzes,
                        subjectMastery: subjectMastery,
                      ),
                      const SizedBox(height: 14),

                      // 2b. Resume Exact Last-Read Chapter Banner (if student has read a chapter)
                      if (_lastReadChapter != null) ...[
                        _buildResumeReadingBanner(_lastReadChapter!),
                        const SizedBox(height: 12),
                      ],

                      // 2c. Featured Courses & Syllabus Notes Card (visible above the fold)
                      _buildCoursesAccessCard(),
                      const SizedBox(height: 10),

                      // 2d. Quick Charts (Treasures) & Revise Weak Topics (Adaptive Drill)
                      _buildTreasuresAndWeakTopicsRow(),
                      const SizedBox(height: 12),

                      // 2e. Today's Daily Agri Target (PW-style DPP Card)
                      _buildDailyAgriTargetCard(stats ?? const {}, streaks ?? const {}),
                      const SizedBox(height: 16),

                      // 3. Performance Statistics (4 Compact Cards)
                      _buildStatsRow(stats, streaks),
                      const SizedBox(height: 20),

                      // 4. Preparation Hub (3x2 Icon Card Grid)
                      _buildSectionHeader(
                        title: 'Preparation Hub',
                        onViewAll: () => setState(() => _currentNavIndex = 3),
                      ),
                      const SizedBox(height: 10),
                      _buildPreparationHubGrid(),
                      const SizedBox(height: 20),

                      // 5. Continue Practicing
                      _buildSectionHeader(
                        title: 'Continue Practicing',
                        onViewAll: () => setState(() => _currentNavIndex = 1),
                      ),
                      const SizedBox(height: 10),
                      _buildContinuePracticingList(continueQuizzes),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildResumeReadingBanner(Map<String, dynamic> last) {
    final topicId = SafeParse.toInt(last['topic_id']);
    if (topicId <= 0) return const SizedBox.shrink();
    final chNum = last['chapter_number'] != null ? SafeParse.toInt(last['chapter_number']) : null;
    final title = (last['title'] ?? 'Chapter').toString();
    final subj = (last['subject_title'] ?? '').toString().trim();
    final progress = ((last['progress'] is num) ? (last['progress'] as num).toDouble() : 0.0).clamp(0.0, 1.0);
    final pct = (progress * 100).round();
    final label = (chNum != null && chNum > 0) ? 'Ch. $chNum: $title' : title;
    final isDark = AppColors.isDark(context);

    return Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: () async {
          await Navigator.push(
            context,
            MaterialPageRoute(
              builder: (_) => CourseTopicReaderScreen(
                topicId: topicId,
                title: title,
                chapterNumber: (chNum != null && chNum > 0) ? chNum : null,
                subjectTitle: subj.isNotEmpty ? subj : null,
              ),
            ),
          );
          if (mounted) _loadLastReadChapter();
        },
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: isDark ? const Color(0xFF132A22) : const Color(0xFFECFDF5),
            borderRadius: BorderRadius.circular(14),
            border: Border.all(
              color: isDark ? const Color(0xFF166534) : const Color(0xFFA7F3D0),
            ),
          ),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: AppColors.primary,
                  borderRadius: BorderRadius.circular(11),
                ),
                child: const Icon(Icons.auto_stories_rounded, color: Colors.white, size: 20),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'RESUME READING  •  $pct% READ',
                      style: TextStyle(
                        fontSize: 10,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 0.55,
                        color: isDark ? const Color(0xFF4ADE80) : const Color(0xFF065F31),
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      label,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontSize: 13.5,
                        fontWeight: FontWeight.w800,
                        color: AppColors.textPrimaryOf(context),
                      ),
                    ),
                    if (subj.isNotEmpty) ...[
                      const SizedBox(height: 1),
                      Text(
                        subj,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(fontSize: 11, color: AppColors.textSecondaryOf(context)),
                      ),
                    ],
                    const SizedBox(height: 6),
                    ClipRRect(
                      borderRadius: BorderRadius.circular(4),
                      child: LinearProgressIndicator(
                        value: progress.clamp(0.03, 1.0),
                        minHeight: 4.5,
                        backgroundColor: isDark ? Colors.white12 : const Color(0xFFD1FAE5),
                        valueColor: const AlwaysStoppedAnimation<Color>(AppColors.primary),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              const Icon(Icons.play_circle_fill_rounded, color: AppColors.primary, size: 28),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildTreasuresAndWeakTopicsRow() {
    final isDark = AppColors.isDark(context);
    return Row(
      children: [
        Expanded(
          child: Material(
            color: Colors.transparent,
            child: InkWell(
              borderRadius: BorderRadius.circular(14),
              onTap: () => Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => const QuickChartsScreen()),
              ),
              child: Container(
                padding: const EdgeInsets.all(13),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF1B2436) : const Color(0xFFF0F9FF),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(
                    color: isDark ? const Color(0xFF0284C7).withOpacity(0.45) : const Color(0xFFBAE6FD),
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Container(
                      padding: const EdgeInsets.all(7),
                      decoration: BoxDecoration(
                        color: const Color(0xFF0284C7).withOpacity(0.14),
                        borderRadius: BorderRadius.circular(9),
                      ),
                      child: const Icon(Icons.table_chart_rounded, color: Color(0xFF0284C7), size: 18),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      'Quick Charts',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      'Tables, Formulas & Tricks',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(fontSize: 10.8, color: AppColors.textSecondaryOf(context)),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Material(
            color: Colors.transparent,
            child: InkWell(
              borderRadius: BorderRadius.circular(14),
              onTap: _startWeakTopicsWorkout,
              child: Container(
                padding: const EdgeInsets.all(13),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF2B2112) : const Color(0xFFFFFBEB),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(
                    color: isDark ? const Color(0xFFD97706).withOpacity(0.45) : const Color(0xFFFDE68A),
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Container(
                      padding: const EdgeInsets.all(7),
                      decoration: BoxDecoration(
                        color: const Color(0xFFD97706).withOpacity(0.16),
                        borderRadius: BorderRadius.circular(9),
                      ),
                      child: const Icon(Icons.bolt_rounded, color: Color(0xFFD97706), size: 18),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      'Revise Weak Topics',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      'Smart Wrong-MCQ Drill',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(fontSize: 10.8, color: AppColors.textSecondaryOf(context)),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }

  Future<void> _startWeakTopicsWorkout() async {
    try {
      final res = await ApiClient.post(ApiEndpoints.createRetryQuiz);
      if (res is Map<String, dynamic> && res.containsKey('quiz_id')) {
        final quizId = SafeParse.toInt(res['quiz_id']);
        if (quizId > 0 && mounted) {
          Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => QuizInstructionsScreen(quizId: quizId)),
          );
          return;
        }
      }
    } catch (_) {}
    if (!mounted) return;
    Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => const WrongNotebookScreen()),
    );
  }

  Widget _buildDailyAgriTargetCard(Map<String, dynamic> stats, Map<String, dynamic> streaks) {
    final isDark = AppColors.isDark(context);
    final streakDays = SafeParse.toInt(streaks['current_streak']);
    final solvedToday = SafeParse.toInt(stats['questions_today'] ?? streaks['today_solved']);
    const target = 10;
    final done = solvedToday.clamp(0, target);
    final frac = (done / target).clamp(0.05, 1.0);
    final isMet = done >= target;

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        gradient: isDark
            ? const LinearGradient(colors: [Color(0xFF1E293B), Color(0xFF132A22)], begin: Alignment.topLeft, end: Alignment.bottomRight)
            : const LinearGradient(colors: [Color(0xFFFFFFFF), Color(0xFFF0FDF4)], begin: Alignment.topLeft, end: Alignment.bottomRight),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: isMet ? AppColors.correctGreen : (isDark ? Colors.white12 : const Color(0xFFBBF7D0)),
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: AppColors.primary.withOpacity(0.14),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: const Text(
                  'DAILY AGRI TARGET • DPP',
                  style: TextStyle(fontSize: 9.8, fontWeight: FontWeight.w800, color: AppColors.primary, letterSpacing: 0.4),
                ),
              ),
              const Spacer(),
              if (streakDays > 0)
                Row(
                  children: [
                    const Icon(Icons.local_fire_department_rounded, size: 15, color: Color(0xFFEA580C)),
                    const SizedBox(width: 2),
                    Text(
                      '$streakDays day streak',
                      style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: isDark ? const Color(0xFFFDBA74) : const Color(0xFFC2410C)),
                    ),
                  ],
                ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      isMet ? 'Today’s goal completed!' : 'Solve $target Quick MCQs Today',
                      style: TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      '$done / $target MCQs done today',
                      style: TextStyle(fontSize: 11.5, color: AppColors.textSecondaryOf(context), fontWeight: FontWeight.w600),
                    ),
                  ],
                ),
              ),
              ElevatedButton(
                onPressed: () => Navigator.push(
                  context,
                  MaterialPageRoute(builder: (_) => const CustomPracticeScreen()),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: isMet ? AppColors.correctGreen : AppColors.primary,
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                ),
                child: Text(
                  isMet ? 'Practice More' : 'Start DPP',
                  style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w800),
                ),
              ),
            ],
          ),
          const SizedBox(height: 9),
          ClipRRect(
            borderRadius: BorderRadius.circular(6),
            child: LinearProgressIndicator(
              value: frac,
              minHeight: 5.5,
              backgroundColor: isDark ? Colors.white12 : const Color(0xFFD1FAE5),
              valueColor: AlwaysStoppedAnimation<Color>(isMet ? AppColors.correctGreen : AppColors.primary),
            ),
          ),
        ],
      ),
    );
  }

  String _resolveFirstName(Map<String, dynamic>? user) {
    final display = (user?['display_name'] ?? '').toString().trim();
    if (display.isNotEmpty) {
      final parts = display.split(RegExp(r'\s+'));
      if (parts.isNotEmpty && parts.first.isNotEmpty) {
        return parts.first;
      }
    }
    final username = (user?['username'] ?? '').toString().trim();
    if (username.isNotEmpty) {
      return username;
    }
    return 'Scholar';
  }

  String _formatDate(String raw) {
    final clean = raw.trim();
    if (clean.isEmpty || clean.toLowerCase() == 'n/a' || clean.toLowerCase() == 'null') {
      return '';
    }
    try {
      final parsed = DateTime.tryParse(clean) ?? DateTime.tryParse(clean.split(' ').first);
      if (parsed != null) {
        return DateFormat('dd MMM yyyy').format(parsed);
      }
    } catch (_) {}
    return clean;
  }

  Widget _buildHeroHeaderAndMembership(
    String firstName,
    List<Map<String, dynamic>> subscriptions,
  ) {
    final screenWidth = MediaQuery.of(context).size.width;
    final topBannerHeight = screenWidth < 360 ? 204.0 : 216.0;
    final totalHeight = topBannerHeight + 28.0;
    final canvasBg = AppColors.canvasOf(context);
    final isDark = AppColors.isDark(context);

    return SizedBox(
      height: totalHeight,
      width: double.infinity,
      child: Stack(
        children: [
          Positioned(
            top: 0,
            left: 0,
            right: 0,
            height: topBannerHeight,
            child: Stack(
              fit: StackFit.expand,
              children: [
                // Right-side student & agricultural field seamlessly spanning behind header + hero
                Positioned(
                  right: 0,
                  top: 0,
                  bottom: 0,
                  width: screenWidth * 0.96,
                  child: Image.asset(
                    'assets/images/home_student_hero.jpg',
                    fit: BoxFit.cover,
                    alignment: const Alignment(0.7, -0.2),
                    errorBuilder: (_, __, ___) => Container(color: canvasBg),
                  ),
                ),
                // Horizontal fade into active theme canvas so Logo + Greeting remain crisp in Light, Study, and Dark modes
                Container(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.centerLeft,
                      end: Alignment.centerRight,
                      stops: const [0.0, 0.44, 0.62, 1.0],
                      colors: [
                        canvasBg,
                        canvasBg.withOpacity(0.96),
                        canvasBg.withOpacity(isDark ? 0.52 : 0.30),
                        canvasBg.withOpacity(isDark ? 0.25 : 0.0),
                      ],
                    ),
                  ),
                ),
                // Subtle top veil for clean logo/tagline contrast
                Align(
                  alignment: Alignment.topCenter,
                  child: Container(
                    height: 64,
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        colors: [
                          canvasBg.withOpacity(0.88),
                          canvasBg.withOpacity(0.0),
                        ],
                      ),
                    ),
                  ),
                ),
                // Foreground content: Brand header at top + Personalized Greeting below left
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 10, 16, 28),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Container(
                            width: 38,
                            height: 38,
                            padding: const EdgeInsets.all(2),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(10),
                              border: Border.all(color: AppColors.primary.withOpacity(0.22)),
                            ),
                            child: ClipRRect(
                              borderRadius: BorderRadius.circular(8),
                              child: Image.asset(
                                'assets/images/indianagri_logo.jpg',
                                fit: BoxFit.contain,
                                errorBuilder: (_, __, ___) => CustomPaint(painter: _LeafLogoPainter()),
                              ),
                            ),
                          ),
                          const SizedBox(width: 9),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(
                                  'Indianagriexam.com',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontSize: screenWidth < 360 ? 15 : 16.5,
                                    fontWeight: FontWeight.w800,
                                    color: isDark ? const Color(0xFF4ADE80) : _forestGreen,
                                    letterSpacing: -0.3,
                                    height: 1.15,
                                  ),
                                ),
                                Text(
                                  "Let's Learn and Grow Together",
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontSize: 10.5,
                                    fontWeight: FontWeight.w500,
                                    color: AppColors.textPrimaryOf(context),
                                    height: 1.2,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 6),
                          const DisplayModeToggle(compact: true),
                        ],
                      ),
                      const Spacer(),
                      SizedBox(
                        width: screenWidth * 0.56,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Flexible(
                                  child: Text(
                                    'Hello, $firstName!',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                      fontSize: screenWidth < 360 ? 20 : 22.5,
                                      fontWeight: FontWeight.w800,
                                      color: AppColors.textPrimaryOf(context),
                                      letterSpacing: -0.4,
                                      height: 1.15,
                                    ),
                                  ),
                                ),
                                const SizedBox(width: 5),
                                const Text('👋', style: TextStyle(fontSize: 19)),
                              ],
                            ),
                            const SizedBox(height: 6),
                            Text(
                              'Keep learning and achieve\nyour goals!',
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontSize: 13.5,
                                fontWeight: FontWeight.w500,
                                color: AppColors.textPrimaryOf(context),
                                height: 1.32,
                              ),
                            ),
                            const SizedBox(height: 5),
                            SizedBox(
                              width: 108,
                              height: 8,
                              child: CustomPaint(painter: _CurvedSwoopPainter()),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 4),
                    ],
                  ),
                ),
              ],
            ),
          ),
          // 1. Premium Membership Card overlapping cleanly across bottom of hero banner within hit-test bounds
          Positioned(
            left: 14,
            right: 14,
            bottom: 0,
            child: _buildPremiumMembershipCard(subscriptions),
          ),
        ],
      ),
    );
  }

  Widget _buildPremiumMembershipCard(List<Map<String, dynamic>> subscriptions) {
    final activeSub = subscriptions.isNotEmpty ? subscriptions.first : null;
    final hasActive = activeSub != null;
    final planName = hasActive
        ? SafeParse.toStr(activeSub['plan_name'], 'Premium Access Active')
        : 'Free Student Plan';
    final rawExpiry = hasActive
        ? SafeParse.toStr(
            activeSub['expiry_date'] ?? activeSub['end_date'] ?? activeSub['expires_at'],
            '',
          )
        : '';
    final formattedExpiry = _formatDate(rawExpiry);

    final bg = hasActive ? _softMintBg : const Color(0xFFFFFBEB);
    final border = hasActive ? _softMintBorder : const Color(0xFFFDE68A);
    final iconBg = hasActive ? const Color(0xFFD5F0DF) : const Color(0xFFFEF3C7);
    final accentColor = hasActive ? _forestGreen : const Color(0xFFB45309);
    final btnBg = hasActive ? const Color(0xFFD4EFE0) : const Color(0xFFFDE68A);

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: border),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.03),
            blurRadius: 8,
            offset: const Offset(0, 3),
          ),
        ],
      ),
      child: Row(
        children: [
          Container(
            width: 38,
            height: 38,
            decoration: BoxDecoration(
              color: iconBg,
              shape: BoxShape.circle,
            ),
            child: Center(
              child: hasActive
                  ? SizedBox(
                      width: 20,
                      height: 16,
                      child: CustomPaint(painter: _CrownIconPainter(color: accentColor)),
                    )
                  : Icon(
                      Icons.card_membership_rounded,
                      color: accentColor,
                      size: 20,
                    ),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  hasActive ? 'Premium Access Active' : planName,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w700,
                    color: hasActive ? _forestGreenDark : const Color(0xFF92400E),
                  ),
                ),
                const SizedBox(height: 1),
                Text(
                  hasActive
                      ? (formattedExpiry.isNotEmpty ? 'Valid till: $formattedExpiry' : planName)
                      : 'Upgrade to unlock full tests & sets',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 11.5,
                    fontWeight: FontWeight.w500,
                    color: Color(0xFF475569),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          InkWell(
            onTap: () {
              if (activeSub != null) {
                _showMembershipDetailsSheet(activeSub, formattedExpiry);
              } else {
                Navigator.push(
                  context,
                  MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()),
                );
              }
            },
            borderRadius: BorderRadius.circular(20),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
              decoration: BoxDecoration(
                color: btnBg,
                borderRadius: BorderRadius.circular(20),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    'View Details',
                    style: TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w700,
                      color: hasActive ? _forestGreenDark : const Color(0xFF92400E),
                    ),
                  ),
                  const SizedBox(width: 3),
                  Icon(
                    Icons.arrow_forward_rounded,
                    size: 13,
                    color: hasActive ? _forestGreenDark : const Color(0xFF92400E),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  void _showMembershipDetailsSheet(Map<String, dynamic> sub, String formattedExpiry) {
    final planName = SafeParse.toStr(sub['plan_name'], 'Premium Membership');
    final maxDevices = SafeParse.toInt(sub['max_devices'], 1);
    final status = SafeParse.toStr(sub['status'], 'active');

    showModalBottomSheet(
      context: context,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (ctx) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(10),
                  decoration: const BoxDecoration(
                    color: _softMintBg,
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(Icons.verified_rounded, color: _forestGreen, size: 24),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(planName, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                      Text(
                        'Status: ${status.toUpperCase()}',
                        style: const TextStyle(fontSize: 12, color: _forestGreen, fontWeight: FontWeight.w600),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: const Color(0xFFF8FAF9),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: _cardBorder),
              ),
              child: Column(
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('Valid Until', style: TextStyle(color: Color(0xFF64748B), fontSize: 13)),
                      Text(
                        formattedExpiry.isNotEmpty ? formattedExpiry : 'Active',
                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                      ),
                    ],
                  ),
                  const Divider(height: 18),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('Device Access', style: TextStyle(color: Color(0xFF64748B), fontSize: 13)),
                      Text(
                        maxDevices >= 2 ? 'Two Devices' : 'Single Device',
                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed: () {
                      Navigator.pop(ctx);
                      setState(() => _currentNavIndex = 4);
                    },
                    child: const Text('My Profile'),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: ElevatedButton(
                    onPressed: () {
                      Navigator.pop(ctx);
                      Navigator.push(
                        context,
                        MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()),
                      );
                    },
                    style: ElevatedButton.styleFrom(backgroundColor: _forestGreen),
                    child: const Text('View All Plans', style: TextStyle(color: Colors.white)),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildContinueLearningCard({
    required Map<String, dynamic>? activeCourse,
    required Map<String, dynamic>? activeAttempt,
    required List<dynamic> continueQuizzes,
    required List<dynamic> subjectMastery,
  }) {
    String title;
    String subtitle;
    double progressFraction;
    int progressPct;
    String buttonLabel;
    VoidCallback onTap;

    if (activeCourse != null) {
      final cid = SafeParse.toInt(activeCourse['course_id'] ?? activeCourse['id']);
      title = SafeParse.toStr(activeCourse['course_title'] ?? activeCourse['title'], 'Course');
      final sem = SafeParse.toStr(activeCourse['semester_name'] ?? activeCourse['semester'], '');
      final sub = SafeParse.toStr(activeCourse['subject_name'] ?? activeCourse['subject'], '');
      subtitle = [sem, sub].where((s) => s.isNotEmpty).join(' • ');
      if (subtitle.isEmpty) subtitle = 'Structured Course Learning';
      progressPct = SafeParse.toInt(activeCourse['progress_percentage'] ?? activeCourse['percentage']).clamp(0, 100);
      progressFraction = (progressPct / 100.0).clamp(0.0, 1.0);
      buttonLabel = 'Resume\nLearning';
      onTap = () {
        if (cid > 0) {
          Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => CourseDetailScreen(courseId: cid, title: title)),
          ).then((_) => _fetchDashboardSummary(forceRefresh: true));
        } else {
          Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => const CoursesScreen()),
          ).then((_) => _fetchDashboardSummary(forceRefresh: true));
        }
      };
    } else if (activeAttempt != null) {
      title = SafeParse.toStr(activeAttempt['quiz_title'], 'Examination in Progress');
      final attempted = SafeParse.toInt(activeAttempt['attempted_questions']);
      final totalQ = SafeParse.toInt(activeAttempt['total_questions']);
      final cat = SafeParse.toStr(activeAttempt['exam_category'], 'Active Attempt');
      subtitle = totalQ > 0 ? '$cat • $attempted/$totalQ Questions Solved' : '$cat • In Progress';
      progressFraction = totalQ > 0 ? (attempted / totalQ).clamp(0.0, 1.0) : 0.0;
      progressPct = (progressFraction * 100).round();
      final qId = SafeParse.toInt(activeAttempt['quiz_id']);
      buttonLabel = 'Resume\nLearning';
      onTap = () {
        if (qId > 0) {
          Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => CbtExamScreen(quizId: qId)),
          ).then((_) => _fetchDashboardSummary(forceRefresh: true));
        } else {
          setState(() => _currentNavIndex = 1);
        }
      };
    } else if (continueQuizzes.isNotEmpty && continueQuizzes.first is Map) {
      final firstQuiz = Map<String, dynamic>.from(continueQuizzes.first as Map);
      title = SafeParse.toStr(firstQuiz['title'], 'Practice Set');
      final totalQ = SafeParse.toInt(firstQuiz['total_questions']);
      final cat = SafeParse.toStr(firstQuiz['exam_category'], 'Practice Drill');
      final pctVal = SafeParse.toDouble(firstQuiz['latest_percentage'] ?? firstQuiz['percentage']);
      subtitle = totalQ > 0 ? '$cat • $totalQ Questions' : cat;
      progressPct = pctVal > 0 ? pctVal.round().clamp(0, 100) : 0;
      progressFraction = (progressPct / 100.0).clamp(0.0, 1.0);
      final qId = SafeParse.toInt(firstQuiz['quiz_id'] ?? firstQuiz['id']);
      buttonLabel = 'Resume\nLearning';
      onTap = () {
        if (qId > 0) {
          Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => QuizInstructionsScreen(quizId: qId)),
          ).then((_) => _fetchDashboardSummary(forceRefresh: true));
        } else {
          setState(() => _currentNavIndex = 1);
        }
      };
    } else if (subjectMastery.isNotEmpty && subjectMastery.first is Map) {
      final topSub = Map<String, dynamic>.from(subjectMastery.first as Map);
      title = SafeParse.toStr(topSub['subject_name'], 'Agricultural Sciences');
      final solved = SafeParse.toInt(topSub['questions_solved']);
      final acc = SafeParse.toDouble(topSub['accuracy']);
      subtitle = '$solved Questions Solved • Subject Mastery';
      progressPct = acc.round().clamp(0, 100);
      progressFraction = (progressPct / 100.0).clamp(0.0, 1.0);
      buttonLabel = 'Resume\nLearning';
      onTap = () => setState(() => _currentNavIndex = 1);
    } else {
      title = 'Start Your Preparation';
      subtitle = 'Books, Subject Sets, Mock Tests & PYQs';
      progressPct = 0;
      progressFraction = 0.0;
      buttonLabel = 'Start\nLearning';
      onTap = () => setState(() => _currentNavIndex = 1);
    }

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [_forestGreen, _forestGreenDark],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(18),
        boxShadow: [
          BoxShadow(
            color: _forestGreen.withOpacity(0.24),
            blurRadius: 14,
            offset: const Offset(0, 6),
          ),
        ],
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(12),
            child: SizedBox(
              width: 82,
              height: 82,
              child: Image.asset(
                'assets/images/course_seedling_thumb.jpg',
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) => Container(
                  color: const Color(0xFF14532D),
                  child: const Icon(Icons.eco_rounded, color: Colors.white, size: 36),
                ),
              ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Row(
                  children: [
                    CircleAvatar(
                      radius: 10,
                      backgroundColor: Colors.white,
                      child: Icon(Icons.play_arrow_rounded, color: _forestGreen, size: 15),
                    ),
                    SizedBox(width: 7),
                    Text(
                      'Continue Learning',
                      style: TextStyle(
                        color: Colors.white,
                        fontSize: 13.5,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            title,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 15,
                              fontWeight: FontWeight.w800,
                              height: 1.2,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            subtitle,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              color: Colors.white.withOpacity(0.88),
                              fontSize: 11,
                              fontWeight: FontWeight.w400,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    Material(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(12),
                      child: InkWell(
                        onTap: onTap,
                        borderRadius: BorderRadius.circular(12),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Text(
                                buttonLabel,
                                textAlign: TextAlign.center,
                                style: const TextStyle(
                                  color: _forestGreenDark,
                                  fontSize: 11,
                                  fontWeight: FontWeight.w700,
                                  height: 1.15,
                                ),
                              ),
                              const SizedBox(width: 4),
                              const Icon(Icons.arrow_forward_rounded, size: 13, color: _forestGreenDark),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: Container(
                        height: 9,
                        decoration: BoxDecoration(
                          color: Colors.white.withOpacity(0.20),
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Align(
                          alignment: Alignment.centerLeft,
                          child: FractionallySizedBox(
                            widthFactor: progressFraction > 0 ? progressFraction : 0.02,
                            child: Container(
                              decoration: BoxDecoration(
                                gradient: const LinearGradient(
                                  colors: [Color(0xFF7BE842), Color(0xFF28C746)],
                                ),
                                borderRadius: BorderRadius.circular(6),
                              ),
                            ),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      '$progressPct%',
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 12.5,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStatsRow(Map<String, dynamic>? stats, Map<String, dynamic>? streaks) {
    final testsAttempted = SafeParse.toInt(stats?['attempts_count']);
    final questionsSolved = SafeParse.toInt(stats?['questions_solved']);
    final accuracy = SafeParse.toDouble(stats?['avg_accuracy']);
    final streak = SafeParse.toInt(streaks?['current']);

    return Row(
      children: [
        Expanded(
          child: _buildStatMiniCard(
            icon: Icons.menu_book_rounded,
            iconBg: const Color(0xFFDCFCE7),
            iconColor: _forestGreen,
            value: '$testsAttempted',
            label: 'Tests Attempted',
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: _buildStatMiniCard(
            icon: Icons.track_changes_rounded,
            iconBg: const Color(0xFFDCFCE7),
            iconColor: _forestGreen,
            value: '${accuracy.toStringAsFixed(1)}%',
            label: 'Accuracy',
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: _buildStatMiniCard(
            icon: Icons.check_circle_rounded,
            iconBg: const Color(0xFFDCFCE7),
            iconColor: _forestGreen,
            value: '$questionsSolved',
            label: 'Questions Solved',
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: _buildStatMiniCard(
            icon: Icons.local_fire_department_rounded,
            iconBg: const Color(0xFFFFEDD5),
            iconColor: const Color(0xFFEA580C),
            value: '$streak ${streak == 1 ? 'Day' : 'Days'}',
            label: 'Study Streak',
            onTap: () {
              Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => const StudyStreaksScreen()),
              );
            },
          ),
        ),
      ],
    );
  }

  Widget _buildStatMiniCard({
    required IconData icon,
    required Color iconBg,
    required Color iconColor,
    required String value,
    required String label,
    VoidCallback? onTap,
  }) {
    return Material(
      color: AppColors.surfaceOf(context),
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 10),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: AppColors.borderOf(context)),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withOpacity(0.03),
                blurRadius: 8,
                offset: const Offset(0, 3),
              ),
            ],
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  color: iconBg,
                  shape: BoxShape.circle,
                ),
                child: Icon(icon, color: iconColor, size: 18),
              ),
              const SizedBox(height: 8),
              FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  value,
                  maxLines: 1,
                  style: TextStyle(
                    fontSize: 15.5,
                    fontWeight: FontWeight.w800,
                    color: AppColors.textPrimaryOf(context),
                  ),
                ),
              ),
              const SizedBox(height: 2),
              Text(
                label,
                textAlign: TextAlign.center,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 10,
                  fontWeight: FontWeight.w500,
                  color: AppColors.textSecondaryOf(context),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildSectionHeader({
    required String title,
    required VoidCallback onViewAll,
  }) {
    final accent = AppColors.isDark(context) ? const Color(0xFF4ADE80) : _forestGreen;
    return Row(
      children: [
        Container(
          width: 3.5,
          height: 18,
          decoration: BoxDecoration(
            color: accent,
            borderRadius: BorderRadius.circular(2),
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: Text(
            title,
            style: TextStyle(
              fontSize: 16.5,
              fontWeight: FontWeight.w800,
              color: AppColors.textPrimaryOf(context),
              letterSpacing: -0.2,
            ),
          ),
        ),
        InkWell(
          onTap: onViewAll,
          borderRadius: BorderRadius.circular(12),
          child: const Padding(
            padding: EdgeInsets.symmetric(horizontal: 4, vertical: 2),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  'View All',
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                    color: _forestGreen,
                  ),
                ),
                SizedBox(width: 3),
                Icon(Icons.arrow_forward_rounded, size: 14, color: _forestGreen),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildPreparationHubGrid() {
    return Column(
      children: [
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: _buildHubCard(
                  title: 'Examinations',
                  subtitle: 'ICAR JRF, SRF & CUET',
                  icon: Icons.account_balance_rounded,
                  iconColor: _forestGreen,
                  iconBg: const Color(0xFFE8F5E9),
                  onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ExaminationsScreen())),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _buildHubCard(
                  title: 'Custom Test',
                  subtitle: 'Pick Subjects & Topics',
                  icon: Icons.tune_rounded,
                  iconColor: const Color(0xFF2563EB),
                  iconBg: const Color(0xFFEFF6FF),
                  onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const CustomPracticeScreen())),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _buildHubCard(
                  title: 'PYQ Papers',
                  subtitle: 'Previous Year Archives',
                  icon: Icons.description_rounded,
                  iconColor: const Color(0xFF7C3AED),
                  iconBg: const Color(0xFFF5F3FF),
                  onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const PyqScreen())),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 10),
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: _buildHubCard(
                  title: 'Leaderboard',
                  subtitle: 'All India Rankings',
                  icon: Icons.emoji_events_rounded,
                  iconColor: _forestGreen,
                  iconBg: const Color(0xFFE8F5E9),
                  onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const LeaderboardScreen())),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _buildHubCard(
                  title: 'Wrong Notebook',
                  subtitle: 'Retry Past Mistakes',
                  icon: Icons.menu_book_rounded,
                  iconColor: const Color(0xFFDC2626),
                  iconBg: const Color(0xFFFEF2F2),
                  onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const WrongNotebookScreen())),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _buildHubCard(
                  title: 'Bookmarks',
                  subtitle: 'Starred Drill Quizzes',
                  icon: Icons.bookmark_rounded,
                  iconColor: const Color(0xFFD97706),
                  iconBg: const Color(0xFFFFFBEB),
                  onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const BookmarksScreen())),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildHubCard({
    required String title,
    required String subtitle,
    required IconData icon,
    required Color iconColor,
    required Color iconBg,
    required VoidCallback onTap,
  }) {
    return Material(
      color: AppColors.surfaceOf(context),
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 12),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: AppColors.borderOf(context)),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withOpacity(0.03),
                blurRadius: 8,
                offset: const Offset(0, 3),
              ),
            ],
          ),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  color: iconBg,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(icon, color: iconColor, size: 20),
              ),
              const SizedBox(height: 8),
              Text(
                title,
                textAlign: TextAlign.center,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: AppColors.textPrimaryOf(context),
                ),
              ),
              const SizedBox(height: 2),
              Text(
                subtitle,
                textAlign: TextAlign.center,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 9.5,
                  color: AppColors.textSecondaryOf(context),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildContinuePracticingList(List<dynamic> continueQuizzes) {
    final validQuizzes = continueQuizzes
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .where((q) => SafeParse.toInt(q['quiz_id'] ?? q['id']) > 0)
        .take(3)
        .toList();

    if (validQuizzes.isEmpty) {
      return Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppColors.surfaceOf(context),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppColors.borderOf(context)),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withOpacity(0.03),
              blurRadius: 8,
              offset: const Offset(0, 3),
            ),
          ],
        ),
        child: Row(
          children: [
            Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                color: _softMintBg,
                borderRadius: BorderRadius.circular(12),
              ),
              child: const Icon(Icons.menu_book_rounded, color: _forestGreen, size: 22),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Explore Practice Sets',
                    style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: AppColors.textPrimaryOf(context)),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    'Books, Subjects & Examination Drills',
                    style: TextStyle(fontSize: 11.5, color: AppColors.textSecondaryOf(context)),
                  ),
                ],
              ),
            ),
            ElevatedButton.icon(
              onPressed: () => setState(() => _currentNavIndex = 1),
              icon: const Icon(Icons.play_arrow_rounded, size: 16, color: Colors.white),
              label: const Text('Start Drill', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: Colors.white)),
              style: ElevatedButton.styleFrom(
                backgroundColor: _forestGreen,
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
              ),
            ),
          ],
        ),
      );
    }

    return Column(
      children: validQuizzes.map((q) => _buildContinueQuizCard(q)).toList(),
    );
  }

  Widget _buildContinueQuizCard(Map<String, dynamic> quiz) {
    final title = SafeParse.toStr(quiz['title'], 'Practice Set');
    final qId = SafeParse.toInt(quiz['quiz_id'] ?? quiz['id']);
    final totalQ = SafeParse.toInt(quiz['total_questions']);
    final duration = SafeParse.toInt(quiz['duration_minutes']);
    final status = SafeParse.toStr(quiz['status'] ?? quiz['attempt_status'], '');
    final actionType = SafeParse.toStr(quiz['action_type'], '');
    final isResume = status == 'in_progress' || actionType == 'resume';
    final quizType = SafeParse.toStr(quiz['quiz_type'], 'practice');
    final typeLabel = quizType == 'mock'
        ? 'Mock Test'
        : (quizType == 'previous_year' ? 'PYQ Paper' : 'Practice Drill');

    final metaParts = <String>[];
    if (totalQ > 0) metaParts.add('$totalQ MCQs');
    if (duration > 0) {
      metaParts.add('$duration Mins');
    } else {
      metaParts.add(typeLabel);
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.surfaceOf(context),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppColors.borderOf(context)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.03),
            blurRadius: 8,
            offset: const Offset(0, 3),
          ),
        ],
      ),
      child: Row(
        children: [
          Container(
            width: 44,
            height: 44,
            decoration: BoxDecoration(
              color: _softMintBg,
              borderRadius: BorderRadius.circular(12),
            ),
            child: const Icon(Icons.menu_book_rounded, color: _forestGreen, size: 22),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontWeight: FontWeight.w700,
                    fontSize: 13.5,
                    color: AppColors.textPrimaryOf(context),
                  ),
                ),
                const SizedBox(height: 3),
                Text(
                  metaParts.join(' • '),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: AppColors.textSecondaryOf(context),
                    fontSize: 11.5,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          ElevatedButton(
            onPressed: () {
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => isResume
                      ? CbtExamScreen(quizId: qId)
                      : QuizInstructionsScreen(quizId: qId),
                ),
              ).then((_) => _fetchDashboardSummary(forceRefresh: true));
            },
            style: ElevatedButton.styleFrom(
              backgroundColor: _forestGreen,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  isResume ? 'Resume' : 'Start Drill',
                  style: const TextStyle(
                    fontSize: 12,
                    color: Colors.white,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(width: 4),
                const Icon(Icons.play_arrow_rounded, size: 15, color: Colors.white),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildUpdateBanner(AppUpdateInfo info) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [Color(0xFF0F766E), Color(0xFF117E3A)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: AppStyles.borderRadiusM,
        boxShadow: [
          BoxShadow(
            color: const Color(0xFF117E3A).withOpacity(0.25),
            blurRadius: 10,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: Row(
        children: [
          Container(
            padding: const EdgeInsets.all(8),
            decoration: BoxDecoration(
              color: Colors.white.withOpacity(0.2),
              shape: BoxShape.circle,
            ),
            child: const Icon(Icons.rocket_launch_rounded, color: Colors.white, size: 22),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Update v${info.latestVersion} Available',
                  style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 13.5),
                ),
                const SizedBox(height: 2),
                Text(
                  info.title.isNotEmpty ? info.title : "Tap to see what's new and get the latest features.",
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(color: Colors.white.withOpacity(0.9), fontSize: 11.5),
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          ElevatedButton(
            onPressed: () {
              AppUpdateService.showUpdateDialog(context, updateInfo: info);
            },
            style: ElevatedButton.styleFrom(
              backgroundColor: Colors.white,
              foregroundColor: const Color(0xFF0F766E),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
              minimumSize: Size.zero,
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
            ),
            child: const Text('Update', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
          ),
          if (!info.isForceUpdate) ...[
            const SizedBox(width: 4),
            IconButton(
              padding: EdgeInsets.zero,
              constraints: const BoxConstraints(),
              icon: const Icon(Icons.close, color: Colors.white70, size: 18),
              onPressed: () {
                setState(() {
                  AppUpdateService.dismissBanner();
                });
              },
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildLearningView() {
    return Scaffold(
      appBar: AppBar(
        title: const Text('My Learning & Tools'),
        actions: const [
          Padding(
            padding: EdgeInsets.only(right: 14.0),
            child: LanguageToggle(),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          _buildToolCard(
            title: 'Courses & Study Programs',
            description: 'Browse live courses with subject notes, PDFs, diagrams, lectures, and topic quizzes.',
            icon: Icons.school_rounded,
            color: AppColors.primary,
            onTap: () {
              Navigator.push(context, MaterialPageRoute(builder: (_) => const CoursesScreen()));
            },
          ),
          const SizedBox(height: 12),
          _buildToolCard(
            title: 'Previous Year Papers (PYQ)',
            description: 'Browse official past examination papers filtered by exam category and year.',
            icon: Icons.history_edu,
            color: const Color(0xFF7C3AED),
            onTap: () {
              Navigator.push(context, MaterialPageRoute(builder: (_) => const PyqScreen()));
            },
          ),
          const SizedBox(height: 12),
          _buildToolCard(
            title: 'Wrong Question Notebook',
            description: 'Inspect mistakes from past attempts and launch instant retry drills.',
            icon: Icons.menu_book,
            color: AppColors.incorrectRed,
            onTap: () {
              Navigator.push(context, MaterialPageRoute(builder: (_) => const WrongNotebookScreen()));
            },
          ),
          const SizedBox(height: 12),
          _buildToolCard(
            title: 'Bookmarks & Revision Drill',
            description: 'Review starred agricultural questions and generate targeted revision tests.',
            icon: Icons.bookmark,
            color: AppColors.warningAmber,
            onTap: () {
              Navigator.push(context, MaterialPageRoute(builder: (_) => const BookmarksScreen()));
            },
          ),
          const SizedBox(height: 12),
          _buildToolCard(
            title: 'Custom Practice Test',
            description: 'Build customized practice exams tailored to specific subjects, topics, and difficulties.',
            icon: Icons.tune,
            color: const Color(0xFF2563EB),
            onTap: () {
              Navigator.push(context, MaterialPageRoute(builder: (_) => const CustomPracticeScreen()));
            },
          ),
          const SizedBox(height: 12),
          _buildToolCard(
            title: 'Study Streaks & Goals',
            description: 'Monitor daily attendance, track 14-day study streaks, and update weekly question targets.',
            icon: Icons.local_fire_department,
            color: const Color(0xFFEA580C),
            onTap: () {
              Navigator.push(context, MaterialPageRoute(builder: (_) => const StudyStreaksScreen()));
            },
          ),
          const SizedBox(height: 12),
          _buildToolCard(
            title: 'Leaderboard & Rankings',
            description: 'Compare scores and percentiles against peer agricultural scholars nationwide.',
            icon: Icons.emoji_events,
            color: const Color(0xFF8B5CF6),
            onTap: () {
              Navigator.push(context, MaterialPageRoute(builder: (_) => const LeaderboardScreen()));
            },
          ),
        ],
      ),
    );
  }

  Widget _buildCoursesAccessCard() {
    return InkWell(
      onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const CoursesScreen())),
      borderRadius: BorderRadius.circular(16),
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppColors.surfaceOf(context),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppColors.borderOf(context)),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withOpacity(0.03),
              blurRadius: 8,
              offset: const Offset(0, 3),
            ),
          ],
        ),
        child: Row(
          children: [
            Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                color: _softMintBg,
                borderRadius: BorderRadius.circular(12),
              ),
              child: const Icon(Icons.library_books_rounded, color: _forestGreen, size: 22),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Courses & Syllabus Notes',
                    style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: AppColors.textPrimaryOf(context)),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    'Structured Courses • Live Synced from Website',
                    style: TextStyle(fontSize: 11.5, color: AppColors.textSecondaryOf(context)),
                  ),
                ],
              ),
            ),
            const Icon(Icons.arrow_forward_ios_rounded, size: 15, color: _forestGreen),
          ],
        ),
      ),
    );
  }

  Widget _buildToolCard({
    required String title,
    required String description,
    required IconData icon,
    required Color color,
    required VoidCallback onTap,
  }) {
    return InkWell(
      onTap: onTap,
      borderRadius: AppStyles.borderRadiusL,
      child: Container(
        padding: const EdgeInsets.all(16),
        decoration: AppStyles.cardDecoration(context),
        child: Row(
          children: [
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: color.withOpacity(0.12),
                borderRadius: AppStyles.borderRadiusL,
              ),
              child: Icon(icon, color: color, size: 28),
            ),
            const SizedBox(width: 16),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                  const SizedBox(height: 4),
                  Text(
                    description,
                    style: const TextStyle(color: AppColors.textSecondaryLight, fontSize: 12),
                  ),
                ],
              ),
            ),
            const Icon(Icons.chevron_right, color: AppColors.textMutedLight),
          ],
        ),
      ),
    );
  }
}

/// Custom dual-leaf emblem matching the IndianAgriExam logo.
class _LeafLogoPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final leftPaint = Paint()
      ..color = const Color(0xFF22A958)
      ..style = PaintingStyle.fill;
    final rightPaint = Paint()
      ..color = const Color(0xFF08783F)
      ..style = PaintingStyle.fill;

    final leftLeaf = Path()
      ..moveTo(size.width * 0.48, size.height * 0.92)
      ..quadraticBezierTo(size.width * 0.04, size.height * 0.72, size.width * 0.08, size.height * 0.14)
      ..quadraticBezierTo(size.width * 0.50, size.height * 0.24, size.width * 0.48, size.height * 0.92)
      ..close();

    final rightLeaf = Path()
      ..moveTo(size.width * 0.52, size.height * 0.92)
      ..quadraticBezierTo(size.width * 0.48, size.height * 0.22, size.width * 0.92, size.height * 0.08)
      ..quadraticBezierTo(size.width * 0.96, size.height * 0.72, size.width * 0.52, size.height * 0.92)
      ..close();

    canvas.drawPath(leftLeaf, leftPaint);
    canvas.drawPath(rightLeaf, rightPaint);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

/// 3-point crown vector emblem matching the Premium Access strip.
class _CrownIconPainter extends CustomPainter {
  final Color color;
  const _CrownIconPainter({required this.color});

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.fill;

    final path = Path()
      ..moveTo(size.width * 0.08, size.height * 0.86)
      ..lineTo(0, size.height * 0.25)
      ..lineTo(size.width * 0.28, size.height * 0.56)
      ..lineTo(size.width * 0.50, size.height * 0.08)
      ..lineTo(size.width * 0.72, size.height * 0.56)
      ..lineTo(size.width, size.height * 0.25)
      ..lineTo(size.width * 0.92, size.height * 0.86)
      ..close();

    canvas.drawPath(path, paint);
    canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromLTWH(size.width * 0.10, size.height * 0.90, size.width * 0.80, size.height * 0.12),
        const Radius.circular(2),
      ),
      paint,
    );
  }

  @override
  bool shouldRepaint(covariant _CrownIconPainter oldDelegate) => oldDelegate.color != color;
}

/// Curved green brush swoop underline beneath hero subheading.
class _CurvedSwoopPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = const Color(0xFF08783F)
      ..style = PaintingStyle.fill;

    final path = Path()
      ..moveTo(0, size.height * 0.85)
      ..quadraticBezierTo(size.width * 0.45, 0, size.width, size.height * 0.35)
      ..quadraticBezierTo(size.width * 0.48, size.height * 0.42, 0, size.height * 0.98)
      ..close();

    canvas.drawPath(path, paint);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}
