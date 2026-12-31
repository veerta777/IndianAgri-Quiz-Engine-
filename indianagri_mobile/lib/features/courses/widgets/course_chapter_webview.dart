import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart' show rootBundle;
import 'package:url_launcher/url_launcher.dart';
import 'package:webview_flutter/webview_flutter.dart';
import '../../../core/constants/app_colors.dart';

/// Hybrid digital textbook chapter reader rendered inside a local WebView
/// powered by the exact WordPress plugin stylesheet (`courses-frontend.css`).
///
/// Native Flutter chrome (AppBar, thin reading progress bar, EN/HI switch,
/// Prev/Next Chapter, Mark as Complete, and Quiz CBT launcher) communicates
/// cleanly with this WebView via JS channels.
class CourseChapterWebView extends StatefulWidget {
  final String notesHtml;
  final String chapterTitle;
  final int? chapterNumber;
  final String? subjectTitle;
  final int estimatedMinutes;
  final String selectedLang;
  final bool hasHindi;
  final String videoUrl;
  final String pdfUrl;
  final String fallbackExamPoints;
  final List<Map<String, String>> diagrams;
  final List<Map<String, dynamic>> quizzes;
  final double fontScale;
  final bool revisionMode;
  final double initialScrollFraction;
  final List<Map<String, dynamic>> savedHighlights;
  final ValueChanged<double>? onScrollProgress;
  final ValueChanged<int>? onStartQuiz;
  final ValueChanged<String>? onSwitchLang;
  final void Function(String quote, bool withNote)? onHighlightSelected;
  final ValueChanged<String>? onReportTap;

  const CourseChapterWebView({
    super.key,
    required this.notesHtml,
    required this.chapterTitle,
    this.chapterNumber,
    this.subjectTitle,
    this.estimatedMinutes = 0,
    this.selectedLang = 'en',
    this.hasHindi = false,
    this.videoUrl = '',
    this.pdfUrl = '',
    this.fallbackExamPoints = '',
    this.diagrams = const [],
    this.quizzes = const [],
    this.fontScale = 1.0,
    this.revisionMode = false,
    this.initialScrollFraction = 0.0,
    this.savedHighlights = const [],
    this.onScrollProgress,
    this.onStartQuiz,
    this.onSwitchLang,
    this.onHighlightSelected,
    this.onReportTap,
  });

  @override
  State<CourseChapterWebView> createState() => _CourseChapterWebViewState();
}

class _CourseChapterWebViewState extends State<CourseChapterWebView> {
  static String? _cachedPluginCss;

  WebViewController? _controller;
  bool _ready = false;
  String _lastContentSignature = '';
  String _lastMode = '';
  double _lastFontScale = 1.0;
  bool _lastRevisionMode = false;

  @override
  void initState() {
    super.initState();
    _initController();
  }

  @override
  void didUpdateWidget(covariant CourseChapterWebView oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (_controller == null) return;
    final contentSig = _computeContentSignature();
    final mode = _displayModeOf(context);
    if (contentSig != _lastContentSignature) {
      _loadCurrentHtml();
    } else if (mode != _lastMode ||
        (widget.fontScale - _lastFontScale).abs() > 0.001 ||
        widget.revisionMode != _lastRevisionMode) {
      _lastMode = mode;
      _lastFontScale = widget.fontScale;
      _lastRevisionMode = widget.revisionMode;
      _applyLiveDisplay(mode, widget.fontScale, widget.revisionMode);
    }
  }

  String _displayModeOf(BuildContext ctx) {
    if (AppColors.isDark(ctx)) return 'dark';
    if (AppColors.isStudy(ctx)) return 'study';
    return 'light';
  }

  String _computeContentSignature() {
    return '${widget.selectedLang}|${widget.chapterNumber}|${widget.chapterTitle}|${widget.notesHtml.hashCode}|${widget.quizzes.length}|${widget.diagrams.length}';
  }

  void _applyLiveDisplay(String mode, double scale, bool revision) {
    if (_controller == null) return;
    final fontPx = (15.0 * scale.clamp(0.85, 1.35)).toStringAsFixed(1);
    _controller!.runJavaScript("window.__iaqApplyDisplay && window.__iaqApplyDisplay('$mode', $fontPx, ${revision ? 'true' : 'false'});");
  }

  Future<String> _getPluginCss() async {
    if (_cachedPluginCss != null) return _cachedPluginCss!;
    try {
      final css = await rootBundle.loadString('assets/css/courses-frontend.css');
      _cachedPluginCss = css;
      return css;
    } catch (_) {
      _cachedPluginCss = '';
      return '';
    }
  }

  Future<void> _initController() async {
    final controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(Colors.transparent)
      ..addJavaScriptChannel(
        'IaqProgress',
        onMessageReceived: (JavaScriptMessage msg) {
          final val = double.tryParse(msg.message);
          if (val != null && widget.onScrollProgress != null) {
            widget.onScrollProgress!(val.clamp(0.03, 1.0));
          }
        },
      )
      ..addJavaScriptChannel(
        'IaqAction',
        onMessageReceived: (JavaScriptMessage msg) async {
          final raw = msg.message;
          if (raw.startsWith('quiz:')) {
            final qId = int.tryParse(raw.substring(5)) ?? 0;
            if (qId > 0 && widget.onStartQuiz != null) {
              widget.onStartQuiz!(qId);
            }
          } else if (raw.startsWith('lang:')) {
            final code = raw.substring(5).trim();
            if ((code == 'en' || code == 'hi') && widget.onSwitchLang != null) {
              widget.onSwitchLang!(code);
            }
          } else if (raw.startsWith('hl:')) {
            final quote = raw.substring(3).trim();
            if (quote.isNotEmpty && widget.onHighlightSelected != null) {
              widget.onHighlightSelected!(quote, false);
            }
          } else if (raw.startsWith('note:')) {
            final quote = raw.substring(5).trim();
            if (quote.isNotEmpty && widget.onHighlightSelected != null) {
              widget.onHighlightSelected!(quote, true);
            }
          } else if (raw.startsWith('report:')) {
            final kind = raw.substring(7).trim();
            if (widget.onReportTap != null) {
              widget.onReportTap!(kind == 'error' ? 'error' : 'doubt');
            }
          } else if (raw.startsWith('url:')) {
            final url = raw.substring(4).trim();
            final uri = Uri.tryParse(url);
            if (uri != null && await canLaunchUrl(uri)) {
              await launchUrl(uri, mode: LaunchMode.externalApplication);
            }
          }
        },
      )
      ..setNavigationDelegate(
        NavigationDelegate(
          onNavigationRequest: (NavigationRequest request) async {
            final url = request.url;
            if (url.startsWith('about:') || url.startsWith('data:') || url.startsWith('file:')) {
              return NavigationDecision.navigate;
            }
            if (url.startsWith('http://') || url.startsWith('https://')) {
              final uri = Uri.tryParse(url);
              if (uri != null && await canLaunchUrl(uri)) {
                await launchUrl(uri, mode: LaunchMode.externalApplication);
              }
              return NavigationDecision.prevent;
            }
            return NavigationDecision.navigate;
          },
          onPageFinished: (_) {
            if (mounted && !_ready) {
              setState(() => _ready = true);
            }
          },
        ),
      );

    _controller = controller;
    await _loadCurrentHtml();
  }

  Future<void> _loadCurrentHtml() async {
    if (_controller == null || !mounted) return;
    final css = await _getPluginCss();
    if (!mounted) return;

    final mode = _displayModeOf(context);
    _lastContentSignature = _computeContentSignature();
    _lastMode = mode;
    _lastFontScale = widget.fontScale;
    _lastRevisionMode = widget.revisionMode;
    final doc = _buildDocumentHtml(css: css, mode: mode);
    await _controller!.loadHtmlString(doc, baseUrl: 'https://www.indianagriexam.com/');
  }

  String _esc(String s) {
    return const HtmlEscape().convert(s);
  }

  String _buildDocumentHtml({required String css, required String mode}) {
    final chNum = widget.chapterNumber;
    final displayTitle = chNum != null ? 'Chapter $chNum: ${widget.chapterTitle}' : widget.chapterTitle;
    final metaParts = <String>[];
    if ((widget.subjectTitle ?? '').trim().isNotEmpty) {
      metaParts.add(widget.subjectTitle!.trim());
    }
    if (chNum != null) {
      metaParts.add('Chapter $chNum');
    }
    final metaLine = metaParts.join(' • ');

    final langToggleHtml = widget.hasHindi
        ? '''
<div class="iaq-mob-lang-wrap">
  <button type="button" class="iaq-mob-lang-btn ${widget.selectedLang == 'en' ? 'is-active' : ''}" onclick="IaqAction.postMessage('lang:en')">English</button>
  <button type="button" class="iaq-mob-lang-btn ${widget.selectedLang == 'hi' ? 'is-active' : ''}" onclick="IaqAction.postMessage('lang:hi')">हिन्दी</button>
</div>
'''
        : '';

    final mediaBtns = <String>[];
    if (widget.videoUrl.isNotEmpty) {
      mediaBtns.add('<a href="${_esc(widget.videoUrl)}" class="iaq-mob-media-btn is-video">Watch Video Lecture</a>');
    }
    if (widget.pdfUrl.isNotEmpty) {
      mediaBtns.add('<a href="${_esc(widget.pdfUrl)}" class="iaq-mob-media-btn is-pdf">Open PDF Notes</a>');
    }
    final mediaHtml = mediaBtns.isNotEmpty ? '<div class="iaq-mob-media-row">${mediaBtns.join('')}</div>' : '';

    final examFallbackHtml = (widget.fallbackExamPoints.isNotEmpty && !widget.notesHtml.toLowerCase().contains('iaq-blk-exam'))
        ? '''
<div class="iaq-blk iaq-blk-exam">
  <div class="iaq-blk-title">${widget.selectedLang == 'hi' ? 'महत्वपूर्ण परीक्षा बिंदु' : 'Important Exam Points'}</div>
  <p>${_esc(widget.fallbackExamPoints).replaceAll('\n', '<br>')}</p>
</div>
'''
        : '';

    final diagramsHtml = widget.diagrams.map((d) {
      final url = d['url'] ?? '';
      final cap = d['caption'] ?? '';
      if (!url.startsWith('http')) return '';
      return '''
<figure class="iaq-crs-diagram-card">
  <img src="${_esc(url)}" alt="${_esc(cap)}" loading="lazy" />
  ${cap.isNotEmpty ? '<figcaption>${_esc(cap)}</figcaption>' : ''}
</figure>
''';
    }).join('');

    final quizzesHtml = widget.quizzes.isNotEmpty
        ? '''
<div class="iaq-mob-quiz-card">
  <div class="iaq-mob-quiz-head">Chapter Practice MCQs &amp; Assessment</div>
  <div class="iaq-mob-quiz-sub">Test your understanding immediately after reading this chapter.</div>
  ${widget.quizzes.map((qz) {
      final qId = int.tryParse('${qz['quiz_id'] ?? qz['id'] ?? 0}') ?? 0;
      final qTitle = _esc('${qz['quiz_title'] ?? qz['title'] ?? 'Chapter Quiz'}');
      final totalQ = int.tryParse('${qz['total_questions'] ?? 0}') ?? 0;
      return '''
<div class="iaq-mob-quiz-row">
  <div class="iaq-mob-quiz-info">
    <div class="iaq-mob-quiz-title">$qTitle</div>
    <div class="iaq-mob-quiz-meta">$totalQ MCQs</div>
  </div>
  <button type="button" class="iaq-mob-quiz-btn" onclick="IaqAction.postMessage('quiz:$qId')">Start</button>
</div>
''';
    }).join('')}
</div>
'''
        : '';

    final bodyBg = mode == 'dark'
        ? '#0f172a'
        : (mode == 'study' ? '#f7f3e8' : '#f8fafc');
    final bodyFg = mode == 'dark' ? '#e2e8f0' : '#1e293b';
    final cardBg = mode == 'dark' ? '#1e293b' : (mode == 'study' ? '#fffcf4' : '#ffffff');
    final borderCol = mode == 'dark' ? 'rgba(255,255,255,0.1)' : (mode == 'study' ? '#e6dec8' : '#e2e8f0');

    final safeChapterTitleJson = jsonEncode(widget.chapterTitle);
    final safeChapterNumJson = chNum != null ? '$chNum' : 'null';
    final safeHighlightsJson = jsonEncode(
      widget.savedHighlights.map((h) => {'q': (h['quote'] ?? '').toString(), 'c': (h['color'] ?? 'yellow').toString()}).toList(),
    );

    return '''
<!DOCTYPE html>
<html lang="${widget.selectedLang}" data-iaq-display-mode="$mode" data-iaq-revision-mode="${widget.revisionMode ? 'true' : 'false'}">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0" />
<style>
$css

/* Mobile hybrid reader polish */
* { box-sizing: border-box; }
html, body {
  margin: 0 !important;
  padding: 0 !important;
  background: $bodyBg !important;
  color: $bodyFg !important;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans Devanagari", "Helvetica Neue", Arial, sans-serif;
  -webkit-font-smoothing: antialiased;
  overflow-x: hidden;
}
.iaq-mob-reader-shell {
  padding: 12px 12px 28px 12px;
  max-width: 100%;
}
.iaq-crs-player-article {
  max-width: 100% !important;
  margin: 0 !important;
  padding: 0 !important;
  background: transparent !important;
  box-shadow: none !important;
  border: none !important;
}
.iaq-mob-ch-header {
  background: $cardBg;
  border: 1px solid $borderCol;
  border-radius: 14px;
  padding: 14px 15px;
  margin-bottom: 12px;
}
.iaq-mob-ch-meta {
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: ${mode == 'dark' ? '#4ade80' : '#08783f'};
  margin-bottom: 4px;
}
.iaq-mob-ch-title {
  margin: 0;
  font-size: 19px;
  font-weight: 800;
  line-height: 1.3;
  color: ${mode == 'study' ? '#0b5e34' : bodyFg};
}
.iaq-mob-ch-time {
  margin-top: 6px;
  font-size: 11.5px;
  font-weight: 600;
  color: ${mode == 'dark' ? '#94a3b8' : '#64748b'};
}
.iaq-mob-lang-wrap {
  display: flex;
  gap: 6px;
  background: $cardBg;
  border: 1px solid $borderCol;
  border-radius: 999px;
  padding: 4px;
  margin-bottom: 12px;
}
.iaq-mob-lang-btn {
  flex: 1;
  border: none;
  background: transparent;
  color: $bodyFg;
  font-size: 13px;
  font-weight: 700;
  padding: 8px 12px;
  border-radius: 999px;
  cursor: pointer;
}
.iaq-mob-lang-btn.is-active {
  background: #08783f;
  color: #ffffff;
}
.iaq-mob-toc {
  background: $cardBg;
  border: 1px solid $borderCol;
  border-radius: 12px;
  margin-bottom: 14px;
  overflow: hidden;
}
.iaq-mob-toc-toggle {
  width: 100%;
  display: flex;
  justify-content: space-between;
  align-items: center;
  border: none;
  background: transparent;
  color: $bodyFg;
  padding: 11px 14px;
  font-size: 13px;
  font-weight: 800;
  text-align: left;
  cursor: pointer;
}
.iaq-mob-toc-list {
  display: none;
  margin: 0;
  padding: 0 14px 12px 14px;
  list-style: none;
}
.iaq-mob-toc.is-open .iaq-mob-toc-list {
  display: block;
}
.iaq-mob-toc-list li {
  margin: 5px 0;
  font-size: 12.6px;
  line-height: 1.4;
}
.iaq-mob-toc-list li.is-sub {
  padding-left: 14px;
  font-size: 12px;
  opacity: 0.85;
}
.iaq-mob-toc-list li.is-sub-2 {
  padding-left: 28px;
  font-size: 11.5px;
  opacity: 0.78;
}
.iaq-mob-toc-list a {
  color: inherit;
  text-decoration: none;
  font-weight: 600;
}
.iaq-mob-media-row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 14px;
}
.iaq-mob-media-btn {
  display: inline-block;
  padding: 9px 14px;
  border-radius: 10px;
  font-size: 12.5px;
  font-weight: 700;
  color: #ffffff !important;
  text-decoration: none !important;
}
.iaq-mob-media-btn.is-video { background: #dc2626; }
.iaq-mob-media-btn.is-pdf { background: #08783f; }
.iaq-crs-notes-body {
  font-size: ${(15.0 * widget.fontScale.clamp(0.85, 1.35)).toStringAsFixed(1)}px !important;
  line-height: 1.68 !important;
  word-wrap: break-word;
}
/* Live display mode overrides for instant zero-reload switching */
html[data-iaq-display-mode="light"], html[data-iaq-display-mode="light"] body {
  background: #f8fafc !important;
  color: #1e293b !important;
}
html[data-iaq-display-mode="light"] .iaq-mob-ch-header,
html[data-iaq-display-mode="light"] .iaq-mob-lang-wrap,
html[data-iaq-display-mode="light"] .iaq-mob-toc,
html[data-iaq-display-mode="light"] .iaq-mob-quiz-row {
  background: #ffffff !important;
  border-color: #e2e8f0 !important;
  color: #1e293b !important;
}
html[data-iaq-display-mode="light"] .iaq-mob-ch-title { color: #0f172a !important; }
html[data-iaq-display-mode="study"], html[data-iaq-display-mode="study"] body {
  background: #f7f3e8 !important;
  color: #1e293b !important;
}
html[data-iaq-display-mode="study"] .iaq-mob-ch-header,
html[data-iaq-display-mode="study"] .iaq-mob-lang-wrap,
html[data-iaq-display-mode="study"] .iaq-mob-toc,
html[data-iaq-display-mode="study"] .iaq-mob-quiz-row {
  background: #fffcf4 !important;
  border-color: #e6dec8 !important;
  color: #1e293b !important;
}
html[data-iaq-display-mode="study"] .iaq-mob-ch-title { color: #0b5e34 !important; }
html[data-iaq-display-mode="dark"], html[data-iaq-display-mode="dark"] body {
  background: #0f172a !important;
  color: #e2e8f0 !important;
}
html[data-iaq-display-mode="dark"] .iaq-mob-ch-header,
html[data-iaq-display-mode="dark"] .iaq-mob-lang-wrap,
html[data-iaq-display-mode="dark"] .iaq-mob-toc,
html[data-iaq-display-mode="dark"] .iaq-mob-quiz-row {
  background: #1e293b !important;
  border-color: rgba(255,255,255,0.12) !important;
  color: #e2e8f0 !important;
}
html[data-iaq-display-mode="dark"] .iaq-mob-ch-title { color: #f8fafc !important; }
html[data-iaq-display-mode="dark"] .iaq-mob-lang-btn,
html[data-iaq-display-mode="dark"] .iaq-mob-toc-toggle,
html[data-iaq-display-mode="dark"] .iaq-mob-quiz-title { color: #e2e8f0 !important; }
html[data-iaq-display-mode="dark"] .iaq-mob-quiz-card {
  background: #132a22 !important;
  border-color: #166534 !important;
}
html[data-iaq-display-mode="dark"] .iaq-mob-quiz-head { color: #86efac !important; }

/* Revision Mode (Exam Points Only): hides long prose, keeps definitions, formulas, tables & PYQs */
html[data-iaq-revision-mode="true"] #iaq-mob-notes-body > p,
html[data-iaq-revision-mode="true"] #iaq-mob-notes-body > ul,
html[data-iaq-revision-mode="true"] #iaq-mob-notes-body > ol,
html[data-iaq-revision-mode="true"] #iaq-mob-notes-body .iaq-blk-example {
  display: none !important;
}
html[data-iaq-revision-mode="true"] .iaq-mob-rev-banner {
  display: block !important;
}
.iaq-mob-rev-banner {
  display: none;
  background: #fef3c7;
  color: #92400e;
  border: 1px solid #fde68a;
  border-radius: 10px;
  padding: 9px 12px;
  font-size: 12px;
  font-weight: 700;
  margin-bottom: 12px;
}
html[data-iaq-display-mode="dark"] .iaq-mob-rev-banner {
  background: #2b2112;
  color: #fbbf24;
  border-color: rgba(245,158,11,0.35);
}
mark.iaq-user-hl {
  background: #fef08a;
  color: #1f2937;
  padding: 1px 2px;
  border-radius: 3px;
}
mark.iaq-user-hl.is-green {
  background: #bbf7d0;
  color: #064e3b;
}
#iaq-sel-bar {
  position: fixed;
  left: 50%;
  bottom: 14px;
  transform: translateX(-50%);
  display: none;
  gap: 8px;
  background: #0f172a;
  padding: 6px 10px;
  border-radius: 999px;
  box-shadow: 0 8px 24px rgba(0,0,0,0.32);
  z-index: 99990;
}
#iaq-sel-bar.is-open { display: flex; }
#iaq-sel-bar button {
  border: none;
  background: #fef08a;
  color: #1f2937;
  font-size: 12px;
  font-weight: 800;
  padding: 6px 12px;
  border-radius: 999px;
}
#iaq-sel-bar button.is-note {
  background: #08783f;
  color: #ffffff;
}
.iaq-crs-notes-body table {
  display: block;
  max-width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.iaq-crs-notes-body img {
  max-width: 100%;
  height: auto;
  border-radius: 8px;
  cursor: zoom-in;
}
.iaq-mob-quiz-card {
  margin-top: 18px;
  padding: 15px;
  border-radius: 14px;
  border: 1px solid ${mode == 'dark' ? '#166534' : '#bbf7d0'};
  background: ${mode == 'dark' ? '#132a22' : '#edf9f2'};
}
.iaq-mob-quiz-head {
  font-size: 15px;
  font-weight: 800;
  color: ${mode == 'dark' ? '#86efac' : '#065f31'};
}
.iaq-mob-quiz-sub {
  font-size: 12px;
  color: ${mode == 'dark' ? '#cbd5e1' : '#475569'};
  margin: 3px 0 10px 0;
}
.iaq-mob-quiz-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  background: $cardBg;
  border: 1px solid $borderCol;
  border-radius: 10px;
  padding: 10px 12px;
  margin-bottom: 8px;
}
.iaq-mob-quiz-title {
  font-size: 13.5px;
  font-weight: 700;
  color: $bodyFg;
}
.iaq-mob-quiz-meta {
  font-size: 11.5px;
  color: ${mode == 'dark' ? '#94a3b8' : '#64748b'};
}
.iaq-mob-quiz-btn {
  border: none;
  background: #08783f;
  color: #ffffff;
  font-weight: 700;
  font-size: 12px;
  padding: 8px 14px;
  border-radius: 8px;
  cursor: pointer;
}
.iaq-mob-report-card {
  margin-top: 16px;
  padding: 13px 14px;
  border-radius: 12px;
  border: 1px solid $borderCol;
  background: $cardBg;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.iaq-mob-report-label {
  font-size: 12px;
  font-weight: 700;
  color: ${mode == 'dark' ? '#cbd5e1' : '#475569'};
}
.iaq-mob-report-actions {
  display: flex;
  gap: 8px;
}
.iaq-mob-report-btn {
  border: 1px solid $borderCol;
  background: transparent;
  color: $bodyFg;
  font-size: 11.5px;
  font-weight: 700;
  padding: 6px 11px;
  border-radius: 8px;
}
.iaq-mob-report-btn.is-doubt {
  border-color: #08783f;
  color: #08783f;
}
.iaq-mob-report-btn.is-error {
  border-color: #dc2626;
  color: #dc2626;
}
/* Lightbox */
#iaq-mob-lightbox {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.92);
  display: none;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  z-index: 99999;
  padding: 12px;
}
#iaq-mob-lightbox.is-open { display: flex; }
#iaq-mob-lightbox img {
  max-width: 96vw;
  max-height: 82vh;
  object-fit: contain;
  border-radius: 6px;
}
#iaq-mob-lb-close {
  position: absolute;
  top: 12px;
  right: 12px;
  background: rgba(255,255,255,0.2);
  color: #fff;
  border: none;
  border-radius: 999px;
  width: 36px;
  height: 36px;
  font-size: 20px;
  font-weight: 700;
}
#iaq-mob-lb-cap {
  color: #e2e8f0;
  font-size: 12px;
  margin-top: 8px;
  text-align: center;
}
</style>
</head>
<body>
<div class="iaq-mob-reader-shell">
  <div class="iaq-mob-ch-header">
    ${metaLine.isNotEmpty ? '<div class="iaq-mob-ch-meta">${_esc(metaLine)}</div>' : ''}
    <h1 class="iaq-mob-ch-title">${_esc(displayTitle)}</h1>
    ${widget.estimatedMinutes > 0 ? '<div class="iaq-mob-ch-time">${widget.estimatedMinutes} min read</div>' : ''}
  </div>
  $langToggleHtml
  <div class="iaq-mob-rev-banner">Revision Mode ON — showing only Key Definitions, Formulas, Tables, Exam Points &amp; PYQs.</div>
  <div id="iaq-mob-toc-slot"></div>
  $mediaHtml
  <article class="iaq-crs-player-article">
    <div class="iaq-crs-notes-body" id="iaq-mob-notes-body">
      ${widget.notesHtml}
      $examFallbackHtml
    </div>
  </article>
  $diagramsHtml
  $quizzesHtml
  <div class="iaq-mob-report-card">
    <div class="iaq-mob-report-label">Found a typo or have a doubt?</div>
    <div class="iaq-mob-report-actions">
      <button type="button" class="iaq-mob-report-btn is-doubt" onclick="IaqAction.postMessage('report:doubt')">Ask a Doubt</button>
      <button type="button" class="iaq-mob-report-btn is-error" onclick="IaqAction.postMessage('report:error')">Report Error</button>
    </div>
  </div>
</div>

<div id="iaq-sel-bar">
  <button type="button" id="iaq-btn-hl">Highlight</button>
  <button type="button" id="iaq-btn-note" class="is-note">+ Note</button>
</div>

<div id="iaq-mob-lightbox">
  <button type="button" id="iaq-mob-lb-close" aria-label="Close">&times;</button>
  <img id="iaq-mob-lb-img" src="" alt="" />
  <div id="iaq-mob-lb-cap"></div>
</div>

<script>
(function(){
  var chapterNum = $safeChapterNumJson;
  var chapterTitle = ($safeChapterTitleJson || '').trim().toLowerCase();
  var body = document.getElementById('iaq-mob-notes-body');

  function stripPrefix(t) {
    return (t || '').trim()
      .replace(/^(chapter|अध्याय)\\s*\\d+\\s*[:\\.\\-–—]\\s*/i, '')
      .replace(/^\\d+(\\.\\d+)*\\s*[\\.\\):\\-–—]?\\s+/, '')
      .trim();
  }

  // Dynamic hierarchical numbering + TOC
  if (body) {
    var headings = body.querySelectorAll('h2, h3, h4');
    var h2 = 0, h3 = 0, h4 = 0, skippedFirst = false;
    var tocItems = [];
    for (var i = 0; i < headings.length; i++) {
      var el = headings[i];
      var tag = el.tagName.toLowerCase();
      var clean = stripPrefix(el.textContent || '');
      if (!clean) continue;
      if (!skippedFirst && tag === 'h2' && chapterTitle && clean.toLowerCase() === chapterTitle) {
        el.style.display = 'none';
        skippedFirst = true;
        continue;
      }
      skippedFirst = true;
      var num = '';
      var cls = '';
      if (tag === 'h2') {
        h2++; h3 = 0; h4 = 0;
        num = chapterNum ? (chapterNum + '.' + h2) : ('' + h2);
      } else if (tag === 'h3') {
        if (h2 === 0) h2 = 1;
        h3++; h4 = 0;
        num = chapterNum ? (chapterNum + '.' + h2 + '.' + h3) : (h2 + '.' + h3);
        cls = 'is-sub';
      } else {
        if (h2 === 0) h2 = 1;
        if (h3 === 0) h3 = 1;
        h4++;
        num = chapterNum ? (chapterNum + '.' + h2 + '.' + h3 + '.' + h4) : (h2 + '.' + h3 + '.' + h4);
        cls = 'is-sub-2';
      }
      var id = 'iaq-sec-' + i;
      el.setAttribute('id', id);
      el.textContent = num + ' ' + clean;
      tocItems.push({ id: id, num: num, title: clean, cls: cls });
    }

    if (tocItems.length >= 2) {
      var slot = document.getElementById('iaq-mob-toc-slot');
      var wrap = document.createElement('div');
      wrap.className = 'iaq-mob-toc';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'iaq-mob-toc-toggle';
      btn.innerHTML = '<span>In This Chapter (' + tocItems.length + ')</span><span id="iaq-mob-toc-arr">&#9662;</span>';
      btn.onclick = function() {
        var open = wrap.classList.toggle('is-open');
        var arr = document.getElementById('iaq-mob-toc-arr');
        if (arr) arr.innerHTML = open ? '&#9652;' : '&#9662;';
      };
      var ul = document.createElement('ul');
      ul.className = 'iaq-mob-toc-list';
      for (var j = 0; j < tocItems.length; j++) {
        var li = document.createElement('li');
        if (tocItems[j].cls) li.className = tocItems[j].cls;
        var a = document.createElement('a');
        a.href = '#' + tocItems[j].id;
        a.textContent = tocItems[j].num + '  ' + tocItems[j].title;
        a.onclick = function(ev) {
          ev.preventDefault();
          var target = document.getElementById(this.getAttribute('href').substring(1));
          if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };
        li.appendChild(a);
        ul.appendChild(li);
      }
      wrap.appendChild(btn);
      wrap.appendChild(ul);
      slot.appendChild(wrap);
    }

    // Lightbox for images
    var lb = document.getElementById('iaq-mob-lightbox');
    var lbImg = document.getElementById('iaq-mob-lb-img');
    var lbCap = document.getElementById('iaq-mob-lb-cap');
    var lbClose = document.getElementById('iaq-mob-lb-close');
    var imgs = document.querySelectorAll('.iaq-crs-notes-body img, .iaq-crs-diagram-card img');
    for (var k = 0; k < imgs.length; k++) {
      imgs[k].addEventListener('click', function() {
        lbImg.src = this.src;
        var fig = this.closest('figure');
        var cap = fig ? fig.querySelector('figcaption') : null;
        lbCap.textContent = cap ? cap.textContent : (this.alt || '');
        lb.classList.add('is-open');
      });
    }
    if (lbClose) lbClose.onclick = function() { lb.classList.remove('is-open'); };
    if (lb) lb.onclick = function(ev) { if (ev.target === lb) lb.classList.remove('is-open'); };
  }

  // Live mode + proportional ALL-text font scaling + revision-mode switcher (zero reload)
  window.__iaqApplyDisplay = function(mode, fontPx, revision) {
    if (mode) {
      document.documentElement.setAttribute('data-iaq-display-mode', mode);
    }
    if (typeof revision === 'boolean') {
      document.documentElement.setAttribute('data-iaq-revision-mode', revision ? 'true' : 'false');
    }
    var notes = document.getElementById('iaq-mob-notes-body');
    if (notes && fontPx) {
      var scale = parseFloat(fontPx) / 15.0;
      if (!isNaN(scale) && scale > 0.5 && scale < 2.0) {
        notes.style.setProperty('font-size', fontPx + 'px', 'important');
        var els = notes.querySelectorAll('p, li, td, th, div, span, h1, h2, h3, h4, h5, h6, a, strong, em, b, i, u, small, blockquote, figcaption');
        for (var i = 0; i < els.length; i++) {
          var el = els[i];
          var base = parseFloat(el.getAttribute('data-iaq-base-fs'));
          if (!base || isNaN(base)) {
            base = parseFloat(window.getComputedStyle(el).fontSize);
            if (!base || isNaN(base)) continue;
            el.setAttribute('data-iaq-base-fs', base.toFixed(2));
          }
          el.style.setProperty('font-size', (base * scale).toFixed(2) + 'px', 'important');
        }
      }
    }
  };
  // Apply initial font scale right after render if user changed from 100%
  var initScale = ${(widget.fontScale.clamp(0.85, 1.35)).toStringAsFixed(3)};
  if (Math.abs(initScale - 1.0) > 0.01) {
    window.__iaqApplyDisplay(null, (15.0 * initScale).toFixed(1), null);
  }

  // Kindle-style saved highlights + floating selection toolbar
  var savedHighlights = $safeHighlightsJson;
  function applySavedHighlight(quote, color) {
    if (!body || !quote || quote.length < 3) return;
    var walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT, null, false);
    var node;
    while ((node = walker.nextNode())) {
      var idx = node.nodeValue.indexOf(quote);
      if (idx !== -1 && node.parentNode && node.parentNode.tagName !== 'MARK') {
        var range = document.createRange();
        range.setStart(node, idx);
        range.setEnd(node, idx + quote.length);
        var mark = document.createElement('mark');
        mark.className = 'iaq-user-hl' + (color === 'green' ? ' is-green' : '');
        try {
          range.surroundContents(mark);
        } catch (e) {}
        break;
      }
    }
  }
  window.__iaqAddHighlight = applySavedHighlight;
  if (Array.isArray(savedHighlights)) {
    for (var h = 0; h < savedHighlights.length; h++) {
      applySavedHighlight(savedHighlights[h].q, savedHighlights[h].c);
    }
  }
  var selBar = document.getElementById('iaq-sel-bar');
  var lastSel = '';
  document.addEventListener('selectionchange', function() {
    var sel = window.getSelection ? window.getSelection().toString().trim() : '';
    if (sel.length >= 3 && sel.length <= 400) {
      lastSel = sel;
      if (selBar) selBar.classList.add('is-open');
    } else if (selBar) {
      selBar.classList.remove('is-open');
    }
  });
  var btnHl = document.getElementById('iaq-btn-hl');
  var btnNote = document.getElementById('iaq-btn-note');
  if (btnHl) btnHl.onclick = function() {
    if (lastSel && window.IaqAction) {
      applySavedHighlight(lastSel, 'yellow');
      window.IaqAction.postMessage('hl:' + lastSel);
      if (window.getSelection) window.getSelection().removeAllRanges();
      selBar.classList.remove('is-open');
    }
  };
  if (btnNote) btnNote.onclick = function() {
    if (lastSel && window.IaqAction) {
      applySavedHighlight(lastSel, 'green');
      window.IaqAction.postMessage('note:' + lastSel);
      if (window.getSelection) window.getSelection().removeAllRanges();
      selBar.classList.remove('is-open');
    }
  };

  // Smooth scroll progress reporter back to Flutter AppBar
  var ticking = false;
  var initialFrac = ${widget.initialScrollFraction.clamp(0.0, 1.0).toStringAsFixed(3)};
  if (initialFrac > 0.04 && initialFrac < 0.98) {
    setTimeout(function() {
      var maxS = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
      window.scrollTo({ top: Math.round(maxS * initialFrac), behavior: 'auto' });
      if (window.IaqProgress && window.IaqProgress.postMessage) {
        window.IaqProgress.postMessage(initialFrac.toFixed(3));
      }
    }, 120);
  }
  function reportProgress() {
    var scrollTop = window.pageYOffset || document.documentElement.scrollTop || 0;
    var maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
    var pct = Math.max(0.03, Math.min(1, scrollTop / maxScroll));
    if (window.IaqProgress && window.IaqProgress.postMessage) {
      window.IaqProgress.postMessage(pct.toFixed(3));
    }
    ticking = false;
  }
  window.addEventListener('scroll', function() {
    if (!ticking) {
      window.requestAnimationFrame(reportProgress);
      ticking = true;
    }
  }, { passive: true });
})();
</script>
</body>
</html>
''';
  }

  @override
  Widget build(BuildContext context) {
    if (_controller == null) {
      return const Center(child: CircularProgressIndicator());
    }
    return Stack(
      children: [
        WebViewWidget(controller: _controller!),
        if (!_ready)
          const Positioned.fill(
            child: IgnorePointer(
              child: Center(
                child: CircularProgressIndicator(strokeWidth: 2.5),
              ),
            ),
          ),
      ],
    );
  }
}
