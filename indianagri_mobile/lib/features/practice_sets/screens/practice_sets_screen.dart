import 'package:flutter/material.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_styles.dart';
import '../../../core/utils/safe_parse.dart';
import '../../../core/widgets/language_toggle.dart';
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

class _PracticeSetsScreenState extends State<PracticeSetsScreen> {
  bool _isLoadingSubjects = true;
  List<dynamic> _subjects = [];
  String? _subjectsError;

  bool _isLoadingExams = true;
  List<dynamic> _exams = [];
  String? _examsError;

  bool _isLoadingBooks = true;
  List<dynamic> _books = [];
  String? _booksError;
  String _bookSearchQuery = '';
  final Set<int> _favoriteBookIds = {};
  final TextEditingController _bookSearchController = TextEditingController();

  @override
  void dispose() {
    _bookSearchController.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _loadAllCatalogs();
  }

  void _loadAllCatalogs() {
    _fetchSubjects();
    _fetchExams();
    _fetchBooks();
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
      final res = await ApiClient.get(ApiEndpoints.examinations, forceRefresh: forceRefresh);
      if (res is List<dynamic>) {
        setState(() {
          _exams = res;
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
    if (lower.contains('agronomy') || lower.contains('crop')) return Icons.grass;
    if (lower.contains('soil')) return Icons.terrain;
    if (lower.contains('genetics') || lower.contains('breeding')) return Icons.biotech;
    if (lower.contains('horticulture')) return Icons.local_florist;
    if (lower.contains('pathology')) return Icons.healing;
    if (lower.contains('entomology') || lower.contains('insect')) return Icons.pest_control;
    if (lower.contains('economic') || lower.contains('market')) return Icons.account_balance;
    if (lower.contains('extension')) return Icons.connect_without_contact;
    if (lower.contains('stat')) return Icons.bar_chart;
    if (lower.contains('animal') || lower.contains('veterinary')) return Icons.pets;
    return Icons.eco;
  }

  // 1. Subjects Tab (Primary Catalog with 110+ Sets)
  Widget _buildSubjectsTab() {
    if (_isLoadingSubjects) return const LoadingView(message: 'Loading 110+ subject practice sets...');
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

    return RefreshIndicator(
      onRefresh: () => _fetchSubjects(forceRefresh: true),
      child: ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        itemCount: _subjects.length,
        itemBuilder: (context, index) {
          try {
            final raw = _subjects[index];
            if (raw is! Map) return const SizedBox.shrink();
            final s = Map<String, dynamic>.from(raw);
            final id = SafeParse.toInt(s['id']);
            final name = (s['name'] ?? 'Subject').toString();
            final description = (s['description'] ?? '').toString();
            final setsCount = SafeParse.toInt(s['practice_sets_count']);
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
                    child: Row(
                      children: [
                        Container(
                          width: 52,
                          height: 52,
                          decoration: BoxDecoration(
                            gradient: AppColors.heroEmeraldGradient,
                            borderRadius: BorderRadius.circular(12),
                            boxShadow: [
                              BoxShadow(
                                color: AppColors.primary.withOpacity(0.25),
                                blurRadius: 8,
                                offset: const Offset(0, 3),
                              ),
                            ],
                          ),
                          child: Icon(icon, color: Colors.white, size: 26),
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                name,
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                              ),
                              if (description.isNotEmpty) ...[
                                const SizedBox(height: 3),
                                Text(
                                  description,
                                  style: const TextStyle(fontSize: 12, color: AppColors.textSecondaryLight),
                                  maxLines: 2,
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ],
                              const SizedBox(height: 6),
                              Row(
                                children: [
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2.5),
                                    decoration: BoxDecoration(
                                      color: AppColors.primarySubtle,
                                      borderRadius: BorderRadius.circular(6),
                                    ),
                                    child: Text(
                                      '$setsCount Practice Sets',
                                      style: const TextStyle(fontSize: 11, color: AppColors.primaryDark, fontWeight: FontWeight.bold),
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  const Text('• 50 MCQs / Set', style: TextStyle(fontSize: 11, color: AppColors.textSecondaryLight)),
                                ],
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 8),
                        const Icon(Icons.arrow_forward_ios, size: 14, color: AppColors.textSecondaryLight),
                      ],
                    ),
                  ),
                ),
              ),
            );
          } catch (_) {
            return const SizedBox.shrink();
          }
        },
    ),
  );
}

  // 2. Exams Tab
  Widget _buildExamsTab() {
    if (_isLoadingExams) return const LoadingView(message: 'Loading competitive examinations...');
    if (_examsError != null) return ErrorStateView(message: _examsError!, onRetry: () => _fetchExams(forceRefresh: true));
    if (_exams.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _fetchExams(forceRefresh: true),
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

    return RefreshIndicator(
      onRefresh: () => _fetchExams(forceRefresh: true),
      child: ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        itemCount: _exams.length,
        itemBuilder: (context, index) {
          try {
            final raw = _exams[index];
            if (raw is! Map) return const SizedBox.shrink();
            final e = Map<String, dynamic>.from(raw);
            final id = SafeParse.toInt(e['id']);
            final name = (e['name'] ?? 'Exam').toString();
            final code = (e['code'] ?? '').toString();
            final desc = (e['description'] ?? '').toString();

            return Container(
              margin: const EdgeInsets.only(bottom: 12),
              decoration: AppStyles.glassCardDecoration(context),
              child: Material(
                color: Colors.transparent,
                borderRadius: AppStyles.borderRadiusL,
                child: InkWell(
                  onTap: () => _openExamSets(id, name),
                  borderRadius: AppStyles.borderRadiusL,
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Row(
                      children: [
                        Container(
                          width: 50,
                          height: 50,
                          decoration: BoxDecoration(
                            color: AppColors.warningAmberBg,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: AppColors.warningAmber.withOpacity(0.3)),
                          ),
                          child: const Icon(Icons.school, color: AppColors.warningAmber, size: 26),
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(name, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                                  ),
                                  if (code.isNotEmpty)
                                    Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                      decoration: BoxDecoration(
                                        color: const Color(0xFFE0F2FE),
                                        borderRadius: BorderRadius.circular(4),
                                      ),
                                      child: Text(
                                        code,
                                        style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Color(0xFF0369A1)),
                                      ),
                                    ),
                                ],
                              ),
                              if (desc.isNotEmpty) ...[
                                const SizedBox(height: 3),
                                Text(
                                  desc,
                                  style: const TextStyle(fontSize: 12, color: AppColors.textSecondaryLight),
                                  maxLines: 2,
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ],
                              const SizedBox(height: 6),
                              const Text(
                                'Syllabus & Exam Mock Drills →',
                                style: TextStyle(fontSize: 11, color: AppColors.primary, fontWeight: FontWeight.w600),
                              ),
                            ],
                          ),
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
        },
    ),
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

    final subjectsText = (b['subjects_text'] ?? (title.contains('Horticulture') ? 'Horticulture' : (title.contains('Objective') ? 'Mixed Subjects' : '10+ Subjects'))).toString();
    final questionsText = (b['questions_text'] ?? (title.contains('Horticulture') ? '1,000+ Questions' : (title.contains('Objective') ? '3,000+ Questions' : '5,000+ Questions'))).toString();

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

  void _openExamSets(int examId, String title) {
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => GenericSetsListScreen(
          title: title,
          fetchUrl: ApiEndpoints.examSets(examId),
          dataKey: 'hierarchy',
        ),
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

  @override
  void initState() {
    super.initState();
    _fetch();
  }

  Future<void> _fetch() async {
    try {
      final res = await ApiClient.get(widget.fetchUrl, forceRefresh: true);
      List<dynamic> extractedSets = [];

      if (res is List<dynamic>) {
        extractedSets = res;
      } else if (res is Map<String, dynamic>) {
        if (res['sets'] is List<dynamic> && (res['sets'] as List).isNotEmpty) {
          extractedSets = res['sets'];
        } else if (res['chapters'] is List<dynamic> && (res['chapters'] as List).isNotEmpty) {
          for (final ch in (res['chapters'] as List<dynamic>)) {
            if (ch is Map && ch['quizzes'] is List) {
              final chTitle = (ch['title'] ?? ch['main_title_name'] ?? '').toString();
              for (final q in (ch['quizzes'] as List)) {
                if (q is Map) {
                  final copy = Map<String, dynamic>.from(q);
                  if (chTitle.isNotEmpty && (copy['main_title_name'] ?? '').toString().isEmpty) {
                    copy['main_title_name'] = chTitle;
                  }
                  extractedSets.add(copy);
                }
              }
            }
          }
        } else if (res[widget.dataKey] is List<dynamic>) {
          extractedSets = res[widget.dataKey];
        } else if (res['quizzes'] is List<dynamic>) {
          extractedSets = res['quizzes'];
        } else if (res['practice_sets'] is List<dynamic>) {
          extractedSets = res['practice_sets'];
        } else if (res['hierarchy'] is List<dynamic>) {
          extractedSets = res['hierarchy'];
        }
      }

      setState(() {
        _sets = extractedSets;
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

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading practice questions & sets...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: _fetch);
    if (_sets.isEmpty) {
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

    return RefreshIndicator(
      onRefresh: _fetch,
      child: ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        itemCount: _sets.length,
        itemBuilder: (context, index) {
        final raw = _sets[index];
        if (raw is! Map) return const SizedBox.shrink();
        final item = Map<String, dynamic>.from(raw);
        final quizId = SafeParse.toInt(item['quiz_id'] ?? item['id']);
        final setNumber = SafeParse.toInt(item['practice_set_number'], index + 1);
        final rawTitle = item['title']?.toString() ?? 'Practice Set $setNumber';
        final totalQ = SafeParse.toInt(item['total_questions'], 50);
        final duration = SafeParse.toInt(item['duration_minutes'], 0);
        final isLocked = SafeParse.toBool(item['is_locked']);
        final subjectName = item['subject_name']?.toString() ?? '';

        return Container(
          margin: const EdgeInsets.only(bottom: 12),
          decoration: AppStyles.glassCardDecoration(context),
          child: Material(
            color: Colors.transparent,
            borderRadius: AppStyles.borderRadiusL,
            child: InkWell(
              onTap: () => _openQuiz(context, quizId, isLocked, rawTitle, setNumber),
              borderRadius: AppStyles.borderRadiusL,
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        // Distinct Practice Set Number Badge
                        Container(
                          width: 48,
                          height: 52,
                          decoration: BoxDecoration(
                            gradient: isLocked
                                ? const LinearGradient(colors: [Color(0xFFF59E0B), Color(0xFFD97706)])
                                : AppColors.heroEmeraldGradient,
                            borderRadius: BorderRadius.circular(10),
                            boxShadow: [
                              BoxShadow(
                                color: (isLocked ? const Color(0xFFD97706) : AppColors.primary).withOpacity(0.25),
                                blurRadius: 6,
                                offset: const Offset(0, 3),
                              ),
                            ],
                          ),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              const Text(
                                'SET',
                                style: TextStyle(fontWeight: FontWeight.w800, fontSize: 9.5, color: Colors.white70, letterSpacing: 0.8),
                              ),
                              Text(
                                '$setNumber',
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17, color: Colors.white),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              // Explicit Practice Set Number Heading
                              Text(
                                'Practice Set $setNumber: $rawTitle',
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15, height: 1.25),
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                              ),
                              if (subjectName.isNotEmpty) ...[
                                const SizedBox(height: 4),
                                Text(
                                  subjectName,
                                  style: const TextStyle(fontSize: 12, color: AppColors.textSecondaryLight, fontWeight: FontWeight.w500),
                                ),
                              ],
                              const SizedBox(height: 6),
                              Wrap(
                                spacing: 6,
                                runSpacing: 4,
                                children: [
                                  if (item['main_title_name'] != null && item['main_title_name'].toString().isNotEmpty)
                                    _buildMetaChip(Icons.folder_open_outlined, item['main_title_name'].toString(), const Color(0xFF08783F)),
                                  if (item['book_title'] != null && item['book_title'].toString().isNotEmpty)
                                    _buildMetaChip(Icons.menu_book, 'Book: ${item['book_title']}', const Color(0xFF0369A1)),
                                  _buildMetaChip(Icons.help_outline, '$totalQ Questions', AppColors.primary),
                                  _buildMetaChip(Icons.timer_outlined, duration > 0 ? '$duration Mins' : 'Practice Drill', AppColors.textSecondaryLight),
                                  if (item['attempt_status'] == 'completed')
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
                    const SizedBox(height: 14),
                    const Divider(height: 1),
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        // Button 1: Sample Preview Drill (Always opens directly so questions are accessible)
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: () {
                              Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (_) => CbtExamScreen(quizId: quizId, isDemoMode: true),
                                ),
                              );
                            },
                            icon: const Icon(Icons.remove_red_eye_outlined, size: 15),
                            label: const Text('Sample Drill (10 Qs)', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 9),
                              side: const BorderSide(color: AppColors.primary),
                            ),
                          ),
                        ),
                        const SizedBox(width: 10),
                        // Button 2: Full Exam Instructions & CBT Hall
                        Expanded(
                          child: ElevatedButton.icon(
                            onPressed: () => _openQuiz(context, quizId, isLocked, rawTitle, setNumber),
                            icon: Icon(isLocked ? Icons.lock_open : Icons.play_arrow, size: 16),
                            label: Text(
                              isLocked ? 'Unlock ($totalQ Qs)' : 'Full Drill ($totalQ Qs)',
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
                  ],
                ),
              ),
            ),
          ),
        );
      },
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
