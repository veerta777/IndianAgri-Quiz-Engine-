import 'safe_parse.dart';

/// Groups numbered quiz series (e.g. "Agricultural Entomology Practice set 1, 2, 3"
/// and "SR Kantawa Entomology set 1, 2, 3") into separate folder buckets,
/// mirroring the WordPress backend `IAQ_Practice_Sets::group_quizzes_by_similar_title`.
class SeriesFolderHelper {
  static const String _keywordsPattern =
      r'(?:practice\s+sets?|mock\s+tests?|practice\s+tests?|model\s+papers?|'
      r'question\s+papers?|test\s+series|practice\s+papers?|practice\s+quizzes?|'
      r'sets?|parts?|chapters?|modules?|units?|papers?|tests?|mocks?|quizzes?|quiz|'
      r'series|vol(?:ume)?s?|sessions?|shifts?|levels?|stages?|rounds?|phases?|no\.?|'
      r'प्रैक्टिस\s+सेट|मॉक\s+टेस्ट|सेट|भाग)';

  static const String _numPattern =
      r'(?:\d{1,3}|(?:i|ii|iii|iv|v|vi|vii|viii|ix|x|xi|xii))';

  static final RegExp _trailingSeriesRegex = RegExp(
    r'(?:(?:\s*[-–—:|\/•.,]+\s*|\s+)(?:' +
        _keywordsPattern +
        r'\s*[-–—:#.]*\s*' +
        _numPattern +
        r'|#?\d{1,3})|\s*[\(\[]\s*(?:' +
        _keywordsPattern +
        r'\s*[-–—:#.]*)?' +
        _numPattern +
        r'\s*[\)\]])\s*$',
    caseSensitive: false,
    unicode: true,
  );

  static final RegExp _trailingSepRegex = RegExp(r'[\s\-–—:|\/•.,]+$', unicode: true);
  static final RegExp _whitespaceRegex = RegExp(r'\s+', unicode: true);
  static final RegExp _naturalTokenRegex = RegExp(r'(\d+|\D+)');

  /// Extracts the shared base series title from a quiz title by stripping one trailing
  /// set/part/test/number designator.
  static String extractSeriesFolderTitle(String rawTitle) {
    final clean = rawTitle.replaceAll(_whitespaceRegex, ' ').trim();
    if (clean.isEmpty) return '';

    final stripped = clean
        .replaceFirst(_trailingSeriesRegex, '')
        .trim()
        .replaceFirst(_trailingSepRegex, '')
        .trim();

    return stripped.isEmpty ? clean : stripped;
  }

  /// Natural alphanumeric comparator so "Set 1", "Set 2", ..., "Set 10" sort properly.
  static int compareNatural(String a, String b) {
    final tokensA = _naturalTokenRegex.allMatches(a.toLowerCase()).map((m) => m.group(0)!).toList();
    final tokensB = _naturalTokenRegex.allMatches(b.toLowerCase()).map((m) => m.group(0)!).toList();
    final len = tokensA.length < tokensB.length ? tokensA.length : tokensB.length;

    for (int i = 0; i < len; i++) {
      final ta = tokensA[i];
      final tb = tokensB[i];
      final na = int.tryParse(ta);
      final nb = int.tryParse(tb);
      if (na != null && nb != null) {
        if (na != nb) return na.compareTo(nb);
      } else {
        final cmp = ta.compareTo(tb);
        if (cmp != 0) return cmp;
      }
    }
    return tokensA.length.compareTo(tokensB.length);
  }

  /// Groups flat quizzes into folders when 2+ items share a base series stem.
  static List<Map<String, dynamic>> groupIntoFolders(
    List<dynamic> rawItems, {
    String fallbackTitle = 'Practice Sets',
    String singletonTitle = 'General Practice Sets',
    String itemsKey = 'practice_sets',
  }) {
    final items = rawItems.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    if (items.isEmpty) return [];

    final Map<String, Map<String, dynamic>> buckets = {};
    final List<String> orderKeys = [];

    for (final q in items) {
      final rawTitle = (q['title'] ?? '').toString();
      final stem = extractSeriesFolderTitle(rawTitle);
      final normKey = stem
          .toLowerCase()
          .replaceAll('–', '-')
          .replaceAll('—', '-')
          .replaceAll(_whitespaceRegex, ' ')
          .trim();

      final bucketKey = normKey.isEmpty ? '__singleton__' : normKey;
      if (!buckets.containsKey(bucketKey)) {
        buckets[bucketKey] = {
          'title': stem.isNotEmpty ? stem : fallbackTitle,
          'items': <Map<String, dynamic>>[],
        };
        orderKeys.add(bucketKey);
      }
      (buckets[bucketKey]!['items'] as List<Map<String, dynamic>>).add(q);
    }

    final List<Map<String, dynamic>> folders = [];
    final List<Map<String, dynamic>> singletons = [];
    int synthIdx = 1;

    for (final key in orderKeys) {
      final bucket = buckets[key]!;
      final bucketItems = bucket['items'] as List<Map<String, dynamic>>;
      if (key != '__singleton__' && bucketItems.length >= 2) {
        final sorted = List<Map<String, dynamic>>.from(bucketItems)
          ..sort((a, b) {
            final da = SafeParse.toInt(a['display_order']);
            final db = SafeParse.toInt(b['display_order']);
            if (da != db) return da.compareTo(db);
            return compareNatural((a['title'] ?? '').toString(), (b['title'] ?? '').toString());
          });

        for (int i = 0; i < sorted.length; i++) {
          sorted[i] = Map<String, dynamic>.from(sorted[i])..['practice_set_number'] = i + 1;
        }

        folders.add({
          'id': -1000 - synthIdx,
          'title': bucket['title'],
          itemsKey: sorted,
        });
        synthIdx++;
      } else {
        singletons.addAll(bucketItems);
      }
    }

    if (folders.length > 1) {
      folders.sort((a, b) => compareNatural((a['title'] ?? '').toString(), (b['title'] ?? '').toString()));
    }

    if (singletons.isNotEmpty) {
      final title = folders.isNotEmpty
          ? singletonTitle
          : (fallbackTitle.trim().isNotEmpty ? fallbackTitle : 'Practice Sets');
      folders.add({
        'id': 0,
        'title': title,
        itemsKey: singletons,
      });
    }

    return folders;
  }
}
