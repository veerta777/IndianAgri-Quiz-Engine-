import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/constants/app_colors.dart';

/// Zero-dependency rich HTML renderer for IndianAgriExam course descriptions
/// and digital textbook chapters. Supports Study, Light, and Dark modes,
/// all 18 `iaq-blk-*` textbook blocks, comparison tables, flowchart chains,
/// clickable links, images with zoom lightbox, lists, inline formatting,
/// and dynamic per-subject hierarchical heading numbering.
class CourseHtmlRenderer extends StatelessWidget {
  final String html;
  final int? chapterNumber;
  final String? chapterTitle;
  final bool autoNumberHeadings;
  final double baseFontSize;
  final bool compactMode;

  const CourseHtmlRenderer({
    super.key,
    required this.html,
    this.chapterNumber,
    this.chapterTitle,
    this.autoNumberHeadings = false,
    this.baseFontSize = 14.5,
    this.compactMode = false,
  });

  static final RegExp _commentRe = RegExp(r'<!--[\s\S]*?-->');
  static final RegExp _scriptStyleRe = RegExp(r'<(script|style)[^>]*>[\s\S]*?</\1>', caseSensitive: false);
  static final RegExp _blockBreakRe = RegExp(r'<(br|/p|/div|/li|/tr|/h[1-6])\b[^>]*>', caseSensitive: false);
  static final RegExp _anyTagRe = RegExp(r'<[^>]+>');
  static final RegExp _trailSpaceNlRe = RegExp(r'[ \t]+\n');
  static final RegExp _multiNlRe = RegExp(r'\n{3,}');
  static final RegExp _multiSpaceRe = RegExp(r'[ \t]{2,}');
  static final RegExp _numEntityRe = RegExp(r'&#(\d+);');
  static final RegExp _hexEntityRe = RegExp(r'&#x([0-9a-fA-F]+);');
  static final RegExp _prefixChapterRe = RegExp(r'^(chapter|अध्याय)\s*\d+\s*[:\.\-–—]\s*', caseSensitive: false);
  static final RegExp _prefixNumRe = RegExp(r'^\d+(\.\d+)*\s*[\.\):\-–—]?\s+');
  static final RegExp _headingMatchRe = RegExp(r'<(h[2-4])\b[^>]*>([\s\S]*?)</\1>', caseSensitive: false);
  static final RegExp _leadingBrRe = RegExp(r'^(<br\s*/?>\s*)+', caseSensitive: false);
  static final RegExp _trailingBrRe = RegExp(r'(\s*<br\s*/?>)+$', caseSensitive: false);
  static final RegExp _styleAttrRe = RegExp(r'''style\s*=\s*["']([^"']*)["']''', caseSensitive: false);
  static final RegExp _hexColorRe = RegExp(r'#([0-9a-fA-F]{3,8})\b');
  static final RegExp _bgStyleRe = RegExp(r'background(?:-color)?\s*:\s*([^;]+)', caseSensitive: false);
  static final RegExp _borderLeftRe = RegExp(r'border-left(?:-color)?\s*:\s*([^;]+)', caseSensitive: false);
  static final RegExp _borderAllRe = RegExp(r'(?:^|;)\s*border\s*:\s*([^;]+)', caseSensitive: false);
  static final RegExp _textColorStyleRe = RegExp(r'(?:^|;)\s*color\s*:\s*([^;]+)', caseSensitive: false);
  static final RegExp _fontWeightBoldRe = RegExp(r'font-weight\s*:\s*(bold|[6-9]\d\d)', caseSensitive: false);

  static Color? _parseCssColor(String? value) {
    if (value == null || value.isEmpty) return null;
    final lower = value.toLowerCase().trim();
    if (lower == 'transparent' || lower == 'none' || lower == 'inherit') return null;
    final m = _hexColorRe.firstMatch(lower);
    if (m != null) {
      var hex = m.group(1)!;
      if (hex.length == 3) {
        hex = hex.split('').map((c) => '$c$c').join();
      }
      if (hex.length == 6) {
        final v = int.tryParse('FF$hex', radix: 16);
        if (v != null) return Color(v);
      } else if (hex.length == 8) {
        final v = int.tryParse(hex, radix: 16);
        if (v != null) return Color(v);
      }
    }
    if (lower.contains('white')) return Colors.white;
    return null;
  }

  static bool _isDarkColor(Color c) {
    return c.computeLuminance() < 0.35;
  }

  static final RegExp _openTagRe = RegExp(r'^<(/?)([a-zA-Z0-9]+)\b([^>]*)>', caseSensitive: false);
  static final RegExp _classAttrRe = RegExp(r'''class\s*=\s*["']([^"']*)["']''', caseSensitive: false);
  static final RegExp _iaqBlkRe = RegExp(r'iaq-blk-([a-z0-9_-]+)', caseSensitive: false);
  static final RegExp _heroLineBreakRe = RegExp(r'<(br|/div|/p|/h[1-6])\b[^>]*>', caseSensitive: false);
  static final RegExp _titleMatchRe = RegExp(r'''<(div|p|span|h[3-5])[^>]*class\s*=\s*["'][^"']*iaq-blk-title[^"']*["'][^>]*>([\s\S]*?)</\1>''', caseSensitive: false);
  static final RegExp _trRe = RegExp(r'<tr\b[^>]*>([\s\S]*?)</tr>', caseSensitive: false);
  static final RegExp _cellRe = RegExp(r'<(th|td)\b[^>]*>([\s\S]*?)</\1>', caseSensitive: false);
  static final RegExp _nestedListRe = RegExp(r'<(ul|ol)\b', caseSensitive: false);
  static final RegExp _liOpenRe = RegExp(r'<li\b[^>]*>', caseSensitive: false);
  static final RegExp _imgSrcRe = RegExp(r'''<img\b[^>]*src\s*=\s*["']([^"']+)["'][^>]*>''', caseSensitive: false);
  static final RegExp _figCapRe = RegExp(r'<figcaption\b[^>]*>([\s\S]*?)</figcaption>', caseSensitive: false);
  static final RegExp _inlineTokenRe = RegExp(r'<(/?)(strong|b|em|i|u|s|del|mark|code|sub|sup|small|a|br|span)\b([^>]*)>', caseSensitive: false);
  static final RegExp _hrefAttrRe = RegExp(r'''href\s*=\s*["']([^"']+)["']''', caseSensitive: false);

  static final Map<String, RegExp> _openTagCache = {};
  static final Map<String, RegExp> _closeTagCache = {};
  static final Map<int, List<_HtmlNode>> _parsedNodesCache = {};

  /// Returns clean plain text stripped of HTML comments, tags, and entities.
  static String toPlainText(String raw) {
    if (raw.isEmpty) return '';
    var s = raw.replaceAll(_commentRe, ' ');
    s = s.replaceAll(_scriptStyleRe, ' ');
    s = s.replaceAll(_blockBreakRe, '\n');
    s = s.replaceAll(_anyTagRe, ' ');
    s = decodeEntities(s);
    s = s.replaceAll(_trailSpaceNlRe, '\n');
    s = s.replaceAll(_multiNlRe, '\n\n');
    s = s.replaceAll(_multiSpaceRe, ' ');
    return s.trim();
  }

  /// Decodes common HTML named and numeric entities.
  static String decodeEntities(String input) {
    if (!input.contains('&')) return input;
    var s = input
        .replaceAll('&nbsp;', ' ')
        .replaceAll('&amp;', '&')
        .replaceAll('&lt;', '<')
        .replaceAll('&gt;', '>')
        .replaceAll('&quot;', '"')
        .replaceAll('&#39;', "'")
        .replaceAll('&apos;', "'")
        .replaceAll('&rsquo;', '’')
        .replaceAll('&lsquo;', '‘')
        .replaceAll('&rdquo;', '”')
        .replaceAll('&ldquo;', '“')
        .replaceAll('&ndash;', '–')
        .replaceAll('&mdash;', '—')
        .replaceAll('&rarr;', '→')
        .replaceAll('&larr;', '←')
        .replaceAll('&harr;', '↔')
        .replaceAll('&uarr;', '↑')
        .replaceAll('&darr;', '↓')
        .replaceAll('&bull;', '•')
        .replaceAll('&middot;', '·')
        .replaceAll('&times;', '×')
        .replaceAll('&divide;', '÷')
        .replaceAll('&plusmn;', '±')
        .replaceAll('&le;', '≤')
        .replaceAll('&ge;', '≥')
        .replaceAll('&deg;', '°')
        .replaceAll('&copy;', '©')
        .replaceAll('&reg;', '®')
        .replaceAll('&hellip;', '…');
    s = s.replaceAllMapped(_numEntityRe, (m) {
      final code = int.tryParse(m.group(1) ?? '');
      return code != null ? String.fromCharCode(code) : m.group(0)!;
    });
    s = s.replaceAllMapped(_hexEntityRe, (m) {
      final code = int.tryParse(m.group(1) ?? '', radix: 16);
      return code != null ? String.fromCharCode(code) : m.group(0)!;
    });
    return s;
  }

  /// Strips leading `Chapter X:`, `अध्याय X:`, or numeric prefixes like `2.1 `.
  static String stripHeadingPrefix(String text) {
    var t = text.trim();
    t = t.replaceFirst(_prefixChapterRe, '');
    t = t.replaceFirst(_prefixNumRe, '');
    return t.trim();
  }

  /// Extracts TOC entries (level 2/3 headings) using the same numbering rules.
  static List<CourseTocItem> extractToc(
    String rawHtml, {
    int? chapterNumber,
    String? chapterTitle,
  }) {
    final cleaned = _sanitizeHtml(rawHtml);
    final items = <CourseTocItem>[];
    final matches = _headingMatchRe.allMatches(cleaned);
    int h2 = 0, h3 = 0, h4 = 0;
    final cleanChapterTitle = (chapterTitle ?? '').trim().toLowerCase();
    bool firstHeadingSkipped = false;

    for (final m in matches) {
      final tag = (m.group(1) ?? 'h2').toLowerCase();
      final rawText = stripHeadingPrefix(toPlainText(m.group(2) ?? ''));
      if (rawText.isEmpty) continue;
      if (!firstHeadingSkipped &&
          tag == 'h2' &&
          cleanChapterTitle.isNotEmpty &&
          rawText.toLowerCase() == cleanChapterTitle) {
        firstHeadingSkipped = true;
        continue;
      }
      firstHeadingSkipped = true;
      String number = '';
      int level = 2;
      if (tag == 'h2') {
        h2++;
        h3 = 0;
        h4 = 0;
        level = 2;
        number = chapterNumber != null ? '$chapterNumber.$h2' : '$h2';
      } else if (tag == 'h3') {
        if (h2 == 0) h2 = 1;
        h3++;
        h4 = 0;
        level = 3;
        number = chapterNumber != null ? '$chapterNumber.$h2.$h3' : '$h2.$h3';
      } else {
        if (h2 == 0) h2 = 1;
        if (h3 == 0) h3 = 1;
        h4++;
        level = 4;
        number = chapterNumber != null ? '$chapterNumber.$h2.$h3.$h4' : '$h2.$h3.$h4';
      }
      items.add(CourseTocItem(level: level, number: number, title: rawText));
    }
    return items;
  }

  static String _sanitizeHtml(String raw) {
    var s = raw.replaceAll(_commentRe, '');
    s = s.replaceAll(_scriptStyleRe, '');
    return s.trim();
  }

  @override
  Widget build(BuildContext context) {
    final cleaned = _sanitizeHtml(html);
    if (cleaned.isEmpty) return const SizedBox.shrink();

    final cacheKey = cleaned.hashCode;
    final nodes = _parsedNodesCache[cacheKey] ?? (() {
      final parsed = _parseTopLevelBlocks(cleaned);
      if (_parsedNodesCache.length > 24) _parsedNodesCache.clear();
      _parsedNodesCache[cacheKey] = parsed;
      return parsed;
    })();
    final renderedItems = <Widget>[];
    final currentSectionWidgets = <Widget>[];
    bool insideSection = false;
    final isDark = AppColors.isDark(context);
    final isStudy = AppColors.isStudy(context);

    void flushSectionCard() {
      if (currentSectionWidgets.isEmpty) return;
      if (!insideSection || compactMode) {
        renderedItems.addAll(currentSectionWidgets);
      } else {
        renderedItems.add(Container(
          margin: const EdgeInsets.only(bottom: 14),
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
          decoration: BoxDecoration(
            color: isDark ? const Color(0xFF131D2B) : (isStudy ? const Color(0xFFFFFCF3) : Colors.white),
            borderRadius: BorderRadius.circular(14),
            border: Border.all(
              color: isDark ? Colors.white.withOpacity(0.09) : (isStudy ? const Color(0xFFE6DEC6) : const Color(0xFFE2E8F0)),
            ),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withOpacity(isDark ? 0.22 : 0.045),
                blurRadius: 10,
                offset: const Offset(0, 3),
              ),
            ],
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: List<Widget>.from(currentSectionWidgets),
          ),
        ));
      }
      currentSectionWidgets.clear();
      insideSection = false;
    }

    int h2 = 0, h3 = 0, h4 = 0;
    bool firstHeadingChecked = false;
    final cleanChapterTitle = (chapterTitle ?? '').trim().toLowerCase();

    for (final node in nodes) {
      if (node.kind == _NodeKind.heading) {
        final rawText = toPlainText(node.innerHtml);
        final stripped = autoNumberHeadings ? stripHeadingPrefix(rawText) : rawText;
        if (stripped.isEmpty) continue;

        if (!firstHeadingChecked &&
            node.level == 2 &&
            autoNumberHeadings &&
            cleanChapterTitle.isNotEmpty &&
            stripped.toLowerCase() == cleanChapterTitle) {
          firstHeadingChecked = true;
          continue;
        }
        firstHeadingChecked = true;

        String label = stripped;
        if (autoNumberHeadings) {
          if (node.level <= 2) {
            h2++;
            h3 = 0;
            h4 = 0;
            label = chapterNumber != null ? '$chapterNumber.$h2 $stripped' : '$h2. $stripped';
          } else if (node.level == 3) {
            if (h2 == 0) h2 = 1;
            h3++;
            h4 = 0;
            label = chapterNumber != null ? '$chapterNumber.$h2.$h3 $stripped' : '$h2.$h3 $stripped';
          } else {
            if (h2 == 0) h2 = 1;
            if (h3 == 0) h3 = 1;
            h4++;
            label = chapterNumber != null ? '$chapterNumber.$h2.$h3.$h4 $stripped' : '$h2.$h3.$h4 $stripped';
          }
        }
        if (node.level <= 2 && !compactMode) {
          flushSectionCard();
          insideSection = true;
        }
        currentSectionWidgets.add(_buildHeading(context, node.level, label, inCard: insideSection && node.level <= 2));
      } else if (node.kind == _NodeKind.heroDiv) {
        flushSectionCard();
        renderedItems.add(_buildHeroBannerDiv(context, node.innerHtml));
      } else if (node.kind == _NodeKind.iaqBlock) {
        currentSectionWidgets.add(_buildIaqBlock(context, node.blockType, node.innerHtml));
      } else if (node.kind == _NodeKind.styledBox) {
        currentSectionWidgets.add(_buildStyledBox(context, node.styleAttrs, node.innerHtml));
      } else if (node.kind == _NodeKind.table) {
        currentSectionWidgets.add(_buildTable(context, node.innerHtml, isFlowchart: false));
      } else if (node.kind == _NodeKind.list) {
        currentSectionWidgets.add(_buildList(context, node.innerHtml, ordered: node.ordered));
      } else if (node.kind == _NodeKind.figure) {
        currentSectionWidgets.add(_buildFigure(context, node.innerHtml));
      } else if (node.kind == _NodeKind.hr) {
        currentSectionWidgets.add(Padding(
          padding: const EdgeInsets.symmetric(vertical: 10),
          child: Divider(color: AppColors.borderOf(context), height: 1),
        ));
      } else if (node.kind == _NodeKind.paragraph) {
        final plain = toPlainText(node.innerHtml);
        if (plain.isEmpty && !node.innerHtml.contains('<img')) continue;
        if (node.innerHtml.contains('<img')) {
          currentSectionWidgets.add(_buildFigure(context, node.innerHtml));
        } else {
          currentSectionWidgets.add(Padding(
            padding: EdgeInsets.only(bottom: compactMode ? 8 : 9),
            child: _buildRichText(context, node.innerHtml, fontSize: baseFontSize),
          ));
        }
      }
    }
    flushSectionCard();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: renderedItems,
    );
  }

  static const Set<String> _blockTags = {
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
    'div', 'p', 'blockquote', 'table', 'ul', 'ol', 'figure', 'hr', 'img',
    'section', 'article', 'header', 'footer', 'aside', 'pre',
  };

  /// Parses top-level HTML elements while keeping consecutive text and inline
  /// tags (`<strong>`, `<em>`, `<span>`, `<a>`, `<sub>`, `<sup>`, `<br>`, etc.)
  /// grouped together inside a single flowing paragraph.
  List<_HtmlNode> _parseTopLevelBlocks(String src) {
    final result = <_HtmlNode>[];
    final inlineBuf = StringBuffer();
    int i = 0;
    final n = src.length;

    void flushInline() {
      final raw = inlineBuf.toString().trim();
      inlineBuf.clear();
      if (raw.isEmpty) return;
      // Strip stray leading/trailing <br> tags
      var cleaned = raw.replaceFirst(_leadingBrRe, '');
      cleaned = cleaned.replaceFirst(_trailingBrRe, '');
      if (cleaned.trim().isNotEmpty && toPlainText(cleaned).isNotEmpty) {
        result.add(_HtmlNode(kind: _NodeKind.paragraph, innerHtml: cleaned.trim()));
      }
    }

    while (i < n) {
      if (src[i] != '<') {
        final nextTag = src.indexOf('<', i);
        final chunk = nextTag == -1 ? src.substring(i) : src.substring(i, nextTag);
        inlineBuf.write(chunk);
        if (nextTag == -1) break;
        i = nextTag;
        continue;
      }

      // Match opening or closing tag
      final tagMatch = _openTagRe.firstMatch(src.substring(i));
      if (tagMatch == null) {
        inlineBuf.write(src[i]);
        i++;
        continue;
      }
      final isClose = tagMatch.group(1) == '/';
      final tagName = (tagMatch.group(2) ?? '').toLowerCase();
      final attrs = tagMatch.group(3) ?? '';
      final fullTag = tagMatch.group(0)!;
      final openEnd = i + tagMatch.end;

      // If it's an inline tag (or closing inline tag), keep it in the flowing buffer!
      if (!_blockTags.contains(tagName)) {
        inlineBuf.write(fullTag);
        i = openEnd;
        continue;
      }

      // Closing block tag without matching open: flush and skip
      if (isClose) {
        flushInline();
        i = openEnd;
        continue;
      }

      // We hit a real block-level opening tag: flush accumulated inline text first
      flushInline();

      if (tagName == 'hr') {
        result.add(const _HtmlNode(kind: _NodeKind.hr, innerHtml: ''));
        i = openEnd;
        continue;
      }
      if (tagName == 'img') {
        result.add(_HtmlNode(kind: _NodeKind.figure, innerHtml: fullTag));
        i = openEnd;
        continue;
      }

      final closeEnd = _findMatchingCloseTag(src, openEnd, tagName);
      final inner = closeEnd.$1;
      final nextIndex = closeEnd.$2;

      if (tagName == 'h1' || tagName == 'h2' || tagName == 'h3' || tagName == 'h4' || tagName == 'h5' || tagName == 'h6') {
        final lvl = int.tryParse(tagName.substring(1)) ?? 2;
        result.add(_HtmlNode(kind: _NodeKind.heading, innerHtml: inner, level: lvl));
      } else if (tagName == 'div' || tagName == 'section' || tagName == 'article') {
        final classMatch = _classAttrRe.firstMatch(attrs);
        final classes = classMatch?.group(1) ?? '';
        final blkMatch = _iaqBlkRe.firstMatch(classes);
        if (blkMatch != null) {
          result.add(_HtmlNode(
            kind: _NodeKind.iaqBlock,
            innerHtml: inner,
            blockType: blkMatch.group(1)!.toLowerCase(),
            styleAttrs: attrs,
          ));
        } else {
          final styleStr = _styleAttrRe.firstMatch(attrs)?.group(1) ?? '';
          final styleLower = styleStr.toLowerCase();
          final hasHeroGradient = styleLower.contains('linear-gradient') &&
              (styleLower.contains('#08783f') || styleLower.contains('#065f') || styleLower.contains('#0b5e') || styleLower.contains('#047857'));
          final hasBoxStyle = styleLower.contains('background') ||
              styleLower.contains('border-left') ||
              (styleLower.contains('border:') && styleLower.contains('border-radius'));
          if (hasHeroGradient) {
            result.add(_HtmlNode(kind: _NodeKind.heroDiv, innerHtml: inner, styleAttrs: styleStr));
          } else if (hasBoxStyle) {
            result.add(_HtmlNode(kind: _NodeKind.styledBox, innerHtml: inner, styleAttrs: styleStr));
          } else {
            // Recursively unwrap plain wrapper divs
            result.addAll(_parseTopLevelBlocks(inner));
          }
        }
      } else if (tagName == 'table') {
        result.add(_HtmlNode(kind: _NodeKind.table, innerHtml: inner));
      } else if (tagName == 'ul' || tagName == 'ol') {
        result.add(_HtmlNode(kind: _NodeKind.list, innerHtml: inner, ordered: tagName == 'ol'));
      } else if (tagName == 'figure') {
        result.add(_HtmlNode(kind: _NodeKind.figure, innerHtml: inner));
      } else {
        result.add(_HtmlNode(kind: _NodeKind.paragraph, innerHtml: inner));
      }
      i = nextIndex;
    }

    flushInline();
    return result;
  }

  /// Finds matching closing tag taking nesting into account.
  (String, int) _findMatchingCloseTag(String src, int start, String tagName) {
    final openRe = _openTagCache.putIfAbsent(tagName, () => RegExp('<$tagName\\b[^>]*>', caseSensitive: false));
    final closeRe = _closeTagCache.putIfAbsent(tagName, () => RegExp('</$tagName\\s*>', caseSensitive: false));
    int depth = 1;
    int pos = start;
    while (pos < src.length) {
      final nextOpen = openRe.firstMatch(src.substring(pos));
      final nextClose = closeRe.firstMatch(src.substring(pos));
      if (nextClose == null) {
        return (src.substring(start), src.length);
      }
      if (nextOpen != null && nextOpen.start < nextClose.start && !nextOpen.group(0)!.endsWith('/>')) {
        depth++;
        pos += nextOpen.end;
      } else {
        depth--;
        if (depth == 0) {
          final inner = src.substring(start, pos + nextClose.start);
          return (inner, pos + nextClose.end);
        }
        pos += nextClose.end;
      }
    }
    return (src.substring(start), src.length);
  }

  Widget _buildHeading(BuildContext context, int level, String text, {bool inCard = false}) {
    final isDark = AppColors.isDark(context);
    final isStudy = AppColors.isStudy(context);
    final color = isDark
        ? const Color(0xFF86EFAC)
        : (isStudy
            ? (level <= 2 ? const Color(0xFF0B5E34) : const Color(0xFF14532D))
            : (level <= 2 ? const Color(0xFF0F172A) : const Color(0xFF1E293B)));
    final size = level <= 2 ? (compactMode ? 15.8 : 17.5) : (level == 3 ? 15.0 : 14.2);

    return Padding(
      padding: EdgeInsets.only(top: inCard ? 0 : (level <= 2 ? (compactMode ? 10 : 16) : 12), bottom: inCard ? 10 : 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            text,
            style: TextStyle(
              fontSize: size,
              fontWeight: FontWeight.w800,
              color: color,
              height: 1.3,
              letterSpacing: -0.1,
            ),
          ),
          if (level <= 2 && !compactMode) ...[
            const SizedBox(height: 8),
            Container(
              height: inCard ? 1.2 : 2,
              width: inCard ? double.infinity : 44,
              color: isDark
                  ? const Color(0xFF22C55E).withOpacity(0.35)
                  : (isStudy ? const Color(0xFFD9D1BA) : const Color(0xFFE2E8F0)),
            ),
          ],
        ],
      ),
    );
  }

  /// Renders inline-styled `<div>` callout boxes (matching the website's
  /// mint Definition boxes, amber Negative Effects boxes, sky-blue Exam boxes,
  /// and crisp nested sub-cards) with automatic Study & Dark mode adaptation.
  Widget _buildStyledBox(BuildContext context, String styleStr, String innerHtml) {
    final isDark = AppColors.isDark(context);
    final isStudy = AppColors.isStudy(context);

    final rawBg = _parseCssColor(_bgStyleRe.firstMatch(styleStr)?.group(1));
    final rawLeft = _parseCssColor(_borderLeftRe.firstMatch(styleStr)?.group(1));
    final rawAll = _parseCssColor(_borderAllRe.firstMatch(styleStr)?.group(1));

    final Color? accent = rawLeft;
    Color bg;
    if (rawBg != null) {
      if (isDark) {
        bg = rawBg.computeLuminance() > 0.6 ? Color.alphaBlend((accent ?? const Color(0xFF08783F)).withOpacity(0.14), const Color(0xFF1A2535)) : rawBg;
      } else if (isStudy && rawBg == Colors.white) {
        bg = const Color(0xFFFDF8EA);
      } else {
        bg = rawBg;
      }
    } else {
      bg = isDark ? const Color(0xFF1A2535) : (isStudy ? const Color(0xFFFDF8EA) : const Color(0xFFF8FAFC));
    }

    final borderCol = isDark
        ? Colors.white.withOpacity(0.10)
        : (rawAll ?? (accent != null ? accent.withOpacity(0.20) : const Color(0xFFE2E8F0)));

    final innerNodes = _parseTopLevelBlocks(innerHtml);
    if (innerNodes.isEmpty) return const SizedBox.shrink();

    return Container(
      margin: const EdgeInsets.only(bottom: 11),
      padding: const EdgeInsets.fromLTRB(13, 11, 13, 9),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(10),
        border: Border(
          left: BorderSide(color: accent ?? borderCol, width: accent != null ? 3.8 : 1.0),
          top: BorderSide(color: borderCol, width: 0.9),
          right: BorderSide(color: borderCol, width: 0.9),
          bottom: BorderSide(color: borderCol, width: 0.9),
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: innerNodes.map((n) {
          if (n.kind == _NodeKind.heading) {
            return Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Text(
                toPlainText(n.innerHtml),
                style: TextStyle(
                  fontSize: n.level <= 3 ? 14.2 : 13.4,
                  fontWeight: FontWeight.w800,
                  color: isDark ? const Color(0xFF86EFAC) : (accent ?? AppColors.textPrimaryOf(context)),
                  height: 1.32,
                ),
              ),
            );
          }
          if (n.kind == _NodeKind.styledBox) {
            return _buildStyledBox(context, n.styleAttrs, n.innerHtml);
          }
          if (n.kind == _NodeKind.iaqBlock) {
            return _buildIaqBlock(context, n.blockType, n.innerHtml);
          }
          if (n.kind == _NodeKind.table) {
            return _buildTable(context, n.innerHtml, isFlowchart: false);
          }
          if (n.kind == _NodeKind.list) {
            return _buildList(context, n.innerHtml, ordered: n.ordered);
          }
          if (n.kind == _NodeKind.figure) {
            return _buildFigure(context, n.innerHtml);
          }
          return Padding(
            padding: const EdgeInsets.only(bottom: 5),
            child: _buildRichText(context, n.innerHtml, fontSize: baseFontSize - 0.35),
          );
        }).toList(),
      ),
    );
  }

  Widget _buildHeroBannerDiv(BuildContext context, String innerHtml) {
    final lines = innerHtml
        .replaceAll(_heroLineBreakRe, '\n')
        .split('\n')
        .map((l) => toPlainText(l))
        .where((l) => l.isNotEmpty)
        .toList();

    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [Color(0xFF08783F), Color(0xFF0B5E34)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(14),
        boxShadow: [
          BoxShadow(
            color: const Color(0xFF08783F).withOpacity(0.18),
            blurRadius: 12,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: lines.asMap().entries.map((e) {
          final idx = e.key;
          final txt = e.value;
          if (idx == 0) {
            return Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Text(
                txt.toUpperCase(),
                style: const TextStyle(
                  fontSize: 10.5,
                  fontWeight: FontWeight.w800,
                  color: Color(0xFFBBF7D0),
                  letterSpacing: 0.6,
                ),
              ),
            );
          }
          if (idx == 1) {
            return Padding(
              padding: const EdgeInsets.only(bottom: 5),
              child: Text(
                txt,
                style: const TextStyle(
                  fontSize: 18,
                  fontWeight: FontWeight.w800,
                  color: Colors.white,
                  height: 1.28,
                ),
              ),
            );
          }
          return Padding(
            padding: const EdgeInsets.only(bottom: 4),
            child: Text(
              txt,
              style: const TextStyle(fontSize: 12.5, color: Color(0xFFECFDF5), height: 1.4),
            ),
          );
        }).toList(),
      ),
    );
  }

  Widget _buildIaqBlock(BuildContext context, String blockType, String innerHtml) {
    final titleMatch = _titleMatchRe.firstMatch(innerHtml);
    final title = titleMatch != null ? toPlainText(titleMatch.group(2) ?? '') : '';
    final bodyHtml = titleMatch != null ? innerHtml.replaceFirst(titleMatch.group(0)!, '').trim() : innerHtml.trim();

    final isDark = AppColors.isDark(context);
    final isStudy = AppColors.isStudy(context);
    final style = _blockPalette(blockType, isDark: isDark, isStudy: isStudy);

    // Flowchart or comparison tables keep clean open styling
    final isTableBlock = blockType == 'comparison' || blockType == 'flowchart';
    final innerNodes = _parseTopLevelBlocks(bodyHtml);

    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: EdgeInsets.fromLTRB(isTableBlock ? 12 : 14, 12, isTableBlock ? 12 : 14, 10),
      decoration: BoxDecoration(
        color: isTableBlock ? Colors.transparent : style.bg,
        borderRadius: BorderRadius.circular(10),
        border: Border(
          left: BorderSide(color: style.accent, width: 3.5),
          top: BorderSide(color: style.border),
          right: BorderSide(color: style.border),
          bottom: BorderSide(color: style.border),
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (title.isNotEmpty) ...[
            Text(
              title.toUpperCase(),
              style: TextStyle(
                fontSize: 11,
                fontWeight: FontWeight.w800,
                color: style.title,
                letterSpacing: 0.55,
              ),
            ),
            const SizedBox(height: 8),
          ],
          ...innerNodes.map((n) {
            if (n.kind == _NodeKind.styledBox) {
              return _buildStyledBox(context, n.styleAttrs, n.innerHtml);
            }
            if (n.kind == _NodeKind.iaqBlock) {
              return _buildIaqBlock(context, n.blockType, n.innerHtml);
            }
            if (n.kind == _NodeKind.table) {
              return _buildTable(context, n.innerHtml, isFlowchart: blockType == 'flowchart');
            }
            if (n.kind == _NodeKind.list) {
              return _buildList(context, n.innerHtml, ordered: n.ordered);
            }
            if (n.kind == _NodeKind.figure) {
              return _buildFigure(context, n.innerHtml);
            }
            if (n.kind == _NodeKind.heading) {
              return Padding(
                padding: const EdgeInsets.only(top: 6, bottom: 4),
                child: Text(
                  toPlainText(n.innerHtml),
                  style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: style.title),
                ),
              );
            }
            return Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: _buildRichText(
                context,
                n.innerHtml,
                fontSize: baseFontSize - 0.2,
                italicDefault: blockType == 'scientific',
              ),
            );
          }),
        ],
      ),
    );
  }

  _BlockStyle _blockPalette(String type, {required bool isDark, required bool isStudy}) {
    final subtleBorder = isDark ? Colors.white.withOpacity(0.08) : (isStudy ? const Color(0xFFE7DFC8) : const Color(0xFFE2E8F0));
    final neutralBg = isDark ? const Color(0xFF1E293B) : (isStudy ? const Color(0xFFFBF5E6) : const Color(0xFFF8FAFC));

    switch (type) {
      case 'definition':
      case 'summary':
      case 'takeaways':
        return _BlockStyle(
          accent: const Color(0xFF08783F),
          title: isDark ? const Color(0xFF4ADE80) : const Color(0xFF065F46),
          bg: isDark ? const Color(0xFF132A22) : (isStudy ? const Color(0xFFF1F6EC) : const Color(0xFFF2FBF6)),
          border: isDark ? const Color(0xFF166534).withOpacity(0.4) : const Color(0xFFD1FAE5),
        );
      case 'exam':
      case 'jrf':
        return _BlockStyle(
          accent: const Color(0xFFD97706),
          title: isDark ? const Color(0xFFFBBF24) : const Color(0xFF92400E),
          bg: isDark ? const Color(0xFF2B2112) : (isStudy ? const Color(0xFFFDF6E3) : const Color(0xFFFFFCF0)),
          border: isDark ? const Color(0xFFB45309).withOpacity(0.35) : const Color(0xFFFDE68A),
        );
      case 'concept':
        return _BlockStyle(
          accent: const Color(0xFF0284C7),
          title: isDark ? const Color(0xFF38BDF8) : const Color(0xFF0369A1),
          bg: neutralBg,
          border: subtleBorder,
        );
      case 'note':
        return _BlockStyle(
          accent: const Color(0xFFDC2626),
          title: isDark ? const Color(0xFFF87171) : const Color(0xFF991B1B),
          bg: isDark ? const Color(0xFF2D161A) : const Color(0xFFFEFAFA),
          border: isDark ? const Color(0xFFDC2626).withOpacity(0.3) : const Color(0xFFFECACA),
        );
      case 'pyq':
        return _BlockStyle(
          accent: const Color(0xFF7E22CE),
          title: isDark ? const Color(0xFFC084FC) : const Color(0xFF6B21A8),
          bg: neutralBg,
          border: subtleBorder,
        );
      case 'formula':
        return _BlockStyle(
          accent: const Color(0xFF4F46E5),
          title: isDark ? const Color(0xFF818CF8) : const Color(0xFF3730A3),
          bg: neutralBg,
          border: subtleBorder,
        );
      case 'trick':
        return _BlockStyle(
          accent: const Color(0xFFE11D48),
          title: isDark ? const Color(0xFFFB7185) : const Color(0xFF9F1239),
          bg: isDark ? const Color(0xFF2E1520) : const Color(0xFFFFF1F2),
          border: subtleBorder,
        );
      case 'scientific':
      case 'diagram':
        return _BlockStyle(
          accent: const Color(0xFF16A34A),
          title: isDark ? const Color(0xFF4ADE80) : const Color(0xFF166534),
          bg: neutralBg,
          border: subtleBorder,
        );
      case 'revision':
      case 'authors':
      case 'flowchart':
        return _BlockStyle(
          accent: const Color(0xFF0D9488),
          title: isDark ? const Color(0xFF2DD4BF) : const Color(0xFF0F766E),
          bg: neutralBg,
          border: subtleBorder,
        );
      case 'facts':
        return _BlockStyle(
          accent: const Color(0xFF2563EB),
          title: isDark ? const Color(0xFF60A5FA) : const Color(0xFF1D4ED8),
          bg: neutralBg,
          border: subtleBorder,
        );
      default:
        return _BlockStyle(
          accent: const Color(0xFF475569),
          title: isDark ? const Color(0xFFCBD5E1) : const Color(0xFF334155),
          bg: neutralBg,
          border: subtleBorder,
        );
    }
  }

  Widget _buildTable(BuildContext context, String tableHtml, {required bool isFlowchart}) {
    final rows = _trRe.allMatches(tableHtml).toList();
    if (rows.isEmpty) return const SizedBox.shrink();

    if (isFlowchart) {
      final steps = <String>[];
      for (final r in rows) {
        final cells = _cellRe.allMatches(r.group(1) ?? '');
        for (final c in cells) {
          final txt = toPlainText(c.group(1) ?? '');
          if (txt.isEmpty || txt == '→' || txt == '->' || txt == '↺') continue;
          steps.add(txt);
        }
      }
      if (steps.isEmpty) return const SizedBox.shrink();

      final isDark = AppColors.isDark(context);
      return Padding(
        padding: const EdgeInsets.only(bottom: 6),
        child: Column(
          children: steps.asMap().entries.map((entry) {
            final idx = entry.key;
            final txt = entry.value;
            final palette = [
              const Color(0xFF08783F),
              const Color(0xFF0F766E),
              const Color(0xFF1D4ED8),
              const Color(0xFFB45309),
              const Color(0xFF334155),
            ];
            final color = palette[idx % palette.length];
            return Column(
              children: [
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                  decoration: BoxDecoration(
                    color: isDark ? color.withOpacity(0.28) : color,
                    borderRadius: BorderRadius.circular(9),
                    border: isDark ? Border.all(color: color.withOpacity(0.7)) : null,
                  ),
                  child: Text(
                    txt,
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: Colors.white, fontSize: 12.8, fontWeight: FontWeight.w700, height: 1.35),
                  ),
                ),
                if (idx < steps.length - 1)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 3),
                    child: Icon(Icons.arrow_downward_rounded, size: 17, color: AppColors.textSecondaryOf(context)),
                  ),
              ],
            );
          }).toList(),
        ),
      );
    }

    final parsedRows = <List<_TableCellData>>[];
    int maxCols = 0;
    for (final r in rows) {
      final rowInner = r.group(1) ?? '';
      final cellMatches = _cellRe.allMatches(rowInner);
      final cells = <_TableCellData>[];
      for (final cm in cellMatches) {
        cells.add(_TableCellData(
          isHeader: (cm.group(1) ?? '').toLowerCase() == 'th',
          html: cm.group(2) ?? '',
        ));
      }
      if (cells.isNotEmpty) {
        if (cells.length > maxCols) maxCols = cells.length;
        parsedRows.add(cells);
      }
    }
    if (parsedRows.isEmpty || maxCols == 0) return const SizedBox.shrink();

    final isDark = AppColors.isDark(context);
    final hasDarkHeaderStyle = tableHtml.toLowerCase().contains('#08783f') ||
        tableHtml.toLowerCase().contains('#065f') ||
        tableHtml.toLowerCase().contains('#0b5e');
    final headerBg = hasDarkHeaderStyle
        ? const Color(0xFF08783F)
        : (isDark ? const Color(0xFF133326) : const Color(0xFFEDF8F2));
    final borderColor = isDark ? Colors.white12 : const Color(0xFFDDE5E0);
    final zebraBg = isDark ? Colors.white.withOpacity(0.03) : const Color(0xFFFAFAFA);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Container(
          margin: EdgeInsets.only(bottom: maxCols >= 3 ? 4 : 10),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: borderColor),
          ),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(8),
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Table(
                defaultColumnWidth: IntrinsicColumnWidth(flex: maxCols <= 2 ? 1 : null),
                border: TableBorder.symmetric(
                  inside: BorderSide(color: borderColor, width: 0.7),
                ),
                children: parsedRows.asMap().entries.map((entry) {
                  final rIdx = entry.key;
                  final rowCells = entry.value;
                  final isHeaderRow = rowCells.first.isHeader || (rIdx == 0 && parsedRows.length > 1);
                  return TableRow(
                    decoration: BoxDecoration(
                      color: isHeaderRow ? headerBg : (rIdx.isEven ? zebraBg : Colors.transparent),
                    ),
                    children: List.generate(maxCols, (cIdx) {
                      final cell = cIdx < rowCells.length ? rowCells[cIdx] : null;
                      return Container(
                        constraints: BoxConstraints(
                          minWidth: maxCols <= 2 ? 128 : (maxCols == 3 ? 104 : 94),
                          maxWidth: maxCols >= 3 ? 210 : 250,
                        ),
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                        child: cell == null
                            ? const SizedBox.shrink()
                            : _buildRichText(
                                context,
                                cell.html,
                                fontSize: 12.6,
                                boldDefault: isHeaderRow,
                                overrideColor: (isHeaderRow && hasDarkHeaderStyle) ? Colors.white : null,
                              ),
                      );
                    }),
                  );
                }).toList(),
              ),
            ),
          ),
        ),
        if (maxCols >= 3)
          Padding(
            padding: const EdgeInsets.only(bottom: 10, right: 2),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.end,
              children: [
                Text(
                  'Swipe table horizontally',
                  style: TextStyle(fontSize: 10.5, fontStyle: FontStyle.italic, color: AppColors.textSecondaryOf(context)),
                ),
                const SizedBox(width: 4),
                Icon(Icons.arrow_forward_rounded, size: 12, color: AppColors.textSecondaryOf(context)),
              ],
            ),
          ),
      ],
    );
  }

  Widget _buildList(BuildContext context, String listHtml, {required bool ordered}) {
    final items = _extractTopLevelLi(listHtml);
    if (items.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: EdgeInsets.only(bottom: compactMode ? 6 : 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: items.asMap().entries.map((entry) {
          final idx = entry.key;
          final liHtml = entry.value;
          final marker = ordered ? '${idx + 1}.' : '•';

          // Separate nested ul/ol if present
          final nestedUlIdx = liHtml.indexOf(_nestedListRe);
          final mainHtml = nestedUlIdx == -1 ? liHtml : liHtml.substring(0, nestedUlIdx);
          final nestedHtml = nestedUlIdx == -1 ? '' : liHtml.substring(nestedUlIdx);

          return Padding(
            padding: const EdgeInsets.only(bottom: 5),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(
                      width: ordered ? 22 : 16,
                      child: Text(
                        marker,
                        style: TextStyle(
                          fontSize: baseFontSize,
                          fontWeight: FontWeight.w700,
                          color: AppColors.isDark(context) ? const Color(0xFF4ADE80) : AppColors.primary,
                          height: 1.5,
                        ),
                      ),
                    ),
                    Expanded(
                      child: _buildRichText(context, mainHtml, fontSize: baseFontSize - 0.1),
                    ),
                  ],
                ),
                if (nestedHtml.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(left: 20, top: 4),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: _parseTopLevelBlocks(nestedHtml).map((sub) {
                        if (sub.kind == _NodeKind.list) {
                          return _buildList(context, sub.innerHtml, ordered: sub.ordered);
                        }
                        return _buildRichText(context, sub.innerHtml, fontSize: baseFontSize - 0.3);
                      }).toList(),
                    ),
                  ),
              ],
            ),
          );
        }).toList(),
      ),
    );
  }

  List<String> _extractTopLevelLi(String src) {
    final out = <String>[];
    int pos = 0;
    while (pos < src.length) {
      final m = _liOpenRe.firstMatch(src.substring(pos));
      if (m == null) break;
      final openEnd = pos + m.end;
      final res = _findMatchingCloseTag(src, openEnd, 'li');
      out.add(res.$1.trim());
      pos = res.$2;
    }
    return out;
  }

  Widget _buildFigure(BuildContext context, String htmlFrag) {
    final imgMatch = _imgSrcRe.firstMatch(htmlFrag);
    final url = imgMatch?.group(1)?.trim() ?? '';
    final capMatch = _figCapRe.firstMatch(htmlFrag);
    final caption = capMatch != null ? toPlainText(capMatch.group(1) ?? '') : '';

    if (!url.startsWith('http')) return const SizedBox.shrink();

    return GestureDetector(
      onTap: () => _openZoomLightbox(context, url, caption),
      child: Container(
        margin: const EdgeInsets.only(bottom: 14),
        decoration: BoxDecoration(
          color: AppColors.surfaceOf(context),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: AppColors.borderOf(context)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ClipRRect(
              borderRadius: BorderRadius.vertical(
                top: const Radius.circular(12),
                bottom: Radius.circular(caption.isEmpty ? 12 : 0),
              ),
              child: Image.network(
                url,
                fit: BoxFit.contain,
                cacheWidth: 1080,
                errorBuilder: (_, __, ___) => const Padding(
                  padding: EdgeInsets.all(20),
                  child: Icon(Icons.broken_image_outlined, size: 32, color: Colors.grey),
                ),
              ),
            ),
            if (caption.isNotEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Flexible(
                      child: Text(
                        caption,
                        textAlign: TextAlign.center,
                        style: TextStyle(fontSize: 12, fontStyle: FontStyle.italic, color: AppColors.textSecondaryOf(context)),
                      ),
                    ),
                    const SizedBox(width: 6),
                    Icon(Icons.zoom_in_rounded, size: 15, color: AppColors.primary),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }

  void _openZoomLightbox(BuildContext context, String url, String caption) {
    showDialog(
      context: context,
      builder: (ctx) => Dialog(
        backgroundColor: Colors.black,
        insetPadding: const EdgeInsets.all(10),
        child: Stack(
          children: [
            InteractiveViewer(
              minScale: 0.8,
              maxScale: 4.5,
              child: Center(
                child: Image.network(url, fit: BoxFit.contain),
              ),
            ),
            Positioned(
              top: 8,
              right: 8,
              child: IconButton(
                style: IconButton.styleFrom(backgroundColor: Colors.black54),
                icon: const Icon(Icons.close, color: Colors.white),
                onPressed: () => Navigator.pop(ctx),
              ),
            ),
            if (caption.isNotEmpty)
              Positioned(
                bottom: 10,
                left: 14,
                right: 14,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                  decoration: BoxDecoration(color: Colors.black54, borderRadius: BorderRadius.circular(8)),
                  child: Text(caption, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 12)),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buildRichText(
    BuildContext context,
    String inlineHtml, {
    required double fontSize,
    bool boldDefault = false,
    bool italicDefault = false,
    Color? overrideColor,
  }) {
    final textColor = overrideColor ?? AppColors.textPrimaryOf(context);
    final isDark = AppColors.isDark(context);
    final linkColor = isDark ? const Color(0xFF4ADE80) : AppColors.primary;
    final spans = _parseInlineSpans(
      inlineHtml,
      TextStyle(
        fontSize: fontSize,
        height: 1.58,
        color: textColor,
        fontWeight: boldDefault ? FontWeight.w700 : FontWeight.w400,
        fontStyle: italicDefault ? FontStyle.italic : FontStyle.normal,
      ),
      linkColor,
      isDark: isDark,
    );
    if (spans.isEmpty) return const SizedBox.shrink();
    return SelectableText.rich(TextSpan(children: spans));
  }

  List<InlineSpan> _parseInlineSpans(String html, TextStyle baseStyle, Color linkColor, {bool isDark = false}) {
    final spans = <InlineSpan>[];
    final tokenRe = _inlineTokenRe;
    int pos = 0;
    final styleStack = <TextStyle>[baseStyle];
    String? activeHref;

    void pushText(String raw) {
      if (raw.isEmpty) return;
      final decoded = decodeEntities(raw.replaceAll(_anyTagRe, ''));
      if (decoded.isEmpty) return;
      final current = styleStack.last;
      if (activeHref != null && activeHref!.startsWith('http')) {
        final href = activeHref!;
        spans.add(TextSpan(
          text: decoded,
          style: current.copyWith(color: linkColor, decoration: TextDecoration.underline),
          recognizer: TapGestureRecognizer()
            ..onTap = () async {
              final uri = Uri.tryParse(href);
              if (uri != null && await canLaunchUrl(uri)) {
                await launchUrl(uri, mode: LaunchMode.externalApplication);
              }
            },
        ));
      } else {
        spans.add(TextSpan(text: decoded, style: current));
      }
    }

    for (final m in tokenRe.allMatches(html)) {
      if (m.start > pos) {
        pushText(html.substring(pos, m.start));
      }
      final isClose = m.group(1) == '/';
      final tag = (m.group(2) ?? '').toLowerCase();
      final attrs = m.group(3) ?? '';

      if (tag == 'br') {
        spans.add(const TextSpan(text: '\n'));
      } else if (isClose) {
        if (tag == 'a') activeHref = null;
        if (styleStack.length > 1) styleStack.removeLast();
      } else {
        var next = styleStack.last;
        if (tag == 'strong' || tag == 'b') {
          next = next.copyWith(fontWeight: FontWeight.w700);
        } else if (tag == 'em' || tag == 'i') {
          next = next.copyWith(fontStyle: FontStyle.italic);
        } else if (tag == 'u') {
          next = next.copyWith(decoration: TextDecoration.underline);
        } else if (tag == 's' || tag == 'del') {
          next = next.copyWith(decoration: TextDecoration.lineThrough);
        } else if (tag == 'mark') {
          next = next.copyWith(backgroundColor: const Color(0xFFFEF08A), color: const Color(0xFF1F2937));
        } else if (tag == 'code') {
          next = next.copyWith(fontFamily: 'monospace', fontSize: (next.fontSize ?? 14) * 0.92);
        } else if (tag == 'small') {
          next = next.copyWith(fontSize: (next.fontSize ?? 14) * 0.85);
        } else if (tag == 'sub' || tag == 'sup') {
          next = next.copyWith(fontSize: (next.fontSize ?? 14) * 0.78);
        } else if (tag == 'a') {
          final hm = _hrefAttrRe.firstMatch(attrs);
          activeHref = hm?.group(1);
        } else if (tag == 'span') {
          final styleStr = _styleAttrRe.firstMatch(attrs)?.group(1) ?? '';
          final c = _parseCssColor(_textColorStyleRe.firstMatch(styleStr)?.group(1));
          if (c != null && !(isDark && _isDarkColor(c))) {
            next = next.copyWith(color: c);
          }
          if (_fontWeightBoldRe.hasMatch(styleStr)) {
            next = next.copyWith(fontWeight: FontWeight.w700);
          }
        }
        styleStack.add(next);
      }
      pos = m.end;
    }

    if (pos < html.length) {
      pushText(html.substring(pos));
    }
    return spans;
  }
}

class CourseTocItem {
  final int level;
  final String number;
  final String title;

  const CourseTocItem({
    required this.level,
    required this.number,
    required this.title,
  });
}

enum _NodeKind { heading, paragraph, iaqBlock, styledBox, heroDiv, table, list, figure, hr }

class _HtmlNode {
  final _NodeKind kind;
  final String innerHtml;
  final int level;
  final String blockType;
  final bool ordered;
  final String styleAttrs;

  const _HtmlNode({
    required this.kind,
    required this.innerHtml,
    this.level = 2,
    this.blockType = '',
    this.ordered = false,
    this.styleAttrs = '',
  });
}

class _BlockStyle {
  final Color accent;
  final Color title;
  final Color bg;
  final Color border;

  const _BlockStyle({
    required this.accent,
    required this.title,
    required this.bg,
    required this.border,
  });
}

class _TableCellData {
  final bool isHeader;
  final String html;

  const _TableCellData({required this.isHeader, required this.html});
}
