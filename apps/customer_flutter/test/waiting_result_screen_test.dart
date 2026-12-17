import 'package:customer_flutter/core/i18n/app_locale.dart';
import 'package:customer_flutter/core/i18n/customer_localizations.dart';
import 'package:customer_flutter/core/navigation/customer_link_launcher.dart';
import 'package:customer_flutter/core/tenant/mobile_bootstrap_controller.dart';
import 'package:customer_flutter/core/theme/app_theme.dart';
import 'package:customer_flutter/features/results/data/draw_broadcast_repository.dart';
import 'package:customer_flutter/features/results/data/result_models.dart';
import 'package:customer_flutter/features/results/data/result_repository.dart';
import 'package:customer_flutter/features/results/presentation/waiting_result_screen.dart';
import 'package:customer_flutter/shared/widgets/app_alert.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  testWidgets('waiting result shows placeholder numbers and live section', (
    tester,
  ) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 568);
    addTearDown(tester.view.reset);
    final currentGame = CurrentGame(
      id: 'game_1',
      name: 'งวดวันที่ 1 ก.ค. 2569',
      status: 'closed',
      drawAt: '2026-07-01T16:00:00+07:00',
    );

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          drawBroadcastProvider.overrideWith(
            (_) async => const DrawBroadcastFeed(
              current: DrawBroadcast(
                gameName: 'งวดถ่ายทอดสด',
                drawAt: '2026-07-01T16:00:00+07:00',
                videoId: 'dQw4w9WgXcQ',
                isLive: true,
              ),
            ),
          ),
          currentResultProvider.overrideWith((_) async {
            return RewardResultBundle(
              currentGame: currentGame,
              selectedResult: currentGame.toPendingRewardGame(),
              history: const [],
            );
          }),
          mobileBootstrapProvider.overrideWith((_) async {
            return MobileBootstrap.fromJson(const {
              'site': {'display_name': 'Alpha Lucky Shop'},
              'mobile': {'lottery_product_label': 'L6'},
              'live': {
                'waiting_result_youtube_embed_url':
                    'https://www.youtube.com/embed/M7lc1UVf-VE',
                'source': 'tenant_override',
              },
            });
          }),
          waitingResultPlayerBuilderProvider.overrideWithValue(
            (videoId) => AspectRatio(
              key: ValueKey('waiting-result-player-$videoId'),
              aspectRatio: 16 / 9,
              child: Text(videoId),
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
          home: const WaitingResultScreen(),
        ),
      ),
    );

    await tester.pumpAndSettle();

    expect(_text('หมดเวลาจำหน่ายสลากแล้ว'), findsOneWidget);
    expect(
      find.image(
        const AssetImage('assets/branding/siamblend_horizontal_logo.png'),
      ),
      findsOneWidget,
    );
    expect(_text('L6'), findsNothing);
    expect(_text('Alpha Lucky Shop'), findsNothing);
    expect(tester.takeException(), isNull);
    expect(_text('รอประกาศผลรางวัล'), findsOneWidget);
    expect(_text('xxxxxx'), findsOneWidget);
    expect(_text('xx'), findsOneWidget);
    expect(_text('ผลรางวัลนี้เป็นผลแสดงสดอย่างไม่เป็นทางการ'), findsNothing);

    await tester.drag(
      find.byType(SingleChildScrollView),
      const Offset(0, -500),
      warnIfMissed: false,
    );
    await tester.pumpAndSettle();

    expect(_text('ถ่ายทอดสดประกาศผล'), findsOneWidget);
    expect(
      find.byKey(const ValueKey('waiting-result-player-dQw4w9WgXcQ')),
      findsOneWidget,
    );
  });

  testWidgets('waiting result shows live empty state when not configured', (
    tester,
  ) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          drawBroadcastProvider.overrideWith(
            (_) async => const DrawBroadcastFeed(),
          ),
          currentResultProvider.overrideWith((_) async {
            return const RewardResultBundle(
              currentGame: null,
              selectedResult: null,
              history: [],
            );
          }),
          mobileBootstrapProvider.overrideWith((_) async {
            return MobileBootstrap.fromJson(const {
              'site': <String, dynamic>{},
            });
          }),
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
          home: const WaitingResultScreen(),
        ),
      ),
    );

    await tester.pumpAndSettle();

    expect(_text('xxxxxx'), findsOneWidget);

    await tester.drag(
      find.byType(SingleChildScrollView),
      const Offset(0, -500),
      warnIfMissed: false,
    );
    await tester.pumpAndSettle();

    expect(_text('ระบบจะแสดงถ่ายทอดสดเมื่อพร้อมใช้งาน'), findsOneWidget);
    expect(_text('เปิดถ่ายทอดสด'), findsNothing);
  });

  testWidgets('broadcast shortcut shows current live and three replay links', (
    tester,
  ) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 790);
    addTearDown(tester.view.reset);
    final launcher = _RecordingLauncher();
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          customerLinkLauncherProvider.overrideWithValue(launcher),
          drawBroadcastProvider.overrideWith(
            (_) async => DrawBroadcastFeed.fromJson({
              'current': {
                'status': 'live',
                'game_name': 'งวดปัจจุบัน',
                'youtube_url': 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
              },
              'history': [
                for (var index = 1; index <= 4; index++)
                  {
                    'status': 'replay',
                    'game_name': 'งวดย้อนหลัง $index',
                    'youtube_url':
                        'https://www.youtube.com/watch?v=aaaaaaaaaa$index',
                  },
              ],
            }),
          ),
          waitingResultPlayerBuilderProvider.overrideWithValue(
            (videoId) => AspectRatio(aspectRatio: 16 / 9, child: Text(videoId)),
          ),
          mobileBootstrapProvider.overrideWith(
            (_) async => MobileBootstrap.fromJson(const {}),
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
          home: const WaitingResultScreen(broadcastOnly: true),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(_text('LIVE'), findsOneWidget);
    expect(_text('งวดปัจจุบัน'), findsOneWidget);
    expect(_text('หมดเวลาจำหน่ายสลากแล้ว'), findsNothing);
    expect(_text('dQw4w9WgXcQ'), findsOneWidget);
    expect(_text('ถ่ายทอดสดย้อนหลัง'), findsOneWidget);
    expect(_text('งวดย้อนหลัง 3'), findsOneWidget);
    expect(_text('งวดย้อนหลัง 4'), findsNothing);

    await tester.ensureVisible(_text('งวดย้อนหลัง 2'));
    await tester.tap(_text('งวดย้อนหลัง 2'));
    expect(
      launcher.opened?.toString(),
      'https://www.youtube.com/watch?v=aaaaaaaaaa2',
    );
    expect(tester.takeException(), isNull);
  });

  test('draw broadcast rejects noncanonical video links', () {
    expect(
      DrawBroadcast.fromJson({
        'youtube_url': 'https://example.com/watch?v=dQw4w9WgXcQ',
      }),
      isNull,
    );
  });

  test('waiting result ignores a resolved reward from another game', () {
    final current = CurrentGame(
      id: 'current',
      name: 'Current draw',
      status: 'closed',
      drawAt: '2026-07-16T16:00:00+07:00',
    );
    final other = RewardResultGame.fromPublicSummary({
      'game_id': 'other',
      'status': 'published',
      'prizes': [
        {'prize_type': 'first_prize', 'prize_number': '123456'},
      ],
    });
    final bundle = RewardResultBundle(
      currentGame: current,
      selectedResult: other,
      history: const [],
    );

    expect(waitingResultHasCurrentReward(bundle), isFalse);
    expect(waitingResultDisplayGame(bundle).id, 'current');
  });

  testWidgets('waiting result consumes sale closed query like Nuxt', (
    tester,
  ) async {
    final router = GoRouter(
      initialLocation: '/waiting-result?sale_closed=1',
      routes: [
        GoRoute(
          path: '/waiting-result',
          builder: (context, state) => WaitingResultScreen(
            showSaleClosedNotice:
                state.uri.queryParameters['sale_closed'] == '1',
          ),
        ),
      ],
    );

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          drawBroadcastProvider.overrideWith(
            (_) async => const DrawBroadcastFeed(),
          ),
          currentResultProvider.overrideWith((_) async {
            return const RewardResultBundle(
              currentGame: null,
              selectedResult: null,
              history: [],
            );
          }),
          mobileBootstrapProvider.overrideWith((_) async {
            return MobileBootstrap.fromJson(const {
              'site': <String, dynamic>{},
            });
          }),
        ],
        child: MaterialApp.router(
          locale: fallbackCustomerLocale,
          supportedLocales: supportedCustomerLocales,
          localizationsDelegates: const [
            CustomerLocalizations.delegate,
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          theme: AppTheme.light(),
          routerConfig: router,
          builder: (context, child) {
            return AppAlertHost(child: child ?? const SizedBox.shrink());
          },
        ),
      ),
    );

    await tester.pumpAndSettle();

    expect(
      router.routeInformationProvider.value.uri.toString(),
      '/waiting-result',
    );
    expect(_text('หมดเวลาจำหน่ายสลากแล้ว'), findsNWidgets(2));
    expect(
      _text('ระบบพาไปหน้ารอออกผลแล้ว กรุณาตรวจผลรางวัลหลังประกาศผล'),
      findsOneWidget,
    );
    expect(
      find.byKey(const ValueKey('app-alert-close-button')),
      findsOneWidget,
    );
  });

  testWidgets('waiting result alias keeps its route after consuming notice', (
    tester,
  ) async {
    final router = GoRouter(
      initialLocation: '/wait-result?sale_closed=1',
      routes: [
        GoRoute(
          path: '/wait-result',
          builder: (context, state) => WaitingResultScreen(
            showSaleClosedNotice:
                state.uri.queryParameters['sale_closed'] == '1',
            routePath: state.uri.path,
          ),
        ),
      ],
    );

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          drawBroadcastProvider.overrideWith(
            (_) async => const DrawBroadcastFeed(),
          ),
          currentResultProvider.overrideWith((_) async {
            return const RewardResultBundle(
              currentGame: null,
              selectedResult: null,
              history: [],
            );
          }),
          mobileBootstrapProvider.overrideWith((_) async {
            return MobileBootstrap.fromJson(const {
              'site': <String, dynamic>{},
            });
          }),
        ],
        child: MaterialApp.router(
          locale: fallbackCustomerLocale,
          supportedLocales: supportedCustomerLocales,
          localizationsDelegates: const [
            CustomerLocalizations.delegate,
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          theme: AppTheme.light(),
          routerConfig: router,
          builder: (context, child) {
            return AppAlertHost(child: child ?? const SizedBox.shrink());
          },
        ),
      ),
    );

    await tester.pumpAndSettle();

    expect(router.routeInformationProvider.value.uri.path, '/wait-result');
    expect(router.routeInformationProvider.value.uri.query, isEmpty);
  });
}

Finder _text(String value) => find.text(value, skipOffstage: false);

class _RecordingLauncher extends CustomerLinkLauncher {
  Uri? opened;

  @override
  Future<bool> openExternal(
    Uri uri, {
    bool preferSameWindowInLine = false,
  }) async {
    opened = uri;
    return true;
  }
}
