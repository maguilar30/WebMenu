# WebMenu architecture and application flows

This document describes how WebMenu works, from the first HTTP request through every public, account, restaurant-admin, and system-admin path. File names and method names match the running PHP application.

WebMenu is a multi-tenant restaurant menu site written in plain PHP 8.2+ with MySQL or MariaDB. There is no framework. Each restaurant is a tenant: dishes, prices, photos, branding, comments, reviews, and customer membership stay inside that restaurant. Guests open a menu from a link or a QR code and do not need an account.

A companion visual flowchart is the canvas `webmenu-architecture.canvas.tsx`. Open it beside the chat to step through the same flows.

---

## 1. System purpose and actors

| Actor | Account | What they do |
| --- | --- | --- |
| Guest | None | Browse published menus, search the directory, send comments, open the guide. Must sign in before writing a review. |
| Registered user (`user`) | Yes | Same public menus, plus account, restaurant membership, and restaurant/dish reviews. |
| Restaurant admin (`restaurant_admin`) | Yes, tied to one restaurant | Manage that restaurant only: branding, categories, dishes, QR, comments, change log, and reviews on Advanced/Premium. Cannot write reviews. |
| System admin (`system_admin`) | Yes, not tied to a restaurant | Manage every restaurant, users, ads, limits, site branding, comments, reviews, change log, and owner email. Cannot write reviews. |

A restaurant is public to guests only when `restaurant_is_public()` is true: `is_active = 1`, `is_published = 1`, and today falls on or between `plan_starts_on` and `plan_ends_on` (`restaurant_plan_is_current()`).

Reviews exist only when `restaurant_accepts_reviews()` is true, which is Advanced or Premium.

---

## 2. Runtime architecture

```
Browser
  -> Apache (.htaccess rewrite, upload limits)
    -> Page script (index.php, menu.php, admin/*.php, system/*.php, ...)
      -> includes/bootstrap.php
        -> config/app.php
        -> includes/helpers.php, db.php, auth.php, mail.php, ai.php, data.php, uploads.php, menu_import.php, layout.php
        -> start_session()
        -> ensure_installed()
      -> Page logic (GET render / POST mutate)
        -> MySQL
        -> uploads/
        -> PHP mail() or local preview
        -> OpenAI (Suggest and menu import)
      -> includes/layout.php render_header() / render_footer()
        -> assets/css/app.css
        -> assets/js/i18n.js, assets/js/app.js
```

Every page starts with `require_once` of `includes/bootstrap.php`. That file:

1. Defines `APP_ROOT`.
2. Rejects PHP older than 8.2.
3. Loads `config()` from `config/app.php`.
4. Requires the shared includes.
5. Sets UTC, security headers, and `Cache-Control: no-store`.
6. Calls `start_session()` (`includes/auth.php`) and `ensure_installed()` (`includes/db.php`).

`ensure_installed()` confirms the `users` table exists, then runs schema guards that add missing columns and tables on an existing database: translations, plans, site settings, comments, sent emails, reviews, dish reviews, menu limits, suggestion usage, plan dates, restaurant customers, change log, social links, currency default, and menu import.

Protected folders `config/`, `includes/`, `sql/`, and `storage/` are blocked by `.htaccess`. Sessions live in `storage/sessions`. Uploaded images live in `uploads/`.

---

## 3. Request lifecycle

Every request follows the same pipeline:

1. Apache receives the URL. Pretty paths are rewritten:
   - `/m/{slug}` -> `menu.php?slug={slug}`
   - `/m/{slug}/reviews` -> `reviews.php?slug={slug}`
   - `/m/{slug}/dish/{id}` -> `menu.php?slug={slug}&dish={id}`
2. The target PHP file loads `includes/bootstrap.php`.
3. `start_session()` opens cookie `webmenu_sid` with HttpOnly, SameSite=Lax, path `/`. Session files go to `storage/sessions`.
4. `ensure_installed()` connects through `db()` and applies schema guards. Failure calls `fail_setup()`.
5. The page loads `current_user()`. If the session user is missing or inactive, the visitor is a guest.
6. Role gates run when needed:
   - `require_login()` redirects to `login.php?next=...`
   - `require_role(...)` returns 403 through `abort_page()`
   - `require_restaurant_admin()` requires `restaurant_admin` and a linked restaurant via `find_restaurant()`
7. POST requests call `verify_csrf()` (`includes/layout.php`) before mutation.
8. Data methods in `includes/data.php` read or write MySQL. Uploads go through `optional_upload()` / `store_upload()`. Mail goes through `includes/mail.php`.
9. Successful mutations usually `flash()` a message and `redirect()`.
10. `render_header()` and `render_footer()` emit HTML. Admin roles get `render_sidebar()`. Menu pages use `render_menu_open()`.
11. The browser runs `assets/js/i18n.js` (Spanish default, English optional, stored as `webmenu.lang`) and `assets/js/app.js` (nav, carousel, filters, QR, share, Suggest, wait spinners).

---

## 4. Shared kernel methods

### 4.1 Bootstrap and configuration

| File | Method | Role |
| --- | --- | --- |
| `includes/bootstrap.php` | `config()` | Loads `config/app.php` (`env`, `db`, `mail`, `ai`, `base_url`). |
| `includes/db.php` | `db()` | PDO connection. |
| `includes/db.php` | `ensure_installed()` | Table check plus schema guards. |
| `includes/helpers.php` | `url()`, `asset()`, `upload_url()`, `absolute_url()` | Path and cache-busting URLs. |
| `includes/helpers.php` | `menu_path()`, `reviews_path()` | Public menu and reviews URLs. |
| `includes/helpers.php` | `csrf_token()`, `csrf_field()` | CSRF token in the session. |
| `includes/helpers.php` | `flash()`, `pull_flashes()` | One-request messages. |
| `includes/helpers.php` | `home_for()` | Post-login destination by role. |
| `includes/helpers.php` | `restaurant_is_public()`, `restaurant_plan_status()`, `restaurant_accepts_reviews()`, `restaurant_import_enabled()` | Tenant visibility, review eligibility, and menu import. |
| `includes/layout.php` | `verify_csrf()` | Rejects POST without a matching token. |
| `includes/layout.php` | `menu_context()` | Resolves slug, visibility, preview, and `menu_sections()`. |
| `includes/layout.php` | `render_header()`, `render_footer()`, `render_sidebar()` | Page chrome. |

### 4.2 Authentication (`includes/auth.php`)

| Method | Role |
| --- | --- |
| `start_session()` | Secure session cookie and save path. |
| `current_user()` | Loads the signed-in user and restaurant join. Inactive users are logged out of the session. |
| `login_user()` | Regenerates the session id and stores `user_id`. |
| `logout_user()` | Clears and destroys the session. |
| `attempt_login()` | Throttle, password verify, active check, restaurant-admin link check, rehash, `login_user()`. |
| `login_is_throttled()` | 8 failures in 15 minutes for that email. |
| `record_login_failure()`, `clear_login_failures()` | `login_attempts` table. |
| `set_password()` | Writes `password_hash`. |
| `create_password_reset()`, `find_reset_user()`, `consume_reset()` | One-hour SHA-256 token in `password_resets`. |
| `require_login()`, `require_role()`, `require_restaurant_admin()` | Access gates. |

### 4.3 Data, uploads, mail, AI

`includes/data.php` is the query layer: restaurants, membership, reviews, dishes, ads, limits, change log.

`includes/uploads.php`:

- `store_upload()` accepts JPG/PNG/WEBP/GIF, 5 MB, 8000 px, folders `{restaurantId}`, `ads`, or `site`.
- `optional_upload()` skips a missing file.
- `delete_upload()` removes a file under `uploads/` after a realpath check.

`includes/mail.php` builds bilingual HTML and either sends with PHP `mail()` (`env = production`) or returns a preview (`env = local`).

`includes/ai.php`:

- `suggestion_is_limited()` increments `suggestion_usage` and rolls back if the daily cap is exceeded.
- `suggest_menu_copy()` calls OpenAI through `ai_http_post()` and returns English and Spanish name/description.
- `import_menu_from_upload()` sends extracted menu text or images to the same OpenAI key and returns bilingual categories and dishes.
- `suggestion_cap_reached()` and `suggestion_record_use()` let import count one successful read without charging a failed request.

`includes/menu_import.php` validates the import file, extracts text from PDF, Word, text, CSV, RTF, and spreadsheets, matches existing categories, keeps the review draft in the session, and saves new categories and dishes. PDF text extraction reads page content and maps embedded-font character codes through each font’s ToUnicode table. If a PDF has no usable text, embedded JPEG pages or pictures are sent as images.

---

## 5. Public site flows

### 5.1 Homepage directory — `index.php`

1. `current_user()`.
2. Read `q` (max 80 characters).
3. `published_restaurants($search)` lists active, published restaurants inside the plan window. Search matches name, tagline, or address.
4. Guests and registered users load `active_advertisements()`. Admins see the directory without the carousel.
5. `site_social_links()` and `site_contact()` fill optional homepage blocks.
6. `render_header()` / `render_footer()`.

Client: `assets/js/app.js` rotates the carousel.

### 5.2 Restaurant menu — `menu.php`

Entry: `/m/{slug}` or `/m/{slug}/dish/{id}`.

1. `menu_context($slug)`:
   - `valid_slug()`
   - `find_restaurant_by_slug()`
   - `restaurant_is_public()`
   - Preview allowed for `system_admin`, or `restaurant_admin` of that same restaurant
   - Otherwise `abort_page(404)`
   - `menu_sections($id, show_unavailable)`
2. POST `action=join`: signed-in `user` calls `attach_restaurant_customer()`.
3. POST `action=comment`: validate name/email/message, rate-limit 5 per IP per hour for that restaurant, insert into `comments`.
4. POST dish review (empty action): only if `restaurant_accepts_reviews()` and `user_can_write_review()`. Uses `find_restaurant_dish()` and `save_dish_review()`. Unavailable dishes reject new reviews.
5. If Advanced/Premium, `dish_review_bundle()` supplies averages and review lists.
6. Shared dish id from `?dish=` sets Open Graph tags for `/m/{slug}/dish/{id}`.
7. `render_header(..., variant: menu)` -> `render_menu_open()`.
8. `render_dish_share()` emits share targets. `assets/js/app.js` copies the link on private hosts.

Guest review links go to `login.php?next=` the dish or reviews URL.

### 5.3 Public reviews page — `reviews.php`

Entry: `/m/{slug}/reviews`.

1. `menu_context($slug)`.
2. If the plan accepts reviews and the visitor is a registered user, POST saves through `save_review()`.
3. `restaurant_reviews()` and `review_summary()` render the list. Anonymous reviews hide the name.
4. Guests see a login link. Admins see “Only customers can write a review.”
5. Free/Basic restaurants show that reviews are not accepted.

### 5.4 Site contact — `contact.php`

1. POST: `verify_csrf()`, validate name/email/message, optional phone.
2. Rate limit: 5 comments per IP per hour where `restaurant_id IS NULL`.
3. Insert into `comments` with a null restaurant id.
4. Show `site_contact()`.

### 5.5 Guide — `guide.php`

Public walkthrough. `guide_figure()` swaps English and Spanish screenshots with the language menu. Same content as `docs/guide.md`.

---

## 6. Account flows

### 6.1 Sign in — `login.php`

1. If already signed in, `redirect(home_for($user))`.
2. Optional `restaurant` query/post resolved by `customer_restaurant_from_request()`.
3. POST: `verify_csrf()`, `attempt_login()`.
4. If login succeeds and the account is `user` and a restaurant slug is present, `attach_restaurant_customer()`.
5. Destination order: safe `next`, then that restaurant menu, then `home_for()`:
   - `system_admin` -> `/system/index.php`
   - `restaurant_admin` -> `/admin/index.php`
   - `user` -> `/index.php`

### 6.2 Register — `register.php`

1. Signed-in `user` with a restaurant slug is attached and sent to the menu. Other signed-in roles go to `home_for()`.
2. POST validates name, email, password, confirmation.
3. If the email exists, the only success path is: restaurant slug present, existing role `user`, active, and password matches. Then `attach_restaurant_customer()` and `login_user()`.
4. Otherwise insert `users` with role `user`, optional membership, `login_user()`.
5. `build_welcome_mail()` / `send_welcome_email()`. Local env stores `$_SESSION['local_welcome_mail']` for `render_local_welcome()`.
6. Redirect to the restaurant menu or `index.php`.

Restaurant owner accounts are not created here. A system admin creates them.

### 6.3 Account — `account.php`

`require_login()`. POST actions:

| Action | Who | Methods |
| --- | --- | --- |
| `profile` | Any signed-in user | Update name/email after `email_taken()` |
| `password` | Any signed-in user | Verify current hash, `set_password()` |
| `join` | `user` only | `find_restaurant()`, `restaurant_is_public()`, `attach_restaurant_customer()` |
| `leave` | `user` only | `detach_restaurant_customer()` even if the restaurant is no longer public |

Customers see `customer_restaurants()` and can join any remaining `published_restaurants()`.

### 6.4 Forgot and reset password

`forgot-password.php`:

1. Signed-in users go to `home_for()`.
2. POST looks up an active user by email.
3. `create_password_reset()` stores a hashed token for one hour.
4. `build_password_reset_mail()`. Local env shows the message and link. Production calls `send_password_reset_email()`. Send failure calls `delete_password_resets()`.
5. The page always shows the same “if an account uses that email” notice.

`reset-password.php`:

1. `find_reset_user($token)`. Invalid or expired tokens show a request-new-link page.
2. POST: `set_password()`, `consume_reset()`, redirect to `login.php`.

### 6.5 Log out — `logout.php`

GET shows a confirm form. POST `verify_csrf()`, `logout_user()`, redirect to `index.php`. Admin top bar posts directly to `logout.php`.

---

## 7. Restaurant membership

Membership is the `restaurant_customers` table. Restaurant admins and system admins are never stored as customers.

Join paths:

- Register or sign in with `?restaurant={slug}`
- Signed-in customer opens `register.php?restaurant={slug}`
- Menu button **Register with this restaurant** (`menu.php` POST `join`)
- Account page join form (`account.php` POST `join`)
- System admin checkboxes on `system/user.php` via `replace_customer_restaurants()`

Leave paths:

- Account page `leave` -> `detach_restaurant_customer()`
- Role change away from `user` -> `clear_customer_restaurants()`

The restaurant dashboard lists members with `restaurant_customers()`. The owner does not edit that list.

---

## 8. Restaurant admin flows (`admin/`)

Every page starts with `require_restaurant_admin()`, which returns `[$user, $restaurant]`. The owner can open only that restaurant. Sidebar items come from `render_sidebar()`. Reviews and Dish reviews appear only when `restaurant_accepts_reviews()` is true for the owner’s plan. Import menu appears only when `restaurant_import_enabled()` is true.

### 8.1 Dashboard — `admin/index.php`

Shows plan status (`restaurant_plan_status()`), customer list (`restaurant_customers()`), and counts (`restaurant_counts()`, plus review summaries on Advanced/Premium). Alerts cover suspended, unpublished, and outside-plan states.

### 8.2 Branding — `admin/branding.php`

POST validates bilingual tagline/description, contact, social hosts (`safe_social_link()`), currency, color, publish flag, and optional logo (`optional_upload()`). The public slug is read-only; only a system admin can change it. Save updates `restaurants`, `record_config_change(..., 'branding', 'updated', ...)`, `current_user(true)`.

### 8.3 Categories — `admin/categories.php`

| POST `action` | Methods |
| --- | --- |
| `save` (new) | `menu_capacity(..., 'categories')`, `next_sort()`, insert, `record_config_change(..., 'created')` |
| `save` (edit) | `find_category()`, update, `record_config_change(..., 'updated')` |
| `delete` | Delete dish images with `delete_upload()`, delete category (dishes cascade), log `deleted` |
| `toggle` | Flip `is_active`, log `toggled` |
| `move` | `reorder_sibling('categories', ...)`, `stamp_updated_by()`, log `moved` |

Suggest is shown when `suggestion_daily_cap()` is not 0. Usage text comes from `suggestion_usage_html()`.

### 8.4 Dish list — `admin/dishes.php`

Requires at least one category. POST `delete` / `toggle` / `move` on a dish found by `find_dish()`. Add is hidden when `menu_capacity(..., 'dishes')` is full.

### 8.5 Dish form — `admin/dish.php`

Create or edit. Validates bilingual fields, `parse_price()`, category membership, optional image. New dishes check capacity again. Category change calls `next_sort()`. Logs `created` or `updated`.

### 8.6 Suggest — `admin/suggest.php`

JSON endpoint used by the category and dish forms.

1. `require_restaurant_admin()`
2. POST only, `verify_csrf()`
3. `kind` is `category` or `dish`; name required
4. `config('ai')['api_key']` must be set
5. `suggestion_is_limited($restaurantId, suggestion_daily_cap($restaurant))`
6. For dishes, `find_category()` supplies the category name
7. `suggest_menu_copy()` -> OpenAI
8. `suggest_json()` returns fields; the form is filled in the browser. Nothing is saved until the owner submits the form.

A daily cap of 0 hides Suggest. A blank restaurant `suggestion_limit` uses the plan default from `plan_menu_limits()`.

### 8.6a Import menu — `admin/import.php`

1. `require_restaurant_admin()`. The page redirects away when `restaurant_import_enabled()` is false. The sidebar item is omitted in that case. The read action is also hidden when `suggestion_daily_cap()` is 0.
2. POST `import`: CSRF, API key, daily cap, `menu_import_receive_upload()`, `menu_import_extract()`, `import_menu_from_upload()`.
3. On success, `suggestion_record_use()` and `menu_import_store_draft()` with categories matched by `menu_import_match_categories()`.
4. The review form can edit bilingual fields, prices, include flags, and dish categories. Nothing is written to the menu until save.
5. POST `save`: `menu_import_save()` creates missing categories, then dishes. Existing rows are not updated. Duplicate dish names in the target category are skipped. `menu_capacity()` can skip items over the limit. Blank prices become `0.00`.
6. POST `cancel` clears the session draft.

### 8.7 QR code — `admin/qr.php`

Builds `absolute_url(menu_path($slug))`. `assets/js/qrcode.min.js` draws the code. Buttons copy, download PNG, print, or open the menu. If the slug later changes, the owner must print a new code.

### 8.8 Comments — `admin/comments.php`

Lists comments for this restaurant only. Filters: name, email, status. POST reply:

1. Load comment for this `restaurant_id`
2. `build_comment_reply_mail()` with the restaurant name and logo
3. Local: preview. Production: `send_comment_reply_email()`. Failure leaves the comment unanswered.
4. Store `reply_message`, `replied_at`, `replied_by`

### 8.9 Review dashboards — `admin/reviews.php`, `admin/dish-reviews.php`

Read-only. Filters apply on change: stars, user, sort; dish reviews also filter by dish. Owner filters that pick a named customer exclude that customer’s anonymous reviews (`restaurant_reviews()` / `owner_dish_reviews()` with `$anonymousOnly`). Names are hidden when `is_anonymous = 1`.

### 8.10 Change log — `admin/changes.php`

`render_change_log($restaurantId)` -> `change_log_filters()` and `query_change_log()`. Latest 200 matching rows.

---

## 9. System admin flows (`system/`)

Every page starts with `require_role('system_admin')`.

### 9.1 Overview — `system/index.php`

POST saves site name, logo (`optional_upload('logo', 'site')`), social links, and contact fields through `set_site_setting()`. Blank values delete the setting so the public site hides that icon or contact line.

### 9.2 Restaurants — `system/restaurants.php`, `system/restaurant.php`

List uses `restaurant_public_state()`: `suspended`, `unpublished`, `outside`, or `live`.

A system admin turns menu import on or off with `import_enabled`. New Premium restaurants start enabled. Free, Basic, and Advanced restaurants start disabled. Existing Premium restaurants were enabled when the column was added.

`system/restaurant.php` actions:

| Action | Behavior |
| --- | --- |
| `save` (create) | Insert restaurant; optional owner in the same transaction; `optional_upload` logo; `record_config_change(..., 'restaurant', 'created')`; `build_restaurant_owner_mail()` / `send_restaurant_owner_email()` |
| `save` (edit) | Update branding, slug, plan, dates, limits, active/published; log `updated` |
| `add_admin` | Insert `restaurant_admin` for an existing restaurant |
| `delete` | `DELETE FROM restaurants` (cascades menu, owners, comments, reviews) then `remove_restaurant_uploads()` |

New restaurants default to `default_plan_period()`: today through the same date next year. Plan must be Free, Basic, Advanced, or Premium. Category and dish limits can follow the plan, use a custom number, or be unlimited. Suggestion limit blank means the plan default.

### 9.3 Users — `system/users.php`, `system/user.php`

List filters by name, email, and role. Customer restaurant names come from `restaurant_customers`.

`system/user.php`:

- Opening your own id redirects to `account.php`.
- `save`: create or update role, restaurant assignment, active flag. Customers get `replace_customer_restaurants()`. Other roles get `clear_customer_restaurants()`.
- `password`: `set_password()` immediately.
- `delete`: blocked if this is the last active system admin (`count_active_system_admins()`).

### 9.4 Limits — `system/limits.php`

`plan_menu_limits()` / `save_plan_menu_limits()`. Defaults: Free 1 category and 5 dishes, Basic 3 and 15, Advanced 5 categories and no dish limit, Premium no category or dish limit. Suggestions per day start at 30.

A restaurant uses `restaurant_menu_cap()`: plan default, custom number, or unlimited.

### 9.5 Advertising — `system/ads.php`, `system/ad.php`

List filters by title/description, carousel status, and price. POST `delete` (`delete_upload` + row delete), `toggle` `is_active`, `move` (`reorder_advertisement()`).

`system/ad.php` requires an image on create. Files go to `uploads/ads/` through `optional_upload('image', 'ads')`. Active ads appear on `index.php` through `active_advertisements()`.

### 9.6 Email owners — `system/mail.php`

Sends one message to all active restaurant admins, one restaurant’s admins, or a selected set. Disabled admins are excluded. From address is saved as `owner_mail_from`. Recipients are BCC. `build_admin_notice_mail()`, then local preview or `deliver_mail_message()`. Every attempt is stored by `store_sent_email()` with status `preview`, `sent`, or `failed`. The page lists the latest 50.

### 9.7 Comments, reviews, change log

- `system/comments.php`: site comments (`restaurant_id` null) and every restaurant. Place filter. Reply uses restaurant name/logo when the comment belongs to a restaurant.
- `system/reviews.php`: `admin_reviews()`, `admin_review_summary()`. System admin always sees name and email, including anonymous reviews. Filtering by customer includes that customer’s anonymous reviews.
- `system/dish-reviews.php`: same pattern with restaurant and dish filters.
- `system/changes.php`: `render_change_log(null, true)` across every restaurant.

---

## 10. Reviews flow

```
Guest clicks Write a review
  -> login.php?next= menu or reviews URL
  -> attempt_login()
  -> return to the review form

Registered user submits
  -> verify_csrf()
  -> restaurant_accepts_reviews()
  -> user_can_write_review()  (role must be user)
  -> rating 1-5, body <= 1000
  -> save_review() or save_dish_review()
  -> published; cannot be edited

Public / owner views
  -> anonymous hides the name

System admin views
  -> always show name and email, plus anonymous flag
```

Unavailable dishes keep existing reviews and averages. Hidden dishes are omitted from `menu_sections()`. A customer may publish more than one review of the same restaurant or dish.

---

## 11. Comments flow

```
Anyone (no account)
  -> contact.php                 restaurant_id NULL, site inbox
  -> menu.php action=comment     restaurant_id set, restaurant inbox

Rate limit: 5 per IP per hour, counted separately for the site and for each restaurant.

Restaurant admin: admin/comments.php  (own restaurant)
System admin:     system/comments.php (site + every restaurant)

Reply
  -> build_comment_reply_mail()
  -> local preview OR send_comment_reply_email()
  -> on success, store reply on the comment
```

---

## 12. Mail flow

| Event | Builder | Sender | Local behavior |
| --- | --- | --- | --- |
| Registration | `build_welcome_mail()` | `send_welcome_email()` | Preview on the next page |
| Password reset | `build_password_reset_mail()` | `send_password_reset_email()` | Preview and open-link button |
| Comment reply | `build_comment_reply_mail()` | `send_comment_reply_email()` | Preview on the comments page |
| New restaurant owner | `build_restaurant_owner_mail()` | `send_restaurant_owner_email()` | Preview on the restaurant form |
| Email owners | `build_admin_notice_mail()` | `deliver_mail_message()` | Preview; row stored as `preview` |

`mail_sender()` requires a valid `mail.from_email` in production. Email owners uses the From address typed on that page. Welcome failure still keeps the new account. Reset failure cancels the token. Comment-reply failure leaves the comment open.

---

## 13. Plans, limits, and visibility

| Plan | Reviews | Default categories | Default dishes | Default suggestions/day | Menu import default |
| --- | --- | --- | --- | --- | --- |
| Free | No | 1 | 5 | 30 | Off |
| Basic | No | 3 | 15 | 30 | Off |
| Advanced | Yes | 5 | No limit | 30 | Off |
| Premium | Yes | No limit | No limit | 30 | On |

Guest visibility (`restaurant_is_public()`):

1. System admin set `is_active = 0` -> suspended, hidden.
2. Owner or system admin set `is_published = 0` -> unpublished, hidden.
3. Today outside `plan_starts_on`..`plan_ends_on` -> outside plan, hidden.
4. Otherwise live.

Owners and system admins can still open a hidden menu through `menu_context()` preview.

Adding a category or dish is blocked when `menu_capacity()` is closed. Existing items stay editable.

---

## 14. Language and client behavior

- Default language is Spanish until the visitor chooses English. `assets/js/i18n.js` stores `webmenu.lang`.
- Static labels use `data-i18n`. Menu content uses `bilingual_attrs()` / `bilingual_text()`. Blank Spanish falls back to English.
- Restaurant name, slug, prices, photos, contact, and QR stay the same in both languages.
- Admin forms keep English and Spanish on separate tabs. The language menu translates labels, not field values.
- `assets/js/app.js` handles sidebar toggle, carousel, auto-filters, category filter on the menu, copy/print/QR download, dish share, Suggest fill-in, and wait spinners. A full-page spinner appears while a menu file is read or saved, while a photo or logo is uploaded, and while email is sent. Suggest shows a spinner on the button. Menu import is a normal form post on `admin/import.php`.

---

## 15. Change log

`record_config_change()` writes `change_log` for:

| Area | Actions |
| --- | --- |
| `restaurant` | created, updated |
| `branding` | updated |
| `category` | created, updated, deleted, toggled, moved |
| `dish` | created, updated, deleted, toggled, moved |

The log stores `user_name` so the row remains readable after the account is deleted. Categories, dishes, and restaurants also store `updated_by` through `stamp_updated_by()` or the save statement.

---

## 16. Data model

| Table | Purpose |
| --- | --- |
| `restaurants` | Tenant, branding, plan, limits, publish flags |
| `users` | Accounts and roles |
| `restaurant_customers` | Customer membership (many restaurants per user) |
| `categories`, `dishes` | Menu structure |
| `reviews`, `dish_reviews` | Customer ratings |
| `comments` | Site and restaurant messages |
| `advertisements` | Homepage carousel |
| `settings` | Site name, logo, social, contact, owner-mail From |
| `plan_limits` | Per-plan caps |
| `suggestion_usage` | Daily Suggest counts |
| `change_log` | Configuration audit |
| `password_resets` | Reset tokens |
| `login_attempts` | Sign-in throttle |
| `sent_emails` | Owner-mail history |

Uploads:

- `uploads/{restaurantId}/` logos and dish photos
- `uploads/ads/` carousel images
- `uploads/site/` site logo
- Menu import files are read from the PHP temp path and are not stored in `uploads/`

---

## 17. Security controls

- Session cookie `webmenu_sid`, HttpOnly, SameSite=Lax, optional Secure on HTTPS.
- CSRF token on every mutating POST (`verify_csrf()`).
- Passwords hashed with `password_hash()` / `password_verify()`.
- Login throttle: 8 failures / 15 minutes / email.
- Role gates on every admin and system page. Restaurant admin queries always include that restaurant id (`find_category`, `find_dish`).
- Upload type, size, and path checks; `uploads/.htaccess` limits execution.
- `config/`, `includes/`, `sql/`, `storage/` forbidden over HTTP.
- Output escaped with `h()`. Social and website URLs validated by host.
- Comment rate limits by IP.
- Reset tokens stored as SHA-256 hashes and expire in one hour.
- Last active system admin cannot be deleted or demoted.

---

## 18. End-to-end stories

### Guest opens a table QR

1. QR encodes `absolute_url('/m/{slug}')` from `admin/qr.php`.
2. Apache rewrites to `menu.php`.
3. `menu_context()` confirms the restaurant is public.
4. Guest reads categories and dishes. No account required.
5. Optional: send a comment, share a dish, or sign in to review.

### Owner publishes a menu

1. System admin creates the restaurant and owner on `system/restaurant.php`. Owner receives mail.
2. Owner signs in at `login.php` -> `admin/index.php`.
3. Branding, categories, dishes, and optional menu import. Limits enforced by `menu_capacity()`.
4. Publish flag on branding. QR printed from `admin/qr.php`.
5. Guests see the restaurant on `index.php` only while `restaurant_is_public()` is true.

### Customer reviews a dish

1. Customer registers, optionally with the restaurant slug.
2. Advanced/Premium menu shows averages from `dish_review_bundle()`.
3. Customer opens Reviews on the dish and submits. `save_dish_review()`.
4. Owner sees the review on `admin/dish-reviews.php` without anonymous names. System admin sees identity on `system/dish-reviews.php`.

---

## 19. File index

### Public

| File | Main methods / calls |
| --- | --- |
| `index.php` | `published_restaurants()`, `active_advertisements()`, `site_social_links()`, `site_contact()` |
| `menu.php` | `menu_context()`, `attach_restaurant_customer()`, `save_dish_review()`, `dish_review_bundle()`, `render_dish_share()` |
| `reviews.php` | `menu_context()`, `save_review()`, `restaurant_reviews()`, `review_summary()` |
| `contact.php` | comment insert, `site_contact()` |
| `guide.php` | `guide_figure()` |
| `login.php` | `attempt_login()`, `attach_restaurant_customer()`, `home_for()` |
| `register.php` | `email_taken()`, `attach_restaurant_customer()`, `login_user()`, `send_welcome_email()` |
| `account.php` | `require_login()`, `set_password()`, `attach_restaurant_customer()`, `detach_restaurant_customer()` |
| `forgot-password.php` | `create_password_reset()`, `send_password_reset_email()` |
| `reset-password.php` | `find_reset_user()`, `set_password()`, `consume_reset()` |
| `logout.php` | `logout_user()` |

### Restaurant admin

| File | Gate | Main work |
| --- | --- | --- |
| `admin/index.php` | `require_restaurant_admin()` | `restaurant_counts()`, customers, plan |
| `admin/branding.php` | same | branding update, logo upload, change log |
| `admin/categories.php` | same | category CRUD, reorder, limits |
| `admin/dishes.php` | same | dish list, delete/toggle/move |
| `admin/dish.php` | same | dish create/edit, image upload |
| `admin/suggest.php` | same | `suggest_menu_copy()` JSON |
| `admin/import.php` | same | upload, OpenAI import, review, save |
| `admin/qr.php` | same | QR for public menu URL |
| `admin/comments.php` | same | list and reply |
| `admin/reviews.php` | same | `restaurant_reviews()` |
| `admin/dish-reviews.php` | same | `owner_dish_reviews()` |
| `admin/changes.php` | same | `render_change_log()` |

### System admin

| File | Gate | Main work |
| --- | --- | --- |
| `system/index.php` | `require_role('system_admin')` | site settings and logo |
| `system/restaurants.php` | same | restaurant list |
| `system/restaurant.php` | same | create/edit/delete, owner, plan, limits |
| `system/users.php` | same | user list |
| `system/user.php` | same | user CRUD, password, memberships |
| `system/limits.php` | same | `save_plan_menu_limits()` |
| `system/ads.php` | same | carousel list actions |
| `system/ad.php` | same | ad create/edit |
| `system/mail.php` | same | owner email and `sent_emails` |
| `system/comments.php` | same | all comments and replies |
| `system/reviews.php` | same | `admin_reviews()` |
| `system/dish-reviews.php` | same | `admin_dish_reviews()` |
| `system/changes.php` | same | full change log |

### Shared

`includes/bootstrap.php`, `config.php` via `config/app.php`, `helpers.php`, `db.php`, `auth.php`, `data.php`, `uploads.php`, `menu_import.php`, `mail.php`, `ai.php`, `layout.php`, `assets/js/app.js`, `assets/js/i18n.js`, `assets/js/qrcode.min.js`, `.htaccess`, `sql/schema.sql`.
