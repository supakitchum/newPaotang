enum DreamCategory { animals, nature, people, places, spirit, self, wealth }

class DreamEntry {
  const DreamEntry({
    required this.category,
    required this.title,
    required this.englishTitle,
    required this.terms,
    required this.meaning,
    required this.englishMeaning,
    required this.numbers,
  });

  final DreamCategory category;
  final String title;
  final String englishTitle;
  final List<String> terms;
  final String meaning;
  final String englishMeaning;
  final List<String> numbers;
}

final _latin = RegExp('[a-z]');
final _thai = RegExp('[ก-๙]');
final _thaiNumerals = RegExp('[๐-๙]');
final _spaces = RegExp(r'[\s\u200B-\u200D,.\-!?/]+');
final _thaiIntro = RegExp(
  r'^(?:เมื่อคืนนี้|เมื่อคืน|เมื่อวาน|หนู|เรา|ฉัน|ผม|ทำนาย|ความ)*ฝัน(?:ว่า)?(?:ได้เห็น|เห็น|ถึง)?',
);
// Strip question words before matching. For example, หมายถึง contains หมา.
final _thaiQuestion = RegExp(
  r'(?:หมายความว่า|หมายถึง|แปลว่า|ตีเป็นเลข|เลขอะไร|เลขเด็ด|ดีไหม).*$',
);
final _englishIntro = RegExp(
  r'^(?:i )?dream(?:t|ed|ing)? (?:of |about )?(?:a |an )?',
);

String _normalize(String value) {
  final text = value
      .toLowerCase()
      .replaceAll('ํา', 'ำ')
      .replaceAll('ํ้า', '้ำ')
      .replaceAll('ำ้', '้ำ')
      .replaceAllMapped(
        _thaiNumerals,
        (m) => (m[0]!.codeUnitAt(0) - 0x0e50).toString(),
      )
      .replaceAll(_spaces, ' ')
      .trim();
  if (_thai.hasMatch(text)) {
    return text
        .replaceAll(' ', '')
        .replaceFirst(_thaiIntro, '')
        .replaceFirst(_thaiQuestion, '');
  }
  return text.replaceFirst(_englishIntro, '');
}

/// Rank the most specific phrase before a shorter symbol it contains.
/// Keep other matches available when the user describes more than one event.
class DreamDictionary {
  DreamDictionary(List<DreamEntry> entries)
    : _index = {
        for (final entry in entries)
          entry: {
            entry.title,
            entry.englishTitle,
            ...entry.terms,
          }.map(_normalize).where((term) => term.isNotEmpty).toSet(),
      };

  final Map<DreamEntry, Set<String>> _index;

  List<DreamEntry> search(String input) {
    final query = _normalize(input);
    if (query.isEmpty) return const [];
    final matches = <({DreamEntry entry, int score})>[];
    for (final row in _index.entries) {
      var best = 0;
      for (final term in row.value) {
        if (query == term) {
          best = 1000;
          break;
        }
        final mentioned = term.startsWith(_latin)
            ? ' $query '.contains(' $term ')
            : query.contains(term);
        if (mentioned) {
          final score = 500 + term.length;
          if (score > best) best = score;
        } else if (query.length >= 2 && term.startsWith(query)) {
          final score = 200 - term.length;
          if (score > best) best = score;
        }
      }
      if (best > 0) matches.add((entry: row.key, score: best));
    }
    matches.sort((a, b) {
      final order = b.score.compareTo(a.score);
      return order != 0 ? order : a.entry.title.compareTo(b.entry.title);
    });
    return [for (final match in matches) match.entry];
  }
}
