import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../constants/app_colors.dart';
import '../theme/display_mode_provider.dart';

/// Display Mode selector allowing seamless switching between Study, Light, and Dark modes.
class DisplayModeToggle extends StatelessWidget {
  final bool compact;

  const DisplayModeToggle({
    super.key,
    this.compact = false,
  });

  @override
  Widget build(BuildContext context) {
    final provider = Provider.of<DisplayModeProvider>(context);

    if (compact) {
      return PopupMenuButton<AppDisplayMode>(
        tooltip: 'Display Mode (Study / Light / Dark)',
        initialValue: provider.mode,
        onSelected: (mode) => provider.setMode(mode),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        itemBuilder: (ctx) => [
          _buildMenuItem(AppDisplayMode.study, 'Study Mode', Icons.menu_book_rounded, provider.isStudy),
          _buildMenuItem(AppDisplayMode.light, 'Light Mode', Icons.light_mode_rounded, provider.isLight),
          _buildMenuItem(AppDisplayMode.dark, 'Dark Mode', Icons.dark_mode_rounded, provider.isDark),
        ],
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 6),
          decoration: BoxDecoration(
            color: AppColors.isDark(context)
                ? AppColors.surfaceDark
                : (AppColors.isStudy(context) ? AppColors.studyTintBg : AppColors.primarySubtle),
            borderRadius: BorderRadius.circular(10),
            border: Border.all(
              color: AppColors.isDark(context)
                  ? AppColors.cardBorderDark
                  : AppColors.primary.withOpacity(0.28),
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                provider.icon,
                size: 15,
                color: AppColors.isDark(context) ? const Color(0xFF4ADE80) : AppColors.primary,
              ),
              const SizedBox(width: 4),
              Text(
                provider.label,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: AppColors.isDark(context) ? AppColors.textPrimaryDark : AppColors.primaryDark,
                ),
              ),
            ],
          ),
        ),
      );
    }

    // Full 3-way segmented selector (Profile / Settings)
    final surfaceBg = AppColors.isDark(context)
        ? AppColors.backgroundDark
        : (AppColors.isStudy(context) ? AppColors.studyTintBg : const Color(0xFFF1F5F9));

    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: surfaceBg,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.borderOf(context)),
      ),
      child: Row(
        children: [
          _buildSegment(context, provider, AppDisplayMode.study, 'Study', Icons.menu_book_rounded),
          _buildSegment(context, provider, AppDisplayMode.light, 'Light', Icons.light_mode_rounded),
          _buildSegment(context, provider, AppDisplayMode.dark, 'Dark', Icons.dark_mode_rounded),
        ],
      ),
    );
  }

  PopupMenuItem<AppDisplayMode> _buildMenuItem(
    AppDisplayMode mode,
    String title,
    IconData icon,
    bool selected,
  ) {
    return PopupMenuItem<AppDisplayMode>(
      value: mode,
      child: Row(
        children: [
          Icon(icon, size: 18, color: selected ? AppColors.primary : null),
          const SizedBox(width: 10),
          Text(
            title,
            style: TextStyle(
              fontWeight: selected ? FontWeight.bold : FontWeight.w500,
              color: selected ? AppColors.primary : null,
            ),
          ),
          if (selected) ...[
            const Spacer(),
            const Icon(Icons.check_rounded, size: 16, color: AppColors.primary),
          ],
        ],
      ),
    );
  }

  Widget _buildSegment(
    BuildContext context,
    DisplayModeProvider provider,
    AppDisplayMode mode,
    String label,
    IconData icon,
  ) {
    final isSelected = provider.mode == mode;
    final activeColor = mode == AppDisplayMode.study
        ? const Color(0xFFB45309)
        : (mode == AppDisplayMode.dark ? const Color(0xFF22C55E) : AppColors.primary);

    return Expanded(
      child: GestureDetector(
        onTap: () => provider.setMode(mode),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
          decoration: BoxDecoration(
            color: isSelected ? AppColors.surfaceOf(context) : Colors.transparent,
            borderRadius: BorderRadius.circular(9),
            boxShadow: isSelected
                ? [
                    BoxShadow(
                      color: Colors.black.withOpacity(0.06),
                      blurRadius: 4,
                      offset: const Offset(0, 1),
                    ),
                  ]
                : null,
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(
                icon,
                size: 15,
                color: isSelected ? activeColor : AppColors.textSecondaryOf(context),
              ),
              const SizedBox(width: 5),
              Text(
                label,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
                  color: isSelected ? AppColors.textPrimaryOf(context) : AppColors.textSecondaryOf(context),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
