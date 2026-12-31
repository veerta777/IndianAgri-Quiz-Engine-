import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_styles.dart';
import '../../../core/storage/offline_course_store.dart';
import '../../../core/theme/display_mode_provider.dart';
import '../../../core/utils/safe_parse.dart';
import '../../../core/widgets/state_views.dart';
import '../../quiz_cbt/screens/quiz_instructions_screen.dart';
import '../../subscriptions/screens/subscription_plans_screen.dart';
import '../widgets/course_chapter_webview.dart';
import '../widgets/course_html_renderer.dart';

/// Live Course Catalog screen synced directly with WordPress IAQ Courses.
class CoursesScreen extends StatefulWidget {
  const CoursesScreen({super.key});

  @override
  State<CoursesScreen> createState() => _CoursesScreenState();
}

class _CoursesScreenState extends State<CoursesScreen> with WidgetsBindingObserver {
  bool _isLoading = true;
  bool _isOffline = false;
  String? _error;
  List<dynamic> _courses = [];
  String _searchQuery = '';
  String _selectedCat = 'all';
  final TextEditingController _searchController = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _fetchCourses(forceRefresh: false);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _searchController.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && mounted) {
      _fetchCourses(forceRefresh: false, silent: true);
    }
  }

  Future<void> _fetchCourses({bool forceRefresh = false, bool silent = false}) async {
    final cached = !forceRefresh ? ApiClient.getCached(ApiEndpoints.courses) : null;
    if (cached is List<dynamic> && cached.isNotEmpty) {
      setState(() {
        _courses = cached;
        _isLoading = false;
        _isOffline = false;
        _error = null;
      });
    } else if (!silent) {
      setState(() {
        _isLoading = true;
        _error = null;
      });
    }
    try {
      final res = await ApiClient.get(ApiEndpoints.courses, forceRefresh: forceRefresh);
      if (!mounted) return;
      if (res is List<dynamic>) {
        OfflineCourseStore.saveCatalog(res);
        OfflineCourseStore.flushPendingCompletions();
        setState(() {
          _courses = res;
          _isOffline = false;
          _isLoading = false;
        });
        return;
      }
      setState(() {
        _courses = [];
        _isOffline = false;
        _isLoading = false;
      });
    } catch (e) {
      final offline = await OfflineCourseStore.getCatalog();
      if (!mounted) return;
      if (offline != null && offline.isNotEmpty) {
        setState(() {
          _courses = offline;
          _isOffline = true;
          _isLoading = false;
          _error = null;
        });
        return;
      }
      if (_courses.isEmpty) {
        setState(() {
          _error = e.toString();
          _isLoading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: const Text('Courses & Study Programs', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16.5)),
      ),
      body: Column(
        children: [
          if (_isOffline) _buildOfflineNotice('Offline Mode — showing saved courses'),
          Expanded(child: _buildBody()),
        ],
      ),
    );
  }

  Widget _buildOfflineNotice(String msg) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
      color: const Color(0xFF92400E),
      child: Row(
        children: [
          const Icon(Icons.cloud_off_rounded, size: 15, color: Colors.white),
          const SizedBox(width: 8),
          Expanded(
            child: Text(msg, style: const TextStyle(color: Colors.white, fontSize: 11.8, fontWeight: FontWeight.w700)),
          ),
        ],
      ),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading live courses from website...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: () => _fetchCourses(forceRefresh: true));
    if (_courses.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _fetchCourses(forceRefresh: true),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const [
            SizedBox(height: 60),
            EmptyStateView(
              title: 'No Published Courses Yet',
              description: 'Courses published in WordPress Admin will automatically appear here.',
            ),
          ],
        ),
      );
    }

    final categories = <String>{};
    for (final raw in _courses) {
      if (raw is Map) {
        final cat = (raw['category'] ?? '').toString().trim();
        if (cat.isNotEmpty) categories.add(cat);
      }
    }

    final q = _searchQuery.trim().toLowerCase();
    final filtered = _courses.where((raw) {
      if (raw is! Map) return false;
      final cat = (raw['category'] ?? '').toString().trim();
      if (_selectedCat != 'all' && cat != _selectedCat) return false;
      if (q.isEmpty) return true;
      final title = (raw['title'] ?? '').toString().toLowerCase();
      final code = (raw['code'] ?? '').toString().toLowerCase();
      final desc = CourseHtmlRenderer.toPlainText((raw['description'] ?? '').toString()).toLowerCase();
      return title.contains(q) || code.contains(q) || desc.contains(q);
    }).toList();

    final isDark = AppColors.isDark(context);
    final isStudy = AppColors.isStudy(context);

    return RefreshIndicator(
      onRefresh: () => _fetchCourses(forceRefresh: true),
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        children: [
          Container(
            margin: const EdgeInsets.only(bottom: 14),
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              gradient: isDark
                  ? const LinearGradient(colors: [Color(0xFF1E293B), Color(0xFF132A22)], begin: Alignment.topLeft, end: Alignment.bottomRight)
                  : (isStudy
                      ? const LinearGradient(colors: [Color(0xFFFFFDF7), Color(0xFFEEF7EA)], begin: Alignment.topLeft, end: Alignment.bottomRight)
                      : const LinearGradient(colors: [Color(0xFFFFFFFF), Color(0xFFEDF9F1)], begin: Alignment.topLeft, end: Alignment.bottomRight)),
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: AppColors.borderOf(context)),
            ),
            child: Row(
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: Image.asset(
                    'assets/images/course_seedling_thumb.jpg',
                    width: 68,
                    height: 68,
                    fit: BoxFit.cover,
                    errorBuilder: (_, __, ___) => Container(
                      width: 68,
                      height: 68,
                      decoration: BoxDecoration(
                        gradient: AppColors.heroEmeraldGradient,
                        borderRadius: BorderRadius.circular(14),
                      ),
                      child: const Icon(Icons.menu_book_rounded, color: Colors.white, size: 32),
                    ),
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3.5),
                        decoration: BoxDecoration(
                          color: isDark ? AppColors.primary.withOpacity(0.22) : const Color(0xFFDCFCE7),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Text(
                          'ICAR 6th Deans’ Committee',
                          style: TextStyle(
                            color: isDark ? const Color(0xFF4ADE80) : const Color(0xFF0B6E38),
                            fontSize: 10.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        'Agricultural Courses',
                        style: TextStyle(fontSize: 18.5, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Digital textbook chapters, bilingual notes, diagrams & linked MCQs synced live with IndianAgriExam.com.',
                        style: TextStyle(fontSize: 11.5, color: AppColors.textSecondaryOf(context), height: 1.35),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),

          Container(
            margin: const EdgeInsets.only(bottom: 12),
            decoration: AppStyles.glassCardDecoration(context),
            child: TextField(
              controller: _searchController,
              onChanged: (v) => setState(() => _searchQuery = v),
              decoration: InputDecoration(
                hintText: 'Search courses or codes...',
                hintStyle: const TextStyle(fontSize: 13),
                prefixIcon: const Icon(Icons.search, size: 18, color: AppColors.primary),
                suffixIcon: _searchQuery.isNotEmpty
                    ? IconButton(
                        icon: const Icon(Icons.clear, size: 16),
                        onPressed: () {
                          _searchController.clear();
                          setState(() => _searchQuery = '');
                        },
                      )
                    : null,
                border: InputBorder.none,
                contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
              ),
            ),
          ),

          if (categories.length > 1)
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.only(bottom: 14),
              child: Row(
                children: [
                  _catChip('all', 'All Courses'),
                  ...categories.map((cat) => Padding(
                        padding: const EdgeInsets.only(left: 8),
                        child: _catChip(cat, cat),
                      )),
                ],
              ),
            ),

          if (filtered.isEmpty)
            const Padding(
              padding: EdgeInsets.only(top: 40),
              child: EmptyStateView(
                title: 'No Matching Courses',
                description: 'Try adjusting your search or category filter.',
              ),
            )
          else
            ...filtered.map((raw) => _buildCourseCard(Map<String, dynamic>.from(raw as Map))),
        ],
      ),
    );
  }

  Widget _catChip(String value, String label) {
    final active = _selectedCat == value;
    return ChoiceChip(
      label: Text(
        label,
        style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: active ? Colors.white : AppColors.textPrimaryOf(context)),
      ),
      selected: active,
      selectedColor: AppColors.primary,
      backgroundColor: AppColors.surfaceOf(context),
      onSelected: (_) => setState(() => _selectedCat = value),
    );
  }

  Widget _buildCourseCard(Map<String, dynamic> c) {
    final id = SafeParse.toInt(c['id']);
    final title = (c['title'] ?? 'Course').toString();
    final code = (c['code'] ?? '').toString();
    final category = (c['category'] ?? '').toString();
    final instructor = (c['instructor'] ?? '').toString();
    final accessType = (c['access_type'] ?? 'membership').toString().toLowerCase();
    final isFree = accessType == 'free';
    final semCount = SafeParse.toInt(c['semesters_count']);
    final subjCount = SafeParse.toInt(c['subjects_count']);
    final topicsCount = SafeParse.toInt(c['topics_count']);
    final pct = SafeParse.toInt(c['progress_pct']).clamp(0, 100);
    final lastTopic = SafeParse.toInt(c['last_topic_id']);
    final thumbUrl = (c['thumbnail_url'] ?? '').toString();

    final metaParts = <String>[];
    if (semCount > 1) metaParts.add('$semCount Semesters');
    metaParts.add('$subjCount ${subjCount == 1 ? 'Subject' : 'Subjects'}');
    metaParts.add('$topicsCount ${topicsCount == 1 ? 'Chapter' : 'Chapters'}');

    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      decoration: AppStyles.glassCardDecoration(context),
      child: Material(
        color: Colors.transparent,
        borderRadius: AppStyles.borderRadiusL,
        child: InkWell(
          borderRadius: AppStyles.borderRadiusL,
          onTap: () async {
            await Navigator.push(
              context,
              MaterialPageRoute(
                builder: (_) => CourseDetailScreen(courseId: id, title: title),
              ),
            );
            if (mounted) _fetchCourses(forceRefresh: false, silent: true);
          },
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (thumbUrl.startsWith('http'))
                ClipRRect(
                  borderRadius: const BorderRadius.vertical(top: Radius.circular(16)),
                  child: AspectRatio(
                    aspectRatio: 16 / 9,
                    child: Image.network(
                      thumbUrl,
                      width: double.infinity,
                      cacheWidth: 960,
                      fit: BoxFit.cover,
                      errorBuilder: (_, __, ___) => Container(
                        color: AppColors.primarySubtle,
                        child: const Center(child: Icon(Icons.menu_book_rounded, size: 42, color: AppColors.primary)),
                      ),
                    ),
                  ),
                ),
              Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          decoration: BoxDecoration(
                            color: isFree ? AppColors.primarySubtle : AppColors.warningAmberBg,
                            borderRadius: BorderRadius.circular(20),
                            border: Border.all(color: isFree ? const Color(0xFFBBF7D0) : const Color(0xFFFDE68A)),
                          ),
                          child: Text(
                            isFree ? 'Free Course' : 'Membership',
                            style: TextStyle(
                              fontSize: 11,
                              fontWeight: FontWeight.bold,
                              color: isFree ? AppColors.primaryDark : AppColors.warningAmber,
                            ),
                          ),
                        ),
                        if (category.isNotEmpty) ...[
                          const SizedBox(width: 6),
                          Flexible(
                            child: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                              decoration: BoxDecoration(
                                color: AppColors.canvasOf(context),
                                borderRadius: BorderRadius.circular(20),
                                border: Border.all(color: AppColors.borderOf(context)),
                              ),
                              child: Text(
                                category,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(fontSize: 11, color: AppColors.textSecondaryOf(context), fontWeight: FontWeight.w600),
                              ),
                            ),
                          ),
                        ],
                        if (code.isNotEmpty) ...[
                          const Spacer(),
                          Text(code, style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: AppColors.primary)),
                        ],
                      ],
                    ),
                    const SizedBox(height: 10),
                    Text(
                      title,
                      style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, height: 1.3, color: AppColors.textPrimaryOf(context)),
                    ),
                    const SizedBox(height: 5),
                    Text(
                      metaParts.join(' • '),
                      style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context), fontWeight: FontWeight.w600),
                    ),
                    if (instructor.isNotEmpty) ...[
                      const SizedBox(height: 3),
                      Text('By $instructor', style: TextStyle(fontSize: 11.5, color: AppColors.textSecondaryOf(context))),
                    ],
                    if (topicsCount > 0) ...[
                      const SizedBox(height: 12),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Text('Your Progress', style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: AppColors.textSecondaryOf(context))),
                          Text('$pct%', style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.bold, color: AppColors.primary)),
                        ],
                      ),
                      const SizedBox(height: 5),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(6),
                        child: LinearProgressIndicator(
                          value: pct / 100.0,
                          minHeight: 6,
                          backgroundColor: AppColors.isDark(context) ? Colors.white12 : const Color(0xFFE2E8F0),
                          valueColor: const AlwaysStoppedAnimation<Color>(AppColors.primary),
                        ),
                      ),
                    ],
                    const SizedBox(height: 14),
                    SizedBox(
                      width: double.infinity,
                      child: ElevatedButton.icon(
                        onPressed: () async {
                          await Navigator.push(
                            context,
                            MaterialPageRoute(
                              builder: (_) => CourseDetailScreen(courseId: id, title: title),
                            ),
                          );
                          if (mounted) _fetchCourses(forceRefresh: false, silent: true);
                        },
                        icon: Icon(lastTopic > 0 ? Icons.play_arrow_rounded : Icons.menu_book_rounded, size: 17, color: Colors.white),
                        label: Text(
                          lastTopic > 0 ? 'Continue Learning' : 'Explore Course',
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Colors.white),
                        ),
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.primary,
                          padding: const EdgeInsets.symmetric(vertical: 11.5),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Ordered chapter reference passed into the reader for dynamic numbering & Prev/Next navigation.
class _ChapterRef {
  final int id;
  final int number;
  final String title;
  final String subjectTitle;
  final bool isLocked;
  final bool isCompleted;

  const _ChapterRef({
    required this.id,
    required this.number,
    required this.title,
    required this.subjectTitle,
    required this.isLocked,
    required this.isCompleted,
  });
}

/// Premium Course Overview & Curriculum screen (Course Info + Course Content tabs).
class CourseDetailScreen extends StatefulWidget {
  final int courseId;
  final String title;

  const CourseDetailScreen({super.key, required this.courseId, required this.title});

  @override
  State<CourseDetailScreen> createState() => _CourseDetailScreenState();
}

class _CourseDetailScreenState extends State<CourseDetailScreen> {
  bool _isLoading = true;
  bool _isOffline = false;
  String? _error;
  Map<String, dynamic>? _course;
  Map<String, dynamic> _access = {};
  Map<String, dynamic> _curriculum = {};
  Set<int> _downloadedIds = {};
  final Set<int> _downloadingTopics = {};
  final Set<String> _downloadingSubjects = {};

  int _activeTab = 1; // 0 = Course Info, 1 = Course Content (defaults to Content if description empty)
  bool _showFullAbout = false;
  bool _expandAll = false;
  String _chapterSearch = '';
  final TextEditingController _searchCtrl = TextEditingController();
  final GlobalKey _syllabusTabKey = GlobalKey();
  final Set<String> _expandedSubjects = {};

  void _jumpToSyllabus() {
    setState(() => _activeTab = 1);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final ctx = _syllabusTabKey.currentContext;
      if (ctx != null) {
        Scrollable.ensureVisible(
          ctx,
          duration: const Duration(milliseconds: 380),
          curve: Curves.easeOutCubic,
          alignment: 0.04,
        );
      }
    });
  }

  @override
  void initState() {
    super.initState();
    _loadDownloadedIds();
    _fetchDetails();
  }

  Future<void> _loadDownloadedIds() async {
    final ids = await OfflineCourseStore.getDownloadedTopicIds();
    if (mounted) {
      setState(() => _downloadedIds = ids);
    }
  }

  Future<void> _downloadSingleTopic(int topicId, {bool silent = false}) async {
    if (topicId <= 0 || _downloadingTopics.contains(topicId)) return;
    setState(() => _downloadingTopics.add(topicId));
    try {
      final res = await ApiClient.get(ApiEndpoints.courseTopic(topicId), forceRefresh: false);
      if (res is Map<String, dynamic>) {
        if (res['access_denied'] == true) {
          await OfflineCourseStore.deleteTopic(topicId);
          if (!silent && mounted) {
            ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(content: Text('Membership required to save this chapter offline.')),
            );
          }
        } else {
          await OfflineCourseStore.saveTopic(topicId, res, markDownloaded: true);
          _downloadedIds.add(topicId);
          if (!silent && mounted) {
            ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(
                content: Text('Saved privately inside app for offline reading.'),
                backgroundColor: AppColors.primary,
                duration: Duration(seconds: 2),
              ),
            );
          }
        }
      }
    } catch (_) {
      if (!silent && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Connect to internet to download this chapter.')),
        );
      }
    } finally {
      if (mounted) {
        setState(() => _downloadingTopics.remove(topicId));
      }
    }
  }

  Future<void> _downloadSubject(String subjKey, String subjName, List<Map<String, dynamic>> topics) async {
    if (_downloadingSubjects.contains(subjKey)) return;
    final unlocked = topics.where((t) => !SafeParse.toBool(t['is_locked'])).toList();
    if (unlocked.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Membership required to download chapters in this subject.')),
      );
      return;
    }
    setState(() => _downloadingSubjects.add(subjKey));
    int savedCount = 0;
    for (final tp in unlocked) {
      final tId = SafeParse.toInt(tp['id']);
      if (tId <= 0) continue;
      if (_downloadedIds.contains(tId)) {
        savedCount++;
        continue;
      }
      await _downloadSingleTopic(tId, silent: true);
      if (_downloadedIds.contains(tId)) savedCount++;
    }
    if (mounted) {
      setState(() => _downloadingSubjects.remove(subjKey));
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('$subjName: $savedCount / ${unlocked.length} chapters saved offline.'),
          backgroundColor: AppColors.primary,
          duration: const Duration(seconds: 3),
        ),
      );
    }
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _fetchDetails({bool forceRefresh = false, bool silent = false}) async {
    final url = ApiEndpoints.courseDetails(widget.courseId);
    final cached = !forceRefresh ? ApiClient.getCached(url) : null;
    if (cached is Map<String, dynamic>) {
      _applyDetailsResponse(cached);
    } else if (!silent) {
      setState(() {
        _isLoading = true;
        _error = null;
      });
    }
    try {
      final res = await ApiClient.get(url, forceRefresh: forceRefresh);
      if (!mounted) return;
      if (res is Map<String, dynamic>) {
        OfflineCourseStore.saveCourseDetails(widget.courseId, res);
        OfflineCourseStore.flushPendingCompletions();
        _isOffline = false;
        _applyDetailsResponse(res);
        return;
      }
      if (_course == null) {
        setState(() {
          _error = 'Invalid course response.';
          _isLoading = false;
        });
      }
    } catch (e) {
      final offline = await OfflineCourseStore.getCourseDetails(widget.courseId);
      if (!mounted) return;
      if (offline != null) {
        _isOffline = true;
        _applyDetailsResponse(offline);
        return;
      }
      if (_course == null) {
        setState(() {
          _error = e.toString();
          _isLoading = false;
        });
      }
    }
  }

  void _applyDetailsResponse(Map<String, dynamic> res) {
    final courseMap = res['course'] is Map ? Map<String, dynamic>.from(res['course'] as Map) : null;
    final currMap = res['curriculum'] is Map ? Map<String, dynamic>.from(res['curriculum'] as Map) : <String, dynamic>{};
    final desc = (courseMap?['description'] ?? '').toString().trim();

    // Expand first subject by default
    final sems = (currMap['semesters'] as List<dynamic>? ?? const []).whereType<Map>().toList();
    final initExpanded = <String>{};
    if (sems.isNotEmpty) {
      final firstSubjs = (sems.first['subjects'] as List<dynamic>? ?? const []).whereType<Map>().toList();
      if (firstSubjs.isNotEmpty) {
        initExpanded.add('${firstSubjs.first['id'] ?? '0-0'}');
      }
    }

    setState(() {
      _course = courseMap;
      _access = res['access'] is Map ? Map<String, dynamic>.from(res['access'] as Map) : {};
      _curriculum = currMap;
      if (_expandedSubjects.isEmpty) _expandedSubjects.addAll(initExpanded);
      if (_isLoading) _activeTab = desc.isNotEmpty ? 0 : 1;
      _isLoading = false;
    });
  }

  List<_ChapterRef> _buildOrderedChapters(List<Map<String, dynamic>> semesters) {
    final ordered = <_ChapterRef>[];
    for (final sem in semesters) {
      final subjects = (sem['subjects'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
      for (final subj in subjects) {
        final subjTitle = (subj['title'] ?? subj['name'] ?? 'Subject').toString();
        final units = (subj['units'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
        int chapterNum = 0; // Restart numbering from 1 for every subject!
        for (final unit in units) {
          final topics = (unit['topics'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
          for (final tp in topics) {
            chapterNum++;
            ordered.add(_ChapterRef(
              id: SafeParse.toInt(tp['id']),
              number: chapterNum,
              title: CourseHtmlRenderer.stripHeadingPrefix((tp['title'] ?? 'Chapter').toString()),
              subjectTitle: subjTitle,
              isLocked: SafeParse.toBool(tp['is_locked']),
              isCompleted: SafeParse.toBool(tp['is_completed']),
            ));
          }
        }
      }
    }
    return ordered;
  }

  void _openChapter(_ChapterRef ch, List<_ChapterRef> allChapters) async {
    if (ch.isLocked) {
      Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()));
      return;
    }
    await Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => CourseTopicReaderScreen(
          topicId: ch.id,
          title: ch.title,
          chapterNumber: ch.number,
          subjectTitle: ch.subjectTitle,
          orderedChapters: allChapters,
        ),
      ),
    );
    if (mounted) _fetchDetails(forceRefresh: false, silent: true);
  }

  @override
  Widget build(BuildContext context) {
    final displayTitle = (_course?['title'] ?? widget.title).toString();
    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: Text(displayTitle, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15.5)),
      ),
      body: Column(
        children: [
          if (_isOffline)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
              color: const Color(0xFF92400E),
              child: const Row(
                children: [
                  Icon(Icons.cloud_off_rounded, size: 15, color: Colors.white),
                  SizedBox(width: 8),
                  Expanded(
                    child: Text('Offline Mode — showing saved syllabus & chapters', style: TextStyle(color: Colors.white, fontSize: 11.8, fontWeight: FontWeight.w700)),
                  ),
                ],
              ),
            ),
          Expanded(child: _buildBody()),
        ],
      ),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading course curriculum...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: _fetchDetails);

    final stats = _curriculum['stats'] is Map ? Map<String, dynamic>.from(_curriculum['stats'] as Map) : <String, dynamic>{};
    final semesters = (_curriculum['semesters'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final allChapters = _buildOrderedChapters(semesters);

    final totalSubjects = semesters.fold<int>(0, (acc, s) => acc + ((s['subjects'] as List<dynamic>? ?? const []).length));
    final totalTopics = SafeParse.toInt(stats['total_topics']) > 0 ? SafeParse.toInt(stats['total_topics']) : allChapters.length;
    final doneTopics = SafeParse.toInt(stats['completed_topics']);
    final pct = SafeParse.toInt(stats['progress_pct']).clamp(0, 100);
    final allowed = _access['allowed'] == true;
    final accessType = (_course?['access_type'] ?? 'membership').toString().toLowerCase();
    final isFree = accessType == 'free';
    final category = (_course?['category'] ?? '').toString().trim();
    final instructor = (_course?['instructor'] ?? '').toString().trim();
    final thumbUrl = (_course?['thumbnail_url'] ?? '').toString().trim();
    final rawDesc = (_course?['description'] ?? '').toString().trim();

    final firstUnread = allChapters.firstWhere(
      (c) => !c.isCompleted && !c.isLocked,
      orElse: () => allChapters.isNotEmpty
          ? allChapters.first
          : const _ChapterRef(id: 0, number: 1, title: '', subjectTitle: '', isLocked: true, isCompleted: false),
    );

    return RefreshIndicator(
      onRefresh: () => _fetchDetails(forceRefresh: true),
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        children: [
          _buildHeroCard(
            title: (_course?['title'] ?? widget.title).toString(),
            category: category,
            instructor: instructor,
            isFree: isFree,
            allowed: allowed,
            thumbUrl: thumbUrl,
            totalSubjects: totalSubjects,
            totalChapters: totalTopics,
            doneChapters: doneTopics,
            pct: pct,
            onPrimaryAction: () {
              if (!allowed) {
                Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()));
              } else if (firstUnread.id > 0) {
                _openChapter(firstUnread, allChapters);
              } else {
                setState(() => _activeTab = 1);
              }
            },
          ),

          // Pill Tabs: Course Info | Course Content
          Container(
            key: _syllabusTabKey,
            margin: const EdgeInsets.only(bottom: 14),
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(
              color: AppColors.surfaceOf(context),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: AppColors.borderOf(context)),
            ),
            child: Row(
              children: [
                _tabPill(0, Icons.info_outline_rounded, 'Course Info', null),
                _tabPill(1, Icons.menu_book_rounded, 'Course Content', '$totalTopics'),
              ],
            ),
          ),

          if (_activeTab == 0)
            _buildCourseInfoCard(rawDesc)
          else
            _buildCurriculumView(semesters, allChapters),
        ],
      ),
    );
  }

  Widget _buildHeroCard({
    required String title,
    required String category,
    required String instructor,
    required bool isFree,
    required bool allowed,
    required String thumbUrl,
    required int totalSubjects,
    required int totalChapters,
    required int doneChapters,
    required int pct,
    required VoidCallback onPrimaryAction,
  }) {
    final isDark = AppColors.isDark(context);
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      decoration: BoxDecoration(
        gradient: isDark
            ? const LinearGradient(colors: [Color(0xFF132A22), Color(0xFF0F172A)], begin: Alignment.topLeft, end: Alignment.bottomRight)
            : const LinearGradient(colors: [Color(0xFF08783F), Color(0xFF0B5E34)], begin: Alignment.topLeft, end: Alignment.bottomRight),
        borderRadius: BorderRadius.circular(18),
        boxShadow: [
          BoxShadow(
            color: const Color(0xFF08783F).withOpacity(isDark ? 0.16 : 0.22),
            blurRadius: 16,
            offset: const Offset(0, 6),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (thumbUrl.startsWith('http'))
            ClipRRect(
              borderRadius: const BorderRadius.vertical(top: Radius.circular(18)),
              child: AspectRatio(
                aspectRatio: 16 / 9,
                child: Image.network(
                  thumbUrl,
                  width: double.infinity,
                  cacheWidth: 960,
                  fit: BoxFit.cover,
                  errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                ),
              ),
            ),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    if (category.isNotEmpty) _heroBadge(category),
                    _heroBadge(isFree ? 'Free Course' : 'Membership Course'),
                  ],
                ),
                const SizedBox(height: 10),
                Text(
                  title,
                  style: const TextStyle(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w800, height: 1.28),
                ),
                if (instructor.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text('By $instructor', style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 12, fontWeight: FontWeight.w500)),
                ],
                const SizedBox(height: 12),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _heroStatPill(Icons.layers_outlined, '$totalSubjects Subjects'),
                    _heroStatPill(Icons.description_outlined, '$totalChapters Chapters'),
                    _heroStatPill(Icons.trending_up_rounded, '$pct% Done'),
                  ],
                ),
                const SizedBox(height: 12),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text('$doneChapters of $totalChapters chapters completed', style: const TextStyle(color: Color(0xFFECFDF5), fontSize: 11.5, fontWeight: FontWeight.w600)),
                    Text('$pct%', style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w800)),
                  ],
                ),
                const SizedBox(height: 6),
                ClipRRect(
                  borderRadius: BorderRadius.circular(6),
                  child: LinearProgressIndicator(
                    value: pct / 100.0,
                    minHeight: 7,
                    backgroundColor: Colors.white24,
                    valueColor: const AlwaysStoppedAnimation<Color>(Color(0xFF86EFAC)),
                  ),
                ),
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(
                      child: ElevatedButton.icon(
                        onPressed: onPrimaryAction,
                        icon: Icon(
                          allowed ? Icons.play_arrow_rounded : Icons.workspace_premium_rounded,
                          size: 18,
                          color: const Color(0xFF065F31),
                        ),
                        label: Text(
                          allowed ? (doneChapters > 0 ? 'Continue Learning' : 'Start Learning') : 'Unlock with Membership',
                          style: const TextStyle(color: Color(0xFF065F31), fontWeight: FontWeight.w800, fontSize: 13),
                        ),
                        style: ElevatedButton.styleFrom(
                          backgroundColor: Colors.white,
                          padding: const EdgeInsets.symmetric(vertical: 12),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(11)),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    OutlinedButton(
                      onPressed: _jumpToSyllabus,
                      style: OutlinedButton.styleFrom(
                        side: const BorderSide(color: Colors.white54),
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(11)),
                      ),
                      child: const Text('Syllabus', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12.5)),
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

  Widget _heroBadge(String label) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3.5),
      decoration: BoxDecoration(
        color: Colors.white.withOpacity(0.18),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: Colors.white24),
      ),
      child: Text(label, style: const TextStyle(color: Colors.white, fontSize: 10.5, fontWeight: FontWeight.w700)),
    );
  }

  Widget _heroStatPill(IconData icon, String label) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: Colors.black.withOpacity(0.18),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 13.5, color: const Color(0xFFBBF7D0)),
          const SizedBox(width: 5),
          Text(label, style: const TextStyle(color: Colors.white, fontSize: 11.5, fontWeight: FontWeight.w600)),
        ],
      ),
    );
  }

  Widget _tabPill(int index, IconData icon, String label, String? badge) {
    final active = _activeTab == index;
    return Expanded(
      child: InkWell(
        borderRadius: BorderRadius.circular(10),
        onTap: () => setState(() => _activeTab = index),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 10),
          decoration: BoxDecoration(
            color: active ? AppColors.primary : Colors.transparent,
            borderRadius: BorderRadius.circular(10),
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(icon, size: 16, color: active ? Colors.white : AppColors.textSecondaryOf(context)),
              const SizedBox(width: 6),
              Text(
                label,
                style: TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                  color: active ? Colors.white : AppColors.textPrimaryOf(context),
                ),
              ),
              if (badge != null) ...[
                const SizedBox(width: 6),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 1.5),
                  decoration: BoxDecoration(
                    color: active ? Colors.white24 : AppColors.primarySubtle,
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Text(
                    badge,
                    style: TextStyle(
                      fontSize: 10.5,
                      fontWeight: FontWeight.w800,
                      color: active ? Colors.white : AppColors.primaryDark,
                    ),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildCourseInfoCard(String rawHtml) {
    if (rawHtml.isEmpty) {
      return Container(
        padding: const EdgeInsets.all(20),
        decoration: AppStyles.glassCardDecoration(context),
        child: Text(
          'Course syllabus and reading chapters are available under the Course Content tab.',
          style: TextStyle(fontSize: 13.5, color: AppColors.textSecondaryOf(context)),
        ),
      );
    }

    final plainLen = CourseHtmlRenderer.toPlainText(rawHtml).length;
    final needsClamp = plainLen > 420 || rawHtml.toLowerCase().contains('<table') || rawHtml.toLowerCase().contains('<ul');

    return Container(
      decoration: AppStyles.glassCardDecoration(context),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(height: 4, color: AppColors.primary),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.all(7),
                      decoration: BoxDecoration(
                        color: AppColors.primarySubtle,
                        borderRadius: BorderRadius.circular(9),
                      ),
                      child: const Icon(Icons.menu_book_rounded, size: 17, color: AppColors.primaryDark),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        'About This Course',
                        style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                      ),
                    ),
                    Text(
                      '${(plainLen / 180).ceil().clamp(1, 15)} min read',
                      style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.textSecondaryOf(context)),
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                if (needsClamp && !_showFullAbout)
                  ConstrainedBox(
                    constraints: const BoxConstraints(maxHeight: 280),
                    child: ClipRect(
                      child: Stack(
                        children: [
                          SingleChildScrollView(
                            physics: const NeverScrollableScrollPhysics(),
                            child: CourseHtmlRenderer(html: rawHtml, compactMode: true, baseFontSize: 13.8),
                          ),
                          Positioned(
                            left: 0,
                            right: 0,
                            bottom: 0,
                            height: 68,
                            child: DecoratedBox(
                              decoration: BoxDecoration(
                                gradient: LinearGradient(
                                  begin: Alignment.topCenter,
                                  end: Alignment.bottomCenter,
                                  colors: [
                                    AppColors.surfaceOf(context).withOpacity(0.0),
                                    AppColors.surfaceOf(context),
                                  ],
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  )
                else
                  CourseHtmlRenderer(html: rawHtml, compactMode: true, baseFontSize: 13.8),
                if (needsClamp) ...[
                  const SizedBox(height: 12),
                  Align(
                    alignment: Alignment.centerLeft,
                    child: TextButton.icon(
                      onPressed: () => setState(() => _showFullAbout = !_showFullAbout),
                      icon: Icon(_showFullAbout ? Icons.keyboard_arrow_up_rounded : Icons.keyboard_arrow_down_rounded, size: 18, color: AppColors.primary),
                      label: Text(
                        _showFullAbout ? 'Show Less' : 'Show More Details',
                        style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w800, fontSize: 12.5),
                      ),
                      style: TextButton.styleFrom(
                        backgroundColor: AppColors.primarySubtle,
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildCurriculumView(List<Map<String, dynamic>> semesters, List<_ChapterRef> allChapters) {
    if (semesters.isEmpty) {
      return const EmptyStateView(
        title: 'No Curriculum Published Yet',
        description: 'Subjects and chapters added to this course will appear here automatically.',
      );
    }

    final allSubjects = <Map<String, dynamic>>[];
    for (final sem in semesters) {
      final subjects = (sem['subjects'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
      allSubjects.addAll(subjects);
    }

    final q = _chapterSearch.trim().toLowerCase();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Search + Expand All bar
        Row(
          children: [
            Expanded(
              child: Container(
                decoration: AppStyles.glassCardDecoration(context),
                child: TextField(
                  controller: _searchCtrl,
                  onChanged: (v) => setState(() => _chapterSearch = v),
                  decoration: InputDecoration(
                    hintText: 'Search chapters or subjects...',
                    hintStyle: const TextStyle(fontSize: 12.5),
                    prefixIcon: const Icon(Icons.search, size: 18, color: AppColors.primary),
                    suffixIcon: _chapterSearch.isNotEmpty
                        ? IconButton(
                            icon: const Icon(Icons.clear, size: 15),
                            onPressed: () {
                              _searchCtrl.clear();
                              setState(() => _chapterSearch = '');
                            },
                          )
                        : null,
                    border: InputBorder.none,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
                  ),
                ),
              ),
            ),
            const SizedBox(width: 8),
            TextButton(
              onPressed: () {
                setState(() {
                  _expandAll = !_expandAll;
                  _expandedSubjects.clear();
                  if (_expandAll) {
                    for (int i = 0; i < allSubjects.length; i++) {
                      _expandedSubjects.add('${allSubjects[i]['id'] ?? i}');
                    }
                  }
                });
              },
              style: TextButton.styleFrom(
                backgroundColor: AppColors.surfaceOf(context),
                side: BorderSide(color: AppColors.borderOf(context)),
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
              ),
              child: Text(
                _expandAll ? 'Collapse' : 'Expand All',
                style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: AppColors.textPrimaryOf(context)),
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),

        ...allSubjects.asMap().entries.map((entry) {
          final sIdx = entry.key;
          final subj = entry.value;
          final subjKey = '${subj['id'] ?? sIdx}';
          final subjName = (subj['title'] ?? subj['name'] ?? 'Subject').toString();
          final units = (subj['units'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();

          final topics = <Map<String, dynamic>>[];
          int chapterNum = 0;
          for (final u in units) {
            final uTopics = (u['topics'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
            for (final tp in uTopics) {
              chapterNum++;
              final cleanTitle = CourseHtmlRenderer.stripHeadingPrefix((tp['title'] ?? 'Chapter').toString());
              final matches = q.isEmpty || subjName.toLowerCase().contains(q) || cleanTitle.toLowerCase().contains(q);
              if (matches) {
                topics.add({...tp, '_num': chapterNum, '_cleanTitle': cleanTitle});
              }
            }
          }

          if (q.isNotEmpty && topics.isEmpty) return const SizedBox.shrink();

          final isExpanded = q.isNotEmpty || _expandedSubjects.contains(subjKey);
          final doneCount = topics.where((t) => SafeParse.toBool(t['is_completed'])).length;
          final totalInSubj = chapterNum;
          final pct = totalInSubj > 0 ? ((doneCount * 100) / totalInSubj).round() : SafeParse.toInt(subj['progress_pct']).clamp(0, 100);
          final badgeNum = (sIdx + 1).toString().padLeft(2, '0');

          return Container(
            margin: const EdgeInsets.only(bottom: 12),
            decoration: AppStyles.glassCardDecoration(context),
            clipBehavior: Clip.antiAlias,
            child: Column(
              children: [
                InkWell(
                  onTap: () {
                    setState(() {
                      if (isExpanded) {
                        _expandedSubjects.remove(subjKey);
                      } else {
                        _expandedSubjects.add(subjKey);
                      }
                    });
                  },
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
                    color: isExpanded
                        ? (AppColors.isDark(context) ? const Color(0xFF132A22) : const Color(0xFFF0FAF4))
                        : Colors.transparent,
                    child: Row(
                      children: [
                        Container(
                          width: 30,
                          height: 26,
                          alignment: Alignment.center,
                          decoration: BoxDecoration(
                            color: isExpanded ? AppColors.primary : AppColors.primarySubtle,
                            borderRadius: BorderRadius.circular(7),
                          ),
                          child: Text(
                            badgeNum,
                            style: TextStyle(
                              fontSize: 11.5,
                              fontWeight: FontWeight.w800,
                              color: isExpanded ? Colors.white : AppColors.primaryDark,
                            ),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                subjName,
                                style: TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '$doneCount / $totalInSubj chapters • $pct%',
                                style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.textSecondaryOf(context)),
                              ),
                            ],
                          ),
                        ),
                        // One-tap Download Subject for offline study
                        Builder(
                          builder: (_) {
                            final unlockedIds = topics
                                .where((t) => !SafeParse.toBool(t['is_locked']))
                                .map((t) => SafeParse.toInt(t['id']))
                                .where((id) => id > 0)
                                .toList();
                            final allSaved = unlockedIds.isNotEmpty && unlockedIds.every((id) => _downloadedIds.contains(id));
                            final isBusy = _downloadingSubjects.contains(subjKey);
                            if (isBusy) {
                              return const Padding(
                                padding: EdgeInsets.symmetric(horizontal: 10),
                                child: SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2)),
                              );
                            }
                            return IconButton(
                              tooltip: allSaved ? 'Saved Offline' : 'Download Subject for Offline',
                              visualDensity: VisualDensity.compact,
                              onPressed: unlockedIds.isEmpty ? null : () => _downloadSubject(subjKey, subjName, topics),
                              icon: Icon(
                                allSaved ? Icons.offline_pin_rounded : Icons.download_for_offline_outlined,
                                size: 21,
                                color: allSaved ? AppColors.correctGreen : AppColors.primary,
                              ),
                            );
                          },
                        ),
                        Icon(
                          isExpanded ? Icons.keyboard_arrow_up_rounded : Icons.keyboard_arrow_down_rounded,
                          color: AppColors.textSecondaryOf(context),
                        ),
                      ],
                    ),
                  ),
                ),
                if (isExpanded)
                  Column(
                    children: topics.asMap().entries.map((te) {
                      final tp = te.value;
                      final numVal = SafeParse.toInt(tp['_num']);
                      final chRef = _ChapterRef(
                        id: SafeParse.toInt(tp['id']),
                        number: numVal,
                        title: (tp['_cleanTitle'] ?? 'Chapter').toString(),
                        subjectTitle: subjName,
                        isLocked: SafeParse.toBool(tp['is_locked']),
                        isCompleted: SafeParse.toBool(tp['is_completed']),
                      );
                      final estMins = SafeParse.toInt(tp['estimated_minutes']);
                      final isFreePreview = SafeParse.toBool(tp['is_free_preview']);
                      final isLast = te.key == topics.length - 1;

                      return Container(
                        decoration: BoxDecoration(
                          border: Border(
                            top: BorderSide(color: AppColors.borderOf(context).withOpacity(0.65), width: 0.7),
                          ),
                        ),
                        child: ListTile(
                          dense: true,
                          contentPadding: EdgeInsets.fromLTRB(14, 4, 12, isLast ? 6 : 4),
                          leading: Container(
                            width: 26,
                            height: 26,
                            alignment: Alignment.center,
                            decoration: BoxDecoration(
                              color: chRef.isCompleted
                                  ? AppColors.correctGreen.withOpacity(0.14)
                                  : (chRef.isLocked ? AppColors.warningAmberBg : AppColors.canvasOf(context)),
                              borderRadius: BorderRadius.circular(7),
                              border: Border.all(
                                color: chRef.isCompleted ? AppColors.correctGreen : AppColors.borderOf(context),
                              ),
                            ),
                            child: chRef.isCompleted
                                ? const Icon(Icons.check_rounded, size: 15, color: AppColors.correctGreen)
                                : Text(
                                    numVal.toString().padLeft(2, '0'),
                                    style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, color: AppColors.textSecondaryOf(context)),
                                  ),
                          ),
                          title: Text(
                            chRef.title,
                            style: TextStyle(
                              fontSize: 13.3,
                              fontWeight: FontWeight.w600,
                              color: AppColors.textPrimaryOf(context),
                              height: 1.3,
                            ),
                          ),
                          subtitle: (estMins > 0 || (isFreePreview && !chRef.isLocked))
                              ? Wrap(
                                  spacing: 8,
                                  children: [
                                    if (estMins > 0) Text('$estMins min read', style: TextStyle(fontSize: 11, color: AppColors.textSecondaryOf(context))),
                                    if (isFreePreview && !chRef.isLocked)
                                      const Text('Free Preview', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, color: AppColors.primary)),
                                  ],
                                )
                              : null,
                          trailing: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              if (!chRef.isLocked)
                                _downloadingTopics.contains(chRef.id)
                                    ? const Padding(
                                        padding: EdgeInsets.symmetric(horizontal: 8),
                                        child: SizedBox(width: 15, height: 15, child: CircularProgressIndicator(strokeWidth: 2)),
                                      )
                                    : IconButton(
                                        tooltip: _downloadedIds.contains(chRef.id) ? 'Saved Offline' : 'Save Offline',
                                        visualDensity: VisualDensity.compact,
                                        constraints: const BoxConstraints(minWidth: 32, minHeight: 32),
                                        padding: EdgeInsets.zero,
                                        onPressed: () => _downloadSingleTopic(chRef.id),
                                        icon: Icon(
                                          _downloadedIds.contains(chRef.id) ? Icons.offline_pin_rounded : Icons.download_outlined,
                                          size: 18,
                                          color: _downloadedIds.contains(chRef.id) ? AppColors.correctGreen : AppColors.textSecondaryOf(context),
                                        ),
                                      ),
                              Icon(
                                chRef.isLocked ? Icons.lock_outline_rounded : Icons.chevron_right_rounded,
                                size: 18,
                                color: chRef.isLocked ? AppColors.warningAmber : AppColors.textSecondaryOf(context),
                              ),
                            ],
                          ),
                          onTap: () => _openChapter(chRef, allChapters),
                        ),
                      );
                    }).toList(),
                  ),
              ],
            ),
          );
        }),
      ],
    );
  }
}

/// Digital Textbook Chapter Reader with reading progress bar, bilingual EN/HI switch,
/// dynamic hierarchical numbering, collapsible TOC, calm textbook blocks, zoomable diagrams,
/// Previous/Next Chapter navigation, and linked practice MCQs.
class CourseTopicReaderScreen extends StatefulWidget {
  final int topicId;
  final String title;
  final int? chapterNumber;
  final String? subjectTitle;
  final List<_ChapterRef> orderedChapters;

  const CourseTopicReaderScreen({
    super.key,
    required this.topicId,
    required this.title,
    this.chapterNumber,
    this.subjectTitle,
    this.orderedChapters = const [],
  });

  @override
  State<CourseTopicReaderScreen> createState() => _CourseTopicReaderScreenState();
}

class _CourseTopicReaderScreenState extends State<CourseTopicReaderScreen> {
  final ScrollController _scrollController = ScrollController();
  final ValueNotifier<double> _readProgress = ValueNotifier<double>(0.03);

  bool _isLoading = true;
  bool _isOffline = false;
  bool _togglingComplete = false;
  bool _tocExpanded = false;
  String? _error;
  bool _accessDenied = false;
  String _accessReason = '';
  String _selectedLang = 'en';
  double _fontScale = 1.0;
  bool _revisionMode = false;
  double _initialScrollFraction = 0.0;
  double _lastSavedScroll = 0.0;
  bool _isBookmarked = false;
  Set<int> _bookmarkedIds = {};
  List<Map<String, dynamic>> _chapterNotes = [];
  Map<String, dynamic> _topic = {};

  String _cachedTocKey = '';
  List<CourseTocItem> _cachedToc = const [];

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
    _loadReaderPrefs();
    _fetchTopic();
  }

  Future<void> _loadReaderPrefs() async {
    final savedScroll = await OfflineCourseStore.getScrollProgress(widget.topicId);
    final bookmarks = await OfflineCourseStore.getBookmarkedTopicIds();
    final notes = await OfflineCourseStore.getChapterNotes(widget.topicId);
    if (!mounted) return;
    setState(() {
      _initialScrollFraction = savedScroll;
      _lastSavedScroll = savedScroll;
      _bookmarkedIds = bookmarks;
      _isBookmarked = bookmarks.contains(widget.topicId);
      _chapterNotes = notes;
    });
  }

  Future<void> _handleHighlight(String quote, bool withNote) async {
    String noteText = '';
    if (withNote) {
      final ctrl = TextEditingController();
      final result = await showDialog<String>(
        context: context,
        builder: (dCtx) => AlertDialog(
          title: const Text('Add Personal Note', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                padding: const EdgeInsets.all(9),
                decoration: BoxDecoration(
                  color: const Color(0xFFDCFCE7),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  quote,
                  maxLines: 3,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontSize: 12, color: Color(0xFF065F46), fontStyle: FontStyle.italic),
                ),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: ctrl,
                maxLines: 3,
                autofocus: true,
                decoration: const InputDecoration(
                  hintText: 'Write your quick exam note or memory tip...',
                  border: OutlineInputBorder(),
                ),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(dCtx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () => Navigator.pop(dCtx, ctrl.text.trim()),
              style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary),
              child: const Text('Save Note', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
            ),
          ],
        ),
      );
      ctrl.dispose();
      if (result == null) return;
      noteText = result;
    }

    final updated = await OfflineCourseStore.addChapterNote(
      widget.topicId,
      quote: quote,
      note: noteText,
      color: withNote ? 'green' : 'yellow',
    );
    if (!mounted) return;
    setState(() => _chapterNotes = updated);
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(withNote ? 'Highlight & note saved to My Notes.' : 'Highlighted & saved to My Notes.'),
        backgroundColor: AppColors.primary,
        duration: const Duration(seconds: 2),
      ),
    );
  }

  void _showReportSheet(String initialType) {
    String selectedType = initialType == 'error' ? 'error' : 'doubt';
    final msgCtrl = TextEditingController();
    bool submitting = false;

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetCtx) => StatefulBuilder(
        builder: (ctx, setSheetState) {
          return Padding(
            padding: EdgeInsets.only(bottom: MediaQuery.of(ctx).viewInsets.bottom),
            child: Container(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 20),
              decoration: BoxDecoration(
                color: AppColors.surfaceOf(ctx),
                borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
              ),
              child: SafeArea(
                top: false,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Center(
                      child: Container(
                        width: 42,
                        height: 4,
                        decoration: BoxDecoration(
                          color: AppColors.borderOf(ctx),
                          borderRadius: BorderRadius.circular(4),
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Text(
                          selectedType == 'error' ? 'Report Chapter Error' : 'Ask a Doubt',
                          style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(ctx)),
                        ),
                        const Spacer(),
                        IconButton(
                          onPressed: () => Navigator.pop(sheetCtx),
                          icon: const Icon(Icons.close_rounded, size: 22),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Row(
                      children: [
                        ChoiceChip(
                          label: Text(
                            'Ask a Doubt',
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                              color: selectedType == 'doubt' ? Colors.white : AppColors.textPrimaryOf(ctx),
                            ),
                          ),
                          selected: selectedType == 'doubt',
                          selectedColor: AppColors.primary,
                          onSelected: (_) => setSheetState(() => selectedType = 'doubt'),
                        ),
                        const SizedBox(width: 8),
                        ChoiceChip(
                          label: Text(
                            'Report Error',
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                              color: selectedType == 'error' ? Colors.white : AppColors.textPrimaryOf(ctx),
                            ),
                          ),
                          selected: selectedType == 'error',
                          selectedColor: const Color(0xFFDC2626),
                          onSelected: (_) => setSheetState(() => selectedType = 'error'),
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: msgCtrl,
                      maxLines: 4,
                      maxLength: 1000,
                      decoration: InputDecoration(
                        hintText: selectedType == 'error'
                            ? 'Mention the typo, wrong fact, or formatting issue...'
                            : 'Write your doubt clearly so our team can help you...',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                    ),
                    const SizedBox(height: 8),
                    SizedBox(
                      width: double.infinity,
                      child: ElevatedButton(
                        onPressed: submitting
                            ? null
                            : () async {
                                final text = msgCtrl.text.trim();
                                if (text.length < 5) {
                                  ScaffoldMessenger.of(context).showSnackBar(
                                    const SnackBar(content: Text('Please enter at least 5 characters.')),
                                  );
                                  return;
                                }
                                setSheetState(() => submitting = true);
                                try {
                                  final res = await ApiClient.post(
                                    ApiEndpoints.courseTopicReport(widget.topicId),
                                    body: {
                                      'type': selectedType,
                                      'lang': _selectedLang,
                                      'message': text,
                                    },
                                  );
                                  if (!mounted) return;
                                  Navigator.pop(sheetCtx);
                                  final msg = (res is Map && res['message'] != null)
                                      ? res['message'].toString()
                                      : 'Submitted successfully!';
                                  ScaffoldMessenger.of(context).showSnackBar(
                                    SnackBar(content: Text(msg), backgroundColor: AppColors.primary),
                                  );
                                } catch (e) {
                                  if (!mounted) return;
                                  setSheetState(() => submitting = false);
                                  ScaffoldMessenger.of(context).showSnackBar(
                                    SnackBar(content: Text('Could not submit: $e'), backgroundColor: AppColors.incorrectRed),
                                  );
                                }
                              },
                        style: ElevatedButton.styleFrom(
                          backgroundColor: selectedType == 'error' ? const Color(0xFFDC2626) : AppColors.primary,
                          padding: const EdgeInsets.symmetric(vertical: 12),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(11)),
                        ),
                        child: Text(
                          submitting ? 'Sending...' : 'Submit',
                          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800),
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
    ).whenComplete(() => msgCtrl.dispose());
  }

  void _showMyNotesSheet() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetCtx) => StatefulBuilder(
        builder: (ctx, setSheetState) {
          return DraggableScrollableSheet(
            initialChildSize: 0.62,
            minChildSize: 0.4,
            maxChildSize: 0.9,
            expand: false,
            builder: (_, scrollCtrl) => Container(
              decoration: BoxDecoration(
                color: AppColors.surfaceOf(ctx),
                borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
              ),
              child: Column(
                children: [
                  const SizedBox(height: 10),
                  Container(width: 42, height: 4, decoration: BoxDecoration(color: AppColors.borderOf(ctx), borderRadius: BorderRadius.circular(4))),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 12, 10, 8),
                    child: Row(
                      children: [
                        const Icon(Icons.highlight_rounded, size: 19, color: Color(0xFFD97706)),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            'My Highlights & Notes (${_chapterNotes.length})',
                            style: TextStyle(fontSize: 15.5, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(ctx)),
                          ),
                        ),
                        IconButton(onPressed: () => Navigator.pop(sheetCtx), icon: const Icon(Icons.close_rounded, size: 22)),
                      ],
                    ),
                  ),
                  Divider(height: 1, color: AppColors.borderOf(ctx)),
                  Expanded(
                    child: _chapterNotes.isEmpty
                        ? Center(
                            child: Padding(
                              padding: const EdgeInsets.all(24),
                              child: Text(
                                'Long-press any line in the chapter and tap Highlight or + Note to save it here.',
                                textAlign: TextAlign.center,
                                style: TextStyle(fontSize: 13, color: AppColors.textSecondaryOf(ctx)),
                              ),
                            ),
                          )
                        : ListView.builder(
                            controller: scrollCtrl,
                            padding: const EdgeInsets.all(12),
                            itemCount: _chapterNotes.length,
                            itemBuilder: (_, idx) {
                              final item = _chapterNotes[idx];
                              final id = '${item['id']}';
                              final quote = (item['quote'] ?? '').toString();
                              final note = (item['note'] ?? '').toString();
                              final isGreen = item['color'] == 'green';
                              return Container(
                                margin: const EdgeInsets.only(bottom: 10),
                                padding: const EdgeInsets.all(12),
                                decoration: BoxDecoration(
                                  color: AppColors.canvasOf(ctx),
                                  borderRadius: BorderRadius.circular(12),
                                  border: Border(
                                    left: BorderSide(color: isGreen ? const Color(0xFF08783F) : const Color(0xFFF59E0B), width: 3.5),
                                    top: BorderSide(color: AppColors.borderOf(ctx)),
                                    right: BorderSide(color: AppColors.borderOf(ctx)),
                                    bottom: BorderSide(color: AppColors.borderOf(ctx)),
                                  ),
                                ),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Expanded(
                                          child: Text(
                                            '“$quote”',
                                            style: TextStyle(fontSize: 12.8, fontStyle: FontStyle.italic, color: AppColors.textPrimaryOf(ctx), height: 1.45),
                                          ),
                                        ),
                                        IconButton(
                                          visualDensity: VisualDensity.compact,
                                          icon: const Icon(Icons.delete_outline_rounded, size: 18, color: Color(0xFFDC2626)),
                                          onPressed: () async {
                                            final updated = await OfflineCourseStore.deleteChapterNote(widget.topicId, id);
                                            if (!mounted) return;
                                            setState(() => _chapterNotes = updated);
                                            setSheetState(() {});
                                          },
                                        ),
                                      ],
                                    ),
                                    if (note.isNotEmpty) ...[
                                      const SizedBox(height: 6),
                                      Text(
                                        note,
                                        style: TextStyle(fontSize: 12.8, fontWeight: FontWeight.w600, color: AppColors.primaryDark),
                                      ),
                                    ],
                                  ],
                                ),
                              );
                            },
                          ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Future<void> _toggleBookmark() async {
    final nowBookmarked = await OfflineCourseStore.toggleBookmark(widget.topicId);
    final updated = await OfflineCourseStore.getBookmarkedTopicIds();
    if (!mounted) return;
    setState(() {
      _isBookmarked = nowBookmarked;
      _bookmarkedIds = updated;
    });
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(nowBookmarked ? 'Chapter bookmarked for quick revision.' : 'Removed from saved bookmarks.'),
        backgroundColor: nowBookmarked ? AppColors.primary : const Color(0xFF475569),
        duration: const Duration(seconds: 2),
      ),
    );
  }

  @override
  void dispose() {
    if (_readProgress.value > 0.04) {
      OfflineCourseStore.saveScrollProgress(widget.topicId, _readProgress.value);
    }
    _scrollController.removeListener(_onScroll);
    _scrollController.dispose();
    _readProgress.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (!_scrollController.hasClients) return;
    final max = _scrollController.position.maxScrollExtent;
    final next = max <= 0 ? 1.0 : (_scrollController.offset / max).clamp(0.03, 1.0);
    if ((next - _readProgress.value).abs() > 0.008) {
      _readProgress.value = next; // Updates ONLY the thin progress bar (zero full-page rebuilds!)
    }
    if ((next - _lastSavedScroll).abs() >= 0.03) {
      _lastSavedScroll = next;
      OfflineCourseStore.saveScrollProgress(widget.topicId, next);
      OfflineCourseStore.saveLastReadChapter(
        topicId: widget.topicId,
        chapterNumber: widget.chapterNumber,
        title: CourseHtmlRenderer.stripHeadingPrefix((_topic['title'] ?? widget.title).toString()),
        subjectTitle: widget.subjectTitle ?? '',
        progress: next,
      );
    }
  }

  Future<void> _fetchTopic({bool forceRefresh = false}) async {
    final url = ApiEndpoints.courseTopic(widget.topicId);
    final cached = !forceRefresh ? ApiClient.getCached(url) : null;
    if (cached is Map<String, dynamic>) {
      _applyTopicResponse(cached);
    } else {
      setState(() {
        _isLoading = true;
        _error = null;
        _readProgress.value = 0.03;
      });
    }
    try {
      final res = await ApiClient.get(url, forceRefresh: forceRefresh);
      if (!mounted) return;
      if (res is Map<String, dynamic>) {
        // Save privately for offline reading; delete immediately if membership expired/denied
        await OfflineCourseStore.saveTopic(widget.topicId, res, markDownloaded: res['access_denied'] != true);
        _isOffline = false;
        _applyTopicResponse(res);
        _prefetchNextChapter();
        return;
      }
      if (_topic.isEmpty) {
        setState(() {
          _error = 'Could not load chapter.';
          _isLoading = false;
        });
      }
    } catch (e) {
      final offline = await OfflineCourseStore.getTopic(widget.topicId);
      if (!mounted) return;
      if (offline != null) {
        _isOffline = true;
        _applyTopicResponse(offline);
        return;
      }
      if (_topic.isEmpty) {
        setState(() {
          _error = e.toString();
          _isLoading = false;
        });
      }
    }
  }

  void _applyTopicResponse(Map<String, dynamic> res) {
    final denied = SafeParse.toBool(res['access_denied']);
    final access = res['access'] is Map ? Map<String, dynamic>.from(res['access'] as Map) : {};
    setState(() {
      _accessDenied = denied;
      _accessReason = (access['reason'] ?? 'Membership required to view this chapter.').toString();
      _topic = res['topic'] is Map ? Map<String, dynamic>.from(res['topic'] as Map) : {};
      _cachedTocKey = '';
      _isLoading = false;
    });
    if (!denied && _topic.isNotEmpty) {
      OfflineCourseStore.saveLastReadChapter(
        topicId: widget.topicId,
        chapterNumber: widget.chapterNumber,
        title: CourseHtmlRenderer.stripHeadingPrefix((_topic['title'] ?? widget.title).toString()),
        subjectTitle: widget.subjectTitle ?? '',
        progress: _initialScrollFraction > 0.03 ? _initialScrollFraction : 0.03,
      );
    }
  }

  void _prefetchNextChapter() {
    final curIdx = widget.orderedChapters.indexWhere((c) => c.id == widget.topicId);
    if (curIdx >= 0 && curIdx < widget.orderedChapters.length - 1) {
      final nextCh = widget.orderedChapters[curIdx + 1];
      if (!nextCh.isLocked && ApiClient.getCached(ApiEndpoints.courseTopic(nextCh.id)) == null) {
        ApiClient.get(ApiEndpoints.courseTopic(nextCh.id)).catchError((_) => null);
      }
    }
  }

  Future<void> _toggleComplete() async {
    if (_togglingComplete) return;
    final nextVal = !SafeParse.toBool(_topic['is_completed']);
    setState(() => _togglingComplete = true);
    try {
      await ApiClient.post(ApiEndpoints.courseTopicComplete(widget.topicId), body: {'completed': nextVal});
      setState(() {
        _topic['is_completed'] = nextVal;
        _togglingComplete = false;
      });
    } catch (_) {
      // Offline-friendly: save locally and sync automatically once internet returns
      await OfflineCourseStore.queueCompletion(widget.topicId, nextVal);
      if (mounted) {
        setState(() {
          _topic['is_completed'] = nextVal;
          _togglingComplete = false;
        });
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Saved offline — will sync automatically when back online.'),
            backgroundColor: AppColors.primary,
            duration: Duration(seconds: 2),
          ),
        );
      }
    }
  }

  void _navigateToSibling(_ChapterRef target) {
    if (target.isLocked) {
      Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()));
      return;
    }
    Navigator.pushReplacement(
      context,
      MaterialPageRoute(
        builder: (_) => CourseTopicReaderScreen(
          topicId: target.id,
          title: target.title,
          chapterNumber: target.number,
          subjectTitle: target.subjectTitle,
          orderedChapters: widget.orderedChapters,
        ),
      ),
    );
  }

  Future<void> _openExternalUrl(String url) async {
    final uri = Uri.tryParse(url.trim());
    if (uri == null) return;
    if (await canLaunchUrl(uri)) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  void _showDisplaySettingsSheet() {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (sheetCtx) {
        return StatefulBuilder(
          builder: (sCtx, setSheetState) => Consumer<DisplayModeProvider>(
          builder: (ctx, displayProvider, _) {
            final currentMode = displayProvider.mode;
            final pctLabel = '${(_fontScale * 100).round()}%';

            Widget modeCard(AppDisplayMode mode, String label, String sub, IconData icon, Color swatchBg, Color swatchBorder) {
              final active = currentMode == mode;
              return Expanded(
                child: InkWell(
                  borderRadius: BorderRadius.circular(14),
                  onTap: () => displayProvider.setMode(mode),
                  child: Container(
                    padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 8),
                    decoration: BoxDecoration(
                      color: swatchBg,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(
                        color: active ? AppColors.primary : swatchBorder,
                        width: active ? 2.2 : 1.0,
                      ),
                    ),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(
                          icon,
                          size: 22,
                          color: mode == AppDisplayMode.dark ? const Color(0xFF86EFAC) : const Color(0xFF065F31),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          label,
                          style: TextStyle(
                            fontSize: 13,
                            fontWeight: FontWeight.w800,
                            color: mode == AppDisplayMode.dark ? Colors.white : const Color(0xFF0F172A),
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          sub,
                          style: TextStyle(
                            fontSize: 10.5,
                            color: mode == AppDisplayMode.dark ? const Color(0xFFCBD5E1) : const Color(0xFF64748B),
                          ),
                        ),
                        if (active) ...[
                          const SizedBox(height: 5),
                          const Icon(Icons.check_circle_rounded, size: 15, color: AppColors.primary),
                        ],
                      ],
                    ),
                  ),
                ),
              );
            }

            return Container(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              decoration: BoxDecoration(
                color: AppColors.surfaceOf(ctx),
                borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withOpacity(0.22),
                    blurRadius: 18,
                    offset: const Offset(0, -4),
                  ),
                ],
              ),
              child: SafeArea(
                top: false,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Center(
                      child: Container(
                        width: 42,
                        height: 4,
                        decoration: BoxDecoration(
                          color: AppColors.borderOf(ctx),
                          borderRadius: BorderRadius.circular(4),
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Text(
                          'Reading Display',
                          style: TextStyle(
                            fontSize: 16,
                            fontWeight: FontWeight.w800,
                            color: AppColors.textPrimaryOf(ctx),
                          ),
                        ),
                        const Spacer(),
                        IconButton(
                          onPressed: () => Navigator.pop(sheetCtx),
                          icon: const Icon(Icons.close_rounded, size: 22),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'COLOR MODE',
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 0.6,
                        color: AppColors.textSecondaryOf(ctx),
                      ),
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        modeCard(AppDisplayMode.study, 'Study', 'Warm cream', Icons.menu_book_rounded, const Color(0xFFF7F3E8), const Color(0xFFE6DEC8)),
                        const SizedBox(width: 8),
                        modeCard(AppDisplayMode.light, 'Light', 'Crisp white', Icons.light_mode_rounded, const Color(0xFFFFFFFF), const Color(0xFFCBD5E1)),
                        const SizedBox(width: 8),
                        modeCard(AppDisplayMode.dark, 'Dark', 'Night read', Icons.dark_mode_rounded, const Color(0xFF0F172A), const Color(0xFF334155)),
                      ],
                    ),
                    const SizedBox(height: 18),
                    Text(
                      'TEXT SIZE',
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 0.6,
                        color: AppColors.textSecondaryOf(ctx),
                      ),
                    ),
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                      decoration: BoxDecoration(
                        color: AppColors.canvasOf(ctx),
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: AppColors.borderOf(ctx)),
                      ),
                      child: Row(
                        children: [
                          OutlinedButton(
                            onPressed: _fontScale > 0.86
                                ? () {
                                    final next = (_fontScale - 0.1).clamp(0.85, 1.35);
                                    setState(() => _fontScale = next);
                                    setSheetState(() {});
                                  }
                                : null,
                            style: OutlinedButton.styleFrom(
                              minimumSize: const Size(48, 38),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(9)),
                            ),
                            child: const Text('A-', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                          ),
                          Expanded(
                            child: Text(
                              pctLabel,
                              textAlign: TextAlign.center,
                              style: TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(ctx)),
                            ),
                          ),
                          OutlinedButton(
                            onPressed: _fontScale < 1.34
                                ? () {
                                    final next = (_fontScale + 0.1).clamp(0.85, 1.35);
                                    setState(() => _fontScale = next);
                                    setSheetState(() {});
                                  }
                                : null,
                            style: OutlinedButton.styleFrom(
                              minimumSize: const Size(48, 38),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(9)),
                            ),
                            child: const Text('A+', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                          ),
                          const SizedBox(width: 6),
                          TextButton(
                            onPressed: (_fontScale - 1.0).abs() > 0.01
                                ? () {
                                    setState(() => _fontScale = 1.0);
                                    setSheetState(() {});
                                  }
                                : null,
                            child: const Text('Reset', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12)),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 16),
                    Text(
                      'EXAM REVISION MODE',
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 0.6,
                        color: AppColors.textSecondaryOf(ctx),
                      ),
                    ),
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                      decoration: BoxDecoration(
                        color: _revisionMode ? const Color(0xFFFFFBEB) : AppColors.canvasOf(ctx),
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(
                          color: _revisionMode ? const Color(0xFFF59E0B) : AppColors.borderOf(ctx),
                        ),
                      ),
                      child: SwitchListTile(
                        dense: true,
                        contentPadding: EdgeInsets.zero,
                        activeColor: const Color(0xFFD97706),
                        title: Text(
                          'Exam Points Only',
                          style: TextStyle(
                            fontSize: 13.5,
                            fontWeight: FontWeight.w800,
                            color: _revisionMode ? const Color(0xFF92400E) : AppColors.textPrimaryOf(ctx),
                          ),
                        ),
                        subtitle: Text(
                          'Hides long paragraphs; keeps Definitions, Formulas, Tables & PYQs.',
                          style: TextStyle(
                            fontSize: 11,
                            color: _revisionMode ? const Color(0xFFB45309) : AppColors.textSecondaryOf(ctx),
                          ),
                        ),
                        value: _revisionMode,
                        onChanged: (v) {
                          setState(() => _revisionMode = v);
                          setSheetState(() {});
                        },
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        ),
        );
      },
    );
  }

  void _showChapterSwitcherSheet() {
    final chapters = widget.orderedChapters;
    if (chapters.isEmpty) return;

    final completedCount = chapters.where((c) => c.id == widget.topicId ? SafeParse.toBool(_topic['is_completed']) : c.isCompleted).length;
    final totalCount = chapters.length;
    String searchQuery = '';
    bool savedOnly = false;

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetCtx) {
        return StatefulBuilder(
          builder: (ctx, setSheetState) {
            final isDark = AppColors.isDark(ctx);
            final q = searchQuery.trim().toLowerCase();

            // Group chapters by subject preserving exact order
            final grouped = <String, List<_ChapterRef>>{};
            for (final ch in chapters) {
              if (savedOnly && !_bookmarkedIds.contains(ch.id)) continue;
              final subj = ch.subjectTitle.trim().isEmpty ? 'Chapters' : ch.subjectTitle.trim();
              final match = q.isEmpty ||
                  ch.title.toLowerCase().contains(q) ||
                  subj.toLowerCase().contains(q) ||
                  '${ch.number}'.contains(q);
              if (match) {
                grouped.putIfAbsent(subj, () => <_ChapterRef>[]).add(ch);
              }
            }

            final rows = <Widget>[];
            grouped.forEach((subj, list) {
              rows.add(Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 6),
                child: Text(
                  subj.toUpperCase(),
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.55,
                    color: isDark ? const Color(0xFF4ADE80) : AppColors.primaryDark,
                  ),
                ),
              ));
              for (final ch in list) {
                final isCurrent = ch.id == widget.topicId;
                final isDone = isCurrent ? SafeParse.toBool(_topic['is_completed']) : ch.isCompleted;
                rows.add(Container(
                  margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 3),
                  decoration: BoxDecoration(
                    color: isCurrent
                        ? (isDark ? const Color(0xFF132A22) : const Color(0xFFECFDF5))
                        : Colors.transparent,
                    borderRadius: BorderRadius.circular(11),
                    border: isCurrent
                        ? Border.all(color: AppColors.primary.withOpacity(0.55), width: 1.1)
                        : null,
                  ),
                  child: ListTile(
                    dense: true,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
                    leading: Container(
                      width: 28,
                      height: 28,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: isCurrent
                            ? AppColors.primary
                            : (isDone
                                ? AppColors.correctGreen.withOpacity(0.14)
                                : (ch.isLocked ? AppColors.warningAmberBg : AppColors.canvasOf(ctx))),
                        borderRadius: BorderRadius.circular(8),
                        border: Border.all(
                          color: isCurrent
                              ? AppColors.primary
                              : (isDone ? AppColors.correctGreen : AppColors.borderOf(ctx)),
                        ),
                      ),
                      child: isDone && !isCurrent
                          ? const Icon(Icons.check_rounded, size: 16, color: AppColors.correctGreen)
                          : Text(
                              ch.number.toString().padLeft(2, '0'),
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w800,
                                color: isCurrent ? Colors.white : AppColors.textSecondaryOf(ctx),
                              ),
                            ),
                    ),
                    title: Text(
                      ch.title,
                      style: TextStyle(
                        fontSize: 13.2,
                        fontWeight: isCurrent ? FontWeight.w800 : FontWeight.w600,
                        color: isCurrent
                            ? (isDark ? const Color(0xFF86EFAC) : AppColors.primaryDark)
                            : AppColors.textPrimaryOf(ctx),
                        height: 1.3,
                      ),
                    ),
                    trailing: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        if (_bookmarkedIds.contains(ch.id))
                          const Padding(
                            padding: EdgeInsets.only(right: 4),
                            child: Icon(Icons.bookmark_rounded, size: 16, color: Color(0xFFD97706)),
                          ),
                        isCurrent
                            ? Container(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2.5),
                                decoration: BoxDecoration(
                                  color: AppColors.primary,
                                  borderRadius: BorderRadius.circular(10),
                                ),
                                child: const Text(
                                  'Reading',
                                  style: TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.w700),
                                ),
                              )
                            : Icon(
                                ch.isLocked ? Icons.lock_outline_rounded : Icons.chevron_right_rounded,
                                size: 18,
                                color: ch.isLocked ? AppColors.warningAmber : AppColors.textSecondaryOf(ctx),
                              ),
                      ],
                    ),
                    onTap: () {
                      Navigator.pop(sheetCtx);
                      if (!isCurrent) {
                        _navigateToSibling(ch);
                      }
                    },
                  ),
                ));
              }
            });

            return DraggableScrollableSheet(
              initialChildSize: 0.72,
              minChildSize: 0.45,
              maxChildSize: 0.92,
              expand: false,
              builder: (_, scrollCtrl) {
                return Container(
                  decoration: BoxDecoration(
                    color: AppColors.surfaceOf(ctx),
                    borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withOpacity(0.22),
                        blurRadius: 18,
                        offset: const Offset(0, -4),
                      ),
                    ],
                  ),
                  child: Column(
                    children: [
                      const SizedBox(height: 10),
                      Container(
                        width: 42,
                        height: 4,
                        decoration: BoxDecoration(
                          color: AppColors.borderOf(ctx),
                          borderRadius: BorderRadius.circular(4),
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 12, 10, 8),
                        child: Row(
                          children: [
                            const Icon(Icons.menu_book_rounded, size: 19, color: AppColors.primary),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    'All Chapters',
                                    style: TextStyle(
                                      fontSize: 16,
                                      fontWeight: FontWeight.w800,
                                      color: AppColors.textPrimaryOf(ctx),
                                    ),
                                  ),
                                  Text(
                                    '$completedCount / $totalCount completed',
                                    style: TextStyle(
                                      fontSize: 11.5,
                                      fontWeight: FontWeight.w600,
                                      color: AppColors.textSecondaryOf(ctx),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            IconButton(
                              onPressed: () => Navigator.pop(sheetCtx),
                              icon: const Icon(Icons.close_rounded, size: 22),
                            ),
                          ],
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(14, 0, 14, 8),
                        child: Container(
                          decoration: BoxDecoration(
                            color: AppColors.canvasOf(ctx),
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: AppColors.borderOf(ctx)),
                          ),
                          child: TextField(
                            onChanged: (v) => setSheetState(() => searchQuery = v),
                            decoration: InputDecoration(
                              hintText: 'Search chapter or subject...',
                              hintStyle: const TextStyle(fontSize: 12.8),
                              prefixIcon: const Icon(Icons.search_rounded, size: 18, color: AppColors.primary),
                              border: InputBorder.none,
                              isDense: true,
                              contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 11),
                            ),
                          ),
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(14, 0, 14, 8),
                        child: Row(
                          children: [
                            ChoiceChip(
                              label: Text('All ($totalCount)', style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: !savedOnly ? Colors.white : AppColors.textPrimaryOf(ctx))),
                              selected: !savedOnly,
                              selectedColor: AppColors.primary,
                              onSelected: (_) => setSheetState(() => savedOnly = false),
                            ),
                            const SizedBox(width: 8),
                            ChoiceChip(
                              avatar: Icon(Icons.bookmark_rounded, size: 14, color: savedOnly ? Colors.white : const Color(0xFFD97706)),
                              label: Text('Saved (${_bookmarkedIds.length})', style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: savedOnly ? Colors.white : AppColors.textPrimaryOf(ctx))),
                              selected: savedOnly,
                              selectedColor: const Color(0xFFD97706),
                              onSelected: (_) => setSheetState(() => savedOnly = true),
                            ),
                          ],
                        ),
                      ),
                      Divider(height: 1, color: AppColors.borderOf(ctx)),
                      Expanded(
                        child: rows.isEmpty
                            ? Center(
                                child: Text(
                                  savedOnly ? 'No bookmarked chapters yet.' : 'No matching chapters found.',
                                  style: TextStyle(fontSize: 13, color: AppColors.textSecondaryOf(ctx)),
                                ),
                              )
                            : ListView(
                                controller: scrollCtrl,
                                padding: const EdgeInsets.only(bottom: 24),
                                children: rows,
                              ),
                      ),
                    ],
                  ),
                );
              },
            );
          },
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final cleanTitle = CourseHtmlRenderer.stripHeadingPrefix((_topic['title'] ?? widget.title).toString());
    final displayTitle = widget.chapterNumber != null ? 'Chapter ${widget.chapterNumber}: $cleanTitle' : cleanTitle;
    final isCompleted = SafeParse.toBool(_topic['is_completed']);

    final curIdx = widget.orderedChapters.indexWhere((c) => c.id == widget.topicId);
    final prevCh = curIdx > 0 ? widget.orderedChapters[curIdx - 1] : null;
    final nextCh = (curIdx >= 0 && curIdx < widget.orderedChapters.length - 1) ? widget.orderedChapters[curIdx + 1] : null;

    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: Text(displayTitle, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
        actions: [
          IconButton(
            tooltip: 'My Highlights & Notes',
            onPressed: _showMyNotesSheet,
            icon: Stack(
              clipBehavior: Clip.none,
              children: [
                const Icon(Icons.edit_note_rounded, size: 23),
                if (_chapterNotes.isNotEmpty)
                  Positioned(
                    right: -2,
                    top: -2,
                    child: Container(
                      width: 8,
                      height: 8,
                      decoration: const BoxDecoration(color: Color(0xFFD97706), shape: BoxShape.circle),
                    ),
                  ),
              ],
            ),
          ),
          IconButton(
            tooltip: _isBookmarked ? 'Remove Bookmark' : 'Bookmark Chapter',
            onPressed: _toggleBookmark,
            icon: Icon(
              _isBookmarked ? Icons.bookmark_rounded : Icons.bookmark_outline_rounded,
              size: 22,
              color: _isBookmarked ? const Color(0xFFD97706) : null,
            ),
          ),
          IconButton(
            tooltip: 'Reading Mode & Text Size',
            onPressed: _showDisplaySettingsSheet,
            icon: Icon(
              AppColors.isDark(context)
                  ? Icons.dark_mode_rounded
                  : (AppColors.isStudy(context) ? Icons.menu_book_rounded : Icons.light_mode_rounded),
              size: 21,
            ),
          ),
          if (widget.orderedChapters.isNotEmpty)
            IconButton(
              tooltip: 'All Chapters',
              onPressed: _showChapterSwitcherSheet,
              icon: const Icon(Icons.format_list_bulleted_rounded, size: 22),
            ),
        ],
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(3.5),
          child: ValueListenableBuilder<double>(
            valueListenable: _readProgress,
            builder: (_, val, __) => LinearProgressIndicator(
              value: val,
              minHeight: 3.5,
              backgroundColor: AppColors.primary.withOpacity(0.14),
              valueColor: const AlwaysStoppedAnimation<Color>(AppColors.primary),
            ),
          ),
        ),
      ),
      body: Column(
        children: [
          if (_isOffline)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
              color: const Color(0xFF92400E),
              child: const Row(
                children: [
                  Icon(Icons.cloud_off_rounded, size: 14, color: Colors.white),
                  SizedBox(width: 7),
                  Expanded(
                    child: Text('Offline Mode — reading saved chapter', style: TextStyle(color: Colors.white, fontSize: 11.5, fontWeight: FontWeight.w700)),
                  ),
                ],
              ),
            ),
          Expanded(child: _buildBody(cleanTitle)),
        ],
      ),
      bottomNavigationBar: (!_isLoading && !_accessDenied && _error == null)
          ? SafeArea(
              child: Container(
                padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
                decoration: BoxDecoration(
                  color: AppColors.surfaceOf(context),
                  border: Border(top: BorderSide(color: AppColors.borderOf(context))),
                ),
                child: Row(
                  children: [
                    if (prevCh != null)
                      IconButton(
                        tooltip: 'Previous Chapter',
                        onPressed: () => _navigateToSibling(prevCh),
                        style: IconButton.styleFrom(
                          backgroundColor: AppColors.canvasOf(context),
                          side: BorderSide(color: AppColors.borderOf(context)),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                        ),
                        icon: const Icon(Icons.chevron_left_rounded, size: 22),
                      ),
                    if (prevCh != null) const SizedBox(width: 8),
                    Expanded(
                      child: ElevatedButton.icon(
                        onPressed: _togglingComplete ? null : _toggleComplete,
                        icon: Icon(isCompleted ? Icons.check_circle : Icons.check_circle_outline, size: 18, color: Colors.white),
                        label: Text(
                          isCompleted ? 'Completed (Tap to Undo)' : 'Mark as Complete',
                          style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13, color: Colors.white),
                        ),
                        style: ElevatedButton.styleFrom(
                          backgroundColor: isCompleted ? AppColors.correctGreen : AppColors.primary,
                          padding: const EdgeInsets.symmetric(vertical: 12),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(11)),
                        ),
                      ),
                    ),
                    if (nextCh != null) const SizedBox(width: 8),
                    if (nextCh != null)
                      IconButton(
                        tooltip: 'Next Chapter',
                        onPressed: () => _navigateToSibling(nextCh),
                        style: IconButton.styleFrom(
                          backgroundColor: AppColors.primarySubtle,
                          side: BorderSide(color: AppColors.primary.withOpacity(0.3)),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                        ),
                        icon: const Icon(Icons.chevron_right_rounded, size: 22, color: AppColors.primaryDark),
                      ),
                  ],
                ),
              ),
            )
          : null,
    );
  }

  Widget _buildBody(String cleanTitle) {
    if (_isLoading) return const LoadingView(message: 'Loading chapter...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: _fetchTopic);

    if (_accessDenied) {
      return Padding(
        padding: const EdgeInsets.all(24),
        child: Center(
          child: Container(
            padding: const EdgeInsets.all(22),
            decoration: AppStyles.glassCardDecoration(context),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.lock_outline_rounded, size: 48, color: AppColors.warningAmber),
                const SizedBox(height: 12),
                Text('Membership Required', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: AppColors.textPrimaryOf(context))),
                const SizedBox(height: 8),
                Text(_accessReason, textAlign: TextAlign.center, style: TextStyle(fontSize: 13, color: AppColors.textSecondaryOf(context))),
                const SizedBox(height: 16),
                ElevatedButton(
                  onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen())),
                  style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary),
                  child: const Text('View Membership Plans', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
                ),
              ],
            ),
          ),
        ),
      );
    }

    final hasHindi = SafeParse.toBool(_topic['has_hindi']);
    final useHindi = hasHindi && _selectedLang == 'hi';
    final notesHtml = (useHindi ? (_topic['notes_hi_html'] ?? '') : (_topic['notes_html'] ?? '')).toString().trim();
    final notesPlain = (useHindi ? (_topic['notes_hi_plain'] ?? '') : (_topic['notes_plain'] ?? '')).toString().trim();
    final summary = (useHindi ? (_topic['exam_points_hi_plain'] ?? '') : (_topic['exam_points_plain'] ?? _topic['summary'] ?? '')).toString().trim();
    final videoUrl = (_topic['video_url'] ?? '').toString().trim();
    final pdfUrl = (_topic['pdf_url'] ?? '').toString().trim();
    final rawDiagrams = (_topic['diagrams_list'] as List<dynamic>? ?? const []);
    final diagrams = rawDiagrams
        .map<Map<String, String>>((e) {
          if (e is Map) {
            return {'url': (e['url'] ?? '').toString().trim(), 'caption': (e['caption'] ?? '').toString().trim()};
          }
          return {'url': e.toString().trim(), 'caption': ''};
        })
        .where((d) => (d['url'] ?? '').startsWith('http'))
        .toList();
    final quizzes = (_topic['quizzes'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();

    // Use the hybrid WebView powered by the exact plugin stylesheet (`courses-frontend.css`)
    // for 100% pixel-identical website rendering of all textbook blocks, tables, flowcharts,
    // inline styles, diagrams, and Study/Light/Dark modes.
    if (notesHtml.isNotEmpty) {
      return CourseChapterWebView(
        notesHtml: notesHtml,
        chapterTitle: cleanTitle,
        chapterNumber: widget.chapterNumber,
        subjectTitle: widget.subjectTitle,
        estimatedMinutes: SafeParse.toInt(_topic['estimated_minutes']),
        selectedLang: _selectedLang,
        hasHindi: hasHindi,
        videoUrl: videoUrl,
        pdfUrl: pdfUrl,
        fallbackExamPoints: summary,
        diagrams: diagrams,
        quizzes: quizzes,
        fontScale: _fontScale,
        revisionMode: _revisionMode,
        initialScrollFraction: _initialScrollFraction,
        savedHighlights: _chapterNotes,
        onHighlightSelected: _handleHighlight,
        onReportTap: _showReportSheet,
        onScrollProgress: (val) {
          if ((val - _readProgress.value).abs() > 0.008) {
            _readProgress.value = val;
          }
          if ((val - _lastSavedScroll).abs() >= 0.03) {
            _lastSavedScroll = val;
            OfflineCourseStore.saveScrollProgress(widget.topicId, val);
            OfflineCourseStore.saveLastReadChapter(
              topicId: widget.topicId,
              chapterNumber: widget.chapterNumber,
              title: CourseHtmlRenderer.stripHeadingPrefix((_topic['title'] ?? widget.title).toString()),
              subjectTitle: widget.subjectTitle ?? '',
              progress: val,
            );
          }
        },
        onSwitchLang: (code) {
          if (_selectedLang != code) {
            setState(() {
              _selectedLang = code;
              _readProgress.value = 0.03;
            });
          }
        },
        onStartQuiz: (qId) {
          Navigator.push(context, MaterialPageRoute(builder: (_) => QuizInstructionsScreen(quizId: qId)));
        },
      );
    }

    final tocCacheKey = '${_selectedLang}_${notesHtml.hashCode}';
    if (_cachedTocKey != tocCacheKey) {
      _cachedTocKey = tocCacheKey;
      _cachedToc = notesHtml.isNotEmpty
          ? CourseHtmlRenderer.extractToc(notesHtml, chapterNumber: widget.chapterNumber, chapterTitle: cleanTitle)
          : const <CourseTocItem>[];
    }
    final tocItems = _cachedToc;

    final isDark = AppColors.isDark(context);
    final isStudy = AppColors.isStudy(context);

    return ListView(
      controller: _scrollController,
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 28),
      children: [
        // Chapter Header
        Container(
          margin: const EdgeInsets.only(bottom: 14),
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: isDark ? const Color(0xFF132A22) : (isStudy ? const Color(0xFFFBF5E6) : const Color(0xFFF2FBF6)),
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: isDark ? const Color(0xFF166534).withOpacity(0.45) : (isStudy ? const Color(0xFFE7DFC8) : const Color(0xFFD1FAE5))),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if ((widget.subjectTitle ?? '').isNotEmpty || widget.chapterNumber != null)
                Text(
                  [
                    if ((widget.subjectTitle ?? '').isNotEmpty) widget.subjectTitle!.toUpperCase(),
                    if (widget.chapterNumber != null) 'CHAPTER ${widget.chapterNumber}',
                  ].join('  •  '),
                  style: TextStyle(
                    fontSize: 10.5,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.6,
                    color: isDark ? const Color(0xFF4ADE80) : AppColors.primaryDark,
                  ),
                ),
              const SizedBox(height: 5),
              Text(
                widget.chapterNumber != null ? 'Chapter ${widget.chapterNumber}: $cleanTitle' : cleanTitle,
                style: TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.w800,
                  height: 1.26,
                  color: isStudy && !isDark ? const Color(0xFF0B5E34) : AppColors.textPrimaryOf(context),
                ),
              ),
              if (SafeParse.toInt(_topic['estimated_minutes']) > 0) ...[
                const SizedBox(height: 6),
                Text(
                  '${SafeParse.toInt(_topic['estimated_minutes'])} min read',
                  style: TextStyle(fontSize: 11.5, color: AppColors.textSecondaryOf(context), fontWeight: FontWeight.w600),
                ),
              ],
            ],
          ),
        ),

        // English / हिन्दी switcher
        if (hasHindi)
          Container(
            margin: const EdgeInsets.only(bottom: 14),
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(
              color: AppColors.surfaceOf(context),
              borderRadius: BorderRadius.circular(24),
              border: Border.all(color: AppColors.borderOf(context)),
            ),
            child: Row(
              children: [
                _langTabButton('en', 'English'),
                _langTabButton('hi', 'हिन्दी'),
              ],
            ),
          ),

        // Collapsible In This Chapter TOC
        if (tocItems.length >= 2)
          Container(
            margin: const EdgeInsets.only(bottom: 14),
            decoration: AppStyles.glassCardDecoration(context),
            child: Column(
              children: [
                InkWell(
                  borderRadius: BorderRadius.circular(14),
                  onTap: () => setState(() => _tocExpanded = !_tocExpanded),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                    child: Row(
                      children: [
                        const Icon(Icons.toc_rounded, size: 18, color: AppColors.primary),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            'In This Chapter (${tocItems.length})',
                            style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                          ),
                        ),
                        Icon(_tocExpanded ? Icons.keyboard_arrow_up_rounded : Icons.keyboard_arrow_down_rounded, size: 20, color: AppColors.textSecondaryOf(context)),
                      ],
                    ),
                  ),
                ),
                if (_tocExpanded)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: tocItems.map((item) => Padding(
                            padding: EdgeInsets.only(left: item.level == 2 ? 0 : (item.level == 3 ? 14 : 26), top: 5),
                            child: Text(
                              '${item.number}  ${item.title}',
                              style: TextStyle(
                                fontSize: item.level == 2 ? 12.6 : 11.8,
                                fontWeight: item.level == 2 ? FontWeight.w700 : FontWeight.w500,
                                color: item.level == 2 ? AppColors.textPrimaryOf(context) : AppColors.textSecondaryOf(context),
                                height: 1.35,
                              ),
                            ),
                          )).toList(),
                    ),
                  ),
              ],
            ),
          ),

        if (videoUrl.isNotEmpty || pdfUrl.isNotEmpty) ...[
          Wrap(
            spacing: 10,
            runSpacing: 10,
            children: [
              if (videoUrl.isNotEmpty)
                ElevatedButton.icon(
                  onPressed: () => _openExternalUrl(videoUrl),
                  icon: const Icon(Icons.play_circle_fill, size: 18, color: Colors.white),
                  label: const Text('Watch Video Lecture', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12.5)),
                  style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFFDC2626)),
                ),
              if (pdfUrl.isNotEmpty)
                ElevatedButton.icon(
                  onPressed: () => _openExternalUrl(pdfUrl),
                  icon: const Icon(Icons.picture_as_pdf, size: 18, color: Colors.white),
                  label: const Text('Open PDF Notes', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12.5)),
                  style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary),
                ),
            ],
          ),
          const SizedBox(height: 16),
        ],

        // Full Rich Digital Textbook Content
        if (notesHtml.isNotEmpty)
          RepaintBoundary(
            child: CourseHtmlRenderer(
              html: notesHtml,
              chapterNumber: widget.chapterNumber,
              chapterTitle: cleanTitle,
              autoNumberHeadings: true,
              baseFontSize: 14.8,
            ),
          )
        else if (notesPlain.isNotEmpty)
          Container(
            margin: const EdgeInsets.only(bottom: 16),
            padding: const EdgeInsets.all(16),
            decoration: AppStyles.glassCardDecoration(context),
            child: SelectableText(
              notesPlain,
              style: TextStyle(fontSize: 14.8, height: 1.68, color: AppColors.textPrimaryOf(context)),
            ),
          ),

        if (summary.isNotEmpty && !notesHtml.toLowerCase().contains('iaq-blk-exam'))
          Container(
            margin: const EdgeInsets.only(top: 6, bottom: 14),
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: isDark ? const Color(0xFF2B2112) : const Color(0xFFFFFCF0),
              borderRadius: BorderRadius.circular(10),
              border: Border(left: const BorderSide(color: Color(0xFFD97706), width: 3.5), top: BorderSide(color: const Color(0xFFFDE68A)), right: BorderSide(color: const Color(0xFFFDE68A)), bottom: BorderSide(color: const Color(0xFFFDE68A))),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  useHindi ? 'महत्वपूर्ण परीक्षा बिंदु' : 'IMPORTANT EXAM POINTS',
                  style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: isDark ? const Color(0xFFFBBF24) : const Color(0xFF92400E), letterSpacing: 0.5),
                ),
                const SizedBox(height: 6),
                Text(summary, style: TextStyle(fontSize: 13.8, height: 1.6, color: AppColors.textPrimaryOf(context))),
              ],
            ),
          ),

        // Attached Diagrams (with tap-to-zoom)
        ...diagrams.map((diag) => GestureDetector(
              onTap: () => showDialog(
                context: context,
                builder: (ctx) => Dialog(
                  backgroundColor: Colors.black,
                  insetPadding: const EdgeInsets.all(10),
                  child: Stack(
                    children: [
                      InteractiveViewer(minScale: 0.8, maxScale: 4.5, child: Center(child: Image.network(diag['url']!, fit: BoxFit.contain))),
                      Positioned(
                        top: 8,
                        right: 8,
                        child: IconButton(
                          style: IconButton.styleFrom(backgroundColor: Colors.black54),
                          icon: const Icon(Icons.close, color: Colors.white),
                          onPressed: () => Navigator.pop(ctx),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              child: Container(
                margin: const EdgeInsets.only(bottom: 14),
                decoration: AppStyles.glassCardDecoration(context),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ClipRRect(
                      borderRadius: BorderRadius.vertical(
                        top: const Radius.circular(14),
                        bottom: Radius.circular((diag['caption'] ?? '').isEmpty ? 14 : 0),
                      ),
                      child: Image.network(diag['url']!, fit: BoxFit.contain),
                    ),
                    if ((diag['caption'] ?? '').isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
                        child: Text(diag['caption']!, style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context), fontStyle: FontStyle.italic), textAlign: TextAlign.center),
                      ),
                  ],
                ),
              ),
            )),

        // Chapter Practice MCQs & Assessment
        if (quizzes.isNotEmpty) ...[
          const SizedBox(height: 8),
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              gradient: isDark
                  ? const LinearGradient(colors: [Color(0xFF132A22), Color(0xFF1E293B)], begin: Alignment.topLeft, end: Alignment.bottomRight)
                  : const LinearGradient(colors: [Color(0xFFEDF9F2), Color(0xFFFFFFFF)], begin: Alignment.topLeft, end: Alignment.bottomRight),
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: isDark ? const Color(0xFF166534) : const Color(0xFFBBF7D0)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Chapter Practice MCQs & Assessment',
                  style: TextStyle(fontSize: 15.5, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                ),
                const SizedBox(height: 3),
                Text(
                  'Test your understanding immediately after reading this chapter.',
                  style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context)),
                ),
                const SizedBox(height: 12),
                ...quizzes.map((qz) {
                  final qId = SafeParse.toInt(qz['quiz_id'] ?? qz['id']);
                  final qTitle = (qz['quiz_title'] ?? qz['title'] ?? 'Chapter Quiz').toString();
                  final totalQ = SafeParse.toInt(qz['total_questions']);
                  return Container(
                    margin: const EdgeInsets.only(bottom: 8),
                    decoration: AppStyles.glassCardDecoration(context),
                    child: ListTile(
                      leading: const CircleAvatar(
                        backgroundColor: AppColors.primarySubtle,
                        child: Icon(Icons.quiz_outlined, color: AppColors.primaryDark, size: 20),
                      ),
                      title: Text(qTitle, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5, color: AppColors.textPrimaryOf(context))),
                      subtitle: Text('$totalQ MCQs', style: TextStyle(fontSize: 11.5, color: AppColors.textSecondaryOf(context))),
                      trailing: ElevatedButton(
                        onPressed: qId > 0
                            ? () => Navigator.push(context, MaterialPageRoute(builder: (_) => QuizInstructionsScreen(quizId: qId)))
                            : null,
                        style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary, padding: const EdgeInsets.symmetric(horizontal: 14)),
                        child: const Text('Start', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12)),
                      ),
                    ),
                  );
                }),
              ],
            ),
          ),
        ],
      ],
    );
  }

  Widget _langTabButton(String code, String label) {
    final active = _selectedLang == code;
    return Expanded(
      child: InkWell(
        onTap: () => setState(() => _selectedLang = code),
        borderRadius: BorderRadius.circular(20),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 8),
          decoration: BoxDecoration(
            color: active ? AppColors.primary : Colors.transparent,
            borderRadius: BorderRadius.circular(20),
          ),
          alignment: Alignment.center,
          child: Text(
            label,
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w700,
              color: active ? Colors.white : AppColors.textPrimaryOf(context),
            ),
          ),
        ),
      ),
    );
  }
}
