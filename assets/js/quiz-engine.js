/**
 * IndianAgri Quiz Engine - Client Examination State Machine
 * Handles real-time countdown timer, question palette, auto-save heartbeat, and submission.
 *
 * @package IndianAgri_Quiz_Engine
 */

(function ($) {
	'use strict';

	var IAQ_ICONS = {
		check: '<svg class="iaq-icon iaq-icon-check" viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>',
		cross: '<svg class="iaq-icon iaq-icon-cross" viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm2.707-10.707a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293z" clip-rule="evenodd" /></svg>',
		lightbulb: '<svg class="iaq-icon iaq-icon-lightbulb" viewBox="0 0 20 20" fill="currentColor" width="15" height="15" aria-hidden="true" style="color:#f59e0b;vertical-align:-2px;margin-right:6px;"><path d="M11 3a1 1 0 10-2 0v1a1 1 0 102 0V3zM15.657 5.757a1 1 0 00-1.414-1.414l-.707.707a1 1 0 001.414 1.414l.707-.707zM18 10a1 1 0 01-1 1h-1a1 1 0 110-2h1a1 1 0 011 1zM5.05 6.464A1 1 0 106.464 5.05l-.707-.707a1 1 0 00-1.414 1.414l.707.707zM5 10a1 1 0 01-1 1H3a1 1 0 110-2h1a1 1 0 011 1zM8 16v-1h4v1a2 2 0 11-4 0zM12 14H8a4 4 0 01-.813-7.917A4 4 0 0112 14z" /></svg>',
		flag: '<svg class="iaq-icon iaq-icon-flag" viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true" style="vertical-align:-2px;margin-right:4px;"><path fill-rule="evenodd" d="M3 6a3 3 0 013-3h10a1 1 0 01.8 1.6L14.25 8l2.55 3.4A1 1 0 0116 13H6a1 1 0 00-1 1v3a1 1 0 11-2 0V6z" clip-rule="evenodd" /></svg>',
		minus: '<svg class="iaq-icon iaq-icon-minus" viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true"><path fill-rule="evenodd" d="M3 10a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1z" clip-rule="evenodd" /></svg>',
		spinner: '<svg class="iaq-icon iaq-icon-spin" viewBox="0 0 24 24" fill="none" width="14" height="14" aria-hidden="true" style="animation: iaqSpin 1s linear infinite;vertical-align:-2px;margin-right:6px;"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"/><path fill="currentColor" d="M12 2a10 10 0 0110 10h-3a7 7 0 00-7-7V2z"/></svg>'
	};

	function cleanContentText(txt) {
		if (!txt) return '';
		txt = String(txt);
		// Strip [cite: 3], [cite: 1, 2], [cite:3], [cite 3], [cite: ...]
		txt = txt.replace(/\s*\[cite:?\s*[^\]]+\]/gi, '');
		// Strip (cite: 3), (cite 3), (cite: ...)
		txt = txt.replace(/\s*\(cite:?\s*[^\)]+\)/gi, '');
		// Strip bare cite 3, cite: 3, cite 1
		txt = txt.replace(/\s*\bcite:?\s*\d+\b/gi, '');
		// Strip ChatGPT/Copilot citations like 【3†source】 or 【12†source】
		txt = txt.replace(/\s*【[^】]+】/g, '');
		// Strip [citation: ...], [ref: ...], [source: ...]
		txt = txt.replace(/\s*\[(citation|ref|source):?\s*[^\]]+\]/gi, '');
		// Strip standalone footnote numbers in brackets e.g. [3] or [1] at end/after word
		txt = txt.replace(/\s*\[\d{1,2}\](?!\s*[\+\-\*\/=])/g, '');
		// Strip HTML <cite> tags
		txt = txt.replace(/<\/?cite[^>]*>/gi, '');
		return txt.trim();
	}

	function cleanExplanationText(txt) {
		if (!txt) return '';
		txt = cleanContentText(txt);
		if (txt.indexOf('<p>') === -1 && txt.indexOf('<br') === -1 && txt.indexOf('<div') === -1) {
			txt = txt.replace(/\n\n+/g, '</p><p>').replace(/\n/g, '<br>');
			txt = '<p>' + txt + '</p>';
		}
		return txt;
	}

	var IAQQuizEngine = {
		attemptId: 0,
		quizId: 0,
		questions: [],
		currentIndex: 0,
		answers: {},
		isImmediate: false,
		showAnswersMode: 'after_submission',
		feedbackData: {},
		remainingSeconds: null,
		timerInterval: null,
		timeSpentSeconds: 0,
		isSubmitting: false,
		isMistakesDrill: false,
		bookmarkedQuestionIds: (window.iaqQuizData && window.iaqQuizData.bookmarkedIds) ? window.iaqQuizData.bookmarkedIds : [],

		init: function () {
			var self = this;
			self.syncGuestCompletionUI();

			if (!self.pageshowBound) {
				self.pageshowBound = true;
				window.addEventListener('pageshow', function (evt) {
					self.syncGuestCompletionUI();
					if (evt && evt.persisted && $('.iaq-ps-set-card, .iaq-mock-card, .iaq-pyq-card, .iaq-exam-card').length && window.iaqQuizData && window.iaqQuizData.isLoggedIn) {
						// Refresh from server only if coming back from an active quiz page via browser Back button.
						if (window.sessionStorage && window.sessionStorage.getItem('iaq_needs_list_refresh')) {
							window.sessionStorage.removeItem('iaq_needs_list_refresh');
							window.location.reload();
						}
					}
				});
			}

			// Check if examination portal is present on the page.
			var $portal = $('#iaq-examination-portal');
			if (!$portal.length) {
				return;
			}

			self.quizId = parseInt($portal.data('quiz-id'), 10);
			self.quizType = $portal.data('quiz-type') || '';
			var portalImmediate = $portal.data('is-immediate');
			var showAnswersMode = $portal.data('show-answers-mode');
			var urlParams = new URLSearchParams(window.location.search);
			var isPracticeUrl = (urlParams.get('iaq_mode') === 'practice') || (urlParams.get('iaq_tab') === 'practice-sets') || (window.location.href.indexOf('practice') !== -1);
			if (portalImmediate === 1 || portalImmediate === '1' || showAnswersMode === 'immediate' || self.quizType === 'practice' || (self.quizType !== 'mock' && self.quizType !== 'previous_year') || isPracticeUrl) {
				self.isImmediate = true;
			}

			// Bind Start / Resume button on Overview Card.
			$(document).on('click', '#iaq-start-quiz-btn, .iaq-btn-start', function (e) {
				e.preventDefault();
				var $btn = $(this);
				if ($btn.prop('disabled')) {
					return;
				}
				var qid = $btn.data('quiz-id') || self.quizId;
				self.startOrResumeAttempt(qid);
			});

			// Check if auto-launch requested via URL (?iaq_take=1, ?iaq_action=attempt, or ?iaq_action=retake).
			var urlParams = new URLSearchParams(window.location.search);
			if (urlParams.get('iaq_take') === '1' || urlParams.get('iaq_action') === 'attempt' || urlParams.get('iaq_action') === 'retake') {
				self.startOrResumeAttempt(self.quizId);
			}

			// Bind Question Action Buttons.
			$(document).on('click', '#iaq-action-prev', function () {
				self.prevQuestion();
			});

			$(document).on('click', '#iaq-action-next, .iaq-feedback-next-btn', function () {
				self.saveAndNext();
			});

			$(document).on('click', '#iaq-action-clear', function () {
				self.clearSelection();
			});

			$(document).on('click', '#iaq-action-mark', function () {
				self.markForReviewAndNext();
			});

			// Bind Option Selection.
			$(document).on('click', '.iaq-option-item', function () {
				var optKey = $(this).data('opt-key');
				self.selectOption(optKey);
			});

			// Bind Palette Question Jump.
			$(document).on('click', '.iaq-palette-btn', function () {
				var targetIdx = parseInt($(this).data('q-index'), 10);
				self.jumpToQuestion(targetIdx);
			});

			// Bind Final Submit Modal Open.
			$(document).on('click', '#iaq-btn-open-submit', function () {
				self.openSubmitModal();
			});

			// Bind Modal Cancel / Return Buttons.
			$(document).on('click', '#iaq-modal-cancel-btn, #iaq-modal-return-btn', function () {
				$('#iaq-submit-modal').fadeOut(150);
			});

			// Bind Modal Final Submission.
			$(document).on('click', '#iaq-modal-confirm-submit', function () {
				self.submitAttempt();
			});

			// Retake button on results view.
			$(document).on('click', '#iaq-res-retake-btn', function (e) {
				e.preventDefault();
				self.retakeCurrentQuiz();
			});

			// Re-attempt Mistakes Only button on results view.
			$(document).on('click', '#iaq-res-retake-mistakes-btn', function () {
				self.startMistakesDrill();
			});

			// Review Solutions button on results view.
			$(document).on('click', '#iaq-res-review-btn', function () {
				self.loadSolutionsReview();
			});

			// Review All Answers button on static PHP View Result page.
			$(document).on('click', '#iaq-res-static-review-btn', function (e) {
				e.preventDefault();
				var $solSec = $('#iaq-solutions-section');
				$('.iaq-filter-tab[data-filter="all"]').first().trigger('click');
				if ($solSec.length) {
					$('html, body').animate({
						scrollTop: $solSec.offset().top - 20
					}, 300);
				}
			});

			// Print Scorecard / Solutions & Download PDF
			$(document).on('click', '#iaq-res-print-btn, #iaq-sol-print-btn, #iaq-sol-bottom-print-btn, .iaq-btn-print', function (e) {
				e.preventDefault();
				window.print();
			});

			// Back to Scorecard from solutions portal.
			$(document).on('click', '#iaq-sol-back-btn, #iaq-sol-bottom-back-btn', function () {
				$('#iaq-solutions-portal').slideUp(200);
				$('#iaq-results-portal').fadeIn(300);
				$('html, body').animate({
					scrollTop: $('#iaq-results-portal').offset().top - 20
				}, 300);
			});

			// Filter Tabs on solutions portal & standalone scorecard / Clickable Breakdown Counters.
			$(document).on('click', '.iaq-filter-tab, .iaq-filter-trigger', function (e) {
				e.preventDefault();
				var filter = $(this).data('filter');
				if (!filter) return;

				$('.iaq-filter-tab').removeClass('is-active');
				$('.iaq-filter-tab[data-filter="' + filter + '"]').addClass('is-active');

				$('.iaq-filter-trigger').removeClass('is-selected-filter');
				if ($(this).hasClass('iaq-filter-trigger')) {
					$(this).addClass('is-selected-filter');
				} else {
					$('.iaq-filter-trigger[data-filter="' + filter + '"]').addClass('is-selected-filter');
				}

				var $staticCards = $('.iaq-solutions-section .iaq-solution-card');
				if ($staticCards.length > 0) {
					if (filter === 'all') {
						$staticCards.fadeIn(150);
					} else {
						$staticCards.hide();
						$staticCards.filter('.is-status-' + filter).fadeIn(150);
					}
					// If triggered from top breakdown tiles, scroll down smoothly to solutions
					if ($(this).hasClass('iaq-filter-trigger')) {
						var $solSec = $('.iaq-solutions-section');
						if ($solSec.length > 0) {
							$('html, body').animate({
								scrollTop: $solSec.offset().top - 20
							}, 300);
						}
					}
				} else if (self && typeof self.loadSolutionsReview === 'function') {
					if ($('#iaq-solutions-portal').is(':visible')) {
						self.renderSolutionsList(filter);
						$('html, body').animate({
							scrollTop: $('#iaq-solutions-portal').offset().top - 20
						}, 300);
					} else {
						self.loadSolutionsReview(filter);
					}
				}
			});

			// Accessible keyboard triggering (Enter / Space) for counters
			$(document).on('keydown', '.iaq-filter-trigger', function (e) {
				if (e.key === 'Enter' || e.key === ' ' || e.keyCode === 13 || e.keyCode === 32) {
					e.preventDefault();
					$(this).trigger('click');
				}
			});

			// Return to Dashboard from Active Examination
			$(document).on('click', '#iaq-exam-back-dashboard-btn', function (e) {
				e.preventDefault();
				if (self.attemptId && !self.isSubmitting) {
					var warnMsg = (window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.leaveConfirm) ?
						window.iaqQuizData.i18n.leaveConfirm :
						'You have an examination in progress. Are you sure you want to return to the dashboard? Your answers are autosaved, and you can resume this attempt anytime before the deadline.';
					if (!window.confirm(warnMsg)) {
						return;
					}
				}
				// Stop client timer
				if (self.timerInterval) {
					clearInterval(self.timerInterval);
					self.timerInterval = null;
				}
				// Return to dashboard overview tab
				$('#iaq-examination-portal').hide();
				$('.iaq-dashboard-view-pane').removeClass('is-active');
				$('#iaq-pane-dashboard').addClass('is-active');
				$('.iaq-side-nav-item').removeClass('is-active');
				$('.iaq-side-nav-item[data-view="dashboard"]').addClass('is-active');
				$('.iaq-topbar-nav-links .iaq-top-link').removeClass('is-active');
				$('.iaq-topbar-nav-links .iaq-top-link[data-target="dashboard"]').addClass('is-active');
				if (window.history && window.history.pushState) {
					try {
						var returnUrl = new URL(window.location.href);
						returnUrl.searchParams.delete('iaq_take');
						returnUrl.searchParams.delete('iaq_action');
						returnUrl.searchParams.delete('iaq_quiz_id');
						returnUrl.searchParams.set('iaq_tab', 'dashboard');
						returnUrl.hash = 'dashboard';
						window.history.pushState({ iaq_tab: 'dashboard' }, '', returnUrl.toString());
					} catch (err) {}
				}
				$('html, body').animate({ scrollTop: 0 }, 200);
			});

			// Warn candidate before tab close/refresh during active exam.
			window.addEventListener('beforeunload', function (e) {
				if (self.attemptId && !self.isSubmitting) {
					var msg = (window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.leaveConfirm) ?
						window.iaqQuizData.i18n.leaveConfirm :
						'You have an examination in progress.';
					e.preventDefault();
					e.returnValue = msg;
					return msg;
				}
			});
		},

		getAjaxUrl: function () {
			var url = (window.iaqQuizData && window.iaqQuizData.ajaxUrl) ? window.iaqQuizData.ajaxUrl : '/wp-admin/admin-ajax.php';
			if (window.location.protocol === 'https:' && url.indexOf('http:') === 0) {
				url = url.replace(/^http:/, 'https:');
			}
			return url;
		},

		getNonce: function () {
			return (window.iaqQuizData && window.iaqQuizData.nonce) ? window.iaqQuizData.nonce : '';
		},

		/**
		 * Launch Examination Portal instantly with question payload.
		 */
		launchPortalSession: function (d, quizId) {
			var self = this;
			self.isMistakesDrill = false;
			self.attemptId = d.attempt_id || (9999000 + parseInt(quizId, 10));
			self.quizId = d.quiz_id || parseInt(quizId, 10);
			self.questions = d.questions || [];
			self.remainingSeconds = (d.remaining_seconds != null) ? d.remaining_seconds : ((d.duration_minutes || 0) * 60 || null);
			self.timeSpentSeconds = d.time_spent_seconds || 0;
			self.quizType = d.quiz_type || self.quizType || '';
			var urlParams = new URLSearchParams(window.location.search);
			var isPracticeRequested = (urlParams.get('iaq_mode') === 'practice') || (urlParams.get('iaq_tab') === 'practice-sets') || (window.location.href.indexOf('practice') !== -1);
			var hasImmediateData = !!d.is_immediate || (d.show_answers_mode === 'immediate') || (d.quiz_type === 'practice') || (self.quizType === 'practice');
			var isExplicitMockOrPyq = (self.quizType === 'mock' || self.quizType === 'previous_year');
			self.isImmediate = isPracticeRequested || hasImmediateData || (self.isImmediate) || (!isExplicitMockOrPyq);
			self.showAnswersMode = self.isImmediate ? 'immediate' : (d.show_answers_mode || 'after_submission');
			self.feedbackData = {};

			// Pre-populate answers dictionary and restore immediate feedback state
			self.answers = {};
			self.currentStreak = 0;
			self.highestStreak = 0;
			self.correctCount = 0;
			self.incorrectCount = 0;

			$.each(self.questions, function (i, q) {
				if (q.question_text) q.question_text = cleanContentText(q.question_text);
				if (q.question_text_hi) q.question_text_hi = cleanContentText(q.question_text_hi);
				if (q.explanation) q.explanation = cleanExplanationText(q.explanation);
				if (q.options && Array.isArray(q.options)) {
					$.each(q.options, function (_, opt) {
						if (opt.text) opt.text = cleanContentText(opt.text);
						if (opt.text_hi) opt.text_hi = cleanContentText(opt.text_hi);
					});
				}
				var hasAns = (q.selected != null && String(q.selected).trim() !== '');
				var isM = (q.is_marked ? 1 : 0);
				var isV = (i === 0) ? true : (q.visited ? true : (hasAns ? true : (isM ? true : false)));
				self.answers[q.id] = {
					selected: hasAns ? q.selected : null,
					isMarked: isM,
					visited: isV
				};
				if (q.immediate_feedback) {
					self.feedbackData[q.id] = q.immediate_feedback;
				}
			});

			// Reconstruct streaks and counts if resuming practice session
			if (self.isImmediate) {
				var runningStreak = 0;
				$.each(self.questions, function (i, q) {
					var fb = self.feedbackData[q.id];
					if (fb) {
						if (fb.is_correct) {
							self.correctCount++;
							runningStreak++;
							if (runningStreak > self.highestStreak) {
								self.highestStreak = runningStreak;
							}
						} else {
							self.incorrectCount++;
							runningStreak = 0;
						}
					}
				});
				self.currentStreak = runningStreak;
				$('#iaq-practice-dashboard').css('display', 'flex').show();
				$('#iaq-submit-btn-label').text('Finish Practice');
				$('.iaq-legend-marked, .iaq-legend-ans-marked').hide();
				self.updatePracticeDashboard();
			} else {
				$('#iaq-practice-dashboard').hide();
				$('#iaq-submit-btn-label').text('Submit Examination');
				$('.iaq-legend-marked, .iaq-legend-ans-marked').show();
			}

			// Switch UI to Examination Portal immediately.
			$('#iaq-quiz-overview-' + quizId + ', .iaq-exam-card').slideUp(150);
			$('#iaq-examination-portal').toggleClass('is-practice-mode', self.isImmediate).fadeIn(200);

			// Initialize Palette Grid.
			self.buildPaletteGrid();

			// Render First Question.
			self.renderQuestion(0);

			// Start Timer.
			self.initTimer();

			// Scroll into view smoothly.
			if ($('#iaq-examination-portal').length && $('#iaq-examination-portal').offset()) {
				$('html, body').animate({
					scrollTop: $('#iaq-examination-portal').offset().top - 20
				}, 200);
			}
		},

		/**
		 * Return user-scoped localStorage key so multi-user browsers never collide.
		 */
		getCompletionStorageKey: function (quizId) {
			var uid = (window.iaqQuizData && window.iaqQuizData.userId) ? parseInt(window.iaqQuizData.userId, 10) : 0;
			return 'iaq_completed_quiz_' + uid + '_' + quizId;
		},

		readCompletionRecord: function (quizId) {
			try {
				if (!window.localStorage) return null;
				var raw = window.localStorage.getItem(this.getCompletionStorageKey(quizId));
				if (!raw && (!window.iaqQuizData || !window.iaqQuizData.isLoggedIn)) {
					raw = window.localStorage.getItem('iaq_completed_quiz_' + quizId);
				}
				return raw ? JSON.parse(raw) : null;
			} catch (e) {
				return null;
			}
		},

		/**
		 * Sync completion state from localStorage for Practice Sets, Mock Tests, PYQ cards, folder %, and Quiz Overview.
		 */
		syncGuestCompletionUI: function () {
			var self = this;
			try {
				if (!window.localStorage) return;
				var isLogged = !!(window.iaqQuizData && window.iaqQuizData.isLoggedIn);

				// 1. Update Practice Set / Mock Test / PYQ list cards
				$('.iaq-ps-set-card, .iaq-mock-card, .iaq-pyq-card').each(function () {
					var $card = $(this);
					var idAttr = $card.attr('id') || '';
					var match = idAttr.match(/(\d+)$/);
					if (!match) return;
					var qid = match[1];

					var $badge = $card.find('.iaq-status-badge');
					if ($badge.hasClass('is-completed')) {
						return;
					}
					var savedData = self.readCompletionRecord(qid);
					if (!savedData) return;

					$card.attr('data-status', 'completed');
					if ($badge.length) {
						$badge.removeClass('is-not-started is-in-progress').addClass('is-completed').text('Completed');
					}

					var $right = $card.find('.iaq-item-right');
					var $origLink = $right.find('a.iaq-item-btn.is-start, a.iaq-item-btn.is-continue').first();
					if ($origLink.length && !$right.find('.iaq-item-btn.is-retake').length) {
						var baseHref = $origLink.attr('href') || ('?iaq_quiz_id=' + qid);
						var resHref = baseHref;
						var retHref = baseHref;
						try {
							var uRes = new URL(baseHref, window.location.href);
							uRes.searchParams.set('iaq_action', 'view_result');
							if (savedData.attempt_id) {
								uRes.searchParams.set('attempt_id', savedData.attempt_id);
							}
							resHref = uRes.toString();

							var uRet = new URL(baseHref, window.location.href);
							uRet.searchParams.set('iaq_action', 'retake');
							retHref = uRet.toString();
						} catch (uErr) {}

						$card.find('.iaq-item-title a').attr('href', resHref);
						$right.html(
							'<a href="' + resHref + '" class="iaq-item-btn is-view" title="View Result &amp; Explanations">' +
								'<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>' +
								'<span>View Result</span>' +
							'</a>' +
							'<a href="' + retHref + '" class="iaq-item-btn is-retake" title="Retake">' +
								'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>' +
								'<span>Retake</span>' +
							'</a>'
						);
					}
				});

				// 2. Recalculate folder completion percentages & overall book/subject progress bar
				$('.iaq-folder-card').each(function () {
					var $folder = $(this);
					var totalCards = $folder.find('.iaq-item-row').length;
					if (!totalCards) return;
					var completedCards = $folder.find('.iaq-status-badge.is-completed').length;
					var pct = Math.round((completedCards / totalCards) * 100);
					$folder.find('.iaq-folder-pct-pill').first().text(pct + '% Complete');
				});

				var $psProgress = $('#iaq-practice-sets-engine .iaq-ps-progress-bar-card');
				if ($psProgress.length) {
					var totalPsSets = parseInt($psProgress.data('total-sets'), 10) || $('#iaq-practice-sets-engine .iaq-ps-set-card').length;
					if (totalPsSets > 0) {
						var donePsSets = $('#iaq-practice-sets-engine .iaq-ps-set-card .iaq-status-badge.is-completed').length;
						var psPct = Math.round((donePsSets / totalPsSets) * 100);
						$psProgress.find('.iaq-ps-progress-fill').css('width', psPct + '%');
						$psProgress.find('.iaq-ps-progress-track').attr('aria-valuenow', psPct);
						$psProgress.find('.iaq-ps-progress-fraction').text(donePsSets + ' / ' + totalPsSets + ' Completed');
						$psProgress.find('.iaq-ps-progress-pct-chip').text('(' + psPct + '%)');
					}
				}

				// 3. Update Quiz Overview card if PHP did not render a completed/resume banner (guest or cached page)
				var $portal = $('#iaq-examination-portal');
				if ($portal.length) {
					var portalQid = parseInt($portal.data('quiz-id'), 10);
					var $overview = $('#iaq-quiz-overview-' + portalQid);
					if ($overview.length && !$overview.find('.iaq-overview-banner--success, .iaq-launch-footer--resume').length) {
						var ovData = self.readCompletionRecord(portalQid);
						if (ovData) {
							var $startBar = $overview.find('.iaq-start-bar');
							if ($startBar.length) {
								var tagTxt = ovData.passed ? 'PASSED' : 'COMPLETED';
								var viewActionHtml = (!isLogged || !ovData.attempt_id)
									? '<button type="button" class="iaq-btn iaq-btn-outline iaq-btn-compact iaq-btn-view-result iaq-guest-view-result-btn" data-quiz-id="' + portalQid + '">' +
											'<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>' +
											'<span>View Result &amp; Solutions</span>' +
										'</button>'
									: '<a href="?iaq_quiz_id=' + portalQid + '&iaq_action=view_result&attempt_id=' + ovData.attempt_id + '" class="iaq-btn iaq-btn-outline iaq-btn-compact iaq-btn-view-result">' +
											'<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>' +
											'<span>View Result &amp; Solutions</span>' +
										'</a>';

								$startBar.html(
									'<div class="iaq-cta-actions">' +
										'<div class="iaq-overview-banner iaq-overview-banner--success">' +
											'<div class="iaq-banner-left">' +
												'<span class="iaq-banner-tag iaq-banner-tag--success">' + tagTxt + '</span>' +
												'<strong class="iaq-banner-text">Previous Score: ' + ovData.score + ' / ' + ovData.total_marks + ' (' + ovData.percentage + '%)</strong>' +
											'</div>' +
											'<div class="iaq-banner-actions">' +
												viewActionHtml +
												'<button type="button" class="iaq-btn-start" id="iaq-start-quiz-btn" data-quiz-id="' + portalQid + '">' +
													'<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>' +
													'<span>Retake Examination</span>' +
													'<svg class="iaq-btn-arrow" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>' +
												'</button>' +
											'</div>' +
										'</div>' +
									'</div>'
								);

								var showGuestSavedResult = function () {
									$overview.slideUp(150);
									if (ovData.reviewQuestions && ovData.reviewQuestions.length > 0) {
										self.reviewQuestions = ovData.reviewQuestions;
									}
									self.quizId = portalQid;
									self.renderScorecard(ovData.scorecard || {
										score: ovData.score,
										total_marks: ovData.total_marks,
										percentage: ovData.percentage,
										passed: ovData.passed
									});
								};

								$startBar.find('.iaq-guest-view-result-btn').on('click', function (e) {
									e.preventDefault();
									showGuestSavedResult();
								});

								var urlP = new URLSearchParams(window.location.search);
								if (urlP.get('iaq_action') === 'view_result' && ovData.scorecard && !isLogged) {
									showGuestSavedResult();
								}
							}
						}
					}
				}
			} catch (e) {}
		},

		/**
		 * Reset Submit Modal confirm button after a submission finishes or before a retake.
		 */
		resetSubmitButton: function () {
			$('#iaq-modal-confirm-submit').prop('disabled', false).html('Yes, Submit Final Test &rarr;');
		},

		/**
		 * Hydrate saved answers and immediate feedback when resuming an in-progress attempt.
		 */
		hydrateResumedQuestions: function (serverPayload) {
			var self = this;
			if (!serverPayload || !serverPayload.questions || !serverPayload.questions.length) {
				return;
			}
			var byId = {};
			$.each(serverPayload.questions, function (_, sq) {
				byId[sq.id] = sq;
			});

			var anyUpdated = false;
			$.each(self.questions, function (_, q) {
				var sq = byId[q.id];
				if (!sq) return;
				var cur = self.answers[q.id] || { selected: null, isMarked: 0, visited: false };
				if (!cur.selected && sq.selected != null && String(sq.selected).trim() !== '') {
					cur.selected = sq.selected;
					cur.visited = true;
					anyUpdated = true;
				}
				if (!cur.isMarked && sq.is_marked) {
					cur.isMarked = 1;
					anyUpdated = true;
				}
				self.answers[q.id] = cur;
				if (sq.immediate_feedback && !self.feedbackData[q.id]) {
					self.feedbackData[q.id] = sq.immediate_feedback;
					anyUpdated = true;
				}
			});

			if (serverPayload.remaining_seconds != null) {
				self.remainingSeconds = serverPayload.remaining_seconds;
			}
			if (serverPayload.time_spent_seconds != null && serverPayload.time_spent_seconds > self.timeSpentSeconds) {
				self.timeSpentSeconds = serverPayload.time_spent_seconds;
			}

			if (anyUpdated) {
				if (self.isImmediate) {
					self.correctCount = 0;
					self.incorrectCount = 0;
					self.highestStreak = 0;
					var runStreak = 0;
					$.each(self.questions, function (_, q) {
						var fb = self.feedbackData[q.id];
						if (fb) {
							if (fb.is_correct) {
								self.correctCount++;
								runStreak++;
								if (runStreak > self.highestStreak) self.highestStreak = runStreak;
							} else {
								self.incorrectCount++;
								runStreak = 0;
							}
						}
					});
					self.currentStreak = runStreak;
					if (typeof self.updatePracticeDashboard === 'function') {
						self.updatePracticeDashboard();
					}
				}
				self.buildPaletteGrid();
				self.renderQuestion(self.currentIndex || 0);
			}
		},

		/**
		 * Flush any early answer selections to server once real DB attemptId is received.
		 */
		flushEarlyAnswers: function (realAttemptId) {
			var self = this;
			if (!realAttemptId || realAttemptId >= 9999000 || !self.answers) {
				return;
			}
			$.each(self.answers, function (qid, ans) {
				if (ans && ans.selected) {
					$.ajax({
						url: self.getAjaxUrl(),
						type: 'POST',
						xhrFields: { withCredentials: true },
						data: {
							action: 'iaq_save_answer',
							attempt_id: realAttemptId,
							question_id: parseInt(qid, 10),
							selected_option: ans.selected,
							is_marked: ans.isMarked ? 1 : 0,
							time_spent: self.timeSpentSeconds || 0,
							nonce: self.getNonce()
						},
						dataType: 'json'
					});
				}
			});
		},

		/**
		 * Start a fresh retake of the active quiz right from the results portal.
		 */
		retakeCurrentQuiz: function () {
			var self = this;
			if (self.timerInterval) {
				clearInterval(self.timerInterval);
				self.timerInterval = null;
			}
			self.isSubmitting = false;
			self.isMistakesDrill = false;
			self.attemptId = 0;
			self.lastScorecard = null;
			self.reviewQuestions = [];
			self.resetSubmitButton();

			$('#iaq-results-portal').hide();
			$('#iaq-solutions-portal').hide();

			if (window.history && window.history.replaceState) {
				try {
					var cleanUrl = new URL(window.location.href);
					cleanUrl.searchParams.delete('attempt_id');
					cleanUrl.searchParams.set('iaq_action', 'retake');
					window.history.replaceState({}, '', cleanUrl.toString());
				} catch (err) {}
			}

			self.startOrResumeAttempt(self.quizId, { forceNewAttemptId: true });
		},

		/**
		 * Start or Resume Quiz Attempt Session via AJAX with resilient multi-tier instant fallback.
		 */
		startOrResumeAttempt: function (quizId, opts) {
			var self = this;
			opts = opts || {};
			var $btn = $('#iaq-start-quiz-btn, .iaq-btn-start');

			$btn.prop('disabled', true).text(
				(window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.starting) ?
				window.iaqQuizData.i18n.starting :
				'Initializing...'
			);

			var hasStarted = false;
			function startInstantly(payload) {
				if (hasStarted) return;
				hasStarted = true;
				self.launchPortalSession(payload, quizId);
			}

			// Instant Preload Check: If questions are preloaded in DOM, start immediately (0ms wait!)
			var $preEl = $('#iaq-preloaded-quiz-' + quizId);
			if ($preEl.length) {
				try {
					var pData = JSON.parse($preEl.text());
					if (pData && pData.questions && pData.questions.length > 0) {
						if (opts.forceNewAttemptId) {
							pData.attempt_id = 9999000 + parseInt(quizId, 10);
						}
						startInstantly(pData);
					}
				} catch (e) {}
			}

			// Tier 1: Primary WordPress AJAX attempt
			var primaryUrl = self.getAjaxUrl();
			$.ajax({
				url: primaryUrl,
				type: 'POST',
				data: {
					action: 'iaq_start_quiz_attempt',
					quiz_id: quizId,
					nonce: self.getNonce()
				},
				dataType: 'json',
				timeout: 4500,
				xhrFields: { withCredentials: true },
				success: function (res) {
					if (res && res.success && res.data) {
						if (!hasStarted && res.data.questions && res.data.questions.length > 0) {
							startInstantly(res.data);
						} else if (hasStarted && res.data.attempt_id) {
							self.attemptId = res.data.attempt_id;
							if (!opts.forceNewAttemptId && res.data.questions && res.data.questions.length > 0) {
								self.hydrateResumedQuestions(res.data);
							}
							self.flushEarlyAnswers(res.data.attempt_id);
						}
					} else if (!hasStarted) {
						tryRestStart(quizId);
					}
				},
				error: function () {
					if (!hasStarted) {
						tryRestStart(quizId);
					}
				}
			});

			// Tier 2: Instant REST API Fallback
			function tryRestStart(qid) {
				var restUrl = (window.iaqQuizData && window.iaqQuizData.restStartUrl) ?
					window.iaqQuizData.restStartUrl.replace('{id}', qid) :
					'/wp-json/iaq/v1/quiz/' + qid + '/start';

				$.ajax({
					url: restUrl,
					type: 'POST',
					data: JSON.stringify({ demo_mode: true }),
					contentType: 'application/json; charset=utf-8',
					dataType: 'json',
					timeout: 4500,
					xhrFields: { withCredentials: true },
					success: function (d) {
						if (d && d.questions && d.questions.length > 0) {
							startInstantly(d);
						} else {
							tryCatalogQuestions(qid);
						}
					},
					error: function () {
						tryCatalogQuestions(qid);
					}
				});
			}

			// Tier 3: Direct Questions Catalog Fallback
			function tryCatalogQuestions(qid) {
				var catUrl = (window.iaqQuizData && window.iaqQuizData.restQuestionsUrl) ?
					window.iaqQuizData.restQuestionsUrl.replace('{id}', qid) :
					'/wp-json/iaq/v1/quiz/' + qid + '/questions';

				$.ajax({
					url: catUrl,
					type: 'GET',
					dataType: 'json',
					timeout: 4500,
					xhrFields: { withCredentials: true },
					success: function (qRes) {
						var qs = (qRes && qRes.questions) ? qRes.questions : (Array.isArray(qRes) ? qRes : []);
						if (qs && qs.length > 0) {
							startInstantly({
								attempt_id: 9999000 + parseInt(qid, 10),
								quiz_id: parseInt(qid, 10),
								questions: qs,
								remaining_seconds: 7200,
								is_immediate: true,
								show_answers_mode: 'immediate'
							});
						} else {
							tryInstructionsQuestions(qid);
						}
					},
					error: function () {
						tryInstructionsQuestions(qid);
					}
				});
			}

			// Tier 4: Try Quiz Instructions Preview
			function tryInstructionsQuestions(qid) {
				var instUrl = '/wp-json/iaq/v1/quiz/' + qid + '/instructions';

				$.ajax({
					url: instUrl,
					type: 'GET',
					dataType: 'json',
					timeout: 4500,
					xhrFields: { withCredentials: true },
					success: function (iRes) {
						var qs = (iRes && iRes.questions) ? iRes.questions : ((iRes && iRes.sample_questions) ? iRes.sample_questions : []);
						if (qs && qs.length > 0) {
							startInstantly({
								attempt_id: 9999000 + parseInt(qid, 10),
								quiz_id: parseInt(qid, 10),
								questions: qs,
								remaining_seconds: 7200,
								is_immediate: true,
								show_answers_mode: 'immediate'
							});
						} else {
							abortStart('No questions are currently available for this examination. Please contact administrator.');
						}
					},
					error: function () {
						abortStart('Connection error. Please check your internet connection and try again.');
					}
				});
			}

			function abortStart(msg) {
				if (hasStarted) return;
				alert(msg);
				$btn.prop('disabled', false).text('Start Examination Now \u2192');
			}
		},

		/**
		 * Build the question palette number buttons.
		 */
		buildPaletteGrid: function () {
			var self = this;
			var $grid = $('#iaq-palette-grid');
			if (!$grid.length) return;

			var html = [];
			for (var i = 0, len = self.questions.length; i < len; i++) {
				html.push('<button type="button" class="iaq-palette-btn is-not-visited" id="iaq-pal-btn-' + i + '" data-q-index="' + i + '">' + (i + 1) + '</button>');
			}
			$grid[0].innerHTML = html.join('');

			self.updateAllPaletteStatuses();
		},

		/**
		 * Render immediate feedback explanation box and badges.
		 */
		renderImmediateFeedbackBox: function (q, fb) {
			var self = this;
			var $fbBox = $('#iaq-immediate-feedback-box');
			if (!$fbBox.length) return;

			var isCorrect = !!fb.is_correct;
			var bannerCls = isCorrect ? 'is-correct' : 'is-incorrect';
			var iconHtml = isCorrect
				? '<span class="iaq-feedback-icon" style="color:#117E3A;">' + IAQ_ICONS.check + '</span>'
				: '<span class="iaq-feedback-icon" style="color:#dc2626;">' + IAQ_ICONS.cross + '</span>';
			var scorePillHtml = isCorrect
				? '<span class="iaq-feedback-score-pill">+' + (fb.marks_awarded !== undefined ? fb.marks_awarded : q.marks) + ' Marks</span>'
				: '<span class="iaq-feedback-score-pill">' + (fb.marks_awarded !== undefined ? (fb.marks_awarded > 0 ? '+' + fb.marks_awarded : fb.marks_awarded) : '0.00') + ' Marks</span>';

			var congratulatoryMsgs = [
				'Excellent! Correct Answer!',
				'Well done! Keep learning!',
				'Brilliant! You got it right!',
				'Great job! Keep it up!'
			];
			var supportiveMsgs = [
				"Not quite! Don't give up.",
				"Keep learning. You'll get the next one!",
				"Good try! Learn from this question."
			];

			var qIdx = self.currentIndex || 0;
			var feedbackMsg;
			if (fb.feedback_message) {
				feedbackMsg = fb.feedback_message;
			} else if (isCorrect) {
				feedbackMsg = congratulatoryMsgs[qIdx % congratulatoryMsgs.length];
			} else {
				feedbackMsg = supportiveMsgs[qIdx % supportiveMsgs.length];
			}

			// Clearly identify correct answer option key and text using final shuffled visual letter
			var correctOptObj = null;
			var targetKey = String(fb.correct_option || q.correct_option || '').trim().toUpperCase();
			var renderedLetter = targetKey;
			if (q.options && q.options.length) {
				$.each(q.options, function (oi, opt) {
					if (String(opt.key || '').trim().toUpperCase() === targetKey) {
						correctOptObj = opt;
						renderedLetter = ['A', 'B', 'C', 'D'][oi] || targetKey;
						return false;
					}
				});
			}
			var correctOptText = correctOptObj ? ('Option ' + renderedLetter + ': ' + correctOptObj.text) : ('Option ' + renderedLetter);

			var html = '<div class="iaq-feedback-banner ' + bannerCls + '">';
			html += '<div class="iaq-feedback-msg-group">';
			html += iconHtml;
			html += '<h4 class="iaq-feedback-title">' + feedbackMsg + '</h4>';
			html += '</div>';
			html += scorePillHtml;
			html += '</div>';

			// Clearly identify correct answer banner
			html += '<div class="iaq-feedback-correct-answer-banner">';
			html += '<span style="color:#117E3A;font-size:16px;">✔</span> ';
			html += '<span><strong>Correct Answer:</strong> ' + correctOptText + '</span>';
			html += '</div>';

			// Heading: "Correct Answer – Explanation"
			var expl = cleanExplanationText(fb.explanation || q.explanation);
			if (!expl || $.trim(expl).length === 0) {
				expl = 'Explanation is not available for this question.';
			}

			html += '<div class="iaq-feedback-explanation">';
			html += '<h5 class="iaq-feedback-expl-heading">' + IAQ_ICONS.lightbulb + ' Correct Answer – Explanation</h5>';
			html += '<div class="iaq-feedback-expl-text">' + expl + '</div>';
			html += '</div>';

			var nextBtnText = (self.currentIndex === self.questions.length - 1)
				? 'Finish Practice Set & View Scorecard &rarr;'
				: 'Next Question &rarr;';

			html += '<div class="iaq-feedback-action-row">';
			html += '<button type="button" class="iaq-feedback-next-btn">' + nextBtnText + '</button>';
			html += '</div>';

			$fbBox.html(html).slideDown(200);

			if ($fbBox.offset()) {
				$('html, body').animate({
					scrollTop: $fbBox.offset().top - 120
				}, 250);
			}
		},

		/**
		 * Update Practice Progress Dashboard (Attempted, Correct, Incorrect, Streaks, Accuracy).
		 */
		updatePracticeDashboard: function () {
			var self = this;
			if (!self.isImmediate) return;

			var attempted = self.correctCount + self.incorrectCount;
			var total = self.questions.length;
			var accuracy = attempted > 0 ? ((self.correctCount / attempted) * 100).toFixed(1) + '%' : '0.0%';

			$('#iaq-dash-attempted').text(attempted + ' / ' + total);
			$('#iaq-dash-correct').text(self.correctCount);
			$('#iaq-dash-incorrect').text(self.incorrectCount);
			var $streak = $('#iaq-dash-streak');
			$streak.html((self.currentStreak > 0 ? '🔥 ' : '') + self.currentStreak);
			$streak.addClass('is-streak-pulse');
			setTimeout(function () {
				$streak.removeClass('is-streak-pulse');
			}, 400);

			$('#iaq-dash-highest-streak').html((self.highestStreak > 0 ? '🏆 ' : '') + self.highestStreak);
			$('#iaq-dash-accuracy').text(accuracy);
		},

		/**
		 * Display celebratory streak toast message.
		 */
		showCelebrationToast: function (message, isMega) {
			var $container = $('#iaq-global-celebration-container');
			if (!$container.length) {
				$container = $('<div class="iaq-celebration-container" id="iaq-global-celebration-container" style="position:fixed;top:28px;left:50%;transform:translateX(-50%);z-index:999999;pointer-events:none;display:flex;flex-direction:column;align-items:center;gap:10px;"></div>').appendTo('body');
			}
			var megaCls = isMega ? ' is-mega-streak' : '';
			var $toast = $('<div class="iaq-streak-toast' + megaCls + '">' + message + '</div>');
			$container.append($toast);
			setTimeout(function () {
				$toast.fadeOut(300, function () { $(this).remove(); });
			}, 2800);
		},

		/**
		 * Trigger lightweight, non-intrusive celebratory confetti particles.
		 */
		triggerConfetti: function () {
			var colors = ['#117E3A', '#16A34A', '#F59E0B', '#8B5CF6', '#EC4899', '#0284C7', '#EAB308'];
			for (var i = 0; i < 28; i++) {
				var $particle = $('<div class="iaq-confetti-particle"></div>');
				var leftOffset = Math.random() * window.innerWidth;
				var color = colors[Math.floor(Math.random() * colors.length)];
				var delay = Math.random() * 0.4;
				var size = 6 + Math.random() * 6;

				$particle.css({
					left: leftOffset + 'px',
					top: '10px',
					width: size + 'px',
					height: size + 'px',
					backgroundColor: color,
					borderRadius: Math.random() > 0.5 ? '50%' : '2px',
					animationDelay: delay + 's'
				});

				$('body').append($particle);
				(function ($p) {
					setTimeout(function () {
						$p.remove();
					}, 2200);
				})($particle);
			}
		},

		/**
		 * Render the active question in workspace.
		 */
		renderQuestion: function (index) {
			var self = this;
			if (index < 0 || index >= self.questions.length) {
				return;
			}

			self.currentIndex = index;
			var q = self.questions[index];
			var userAns = self.answers[q.id] || { selected: null, isMarked: 0 };
			userAns.visited = true;
			self.answers[q.id] = userAns;

			// Update Question Numbers & Marks.
			$('#iaq-current-q-index').text(index + 1);
			$('#iaq-total-q-count').text(self.questions.length);
			$('#iaq-q-pos-marks').text(q.marks);
			$('#iaq-q-neg-marks').text(q.negative_marks);

			// Render Question Text.
			$('#iaq-question-text').html(cleanContentText(q.question_text));

			// Reset Immediate Feedback Box.
			var $fbBox = $('#iaq-immediate-feedback-box');
			$fbBox.empty().hide();

			// Check if immediate feedback is active and this question has already been answered.
			var fb = (self.isImmediate && self.feedbackData[q.id]) ? self.feedbackData[q.id] : null;

			// Render Options.
			var $opts = $('#iaq-options-list');
			$opts.empty();

			$.each(q.options, function (oi, opt) {
				var isSelected = (userAns.selected === opt.key);
				var $item = $('<div class="iaq-option-item" data-opt-key="' + opt.key + '"></div>');
				if (isSelected) {
					$item.addClass('is-selected');
				}

				var visualLabel = ['A', 'B', 'C', 'D'][oi] || opt.key;
				var $key = $('<span class="iaq-option-key">' + visualLabel + '</span>');
				var $lbl = $('<span class="iaq-option-label"></span>').html(cleanContentText(opt.text));

				$item.append($key).append($lbl);

				if (fb) {
					$item.addClass('is-disabled');
					if (opt.key === fb.correct_option) {
						$item.addClass('is-immediate-correct');
						$item.append('<span class="iaq-option-status-tag is-correct-tag">' + IAQ_ICONS.check + ' <span>Correct Answer</span></span>');
					} else if (opt.key === fb.selected && !fb.is_correct) {
						$item.addClass('is-immediate-incorrect');
						$item.append('<span class="iaq-option-status-tag is-incorrect-tag">' + IAQ_ICONS.cross + ' <span>Your Choice</span></span>');
					}
				}

				$opts.append($item);
			});

			if (self.isImmediate) {
				$('#iaq-action-mark').hide();
				if (fb) {
					self.renderImmediateFeedbackBox(q, fb);
					$('#iaq-action-clear').hide();
				} else {
					$('#iaq-action-clear').show();
				}
			} else {
				$('#iaq-action-mark').show();
				$('#iaq-action-clear').show();
			}

			// Prev button state.
			$('#iaq-action-prev').prop('disabled', (index === 0));

			// Next button label.
			if (index === self.questions.length - 1) {
				if (self.isImmediate) {
					$('#iaq-action-next').html('Submit Practice Set &rarr;');
				} else {
					$('#iaq-action-next').html('Save & Review &rarr;');
				}
			} else {
				if (self.isImmediate) {
					$('#iaq-action-next').html('Next Question &rarr;');
				} else {
					$('#iaq-action-next').html('Save & Next &rarr;');
				}
			}

			// Update Mark button text/state.
			if (userAns.isMarked) {
				$('#iaq-action-mark').html(IAQ_ICONS.flag + ' Unmark Review');
			} else {
				$('#iaq-action-mark').html(IAQ_ICONS.flag + ' Mark for Review &amp; Next');
			}

			// Update Active Highlight on Palette.
			$('.iaq-palette-btn').removeClass('is-active-q');
			$('#iaq-pal-btn-' + index).addClass('is-active-q');

			// Recompute Status.
			self.updateQuestionPaletteStatus(index);
			self.updateSummaryCounters();
		},

		/**
		 * Candidate clicks an option choice.
		 */
		selectOption: function (optKey) {
			var self = this;
			var q = self.questions[self.currentIndex];
			if (!q) return;

			if (self.isImmediate) {
				// Anti-cheat: prevent changing response repeatedly if already answered/locked
				if (self.feedbackData[q.id]) {
					return;
				}

				// Immediately disable options to prevent rapid multi-clicks
				$('.iaq-option-item').addClass('is-disabled');
				$('.iaq-option-item[data-opt-key="' + optKey + '"]').addClass('is-selected');

				var curAns = self.answers[q.id] || { selected: null, isMarked: 0, visited: true };
				curAns.selected = optKey;
				curAns.visited = true;
				self.answers[q.id] = curAns;

				var $statusTag = $('#iaq-live-save-status');
				$statusTag.addClass('is-saving').find('.iaq-save-text').text(
					(window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.saving) ?
					window.iaqQuizData.i18n.saving :
					'Saving...'
				);

				function applyImmediateFeedback(fb) {
					if (self.feedbackData[q.id] && self.feedbackData[q.id].is_applied) {
						return;
					}
					fb.is_applied = true;
					self.feedbackData[q.id] = fb;
					curAns.selected = fb.selected;
					self.answers[q.id] = curAns;

					if (fb.correct_option) q.correct_option = fb.correct_option;
					if (fb.explanation) q.explanation = fb.explanation;

					var isCor = !!fb.is_correct;
					if (isCor) {
						self.correctCount++;
						self.currentStreak++;
						if (self.currentStreak > self.highestStreak) {
							self.highestStreak = self.currentStreak;
						}

						// Streak milestones celebration (intelligent non-repetitive notifications)
						if (self.currentStreak === 1) {
							self.showCelebrationToast('Good start! 1 Correct Answer!', false);
						} else if (self.currentStreak === 2) {
							self.showCelebrationToast('Great! 2 correct in a row!', false);
						} else if (self.currentStreak === 3) {
							self.showCelebrationToast('🔥 3 in a Row! Excellent Performance!', true);
							self.triggerConfetti();
						} else if (self.currentStreak === 4) {
							self.showCelebrationToast('Superb! 4 in a Row!', false);
						} else if (self.currentStreak === 5) {
							self.showCelebrationToast('Amazing! 5 Correct Answers in a Row!', true);
							self.triggerConfetti();
						} else if (self.currentStreak === 10) {
							self.showCelebrationToast('Outstanding! 10 Correct Answers in a Row!', true);
							self.triggerConfetti();
						} else if (self.currentStreak === 15) {
							self.showCelebrationToast('Incredible! 15 Correct Answers in a Row!', true);
							self.triggerConfetti();
						} else if (self.currentStreak === 20) {
							self.showCelebrationToast('Unstoppable! 20 Correct Answers in a Row!', true);
							self.triggerConfetti();
						} else if (self.currentStreak > 20 && self.currentStreak % 5 === 0) {
							self.showCelebrationToast('Mastery! ' + self.currentStreak + ' Correct Answers in a Row!', true);
							self.triggerConfetti();
						}
					} else {
						self.incorrectCount++;
						if (self.currentStreak > 0) {
							self.showCelebrationToast("Don't give up! Keep practicing — you'll get the next one!", false);
						}
						self.currentStreak = 0;
					}

					self.updatePracticeDashboard();

					// Highlight options with accessible tags and distinct colors
					$('.iaq-option-item').each(function () {
						var k = $(this).data('opt-key');
						if (k === fb.correct_option) {
							$(this).addClass('is-immediate-correct');
							if (!$(this).find('.iaq-option-status-tag').length) {
								$(this).append('<span class="iaq-option-status-tag is-correct-tag">' + IAQ_ICONS.check + ' <span>Correct Answer</span></span>');
							}
						} else if (k === fb.selected && !fb.is_correct) {
							$(this).addClass('is-immediate-incorrect');
							if (!$(this).find('.iaq-option-status-tag').length) {
								$(this).append('<span class="iaq-option-status-tag is-incorrect-tag">' + IAQ_ICONS.cross + ' <span>Your Choice</span></span>');
							}
						}
					});

					// Render feedback box with explanation
					self.renderImmediateFeedbackBox(q, fb);
					$('#iaq-action-clear').hide();
					$('#iaq-action-mark').hide();

					// Update palette status and summary counters
					self.updateQuestionPaletteStatus(self.currentIndex);
					self.updateSummaryCounters();
				}

				// Check if question has preloaded correct_option (instant 0ms client-side evaluation)
				var hasClientKey = (q.correct_option && String(q.correct_option).trim() !== '');
				if (hasClientKey) {
					var isCor = (String(q.correct_option).trim().toUpperCase() === String(optKey).trim().toUpperCase());
					var clientFb = {
						question_id: q.id,
						selected: optKey,
						is_correct: isCor ? 1 : 0,
						correct_option: String(q.correct_option).trim().toUpperCase(),
						explanation: q.explanation || ''
					};
					applyImmediateFeedback(clientFb);
				}

				$.ajax({
					url: self.getAjaxUrl(),
					type: 'POST',
					xhrFields: { withCredentials: true },
					data: {
						action: 'iaq_save_answer',
						attempt_id: self.attemptId,
						question_id: q.id,
						selected_option: optKey,
						is_marked: curAns.isMarked,
						time_spent: self.timeSpentSeconds,
						nonce: self.getNonce()
					},
					dataType: 'json',
					success: function (res) {
						$statusTag.removeClass('is-saving').find('.iaq-save-text').text(
							(window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.saved) ?
							window.iaqQuizData.i18n.saved :
							'Synchronized'
						);

						if (res && res.success && res.data) {
							if (res.data.correct_option) q.correct_option = res.data.correct_option;
							if (res.data.explanation) q.explanation = res.data.explanation;
							if (!hasClientKey) {
								applyImmediateFeedback(res.data);
							}
						} else if (!hasClientKey) {
							tryRestFallback(optKey);
						}
					},
					error: function () {
						if (!hasClientKey) {
							tryRestFallback(optKey);
						} else {
							$statusTag.removeClass('is-saving').find('.iaq-save-text').text('Saved Locally');
						}
					}
				});

				function tryRestFallback(chosenOpt) {
					var restUrl = '/wp-json/iaq/v1/quiz/' + self.quizId + '/questions';
					$.ajax({
						url: restUrl,
						type: 'GET',
						dataType: 'json',
						timeout: 3500,
						xhrFields: { withCredentials: true },
						success: function (qList) {
							var qs = (qList && qList.questions) ? qList.questions : (Array.isArray(qList) ? qList : []);
							var found = null;
							$.each(qs, function (_, item) {
								if (parseInt(item.id, 10) === parseInt(q.id, 10)) {
									found = item;
								}
							});
							if (found && (found.correct_option || found.demo_answer)) {
								var cOpt = (found.correct_option || found.demo_answer || '').toUpperCase().trim();
								var cExp = found.explanation || found.demo_explanation || '';
								var isC = (chosenOpt.toUpperCase().trim() === cOpt) ? 1 : 0;
								applyImmediateFeedback({
									question_id: q.id,
									selected: chosenOpt,
									is_correct: isC,
									correct_option: cOpt,
									explanation: cExp
								});
								$statusTag.removeClass('is-saving').find('.iaq-save-text').text('Synchronized');
							} else {
								$statusTag.removeClass('is-saving').find('.iaq-save-text').text('Offline');
							}
						},
						error: function () {
							$statusTag.removeClass('is-saving').find('.iaq-save-text').text('Offline');
						}
					});
				}
				return;
				return;
			}

			// Standard Mode (Mock Tests / After Submission Mode)
			var curAns = self.answers[q.id] || { selected: null, isMarked: 0, visited: true };

			// Toggle or set selection.
			curAns.selected = optKey;
			curAns.visited = true;
			self.answers[q.id] = curAns;

			// Update visual option list.
			$('.iaq-option-item').removeClass('is-selected');
			$('.iaq-option-item[data-opt-key="' + optKey + '"]').addClass('is-selected');

			// Trigger Auto-Save.
			self.autoSaveCurrent();

			// Update palette status.
			self.updateQuestionPaletteStatus(self.currentIndex);
			self.updateSummaryCounters();
		},

		/**
		 * Candidate clears option choice.
		 */
		clearSelection: function () {
			var self = this;
			var q = self.questions[self.currentIndex];
			if (!q) return;

			// In immediate feedback mode, locked answers cannot be cleared.
			if (self.isImmediate && self.feedbackData[q.id]) {
				return;
			}

			var curAns = self.answers[q.id] || { selected: null, isMarked: 0, visited: true };
			curAns.selected = null;
			self.answers[q.id] = curAns;

			$('.iaq-option-item').removeClass('is-selected');

			self.autoSaveCurrent();
			self.updateQuestionPaletteStatus(self.currentIndex);
			self.updateSummaryCounters();
		},

		/**
		 * Save & advance to next question.
		 */
		saveAndNext: function () {
			var self = this;
			if (!self.isImmediate) {
				self.autoSaveCurrent();
			}
			if (self.currentIndex < self.questions.length - 1) {
				self.renderQuestion(self.currentIndex + 1);
			} else {
				self.openSubmitModal();
			}
		},

		/**
		 * Mark current question for review and advance.
		 */
		markForReviewAndNext: function () {
			var self = this;
			var q = self.questions[self.currentIndex];
			if (!q) return;

			var curAns = self.answers[q.id] || { selected: null, isMarked: 0, visited: true };
			curAns.isMarked = curAns.isMarked ? 0 : 1;
			curAns.visited = true;
			self.answers[q.id] = curAns;

			self.autoSaveCurrent();
			self.updateQuestionPaletteStatus(self.currentIndex);
			self.updateSummaryCounters();

			if (self.currentIndex < self.questions.length - 1) {
				self.renderQuestion(self.currentIndex + 1);
			} else {
				self.renderQuestion(self.currentIndex);
			}
		},

		/**
		 * Previous question.
		 */
		prevQuestion: function () {
			var self = this;
			if (self.currentIndex > 0) {
				self.renderQuestion(self.currentIndex - 1);
			}
		},

		/**
		 * Direct jump to a specific question via palette button.
		 */
		jumpToQuestion: function (targetIndex) {
			var self = this;
			self.autoSaveCurrent();
			self.renderQuestion(targetIndex);
		},

		/**
		 * Send answer selection live via AJAX heartbeat.
		 */
		autoSaveCurrent: function () {
			var self = this;
			if (!self.attemptId) return;

			var q = self.questions[self.currentIndex];
			if (!q) return;

			var ans = self.answers[q.id] || { selected: null, isMarked: 0 };
			var $statusTag = $('#iaq-live-save-status');

			$statusTag.addClass('is-saving').find('.iaq-save-text').text(
				(window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.saving) ?
				window.iaqQuizData.i18n.saving :
				'Saving...'
			);

			$.ajax({
				url: self.getAjaxUrl(),
				type: 'POST',
				xhrFields: { withCredentials: true },
				data: {
					action: 'iaq_save_answer',
					attempt_id: self.attemptId,
					question_id: q.id,
					selected_option: ans.selected || '',
					is_marked: ans.isMarked,
					time_spent: self.timeSpentSeconds,
					nonce: self.getNonce()
				},
				dataType: 'json',
				success: function (res) {
					$statusTag.removeClass('is-saving').find('.iaq-save-text').text(
						(window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.saved) ?
						window.iaqQuizData.i18n.saved :
						'Synchronized'
					);
				},
				error: function () {
					$statusTag.removeClass('is-saving').find('.iaq-save-text').text('Offline');
				}
			});
		},

		/**
		 * Update palette button status color for a given question index.
		 */
		updateQuestionPaletteStatus: function (index) {
			var self = this;
			var q = self.questions[index];
			if (!q) return;

			var ans = self.answers[q.id] || { selected: null, isMarked: 0, visited: false };
			var $btn = $('#iaq-pal-btn-' + index);

			$btn.removeClass('is-answered is-unanswered is-not-visited is-marked is-ans-marked');

			var hasAnswer = !!(ans.selected && String(ans.selected).trim() !== '');
			var isVisited = !!ans.visited;
			var isMarked = !!(ans.isMarked && ans.isMarked !== 0);

			if (hasAnswer && isMarked) {
				$btn.addClass('is-ans-marked');
			} else if (hasAnswer) {
				$btn.addClass('is-answered');
			} else if (isMarked) {
				$btn.addClass('is-marked');
			} else if (isVisited) {
				$btn.addClass('is-unanswered');
			} else {
				$btn.addClass('is-not-visited');
			}
		},

		/**
		 * Update palette colors for all questions.
		 */
		updateAllPaletteStatuses: function () {
			var self = this;
			$.each(self.questions, function (i) {
				self.updateQuestionPaletteStatus(i);
			});
			self.updateSummaryCounters();
		},

		/**
		 * Calculate and refresh live summary status counts on the palette.
		 * Dynamically partitions all questions so Answered + Not Answered + Not Visited === total questions.
		 */
		updateSummaryCounters: function () {
			var self = this;
			var countAns = 0;
			var countUnans = 0;
			var countNotVisited = 0;
			var countMarked = 0;
			var countAnsMarked = 0;

			$.each(self.questions, function (i, q) {
				var ans = self.answers[q.id] || { selected: null, isMarked: 0, visited: false };
				var hasAnswer = !!(ans.selected && String(ans.selected).trim() !== '');
				var isVisited = !!ans.visited;
				var isMarked = !!(ans.isMarked && ans.isMarked !== 0);

				// Primary status totals: Strictly partition questions
				// Answered + Not Answered + Not Visited === total questions
				if (hasAnswer) {
					countAns++;
				} else if (isVisited) {
					countUnans++;
				} else {
					countNotVisited++;
				}

				// Review categories
				if (isMarked) {
					if (hasAnswer) {
						countAnsMarked++;
					} else {
						countMarked++;
					}
				}
			});

			$('#iaq-count-answered').text(countAns);
			$('#iaq-count-unanswered').text(countUnans);
			$('#iaq-count-not-visited').text(countNotVisited);
			$('#iaq-count-marked').text(countMarked);
			$('#iaq-count-ans-marked').text(countAnsMarked);
		},

		/**
		 * Timer countdown ticker.
		 */
		initTimer: function () {
			var self = this;
			if (self.timerInterval) {
				clearInterval(self.timerInterval);
			}

			if (null === self.remainingSeconds) {
				// Untimed practice set: track elapsed time quietly for Time Taken & AIR tie-breaking.
				$('#iaq-timer-digits').text('Untimed');
				self.timerInterval = setInterval(function () {
					self.timeSpentSeconds++;
				}, 1000);
				return;
			}

			self.updateTimerDisplay();

			self.timerInterval = setInterval(function () {
				self.remainingSeconds--;
				self.timeSpentSeconds++;

				self.updateTimerDisplay();

				// Expiry check
				if (self.remainingSeconds <= 0) {
					clearInterval(self.timerInterval);
					self.remainingSeconds = 0;
					self.updateTimerDisplay();
					self.handleTimeExpired();
				}
			}, 1000);
		},

		/**
		 * Update the digital timer string and visual warning pulses.
		 */
		updateTimerDisplay: function () {
			var self = this;
			if (null === self.remainingSeconds) return;

			var s = Math.max(0, self.remainingSeconds);
			var hours = Math.floor(s / 3600);
			var mins = Math.floor((s % 3600) / 60);
			var secs = s % 60;

			var str = '';
			if (hours > 0) {
				str = (hours < 10 ? '0' : '') + hours + ':' +
					  (mins < 10 ? '0' : '') + mins + ':' +
					  (secs < 10 ? '0' : '') + secs;
			} else {
				str = (mins < 10 ? '0' : '') + mins + ':' +
					  (secs < 10 ? '0' : '') + secs;
			}

			$('#iaq-timer-digits').text(str);

			var $clock = $('#iaq-timer-container');
			if (s <= 60) {
				$clock.removeClass('is-warning').addClass('is-critical');
			} else if (s <= 300) {
				$clock.addClass('is-warning').removeClass('is-critical');
			} else {
				$clock.removeClass('is-warning is-critical');
			}
		},

		/**
		 * Time expiry handler: auto submits test.
		 */
		handleTimeExpired: function () {
			var self = this;
			if (self.isSubmitting) return;

			$('#iaq-submit-modal').hide();
			$('#iaq-timeout-modal').fadeIn(200);

			setTimeout(function () {
				self.submitAttempt('timed_out');
			}, 1500);
		},

		/**
		 * Open the final submission confirmation modal with live tally.
		 */
		openSubmitModal: function () {
			var self = this;
			var total = self.questions.length;
			var answered = 0;
			var notAnswered = 0;
			var notVisited = 0;
			var marked = 0;
			var ansMarked = 0;

			$.each(self.questions, function (i, q) {
				var ans = self.answers[q.id] || { selected: null, isMarked: 0, visited: false };
				var hasAnswer = !!(ans.selected && String(ans.selected).trim() !== '');
				var isVisited = !!ans.visited;
				var isMarked = !!(ans.isMarked && ans.isMarked !== 0);

				if (hasAnswer) {
					answered++;
				} else if (isVisited) {
					notAnswered++;
				} else {
					notVisited++;
				}

				if (isMarked) {
					if (hasAnswer) {
						ansMarked++;
					} else {
						marked++;
					}
				}
			});

			$('#iaq-modal-total-q').text(total);
			$('#iaq-modal-answered-q').text(answered);
			$('#iaq-modal-unanswered-q').text(notAnswered);
			$('#iaq-modal-not-visited-q').text(notVisited);
			$('#iaq-modal-marked-q').text(marked);
			$('#iaq-modal-ans-marked-q').text(ansMarked);

			var unattempted = notAnswered + notVisited;
			if (unattempted > 0) {
				$('#iaq-modal-warning').show();
			} else {
				$('#iaq-modal-warning').hide();
			}

			$('#iaq-submit-modal').fadeIn(200);
		},

		/**
		 * Final submission of examination to server.
		 */
		submitAttempt: function (forcedStatus) {
			var self = this;
			if (self.isSubmitting) return;
			self.isSubmitting = true;

			if (self.timerInterval) {
				clearInterval(self.timerInterval);
			}

			var $btn = $('#iaq-modal-confirm-submit');
			$btn.prop('disabled', true).text(
				(window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.submitting) ?
				window.iaqQuizData.i18n.submitting :
				'Submitting...'
			);

			// Calculate local stats defensively
			var totalQ = self.questions ? self.questions.length : 0;
			var correctCount = self.correctCount || 0;
			var incorrectCount = self.incorrectCount || 0;
			if (self.isMistakesDrill && self.questions && self.questions.length > 0) {
				correctCount = 0;
				incorrectCount = 0;
				$.each(self.questions, function (_, dq) {
					var fb = self.feedbackData[dq.id];
					var ans = self.answers[dq.id];
					if (fb) {
						if (fb.is_correct) correctCount++; else incorrectCount++;
					} else if (ans && ans.selected && dq.correct_option) {
						if (String(ans.selected).toUpperCase() === String(dq.correct_option).toUpperCase()) correctCount++; else incorrectCount++;
					}
				});
			}
			var attempted = correctCount + incorrectCount;
			var unattempted = Math.max(0, totalQ - attempted);
			var acc = attempted > 0 ? ((correctCount / attempted) * 100).toFixed(1) : 0;

			if (self.isMistakesDrill) {
				self.isSubmitting = false;
				self.resetSubmitButton();
				$('#iaq-submit-modal').hide();
				$('#iaq-timeout-modal').hide();
				self.reviewQuestions = self.buildLocalReviewQuestions();
				self.renderScorecard({
					score: correctCount,
					total_marks: totalQ,
					percentage: totalQ > 0 ? ((correctCount / totalQ) * 100).toFixed(1) : 0,
					attempted: attempted,
					total_questions: totalQ,
					correct_answers: correctCount,
					incorrect_answers: incorrectCount,
					unattempted_questions: unattempted,
					time_spent_seconds: self.timeSpentSeconds,
					passed: (totalQ > 0 && ((correctCount / totalQ) * 100) >= 40)
				});
				return;
			}

			$.ajax({
				url: self.getAjaxUrl(),
				type: 'POST',
				xhrFields: { withCredentials: true },
				data: {
					action: 'iaq_submit_quiz_attempt',
					attempt_id: self.attemptId,
					quiz_id: self.quizId,
					time_spent: self.timeSpentSeconds,
					answers: JSON.stringify(self.answers),
					correct_count: correctCount,
					incorrect_count: incorrectCount,
					unattempted: unattempted,
					nonce: self.getNonce()
				},
				dataType: 'json',
				success: function (res) {
					self.isSubmitting = false;
					self.resetSubmitButton();
					$('#iaq-submit-modal').hide();
					$('#iaq-timeout-modal').hide();

					if (res && res.success && res.data) {
						if (res.data.attempt_id) {
							self.attemptId = res.data.attempt_id;
						}
						if (res.data.questions && res.data.questions.length > 0) {
							self.reviewQuestions = res.data.questions;
						}
						// If server returned valid scorecard metrics or if practice/instant mode
						self.renderScorecard(res.data);
					} else {
						// Fallback to local scorecard using full quiz marks & local metadata
						var fallbackTotalMarks = 0;
						$.each(self.questions || [], function (_, fq) {
							fallbackTotalMarks += (fq.marks && parseFloat(fq.marks) > 0) ? parseFloat(fq.marks) : 1.0;
						});
						if (fallbackTotalMarks <= 0) fallbackTotalMarks = totalQ;
						var fallbackPct = fallbackTotalMarks > 0 ? ((correctCount / fallbackTotalMarks) * 100).toFixed(1) : 0;
						self.renderScorecard({
							quiz_title: $('#iaq-examination-portal').data('quiz-title') || $('#iaq-exam-heading').text() || '',
							exam_category: $('#iaq-examination-portal').data('exam-category') || $('.iaq-topbar-badge').first().text() || 'Examination',
							score: correctCount,
							total_marks: fallbackTotalMarks,
							percentage: fallbackPct,
							attempted: attempted,
							total_questions: totalQ,
							correct_answers: correctCount,
							incorrect_answers: incorrectCount,
							unattempted_questions: unattempted,
							time_spent_seconds: self.timeSpentSeconds,
							rank: self.isMistakesDrill ? null : 1,
							cohort_count: 1,
							passed: (fallbackPct >= 40)
						});
					}
				},
				error: function (xhr) {
					self.isSubmitting = false;
					self.resetSubmitButton();
					$('#iaq-submit-modal').hide();
					$('#iaq-timeout-modal').hide();
					// Resilient fallback for immediate / practice or network hiccup: ALWAYS render scorecard accurately
					var fallbackTotalMarksErr = 0;
					$.each(self.questions || [], function (_, fq) {
						fallbackTotalMarksErr += (fq.marks && parseFloat(fq.marks) > 0) ? parseFloat(fq.marks) : 1.0;
					});
					if (fallbackTotalMarksErr <= 0) fallbackTotalMarksErr = totalQ;
					var fallbackPctErr = fallbackTotalMarksErr > 0 ? ((correctCount / fallbackTotalMarksErr) * 100).toFixed(1) : 0;
					self.renderScorecard({
						quiz_title: $('#iaq-examination-portal').data('quiz-title') || $('#iaq-exam-heading').text() || '',
						exam_category: $('#iaq-examination-portal').data('exam-category') || $('.iaq-topbar-badge').first().text() || 'Examination',
						score: correctCount,
						total_marks: fallbackTotalMarksErr,
						percentage: fallbackPctErr,
						attempted: attempted,
						total_questions: totalQ,
						correct_answers: correctCount,
						incorrect_answers: incorrectCount,
						unattempted_questions: unattempted,
						time_spent_seconds: self.timeSpentSeconds,
						rank: self.isMistakesDrill ? null : 1,
						cohort_count: 1,
						passed: (fallbackPctErr >= 40)
					});
				}
			});
		},

		/**
		 * Display scorecard upon test completion.
		 */
		renderScorecard: function (sc) {
			var self = this;
			if (!sc) sc = {};
			self.lastScorecard = sc;

			$('#iaq-examination-portal').slideUp(200);
			var $res = $('#iaq-results-portal');

			var $examPortal = $('#iaq-examination-portal');
			var fallbackCategory = $examPortal.data('exam-category') || $('.iaq-topbar-badge').first().text() || 'Examination';
			var fallbackTitle = $examPortal.data('quiz-title') || $('#iaq-exam-heading').first().text() || '';
			var rawCat = sc.exam_category || (window.iaqQuizData && window.iaqQuizData.category) || fallbackCategory;
			var rawSubj = sc.subject_name || '';
			var catDisplay = (rawSubj && rawCat && rawSubj.toLowerCase() !== rawCat.toLowerCase()) ? (rawSubj + ' • ' + rawCat) : (rawSubj || rawCat);
			$('#iaq-res-category').text(catDisplay);
			$('#iaq-res-title').text(sc.quiz_title || (window.iaqQuizData && window.iaqQuizData.title) || fallbackTitle);

			var totalQ = (sc.total_questions != null) ? parseInt(sc.total_questions, 10) : (self.questions ? self.questions.length : 0);
			var correctCount = (sc.correct_answers != null) ? parseInt(sc.correct_answers, 10) :
				((sc.correct_count != null) ? parseInt(sc.correct_count, 10) :
				((sc.correct != null) ? parseInt(sc.correct, 10) : (self.correctCount || 0)));
			var incorrectCount = (sc.incorrect_answers != null) ? parseInt(sc.incorrect_answers, 10) :
				((sc.incorrect_count != null) ? parseInt(sc.incorrect_count, 10) :
				((sc.incorrect != null) ? parseInt(sc.incorrect, 10) : (self.incorrectCount || 0)));
			var unattempted = (sc.unattempted_questions != null) ? parseInt(sc.unattempted_questions, 10) :
				((sc.unattempted != null) ? parseInt(sc.unattempted, 10) :
				Math.max(0, totalQ - (correctCount + incorrectCount)));
			var attemptedCount = correctCount + incorrectCount;

			var score = (sc.score != null) ? sc.score : correctCount;
			var totalMarks = (sc.total_marks != null) ? sc.total_marks : totalQ;
			var percent = (sc.percentage != null) ? sc.percentage : (totalMarks > 0 ? ((score / totalMarks) * 100).toFixed(1) : 0);
			var percentNum = isNaN(parseFloat(percent)) ? 0 : parseFloat(percent);
			var percentClean = percentNum.toFixed(1);
			var attemptedAcc = (sc.attempted_accuracy != null)
				? (parseFloat(sc.attempted_accuracy) || 0).toFixed(1)
				: (attemptedCount > 0 ? ((correctCount / attemptedCount) * 100).toFixed(1) : '0.0');

			var timeFormatted = sc.time_spent_formatted;
			if (!timeFormatted || timeFormatted === '--') {
				var secs = (sc.time_spent_seconds != null) ? sc.time_spent_seconds : (self.timeSpentSeconds || 0);
				if (secs > 0) {
					var m = Math.floor(secs / 60);
					var s = secs % 60;
					timeFormatted = (m < 10 ? '0' : '') + m + 'm ' + (s < 10 ? '0' : '') + s + 's';
				} else {
					timeFormatted = '--';
				}
			}

			var isPassed = (sc.passed != null) ? !!sc.passed : (percent >= (sc.pass_percentage || 40));

			if (!self.isMistakesDrill && self.quizId) {
				try {
					if (window.sessionStorage) {
						window.sessionStorage.setItem('iaq_needs_list_refresh', '1');
					}
					if (window.localStorage) {
						var revList = (self.reviewQuestions && self.reviewQuestions.length > 0) ? self.reviewQuestions : self.buildLocalReviewQuestions();
						var savedAttId = (sc.attempt_id && parseInt(sc.attempt_id, 10) < 9999000) ? parseInt(sc.attempt_id, 10) : 0;
						var payloadObj = {
							attempt_id: savedAttId,
							score: score,
							total_marks: totalMarks,
							percentage: percent,
							passed: isPassed,
							scorecard: $.extend({}, sc, {
								score: score,
								total_marks: totalMarks,
								percentage: percent,
								passed: isPassed,
								correct_answers: correctCount,
								incorrect_answers: incorrectCount,
								unattempted_questions: unattempted,
								total_questions: totalQ,
								time_spent_formatted: timeFormatted
							}),
							reviewQuestions: revList,
							completedAt: Date.now()
						};
						var storeKey = self.getCompletionStorageKey(self.quizId);
						try {
							window.localStorage.setItem(storeKey, JSON.stringify(payloadObj));
						} catch (quotaErr) {
							delete payloadObj.reviewQuestions;
							window.localStorage.setItem(storeKey, JSON.stringify(payloadObj));
						}
					}
				} catch (e) {}
			}
			var $verdict = $('#iaq-res-verdict');
			if (isPassed) {
				$verdict.removeClass('iaq-verdict-failed').addClass('iaq-verdict-passed').html(
					'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="8.5 12.5 11 15 16 9.5"/></svg>' +
					'<span>PASSED</span>'
				);
			} else {
				$verdict.removeClass('iaq-verdict-passed').addClass('iaq-verdict-failed').html(
					'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>' +
					'<span>NEEDS IMPROVEMENT</span>'
				);
			}

			$('#iaq-res-score').text(score);
			$('#iaq-res-total-marks').text(totalMarks);
			$('#iaq-res-score-sub').text((sc.negative_deductions && parseFloat(sc.negative_deductions) > 0) ? ('Negative: -' + sc.negative_deductions) : 'Marks obtained');
			$('#iaq-res-percent').text(percentClean);
			$('#iaq-res-attempted-acc').text(attemptedAcc);
			$('#iaq-res-attempted-detail').text(correctCount + ' / ' + attemptedCount + ' attempted');
			$('#iaq-res-correct').text(correctCount);
			$('#iaq-res-total-q').text(totalQ);
			$('#iaq-res-time').text(timeFormatted);

			var showMetaStrip = false;
			if (sc.rank != null) {
				$('#iaq-res-air-rank').text(sc.rank);
				$('#iaq-res-air-cohort').text(sc.cohort_count || 1);
				$('#iaq-res-air-badge').text('AIR #' + sc.rank);
				$('#iaq-res-air-tile').show();
				showMetaStrip = true;
			} else {
				$('#iaq-res-air-tile').hide();
			}
			if (sc.percentile != null) {
				$('#iaq-res-percentile-chip').text(sc.percentile + 'th Percentile').show();
				showMetaStrip = true;
			} else {
				$('#iaq-res-percentile-chip').hide();
			}
			$('#iaq-res-meta-strip').toggle(showMetaStrip);

			var corrRatio = totalQ > 0 ? ((correctCount / totalQ) * 100).toFixed(1) : '0.0';
			var incorrRatio = totalQ > 0 ? ((incorrectCount / totalQ) * 100).toFixed(1) : '0.0';
			var unattRatio = totalQ > 0 ? ((unattempted / totalQ) * 100).toFixed(1) : '0.0';

			$('#iaq-bd-correct').text(correctCount);
			$('#iaq-bd-incorrect').text(incorrectCount);
			$('#iaq-bd-unattempted').text(unattempted);
			$('#iaq-bd-bar-correct').css('width', corrRatio + '%');
			$('#iaq-bd-bar-incorrect').css('width', incorrRatio + '%');
			$('#iaq-bd-bar-unattempted').css('width', unattRatio + '%');
			$('#iaq-bd-pct-correct').text(corrRatio + '%');
			$('#iaq-bd-pct-incorrect').text(incorrRatio + '%');
			$('#iaq-bd-pct-unattempted').text(unattRatio + '%');

			var isPracticeMode = (sc.quiz_type === 'practice') || (window.iaqQuizData && window.iaqQuizData.mode === 'practice');
			$('#iaq-res-retake-label').text(isPracticeMode ? 'Retake Practice Set' : 'Retake Test');

			var mistakes = (parseInt(incorrectCount, 10) || 0) + (parseInt(unattempted, 10) || 0);
			if (mistakes > 0) {
				$('#iaq-res-mistakes-count').text(mistakes);
				$('#iaq-res-retake-mistakes-btn').show();
			} else {
				$('#iaq-res-retake-mistakes-btn').hide();
			}

			// Generate WhatsApp & Telegram viral share URLs
			var shareQuizTitle = sc.quiz_title || (window.iaqQuizData && window.iaqQuizData.title) || 'Agricultural Examination';
			var shareTargetUrl = window.location.href.split('#')[0];
			var shareMsg = 'IndianAgriExam.com Result\n' +
				'Test: ' + shareQuizTitle + '\n';
			if (sc.rank != null) {
				shareMsg += 'All India Rank: AIR #' + sc.rank + (sc.cohort_count ? ' / ' + sc.cohort_count : '') + '\n';
			}
			shareMsg += 'Score: ' + score + ' / ' + totalMarks + ' (' + percentClean + '%)\n' +
				'Attempted Accuracy: ' + attemptedAcc + '% (' + correctCount + ' / ' + attemptedCount + ' Correct)\n';
			if (sc.percentile != null) {
				shareMsg += 'Percentile: ' + sc.percentile + 'th %ile\n';
			}
			shareMsg += '\nTest your preparation here:\n' + shareTargetUrl;

			$('#iaq-res-share-whatsapp').attr('href', 'https://api.whatsapp.com/send?text=' + encodeURIComponent(shareMsg));
			$('#iaq-res-share-telegram').attr('href', 'https://t.me/share/url?url=' + encodeURIComponent(shareTargetUrl) + '&text=' + encodeURIComponent(shareMsg));

			if (sc.questions && sc.questions.length > 0) {
				self.reviewQuestions = sc.questions;
			}

			// Render Subject-Wise Mastery Analytics.
			var $subTable = $('#iaq-subject-tbody');
			$subTable.empty();

			if (sc.subject_breakdown && sc.subject_breakdown.length > 0) {
				$('#iaq-subject-analytics-section').show();
				$.each(sc.subject_breakdown, function (idx, sb) {
					var masteryClass = 'is-mastery-weak';
					if (sb.mastery_level === 'strong') {
						masteryClass = 'is-mastery-strong';
					} else if (sb.mastery_level === 'moderate') {
						masteryClass = 'is-mastery-moderate';
					}

					var $tr = $('<tr></tr>');
					$tr.append($('<td><strong>' + sb.subject_name + '</strong></td>'));
					$tr.append($('<td>' + sb.total_questions + '</td>'));
					$tr.append($('<td>' + sb.attempted + '</td>'));
					$tr.append($('<td><span class="iaq-score-pos">' + sb.correct + '</span></td>'));
					$tr.append($('<td><strong>' + sb.score + '</strong></td>'));
					$tr.append($('<td>' + sb.accuracy_percent + '%</td>'));
					$tr.append($('<td><span class="iaq-mastery-badge ' + masteryClass + '">' + sb.mastery_label + '</span></td>'));
					$subTable.append($tr);
				});
			} else {
				$('#iaq-subject-analytics-section').hide();
			}

			// Render All India Rank List (AIR Leaderboard).
			var $airSection = $('#iaq-air-leaderboard-section');
			var $airTbody = $('#iaq-air-tbody');
			$airTbody.empty();

			var lb = sc.leaderboard;
			if (lb && lb.entries && lb.entries.length > 0) {
				if (lb.total) {
					$('#iaq-air-subtitle').text('Live ranking among ' + lb.total + ' verified candidate attempts across India');
				}
				var foundUser = false;
				$.each(lb.entries, function (idx, entry) {
					if (entry.is_current_user) {
						foundUser = true;
					}
					var rankNum = parseInt(entry.rank, 10);
					var rankBadgeHtml = '';
					if (rankNum === 1) {
						rankBadgeHtml = '<span class="iaq-air-badge is-rank-1">AIR 1</span>';
					} else if (rankNum === 2) {
						rankBadgeHtml = '<span class="iaq-air-badge is-rank-2">AIR 2</span>';
					} else if (rankNum === 3) {
						rankBadgeHtml = '<span class="iaq-air-badge is-rank-3">AIR 3</span>';
					} else {
						rankBadgeHtml = '<span class="iaq-air-badge is-rank-other">#' + rankNum + '</span>';
					}

					var userPill = entry.is_current_user ? ' <span class="iaq-pill iaq-pill-self" style="background:#117E3A; color:#fff; font-size:10.5px; padding:2px 7px; border-radius:10px; margin-left:6px;">You</span>' : '';
					var badgeTxt = (rankNum <= 3) ? '<span style="font-size:11.5px;font-weight:700;color:#0f172a;background:#f1f5f9;border:1px solid #cbd5e1;padding:2px 8px;border-radius:4px;">Top Ranker</span>' :
						(entry.percentage >= 75 ? '<span style="font-size:11.5px;font-weight:700;color:#117E3A;background:#f0fdf4;border:1px solid #bbf7d0;padding:2px 8px;border-radius:4px;">Distinction</span>' :
						'<span style="font-size:11.5px;font-weight:600;color:#475569;background:#f8fafc;border:1px solid #e2e8f0;padding:2px 8px;border-radius:4px;">Qualified</span>');

					var rowClass = entry.is_current_user ? ' class="iaq-air-row-self"' : '';
					var $tr = $('<tr' + rowClass + '>' +
						'<td style="text-align:center;">' + rankBadgeHtml + '</td>' +
						'<td><strong>' + cleanContentText(entry.display_name) + '</strong>' + userPill + '</td>' +
						'<td style="text-align:center;"><strong class="iaq-score-pos">' + (parseFloat(entry.score) || 0).toFixed(2) + '</strong></td>' +
						'<td style="text-align:center;">' + (parseFloat(entry.percentage) || 0).toFixed(1) + '%</td>' +
						'<td style="text-align:center;color:#64748b;font-size:13px;">' + (entry.time_spent_formatted || '--') + '</td>' +
						'<td style="text-align:center;">' + badgeTxt + '</td>' +
					'</tr>');
					$airTbody.append($tr);
				});

				if (!foundUser && lb.current_user_rank) {
					var cur = lb.current_user_rank;
					$airTbody.append('<tr class="iaq-air-row-divider"><td colspan="6" style="text-align:center;color:#94a3b8;font-weight:bold;padding:4px 0;background:#f8fafc;">•••</td></tr>');
					$airTbody.append('<tr class="iaq-air-row-self" style="background:#f0fdf4;">' +
						'<td style="text-align:center;"><span class="iaq-air-badge is-rank-other" style="background:#117E3A;color:#fff;border-color:#117E3A;">#' + cur.rank + '</span></td>' +
						'<td><strong>' + cleanContentText(cur.display_name) + '</strong> <span class="iaq-pill iaq-pill-self" style="background:#117E3A;color:#fff;font-size:10.5px;padding:2px 7px;border-radius:10px;margin-left:6px;">You</span></td>' +
						'<td style="text-align:center;"><strong class="iaq-score-pos">' + (parseFloat(cur.score) || 0).toFixed(2) + '</strong></td>' +
						'<td style="text-align:center;">' + (parseFloat(cur.percentage) || 0).toFixed(1) + '%</td>' +
						'<td style="text-align:center;color:#64748b;font-size:13px;">' + (cur.time_spent_formatted || '--') + '</td>' +
						'<td style="text-align:center;"><span style="font-size:11.5px;font-weight:700;color:#117E3A;background:#f0fdf4;border:1px solid #bbf7d0;padding:2px 8px;border-radius:4px;">Your AIR Standing</span></td>' +
					'</tr>');
				}
				$airSection.show();
			} else {
				$airSection.hide();
			}

			$res.fadeIn(300);

			$('html, body').animate({
				scrollTop: $res.offset().top - 20
			}, 300);
		},

		/**
		 * Build question-by-question review items locally from in-memory test state.
		 */
		buildLocalReviewQuestions: function () {
			var self = this;
			var review = [];
			if (!self.questions || 0 === self.questions.length) {
				return review;
			}

			$.each(self.questions, function (i, q) {
				var ans = self.answers[q.id] || {};
				var fb = self.feedbackData[q.id] || {};
				var selOpt = ans.selected || fb.selected || q.selected_option || q.selected || null;
				if (selOpt) selOpt = String(selOpt).trim().toUpperCase();

				var corOpt = q.correct_option || fb.correct_option || '';
				if (corOpt) corOpt = String(corOpt).trim().toUpperCase();

				var isCor = null;
				if (selOpt && corOpt) {
					isCor = (selOpt === corOpt) ? 1 : 0;
				} else if (fb.is_correct != null) {
					isCor = fb.is_correct ? 1 : 0;
				}

				var posMarks = q.marks ? parseFloat(q.marks) : 1.0;
				var negMarks = q.negative_marks ? parseFloat(q.negative_marks) : 0.25;
				var marksAwarded = 0.00;
				if (isCor === 1) {
					marksAwarded = posMarks;
				} else if (isCor === 0) {
					marksAwarded = -1 * Math.abs(negMarks);
				}

				var opts = [];
				if (q.options && Array.isArray(q.options) && q.options.length > 0) {
					opts = q.options;
				} else {
					opts = [
						{ key: 'A', text: q.option_a || '', text_hi: q.option_a_hi || '' },
						{ key: 'B', text: q.option_b || '', text_hi: q.option_b_hi || '' },
						{ key: 'C', text: q.option_c || '', text_hi: q.option_c_hi || '' },
						{ key: 'D', text: q.option_d || '', text_hi: q.option_d_hi || '' }
					];
				}

				review.push({
					index: i + 1,
					id: q.id,
					question_text: q.question_text || '',
					question_text_hi: q.question_text_hi || '',
					subject_name: q.subject_name || '',
					topic_name: q.topic_name || '',
					marks_awarded: marksAwarded >= 0 ? '+' + marksAwarded.toFixed(2) : marksAwarded.toFixed(2),
					selected_option: selOpt,
					correct_option: corOpt,
					explanation: q.explanation || fb.explanation || '',
					is_correct: isCor,
					options: opts,
					option_a: q.option_a || (opts[0] ? opts[0].text : ''),
					option_b: q.option_b || (opts[1] ? opts[1].text : ''),
					option_c: q.option_c || (opts[2] ? opts[2].text : ''),
					option_d: q.option_d || (opts[3] ? opts[3].text : '')
				});
			});

			return review;
		},

		/**
		 * Display detailed question solutions portal.
		 */
		displaySolutionsPortal: function (initialFilter) {
			var self = this;
			var filter = initialFilter || 'all';
			if (!self.reviewQuestions || 0 === self.reviewQuestions.length) {
				self.reviewQuestions = self.buildLocalReviewQuestions();
			}

			var quizTitle = (self.lastScorecard && self.lastScorecard.quiz_title) ?
				self.lastScorecard.quiz_title :
				((window.iaqQuizData && window.iaqQuizData.title) ? window.iaqQuizData.title : '');
			$('#iaq-sol-quiz-title').text(quizTitle);

			var total = self.reviewQuestions.length;
			var correct = 0;
			var incorrect = 0;
			var unattempted = 0;

			$.each(self.reviewQuestions, function (i, rq) {
				if (rq.is_correct === 1) {
					correct++;
				} else if (rq.is_correct === 0) {
					incorrect++;
				} else {
					unattempted++;
				}
			});

			$('#iaq-tab-count-all').text(total);
			$('#iaq-tab-count-correct').text(correct);
			$('#iaq-tab-count-incorrect').text(incorrect);
			$('#iaq-tab-count-unattempted').text(unattempted);

			$('.iaq-filter-tab').removeClass('is-active');
			$('.iaq-filter-tab[data-filter="' + filter + '"]').addClass('is-active');

			self.renderSolutionsList(filter);

			$('#iaq-results-portal').slideUp(200);
			$('#iaq-solutions-portal').fadeIn(300);

			$('html, body').animate({
				scrollTop: $('#iaq-solutions-portal').offset().top - 20
			}, 300);
		},

		/**
		 * Fetch and display question-by-question solutions and explanations.
		 */
		loadSolutionsReview: function (initialFilter) {
			var self = this;
			var filter = initialFilter || 'all';
			var $btn = $('#iaq-res-review-btn');

			// If we already have review questions, display immediately without network latency
			if (self.reviewQuestions && self.reviewQuestions.length > 0) {
				self.displaySolutionsPortal(filter);
				return;
			}

			// If valid database attempt (< 9999000), fetch official server review
			if (self.attemptId && self.attemptId < 9999000) {
				$btn.prop('disabled', true);
				$.ajax({
					url: self.getAjaxUrl(),
					type: 'POST',
					xhrFields: { withCredentials: true },
					data: {
						action: 'iaq_get_attempt_review',
						attempt_id: self.attemptId,
						nonce: self.getNonce()
					},
					dataType: 'json',
					success: function (res) {
						$btn.prop('disabled', false);
						if (res && res.success && res.data && res.data.questions && res.data.questions.length > 0) {
							self.reviewQuestions = res.data.questions;
							if (res.data.bookmarked_ids && Array.isArray(res.data.bookmarked_ids)) {
								self.bookmarkedQuestionIds = res.data.bookmarked_ids;
							}
							if (res.data.scorecard && res.data.scorecard.quiz_title) {
								if (!self.lastScorecard) self.lastScorecard = {};
								self.lastScorecard.quiz_title = res.data.scorecard.quiz_title;
							}
							self.displaySolutionsPortal(filter);
						} else {
							// Resilient fallback to local evaluation
							self.reviewQuestions = self.buildLocalReviewQuestions();
							self.displaySolutionsPortal(filter);
						}
					},
					error: function () {
						$btn.prop('disabled', false);
						// Resilient fallback to local evaluation
						self.reviewQuestions = self.buildLocalReviewQuestions();
						self.displaySolutionsPortal(filter);
					}
				});
				return;
			}

			// In-memory or immediate practice set: build locally and show immediately
			self.reviewQuestions = self.buildLocalReviewQuestions();
			self.displaySolutionsPortal(filter);
		},

		/**
		 * Render the filtered solutions list.
		 */
		renderSolutionsList: function (filter) {
			var self = this;
			var $list = $('#iaq-solutions-list');
			$list.empty();

			if (!self.reviewQuestions || 0 === self.reviewQuestions.length) {
				$list.html('<div class="iaq-notice-box iaq-notice-info">No review questions available for this examination.</div>');
				return;
			}

			var frag = document.createDocumentFragment();
			$.each(self.reviewQuestions, function (i, q) {
				var status = 'unattempted';
				if (q.is_correct === 1) {
					status = 'correct';
				} else if (q.is_correct === 0) {
					status = 'incorrect';
				}

				if (filter !== 'all' && filter !== status) {
					return;
				}

				var $card = $('<div class="iaq-solution-card is-status-' + status + '"></div>');

				// Header
				var $head = $('<div class="iaq-sol-card-header"></div>');
				var $badges = $('<div class="iaq-sol-badges"></div>');
				$badges.append($('<span class="iaq-sol-qnum">Question ' + q.index + '</span>'));
				if (q.subject_name) {
					$badges.append($('<span class="iaq-pill iaq-pill-category">' + q.subject_name + '</span>'));
				}

				var $statusBadge = $('<span class="iaq-sol-status-badge is-' + status + '"></span>');
				var marksTxt = q.marks_awarded != null ? q.marks_awarded : '0.00';
				if (typeof marksTxt === 'number') {
					marksTxt = (marksTxt >= 0 ? '+' : '') + marksTxt.toFixed(2);
				}
				if (status === 'correct') {
					$statusBadge.html(IAQ_ICONS.check + ' Correct (' + marksTxt + ')');
				} else if (status === 'incorrect') {
					$statusBadge.html(IAQ_ICONS.cross + ' Incorrect (' + marksTxt + ')');
				} else {
					$statusBadge.html(IAQ_ICONS.minus + ' Not Attempted (0.00)');
				}

				var $headRight = $('<div class="iaq-sol-header-right" style="display:flex;align-items:center;gap:8px;"></div>');
				var qid = parseInt(q.id || q.question_id, 10);
				var isBookmarked = false;
				if (self.bookmarkedQuestionIds && Array.isArray(self.bookmarkedQuestionIds)) {
					isBookmarked = (self.bookmarkedQuestionIds.indexOf(qid) !== -1);
				} else if (window.iaqQuizData && window.iaqQuizData.bookmarkedIds && Array.isArray(window.iaqQuizData.bookmarkedIds)) {
					isBookmarked = (window.iaqQuizData.bookmarkedIds.indexOf(qid) !== -1);
				}

				if (qid > 0) {
					var bmTitle = isBookmarked ? 'Bookmarked - Click to remove' : 'Bookmark this question for revision';
					var bmText = isBookmarked ? 'Bookmarked' : 'Bookmark';
					var bmFill = isBookmarked ? '#f59e0b' : 'none';
					var $bmBtn = $('<button type="button" class="iaq-sol-bookmark-btn' + (isBookmarked ? ' is-bookmarked' : '') + '" data-question-id="' + qid + '" title="' + bmTitle + '"></button>');
					$bmBtn.html('<svg class="iaq-bm-icon" width="13" height="13" viewBox="0 0 24 24" fill="' + bmFill + '" stroke="currentColor" stroke-width="2"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg> <span class="iaq-bm-text">' + bmText + '</span>');
					$headRight.append($bmBtn);
				}

				$headRight.append($statusBadge);
				$head.append($badges).append($headRight);
				$card.append($head);

				// Question text (English and Hindi)
				var qHtml = cleanContentText(q.question_text);
				if (q.question_text_hi && q.question_text_hi !== q.question_text) {
					qHtml += '<div class="iaq-qtext-hi" style="margin-top:6px;color:#334155;font-weight:500;">' + cleanContentText(q.question_text_hi) + '</div>';
				}
				var $qText = $('<div class="iaq-sol-qtext"></div>').html(qHtml);
				$card.append($qText);

				// 4 Options Grid
				var $opts = $('<div class="iaq-sol-options-grid"></div>');
				var optList = [];
				if (q.options && Array.isArray(q.options) && q.options.length > 0) {
					optList = q.options;
				} else {
					optList = [
						{ key: 'A', text: cleanContentText(q.option_a), text_hi: cleanContentText(q.option_a_hi) },
						{ key: 'B', text: cleanContentText(q.option_b), text_hi: cleanContentText(q.option_b_hi) },
						{ key: 'C', text: cleanContentText(q.option_c), text_hi: cleanContentText(q.option_c_hi) },
						{ key: 'D', text: cleanContentText(q.option_d), text_hi: cleanContentText(q.option_d_hi) }
					];
				}

				var corKey = q.correct_option ? String(q.correct_option).trim().toUpperCase() : '';
				var selKey = q.selected_option ? String(q.selected_option).trim().toUpperCase() : '';

				$.each(optList, function (oi, opt) {
					var optKey = String(opt.key).trim().toUpperCase();
					var isCorrectKey = (optKey === corKey);
					var isSelectedKey = (optKey === selKey);

					var $optDiv = $('<div class="iaq-sol-option-item"></div>');
					if (isCorrectKey) {
						$optDiv.addClass('is-correct-answer');
					}
					if (isSelectedKey && !isCorrectKey) {
						$optDiv.addClass('is-user-wrong');
					}

					var $keyBadge = $('<span class="iaq-sol-opt-key">' + optKey + '</span>');
					var optTxt = cleanContentText(opt.text);
					if (opt.text_hi && opt.text_hi !== opt.text) {
						optTxt += ' <span class="iaq-opt-hi" style="color:#64748b;font-weight:normal;">(' + cleanContentText(opt.text_hi) + ')</span>';
					}
					var $label = $('<span class="iaq-sol-opt-label"></span>').html(optTxt);
					var $tag = $('<span class="iaq-sol-opt-tag"></span>');

					if (isCorrectKey && isSelectedKey) {
						$tag.text('✓ Your Correct Choice');
					} else if (isCorrectKey) {
						$tag.text('✓ Correct Answer');
					} else if (isSelectedKey) {
						$tag.text('✗ Your Choice');
					}

					$optDiv.append($keyBadge).append($label);
					if ($tag.text()) {
						$optDiv.append($tag);
					}
					$opts.append($optDiv);
				});
				$card.append($opts);

				// Detailed Explanation Box
				var solExpl = cleanExplanationText(q.explanation);
				if (solExpl && $.trim(solExpl).length > 0) {
					var $expl = $('<div class="iaq-sol-explanation-box"></div>');
					$expl.append($('<h4 class="iaq-sol-expl-title">' + IAQ_ICONS.lightbulb + ' Detailed Scientific Explanation &amp; Reference:</h4>'));
					$expl.append($('<div class="iaq-sol-expl-content"></div>').html(solExpl));
					$card.append($expl);
				}

				frag.appendChild($card[0]);
			});
			$list[0].appendChild(frag);
		},

		/**
		 * Start a fast in-memory mistakes drill containing only incorrect and unattempted questions.
		 */
		startMistakesDrill: function () {
			var self = this;
			if (!self.reviewQuestions || 0 === self.reviewQuestions.length) {
				self.reviewQuestions = self.buildLocalReviewQuestions();
			}

			var mistakeMap = {};
			var mistakeCount = 0;
			$.each(self.reviewQuestions, function (i, rq) {
				if (rq.is_correct !== 1) {
					mistakeMap[rq.id] = true;
					mistakeCount++;
				}
			});

			if (0 === mistakeCount) {
				alert('No incorrect or unattempted questions to re-attempt! Perfect score.');
				return;
			}

			// Filter existing questions to only mistake questions
			var filteredQuestions = [];
			var pIdx = 1;
			if (self.questions && self.questions.length > 0) {
				$.each(self.questions, function (i, q) {
					if (mistakeMap[q.id]) {
						var cloneQ = $.extend({}, q);
						cloneQ.index = pIdx++;
						cloneQ.selected = null;
						cloneQ.is_marked = 0;
						filteredQuestions.push(cloneQ);
					}
				});
			}

			// Fallback reconstruction from review questions
			if (0 === filteredQuestions.length && self.reviewQuestions && self.reviewQuestions.length > 0) {
				var pIdx2 = 1;
				$.each(self.reviewQuestions, function (i, rq) {
					if (mistakeMap[rq.id]) {
						filteredQuestions.push({
							index: pIdx2++,
							id: rq.id,
							question_text: rq.question_text || '',
							question_text_hi: rq.question_text_hi || '',
							subject_name: rq.subject_name || '',
							topic_name: rq.topic_name || '',
							marks: 1.0,
							negative_marks: 0.25,
							option_a: rq.option_a || '',
							option_b: rq.option_b || '',
							option_c: rq.option_c || '',
							option_d: rq.option_d || '',
							options: rq.options || [],
							selected: null,
							is_marked: 0
						});
					}
				});
			}

			if (0 === filteredQuestions.length) {
				window.location.reload();
				return;
			}

			// Reinitialize examination state with mistake questions
			self.questions = filteredQuestions;
			self.totalQuestions = filteredQuestions.length;
			self.answers = {};
			self.feedbackData = {};
			$.each(filteredQuestions, function (i, fq) {
				self.answers[fq.id] = {
					selected: null,
					isMarked: 0,
					visited: (i === 0)
				};
			});
			self.currentIndex = 0;
			self.currentStreak = 0;
			self.highestStreak = 0;
			self.correctCount = 0;
			self.incorrectCount = 0;
			self.timeSpentSeconds = 0;
			self.isSubmitting = false;
			self.isMistakesDrill = true;
			self.resetSubmitButton();
			self.reviewQuestions = [];
			self.attemptId = 9999000 + (self.quizId || 1);

			// Update question palette and header badges
			$('#iaq-total-questions').text(self.totalQuestions);
			var subjectLabel = 'Targeted Mistakes Practice (' + self.totalQuestions + ' Questions)';
			$('#iaq-active-subject-name').text(subjectLabel);

			// Hide results/solutions, show examination CBT workspace
			$('#iaq-results-portal').hide();
			$('#iaq-solutions-portal').hide();
			$('#iaq-examination-portal').toggleClass('is-practice-mode', self.isImmediate).fadeIn(300);

			self.buildPaletteGrid();
			self.renderQuestion(0);
			self.updateSummaryCounters();
			if (self.isImmediate && typeof self.updatePracticeDashboard === 'function') {
				self.updatePracticeDashboard();
			}
			self.initTimer();

			$('html, body').animate({
				scrollTop: $('#iaq-examination-portal').offset().top - 20
			}, 300);
		}
	};

	var IAQDashboardEngine = {
		init: function () {
			var self = this;
			self.initFullScreenPortal();

			// Tab switching (Legacy support)
			$(document).on('click', '.iaq-tab-btn', function (e) {
				e.preventDefault();
				var targetTab = $(this).data('tab');
				$('.iaq-tab-btn').removeClass('is-active');
				$(this).addClass('is-active');

				$('.iaq-tab-pane').removeClass('is-active');
				$('#iaq-pane-' + targetTab).addClass('is-active');
			});

			// Dashboard Navigation Trigger (Sidebar & in-page link tabs)
			$(document).on('click', '.iaq-dash-nav-trigger', function (e) {
				e.preventDefault();
				e.stopPropagation();
				var target = $(this).data('target');
				if (!target) {
					return;
				}

				// Warn candidate if an examination is actively running
				if (IAQQuizEngine.attemptId && !IAQQuizEngine.isSubmitting) {
					var warnMsg = (window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.leaveConfirm) ?
						window.iaqQuizData.i18n.leaveConfirm :
						'You have an examination in progress. Are you sure you want to navigate away? Your answers are autosaved, and your timer continues running.';
					if (!window.confirm(warnMsg)) {
						return;
					}
					$('#iaq-examination-portal').hide();
				}

				if (target === 'history' && !$('#iaq-pane-history').length) {
					// Fallback to dashboard history section if pane not present
					$('.iaq-dashboard-view-pane').removeClass('is-active');
					$('#iaq-pane-dashboard').addClass('is-active');
					$('.iaq-side-nav-item').removeClass('is-active');
					$('.iaq-side-nav-item[data-view="history"]').addClass('is-active');
					if ($('#iaq-history-section').length) {
						$('html, body').animate({
							scrollTop: $('#iaq-history-section').offset().top - 40
						}, 350);
					}
					return;
				}

				var $targetPane = $('#iaq-pane-' + target);
				if ($targetPane.length) {
					$('.iaq-dashboard-view-pane').removeClass('is-active');
					$targetPane.addClass('is-active');

					// Update active sidebar item
					$('.iaq-side-nav-item').removeClass('is-active');
					$('.iaq-side-nav-item[data-view="' + target + '"]').addClass('is-active');

					// Update active topbar navigation link
					$('.iaq-topbar-nav-links .iaq-top-link').removeClass('is-active');
					$('.iaq-topbar-nav-links .iaq-top-link[data-target="' + target + '"]').addClass('is-active');

					// Update browser location history for back/forward navigation
					if (window.history && window.history.pushState) {
						try {
							var tabUrl = new URL(window.location.href);
							tabUrl.searchParams.set('iaq_tab', target);
							tabUrl.hash = target;
							window.history.pushState({ iaq_tab: target }, '', tabUrl.toString());
						} catch (e) {}
					}

					// Scroll up smoothly to top of workspace
					var $dash = $('#iaq-student-dashboard');
					if ($dash.length) {
						$('html, body').animate({
							scrollTop: $dash.offset().top
						}, 250);
					} else {
						$('html, body').animate({
							scrollTop: 0
						}, 250);
					}
				}
			});

			// Browser Back / Forward native button handling (popstate)
			window.addEventListener('popstate', function () {
				try {
					if (IAQQuizEngine.attemptId && !IAQQuizEngine.isSubmitting) {
						var warnMsg = (window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.leaveConfirm) ?
							window.iaqQuizData.i18n.leaveConfirm :
							'You have an examination in progress. Are you sure you want to navigate away?';
						if (!window.confirm(warnMsg)) {
							return;
						}
						$('#iaq-examination-portal').hide();
					}

					var params = new URLSearchParams(window.location.search);
					var tab = params.get('iaq_tab');
					if (!tab && window.location.hash) {
						tab = window.location.hash.replace('#iaq-pane-', '').replace('#iaq-', '').replace('#', '');
					}
					if (!tab) {
						tab = 'dashboard';
					}
					if (tab === 'history') {
						$('.iaq-dash-nav-trigger[data-target="history"]').first().trigger('click');
					} else {
						var $pane = $('#iaq-pane-' + tab);
						if ($pane.length) {
							$('.iaq-dashboard-view-pane').removeClass('is-active');
							$pane.addClass('is-active');
							$('.iaq-side-nav-item').removeClass('is-active');
							$('.iaq-side-nav-item[data-view="' + tab + '"]').addClass('is-active');
							$('.iaq-topbar-nav-links .iaq-top-link').removeClass('is-active');
							$('.iaq-topbar-nav-links .iaq-top-link[data-target="' + tab + '"]').addClass('is-active');
						}
					}
				} catch (e) {}
			});

			// Initial URL params & hash navigation check
			try {
				var urlParams = new URLSearchParams(window.location.search);
				var requestedTab = urlParams.get('iaq_tab');
				if (requestedTab) {
					var $reqTrigger = $('.iaq-dash-nav-trigger[data-target="' + requestedTab + '"]').first();
					if ($reqTrigger.length) {
						$reqTrigger.trigger('click');
					}
				} else {
					var initialHash = window.location.hash;
					if (initialHash) {
						if (initialHash === '#iaq-custom-practice-section' || initialHash === '#custom-test') {
							$('.iaq-dash-nav-trigger[data-target="custom-test"]').first().trigger('click');
						} else if (initialHash === '#iaq-pane-practice-sets' || initialHash === '#practice-sets') {
							$('.iaq-dash-nav-trigger[data-target="practice-sets"]').first().trigger('click');
						} else if (initialHash === '#iaq-pane-mock-tests' || initialHash === '#mock-tests') {
							$('.iaq-dash-nav-trigger[data-target="mock-tests"]').first().trigger('click');
						} else if (initialHash === '#iaq-pane-pyq' || initialHash === '#pyq') {
							$('.iaq-dash-nav-trigger[data-target="pyq"]').first().trigger('click');
						} else if (initialHash === '#iaq-pane-courses' || initialHash === '#courses') {
							$('.iaq-dash-nav-trigger[data-target="courses"]').first().trigger('click');
						} else if (initialHash === '#iaq-pane-examinations' || initialHash === '#examinations') {
							$('.iaq-dash-nav-trigger[data-target="examinations"]').first().trigger('click');
						} else if (initialHash === '#iaq-pane-subscriptions' || initialHash === '#subscriptions') {
							$('.iaq-dash-nav-trigger[data-target="subscriptions"]').first().trigger('click');
						} else if (initialHash === '#iaq-pane-profile' || initialHash === '#profile') {
							$('.iaq-dash-nav-trigger[data-target="profile"]').first().trigger('click');
						} else if (initialHash === '#iaq-bookmarks-section' || initialHash === '#bookmarks') {
							$('.iaq-dash-nav-trigger[data-target="bookmarks"]').first().trigger('click');
						} else if (initialHash === '#iaq-wrong-notebook-section' || initialHash === '#wrong-notebook') {
							$('.iaq-dash-nav-trigger[data-target="wrong-notebook"]').first().trigger('click');
						} else if (initialHash === '#iaq-study-streaks-section' || initialHash === '#study-streaks') {
							$('.iaq-dash-nav-trigger[data-target="study-streaks"]').first().trigger('click');
						} else if (initialHash === '#iaq-leaderboard-section' || initialHash === '#leaderboard') {
							$('.iaq-dash-nav-trigger[data-target="leaderboard"]').first().trigger('click');
						} else if (initialHash === '#iaq-history-section' || initialHash === '#history') {
							$('.iaq-dash-nav-trigger[data-target="history"]').first().trigger('click');
						}
					}
				}
			} catch (e) {}

			// Mobile drawer navigation toggle
			$(document).on('click', '#iaq-dash-menu-toggle', function (e) {
				e.preventDefault();
				$('.iaq-dash-sidebar').addClass('is-open');
				$('#iaq-dash-backdrop').addClass('is-open');
				$('body').addClass('iaq-noscroll-mobile');
			});

			$(document).on('click', '#iaq-sidebar-close-btn, #iaq-dash-backdrop, .iaq-dash-sidebar .iaq-dash-nav-trigger', function () {
				$('.iaq-dash-sidebar').removeClass('is-open');
				$('#iaq-dash-backdrop').removeClass('is-open');
				$('body').removeClass('iaq-noscroll-mobile');
			});

			// Dashboard Global Quick Search Bar
			var dashSearchRoutes = [
				{ label: 'Practice Sets (Books, Subjects & Exams)', keywords: 'practice sets books subjects chapters drils mcqs', target: 'practice-sets', category: 'Learning' },
				{ label: 'Mock Tests (ICAR, CUET, UPSSSC, Banking)', keywords: 'mock tests full length exam simulation cbt', target: 'mock-tests', category: 'Learning' },
				{ label: 'PYQ Papers (Previous Year Questions)', keywords: 'pyq previous year papers past archive', target: 'pyq', category: 'Learning' },
				{ label: 'Examinations Directory', keywords: 'examinations syllabus target exam', target: 'examinations', category: 'Learning' },
				{ label: 'Custom Practice Test Builder', keywords: 'custom practice test generator', target: 'custom-test', category: 'Learning' },
				{ label: 'Results & Attempt History', keywords: 'results history scorecard solutions', target: 'history', category: 'Performance' },
				{ label: 'Bookmarked Questions', keywords: 'bookmarks saved questions revision', target: 'bookmarks', category: 'Performance' },
				{ label: 'Wrong Question Notebook', keywords: 'wrong notebook mistakes revision', target: 'wrong-notebook', category: 'Performance' },
				{ label: 'All India Leaderboard', keywords: 'leaderboard rank air', target: 'leaderboard', category: 'Performance' },
				{ label: 'Study Streaks & Goals', keywords: 'study goals streaks daily target', target: 'study-streaks', category: 'Performance' },
				{ label: 'Subscription & Plans', keywords: 'subscription membership plan upgrade', target: 'subscriptions', category: 'Account' },
				{ label: 'Profile / Account', keywords: 'profile account username logout', target: 'profile', category: 'Account' }
			];

			function renderDashSearchResults(query) {
				var $dropdown = $('#iaq-dash-search-dropdown');
				if (!$dropdown.length) {
					return;
				}
				var q = $.trim((query || '').toLowerCase());
				if (!q) {
					$dropdown.hide().empty();
					return;
				}
				var matches = $.grep(dashSearchRoutes, function (item) {
					return item.label.toLowerCase().indexOf(q) !== -1 || item.keywords.indexOf(q) !== -1;
				});
				$dropdown.empty();
				if (!matches.length) {
					$dropdown.append('<div class="iaq-search-empty">No matching dashboard sections found.</div>');
				} else {
					$.each(matches.slice(0, 6), function (_, m) {
						var $opt = $('<button type="button" class="iaq-search-opt-item iaq-dash-nav-trigger" data-target="' + m.target + '"></button>');
						$opt.append($('<span class="iaq-search-opt-cat"></span>').text(m.category));
						$opt.append($('<span class="iaq-search-opt-title"></span>').text(m.label));
						$dropdown.append($opt);
					});
				}
				$dropdown.show();
			}

			$(document).on('input focus', '#iaq-dash-global-search', function () {
				renderDashSearchResults($(this).val());
			});

			$(document).on('keydown', '#iaq-dash-global-search', function (e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					var $first = $('#iaq-dash-search-dropdown .iaq-search-opt-item').first();
					if ($first.length) {
						$first.trigger('click');
						$('#iaq-dash-search-dropdown').hide();
						$(this).blur();
					}
				} else if (e.key === 'Escape') {
					$('#iaq-dash-search-dropdown').hide();
				}
			});

			$(document).on('click', function (e) {
				if (!$(e.target).closest('.iaq-topbar-search-wrap').length) {
					$('#iaq-dash-search-dropdown').hide();
				}
			});

			$(document).on('click', '#iaq-dash-search-dropdown .iaq-search-opt-item', function () {
				$('#iaq-dash-search-dropdown').hide();
				$('#iaq-dash-global-search').val('');
			});

			$(document).on('keydown', '.iaq-pathway-card-modern[role="button"]', function (e) {
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					$(this).trigger('click');
				}
			});

			// Smooth scroll trigger
			$(document).on('click', '.iaq-scroll-trigger', function (e) {
				e.preventDefault();
				$('.iaq-tab-btn[data-tab="custom-test"]').trigger('click');
				if ($('#iaq-custom-practice-section').length) {
					$('html, body').animate({
						scrollTop: $('#iaq-custom-practice-section').offset().top - 80
					}, 400);
				}
			});

			// Custom Test Form Submission
			$(document).on('submit', '#iaq-custom-test-form', function (e) {
				e.preventDefault();
				var $form = $(this);
				var $btn = $form.find('#iaq-btn-build-test');
				var $status = $('#iaq-ct-status-msg');
				var originalHtml = $btn.html();

				$btn.prop('disabled', true).html('<span class="iaq-spin" style="margin-right:8px;"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg></span>' + (window.iaqQuizData && window.iaqQuizData.i18n && window.iaqQuizData.i18n.starting ? window.iaqQuizData.i18n.starting : 'Generating Custom Test...'));
				$status.css('color', '#0284c7').text('Scanning eligible questions pool...');

				var postData = $form.serializeArray();
				postData.push({ name: 'action', value: 'iaq_generate_custom_test' });
				postData.push({ name: 'nonce', value: (window.iaqQuizData ? window.iaqQuizData.nonce : '') });
				postData.push({ name: 'current_url', value: window.location.href });

				$.post(self.getAjaxUrl(), postData, function (res) {
					if (res && res.success && res.data && res.data.redirect_url) {
						$status.css('color', '#16a34a').text('Test generated! Launching...');
						window.location.href = res.data.redirect_url;
					} else {
						$btn.prop('disabled', false).html(originalHtml);
						var msg = (res && res.data && res.data.message) ? res.data.message : 'Error creating custom test.';
						$status.css('color', '#dc2626').text(msg);
					}
				}).fail(function () {
					$btn.prop('disabled', false).html(originalHtml);
					$status.css('color', '#dc2626').text('Network communication error. Please try again.');
				});
			});

			// Bookmark Remove
			$(document).on('click', '.iaq-remove-bookmark-btn', function (e) {
				e.preventDefault();
				var $btn = $(this);
				var qid = $btn.data('question-id');
				var $card = $('#iaq-bookmark-row-' + qid);

				$.post(self.getAjaxUrl(), {
					action: 'iaq_toggle_bookmark',
					nonce: self.getNonce(),
					question_id: qid
				}, function (res) {
					if (res && res.success) {
						$card.fadeOut(200, function () {
							$card.remove();
							var count = $('#iaq-bookmarks-container .iaq-learning-item-card').length;
							$('#iaq-badge-bookmarks').text(count);
						});
					}
				});
			});

			// Bookmark Revision Quiz Start
			$(document).on('click', '#iaq-btn-start-revision-quiz', function (e) {
				e.preventDefault();
				var $btn = $(this);
				var originalHtml = $btn.html();
				$btn.prop('disabled', true).html(IAQ_ICONS.spinner + ' Preparing Revision Drill...');

				$.post(self.getAjaxUrl(), {
					action: 'iaq_create_revision_quiz',
					nonce: self.getNonce(),
					current_url: window.location.href
				}, function (res) {
					if (res && res.success && res.data && res.data.redirect_url) {
						window.location.href = res.data.redirect_url;
					} else {
						$btn.prop('disabled', false).html(originalHtml);
						alert(res.data && res.data.message ? res.data.message : 'Could not generate revision quiz.');
					}
				}).fail(function () {
					$btn.prop('disabled', false).html(originalHtml);
					alert('Network communication error. Please try again.');
				});
			});

			// Wrong Notebook Mark Resolved
			$(document).on('click', '.iaq-resolve-wrong-btn', function (e) {
				e.preventDefault();
				var $btn = $(this);
				var qid = $btn.data('question-id');
				var $card = $('#iaq-wrong-row-' + qid);

				$.post(self.getAjaxUrl(), {
					action: 'iaq_update_notebook_status',
					nonce: self.getNonce(),
					question_id: qid,
					status: 'resolved'
				}, function (res) {
					if (res && res.success) {
						$card.css('opacity', '0.5');
						$btn.html(IAQ_ICONS.check + ' Resolved!').prop('disabled', true);
					}
				});
			});

			// Wrong Notebook Remove
			$(document).on('click', '.iaq-remove-wrong-btn', function (e) {
				e.preventDefault();
				var $btn = $(this);
				var qid = $btn.data('question-id');
				var $card = $('#iaq-wrong-row-' + qid);

				$.post(self.getAjaxUrl(), {
					action: 'iaq_remove_notebook_entry',
					nonce: self.getNonce(),
					question_id: qid
				}, function (res) {
					if (res && res.success) {
						$card.fadeOut(200, function () {
							$card.remove();
							var count = $('#iaq-wrong-container .iaq-learning-item-card').length;
							$('#iaq-badge-wrong').text(count);
						});
					}
				});
			});

			// Retry Wrong Quiz
			$(document).on('click', '#iaq-btn-retry-wrong-quiz', function (e) {
				e.preventDefault();
				var $btn = $(this);
				var originalHtml = $btn.html();
				$btn.prop('disabled', true).html(IAQ_ICONS.spinner + ' Generating Retry Drill...');

				$.post(self.getAjaxUrl(), {
					action: 'iaq_create_retry_quiz',
					nonce: self.getNonce(),
					current_url: window.location.href
				}, function (res) {
					if (res && res.success && res.data && res.data.redirect_url) {
						window.location.href = res.data.redirect_url;
					} else {
						$btn.prop('disabled', false).html(originalHtml);
						alert(res.data && res.data.message ? res.data.message : 'Could not generate retry quiz.');
					}
				}).fail(function () {
					$btn.prop('disabled', false).html(originalHtml);
					alert('Network communication error. Please try again.');
				});
			});

			// Edit Goals Toggle
			$(document).on('click', '#iaq-btn-edit-goals', function () {
				$('#iaq-goals-modal').slideToggle(200);
			});

			$(document).on('click', '#iaq-btn-cancel-goals', function () {
				$('#iaq-goals-modal').slideUp(150);
			});

			// Goals Form Submission
			$(document).on('submit', '#iaq-goals-form', function (e) {
				e.preventDefault();
				var $form = $(this);
				var $btn = $form.find('button[type="submit"]');
				var $status = $('#iaq-goals-status-msg');
				var originalHtml = $btn.html();
				var tests = $('#iaq-goal-tests').val();
				var qs = $('#iaq-goal-qs').val();

				$btn.prop('disabled', true).html('<span class="iaq-spin" style="margin-right:6px;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg></span> Saving...');

				$.post(self.getAjaxUrl(), {
					action: 'iaq_update_study_goals',
					nonce: self.getNonce(),
					weekly_tests: tests,
					weekly_questions: qs
				}, function (res) {
					if (res && res.success) {
						$status.css('color', '#16a34a').text('Goals updated successfully!');
						setTimeout(function () {
							window.location.reload();
						}, 600);
					} else {
						$btn.prop('disabled', false).html(originalHtml);
						$status.css('color', '#dc2626').text('Failed to update goals.');
					}
				}).fail(function () {
					$btn.prop('disabled', false).html(originalHtml);
					$status.css('color', '#dc2626').text('Network error. Please try again.');
				});
			});
		},

		/**
		 * Expand Elementor and theme parent containers so dashboard occupies full screen width.
		 */
		initFullScreenPortal: function () {
			var $portal = $('#iaq-student-portal, .iaq-student-portal');
			if (!$portal.length) {
				return;
			}

			// Add active class to body for horizontal overflow & scrollbar safety
			$('body').addClass('iaq-portal-active');

			// Expand immediate ancestor Elementor & theme wrapper containers
			$portal
				.parents('.elementor-section, .elementor-container, .elementor-column, .elementor-widget, .elementor-widget-container, .entry-content, .post-content, .site-content, .content-area')
				.addClass('iaq-elementor-fullscreen-parent');
		}
	};

	// On Document Ready
	$(document).ready(function () {
		IAQQuizEngine.init();
		IAQDashboardEngine.init();

		// Accordion folder toggle for Practice Sets, Mock Tests, and PYQs
		$(document).on('click', '.iaq-folder-header', function () {
			var $card = $(this).closest('.iaq-folder-card');
			$card.toggleClass('is-collapsed');
			$(this).attr('aria-expanded', $card.hasClass('is-collapsed') ? 'false' : 'true');
		});

		$(document).on('keydown', '.iaq-folder-header[role="button"]', function (e) {
			if (e.key === 'Enter' || e.key === ' ') {
				e.preventDefault();
				$(this).trigger('click');
			}
		});

		// Live search & status filters for Practice Sets chapter/set view
		function applyPracticeSetsLiveFilter() {
			var $wrap = $('#iaq-practice-sets-engine');
			var $hierarchy = $wrap.find('.iaq-ps-hierarchy-container');
			if (!$wrap.length || !$hierarchy.length) {
				return;
			}
			var q = $.trim(($wrap.find('.iaq-ps-controls-row .iaq-ps-live-search-input').val() || '')).toLowerCase();
			var statusFilter = ($wrap.find('.iaq-ps-filter-pill.is-active').data('status-filter') || 'all').toString();
			var visibleChapters = 0;

			$hierarchy.find('.iaq-ps-chapter-card').each(function () {
				var $chap = $(this);
				var chapTitle = ($chap.data('chapter-title') || '').toString().toLowerCase();
				var chapMatches = !q || chapTitle.indexOf(q) !== -1;
				var visibleSets = 0;

				$chap.find('.iaq-ps-set-card').each(function () {
					var $set = $(this);
					var setTitle = ($set.data('set-title') || '').toString().toLowerCase();
					var setStatus = ($set.attr('data-status') || 'not_attempted').toString();
					var matchSearch = chapMatches || setTitle.indexOf(q) !== -1;
					var matchStatus = (statusFilter === 'all') || (setStatus === statusFilter);
					if (matchSearch && matchStatus) {
						$set.show();
						visibleSets++;
					} else {
						$set.hide();
					}
				});

				if (visibleSets > 0) {
					$chap.show();
					if (q !== '' || statusFilter !== 'all') {
						$chap.removeClass('is-collapsed');
						$chap.find('.iaq-folder-header').attr('aria-expanded', 'true');
					}
					visibleChapters++;
				} else {
					$chap.hide();
				}
			});

			if (visibleChapters === 0) {
				$wrap.find('.iaq-ps-filter-empty').show();
			} else {
				$wrap.find('.iaq-ps-filter-empty').hide();
			}
		}

		$(document).on('input search', '#iaq-practice-sets-engine .iaq-ps-controls-row .iaq-ps-live-search-input', applyPracticeSetsLiveFilter);

		// Instant live filtering for Practice by Subject and Practice by Exams catalog grids
		$(document).on('input search', '#iaq-practice-sets-engine .iaq-ps-subjects-hero .iaq-ps-live-search-input', function () {
			var $wrap = $('#iaq-practice-sets-engine');
			var $grid = $wrap.find('.iaq-ps-subjects-grid, .iaq-ps-exams-grid');
			if (!$grid.length) {
				return;
			}
			var q = $.trim(($(this).val() || '').toLowerCase());
			var visibleCount = 0;
			$grid.find('.iaq-ps-subj-card, .iaq-ps-exam-card').each(function () {
				var $card = $(this);
				var hay = ($card.data('subject-search') || $card.data('catalog-search') || $card.text() || '').toString().toLowerCase();
				var show = !q || hay.indexOf(q) !== -1;
				$card.toggle(show);
				if (show) {
					visibleCount++;
				}
			});
			$wrap.find('.iaq-ps-subjects-live-empty').toggle(visibleCount === 0);
		});

		$(document).on('click', '#iaq-practice-sets-engine .iaq-ps-filter-pill', function () {
			$(this).siblings('.iaq-ps-filter-pill').removeClass('is-active');
			$(this).addClass('is-active');
			applyPracticeSetsLiveFilter();
		});

		$(document).on('click', '#iaq-practice-sets-engine .iaq-ps-reset-filters-btn', function () {
			var $wrap = $('#iaq-practice-sets-engine');
			$wrap.find('.iaq-ps-controls-row .iaq-ps-live-search-input').val('');
			$wrap.find('.iaq-ps-filter-pill').removeClass('is-active').filter('[data-status-filter="all"]').addClass('is-active');
			applyPracticeSetsLiveFilter();
		});

		// 1-Click Bookmark Question Toggle in Solutions & Scorecards
		$(document).on('click', '.iaq-sol-bookmark-btn', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var qid = parseInt($btn.data('question-id'), 10);
			if (!qid || $btn.prop('disabled')) {
				return;
			}

			if (window.iaqQuizData && window.iaqQuizData.isLoggedIn === false) {
				alert('Please log in to your student account to save questions to your revision bookmarks.');
				return;
			}

			var ajaxUrl = (window.iaqQuizData && window.iaqQuizData.ajaxUrl) ? window.iaqQuizData.ajaxUrl : '/wp-admin/admin-ajax.php';
			var nonce = (window.iaqQuizData && window.iaqQuizData.nonce) ? window.iaqQuizData.nonce : '';

			$btn.prop('disabled', true);

			$.ajax({
				url: ajaxUrl,
				type: 'POST',
				data: {
					action: 'iaq_toggle_bookmark',
					question_id: qid,
					nonce: nonce
				},
				dataType: 'json',
				success: function (res) {
					$btn.prop('disabled', false);
					if (res && res.success && res.data) {
						var isNowBookmarked = !!res.data.bookmarked;
						var bmFill = isNowBookmarked ? '#f59e0b' : 'none';
						var bmText = isNowBookmarked ? 'Bookmarked' : 'Bookmark';
						var bmTitle = isNowBookmarked ? 'Bookmarked - Click to remove' : 'Bookmark this question for revision';

						// Update all buttons for this question on the page
						var $allTargetBtns = $('.iaq-sol-bookmark-btn[data-question-id="' + qid + '"]');
						if (isNowBookmarked) {
							$allTargetBtns.addClass('is-bookmarked');
						} else {
							$allTargetBtns.removeClass('is-bookmarked');
						}
						$allTargetBtns.attr('title', bmTitle).html(
							'<svg class="iaq-bm-icon" width="13" height="13" viewBox="0 0 24 24" fill="' + bmFill + '" stroke="currentColor" stroke-width="2"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg> <span class="iaq-bm-text">' + bmText + '</span>'
						);

						// Keep IAQQuizEngine.bookmarkedQuestionIds synced
						if (IAQQuizEngine.bookmarkedQuestionIds && Array.isArray(IAQQuizEngine.bookmarkedQuestionIds)) {
							var idx = IAQQuizEngine.bookmarkedQuestionIds.indexOf(qid);
							if (isNowBookmarked && idx === -1) {
								IAQQuizEngine.bookmarkedQuestionIds.push(qid);
							} else if (!isNowBookmarked && idx !== -1) {
								IAQQuizEngine.bookmarkedQuestionIds.splice(idx, 1);
							}
						}

						// Update dashboard bookmarks counter if visible
						var $bmBadge = $('#iaq-badge-bookmarks');
						if ($bmBadge.length) {
							var curCount = parseInt($bmBadge.text(), 10) || 0;
							var newCount = isNowBookmarked ? (curCount + 1) : Math.max(0, curCount - 1);
							$bmBadge.text(newCount);
						}
					} else {
						var msg = (res && res.data && res.data.message) ? res.data.message : 'Could not update bookmark.';
						alert(msg);
					}
				},
				error: function () {
					$btn.prop('disabled', false);
					alert('Network error. Could not update bookmark.');
				}
			});
		});

		// Subscription plans: 1) Device tier switcher, 2) Select duration card, 3) Single Subscribe Now button
		function iaqResetPlanSelection($wrapper, tier) {
			$wrapper.find('.iaq-selectable-plan-card')
				.removeClass('is-selected')
				.attr('aria-checked', 'false');

			var $activeTab = $wrapper.find('.iaq-device-tier-btn.is-active');
			var devLabel = $activeTab.attr('data-device-label') || (tier === 2 ? 'Two Devices' : 'Single Device');
			$wrapper.find('.iaq-sum-device-val').text(devLabel);

			var $dur = $wrapper.find('.iaq-sum-duration-val');
			$dur.text($dur.attr('data-placeholder') || 'Select a duration above').addClass('is-placeholder');

			var $price = $wrapper.find('.iaq-sum-price-val');
			$price.text($price.attr('data-placeholder') || '₹0').addClass('is-placeholder');

			var $submit = $wrapper.find('.iaq-subscribe-submit-btn');
			$submit.prop('disabled', true).attr('aria-disabled', 'true').removeData('checkoutUrl');

			var $helper = $wrapper.find('.iaq-subscribe-helper');
			$helper.removeClass('is-error is-ready').text($helper.attr('data-default-msg') || '');
		}

		$(document).on('click', '.iaq-device-tier-btn', function () {
			var $btn = $(this);
			var tier = parseInt($btn.attr('data-device-tier'), 10) || 1;
			var $wrapper = $btn.closest('.iaq-pricing-wrapper');
			if (!$wrapper.length) {
				return;
			}

			$wrapper.find('.iaq-device-tier-btn').removeClass('is-active').attr('aria-selected', 'false');
			$btn.addClass('is-active').attr('aria-selected', 'true');

			var $note = $wrapper.find('.iaq-device-tier-note');
			if ($note.length) {
				var noteText = $note.attr('data-note-' + tier);
				if (noteText) {
					$note.text(noteText);
				}
			}

			$wrapper.find('.iaq-plan-card').each(function () {
				var $card = $(this);
				var cardTier = parseInt($card.attr('data-max-devices'), 10) || 1;
				if (cardTier === tier) {
					$card.removeClass('is-tier-hidden').show();
				} else {
					$card.addClass('is-tier-hidden').hide();
				}
			});

			iaqResetPlanSelection($wrapper, tier);
		});

		$(document).on('click', '.iaq-selectable-plan-card', function () {
			var $card = $(this);
			if ($card.is(':disabled') || $card.attr('data-owned') === '1') {
				return;
			}
			var $wrapper = $card.closest('.iaq-pricing-wrapper');
			if (!$wrapper.length) {
				return;
			}

			$wrapper.find('.iaq-selectable-plan-card').removeClass('is-selected').attr('aria-checked', 'false');
			$card.addClass('is-selected').attr('aria-checked', 'true');

			var devLabel = $card.attr('data-device-label') || 'Single Device';
			var planTitle = $card.attr('data-plan-title') || '';
			var durLabel = $card.attr('data-duration-label') || '';
			var priceFmt = $card.attr('data-price-formatted') || '₹0';
			var checkoutUrl = $card.attr('data-checkout-url') || '#';

			$wrapper.find('.iaq-sum-device-val').text(devLabel);
			$wrapper.find('.iaq-sum-duration-val')
				.text(planTitle + (durLabel ? ' (' + durLabel + ')' : ''))
				.removeClass('is-placeholder');
			$wrapper.find('.iaq-sum-price-val').text(priceFmt).removeClass('is-placeholder');

			var $submit = $wrapper.find('.iaq-subscribe-submit-btn');
			$submit.prop('disabled', false).attr('aria-disabled', 'false').data('checkoutUrl', checkoutUrl);

			var $helper = $wrapper.find('.iaq-subscribe-helper');
			$helper.removeClass('is-error').addClass('is-ready').text('');
		});

		$(document).on('click', '.iaq-subscribe-submit-btn', function () {
			var $btn = $(this);
			var $wrapper = $btn.closest('.iaq-pricing-wrapper');
			var $selected = $wrapper.find('.iaq-selectable-plan-card.is-selected').first();
			if (!$selected.length || $btn.prop('disabled')) {
				return;
			}

			var checkoutUrl = $selected.attr('data-checkout-url') || $btn.data('checkoutUrl') || '#';
			if (!checkoutUrl || checkoutUrl === '#') {
				var $helper = $wrapper.find('.iaq-subscribe-helper');
				$helper.removeClass('is-ready').addClass('is-error')
					.text($helper.attr('data-missing-product-msg') || 'Checkout product is not linked yet for this plan.');
				return;
			}

			window.location.href = checkoutUrl;
		});

		// Study / Light / Dark Display Mode switcher (persisted across plugin pages).
		function applyIaqDisplayMode(mode) {
			var normalized = (mode === 'study' || mode === 'dark') ? mode : 'light';
			document.documentElement.setAttribute('data-iaq-display-mode', normalized);
			try {
				localStorage.setItem('iaq_display_mode', normalized);
			} catch (e) {}
			$('[data-iaq-mode-btn]').removeClass('is-active');
			$('[data-iaq-mode-btn="' + normalized + '"]').addClass('is-active');
		}
		window.iaqSetDisplayMode = applyIaqDisplayMode;

		var savedDisplayMode = 'light';
		try {
			savedDisplayMode = localStorage.getItem('iaq_display_mode') || document.documentElement.getAttribute('data-iaq-display-mode') || 'light';
		} catch (e) {}
		applyIaqDisplayMode(savedDisplayMode);

		$(document).on('click', '[data-iaq-mode-btn]', function (e) {
			e.preventDefault();
			var mode = ($(this).attr('data-iaq-mode-btn') || 'light').toString();
			applyIaqDisplayMode(mode);
		});
	});

})(jQuery);
