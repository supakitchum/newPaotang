import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import 'app_shell.dart';
import 'customer_page_body.dart';

class SiamblendShortcutPage extends StatelessWidget {
  const SiamblendShortcutPage({
    required this.path,
    required this.title,
    required this.intro,
    required this.mascot,
    required this.child,
    this.childScrolls = false,
    super.key,
  });

  final String path;
  final String title;
  final String intro;
  final String mascot;
  final Widget child;
  final bool childScrolls;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return AppShell(
      title: title,
      currentPath: path,
      backPath: '/',
      compactHeader: true,
      heroContentTopGap: 8,
      heroMinHeight: (MediaQuery.paddingOf(context).top + 160).clamp(
        184.0,
        double.infinity,
      ),
      heroSheetOverlap: 12,
      heroSheetTopRadius: 26,
      heroContent: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 560),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  intro,
                  maxLines: 3,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodyLarge?.copyWith(
                    color: theme.colorScheme.onPrimary,
                  ),
                ),
              ),
              const SizedBox(width: 12),
              ClipRRect(
                borderRadius: BorderRadius.circular(12),
                child: Image.asset(
                  'assets/images/home/siamblend/$mascot.webp',
                  width: 72,
                  height: 72,
                  excludeFromSemantics: true,
                ),
              ),
            ],
          ),
        ),
      ),
      child: ColoredBox(
        color: AppTheme.appSoft,
        child: SizedBox.expand(
          child: childScrolls
              ? CustomerPageBody(maxWidth: 560, top: 0, bottom: 0, child: child)
              : SingleChildScrollView(
                  keyboardDismissBehavior:
                      ScrollViewKeyboardDismissBehavior.onDrag,
                  child: CustomerPageBody(maxWidth: 560, top: 20, child: child),
                ),
        ),
      ),
    );
  }
}
