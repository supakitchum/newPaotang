import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/config/siamblend_play.dart';
import '../../../core/auth/auth_controller.dart';
import '../../../core/config/app_config.dart';
import '../../../core/i18n/app_locale.dart';
import '../../../core/i18n/customer_localizations.dart';
import '../../../core/navigation/customer_redirect.dart';
import '../../../core/utils/formatters.dart';
import '../../../shared/widgets/siamblend_layout.dart';
import '../../../shared/widgets/siamblend_shortcut_page.dart';
import '../../news/data/news_models.dart';
import '../../news/data/news_repository.dart';
import '../../news/presentation/news_link_target.dart';
import '../data/creator_repository.dart';

part 'creator_composer.dart';
part 'creator_cards.dart';

class CreatorsScreen extends ConsumerWidget {
  const CreatorsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final member = ref.watch(
      authControllerProvider.select(
        (auth) =>
            auth.isAuthenticated &&
            !auth.pinRequired &&
            !auth.pinSetupRequired &&
            !auth.isSecurityLocked,
      ),
    );
    return SiamblendShortcutPage(
      path: '/creators',
      title: l10n.customerRouteTitle('creators'),
      intro: l10n.creatorsIntro,
      mascot: 'creators',
      childScrolls: true,
      child: _Feed(key: ValueKey(member), member: member),
    );
  }
}

final _picks = numberMentionsProvider(NumberMentionSource.creator);

void _login(BuildContext context) {
  context.push(customerLoginRouteForRedirect('/creators'));
}

void _notify(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));
}

class _Feed extends ConsumerStatefulWidget {
  const _Feed({required this.member, super.key});
  final bool member;

  @override
  ConsumerState<_Feed> createState() => _FeedState();
}

class _FeedState extends ConsumerState<_Feed> {
  final _posts = <CreatorPost>[];
  final _following = <String, bool>{};
  final _pending = <String>{};
  var _filter = CreatorFilter.all;
  var _loading = false;
  var _error = false;
  int _generation = 0;
  String? _next;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load({bool reset = false, CreatorFilter? filter}) async {
    if (_loading && !reset) return;
    if (reset) {
      _generation++;
      _posts.clear();
      _next = null;
      _filter = filter ?? _filter;
    }
    final generation = _generation;
    setState(() {
      _loading = true;
      _error = false;
    });
    try {
      final page = await ref
          .read(creatorRepositoryProvider)
          .page(member: widget.member, filter: _filter, cursor: _next);
      if (!mounted || generation != _generation) return;
      final ids = _posts.map((item) => item.id).toSet();
      _posts.addAll(page.items.where((item) => ids.add(item.id)));
      _next = page.nextCursor;
    } catch (_) {
      if (!mounted || generation != _generation) return;
      _error = true;
    }
    setState(() => _loading = false);
  }

  Future<void> _refresh() {
    _following.clear();
    ref.invalidate(_picks);
    return _load(reset: true);
  }

  Future<void> _follow(CreatorPost post) async {
    if (!widget.member) return _login(context);
    final value = !(_following[post.author] ?? post.following);
    setState(() => _pending.add(post.author));
    try {
      await ref.read(creatorRepositoryProvider).follow(post.id, value);
      if (!mounted) return;
      _following[post.author] = value;
      if (_filter == CreatorFilter.following) {
        _load(reset: true);
      }
    } catch (_) {
      if (mounted) _notify(context, context.l10n.creatorsFailed);
    } finally {
      if (mounted) setState(() => _pending.remove(post.author));
    }
  }

  Future<void> _delete(CreatorPost post) async {
    final l10n = context.l10n;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l10n.creatorsConfirmRemove),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: Text(l10n.commonCancel),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: Text(l10n.creatorsRemove),
          ),
        ],
      ),
    );
    if (!mounted || confirmed != true) return;
    try {
      await ref.read(creatorRepositoryProvider).delete(post.id);
      if (mounted) {
        setState(() => _posts.removeWhere((item) => item.id == post.id));
      }
    } catch (_) {
      if (mounted) _notify(context, l10n.creatorsFailed);
    }
  }

  Future<void> _safety(CreatorPost post, String action) async {
    if (!widget.member) return _login(context);
    final l10n = context.l10n;
    final block = action == 'block';
    final title = block
        ? l10n.communityBlock
        : action == 'user'
        ? l10n.communityReportUser
        : l10n.communityReportPost;
    var reason = '';
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          scrollable: true,
          title: Text(title),
          content: block
              ? Text(l10n.communityBlockConfirm)
              : TextField(
                  minLines: 2,
                  maxLines: 5,
                  maxLength: 500,
                  decoration: InputDecoration(hintText: l10n.communityReason),
                  onChanged: (value) => update(() => reason = value.trim()),
                ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: Text(l10n.commonCancel),
            ),
            FilledButton(
              onPressed: block || reason.isNotEmpty
                  ? () => Navigator.pop(context, true)
                  : null,
              child: Text(title),
            ),
          ],
        ),
      ),
    );
    if (ok != true || !mounted) return;
    final repo = ref.read(creatorRepositoryProvider);
    try {
      if (block) {
        await repo.block(post.id);
        if (!mounted) return;
        await _load(reset: true);
      } else {
        await repo.report(post.id, action, reason);
      }
      if (mounted) {
        _notify(
          context,
          block ? l10n.communityBlocked : l10n.communityReported,
        );
      }
    } catch (_) {
      if (mounted) _notify(context, l10n.creatorsFailed);
    }
  }

  void _published(CreatorPost post) {
    _notify(
      context,
      post.pending
          ? context.l10n.communityPending
          : context.l10n.creatorsPosted,
    );
    if (_filter == CreatorFilter.following ||
        _filter == CreatorFilter.creators ||
        _loading ||
        _error) {
      _load(reset: true, filter: CreatorFilter.all);
    }
    setState(() => _posts.insert(0, post));
  }

  Widget _tabs() {
    final l10n = context.l10n;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                _filter == CreatorFilter.creators
                    ? l10n.creatorsArchive
                    : l10n.creatorsLatest,
                style: siamblendText(18, weight: FontWeight.w600),
              ),
            ),
            IconButton(
              onPressed: _refresh,
              tooltip: l10n.creatorsRefresh,
              icon: const Icon(Icons.refresh_rounded, size: 21),
            ),
          ],
        ),
        Wrap(
          spacing: 6,
          runSpacing: 4,
          children: [
            for (final filter in CreatorFilter.values)
              if (filter != CreatorFilter.creators)
                ChoiceChip(
                  showCheckmark: false,
                  selected: _filter == filter,
                  label: Text(switch (filter) {
                    CreatorFilter.all => l10n.creatorsAll,
                    CreatorFilter.members => l10n.creatorsMembers,
                    CreatorFilter.following => l10n.creatorsFollowing,
                    CreatorFilter.creators => l10n.creatorsArchive,
                  }),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 2,
                    vertical: 4,
                  ),
                  labelPadding: const EdgeInsets.symmetric(horizontal: 9),
                  labelStyle: siamblendText(
                    13,
                    color: _filter == filter ? Colors.white : siamblendBlue,
                  ),
                  selectedColor: siamblendBlue,
                  backgroundColor: Colors.white,
                  shape: const StadiumBorder(),
                  side: BorderSide.none,
                  onSelected: (_) {
                    if (filter == CreatorFilter.following && !widget.member) {
                      return _login(context);
                    }
                    if (filter != _filter) _load(reset: true, filter: filter);
                  },
                ),
          ],
        ),
      ],
    );
  }

  Widget _footer() {
    final l10n = context.l10n;
    if (_error) return _Retry(onRetry: _load);
    if (_loading || _next != null) {
      // The lazy list builds the footer only as it approaches the end, including on tall screens.
      if (!_loading) {
        final cursor = _next;
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted && !_loading && !_error && _next == cursor) _load();
        });
      }
      return const Center(child: CircularProgressIndicator.adaptive());
    }
    return Text(
      _posts.isNotEmpty
          ? l10n.commonAllLoaded
          : _filter == CreatorFilter.following
          ? l10n.creatorsFollowHint
          : l10n.creatorsEmpty,
      textAlign: TextAlign.center,
      style: siamblendText(14, color: siamblendMuted),
    );
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _refresh,
      child: ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.only(top: 18, bottom: 130),
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        itemCount: _posts.length + 4,
        itemBuilder: (context, i) {
          Widget child;
          if (i == 0) {
            child = _Recommendations(
              onArchive: () =>
                  _load(reset: true, filter: CreatorFilter.creators),
            );
          } else if (i == 1) {
            child = Offstage(
              offstage: _filter == CreatorFilter.creators,
              child: _Composer(member: widget.member, onPublished: _published),
            );
          } else if (i == 2) {
            child = _tabs();
          } else if (i == _posts.length + 3) {
            child = _footer();
          } else {
            final post = _posts[i - 3];
            child = _PostCard(
              key: ValueKey(post.id),
              post: post,
              following: _following[post.author] ?? post.following,
              onFollow: _pending.contains(post.author)
                  ? null
                  : () => _follow(post),
              onDelete: () => _delete(post),
              onSafety: (action) => _safety(post, action),
            );
          }
          return Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: child,
          );
        },
      ),
    );
  }
}

class _Retry extends StatelessWidget {
  const _Retry({required this.onRetry});
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Column(
      children: [
        Text(context.l10n.commonLoadFailed),
        TextButton.icon(
          onPressed: onRetry,
          icon: const Icon(Icons.refresh),
          label: Text(context.l10n.commonRetry),
        ),
      ],
    ),
  );
}
