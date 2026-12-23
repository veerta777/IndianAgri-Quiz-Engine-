# IndianAgriExam — Functional & Security Regression Test Report

**Date:** 2026-12-23  
**Environment:** Local CLI (`PHP 8.3.33`, Windows, `Mock_WPDB` / WordPress stubs).

---

## 1. PHP Syntax Checks (`php -l`)

| File | Result |
| :--- | :---: |
| `includes/class-frontend.php` | **PASS** |
| `includes/class-courses-frontend.php` | **PASS** |
| `includes/class-rest-api.php` | **PASS** |

---

## 2. Security Audit Regression Suite (`php tests/test-security-audit.php`)

- **Result:** **9 passed, 0 failed**
- Confirmed intact after all performance optimizations:
  - `manage_iaq_quizzes` does NOT escalate to `manage_options`.
  - Administrator / `manage_options` retains `manage_iaq_quizzes`.
  - Uniform `forgot-password` message (no account enumeration).
  - Auth rate limiter blocks excessive requests with `rate_limited`.
  - REST `register` enforces minimum 8-character password.
  - Google OAuth exchange rejects omitted `code` when `exchange_code_hash` is present.
  - Mock Test `/questions` and demo `/start` strip answer keys & explanations.
  - Practice Set `/questions` retains `immediate_feedback`.

---

## 3. Full Plugin Functional Suite (`php tests/run-tests.php`)

- **Result:** **ALL TEST SUITES PASSED SUCCESSFULLY (100%)**
- Verified modules:
  - Database Schema (30 prefixed tables, dbDelta DDL, seed data)
  - Question Bank (CRUD, Hindi Devanagari Unicode, bulk actions)
  - Import/Export (CSV/JSON, formula-injection guard, 200-MCQ batch cap, duplicate handling)
  - Quiz Builder (parameters, score aggregation, shuffling, cascade cleanup)
  - Quiz Attempt (answer stripping, auto-save, mark-for-review, negative marking, immediate feedback, anti-tamper freeze, citation cleanup)
  - Results & Analytics (subject mastery, cohort percentile)
  - Practice Sets (Books, Subjects, Exams, collapsible folders, paywall gating)
  - Mock Tests & PYQs (hierarchy separation, access gating)
  - Courses & Structured Learning (5-level curriculum, MCQ reuse, progress tracking)
  - REST API `iaq/v1` (Auth, Google OAuth, Bearer tokens, 1/2-device FIFO limits, Dashboard, Razorpay HMAC verify, mobile telemetry, live Courses endpoints)
  - Staging & Release Verification (`indianagri-quiz-engine.zip` — 88 clean production entries, zero dev files)

---

## 4. Production Package Build

- **Command:** `php build-zip.php`
- **Output:** `indianagri-quiz-engine.zip` (`2,064,703` bytes)

---

## 5. Pre-Deployment Checklist (Manual Verification Pending)

Before promoting to all students:
1. Upload `indianagri-quiz-engine.zip` to staging/WordPress and confirm Practice Sets, Mock Tests, PYQs, Dashboard, and Courses render identically with zero JS/CSS errors.
2. Push Flutter changes to GitHub so GitHub Actions builds and verifies the Android release APK (Flutter SDK is not installed locally).
3. Smoke-test on an Android phone: Login (Email + Google Sign-In), Dashboard lazy tab switching (Home → Practice → Mocks & PYQ → Learning → Profile), Study/Light/Dark modes, Quiz timer, Results, and Razorpay checkout.
