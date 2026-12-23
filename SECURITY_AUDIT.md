# IndianAgri Quiz Engine (IAQ) — Security Audit Report

**Audit Date:** 2026-12-23  
**Base Commit:** `f1d3e57e8087ce2899d52abf1cacf97a5e54ac3d`  
**Pre-Audit Backup:** `backups/pre-security-audit/` (untracked local backup)  
**Scope:** Defensive static source code audit and local unit/mock verification of the IAQ WordPress plugin (`includes/`, `templates/`, REST API `/iaq/v1/`).  
**Constraint:** No destructive or active penetration tests were performed against the live production site (`indianagriexam.com`).

> **Disclaimer:** This audit identifies confirmed risks found during static review and local mock testing. It **does not** certify the plugin as "fully secure." Server-level configuration, live WordPress core/WooCommerce interactions, and mobile binary runtime testing remain outside this audit's scope (see [Untested Areas & Remaining Risks](#untested-areas--remaining-risks)).

---

## Executive Summary

| Severity | Confirmed Findings | Fixed in This Cycle | Remaining / Follow-Up |
| :--- | :---: | :---: | :---: |
| **Critical** | 3 | 3 | 0 |
| **High** | 6 | 6 | 0 |
| **Medium** | 3 | 3 | 0 |
| **Low** | 2 | 2 | 0 |
| **Informational** | 2 | 0 | 2 (hardening recommendations) |

**Overall Security Assessment:** **Moderate → Improved (Pre-Launch Fixes Applied; Deployment & Staging Validation Required).**  
Before applying fixes, the plugin had severe pre-submission answer-key leakage on Mock Tests/PYQs, an upward WordPress privilege escalation (`manage_iaq_quizzes` → `manage_options`), missing CSRF enforcement on core quiz AJAX endpoints, unthrottled authentication endpoints, client-trusted fallback score counts, and admin DOM exposure of saved OAuth/Razorpay secrets. All confirmed Critical, High, Medium, and Low findings listed below have been patched locally and verified against the automated test harness.

---

## Confirmed Vulnerabilities

### Critical

#### [CRIT-01] Mock Test & PYQ Answer Keys Exposed Before Submission via REST `/questions`
- **File:** `includes/class-rest-api.php` (lines ~2397–2405)
- **Risk:** `get_quiz_questions_catalog()` unconditionally returned `correct_option`, `explanation`, `demo_answer`, and `demo_explanation` on all published quizzes—including free/accessible Mock Tests and PYQs (`$is_practice === false`)—allowing students to extract complete answer keys before submitting.
- **Recommended Fix:** Only include answer keys, explanations, and `immediate_feedback` when `IAQ_Quiz_Builder::is_practice_quiz( $quiz )` is `true`.
- **Verification Status:** **Fixed & Verified** (`tests/test-security-audit.php` test #6 & #7; `tests/run-tests.php`).

#### [CRIT-02] Mock Test & PYQ Answer Keys Exposed via REST `/start` Demo Mode
- **File:** `includes/class-rest-api.php` (lines ~2480–2495)
- **Risk:** In `start_or_resume_quiz_attempt()`, passing `demo_mode=1` (or calling as a logged-out user on a free mock test) bypassed standard attempt stripping and returned `immediate_feedback.correct_option` and `explanation` immediately.
- **Recommended Fix:** Gate `immediate_feedback` and `show_answers_mode = 'immediate'` strictly behind `IAQ_Quiz_Builder::is_practice_quiz( $quiz )`.
- **Verification Status:** **Fixed & Verified** (`tests/test-security-audit.php` test #8).

#### [CRIT-03] Arbitrary Question Answer/Explanation Oracle in `ajax_save_answer`
- **File:** `includes/class-quiz-attempt.php` (lines ~270–320)
- **Risk:** Unauthenticated callers (`wp_ajax_nopriv_iaq_save_answer`) or callers passing `attempt_id >= 9999000`—or triggering a `WP_Error` in `self::save_answer()`—received `correct_option` and `explanation` for **any** `question_id` in the database, bypassing paid subscription paywalls and mock-test protections.
- **Recommended Fix:** Verify the target quiz is published, `IAQ_Access_Control::check_user_entitlement()` allows access, the quiz is a practice quiz (`is_practice_quiz`), and the requested `question_id` actually belongs to that quiz. Remove the `WP_Error` answer-leak fallback.
- **Verification Status:** **Fixed & Code-Reviewed** (syntax verified + regression suite passed). Live AJAX HTTP test still recommended on staging.

---

### High

#### [HIGH-01] Upward Privilege Escalation (`manage_iaq_quizzes` → `manage_options`)
- **File:** `includes/class-admin.php` (lines ~61–63)
- **Risk:** `filter_admin_capabilities()` automatically granted full WordPress administrator capability `manage_options` to any user holding `manage_iaq_quizzes`, enabling full site takeover if a non-admin editor/quiz-manager role were assigned.
- **Recommended Fix:** Keep only the downward grant (`manage_options` → `manage_iaq_quizzes`) and remove the upward grant.
- **Verification Status:** **Fixed & Verified** (`tests/test-security-audit.php` test #1 & #2).

#### [HIGH-02] Disabled CSRF Nonce Enforcement on Core Quiz AJAX Endpoints
- **File:** `includes/class-quiz-attempt.php` (lines ~225, ~260, ~322)
- **Risk:** `ajax_start_or_resume_attempt()`, `ajax_save_answer()`, and `ajax_submit_quiz_attempt()` called `check_ajax_referer( 'iaq_quiz_nonce', 'nonce', false );` and discarded the return value, effectively disabling CSRF protection.
- **Recommended Fix:** Call `check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );` so invalid nonces fail closed immediately with HTTP 403.
- **Verification Status:** **Fixed & Code-Reviewed** (note: staging browser verification recommended to confirm cached pages refresh nonces cleanly).

#### [HIGH-03] Client-Side Score Tampering on Fallback Attempt Submission
- **File:** `includes/class-quiz-attempt.php` (lines ~425–432)
- **Risk:** For `attempt_id >= 9999000` (even for authenticated students), `ajax_submit_quiz_attempt()` accepted client-supplied `correct_count` and `incorrect_count` when `answers` was empty and persisted the forged score via `insert_completed_fallback_attempt()`. It also did not re-check quiz entitlement.
- **Recommended Fix:** Remove client-supplied `correct_count`/`incorrect_count` trust; compute all scores strictly server-side from DB questions. Enforce `check_user_entitlement()` before scoring/persisting.
- **Verification Status:** **Fixed & Code-Reviewed**.

#### [HIGH-04] Unchecked Quiz Entitlement in `ajax_get_attempt_review` (`attempt_id >= 9999000`)
- **File:** `includes/class-quiz-attempt.php` (lines ~690–720)
- **Risk:** Passing `attempt_id = 9999000 + $quiz_id` dumped all questions, `correct_option`, and `explanation` for any quiz—including paid Mock Tests and PYQs—without verifying `check_user_entitlement()`.
- **Recommended Fix:** Require published status and `IAQ_Access_Control::check_user_entitlement()` before returning review data.
- **Verification Status:** **Fixed & Code-Reviewed**.

#### [HIGH-05] Missing Rate Limiting & Weak Password Acceptance on REST Auth Endpoints
- **File:** `includes/class-rest-api.php` (lines ~802–945)
- **Risk:** `handle_login()`, `handle_register()`, and `handle_forgot_password()` lacked per-IP/identifier throttling, enabling brute-force attacks and spam account/email floods. `handle_register()` also accepted arbitrarily short passwords.
- **Recommended Fix:** Add transient-based rate limiting (`check_auth_rate_limit()`, returning HTTP `429`) on login (12/15 min), registration (10/hour), and forgot-password (5/15 min). Enforce a minimum 8-character password length on REST registration.
- **Verification Status:** **Fixed & Verified** (`tests/test-security-audit.php` test #3 & #4).

#### [HIGH-06] Google OAuth Exchange Code Bypass When `code` Parameter Omitted
- **File:** `includes/class-rest-api.php` (lines ~1515–1520)
- **Risk:** Exchange-code validation checked `if ( ! empty( $code ) && ! empty( $session['exchange_code_hash'] ) ... )`, allowing a caller who omitted `code` to skip the exchange-code check.
- **Recommended Fix:** Require `code` whenever `exchange_code_hash` is set (`! empty( $session['exchange_code_hash'] ) && ( empty( $code ) || ! hash_equals(...) )`).
- **Verification Status:** **Fixed & Verified** (`tests/test-security-audit.php` test #5).

---

### Medium

#### [MED-01] Admin HTML DOM Exposure of Saved OAuth & Razorpay Secrets
- **File:** `templates/admin/settings.php` (lines ~357, ~395) and `includes/class-admin.php` (lines ~543–550)
- **Risk:** Saved `google_client_secret` and `razorpay_key_secret` values were echoed into `<input type="password" value="...">` with a client-side Show toggle button, exposing live secrets in browser DOM/dev tools/page caches.
- **Recommended Fix:** Render `value=""` with a "Saved securely — leave blank to keep current secret" placeholder and remove the Show toggle. Preserve the existing stored secret on save when left blank.
- **Verification Status:** **Fixed & Code-Reviewed**.

#### [MED-02] Overly Permissive Admin Menu Capability Fallback
- **File:** `includes/class-admin.php` (lines ~72–87)
- **Risk:** `get_menu_capability()` fell back to `publish_posts` and `edit_posts`, exposing IAQ admin menu routes to Authors/Contributors.
- **Recommended Fix:** Restrict menu capability resolution to `manage_iaq_quizzes`, `manage_options`, and `administrator`.
- **Verification Status:** **Fixed & Code-Reviewed**.

#### [MED-03] Missing Size & Content Validation on CSV/JSON Bulk Import Uploads
- **File:** `includes/class-admin.php` (lines ~443–461)
- **Risk:** Bulk import checked only the file extension (`csv`/`json`) with no size cap or content check against embedded PHP tags or null bytes.
- **Recommended Fix:** Enforce a 10 MB upload cap and reject files whose leading bytes contain `<?php` or `\x00`.
- **Verification Status:** **Fixed & Code-Reviewed**.

---

### Low

#### [LOW-01] Username/Email Enumeration via `handle_forgot_password()` Message
- **File:** `includes/class-rest-api.php` (lines ~928 vs ~941)
- **Risk:** Returned two slightly different messages depending on whether the account existed, allowing attackers to enumerate registered emails/usernames.
- **Recommended Fix:** Return the exact same generic message regardless of account existence.
- **Verification Status:** **Fixed & Verified** (`tests/test-security-audit.php` test #3).

#### [LOW-02] Unsafe `@unserialize()` Fallback in Mobile Analytics
- **File:** `includes/class-rest-api.php` (line ~3455)
- **Risk:** Fallback `@unserialize( (string) $trow->meta_value )` executed if `maybe_unserialize` were ever unavailable.
- **Recommended Fix:** Default to `array()` instead of calling raw `unserialize()`.
- **Verification Status:** **Fixed & Code-Reviewed**.

---

### Informational / Hardening Notes

#### [INFO-01] Positive Controls Already Present
- **Token Storage:** Mobile REST Bearer tokens are generated with 48 random chars (`wp_generate_password`) and stored as **SHA-256 hashes** (`_iaq_mobile_auth_tokens`).
- **Single/Multi-Device Enforcement:** `IAQ_Access_Control` enforces 1-device or 2-device FIFO limits across both WordPress web sessions and REST Bearer tokens.
- **Razorpay Signature Verification:** `handle_razorpay_verify_payment()` verifies HMAC-SHA256 signatures with `hash_equals()`, binds orders to `user_id`/`plan_id`, and deletes the single-use transient.
- **No Dangerous Shell/Code Functions:** Static scans found zero uses of `eval()`, `exec()`, `shell_exec()`, `system()`, `passthru()`, or `extract()` in `includes/*.php`.
- **Admin AJAX Security:** Handlers in `class-courses-admin.php`, `class-frontend.php`, and `class-courses-frontend.php` enforce `check_ajax_referer()` and capability checks where required.

#### [INFO-02] Additional Hardening Recommended (Non-Blocking)
- Add server-side Razorpay payment status capture verification (`GET /v1/payments/{id}`) if you want double confirmation beyond HMAC-SHA256 signature verification.
- Cap maximum concurrent REST Bearer tokens per unsubscribed free user (e.g., max 5 tokens) to limit stale token accumulation.

---

## Untested Areas & Remaining Risks

1. **Live Production Server Environment:** Web server rules (LiteSpeed/Apache/Nginx), HTTPS/TLS configuration, PHP version, `wp-config.php` hardening, file permissions, and WAF/CDN rate limiting were not inspected.
2. **Third-Party Plugins & WordPress Core:** Interactions with live WooCommerce, WooCommerce Razorpay, caching plugins, and theme hooks were not tested end-to-end on production.
3. **Full End-to-End Authenticated Browser & Mobile Runtime Testing:** CSRF nonce checks on cached pages, live Google Cloud OAuth redirects, live Razorpay webhook/checkout flows, and Flutter APK runtime storage/certificate pinning were not dynamically tested.
4. **Rich HTML Course Notes (`notes_html`):** Returned verbatim by `get_course_topic_details()` assuming admin-side `wp_kses_post` sanitization; if untrusted editors are ever granted course-editing rights, verify strict HTML sanitization on output as well.
5. **Distributed Brute-Force Attacks:** Transient-based rate limiting works per IP + identifier, but distributed botnets rotating IPs should be mitigated at Cloudflare/WAF level.

---

## Prioritized Pre-Production Action Plan

1. **Immediate (Before Public Launch):** Upload the rebuilt `indianagri-quiz-engine.zip` (`2,064,075` bytes) to WordPress Admin → Plugins → Add New → Replace current plugin.
2. **Verify on Staging / Test Account:** Confirm Mock Tests do not leak answers before submit, Practice Sets still show immediate feedback, Google Sign-In works end-to-end, and Razorpay test/live checkout activates subscriptions cleanly.
3. **Admin Settings Hygiene:** Visit IAQ → Settings to confirm `Google Web Client Secret` and `Razorpay Key Secret` now show the masked placeholder instead of raw values (your saved secrets remain intact).
4. **Edge Protection:** Enable Cloudflare/WAF rate limiting on `/wp-json/iaq/v1/auth/*` and `/wp-login.php`.
5. **Keystore & Secret Rotation Policy:** Keep the release keystore backed up securely offline and rotate any secrets if ever shared outside the admin panel.
