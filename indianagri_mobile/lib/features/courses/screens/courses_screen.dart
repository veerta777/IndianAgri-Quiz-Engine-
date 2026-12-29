import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_styles.dart';
import '../../../core/utils/safe_parse.dart';
import '../../../core/widgets/state_views.dart';
import '../../quiz_cbt/screens/quiz_instructions_screen.dart';
import '../../subscriptions/screens/subscription_plans_screen.dart';

/// Live Course Catalog screen synced directly with WordPress IAQ Courses.
class CoursesScreen extends StatefulWidget {
  const CoursesScreen({super.key});

  @override
  State<CoursesScreen> createState() => _CoursesScreenState();
}

class _CoursesScreenState extends State<CoursesScreen> with WidgetsBindingObserver {
  bool _isLoading = true;
  String? _error;
  List<dynamic> _courses = [];
  String _searchQuery = '';
  String _selectedCat = 'all';
  final TextEditingController _searchController = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _fetchCourses(forceRefresh: true);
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
      _fetchCourses(forceRefresh: true);
    }
  }

  Future<void> _fetchCourses({bool forceRefresh = false}) async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get(ApiEndpoints.courses, forceRefresh: forceRefresh);
      if (res is List<dynamic>) {
        setState(() {
          _courses = res;
          _isLoading = false;
        });
        return;
      }
      setState(() {
        _courses = [];
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _error = e.toString();
        _isLoading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: const Text('Courses & Study Programs', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16.5)),
      ),
      body: _buildBody(),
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
      final desc = (raw['description'] ?? '').toString().toLowerCase();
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
                          'Structured Learning',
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
                        'Rich notes, diagrams, PDFs, lectures & topic MCQs synced live with IndianAgriExam.com.',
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
    metaParts.add('$topicsCount ${topicsCount == 1 ? 'Lesson' : 'Lessons'}');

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
            if (mounted) _fetchCourses(forceRefresh: true);
          },
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (thumbUrl.startsWith('http')) ...[
                  ClipRRect(
                    borderRadius: BorderRadius.circular(12),
                    child: Image.network(
                      thumbUrl,
                      height: 145,
                      width: double.infinity,
                      fit: BoxFit.cover,
                      errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                    ),
                  ),
                  const SizedBox(height: 12),
                ],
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
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                        decoration: BoxDecoration(
                          color: AppColors.canvasOf(context),
                          borderRadius: BorderRadius.circular(20),
                          border: Border.all(color: AppColors.borderOf(context)),
                        ),
                        child: Text(category, style: TextStyle(fontSize: 11, color: AppColors.textSecondaryOf(context), fontWeight: FontWeight.w600)),
                      ),
                    ],
                    if (code.isNotEmpty) ...[
                      const Spacer(),
                      Text(code, style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: AppColors.primary)),
                    ],
                  ],
                ),
                const SizedBox(height: 10),
                Text(
                  title,
                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: AppColors.textPrimaryOf(context)),
                ),
                const SizedBox(height: 4),
                Text(
                  metaParts.join(' • '),
                  style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context), fontWeight: FontWeight.w500),
                ),
                if (instructor.isNotEmpty) ...[
                  const SizedBox(height: 4),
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
                      backgroundColor: const Color(0xFFE2E8F0),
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
                      if (mounted) _fetchCourses(forceRefresh: true);
                    },
                    icon: Icon(lastTopic > 0 ? Icons.play_arrow_rounded : Icons.menu_book_rounded, size: 17, color: Colors.white),
                    label: Text(
                      lastTopic > 0 ? 'Continue Learning →' : 'Explore Course →',
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Colors.white),
                    ),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.primary,
                      padding: const EdgeInsets.symmetric(vertical: 11),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Course Curriculum overview: Semesters -> Subjects -> Units -> Lessons.
class CourseDetailScreen extends StatefulWidget {
  final int courseId;
  final String title;

  const CourseDetailScreen({super.key, required this.courseId, required this.title});

  @override
  State<CourseDetailScreen> createState() => _CourseDetailScreenState();
}

class _CourseDetailScreenState extends State<CourseDetailScreen> {
  bool _isLoading = true;
  String? _error;
  Map<String, dynamic>? _course;
  Map<String, dynamic> _access = {};
  Map<String, dynamic> _curriculum = {};

  @override
  void initState() {
    super.initState();
    _fetchDetails();
  }

  Future<void> _fetchDetails() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get(ApiEndpoints.courseDetails(widget.courseId), forceRefresh: true);
      if (res is Map<String, dynamic>) {
        setState(() {
          _course = res['course'] is Map ? Map<String, dynamic>.from(res['course'] as Map) : null;
          _access = res['access'] is Map ? Map<String, dynamic>.from(res['access'] as Map) : {};
          _curriculum = res['curriculum'] is Map ? Map<String, dynamic>.from(res['curriculum'] as Map) : {};
          _isLoading = false;
        });
        return;
      }
      setState(() {
        _error = 'Invalid course response.';
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _error = e.toString();
        _isLoading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final displayTitle = (_course?['title'] ?? widget.title).toString();
    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: Text(displayTitle, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
      ),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading course curriculum...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: _fetchDetails);

    final stats = _curriculum['stats'] is Map ? Map<String, dynamic>.from(_curriculum['stats'] as Map) : <String, dynamic>{};
    final semesters = (_curriculum['semesters'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final totalTopics = SafeParse.toInt(stats['total_topics']);
    final doneTopics = SafeParse.toInt(stats['completed_topics']);
    final pct = SafeParse.toInt(stats['progress_pct']).clamp(0, 100);
    final allowed = _access['allowed'] == true;
    final desc = (_course?['description'] ?? '').toString();

    return RefreshIndicator(
      onRefresh: _fetchDetails,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        children: [
          Container(
            margin: const EdgeInsets.only(bottom: 16),
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              gradient: AppColors.heroEmeraldGradient,
              borderRadius: BorderRadius.circular(16),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  (_course?['title'] ?? widget.title).toString(),
                  style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.bold),
                ),
                if (desc.isNotEmpty) ...[
                  const SizedBox(height: 6),
                  Text(desc, style: const TextStyle(color: Colors.white70, fontSize: 12.5)),
                ],
                const SizedBox(height: 12),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text('$doneTopics / $totalTopics Lessons Completed', style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600)),
                    Text('$pct%', style: const TextStyle(color: Colors.white, fontSize: 12.5, fontWeight: FontWeight.bold)),
                  ],
                ),
                const SizedBox(height: 6),
                ClipRRect(
                  borderRadius: BorderRadius.circular(6),
                  child: LinearProgressIndicator(
                    value: pct / 100.0,
                    minHeight: 7,
                    backgroundColor: Colors.white24,
                    valueColor: const AlwaysStoppedAnimation<Color>(Colors.white),
                  ),
                ),
                if (!allowed) ...[
                  const SizedBox(height: 12),
                  SizedBox(
                    width: double.infinity,
                    child: ElevatedButton.icon(
                      onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen())),
                      icon: const Icon(Icons.workspace_premium, size: 16, color: AppColors.primaryDark),
                      label: const Text('Unlock Full Course with Membership', style: TextStyle(color: AppColors.primaryDark, fontWeight: FontWeight.bold, fontSize: 12.5)),
                      style: ElevatedButton.styleFrom(backgroundColor: Colors.white),
                    ),
                  ),
                ],
              ],
            ),
          ),

          if (semesters.isEmpty)
            const EmptyStateView(
              title: 'No Curriculum Published Yet',
              description: 'Subjects and lessons added to this course will appear here automatically.',
            )
          else
            ...semesters.asMap().entries.map((entry) => _buildSemesterSection(entry.value, entry.key == 0 || semesters.length == 1)),
        ],
      ),
    );
  }

  Widget _buildSemesterSection(Map<String, dynamic> sem, bool initiallyExpanded) {
    final semName = (sem['title'] ?? sem['name'] ?? 'Semester').toString();
    final subjects = (sem['subjects'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();

    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      decoration: AppStyles.glassCardDecoration(context),
      child: Theme(
        data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
        child: ExpansionTile(
          initiallyExpanded: initiallyExpanded,
          leading: const Icon(Icons.school_outlined, color: AppColors.primary),
          title: Text(semName, style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: AppColors.textPrimaryOf(context))),
          subtitle: Text('${subjects.length} ${subjects.length == 1 ? 'Subject' : 'Subjects'}', style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context))),
          children: subjects.map((subj) => _buildSubjectBlock(subj)).toList(),
        ),
      ),
    );
  }

  Widget _buildSubjectBlock(Map<String, dynamic> subj) {
    final subjName = (subj['title'] ?? subj['name'] ?? 'Subject').toString();
    final units = (subj['units'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final pct = SafeParse.toInt(subj['progress_pct']).clamp(0, 100);

    return Container(
      margin: const EdgeInsets.fromLTRB(12, 0, 12, 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.canvasOf(context),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.borderOf(context)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Expanded(
                child: Text(subjName, style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14.5, color: AppColors.textPrimaryOf(context))),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                decoration: BoxDecoration(color: AppColors.primarySubtle, borderRadius: BorderRadius.circular(12)),
                child: Text('$pct%', style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: AppColors.primaryDark)),
              ),
            ],
          ),
          const SizedBox(height: 8),
          ...units.map((unit) => _buildUnitBlock(unit)),
        ],
      ),
    );
  }

  Widget _buildUnitBlock(Map<String, dynamic> unit) {
    final unitName = (unit['title'] ?? unit['name'] ?? '').toString();
    final topics = (unit['topics'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    if (topics.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (unitName.isNotEmpty) ...[
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Text(unitName, style: TextStyle(fontWeight: FontWeight.w600, fontSize: 12.5, color: AppColors.textSecondaryOf(context))),
          ),
        ],
        ...topics.map((tp) {
          final topicId = SafeParse.toInt(tp['id']);
          final topicTitle = (tp['title'] ?? 'Lesson').toString();
          final isCompleted = SafeParse.toBool(tp['is_completed']);
          final isLocked = SafeParse.toBool(tp['is_locked']);
          final isFreePreview = SafeParse.toBool(tp['is_free_preview']);
          final estMins = SafeParse.toInt(tp['estimated_minutes']);

          return ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 4, vertical: 2),
            leading: Icon(
              isLocked ? Icons.lock_outline : (isCompleted ? Icons.check_circle : Icons.play_circle_outline),
              color: isLocked ? AppColors.warningAmber : (isCompleted ? AppColors.correctGreen : AppColors.primary),
            ),
            title: Text(topicTitle, style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600, color: AppColors.textPrimaryOf(context))),
            subtitle: Wrap(
              spacing: 8,
              children: [
                if (estMins > 0) Text('$estMins min read', style: TextStyle(fontSize: 11, color: AppColors.textSecondaryOf(context))),
                if (isFreePreview && isLocked == false)
                  const Text('Free Preview', style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: AppColors.primary)),
              ],
            ),
            trailing: const Icon(Icons.chevron_right, size: 18),
            onTap: () async {
              if (isLocked) {
                Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()));
                return;
              }
              await Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => CourseTopicReaderScreen(topicId: topicId, title: topicTitle)),
              );
              if (mounted) _fetchDetails();
            },
          );
        }),
      ],
    );
  }
}

/// Lesson Reader screen showing study notes, PDFs, diagrams, videos, and linked topic MCQs.
class CourseTopicReaderScreen extends StatefulWidget {
  final int topicId;
  final String title;

  const CourseTopicReaderScreen({super.key, required this.topicId, required this.title});

  @override
  State<CourseTopicReaderScreen> createState() => _CourseTopicReaderScreenState();
}

class _CourseTopicReaderScreenState extends State<CourseTopicReaderScreen> {
  bool _isLoading = true;
  bool _togglingComplete = false;
  String? _error;
  bool _accessDenied = false;
  String _accessReason = '';
  String _selectedLang = 'en';
  Map<String, dynamic> _topic = {};

  @override
  void initState() {
    super.initState();
    _fetchTopic();
  }

  Future<void> _fetchTopic() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get(ApiEndpoints.courseTopic(widget.topicId), forceRefresh: true);
      if (res is Map<String, dynamic>) {
        final denied = SafeParse.toBool(res['access_denied']);
        final access = res['access'] is Map ? Map<String, dynamic>.from(res['access'] as Map) : {};
        setState(() {
          _accessDenied = denied;
          _accessReason = (access['reason'] ?? 'Membership required to view this lesson.').toString();
          _topic = res['topic'] is Map ? Map<String, dynamic>.from(res['topic'] as Map) : {};
          _isLoading = false;
        });
        return;
      }
      setState(() {
        _error = 'Could not load lesson.';
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _error = e.toString();
        _isLoading = false;
      });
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
    } catch (e) {
      setState(() => _togglingComplete = false);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Could not update progress: $e'), backgroundColor: AppColors.incorrectRed),
        );
      }
    }
  }

  Future<void> _openExternalUrl(String url) async {
    final uri = Uri.tryParse(url.trim());
    if (uri == null) return;
    if (await canLaunchUrl(uri)) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  @override
  Widget build(BuildContext context) {
    final title = (_topic['title'] ?? widget.title).toString();
    final isCompleted = SafeParse.toBool(_topic['is_completed']);

    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15.5)),
      ),
      body: _buildBody(),
      bottomNavigationBar: (!_isLoading && !_accessDenied && _error == null)
          ? SafeArea(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                child: ElevatedButton.icon(
                  onPressed: _togglingComplete ? null : _toggleComplete,
                  icon: Icon(isCompleted ? Icons.check_circle : Icons.check_circle_outline, color: Colors.white),
                  label: Text(
                    isCompleted ? 'Completed ✓ (Tap to Undo)' : 'Mark Lesson Complete',
                    style: const TextStyle(fontWeight: FontWeight.bold, color: Colors.white),
                  ),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: isCompleted ? AppColors.correctGreen : AppColors.primary,
                    padding: const EdgeInsets.symmetric(vertical: 13),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
              ),
            )
          : null,
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading lesson content...');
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
    final summary = (useHindi
            ? (_topic['exam_points_hi_plain'] ?? '')
            : (_topic['exam_points_plain'] ?? _topic['summary'] ?? ''))
        .toString()
        .trim();
    final notesPlain = (useHindi
            ? (_topic['notes_hi_plain'] ?? '')
            : (_topic['notes_plain'] ?? ''))
        .toString()
        .trim();
    final rawBlocks = (useHindi
            ? (_topic['content_blocks_hi'] as List<dynamic>? ?? const [])
            : (_topic['content_blocks'] as List<dynamic>? ?? const []))
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final videoUrl = (_topic['video_url'] ?? '').toString().trim();
    final pdfUrl = (_topic['pdf_url'] ?? '').toString().trim();
    final rawDiagrams = (_topic['diagrams_list'] as List<dynamic>? ?? const []);
    final diagrams = rawDiagrams
        .map<Map<String, String>>((e) {
          if (e is Map) {
            return {
              'url': (e['url'] ?? '').toString().trim(),
              'caption': (e['caption'] ?? '').toString().trim(),
            };
          }
          return {'url': e.toString().trim(), 'caption': ''};
        })
        .where((d) => (d['url'] ?? '').startsWith('http'))
        .toList();
    final quizzes = (_topic['quizzes'] as List<dynamic>? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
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

        if (summary.isNotEmpty)
          Container(
            margin: const EdgeInsets.only(bottom: 14),
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: AppColors.primarySubtle,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: const Color(0xFFBBF7D0)),
            ),
            child: Text(summary, style: const TextStyle(fontSize: 13.5, color: AppColors.primaryDark, fontWeight: FontWeight.w500)),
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

        if (rawBlocks.isNotEmpty)
          ...rawBlocks.map(_buildTextbookBlock)
        else if (notesPlain.isNotEmpty)
          Container(
            margin: const EdgeInsets.only(bottom: 16),
            padding: const EdgeInsets.all(16),
            decoration: AppStyles.glassCardDecoration(context),
            child: SelectableText(
              notesPlain,
              style: TextStyle(fontSize: 14.5, height: 1.65, color: AppColors.textPrimaryOf(context)),
            ),
          ),

        ...diagrams.map((diag) => Container(
              margin: const EdgeInsets.only(bottom: 14),
              decoration: AppStyles.glassCardDecoration(context),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  ClipRRect(
                    borderRadius: AppStyles.borderRadiusL,
                    child: Image.network(diag['url']!, fit: BoxFit.contain),
                  ),
                  if ((diag['caption'] ?? '').isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
                      child: Text(
                        diag['caption']!,
                        style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context)),
                        textAlign: TextAlign.center,
                      ),
                    ),
                ],
              ),
            )),

        if (quizzes.isNotEmpty) ...[
          Text('Topic Practice & Assessment', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: AppColors.textPrimaryOf(context))),
          const SizedBox(height: 10),
          ...quizzes.map((qz) {
            final qId = SafeParse.toInt(qz['quiz_id'] ?? qz['id']);
            final qTitle = (qz['quiz_title'] ?? qz['title'] ?? 'Topic Quiz').toString();
            final totalQ = SafeParse.toInt(qz['total_questions']);
            return Container(
              margin: const EdgeInsets.only(bottom: 10),
              decoration: AppStyles.glassCardDecoration(context),
              child: ListTile(
                leading: const CircleAvatar(
                  backgroundColor: AppColors.primarySubtle,
                  child: Icon(Icons.quiz_outlined, color: AppColors.primaryDark),
                ),
                title: Text(qTitle, style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: AppColors.textPrimaryOf(context))),
                subtitle: Text('$totalQ MCQs', style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context))),
                trailing: ElevatedButton(
                  onPressed: qId > 0
                      ? () => Navigator.push(context, MaterialPageRoute(builder: (_) => QuizInstructionsScreen(quizId: qId)))
                      : null,
                  style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary),
                  child: const Text('Start', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12)),
                ),
              ),
            );
          }),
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

  Widget _buildTextbookBlock(Map<String, dynamic> blk) {
    final type = (blk['type'] ?? 'text').toString().toLowerCase();
    final label = (blk['label'] ?? '').toString().trim();
    final body = (blk['body'] ?? '').toString().trim();
    if (body.isEmpty && label.isEmpty) return const SizedBox.shrink();

    if (type == 'text') {
      return Container(
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.all(15),
        decoration: AppStyles.glassCardDecoration(context),
        child: SelectableText(
          body,
          style: TextStyle(fontSize: 14.5, height: 1.7, color: AppColors.textPrimaryOf(context)),
        ),
      );
    }

    final isDark = AppColors.isDark(context);
    Color accent;
    Color bg;
    switch (type) {
      case 'definition':
        accent = const Color(0xFF08783F);
        bg = isDark ? const Color(0xFF132A22) : const Color(0xFFF0FDF4);
        break;
      case 'concept':
        accent = const Color(0xFF0284C7);
        bg = isDark ? const Color(0xFF0F2537) : const Color(0xFFF0F9FF);
        break;
      case 'exam':
        accent = const Color(0xFFD97706);
        bg = isDark ? const Color(0xFF2B2112) : const Color(0xFFFFFBEB);
        break;
      case 'example':
        accent = const Color(0xFF7C3AED);
        bg = isDark ? const Color(0xFF211A36) : const Color(0xFFF5F3FF);
        break;
      case 'revision':
        accent = const Color(0xFF0D9488);
        bg = isDark ? const Color(0xFF102A28) : const Color(0xFFF0FDFA);
        break;
      case 'summary':
      case 'takeaways':
        accent = const Color(0xFF15803D);
        bg = isDark ? const Color(0xFF132A22) : const Color(0xFFECFDF5);
        break;
      case 'note':
        accent = const Color(0xFFDC2626);
        bg = isDark ? const Color(0xFF2D161A) : const Color(0xFFFEF2F2);
        break;
      case 'authors':
      case 'flowchart':
        accent = const Color(0xFF0891B2);
        bg = isDark ? const Color(0xFF102A30) : const Color(0xFFECFEFF);
        break;
      case 'facts':
        accent = const Color(0xFF2563EB);
        bg = isDark ? const Color(0xFF11213D) : const Color(0xFFEFF6FF);
        break;
      case 'scientific':
      case 'diagram':
        accent = const Color(0xFF16A34A);
        bg = isDark ? const Color(0xFF132A22) : const Color(0xFFF0FDF4);
        break;
      case 'formula':
        accent = const Color(0xFF4F46E5);
        bg = isDark ? const Color(0xFF1B1E3B) : const Color(0xFFEEF2FF);
        break;
      case 'pyq':
        accent = const Color(0xFF7E22CE);
        bg = isDark ? const Color(0xFF241633) : const Color(0xFFFAF5FF);
        break;
      case 'jrf':
        accent = const Color(0xFFB45309);
        bg = isDark ? const Color(0xFF2B2112) : const Color(0xFFFFFBEB);
        break;
      case 'trick':
        accent = const Color(0xFFE11D48);
        bg = isDark ? const Color(0xFF2E1520) : const Color(0xFFFFF1F2);
        break;
      default:
        accent = AppColors.primary;
        bg = AppColors.surfaceOf(context);
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.fromLTRB(14, 13, 14, 13),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(12),
        border: Border(
          left: BorderSide(color: accent, width: 4),
          top: BorderSide(color: accent.withOpacity(0.18)),
          right: BorderSide(color: accent.withOpacity(0.18)),
          bottom: BorderSide(color: accent.withOpacity(0.18)),
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (label.isNotEmpty) ...[
            Text(
              label.toUpperCase(),
              style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w800, color: accent, letterSpacing: 0.45),
            ),
            const SizedBox(height: 6),
          ],
          SelectableText(
            body,
            style: TextStyle(fontSize: 14.5, height: 1.68, color: AppColors.textPrimaryOf(context)),
          ),
        ],
      ),
    );
  }
}
