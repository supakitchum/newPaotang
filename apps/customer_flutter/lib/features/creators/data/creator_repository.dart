import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/config/app_config.dart';
import '../../../core/network/api_client.dart';
import '../../../core/utils/api_payload.dart';
import '../../../core/utils/asset_url.dart';

final creatorRepositoryProvider = Provider<CreatorRepository>((ref) {
  final assets = ref.watch(assetUrlResolverProvider);
  final apiAssets = AssetUrlResolver(ref.watch(appConfigProvider));
  return CreatorRepository(
    ref.watch(apiClientProvider),
    (url) => url.startsWith('/api/v1/public/creator-posts/')
        ? apiAssets(url)
        : assets(url),
  );
});

enum CreatorFilter { all, members, following, creators }

class CreatorPost {
  CreatorPost.fromJson(
    Map<String, dynamic> row,
    String Function(String) resolve,
  ) : id = row['id'] as String,
      official = row['kind'] == 'creator',
      author = row['author'] as String,
      body = row['body'] as String? ?? '',
      publishedAt = row['published_at'] as String?,
      images = (row['images'] as List? ?? [])
          .whereType<String>()
          .take(6)
          .map(resolve)
          .toList(),
      numbers = (row['numbers'] as List? ?? [])
          .whereType<String>()
          .take(6)
          .toList(),
      slug = row['slug'] as String? ?? '',
      canFollow = row['can_follow'] == true,
      following = row['following'] == true,
      pending = row['pending'] == true,
      mine = row['mine'] == true;

  final String id;
  final bool official;
  final String author;
  final String body;
  final String? publishedAt;
  final List<String> images;
  final List<String> numbers;
  final String slug;
  final bool canFollow;
  final bool following;
  final bool mine;
  final bool pending;
}

typedef CreatorPage = ({List<CreatorPost> items, String? nextCursor});

class CreatorRepository {
  const CreatorRepository(this._api, this._resolve);

  final ApiClient _api;
  final String Function(String) _resolve;
  static const _memberPath = '/customer/creator-posts';

  Future<CreatorPage> page({
    required bool member,
    required CreatorFilter filter,
    String? cursor,
  }) async {
    final response = await _api.get<Map<String, dynamic>>(
      member ? _memberPath : '/public/creator-posts',
      auth: member,
      query: {
        'filter': filter.name,
        'limit': 10,
        if (cursor != null) 'cursor': cursor,
      },
    );
    final meta = unwrapMeta(response.data);
    final next = meta['next_cursor'] as String?;
    return (
      items: unwrapDataList(
        response.data,
      ).map((row) => CreatorPost.fromJson(row, _resolve)).toList(),
      nextCursor:
          meta['has_more'] == true &&
              next != null &&
              next.isNotEmpty &&
              next != cursor
          ? next
          : null,
    );
  }

  Future<CreatorPost> publish(String body, List<Uint8List> photos) async {
    final data = FormData()..fields.add(MapEntry('body', body.trim()));
    for (var i = 0; i < photos.length; i++) {
      data.files.add(
        MapEntry(
          'images[]',
          MultipartFile.fromBytes(photos[i], filename: 'photo-$i'),
        ),
      );
    }
    final result = await _api.postMultipart<Map<String, dynamic>>(
      _memberPath,
      data: data,
    );
    return CreatorPost.fromJson(unwrapPayload(result.data), _resolve);
  }

  static const rulesVersion = '2026-12-18';

  Future<({bool accepted, bool suspended})> rules() async {
    final response = await _api.get<Map<String, dynamic>>(
      '/customer/creator-rules',
    );
    final data = unwrapPayload(response.data);
    if (data['version'] != rulesVersion) throw const FormatException();
    return (
      accepted: data['accepted'] == true,
      suspended: data['suspended'] == true,
    );
  }

  Future<void> agree() async {
    await _api.post<void>(
      '/customer/creator-rules',
      data: {'version': rulesVersion, 'accepted': true},
    );
  }

  Future<void> report(String id, String target, String reason) async {
    await _api.post<void>(
      '$_memberPath/$id/reports',
      data: {'target': target, 'reason': reason},
    );
  }

  Future<void> block(String id) async {
    await _api.post<void>('$_memberPath/$id/block');
  }

  Future<void> follow(String postId, bool following) async {
    await _api.post<void>(
      '$_memberPath/$postId/follow',
      data: {'following': following},
    );
  }

  Future<void> delete(String postId) async {
    await _api.deleteWithHeaders<void>('$_memberPath/$postId');
  }
}
