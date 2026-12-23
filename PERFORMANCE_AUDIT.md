# IndianAgriExam — Performance Audit Report

**Date:** 2026-12-23  
**Git Checkpoint (Pre-Optimization):** `93478c3`  
**Backup Location:** `backups/pre-perf-opt/`  
**Scope:** IndianAgri Quiz Engine (IAQ) WordPress plugin + Flutter Android mobile app (`indianagri_mobile/`).

---

## Executive Summary

Both the WordPress plugin and the Flutter mobile app already had solid foundational practices (conditional shortcode asset loading, minified `.min.css`/`.min.js` bundles, `keep-alive` HTTP client reuse, and non-autoloaded telemetry options). However, the audit identified several high-impact bottlenecks causing redundant HTTP requests, unnecessary asset weight, repeated database queries, and heavy mobile startup work:

| # | Area | Bottleneck Found | Impact | Status |
| :---: | :--- | :--- | :--- | :---: |
| 1 | WP Frontend Assets | `IAQ_Courses_Frontend::enqueue_assets()` loaded unconditionally on every IAQ shortcode page (`courses-frontend.css` 26 KB + `courses-frontend.js` 9 KB + duplicate Google Fonts CSS) | High (~35 KB + 3 extra HTTP requests on every Practice/Mock/Quiz page) | **Fixed** |
| 2 | WP Duplicate Font | `class-courses-frontend.php` enqueued `iaq-poppins-font` even when `iaq-google-fonts` (which already loads Poppins + Devanagari) was active | Medium (duplicate external stylesheet request) | **Fixed** |
| 3 | WP REST Public Catalogs | `get_examinations()`, `get_practice_books()`, and `get_practice_subjects()` ran full DB queries on every student request | High (DB load spikes under concurrent mobile traffic) | **Fixed** |
| 4 | Mobile Startup (`IndexedStack`) | `DashboardScreen` eagerly mounted all 5 tabs on frame 1 (`PracticeSetsScreen`, `MockTestsScreen`, `ProfileScreen`), triggering concurrent API calls and heavy widget builds during startup | High (slower startup, frame drops on low-end Android) | **Fixed** |
| 5 | Mobile Redundant Network Calls | `DashboardScreen` fired `forceRefresh: true` for `dashboardSummary` and `mySubscriptions` on every Home/Profile tap and every `resumed` event with no cooldown | High (redundant traffic & battery drain) | **Fixed** |
| 6 | Mobile Duplicate In-Flight GETs | `ApiClient.get()` had no in-flight request deduplication for simultaneous identical GET requests | Medium (duplicate HTTP round-trips) | **Fixed** |
| 7 | Mobile Header Platform Reads | `SecureStorage.getToken()` hit `SharedPreferences` async lookup on every REST call | Low–Medium (unnecessary per-request latency) | **Fixed** |

---

## Asset Size Baseline (`assets/`)

| File | Unminified | Minified (Loaded in Production) | Savings |
| :--- | :---: | :---: | :---: |
| `frontend.css` | 292,227 bytes | `frontend.min.css` (240,359 bytes) | ~17.7% |
| `quiz-engine.js` | 129,753 bytes | `quiz-engine.min.js` (107,114 bytes) | ~17.4% |
| `admin.css` | 17,170 bytes | `admin.min.css` (14,198 bytes) | ~17.3% |
| `admin.js` | 15,776 bytes | `admin.min.js` (12,288 bytes) | ~22.1% |
| `courses-frontend.css` | 26,018 bytes | *(not yet minified — now skipped on non-course pages)* | 100% saved off non-course pages |
| `courses-frontend.js` | 9,006 bytes | *(not yet minified — now skipped on non-course pages)* | 100% saved off non-course pages |

---

## Caching & Security Safety Notes

- Public catalog transient cache (`IAQ_Rest_Api::get_cached_public_catalog()`) has a **120-second TTL** and is strictly restricted to **public, non-student-specific catalog payloads** (`examinations`, `practice_books_published`, `practice_subjects_min2`).
- **Private student data, dashboard stats, quiz attempts, answer keys, bookmarks, wrong notebook, and subscription entitlements are never cached in transients.**
- WordPress plugin `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` headers remain intact on REST responses.

---

## Remaining Opportunities (Future Iterations)

1. Minify `courses-frontend.css` / `courses-frontend.js` and `courses-admin.*`.
2. Add explicit cache invalidation hooks for `iaq_pubcat_*` transients when an admin saves a new Exam, Book, or Subject (currently relies on the short 120s TTL).
3. Optimize `IAQ_Rest_Api::get_quiz_instructions()` on large Mock Tests so it fetches only the first 10 preview rows in SQL rather than loading the entire question set and slicing in PHP.
4. Profile live Android APK startup time, memory usage, and frame rasterization on a physical low-end Android device after the next GitHub Actions build.
