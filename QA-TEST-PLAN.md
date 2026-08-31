# EPA Booking Engine — v1.0 Release Candidate QA Test Plan

**Role:** Senior QA Engineer review, Feature Freeze phase.
**Scope:** Full regression + security + edge-case pass before client handoff.
**Out of scope by explicit instruction:** No code changes, no refactor, no new features. This document only.

---

## How to use this document

- Work through each table top to bottom. Check the box, write Pass/Fail and any notes in the blank columns you add during testing.
- `Priority`: **Critical** = blocks release if failing. **High** = must fix before release. **Medium** = should fix, can ship with a documented workaround. **Low** = cosmetic/nice-to-have.
- Total test cases in this plan: **233**.
- Section 12 lists which of these *must* be run on a real staging server (not just read through) before this is called Release Candidate.

---

## Table of Contents

1. Installation & Activation
2. Admin Settings
3. Booking Flow — Step 1 (Shabbat / Hebcal)
4. Booking Flow — Step 2 (Meals)
5. Booking Flow — Step 3 (Diners)
6. Booking Flow — Step 4 (Identification & Phone)
7. Booking Flow — Step 5 (Summary & Submit)
8. REST API
9. Checkout Controller / Handoff
10. WooCommerce — Cart & Dynamic Pricing
11. WooCommerce — Order Creation & Linking
12. Booking Status & Payment Status Sync
13. Booking Repository (Self-Healing)
14. Admin UI — Booking List & Columns
15. Admin UI — Search
16. Admin UI — Filters
17. Admin UI — Meta Boxes
18. Admin UI — Timeline
19. HPOS Compatibility
20. Security
21. Edge Cases & Recovery
22. Performance
23. Responsive & Browser Compatibility
24. Error Handling
25. Findings & Release Recommendation

---

## 1. Installation & Activation

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-001 | Installation | Fresh install, WooCommerce active | 1. Upload plugin to `wp-content/plugins/`. 2. Activate. | No PHP errors/warnings. Plugin appears in Plugins list as active. | Critical |
| QA-002 | Installation | Fresh install, WooCommerce inactive | 1. Deactivate WooCommerce first. 2. Activate EPA Booking Engine. | Activates cleanly, no fatal error referencing WC classes. | Critical |
| QA-003 | Installation | Activate, then activate WooCommerce after | 1. Activate EPA Booking Engine with WC off. 2. Activate WooCommerce. 3. Reload any admin screen. | WooCommerce integration (cart/order sync) becomes active without needing to reactivate EPA Booking Engine. | High |
| QA-004 | Installation | Deactivate / Reactivate | 1. Deactivate plugin. 2. Reactivate. | `epa_booking` CPT still registered, no data loss, rewrite rules flushed without error. | High |
| QA-005 | Installation | PHP version boundary | Install on PHP 7.4 (declared minimum). | No syntax errors, plugin loads. | High |
| QA-006 | Installation | Uninstall/delete plugin | Delete plugin files via wp-admin (not deactivate). | No fatal errors on other admin screens afterward; existing `epa_booking` posts remain in the database (no uninstall.php deletes data). | Medium |
| QA-007 | Installation | Multisite (if applicable) | Activate network-wide on a multisite install. | No fatal errors; shortcode and REST route work per-site. | Medium |

---

## 2. Admin Settings

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-008 | Settings | Settings page loads | Go to **EPA Booking** in wp-admin menu. | Page loads with 5 tabs: General, Meals & Pricing, Shabbat Settings, Texts/Labels, WooCommerce. | Critical |
| QA-009 | Settings | Tab switching | Click each tab. | Correct panel shows/hides; no page reload; previously entered unsaved data in other tabs is preserved (all tabs are one form). | High |
| QA-010 | Settings | Save without changes | Open settings, click Save immediately. | Saves successfully, no errors, values unchanged. | High |
| QA-011 | Settings | Change currency symbol | Set currency to `$`, save, view shortcode page. | New currency shows in meal cards, summary, and total. | High |
| QA-012 | Settings | Change booking form title | Change "Booking Form Title", save. | New title renders above Step 1 on the front-end. | Medium |
| QA-013 | Settings | Disable a meal | Untick "Enabled" for Shabbat Lunch, save. | Meal card disappears entirely from Step 2 on a fresh page load; cannot be selected; excluded from price calc. | Critical |
| QA-014 | Settings | Re-enable a meal | Re-tick "Enabled", save. | Meal reappears on next page load. | High |
| QA-015 | Settings | Change meal price | Change Friday Night Dinner adult price to 100, save, run a booking. | New price reflected in card, summary, REST total, and WooCommerce cart line item. | Critical |
| QA-016 | Settings | Set price to 0 | Set a meal's adult price to 0, save. | Accepted (no error); total calculates correctly with the 0 component. | Medium |
| QA-017 | Settings | Set negative price via manipulated request | Submit settings form with a negative price value (e.g. via browser devtools). | Sanitizer clamps to 0 (`max(0, (float)...)`), not stored as negative. | High |
| QA-018 | Settings | Change Shabbat count | Set "Number of Future Shabbatot" to 1, save. | Only 1 Shabbat card shown on Step 1. | High |
| QA-019 | Settings | Shabbat count boundary — below min | Attempt to set count to 0. | Sanitizer clamps to minimum 1. | Medium |
| QA-020 | Settings | Shabbat count boundary — above max | Attempt to set count to 15. | Sanitizer clamps to maximum 10. | Medium |
| QA-021 | Settings | Switch Diaspora → Israel | Change mode, save, load booking page, inspect Hebcal request in Network tab. | Request URL contains `i=on` instead of `i=off`. | Critical |
| QA-022 | Settings | Edit every text field | Change each of the 19+ text fields in Texts/Labels to a custom string, save. | Every changed string appears correctly on the corresponding front-end element. | High |
| QA-023 | Settings | Leave a text field blank | Clear a text field entirely, save. | Falls back to the default value (not stored as empty string) per `sanitize_texts()` logic. | Medium |
| QA-024 | Settings | WooCommerce tab — correct product configured | Enter product ID 311 (or the real configured ID), save. | Status line shows "WooCommerce is active. Bookings will be added to cart against: [Product Name] (ID 311)." | Critical |
| QA-025 | Settings | WooCommerce tab — invalid product ID | Enter a non-existent product ID (e.g. 999999), save. | Status line shows a red warning that the product ID doesn't resolve. | High |
| QA-026 | Settings | WooCommerce tab — WooCommerce inactive | Deactivate WooCommerce, reload settings page. | Status line shows "WooCommerce is not active" warning instead of a PHP error. | High |
| QA-027 | Settings | Non-admin access attempt | Log in as an Editor or Author, try to navigate directly to the settings page URL. | Access denied / redirected — `manage_options` capability enforced. | Critical |
| QA-028 | Settings | Settings persist across requests | Save settings, log out, log back in, reload settings. | All saved values still present (no cache/session artifact). | High |

---

## 3. Booking Flow — Step 1 (Shabbat / Hebcal)

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-029 | Booking Flow | Page loads with shortcode | Add `[epa_booking_engine]` to a page, view it. | 5-step wizard renders; Step 1 active; assets (CSS/JS/intl-tel-input) loaded only on this page. | Critical |
| QA-030 | Booking Flow | Assets not loaded elsewhere | View any other page/post without the shortcode. | `booking.css`/`booking.js`/intl-tel-input assets are **not** enqueued. | High |
| QA-031 | Booking Flow | Shabbat cards populate | Load Step 1. | Correct number of Shabbat cards appear (per settings), each with Parasha name + date range. | Critical |
| QA-032 | Booking Flow | Parasha name correct (Diaspora) | With mode = Diaspora, compare displayed Parasha to Hebcal.com for the same Saturday. | Matches; date range format is `dd-dd/mm/yyyy` (or `dd/mm-dd/mm/yyyy` across month boundary). | High |
| QA-033 | Booking Flow | Parasha name correct (Israel) | Switch to Israel mode, reload. | Different Parasha (where applicable) matches Israel's reading schedule. | High |
| QA-034 | Booking Flow | Year-boundary Shabbatot | Test in late December with count=3+. | Both current and next year fetched; no blank/undefined Parasha names. | High |
| QA-035 | Booking Flow | Select a Shabbat | Click a Shabbat card. | Card highlighted gold/active; error (if any) clears; summary updates. | Critical |
| QA-036 | Booking Flow | Change selection | Click a different Shabbat card after selecting one. | Only the newly clicked card stays active; previous one deselects. | High |
| QA-037 | Booking Flow | Advance without selecting | Click Next without picking a Shabbat. | Blocked; friendly error shown under the Shabbat options; no alert() popup. | Critical |
| QA-038 | Booking Flow | Hebcal API unreachable | Block `hebcal.com` via hosts file / devtools network blocking, reload page. | Friendly error message shown ("Could not load Shabbat dates..."), no unhandled JS exception in console. | High |
| QA-039 | Booking Flow | Hebcal returns malformed data | Simulate a non-JSON or error response (via devtools network override). | Caught gracefully, same friendly error path as QA-038. | Medium |

---

## 4. Booking Flow — Step 2 (Meals)

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-040 | Booking Flow | Select one meal | Click "Select" on Friday Night Dinner. | Card turns active/gold, button text becomes "✓ Selected". | Critical |
| QA-041 | Booking Flow | Select both meals | Select both meal cards. | Both active; summary shows both meal names, combined price. | Critical |
| QA-042 | Booking Flow | Deselect a meal | Click the selected button again. | Reverts to unselected state, button text back to "Select". | High |
| QA-043 | Booking Flow | Advance with no meal selected | Click Next with zero meals selected. | Blocked with friendly error. | Critical |
| QA-044 | Booking Flow | Only one meal enabled in settings | Disable one meal in settings, reload Step 2. | Only the enabled meal's card shows. | High |
| QA-045 | Booking Flow | Price shown matches settings | Compare displayed Adult/Child price on card to Settings → Meals & Pricing values. | Exact match, correct currency symbol. | Critical |
| QA-046 | Booking Flow | Meal price with decimals | Set a price to e.g. 87.50 in settings, reload. | Displays and calculates correctly with the decimal. | Medium |

---

## 5. Booking Flow — Step 3 (Diners)

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-047 | Booking Flow | Default values | Load Step 3 fresh. | Adults = 1, Children = 0. | High |
| QA-048 | Booking Flow | Increase adults | Change Adults to 5. | Summary total recalculates immediately. | Critical |
| QA-049 | Booking Flow | Zero adults, some children | Set Adults = 0, Children = 2. | Allowed (total guests ≥ 1 satisfied by children). | High |
| QA-050 | Booking Flow | Zero adults and zero children | Set both to 0, click Next. | Blocked, friendly error "add at least one diner". | Critical |
| QA-051 | Booking Flow | Negative number typed | Type `-5` into Adults. | Clamped to 0 by `clampGuestValue()`, not allowed negative. | High |
| QA-052 | Booking Flow | Non-numeric input | Type letters into the Adults field (where browser allows via paste). | Clamped/parsed to 0, not NaN, not crashing summary calc. | Medium |
| QA-053 | Booking Flow | Very large guest count | Set Adults = 500. | Accepted, price calculates correctly (no overflow/rounding issue), no artificial cap enforced (confirm this is acceptable business-wise). | Medium |

---

## 6. Booking Flow — Step 4 (Identification & Phone)

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-054 | Booking Flow | Empty first/last name | Leave blank, click Next. | Both blocked individually with distinct friendly errors. | Critical |
| QA-055 | Booking Flow | Invalid email formats | Try `abc`, `abc@`, `abc@test`, `@test.com`. | All rejected with "invalid email" message. | Critical |
| QA-056 | Booking Flow | Valid email | Enter `test@example.com`. | Error clears, allowed to proceed. | High |
| QA-057 | Booking Flow | Phone — flags render, names readable | Open the country dropdown. | Flags and country names both clearly visible (post CSS fix), no white-on-white text. | Critical |
| QA-058 | Booking Flow | Phone — default country | Load Step 4 with no prior browser-language signal. | Georgia (GE) preselected. | High |
| QA-059 | Booking Flow | Phone — browser language hint | Set browser language to `he-IL`, reload. | Israel preselected instead of Georgia. | Medium |
| QA-060 | Booking Flow | Phone — manual country change | Select a different country from the dropdown. | Flag/prefix updates; validation now runs against the newly selected country. | Critical |
| QA-061 | Booking Flow | Phone — valid Israeli number | Select Israel, type `0502589383`. | Validates as valid once utils.js loaded; no error shown. | Critical |
| QA-062 | Booking Flow | Phone — valid Georgian number | Select Georgia, type a valid local mobile number. | Validates as valid. | Critical |
| QA-063 | Booking Flow | Phone — invalid number | Type `123`. | Blocked with "invalid phone number" friendly message (once utils.js loaded). | Critical |
| QA-064 | Booking Flow | Phone — letters in field | Type `abc123`. | Blocked, whether or not utils.js has loaded (fallback validation also rejects letters). | High |
| QA-065 | Booking Flow | Phone — empty | Leave blank, click Next. | Blocked with "phone required" message (distinct from "invalid"). | Critical |
| QA-066 | Booking Flow | Phone — utils.js not yet loaded | Throttle network so utils.js is still loading when Next is clicked. | Falls back to basic validation (7+ digits, no letters) rather than blocking everything or accepting everything. | High |
| QA-067 | Booking Flow | Phone — utils.js 404 / blocked entirely | Block the utils.js URL via devtools request blocking, fill form, submit. | Fallback validation applies for the whole session; booking still completable with a plausible number. | High |
| QA-068 | Booking Flow | Phone — PHONE_DEBUG flag | Inspect shipped `booking.js`. | `PHONE_DEBUG = false`; no console output during normal use. | High |
| QA-068A | Booking Flow | Clear error on edit | Trigger any Step 4 error, then start typing in that field. | Error clears immediately on input, before re-validating. | Medium |

---

## 7. Booking Flow — Step 5 (Summary & Submit)

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-069 | Booking Flow | Summary accuracy | Complete Steps 1–4 with known values, reach Step 5. | Shabbat, meals, adults, children, total all match exactly what was selected. | Critical |
| QA-070 | Booking Flow | Total recalculates live | Go back to Step 3, change guest count, return to Step 5. | Total updates correctly, no stale cached value. | High |
| QA-071 | Booking Flow | Submit button single-fire | Click "Confirm Booking" once. | One booking created, one redirect/response — not double-processed. | Critical |
| QA-072 | Booking Flow | Double-click Submit | Rapidly double/triple-click "Confirm Booking". | Only one booking created; button disables after first click (`els.submitBtn.disabled = true`). | Critical |
| QA-073 | Booking Flow | Submit with WooCommerce active | Complete and submit a valid booking. | Redirects to WooCommerce checkout with correct product/price in cart. | Critical |
| QA-074 | Booking Flow | Submit with WooCommerce inactive | Deactivate WooCommerce, complete and submit. | Booking saved, inline "thank you" placeholder shown instead of a redirect, no error. | Critical |
| QA-075 | Booking Flow | Back button after submit | After successful submission/redirect, click browser Back. | Does not re-submit the form; front-end doesn't duplicate the booking. | High |

---

## 8. REST API

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-076 | REST API | Valid request via UI | Submit a normal booking through the wizard. | `POST /wp-json/epa-booking-engine/v1/submit` returns 200 with `success:true`, `booking_id`, `reference`, `total`, `currency`, `checkout_url`. | Critical |
| QA-077 | REST API | Missing nonce | Send the same request via curl/Postman without `X-WP-Nonce` header. | 403, `epa_booking_invalid_nonce` error, no booking created. | Critical |
| QA-078 | REST API | Invalid/expired nonce | Send with a garbage or stale nonce value. | 403, same error, no booking created. | Critical |
| QA-079 | REST API | Missing required field | Omit `email` from the JSON body. | 400-level error from the REST args schema (required field missing), no booking created. | High |
| QA-080 | REST API | Malformed JSON body | Send invalid JSON as the request body. | REST server returns its own parse error, no PHP fatal. | Medium |
| QA-081 | REST API | Tampered total | Submit with a `total` field manually altered in the request (if present) or verify total isn't accepted from client at all. | Server recomputes total server-side from settings; client-sent value (if any) is ignored. | Critical |
| QA-082 | REST API | Tampered/unknown meal key | Submit `meals: ["free_vip_dinner"]` (a key that doesn't exist). | Filtered out server-side (`array_intersect` against known pricing keys); if result is empty, "at least one meal" error returned. | Critical |
| QA-083 | REST API | Disabled meal submitted | Disable a meal in settings, then submit a request still referencing that meal key. | Server-side filtering excludes it from pricing (matches only currently-enabled meals). | High |
| QA-084 | REST API | Zero diners | Submit `adults:0, children:0`. | 400 error "at least one diner required", no booking created. | Critical |
| QA-085 | REST API | Missing country_code | Submit without `country_code` field. | Accepted (field is optional/not required); booking saved with empty `country_code` meta. | Medium |
| QA-086 | REST API | Malformed country_code | Submit `country_code: "<script>"` or `"123"`. | Sanitizer regex (`/^[A-Z]{2}$/`) rejects it, stored as empty string, no error/injection. | High |
| QA-087 | REST API | Repeated identical submissions | Submit the exact same payload 3 times in a row. | 3 separate bookings created (no idempotency key) — confirm this is accepted business behavior, not a bug. | Medium |
| QA-088 | REST API | Wrong HTTP method | Send a GET request to the submit endpoint. | 404/405 — route only registered for POST (`WP_REST_Server::CREATABLE`). | Medium |
| QA-089 | REST API | SQL injection attempt in text fields | Submit `first_name: "'; DROP TABLE wp_posts; --"`. | Sanitized via `sanitize_text_field()`, stored as harmless text, no SQL executed (all DB access via `$wpdb->prepare()`/WP APIs). | Critical |
| QA-090 | REST API | XSS attempt in text fields | Submit `first_name: "<script>alert(1)</script>"`. | Stripped/escaped on input and on every output (admin columns, meta boxes) via `sanitize_text_field()` + `esc_html()`. | Critical |

---

## 9. Checkout Controller / Handoff

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-091 | Checkout | checkout_url shape | Inspect REST response after a valid submit (WooCommerce active, product valid). | `checkout_url` points to the **same site**, with `?epa_booking={id}&epa_booking_token={nonce}` — not directly to `/checkout/`. | Critical |
| QA-092 | Checkout | Handoff redirects correctly | Follow the returned `checkout_url` in a browser. | Browser is redirected again, ending on WooCommerce's real `/checkout/` page with the correct item in cart. | Critical |
| QA-093 | Checkout | Cart is emptied first | Add an unrelated product to cart manually, then complete a booking. | Cart is emptied before the booking product is added — only the booking item remains. | High |
| QA-094 | Checkout | Correct price in cart | Complete a booking with a known total, inspect the cart line item price. | Matches server-computed total exactly, not the product's own catalog price. | Critical |
| QA-095 | Checkout | Booking summary visible in cart | View the WooCommerce cart page after handoff. | Shabbat, Meals, Adults, Children shown under the line item. | High |
| QA-096 | Checkout | Tampered booking ID in URL | Manually edit `epa_booking` query param to a different (valid) booking ID, keeping the old token. | Nonce verification fails (token is scoped to the original booking ID) — invalid link error shown, not the wrong booking's data. | Critical |
| QA-097 | Checkout | Non-existent booking ID | Use `?epa_booking=999999999&epa_booking_token=anything`. | 404 "Booking not found", no PHP error. | High |
| QA-098 | Checkout | Missing token entirely | Visit `?epa_booking={valid_id}` with no token param. | 403 "invalid or expired" error, not silently proceeding. | Critical |
| QA-099 | Checkout | Reopen handoff link after order exists | Complete checkout fully, then revisit the exact same handoff URL. | Redirects straight to checkout (no duplicate cart-add), per the `_wc_order_id` already-set check. | High |
| QA-100 | Checkout | Configured product missing/deleted | Delete or trash the configured WooCommerce product, then complete a booking. | `checkout_url` returns null (filter declines); front-end falls back to the inline "thank you" placeholder — no redirect to a broken cart. | Critical |
| QA-101 | Checkout | Product out of stock / not purchasable | Set the configured product to "Out of stock" (with stock management preventing purchase). | Cart-add fails gracefully in the handoff controller; customer sees an error page rather than a silently empty cart proceeding to checkout. | High |

---

## 10. WooCommerce — Cart & Dynamic Pricing

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-102 | WooCommerce | Product catalog price untouched | Check the product's own price in WooCommerce before and after several bookings of different totals. | Catalog price never changes — only the cart line item's runtime price is overridden. | Critical |
| QA-103 | WooCommerce | Price override survives cart recalculation | Apply a WooCommerce coupon (if any exist) or trigger a cart recalculation. | Booking price remains correct after `woocommerce_before_calculate_totals` re-runs. | Medium |
| QA-104 | WooCommerce | Quantity always 1 | Complete a booking for 10 adults. | Cart line item quantity is 1 (price already reflects headcount), not 10. | High |
| QA-105 | WooCommerce | Line item meta on the actual order | Complete checkout, open the resulting Order in wp-admin. | Line item shows Shabbat/Meals/Adults/Children as visible meta; `_epa_booking_id`/`_epa_booking_reference` present but hidden (underscore-prefixed). | High |

---

## 11. WooCommerce — Order Creation & Linking

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-106 | WooCommerce | Order created natively | Complete checkout with a test payment method (e.g. Cash on Delivery). | A real WooCommerce Order is created through WooCommerce's own checkout process — plugin never calls `wc_create_order()` directly. | Critical |
| QA-107 | WooCommerce | Bidirectional link — order side | Open the created Order, check Custom Fields / order meta. | `_epa_booking_id` matches the booking's post ID. | Critical |
| QA-108 | WooCommerce | Bidirectional link — booking side | Open the linked Booking in **EPA Booking → Bookings**. | `_wc_order_id` meta matches the Order ID; WooCommerce Order meta box shows the order. | Critical |
| QA-109 | WooCommerce | Classic checkout | Complete checkout using the classic (shortcode-based) Checkout page, if the theme uses one. | Order created and linked correctly. | High |
| QA-110 | WooCommerce | Block-based checkout | Complete checkout using the Cart & Checkout blocks, if active. | Order created and linked correctly (confirms `woocommerce_checkout_order_created` fires for both paths). | High |
| QA-111 | WooCommerce | Booking status transitions on order creation | Immediately after order creation (before any payment action). | Booking status becomes `order_created`. | Critical |
| QA-112 | WooCommerce | Guest checkout (no account) | Complete checkout without logging in / creating an account. | Order and booking link work identically to a logged-in customer. | High |
| QA-113 | WooCommerce | Logged-in customer checkout | Complete checkout while logged into a customer account. | Same result as guest checkout; no different code path breaks the link. | Medium |

---

## 12. Booking Status & Payment Status Sync

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-114 | Status Sync | Order → Processing | Change Order status to Processing in wp-admin. | Booking status → `confirmed`. | Critical |
| QA-115 | Status Sync | Order → Completed | Change Order status to Completed. | Booking status → `confirmed` (same mapping as Processing). | High |
| QA-116 | Status Sync | Order → On-hold | Change Order status to On-hold. | Booking status → `order_created` (unchanged from creation). | Medium |
| QA-117 | Status Sync | Order → Cancelled | Cancel the Order. | Booking status → `cancelled`. | Critical |
| QA-118 | Status Sync | Order → Refunded | Issue a full refund on the Order. | Booking status → `refunded`; `payment_status` → `refunded`. | Critical |
| QA-119 | Status Sync | Order → Failed | Force a Failed status (e.g. failed payment gateway). | Booking status → `payment_failed`. | High |
| QA-120 | Status Sync | Payment complete fires separately | Mark payment complete via a gateway that calls `woocommerce_payment_complete`. | `payment_status` → `paid`, independent of the general status-changed mapping. | Critical |
| QA-121 | Status Sync | Manual override in admin | Open a booking, manually change "Booking Status" dropdown to Cancelled, save. | Booking record updates; **the linked WooCommerce Order status is NOT changed** (one-directional by design) — confirm the help text says so. | High |
| QA-122 | Status Sync | Sync Status button | Manually desync a booking (e.g. via QA-121), then click "Sync Status" in the WooCommerce meta box. | Booking status/payment_status are re-read from the real Order and corrected. | High |

---

## 13. Booking Repository (Self-Healing)

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-123 | Repository | Normal fast path | View a booking with an intact `_wc_order_id`. | Order found and displayed immediately, no extra queries needed. | High |
| QA-124 | Repository | Order-level meta fallback | Manually clear a booking's `_wc_order_id` meta (staging only) while the Order's own `_epa_booking_id` meta is intact. | Repository finds the order via `wc_get_orders()` meta search and **repairs** `_wc_order_id` automatically on that view. | Critical |
| QA-125 | Repository | Order-item-meta fallback | Simulate a case where only the line-item-level `_epa_booking_id` exists (order-level write never completed). | Repository falls back to the `wp_woocommerce_order_itemmeta` query and still finds + repairs the link. | Critical |
| QA-126 | Repository | Repair persists | After QA-124/QA-125 trigger a repair, reload the booking screen again. | `_wc_order_id` is now set — the fast path is used, no repeated fallback queries. | High |
| QA-127 | Repository | Truly orphaned booking | Set `_wc_order_id` to a non-existent order ID with no matching `_epa_booking_id` anywhere. | `is_orphaned()` returns true; UI shows "Orphaned booking" / "Order missing" badges, not a silent blank. | High |
| QA-128 | Repository | No table prefix assumptions | Confirm (via code read or a non-`wp_`-prefixed test install) that the item-meta fallback query works regardless of `$wpdb->prefix`. | Query uses `$wpdb->prefix` dynamically, not a hardcoded `wp_` string. | Medium |
| QA-129 | Repository | HPOS + fallback query | With HPOS enabled, trigger the item-meta fallback scenario. | Still resolves correctly — order items/item meta tables are unaffected by HPOS. | High |

---

## 14. Admin UI — Booking List & Columns

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-130 | Admin UI | List screen columns | Open **EPA Booking → Bookings**. | Columns are exactly: Booking #, Reference, Customer, Phone, Shabbat, Guests, Total, Payment, Booking Status, WooCommerce Order, Created — no default Title/Date columns. | Critical |
| QA-131 | Admin UI | Booking # is a working link | Click the number in the Booking # column. | Navigates to `post.php?post={id}&action=edit`. | Critical |
| QA-132 | Admin UI | Reference is a working link | Click the value in the Reference column. | Same destination as QA-131. | Medium |
| QA-133 | Admin UI | Row actions present | Hover over a row. | "Open Booking", "Open WooCommerce Order" (if linked), "Copy Reference", and Trash are shown — no "Quick Edit". | High |
| QA-134 | Admin UI | Copy Reference | Click "Copy Reference". | Reference copied to clipboard; brief "Copied!" feedback shown. | Medium |
| QA-135 | Admin UI | Status badges — colors | Compare badge colors against the spec (Pending=Orange, Confirmed=Green, Cancelled=Red, Refunded=Gray, Paid=Green, Payment Pending=Yellow, Failed=Red). | Colors match exactly for every state you can produce. | High |
| QA-136 | Admin UI | Sort by Created | Click the "Created" column header. | List sorts ascending/descending by creation date correctly. | Medium |
| QA-137 | Admin UI | Bulk actions | Open the bulk actions dropdown. | Generic "Edit" bulk action is absent; "Move to Trash" still present. | Low |
| QA-138 | Admin UI | Edit screen has no Title/Editor/Media | Open any booking for editing. | No Title field, no Classic/Block editor content box, no "Add Media" button — only the 5 meta boxes. | Critical |
| QA-139 | Admin UI | "Add New" booking | Click "Add New" under the Bookings menu. | Doesn't crash; shows an (expected) near-empty screen since bookings aren't meant to be created manually — confirm this is acceptable, not a broken-looking error state. | Low |

---

## 15. Admin UI — Search

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-140 | Search | Search by exact reference | Search `EPA-123` (a real booking ID). | Returns exactly that booking. | Critical |
| QA-141 | Search | Search by first name | Search a known customer's first name. | Returns matching booking(s). | High |
| QA-142 | Search | Search by full name (first + last) | Search `John Smith`. | Matches a booking with first_name=John, last_name=Smith even though no single meta field contains the full phrase. | High |
| QA-143 | Search | Search by phone | Search a stored phone number (E.164 or partial). | Returns matching booking(s). | High |
| QA-144 | Search | Search by email | Search a stored email address. | Returns matching booking(s). | High |
| QA-145 | Search | Search by WooCommerce order number | Search a numeric order ID linked to a booking. | Returns the matching booking. | Medium |
| QA-146 | Search | Search with no matches | Search a nonsense string. | Empty result set, no error. | Medium |
| QA-147 | Search | Search + filter combined | Apply a status filter and a search term together. | Both conditions apply (AND), correct narrowed result set. | Medium |

---

## 16. Admin UI — Filters

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-148 | Filters | Filter by Booking Status | Select "Confirmed" from the dropdown. | Only confirmed bookings shown. | Critical |
| QA-149 | Filters | Filter by Payment Status | Select "Paid". | Only paid bookings shown. | High |
| QA-150 | Filters | Filter by Payment Status = Failed | Select "Failed" from the Payment Status dropdown. | **Known finding**: no booking will ever match, since `payment_status` is never actually set to `failed` anywhere in the codebase (only `unpaid`/`paid`/`refunded` are assigned) — confirm whether this is acceptable or should be corrected. | Low |
| QA-151 | Filters | Filter by Shabbat date | Select a specific Shabbat from the dropdown. | Only bookings for that date shown. | High |
| QA-152 | Filters | Native "Date" (month) filter | Use WordPress's built-in month/year dropdown. | Filters by booking creation date correctly. | Medium |
| QA-153 | Filters | Combine multiple filters | Apply Status + Payment Status + Shabbat together. | All three apply as AND conditions. | Medium |
| QA-154 | Filters | Clear filters | Reset all dropdowns to "All". | Full list returns. | Low |

---

## 17. Admin UI — Meta Boxes

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-155 | Meta Boxes | Booking Details box | Open a booking. | Shows ID, Reference, Booking Status (editable), Payment Status (editable), WooCommerce Order, Creation Date, Last Update. | Critical |
| QA-156 | Meta Boxes | Change Booking Status via dropdown | Change and save. | Persists; fires `epa_booking_engine_booking_status_changed`; does not touch the WooCommerce order. | Critical |
| QA-157 | Meta Boxes | Change Payment Status via dropdown | Change and save. | Persists correctly. | High |
| QA-158 | Meta Boxes | All other fields read-only | Attempt to find any editable field besides the two status dropdowns. | None exist — Customer/Reservation data is plain text, no inputs. | Critical |
| QA-159 | Meta Boxes | Save handler ignores extra POST data | Manually craft a form submission with extra fields (e.g. a fake `first_name` field) via devtools. | Save handler only reads `epa_booking_status`/`epa_payment_status` — nothing else is processed or stored. | High |
| QA-160 | Meta Boxes | Customer box | Check First Name, Last Name, Phone, Email display correctly, including the country code next to phone. | Matches stored data exactly. | High |
| QA-161 | Meta Boxes | Reservation box | Check Shabbat, Parasha, Meals, Adults, Children, Total Guests, Total Price, Currency. | All values correct; Parasha correctly split out from the combined `shabbat_label` string. | Critical |
| QA-162 | Meta Boxes | Reservation box — disabled meal from an old booking | View an old booking whose meal has since been disabled in settings. | Meal name still displays correctly (reads from full settings, not filtered pricing). | Medium |
| QA-163 | Meta Boxes | WooCommerce box — order-error notice | Trigger an orphaned state (QA-127). | Meta box shows a distinct "orphaned" message vs. the normal "not checked out yet" message. | High |
| QA-164 | Meta Boxes | Open Order / Open Checkout buttons | Verify the correct one of the two buttons appears depending on whether an order exists yet. | Only one shows at a time, and it links correctly. | High |
| QA-165 | Meta Boxes | Nonce on status save | Attempt to save the post form with the nonce field stripped (via devtools). | Save handler silently ignores the status change (returns early), no fatal error. | Critical |

---

## 18. Admin UI — Timeline

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-166 | Timeline | Fresh booking, no order yet | Open a booking with no WooCommerce order. | Shows "Booking Created" (reached) + "Checkout Started" (pending). | High |
| QA-167 | Timeline | Order created | Booking with a linked, unpaid order. | "Order Created" marked reached with a real timestamp from the Order's own `date_created`. | High |
| QA-168 | Timeline | Payment completed | Booking with a paid order. | "Payment Completed" reached, timestamp from `get_date_paid()`. | High |
| QA-169 | Timeline | Cancelled | Booking with a cancelled order. | "Cancelled" step reached. | Medium |
| QA-170 | Timeline | Disclaimer text present | Read the bottom of the Timeline box. | States clearly this is reconstructed from current status, not a full audit log. | Medium |

---

## 19. HPOS Compatibility

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-171 | HPOS | Compatibility declared | Go to WooCommerce → Settings → Advanced → Features, check plugin compatibility table. | EPA Booking Engine listed as HPOS-compatible. | Critical |
| QA-172 | HPOS | Full flow with HPOS enabled | Enable "High-Performance Order Storage", run a complete booking → checkout → payment flow. | Everything in sections 9–13 still works identically. | Critical |
| QA-173 | HPOS | Order edit links under HPOS | Click "Open Order" from booking admin with HPOS on. | Links to the correct HPOS order-edit URL (`get_edit_order_url()`), not a broken `post.php?post=` link. | Critical |
| QA-174 | HPOS | Order search/repository under HPOS | Trigger QA-124/QA-125 with HPOS enabled. | `wc_get_orders()` and the order-items SQL fallback both still work (order items tables are legacy-format regardless of HPOS). | High |
| QA-175 | HPOS | Sync/back with legacy storage after testing HPOS | Toggle HPOS off again (compatibility mode / sync). | No data loss for bookings or their linked orders. | Medium |

---

## 20. Security

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-176 | Security | REST nonce enforced | Repeat of QA-077/078 — confirm no booking is ever created without a valid `wp_rest` nonce. | Enforced. | Critical |
| QA-177 | Security | Checkout handoff nonce scoped per booking | Repeat QA-096 — confirm a token can't be reused for a different booking ID. | Enforced. | Critical |
| QA-178 | Security | Admin status-save nonce | Repeat QA-165. | Enforced. | Critical |
| QA-179 | Security | Sync Status nonce | Attempt to hit the `admin-post.php?action=epa_booking_sync_status` URL without a valid `_wpnonce`. | 403 "not allowed", no status change occurs. | Critical |
| QA-180 | Security | Settings page nonce | Attempt to POST to `options.php` for this plugin's option group without the Settings API's own nonce. | Rejected by WordPress core's own settings nonce check. | Critical |
| QA-181 | Security | Capability — Settings page | Confirm only users with `manage_options` can view/save Settings (QA-027). | Enforced. | Critical |
| QA-182 | Security | Capability — Booking edit/status change | Confirm `current_user_can('edit_post', $booking_id)` blocks users without edit rights from changing status. | Enforced. | Critical |
| QA-183 | Security | Capability — who can *view* bookings | Log in as an Author or Editor (not Administrator). Check if they can see the Bookings list and customer PII (name/phone/email). | **Known finding**: CPT uses default `'post'` capability type with no custom capability restriction — any role with `edit_posts` can view all customer PII. Confirm whether this matches the client's intended access model. | Medium |
| QA-184 | Security | SQL injection — search box | Search `' OR '1'='1` and similar payloads in the Bookings search box. | No error, no unintended results — all queries via `WP_Query`/`$wpdb->prepare()`. | Critical |
| QA-185 | Security | SQL injection — filters | Manually craft a filter query string with SQL-like payloads in `epa_filter_status` etc. | Value only used in a `meta_query` value slot (parameterized), never concatenated into raw SQL. | Critical |
| QA-186 | Security | XSS — every text setting field | Enter `<script>alert(1)</script>` into every Settings text field (form title, messages, labels), save, view front-end. | Escaped on output everywhere (`esc_html()`), never executes. | Critical |
| QA-187 | Security | XSS — booking data fields | Submit a booking with `<img src=x onerror=alert(1)>` as first/last name. | Sanitized on input (`sanitize_text_field()` strips tags) and escaped again on every admin display. | Critical |
| QA-188 | Security | REST permission model | Confirm the `/submit` route intentionally uses `permission_callback: '__return_true'` (public) but is still protected by the internal nonce check. | Documented, intentional; verify no other route was accidentally left equally open without the nonce check. | High |
| QA-189 | Security | Direct file access | Request `wp-content/plugins/epa-booking-engine/includes/class-rest.php` directly in a browser. | Blocked / blank (every file checks `ABSPATH` and exits). | High |
| QA-190 | Security | Invalid input types to REST args | Send `adults: "not-a-number"`, `meals: "not-an-array"`. | REST args schema/type coercion handles or rejects gracefully, no PHP fatal (`(int)`/`(array)` casts throughout). | High |
| QA-191 | Security | Rate limiting / spam | Script 50 rapid submissions from one IP. | **Known gap**: no rate limiting exists at the plugin level. Confirm this is an accepted risk or needs a hosting/WAF-level mitigation before launch. | Medium |
| QA-192 | Security | Anonymous nonce strength | Review (don't "fix") — anonymous/logged-out nonces are inherently weaker than logged-in ones in WordPress. | Documented as an accepted architectural tradeoff, not a plugin bug. | Low |
| QA-193 | Security | Vendor library integrity | Confirm `assets/vendor/intl-tel-input/` files match the official v18.5.3 release (no tampering). | Matches; note this is a manually-vendored dependency with no auto-update — flag as an ongoing maintenance responsibility. | Medium |

---

## 21. Edge Cases & Recovery

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-194 | Edge Cases | Refresh mid-wizard | Refresh the browser on Step 3. | Wizard resets to Step 1 (no client-side persistence) — confirm this is acceptable, not a data-loss "bug". | Medium |
| QA-195 | Edge Cases | Back button mid-wizard | Use browser Back while on Step 4. | Navigates away from the page entirely (no server-side state to preserve) — same as above. | Low |
| QA-196 | Edge Cases | Double-click Submit | Repeat of QA-072 — confirmed here as an edge case too. | One booking only. | Critical |
| QA-197 | Edge Cases | Invalid REST request shapes | Repeat of QA-079/080/088/190 grouped. | All handled gracefully. | High |
| QA-198 | Edge Cases | Missing nonce | Repeat of QA-077. | Blocked. | Critical |
| QA-199 | Edge Cases | WooCommerce disabled mid-session | Start a booking with WC active, deactivate WC in another tab before submitting. | Submit still succeeds; booking saved; falls back to inline placeholder since the filter no longer resolves a checkout_url. | High |
| QA-200 | Edge Cases | Product ID doesn't exist | Repeat of QA-100. | Graceful fallback. | Critical |
| QA-201 | Edge Cases | Product deleted after a booking already checked out once | Complete one booking successfully, then delete the product, attempt a second booking. | First booking/order unaffected; second booking falls back to placeholder gracefully. | High |
| QA-202 | Edge Cases | Checkout abandoned/cancelled | Reach WooCommerce checkout via handoff, then navigate away without paying. | Booking remains at `order_created` or `pending_payment` depending on how far they got; no crash; can revisit later. | High |
| QA-203 | Edge Cases | Payment failed at gateway | Use a test gateway configured to fail. | Booking status → `payment_failed`; order visible in admin for manual follow-up. | High |
| QA-204 | Edge Cases | Refund after full payment | Refund a completed/paid order. | Booking + payment status both update to `refunded`. | High |
| QA-205 | Edge Cases | Cancelled after payment | Cancel an order that was already marked Processing/paid. | Booking status → `cancelled`; confirm whether `payment_status` should also change (verify current behavior, note as a judgment call rather than assuming a bug). | Medium |
| QA-206 | Edge Cases | Session/cookie lost between REST submit and handoff | Clear cookies in devtools between Step 5 submit and following the returned `checkout_url`. | WooCommerce cart won't have the expected session; verify the failure mode is a clear error, not silent data loss. | High |
| QA-207 | Edge Cases | Cookies disabled entirely | Disable cookies in the browser, attempt the full flow. | WooCommerce cart/session cannot function at all (a WooCommerce-wide limitation, not specific to this plugin) — confirm the customer sees a sensible error rather than a blank/broken page. | Medium |
| QA-208 | Edge Cases | Mobile viewport | Run the full flow on a real mobile device or emulated narrow viewport. | Layout responsive per existing CSS; phone dropdown usable with touch; no horizontal scroll. | High |
| QA-209 | Edge Cases | Slow network (throttled 3G) | Throttle network in devtools, run the full flow including utils.js loading. | Fallback phone validation kicks in appropriately (QA-066); no indefinite spinners; Hebcal timeout handled (QA-038). | High |
| QA-210 | Edge Cases | JavaScript disabled | Disable JS entirely, load the booking page. | **Expected/accepted**: the wizard is JS-driven and will not function without JavaScript — confirm this is a known, accepted limitation rather than something to "fix" this phase. | Low |
| QA-211 | Edge Cases | Very large guest count | Repeat of QA-053 in the context of full submission through to WooCommerce. | Price and cart line item both handle the large number correctly, no integer overflow. | Medium |
| QA-212 | Edge Cases | Empty cart at handoff time | Manually empty the WooCommerce cart via a separate tab between REST submit and following the handoff link. | Handoff controller still adds the booking product correctly (it empties+re-adds regardless of prior cart state). | Medium |
| QA-213 | Edge Cases | Cart already contains items at handoff time | Add an unrelated product to cart, then complete a booking. | Repeat of QA-093 — confirms cart is intentionally emptied first; flag this as a real limitation if the site ever sells other products alongside bookings. | High |
| QA-214 | Edge Cases | Two browser tabs, two bookings in parallel | Start two separate bookings for the same customer in two tabs, submit both. | Two distinct booking records created; whichever handoff link is followed last "wins" the cart (by design — one booking per checkout) — confirm this is acceptable. | Medium |

---

## 22. Performance

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-215 | Performance | Assets scoped correctly | Confirm via Network tab that booking.js/css/intl-tel-input only load on the shortcode page (repeat of QA-030). | Confirmed. | High |
| QA-216 | Performance | Settings memoization | Load a page with the shortcode, check (via a debug plugin or query monitor) how many times `get_option('epa_booking_engine_settings')` is called. | Called once per request due to in-memory memoization, not repeatedly. | Medium |
| QA-217 | Performance | Repository fallback query cost | Confirm the SQL fallback in section 13 only runs when the fast path misses — not on every normal page load. | Confirmed by design; verify in practice with a query profiler. | Medium |
| QA-218 | Performance | Hebcal request caching | Load Step 1 multiple times within one session. | Each unique year is only fetched once per page load (cached in `parashotCache`), not once per Shabbat card. | Low |
| QA-219 | Performance | Admin list table with many bookings | Populate 200+ test bookings, load the list screen. | Loads in reasonable time; pagination works; no N+1 query explosion from the WooCommerce order lookups per row (verify with a profiler). | Medium |

---

## 23. Responsive & Browser Compatibility

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-220 | Compatibility | Chrome (desktop) | Full flow. | Works correctly. | Critical |
| QA-221 | Compatibility | Safari (desktop) | Full flow. | Works correctly, including phone field. | High |
| QA-222 | Compatibility | Firefox (desktop) | Full flow. | Works correctly. | High |
| QA-223 | Compatibility | Mobile Safari (iOS) | Full flow. | Works correctly; touch targets adequate; phone dropdown scrollable. | Critical |
| QA-224 | Compatibility | Mobile Chrome (Android) | Full flow. | Works correctly. | Critical |
| QA-225 | Compatibility | Admin screens in Chrome/Firefox | Test the Booking admin UI (list, meta boxes, settings). | Consistent rendering, badges/colors correct. | Medium |
| QA-226 | Compatibility | RTL rendering (Hebrew admin locale) | Set wp-admin to Hebrew, view booking admin screens. | Layout doesn't visually break (margins/padding flip sensibly); this wasn't explicitly designed for RTL admin, so treat any issues as a documented limitation, not a blocking bug. | Low |
| QA-227 | Compatibility | Small laptop viewport (1366×768) | Full flow. | No horizontal scroll, no cut-off buttons. | Medium |

---

## 24. Error Handling

| ID | Category | Test Case | Steps | Expected Result | Priority |
|---|---|---|---|---|---|
| QA-228 | Error Handling | REST returns friendly error text | Trigger any REST validation failure. | JSON response includes a human-readable `message`, front-end shows it under the submit button (not a raw stack trace). | High |
| QA-229 | Error Handling | Front-end never uses alert() | Trigger every validation error across all 5 steps. | Confirmed — all errors render inline, no native `alert()`/`confirm()` dialogs anywhere. | High |
| QA-230 | Error Handling | PHP notices/warnings suppressed in production | Set `WP_DEBUG` true, run the full flow. | No PHP notices/warnings/deprecated messages logged from this plugin's code. | High |
| QA-231 | Error Handling | Checkout controller wp_die() screens | Trigger QA-097/098. | `wp_die()` messages are clear and non-technical, correct HTTP status codes (403/404/500). | Medium |
| QA-232 | Error Handling | Graceful WooCommerce absence everywhere | With WooCommerce fully deactivated, exercise every admin screen this plugin adds (Settings, Booking list, meta boxes). | No fatal errors anywhere; WooCommerce-dependent UI shows clear "not active" messaging instead of crashing. | Critical |

---

## 25. Findings & Release Recommendation

### Overall Quality Score: **82 / 100**

This reflects a genuinely solid, security-conscious architecture (nonces everywhere they matter, server-side price recomputation, self-healing data repair, HPOS awareness, graceful WooCommerce-optional degradation) built iteratively with real bugs found and fixed along the way. The deductions are for residual risks and a few unverified areas — nothing found in review indicates a fundamentally broken system.

### Critical Bugs Found: **None outstanding**

Every critical-severity issue found during this project's development (checkout_url null bug, CSS class-name mismatch causing invisible dropdown text, `isValidNumber()` null-as-invalid logic bug, `supports=array()` vs `false` WordPress quirk) was already identified and fixed in earlier sessions. This QA pass did not surface a new unfixed critical bug through static review — but **static review is not a substitute for the staging tests in Section 26 below**, several of which specifically target scenarios that can only be confirmed by actually running the code.

### Medium Bugs / Findings

1. **QA-150**: `payment_status` admin filter offers a "Failed" option that can never match anything — the code never assigns `payment_status = 'failed'` anywhere. Cosmetic dead option, not a functional break.
2. **QA-183**: The `epa_booking` CPT uses WordPress's default `'post'` capability type with no custom capability restriction. Any user role with `edit_posts` (Author, Editor) can view all customers' names/phones/emails, not just Administrators. May be intentional for a small single-restaurant site — needs an explicit decision, not an assumption.
3. **QA-191**: No rate limiting on the public REST submit endpoint. Low real-world risk for this business (a Tbilisi restaurant, not a high-value target) but worth a conscious decision before launch, possibly at the hosting/WAF level rather than in the plugin.
4. **QA-213**: Every new booking empties the WooCommerce cart first. Correct and safe for a site that only sells this one booking product, but would silently discard other items if this store is ever expanded to sell anything else through the same cart.

### Minor / Cosmetic Findings

1. **QA-139**: "Add New" is not hidden for the Bookings CPT, even though bookings are only ever created through the front-end wizard. Clicking it shows a nearly-empty, slightly confusing screen. Not broken, just not polished.
2. **QA-226**: No explicit RTL styling pass was done on the admin screens this phase.
3. Vendor library (`intl-tel-input` v18.5.3) is manually pinned with no update mechanism — a future security fix in that library requires a manual re-vendor, not an automatic update.

### Recommendation: **Conditional Go**

The system is architecturally ready for a v1.0 Release Candidate, **conditional on completing every test in Section 26 (Required Staging Tests) on a real staging server** — this entire QA pass so far has been grounded in careful code review, not live execution, and several of the most consequential flows (real WooCommerce checkout completion, HPOS toggle, live payment gateway failure/refund) have only been reasoned about, never actually run. Do not hand this to the client as "tested" until Section 26 is checked off on staging with real WooCommerce.

---

## 26. Required Staging Tests (must be run live, not just read through)

These cannot be confirmed by code review alone — they require an actual WordPress + WooCommerce staging environment:

- [ ] QA-073, QA-092, QA-106–113 — full real checkout completion, both classic and block-based Checkout, at least one real (test-mode) payment gateway.
- [ ] QA-114–122 — every order status transition, watched live in wp-admin, confirming booking status updates in real time.
- [ ] QA-124, QA-125, QA-129 — repository self-healing, deliberately breaking `_wc_order_id` on a real staging booking and confirming automatic repair.
- [ ] QA-171–175 — toggle HPOS on in WooCommerce settings and re-run the entire checkout + admin flow.
- [ ] QA-100, QA-101, QA-199–201 — delete/disable the configured product and WooCommerce itself mid-flow.
- [ ] QA-203, QA-204 — an actual failed payment and an actual refund through a real (test) gateway.
- [ ] QA-208, QA-209, QA-223, QA-224 — real mobile devices, real throttled network (not just devtools simulation).
- [ ] QA-219 — list screen performance with 200+ real booking records.
- [ ] QA-230 — `WP_DEBUG` log review after a full staging soak test.

---

## Sign-off Checklist

Print or copy this section for use during the actual testing pass.

- [ ] Section 1 — Installation & Activation (7 tests)
- [ ] Section 2 — Admin Settings (21 tests)
- [ ] Section 3 — Step 1 Shabbat/Hebcal (11 tests)
- [ ] Section 4 — Step 2 Meals (7 tests)
- [ ] Section 5 — Step 3 Diners (7 tests)
- [ ] Section 6 — Step 4 Identification/Phone (16 tests)
- [ ] Section 7 — Step 5 Summary/Submit (7 tests)
- [ ] Section 8 — REST API (15 tests)
- [ ] Section 9 — Checkout Controller (11 tests)
- [ ] Section 10 — WooCommerce Cart/Pricing (4 tests)
- [ ] Section 11 — Order Creation/Linking (8 tests)
- [ ] Section 12 — Status Sync (9 tests)
- [ ] Section 13 — Repository (7 tests)
- [ ] Section 14 — Admin List/Columns (10 tests)
- [ ] Section 15 — Search (8 tests)
- [ ] Section 16 — Filters (7 tests)
- [ ] Section 17 — Meta Boxes (11 tests)
- [ ] Section 18 — Timeline (5 tests)
- [ ] Section 19 — HPOS (5 tests)
- [ ] Section 20 — Security (18 tests)
- [ ] Section 21 — Edge Cases (21 tests)
- [ ] Section 22 — Performance (5 tests)
- [ ] Section 23 — Compatibility (8 tests)
- [ ] Section 24 — Error Handling (5 tests)
- [ ] Section 26 — Required Staging Tests (9 groups)
- [ ] Final: Findings reviewed with stakeholder, Medium/Minor findings triaged (fix now vs. accept as known limitation)
- [ ] Final: Go / No-Go decision recorded

**Total test cases in this plan: 233**
