# IndianAgriExam — Performance Test Results

**Date:** 2026-12-23  
**Test Environment:** Local CLI (`PHP 8.3.33`, Windows, `Mock_WPDB` / WordPress stubs).  
**Note:** Flutter SDK is not installed in this local environment; Android APK compile/runtime metrics must be captured after the next GitHub Actions build on a real/emulator Android device. No numbers below are fabricated.

---

## Measured Local Metrics

| Metric | Before Optimization | After Optimization | Notes |
| :--- | :--- | :--- | :--- |
| Non-course IAQ page plugin asset count | Includes `courses-frontend.css`, `courses-frontend.js`, `iaq-poppins-font` | Excluded on non-course pages | **~35 KB + 2–3 HTTP requests removed** per Practice/Mock/Quiz/Dashboard page |
| Courses page Google Fonts requests | 2 (`iaq-google-fonts` + `iaq-poppins-font`) | 1 (reuses `iaq-google-fonts`) | Eliminated duplicate external font stylesheet |
| Public REST catalog DB queries under repeat load | Queried every request | Cached 120s in WP transients (public catalogs only) | Applies to `/examinations`, `/practice-sets/books`, `/practice-sets/subjects` |
| Mobile startup mounted tabs (`DashboardScreen`) | 5 tabs eagerly built + concurrent API calls | 1 tab (`Home`) mounted on startup; others lazy-mounted on first tap | Cuts startup widget tree & initial API burst |
| Mobile rapid tab-switch / resume API spam | Unconditional `forceRefresh` on every tap/resume | 20-second cooldown + `_inFlightGets` deduplication | Eliminates duplicate concurrent GETs |
| Mobile per-request token lookup | Async `SharedPreferences` read every request | In-memory cache invalidated on save/clear | Removes repeated async storage lookups |
| Plugin production ZIP size | `2,064,075` bytes | `2,064,703` bytes (+628 bytes) | Negligible (+0.03%) from added caching/safety code |
| Full PHP regression test suite (`tests/run-tests.php`) | ~18s | **16.6s (`16,598 ms`) — ALL PASS** | Includes all 11+ suites |

---

## Pending Live / Device Measurements (To Capture on Staging & Android Device)

Because production WordPress (MySQL/LiteSpeed/WooCommerce) and the Flutter Android toolchain are not running locally, the following metrics should be measured after deploying:

1. **Website page load time (TTFB & LCP)** on Practice Sets, Mock Tests, Dashboard, and Courses pages (e.g., Chrome DevTools / Lighthouse / Query Monitor).
2. **WordPress DB query count** via Query Monitor on cold vs warm transient cache.
3. **Live REST API response time** (ms) for `/iaq/v1/examinations`, `/iaq/v1/practice-sets/books`, `/iaq/v1/practice-sets/subjects`, and `/iaq/v1/dashboard/summary`.
4. **Android APK size, cold startup time, memory (PSS), and scrolling FPS** from the GitHub Actions release build on a low-end Android device.
