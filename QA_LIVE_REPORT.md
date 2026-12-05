# EquityFlow Live Production QA Report

**Generated:** 2026-12-05 19:09 +06:00  
**Last re-verified:** 2026-12-05 20:39 +06:00  
**Target:** https://equityflow-web.onrender.com  
**Environment:** Render Free, PHP 8.3.37, TiDB Cloud  
**Audit type:** Read-only public checks plus CSRF-negative checks; no ledger writes

## Executive Verdict

**NO-GO — production fixes are not deployed, and full production QA sign-off remains incomplete.** The live re-verification confirms the public routes and responsive pages still load without observed browser/network errors, but the live app still exposes PHP/Apache version information and retains the old footer and mixed-language copy. The corresponding source fixes are present locally only. The Google callback and authenticated ledger workflows were not completed, so registration, authenticated persistence, logout destruction, and ledger calculations remain unverified.

No `[QA-TEST]` account or ledger record was created during re-verification; no production test data was left behind and no cleanup was necessary.

## Final Live Re-verification

**Result: NO-GO / awaiting deployment and authenticated sign-off.** The latest production matrix covered Home, Login, and Register at desktop (1440px) and mobile (375px), in Bangla and English and Light and Dark themes (24 combinations). All tested pages returned 200; no horizontal overflow, browser console/page errors, failed requests, or 4xx/5xx assets were observed. These results do not prove authenticated behavior or TiDB ledger CRUD persistence.

| Verification | Live result |
|---|---|
| Current deployment contains local fixes | FAIL — live still shows mixed-language public copy, the `PHP 8` / “No JavaScript” footer claims, and version-bearing response headers. |
| Health / TiDB connectivity | PASS — `/health` returned `200` with `{"status":"ok","db":"ok"}`; CRUD persistence was not exercised. |
| Google Sign-In | PARTIAL — initiation reached Google's account chooser using the expected Render callback URI; no account was selected and the callback/state/user-provisioning flow was not verified. |
| Authenticated TiDB CRUD | UNVERIFIED — no production records were written. |
| Browser and responsive checks | PASS, public scope — 24 re-verification combinations, no overflow or observed console/page/network errors. |
| Local source fixes | PASS, locally verified — `php -l` passed on 24 modified PHP files; both language catalogs contain 596 matching keys; the local 40-case browser matrix passed. Changes have not been pushed or deployed. Docker image hardening remains unbuilt because Docker is unavailable. |

## Feature Pass/Fail Table

| Area / feature | Result | Evidence / limitation |
|---|---|---|
| HTTPS and HTTP-to-HTTPS | PASS | `http://equityflow-web.onrender.com/` returned `301` to HTTPS; HSTS was present on HTTPS. |
| Public home, login, register navigation | PASS | Clicked Home → Login → Register → Login → Home; each destination rendered. |
| Invalid URL handling | PASS | `/non-existent-qa` returned `404 Not Found`; `index.php?page=qa-invalid-route` returned the app's `404`. No PHP diagnostic text was printed. |
| PHP diagnostics in rendered HTML | PASS, limited scope | No PHP Warning, Notice, Fatal, or Parse error text in the health, login, signup, or tested 404 bodies. Render log history was not comprehensively audited. |
| Health / TiDB connectivity | PASS | `/health` returned `200` with `{"status":"ok","db":"ok"}`. This proves connectivity, not ledger persistence. |
| Protected-route access control | PASS | Unauthenticated requests to dashboard, quick-sale, customers, transactions, inventory/products, suppliers, purchases, expenses, cash-book, reports, settings, and backup returned `302` to login. |
| Google sign-in initiation | PARTIAL PASS | `page=google-login` returned `302` to Google's OAuth endpoint with the expected callback `https://equityflow-web.onrender.com/index.php?page=google-callback`. No `redirect_uri_mismatch` was observed at initiation. Consent, state round-trip, callback, and TiDB user insert were not completed. |
| Email/password registration and login | UNVERIFIED | Forms render and include CSRF fields. A successful account was not created; duplicate signup and valid/invalid credentials were not submitted. |
| Missing-CSRF rejection | PASS | Empty-token POSTs to login and signup returned the CSRF error; an empty-token logout POST redirected to login. These requests were rejected before database mutations. |
| Session cookie flags | PASS | Login response cookie flags: `Secure; HttpOnly; SameSite=Lax`. Response also included `Cache-Control: no-store`; HSTS and CSP were present. |
| Authenticated session persistence / logout / Back-button privacy | UNVERIFIED | No authenticated QA account/session was available. |
| Language and theme persistence | PASS, public pages | Original matrix: Bangla/English × light/dark across home, login, and signup at 1440, 768, and 375 CSS pixels (36 combinations). Latest re-verification: 1440/375 across the same routes (24 combinations). No horizontal overflow observed. Live still has untranslated copy; see P2 finding. |
| Inline form validation | PASS with localization defect | Signup error messages were hidden initially in all four language/theme combinations; invalid email showed the inline message and `aria-invalid=true`. In Bangla mode, the live message is English; the local fix is not deployed. |
| Mobile menu | PASS, guest view | At 375px, the popover opened and exposed language and theme choices. Authenticated-only menu items were not tested. |
| Fonts and tested-page network requests | PASS, limited scope | Zero failed requests or HTTP 4xx/5xx responses were captured during the tested home/login/signup browser matrix. |
| Customers, parties, transactions, balances, due tracking, cash book, expenses, inventory, purchases, quick sale, reports/export/print, settings/profile/backup | UNVERIFIED | Routes are present and guarded, but no authenticated CRUD or persistence flow was run. |
| XSS / SQL-input behavior | PARTIAL, static review only | No XSS payload was sent to production. Source review found HTML escaping (`helpers/format.php`) and PDO prepared statements (for example `models/User.php` and `models/Customer.php`); dynamic payload handling was not tested. |
| Cold-start time | UNVERIFIED | The free instance was already warm. Warm route requests were approximately 0.27–0.73s; `/health` took approximately 2.28s. No deliberate idle/sleep cycle was induced. |
| Live version disclosure | FAIL | Login response still includes `X-Powered-By: PHP/8.3.37` and `x-render-origin-server: Apache/2.4.71 (Debian)`. The local PHP/Apache hardening changes have not been deployed. |

### Route observations

| Request | Observed |
|---|---|
| `/` | `302` to `index.php?page=login` |
| `/index.php?page=home` | `200` |
| `/index.php?page=login` / `/index.php?page=auth&action=login` | `200` |
| `/index.php?page=signup` / `/index.php?page=auth&action=signup` | `200` |
| Protected feature routes listed above | `302` to login when unauthenticated |
| `/index.php?page=logout` or `?page=auth&action=logout` via GET | `302` to login; GET did not log out |
| `/non-existent-qa` | `404 Not Found`, generic server 404, no stack trace |
| `/index.php?page=qa-invalid-route` | `404` app route |

## Lighthouse Scorecard

Lighthouse CLI 13.7.0 was run against the public home page with `theme=light` and `theme=dark`.

| Mode | Performance | Accessibility | Best Practices | SEO |
|---|---:|---:|---:|---:|
| Light | 99 | 100 | 100 | 100 |
| Dark | 99 | 100 | 100 | 100 |

Non-blocking Lighthouse items reported:

- **Light:** First Contentful Paint 1.4s; Cumulative Layout Shift 0.053; minify CSS (estimated 3 KiB); efficient cache lifetimes (estimated 11 KiB); render-blocking and network-dependency-tree insights.
- **Dark:** First Contentful Paint 1.7s; Largest Contentful Paint 1.7s; Speed Index 2.1s; minify CSS (estimated 3 KiB); efficient cache lifetimes (estimated 11 KiB); render-blocking and network-dependency-tree insights.
- Lighthouse also reported Max Potential FID of 300ms (light) / 640ms (dark); treat this as a Lighthouse diagnostic, not a Core Web Vitals field metric.

### Latest Accessibility / Contrast Re-check

Lighthouse 13.7.0 accessibility-only desktop runs were performed against the live home page for Bangla and English in both themes. Accessibility scored 100 in each completed run; the `color-contrast` audit score was 1 with 0 failing contrast items. This covers the public home page only, not authenticated pages.

| Language | Theme | Accessibility | `color-contrast` audit | Failing contrast items |
|---|---|---:|---:|---:|
| Bangla | Light | 100 | 1 (pass) | 0 |
| Bangla | Dark | 100 | 1 (pass) | 0 |
| English | Light | 100 | 1 (pass) | 0 |
| English | Dark | 100 | 1 (pass) | 0 |

## Defect Log

### [P0 - Blocker]

None confirmed in the tested public scope. Authenticated database behavior remains unverified and is not considered a pass.

### [P1 - High]

None confirmed in the tested public scope. End-to-end authentication and ledger persistence still require sign-off.

### [P2 - Polish]

#### P2-1: Response headers and footer disclose the PHP version

- **Local fix status:** `[FIXED LOCALLY — NOT DEPLOYED]`. PHP header removal and Docker/Apache version-suppression settings were added; the footer's PHP version claim was removed. Local PHP response checks found no `X-Powered-By`. Docker image behavior is not verified because Docker is unavailable.
- **Live re-verification:** Still present in production: `X-Powered-By: PHP/8.3.37` and `x-render-origin-server: Apache/2.4.71 (Debian)`; the live footer still says `PHP 8`.
- **URL:** `https://equityflow-web.onrender.com/index.php?page=login`
- **Steps:** Request the login page; inspect response headers and footer text.
- **Observed:** `X-Powered-By: PHP/8.3.37`; `x-render-origin-server: Apache/2.4.71 (Debian)`; footer says `PHP 8`.
- **Expected:** No PHP/server version disclosure in response headers or page footer.
- **Affected paths:** `Dockerfile`, `index.php`, `views/layout/footer.php`.
- **Root cause:** Runtime/Apache defaults expose version information, and the original footer hard-coded the PHP major version.

#### P2-2: Public home and validation messages are not fully localized

- **Local fix status:** `[FIXED LOCALLY — NOT DEPLOYED]`. Public/auth/legal and related ledger copy was moved to the Bangla/English catalogs; local catalog parity and the 40-case browser matrix passed. The live deployment still contains the original untranslated copy and validation message.
- **URL:** `https://equityflow-web.onrender.com/index.php?page=home` and `.../index.php?page=signup`
- **Steps:** Switch to English and inspect the home feature/how-it-works content; switch to Bangla, enter an invalid email in signup, and blur the field.
- **Observed:** English home retains Bangla feature headings/descriptions (for example, `Customers ও বাকির খাতা` and `গ্রাহক প্রতি বাকির হিসাব...`). In Bangla mode, the invalid-email message reads `Enter a valid email address (e.g. you@example.com).`
- **Expected:** User-visible strings follow the selected language.
- **Affected paths:** `views/home.php`, `views/auth/signup.php`, `views/auth/login.php`, `views/legal/privacy.php`, `views/legal/terms.php`, `lang/bn.php`, `lang/en.php`.
- **Root cause:** Several page and inline validation strings are literal text rather than translation keys.

#### P2-3: Footer claims “No JavaScript” although scripts are loaded

- **Local fix status:** `[FIXED LOCALLY — NOT DEPLOYED]`. The stale claim was removed locally; the live footer still shows it.
- **URL:** `https://equityflow-web.onrender.com/index.php?page=home`
- **Steps:** Inspect footer statement and page scripts.
- **Observed:** Footer says `CSS3 (No JavaScript)` while the shared header loads `assets/js/theme-init.js` and `assets/js/ui.js` for theme behavior and form enhancements.
- **Expected:** Footer accurately describes the application or the scripts are removed if the no-JavaScript claim is intended.
- **Affected paths:** `views/layout/footer.php`, `views/layout/header.php`, `assets/js/theme-init.js`, `assets/js/ui.js`.
- **Root cause:** Stale footer copy does not match the delivered page behavior.

## Test Data and Safety

- **`[QA-TEST]` data created:** 0 records.
- **Cleanup confirmation:** No test rows were created, so there were no `[QA-TEST]` rows to delete.
- No production account was created because the application has no user/account deletion flow, so complete cleanup after authenticated tests could not be guaranteed. Invalid-credential tests were also skipped because they can create/update login-attempt state.
- No XSS payload was sent to the production service. Static escaping/prepared-statement review is not equivalent to a dynamic security test.

## Environment and Evidence Notes

- Node.js `v24.21.0` available; Docker unavailable. Playwright Chromium installation succeeded; browser checks used the integrated Playwright browser.
- Browser matrix: 36 combinations across 3 public pages × 3 viewport widths × 2 languages × 2 themes; 0 horizontal-overflow findings and 0 failed network requests.
- Local source fixes are uncommitted and have not been pushed. The working tree includes those fixes and this report.
- Remaining sign-off blockers: authenticate with a disposable account that has a verified cleanup path; then test registration/duplicate/invalid login, session destruction, ledger CRUD/persistence/math, exports, and the OAuth callback with an authorized Google test account.
- Deployment configuration: keep the Render service on the Docker runtime using the repository `Dockerfile`; do not use `yarn start`. No Render environment-variable changes are expected for these fixes. The OAuth initiation used the expected callback URI `https://equityflow-web.onrender.com/index.php?page=google-callback`; no Google Cloud Console URI change is expected if that exact URI is already listed under the OAuth client's authorized redirect URIs.
- After reviewing the working tree, stage only the intended changed files, commit, and push the `main` branch to trigger Render deployment. Re-run the live header/footer/localization matrix after deployment before changing the Go-Live verdict.
