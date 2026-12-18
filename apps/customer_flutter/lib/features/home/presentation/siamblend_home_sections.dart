part of 'home_screen.dart';

const _homeNewsMobileMaxWidth = 145.0;
const _homeNewsCoverRatio = 3 / 2;
const _homeNewsTitleLineHeight = 1.22;
const _homeNewsDateLineHeight = 1.18;
const _homeNewsTitleLines = 2;
const _homeNewsRailPadding = EdgeInsets.only(bottom: 6);

class _SiamblendHomeShortcuts extends StatelessWidget {
  const _SiamblendHomeShortcuts({
    required this.bootstrap,
    required this.isDrawLive,
    required this.selling,
  });

  static const _menus = [
    (id: 'creators', path: '/creators'),
    (id: 'dreams', path: '/dreams'),
    (id: 'numbers', path: '/lucky-numbers'),
    (id: 'history', path: '/result/statistics'),
    (id: 'results', path: '/result/check'),
    (id: 'live', path: '/waiting-result?view=live'),
  ];

  final MobileBootstrap? bootstrap;
  final bool isDrawLive;

  final bool selling;

  @override
  Widget build(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width >= 960;
    final heading = Text(
      context.l10n.homeShortcuts,
      style: siamblendText(wide ? 22 : 18, weight: FontWeight.w600),
    );
    final screenWidth = MediaQuery.sizeOf(context).width;
    final imageSize = wide
        ? (selling ? 112.0 : 104.0)
        : screenWidth >= 680
        ? 92.0
        : selling && screenWidth < 380
        ? 73.0
        : selling
        ? 76.0
        : 80.0;
    final grid = Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(18),
      child: Padding(
        padding: wide
            ? const EdgeInsets.all(16)
            : const EdgeInsets.symmetric(horizontal: 6, vertical: 10),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (var start = 0; start < _menus.length; start += 3) ...[
              if (start > 0) SizedBox(height: wide ? 16 : 9),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  for (final menu in _menus.skip(start).take(3))
                    Expanded(
                      child: _SiamblendShortcutTile(
                        id: SiamblendPlay.active && menu.id == 'live'
                            ? 'news'
                            : menu.id,
                        imageSize: imageSize,
                        onTap: _action(
                          context,
                          SiamblendPlay.active && menu.id == 'live'
                              ? '/news'
                              : menu.path,
                        ),
                        isLive: menu.id == 'live' && isDrawLive,
                      ),
                    ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
    return Column(
      key: const ValueKey('siamblend-home-shortcuts'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SizedBox(height: wide ? 24 : 18),
        heading,
        SizedBox(height: wide ? 12 : 8),
        DecoratedBox(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            boxShadow: const [siamblendShadow],
          ),
          child: grid,
        ),
      ],
    );
  }

  VoidCallback? _action(BuildContext context, String path) {
    if (!mobileCustomerRouteAllowed(bootstrap, path)) return null;
    return () => context.push(path);
  }
}

class _SiamblendShortcutTile extends StatelessWidget {
  const _SiamblendShortcutTile({
    required this.id,
    required this.imageSize,
    required this.onTap,
    required this.isLive,
  });

  final String id;
  final double imageSize;
  final VoidCallback? onTap;
  final bool isLive;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 2.5),
      child: InkWell(
        key: ValueKey('siamblend-shortcut-$id'),
        borderRadius: BorderRadius.circular(8),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 2),
          child: Column(
            children: [
              SizedBox(
                width: imageSize,
                child: AspectRatio(
                  aspectRatio: 1,
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(17),
                    child: Stack(
                      fit: StackFit.expand,
                      children: [
                        if (id == 'news')
                          const ColoredBox(
                            color: siamblendBlue,
                            child: Icon(
                              Icons.newspaper_rounded,
                              color: siamblendGold,
                              size: 42,
                            ),
                          )
                        else
                          Image.asset(
                            'assets/images/home/siamblend/$id.webp',
                            fit: BoxFit.cover,
                            excludeFromSemantics: true,
                          ),
                        if (isLive)
                          const PositionedDirectional(
                            top: 4,
                            end: 4,
                            child: SizedBox(
                              width: 38,
                              child: FittedBox(
                                child: DrawLiveBadge(
                                  key: ValueKey('home-draw-live-badge'),
                                ),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 6),
              Text(
                id == 'news'
                    ? context.l10n.profileNewsAll
                    : context.l10n.homeShortcutLabel(id),
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: siamblendInk,
                  fontSize: imageSize > 100 ? 15 : 13,
                  fontWeight: FontWeight.w500,
                  height: 1.25,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _NewsCardStyle {
  const _NewsCardStyle(this.wide);
  final bool wide;

  double get gap => wide ? 14 : 8;
  double get titleSize => wide ? 16 : 13;
  double get dateSize => wide ? 13 : 11;
  EdgeInsets get padding => wide
      ? const EdgeInsets.symmetric(horizontal: 12, vertical: 8)
      : const EdgeInsets.symmetric(horizontal: 8, vertical: 4);
  double width(double available) => wide
      ? (available - gap * 3) / 4
      : (available * .42).clamp(112.0, _homeNewsMobileMaxWidth);
}

class _SiamblendHomeNews extends StatefulWidget {
  const _SiamblendHomeNews({required this.value});

  final AsyncValue<List<NewsItem>> value;

  @override
  State<_SiamblendHomeNews> createState() => _SiamblendHomeNewsState();
}

class _SiamblendHomeNewsState extends State<_SiamblendHomeNews> {
  final _controller = ScrollController();
  bool _hasPrevious = false;
  bool _hasNext = false;
  String _noticeMessage = '';

  @override
  void initState() {
    super.initState();
    _controller.addListener(_updateArrows);
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _updateArrows() {
    if (!_controller.hasClients || !_controller.position.hasContentDimensions) {
      return;
    }
    final position = _controller.position;
    final previous = position.extentBefore > 1;
    final next = position.extentAfter > 1;
    if (previous == _hasPrevious && next == _hasNext) return;
    setState(() {
      _hasPrevious = previous;
      _hasNext = next;
    });
  }

  void _move(double distance) {
    if (!_controller.hasClients) return;
    final position = _controller.position;
    _controller.animateTo(
      (position.pixels + distance).clamp(0.0, position.maxScrollExtent),
      duration: const Duration(milliseconds: 240),
      curve: Curves.easeOutCubic,
    );
  }

  @override
  Widget build(BuildContext context) {
    final items = widget.value.valueOrNull ?? const <NewsItem>[];
    if (items.isEmpty) return const SizedBox.shrink();
    final l10n = context.l10n;
    final wide = MediaQuery.sizeOf(context).width >= 960;
    final scaler = MediaQuery.textScalerOf(context);
    final style = _NewsCardStyle(wide);
    return Padding(
      padding: EdgeInsets.only(top: wide ? 24 : 16),
      child: LayoutBuilder(
        builder: (context, constraints) {
          final width = style.width(constraints.maxWidth);
          final step = width + style.gap;
          final dateHeight =
              (scaler.scale(style.dateSize) * _homeNewsDateLineHeight)
                  .ceilToDouble();
          final lineHeight =
              (scaler.scale(style.titleSize) * _homeNewsTitleLineHeight)
                  .ceilToDouble();
          final height =
              width / _homeNewsCoverRatio +
              dateHeight +
              lineHeight * _homeNewsTitleLines +
              style.padding.vertical +
              _homeNewsRailPadding.vertical;
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(
                    l10n.homeLotteryNews,
                    style: siamblendText(
                      wide ? 22 : 18,
                      weight: FontWeight.w600,
                    ),
                  ),
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const _SiamblendViewAll(path: '/news'),
                      if (items.length * step - style.gap >
                          constraints.maxWidth) ...[
                        const SizedBox(width: 8),
                        _SiamblendNewsArrow(
                          tooltip: l10n.homePreviousNews,
                          icon: Icons.chevron_left_rounded,
                          onPressed: _hasPrevious ? () => _move(-step) : null,
                        ),
                        const SizedBox(width: 6),
                        _SiamblendNewsArrow(
                          tooltip: l10n.homeNextNews,
                          icon: Icons.chevron_right_rounded,
                          onPressed: _hasNext ? () => _move(step) : null,
                        ),
                      ],
                    ],
                  ),
                ],
              ),
              if (_noticeMessage.isNotEmpty)
                NewsInlineNotice(message: _noticeMessage),
              const SizedBox(height: 8),
              SizedBox(
                height: height,
                child: NotificationListener<ScrollMetricsNotification>(
                  onNotification: (_) {
                    _updateArrows();
                    return false;
                  },
                  child: ListView.separated(
                    key: const ValueKey('siamblend-home-news-rail'),
                    controller: _controller,
                    primary: false,
                    scrollDirection: Axis.horizontal,
                    padding: _homeNewsRailPadding,
                    itemCount: items.length,
                    separatorBuilder: (_, __) => SizedBox(width: style.gap),
                    itemBuilder: (context, index) => SizedBox(
                      width: width,
                      child: _HomeNewsSlide(
                        item: items[index],
                        compact: true,
                        onOpenFailed: () {
                          if (mounted) {
                            setState(
                              () => _noticeMessage = l10n.newsOpenFailed,
                            );
                          }
                        },
                      ),
                    ),
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _SiamblendNewsArrow extends StatelessWidget {
  const _SiamblendNewsArrow({
    required this.tooltip,
    required this.icon,
    required this.onPressed,
  });

  final String tooltip;
  final IconData icon;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    return IconButton.outlined(
      tooltip: tooltip,
      onPressed: onPressed,
      icon: Icon(icon),
      style: IconButton.styleFrom(
        fixedSize: const Size.square(44),
        padding: EdgeInsets.zero,
        foregroundColor: siamblendBlue,
        backgroundColor: Colors.white,
        side: const BorderSide(color: Color(0xffdce7f5)),
      ),
    );
  }
}

class _SiamblendHomeNewsCard extends StatelessWidget {
  const _SiamblendHomeNewsCard({
    required this.item,
    required this.title,
    required this.media,
  });

  final NewsItem item;
  final String title;
  final Widget media;

  @override
  Widget build(BuildContext context) {
    final style = _NewsCardStyle(MediaQuery.sizeOf(context).width >= 960);
    final date = formatBangkokLocalizedShortDate(
      item.publishedAt,
      localeTag(context.l10n.locale),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AspectRatio(aspectRatio: _homeNewsCoverRatio, child: media),
        Padding(
          padding: style.padding,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (date != '-')
                Text(
                  date,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: siamblendText(
                    style.dateSize,
                    color: siamblendMuted,
                    weight: FontWeight.w400,
                    height: _homeNewsDateLineHeight,
                  ),
                ),
              Text(
                title,
                maxLines: _homeNewsTitleLines,
                overflow: TextOverflow.ellipsis,
                style: siamblendText(
                  style.titleSize,
                  weight: FontWeight.w600,
                  height: _homeNewsTitleLineHeight,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
