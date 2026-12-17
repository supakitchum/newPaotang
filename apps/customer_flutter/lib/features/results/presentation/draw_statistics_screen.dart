import 'package:flutter/material.dart';

import '../../../core/i18n/customer_localizations.dart';
import '../../../core/theme/app_theme.dart';
import '../data/published_draw_tools.dart';
import '../data/result_models.dart';
import 'published_draw_page.dart';

class DrawStatisticsScreen extends StatefulWidget {
  const DrawStatisticsScreen({super.key});

  @override
  State<DrawStatisticsScreen> createState() => _DrawStatisticsScreenState();
}

class _DrawStatisticsScreenState extends State<DrawStatisticsScreen> {
  static const _prizes = [
    'reward_two_digit',
    'reward_1',
    'reward_three_digit_1',
    'reward_three_digit_2',
  ];
  String _prize = _prizes.first;
  int _range = 5;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return PublishedDrawPage(
      path: '/result/statistics',
      title: l10n.customerRouteTitle('result_statistics'),
      intro: l10n.resultStatsIntro,
      mascot: 'history',
      builder: _buildStatistics,
    );
  }

  Widget _buildStatistics(BuildContext context, List<RewardResultGame> draws) {
    final l10n = context.l10n;
    final theme = Theme.of(context);
    final prizeTitle = l10n.resultRewardTitle(_prize);
    final rows = [
      for (final draw in draws.take(_range))
        (
          date: publishedDrawDateLabel(context, draw),
          numbers: publishedPrizeNumbers(draw, _prize),
        ),
    ];
    final counts = <String, int>{};
    for (final row in rows) {
      for (final number in row.numbers) {
        counts.update(number, (count) => count + 1, ifAbsent: () => 1);
      }
    }
    final repeats = counts.entries.where((entry) => entry.value > 1).toList()
      ..sort((left, right) {
        final countOrder = right.value.compareTo(left.value);
        return countOrder == 0 ? left.key.compareTo(right.key) : countOrder;
      });

    final topRepeats = repeats.take(3).toList(growable: false);
    final highlightedNumbers = topRepeats.map((entry) => entry.key).toSet();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _StatisticsFilters(
          prizes: _prizes,
          selectedPrize: _prize,
          selectedRange: _range,
          onPrizeChanged: (value) => setState(() => _prize = value),
          onRangeChanged: (value) => setState(() => _range = value),
        ),
        const SizedBox(height: 12),
        _RepeatedNumbersCard(
          prizeTitle: prizeTitle,
          drawCount: rows.length,
          repeats: topRepeats,
          hasNumbers: counts.isNotEmpty,
        ),
        const SizedBox(height: 12),
        PublishedDrawCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(l10n.resultStatsByDraw, style: theme.textTheme.titleMedium),
              const SizedBox(height: 8),
              Table(
                key: const ValueKey('draw-statistics-table'),
                defaultVerticalAlignment: TableCellVerticalAlignment.middle,
                columnWidths: const {
                  0: FlexColumnWidth(5),
                  1: FlexColumnWidth(6),
                },
                border: TableBorder(
                  horizontalInside: BorderSide(
                    color: theme.colorScheme.outlineVariant,
                  ),
                ),
                children: [
                  TableRow(
                    children: [
                      _StatisticsCell(
                        child: Text(
                          l10n.ticketCheckDrawLabel,
                          style: theme.textTheme.labelMedium,
                        ),
                      ),
                      _StatisticsCell(
                        child: Text(
                          prizeTitle,
                          textAlign: TextAlign.end,
                          style: theme.textTheme.labelMedium,
                        ),
                      ),
                    ],
                  ),
                  for (final row in rows)
                    TableRow(
                      children: [
                        _StatisticsCell(child: Text(row.date)),
                        _StatisticsCell(
                          child: row.numbers.isEmpty
                              ? const Text('–', textAlign: TextAlign.end)
                              : Wrap(
                                  alignment: WrapAlignment.end,
                                  spacing: 6,
                                  runSpacing: 4,
                                  children: [
                                    for (final number in row.numbers)
                                      _DrawNumber(
                                        number: number,
                                        highlighted: highlightedNumbers
                                            .contains(number),
                                      ),
                                  ],
                                ),
                        ),
                      ],
                    ),
                ],
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _StatisticsFilters extends StatelessWidget {
  const _StatisticsFilters({
    required this.prizes,
    required this.selectedPrize,
    required this.selectedRange,
    required this.onPrizeChanged,
    required this.onRangeChanged,
  });

  final List<String> prizes;
  final String selectedPrize;
  final int selectedRange;
  final ValueChanged<String> onPrizeChanged;
  final ValueChanged<int> onRangeChanged;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final theme = Theme.of(context);
    final colors = theme.colorScheme;
    return PublishedDrawCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: 8,
            runSpacing: 6,
            children: [
              Text(
                l10n.resultStatsPrizeLabel,
                style: theme.textTheme.titleSmall,
              ),
              Semantics(
                label: l10n.resultStatsRangeLabel,
                child: SegmentedButton<int>(
                  key: const ValueKey('draw-statistics-range'),
                  segments: [
                    for (final count in const [5, 10])
                      ButtonSegment(
                        value: count,
                        label: Text(l10n.resultStatsDraws(count)),
                      ),
                  ],
                  selected: {selectedRange},
                  showSelectedIcon: false,
                  style: SegmentedButton.styleFrom(
                    padding: const EdgeInsets.symmetric(horizontal: 10),
                    selectedBackgroundColor: colors.primary,
                    selectedForegroundColor: colors.onPrimary,
                    visualDensity: VisualDensity.compact,
                    textStyle: theme.textTheme.labelMedium,
                  ),
                  onSelectionChanged: (values) => onRangeChanged(values.single),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          LayoutBuilder(
            builder: (context, constraints) => Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final prize in prizes)
                  SizedBox(
                    width: (constraints.maxWidth - 8) / 2,
                    child: Semantics(
                      selected: selectedPrize == prize,
                      child: OutlinedButton(
                        key: ValueKey('draw-statistics-prize-$prize'),
                        onPressed: () => onPrizeChanged(prize),
                        style: OutlinedButton.styleFrom(
                          minimumSize: const Size(0, 42),
                          padding: const EdgeInsets.symmetric(
                            horizontal: 6,
                            vertical: 8,
                          ),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(10),
                          ),
                          backgroundColor: selectedPrize == prize
                              ? colors.primaryContainer
                              : colors.surface,
                          foregroundColor: selectedPrize == prize
                              ? colors.primary
                              : colors.onSurfaceVariant,
                          side: BorderSide(
                            color: selectedPrize == prize
                                ? colors.primary
                                : colors.outlineVariant,
                          ),
                          textStyle: theme.textTheme.labelLarge?.copyWith(
                            fontWeight: selectedPrize == prize
                                ? FontWeight.w700
                                : FontWeight.w500,
                          ),
                        ),
                        child: Text(
                          l10n.resultRewardTitle(prize),
                          textAlign: TextAlign.center,
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _RepeatedNumbersCard extends StatelessWidget {
  const _RepeatedNumbersCard({
    required this.prizeTitle,
    required this.drawCount,
    required this.repeats,
    required this.hasNumbers,
  });

  final String prizeTitle;
  final int drawCount;
  final List<MapEntry<String, int>> repeats;
  final bool hasNumbers;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final theme = Theme.of(context);
    final primary = theme.colorScheme.primary;
    const muted = Color(0xFFDBE7FA);
    const gold = Color(0xFFF3CA78);
    return DecoratedBox(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [
            AppTheme.heroGradientStart(primary),
            AppTheme.heroGradientEnd(primary),
          ],
        ),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Semantics(
          liveRegion: true,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                l10n.resultStatsRepeatTitle,
                style: theme.textTheme.titleMedium?.copyWith(
                  color: Colors.white,
                ),
              ),
              const SizedBox(height: 3),
              Text(
                '$prizeTitle · ${l10n.resultStatsDraws(drawCount)}',
                style: theme.textTheme.bodySmall?.copyWith(color: muted),
              ),
              if (repeats.isEmpty) ...[
                const SizedBox(height: 14),
                Text(
                  hasNumbers
                      ? l10n.resultStatsNoRepeats
                      : l10n.resultStatsNoNumbers,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    color: Colors.white,
                  ),
                ),
              ],
              for (final repeat in repeats) ...[
                const SizedBox(height: 12),
                SizedBox(
                  width: double.infinity,
                  child: Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 12,
                    children: [
                      Text(
                        repeat.key,
                        style: theme.textTheme.titleLarge?.copyWith(
                          color: Colors.white,
                          fontWeight: FontWeight.w800,
                          fontFeatures: const [FontFeature.tabularFigures()],
                        ),
                      ),
                      Text(
                        l10n.resultStatsTimes(repeat.value),
                        style: theme.textTheme.labelLarge?.copyWith(
                          color: gold,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 5),
                ExcludeSemantics(
                  child: LinearProgressIndicator(
                    key: ValueKey('draw-statistics-frequency-${repeat.key}'),
                    value: repeat.value / drawCount,
                    borderRadius: BorderRadius.circular(8),
                    minHeight: 5,
                    color: gold,
                    backgroundColor: Colors.white24,
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _DrawNumber extends StatelessWidget {
  const _DrawNumber({required this.number, required this.highlighted});

  final String number;
  final bool highlighted;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: highlighted
            ? const Color(0xFFFFEBC7)
            : theme.colorScheme.surfaceContainerHigh,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
        child: Text(
          number,
          style: theme.textTheme.titleSmall?.copyWith(
            color: highlighted
                ? const Color(0xFF653E0C)
                : theme.colorScheme.onSurface,
            fontWeight: FontWeight.w700,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
      ),
    );
  }
}

class _StatisticsCell extends StatelessWidget {
  const _StatisticsCell({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 4),
      child: child,
    );
  }
}
