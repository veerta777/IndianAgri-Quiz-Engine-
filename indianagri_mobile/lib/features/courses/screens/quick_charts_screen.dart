import 'package:flutter/material.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_styles.dart';
import '../../../core/utils/safe_parse.dart';
import '../../../core/widgets/state_views.dart';
import '../widgets/course_chapter_webview.dart';
import 'courses_screen.dart';

/// PrepLadder "Treasures"-style Quick-Charts Library auto-extracted from
/// published course chapters (Tables, Flowcharts, Formulas, Tricks, Exam Points,
/// JRF Points, Definitions, and PYQs).
class QuickChartsScreen extends StatefulWidget {
  const QuickChartsScreen({super.key});

  @override
  State<QuickChartsScreen> createState() => _QuickChartsScreenState();
}

class _QuickChartsScreenState extends State<QuickChartsScreen> {
  bool _isLoading = true;
  String? _error;
  List<Map<String, dynamic>> _charts = [];
  String _selectedType = 'all';
  String _searchQuery = '';
  final TextEditingController _searchCtrl = TextEditingController();

  static const List<Map<String, String>> _filters = [
    {'key': 'all', 'label': 'All'},
    {'key': 'comparison', 'label': 'Tables'},
    {'key': 'flowchart', 'label': 'Flowcharts'},
    {'key': 'formula', 'label': 'Formulas'},
    {'key': 'trick', 'label': 'Tricks'},
    {'key': 'exam', 'label': 'Exam Points'},
    {'key': 'jrf', 'label': 'JRF Points'},
    {'key': 'pyq', 'label': 'PYQs'},
    {'key': 'definition', 'label': 'Definitions'},
  ];

  @override
  void initState() {
    super.initState();
    _fetchCharts();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _fetchCharts({bool forceRefresh = false}) async {
    final cached = !forceRefresh ? ApiClient.getCached(ApiEndpoints.courseQuickCharts) : null;
    if (cached is Map<String, dynamic> && cached['charts'] is List) {
      _applyData(cached['charts'] as List);
    } else {
      setState(() {
        _isLoading = true;
        _error = null;
      });
    }
    try {
      final res = await ApiClient.get(ApiEndpoints.courseQuickCharts, forceRefresh: forceRefresh);
      if (!mounted) return;
      if (res is Map<String, dynamic> && res['charts'] is List) {
        _applyData(res['charts'] as List);
        return;
      }
      setState(() {
        _charts = [];
        _isLoading = false;
      });
    } catch (e) {
      if (!mounted) return;
      if (_charts.isEmpty) {
        setState(() {
          _error = e.toString();
          _isLoading = false;
        });
      }
    }
  }

  void _applyData(List raw) {
    setState(() {
      _charts = raw.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
      _isLoading = false;
      _error = null;
    });
  }

  Color _accentFor(String type) {
    switch (type) {
      case 'comparison':
        return const Color(0xFF475569);
      case 'flowchart':
        return const Color(0xFF08783F);
      case 'formula':
        return const Color(0xFF4F46E5);
      case 'trick':
        return const Color(0xFFE11D48);
      case 'exam':
      case 'jrf':
        return const Color(0xFFD97706);
      case 'pyq':
        return const Color(0xFF7E22CE);
      case 'definition':
        return const Color(0xFF059669);
      default:
        return AppColors.primary;
    }
  }

  IconData _iconFor(String type) {
    switch (type) {
      case 'comparison':
        return Icons.table_chart_outlined;
      case 'flowchart':
        return Icons.account_tree_outlined;
      case 'formula':
        return Icons.functions_rounded;
      case 'trick':
        return Icons.lightbulb_outline_rounded;
      case 'exam':
      case 'jrf':
        return Icons.star_outline_rounded;
      case 'pyq':
        return Icons.quiz_outlined;
      case 'definition':
        return Icons.menu_book_outlined;
      default:
        return Icons.auto_awesome_outlined;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: const Text('Agri Quick-Charts', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16.5)),
      ),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading high-yield charts & tables...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: () => _fetchCharts(forceRefresh: true));

    final q = _searchQuery.trim().toLowerCase();
    final filtered = _charts.where((c) {
      if (_selectedType != 'all' && (c['type'] ?? '').toString() != _selectedType) return false;
      if (q.isEmpty) return true;
      final title = (c['title'] ?? '').toString().toLowerCase();
      final subj = (c['subject_title'] ?? '').toString().toLowerCase();
      final tp = (c['topic_title'] ?? '').toString().toLowerCase();
      return title.contains(q) || subj.contains(q) || tp.contains(q);
    }).toList();

    return RefreshIndicator(
      onRefresh: () => _fetchCharts(forceRefresh: true),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: Container(
              decoration: AppStyles.glassCardDecoration(context),
              child: TextField(
                controller: _searchCtrl,
                onChanged: (v) => setState(() => _searchQuery = v),
                decoration: InputDecoration(
                  hintText: 'Search tables, formulas, tricks, subjects...',
                  hintStyle: const TextStyle(fontSize: 12.8),
                  prefixIcon: const Icon(Icons.search_rounded, size: 18, color: AppColors.primary),
                  suffixIcon: _searchQuery.isNotEmpty
                      ? IconButton(
                          icon: const Icon(Icons.clear_rounded, size: 16),
                          onPressed: () {
                            _searchCtrl.clear();
                            setState(() => _searchQuery = '');
                          },
                        )
                      : null,
                  border: InputBorder.none,
                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 11),
                ),
              ),
            ),
          ),
          SizedBox(
            height: 40,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              itemCount: _filters.length,
              separatorBuilder: (_, __) => const SizedBox(width: 8),
              itemBuilder: (_, idx) {
                final f = _filters[idx];
                final active = _selectedType == f['key'];
                return ChoiceChip(
                  label: Text(
                    f['label']!,
                    style: TextStyle(
                      fontSize: 11.8,
                      fontWeight: FontWeight.w700,
                      color: active ? Colors.white : AppColors.textPrimaryOf(context),
                    ),
                  ),
                  selected: active,
                  selectedColor: AppColors.primary,
                  backgroundColor: AppColors.surfaceOf(context),
                  onSelected: (_) => setState(() => _selectedType = f['key']!),
                );
              },
            ),
          ),
          const SizedBox(height: 8),
          Expanded(
            child: filtered.isEmpty
                ? const EmptyStateView(
                    title: 'No Matching Quick-Charts',
                    description: 'Published course tables, formulas, tricks, and exam points will appear here automatically.',
                  )
                : ListView.builder(
                    padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
                    itemCount: filtered.length,
                    itemBuilder: (_, idx) {
                      final c = filtered[idx];
                      final type = (c['type'] ?? '').toString();
                      final typeLabel = (c['type_label'] ?? 'Chart').toString();
                      final title = (c['title'] ?? 'Quick Chart').toString();
                      final subj = (c['subject_title'] ?? '').toString();
                      final tpTitle = (c['topic_title'] ?? '').toString();
                      final chNum = SafeParse.toInt(c['chapter_number']);
                      final accent = _accentFor(type);

                      return Container(
                        margin: const EdgeInsets.only(bottom: 10),
                        decoration: AppStyles.glassCardDecoration(context),
                        child: ListTile(
                          contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                          leading: Container(
                            width: 40,
                            height: 40,
                            decoration: BoxDecoration(
                              color: accent.withOpacity(0.12),
                              borderRadius: BorderRadius.circular(11),
                            ),
                            child: Icon(_iconFor(type), color: accent, size: 21),
                          ),
                          title: Text(
                            title,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(fontSize: 13.8, fontWeight: FontWeight.w700, color: AppColors.textPrimaryOf(context)),
                          ),
                          subtitle: Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: Wrap(
                              spacing: 6,
                              runSpacing: 4,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                  decoration: BoxDecoration(
                                    color: accent.withOpacity(0.12),
                                    borderRadius: BorderRadius.circular(6),
                                  ),
                                  child: Text(
                                    typeLabel.toUpperCase(),
                                    style: TextStyle(fontSize: 9.5, fontWeight: FontWeight.w800, color: accent),
                                  ),
                                ),
                                Text(
                                  [
                                    if (subj.isNotEmpty) subj,
                                    if (chNum > 0) 'Ch. $chNum',
                                    if (tpTitle.isNotEmpty) tpTitle,
                                  ].join(' • '),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(fontSize: 11, color: AppColors.textSecondaryOf(context)),
                                ),
                              ],
                            ),
                          ),
                          trailing: const Icon(Icons.chevron_right_rounded, size: 20),
                          onTap: () {
                            Navigator.push(
                              context,
                              MaterialPageRoute(builder: (_) => _QuickChartViewerScreen(chart: c)),
                            );
                          },
                        ),
                      );
                    },
                  ),
          ),
        ],
      ),
    );
  }
}

class _QuickChartViewerScreen extends StatelessWidget {
  final Map<String, dynamic> chart;

  const _QuickChartViewerScreen({required this.chart});

  @override
  Widget build(BuildContext context) {
    final title = (chart['title'] ?? 'Quick Chart').toString();
    final html = (chart['html'] ?? '').toString();
    final subj = (chart['subject_title'] ?? '').toString();
    final chNum = SafeParse.toInt(chart['chapter_number']);
    final topicId = SafeParse.toInt(chart['topic_id']);
    final topicTitle = (chart['topic_title'] ?? 'Chapter').toString();

    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: Text(title, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
      ),
      body: CourseChapterWebView(
        notesHtml: html,
        chapterTitle: title,
        chapterNumber: chNum > 0 ? chNum : null,
        subjectTitle: subj.isNotEmpty ? subj : null,
      ),
      bottomNavigationBar: topicId > 0
          ? SafeArea(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                child: ElevatedButton.icon(
                  onPressed: () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) => CourseTopicReaderScreen(
                        topicId: topicId,
                        title: topicTitle,
                        chapterNumber: chNum > 0 ? chNum : null,
                        subjectTitle: subj.isNotEmpty ? subj : null,
                      ),
                    ),
                  ),
                  icon: const Icon(Icons.menu_book_rounded, size: 18, color: Colors.white),
                  label: const Text('Open Full Chapter', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.primary,
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(11)),
                  ),
                ),
              ),
            )
          : null,
    );
  }
}
