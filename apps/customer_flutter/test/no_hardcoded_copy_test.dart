import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('production Dart files do not hardcode Thai user-facing copy', () {
    final violations = <String>[];
    final sourceFiles = Directory('lib')
        .listSync(recursive: true)
        .whereType<File>()
        .where((file) => file.path.endsWith('.dart'))
        .where((file) => !file.path.endsWith('.g.dart'))
        .where((file) => !file.path.endsWith('.freezed.dart'))
        .toList()
      ..sort((a, b) => a.path.compareTo(b.path));

    for (final file in sourceFiles) {
      final path = file.path.replaceAll('\\', '/');
      if (_fullyAllowedLocalizedSources.contains(path)) {
        continue;
      }

      final lines = file.readAsLinesSync();
      for (var index = 0; index < lines.length; index += 1) {
        final line = lines[index];
        if (!_thaiTextPattern.hasMatch(line)) {
          continue;
        }
        if (_allowedInlineThaiCopy(path, line)) {
          continue;
        }

        violations.add('$path:${index + 1}: ${line.trim()}');
      }
    }

    expect(
      violations,
      isEmpty,
      reason: [
        'Move Thai copy into CustomerLocalizations instead of hardcoding it in',
        'feature, screen, widget, route, model, or service files.',
        ...violations,
      ].join('\n'),
    );
  });

  test('production Dart files do not hardcode default lottery brand copy', () {
    final violations = <String>[];
    final sourceFiles = Directory('lib')
        .listSync(recursive: true)
        .whereType<File>()
        .where((file) => file.path.endsWith('.dart'))
        .where((file) => !file.path.endsWith('.g.dart'))
        .where((file) => !file.path.endsWith('.freezed.dart'))
        .toList()
      ..sort((a, b) => a.path.compareTo(b.path));

    for (final file in sourceFiles) {
      final path = file.path.replaceAll('\\', '/');
      final lines = file.readAsLinesSync();
      for (var index = 0; index < lines.length; index += 1) {
        final line = lines[index];
        if (!_defaultBrandCopyPattern.hasMatch(line)) {
          continue;
        }

        violations.add('$path:${index + 1}: ${line.trim()}');
      }
    }

    expect(
      violations,
      isEmpty,
      reason: [
        'Use tenant/bootstrap branding instead of hardcoded default lottery',
        'brand copy in production Flutter UI.',
        ...violations,
      ].join('\n'),
    );
  });

  test('production Dart files do not hardcode project-specific runtime values',
      () {
    final violations = <String>[];
    final sourceFiles = Directory('lib')
        .listSync(recursive: true)
        .whereType<File>()
        .where((file) => file.path.endsWith('.dart'))
        .where((file) => !file.path.endsWith('.g.dart'))
        .where((file) => !file.path.endsWith('.freezed.dart'))
        .toList()
      ..sort((a, b) => a.path.compareTo(b.path));

    for (final file in sourceFiles) {
      final path = file.path.replaceAll('\\', '/');
      final lines = file.readAsLinesSync();
      for (var index = 0; index < lines.length; index += 1) {
        final line = lines[index];
        if (!_projectRuntimeValuePattern.hasMatch(line)) {
          continue;
        }

        violations.add('$path:${index + 1}: ${line.trim()}');
      }
    }

    expect(
      violations,
      isEmpty,
      reason: [
        'Production Flutter code must read partner/project runtime values from',
        'bootstrap, dart-define, native config, or secure storage instead of',
        'hardcoded NewPaotang/local development defaults.',
        ...violations,
      ].join('\n'),
    );
  });

  test('production Dart files do not hardcode wallet provider identity', () {
    final violations = <String>[];
    final sourceFiles = Directory('lib')
        .listSync(recursive: true)
        .whereType<File>()
        .where((file) => file.path.endsWith('.dart'))
        .where((file) => !file.path.endsWith('.g.dart'))
        .where((file) => !file.path.endsWith('.freezed.dart'))
        .toList()
      ..sort((a, b) => a.path.compareTo(b.path));

    for (final file in sourceFiles) {
      final path = file.path.replaceAll('\\', '/');
      final lines = file.readAsLinesSync();
      for (var index = 0; index < lines.length; index += 1) {
        final line = lines[index];
        if (!_walletProviderIdentityPattern.hasMatch(line)) continue;
        violations.add('$path:${index + 1}: ${line.trim()}');
      }
    }

    expect(
      violations,
      isEmpty,
      reason: [
        'Use the wallet name returned by the customer API and a neutral',
        'localized fallback instead of a hardcoded wallet provider name.',
        ...violations,
      ].join('\n'),
    );
  });
}

final _thaiTextPattern = RegExp(r'[ก-๙]');
final _defaultBrandCopyPattern = RegExp(r"""(['"])(GLO|L6)\1""");
final _projectRuntimeValuePattern = RegExp(
  r'(newpaotang|localhost|127\.0\.0\.1|0\.0\.0\.0)',
  caseSensitive: false,
);
final _walletProviderIdentityPattern = RegExp(
  r'\bG(?:\s+|-)Wallet\b',
);

const _fullyAllowedLocalizedSources = {
  // Bilingual editorial content. dreams_test.dart validates every entry.
  'lib/features/dreams/data/dream_catalog.dart',
  'lib/core/i18n/customer_localizations.dart',
};

bool _allowedInlineThaiCopy(String path, String line) {
  // Thai input patterns normalize pasted tickets and free-text dream queries.
  if (path == 'lib/features/results/presentation/ticket_check_screen.dart') {
    return line.contains("RegExp(r'[๐-๙]')");
  }
  if (path == 'lib/features/dreams/data/dream_dictionary.dart') {
    final input = line.trimLeft();
    return input.startsWith('final _thai') ||
        input.startsWith("r'^(?:") ||
        input.startsWith("r'(?:") ||
        input.startsWith('.replaceAll(') ||
        input.startsWith('//');
  }

  if (path == 'lib/core/i18n/app_locale.dart') {
    return line.contains("nativeName: 'ไทย'");
  }

  if (path == 'lib/core/utils/formatters.dart') {
    return (line.contains("'THB'") && line.contains("'บาท'")) ||
        line.contains("RegExp(r'^งวด") ||
        _thaiMonthMapEntryPattern.hasMatch(line);
  }

  if (path == 'lib/features/wallet/presentation/wallet_localization.dart') {
    return line.contains("reason.contains('เงินคืน')");
  }

  return false;
}

final _thaiMonthMapEntryPattern = RegExp(
  r"^\s*'[ก-๙]+': '[ก-๙.]+',\s*$",
);
