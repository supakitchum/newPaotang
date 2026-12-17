import 'dart:async';

import 'package:customer_flutter/shared/services/home_news_preloader.dart';
import 'package:customer_flutter/core/auth/auth_token_store.dart';
import 'package:customer_flutter/core/auth/auth_controller.dart';
import 'package:customer_flutter/core/auth/auth_repository.dart';
import 'package:customer_flutter/core/config/app_config.dart';
import 'package:customer_flutter/core/i18n/app_locale.dart';
import 'package:customer_flutter/core/i18n/customer_localizations.dart';
import 'package:customer_flutter/core/network/api_client.dart';
import 'package:customer_flutter/core/security/biometric_auth_service.dart';
import 'package:customer_flutter/core/tenant/mobile_bootstrap_controller.dart';
import 'package:customer_flutter/core/theme/app_theme.dart';
import 'package:customer_flutter/features/activities/data/activity_models.dart';
import 'package:customer_flutter/features/activities/data/activity_repository.dart';
import 'package:customer_flutter/features/home/presentation/home_screen.dart';
import 'package:customer_flutter/features/news/data/news_models.dart';
import 'package:customer_flutter/features/news/data/news_repository.dart';
import 'package:customer_flutter/features/notifications/data/customer_notification_repository.dart';
import 'package:customer_flutter/features/results/data/draw_broadcast_repository.dart';
import 'package:customer_flutter/features/results/data/result_models.dart';
import 'package:customer_flutter/features/results/data/result_repository.dart';
import 'package:customer_flutter/features/support/data/support_repository.dart';
import 'package:customer_flutter/features/wallet/data/wallet_models.dart';
import 'package:customer_flutter/features/wallet/data/wallet_repository.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  testWidgets(
    'home keeps a valid accessibility tree through carousel and rotation',
    (tester) async {
      final semantics = tester.ensureSemantics();
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(1032, 1376);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      await _pumpHome(tester, activities: _activityFixtures);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tester.ensureVisible(
        find.byKey(const ValueKey('home-news-slideshow')),
      );
      await tester.pumpAndSettle();
      for (var i = 0; i < 3; i++) {
        await tester.pump(const Duration(seconds: 6));
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
      }
      tester.view.physicalSize = const Size(1376, 1032);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      semantics.dispose();
    },
  );

  test('home news selects full resolution only for wide viewports', () {
    final item = NewsItem.fromJson({
      'id': 'responsive',
      'image_thumb_url': 'https://news.test/thumb.webp',
      'image_full_url': 'https://news.test/full.webp',
    });
    expect(homeNewsCoverUrl(item, viewportWidth: 390), item.coverUrl);
    expect(homeNewsCoverUrl(item, viewportWidth: 768), item.detailImageUrl);
    expect(homeNewsCoverUrl(item, viewportWidth: 1366), item.detailImageUrl);
    final fallback = NewsItem.fromJson({
      'id': 'fallback',
      'cover_url': 'https://news.test/cover.webp',
    });
    expect(homeNewsCoverUrl(fallback, viewportWidth: 1024), fallback.coverUrl);
  });

  for (final size in const [
    Size(320, 568),
    Size(390, 844),
    Size(768, 1024),
    Size(1032, 1376),
    Size(1376, 1032),
  ]) {
    testWidgets('home activity and news fit the content column at $size', (
      tester,
    ) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      await _pumpHome(tester, activities: _activityFixtures);
      await tester.pumpAndSettle();
      final slide = find.byKey(const ValueKey('home-news-slideshow'));
      await tester.ensureVisible(slide);
      await tester.pumpAndSettle();
      final slideRect = tester.getRect(slide);
      final resultRect = tester.getRect(
        find.byKey(const ValueKey('home-result-section')),
      );
      expect(slideRect.width, closeTo(resultRect.width, 0.1));
      expect(slideRect.left, closeTo(resultRect.left, 0.1));
      expect(slideRect.height, closeTo(slideRect.width * 9 / 16, 0.1));
      final activityRect = tester.getRect(
        find.byKey(const ValueKey('home-activities-carousel')),
      );
      expect(activityRect.left, closeTo(resultRect.left, 0.1));
      expect(activityRect.width, closeTo(resultRect.width, 0.1));
      final artworkRect = tester.getRect(
        find.byKey(const ValueKey('home-activity-artwork-activity_1')),
      );
      expect(artworkRect.width / artworkRect.height, closeTo(16 / 9, 0.01));
      if (size.width == 320) {
        expect(artworkRect.width, closeTo(activityRect.width, 0.1));
      }
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox.shrink());
    });
  }

  testWidgets('home hides wallet and lottery search when switched off', (
    tester,
  ) async {
    await _pumpHome(
      tester,
      activities: _activityFixtures,
      featureFlags: const {'customer_wallet': false, 'lottery_sales': false},
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('home-header-wallet')), findsNothing);
    expect(
      find.byKey(const ValueKey('home-lottery-search-button')),
      findsNothing,
    );
    expect(find.byKey(const ValueKey('home-result-section')), findsOneWidget);
    expect(
      find.byKey(const ValueKey('home-activities-carousel')),
      findsOneWidget,
    );
    expect(find.byKey(const ValueKey('home-news-slideshow')), findsOneWidget);
  });

  testWidgets('home news indicators wrap on a narrow display', (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 740);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    await _pumpHome(
      tester,
      news: List.generate(
        26,
        (index) => NewsItem.fromJson({'id': 'news_$index'}),
      ),
    );
    await tester.pumpAndSettle();
    final first = tester.getTopLeft(
      find.byKey(const ValueKey('home-news-indicator-active-0')),
    );
    final last = tester.getTopLeft(
      find.byKey(const ValueKey('home-news-indicator-25')),
    );
    expect(last.dy, greaterThan(first.dy));
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'first news image appears without waiting for a slow later image',
    (tester) async {
      final firstImage = Completer<void>();
      final laterImage = Completer<void>();
      final requested = <String>[];
      final news = [
        NewsItem.fromJson({
          'id': 'first',
          'cover_url': 'https://news.test/first.jpg',
        }),
        NewsItem.fromJson({
          'id': 'later',
          'cover_url': 'https://news.test/later.jpg',
        }),
      ];
      await _pumpHome(
        tester,
        news: news,
        imagePreloader: (_, items) {
          if (items.isEmpty) return Future.value();
          requested.add(items.first.id);
          return items.first.id == 'first'
              ? firstImage.future
              : laterImage.future;
        },
      );
      await tester.pumpAndSettle();
      expect(requested, ['first']);
      expect(
        find.byKey(const ValueKey('home-news-slideshow-preload')),
        findsOneWidget,
      );
      firstImage.complete();
      await tester.pumpAndSettle();
      expect(requested, ['first', 'later']);
      expect(laterImage.isCompleted, isFalse);
      expect(
        find.byKey(const ValueKey('home-news-active-first')),
        findsOneWidget,
      );
      expect(
        find.byKey(const ValueKey('home-news-slideshow-preload')),
        findsNothing,
      );
      laterImage.complete();
      await tester.pumpWidget(const SizedBox.shrink());
    },
  );

  testWidgets('news without a first cover does not wait for later covers', (
    tester,
  ) async {
    final laterImage = Completer<void>();
    await _pumpHome(
      tester,
      news: [
        NewsItem.fromJson({'id': 'no_cover', 'title': 'News without a cover'}),
        NewsItem.fromJson({
          'id': 'later',
          'cover_url': 'https://news.test/later.jpg',
        }),
      ],
      imagePreloader: (_, items) =>
          items.isEmpty ? Future.value() : laterImage.future,
    );
    await tester.pumpAndSettle();
    expect(laterImage.isCompleted, isFalse);
    expect(
      find.byKey(const ValueKey('home-news-active-no_cover')),
      findsOneWidget,
    );
    expect(
      find.byKey(const ValueKey('home-news-slideshow-preload')),
      findsNothing,
    );
    laterImage.complete();
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('home screen renders live result summary on the first page', (
    tester,
  ) async {
    await _pumpHome(tester, activities: _activityFixtures);

    await tester.pumpAndSettle();

    expect(find.text('ซื้อสลากดิจิทัล'), findsNothing);
    expect(find.text('สแกนซื้อสลากฯ'), findsNothing);
    expect(find.text('เริ่มซื้อสลากดิจิทัล'), findsOneWidget);
    expect(find.text('เข้าสู่ระบบ'), findsOneWidget);
    expect(find.text('สมัครใช้งาน'), findsOneWidget);
    expect(find.byKey(const ValueKey('home-fixed-navbar')), findsOneWidget);
    expect(find.text('ยอดเงินในกระเป๋า'), findsNothing);
    expect(find.text('0.00'), findsOneWidget);
    expect(find.text('80'), findsNothing);
    expect(find.text('บาท'), findsNothing);
    expect(find.byKey(const ValueKey('home-header-support')), findsOneWidget);

    expect(find.text('287184', skipOffstage: false), findsOneWidget);
    expect(find.text('48', skipOffstage: false), findsOneWidget);
    expect(find.text('434', skipOffstage: false), findsOneWidget);
    expect(find.text('758', skipOffstage: false), findsOneWidget);

    expect(find.text('ข่าวสาร', skipOffstage: false), findsWidgets);
    expect(find.text('ดูทั้งหมด', skipOffstage: false), findsNWidgets(2));
    expect(find.byKey(const ValueKey('home-news-slideshow')), findsOneWidget);
    expect(
      find.byKey(const ValueKey('home-news-slide-news_1')),
      findsOneWidget,
    );
    expect(find.text('ประกาศปิดปรับปรุง', skipOffstage: false), findsNothing);
    expect(find.byIcon(Icons.close), findsNothing);
    expect(
      tester.getTopLeft(find.byKey(const ValueKey('home-result-section'))).dy,
      lessThan(
        tester
            .getTopLeft(find.byKey(const ValueKey('home-activities-section')))
            .dy,
      ),
    );
  });

  testWidgets('home news slideshow advances automatically', (tester) async {
    await _pumpHome(
      tester,
      news: const [
        NewsItem(
          id: 'news_slide_1',
          title: 'ข่าวสไลด์หนึ่ง',
          summary: '',
          body: '',
          slug: 'news-slide-one',
          url: '',
          coverUrl: '',
          publishedAt: '2026-07-17T10:00:00+07:00',
        ),
        NewsItem(
          id: 'news_slide_2',
          title: 'ข่าวสไลด์สอง',
          summary: '',
          body: '',
          slug: 'news-slide-two',
          url: '',
          coverUrl: '',
          publishedAt: '2026-07-17T11:00:00+07:00',
        ),
      ],
    );
    await tester.pumpAndSettle();

    expect(
      find.byKey(const ValueKey('home-news-indicator-active-0')),
      findsOneWidget,
    );

    await tester.pump(const Duration(seconds: 5, milliseconds: 1));

    expect(
      find.byKey(const ValueKey('home-news-indicator-active-1')),
      findsOneWidget,
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('home screen keeps the hero usable on narrow mobile viewports', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await _pumpHome(tester);
    await tester.pumpAndSettle();

    expect(find.text('ซื้อสลากดิจิทัล'), findsNothing);
    expect(find.text('ค้นหาเลขเด็ด'), findsOneWidget);
    final searchButton = find.byKey(
      const ValueKey('home-lottery-search-button'),
    );
    expect(searchButton, findsOneWidget);
    expect(
      find.descendant(of: searchButton, matching: find.byType(TextField)),
      findsNothing,
    );
    for (var digit = 1; digit <= 6; digit++) {
      expect(
        find.byKey(ValueKey('home-lottery-search-placeholder-$digit')),
        findsOneWidget,
      );
    }
    final sheet = tester.getRect(
      find.byKey(const ValueKey('home-content-sheet')),
    );
    expect(sheet.bottom, greaterThanOrEqualTo(780));

    final headerFinder = find.byKey(const ValueKey('home-scroll-header'));
    final navbarFinder = find.byKey(const ValueKey('home-fixed-navbar'));
    final initialHeaderRect = tester.getRect(headerFinder);
    final initialNavbarRect = tester.getRect(navbarFinder);
    await tester.drag(
      find.byKey(const ValueKey('home-page-scroll')),
      const Offset(0, -240),
    );
    await tester.pumpAndSettle();

    expect(tester.getRect(headerFinder).top, lessThan(initialHeaderRect.top));
    expect(tester.getRect(navbarFinder).top, initialNavbarRect.top);
    expect(
      tester.getTopLeft(find.byKey(const ValueKey('home-content-sheet'))).dy,
      lessThan(sheet.top),
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('home shows the API sale cutoff notice only on draw day', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await _pumpHome(
      tester,
      currentGame: const CurrentGame(
        id: 'draw-day-game',
        name: 'งวดวันที่ 16 ก.ค. 2569',
        status: 'open',
        drawAt: '2026-07-16T16:00:00+07:00',
        saleCloseAt: '2026-07-16T14:00:00+07:00',
        serverTime: '2026-07-16T12:20:00+07:00',
      ),
    );
    await tester.pumpAndSettle();

    expect(
      find.byKey(const ValueKey('home-draw-day-sale-notice')),
      findsOneWidget,
    );
    expect(find.textContaining('14:00', findRichText: true), findsOneWidget);
    final noticeRect = tester.getRect(
      find.byKey(const ValueKey('home-draw-day-sale-notice')),
    );
    final contentSheetRect = tester.getRect(
      find.byKey(const ValueKey('home-content-sheet')),
    );
    expect(contentSheetRect.top - noticeRect.bottom, lessThan(80));

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump();

    await _pumpHome(
      tester,
      currentGame: const CurrentGame(
        id: 'before-draw-game',
        name: 'งวดวันที่ 16 ก.ค. 2569',
        status: 'open',
        drawAt: '2026-07-16T16:00:00+07:00',
        saleCloseAt: '2026-07-16T14:00:00+07:00',
        serverTime: '2026-07-15T12:20:00+07:00',
      ),
    );
    await tester.pumpAndSettle();

    expect(
      find.byKey(const ValueKey('home-draw-day-sale-notice')),
      findsNothing,
    );

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump();

    await _pumpHome(
      tester,
      currentGame: const CurrentGame(
        id: 'closed-draw-day-game',
        name: 'งวดวันที่ 16 ก.ค. 2569',
        status: 'open',
        drawAt: '2026-07-16T16:00:00+07:00',
        saleCloseAt: '2026-07-16T14:00:00+07:00',
        serverTime: '2026-07-16T14:00:01+07:00',
      ),
    );
    await tester.pumpAndSettle();

    expect(
      find.byKey(const ValueKey('home-draw-day-sale-notice')),
      findsNothing,
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'home shows the latest resolved result while current draw sells',
    (tester) async {
      final currentGame = const CurrentGame(
        id: 'game_current',
        name: 'งวดวันที่ 1 ส.ค. 2569',
        status: 'open',
        drawAt: '2026-08-01T16:00:00+07:00',
        saleStartAt: '2026-07-17T06:00:00+07:00',
        saleCloseAt: '2026-08-01T14:00:00+07:00',
        serverTime: '2026-07-22T10:00:00+07:00',
      );
      final latestResolved = RewardResultGame.fromPublicSummary({
        'game_id': 'game_previous',
        'game_name': 'งวดวันที่ 16 ก.ค. 2569',
        'status': 'published',
        'official_status': 'published',
        'draw_at': '2026-07-16T16:00:00+07:00',
        'prizes': [
          {'prize_type': 'first_prize', 'prize_number': '654321'},
          {'prize_type': 'back2', 'prize_number': '45'},
          {'prize_type': 'front3', 'prize_number': '123'},
          {'prize_type': 'back3', 'prize_number': '789'},
        ],
      });

      await _pumpHome(
        tester,
        resultBundle: RewardResultBundle(
          currentGame: currentGame,
          selectedResult: currentGame.toPendingRewardGame(),
          history: [latestResolved],
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('654321', skipOffstage: false), findsOneWidget);
      expect(find.text('45', skipOffstage: false), findsOneWidget);
      expect(
        find.textContaining('16 ก.ค. 2569', findRichText: true),
        findsOneWidget,
      );
    },
  );

  testWidgets('home activities use an image-only carousel on wide viewports', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1200, 900);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await _pumpHome(tester, activities: _activityFixtures);
    await tester.pumpAndSettle();

    final activityCarousel = find.byKey(
      const ValueKey('home-activities-carousel'),
    );

    expect(activityCarousel, findsOneWidget);
    expect(find.text('กิจกรรมที่ 1'), findsNothing);
    expect(find.text('กิจกรรมที่ 2'), findsNothing);
    expect(find.text('แผงเลขนำโชค'), findsWidgets);
    expect(find.text('มีสิทธิ์'), findsOneWidget);
    expect(
      find.byKey(const ValueKey('home-activity-card-activity_1')),
      findsOneWidget,
    );
    expect(
      find.byKey(const ValueKey('home-activity-card-activity_2')),
      findsOneWidget,
    );
    expect(
      find.byKey(const ValueKey('home-activity-card-activity_3')),
      findsOneWidget,
    );

    final carouselRect = tester.getRect(activityCarousel);
    expect(carouselRect.width, closeTo(920, 1));
    expect(carouselRect.left, greaterThan(100));
    expect(carouselRect.right, lessThan(1100));
    final artwork = tester.getRect(
      find.byKey(const ValueKey('home-activity-artwork-activity_1')),
    );
    expect(artwork.width / artwork.height, closeTo(16 / 9, 0.01));
    expect(artwork.width, closeTo(300, 1));
    final rightsBadge = tester.getRect(
      find.byKey(const ValueKey('home-activity-rights-activity_1')),
    );
    expect(artwork.right - rightsBadge.right, closeTo(8, 1));
    expect(tester.takeException(), isNull);
  });

  testWidgets('authenticated home shows header wallet without the old panel', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(800, 1200);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final router = GoRouter(
      initialLocation: '/',
      routes: [
        GoRoute(path: '/', builder: (context, state) => const HomeScreen()),
        GoRoute(
          path: '/my-wallet',
          builder: (context, state) => _RouteEcho(uri: state.uri),
        ),
      ],
    );
    addTearDown(router.dispose);

    await _pumpHomeRouter(tester, router);
    await tester.pumpAndSettle();

    expect(find.text('ยอดเงินในกระเป๋า', skipOffstage: false), findsNothing);
    expect(find.text('2,240.00', skipOffstage: false), findsOneWidget);
    expect(find.text('เติมเงิน', skipOffstage: false), findsNothing);
    expect(find.text('เข้าสู่ระบบ', skipOffstage: false), findsNothing);

    await tester.tap(find.byKey(const ValueKey('home-header-wallet')));
    await tester.pumpAndSettle();

    expect(find.text('/my-wallet'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('home lottery search field opens the buy route', (tester) async {
    tester.view.physicalSize = const Size(800, 1200);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final router = GoRouter(
      initialLocation: '/',
      routes: [
        GoRoute(path: '/', builder: (context, state) => const HomeScreen()),
        GoRoute(
          path: '/buy',
          builder: (context, state) => _RouteEcho(uri: state.uri),
        ),
      ],
    );
    addTearDown(router.dispose);

    await _pumpHomeRouter(tester, router);
    await tester.pumpAndSettle();

    expect(find.text('ซื้อสลากดิจิทัล'), findsNothing);
    expect(find.text('สแกนซื้อสลากฯ'), findsNothing);

    await tester.tap(
      find.byKey(const ValueKey('home-lottery-search-placeholder-1')),
    );
    await tester.pumpAndSettle();

    expect(router.routerDelegate.currentConfiguration.uri.toString(), '/buy');
    expect(find.text('/buy'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('home notification bell caps unread badge and opens inbox', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final router = GoRouter(
      initialLocation: '/',
      routes: [
        GoRoute(path: '/', builder: (context, state) => const HomeScreen()),
        GoRoute(
          path: '/notifications',
          builder: (context, state) => _RouteEcho(uri: state.uri),
        ),
      ],
    );
    addTearDown(router.dispose);

    await _pumpHomeRouter(tester, router, notificationUnreadCount: 123);
    await tester.pumpAndSettle();

    expect(
      find.byKey(const ValueKey('home-header-notification-badge')),
      findsOneWidget,
    );
    expect(find.text('99+'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('home-header-notifications')));
    await tester.pumpAndSettle();

    expect(find.text('/notifications'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('home engagement cards preserve Nuxt activity and news routes', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(800, 1400);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final router = GoRouter(
      initialLocation: '/',
      routes: [
        GoRoute(path: '/', builder: (context, state) => const HomeScreen()),
        GoRoute(
          path: '/activities/:slug',
          builder: (context, state) => _RouteEcho(uri: state.uri),
        ),
        GoRoute(
          path: '/campaign/special',
          builder: (context, state) => _RouteEcho(uri: state.uri),
        ),
      ],
    );
    addTearDown(router.dispose);

    await _pumpHomeRouter(
      tester,
      router,
      activities: const [
        ActivityItem(
          id: 'activity_spaced',
          name: 'กิจกรรม slug เว้นวรรค',
          slug: 'summer sale',
          type: 'lucky_board',
          imageUrl: '',
          conditionText: 'ทุก 10 ใบ ได้ 1 สิทธิ์',
          remainingNumbers: 88,
          hasRight: true,
          estimatedCashbackAmount: 0,
        ),
      ],
      news: const [
        NewsItem(
          id: 'news_url',
          title: 'ข่าว URL ภายใน',
          summary: 'เปิดจาก url ที่ backend ส่งมา',
          body: '',
          slug: 'fallback-news',
          url: '/campaign/special?ref=home',
          coverUrl: '',
          publishedAt: '2026-06-08T13:14:00+07:00',
        ),
      ],
    );
    await tester.pumpAndSettle();

    final activityCard = find.byKey(
      const ValueKey('home-activity-card-activity_spaced'),
    );
    await tester.ensureVisible(activityCard);
    await tester.tap(activityCard);
    await tester.pumpAndSettle();

    expect(find.text('/activities/summer%20sale'), findsOneWidget);

    router.go('/');
    await tester.pumpAndSettle();

    final newsSlide = find.byKey(const ValueKey('home-news-slide-news_url'));
    await tester.drag(
      find.byKey(const ValueKey('home-page-scroll')),
      const Offset(0, -360),
    );
    await tester.pumpAndSettle();
    await tester.ensureVisible(newsSlide);
    await tester.tap(newsSlide);
    await tester.pumpAndSettle();

    expect(find.text('/campaign/special?ref=home'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  const sellingGame = CurrentGame(
    id: 'current',
    name: 'งวดทดสอบ',
    status: 'open',
    drawAt: '2026-12-30T16:00:00+07:00',
    serverTime: '2026-12-17T09:00:00+07:00',
  );
  for (final member in [true, false]) {
    for (final sales in [true, false]) {
      for (final wallet in [true, false]) {
        testWidgets('Siamblend member=$member sales=$sales wallet=$wallet', (
          tester,
        ) async {
          tester.view.devicePixelRatio = 1;
          addTearDown(tester.view.resetDevicePixelRatio);
          addTearDown(tester.view.resetPhysicalSize);
          final router = GoRouter(
            routes: [
              GoRoute(path: '/', builder: (_, _) => const HomeScreen()),
              GoRoute(
                path: '/buy/search',
                builder: (_, state) => _RouteEcho(uri: state.uri),
              ),
            ],
          );
          addTearDown(router.dispose);
          await _pumpHomeRouter(
            tester,
            router,
            config: _siamblendConfig,
            member: member,
            featureFlags: {'lottery_sales': sales, 'customer_wallet': wallet},
            resultBundle: RewardResultBundle(
              currentGame: sellingGame,
              history: const [],
              selectedResult: RewardResultGame.fromPublicSummary({
                'game_id': 'previous',
                'status': 'published',
                'official_status': 'published',
                'draw_at': '2026-12-16T16:00:00+07:00',
                'prizes': [
                  {'prize_type': 'first_prize', 'prize_number': '011781'},
                ],
              }),
            ),
          );
          for (final size in const [
            Size(320, 690),
            Size(375, 812),
            Size(390, 844),
            Size(768, 1024),
            Size(960, 820),
            Size(1280, 720),
            Size(1280, 800),
          ]) {
            tester.view.physicalSize = size;
            await tester.pumpAndSettle();
            expect(
              find.byKey(const ValueKey('home-header-wallet')),
              wallet ? findsOneWidget : findsNothing,
            );
            expect(
              find.text('เข้าสู่ระบบ'),
              member ? findsNothing : findsOneWidget,
            );
            expect(
              find.text('เปิดขายงวดนี้'),
              sales ? findsOneWidget : findsNothing,
            );
            expect(
              find.textContaining('30 ธ.ค.'),
              sales ? findsOneWidget : findsNothing,
            );
            expect(find.textContaining('16 ธ.ค.'), findsOneWidget);
            expect(find.text('011781'), findsOneWidget);
            final prizes = tester.getRect(
              find.byKey(const ValueKey('home-result-section')),
            );
            final shortcuts = tester.getRect(
              find.byKey(const ValueKey('siamblend-home-shortcuts')),
            );
            final news = tester.getRect(
              find.byKey(const ValueKey('siamblend-home-news-rail')),
            );
            expect(prizes.left, news.left);
            expect(prizes.right, news.right);
            expect(shortcuts.left, news.left);
            expect(shortcuts.right, news.right);
            expect(prizes.bottom, lessThanOrEqualTo(shortcuts.top));
            expect(shortcuts.bottom, lessThan(news.top));
            expect(find.byType(TextField), findsNothing);
            expect(find.text('ค้นหาเลข'), findsNothing);
            expect(find.text('สลากฯ ทั้งหมด'), findsNothing);
            expect(
              find.byKey(const ValueKey('home-lottery-search-button')),
              sales ? findsOneWidget : findsNothing,
            );
            expect(tester.takeException(), isNull);
          }
          tester.view.physicalSize = const Size(320, 690);
          tester.platformDispatcher.textScaleFactorTestValue = 1.6;
          addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
          await tester.pumpAndSettle();
          expect(tester.takeException(), isNull);
          tester.platformDispatcher.clearTextScaleFactorTestValue();
          await tester.pumpAndSettle();
          if (sales) {
            for (final index in [1, 3, 6]) {
              await tester.tap(
                find.byKey(ValueKey('home-lottery-search-placeholder-$index')),
              );
              await tester.pumpAndSettle();
              expect(find.text('/buy/search'), findsOneWidget);
              router.pop();
              await tester.pumpAndSettle();
            }
          }
        });
      }
    }
  }

  testWidgets(
    'Siamblend creator and dream shortcuts work while sales and wallet are disabled',
    (tester) async {
      final router = GoRouter(
        routes: [
          GoRoute(path: '/', builder: (_, _) => const HomeScreen()),
          GoRoute(
            path: '/creators',
            builder: (_, state) => _RouteEcho(uri: state.uri),
          ),
          GoRoute(
            path: '/dreams',
            builder: (_, state) => _RouteEcho(uri: state.uri),
          ),
        ],
      );
      addTearDown(router.dispose);
      await _pumpHomeRouter(
        tester,
        router,
        config: _siamblendConfig,
        featureFlags: const {'lottery_sales': false, 'customer_wallet': false},
      );
      await tester.pumpAndSettle();
      for (final id in ['dreams', 'creators']) {
        final link = find.byKey(ValueKey('siamblend-shortcut-$id'));
        await tester.ensureVisible(link);
        await tester.tap(link);
        await tester.pumpAndSettle();
        expect(find.text('/$id'), findsOneWidget);
        router.pop();
        await tester.pumpAndSettle();
      }
    },
  );

  testWidgets(
    'Siamblend closed home orders prizes, guest actions, shortcuts and news',
    (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(320, 820);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      await _pumpHome(
        tester,
        config: _siamblendConfig,
        broadcast: const DrawBroadcastFeed(
          current: DrawBroadcast(
            gameName: 'งวดปัจจุบัน',
            drawAt: null,
            videoId: 'M7lc1UVf-VE',
            isLive: true,
          ),
        ),
        activities: _activityFixtures,
        news: List.generate(
          6,
          (index) => NewsItem.fromJson({
            'id': 'news_$index',
            'title': index == 1
                ? 'เลขดัง'
                : 'วิธีอ่านผลสลากกินแบ่งรัฐบาลและตรวจรางวัลให้ตรงกับงวด',
            'slug': 'lottery-news-$index',
            if (index == 0) ...{
              'image_thumb_url': 'https://news.test/lottery-thumb.jpg',
              'image_full_url': 'https://news.test/lottery-full.jpg',
            },
            if (index != 2) 'published_at': '2026-12-08T10:00:00+07:00',
          }),
        ),
        featureFlags: const {'customer_wallet': false, 'lottery_sales': false},
      );
      await tester.pumpAndSettle();

      final shortcuts = find.byKey(const ValueKey('siamblend-home-shortcuts'));
      final rail = find.byKey(const ValueKey('siamblend-home-news-rail'));
      await tester.ensureVisible(rail);
      await tester.pumpAndSettle();
      expect(
        find.descendant(of: shortcuts, matching: find.byType(Image)),
        findsNWidgets(6),
      );
      expect(find.text('เจ้าแม่และสำนัก'), findsOneWidget);
      expect(find.text('ถ่ายทอดสด'), findsOneWidget);
      expect(
        find.descendant(
          of: find.byKey(const ValueKey('siamblend-shortcut-live')),
          matching: find.text('LIVE'),
        ),
        findsOneWidget,
      );
      expect(find.text('ข่าวหวย'), findsOneWidget);
      expect(find.byKey(const ValueKey('home-news-slideshow')), findsNothing);
      expect(
        find.byKey(const ValueKey('home-lottery-search-button')),
        findsNothing,
      );
      expect(
        tester.getRect(shortcuts).bottom,
        lessThan(tester.getRect(rail).top),
      );
      expect(
        tester.getRect(rail).bottom,
        lessThan(
          tester
              .getRect(find.byKey(const ValueKey('home-activities-section')))
              .top,
        ),
      );

      final first = find.byKey(const ValueKey('home-news-slide-news_0'));
      final second = find.byKey(const ValueKey('home-news-slide-news_1'));
      final railRect = tester.getRect(rail);
      expect(tester.getSize(first).width, lessThan(railRect.width / 2));
      expect(tester.getTopLeft(second).dy, tester.getTopLeft(first).dy);
      expect(railRect.contains(tester.getCenter(second)), isTrue);
      final cover = find
          .descendant(of: first, matching: find.byType(Image))
          .first;
      expect(
        tester.widget<Image>(cover).image,
        const NetworkImage('https://news.test/lottery-thumb.jpg'),
      );
      expect(tester.getTopLeft(cover), tester.getTopLeft(first));
      expect(tester.getSize(cover).width, tester.getSize(first).width);
      expect(
        tester.getSize(cover).height,
        greaterThan(tester.getSize(first).height / 2),
      );
      expect(
        tester.getBottomLeft(cover).dy,
        lessThan(
          tester
              .getTopLeft(
                find.descendant(of: first, matching: find.byType(Text)).first,
              )
              .dy,
        ),
      );
      final fallback = find.descendant(
        of: second,
        matching: find.byType(Image),
      );
      expect(tester.widget<Image>(fallback).image, isA<AssetImage>());
      expect(tester.getSize(cover).aspectRatio, closeTo(3 / 2, 0.001));
      expect(tester.getSize(fallback), tester.getSize(cover));
      expect(tester.getSize(second).height, tester.getSize(first).height);
      expect(
        tester.getTopLeft(find.text('เลขดัง')).dy,
        tester
            .getTopLeft(
              find.descendant(of: first, matching: find.byType(Text)).last,
            )
            .dy,
      );
      expect(find.byType(TextField), findsNothing);
      expect(find.text('เริ่มซื้อสลากดิจิทัล'), findsNothing);
      expect(
        tester
            .getBottomLeft(find.byKey(const ValueKey('home-result-section')))
            .dy,
        lessThan(tester.getTopLeft(find.text('เข้าสู่ระบบ')).dy),
      );

      final previous = find.byTooltip('ข่าวก่อนหน้า');
      final next = find.byTooltip('ข่าวถัดไป');
      final initialLeft = tester.getTopLeft(second).dx;
      await tester.drag(rail, const Offset(-132, 0));
      await tester.pumpAndSettle();
      final afterDrag = tester.getTopLeft(second).dx;
      expect(afterDrag, lessThan(initialLeft));
      await tester.ensureVisible(previous);
      await tester.tap(previous);
      await tester.pumpAndSettle();
      expect(tester.getTopLeft(second).dx, greaterThan(afterDrag));
      await tester.tap(next);
      await tester.pumpAndSettle();
      expect(tester.getTopLeft(second).dx, lessThan(initialLeft));

      tester.view.physicalSize = const Size(1280, 720);
      await tester.pumpAndSettle();
      expect(tester.getSize(second).width, greaterThan(200));
      expect(tester.getSize(fallback).height, greaterThan(140));
      expect(
        tester.widget<Image>(cover).image,
        const NetworkImage('https://news.test/lottery-full.jpg'),
      );
      final noDateCover = find.descendant(
        of: find.byKey(const ValueKey('home-news-slide-news_2')),
        matching: find.byType(Image),
      );
      expect(tester.getSize(fallback), tester.getSize(cover));
      expect(tester.getSize(noDateCover), tester.getSize(cover));
      expect(next, findsOneWidget);
      expect(tester.getTopLeft(first).dy, tester.getTopLeft(second).dy);
      expect(
        tester.getTopLeft(second).dx,
        greaterThan(tester.getTopLeft(first).dx),
      );
      expect(tester.takeException(), isNull);
    },
  );
}

const _siamblendConfig = AppConfig(
  apiBaseUrl: 'https://siamblend.com/api/v1',
  defaultLocale: 'th-TH',
  tenantHost: 'siamblend.com',
);

Future<void> _pumpHome(
  WidgetTester tester, {
  List<ActivityItem> activities = const <ActivityItem>[],
  List<NewsItem> news = _homeNewsFixtures,
  HomeNewsPreloader? imagePreloader,
  CurrentGame? currentGame,
  RewardResultBundle? resultBundle,
  Map<String, bool> featureFlags = const {},
  AppConfig config = _testConfig,
  DrawBroadcastFeed broadcast = const DrawBroadcastFeed(),
}) {
  return tester.pumpWidget(
    ProviderScope(
      overrides: [
        appConfigProvider.overrideWithValue(config),
        drawBroadcastProvider.overrideWith((_) async => broadcast),
        authTokenStoreProvider.overrideWithValue(AuthTokenStore()),
        mobileBootstrapProvider.overrideWith(
          (_) async => MobileBootstrap.fromJson({
            'featureFlags': {'customer_support': false, ...featureFlags},
          }),
        ),
        supportUnreadCountProvider.overrideWith((_) async => 0),
        activityListProvider.overrideWith((_) async => activities),
        newsListProvider.overrideWith((_) async => news),
        if (imagePreloader != null)
          homeNewsPreloaderProvider.overrideWithValue(imagePreloader),
        currentResultProvider.overrideWith((_) async {
          if (resultBundle != null) return resultBundle;
          return RewardResultBundle(
            currentGame: currentGame,
            selectedResult: RewardResultGame.fromPublicSummary({
              'game_id': 'game_1',
              'game_name': 'งวดวันที่ 1 ก.ค. 2569',
              'status': 'live_unconfirmed',
              'official_status': 'draft',
              'prizes': [
                {
                  'prize_type': 'first_prize',
                  'prize_number': '287184',
                  'amount': {'amount': 600000000, 'currency': 'THB'},
                },
                {
                  'prize_type': 'back2',
                  'prize_number': '48',
                  'amount': {'amount': 200000, 'currency': 'THB'},
                },
                {
                  'prize_type': 'front3',
                  'prize_number': '434',
                  'amount': {'amount': 400000, 'currency': 'THB'},
                },
                {
                  'prize_type': 'front3',
                  'prize_number': '758',
                  'amount': {'amount': 400000, 'currency': 'THB'},
                },
              ],
            }),
            history: const [],
          );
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
        home: const HomeScreen(),
      ),
    ),
  );
}

Future<void> _pumpHomeRouter(
  WidgetTester tester,
  GoRouter router, {
  List<ActivityItem> activities = const <ActivityItem>[],
  List<NewsItem> news = _homeNewsFixtures,
  int notificationUnreadCount = 0,
  AppConfig config = _testConfig,
  bool member = true,
  Map<String, bool> featureFlags = const {},
  RewardResultBundle? resultBundle,
}) {
  return tester.pumpWidget(
    ProviderScope(
      overrides: [
        appConfigProvider.overrideWithValue(config),
        drawBroadcastProvider.overrideWith(
          (_) async => const DrawBroadcastFeed(),
        ),
        authTokenStoreProvider.overrideWithValue(AuthTokenStore()),
        if (member)
          authControllerProvider.overrideWith(
            (_) => _authenticatedController(),
          ),
        mobileBootstrapProvider.overrideWith(
          (_) async => MobileBootstrap.fromJson({
            'featureFlags': {'customer_support': false, ...featureFlags},
          }),
        ),
        supportUnreadCountProvider.overrideWith((_) async => 0),
        walletSummaryProvider.overrideWith(
          (_) async => const WalletSummary(
            wallets: [
              CustomerWallet(
                id: 'wallet_1',
                name: 'G Wallet',
                type: '1',
                balance: 2240,
              ),
            ],
            ledger: [],
          ),
        ),
        customerNotificationUnreadCountProvider.overrideWith(
          (_) async => notificationUnreadCount,
        ),
        activityListProvider.overrideWith((_) async => activities),
        newsListProvider.overrideWith((_) async => news),
        currentResultProvider.overrideWith(
          (_) async => resultBundle ?? _homeResultBundle(),
        ),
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
      ),
    ),
  );
}

RewardResultBundle _homeResultBundle() {
  return RewardResultBundle(
    currentGame: null,
    selectedResult: RewardResultGame.fromPublicSummary({
      'game_id': 'game_1',
      'game_name': 'งวดวันที่ 1 ก.ค. 2569',
      'status': 'live_unconfirmed',
      'official_status': 'draft',
      'prizes': [
        {
          'prize_type': 'first_prize',
          'prize_number': '287184',
          'amount': {'amount': 600000000, 'currency': 'THB'},
        },
        {
          'prize_type': 'back2',
          'prize_number': '48',
          'amount': {'amount': 200000, 'currency': 'THB'},
        },
        {
          'prize_type': 'front3',
          'prize_number': '434',
          'amount': {'amount': 400000, 'currency': 'THB'},
        },
        {
          'prize_type': 'front3',
          'prize_number': '758',
          'amount': {'amount': 400000, 'currency': 'THB'},
        },
      ],
    }),
    history: const [],
  );
}

AuthController _authenticatedController() {
  final tokenStore = AuthTokenStore();
  final api = ApiClient(_testConfig, tokenStore, localeTag: 'th-TH');
  return AuthController(
      authRepository: AuthRepository(api: api, tokenStore: tokenStore),
      tokenStore: tokenStore,
      biometricAuth: BiometricAuthService(api),
    )
    ..isAuthenticated = true
    ..pinRequired = false;
}

const _testConfig = AppConfig(
  apiBaseUrl: 'https://partner.example.com/api/v1',
  defaultLocale: 'th-TH',
);

class _RouteEcho extends StatelessWidget {
  const _RouteEcho({required this.uri});

  final Uri uri;

  @override
  Widget build(BuildContext context) {
    return Scaffold(body: Center(child: Text(uri.toString())));
  }
}

const _homeNewsFixtures = [
  NewsItem(
    id: 'news_1',
    title: 'ประกาศปิดปรับปรุง',
    summary: 'ปรับปรุงระบบชำระเงินเวลา 23:00 น.',
    body: '',
    slug: 'maintenance',
    url: '',
    coverUrl: '',
    publishedAt: '2026-06-08T13:14:00+07:00',
  ),
];

const _activityFixtures = [
  ActivityItem(
    id: 'activity_1',
    name: 'กิจกรรมที่ 1',
    slug: 'activity-1',
    type: 'lucky_board',
    imageUrl: '',
    conditionText: 'ทุก 10 ใบ ได้ 1 สิทธิ์',
    remainingNumbers: 97,
    hasRight: true,
    estimatedCashbackAmount: 0,
  ),
  ActivityItem(
    id: 'activity_2',
    name: 'กิจกรรมที่ 2',
    slug: 'activity-2',
    type: 'lucky_board',
    imageUrl: '',
    conditionText: 'ทุก 20 ใบ ได้ 1 สิทธิ์',
    remainingNumbers: 100,
    hasRight: false,
    estimatedCashbackAmount: 0,
  ),
  ActivityItem(
    id: 'activity_3',
    name: 'คืนเงิน 5%',
    slug: 'cashback-5',
    type: 'cashback',
    imageUrl: '',
    conditionText: 'ไม่ถูกรางวัลและซื้อครบ 50 ใบ',
    remainingNumbers: 0,
    hasRight: false,
    estimatedCashbackAmount: 0,
  ),
];
