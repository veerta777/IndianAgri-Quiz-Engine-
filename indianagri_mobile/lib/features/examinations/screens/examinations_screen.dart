import 'package:flutter/material.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/utils/safe_parse.dart';
import '../../practice_sets/screens/practice_sets_screen.dart';

class ExaminationsScreen extends StatefulWidget {
  const ExaminationsScreen({super.key});

  @override
  State<ExaminationsScreen> createState() => _ExaminationsScreenState();
}

class _ExaminationsScreenState extends State<ExaminationsScreen> {
  bool _isLoading = true;
  String? _errorMessage;
  List<dynamic> _examinations = [];
  String _searchQuery = '';
  final TextEditingController _searchController = TextEditingController();

  @override
  void initState() {
    super.initState();
    _fetchExaminations();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _fetchExaminations() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final res = await ApiClient.get('${ApiEndpoints.examinations}?only_with_content=1', forceRefresh: true);
      if (res is List<dynamic>) {
        final filtered = res.where((raw) {
          if (raw is! Map) return false;
          return SafeParse.toInt(raw['practice_sets_count']) > 0;
        }).toList();
        setState(() {
          _examinations = filtered;
          _isLoading = false;
        });
        return;
      }
      setState(() {
        _errorMessage = 'Could not load examinations.';
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _errorMessage = e.toString();
        _isLoading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.canvasOf(context),
      appBar: AppBar(
        title: const Text('Practice by Exams', style: TextStyle(fontWeight: FontWeight.bold)),
      ),
      body: PracticeExamsCatalogBody(
        isLoading: _isLoading,
        error: _errorMessage,
        exams: _examinations,
        searchQuery: _searchQuery,
        searchController: _searchController,
        onSearchChanged: (v) => setState(() => _searchQuery = v),
        onClearSearch: () {
          _searchController.clear();
          setState(() => _searchQuery = '');
        },
        onRefresh: _fetchExaminations,
        onOpenExam: (id, name, code, desc) {
          Navigator.push(
            context,
            MaterialPageRoute(
              builder: (_) => ExamSubjectsScreen(
                examId: id,
                examTitle: name,
                examCode: code,
                examDescription: desc,
              ),
            ),
          );
        },
      ),
    );
  }
}
