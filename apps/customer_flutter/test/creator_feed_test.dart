import 'dart:convert';

import 'package:customer_flutter/app/customer_routes.dart';
import 'package:customer_flutter/core/auth/auth_controller.dart';
import 'package:customer_flutter/core/auth/auth_repository.dart';
import 'package:customer_flutter/core/auth/auth_token_store.dart';
import 'package:customer_flutter/core/config/app_config.dart';
import 'package:customer_flutter/core/i18n/app_locale.dart';
import 'package:customer_flutter/core/i18n/customer_localizations.dart';
import 'package:customer_flutter/core/network/api_client.dart';
import 'package:customer_flutter/core/security/biometric_auth_service.dart';
import 'package:customer_flutter/core/theme/app_theme.dart';
import 'package:customer_flutter/features/creators/data/creator_repository.dart';
import 'package:customer_flutter/features/creators/presentation/creators_screen.dart';
import 'package:customer_flutter/features/news/data/news_models.dart';
import 'package:customer_flutter/features/news/data/news_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image_picker/image_picker.dart';

void main() {
  testWidgets('rules must be confirmed before composing or picking photos', (
    tester,
  ) async {
    final api = await _pump(tester, member: true, accepted: false);
    expect(find.byKey(const ValueKey('creator-body')), findsNothing);
    await tester.tap(find.text('อ่านและยอมรับกติกา'));
    await tester.pumpAndSettle();
    expect(find.textContaining('QR'), findsOneWidget);
    await tester.tap(find.text('ยอมรับกติกา'));
    await tester.pumpAndSettle();
    expect(api.accepted, isTrue);
    expect(find.byKey(const ValueKey('creator-body')), findsOneWidget);
  });
  testWidgets('report both targets and reload the feed after blocking', (
    tester,
  ) async {
    final api = await _pump(tester, member: true);
    for (final label in ['รายงานโพสต์', 'รายงานผู้ใช้', 'บล็อกผู้ใช้']) {
      final menu = find.byTooltip('จัดการโพสต์').first;
      await tester.ensureVisible(menu);
      await tester.tap(menu);
      await tester.pumpAndSettle();
      await tester.tap(find.text(label));
      await tester.pumpAndSettle();
      if (label != 'บล็อกผู้ใช้') {
        await tester.enterText(
          find.descendant(
            of: find.byType(AlertDialog),
            matching: find.byType(TextField),
          ),
          'spam',
        );
        await tester.pump();
      }
      await tester.tap(find.widgetWithText(FilledButton, label));
      await tester.pumpAndSettle();
      expect(
        api.followed,
        endsWith(label == 'บล็อกผู้ใช้' ? '/block' : '/reports'),
      );
    }
    expect(
      api.paths.where((p) => p == '/customer/creator-posts').length,
      greaterThan(1),
    );
  });

  testWidgets(
    'guest sees both picks immediately, and member pages load only near the end',
    (tester) async {
      final api = await _pump(tester);
      expect(isPublicCustomerPath('/creators'), isTrue);
      expect(find.text('07'), findsOneWidget);
      expect(find.text('064'), findsOneWidget);
      expect(find.byType(TextField), findsNothing);
      expect(find.text('เข้าสู่ระบบเพื่อโพสต์และติดตาม'), findsOneWidget);
      expect(api.paths, ['/public/creator-posts']);
      expect(api.authenticated, isFalse);
      await tester.tap(find.text('โพสต์ลูกค้า'));
      await tester.pumpAndSettle();
      expect(api.queries.last['filter'], 'members');
      await tester.scrollUntilVisible(
        find.text('last page'),
        360,
        scrollable: find
            .descendant(
              of: find.byType(ListView),
              matching: find.byType(Scrollable),
            )
            .first,
      );
      await tester.pumpAndSettle();
      expect(api.queries.last['cursor'], 'second');
      expect(api.queries.length, 3);
      expect(find.text('last page'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'member previews and removes photos, submits a photo without text and deletes own post',
    (tester) async {
      final api = await _pump(tester, member: true);
      expect(api.paths.single, '/customer/creator-posts');
      expect(api.authenticated, isTrue);
      await tester.tap(find.text('แนบรูป'));
      await tester.pumpAndSettle();
      expect(find.byTooltip('เอารูปออก'), findsNWidgets(2));
      await tester.tap(find.byTooltip('เอารูปออก').first);
      await tester.pumpAndSettle();
      expect(find.byTooltip('เอารูปออก'), findsOneWidget);
      await tester.tap(find.text('โพสต์'));
      await tester.pumpAndSettle();
      expect(api.upload!.files.single.key, 'images[]');
      expect(api.upload!.fields.single.value, '');
      expect(find.byTooltip('เอารูปออก'), findsNothing);
      final delete = find.byTooltip('ลบโพสต์');
      await tester.ensureVisible(delete);
      await tester.tap(delete);
      await tester.pumpAndSettle();
      await tester.tap(find.text('ลบโพสต์'));
      await tester.pumpAndSettle();
      expect(api.deleted, '/customer/creator-posts/mine');
      expect(delete, findsNothing);
    },
  );

  testWidgets(
    'failed post retains draft for retry and a successful post appears once',
    (tester) async {
      final api = await _pump(tester, member: true);
      api.fail = true;
      final field = find.byKey(const ValueKey('creator-body'));
      await tester.enterText(field, '   เลขที่ชอบ 08  ');
      await tester.tap(find.text('โพสต์'));
      await tester.pumpAndSettle();
      expect(
        tester.widget<TextField>(field).controller!.text.trim(),
        'เลขที่ชอบ 08',
      );
      api.fail = false;
      await tester.tap(find.text('โพสต์'));
      await tester.pumpAndSettle();
      expect(api.upload!.fields.single.value, 'เลขที่ชอบ 08');
      expect(tester.widget<TextField>(field).controller!.text, '');
      expect(find.text('เลขที่ชอบ 08'), findsOneWidget);
    },
  );

  testWidgets('creator follows and archive are distinct filters', (
    tester,
  ) async {
    final api = await _pump(tester, member: true);
    await tester.tap(find.text('สมุดย้อนหลัง'));
    await tester.pumpAndSettle();
    expect(api.queries.last['filter'], 'creators');
    final follow = find.text('+ ติดตาม');
    await tester.ensureVisible(follow);
    await tester.tap(follow);
    await tester.pumpAndSettle();
    expect(api.followed, '/customer/creator-posts/official/follow');
    expect(find.text('ติดตามแล้ว'), findsOneWidget);
    await tester.tap(find.text('ที่ติดตาม'));
    await tester.pumpAndSettle();
    expect(api.queries.last['filter'], 'following');
    expect(tester.takeException(), isNull);
  });

  testWidgets('English at large text fits a narrow viewport', (tester) async {
    tester.platformDispatcher.textScaleFactorTestValue = 1.5;
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
    await _pump(tester, member: true, english: true);
    expect(find.text('Creator picks'), findsOneWidget);
    await tester.drag(find.byType(ListView).first, const Offset(0, -560));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  });
}

Future<_Api> _pump(
  WidgetTester tester, {
  bool member = false,
  bool english = false,
  bool accepted = true,
}) async {
  tester.view.devicePixelRatio = 1;
  tester.view.physicalSize = english
      ? const Size(320, 690)
      : const Size(393, 960);
  addTearDown(tester.view.reset);
  final store = AuthTokenStore();
  final api = _Api(store)..accepted = accepted;
  final auth = AuthController(
    authRepository: AuthRepository(api: api, tokenStore: store),
    tokenStore: store,
    biometricAuth: BiometricAuthService(api),
  )..isAuthenticated = member;
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        authControllerProvider.overrideWith((_) => auth),
        creatorRepositoryProvider.overrideWithValue(
          CreatorRepository(api, (url) => url),
        ),
        creatorPhotoPickerProvider.overrideWithValue(_Picker()),
        numberMentionsProvider(NumberMentionSource.creator).overrideWith(
          (_) async => [
            for (final number in ['07', '064'])
              NewsItem.fromJson({
                'id': number,
                'title': 'Story $number',
                'slug': 'story-$number',
                'metadata': {
                  'number_mentions': {
                    'source': 'creator',
                    'source_name': 'Source $number',
                    'numbers': [number],
                  },
                },
              }),
          ],
        ),
      ],
      child: MaterialApp(
        locale: english ? const Locale('en', 'US') : fallbackCustomerLocale,
        supportedLocales: supportedCustomerLocales,
        localizationsDelegates: const [
          CustomerLocalizations.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        theme: AppTheme.light(),
        home: const CreatorsScreen(),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return api;
}

class _Picker extends ImagePicker {
  @override
  Future<List<XFile>> pickMultiImage({
    double? maxWidth,
    double? maxHeight,
    int? imageQuality,
    int? limit,
    bool requestFullMetadata = true,
  }) async {
    final bytes = base64Decode(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
    );
    return [XFile.fromData(bytes), XFile.fromData(bytes)];
  }
}

class _Api extends ApiClient {
  _Api(AuthTokenStore store)
    : super(
        const AppConfig(
          apiBaseUrl: 'https://feed.example.test/api/v1',
          defaultLocale: 'th-TH',
        ),
        store,
        localeTag: 'th-TH',
      );
  final queries = <Map<String, dynamic>>[];
  final paths = <String>[];
  bool authenticated = false;
  bool fail = false;
  FormData? upload;
  String? deleted;
  bool accepted = true;
  String? followed;

  @override
  Future<Response<T>> get<T>(
    String path, {
    Map<String, dynamic>? query,
    bool auth = true,
  }) async {
    if (path == '/customer/creator-rules') {
      return Response<T>(
        requestOptions: RequestOptions(path: path),
        data: {'version': '2026-12-18', 'accepted': accepted} as T,
      );
    }
    authenticated = auth;
    queries.add(query!);
    paths.add(path);
    final more = query['cursor'] == null;
    final official = ['creators', 'following'].contains(query['filter']);
    return Response<T>(
      requestOptions: RequestOptions(path: path),
      data:
          {
                'data': [
                  if (official)
                    {
                      'id': 'official',
                      'kind': 'creator',
                      'author': 'Creator',
                      'body': 'official story',
                      'can_follow': true,
                      'following': followed != null,
                    }
                  else if (more)
                    for (int i = 0; i < 10; i++)
                      {
                        'id': 'post-$i',
                        'author': 'P$i',
                        'body': 'Member story $i',
                      }
                  else
                    {'id': 'final', 'author': 'Last', 'body': 'last page'},
                ],
                'meta': {
                  'has_more': more && !official,
                  'next_cursor': 'second',
                },
              }
              as T,
    );
  }

  @override
  Future<Response<T>> postMultipart<T>(
    String path, {
    required FormData data,
    bool auth = true,
    Map<String, String> headers = const {},
  }) async {
    if (fail) throw StateError('failed');
    upload = data;
    return Response<T>(
      requestOptions: RequestOptions(path: path),
      data:
          {
                'id': 'mine',
                'author': 'Alias',
                'mine': true,
                'body': data.fields.single.value,
              }
              as T,
    );
  }

  @override
  Future<Response<T>> deleteWithHeaders<T>(
    String path, {
    Object? data,
    bool auth = true,
    Map<String, String> headers = const {},
  }) async {
    deleted = path;
    return Response<T>(requestOptions: RequestOptions(path: path));
  }

  @override
  Future<Response<T>> post<T>(
    String path, {
    Object? data,
    bool auth = true,
  }) async {
    if (path == '/customer/creator-rules') accepted = true;
    followed = path;
    return Response<T>(requestOptions: RequestOptions(path: path));
  }
}
