import 'package:flutter/material.dart';

import '../../../core/i18n/customer_localizations.dart';
import '../../../shared/widgets/siamblend_layout.dart';
import '../../../shared/widgets/siamblend_shortcut_page.dart';
import '../data/dream_catalog.dart';
import '../data/dream_dictionary.dart';

final _dictionary = DreamDictionary(dreamCatalog);
final _examples = dreamCatalog.take(3).toList(growable: false);

String _title(BuildContext context, DreamEntry entry) =>
    context.l10n.locale.languageCode == 'en' ? entry.englishTitle : entry.title;

class DreamsScreen extends StatefulWidget {
  const DreamsScreen({super.key});

  @override
  State<DreamsScreen> createState() => _DreamsScreenState();
}

class _DreamsScreenState extends State<DreamsScreen> {
  final _controller = TextEditingController();
  List<DreamEntry> _matches = _dictionary.search(_examples.first.title);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _search(String value) {
    setState(() {
      _matches = _dictionary.search(
        value.trim().isEmpty ? _examples.first.title : value,
      );
    });
  }

  void _submit() {
    FocusScope.of(context).unfocus();
    _search(_controller.text);
  }

  void _select(DreamEntry entry) {
    FocusScope.of(context).unfocus();
    _controller.text = _title(context, entry);
    _search(_controller.text);
  }

  Future<void> _browse() async {
    FocusScope.of(context).unfocus();
    final selected = await showModalBottomSheet<DreamEntry>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      backgroundColor: Colors.white,
      builder: (_) => const _DreamBrowser(),
    );
    if (mounted && selected != null) _select(selected);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final selected = _matches.firstOrNull;
    return SiamblendShortcutPage(
      path: '/dreams',
      title: l10n.customerRouteTitle('dreams'),
      intro: l10n.dreamIntro,
      mascot: 'dreams',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  l10n.dreamSearch,
                  style: siamblendText(17, weight: FontWeight.w600),
                ),
              ),
              Expanded(
                child: Align(
                  alignment: AlignmentDirectional.centerEnd,
                  child: TextButton.icon(
                    key: const ValueKey('dream-browse'),
                    onPressed: _browse,
                    icon: const Icon(Icons.menu_book_rounded, size: 18),
                    label: Text(l10n.dreamBrowse),
                    style: TextButton.styleFrom(
                      foregroundColor: siamblendBlue,
                      padding: const EdgeInsets.symmetric(horizontal: 4),
                    ),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              Expanded(
                child: TextField(
                  key: const ValueKey('dream-query'),
                  controller: _controller,
                  textInputAction: TextInputAction.search,
                  onChanged: _search,
                  onSubmitted: (_) => _submit(),
                  autocorrect: false,
                  enableSuggestions: false,
                  maxLength: 200,
                  style: siamblendText(16, weight: FontWeight.w400),
                  decoration: InputDecoration(
                    counterText: '',
                    hintText: l10n.dreamHint,
                    hintStyle: siamblendText(
                      14,
                      weight: FontWeight.w400,
                      color: siamblendMuted,
                    ),
                    filled: true,
                    fillColor: Colors.white,
                    contentPadding: const EdgeInsets.symmetric(
                      horizontal: 14,
                      vertical: 14,
                    ),
                    enabledBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(14),
                      borderSide: const BorderSide(color: Color(0xffcfdbec)),
                    ),
                    focusedBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(14),
                      borderSide: const BorderSide(
                        color: siamblendBlue,
                        width: 1.5,
                      ),
                    ),
                    suffixIcon: _controller.text.isEmpty
                        ? null
                        : IconButton(
                            tooltip: l10n.dreamClear,
                            onPressed: () {
                              _controller.clear();
                              _search('');
                            },
                            icon: const Icon(
                              Icons.cancel_rounded,
                              size: 19,
                              color: siamblendMuted,
                            ),
                          ),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(
                tooltip: l10n.dreamSearch,
                onPressed: _submit,
                style: IconButton.styleFrom(
                  fixedSize: const Size.square(52),
                  backgroundColor: siamblendBlue,
                  foregroundColor: siamblendGold,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(14),
                  ),
                ),
                icon: const Icon(Icons.search_rounded, size: 26),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Wrap(
            spacing: 7,
            runSpacing: 4,
            children: [
              for (final entry in _examples)
                _DreamChip(
                  label: _title(context, entry),
                  selected: entry == selected,
                  onTap: () => _select(entry),
                ),
            ],
          ),
          const SizedBox(height: 16),
          Semantics(
            liveRegion: true,
            child: selected == null
                ? _EmptyDreams(onBrowse: _browse)
                : _DreamReading(entry: selected),
          ),
          if (_matches.length > 1) ...[
            const SizedBox(height: 18),
            Text(
              l10n.dreamRelated,
              style: siamblendText(16, weight: FontWeight.w600),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 4,
              children: [
                for (final entry in _matches.skip(1).take(6))
                  _DreamChip(
                    label: _title(context, entry),
                    onTap: () => _select(entry),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _DreamChip extends StatelessWidget {
  const _DreamChip({
    required this.label,
    required this.onTap,
    this.selected = false,
  });
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ChoiceChip(
      label: Text(label),
      selected: selected,
      onSelected: (_) => onTap(),
      selectedColor: siamblendBlue,
      backgroundColor: Colors.white,
      labelStyle: siamblendText(
        13,
        color: selected ? Colors.white : siamblendBlue,
      ),
      side: BorderSide(
        color: selected ? siamblendBlue : const Color(0xffd4e1f2),
      ),
      showCheckmark: false,
      shape: const StadiumBorder(),
      padding: const EdgeInsets.symmetric(horizontal: 3, vertical: 5),
      labelPadding: const EdgeInsets.symmetric(horizontal: 7),
    );
  }
}

class _DreamReading extends StatelessWidget {
  const _DreamReading({required this.entry});
  final DreamEntry entry;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final english = l10n.locale.languageCode == 'en';
    return DecoratedBox(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        boxShadow: const [siamblendShadow],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 15),
            decoration: const BoxDecoration(
              gradient: LinearGradient(
                colors: [Color(0xff103e78), Color(0xff071f47)],
              ),
              borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        l10n.dreamResult,
                        style: siamblendText(13, color: siamblendGold),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        _title(context, entry),
                        key: const ValueKey('dream-result-title'),
                        style: siamblendText(
                          24,
                          weight: FontWeight.w600,
                          color: Colors.white,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 10),
                const Icon(
                  Icons.nights_stay_rounded,
                  color: siamblendGold,
                  size: 42,
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 16, 18, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  english ? entry.englishMeaning : entry.meaning,
                  style: siamblendText(
                    16,
                    height: 1.55,
                    weight: FontWeight.w400,
                  ),
                ),
                const SizedBox(height: 14),
                Text(
                  l10n.dreamNumbers,
                  style: siamblendText(14, color: siamblendMuted),
                ),
                const SizedBox(height: 7),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final number in entry.numbers)
                      DecoratedBox(
                        decoration: BoxDecoration(
                          color: const Color(0xfffff6da),
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: const Color(0xffffe2a0)),
                        ),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 15,
                            vertical: 6,
                          ),
                          child: Text(
                            number,
                            style: siamblendText(23, weight: FontWeight.w600),
                          ),
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                const Divider(height: 1, color: Color(0xffe1e8f2)),
                const SizedBox(height: 12),
                Text(
                  l10n.dreamNotice,
                  style: siamblendText(
                    12,
                    color: siamblendMuted,
                    weight: FontWeight.w400,
                    height: 1.45,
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

class _EmptyDreams extends StatelessWidget {
  const _EmptyDreams({required this.onBrowse});
  final VoidCallback onBrowse;
  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Card(
      margin: EdgeInsets.zero,
      color: Colors.white,
      child: Padding(
        padding: const EdgeInsets.all(22),
        child: Column(
          children: [
            const Icon(
              Icons.search_off_rounded,
              size: 36,
              color: siamblendMuted,
            ),
            const SizedBox(height: 8),
            Text(
              l10n.dreamEmpty,
              style: siamblendText(18),
              textAlign: TextAlign.center,
            ),
            const SizedBox(height: 6),
            Text(
              l10n.dreamEmptyHint,
              style: siamblendText(14, color: siamblendMuted),
              textAlign: TextAlign.center,
            ),
            TextButton(onPressed: onBrowse, child: Text(l10n.dreamBrowse)),
          ],
        ),
      ),
    );
  }
}

class _DreamBrowser extends StatefulWidget {
  const _DreamBrowser();
  @override
  State<_DreamBrowser> createState() => _DreamBrowserState();
}

class _DreamBrowserState extends State<_DreamBrowser> {
  DreamCategory? _category;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final entries = dreamCatalog
        .where((entry) => _category == null || _category == entry.category)
        .toList();
    return FractionallySizedBox(
      heightFactor: .8,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 18),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    '${l10n.dreamCategory} (${entries.length})',
                    style: siamblendText(19, weight: FontWeight.w600),
                  ),
                ),
                const CloseButton(),
              ],
            ),
          ),
          Expanded(
            child: CustomScrollView(
              key: ValueKey(_category),
              slivers: [
                SliverPadding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                  sliver: SliverToBoxAdapter(
                    child: Wrap(
                      spacing: 7,
                      runSpacing: 2,
                      children: [
                        for (final category in [null, ...DreamCategory.values])
                          _DreamChip(
                            selected: _category == category,
                            onTap: () => setState(() => _category = category),
                            label: category == null
                                ? l10n.dreamAll
                                : l10n.dreamCategoryLabel(category.name),
                          ),
                      ],
                    ),
                  ),
                ),
                SliverPadding(
                  padding: const EdgeInsets.fromLTRB(18, 0, 18, 24),
                  sliver: SliverList.separated(
                    itemCount: entries.length,
                    separatorBuilder: (_, __) => const Divider(height: 1),
                    itemBuilder: (context, index) {
                      final entry = entries[index];
                      return ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(
                          _title(context, entry),
                          style: siamblendText(16),
                        ),
                        subtitle: Text(
                          l10n.dreamCategoryLabel(entry.category.name),
                          style: siamblendText(12, color: siamblendMuted),
                        ),
                        trailing: const Icon(Icons.chevron_right_rounded),
                        onTap: () => Navigator.of(context).pop(entry),
                      );
                    },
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
