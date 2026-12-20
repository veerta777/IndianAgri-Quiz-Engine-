import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/utils/safe_parse.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/state_views.dart';

class SubscriptionPlansScreen extends StatefulWidget {
  const SubscriptionPlansScreen({super.key});

  @override
  State<SubscriptionPlansScreen> createState() => _SubscriptionPlansScreenState();
}

class _SubscriptionPlansScreenState extends State<SubscriptionPlansScreen> {
  bool _isLoading = true;
  String? _errorMessage;
  List<Map<String, dynamic>> _plans = [];
  int _selectedDeviceTier = 1;
  int? _selectedPlanId;
  bool _isCheckingOut = false;

  @override
  void initState() {
    super.initState();
    _fetchPlans();
  }

  Future<void> _fetchPlans({bool forceRefresh = false}) async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final res = await ApiClient.get(
        ApiEndpoints.subscriptionPlans,
        forceRefresh: forceRefresh,
      );
      if (res is List<dynamic>) {
        final parsed = res
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        final has1d = parsed.any((p) => SafeParse.toInt(p['max_devices'], 1) < 2);
        setState(() {
          _plans = parsed;
          _selectedDeviceTier = has1d ? 1 : 2;
          _selectedPlanId = null;
          _isLoading = false;
        });
        return;
      }
      setState(() {
        _errorMessage = 'Could not load subscription plans.';
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _errorMessage = e.toString();
        _isLoading = false;
      });
    }
  }

  Future<void> _handleCheckout() async {
    final planId = _selectedPlanId;
    if (planId == null) return;

    setState(() {
      _isCheckingOut = true;
    });

    try {
      final res = await ApiClient.post(
        ApiEndpoints.checkoutUrl,
        body: {'plan_id': planId},
      );

      if (res is Map<String, dynamic> && res.containsKey('checkout_url')) {
        final urlStr = res['checkout_url'].toString();
        final uri = Uri.parse(urlStr);
        if (await canLaunchUrl(uri)) {
          await launchUrl(uri, mode: LaunchMode.externalApplication);
        } else {
          throw 'Could not launch payment gateway URL: $urlStr';
        }
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Payment initiation failed: $e'),
            backgroundColor: AppColors.incorrectRed,
          ),
        );
      }
    } finally {
      if (mounted) {
        setState(() {
          _isCheckingOut = false;
        });
      }
    }
  }

  String _formatDuration(int val, String unit) {
    final cleanUnit = unit.trim();
    if (cleanUnit.isEmpty) return '$val Month';
    final cap = cleanUnit[0].toUpperCase() + cleanUnit.substring(1);
    if (val == 1 && cap.toLowerCase().endsWith('s')) {
      return '$val ${cap.substring(0, cap.length - 1)}';
    }
    return '$val $cap';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Membership Plans')),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_isLoading) {
      return const LoadingView(message: 'Loading subscription packages...');
    }

    if (_errorMessage != null) {
      return ErrorStateView(
        message: _errorMessage!,
        onRetry: () => _fetchPlans(forceRefresh: true),
      );
    }

    if (_plans.isEmpty) {
      return const EmptyStateView(
        title: 'No Plans Available',
        description: 'New subscription plans are currently being configured by administration.',
      );
    }

    final has1d = _plans.any((p) => SafeParse.toInt(p['max_devices'], 1) < 2);
    final has2d = _plans.any((p) => SafeParse.toInt(p['max_devices'], 1) >= 2);
    final hasBoth = has1d && has2d;

    final visiblePlans = hasBoth
        ? _plans
            .where((p) =>
                (SafeParse.toInt(p['max_devices'], 1) >= 2 ? 2 : 1) ==
                _selectedDeviceTier)
            .toList()
        : _plans;

    Map<String, dynamic>? selectedPlan;
    if (_selectedPlanId != null) {
      for (final p in visiblePlans) {
        if (SafeParse.toInt(p['id']) == _selectedPlanId) {
          selectedPlan = p;
          break;
        }
      }
    }

    final deviceLabel =
        _selectedDeviceTier == 2 ? 'Two Devices' : 'Single Device';
    final deviceHint = _selectedDeviceTier == 2
        ? 'Use your subscription on two registered devices.'
        : 'Use your subscription on any one registered device.';

    return RefreshIndicator(
      onRefresh: () => _fetchPlans(forceRefresh: true),
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
        children: [
          const Text(
            'Choose Your Access Plan',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 21, fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 4),
          const Text(
            'Select your preferred device access.',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 13.5, color: AppColors.textSecondaryLight),
          ),
          const SizedBox(height: 18),

          if (hasBoth) ...[
            Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: const Color(0xFFF1F5F9),
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: const Color(0xFFE2E8F0)),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: _buildTierTab(
                      tier: 1,
                      label: 'Single Device',
                      badge: null,
                    ),
                  ),
                  Expanded(
                    child: _buildTierTab(
                      tier: 2,
                      label: 'Two Devices',
                      badge: 'Most Popular',
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 8),
            Text(
              deviceHint,
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 12.5, color: AppColors.textSecondaryLight),
            ),
            const SizedBox(height: 18),
          ],

          const Text(
            'Select subscription duration',
            style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 10),

          ...visiblePlans.map((plan) => _buildSelectableCard(plan)),

          const SizedBox(height: 8),
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: const Color(0xFFF8FAFC),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              children: [
                _summaryRow('Selected plan', deviceLabel, false),
                const SizedBox(height: 8),
                _summaryRow(
                  'Subscription',
                  selectedPlan != null
                      ? '${(selectedPlan['name'] ?? '').toString().replaceAll('(2 Devices)', '').trim()} (${_formatDuration(SafeParse.toInt(selectedPlan['duration_value'], 1), (selectedPlan['duration_unit'] ?? 'months').toString())})'
                      : 'Select a duration above',
                  selectedPlan == null,
                ),
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 10),
                  child: Divider(height: 1),
                ),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text(
                      'Total Amount',
                      style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
                    ),
                    Text(
                      selectedPlan != null
                          ? '₹${SafeParse.toDouble(selectedPlan['price']).toStringAsFixed(0)}'
                          : '₹0',
                      style: TextStyle(
                        fontSize: 22,
                        fontWeight: FontWeight.w800,
                        color: selectedPlan != null
                            ? AppColors.primary
                            : const Color(0xFF94A3B8),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),

          AppButton(
            label: 'Subscribe Now →',
            icon: Icons.lock_open,
            isLoading: _isCheckingOut,
            onPressed: selectedPlan == null ? null : _handleCheckout,
          ),
          const SizedBox(height: 8),
          if (selectedPlan == null)
            const Text(
              'Please select a subscription plan above to continue to secure payment.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 12, color: AppColors.textSecondaryLight),
            ),
        ],
      ),
    );
  }

  Widget _buildTierTab({
    required int tier,
    required String label,
    String? badge,
  }) {
    final isActive = _selectedDeviceTier == tier;
    return GestureDetector(
      onTap: () {
        if (_selectedDeviceTier != tier) {
          setState(() {
            _selectedDeviceTier = tier;
            _selectedPlanId = null;
          });
        }
      },
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 8),
        decoration: BoxDecoration(
          color: isActive ? Colors.white : Colors.transparent,
          borderRadius: BorderRadius.circular(11),
          boxShadow: isActive
              ? [
                  BoxShadow(
                    color: Colors.black.withOpacity(0.06),
                    blurRadius: 6,
                    offset: const Offset(0, 2),
                  ),
                ]
              : null,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              label,
              textAlign: TextAlign.center,
              style: TextStyle(
                fontSize: 13.5,
                fontWeight: isActive ? FontWeight.w700 : FontWeight.w600,
                color: isActive ? AppColors.primary : const Color(0xFF64748B),
              ),
            ),
            if (badge != null) ...[
              const SizedBox(height: 2),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 1.5),
                decoration: BoxDecoration(
                  color: const Color(0xFFECFDF5),
                  borderRadius: BorderRadius.circular(999),
                  border: Border.all(color: const Color(0xFFBBF7D0)),
                ),
                child: Text(
                  badge,
                  style: const TextStyle(
                    fontSize: 9.5,
                    fontWeight: FontWeight.w700,
                    color: AppColors.primary,
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildSelectableCard(Map<String, dynamic> plan) {
    final id = SafeParse.toInt(plan['id']);
    final isSelected = _selectedPlanId == id;
    final rawName = (plan['name'] ?? 'Membership Plan').toString();
    final name = rawName.replaceAll('(2 Devices)', '').trim();
    final price = SafeParse.toDouble(plan['price']);
    final durVal = SafeParse.toInt(plan['duration_value'], 1);
    final durUnit = (plan['duration_unit'] ?? 'months').toString();
    final durationLabel = _formatDuration(durVal, durUnit);
    final isFeatured = SafeParse.toBool(plan['is_featured']);

    return GestureDetector(
      onTap: () {
        setState(() {
          _selectedPlanId = id;
        });
      },
      child: Container(
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        decoration: BoxDecoration(
          color: isSelected ? const Color(0xFFF0FDF4) : Colors.white,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(
            color: isSelected ? AppColors.primary : const Color(0xFFE2E8F0),
            width: isSelected ? 2.0 : 1.2,
          ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (isFeatured) ...[
              Container(
                margin: const EdgeInsets.only(bottom: 6),
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 2),
                decoration: BoxDecoration(
                  color: const Color(0xFFECFDF5),
                  borderRadius: BorderRadius.circular(999),
                  border: Border.all(color: const Color(0xFFBBF7D0)),
                ),
                child: const Text(
                  'Most Popular',
                  style: TextStyle(
                    fontSize: 10.5,
                    fontWeight: FontWeight.w700,
                    color: AppColors.primary,
                  ),
                ),
              ),
            ],
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Text(
                    name,
                    style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
                  ),
                ),
                Container(
                  width: 22,
                  height: 22,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: isSelected ? AppColors.primary : Colors.white,
                    border: Border.all(
                      color: isSelected ? AppColors.primary : const Color(0xFFCBD5E1),
                      width: 1.5,
                    ),
                  ),
                  child: isSelected
                      ? const Icon(Icons.check, size: 14, color: Colors.white)
                      : null,
                ),
              ],
            ),
            const SizedBox(height: 6),
            Row(
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              children: [
                Text(
                  '₹${price.toStringAsFixed(0)}',
                  style: const TextStyle(
                    fontSize: 24,
                    fontWeight: FontWeight.w800,
                    color: AppColors.primary,
                  ),
                ),
                const SizedBox(width: 8),
                Text(
                  durationLabel,
                  style: const TextStyle(fontSize: 13, color: AppColors.textSecondaryLight),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _summaryRow(String label, String value, bool isPlaceholder) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(
          label,
          style: const TextStyle(fontSize: 13.5, color: Color(0xFF475569), fontWeight: FontWeight.w500),
        ),
        Flexible(
          child: Text(
            value,
            textAlign: TextAlign.right,
            style: TextStyle(
              fontSize: 13.5,
              fontWeight: isPlaceholder ? FontWeight.w500 : FontWeight.w700,
              color: isPlaceholder ? const Color(0xFF94A3B8) : const Color(0xFF0F172A),
            ),
          ),
        ),
      ],
    );
  }
}
