import 'package:flutter/material.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_styles.dart';
import '../../../core/utils/safe_parse.dart';
import '../../../core/utils/series_folder_helper.dart';
import '../../../core/widgets/language_toggle.dart';
import '../../../core/widgets/series_folder_accordion.dart';
import '../../../core/widgets/state_views.dart';
import '../../quiz_cbt/screens/cbt_exam_screen.dart';
import '../../quiz_cbt/screens/quiz_instructions_screen.dart';
import '../../subscriptions/screens/subscription_plans_screen.dart';

class PracticeSetsScreen extends StatefulWidget {
  final int initialTab;
  const PracticeSetsScreen({super.key, this.initialTab = 0});

  @override
  State<PracticeSetsScreen> createState() => _PracticeSetsScreenState();
}

class _PracticeSetsScreenState extends State<PracticeSetsScreen> with WidgetsBindingObserver {
  bool _isLoadingSubjects = true;
  List<dynamic> _subjects = [];
  String? _subjectsError;
  String _subjectSearchQuery = '';
  final TextEditingController _subjectSearchController = TextEditingController();

  bool _isLoadingExams = true;
  List<dynamic> _exams = [];
  String? _examsError;
  String _examSearchQuery = '';
  final TextEditingController _examSearchController = TextEditingController();

  bool _isLoadingBooks = true;
  List<dynamic> _books = [];
  String? _booksError;
  String _bookSearchQuery = '';
  final Set<int> _favoriteBookIds = {};
  final TextEditingController _bookSearchController = TextEditingController();

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _subjectSearchController.dispose();
    _examSearchController.dispose();
    _bookSearchController.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _loadAllCatalogs(forceRefresh: true);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && mounted) {
      _loadAllCatalogs(forceRefresh: true);
    }
  }

  void _loadAllCatalogs({bool forceRefresh = false}) {
    _fetchSubjects(forceRefresh: forceRefresh);
    _fetchExams(forceRefresh: forceRefresh);
    _fetchBooks(forceRefresh: forceRefresh);
  }

  Future<void> _fetchSubjects({bool forceRefresh = false}) async {
    setState(() {
      _isLoadingSubjects = true;
      _subjectsError = null;
    });
    try {
      final res = await ApiClient.get(ApiEndpoints.practiceSubjects, forceRefresh: forceRefresh);
      if (res is List<dynamic>) {
        setState(() {
          _subjects = res;
          _isLoadingSubjects = false;
        });
        return;
      }
      setState(() {
        _subjects = [];
        _isLoadingSubjects = false;
      });
    } catch (e) {
      setState(() {
        _subjectsError = e.toString();
        _isLoadingSubjects = false;
      });
    }
  }

  Future<void> _fetchExams({bool forceRefresh = false}) async {
    setState(() {
      _isLoadingExams = true;
      _examsError = null;
    });
    try {
      final res = await ApiClient.get('${ApiEndpoints.examinations}?only_with_content=1', forceRefresh: forceRefresh);
      if (res is List<dynamic>) {
        final realExams = res.where((raw) {
          if (raw is! Map) return false;
          return SafeParse.toInt(raw['practice_sets_count']) > 0;
        }).toList();
        setState(() {
          _exams = realExams;
          _isLoadingExams = false;
        });
        return;
      }
      setState(() {
        _exams = [];
        _isLoadingExams = false;
      });
    } catch (e) {
      setState(() {
        _examsError = e.toString();
        _isLoadingExams = false;
      });
    }
  }

  Future<void> _fetchBooks({bool forceRefresh = false}) async {
    setState(() {
      _isLoadingBooks = true;
      _booksError = null;
    });
    try {
      final res = await ApiClient.get(ApiEndpoints.practiceBooks, forceRefresh: forceRefresh);
      if (res is List<dynamic>) {
        setState(() {
          _books = res;
          _isLoadingBooks = false;
        });
        return;
      }
      setState(() {
        _books = [];
        _isLoadingBooks = false;
      });
    } catch (e) {
      setState(() {
        _booksError = e.toString();
        _isLoadingBooks = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 3,
      initialIndex: widget.initialTab.clamp(0, 2),
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Practice Question Drills', style: TextStyle(fontWeight: FontWeight.bold)),
          actions: const [
            Padding(
              padding: EdgeInsets.only(right: 14.0),
              child: LanguageToggle(),
            ),
          ],
          bottom: const TabBar(
            labelColor: AppColors.primary,
            unselectedLabelColor: AppColors.textSecondaryLight,
            indicatorColor: AppColors.primary,
            indicatorWeight: 3,
            labelStyle: TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
            tabs: [
              Tab(icon: Icon(Icons.menu_book, size: 20), text: 'By Subjects'),
              Tab(icon: Icon(Icons.school, size: 20), text: 'By Exams'),
              Tab(icon: Icon(Icons.library_books, size: 20), text: 'By Books'),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            _safeBuildTab('Subjects', _buildSubjectsTab, () => _fetchSubjects(forceRefresh: true)),
            _safeBuildTab('Exams', _buildExamsTab, () => _fetchExams(forceRefresh: true)),
            _safeBuildTab('Books', _buildBooksTab, () => _fetchBooks(forceRefresh: true)),
          ],
        ),
      ),
    );
  }

  Widget _safeBuildTab(String tabName, Widget Function() builder, VoidCallback onRetry) {
    try {
      return builder();
    } catch (e) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24.0),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(Icons.refresh_rounded, size: 44, color: AppColors.primary),
              const SizedBox(height: 14),
              Text('Unable to load $tabName catalog', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
              const SizedBox(height: 8),
              const Text('Please tap below to refresh or verify your connection.', textAlign: TextAlign.center, style: TextStyle(color: AppColors.textSecondaryLight, fontSize: 13)),
              const SizedBox(height: 18),
              ElevatedButton.icon(
                onPressed: onRetry,
                icon: const Icon(Icons.refresh, size: 16),
                label: const Text('Refresh'),
                style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary, foregroundColor: Colors.white),
              ),
            ],
          ),
        ),
      );
    }
  }

  // Helper to choose themed icons for subjects
  IconData _getSubjectIcon(String name) {
    final lower = name.toLowerCase();
    if (lower.contains('engineer') || lower.contains('machin') || lower.contains('power')) return Icons.settings;
    if (lower.contains('agricultural entomology')) return Icons.biotech;
    if (lower.contains('entomology') || lower.contains('insect')) return Icons.pest_control;
    if (lower.contains('meterolog') || lower.contains('meteorolog') || lower.contains('weather')) return Icons.wb_cloudy;
    if (lower.contains('stat') || lower.contains('economic') || lower.contains('market')) return Icons.bar_chart;
    if (lower.contains('agronomy') || lower.contains('crop')) return Icons.agriculture;
    if (lower.contains('animal') || lower.contains('dairy') || lower.contains('livestock')) return Icons.pets;
    if (lower.contains('soil') && !lower.contains('chemistry')) return Icons.terrain;
    if (lower.contains('chemistry') || lower.contains('physiolog') || lower.contains('social') || lower.contains('veterinary')) return Icons.science_outlined;
    if (lower.contains('genetics') || lower.contains('breeding')) return Icons.biotech;
    if (lower.contains('horticulture') || lower.contains('pathology') || lower.contains('forestry')) return Icons.local_florist;
    if (lower.contains('extension')) return Icons.connect_without_contact;
    return Icons.eco;
  }

  // 1. Subjects Tab (Subjects with published practice sets matching website)
  Widget _buildSubjectsTab() {
    if (_isLoadingSubjects) return const LoadingView(message: 'Loading subject practice sets...');
    if (_subjectsError != null) return ErrorStateView(message: _subjectsError!, onRetry: () => _fetchSubjects(forceRefresh: true));
    if (_subjects.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _fetchSubjects(forceRefresh: true),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const [
            SizedBox(height: 60),
            EmptyStateView(
              title: 'No Subjects Found',
              description: 'Subjects will appear here once published on the website.',
            ),
          ],
        ),
      );
    }

    final query = _subjectSearchQuery.trim().toLowerCase();
    final filteredSubjects = _subjects.where((raw) {
      if (raw is! Map) return false;
      if (query.isEmpty) return true;
      final name = (raw['name'] ?? '').toString().toLowerCase();
      final desc = (raw['description'] ?? '').toString().toLowerCase();
      return name.contains(query) || desc.contains(query);
    }).toList();

    final bool isDark = AppColors.isDark(context);
    final bool isStudy = AppColors.isStudy(context);

    return RefreshIndicator(
      onRefresh: () => _fetchSubjects(forceRefresh: true),
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        children: [
          // Hero Banner Card (matching Website Practice by Subject header)
          Container(
            margin: const EdgeInsets.only(bottom: 14),
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              gradient: isDark
                  ? const LinearGradient(
                      colors: [Color(0xFF1E293B), Color(0xFF132A22)],
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                    )
                  : (isStudy
                      ? const LinearGradient(
                          colors: [Color(0xFFFFFDF7), Color(0xFFEEF7EA)],
                          begin: Alignment.topLeft,
                          end: Alignment.bottomRight,
                        )
                      : const LinearGradient(
                          colors: [Color(0xFFFFFFFF), Color(0xFFEDF9F1)],
                          begin: Alignment.topLeft,
                          end: Alignment.bottomRight,
                        )),
              borderRadius: BorderRadius.circular(18),
              border: Border.all(
                color: AppColors.borderOf(context),
              ),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(isDark ? 0.25 : 0.04),
                  blurRadius: 12,
                  offset: const Offset(0, 4),
                ),
              ],
            ),
            child: Row(
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: Image.asset(
                    'assets/images/pathway_subjects.jpg',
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
                          'Practice by Subject',
                          style: TextStyle(
                            color: isDark ? const Color(0xFF4ADE80) : const Color(0xFF0B6E38),
                            fontSize: 10.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        'Practice by Subject',
                        style: TextStyle(
                          fontSize: 19,
                          fontWeight: FontWeight.w800,
                          color: AppColors.textPrimaryOf(context),
                          letterSpacing: -0.3,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Subject-wise practice sets to strengthen your concepts and prepare for exams.',
                        style: TextStyle(
                          fontSize: 11.5,
                          color: AppColors.textSecondaryOf(context),
                          height: 1.35,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),

          Container(
            margin: const EdgeInsets.only(bottom: 14),
            decoration: AppStyles.glassCardDecoration(context),
            child: TextField(
              controller: _subjectSearchController,
              onChanged: (v) => setState(() => _subjectSearchQuery = v),
              decoration: InputDecoration(
                hintText: 'Search by subject name...',
                hintStyle: const TextStyle(fontSize: 13),
                prefixIcon: const Icon(Icons.search, size: 18, color: AppColors.primary),
                suffixIcon: _subjectSearchQuery.isNotEmpty
                    ? IconButton(
                        icon: const Icon(Icons.clear, size: 16),
                        onPressed: () {
                          _subjectSearchController.clear();
                          setState(() => _subjectSearchQuery = '');
                        },
                      )
                    : null,
                border: InputBorder.none,
                contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
              ),
            ),
          ),
          if (filteredSubjects.isEmpty)
            const Padding(
              padding: EdgeInsets.only(top: 40),
              child: EmptyStateView(
                title: 'No Matching Subjects',
                description: 'Try another subject name to filter this list.',
              ),
            )
          else
            ...filteredSubjects.map((raw) {
              try {
                final s = Map<String, dynamic>.from(raw as Map);
                final id = SafeParse.toInt(s['id']);
                final name = (s['name'] ?? 'Subject').toString();
                final description = (s['description'] ?? '').toString();
                final setsCount = SafeParse.toInt(s['practice_sets_count']);
                final topicsCount = SafeParse.toInt(s['topics_count']);
                final icon = _getSubjectIcon(name);

                return Container(
                  margin: const EdgeInsets.only(bottom: 12),
                  decoration: AppStyles.glassCardDecoration(context),
                  child: Material(
                    color: Colors.transparent,
                    borderRadius: AppStyles.borderRadiusL,
                    child: InkWell(
                      onTap: () => _openSubjectSets(id, name),
                      borderRadius: AppStyles.borderRadiusL,
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Container(
                                  width: 44,
                                  height: 44,
                                  decoration: const BoxDecoration(
                                    color: AppColors.primarySubtle,
                                    shape: BoxShape.circle,
                                  ),
                                  child: Icon(icon, color: AppColors.primary, size: 22),
                                ),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                  decoration: BoxDecoration(
                                    color: AppColors.primarySubtle,
                                    borderRadius: BorderRadius.circular(20),
                                    border: Border.all(color: const Color(0xFFBBF7D0)),
                                  ),
                                  child: Text(
                                    '$setsCount ${setsCount == 1 ? 'Practice Set' : 'Practice Sets'}',
                                    style: const TextStyle(
                                      fontSize: 11.5,
                                      color: AppColors.primaryDark,
                                      fontWeight: FontWeight.bold,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 12),
                            Text(
                              name,
                              style: TextStyle(
                                fontWeight: FontWeight.bold,
                                fontSize: 15.5,
                                color: AppColors.textPrimaryOf(context),
                              ),
                            ),
                            if (description.isNotEmpty) ...[
                              const SizedBox(height: 4),
                              Text(
                                description,
                                style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context)),
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ],
                            const SizedBox(height: 12),
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Row(
                                  children: [
                                    Icon(Icons.description_outlined, size: 14, color: AppColors.textSecondaryOf(context)),
                                    const SizedBox(width: 5),
                                    Text(
                                      '$topicsCount ${topicsCount == 1 ? 'Topic' : 'Topics'}',
                                      style: TextStyle(
                                        fontSize: 12,
                                        fontWeight: FontWeight.w500,
                                        color: AppColors.textSecondaryOf(context),
                                      ),
                                    ),
                                  ],
                                ),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                                  decoration: BoxDecoration(
                                    color: AppColors.primary,
                                    borderRadius: BorderRadius.circular(8),
                                  ),
                                  child: const Row(
                                    mainAxisSize: MainAxisSize.min,
                                    children: [
                                      Text(
                                        'Explore Subject',
                                        style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600),
                                      ),
                                      SizedBox(width: 4),
                                      Icon(Icons.arrow_forward, size: 13, color: Colors.white),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                );
              } catch (_) {
                return const SizedBox.shrink();
              }
            }),
        ],
      ),
    );
  }

  // 2. Exams Tab
  Widget _buildExamsTab() {
    return PracticeExamsCatalogBody(
      isLoading: _isLoadingExams,
      error: _examsError,
      exams: _exams,
      searchQuery: _examSearchQuery,
      searchController: _examSearchController,
      onSearchChanged: (v) => setState(() => _examSearchQuery = v),
      onClearSearch: () {
        _examSearchController.clear();
        setState(() => _examSearchQuery = '');
      },
      onRefresh: () => _fetchExams(forceRefresh: true),
      onOpenExam: (id, name, code, desc) => _openExamSets(id, name, code: code, description: desc),
    );
  }

  // 3. Books Tab
  Widget _buildBooksTab() {
    if (_isLoadingBooks) return const LoadingView(message: 'Loading standard books...');
    if (_booksError != null) return ErrorStateView(message: _booksError!, onRetry: () => _fetchBooks(forceRefresh: true));

    final isDark = Theme.of(context).brightness == Brightness.dark;
    final allBooks = _books;

    if (allBooks.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _fetchBooks(forceRefresh: true),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const [
            SizedBox(height: 60),
            EmptyStateView(
              title: 'No Practice Books Found',
              description: 'Practice books will appear here once published on the website.',
            ),
          ],
        ),
      );
    }

    // Filter books based on search query
    final displayBooks = allBooks.where((b) {
      if (b is! Map) return false;
      if (_bookSearchQuery.trim().isEmpty) return true;
      final q = _bookSearchQuery.toLowerCase().trim();
      final title = (b['title'] ?? '').toString().toLowerCase();
      final author = (b['author'] ?? '').toString().toLowerCase();
      return title.contains(q) || author.contains(q);
    }).toList();

    return RefreshIndicator(
      onRefresh: () => _fetchBooks(forceRefresh: true),
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        children: [
        // 1. Top Hero Card matching screenshot
        Container(
          margin: const EdgeInsets.only(bottom: 16),
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(
            gradient: LinearGradient(
              colors: isDark
                  ? [const Color(0xFF132A1C), const Color(0xFF0F1E16)]
                  : [const Color(0xFFEAF8EE), const Color(0xFFF3FAF4)],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
            borderRadius: BorderRadius.circular(20),
            border: Border.all(
              color: isDark ? const Color(0xFF234C31) : const Color(0xFFBCE3C8),
            ),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withOpacity(0.04),
                blurRadius: 10,
                offset: const Offset(0, 4),
              ),
            ],
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Breadcrumb
              Row(
                children: [
                  const Icon(Icons.home_outlined, size: 14, color: AppColors.primary),
                  const SizedBox(width: 4),
                  Text(
                    'Practice Sets > Practice by Book',
                    style: TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w600,
                      color: isDark ? const Color(0xFF68D391) : const Color(0xFF1B6B38),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              // Title & Banner Image
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        RichText(
                          text: TextSpan(
                            style: TextStyle(
                              fontSize: 17,
                              fontWeight: FontWeight.w800,
                              color: isDark ? Colors.white : const Color(0xFF0F2F19),
                              fontFamily: 'Inter',
                              height: 1.25,
                            ),
                            children: const [
                              TextSpan(text: 'Practice by Book '),
                              TextSpan(
                                text: '— Standard Reference Literature',
                                style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14.5),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          'Solve chapter-wise practice tests based on authoritative agricultural textbooks and competitive handbooks.',
                          style: TextStyle(
                            fontSize: 11.5,
                            color: isDark ? Colors.grey[400] : const Color(0xFF4A5568),
                            height: 1.35,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 10),
                  ClipRRect(
                    borderRadius: BorderRadius.circular(12),
                    child: Image.asset(
                      'assets/images/pathway_books.jpg',
                      width: 68,
                      height: 68,
                      fit: BoxFit.cover,
                      errorBuilder: (_, __, ___) => Container(
                        width: 68,
                        height: 68,
                        color: AppColors.primarySubtle,
                        child: const Icon(Icons.menu_book, color: AppColors.primary, size: 32),
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              // 4 Feature Pills in a horizontal scrollable row
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                physics: const BouncingScrollPhysics(),
                child: Row(
                  children: [
                    _buildHeroFeaturePill(Icons.menu_book_outlined, 'Authoritative Books', isDark),
                    const SizedBox(width: 8),
                    _buildHeroFeaturePill(Icons.description_outlined, 'Chapter-wise Practice Sets', isDark),
                    const SizedBox(width: 8),
                    _buildHeroFeaturePill(Icons.layers_outlined, 'Exam-oriented MCQs', isDark),
                    const SizedBox(width: 8),
                    _buildHeroFeaturePill(Icons.track_changes_outlined, 'Build Strong Concepts', isDark),
                  ],
                ),
              ),
            ],
          ),
        ),

        // 2. Filter & Search Bar
        Container(
          margin: const EdgeInsets.only(bottom: 18),
          child: Row(
            children: [
              Expanded(
                child: Container(
                  height: 46,
                  decoration: BoxDecoration(
                    color: isDark ? const Color(0xFF1E293B) : Colors.white,
                    borderRadius: BorderRadius.circular(24),
                    border: Border.all(
                      color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                    ),
                  ),
                  child: TextField(
                    controller: _bookSearchController,
                    onChanged: (val) {
                      setState(() {
                        _bookSearchQuery = val;
                      });
                    },
                    decoration: InputDecoration(
                      hintText: 'Search by book title or author name...',
                      hintStyle: TextStyle(
                        fontSize: 12,
                        color: isDark ? Colors.grey[500] : const Color(0xFF94A3B8),
                      ),
                      prefixIcon: const Icon(Icons.search, size: 18, color: AppColors.primary),
                      suffixIcon: _bookSearchQuery.isNotEmpty
                          ? IconButton(
                              icon: const Icon(Icons.clear, size: 16),
                              onPressed: () {
                                _bookSearchController.clear();
                                setState(() {
                                  _bookSearchQuery = '';
                                });
                              },
                            )
                          : null,
                      border: InputBorder.none,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Container(
                height: 46,
                padding: const EdgeInsets.symmetric(horizontal: 16),
                decoration: BoxDecoration(
                  color: const Color(0xFF0F5A29),
                  borderRadius: BorderRadius.circular(24),
                  boxShadow: [
                    BoxShadow(
                      color: const Color(0xFF0F5A29).withOpacity(0.3),
                      blurRadius: 8,
                      offset: const Offset(0, 3),
                    ),
                  ],
                ),
                child: const Center(
                  child: Text(
                    'Search',
                    style: TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                      fontSize: 13,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),

        // 3. Book Cards List
        if (displayBooks.isEmpty)
          Center(
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 40),
              child: Column(
                children: [
                  Icon(Icons.search_off, size: 48, color: Colors.grey[400]),
                  const SizedBox(height: 12),
                  Text(
                    'No standard books match "$_bookSearchQuery"',
                    style: TextStyle(fontSize: 14, color: isDark ? Colors.grey[400] : Colors.grey[600]),
                  ),
                ],
              ),
            ),
          )
        else
          ...displayBooks.map((b) {
            try {
              if (b is! Map) return const SizedBox.shrink();
              return _buildBookCard(Map<String, dynamic>.from(b), isDark);
            } catch (_) {
              return const SizedBox.shrink();
            }
          }),
      ],
    ),
  );
}

  Widget _buildHeroFeaturePill(IconData icon, String label, bool isDark) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1C3A27) : const Color(0xFFD8F3DF),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(
          color: isDark ? const Color(0xFF285E3B) : const Color(0xFFB4E6C1),
        ),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 13, color: const Color(0xFF117E3A)),
          const SizedBox(width: 5),
          Text(
            label,
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: isDark ? Colors.white70 : const Color(0xFF14532D),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildBookCard(Map<String, dynamic> b, bool isDark) {
    final id = SafeParse.toInt(b['id']);
    final title = (b['title'] ?? 'Textbook').toString();
    final author = (b['author'] ?? '').toString();
    final setsCount = SafeParse.toInt(b['practice_sets_count']);
    final desc = (b['description'] ?? '').toString();
    final coverImageUrl = (b['cover_image_url'] ?? '').toString();
    final accessType = (b['access_type'] ?? 'paid').toString().toLowerCase();
    final isPaid = accessType == 'paid';

    final totalQs = SafeParse.toInt(b['total_questions']);
    final rawSubjectsText = (b['subjects_text'] ?? b['subject_name'] ?? b['category'] ?? '').toString().trim();
    final subjectsText = rawSubjectsText.isNotEmpty ? rawSubjectsText : 'Agriculture';
    final rawQuestionsText = (b['questions_text'] ?? '').toString().trim();
    final questionsText = totalQs > 0
        ? '$totalQs Questions'
        : (rawQuestionsText.isNotEmpty ? rawQuestionsText : (isPaid ? 'Premium Access' : 'Free Access'));

    String imageAsset = 'assets/images/pathway_books.jpg';
    if (b['image_asset'] != null) {
      imageAsset = b['image_asset'];
    } else if (title.toLowerCase().contains('nem raj') || title.toLowerCase().contains('competitive book')) {
      imageAsset = 'assets/images/book_general_agri.jpg';
    } else if (title.toLowerCase().contains('horticulture')) {
      imageAsset = 'assets/images/book_horticulture.jpg';
    } else if (title.toLowerCase().contains('objective')) {
      imageAsset = 'assets/images/pathway_subjects.jpg';
    }

    final isFav = _favoriteBookIds.contains(id);

    Widget coverWidget;
    if (coverImageUrl.startsWith('http')) {
      coverWidget = Image.network(
        coverImageUrl,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) => Image.asset(
          imageAsset,
          fit: BoxFit.cover,
          errorBuilder: (_, __, ___) => Container(
            color: const Color(0xFFE8F5E9),
            child: const Center(child: Icon(Icons.book, size: 54, color: AppColors.primary)),
          ),
        ),
      );
    } else {
      coverWidget = Image.asset(
        imageAsset,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) => Container(
          color: const Color(0xFFE8F5E9),
          child: const Center(child: Icon(Icons.book, size: 54, color: AppColors.primary)),
        ),
      );
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 20),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B) : Colors.white,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(
          color: isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0),
        ),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(isDark ? 0.3 : 0.06),
            blurRadius: 16,
            offset: const Offset(0, 6),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // 1. Cover with curved mask & badges
          Stack(
            children: [
              ClipRRect(
                borderRadius: const BorderRadius.vertical(top: Radius.circular(22)),
                child: SizedBox(
                  height: 165,
                  width: double.infinity,
                  child: coverWidget,
                ),
              ),
              Positioned.fill(
                child: ClipRRect(
                  borderRadius: const BorderRadius.vertical(top: Radius.circular(22)),
                  child: Container(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        colors: [
                          Colors.black.withOpacity(0.12),
                          Colors.transparent,
                          Colors.black.withOpacity(0.35),
                        ],
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                      ),
                    ),
                  ),
                ),
              ),
              // Top-left: ACCESS Badge
              Positioned(
                top: 12,
                left: 12,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                  decoration: BoxDecoration(
                    color: isPaid ? const Color(0xFFFBF1D3) : const Color(0xFFD1FAE5),
                    borderRadius: BorderRadius.circular(20),
                    border: Border.all(color: isPaid ? const Color(0xFFF6D682) : const Color(0xFF6EE7B7), width: 1.2),
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withOpacity(0.12),
                        blurRadius: 6,
                        offset: const Offset(0, 2),
                      ),
                    ],
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(isPaid ? '👑' : '🌟', style: const TextStyle(fontSize: 10)),
                      const SizedBox(width: 4),
                      Text(
                        isPaid ? 'PREMIUM ACCESS' : 'FREE ACCESS',
                        style: TextStyle(
                          fontSize: 10,
                          fontWeight: FontWeight.w800,
                          letterSpacing: 0.5,
                          color: isPaid ? const Color(0xFF8D5300) : const Color(0xFF065F46),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              // Top-right: Favorite Heart Button
              Positioned(
                top: 10,
                right: 12,
                child: InkWell(
                  onTap: () {
                    setState(() {
                      if (isFav) {
                        _favoriteBookIds.remove(id);
                      } else {
                        _favoriteBookIds.add(id);
                      }
                    });
                  },
                  borderRadius: BorderRadius.circular(20),
                  child: Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: Colors.white.withOpacity(0.92),
                      shape: BoxShape.circle,
                      boxShadow: [
                        BoxShadow(
                          color: Colors.black.withOpacity(0.15),
                          blurRadius: 6,
                          offset: const Offset(0, 2),
                        ),
                      ],
                    ),
                    child: Icon(
                      isFav ? Icons.favorite : Icons.favorite_border,
                      size: 19,
                      color: isFav ? const Color(0xFFE53E3E) : const Color(0xFF2D3748),
                    ),
                  ),
                ),
              ),
            ],
          ),

          // 2. Card Content Body
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                // Title
                Text(
                  title,
                  style: TextStyle(
                    fontSize: 17,
                    fontWeight: FontWeight.w800,
                    color: isDark ? Colors.white : const Color(0xFF1A202C),
                    letterSpacing: -0.2,
                  ),
                ),
                if (author.isNotEmpty) ...[
                  const SizedBox(height: 5),
                  Row(
                    children: [
                      Icon(
                        Icons.person_outline,
                        size: 15,
                        color: isDark ? Colors.grey[400] : const Color(0xFF718096),
                      ),
                      const SizedBox(width: 4),
                      Expanded(
                        child: Text(
                          'By Reference: $author',
                          style: TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w500,
                            color: isDark ? Colors.grey[400] : const Color(0xFF4A5568),
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ],
                  ),
                ],
                if (desc.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Text(
                    desc,
                    style: TextStyle(
                      fontSize: 12,
                      height: 1.4,
                      color: isDark ? Colors.grey[300] : const Color(0xFF718096),
                    ),
                    maxLines: 3,
                    overflow: TextOverflow.ellipsis,
                  ),
                ],
                const SizedBox(height: 14),

                // 3. Meta stats row
                Container(
                  padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 10),
                  decoration: BoxDecoration(
                    color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAF9),
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(
                      color: isDark ? const Color(0xFF334155) : const Color(0xFFEEF2F6),
                    ),
                  ),
                  child: Row(
                    children: [
                      Expanded(
                        child: Row(
                          children: [
                            const Icon(Icons.description_outlined, size: 14, color: AppColors.primary),
                            const SizedBox(width: 4),
                            Expanded(
                              child: Text(
                                '$setsCount Sets',
                                style: const TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w700,
                                  color: AppColors.primary,
                                ),
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Container(width: 1, height: 16, color: Colors.grey[300]),
                      Expanded(
                        child: Padding(
                          padding: const EdgeInsets.only(left: 6),
                          child: Row(
                            children: [
                              const Icon(Icons.layers_outlined, size: 14, color: AppColors.primary),
                              const SizedBox(width: 4),
                              Expanded(
                                child: Text(
                                  subjectsText,
                                  style: TextStyle(
                                    fontSize: 11,
                                    fontWeight: FontWeight.w600,
                                    color: isDark ? Colors.grey[300] : const Color(0xFF2D3748),
                                  ),
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                      Container(width: 1, height: 16, color: Colors.grey[300]),
                      Expanded(
                        child: Padding(
                          padding: const EdgeInsets.only(left: 6),
                          child: Row(
                            children: [
                              const Icon(Icons.bar_chart_outlined, size: 14, color: AppColors.primary),
                              const SizedBox(width: 4),
                              Expanded(
                                child: Text(
                                  questionsText,
                                  style: TextStyle(
                                    fontSize: 11,
                                    fontWeight: FontWeight.w600,
                                    color: isDark ? Colors.grey[300] : const Color(0xFF2D3748),
                                  ),
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),

                // 4. Action button: Explore Practice Sets ->
                InkWell(
                  onTap: () => _openBookSets(id, title),
                  borderRadius: BorderRadius.circular(30),
                  child: Container(
                    height: 48,
                    padding: const EdgeInsets.symmetric(horizontal: 18),
                    decoration: BoxDecoration(
                      gradient: const LinearGradient(
                        colors: [Color(0xFF0F5A29), Color(0xFF147A38)],
                        begin: Alignment.centerLeft,
                        end: Alignment.centerRight,
                      ),
                      borderRadius: BorderRadius.circular(30),
                      boxShadow: [
                        BoxShadow(
                          color: const Color(0xFF0F5A29).withOpacity(0.28),
                          blurRadius: 10,
                          offset: const Offset(0, 4),
                        ),
                      ],
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        const Text(
                          'Explore Practice Sets',
                          style: TextStyle(
                            color: Colors.white,
                            fontSize: 14,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 0.2,
                          ),
                        ),
                        const SizedBox(width: 8),
                        Container(
                          width: 26,
                          height: 26,
                          decoration: const BoxDecoration(
                            color: Colors.white,
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.arrow_forward,
                            size: 15,
                            color: Color(0xFF0F5A29),
                          ),
                        ),
                      ],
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

  void _openBookSets(int bookId, String title) {
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => GenericSetsListScreen(
          title: title,
          fetchUrl: ApiEndpoints.bookSets(bookId),
          dataKey: 'sets',
        ),
      ),
    );
  }

  void _openSubjectSets(int subjectId, String title) {
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => GenericSetsListScreen(
          title: title,
          fetchUrl: ApiEndpoints.subjectSets(subjectId),
          dataKey: 'sets',
        ),
      ),
    );
  }

  void _openExamSets(int examId, String title, {String code = '', String description = ''}) {
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => ExamSubjectsScreen(
          examId: examId,
          examTitle: title,
          examCode: code,
          examDescription: description,
        ),
      ),
    );
  }
}

/// Shared Practice by Exams catalog body reused by both PracticeSetsScreen and ExaminationsScreen.
class PracticeExamsCatalogBody extends StatelessWidget {
  final bool isLoading;
  final String? error;
  final List<dynamic> exams;
  final String searchQuery;
  final TextEditingController searchController;
  final ValueChanged<String> onSearchChanged;
  final VoidCallback onClearSearch;
  final Future<void> Function() onRefresh;
  final void Function(int id, String name, String code, String desc) onOpenExam;

  const PracticeExamsCatalogBody({
    super.key,
    required this.isLoading,
    required this.error,
    required this.exams,
    required this.searchQuery,
    required this.searchController,
    required this.onSearchChanged,
    required this.onClearSearch,
    required this.onRefresh,
    required this.onOpenExam,
  });

  @override
  Widget build(BuildContext context) {
    if (isLoading) return const LoadingView(message: 'Loading competitive examinations...');
    if (error != null) return ErrorStateView(message: error!, onRetry: () => onRefresh());
    if (exams.isEmpty) {
      return RefreshIndicator(
        onRefresh: onRefresh,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const [
            SizedBox(height: 60),
            EmptyStateView(
              title: 'No Examinations Found',
              description: 'Examinations will appear here once published on the website.',
            ),
          ],
        ),
      );
    }

    final bool isDark = AppColors.isDark(context);
    final bool isStudy = AppColors.isStudy(context);
    final query = searchQuery.trim().toLowerCase();
    final filteredExams = exams.where((raw) {
      if (raw is! Map) return false;
      if (query.isEmpty) return true;
      final name = (raw['name'] ?? '').toString().toLowerCase();
      final code = (raw['code'] ?? '').toString().toLowerCase();
      final desc = (raw['description'] ?? '').toString().toLowerCase();
      return name.contains(query) || code.contains(query) || desc.contains(query);
    }).toList();

    return RefreshIndicator(
      onRefresh: onRefresh,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        children: [
          Container(
            margin: const EdgeInsets.only(bottom: 14),
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              gradient: isDark
                  ? const LinearGradient(
                      colors: [Color(0xFF1E293B), Color(0xFF132A22)],
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                    )
                  : (isStudy
                      ? const LinearGradient(
                          colors: [Color(0xFFFFFDF7), Color(0xFFEEF7EA)],
                          begin: Alignment.topLeft,
                          end: Alignment.bottomRight,
                        )
                      : const LinearGradient(
                          colors: [Color(0xFFFFFFFF), Color(0xFFEDF9F1)],
                          begin: Alignment.topLeft,
                          end: Alignment.bottomRight,
                        )),
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: AppColors.borderOf(context)),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(isDark ? 0.25 : 0.04),
                  blurRadius: 12,
                  offset: const Offset(0, 4),
                ),
              ],
            ),
            child: Row(
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: Image.asset(
                    'assets/images/pathway_exams.jpg',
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
                      child: const Icon(Icons.school_rounded, color: Colors.white, size: 32),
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
                          'Practice by Exams',
                          style: TextStyle(
                            color: isDark ? const Color(0xFF4ADE80) : const Color(0xFF0B6E38),
                            fontSize: 10.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        'Competitive Examinations',
                        style: TextStyle(
                          fontSize: 18.5,
                          fontWeight: FontWeight.w800,
                          color: AppColors.textPrimaryOf(context),
                          letterSpacing: -0.3,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Syllabus-aligned subject drills & practice sets for ICAR, ASRB NET, CUET & State PSCs.',
                        style: TextStyle(
                          fontSize: 11.5,
                          color: AppColors.textSecondaryOf(context),
                          height: 1.35,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),

          Container(
            margin: const EdgeInsets.only(bottom: 14),
            decoration: AppStyles.glassCardDecoration(context),
            child: TextField(
              controller: searchController,
              onChanged: onSearchChanged,
              decoration: InputDecoration(
                hintText: 'Search exam name or code (ICAR, NET)...',
                hintStyle: const TextStyle(fontSize: 13),
                prefixIcon: const Icon(Icons.search, size: 18, color: AppColors.primary),
                suffixIcon: searchQuery.isNotEmpty
                    ? IconButton(
                        icon: const Icon(Icons.clear, size: 16),
                        onPressed: onClearSearch,
                      )
                    : null,
                border: InputBorder.none,
                contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
              ),
            ),
          ),

          if (filteredExams.isEmpty)
            const Padding(
              padding: EdgeInsets.only(top: 40),
              child: EmptyStateView(
                title: 'No Matching Examinations',
                description: 'Try another exam name or code to filter this list.',
              ),
            )
          else
            ...filteredExams.map((raw) {
              try {
                final e = Map<String, dynamic>.from(raw as Map);
                final id = SafeParse.toInt(e['id']);
                final name = (e['name'] ?? 'Exam').toString();
                final code = (e['code'] ?? '').toString();
                final desc = (e['description'] ?? '').toString();
                final subjCount = SafeParse.toInt(e['assigned_subjects_count']);
                final setsCount = SafeParse.toInt(e['practice_sets_count']);

                return Container(
                  margin: const EdgeInsets.only(bottom: 12),
                  decoration: AppStyles.glassCardDecoration(context),
                  child: Material(
                    color: Colors.transparent,
                    borderRadius: AppStyles.borderRadiusL,
                    child: InkWell(
                      onTap: () => onOpenExam(id, name, code, desc),
                      borderRadius: AppStyles.borderRadiusL,
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Container(
                                  width: 44,
                                  height: 44,
                                  decoration: const BoxDecoration(
                                    color: AppColors.primarySubtle,
                                    shape: BoxShape.circle,
                                  ),
                                  child: const Icon(Icons.school_rounded, color: AppColors.primary, size: 22),
                                ),
                                Wrap(
                                  spacing: 6,
                                  crossAxisAlignment: WrapCrossAlignment.center,
                                  children: [
                                    if (code.isNotEmpty)
                                      Container(
                                        padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                                        decoration: BoxDecoration(
                                          color: AppColors.canvasOf(context),
                                          borderRadius: BorderRadius.circular(20),
                                          border: Border.all(color: AppColors.borderOf(context)),
                                        ),
                                        child: Text(
                                          code,
                                          style: TextStyle(
                                            fontSize: 11,
                                            fontWeight: FontWeight.bold,
                                            color: AppColors.textSecondaryOf(context),
                                          ),
                                        ),
                                      ),
                                    Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                      decoration: BoxDecoration(
                                        color: AppColors.primarySubtle,
                                        borderRadius: BorderRadius.circular(20),
                                        border: Border.all(color: const Color(0xFFBBF7D0)),
                                      ),
                                      child: Text(
                                        '$setsCount ${setsCount == 1 ? 'Practice Set' : 'Practice Sets'}',
                                        style: const TextStyle(
                                          fontSize: 11.5,
                                          color: AppColors.primaryDark,
                                          fontWeight: FontWeight.bold,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                            const SizedBox(height: 12),
                            Text(
                              name,
                              style: TextStyle(
                                fontWeight: FontWeight.bold,
                                fontSize: 15.5,
                                color: AppColors.textPrimaryOf(context),
                              ),
                            ),
                            if (desc.isNotEmpty) ...[
                              const SizedBox(height: 4),
                              Text(
                                desc,
                                style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context)),
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ],
                            const SizedBox(height: 12),
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Row(
                                  children: [
                                    Icon(Icons.menu_book_outlined, size: 14, color: AppColors.textSecondaryOf(context)),
                                    const SizedBox(width: 5),
                                    Text(
                                      subjCount > 0
                                          ? '$subjCount ${subjCount == 1 ? 'Subject' : 'Subjects'}'
                                          : 'Exam Syllabus',
                                      style: TextStyle(
                                        fontSize: 12,
                                        fontWeight: FontWeight.w500,
                                        color: AppColors.textSecondaryOf(context),
                                      ),
                                    ),
                                  ],
                                ),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                                  decoration: BoxDecoration(
                                    color: AppColors.primary,
                                    borderRadius: BorderRadius.circular(8),
                                  ),
                                  child: const Row(
                                    mainAxisSize: MainAxisSize.min,
                                    children: [
                                      Text(
                                        'Explore Exam',
                                        style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600),
                                      ),
                                      SizedBox(width: 4),
                                      Icon(Icons.arrow_forward, size: 13, color: Colors.white),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                );
              } catch (_) {
                return const SizedBox.shrink();
              }
            }),
        ],
      ),
    );
  }
}

/// Level 2 of Practice by Exams: Exam -> Subjects List (grouped with Chapters & Sets).
class ExamSubjectsScreen extends StatefulWidget {
  final int examId;
  final String examTitle;
  final String examCode;
  final String examDescription;

  const ExamSubjectsScreen({
    super.key,
    required this.examId,
    required this.examTitle,
    this.examCode = '',
    this.examDescription = '',
  });

  @override
  State<ExamSubjectsScreen> createState() => _ExamSubjectsScreenState();
}

class _ExamSubjectsScreenState extends State<ExamSubjectsScreen> {
  bool _isLoading = true;
  String? _error;
  String _examTitle = '';
  String _examCode = '';
  String _examDesc = '';
  List<Map<String, dynamic>> _subjectEntries = [];

  @override
  void initState() {
    super.initState();
    _examTitle = widget.examTitle;
    _examCode = widget.examCode;
    _examDesc = widget.examDescription;
    _fetch();
  }

  Future<void> _fetch() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });

    try {
      final res = await ApiClient.get(ApiEndpoints.examSets(widget.examId), forceRefresh: true);
      final List<Map<String, dynamic>> parsedSubjects = [];

      if (res is Map<String, dynamic>) {
        if (res['examination'] is Map) {
          final ex = Map<String, dynamic>.from(res['examination'] as Map);
          if ((ex['name'] ?? '').toString().isNotEmpty) _examTitle = ex['name'].toString();
          if ((ex['code'] ?? '').toString().isNotEmpty) _examCode = ex['code'].toString();
          if ((ex['description'] ?? '').toString().isNotEmpty) _examDesc = ex['description'].toString();
        }

        // Case A: Server returned structured subject_hierarchy (v3.4.9+)
        if (res['subject_hierarchy'] is List && (res['subject_hierarchy'] as List).isNotEmpty) {
          for (final rawSub in (res['subject_hierarchy'] as List)) {
            if (rawSub is! Map) continue;
            final sub = Map<String, dynamic>.from(rawSub);
            final rawChaps = (sub['chapters'] is List) ? (sub['chapters'] as List) : const [];
            final List<Map<String, dynamic>> chapters = [];
            int totalSets = 0;

            for (final rawCh in rawChaps) {
              if (rawCh is! Map) continue;
              final ch = Map<String, dynamic>.from(rawCh);
              final rawSets = (ch['practice_sets'] is List)
                  ? (ch['practice_sets'] as List)
                  : ((ch['quizzes'] is List) ? (ch['quizzes'] as List) : const []);
              if (rawSets.isEmpty) continue;
              final setsList = rawSets.whereType<Map>().map((q) => Map<String, dynamic>.from(q)).toList();
              totalSets += setsList.length;
              chapters.add({
                'id': SafeParse.toInt(ch['id']),
                'title': (ch['title'] ?? 'Practice Sets').toString(),
                'display_order': SafeParse.toInt(ch['display_order'], 999999),
                'practice_sets': setsList,
              });
            }

            if (totalSets <= 0 || chapters.isEmpty) continue;

            List<Map<String, dynamic>> resolvedChapters = chapters;
            final bool onlySingleCatchAll = chapters.length == 1 && SafeParse.toInt(chapters.first['id']) == 0;
            if (onlySingleCatchAll) {
              final subjName = (sub['subject_name'] ?? sub['name'] ?? 'Practice Sets').toString();
              resolvedChapters = SeriesFolderHelper.groupIntoFolders(
                chapters.first['practice_sets'] as List<dynamic>,
                fallbackTitle: subjName,
                singletonTitle: 'General Practice Sets',
                itemsKey: 'practice_sets',
              );
            }

            parsedSubjects.add({
              'subject_id': SafeParse.toInt(sub['subject_id'] ?? sub['id']),
              'subject_name': (sub['subject_name'] ?? sub['name'] ?? 'Subject').toString(),
              'description': (sub['description'] ?? '').toString(),
              'practice_sets_count': totalSets,
              'chapters': resolvedChapters,
            });
          }
        }

        // Case B: Group flat `hierarchy` items client-side into Subject -> Main Title -> Sets
        if (parsedSubjects.isEmpty && res['hierarchy'] is List && (res['hierarchy'] as List).isNotEmpty) {
          final Map<String, Map<String, dynamic>> subjBuckets = {};
          final Map<String, int> subjOrderMap = {};
          int subjOrderSeq = 0;

          // Seed subject ordering from `subjects` if present
          if (res['subjects'] is List) {
            for (final rs in (res['subjects'] as List)) {
              if (rs is Map) {
                final sid = SafeParse.toInt(rs['id']);
                final sname = (rs['name'] ?? '').toString();
                if (sid > 0) subjOrderMap['id:$sid'] = subjOrderSeq++;
                if (sname.isNotEmpty) subjOrderMap['name:${sname.toLowerCase()}'] = subjOrderSeq++;
              }
            }
          }

          for (final rawItem in (res['hierarchy'] as List)) {
            if (rawItem is! Map) continue;
            final q = Map<String, dynamic>.from(rawItem);
            final sid = SafeParse.toInt(q['subject_id']);
            final sname = (q['subject_name'] ?? '').toString().trim();
            final subjectKey = sid > 0 ? 'id:$sid' : 'name:${sname.toLowerCase()}';
            final displaySubjectName = sname.isNotEmpty ? sname : 'General Practice Sets';

            subjBuckets.putIfAbsent(subjectKey, () {
              return {
                'subject_id': sid,
                'subject_name': displaySubjectName,
                'description': '',
                'order_hint': subjOrderMap[subjectKey] ?? subjOrderMap['name:${sname.toLowerCase()}'] ?? 999999,
                'chapters_map': <String, Map<String, dynamic>>{},
              };
            });

            final mid = SafeParse.toInt(q['main_title_id']);
            final mname = (q['main_title_name'] ?? '').toString().trim();
            final morder = SafeParse.toInt(q['main_title_order'], mid > 0 ? 100 : 999999);
            final chapKey = mid > 0 ? 'mt:$mid' : (mname.isNotEmpty ? 'mt_name:$mname' : 'mt:0');
            final chapTitle = mname.isNotEmpty ? mname : (mid > 0 ? 'Unit $mid' : 'General Practice Sets');

            final chaptersMap = subjBuckets[subjectKey]!['chapters_map'] as Map<String, Map<String, dynamic>>;
            chaptersMap.putIfAbsent(chapKey, () {
              return {
                'id': mid,
                'title': chapTitle,
                'display_order': morder,
                'practice_sets': <Map<String, dynamic>>[],
              };
            });

            (chaptersMap[chapKey]!['practice_sets'] as List<Map<String, dynamic>>).add(q);
          }

          final entriesList = subjBuckets.values.toList()
            ..sort((a, b) {
              final ca = (a['chapters_map'] as Map).isNotEmpty;
              final cb = (b['chapters_map'] as Map).isNotEmpty;
              if (ca != cb) return cb ? 1 : -1;
              final oa = SafeParse.toInt(a['order_hint'], 999999);
              final ob = SafeParse.toInt(b['order_hint'], 999999);
              if (oa != ob) return oa.compareTo(ob);
              return (a['subject_name'] as String).compareTo(b['subject_name'] as String);
            });

          for (final entry in entriesList) {
            final chaps = (entry['chapters_map'] as Map<String, Map<String, dynamic>>).values.toList()
              ..sort((a, b) {
                final oa = SafeParse.toInt(a['display_order'], 999999);
                final ob = SafeParse.toInt(b['display_order'], 999999);
                if (oa != ob) return oa.compareTo(ob);
                return SafeParse.toInt(a['id']).compareTo(SafeParse.toInt(b['id']));
              });

            int totalSets = 0;
            for (final ch in chaps) {
              final sets = ch['practice_sets'] as List<Map<String, dynamic>>;
              sets.sort((a, b) {
                final sa = SafeParse.toInt(a['exam_sort_order'] ?? a['display_order'], 999999);
                final sb = SafeParse.toInt(b['exam_sort_order'] ?? b['display_order'], 999999);
                if (sa != sb) return sa.compareTo(sb);
                return SafeParse.toInt(a['id']).compareTo(SafeParse.toInt(b['id']));
              });
              for (int i = 0; i < sets.length; i++) {
                sets[i]['practice_set_number'] = i + 1;
              }
              totalSets += sets.length;
            }

            if (totalSets <= 0 || chaps.isEmpty) continue;

            List<Map<String, dynamic>> resolvedChaps = chaps;
            final bool onlySingleCatchAll = chaps.length == 1 && SafeParse.toInt(chaps.first['id']) == 0;
            if (onlySingleCatchAll) {
              resolvedChaps = SeriesFolderHelper.groupIntoFolders(
                chaps.first['practice_sets'] as List<dynamic>,
                fallbackTitle: entry['subject_name'].toString(),
                singletonTitle: 'General Practice Sets',
                itemsKey: 'practice_sets',
              );
            }

            parsedSubjects.add({
              'subject_id': entry['subject_id'],
              'subject_name': entry['subject_name'],
              'description': entry['description'],
              'practice_sets_count': totalSets,
              'chapters': resolvedChaps,
            });
          }
        }
      }

      // Put subjects that actually have sets first cleanly
      parsedSubjects.sort((a, b) {
        final ca = SafeParse.toInt(a['practice_sets_count']) > 0;
        final cb = SafeParse.toInt(b['practice_sets_count']) > 0;
        if (ca != cb) return cb ? 1 : -1;
        return 0;
      });

      setState(() {
        _subjectEntries = parsedSubjects;
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _error = e.toString();
        _isLoading = false;
      });
    }
  }

  IconData _getSubjectIcon(String name) {
    final lower = name.toLowerCase();
    if (lower.contains('engineer') || lower.contains('machin') || lower.contains('power')) return Icons.settings;
    if (lower.contains('agricultural entomology')) return Icons.biotech;
    if (lower.contains('entomology') || lower.contains('insect')) return Icons.pest_control;
    if (lower.contains('meterolog') || lower.contains('meteorolog') || lower.contains('weather')) return Icons.wb_cloudy;
    if (lower.contains('stat') || lower.contains('economic') || lower.contains('market')) return Icons.bar_chart;
    if (lower.contains('agronomy') || lower.contains('crop')) return Icons.agriculture;
    if (lower.contains('animal') || lower.contains('dairy') || lower.contains('livestock')) return Icons.pets;
    if (lower.contains('soil') && !lower.contains('chemistry')) return Icons.terrain;
    if (lower.contains('chemistry') || lower.contains('physiolog') || lower.contains('social') || lower.contains('veterinary')) return Icons.science_outlined;
    if (lower.contains('genetics') || lower.contains('breeding')) return Icons.biotech;
    if (lower.contains('horticulture') || lower.contains('pathology') || lower.contains('forestry')) return Icons.local_florist;
    if (lower.contains('extension')) return Icons.connect_without_contact;
    return Icons.eco;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_examTitle, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
      ),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading examination subjects...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: _fetch);

    if (_subjectEntries.isEmpty) {
      return RefreshIndicator(
        onRefresh: _fetch,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const [
            SizedBox(height: 60),
            EmptyStateView(
              title: 'No Subjects Configured Yet',
              description: 'Subjects and practice sets for this examination will appear here once published.',
            ),
          ],
        ),
      );
    }

    int totalExamSets = 0;
    for (final s in _subjectEntries) {
      totalExamSets += SafeParse.toInt(s['practice_sets_count']);
    }

    return RefreshIndicator(
      onRefresh: _fetch,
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
                if (_examCode.isNotEmpty)
                  Container(
                    margin: const EdgeInsets.only(bottom: 8),
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                    decoration: BoxDecoration(
                      color: Colors.white.withOpacity(0.18),
                      borderRadius: BorderRadius.circular(6),
                    ),
                    child: Text(
                      _examCode,
                      style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.bold),
                    ),
                  ),
                Text(
                  _examTitle,
                  style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.bold),
                ),
                if (_examDesc.isNotEmpty) ...[
                  const SizedBox(height: 6),
                  Text(
                    _examDesc,
                    style: const TextStyle(color: Colors.white70, fontSize: 12),
                  ),
                ],
                const SizedBox(height: 10),
                Text(
                  '${_subjectEntries.length} Subjects • $totalExamSets Practice Sets',
                  style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600),
                ),
              ],
            ),
          ),
          ..._subjectEntries.map((sub) {
            final subName = (sub['subject_name'] ?? 'Subject').toString();
            final subDesc = (sub['description'] ?? '').toString();
            final setsCount = SafeParse.toInt(sub['practice_sets_count']);
            final chapters = (sub['chapters'] as List<dynamic>).whereType<Map<String, dynamic>>().toList();

            return Container(
              margin: const EdgeInsets.only(bottom: 12),
              decoration: AppStyles.glassCardDecoration(context),
              child: Material(
                color: Colors.transparent,
                borderRadius: AppStyles.borderRadiusL,
                child: InkWell(
                  onTap: () {
                    Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (_) => ExamSubjectChaptersScreen(
                          examTitle: _examTitle,
                          examCode: _examCode,
                          subjectName: subName,
                          chapters: chapters,
                        ),
                      ),
                    );
                  },
                  borderRadius: AppStyles.borderRadiusL,
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Container(
                              width: 44,
                              height: 44,
                              decoration: const BoxDecoration(
                                color: AppColors.primarySubtle,
                                shape: BoxShape.circle,
                              ),
                              child: Icon(_getSubjectIcon(subName), color: AppColors.primary, size: 22),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(
                                color: setsCount > 0 ? AppColors.primarySubtle : const Color(0xFFF1F5F9),
                                borderRadius: BorderRadius.circular(20),
                                border: Border.all(
                                  color: setsCount > 0 ? const Color(0xFFBBF7D0) : const Color(0xFFE2E8F0),
                                ),
                              ),
                              child: Text(
                                setsCount > 0
                                    ? '$setsCount ${setsCount == 1 ? 'Practice Set' : 'Practice Sets'}'
                                    : 'Coming Soon',
                                style: TextStyle(
                                  fontSize: 11.5,
                                  color: setsCount > 0 ? AppColors.primaryDark : const Color(0xFF64748B),
                                  fontWeight: FontWeight.bold,
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 12),
                        Text(
                          subName,
                          style: TextStyle(
                            fontWeight: FontWeight.bold,
                            fontSize: 15.5,
                            color: AppColors.textPrimaryOf(context),
                          ),
                        ),
                        if (subDesc.isNotEmpty) ...[
                          const SizedBox(height: 4),
                          Text(
                            subDesc,
                            style: TextStyle(fontSize: 12, color: AppColors.textSecondaryOf(context)),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ],
                        const SizedBox(height: 12),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Row(
                              children: [
                                Icon(Icons.folder_open_outlined, size: 14, color: AppColors.textSecondaryOf(context)),
                                const SizedBox(width: 5),
                                Text(
                                  '${chapters.length} ${chapters.length == 1 ? 'Folder' : 'Folders'}',
                                  style: TextStyle(
                                    fontSize: 12,
                                    fontWeight: FontWeight.w500,
                                    color: AppColors.textSecondaryOf(context),
                                  ),
                                ),
                              ],
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                              decoration: BoxDecoration(
                                color: AppColors.primary,
                                borderRadius: BorderRadius.circular(8),
                              ),
                              child: const Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Text(
                                    'Explore Subject',
                                    style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600),
                                  ),
                                  SizedBox(width: 4),
                                  Icon(Icons.arrow_forward, size: 13, color: Colors.white),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            );
          }),
        ],
      ),
    );
  }
}

/// Level 3 & 4 of Practice by Exams: Subject -> Collapsible Chapters (Main Titles) -> Practice Sets.
class ExamSubjectChaptersScreen extends StatefulWidget {
  final String examTitle;
  final String examCode;
  final String subjectName;
  final List<Map<String, dynamic>> chapters;

  const ExamSubjectChaptersScreen({
    super.key,
    required this.examTitle,
    this.examCode = '',
    required this.subjectName,
    required this.chapters,
  });

  @override
  State<ExamSubjectChaptersScreen> createState() => _ExamSubjectChaptersScreenState();
}

class _ExamSubjectChaptersScreenState extends State<ExamSubjectChaptersScreen> {
  String _searchQuery = '';
  String _statusFilter = 'all';
  late List<bool> _expanded;
  final TextEditingController _searchController = TextEditingController();

  @override
  void initState() {
    super.initState();
    _expanded = List<bool>.generate(widget.chapters.length, (i) => i == 0);
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final allSets = <Map<String, dynamic>>[];
    for (final ch in widget.chapters) {
      final list = (ch['practice_sets'] as List<dynamic>? ?? const []).whereType<Map<String, dynamic>>();
      allSets.addAll(list);
    }

    int completedCount = 0;
    for (final s in allSets) {
      if (SafeParse.toBool(s['has_completed']) || s['attempt_status'] == 'completed') {
        completedCount++;
      }
    }
    final progressPct = allSets.isNotEmpty ? (completedCount / allSets.length) : 0.0;

    return Scaffold(
      appBar: AppBar(
        title: Text('${widget.subjectName} Practice Sets', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
      ),
      body: allSets.isEmpty
          ? const EmptyStateView(
              title: 'No Practice Sets Yet',
              description: 'Practice sets for this examination subject will appear here once published.',
            )
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                // Header & Progress card
                Container(
                  margin: const EdgeInsets.only(bottom: 14),
                  padding: const EdgeInsets.all(14),
                  decoration: AppStyles.glassCardDecoration(context),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${widget.examTitle} › ${widget.subjectName}',
                        style: const TextStyle(fontSize: 11.5, color: AppColors.primaryDark, fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: 8),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text('Your Progress', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                          Text(
                            '$completedCount / ${allSets.length} Completed (${(progressPct * 100).round()}%)',
                            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.primaryDark),
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(6),
                        child: LinearProgressIndicator(
                          value: progressPct,
                          minHeight: 7,
                          backgroundColor: const Color(0xFFE2E8F0),
                          valueColor: const AlwaysStoppedAnimation<Color>(AppColors.primary),
                        ),
                      ),
                    ],
                  ),
                ),

                // Search bar
                Container(
                  margin: const EdgeInsets.only(bottom: 10),
                  decoration: AppStyles.glassCardDecoration(context),
                  child: TextField(
                    controller: _searchController,
                    onChanged: (v) => setState(() => _searchQuery = v.trim().toLowerCase()),
                    decoration: InputDecoration(
                      hintText: 'Search chapters or practice sets...',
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

                // Status Filter Pills
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.only(bottom: 14),
                  child: Row(
                    children: [
                      _filterChip('all', 'All Sets'),
                      const SizedBox(width: 8),
                      _filterChip('not_attempted', 'Not Started'),
                      const SizedBox(width: 8),
                      _filterChip('in_progress', 'In Progress'),
                      const SizedBox(width: 8),
                      _filterChip('completed', 'Completed'),
                    ],
                  ),
                ),

                // Expandable Chapters (Main Titles)
                ...List.generate(widget.chapters.length, (idx) {
                  final ch = widget.chapters[idx];
                  final chTitle = (ch['title'] ?? 'Practice Sets').toString();
                  final rawList = (ch['practice_sets'] as List<dynamic>? ?? const []).whereType<Map<String, dynamic>>().toList();

                  final filteredSets = rawList.where((q) {
                    final status = (q['attempt_status'] ?? 'not_attempted').toString();
                    final isDone = SafeParse.toBool(q['has_completed']) || status == 'completed';
                    if (_statusFilter == 'completed' && !isDone) return false;
                    if (_statusFilter == 'in_progress' && (isDone || status != 'in_progress')) return false;
                    if (_statusFilter == 'not_attempted' && (isDone || status == 'in_progress')) return false;
                    if (_searchQuery.isNotEmpty) {
                      final qTitle = (q['title'] ?? '').toString().toLowerCase();
                      if (!qTitle.contains(_searchQuery) && !chTitle.toLowerCase().contains(_searchQuery)) {
                        return false;
                      }
                    }
                    return true;
                  }).toList();

                  if (filteredSets.isEmpty) return const SizedBox.shrink();

                  final isOpen = _searchQuery.isNotEmpty || _statusFilter != 'all' ? true : _expanded[idx];
                  int chDone = 0;
                  for (final item in rawList) {
                    if (SafeParse.toBool(item['has_completed']) || item['attempt_status'] == 'completed') {
                      chDone++;
                    }
                  }

                  return Container(
                    margin: const EdgeInsets.only(bottom: 12),
                    decoration: AppStyles.glassCardDecoration(context),
                    child: Column(
                      children: [
                        InkWell(
                          onTap: () {
                            setState(() {
                              _expanded[idx] = !_expanded[idx];
                            });
                          },
                          borderRadius: AppStyles.borderRadiusL,
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Row(
                              children: [
                                Container(
                                  width: 36,
                                  height: 36,
                                  decoration: BoxDecoration(
                                    color: AppColors.primarySubtle,
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: const Icon(Icons.folder_open_outlined, size: 19, color: AppColors.primaryDark),
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(chTitle, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                                      const SizedBox(height: 2),
                                      Text(
                                        '${filteredSets.length} Practice ${filteredSets.length == 1 ? 'Set' : 'Sets'} • $chDone/${rawList.length} Done',
                                        style: const TextStyle(fontSize: 11.5, color: AppColors.textSecondaryLight),
                                      ),
                                    ],
                                  ),
                                ),
                                Icon(
                                  isOpen ? Icons.keyboard_arrow_up : Icons.keyboard_arrow_down,
                                  color: AppColors.textSecondaryLight,
                                ),
                              ],
                            ),
                          ),
                        ),
                        if (isOpen) ...[
                          const Divider(height: 1),
                          Padding(
                            padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
                            child: Column(
                              children: filteredSets.asMap().entries.map((e) => _buildSetRowCard(context, e.value, e.key)).toList(),
                            ),
                          ),
                        ],
                      ],
                    ),
                  );
                }),
              ],
            ),
    );
  }

  Widget _filterChip(String key, String label) {
    final active = _statusFilter == key;
    return ChoiceChip(
      label: Text(label, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: active ? Colors.white : AppColors.textPrimaryLight)),
      selected: active,
      selectedColor: AppColors.primary,
      backgroundColor: Colors.white,
      onSelected: (_) => setState(() => _statusFilter = key),
    );
  }

  Widget _buildSetRowCard(BuildContext context, Map<String, dynamic> item, int index) {
    final quizId = SafeParse.toInt(item['quiz_id'] ?? item['id']);
    if (quizId <= 0) return const SizedBox.shrink();
    final setNumber = SafeParse.toInt(item['practice_set_number'], index + 1);
    final rawTitle = item['title']?.toString() ?? 'Practice Set $setNumber';
    final totalQ = SafeParse.toInt(item['total_questions'], 25);
    final duration = SafeParse.toInt(item['duration_minutes'], 0);
    final isLocked = SafeParse.toBool(item['is_locked']);
    final isCompleted = SafeParse.toBool(item['has_completed']) || item['attempt_status'] == 'completed';

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 42,
                height: 46,
                decoration: BoxDecoration(
                  gradient: isLocked
                      ? const LinearGradient(colors: [Color(0xFFF59E0B), Color(0xFFD97706)])
                      : AppColors.heroEmeraldGradient,
                  borderRadius: BorderRadius.circular(9),
                ),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    const Text('SET', style: TextStyle(fontSize: 8.5, fontWeight: FontWeight.w800, color: Colors.white70)),
                    Text('$setNumber', style: const TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: Colors.white)),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Practice Set $setNumber: $rawTitle',
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5, height: 1.25),
                    ),
                    const SizedBox(height: 4),
                    Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      children: [
                        Text('$totalQ Qs', style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.primaryDark)),
                        Text(duration > 0 ? '• $duration Mins' : '• Practice Drill', style: const TextStyle(fontSize: 11, color: AppColors.textSecondaryLight)),
                        if (isCompleted)
                          Text(
                            '• Completed (${item['latest_percentage'] ?? 0}%)',
                            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: AppColors.correctGreen),
                          )
                        else if (item['attempt_status'] == 'in_progress')
                          const Text('• In Progress', style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: AppColors.warningAmber)),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            child: ElevatedButton.icon(
              onPressed: () {
                if (isLocked) {
                  Navigator.push(
                    context,
                    MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()),
                  );
                } else {
                  Navigator.push(
                    context,
                    MaterialPageRoute(builder: (_) => QuizInstructionsScreen(quizId: quizId)),
                  );
                }
              },
              icon: Icon(isLocked ? Icons.lock_open : Icons.play_arrow, size: 16),
              label: Text(
                isCompleted ? 'Result / Retake' : (isLocked ? 'Unlock ($totalQ Qs)' : 'Full Drill ($totalQ Qs)'),
                style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Colors.white),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: isLocked ? AppColors.accent : AppColors.primary,
                padding: const EdgeInsets.symmetric(vertical: 9),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Generic screen for displaying practice sets inside a book, subject, or exam.
class GenericSetsListScreen extends StatefulWidget {
  final String title;
  final String fetchUrl;
  final String dataKey;

  const GenericSetsListScreen({
    super.key,
    required this.title,
    required this.fetchUrl,
    required this.dataKey,
  });

  @override
  State<GenericSetsListScreen> createState() => _GenericSetsListScreenState();
}

class _GenericSetsListScreenState extends State<GenericSetsListScreen> {
  bool _isLoading = true;
  String? _error;
  List<dynamic> _sets = [];
  List<Map<String, dynamic>> _folders = [];
  List<bool> _expanded = [];
  String _searchQuery = '';
  String _statusFilter = 'all';
  final TextEditingController _searchController = TextEditingController();

  @override
  void initState() {
    super.initState();
    _fetch();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _fetch() async {
    try {
      final res = await ApiClient.get(widget.fetchUrl, forceRefresh: true);
      List<dynamic> extractedSets = [];
      List<Map<String, dynamic>> serverFolders = [];

      if (res is List<dynamic>) {
        extractedSets = res;
      } else if (res is Map<String, dynamic>) {
        if (res['chapters'] is List<dynamic>) {
          for (final ch in (res['chapters'] as List<dynamic>)) {
            if (ch is Map && (ch['practice_sets'] is List || ch['quizzes'] is List)) {
              final chTitle = (ch['title'] ?? ch['main_title_name'] ?? 'Practice Sets').toString();
              final chItems = (ch['practice_sets'] is List ? ch['practice_sets'] : ch['quizzes']) as List;
              final parsedItems = chItems.whereType<Map>().map((q) {
                final copy = Map<String, dynamic>.from(q);
                if (chTitle.isNotEmpty && (copy['main_title_name'] ?? '').toString().isEmpty) {
                  copy['main_title_name'] = chTitle;
                }
                return copy;
              }).toList();
              if (parsedItems.isNotEmpty) {
                serverFolders.add({
                  'id': SafeParse.toInt(ch['id']),
                  'title': chTitle,
                  'practice_sets': parsedItems,
                });
              }
            }
          }
        }

        if (res['sets'] is List<dynamic> && (res['sets'] as List).isNotEmpty) {
          extractedSets = res['sets'];
        } else if (res[widget.dataKey] is List<dynamic> && (res[widget.dataKey] as List).isNotEmpty) {
          extractedSets = res[widget.dataKey];
        } else if (res['quizzes'] is List<dynamic> && (res['quizzes'] as List).isNotEmpty) {
          extractedSets = res['quizzes'];
        } else if (res['practice_sets'] is List<dynamic> && (res['practice_sets'] as List).isNotEmpty) {
          extractedSets = res['practice_sets'];
        } else if (res['hierarchy'] is List<dynamic> && (res['hierarchy'] as List).isNotEmpty) {
          extractedSets = res['hierarchy'];
        } else if (serverFolders.isNotEmpty) {
          for (final f in serverFolders) {
            extractedSets.addAll(f['practice_sets'] as List<Map<String, dynamic>>);
          }
        }
      }

      List<Map<String, dynamic>> resolvedFolders;
      final bool onlySingleCatchAll = serverFolders.length == 1 && SafeParse.toInt(serverFolders.first['id']) == 0;
      if (serverFolders.isNotEmpty && !onlySingleCatchAll) {
        resolvedFolders = serverFolders;
      } else {
        resolvedFolders = SeriesFolderHelper.groupIntoFolders(
          extractedSets,
          fallbackTitle: widget.title,
          singletonTitle: 'General Practice Sets',
          itemsKey: 'practice_sets',
        );
      }

      int openIdx = 0;
      for (int i = 0; i < resolvedFolders.length; i++) {
        final items = (resolvedFolders[i]['practice_sets'] as List<dynamic>? ?? const []);
        final hasInProgress = items.any((item) {
          if (item is! Map) return false;
          final st = (item['attempt_status'] ?? '').toString();
          return st == 'in_progress' && !SafeParse.toBool(item['has_completed']);
        });
        if (hasInProgress) {
          openIdx = i;
          break;
        }
      }

      setState(() {
        _sets = extractedSets;
        _folders = resolvedFolders;
        _expanded = List<bool>.generate(resolvedFolders.length, (i) => resolvedFolders.length <= 1 || i == openIdx);
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _error = e.toString();
        _isLoading = false;
      });
    }
  }

  void _openQuiz(BuildContext context, int quizId, bool isLocked, String title, int setNumber) {
    // Open instructions screen so candidate can review syllabus, rules, and launch CBT or sample preview
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => QuizInstructionsScreen(quizId: quizId),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
      ),
      body: _buildBody(),
    );
  }

  Widget _filterChip(String key, String label) {
    final active = _statusFilter == key;
    return ChoiceChip(
      label: Text(
        label,
        style: TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: active ? Colors.white : AppColors.textPrimaryOf(context),
        ),
      ),
      selected: active,
      selectedColor: AppColors.primary,
      backgroundColor: AppColors.surfaceOf(context),
      onSelected: (_) => setState(() => _statusFilter = key),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading practice questions & sets...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: _fetch);
    if (_sets.isEmpty && _folders.isEmpty) {
      return RefreshIndicator(
        onRefresh: _fetch,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const [
            SizedBox(height: 60),
            EmptyStateView(
              title: 'No Sets Found in this Category',
              description: 'Practice sets will appear here once published on the website.',
            ),
          ],
        ),
      );
    }

    int completedTotal = 0;
    int totalCount = 0;
    for (final folder in _folders) {
      final list = (folder['practice_sets'] as List<dynamic>? ?? const []).whereType<Map<String, dynamic>>();
      for (final s in list) {
        totalCount++;
        if (SafeParse.toBool(s['has_completed']) || s['attempt_status'] == 'completed') {
          completedTotal++;
        }
      }
    }
    final progressPct = totalCount > 0 ? (completedTotal / totalCount) : 0.0;

    return RefreshIndicator(
      onRefresh: _fetch,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        children: [
          Container(
            margin: const EdgeInsets.only(bottom: 12),
            padding: const EdgeInsets.all(14),
            decoration: AppStyles.glassCardDecoration(context),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('Your Progress', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                    Text(
                      '$completedTotal / $totalCount Completed (${(progressPct * 100).round()}%)',
                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.primaryDark),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                ClipRRect(
                  borderRadius: BorderRadius.circular(6),
                  child: LinearProgressIndicator(
                    value: progressPct,
                    minHeight: 7,
                    backgroundColor: const Color(0xFFE2E8F0),
                    valueColor: const AlwaysStoppedAnimation<Color>(AppColors.primary),
                  ),
                ),
              ],
            ),
          ),

          Container(
            margin: const EdgeInsets.only(bottom: 10),
            decoration: AppStyles.glassCardDecoration(context),
            child: TextField(
              controller: _searchController,
              onChanged: (v) => setState(() => _searchQuery = v.trim().toLowerCase()),
              decoration: InputDecoration(
                hintText: 'Search folders or practice sets...',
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

          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.only(bottom: 14),
            child: Row(
              children: [
                _filterChip('all', 'All Sets'),
                const SizedBox(width: 8),
                _filterChip('not_attempted', 'Not Started'),
                const SizedBox(width: 8),
                _filterChip('in_progress', 'In Progress'),
                const SizedBox(width: 8),
                _filterChip('completed', 'Completed'),
              ],
            ),
          ),

          ...List.generate(_folders.length, (idx) {
            final folder = _folders[idx];
            final folderTitle = (folder['title'] ?? widget.title).toString();
            final rawList = (folder['practice_sets'] as List<dynamic>? ?? const []).whereType<Map<String, dynamic>>().toList();

            final filteredSets = rawList.where((q) {
              final status = (q['attempt_status'] ?? 'not_attempted').toString();
              final isDone = SafeParse.toBool(q['has_completed']) || status == 'completed';
              if (_statusFilter == 'completed' && !isDone) return false;
              if (_statusFilter == 'in_progress' && (isDone || status != 'in_progress')) return false;
              if (_statusFilter == 'not_attempted' && (isDone || status == 'in_progress')) return false;
              if (_searchQuery.isNotEmpty) {
                final qTitle = (q['title'] ?? '').toString().toLowerCase();
                if (!qTitle.contains(_searchQuery) && !folderTitle.toLowerCase().contains(_searchQuery)) {
                  return false;
                }
              }
              return true;
            }).toList();

            if (filteredSets.isEmpty) return const SizedBox.shrink();

            int chDone = 0;
            for (final item in rawList) {
              if (SafeParse.toBool(item['has_completed']) || item['attempt_status'] == 'completed') {
                chDone++;
              }
            }

            final bool isOpen = (_searchQuery.isNotEmpty || _statusFilter != 'all')
                ? true
                : (idx < _expanded.length ? _expanded[idx] : idx == 0);

            return SeriesFolderAccordion(
              title: folderTitle,
              itemCount: filteredSets.length,
              totalCount: rawList.length,
              doneCount: chDone,
              itemLabel: 'Practice Set',
              isExpanded: isOpen,
              onToggle: () {
                setState(() {
                  if (idx < _expanded.length) {
                    _expanded[idx] = !_expanded[idx];
                  }
                });
              },
              children: filteredSets
                  .asMap()
                  .entries
                  .map((entry) => _buildGenericSetCard(context, entry.value, entry.key))
                  .toList(),
            );
          }),
        ],
      ),
    );
  }

  Widget _buildGenericSetCard(BuildContext context, Map<String, dynamic> item, int index) {
    final quizId = SafeParse.toInt(item['quiz_id'] ?? item['id']);
    final setNumber = SafeParse.toInt(item['practice_set_number'], index + 1);
    final rawTitle = item['title']?.toString() ?? 'Practice Set $setNumber';
    final totalQ = SafeParse.toInt(item['total_questions'], 50);
    final duration = SafeParse.toInt(item['duration_minutes'], 0);
    final isLocked = SafeParse.toBool(item['is_locked']);
    final isCompleted = SafeParse.toBool(item['has_completed']) || item['attempt_status'] == 'completed';
    final subjectName = item['subject_name']?.toString() ?? '';

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.canvasOf(context),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.borderOf(context)),
      ),
      child: InkWell(
        onTap: () => _openQuiz(context, quizId, isLocked, rawTitle, setNumber),
        borderRadius: BorderRadius.circular(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Container(
                  width: 44,
                  height: 48,
                  decoration: BoxDecoration(
                    gradient: isLocked
                        ? const LinearGradient(colors: [Color(0xFFF59E0B), Color(0xFFD97706)])
                        : AppColors.heroEmeraldGradient,
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      const Text(
                        'SET',
                        style: TextStyle(fontWeight: FontWeight.w800, fontSize: 9, color: Colors.white70, letterSpacing: 0.7),
                      ),
                      Text(
                        '$setNumber',
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: Colors.white),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Practice Set $setNumber: $rawTitle',
                        style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14, height: 1.25, color: AppColors.textPrimaryOf(context)),
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      if (subjectName.isNotEmpty) ...[
                        const SizedBox(height: 3),
                        Text(
                          subjectName,
                          style: TextStyle(fontSize: 11.5, color: AppColors.textSecondaryOf(context), fontWeight: FontWeight.w500),
                        ),
                      ],
                      const SizedBox(height: 6),
                      Wrap(
                        spacing: 6,
                        runSpacing: 4,
                        children: [
                          if (item['book_title'] != null && item['book_title'].toString().isNotEmpty)
                            _buildMetaChip(Icons.menu_book, 'Book: ${item['book_title']}', const Color(0xFF0369A1)),
                          _buildMetaChip(Icons.help_outline, '$totalQ Questions', AppColors.primary),
                          _buildMetaChip(Icons.timer_outlined, duration > 0 ? '$duration Mins' : 'Practice Drill', AppColors.textSecondaryOf(context)),
                          if (isCompleted)
                            _buildMetaChip(Icons.check_circle, 'Completed (${item['latest_percentage'] ?? 0}%)', AppColors.correctGreen)
                          else if (item['attempt_status'] == 'in_progress')
                            _buildMetaChip(Icons.timelapse, 'In Progress', AppColors.warningAmber),
                          if (isLocked)
                            _buildMetaChip(Icons.lock, 'Subscribers Only', AppColors.accent),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton.icon(
                onPressed: () {
                  if (isLocked) {
                    Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const SubscriptionPlansScreen()),
                    );
                  } else {
                    Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => QuizInstructionsScreen(quizId: quizId)),
                    );
                  }
                },
                icon: Icon(isLocked ? Icons.lock_open : Icons.play_arrow, size: 16),
                label: Text(
                  isCompleted ? 'Result / Retake' : (isLocked ? 'Unlock ($totalQ Qs)' : 'Full Drill ($totalQ Qs)'),
                  style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold, color: Colors.white),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: isLocked ? AppColors.accent : AppColors.primary,
                  padding: const EdgeInsets.symmetric(vertical: 9),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildMetaChip(IconData icon, String label, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
      decoration: BoxDecoration(
        color: color.withOpacity(0.08),
        borderRadius: BorderRadius.circular(6),
        border: Border.all(color: color.withOpacity(0.25)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 12, color: color),
          const SizedBox(width: 4),
          Text(label, style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: color)),
        ],
      ),
    );
  }
}
