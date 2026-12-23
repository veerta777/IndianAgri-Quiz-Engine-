# IndianAgri Quiz Engine (IAQ) — Security Test Results

**Date:** 2026-12-23  
**Environment:** Local CLI (`PHP 8.3.33`, Windows, `Mock_WPDB` / WordPress stubs).  
**Live Website Testing:** None performed (per policy, no active or destructive tests were run against `https://indianagriexam.com`).

---

## 1. PHP Syntax Validation (`php -l`)

| File | Result |
| :--- | :---: |
| `includes/class-admin.php` | PASS (`No syntax errors detected`) |
| `includes/class-rest-api.php` | PASS (`No syntax errors detected`) |
| `includes/class-quiz-attempt.php` | PASS (`No syntax errors detected`) |
| `templates/admin/settings.php` | PASS (`No syntax errors detected`) |

---

## 2. Defensive Security Verification Suite (`php tests/test-security-audit.php`)

| # | Test Case | Severity Covered | Result |
| :---: | :--- | :---: | :---: |
| 1 | `manage_iaq_quizzes` does NOT escalate to `manage_options` | High (HIGH-01) | **PASS** |
| 2 | `administrator` / `manage_options` still receives `manage_iaq_quizzes` | Regression | **PASS** |
| 3 | `forgot-password` returns uniform message (prevents account enumeration) | Low (LOW-01) | **PASS** |
| 4 | Auth rate limiter blocks excessive attempts with `WP_Error('rate_limited')` | High (HIGH-05) | **PASS** |
| 5 | REST `register` rejects passwords shorter than 8 characters | High (HIGH-05) | **PASS** |
| 6 | Google OAuth exchange rejects omitted `code` when `exchange_code_hash` is set | High (HIGH-06) | **PASS** |
| 7 | Mock test `/questions` catalog strips `correct_option`, `explanation`, `demo_answer`, `demo_explanation`, `immediate_feedback` | Critical (CRIT-01) | **PASS** |
| 8 | Practice set `/questions` catalog retains `immediate_feedback` for backward compatibility | Regression | **PASS** |
| 9 | Mock test demo `/start` does NOT leak `immediate_feedback` answer keys | Critical (CRIT-02) | **PASS** |

**Summary:** `9 passed, 0 failed`

---

## 3. Full Regression Test Suite (`php tests/run-tests.php`)

- **Command:** `php tests/run-tests.php`
- **Result:** `ALL TEST SUITES PASSED SUCCESSFULLY (100%)`
- **Covered Suites:**
  - Database Schema (all 30 prefixed tables, dbDelta DDL, seed data)
  - Question Bank (CRUD, validation, Hindi Unicode, bulk status/delete)
  - Import/Export (CSV/JSON import, formula injection protection, batch cap, duplicate handling)
  - Quiz Builder (creation, assignment, score aggregation, shuffling, cascade cleanup)
  - Quiz Attempt (answer stripping, auto-save, mark-for-review, negative marking, immediate feedback, anti-tamper freeze, citation sanitization)
  - Results & Analytics
  - Practice Sets (Books, Subjects, Exams, collapsible folders, paywall gating)
  - Mock Tests & PYQs (hierarchy isolation, access gating)
  - Courses & Structured Learning
  - REST API `iaq/v1` (Auth, Google OAuth, Bearer tokens, 1/2-device FIFO enforcement, dashboard, Razorpay order/HMAC verify, mobile telemetry, Courses endpoints)
  - Staging & Release Verification (`indianagri-quiz-engine.zip` clean structure, `uninstall.php` safety)

---

## 4. Production Plugin Package Build

- **Command:** `php build-zip.php`
- **Output:** `indianagri-quiz-engine.zip` (`2,064,075` bytes, 88 clean production entries, zero dev files).

---

## 5. Manual Checks Still Recommended on Staging

Because the local suite uses WordPress/WooCommerce stubs, manually confirm on a staging site before/after deployment:

1. AJAX quiz actions (`start`, `save_answer`, `submit`, `review`) with both valid and missing/expired nonces.
2. Live Razorpay checkout order creation, signature verification, and subscription activation.
3. Live Google Sign-In (native Android + browser fallback) against your real Google Cloud OAuth credentials.
4. Full-page cache exclusions for `/wp-json/iaq/v1/*` and logged-in quiz pages so CSRF nonces are always fresh.
5. Admin Settings screen shows masked placeholders for saved Google/Razorpay secrets and preserves them when saving unrelated settings.
