(function ($) {
    'use strict';

    // WordPress Media Library picker for Course Thumbnail, Topic PDF, or Diagram inputs.
    $(document).on('click', '.iaq-cm-media-pick', function (e) {
        e.preventDefault();
        if (typeof wp === 'undefined' || !wp.media) {
            return;
        }
        var targetSelector = $(this).data('target');
        var appendLine = Boolean($(this).data('append'));
        var mediaTitle = $(this).data('title') || 'Select File';
        var frame = wp.media({
            title: mediaTitle,
            button: { text: 'Use Selected File' },
            multiple: false
        });

        frame.on('select', function () {
            var attachment = frame.state().get('selection').first().toJSON();
            if (!attachment || !attachment.url) return;
            var $target = $(targetSelector);
            if (!$target.length) return;
            if (appendLine) {
                var cur = ($target.val() || '').trim();
                var line = attachment.url + (attachment.title ? ' | ' + attachment.title : '');
                $target.val(cur ? (cur + '\n' + line) : line);
            } else {
                $target.val(attachment.url).trigger('change');
            }
        });
        frame.open();
    });

    // Media Library live thumbnail preview + Clear thumbnail button.
    $(document).on('change input', '#iaq-course-thumb-input', function () {
        var val = ($(this).val() || '').trim();
        var $preview = $('#iaq-cb-thumb-preview-box');
        if (!$preview.length) return;
        if (val) {
            $preview.html('<img src="' + $('<div>').text(val).html() + '" alt="Course Thumbnail">');
        } else {
            $preview.html('<span>No thumbnail selected</span>');
        }
    });

    $(document).on('click', '.iaq-cb-clear-thumb', function (e) {
        e.preventDefault();
        $('#iaq-course-thumb-input').val('').trigger('change');
    });

    // 3-Step Builder inline step switching between Basics (Step 1) and Additional (Step 3).
    $(document).on('click', '.iaq-cb-step-toggle', function (e) {
        e.preventDefault();
        var step = $(this).data('step');
        if (!step) return;
        $('.iaq-cb-step-panel').hide();
        $('.iaq-cb-step-panel[data-step-panel="' + step + '"]').fadeIn(120);
        $('.iaq-cb-step[data-step-target]').removeClass('is-active');
        $('.iaq-cb-step[data-step-target="' + step + '"]').addClass('is-active');
        $('#iaq-cb-next-step-input').val(step);
    });

    // Options Card left sub-tabs inside Step 1 Basics.
    $(document).on('click', '.iaq-cb-opt-tab', function (e) {
        e.preventDefault();
        var tab = $(this).data('opt-tab');
        $('.iaq-cb-opt-tab').removeClass('is-active');
        $(this).addClass('is-active');
        $('.iaq-cb-opt-pane').hide();
        $('.iaq-cb-opt-pane[data-opt-pane="' + tab + '"]').show();
    });

    // Toggle inline Add panels cleanly.
    $(document).on('click', '.iaq-cm-toggle-next', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var sel = $(this).data('target');
        if (sel) {
            var $el = $(sel);
            var $card = $el.closest('.iaq-cb-subj-card');
            if ($card.length && $card.hasClass('is-collapsed')) {
                $card.removeClass('is-collapsed');
            }
            $el.slideToggle(140);
        } else {
            $(this).closest('.iaq-cm-node-head, .iaq-cm-unit-box, .iaq-cb-subj-card').find('> .iaq-cm-inline-form, .iaq-cb-subj-body > .iaq-cm-inline-form').first().slideToggle(140);
        }
    });

    // Subject Accordion toggle inside Step 2 Curriculum Builder.
    $(document).on('click', '.iaq-cb-subj-head', function (e) {
        if ($(e.target).closest('a, button, input, select, .iaq-cm-drag-handle').length) {
            return;
        }
        $(this).closest('.iaq-cb-subj-card').toggleClass('is-collapsed');
    });

    // Expand / Collapse All Subjects toggle.
    $(document).on('click', '.iaq-cb-expand-all', function (e) {
        e.preventDefault();
        var $cards = $('.iaq-cb-subj-card');
        var anyCollapsed = $cards.filter('.is-collapsed').length > 0;
        if (anyCollapsed) {
            $cards.removeClass('is-collapsed');
            $(this).text('Collapse All');
        } else {
            $cards.addClass('is-collapsed');
            $(this).text('Expand All');
        }
    });

    // Drag-and-Drop Reordering for Curriculum Levels (semesters, subjects, units, topics).
    var draggedEl = null;

    $(document).on('dragstart', '[data-iaq-drag-item]', function (e) {
        if ($(e.target).is('input, textarea, select, button, a')) {
            e.preventDefault();
            return;
        }
        draggedEl = this;
        $(this).addClass('is-dragging');
        if (e.originalEvent && e.originalEvent.dataTransfer) {
            e.originalEvent.dataTransfer.effectAllowed = 'move';
            e.originalEvent.dataTransfer.setData('text/plain', $(this).data('item-id') || '');
        }
        e.stopPropagation();
    });

    $(document).on('dragend', '[data-iaq-drag-item]', function () {
        $(this).removeClass('is-dragging');
        draggedEl = null;
    });

    $(document).on('dragover', '[data-iaq-drag-list]', function (e) {
        if (!draggedEl) return;
        var listLevel = $(this).data('iaq-drag-list');
        var itemLevel = $(draggedEl).data('iaq-drag-item');
        if (listLevel !== itemLevel) return;
        if ($(draggedEl).parent()[0] !== this) return;

        e.preventDefault();
        var afterEl = getDragAfterElement(this, e.originalEvent.clientY);
        if (!afterEl) {
            this.appendChild(draggedEl);
        } else {
            this.insertBefore(draggedEl, afterEl);
        }
    });

    $(document).on('drop', '[data-iaq-drag-list]', function (e) {
        if (!draggedEl) return;
        var listLevel = $(this).data('iaq-drag-list');
        var itemLevel = $(draggedEl).data('iaq-drag-item');
        if (listLevel !== itemLevel || $(draggedEl).parent()[0] !== this) return;

        e.preventDefault();
        e.stopPropagation();

        var orderedIds = [];
        $(this).children('[data-iaq-drag-item="' + listLevel + '"]').each(function () {
            var idVal = parseInt($(this).data('item-id'), 10);
            if (idVal > 0) orderedIds.push(idVal);
        });

        if (!orderedIds.length || typeof iaqCoursesAdmin === 'undefined') return;

        $.post(iaqCoursesAdmin.ajaxUrl, {
            action: 'iaq_course_reorder_level',
            nonce: iaqCoursesAdmin.nonce,
            level: listLevel,
            ordered_ids: orderedIds
        });
    });

    function getDragAfterElement(container, y) {
        var level = $(container).data('iaq-drag-list');
        var els = $(container).children('[data-iaq-drag-item="' + level + '"]:not(.is-dragging)').toArray();
        var closest = { offset: Number.NEGATIVE_INFINITY, element: null };
        for (var i = 0; i < els.length; i++) {
            var box = els[i].getBoundingClientRect();
            var offset = y - box.top - box.height / 2;
            if (offset < 0 && offset > closest.offset) {
                closest = { offset: offset, element: els[i] };
            }
        }
        return closest.element;
    }

    // Ensure Course Title is filled cleanly even if admin clicks Save while viewing Step 3 Additional.
    $(document).on('submit', '#iaq-course-builder-form', function (e) {
        var $titleInput = $(this).find('input[name="title"]');
        if ($titleInput.length && !$.trim($titleInput.val())) {
            e.preventDefault();
            $('.iaq-cb-step-panel').hide();
            $('.iaq-cb-step-panel[data-step-panel="basics"]').show();
            $('.iaq-cb-step[data-step-target]').removeClass('is-active');
            $('.iaq-cb-step[data-step-target="basics"]').addClass('is-active');
            $titleInput.trigger('focus');
            alert('Please enter a Course Title in Step 1 (Basics) before saving.');
            return false;
        }
    });

    // Live AJAX Question Bank filter & keyword search inside Lesson Content Editor.
    var qbSearchTimer = null;
    function refreshQbQuestionsList() {
        var $list = $('#iaq-qb-results-list');
        if (!$list.length || typeof iaqCoursesAdmin === 'undefined') return;

        var subjId = parseInt($('#iaq-qb-subj-filter').val(), 10) || 0;
        var keyword = ($('#iaq-qb-search-input').val() || '').trim();
        $list.css('opacity', 0.55);

        $.post(iaqCoursesAdmin.ajaxUrl, {
            action: 'iaq_course_search_qb_questions',
            nonce: iaqCoursesAdmin.nonce,
            subject_id: subjId,
            search: keyword
        }).done(function (res) {
            $list.empty();
            if (res && res.success && res.data && res.data.items && res.data.items.length) {
                $.each(res.data.items, function (_, item) {
                    var $lbl = $('<label style="display:block;font-size:12px;padding:5px 0;border-bottom:1px solid #f1f5f9;cursor:pointer;"></label>');
                    var $cb = $('<input type="checkbox" name="question_ids[]">').val(item.id);
                    $lbl.append($cb).append(' ').append(document.createTextNode(item.label + ' '));
                    $lbl.append($('<span style="font-size:10.5px;color:#64748b;"></span>').text('[' + item.difficulty + ']'));
                    $list.append($lbl);
                });
            } else {
                $list.html('<div style="font-size:12px;color:#64748b;padding:8px;">No matching Question Bank MCQs found.</div>');
            }
        }).always(function () {
            $list.css('opacity', 1);
        });
    }

    $(document).on('change', '#iaq-qb-subj-filter', refreshQbQuestionsList);
    $(document).on('input', '#iaq-qb-search-input', function () {
        clearTimeout(qbSearchTimer);
        qbSearchTimer = setTimeout(refreshQbQuestionsList, 280);
    });
})(jQuery);
