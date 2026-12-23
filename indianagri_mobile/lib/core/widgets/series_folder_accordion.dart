import 'package:flutter/material.dart';
import '../constants/app_colors.dart';
import '../constants/app_styles.dart';

/// Shared collapsible folder card used in Practice Sets (Subjects, Books, Exams) and Mock Tests.
class SeriesFolderAccordion extends StatelessWidget {
  final String title;
  final int itemCount;
  final int totalCount;
  final int doneCount;
  final String itemLabel;
  final bool isExpanded;
  final VoidCallback onToggle;
  final List<Widget> children;

  const SeriesFolderAccordion({
    super.key,
    required this.title,
    required this.itemCount,
    required this.totalCount,
    required this.doneCount,
    required this.itemLabel,
    required this.isExpanded,
    required this.onToggle,
    required this.children,
  });

  @override
  Widget build(BuildContext context) {
    final borderColor = AppColors.borderOf(context);
    final secondaryText = AppColors.textSecondaryOf(context);
    final pct = totalCount > 0 ? ((doneCount / totalCount) * 100).round() : 0;

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: AppStyles.glassCardDecoration(context),
      child: Column(
        children: [
          InkWell(
            onTap: onToggle,
            borderRadius: AppStyles.borderRadiusL,
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Row(
                children: [
                  Container(
                    width: 38,
                    height: 38,
                    decoration: BoxDecoration(
                      color: AppColors.primarySubtle,
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(
                      Icons.folder_open_rounded,
                      size: 20,
                      color: AppColors.primaryDark,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          title,
                          style: TextStyle(
                            fontWeight: FontWeight.bold,
                            fontSize: 14.5,
                            color: AppColors.textPrimaryOf(context),
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          '$itemCount $itemLabel${itemCount == 1 ? '' : 's'} • $doneCount/$totalCount Done ($pct%)',
                          style: TextStyle(
                            fontSize: 11.5,
                            color: secondaryText,
                          ),
                        ),
                      ],
                    ),
                  ),
                  Icon(
                    isExpanded ? Icons.keyboard_arrow_up : Icons.keyboard_arrow_down,
                    color: secondaryText,
                  ),
                ],
              ),
            ),
          ),
          if (isExpanded) ...[
            Divider(height: 1, color: borderColor),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
              child: Column(children: children),
            ),
          ],
        ],
      ),
    );
  }
}
