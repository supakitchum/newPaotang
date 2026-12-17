import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/payment/checkout_payment_config.dart';
import '../../../core/tenant/mobile_bootstrap_controller.dart';
import '../../../core/tenant/mobile_runtime_policy.dart';

final checkoutPaymentMethodProvider = Provider<String>((ref) {
  return ref
      .watch(mobileBootstrapProvider)
      .maybeWhen(
        data: (bootstrap) => bootstrap.payment.checkoutPaymentMethod,
        orElse: () => checkoutPaymentMethodWallet,
      );
});

final checkoutPaymentMethodsProvider = Provider<List<String>>((ref) {
  final bootstrap = ref.watch(mobileBootstrapProvider).valueOrNull;
  final methods =
      bootstrap?.payment.checkoutPaymentMethods ??
      const [checkoutPaymentMethodWallet];
  if (ref.watch(customerWalletEnabledProvider)) return methods;
  return methods
      .where((method) => method == checkoutPaymentMethodExternalPayment)
      .toList(growable: false);
});

final checkoutPaymentMethodLabelsProvider = Provider<Map<String, String>>((
  ref,
) {
  return ref
      .watch(mobileBootstrapProvider)
      .maybeWhen(
        data: (bootstrap) => bootstrap.payment.checkoutPaymentMethodLabels,
        orElse: () => const {},
      );
});
