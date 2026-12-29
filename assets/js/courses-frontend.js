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

    // About Course "Read Full Overview / Show Less" toggle.
    $(document).on('click', '.iaq-crs-show-more-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $box = $btn.closest('.iaq-crs-about-box').find('.iaq-crs-about-clamp').first();
        if (!$box.length) {
            $box = $btn.siblings('.iaq-crs-about-clamp').first();
        }
        if (!$box.length) {
            return;
        }
        var wasClamped = $box.hasClass('is-clamped');
        $box.toggleClass('is-clamped', !wasClamped);
        $btn.toggleClass('is-expanded', wasClamped);
        $btn.attr('aria-expanded', wasClamped ? 'true' : 'false');
        var $label = $btn.find('.iaq-crs-sm-label');
        if ($label.length) {
            $label.text(wasClamped ? 'Show Less' : 'Read Full Overview');
        } else {
            $btn.text(wasClamped ? '− Show Less' : 'Read Full Overview');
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
