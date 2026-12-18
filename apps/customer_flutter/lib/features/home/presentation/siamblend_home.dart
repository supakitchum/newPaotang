part of 'home_screen.dart';

class _SiamblendHome extends ConsumerWidget {
  const _SiamblendHome({
    required this.settings,
    required this.result,
    required this.selling,
    required this.guest,
    required this.showCartDock,
    required this.isDrawLive,
    required this.news,
    required this.activities,
    this.saleNotice,
  });

  final AsyncValue<MobileBootstrap> settings;
  final AsyncValue<RewardResultBundle> result;
  final bool selling;
  final bool guest;
  final bool showCartDock;
  final bool isDrawLive;
  final AsyncValue<List<NewsItem>> news;
  final AsyncValue<List<ActivityItem>> activities;
  final Widget? saleNotice;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final wide = MediaQuery.sizeOf(context).width >= 960;
    final bootstrap = settings.valueOrNull;
    final bundle = result.valueOrNull;
    final selected = bundle == null ? null : _homeResultForDisplay(bundle);
    final l10n = context.l10n;
    final heading = _SiamblendResultHeading(result: selected, compact: selling);
    final failed = settings.hasError || result.hasError;
    final loading = !settings.hasValue || !result.hasValue;
    return SiamblendLayout(
      toolbar: const _HomeNavbarContent(),
      bottomPadding: showCartDock ? 232 : 104,
      selling: selling,
      hero: selling
          ? _SiamblendSearchEntry(
              drawAt: bundle?.currentGame?.drawAt,
              notice: saleNotice,
            )
          : heading,
      belowHero: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (selling) heading,
          if (failed || loading || selected == null)
            Card(
              color: Colors.white,
              margin: EdgeInsets.zero,
              child: Padding(
                padding: const EdgeInsets.all(22),
                child: Center(
                  child: failed
                      ? TextButton.icon(
                          onPressed: () {
                            if (settings.hasError) {
                              ref.invalidate(mobileBootstrapProvider);
                            }
                            if (result.hasError) {
                              ref.invalidate(currentResultProvider);
                            }
                          },
                          icon: const Icon(Icons.refresh),
                          label: Text(l10n.commonRetry),
                        )
                      : Text(
                          loading
                              ? l10n.resultLoading
                              : l10n.waitingResultPending,
                        ),
                ),
              ),
            )
          else
            ResultSummaryCard(
              key: const ValueKey('home-result-section'),
              result: selected,
              variant: selling
                  ? ResultSummaryCardVariant.siamblendCompact
                  : ResultSummaryCardVariant.siamblendFeatured,
            ),
          if (SiamblendPlay.active)
            ResultSourceNotice(draws: [if (selected != null) selected]),
          if (guest) ...[
            SizedBox(height: wide ? (selling ? 16 : 20) : 13),
            _SiamblendGuestActions(tall: wide && !selling),
          ],
        ],
      ),
      side: _SiamblendHomeShortcuts(
        bootstrap: bootstrap,
        isDrawLive: isDrawLive,
        selling: selling,
      ),
      footer: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (mobileCustomerRouteAllowed(bootstrap, '/news'))
            _SiamblendHomeNews(value: news),
          if (activities.valueOrNull?.isNotEmpty == true &&
              mobileCustomerRouteAllowed(bootstrap, '/activities'))
            Padding(
              padding: const EdgeInsets.only(top: 18),
              child: _ActivitiesRail(value: activities),
            ),
        ],
      ),
    );
  }
}

class _SiamblendSearchEntry extends StatelessWidget {
  const _SiamblendSearchEntry({required this.drawAt, this.notice});
  final Object? drawAt;
  final Widget? notice;

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    final wide = width >= 960;
    final l10n = context.l10n;
    final badge = Container(
      decoration: BoxDecoration(
        color: const Color(0x16ffdf99),
        border: Border.all(color: const Color(0x55ffdf99)),
        borderRadius: BorderRadius.circular(24),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.circle, color: siamblendGold, size: 6),
          const SizedBox(width: 6),
          Flexible(
            child: Text(
              l10n.homeSaleLabel,
              style: siamblendText(wide ? 15 : 13, color: siamblendGold),
            ),
          ),
        ],
      ),
    );
    final label = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Icon(
              Icons.search_rounded,
              size: wide ? 30 : 24,
              color: siamblendGold,
            ),
            const SizedBox(width: 6),
            Flexible(
              child: Text(
                l10n.lotterySearchHeroTitle,
                style: siamblendText(
                  wide ? 28 : 23,
                  color: Colors.white,
                  weight: FontWeight.w600,
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 4),
        SiamblendDrawDate(drawAt),
      ],
    );
    final stacked =
        MediaQuery.textScalerOf(context).scale(14) > 18 ||
        (width < 375 && l10n.locale.languageCode != 'th');
    return Padding(
      padding: EdgeInsets.only(top: wide ? 20 : 14, bottom: wide ? 20 : 17),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (stacked) ...[
            label,
            const SizedBox(height: 6),
            Align(alignment: Alignment.centerLeft, child: badge),
          ] else
            Row(
              children: [
                Expanded(child: label),
                const SizedBox(width: 6),
                badge,
              ],
            ),
          SizedBox(height: wide ? 18 : 14),
          Semantics(
            label: l10n.cartFindTickets,
            button: true,
            child: Material(
              type: MaterialType.transparency,
              child: InkWell(
                key: const ValueKey('home-lottery-search-button'),
                onTap: () => context.push(lotterySearchPath()),
                borderRadius: BorderRadius.circular(11),
                focusColor: siamblendGold,
                child: Row(
                  children: [
                    for (var i = 0; i < 6; i++) ...[
                      if (i > 0)
                        SizedBox(
                          width: width < 356
                              ? 6
                              : wide
                              ? 13
                              : 9,
                        ),
                      Expanded(
                        child: Ink(
                          key: ValueKey(
                            'home-lottery-search-placeholder-${i + 1}',
                          ),
                          height: wide ? 58 : 50,
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(11),
                            gradient: const LinearGradient(
                              begin: Alignment.topCenter,
                              end: Alignment.bottomCenter,
                              colors: [
                                Colors.white,
                                Colors.white,
                                Color(0xfff0f5fc),
                              ],
                            ),
                          ),
                          child: Center(
                            child: Container(
                              width: 15,
                              height: 3,
                              decoration: BoxDecoration(
                                color: const Color(0xff91a1b8),
                                borderRadius: BorderRadius.circular(3),
                              ),
                            ),
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
          ),
          if (notice != null) ...[const SizedBox(height: 12), notice!],
        ],
      ),
    );
  }
}

class _SiamblendResultHeading extends StatelessWidget {
  const _SiamblendResultHeading({required this.result, required this.compact});
  final RewardResultGame? result;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width >= 960;
    final l10n = context.l10n;
    final date = formatBangkokLocalizedShortDate(
      result?.drawAt,
      localeTag(l10n.locale),
    );
    final time = _homeBangkokDateTime(result?.drawAt);
    final title = date == '-'
        ? (result?.name ?? '')
        : l10n.resultDrawDate(date);
    final dateLabel = Text(
      compact || time == null
          ? title
          : '$title  ·  ${l10n.resultDrawTime(_homeSaleCloseTime(time))}',
      style: siamblendText(
        wide ? 15 : 13,
        color: compact ? siamblendMuted : const Color(0xffdaeaff),
        weight: FontWeight.w400,
      ),
    );
    return Padding(
      padding: EdgeInsets.only(
        top: wide ? 20 : 16,
        bottom: compact ? (wide ? 13 : 10) : (wide ? 20 : 15),
      ),
      child: Row(
        children: [
          Expanded(
            child: compact
                ? Wrap(
                    spacing: 8,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        l10n.homeLatestResults,
                        style: siamblendText(
                          wide ? 22 : 18,
                          weight: FontWeight.w600,
                        ),
                      ),
                      if (title.isNotEmpty) dateLabel,
                    ],
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: Text(
                              l10n.resultTitle,
                              style: siamblendText(
                                wide ? 28 : 22,
                                color: Colors.white,
                                weight: FontWeight.w600,
                              ),
                            ),
                          ),
                          if (!SiamblendPlay.active)
                            IconButton(
                              onPressed: () => context.push('/term-reward'),
                              icon: const Icon(Icons.info_outline, size: 16),
                              tooltip: l10n.contentRewardTermsTitle,
                              color: const Color(0xffc1d4eb),
                              padding: EdgeInsets.zero,
                              constraints: const BoxConstraints(
                                minWidth: 34,
                                minHeight: 34,
                              ),
                              visualDensity: VisualDensity.compact,
                            ),
                        ],
                      ),
                      if (title.isNotEmpty) ...[
                        const SizedBox(height: 3),
                        dateLabel,
                      ],
                    ],
                  ),
          ),
          _SiamblendViewAll(path: '/result', gold: !compact),
        ],
      ),
    );
  }
}

class _SiamblendViewAll extends StatelessWidget {
  const _SiamblendViewAll({required this.path, this.gold = false});
  final String path;
  final bool gold;
  @override
  Widget build(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width >= 960;
    return TextButton(
      onPressed: () => context.push(path),
      style: TextButton.styleFrom(
        padding: const EdgeInsets.only(left: 4),
        minimumSize: Size(48, wide ? 34 : 32),
        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
        foregroundColor: gold ? siamblendGold : siamblendBlue,
        textStyle: TextStyle(
          fontFamily: 'Kanit',
          fontSize: wide ? 15 : 13,
          fontWeight: FontWeight.w500,
        ),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(context.l10n.commonViewAll),
          const Icon(Icons.chevron_right, size: 16),
        ],
      ),
    );
  }
}

class _SiamblendGuestActions extends StatelessWidget {
  const _SiamblendGuestActions({required this.tall});
  final bool tall;
  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final shape = RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(12),
    );
    final size = Size(0, tall ? 48 : 44);
    return Row(
      children: [
        Expanded(
          child: FilledButton.icon(
            onPressed: () => context.push('/login'),
            style: FilledButton.styleFrom(
              shape: shape,
              minimumSize: size,
              backgroundColor: siamblendBlue,
              foregroundColor: Colors.white,
              padding: const EdgeInsets.symmetric(horizontal: 6),
              textStyle: siamblendText(15),
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
            ),
            icon: const Icon(Icons.person_outline, size: 18),
            label: Text(l10n.loginTitle, textAlign: TextAlign.center),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: OutlinedButton(
            onPressed: () => context.push('/register'),
            style: OutlinedButton.styleFrom(
              shape: shape,
              minimumSize: size,
              backgroundColor: Colors.white,
              foregroundColor: siamblendInk,
              side: const BorderSide(color: Color(0xffcddbeb)),
              padding: const EdgeInsets.symmetric(horizontal: 6),
              textStyle: siamblendText(15),
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
            ),
            child: Text(l10n.registerTitle, textAlign: TextAlign.center),
          ),
        ),
      ],
    );
  }
}
