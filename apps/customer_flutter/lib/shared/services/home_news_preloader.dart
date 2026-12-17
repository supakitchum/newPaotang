import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../features/news/data/news_models.dart';

typedef HomeNewsPreloader =
    Future<void> Function(BuildContext context, List<NewsItem> items);

// Wide displays must not stretch the small list thumbnail. Keep the mobile
// thumbnail path and use the full image only when the viewport needs it.
String homeNewsCoverUrl(NewsItem item, {required double viewportWidth}) {
  final thumbnail = item.coverUrl.trim();
  final fullImage = item.detailImageUrl.trim();
  if (viewportWidth >= 768 && fullImage.isNotEmpty) return fullImage;
  return thumbnail.isNotEmpty ? thumbnail : fullImage;
}

final homeNewsPreloaderProvider = Provider<HomeNewsPreloader>((ref) {
  return (context, items) async {
    final viewportWidth = MediaQuery.sizeOf(context).width;
    final urls = items
        .map((item) => homeNewsCoverUrl(item, viewportWidth: viewportWidth))
        .where((url) => url.isNotEmpty)
        .toSet()
        .take(6);
    for (final url in urls) {
      if (!context.mounted) return;
      await precacheImage(NetworkImage(url), context, onError: (_, __) {});
    }
  };
});
