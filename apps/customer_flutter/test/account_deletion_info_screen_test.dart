import 'package:customer_flutter/core/i18n/app_locale.dart';
import 'package:customer_flutter/core/i18n/customer_localizations.dart';
import 'package:customer_flutter/core/navigation/customer_link_launcher.dart';
import 'package:customer_flutter/core/tenant/mobile_bootstrap_controller.dart';
import 'package:customer_flutter/core/theme/app_theme.dart';
import 'package:customer_flutter/features/content/presentation/account_deletion_info_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  Future<GoRouter> pumpPage(
    WidgetTester tester, {
    Map<String, dynamic> site = const {'site_name': 'Siamblend'},
    CustomerLinkLauncher? launcher,
  }) async {
    tester.view.physicalSize = const Size(320, 740);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final router = GoRouter(
      initialLocation: '/account-deletion',
      routes: [
        GoRoute(path: '/', builder: (_, __) => const Text('Home')),
        GoRoute(
          path: '/account-deletion',
          builder: (_, __) => const AccountDeletionInfoScreen(),
        ),
        GoRoute(
          path: '/profile/account-deletion',
          builder: (_, __) => const Text('Authenticated request'),
        ),
        GoRoute(path: '/privacy', builder: (_, __) => const Text('Policy')),
      ],
    );
    addTearDown(router.dispose);
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          mobileBootstrapProvider.overrideWith(
            (_) async => MobileBootstrap.fromJson({'site': site}),
          ),
          if (launcher != null)
            customerLinkLauncherProvider.overrideWithValue(launcher),
        ],
        child: MaterialApp.router(
          routerConfig: router,
          locale: fallbackCustomerLocale,
          supportedLocales: supportedCustomerLocales,
          localizationsDelegates: const [
            CustomerLocalizations.delegate,
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          theme: AppTheme.light(),
        ),
      ),
    );
    await tester.pumpAndSettle();
    return router;
  }

  testWidgets('public page identifies the app without invented support', (
    tester,
  ) async {
    await pumpPage(tester);
    expect(find.text('Siamblend'), findsOneWidget);
    expect(find.textContaining('ไม่ต้องติดตั้งแอปใหม่'), findsOneWidget);
    expect(find.textContaining('PIN และ OTP'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.textContaining('ยังไม่ได้ระบุช่องทางติดต่อ'),
      150,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.byIcon(Icons.email_outlined), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('request action opens the existing authenticated route', (
    tester,
  ) async {
    final router = await pumpPage(tester);
    final action = find.byKey(
      const ValueKey('public-account-deletion-request'),
    );
    await tester.ensureVisible(action);
    await tester.pumpAndSettle();
    await tester.tap(action);
    await tester.pumpAndSettle();
    expect(
      router.routeInformationProvider.value.uri.path,
      '/profile/account-deletion',
    );
    expect(find.text('Authenticated request'), findsOneWidget);
  });

  testWidgets('only configured safe contact links are shown', (tester) async {
    final launcher = _RecordingLauncher();
    await pumpPage(
      tester,
      site: const {
        'site_name': 'Siamblend',
        'support_email': 'privacy@example.test',
        'support_url': 'javascript:alert(1)',
      },
      launcher: launcher,
    );
    final email = find.text('ติดต่อร้านค้า privacy@example.test');
    await tester.scrollUntilVisible(
      email,
      150,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    expect(tester.getRect(email).bottom, lessThanOrEqualTo(740));
    await tester.tap(email);
    await tester.pumpAndSettle();
    expect(launcher.opened, [Uri.parse('mailto:privacy@example.test')]);
    expect(find.byIcon(Icons.support_agent_outlined), findsNothing);
    expect(tester.takeException(), isNull);
  });
}

class _RecordingLauncher extends CustomerLinkLauncher {
  final opened = <Uri>[];

  @override
  Future<bool> openExternal(
    Uri uri, {
    bool preferSameWindowInLine = false,
  }) async {
    opened.add(uri);
    return true;
  }
}
