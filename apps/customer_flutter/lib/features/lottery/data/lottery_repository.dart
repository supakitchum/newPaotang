import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/auth/auth_controller.dart';
import '../../../core/network/api_client.dart';
import '../../../core/realtime/customer_revenue_refresh_ticks.dart';
import '../../../core/payment/checkout_payment_config.dart';
import '../../../core/utils/api_payload.dart';
import '../../../core/utils/idempotency_key.dart';
import '../../../core/utils/provider_cache.dart';
import '../../results/data/result_repository.dart';
import 'lottery_models.dart';

final lotteryRepositoryProvider = Provider<LotteryRepository>((ref) {
  return LotteryRepository(ref.watch(apiClientProvider));
});

final customerCartProvider = FutureProvider.autoDispose<LotteryCart>((
  ref,
) async {
  ref.keepForCustomerSession();
  ref.watch(cartRealtimeTickProvider);
  final auth = ref.watch(authControllerProvider);
  if (!auth.isAuthenticated || auth.pinRequired) {
    return LotteryCart.empty();
  }
  return ref.watch(lotteryRepositoryProvider).cart();
});

final currentGameIdProvider = FutureProvider.autoDispose<String>((ref) async {
  ref.keepForCustomerNavigation();
  final game = await ref.watch(resultRepositoryProvider).currentGame();
  return game?.id ?? '';
});

class LotteryRepository {
  const LotteryRepository(this._api);

  final ApiClient _api;

  Future<LotteryStockPage> search({
    required String gameId,
    List<String> digits = const [],
    String number = '',
    String storeId = '',
    String cursor = '',
    String randomSeed = '',
    int limit = 20,
  }) async {
    if (gameId.trim().isEmpty) {
      return const LotteryStockPage(
        items: [],
        nextCursor: '',
        hasMore: false,
        gameId: '',
        sellerName: '',
        canReserve: false,
      );
    }

    final normalizedNumber = _normalizeSearchNumber(number);
    final normalizedDigits = _normalizeDigits(digits);
    final query = <String, dynamic>{
      'game_id': gameId,
      'mode': 'random',
      'limit': limit,
      if (normalizedNumber.isNotEmpty) 'number': normalizedNumber,
      if (normalizedNumber.isEmpty)
        for (var index = 0; index < normalizedDigits.length; index++)
          if (normalizedDigits[index].isNotEmpty)
            'd${index + 1}': normalizedDigits[index],
      if (storeId.trim().isNotEmpty) 'store_id': storeId.trim(),
      if (cursor.trim().isNotEmpty) 'cursor': cursor.trim(),
      if (randomSeed.trim().isNotEmpty) 'random_seed': randomSeed.trim(),
    };

    final response = await _api.get<Map<String, dynamic>>(
      '/public/stock/search',
      auth: false,
      query: query,
    );
    return LotteryStockPage.fromJson(response.data);
  }

  Future<LotteryReservation> reserve({
    required String gameId,
    required LotteryStockItem item,
  }) async {
    final response = await _api.postWithHeaders<Map<String, dynamic>>(
      '/customer/reservations',
      data: {
        'game_id': gameId,
        'local_stock_item_ids': [item.reserveStockItemId],
      },
      headers: {'Idempotency-Key': newIdempotencyKey('customer-reservation')},
    );
    return LotteryReservation.fromJson(unwrapPayload(response.data));
  }

  Future<LotteryCart> cart() async {
    final response = await _api.get<Map<String, dynamic>>('/customer/cart');
    return LotteryCart.fromJson(response.data);
  }

  Future<LotteryCart> releaseReservation(String reservationId) async {
    await _api.postWithHeaders<Map<String, dynamic>>(
      '/customer/reservations/$reservationId/release',
      data: const {},
      headers: {
        'Idempotency-Key': newIdempotencyKey('customer-reservation-release'),
      },
    );
    return cart();
  }

  Future<LotteryCheckoutOrder> checkout(
    List<String> reservationIds, {
    String paymentMethod = checkoutPaymentMethodWallet,
    String pin = '',
  }) async {
    final ids = reservationIds
        .map((id) => id.trim())
        .where((id) => id.isNotEmpty)
        .toList(growable: false);
    final normalizedPaymentMethod = normalizeCheckoutPaymentMethod(
      paymentMethod,
    );
    final response = await _api.postWithHeaders<Map<String, dynamic>>(
      '/customer/checkout',
      data: {
        'reservation_id': ids.isEmpty ? '' : ids.first,
        'reservation_ids': ids,
        'payment_method': normalizedPaymentMethod,
        'pin': pin.trim(),
      },
      headers: {'Idempotency-Key': newIdempotencyKey('customer-checkout')},
    );
    return LotteryCheckoutOrder.fromJson(response.data);
  }
}

String _normalizeSearchNumber(String value) {
  return value.replaceAll(RegExp(r'\D'), '').substringSafe(0, 6);
}

List<String> _normalizeDigits(List<String> values) {
  return List.generate(6, (index) {
    if (index >= values.length) return '';
    final digit = values[index].replaceAll(RegExp(r'\D'), '');
    return digit.isEmpty ? '' : digit.substringSafe(0, 1);
  });
}

extension _SafeSubstring on String {
  String substringSafe(int start, int end) {
    if (isEmpty || start >= length) return '';
    return substring(start, end > length ? length : end);
  }
}
