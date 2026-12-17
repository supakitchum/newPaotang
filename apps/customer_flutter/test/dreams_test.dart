import 'package:customer_flutter/app/customer_routes.dart';
import 'package:customer_flutter/core/i18n/app_locale.dart';
import 'package:customer_flutter/core/i18n/customer_localizations.dart';
import 'package:customer_flutter/core/theme/app_theme.dart';
import 'package:customer_flutter/features/dreams/data/dream_catalog.dart';
import 'package:customer_flutter/features/dreams/data/dream_dictionary.dart';
import 'package:customer_flutter/features/dreams/presentation/dreams_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  final dictionary = DreamDictionary(dreamCatalog);

  test('all topics resolve in both languages and preserve digits', () {
    expect(isPublicCustomerPath('/dreams'), isTrue);
    expect(dreamCatalog.length, greaterThanOrEqualTo(100));
    expect(
      dreamCatalog.map((e) => e.category).toSet(),
      DreamCategory.values.toSet(),
    );
    for (final entry in dreamCatalog) {
      for (final term in [entry.title, entry.englishTitle, ...entry.terms]) {
        expect(dictionary.search(term).first, same(entry), reason: term);
      }
      expect(entry.meaning, isNotEmpty);
      expect(entry.englishMeaning, isNotEmpty);
      expect(entry.numbers, isNotEmpty);
      expect(entry.numbers, everyElement(matches(RegExp(r'^\d{2,3}$'))));
      expect(entry.numbers.toSet().length, entry.numbers.length);
    }
    expect(dictionary.search('ฟันหัก').first.numbers, contains('035'));
    expect(dictionary.search('นำ้ท่วม').first.numbers, contains('02'));
  });

  test('specific events outrank broad symbols in queries', () {
    for (final pair in const {
      'เมื่อคืนฝันว่าโดนงูเห่ากัดที่ขา': 'ฝันว่าถูกงูเห่ากัด',
      'ฝันเห็นงู หมายความว่าอะไร': 'ฝันเห็นงู',
      'เมื่อคืนฝันเห็นน้ำใส เลขอะไร': 'ฝันเห็นน้ำใส',
      'ฝันเห็น งู รัดตัว': 'ฝันว่างูรัด',
      'งูไล่ตามแต่ไม่กัด': 'ฝันว่างูไล่แต่ไม่กัด',
      'ฝันเห็นบ้านเก่าที่เคยอยู่': 'ฝันถึงบ้านเก่า',
      'เมื่อคืนนี้ฝันว่าน้ำท่วมบ้าน': 'ฝันว่าน้ำท่วม',
      'ฝันว่าถูกรางวัลที่ ๑': 'ฝันว่าถูกรางวัลที่หนึ่ง',
      'ฝันเห็นตัวเงินตัวทองตัวใหญ่': 'ฝันเห็นตัวเงินตัวทอง',
      '  I DREAMED about a black snake  ': 'ฝันเห็นงูดำ',
    }.entries) {
      expect(
        dictionary.search(pair.key).first.title,
        pair.value,
        reason: pair.key,
      );
    }
    final result = dictionary.search('เจอช้างกับปลาในฝัน');
    expect(
      result.map((e) => e.title),
      containsAll(['ฝันเห็นช้าง', 'ฝันเห็นปลา']),
    );
    for (final query in [
      '',
      ' ',
      'ฝันเห็น',
      'ยานอวกาศ',
      'ฝันเห็นยานอวกาศหมายถึงอะไร',
      'education',
    ]) {
      expect(dictionary.search(query), isEmpty, reason: query);
    }
  });

  testWidgets(
    'popular terms, typing, clearing, no match, hidden sources and category browsing',
    (tester) async {
      await _pump(tester);
      final field = find.byKey(const ValueKey('dream-query'));
      final heading = find.byKey(const ValueKey('dream-result-title'));
      String title() => tester.widget<Text>(heading).data!;
      expect(title(), 'ฝันเห็นงู');
      expect(find.text('56'), findsOneWidget);
      await tester.tap(find.text('ฝันถึงบ้านเก่า').first);
      await tester.pumpAndSettle();
      expect(title(), 'ฝันถึงบ้านเก่า');
      expect(find.text('489'), findsOneWidget);
      await tester.enterText(field, 'จรวดอวกาศ');
      await tester.pumpAndSettle();
      expect(find.text('ยังไม่พบคำฝันนี้'), findsOneWidget);
      expect(find.text('489'), findsNothing);
      expect(find.byKey(const ValueKey('dream-source')), findsNothing);
      await tester.tap(find.byTooltip('ล้างคำค้นหา'));
      await tester.pumpAndSettle();
      expect(title(), 'ฝันเห็นงู');
      await tester.enterText(field, 'น้ำท่วม');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(title(), 'ฝันว่าน้ำท่วม');
      expect(find.text('02'), findsOneWidget);
      expect(find.byKey(const ValueKey('dream-source')), findsNothing);
      expect(find.textContaining('ที่มา'), findsNothing);
      expect(find.byIcon(Icons.open_in_new_rounded), findsNothing);
      expect(find.textContaining('https://'), findsNothing);
      final browse = find.byKey(const ValueKey('dream-browse'));
      await tester.ensureVisible(browse);
      await tester.tap(browse);
      await tester.pumpAndSettle();
      final nature = find.widgetWithText(ChoiceChip, 'ธรรมชาติ');
      await tester.ensureVisible(nature);
      await tester.tap(nature);
      await tester.pumpAndSettle();
      final choice = find.widgetWithText(ListTile, 'ฝันเห็นน้ำใส');
      await tester.ensureVisible(choice);
      await tester.pumpAndSettle();
      await tester.tap(choice);
      await tester.pumpAndSettle();
      expect(title(), 'ฝันเห็นน้ำใส');
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('English interface and large text fit narrow screens', (
    tester,
  ) async {
    tester.platformDispatcher.textScaleFactorTestValue = 1.5;
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
    await _pump(tester, english: true);
    await tester.enterText(
      find.byKey(const ValueKey('dream-query')),
      'cobra bite',
    );
    await tester.pumpAndSettle();
    expect(find.text('Cobra bite'), findsWidgets);
    expect(find.text('Traditional numbers'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}

Future<void> _pump(WidgetTester tester, {bool english = false}) async {
  tester.view.devicePixelRatio = 1;
  tester.view.physicalSize = const Size(320, 690);
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ProviderScope(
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
        home: const DreamsScreen(),
      ),
    ),
  );
  await tester.pumpAndSettle();
}
