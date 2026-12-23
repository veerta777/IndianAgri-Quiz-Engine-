# IndianAgriExam — Optimization Changes Log

**Date:** 2026-12-23  
**Base Commit (Pre-Optimization Checkpoint):** `93478c3`  
**Backup Location:** `backups/pre-perf-opt/`  
**Rebuilt Plugin ZIP:** `indianagri-quiz-engine.zip` (`2,064,703` bytes)

All changes were kept minimal, surgical, and reversible. No database schema changes, UI changes, branding changes, or feature removals were made.

---

## WordPress Plugin Changes

### 1. Conditional Loading of Courses Assets
- **File:** `includes/class-frontend.php`
- **Change:** Wrapped `IAQ_Courses_Frontend::enqueue_assets()` so `courses-frontend.css` (26,018 bytes), `courses-frontend.js` (9,006 bytes), and its font/localize payload only load when the current page actually has `[iaq_courses]` or a course query parameter (`iaq_course_view`, `course_id`, `topic_id`).
- **Impact:** Removes ~35 KB of unused assets and 2–3 extra requests from Practice Sets, Mock Tests, PYQs, Quiz, and Dashboard pages.

### 2. Deduplicate Google Fonts Stylesheet
- **File:** `includes/class-courses-frontend.php`
- **Change:** Skip enqueuing `iaq-poppins-font` when `iaq-google-fonts` (which already loads `Poppins` and `Noto Sans Devanagari`) is already enqueued.
- **Impact:** Eliminates a redundant external Google Fonts request on Courses pages.

### 3. Safe Short-TTL Transient Caching for Public REST Catalogs
- **File:** `includes/class-rest-api.php`
- **Change:** Added `IAQ_Rest_Api::get_cached_public_catalog( $cache_key, $loader, $ttl = 120 )` and applied it to:
  - `get_examinations()`
  - `get_practice_books()`
  - `get_practice_subjects()`
- **Safety:**
  - Automatically bypasses cache under `Mock_WPDB` unit tests so CRUD assertions always reflect live state.
  - **Never** caches private student data, progress, quiz attempts, or subscription permissions.
  - Short 120-second TTL ensures new exams/books/subjects appear automatically without manual flushing.

---

## Flutter Mobile App Changes

### 4. In-Memory Token Read Cache
- **File:** `indianagri_mobile/lib/core/storage/secure_storage.dart`
- **Change:** Added `_cachedToken` / `_tokenLoaded` in-memory cache so `SecureStorage.getToken()` avoids redundant `SharedPreferences` reads on every API call. Properly invalidated on `saveToken()`, `clearToken()`, and `clearAll()`.

### 5. In-Flight GET Request Deduplication
- **File:** `indianagri_mobile/lib/core/api/api_client.dart`
- **Change:** Added `_inFlightGets` map so simultaneous identical `ApiClient.get(url)` calls share one underlying HTTP request instead of firing duplicate requests. Automatically cleaned up in `finally`.

### 6. Lazy Tab Mounting & Auto-Refresh Cooldown
- **File:** `indianagri_mobile/lib/features/dashboard/screens/dashboard_screen.dart`
- **Change:**
  - Added `_visitedTabs` (`{0}` initially) inside `IndexedStack` so `PracticeSetsScreen`, `MockTestsScreen`, Learning view, and `ProfileScreen` are only instantiated when the student first taps them (keeping them mounted afterward for instant zero-jank switching).
  - Added a 20-second `_autoRefreshCooldown` guard (`_refreshIfStale`) on tab-tap and `AppLifecycleState.resumed` refreshes so rapid switching does not spam duplicate `dashboardSummary` or `mySubscriptions` requests.

---

## Rollback Instructions

- **WordPress plugin:** Restore `includes/` from `backups/pre-perf-opt/` or `git checkout 93478c3 -- includes/`.
- **Mobile app:** `git checkout 93478c3 -- indianagri_mobile/`.
