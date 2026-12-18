import 'package:flutter/foundation.dart';
import 'package:package_info_plus/package_info_plus.dart';

/// Shared Siamblend lifestyle policy for Google Play and the App Store.
/// Resolved from the installed application before any session, links or network.
/// No account, server flag or distribution-source switch can opt this app out.
abstract final class SiamblendPlay {
  static const header = 'X-Siamblend-Channel';
  static const _androidChannel = 'android-play-v1';
  static const _iosChannel = 'ios-store-v1';
  static String? _channel;
  static bool _initialized = false;

  static bool get active => _channel != null;
  static String get channel =>
      _channel ?? (throw StateError('No store channel'));

  static bool matches(
    TargetPlatform platform,
    String package, {
    required bool web,
  }) =>
      !web &&
      (platform == TargetPlatform.android || platform == TargetPlatform.iOS) &&
      (package == 'com.siamblend' || package == 'com.siamblend.capture');

  static Future<void> initialize() async {
    if (_initialized) return;
    final platform = defaultTargetPlatform;
    if (!kIsWeb &&
        (platform == TargetPlatform.android ||
            platform == TargetPlatform.iOS)) {
      final info = await PackageInfo.fromPlatform();
      if (info.packageName.trim().isEmpty) {
        throw StateError('Missing installed application identity');
      }
      if (matches(platform, info.packageName, web: false)) {
        _channel = platform == TargetPlatform.iOS
            ? _iosChannel
            : _androidChannel;
      }
    }
    _initialized = true;
  }

  static const _routes = {
    '/',
    '/login',
    '/login/otp',
    '/register',
    '/register/otp',
    '/forgot-password',
    '/reset-password',
    '/line/callback',
    '/line/link-phone',
    '/pin',
    '/maintenance',
    '/account-suspended',
    '/security-lock',
    '/profile',
    '/profile/language',
    '/profile/biometrics',
    '/profile/passkeys',
    '/profile/social-accounts',
    '/profile/account-deletion',
    '/terms',
    '/privacy',
    '/account-deletion',
    '/news',
    '/creators',
    '/dreams',
    '/lucky-numbers',
    '/result',
    '/results',
    '/result/check',
    '/result/statistics',
    '/result/full',
    '/results/full',
  };

  static bool routeAllowed(String location) {
    final uri = Uri.tryParse(location);
    if (uri == null || uri.hasScheme || uri.hasAuthority) return false;
    if (RegExp(r'%(?:2e|2f|5c|25)', caseSensitive: false).hasMatch(uri.path)) {
      return false;
    }
    final String path;
    try {
      path = Uri.decodeComponent(uri.path);
    } on FormatException {
      return false;
    }
    return _routes.contains(path) ||
        RegExp(r'^/news/[^/%\\?#]+$').hasMatch(path) ||
        RegExp(r'^/social/[a-z]+/(callback|link-phone)$').hasMatch(path);
  }

  static final _api = RegExp(
    r'^/?(?:public/(?:mobile/bootstrap|news(?:/[^/]+)?|creator-posts|results/[^/]+)'
    r'|customer/(?:auth/[\w/-]+|profile|account-deletion(?:/[\w-]+)?|creator-rules|creator-posts(?:/[\w-]+(?:/(?:reports|block|follow))?)?))$',
  );

  static bool apiAllowed(String path, {String method = 'GET', Object? data}) {
    if (path.endsWith('customer/profile') && method != 'GET') {
      return method == 'PATCH' &&
          data is Map &&
          data.length == 1 &&
          data['preferred_locale'] is String;
    }
    if (path.contains('..') ||
        path.endsWith('news/modal') ||
        path.contains('\\')) {
      return false;
    }
    return _api.hasMatch(path) &&
        !RegExp(r'%(?:2e|2f|5c|25)', caseSensitive: false).hasMatch(path);
  }
}
