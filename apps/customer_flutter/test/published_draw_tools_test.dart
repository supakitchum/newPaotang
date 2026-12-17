import 'package:customer_flutter/core/i18n/app_locale.dart';
import 'package:customer_flutter/core/i18n/customer_localizations.dart';
import 'package:customer_flutter/core/theme/app_theme.dart';
import 'package:customer_flutter/features/results/data/published_draw_tools.dart';
import 'package:customer_flutter/features/results/data/result_models.dart';
import 'package:customer_flutter/features/results/data/result_repository.dart';
import 'package:customer_flutter/features/results/presentation/draw_statistics_screen.dart';
import 'package:customer_flutter/features/results/presentation/ticket_check_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test(
    'published ticket matches full, front and last digits without dropping zeros',
    () {
      final draw = _completeDraw();
      final match = checkPublishedTicket(draw, '011048');
      expect(match.isComplete, isTrue);
      expect(match.matches, [
        'reward_1',
        'reward_two_digit',
        'reward_three_digit_1',
        'reward_three_digit_2',
      ]);
      expect(
        checkPublishedTicket(draw, '011047').matches,
        contains('reward_beside_1'),
      );
      expect(checkPublishedTicket(draw, '000000').matches, ['reward_2']);
      expect(checkPublishedTicket(draw, '998877').matches, isEmpty);
    },
  );

  testWidgets(
    'ticket check handles Thai digits and incomplete published draws',
    (tester) async {
      _phoneSize(tester);
      final draw = _completeDraw();
      final incomplete = _draw('older', 'งวดก่อนหน้า', {
        'reward_1': ['111111'],
      });
      await _pumpTools(tester, const TicketCheckScreen(), [draw, incomplete]);

      final number = find.byKey(const ValueKey('ticket-check-number'));
      await tester.enterText(number, '๐๑๑๐๔');
      await tester.tap(find.text('ตรวจผล'));
      await tester.pumpAndSettle();
      expect(find.text('กรอกเลขสลากให้ครบ 6 หลัก'), findsOneWidget);

      await tester.enterText(number, '๐๑๑๐๔๘');
      await tester.tap(find.text('ตรวจผล'));
      await tester.pumpAndSettle();
      expect(find.text('ถูกรางวัล'), findsOneWidget);
      expect(find.text('รางวัลที่ 1'), findsOneWidget);
      expect(find.text('เลขท้าย 2 ตัว'), findsOneWidget);
      expect(find.text('ข้อมูลผลรางวัลบางประเภทยังไม่ครบ'), findsNothing);

      await tester.enterText(number, '998877');
      await tester.tap(find.text('ตรวจผล'));
      await tester.pumpAndSettle();
      expect(find.text('ไม่ถูกรางวัล'), findsOneWidget);

      await tester.tap(find.byKey(const ValueKey('ticket-check-draw-latest')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('งวดก่อนหน้า').last);
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('ticket-check-outcome')), findsNothing);
      await tester.tap(find.text('ตรวจผล'));
      await tester.pumpAndSettle();
      expect(find.text('ยังยืนยันผลไม่ได้'), findsOneWidget);
      expect(find.text('ไม่ถูกรางวัล'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'statistics filters five or ten draws and changes prize category',
    (tester) async {
      _phoneSize(tester);
      final numbers = ['48', '32', '48', '07', '64', '48'];
      await _pumpTools(tester, const DrawStatisticsScreen(), [
        for (var i = 0; i < numbers.length; i++)
          _draw('draw-$i', 'งวด ${i + 1}', {
            'reward_two_digit': [numbers[i]],
            'reward_1': ['${100000 + i}'],
          }),
      ]);

      final table = find.byKey(const ValueKey('draw-statistics-table'));
      final frequency = find.byKey(
        const ValueKey('draw-statistics-frequency-48'),
      );
      expect(tester.widget<Table>(table).children, hasLength(6));
      expect(find.text('2 ครั้ง'), findsOneWidget);
      expect(tester.widget<LinearProgressIndicator>(frequency).value, 2 / 5);
      expect(find.text('07'), findsOneWidget);

      await tester.tap(find.text('10 งวด'));
      await tester.pumpAndSettle();
      expect(tester.widget<Table>(table).children, hasLength(7));
      expect(find.text('3 ครั้ง'), findsOneWidget);
      expect(tester.widget<LinearProgressIndicator>(frequency).value, 3 / 6);
      expect(find.text('เลขท้าย 2 ตัว · 6 งวด'), findsOneWidget);

      await tester.tap(
        find.byKey(const ValueKey('draw-statistics-prize-reward_1')),
      );
      await tester.pumpAndSettle();
      expect(find.text('ไม่มีเลขซ้ำในช่วงนี้'), findsOneWidget);
      expect(find.text('100000'), findsOneWidget);
      expect(frequency, findsNothing);
      expect(tester.takeException(), isNull);
    },
  );
}

void _phoneSize(WidgetTester tester) {
  tester.view.devicePixelRatio = 1;
  tester.view.physicalSize = const Size(320, 940);
  addTearDown(tester.view.reset);
}

Future<void> _pumpTools(
  WidgetTester tester,
  Widget page,
  List<RewardResultGame> draws,
) async {
  await tester.pumpWidget(
    ProviderScope(
      overrides: [publishedDrawsProvider.overrideWith((_) async => draws)],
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
        home: page,
      ),
    ),
  );
  await tester.pumpAndSettle();
}

RewardResultGame _completeDraw() => _draw('latest', 'งวดล่าสุด', {
  'reward_1': ['011048'],
  'reward_beside_1': ['011047', '011049'],
  'reward_two_digit': ['48'],
  'reward_three_digit_1': ['011', '227'],
  'reward_three_digit_2': ['048', '255'],
  for (final slug in const ['reward_2', 'reward_3', 'reward_4', 'reward_5'])
    slug: List.generate(
      rewardDefinitions[slug]!.count,
      (i) => slug == 'reward_2' && i == 0 ? '000000' : '${700000 + i}',
    ),
});

RewardResultGame _draw(
  String id,
  String name,
  Map<String, List<String>> prizes,
) => RewardResultGame.fromPublicSummary({
  'game_id': id,
  'game_name': name,
  'status': 'published',
  'prizes': [
    for (final entry in prizes.entries)
      for (final number in entry.value)
        {'prize_type': entry.key, 'prize_number': number},
  ],
});
