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

class PyqScreen extends StatelessWidget {
  const PyqScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Previous Year Papers (PYQ)', style: TextStyle(fontWeight: FontWeight.bold)),
        actions: const [
          Padding(
            padding: EdgeInsets.only(right: 14.0),
            child: LanguageToggle(),
          ),
        ],
      ),
      body: const PyqBodyView(),
    );
  }
}

class PyqBodyView extends StatefulWidget {
  const PyqBodyView({super.key});

  @override
  State<PyqBodyView> createState() => _PyqBodyViewState();
}

class _PyqBodyViewState extends State<PyqBodyView> with WidgetsBindingObserver {
  bool _isLoading = true;
  String? _errorMessage;
  List<dynamic> _categories = [];
  List<int> _years = [];
  List<dynamic> _papers = [];
  int _selectedCategoryId = 0;
  int _selectedYear = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _loadInitial(forceRefresh: true);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && mounted) {
      _loadInitial(forceRefresh: true);
    }
  }

  Future<void> _loadInitial({bool forceRefresh = false}) async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final catRes = await ApiClient.get('${ApiEndpoints.pyqCategories}?only_with_content=1', forceRefresh: forceRefresh);
      List<dynamic> rawCats = [];
      if (catRes is Map<String, dynamic>) {
        rawCats = (catRes['categories'] as List<dynamic>?) ?? [];
        final rawYears = (catRes['available_years'] as List<dynamic>?) ?? [];
        _years = rawYears.map((y) => SafeParse.toInt(y)).where((y) => y > 0).toList();
      } else if (catRes is List<dynamic>) {
        rawCats = catRes;
      }

      // Only show PYQ categories that have published papers on the website.
      _categories = rawCats.where((raw) {
        if (raw is! Map) return false;
        if (!raw.containsKey('paper_count')) return true;
        return SafeParse.toInt(raw['paper_count']) > 0;
      }).toList();

      if (_selectedCategoryId > 0 &&
          !_categories.any((c) => c is Map && SafeParse.toInt(c['id']) == _selectedCategoryId)) {
        _selectedCategoryId = 0;
      }
      if (_selectedYear > 0 && !_years.contains(_selectedYear)) {
        _selectedYear = 0;
      }

      await _fetchPapers(forceRefresh: forceRefresh);
    } catch (e) {
      if (mounted) {
        setState(() {
          _errorMessage = e.toString();
          _isLoading = false;
        });
      }
    }
  }

  Future<void> _fetchPapers({bool forceRefresh = false}) async {
    try {
      final queryParts = <String>[];
      if (_selectedCategoryId > 0) queryParts.add('category_id=$_selectedCategoryId');
      if (_selectedYear > 0) queryParts.add('year=$_selectedYear');
      final url = queryParts.isEmpty
          ? ApiEndpoints.pyqPapers
          : '${ApiEndpoints.pyqPapers}?${queryParts.join('&')}';

      final res = await ApiClient.get(url, forceRefresh: forceRefresh);
      List<dynamic> list = [];
      if (res is List<dynamic>) {
        list = res;
      } else if (res is Map<String, dynamic>) {
        list = (res['pyq_papers'] as List<dynamic>?) ??
            (res['papers'] as List<dynamic>?) ??
            [];
      }

      if (mounted) {
        setState(() {
          _papers = list;
          _isLoading = false;
          _errorMessage = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _errorMessage = e.toString();
          _isLoading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return _buildBody();
  }

  Widget _buildBody() {
    if (_isLoading) {
      return const LoadingView(message: 'Loading Previous Year Question Papers...');
    }

    if (_errorMessage != null) {
      return ErrorStateView(
        message: _errorMessage!,
        onRetry: () => _loadInitial(forceRefresh: true),
      );
    }

    return RefreshIndicator(
      onRefresh: () => _loadInitial(forceRefresh: true),
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        children: [
          if (_categories.isNotEmpty) ...[
            SizedBox(
              height: 40,
              child: ListView(
                scrollDirection: Axis.horizontal,
                children: [
                  _buildFilterChip(
                    label: 'All Exams',
                    selected: _selectedCategoryId == 0,
                    onTap: () {
                      setState(() {
                        _selectedCategoryId = 0;
                        _isLoading = true;
                      });
                      _fetchPapers(forceRefresh: true);
                    },
                  ),
                  ..._categories.map((raw) {
                    if (raw is! Map) return const SizedBox.shrink();
                    final cId = SafeParse.toInt(raw['id']);
                    final cName = (raw['name'] ?? 'Exam').toString();
                    final count = SafeParse.toInt(raw['paper_count']);
                    final chipLabel = count > 0 ? '$cName ($count)' : cName;
                    return _buildFilterChip(
                      label: chipLabel,
                      selected: _selectedCategoryId == cId,
                      onTap: () {
                        setState(() {
                          _selectedCategoryId = cId;
                          _isLoading = true;
                        });
                        _fetchPapers(forceRefresh: true);
                      },
                    );
                  }),
                ],
              ),
            ),
            const SizedBox(height: 10),
          ],
          if (_years.isNotEmpty) ...[
            SizedBox(
              height: 36,
              child: ListView(
                scrollDirection: Axis.horizontal,
                children: [
                  _buildFilterChip(
                    label: 'All Years',
                    selected: _selectedYear == 0,
                    onTap: () {
                      setState(() {
                        _selectedYear = 0;
                        _isLoading = true;
                      });
                      _fetchPapers(forceRefresh: true);
                    },
                  ),
                  ..._years.map((yr) => _buildFilterChip(
                        label: '$yr',
                        selected: _selectedYear == yr,
                        onTap: () {
                          setState(() {
                            _selectedYear = yr;
                            _isLoading = true;
                          });
                          _fetchPapers(forceRefresh: true);
                        },
                      )),
                ],
              ),
            ),
            const SizedBox(height: 14),
          ],
          if (_papers.isEmpty)
            const Padding(
              padding: EdgeInsets.only(top: 40),
              child: EmptyStateView(
                title: 'No PYQ Papers Found',
                description: 'Previous year papers matching your filter will appear here once published.',
              ),
            )
          else
            ..._papers.asMap().entries.map((entry) => _buildPyqPaperCard(entry.value, entry.key)),
        ],
      ),
    );
  }

  Widget _buildFilterChip({
    required String label,
    required bool selected,
    required VoidCallback onTap,
  }) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(
          label,
          style: TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w600,
            color: selected ? Colors.white : AppColors.textPrimaryOf(context),
          ),
        ),
        selected: selected,
        selectedColor: AppColors.primary,
        backgroundColor: AppColors.surfaceOf(context),
        side: BorderSide(color: selected ? AppColors.primary : AppColors.borderOf(context)),
        onSelected: (_) => onTap(),
      ),
    );
  }

  Widget _buildPyqPaperCard(dynamic raw, int index) {
    if (raw is! Map) return const SizedBox.shrink();
    final p = Map<String, dynamic>.from(raw);
    final quizId = SafeParse.toInt(p['quiz_id'] ?? p['id']);
    if (quizId <= 0) return const SizedBox.shrink();
    final title = (p['title'] ?? 'PYQ Paper ${index + 1}').toString();
    final year = SafeParse.toInt(p['exam_year'] ?? p['year']);
    final totalQ = SafeParse.toInt(p['total_questions'], 50);
    final duration = SafeParse.toInt(p['duration_minutes'], 60);
    final isLocked = SafeParse.toBool(p['is_locked']);

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: AppStyles.glassCardDecoration(context),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Container(
                  width: 48,
                  height: 48,
                  decoration: BoxDecoration(
                    gradient: isLocked
                        ? const LinearGradient(colors: [Color(0xFFF59E0B), Color(0xFFD97706)])
                        : AppColors.heroEmeraldGradient,
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Center(
                    child: Text(
                      year > 0 ? '$year' : 'PYQ',
                      style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12.5),
                    ),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                      const SizedBox(height: 4),
                      Text(
                        '$totalQ Questions • $duration Mins${year > 0 ? ' • Year $year' : ''}',
                        style: const TextStyle(fontSize: 12, color: AppColors.textSecondaryLight),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 14),
            const Divider(height: 1),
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
                  isLocked ? 'Unlock ($totalQ Qs)' : 'Attempt ($totalQ Qs)',
                  style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold, color: Colors.white),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: isLocked ? AppColors.accent : AppColors.primary,
                  padding: const EdgeInsets.symmetric(vertical: 10),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
