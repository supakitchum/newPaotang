import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/i18n/app_locale.dart';
import '../../../core/i18n/customer_localizations.dart';
import '../../../core/utils/formatters.dart';
import '../../../shared/utils/customer_operational_error.dart';
import '../../../shared/widgets/customer_loading_indicator.dart';
import '../../../shared/widgets/siamblend_shortcut_page.dart';
import 'result_widgets.dart';
import '../data/result_models.dart';
import '../data/result_repository.dart';

class PublishedDrawPage extends ConsumerWidget {
  const PublishedDrawPage({
    required this.path,
    required this.title,
    required this.intro,
    required this.mascot,
    required this.builder,
    super.key,
  });

  final String path;
  final String title;
  final String intro;
  final String mascot;
  final Widget Function(BuildContext, List<RewardResultGame>) builder;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    listenForCustomerOperationalError<List<RewardResultGame>>(
      ref: ref,
      context: context,
      provider: publishedDrawsProvider,
    );
    final draws = ref.watch(publishedDrawsProvider);
    final l10n = context.l10n;
    return SiamblendShortcutPage(
      title: title,
      path: path,
      intro: intro,
      mascot: mascot,
      child: draws.when(
        data: (items) => items.isEmpty
            ? PublishedDrawCard(child: Text(l10n.resultNoHistory))
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  builder(context, items),
                  ResultSourceNotice(draws: items),
                ],
              ),
        loading: () => Center(
          child: CustomerLoadingMark(semanticLabel: l10n.resultLoading),
        ),
        error: (error, _) => PublishedDrawCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(customerErrorMessage(error, l10n.resultLoadFailedTitle)),
              TextButton(
                onPressed: () => ref.invalidate(publishedDrawsProvider),
                child: Text(l10n.commonRetry),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class PublishedDrawCard extends StatelessWidget {
  const PublishedDrawCard({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Material(
      color: theme.cardTheme.color ?? theme.colorScheme.surface,
      borderRadius: BorderRadius.circular(12),
      child: Padding(padding: const EdgeInsets.all(14), child: child),
    );
  }
}

String publishedDrawDateLabel(BuildContext context, RewardResultGame draw) {
  final date = formatBangkokLocalizedShortDate(
    draw.drawAt,
    localeTag(context.l10n.locale),
  );
  return date != '-' ? date : draw.name;
}
