# IndianAgri Quiz Engine (IAQ) — Security Fixes Applied

**Date:** 2026-12-23  
**Base Commit:** `f1d3e57e8087ce2899d52abf1cacf97a5e54ac3d`  
**Backup Location:** `backups/pre-security-audit/`  
**Rebuilt Plugin Archive:** `indianagri-quiz-engine.zip` (`2,064,075` bytes)

All fixes below preserve existing IAQ plugin features, database tables, student progress, subscriptions, UI layout, and mobile app compatibility.

---

## Summary of Modified Files

| File | Fixes Applied |
| :--- | :--- |
| `includes/class-admin.php` | HIGH-01, MED-01, MED-02, MED-03 |
| `templates/admin/settings.php` | MED-01 |
| `includes/class-rest-api.php` | CRIT-01, CRIT-02, HIGH-05, HIGH-06, LOW-01, LOW-02 |
| `includes/class-quiz-attempt.php` | CRIT-03, HIGH-02, HIGH-03, HIGH-04 |
| `tests/test-security-audit.php` | Added new defensive security verification test suite (9 assertions) |

---

## Detailed Fix Log

1. **`CRIT-01` — Strip Answer Keys on Non-Practice Quizzes in `get_quiz_questions_catalog()`**
   - **File:** `includes/class-rest-api.php`
   - **Change:** Moved `correct_option`, `explanation`, `demo_answer`, `demo_explanation`, and `immediate_feedback` strictly inside `if ( $is_practice )`. Mock Tests and PYQs no longer leak answers pre-submission.

2. **`CRIT-02` — Strip Answer Keys on Non-Practice Quizzes in `start_or_resume_quiz_attempt()` Demo Branch**
   - **File:** `includes/class-rest-api.php`
   - **Change:** Computed `$is_practice_demo = IAQ_Quiz_Builder::is_practice_quiz( $quiz )`. Only attach `immediate_feedback` (with `correct_option`/`explanation`) and set `is_immediate = true` for practice quizzes.

3. **`CRIT-03` — Lock Down `ajax_save_answer()` Against Arbitrary Question Key Leakage**
   - **File:** `includes/class-quiz-attempt.php`
   - **Change:** For guest/demo (`$user_id <= 0 || $attempt_id >= 9999000`), verify the quiz exists, is published, passes `IAQ_Access_Control::check_user_entitlement()`, is a practice quiz, and actually contains the requested `question_id`. Removed the unsafe `WP_Error` fallback that returned `correct_option`/`explanation` for arbitrary question IDs.

4. **`HIGH-01` — Remove `manage_iaq_quizzes` → `manage_options` Privilege Escalation**
   - **File:** `includes/class-admin.php`
   - **Change:** Deleted the block granting `manage_options = true` when a user has `manage_iaq_quizzes`. Administrators still receive `manage_iaq_quizzes` automatically.

5. **`HIGH-02` — Fail Closed on Quiz AJAX CSRF Nonce Checks**
   - **File:** `includes/class-quiz-attempt.php`
   - **Change:** Replaced `check_ajax_referer( 'iaq_quiz_nonce', 'nonce', false );` with `check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );` in `ajax_start_or_resume_attempt()`, `ajax_save_answer()`, and `ajax_submit_quiz_attempt()`.

6. **`HIGH-03` — Prevent Client-Supplied Score Forgery in `ajax_submit_quiz_attempt()`**
   - **File:** `includes/class-quiz-attempt.php`
   - **Change:** Removed trust in client-supplied `correct_count`/`incorrect_count` parameters. Added published + `IAQ_Access_Control::check_user_entitlement()` checks before scoring or saving a fallback attempt.

7. **`HIGH-04` — Enforce Entitlement Check in `ajax_get_attempt_review()`**
   - **File:** `includes/class-quiz-attempt.php`
   - **Change:** For `attempt_id >= 9999000`, verify the quiz exists, is published, and passes `IAQ_Access_Control::check_user_entitlement()` before returning questions, keys, and explanations.

8. **`HIGH-05` — Add Auth Rate Limiting & Minimum Password Length**
   - **File:** `includes/class-rest-api.php`
   - **Change:** Added `IAQ_Rest_Api::check_auth_rate_limit()` using WordPress transients (returning HTTP `429` `rate_limited`). Applied to:
     - `handle_login()` (12 attempts / 15 min per IP + username)
     - `handle_register()` (10 attempts / 60 min per IP)
     - `handle_forgot_password()` (5 attempts / 15 min per IP + login)
   - Enforced minimum 8-character password length in `handle_register()`.

9. **`HIGH-06` — Enforce Exchange Code in `handle_google_oauth_exchange()`**
   - **File:** `includes/class-rest-api.php`
   - **Change:** Changed condition so omitting `code` when `exchange_code_hash` exists returns HTTP `403` `invalid_exchange_code`.

10. **`MED-01` — Mask Saved OAuth & Razorpay Secrets in WP Admin Settings**
    - **Files:** `templates/admin/settings.php`, `includes/class-admin.php`
    - **Change:** Stopped echoing stored `google_client_secret` and `razorpay_key_secret` into HTML `value="..."` attributes and removed the Show toggle buttons. When the input is submitted blank, the existing stored secret is preserved intact.

11. **`MED-02` — Restrict `get_menu_capability()` Fallback**
    - **File:** `includes/class-admin.php`
    - **Change:** Removed `publish_posts` and `edit_posts` fallbacks so Authors/Contributors cannot access IAQ admin menus.

12. **`MED-03` — Validate Bulk Import Upload Size & Content**
    - **File:** `includes/class-admin.php`
    - **Change:** Added a 10 MB file size cap and rejected uploads whose leading 512 bytes contain `<?php` or null bytes (`\x00`).

13. **`LOW-01` — Unify Forgot-Password Response Message**
    - **File:** `includes/class-rest-api.php`
    - **Change:** Both existing and non-existing accounts now return the exact same message: `"If an account exists with this email/username, password reset instructions have been sent."`

14. **`LOW-02` — Remove Unsafe `@unserialize()` Fallback**
    - **File:** `includes/class-rest-api.php`
    - **Change:** Replaced `@unserialize( (string) $trow->meta_value )` with `array()` when `maybe_unserialize` is unavailable.

---

## Rollback Instructions

If any issue occurs during staging validation, restore the modified files from `backups/pre-security-audit/` or revert via Git. No database schema or data migrations were modified.
