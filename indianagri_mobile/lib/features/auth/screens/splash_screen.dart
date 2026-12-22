import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../auth_provider.dart';
import 'login_screen.dart';
import '../../dashboard/screens/dashboard_screen.dart';

class SplashScreen extends StatefulWidget {
  const SplashScreen({super.key});

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen> {
  bool _navigated = false;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _startFlow();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _goTo(Widget screen) {
    if (_navigated) return;
    _navigated = true;
    _timer?.cancel();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        Navigator.of(context).pushReplacement(
          MaterialPageRoute(builder: (_) => screen),
        );
      }
    });
  }

  Future<void> _startFlow() async {
    // Failsafe: Guarantee transition out of splash screen within 1.2 seconds
    _timer = Timer(const Duration(milliseconds: 1200), () {
      _goTo(const LoginScreen());
    });

    try {
      await Future.delayed(const Duration(milliseconds: 300));
      if (!mounted || _navigated) return;

      final authProvider = Provider.of<AuthProvider>(context, listen: false);
      final isAuth = await authProvider.checkInitialAuth().timeout(
        const Duration(milliseconds: 600),
        onTimeout: () => false,
      );

      if (isAuth) {
        _goTo(const DashboardScreen());
      } else {
        _goTo(const LoginScreen());
      }
    } catch (_) {
      _goTo(const LoginScreen());
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.white,
      body: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () => _goTo(const LoginScreen()),
        child: SafeArea(
          child: Center(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 28.0),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Image.asset(
                    'assets/images/indianagri_logo.jpg',
                    width: 240,
                    fit: BoxFit.contain,
                    errorBuilder: (_, __, ___) => const Text(
                      'Indianagriexam.com',
                      style: TextStyle(
                        color: AppColors.primary,
                        fontWeight: FontWeight.bold,
                        fontSize: 26,
                      ),
                    ),
                  ),
                  const SizedBox(height: 44),
                  const SizedBox(
                    width: 28,
                    height: 28,
                    child: CircularProgressIndicator(
                      strokeWidth: 2.6,
                      valueColor: AlwaysStoppedAnimation<Color>(AppColors.primary),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
