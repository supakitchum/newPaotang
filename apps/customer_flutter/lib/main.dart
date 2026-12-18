import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app/customer_app.dart';
import 'core/config/siamblend_play.dart';
import 'core/auth/auth_token_store.dart';
import 'core/config/app_config.dart';
import 'core/navigation/web_runtime.dart';
import 'core/notifications/customer_push_platform.dart';
import 'core/tenant/customer_tenant_host.dart';
import 'shared/widgets/app_splash.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await SiamblendPlay.initialize();
  if (!kIsWeb) {
    await SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp]);
  }
  await precacheAppSplashBackground();
  await initializeDateFormatting('th_TH');
  await initializeDateFormatting('en_US');
  final appConfig = AppConfig.fromEnvironment();
  final authTokenStore = AuthTokenStore(
    storageScope: resolveCustomerTenantHost(
      currentHost: currentWebHost,
      configuredTenantHost: appConfig.normalizedTenantHost,
      apiBaseUrl: appConfig.apiBaseUrl,
    ),
  );
  await authTokenStore.restore();
  final pushPlatform = SiamblendPlay.active
      ? CustomerPushPlatform.disabled()
      : await CustomerPushPlatform.initialize();
  runApp(
    ProviderScope(
      overrides: [
        appConfigProvider.overrideWithValue(appConfig),
        authTokenStoreProvider.overrideWithValue(authTokenStore),
        customerPushPlatformProvider.overrideWithValue(pushPlatform),
      ],
      child: const CustomerApp(),
    ),
  );
}
