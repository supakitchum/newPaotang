import 'package:customer_flutter/app/router.dart';
import 'package:customer_flutter/core/navigation/customer_link_launcher.dart';
import 'package:customer_flutter/core/navigation/deep_link_listener.dart';
import 'package:customer_flutter/core/i18n/app_locale.dart';
import 'package:customer_flutter/core/i18n/customer_localizations.dart';
import 'package:customer_flutter/core/theme/app_theme.dart';
import 'package:customer_flutter/features/activities/data/activity_repository.dart';
import 'package:customer_flutter/features/home/presentation/home_screen.dart';
import 'package:customer_flutter/features/news/data/news_repository.dart';
import 'package:customer_flutter/features/results/data/result_models.dart';
import 'package:customer_flutter/features/results/data/result_repository.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:customer_flutter/core/navigation/customer_redirect.dart';
import 'package:customer_flutter/core/auth/auth_token_store.dart';
import 'package:customer_flutter/core/config/app_config.dart';
import 'package:customer_flutter/core/config/siamblend_play.dart';
import 'package:customer_flutter/core/network/api_client.dart';
import 'package:customer_flutter/core/tenant/mobile_bootstrap_controller.dart';
import 'package:customer_flutter/core/tenant/mobile_runtime_policy.dart';
import 'package:customer_flutter/features/news/data/news_models.dart';
import 'package:customer_flutter/features/news/presentation/news_link_target.dart';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:package_info_plus/package_info_plus.dart';

void main() => runStoreChecks(TargetPlatform.android);

void runStoreChecks(TargetPlatform platform) {
  final expectedChannel = platform == TargetPlatform.iOS
      ? 'ios-store-v1'
      : 'android-play-v1';
  TestWidgetsFlutterBinding.ensureInitialized();
  setUpAll(() async {
    debugDefaultTargetPlatformOverride = platform;
    PackageInfo.setMockInitialValues(
      appName: 'Siamblend',
      packageName: 'com.siamblend',
      version: '1',
      buildNumber: '1',
      buildSignature: '',
    );
    await SiamblendPlay.initialize();
    debugDefaultTargetPlatformOverride = null;
  });

  test(
    'package boundary restricts both native stores and excludes web and other brands',
    () {
      expect(SiamblendPlay.active, isTrue);
      expect(SiamblendPlay.channel, expectedChannel);
      expect(
        SiamblendPlay.matches(platform, 'com.siamblend.capture', web: false),
        isTrue,
      );
      expect(SiamblendPlay.matches(platform, 'com.other', web: false), isFalse);
      expect(
        SiamblendPlay.matches(platform, 'com.siamblend', web: true),
        isFalse,
      );
      expect(
        SiamblendPlay.matches(
          TargetPlatform.macOS,
          'com.siamblend',
          web: false,
        ),
        isFalse,
      );
    },
  );

  test(
    'no bootstrap, stale flags and every account use the same allowlist',
    () {
      final enabled = MobileBootstrap.fromJson({
        'features': {
          'lottery_sales': true,
          'customer_wallet': true,
          'activities': true,
          'affiliate': true,
        },
      });
      for (final bootstrap in [null, enabled]) {
        for (final path in [
          '/buy',
          '/buy/search',
          '/search',
          '/cart',
          '/checkout/pending',
          '/tickets/claim/1',
          '/my-wallet',
          '/topup',
          '/reward-claims',
          '/activity-claims',
          '/activities',
          '/affiliate/withdraw',
          '/affiliate/commissions',
          '/profile/reward-bank',
          '/profile/auto-reward',
          '/purchase-history',
          '/notifications',
          '/support',
          '/waiting-result',
          '/stores',
          '/store/new',
          '/news/../buy',
        ]) {
          expect(
            mobileCustomerRouteAllowed(bootstrap, path),
            isFalse,
            reason: path,
          );
          for (final member in [false, true]) {
            expect(
              customerRedirectPath(
                path: path,
                isAuthenticated: member,
                pinRequired: false,
                isSecurityLocked: false,
                bootstrap: bootstrap,
              ),
              '/',
              reason: path,
            );
          }
        }
        for (final path in [
          '/',
          '/news',
          '/news/today',
          '/creators',
          '/dreams',
          '/result/check',
          '/result/statistics',
          '/profile/account-deletion',
          '/privacy',
          '/login',
        ]) {
          expect(
            mobileCustomerRouteAllowed(bootstrap, path),
            isTrue,
            reason: path,
          );
        }
      }
      expect(safeCustomerRedirect('/checkout/pending'), '/');
      expect(safeCustomerRedirect('/news/ข่าว'), '/news/ข่าว');
      expect(
        SiamblendPlay.apiAllowed(
          'customer/profile',
          method: 'PATCH',
          data: {'reward_payout_bank_account': {}},
        ),
        isFalse,
      );
      expect(
        SiamblendPlay.apiAllowed(
          'customer/profile',
          method: 'PATCH',
          data: {'preferred_locale': 'en-US'},
        ),
        isTrue,
      );
      expect(
        customerRedirectPath(
          path: '/creators',
          isAuthenticated: true,
          pinRequired: true,
          isSecurityLocked: false,
        ),
        startsWith('/pin'),
      );
    },
  );

  testWidgets(
    'initial and warm links block transactions but allow the community',
    (tester) async {
      const messages = MethodChannel('com.llfbandit.app_links/messages');
      const events = 'com.llfbandit.app_links/events';
      const codec = StandardMethodCodec();
      final messenger =
          TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger;
      messenger.setMockMethodCallHandler(
        messages,
        (call) async =>
            call.method == 'getInitialLink' ? 'siamblend://buy/search' : null,
      );
      messenger.setMockMessageHandler(
        events,
        (_) async => codec.encodeSuccessEnvelope(null),
      );
      addTearDown(() {
        messenger.setMockMethodCallHandler(messages, null);
        messenger.setMockMessageHandler(events, null);
      });
      const blocked = [
        '/buy/search',
        '/my-wallet',
        '/affiliate',
        '/activities',
        '/reward-claims',
      ];
      final router = GoRouter(
        routes: [
          for (final path in ['/', ...blocked, '/creators'])
            GoRoute(path: path, builder: (_, _) => Text(path)),
        ],
      );
      addTearDown(router.dispose);
      await tester.pumpWidget(
        ProviderScope(
          overrides: [
            appConfigProvider.overrideWithValue(
              const AppConfig(
                apiBaseUrl: 'https://example.test/api/v1',
                defaultLocale: 'th-TH',
                tenantHost: 'siamblend.com',
              ),
            ),
            mobileBootstrapProvider.overrideWith(
              (_) async => MobileBootstrap.fromJson({
                'features': {
                  'customer_wallet': true,
                  'lottery_sales': true,
                  'affiliate': true,
                },
              }),
            ),
          ],
          child: MaterialApp.router(
            routerConfig: router,
            builder: (_, child) =>
                CustomerDeepLinkListener(router: router, child: child!),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('/'), findsOneWidget);
      for (final path in [...blocked, '/creators']) {
        await messenger.handlePlatformMessage(
          events,
          codec.encodeSuccessEnvelope('siamblend:/$path'),
          (_) {},
        );
        await tester.pumpAndSettle();
        expect(
          find.text(path == '/creators' ? path : '/'),
          findsOneWidget,
          reason: path,
        );
      }
    },
    variant: TargetPlatformVariant.only(platform),
  );

  testWidgets(
    'Store home ignores enabled commerce flags and has no push or activities',
    (tester) async {
      tester.view.physicalSize = const Size(360, 800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      var activityRequests = 0;
      final result = RewardResultGame.fromPublicSummary({
        'game_id': 'test',
        'status': 'published',
        'publisher': 'Siamblend',
        'prizes': [
          {'prize_type': 'first_prize', 'prize_number': '001234'},
        ],
      });
      await tester.pumpWidget(
        ProviderScope(
          overrides: [
            appConfigProvider.overrideWithValue(
              const AppConfig(
                apiBaseUrl: 'https://example.test/api/v1',
                defaultLocale: 'th-TH',
              ),
            ),
            authTokenStoreProvider.overrideWithValue(AuthTokenStore()),
            mobileBootstrapProvider.overrideWith(
              (_) async => MobileBootstrap.fromJson({
                'featureFlags': {
                  'customer_wallet': true,
                  'lottery_sales': true,
                  'affiliate': true,
                },
              }),
            ),
            activityListProvider.overrideWith((_) async {
              activityRequests++;
              return [];
            }),
            newsListProvider.overrideWith((_) async => []),
            currentResultProvider.overrideWith(
              (_) async => RewardResultBundle(
                currentGame: null,
                selectedResult: result,
                history: const [],
              ),
            ),
          ],
          child: MaterialApp(
            locale: fallbackCustomerLocale,
            supportedLocales: supportedCustomerLocales,
            localizationsDelegates: const [
              CustomerLocalizations.delegate,
              GlobalMaterialLocalizations.delegate,
              GlobalWidgetsLocalizations.delegate,
              GlobalCupertinoLocalizations.delegate,
            ],
            theme: AppTheme.light(),
            home: const HomeScreen(),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(activityRequests, 0);
      expect(find.byKey(const ValueKey('home-result-section')), findsOneWidget);
      expect(find.textContaining('www.glo.or.th'), findsOneWidget);
      expect(
        find.byKey(const ValueKey('siamblend-shortcut-news')),
        findsOneWidget,
      );
      for (final key in [
        'home-header-support',
        'home-header-notifications',
        'siamblend-shortcut-live',
        'home-header-wallet',
        'home-lottery-search-button',
      ]) {
        expect(find.byKey(ValueKey(key)), findsNothing);
      }
    },
    variant: TargetPlatformVariant.only(platform),
  );

  test(
    'external navigation is restricted to authentication and support email',
    () {
      expect(
        isSafeExternalLinkUri(Uri.parse('https://siamblend.com/buy')),
        isFalse,
      );
      expect(isSafeExternalLinkUri(Uri.parse('intent://example.com')), isFalse);
      expect(
        isSafeExternalLinkUri(Uri.parse('mailto:th.ganphanit@gmail.com')),
        isTrue,
      );
      expect(
        isSafeSocialLoginUri(
          Uri.parse('https://accounts.google.com/o/oauth2/v2/auth?state=test'),
        ),
        isTrue,
      );
      expect(
        isSafeSocialLoginUri(Uri.parse('https://accounts.google.com/buy')),
        isFalse,
      );
    },
  );

  test('approved news uses only the local article route', () {
    for (final target in [
      '/buy',
      'https://example.com/checkout',
      '//other.site',
    ]) {
      final article = NewsItem.fromJson({
        'play_source': 'Editor',
        'slug': 'today',
        'title': 'Title',
        'url': target,
      });
      expect(newsInternalPath(article), '/news/today');
      expect(newsExternalUri(article), isNull);
      expect(safeNewsInternalPath(target), isNull);
    }
  });

  test(
    'Dio blocks before transport and refuses unmarked legacy responses',
    () async {
      final dio = Dio();
      final api = ApiClient(
        const AppConfig(
          apiBaseUrl: 'https://example.test/api/v1',
          defaultLocale: 'th-TH',
        ),
        AuthTokenStore(),
        localeTag: 'th-TH',
        dio: dio,
      );
      final paths = <String>[];
      dio.interceptors.add(
        InterceptorsWrapper(
          onRequest: (options, handler) {
            expect(options.headers[SiamblendPlay.header], expectedChannel);
            expect(options.followRedirects, isFalse);
            paths.add(options.path);
            handler.resolve(
              Response<dynamic>(
                requestOptions: options,
                statusCode: 200,
                data: {'ok': true},
                headers: Headers.fromMap({
                  if (!options.path.endsWith('news'))
                    SiamblendPlay.header: [
                      if (options.path.endsWith('news/stale'))
                        platform == TargetPlatform.iOS
                            ? 'android-play-v1'
                            : 'ios-store-v1'
                      else
                        expectedChannel,
                    ],
                }),
              ),
              true,
            );
          },
        ),
      );
      for (final path in [
        '/customer/checkout',
        '/customer/wallet',
        '/public/activities',
        '/public/news/modal',
        '/public/results/live/latest',
        '/public/stock/search',
        '/customer/notification-devices',
        '/customer/affiliate/withdraw',
        '/public/news/%2f..',
      ]) {
        await expectLater(
          api.get<dynamic>(path, auth: false),
          throwsA(isA<DioException>()),
        );
      }
      expect(paths, isEmpty);
      await expectLater(
        api.get<dynamic>('/public/news', auth: false),
        throwsA(isA<DioException>()),
      );
      await expectLater(
        api.get<dynamic>('/public/news/stale', auth: false),
        throwsA(isA<DioException>()),
      );
      await api.get<dynamic>('/public/results/history', auth: false);
      expect(paths, [
        'public/news',
        'public/news/stale',
        'public/results/history',
      ]);
    },
  );
}
