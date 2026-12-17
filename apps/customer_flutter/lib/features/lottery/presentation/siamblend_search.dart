part of 'lottery_screens.dart';

class _SiamblendSearch extends StatelessWidget {
  const _SiamblendSearch({
    required this.controllers,
    required this.title,
    required this.game,
    required this.searching,
    required this.onClear,
    required this.onSearch,
    required this.onBack,
    this.results,
    this.dock,
  });

  final List<TextEditingController> controllers;
  final String title;
  final Future<CurrentGame?> game;
  final bool searching;
  final VoidCallback onClear;
  final VoidCallback onSearch;
  final VoidCallback onBack;
  final Widget? results;
  final Widget? dock;

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    final wide = width >= 960;
    final l10n = context.l10n;
    final toolbar = Stack(
      alignment: Alignment.center,
      children: [
        Align(
          alignment: Alignment.centerLeft,
          child: IconButton(
            tooltip: l10n.commonBack,
            onPressed: onBack,
            color: Colors.white,
            alignment: Alignment.centerLeft,
            padding: EdgeInsets.zero,
            icon: const Icon(Icons.arrow_back_rounded, size: 24),
          ),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 46),
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              l10n.lotterySearchPageTitle,
              style: siamblendText(
                19,
                color: Colors.white,
                weight: FontWeight.w600,
              ),
            ),
          ),
        ),
      ],
    );
    final form = Padding(
      key: const ValueKey('buy-search-form-section'),
      padding: EdgeInsets.only(top: wide ? 33 : 15, bottom: wide ? 36 : 19),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      title,
                      style: siamblendText(
                        wide ? 27 : 23,
                        color: Colors.white,
                        weight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 4),
                    FutureBuilder<CurrentGame?>(
                      future: game,
                      builder: (context, snapshot) =>
                          SiamblendDrawDate(snapshot.data?.drawAt),
                    ),
                  ],
                ),
              ),
              TextButton(
                onPressed: searching ? null : onClear,
                style: TextButton.styleFrom(
                  foregroundColor: siamblendGold,
                  disabledForegroundColor: Colors.white54,
                  padding: const EdgeInsets.only(left: 6),
                  textStyle: siamblendText(wide ? 16 : 15),
                ),
                child: Text(l10n.lotteryClearButton),
              ),
            ],
          ),
          SizedBox(height: wide ? 22 : 15),
          LotteryDigitInputRow(
            controllers: controllers,
            onSubmitted: onSearch,
            style: LotteryDigitInputStyle(
              fillColor: Colors.white,
              filledDigitColor: const Color(0xfffff2d3),
              textColor: siamblendInk,
              hintColor: const Color(0xff91a1b8),
              emptyHint: '–',
              filledDigitBorder: const Color(0xfff7cd7d),
              focusedBorderColor: const Color(0xffeda12b),
              spacing: wide
                  ? 12
                  : width < 356
                  ? 6
                  : 9,
              minHeight: wide ? 63 : 52,
              borderRadius: 11,
              verticalPadding: wide ? 13 : 11,
              fontSize: wide ? 32 : 26,
              fontWeight: FontWeight.w600,
            ),
          ),
          SizedBox(height: wide ? 18 : 13),
          ListenableBuilder(
            listenable: Listenable.merge(controllers),
            builder: (context, _) {
              final count = controllers
                  .where((field) => field.text.isNotEmpty)
                  .length;
              return Semantics(
                value: l10n.lotteryFilledCount(count),
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(12),
                    gradient: const LinearGradient(
                      begin: Alignment.topCenter,
                      end: Alignment.bottomCenter,
                      colors: [Color(0xffffe6b3), Color(0xfff6c875)],
                    ),
                  ),
                  child: FilledButton.icon(
                    onPressed: searching ? null : onSearch,
                    icon: const Icon(Icons.search_rounded, size: 22),
                    label: Text(
                      searching
                          ? l10n.lotterySearchLoading
                          : l10n.lotterySearchButton,
                    ),
                    style: FilledButton.styleFrom(
                      minimumSize: Size(0, wide ? 54 : 46),
                      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      foregroundColor: const Color(0xff102e56),
                      backgroundColor: Colors.transparent,
                      disabledForegroundColor: siamblendMuted,
                      disabledBackgroundColor: Colors.white38,
                      textStyle: siamblendText(
                        wide ? 18 : 16,
                        weight: FontWeight.w600,
                      ),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                  ),
                ),
              );
            },
          ),
        ],
      ),
    );
    final catalog = Container(
      padding: wide
          ? const EdgeInsets.symmetric(horizontal: 22, vertical: 20)
          : const EdgeInsets.only(top: 12),
      decoration: wide
          ? BoxDecoration(
              color: siamblendSurface,
              borderRadius: BorderRadius.circular(20),
              boxShadow: const [siamblendShadow],
            )
          : null,
      child:
          results ??
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(Icons.info_outline, color: siamblendMuted, size: 16),
                const SizedBox(width: 8),
                Flexible(
                  child: Text(
                    l10n.lotterySearchHeroSubtitle,
                    style: siamblendText(
                      14,
                      weight: FontWeight.w400,
                      color: siamblendMuted,
                    ),
                  ),
                ),
              ],
            ),
          ),
    );
    return Column(
      children: [
        Expanded(
          child: SiamblendLayout(
            search: true,
            toolbar: toolbar,
            hero: form,
            side: catalog,
            bottomPadding: 28,
          ),
        ),
        if (dock != null) dock!,
      ],
    );
  }
}

class _SiamblendCatalogHeading extends StatelessWidget {
  const _SiamblendCatalogHeading({
    required this.title,
    required this.refreshLabel,
    required this.onRefresh,
  });
  final String title;
  final String refreshLabel;
  final VoidCallback? onRefresh;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final wide = MediaQuery.sizeOf(context).width >= 960;
    final filters = [
      (l10n.lotteryFilterAll, Icons.checklist_rounded),
      (l10n.lotteryFilterDiscount, Icons.keyboard_double_arrow_down),
      (l10n.lotteryFilterAccessibleStore, Icons.accessible_forward),
      (l10n.lotteryFilterAgencyStore, Icons.groups_2_outlined),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                title,
                style: siamblendText(wide ? 21 : 18, weight: FontWeight.w600),
              ),
            ),
            Flexible(
              fit: FlexFit.loose,
              child: Align(
                alignment: Alignment.centerRight,
                child: TextButton.icon(
                  onPressed: onRefresh,
                  icon: const Icon(Icons.refresh_rounded, size: 18),
                  label: Text(refreshLabel, textAlign: TextAlign.center),
                  style: TextButton.styleFrom(
                    foregroundColor: siamblendBlue,
                    padding: EdgeInsets.zero,
                    minimumSize: const Size(0, 44),
                    textStyle: siamblendText(wide ? 14 : 13),
                    tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  ),
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 8),
        LayoutBuilder(
          builder: (context, constraints) {
            final split =
                constraints.maxWidth < 320 ||
                MediaQuery.textScalerOf(context).scale(12) > 14 ||
                l10n.locale.languageCode != 'th';
            final icons = wide && constraints.maxWidth > 465;
            // Public stock search has no discount or seller-category filters.
            Widget pill(int index) {
              final selected = index == 0;
              final color = selected ? Colors.white : const Color(0xff748196);
              return Semantics(
                selected: selected,
                enabled: selected,
                button: true,
                child: Container(
                  constraints: BoxConstraints(minHeight: wide ? 38 : 34),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 3,
                    vertical: 3,
                  ),
                  decoration: BoxDecoration(
                    color: selected ? siamblendBlue : const Color(0xfff9fbff),
                    borderRadius: BorderRadius.circular(24),
                    border: Border.all(
                      color: selected ? siamblendBlue : const Color(0xffdde4ee),
                    ),
                  ),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      if (icons) ...[
                        Icon(filters[index].$2, color: color, size: 15),
                        const SizedBox(width: 3),
                      ],
                      Flexible(
                        child: Text(
                          filters[index].$1,
                          textAlign: TextAlign.center,
                          style: siamblendText(wide ? 13 : 12, color: color),
                        ),
                      ),
                    ],
                  ),
                ),
              );
            }

            if (split) {
              return Wrap(
                spacing: 6,
                runSpacing: 6,
                children: [
                  for (var index = 0; index < filters.length; index++)
                    SizedBox(
                      width: (constraints.maxWidth - 6) / 2,
                      child: pill(index),
                    ),
                ],
              );
            }
            return Row(
              children: [
                for (var index = 0; index < filters.length; index++) ...[
                  if (index != 0) const SizedBox(width: 6),
                  Expanded(flex: index < 2 ? 65 : 103, child: pill(index)),
                ],
              ],
            );
          },
        ),
      ],
    );
  }
}

class _SiamblendStockCard extends StatelessWidget {
  const _SiamblendStockCard({
    required this.item,
    required this.sellerName,
    required this.morePath,
    required this.reserved,
    required this.highlightDigits,
    required this.actionLabel,
    required this.onToggle,
  });
  final LotteryStockItem item;
  final String sellerName;
  final String morePath;
  final bool reserved;
  final List<String> highlightDigits;
  final String actionLabel;
  final VoidCallback? onToggle;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final width = MediaQuery.sizeOf(context).width;
    final compact = width < 356;
    return DecoratedBox(
      key: ValueKey('lottery-stock-row-${item.localStockItemId}'),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        boxShadow: const [siamblendShadow],
      ),
      child: Padding(
        padding: EdgeInsets.symmetric(
          horizontal: compact
              ? 11
              : width >= 960
              ? 18
              : 16,
          vertical: width >= 960 ? 17 : 15,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                const Expanded(
                  flex: 3,
                  child: LotteryProductBrandRow(compact: true),
                ),
                if (morePath.isNotEmpty)
                  Flexible(
                    flex: 2,
                    child: Align(
                      alignment: Alignment.centerRight,
                      child: TextButton(
                        onPressed: () => context.push(morePath),
                        style: TextButton.styleFrom(
                          padding: const EdgeInsets.only(left: 4),
                          minimumSize: const Size(0, 26),
                          foregroundColor: siamblendBlue,
                          textStyle: siamblendText(12),
                          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Flexible(
                              child: Text(
                                l10n.lotteryViewMore,
                                textAlign: TextAlign.end,
                              ),
                            ),
                            const Icon(Icons.chevron_right, size: 14),
                          ],
                        ),
                      ),
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 7),
            Row(
              children: [
                Expanded(
                  child: Align(
                    alignment: Alignment.centerLeft,
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 206),
                      child: _SiamblendTicketDigits(
                        number: item.number,
                        digits: highlightDigits,
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                SizedBox(
                  width: compact ? 70 : 76,
                  child: OutlinedButton(
                    onPressed: onToggle,
                    style: OutlinedButton.styleFrom(
                      padding: const EdgeInsets.symmetric(horizontal: 3),
                      minimumSize: const Size(0, 42),
                      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      foregroundColor: reserved ? Colors.white : siamblendBlue,
                      backgroundColor: reserved ? siamblendBlue : Colors.white,
                      textStyle: siamblendText(14),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(11),
                      ),
                      side: BorderSide(
                        color: onToggle == null
                            ? const Color(0xffcbd7e7)
                            : siamblendBlue,
                      ),
                    ),
                    child: Text(actionLabel, textAlign: TextAlign.center),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 9),
            Row(
              children: [
                if (sellerName.isNotEmpty) ...[
                  const Icon(
                    Icons.storefront_outlined,
                    size: 15,
                    color: siamblendMuted,
                  ),
                  const SizedBox(width: 5),
                  Expanded(
                    child: Text(
                      sellerName,
                      key: const ValueKey('lottery-stock-seller-row'),
                      overflow: TextOverflow.ellipsis,
                      maxLines: 1,
                      style: siamblendText(
                        13,
                        color: siamblendMuted,
                        weight: FontWeight.w400,
                      ),
                    ),
                  ),
                  const SizedBox(width: 6),
                ] else
                  const Spacer(),
                _LotteryStockPriceText(item: item),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _SiamblendTicketDigits extends StatelessWidget {
  const _SiamblendTicketDigits({required this.number, required this.digits});
  final String number;
  final List<String> digits;

  @override
  Widget build(BuildContext context) {
    final matches = <int>{
      for (var i = 0; i < number.length && i < digits.length; i++)
        if (digits[i] == number[i]) i + 1,
    };
    return Semantics(
      label: number.split('').join(' '),
      value: matches.isEmpty
          ? null
          : context.l10n.lotteryMatchPositions(matches.join(', ')),
      excludeSemantics: true,
      child: Row(
        children: [
          for (var i = 0; i < number.length; i++) ...[
            if (i > 0) const SizedBox(width: 3),
            Expanded(
              child: Container(
                key: ValueKey('ticket-digit-${i + 1}'),
                height: 42,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: const Color(0xfff2f6fd),
                  gradient: matches.contains(i + 1)
                      ? const LinearGradient(
                          colors: [Color(0xffffe7b3), Color(0xffffda8e)],
                          begin: Alignment.topCenter,
                          end: Alignment.bottomCenter,
                        )
                      : null,
                  borderRadius: BorderRadius.circular(7),
                ),
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    number[i],
                    style: siamblendText(
                      26,
                      weight: FontWeight.w600,
                      height: 1.14,
                    ),
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
