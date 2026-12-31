import 'package:flutter/material.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_styles.dart';
import '../../../core/widgets/state_views.dart';

/// Displays the student's submitted chapter doubts & error reports along with
/// admin replies sent from WP Admin -> IndianAgri Quiz -> Doubts & Reports.
class MyDoubtsScreen extends StatefulWidget {
  const MyDoubtsScreen({super.key});

  @override
  State<MyDoubtsScreen> createState() => _MyDoubtsScreenState();
}

class _MyDoubtsScreenState extends State<MyDoubtsScreen> {
  bool _isLoading = true;
  String? _error;
  List<Map<String, dynamic>> _reports = [];

  @override
  void initState() {
    super.initState();
    _fetchReports();
  }

  Future<void> _fetchReports() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get(ApiEndpoints.courseMyReports, forceRefresh: true);
      if (!mounted) return;
      if (res is Map<String, dynamic> && res['reports'] is List) {
        setState(() {
          _reports = (res['reports'] as List)
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList();
          _isLoading = false;
        });
        return;
      }
      setState(() {
        _reports = [];
        _isLoading = false;
      });
    } catch (e) {
      if (!mounted) return;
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
        title: const Text('My Doubts & Reports', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16.5)),
      ),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const LoadingView(message: 'Loading your doubts & replies...');
    if (_error != null) return ErrorStateView(message: _error!, onRetry: _fetchReports);
    if (_reports.isEmpty) {
      return RefreshIndicator(
        onRefresh: _fetchReports,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const [
            SizedBox(height: 80),
            EmptyStateView(
              title: 'No Doubts Submitted Yet',
              description: 'Use the "Ask a Doubt" or "Report Error" button inside any chapter to reach our editorial team.',
            ),
          ],
        ),
      );
    }

    final isDark = AppColors.isDark(context);

    return RefreshIndicator(
      onRefresh: _fetchReports,
      child: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _reports.length,
        itemBuilder: (_, idx) {
          final r = _reports[idx];
          final isError = r['type'] == 'error';
          final reply = (r['admin_reply'] ?? '').toString().trim();
          final isAnswered = reply.isNotEmpty || r['status'] == 'resolved';
          final topic = (r['topic'] ?? 'Chapter').toString();
          final msg = (r['message'] ?? '').toString();
          final createdAt = (r['created_at'] ?? '').toString();
          final repliedAt = (r['replied_at'] ?? '').toString();

          return Container(
            margin: const EdgeInsets.only(bottom: 12),
            padding: const EdgeInsets.all(14),
            decoration: AppStyles.glassCardDecoration(context),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                      decoration: BoxDecoration(
                        color: (isError ? const Color(0xFFDC2626) : AppColors.primary).withOpacity(0.12),
                        borderRadius: BorderRadius.circular(6),
                      ),
                      child: Text(
                        isError ? 'ERROR REPORT' : 'DOUBT',
                        style: TextStyle(
                          fontSize: 10,
                          fontWeight: FontWeight.w800,
                          color: isError ? const Color(0xFFDC2626) : AppColors.primary,
                        ),
                      ),
                    ),
                    const SizedBox(width: 6),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                      decoration: BoxDecoration(
                        color: (isAnswered ? AppColors.correctGreen : const Color(0xFFD97706)).withOpacity(0.14),
                        borderRadius: BorderRadius.circular(6),
                      ),
                      child: Text(
                        isAnswered ? 'ANSWERED' : 'OPEN',
                        style: TextStyle(
                          fontSize: 10,
                          fontWeight: FontWeight.w800,
                          color: isAnswered ? AppColors.correctGreen : const Color(0xFFD97706),
                        ),
                      ),
                    ),
                    const Spacer(),
                    if (createdAt.isNotEmpty)
                      Text(
                        createdAt.split(' ').first,
                        style: TextStyle(fontSize: 10.5, color: AppColors.textSecondaryOf(context)),
                      ),
                  ],
                ),
                const SizedBox(height: 8),
                Text(
                  topic,
                  style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: AppColors.textPrimaryOf(context)),
                ),
                const SizedBox(height: 5),
                Text(
                  msg,
                  style: TextStyle(fontSize: 13, height: 1.5, color: AppColors.textPrimaryOf(context)),
                ),
                if (reply.isNotEmpty) ...[
                  const SizedBox(height: 10),
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(11),
                    decoration: BoxDecoration(
                      color: isDark ? const Color(0xFF132A22) : const Color(0xFFECFDF5),
                      borderRadius: BorderRadius.circular(10),
                      border: Border(
                        left: const BorderSide(color: AppColors.primary, width: 3.5),
                        top: BorderSide(color: isDark ? const Color(0xFF166534) : const Color(0xFFA7F3D0)),
                        right: BorderSide(color: isDark ? const Color(0xFF166534) : const Color(0xFFA7F3D0)),
                        bottom: BorderSide(color: isDark ? const Color(0xFF166534) : const Color(0xFFA7F3D0)),
                      ),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            const Text(
                              'TEAM INDIANAGRIEXAM REPLY',
                              style: TextStyle(fontSize: 10, fontWeight: FontWeight.w800, color: AppColors.primary, letterSpacing: 0.4),
                            ),
                            const Spacer(),
                            if (repliedAt.isNotEmpty)
                              Text(
                                repliedAt.split(' ').first,
                                style: TextStyle(fontSize: 10, color: AppColors.textSecondaryOf(context)),
                              ),
                          ],
                        ),
                        const SizedBox(height: 4),
                        Text(
                          reply,
                          style: TextStyle(fontSize: 13, height: 1.5, color: AppColors.textPrimaryOf(context)),
                        ),
                      ],
                    ),
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}
