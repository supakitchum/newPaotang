import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/i18n/app_locale.dart';
import '../../../core/i18n/customer_localizations.dart';
import '../../../core/tenant/mobile_bootstrap_controller.dart';
import '../../../core/tenant/mobile_runtime_policy.dart';
import '../../../core/utils/formatters.dart';
import '../../../shared/utils/customer_operational_error.dart';
import '../../../shared/widgets/customer_loading_indicator.dart';
import '../../../shared/widgets/siamblend_shortcut_page.dart';
import '../data/news_models.dart';
import '../data/news_repository.dart';
import 'news_link_target.dart';

class LuckyNumbersScreen extends ConsumerStatefulWidget {
  const LuckyNumbersScreen({super.key});

  @override
  ConsumerState<LuckyNumbersScreen> createState() => _LuckyNumbersScreenState();
}

class _LuckyNumbersScreenState extends ConsumerState<LuckyNumbersScreen> {
  var _source = NumberMentionSource.creator;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final theme = Theme.of(context);
    final colors = theme.colorScheme;
    final provider = numberMentionsProvider(_source);
    final posts = ref.watch(provider);
    final bootstrap = ref.watch(mobileBootstrapProvider).valueOrNull;
    listenForCustomerOperationalError<List<NewsItem>>(
      ref: ref,
      context: context,
      provider: provider,
    );

    return SiamblendShortcutPage(
      path: '/lucky-numbers',
      title: l10n.customerRouteTitle('lucky_numbers'),
      intro: l10n.luckyNumbersIntro,
      mascot: 'numbers',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SegmentedButton<NumberMentionSource>(
            segments: [
              ButtonSegment(
                value: NumberMentionSource.creator,
                label: Text(l10n.luckyNumbersFromCreator),
              ),
              ButtonSegment(
                value: NumberMentionSource.news,
                label: Text(l10n.luckyNumbersFromNews),
              ),
            ],
            selected: {_source},
            showSelectedIcon: false,
            expandedInsets: EdgeInsets.zero,
            style: SegmentedButton.styleFrom(
              backgroundColor: colors.surface,
              selectedBackgroundColor: colors.primary,
              selectedForegroundColor: colors.onPrimary,
            ),
            onSelectionChanged: (values) =>
                setState(() => _source = values.single),
          ),
          const SizedBox(height: 18),
          Text(l10n.luckyNumbersMentioned, style: theme.textTheme.titleMedium),
          const SizedBox(height: 8),
          posts.when(
            data: (items) => items.isEmpty
                ? _NumberPostCard(child: Text(l10n.luckyNumbersEmpty))
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 10,
                    children: [
                      for (final item in items)
                        if (item.numberMention case final mention?)
                          _NumberPost(item: item, mention: mention),
                    ],
                  ),
            loading: () => Center(
              child: CustomerLoadingMark(semanticLabel: l10n.newsLoading),
            ),
            error: (error, _) => _NumberPostCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(customerErrorMessage(error, l10n.newsLoadFailedTitle)),
                  TextButton(
                    onPressed: () => ref.invalidate(provider),
                    child: Text(l10n.commonRetry),
                  ),
                ],
              ),
            ),
          ),
          if (mobileCustomerRouteAllowed(bootstrap, '/result/statistics')) ...[
            const SizedBox(height: 14),
            OutlinedButton.icon(
              onPressed: () => context.push('/result/statistics'),
              icon: const Icon(Icons.insert_chart_outlined_rounded),
              label: Text(l10n.customerRouteTitle('result_statistics')),
            ),
          ],
        ],
      ),
    );
  }
}

class _NumberPost extends StatelessWidget {
  const _NumberPost({required this.item, required this.mention});

  final NewsItem item;
  final NumberMention mention;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final theme = Theme.of(context);
    final colors = theme.colorScheme;
    final date = formatBangkokLocalizedShortDate(
      item.publishedAt,
      localeTag(l10n.locale),
    );
    final byline = [
      if (mention.sourceName.isNotEmpty) mention.sourceName,
      if (date != '-') date,
    ].join(' · ');
    final sourcePath = newsInternalPath(item);
    return _NumberPostCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Wrap(
            spacing: 7,
            runSpacing: 6,
            children: [
              for (final number in mention.numbers)
                DecoratedBox(
                  decoration: BoxDecoration(
                    color: colors.primaryContainer,
                    borderRadius: BorderRadius.circular(9),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 5,
                    ),
                    child: Text(
                      number,
                      style: theme.textTheme.titleLarge?.copyWith(
                        color: colors.primary,
                        fontWeight: FontWeight.w800,
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 10),
          Text(item.title, style: theme.textTheme.titleSmall),
          if (byline.isNotEmpty)
            Text(
              byline,
              style: theme.textTheme.bodySmall?.copyWith(
                color: colors.onSurfaceVariant,
              ),
            ),
          if (item.summary.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              item.summary,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: theme.textTheme.bodyMedium,
            ),
          ],
          if (sourcePath != null)
            Align(
              alignment: AlignmentDirectional.centerEnd,
              child: TextButton.icon(
                onPressed: () => context.push(sourcePath),
                icon: const Icon(Icons.arrow_forward_rounded, size: 18),
                iconAlignment: IconAlignment.end,
                label: Text(l10n.luckyNumbersReadSource),
              ),
            ),
        ],
      ),
    );
  }
}

class _NumberPostCard extends StatelessWidget {
  const _NumberPostCard({required this.child});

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
