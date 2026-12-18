part of 'creators_screen.dart';

final creatorPhotoPickerProvider = Provider((ref) => ImagePicker());

class _Composer extends ConsumerStatefulWidget {
  const _Composer({required this.member, required this.onPublished});
  final bool member;
  final ValueChanged<CreatorPost> onPublished;

  @override
  ConsumerState<_Composer> createState() => _ComposerState();
}

class _ComposerState extends ConsumerState<_Composer>
    with AutomaticKeepAliveClientMixin {
  final _text = TextEditingController();
  final _photos = <Uint8List>[];
  bool _busy = false;
  bool _hasText = false;
  bool _accepted = false;
  bool _suspended = false;

  @override
  void initState() {
    super.initState();
    if (widget.member) _readRules();
  }

  Future<void> _readRules({bool prompt = false}) async {
    setState(() => _busy = true);
    final repo = ref.read(creatorRepositoryProvider);
    try {
      final state = await repo.rules();
      if (!mounted) return;
      final l10n = context.l10n;
      _suspended = state.suspended;
      _accepted = state.accepted;
      if (!_accepted && !_suspended && prompt) {
        final agreed = await showDialog<bool>(
          context: context,
          builder: (context) => AlertDialog(
            scrollable: true,
            title: Text(l10n.communityRules),
            content: Text(l10n.communityPolicy),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(context),
                child: Text(l10n.commonCancel),
              ),
              FilledButton(
                onPressed: () => Navigator.pop(context, true),
                child: Text(l10n.communityAgree),
              ),
            ],
          ),
        );
        if (!mounted || agreed != true) return;
        await repo.agree();
        _accepted = true;
      }
    } catch (_) {
      if (mounted) _notify(context, context.l10n.creatorsFailed);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  bool get wantKeepAlive => true;

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _pick() async {
    final l10n = context.l10n;
    setState(() => _busy = true);
    try {
      final picker = ref.read(creatorPhotoPickerProvider);
      final remaining = 6 - _photos.length;
      final List<XFile> selected;
      if (remaining == 1) {
        final file = await picker.pickImage(
          source: ImageSource.gallery,
          maxWidth: 2000,
          maxHeight: 2000,
          requestFullMetadata: false,
        );
        selected = [if (file != null) file];
      } else {
        selected = await picker.pickMultiImage(
          limit: remaining,
          maxWidth: 2000,
          maxHeight: 2000,
          requestFullMetadata: false,
        );
      }
      if (selected.length > remaining) throw const FormatException();
      final photos = <Uint8List>[];
      for (final file in selected) {
        if (await file.length() > 5 * 1024 * 1024) {
          throw const FormatException();
        }
        final bytes = await file.readAsBytes();
        if (!_isPhoto(bytes)) throw const FormatException();
        photos.add(bytes);
      }
      if (mounted) setState(() => _photos.addAll(photos));
    } on FormatException {
      if (mounted) _notify(context, l10n.creatorsPhotoError);
    } catch (_) {
      if (mounted) _notify(context, context.l10n.creatorsFailed);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  bool _isPhoto(Uint8List bytes) {
    if (bytes.length < 12) return false;
    final header = String.fromCharCodes(bytes.take(12));
    return header.startsWith('\xff\xd8\xff') ||
        header.startsWith('\x89PNG') ||
        header.startsWith('GIF8') ||
        (header.startsWith('RIFF') && header.endsWith('WEBP'));
  }

  Future<void> _publish() async {
    if (_busy || (!_hasText && _photos.isEmpty)) return;
    final l10n = context.l10n;
    FocusScope.of(context).unfocus();
    setState(() => _busy = true);
    try {
      final post = await ref
          .read(creatorRepositoryProvider)
          .publish(_text.text, _photos);
      if (!mounted) return;
      _text.clear();
      _hasText = false;
      _photos.clear();
      widget.onPublished(post);
    } catch (error) {
      if (!mounted) return;
      final invalidPhoto =
          error is DioException &&
          error.response?.statusCode == 422 &&
          _photos.isNotEmpty;
      _notify(
        context,
        invalidPhoto ? l10n.creatorsPhotoError : l10n.creatorsFailed,
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final l10n = context.l10n;
    return _Panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              const CircleAvatar(
                backgroundColor: Color(0xffe5efff),
                foregroundColor: siamblendBlue,
                child: Icon(Icons.edit_note_rounded),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      l10n.creatorsCompose,
                      style: siamblendText(16, weight: FontWeight.w600),
                    ),
                    Text(
                      l10n.creatorsPublic,
                      style: siamblendText(
                        12,
                        color: siamblendMuted,
                        weight: FontWeight.w400,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (!widget.member)
            FilledButton.icon(
              onPressed: () => _login(context),
              icon: const Icon(Icons.login_rounded, size: 18),
              label: Text(l10n.creatorsSignIn, textAlign: TextAlign.center),
            )
          else if (_suspended)
            Text(l10n.communityUnavailable)
          else if (!_accepted)
            FilledButton.icon(
              onPressed: _busy ? null : () => _readRules(prompt: true),
              icon: const Icon(Icons.policy_outlined),
              label: Text(l10n.communityAccept),
            )
          else ...[
            TextField(
              key: const ValueKey('creator-body'),
              controller: _text,
              readOnly: _busy,
              minLines: 2,
              maxLines: 7,
              maxLength: 1500,
              textCapitalization: TextCapitalization.sentences,
              onChanged: (text) {
                final hasText = text.trim().isNotEmpty;
                if (_hasText != hasText) setState(() => _hasText = hasText);
              },
              decoration: InputDecoration(
                hintText: l10n.creatorsHint,
                hintMaxLines: 3,
                hintStyle: siamblendText(
                  14,
                  color: siamblendMuted,
                  weight: FontWeight.w400,
                ),
                filled: true,
                fillColor: siamblendSurface,
                contentPadding: const EdgeInsets.all(12),
              ),
            ),
            if (_photos.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    for (final photo in _photos)
                      ClipRRect(
                        borderRadius: BorderRadius.circular(10),
                        child: Stack(
                          children: [
                            Image.memory(
                              photo,
                              width: 82,
                              height: 82,
                              fit: BoxFit.cover,
                              cacheWidth: 200,
                              errorBuilder: (_, __, ___) =>
                                  const SizedBox.square(
                                    dimension: 82,
                                    child: Icon(Icons.broken_image_outlined),
                                  ),
                            ),
                            Positioned(
                              top: 0,
                              right: 0,
                              child: IconButton.filled(
                                tooltip: l10n.creatorsRemovePhoto,
                                iconSize: 18,
                                style: IconButton.styleFrom(
                                  backgroundColor: Colors.black54,
                                ),
                                onPressed: _busy
                                    ? null
                                    : () =>
                                          setState(() => _photos.remove(photo)),
                                icon: const Icon(Icons.close),
                              ),
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            Text(
              l10n.creatorsPhotoLimit,
              style: siamblendText(12, color: siamblendMuted),
            ),
            const SizedBox(height: 8),
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              spacing: 6,
              runSpacing: 6,
              children: [
                FilledButton.tonalIcon(
                  onPressed: _busy || _photos.length == 6 ? null : _pick,
                  icon: const Icon(
                    Icons.add_photo_alternate_outlined,
                    size: 20,
                  ),
                  label: Text(l10n.creatorsAttach),
                ),
                FilledButton.icon(
                  onPressed: !_busy && (_hasText || _photos.isNotEmpty)
                      ? _publish
                      : null,
                  icon: _busy
                      ? const SizedBox.square(
                          dimension: 16,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.send_rounded, size: 18),
                  label: Text(l10n.creatorsPost),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}
