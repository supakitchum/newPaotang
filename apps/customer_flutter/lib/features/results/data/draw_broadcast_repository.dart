import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/utils/api_payload.dart';

final drawBroadcastProvider = FutureProvider.autoDispose<DrawBroadcastFeed>((
  ref,
) async {
  final refresh = Timer(const Duration(seconds: 30), ref.invalidateSelf);
  ref.onDispose(refresh.cancel);
  final response = await ref
      .watch(apiClientProvider)
      .get<Map<String, dynamic>>('/public/games/broadcasts', auth: false);
  return DrawBroadcastFeed.fromJson(unwrapPayload(response.data));
});

class DrawBroadcastFeed {
  const DrawBroadcastFeed({this.current, this.history = const []});

  factory DrawBroadcastFeed.fromJson(Map<String, dynamic> json) {
    return DrawBroadcastFeed(
      current: DrawBroadcast.fromJson(asMap(json['current'])),
      history: asMapList(json['history'])
          .map(DrawBroadcast.fromJson)
          .whereType<DrawBroadcast>()
          .take(3)
          .toList(growable: false),
    );
  }

  final DrawBroadcast? current;
  final List<DrawBroadcast> history;
}

class DrawBroadcast {
  const DrawBroadcast({
    required this.gameName,
    required this.drawAt,
    required this.videoId,
    this.isLive = false,
  });

  static DrawBroadcast? fromJson(Map<String, dynamic> json) {
    final url = Uri.tryParse(json['youtube_url']?.toString() ?? '');
    if (url == null ||
        url.scheme != 'https' ||
        url.host != 'www.youtube.com' ||
        url.path != '/watch') {
      return null;
    }
    final id = url.queryParameters['v'] ?? '';
    if (!RegExp(r'^[A-Za-z0-9_-]{11}$').hasMatch(id)) return null;
    return DrawBroadcast(
      gameName: json['game_name']?.toString() ?? '',
      drawAt: json['draw_at'],
      videoId: id,
      isLive: json['status'] == 'live',
    );
  }

  final String gameName;
  final Object? drawAt;
  final String videoId;
  final bool isLive;

  Uri get youtubeUri => Uri.https('www.youtube.com', '/watch', {'v': videoId});
}
