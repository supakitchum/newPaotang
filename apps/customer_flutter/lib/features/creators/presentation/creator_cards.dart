part of 'creators_screen.dart';

class _Panel extends StatelessWidget {
  const _Panel({required this.child});
  final Widget child;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(
      color: Colors.white,
      borderRadius: BorderRadius.circular(18),
      boxShadow: const [siamblendShadow],
    ),
    child: Material(
      type: MaterialType.transparency,
      child: Padding(padding: const EdgeInsets.all(15), child: child),
    ),
  );
}

class _Recommendations extends ConsumerWidget {
  const _Recommendations({required this.onArchive});
  final VoidCallback onArchive;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final picks = ref.watch(_picks);
    return _Panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                l10n.creatorsPicks,
                style: siamblendText(17, weight: FontWeight.w600),
              ),
              TextButton.icon(
                icon: const Icon(Icons.history_rounded, size: 18),
                label: Text(l10n.creatorsArchive),
                style: TextButton.styleFrom(
                  padding: const EdgeInsets.symmetric(horizontal: 4),
                ),
                onPressed: onArchive,
              ),
            ],
          ),
          picks.when(
            loading: () => const LinearProgressIndicator(),
            error: (_, __) => _Retry(onRetry: () => ref.invalidate(_picks)),
            data: (items) {
              final names = <String>{};
              final visible = items
                  .where((item) {
                    final name = item.numberMention!.sourceName;
                    return names.add(name.isEmpty ? item.title : name);
                  })
                  .take(3)
                  .toList(growable: false);
              if (visible.isEmpty) {
                return Text(
                  l10n.creatorsNoPicks,
                  style: siamblendText(14, color: siamblendMuted),
                );
              }
              return Column(
                children: [
                  for (final item in visible) ...[
                    const Divider(height: 1, color: Color(0xffe4eaf3)),
                    _PickRow(item: item),
                  ],
                ],
              );
            },
          ),
        ],
      ),
    );
  }
}

class _PickRow extends StatelessWidget {
  const _PickRow({required this.item});
  final NewsItem item;

  @override
  Widget build(BuildContext context) {
    final mention = item.numberMention!;
    final path = newsInternalPath(item);
    final date = formatBangkokLocalizedShortDate(
      item.publishedAt,
      localeTag(context.l10n.locale),
    );
    final author = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          mention.sourceName.isEmpty ? item.title : mention.sourceName,
          style: siamblendText(15, color: siamblendBlue),
        ),
        if (item.publishedAt != null)
          Text(
            date,
            style: siamblendText(
              12,
              color: siamblendMuted,
              weight: FontWeight.w400,
            ),
          ),
      ],
    );
    final numbers = _Numbers(numbers: mention.numbers);
    return InkWell(
      onTap: path == null ? null : () => context.push(path),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 10),
        child: Row(
          children: [
            Expanded(
              child: LayoutBuilder(
                builder: (context, constraints) =>
                    constraints.maxWidth < 265 ||
                        mention.numbers.join().length > 6 ||
                        MediaQuery.textScalerOf(context).scale(15) > 18
                    ? Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [author, const SizedBox(height: 6), numbers],
                      )
                    : Row(
                        children: [
                          Expanded(child: author),
                          const SizedBox(width: 6),
                          Flexible(child: numbers),
                        ],
                      ),
              ),
            ),
            if (path != null)
              const Icon(
                Icons.chevron_right_rounded,
                color: siamblendMuted,
                size: 20,
              ),
          ],
        ),
      ),
    );
  }
}

class _Numbers extends StatelessWidget {
  const _Numbers({required this.numbers});
  final List<String> numbers;
  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 6,
    runSpacing: 6,
    children: [
      for (final number in numbers)
        DecoratedBox(
          decoration: BoxDecoration(
            color: const Color(0xfffff5de),
            border: Border.all(color: siamblendGold),
            borderRadius: BorderRadius.circular(10),
          ),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 5),
            child: Text(
              number,
              style: siamblendText(20, weight: FontWeight.w600),
            ),
          ),
        ),
    ],
  );
}

class _PostCard extends StatelessWidget {
  const _PostCard({
    required this.post,
    required this.onFollow,
    required this.following,
    required this.onDelete,
    required this.onSafety,
    super.key,
  });
  final CreatorPost post;
  final VoidCallback? onFollow;
  final bool following;
  final VoidCallback onDelete;
  final ValueChanged<String> onSafety;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final author = post.official
        ? post.author
        : '${l10n.creatorsMember} #${post.author}';
    final date = formatBangkokLocalizedDateTime(
      post.publishedAt,
      localeTag(l10n.locale),
    );
    return _Panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              CircleAvatar(
                radius: 20,
                backgroundColor: post.official
                    ? siamblendGold
                    : const Color(0xffe4edfc),
                foregroundColor: siamblendBlue,
                child: Icon(
                  post.official
                      ? Icons.auto_awesome_rounded
                      : Icons.person_outline_rounded,
                  size: 22,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      author,
                      style: siamblendText(15, weight: FontWeight.w600),
                    ),
                    Text(
                      [
                        if (post.official) l10n.creatorsCreator,
                        if (post.publishedAt != null) date,
                      ].join(' · '),
                      style: siamblendText(
                        12,
                        color: siamblendMuted,
                        weight: FontWeight.w400,
                      ),
                    ),
                  ],
                ),
              ),
              if (post.official && post.canFollow)
                ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 110),
                  child: TextButton(
                    onPressed: onFollow,
                    child: Text(
                      following
                          ? l10n.creatorsFollowed
                          : '+ ${l10n.creatorsFollow}',
                      style: siamblendText(13, color: siamblendBlue),
                    ),
                  ),
                ),
              if (!post.official && !post.mine)
                PopupMenuButton<String>(
                  tooltip: l10n.communityOptions,
                  onSelected: onSafety,
                  itemBuilder: (_) => [
                    PopupMenuItem(
                      value: 'post',
                      child: Text(l10n.communityReportPost),
                    ),
                    PopupMenuItem(
                      value: 'user',
                      child: Text(l10n.communityReportUser),
                    ),
                    PopupMenuItem(
                      value: 'block',
                      child: Text(l10n.communityBlock),
                    ),
                  ],
                ),
              if (post.mine)
                IconButton(
                  onPressed: onDelete,
                  tooltip: l10n.creatorsRemove,
                  icon: const Icon(
                    Icons.delete_outline_rounded,
                    size: 20,
                    color: siamblendMuted,
                  ),
                ),
            ],
          ),
          if (post.pending) Text(l10n.communityPendingLabel),
          if (post.body.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text(
              post.body,
              style: siamblendText(15, weight: FontWeight.w400, height: 1.5),
            ),
          ],
          if (post.official && post.numbers.isNotEmpty) ...[
            const SizedBox(height: 10),
            _Numbers(numbers: post.numbers),
          ],
          if (post.images.isNotEmpty) ...[
            const SizedBox(height: 12),
            _Gallery(images: post.images),
          ],
          if (post.official && post.slug.isNotEmpty)
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton.icon(
                onPressed: () =>
                    context.push('/news/${Uri.encodeComponent(post.slug)}'),
                icon: const Icon(Icons.chevron_right_rounded),
                iconAlignment: IconAlignment.end,
                label: Text(l10n.creatorsRead),
              ),
            ),
        ],
      ),
    );
  }
}

class _Gallery extends StatelessWidget {
  const _Gallery({required this.images});
  final List<String> images;

  void _show(BuildContext context, int index) {
    showDialog<void>(
      context: context,
      builder: (context) => Dialog.fullscreen(
        backgroundColor: Colors.black,
        child: SafeArea(
          child: Stack(
            fit: StackFit.expand,
            children: [
              InteractiveViewer(
                maxScale: 5,
                child: _image(images[index], BoxFit.contain),
              ),
              Align(
                alignment: Alignment.topRight,
                child: CloseButton(color: Colors.white),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _image(String url, BoxFit fit) => Consumer(
    builder: (context, ref, _) {
      final host =
          Uri.tryParse(url)?.path.startsWith('/api/v1/public/creator-posts/') ==
              true
          ? ref.watch(appConfigProvider).normalizedTenantHost
          : '';
      return Image.network(
        url,
        fit: fit,
        headers: {
          if (host.isNotEmpty) 'X-Tenant-Host': host,
          if (SiamblendPlay.active &&
              Uri.parse(url).path.startsWith('/api/v1/public/creator-posts/'))
            SiamblendPlay.header: SiamblendPlay.channel,
        },
        errorBuilder: (_, __, ___) => const Center(
          child: Icon(Icons.broken_image_outlined, color: siamblendMuted),
        ),
      );
    },
  );

  @override
  Widget build(BuildContext context) {
    final count = images.length;
    Widget tile(int index) => Expanded(
      child: Padding(
        padding: const EdgeInsets.all(1.5),
        child: Semantics(
          label: '${context.l10n.creatorsViewPhoto} ${index + 1}',
          button: true,
          child: GestureDetector(
            onTap: () => _show(context, index),
            child: _image(images[index], BoxFit.cover),
          ),
        ),
      ),
    );
    final left = (count / 2).floor();
    return ClipRRect(
      borderRadius: BorderRadius.circular(12),
      child: ColoredBox(
        color: siamblendSurface,
        child: AspectRatio(
          aspectRatio: count == 1
              ? 1.6
              : count == 2
              ? 1.8
              : 1.15,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (left > 0)
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [for (int i = 0; i < left; i++) tile(i)],
                  ),
                ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (int i = left; i < count; i++) tile(i)],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
