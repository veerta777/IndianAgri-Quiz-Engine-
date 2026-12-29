(function ($) {
    'use strict';

    // Semester pill tabs switching.
    $(document).on('click', '.iaq-crs-sem-tab', function () {
        var semId = $(this).data('semester-id');
        $('.iaq-crs-sem-tab').removeClass('is-active');
        $(this).addClass('is-active');
        $('.iaq-crs-sem-panel').hide();
        $('.iaq-crs-sem-panel[data-semester-panel="' + semId + '"]').fadeIn(140);
    });

    // Collapsible subject accordion cards (Course Overview & Legacy).
    $(document).on('click', '.iaq-crs-subject-head, .iaq-crs-acc-head', function () {
        var $card = $(this).closest('.iaq-crs-subject-card, .iaq-crs-acc-card');
        $card.toggleClass('is-collapsed');
    });

    // Overview Tab switching (Course Info / Curriculum jump).
    $(document).on('click', '.iaq-crs-ov-tab', function () {
        $('.iaq-crs-ov-tab').removeClass('is-active');
        $(this).addClass('is-active');
        var target = $(this).data('target');
        if (target && $(target).length) {
            $(target)[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    // About Course "Show More Details / Show Less" toggle (smooth expand + scroll-back).
    $(document).on('click', '.iaq-crs-show-more-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $card = $btn.closest('.iaq-crs-about-box');
        var $box = $card.find('.iaq-crs-about-clamp').first();
        if (!$box.length) {
            $box = $('#iaq-crs-about-body');
        }
        if (!$box.length) {
            return;
        }
        var wasClamped = $box.hasClass('is-clamped');
        $box.toggleClass('is-clamped', !wasClamped);
        $btn.toggleClass('is-expanded', wasClamped);
        $btn.attr('aria-expanded', wasClamped ? 'true' : 'false');
        var moreLbl = $btn.data('more-label') || 'Show More Details';
        var lessLbl = $btn.data('less-label') || 'Show Less';
        var $label = $btn.find('.iaq-crs-sm-label');
        if ($label.length) {
            $label.text(wasClamped ? lessLbl : moreLbl);
        } else {
            $btn.text(wasClamped ? lessLbl : moreLbl);
        }
        if (!wasClamped && $card.length) {
            var top = $card.offset().top - 24;
            if ($(window).scrollTop() > top) {
                $('html, body').animate({ scrollTop: top }, 220);
            }
        }
    });

    // Course Catalog Category Pills filter.
    $(document).on('click', '.iaq-crs-cat-pill', function () {
        var cat = ($(this).data('cat') || 'all').toString().toLowerCase();
        $('.iaq-crs-cat-pill').removeClass('is-active');
        $(this).addClass('is-active');
        $('.iaq-crs-card[data-course-cat]').each(function () {
            var c = ($(this).data('course-cat') || '').toString().toLowerCase();
            if ('all' === cat || c === cat) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });

    // Overview Lesson Live Search & Expand/Collapse All.
    $(document).on('input', '#iaq-crs-overview-search', function () {
        var q = ($(this).val() || '').trim().toLowerCase();
        if (!q) {
            $('.iaq-crs-acc-row').show();
            $('.iaq-crs-acc-card').show();
            return;
        }
        $('.iaq-crs-acc-card').each(function () {
            var $card = $(this);
            var matched = 0;
            $card.find('.iaq-crs-acc-row').each(function () {
                var txt = $(this).text().toLowerCase();
                if (txt.indexOf(q) !== -1) {
                    $(this).show();
                    matched++;
                } else {
                    $(this).hide();
                }
            });
            if (matched > 0) {
                $card.removeClass('is-collapsed').show();
            } else {
                $card.hide();
            }
        });
    });

    $(document).on('click', '.iaq-crs-ov-expand-all', function () {
        var $cards = $('.iaq-crs-acc-card');
        var anyCollapsed = $cards.filter('.is-collapsed').length > 0;
        if (anyCollapsed) {
            $cards.removeClass('is-collapsed');
            $(this).text('Collapse All');
        } else {
            $cards.addClass('is-collapsed');
            $(this).text('Expand All');
        }
    });

    // Course Player Sidebar collapse/expand toggle (Desktop collapse + Mobile Drawer).
    $(document).on('click', '.iaq-crs-sidebar-toggle', function () {
        var $shell = $(this).closest('.iaq-crs-player-shell');
        if (window.innerWidth <= 960) {
            $shell.toggleClass('is-mobile-sidebar-open');
        } else {
            $shell.toggleClass('is-sidebar-hidden');
        }
    });

    // Reader comfortable text size selector (A- / A / A+) persisted in localStorage.
    function applyReaderFontSize(sz) {
        $('.iaq-crs-font-btn').removeClass('is-active');
        $('.iaq-crs-font-btn[data-font-size="' + sz + '"]').addClass('is-active');
        $('.iaq-crs-notes-body').removeClass('is-font-sm is-font-lg');
        if ('sm' === sz) {
            $('.iaq-crs-notes-body').addClass('is-font-sm');
        } else if ('lg' === sz) {
            $('.iaq-crs-notes-body').addClass('is-font-lg');
        }
    }

    try {
        var savedSz = window.localStorage.getItem('iaq_crs_font_size');
        if (savedSz && $('.iaq-crs-font-btn').length) {
            applyReaderFontSize(savedSz);
        }
    } catch (e) {}

    $(document).on('click', '.iaq-crs-font-btn', function () {
        var sz = $(this).data('font-size') || 'md';
        applyReaderFontSize(sz);
        try {
            window.localStorage.setItem('iaq_crs_font_size', sz);
        } catch (e) {}
    });

    // Course Player Subject accordion toggle.
    $(document).on('click', '.iaq-crs-side-subj-head', function () {
        $(this).closest('.iaq-crs-side-subj').toggleClass('is-open');
    });

    // Mark Complete & Continue straight to Next Lesson.
    $(document).on('click', '.iaq-crs-complete-next-btn', function (e) {
        var $btn = $(this);
        var nextUrl = $btn.data('next-url');
        var topicId = parseInt($btn.data('topic-id'), 10);
        if (!nextUrl) return;
        if (typeof iaqCoursesFront === 'undefined' || !topicId) {
            window.location.href = nextUrl;
            return;
        }
        e.preventDefault();
        $btn.prop('disabled', true);
        $.post(iaqCoursesFront.ajaxUrl, {
            action: 'iaq_toggle_course_topic_complete',
            nonce: iaqCoursesFront.nonce,
            topic_id: topicId,
            completed: 1
        }).always(function () {
            window.location.href = nextUrl;
        });
    });

    // Course Player top sub-tab quick scroll.
    $(document).on('click', '.iaq-crs-player-subtab', function (e) {
        var href = $(this).attr('href') || '';
        if (href.indexOf('#') === 0 && $(href).length) {
            e.preventDefault();
            $('.iaq-crs-player-subtab').removeClass('is-active');
            $(this).addClass('is-active');
            $(href)[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    // AJAX Mark Topic Complete / Pending inside Topic Reader.
    $(document).on('click', '.iaq-crs-complete-btn', function (e) {
        if (typeof iaqCoursesFront === 'undefined') return;
        e.preventDefault();

        var $btn = $(this);
        var topicId = parseInt($btn.data('topic-id'), 10);
        var nextState = parseInt($btn.data('next-state'), 10) ? 1 : 0;
        if (!topicId) return;

        $btn.prop('disabled', true);
        $.post(iaqCoursesFront.ajaxUrl, {
            action: 'iaq_toggle_course_topic_complete',
            nonce: iaqCoursesFront.nonce,
            topic_id: topicId,
            completed: nextState
        }).done(function (res) {
            if (res && res.success && res.data) {
                var isDone = Boolean(res.data.is_completed);
                $btn.data('next-state', isDone ? 0 : 1);
                var doneLabel = $btn.data('done-label') || '✓ Completed';
                var todoLabel = $btn.data('todo-label') || 'Mark as Complete';
                $btn.text(isDone ? doneLabel : todoLabel);
                $btn.toggleClass('is-completed', isDone);

                if (res.data.stats && typeof res.data.stats.progress_pct !== 'undefined') {
                    $('.iaq-crs-live-pct').text(res.data.stats.progress_pct + '%');
                    $('.iaq-crs-live-fill').css('width', res.data.stats.progress_pct + '%');
                }
                $('.iaq-crs-side-topic[data-topic-id="' + topicId + '"] .iaq-crs-side-check').text(isDone ? '✓' : '○');
            }
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // Course Overview Feedback & Star Rating submission.
    function iaqPaintStars($wrap, val) {
        $wrap.find('.iaq-crs-fb-star').each(function () {
            var v = parseInt($(this).data('value'), 10);
            $(this).toggleClass('is-active', v <= val);
        });
    }

    function iaqEscHtml(str) {
        return $('<div>').text(str || '').html();
    }

    $(document).on('mouseenter', '.iaq-crs-fb-star', function () {
        var val = parseInt($(this).data('value'), 10) || 0;
        iaqPaintStars($(this).closest('.iaq-crs-fb-stars'), val);
    });

    $(document).on('mouseleave', '.iaq-crs-fb-stars', function () {
        var saved = parseInt($('#iaq-crs-fb-rating').val(), 10) || 0;
        iaqPaintStars($(this), saved);
    });

    $(document).on('click', '.iaq-crs-fb-star', function () {
        var val = parseInt($(this).data('value'), 10) || 0;
        $('#iaq-crs-fb-rating').val(val);
        iaqPaintStars($(this).closest('.iaq-crs-fb-stars'), val);
        var labels = { 1: '1/5 · Needs Work', 2: '2/5 · Fair', 3: '3/5 · Good', 4: '4/5 · Very Good', 5: '5/5 · Excellent' };
        $('#iaq-crs-fb-rating-text').text(labels[val] || (val + '/5'));
    });

    $(document).on('submit', '#iaq-crs-fb-form', function (e) {
        e.preventDefault();
        if (typeof iaqCoursesFront === 'undefined' || !iaqCoursesFront.feedbackNonce) {
            return;
        }
        var $form = $(this);
        var $btn = $('#iaq-crs-fb-submit');
        var $msg = $('#iaq-crs-fb-msg');
        var courseId = parseInt($form.data('course-id'), 10) || 0;
        var rating = parseInt($('#iaq-crs-fb-rating').val(), 10) || 0;
        var comment = ($('#iaq-crs-fb-comment').val() || '').trim();

        $msg.removeClass('is-error is-success');
        if (rating < 1 || rating > 5) {
            $msg.addClass('is-error').text('Please select a star rating first.');
            return;
        }
        if (comment.length < 5) {
            $msg.addClass('is-error').text('Please write at least 5 characters of feedback.');
            return;
        }

        $btn.prop('disabled', true);
        $msg.text('Submitting...');

        $.post(iaqCoursesFront.ajaxUrl, {
            action: 'iaq_submit_course_feedback',
            nonce: iaqCoursesFront.feedbackNonce,
            course_id: courseId,
            rating: rating,
            comment: comment
        }).done(function (res) {
            if (!res || !res.success || !res.data) {
                $msg.addClass('is-error').text((res && res.data && res.data.message) ? res.data.message : 'Could not submit feedback.');
                return;
            }
            $msg.addClass('is-success').text(res.data.message || 'Thank you for your feedback!');
            $btn.text('Update Feedback');
            $('#iaq-crs-fb-avg-num').text(Number(res.data.average || 0).toFixed(1));
            $('#iaq-crs-fb-avg-count').text('(' + (res.data.count || 0) + ')');
            $('.iaq-crs-fb-tab-count').text(res.data.count || 0);

            if (Array.isArray(res.data.items) && res.data.items.length) {
                var html = '';
                res.data.items.slice(0, 10).forEach(function (fb) {
                    var nm = fb.name || 'Student';
                    var init = nm.charAt(0).toUpperCase();
                    var rt = Math.max(1, Math.min(5, parseInt(fb.rating, 10) || 5));
                    var stars = '★'.repeat(rt) + '<span class="is-dim">' + '★'.repeat(5 - rt) + '</span>';
                    html += '<div class="iaq-crs-fb-item">' +
                        '<div class="iaq-crs-fb-item-top">' +
                        '<div class="iaq-crs-fb-author">' +
                        '<span class="iaq-crs-fb-avatar">' + iaqEscHtml(init) + '</span>' +
                        '<div><strong class="iaq-crs-fb-name">' + iaqEscHtml(nm) + '</strong>' +
                        (fb.date ? '<span class="iaq-crs-fb-date">' + iaqEscHtml(fb.date) + '</span>' : '') +
                        '</div></div>' +
                        '<div class="iaq-crs-fb-item-stars">' + stars + '</div>' +
                        '</div>' +
                        '<p class="iaq-crs-fb-text">' + iaqEscHtml(fb.comment || '') + '</p>' +
                        '</div>';
                });
                $('#iaq-crs-fb-list').html(html);
            }
        }).fail(function () {
            $msg.addClass('is-error').text('Network error while submitting feedback. Please try again.');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // =========================================================================
    // CHAPTER READER: LANGUAGE SWITCHER, PROGRESS BAR, TOC & ZOOM LIGHTBOX
    // =========================================================================
    function iaqUpdateReadProgress() {
        var bar = document.getElementById('iaq-crs-read-progress');
        var track = document.getElementById('iaq-crs-read-progress-track') || (bar ? bar.parentElement : null);
        if (!bar || !track) return;
        if (track.parentElement !== document.body) {
            document.body.appendChild(track);
        }
        var ab = document.getElementById('wpadminbar');
        var topPx = (ab && window.getComputedStyle(ab).position === 'fixed') ? Math.round(ab.getBoundingClientRect().height) : 0;
        track.style.top = topPx + 'px';

        var pct = 3;
        var articleEl = document.getElementById('iaq-crs-lesson-overview');
        if (articleEl) {
            var rect = articleEl.getBoundingClientRect();
            var total = Math.max(1, articleEl.offsetHeight - window.innerHeight * 0.55);
            var scrolled = Math.max(0, -rect.top + 80);
            pct = Math.min(100, Math.max(3, Math.round((scrolled / total) * 100)));
        } else {
            var h = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
            pct = Math.min(100, Math.max(3, Math.round((window.scrollY / h) * 100)));
        }
        bar.style.width = pct + '%';
    }

    function iaqStripHeadingPrefix(text) {
        return (text || '')
            .replace(/^\s*(?:chapter|अध्याय)\s*\d+\s*[:\-–—.]\s*/i, '')
            .replace(/^\s*\d+(?:\.\d+)*\.?\s+/, '')
            .trim();
    }

    function iaqIsChapterTitleHeading(rawText, cleanTitle) {
        var t = (rawText || '').trim();
        if (!t) return false;
        if (/^(?:chapter|अध्याय)\s*\d+\s*[:\-–—.]/i.test(t)) return true;
        var normH = iaqStripHeadingPrefix(t).toLowerCase().replace(/\s+/g, ' ');
        var normT = (cleanTitle || '').toLowerCase().replace(/\s+/g, ' ').trim();
        return Boolean(normT && normH === normT);
    }

    function iaqNumberAndBuildToc() {
        var titleEl = document.getElementById('iaq-crs-chapter-title');
        var chapNum = titleEl ? (parseInt(titleEl.getAttribute('data-chapter-num'), 10) || 1) : 1;
        var cleanTitle = titleEl ? (titleEl.getAttribute('data-clean-title') || '') : '';

        // Synchronize hierarchical numbering across all language panes (EN & HI).
        var allPanes = document.querySelectorAll('.iaq-crs-notes-body');
        for (var p = 0; p < allPanes.length; p++) {
            var pane = allPanes[p];
            // Skip nested notes bodies inside exam-points boxes.
            if (pane.closest && pane.closest('.iaq-crs-exam-points-box')) {
                continue;
            }
            var h2Count = 0;
            var h3Count = 0;
            var h4Count = 0;
            var hs = pane.querySelectorAll('h2, h3, h4');
            for (var k = 0; k < hs.length; k++) {
                var h = hs[k];
                var orig = h.getAttribute('data-iaq-orig-text');
                if (orig === null) {
                    orig = (h.textContent || '').trim();
                    h.setAttribute('data-iaq-orig-text', orig);
                }
                if (h.tagName === 'H2' && iaqIsChapterTitleHeading(orig, cleanTitle) && k === 0) {
                    // Do not duplicate the chapter title inside content or TOC.
                    h.setAttribute('data-iaq-is-chap-title', '1');
                    h.style.display = 'none';
                    continue;
                }
                var label = iaqStripHeadingPrefix(orig);
                if (!label) continue;
                var num = '';
                if (h.tagName === 'H2') {
                    h2Count++;
                    h3Count = 0;
                    h4Count = 0;
                    num = chapNum + '.' + h2Count;
                } else if (h.tagName === 'H3') {
                    if (h2Count === 0) h2Count = 1;
                    h3Count++;
                    h4Count = 0;
                    num = chapNum + '.' + h2Count + '.' + h3Count;
                } else if (h.tagName === 'H4') {
                    if (h2Count === 0) h2Count = 1;
                    if (h3Count === 0) h3Count = 1;
                    h4Count++;
                    num = chapNum + '.' + h2Count + '.' + h3Count + '.' + h4Count;
                }
                h.setAttribute('data-iaq-sec-num', num);
                h.textContent = num + ' ' + label;
            }
        }

        // Rebuild Table of Contents from the active language pane (excluding chapter title).
        var toc = document.getElementById('iaq-crs-toc');
        var list = document.getElementById('iaq-crs-toc-list');
        var cnt = document.getElementById('iaq-crs-toc-count');
        if (!toc || !list) return;

        var langPanes = document.querySelectorAll('.iaq-crs-notes-body.iaq-crs-lang-pane');
        var activePane = null;
        for (var i = 0; i < langPanes.length; i++) {
            if (langPanes[i].style.display !== 'none') {
                activePane = langPanes[i];
                break;
            }
        }
        if (!activePane) {
            activePane = document.querySelector('.iaq-crs-notes-body');
        }
        if (!activePane) {
            toc.style.display = 'none';
            return;
        }
        var headings = activePane.querySelectorAll('h2, h3, h4');
        var tocItems = [];
        for (var j = 0; j < headings.length; j++) {
            if (headings[j].getAttribute('data-iaq-is-chap-title') === '1') {
                continue;
            }
            if ((headings[j].textContent || '').trim()) {
                tocItems.push(headings[j]);
            }
        }
        if (tocItems.length < 2) {
            toc.style.display = 'none';
            return;
        }
        list.innerHTML = '';
        for (var m = 0; m < tocItems.length; m++) {
            (function (h, idx) {
                var id = h.id || ('iaq-sec-' + chapNum + '-' + idx);
                h.id = id;
                var li = document.createElement('li');
                if (h.tagName === 'H3') li.className = 'is-sub';
                else if (h.tagName === 'H4') li.className = 'is-sub-2';
                var a = document.createElement('a');
                a.href = '#' + id;
                a.textContent = (h.textContent || '').trim();
                a.addEventListener('click', function (e) {
                    e.preventDefault();
                    h.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
                li.appendChild(a);
                list.appendChild(li);
            })(tocItems[m], m);
        }
        if (cnt) cnt.textContent = tocItems.length + ' sections';
        toc.style.display = '';
    }

    function iaqBuildChapterToc() {
        iaqNumberAndBuildToc();
    }

    // Delegated English / Hindi chapter switcher (reliable regardless of inline script order).
    $(document).on('click', '.iaq-crs-lang-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var lang = $btn.data('crs-lang') || 'en';
        $('.iaq-crs-lang-btn').removeClass('is-active');
        $btn.addClass('is-active');
        $('.iaq-crs-lang-pane').each(function () {
            $(this).css('display', ($(this).data('crs-pane') === lang) ? '' : 'none');
        });
        iaqBuildChapterToc();
        iaqUpdateReadProgress();
    });

    // Collapsible internal Table of Contents toggle.
    $(document).on('click', '#iaq-crs-toc-toggle', function () {
        var $toc = $('#iaq-crs-toc');
        var collapsed = $toc.toggleClass('is-collapsed').hasClass('is-collapsed');
        $(this).attr('aria-expanded', collapsed ? 'false' : 'true');
    });

    // Zoomable Diagrams & Images Lightbox.
    function iaqEnsureLightbox() {
        var lb = document.getElementById('iaq-crs-img-lightbox');
        if (lb) return lb;
        lb = document.createElement('div');
        lb.id = 'iaq-crs-img-lightbox';
        lb.className = 'iaq-crs-lightbox';
        lb.innerHTML = '<button type="button" class="iaq-crs-lb-close" aria-label="Close">&times;</button>' +
            '<div class="iaq-crs-lb-toolbar">' +
            '<button type="button" class="iaq-crs-lb-zoom" data-z="out">&minus;</button>' +
            '<button type="button" class="iaq-crs-lb-zoom" data-z="reset">100%</button>' +
            '<button type="button" class="iaq-crs-lb-zoom" data-z="in">+</button>' +
            '</div>' +
            '<div class="iaq-crs-lb-stage"><img src="" alt="" id="iaq-crs-lb-img"></div>' +
            '<div class="iaq-crs-lb-cap" id="iaq-crs-lb-cap"></div>';
        document.body.appendChild(lb);
        var lbImg = document.getElementById('iaq-crs-lb-img');
        var zoom = 1;
        var setZoom = function (z) {
            zoom = Math.min(3, Math.max(0.75, z));
            lbImg.style.transform = 'scale(' + zoom + ')';
        };
        lb.querySelector('.iaq-crs-lb-close').addEventListener('click', function () {
            lb.classList.remove('is-open');
            setZoom(1);
        });
        lb.addEventListener('click', function (e) {
            if (e.target === lb || e.target.classList.contains('iaq-crs-lb-stage')) {
                lb.classList.remove('is-open');
                setZoom(1);
            }
        });
        var zBtns = lb.querySelectorAll('.iaq-crs-lb-zoom');
        for (var k = 0; k < zBtns.length; k++) {
            zBtns[k].addEventListener('click', function () {
                var act = this.getAttribute('data-z');
                if (act === 'in') setZoom(zoom + 0.35);
                else if (act === 'out') setZoom(zoom - 0.35);
                else setZoom(1);
            });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && lb.classList.contains('is-open')) {
                lb.classList.remove('is-open');
                setZoom(1);
            }
        });
        return lb;
    }

    $(document).on('click', '.iaq-crs-notes-body img, .iaq-crs-diagram-card img', function () {
        var img = this;
        var lb = iaqEnsureLightbox();
        var lbImg = document.getElementById('iaq-crs-lb-img');
        var lbCap = document.getElementById('iaq-crs-lb-cap');
        lbImg.src = img.currentSrc || img.src;
        lbImg.alt = img.alt || '';
        lbImg.style.transform = 'scale(1)';
        var fig = img.closest ? img.closest('figure') : null;
        var capEl = fig ? fig.querySelector('figcaption') : null;
        var capText = capEl ? capEl.textContent : (img.alt || '');
        lbCap.textContent = capText;
        lbCap.style.display = capText ? '' : 'none';
        lb.classList.add('is-open');
    });

    // Initialize reader widgets cleanly on DOM ready.
    $(function () {
        iaqUpdateReadProgress();
        iaqBuildChapterToc();
        $('.iaq-crs-notes-body img, .iaq-crs-diagram-card img').addClass('iaq-crs-zoomable');
        document.addEventListener('scroll', iaqUpdateReadProgress, true);
        window.addEventListener('scroll', iaqUpdateReadProgress, { passive: true });
        window.addEventListener('resize', iaqUpdateReadProgress, { passive: true });
    });

    // Display Mode sync for standalone [iaq_courses] pages when quiz-engine.js is not loaded.
    function syncCourseDisplayMode(mode) {
        var m = (mode === 'study' || mode === 'dark') ? mode : 'light';
        document.documentElement.setAttribute('data-iaq-display-mode', m);
        try {
            localStorage.setItem('iaq_display_mode', m);
        } catch (e) {}
        $('[data-iaq-mode-btn]').removeClass('is-active');
        $('[data-iaq-mode-btn="' + m + '"]').addClass('is-active');
    }

    if (typeof window.iaqSetDisplayMode !== 'function') {
        window.iaqSetDisplayMode = syncCourseDisplayMode;
        var initialMode = 'light';
        try {
            initialMode = localStorage.getItem('iaq_display_mode') || document.documentElement.getAttribute('data-iaq-display-mode') || 'light';
        } catch (e) {}
        syncCourseDisplayMode(initialMode);
        $(document).on('click', '[data-iaq-mode-btn]', function (e) {
            e.preventDefault();
            syncCourseDisplayMode($(this).attr('data-iaq-mode-btn') || 'light');
        });
    }
})(jQuery);
