# WebMenu

WebMenu is a multi-restaurant menu site. Each restaurant is its own tenant: its dishes, prices, photos, and branding are not shared with the others. Guests open a menu from a link or a QR code and do not need an account.

The app is plain PHP 8.2 or newer (including PHP 8.5) and MySQL or MariaDB. It has no framework. It runs locally on XAMPP and on shared hosting such as WebhostingPad.

Restaurant owners and guests can open **Guide** in the footer of every page (`guide.php`). The same walkthrough is in [docs/guide.md](docs/guide.md). It shows how an owner sets up branding, categories, dishes, and the table QR code, and how a guest finds a menu, shares a dish, writes a review, and sends a comment. The pictures are of the sample restaurant Harbor & Rye. On the page they follow the language menu: Spanish pictures in Spanish, English pictures in English.

Developers can read the application flows, file names, and methods in [docs/architecture.md](docs/architecture.md). The visual flowchart is [docs/WebMenuCR_Architecture_Flowchart.html](docs/WebMenuCR_Architecture_Flowchart.html).

## Who can sign in

| Role | What they can do |
| --- | --- |
| Guest | Browse published menus. No account. Guests must sign in before they can write a review. Anyone can send a comment to the site or to a restaurant without an account. |
| Registered user | Same public menus, plus a saved sign-in. A customer can belong to one restaurant, several, or none, and can join or leave a published restaurant. Registered customers are the only people who can write restaurant and dish reviews. |
| Restaurant admin | One restaurant only: categories, dishes, branding, social links, logo, that restaurant's QR code, the customers registered with it, comments sent from its menu, a change log, and, on Advanced and Premium, the review dashboards. Owners cannot write reviews. The person's name in the top bar opens their account, and log out sits beside it. |
| System admin | Every restaurant, user accounts, passwords, which restaurants a customer belongs to, the homepage advertising carousel, the site name, logo, social links, and contact details, comments sent to the site and to every restaurant, a change log for every restaurant, and every restaurant and dish review. System admins cannot write reviews. The person's name in the top bar opens their account, and log out sits beside it. |

Restaurant admins cannot open another restaurant's admin pages. System admins are not tied to a restaurant.

## What the public site does

- Homepage lists published restaurants and can be searched by name or address.
- Guests and registered users see an advertising carousel on the homepage. Admins see the directory without the carousel.
- Social icons for the site appear on the homepage when a system admin has saved them. The networks are Facebook, Instagram, TikTok, Waze, and WhatsApp. A blank field hides that icon.
- A contact block under the restaurant list shows the site phone, address, email, and website that were filled in. The whole block stays hidden when every field is blank. **Send a comment** opens the contact page.
- The contact page repeats those details and accepts a comment for the people who run the site. Name, email, and the comment are required. Phone is optional.
- A menu is available at `/m/{slug}` (for example `/m/harbor-and-rye`) when the restaurant is active, published, and today's date falls on or between the plan's start and finish.
- The menu uses the restaurant's color, logo, contact details, social links, categories, and dishes. Unavailable dishes can be hidden or shown as unavailable.
- Restaurant social icons are Facebook, Instagram, TikTok, Waze, WhatsApp, and Uber Eats. An icon appears only when that link is saved.
- Category buttons sit above the dishes. The first click shows only that category. Clicking the same category again shows every category. Clicking a different category switches the filter.
- Owners and system admins can still open a menu that guests cannot see, including one that is unpublished or outside its plan dates.
- The site name and logo, set by a system admin, sit next to each other in the public header, the admin sidebar, and the menu footer. The browser tab uses `favicon.ico`.
- Links and buttons in the public header and the admin top bar carry an icon for that action. A signed-in person's name is the link to their account. There is no separate Account link.
- On a narrow screen the header stacks: the name stays on the first row, and the links, buttons, and language menu wrap below it so they do not cover each other.
- On a restaurant menu, a signed-in customer who is not already registered with that restaurant sees **Register with this restaurant** under the name. Guests still use **Register**.
- Advanced and Premium restaurants show the average stars and the review count before **Write a review**, and a page at `/m/{slug}/reviews` (for example `/m/harbor-and-rye/reviews`). The count and the average open that page. Each dish shows its star average beside the name. The written reviews and the form stay closed until the visitor opens **Reviews** on that dish.
- **Send a comment** sits beside **Write a review**. It has its own icon and fill. On a menu that does not take reviews, only the comment button is shown. The form is at the bottom of the menu. Name, email, and the comment are required. Phone is optional.
- Each dish can be shared to Facebook, Instagram, X, WhatsApp, email, Telegram, and Pinterest, or the link can be copied. The dish address is `/m/{slug}/dish/{id}`. On a private address such as localhost, Facebook and Instagram cannot attach that link, so the address is copied and a note says where to paste it.

## Reviews

Reviews exist only for restaurants in the Advanced or Premium category. Free and Basic restaurants do not show a review link, a dish average, or a review form.

A registered customer can publish more than one review of a restaurant and of each dish. A review is 1 to 5 stars and an optional comment of up to 1000 characters. It can be published without a name. A published review cannot be edited. Restaurant owners and system admins cannot post reviews. A guest is sent to sign in first and comes back to the review they were writing.

An unavailable dish keeps the reviews it already has, and its average stays next to the name. It does not accept a new review. A dish hidden from the menu is not listed.

On the menu, the average stars and the number of reviews come before **Write a review**. Both open the public reviews page.

The public page and the restaurant owner's dashboards hide the name when the customer chose to publish without one. The system administrator always sees the customer's name and email, plus whether the review was anonymous.

Both owner dashboards filter as soon as a dropdown changes, and the average and count follow the filter:

- Restaurant reviews: stars, user, and order (newest, oldest, most stars, fewest stars). Choosing a named customer leaves that customer's anonymous reviews out.
- Dish reviews: the same filters, plus the dish. Reviews of unavailable dishes stay in the list and are marked unavailable.

The system administrator has the same filters, plus the restaurant, and choosing a customer includes that customer's anonymous reviews.

## Comments

Anyone can send a comment without an account. Name and email are required. Phone is optional. The comment can be up to 2000 characters. The same visitor can send up to five comments an hour to the site, and up to five an hour to each restaurant. Those limits are counted separately.

The contact page is for the people who run the site. Each restaurant menu has its own form.

**Comments** in the restaurant admin menu lists only that restaurant. **Comments** in the system admin menu lists the site and every restaurant. Each comment is labeled **Administrators** or with the restaurant name. The system list has a place filter: all comments, only the administrators, or one restaurant. Both lists also filter by name, email, and whether a reply has been sent. The filters apply as soon as a field changes.

The reply box stays closed until the arrow is opened. A reply is emailed to the address on the comment and stored with it. A comment can be answered again. A restaurant reply uses that restaurant's name. On a local copy the message is shown on the page instead of being emailed. On the live site the comment is marked answered only after the email is sent.

## Restaurant membership

A registered customer can belong to more than one restaurant. Restaurant admins and system admins are never stored as customers.

- Creating an account from a restaurant's registration link registers that person with the restaurant. Signing in with an existing customer account from that same link adds the restaurant. A registration that is not tied to a restaurant does not add one.
- On the account page, a customer sees each restaurant they belong to and can leave it. They can also choose another published restaurant and join it. Leaving still works if that restaurant is no longer public.
- A system admin sets a customer's restaurants with checkboxes on the user form. Saving replaces that list. The user list shows those names in the restaurant column. Changing the person to a restaurant admin or a system admin clears the customer restaurants. A restaurant admin still belongs to exactly one restaurant, chosen with a single restaurant field.
- The restaurant dashboard lists the name and email of each customer registered with that restaurant. The owner does not edit that list.

## Change log

**Change log** is its own page in the restaurant admin menu and in the system admin menu. It is not on the dashboard, the restaurant list, or a restaurant's edit page.

The restaurant admin page shows that restaurant only. The system admin page shows every restaurant and adds a restaurant column and filter.

Each row has the user, area (restaurant, branding, category, or dish), action (created, updated, deleted, toggled, or moved), subject, the change text, and the timestamp. Filters match those fields and apply as soon as a field changes. A text filter matches part of the value. The timestamp filter is one calendar day. The page shows the latest 200 matching rows. The log keeps the name of the person who made the change, including after that account is deleted.

Categories, dishes, and restaurants also store who last updated them. That name appears under the category or dish when it is known.

## Language

A language menu at the top of each page switches static labels between Spanish and English. Spanish is selected until a visitor chooses English. The browser remembers that choice.

Categories and dishes store an English and a Spanish name and description. Branding stores an English and a Spanish tagline and description. The language menu switches the text guests see. A blank Spanish field shows the English text. The restaurant name, link, contact details, prices, photos, and QR code stay the same in both languages.

Admin forms keep the two languages on separate tabs. The language menu translates the labels on those forms and does not swap the values typed into the fields.

## What admins manage

Restaurant admin:

- Categories and dishes, each with English and Spanish name and description, plus price, photo, availability, and order. A restaurant can add categories and dishes only while it is under its limit. Items already saved stay, and they can still be edited. The add form stays hidden once the limit is reached.
- **Import menu** uploads a PDF, Word, text, CSV, spreadsheet, or image, sends it to the same OpenAI key as Suggest, and shows a review list with English and Spanish names and descriptions. The owner can edit the list, uncheck items, and choose a category for each dish. Saving creates new categories and dishes. A dish whose category already exists is added to that category. Existing categories and dishes are not overwritten. A blank or invalid price is saved as 0.00. Duplicate dish names in the same category are skipped. Plan limits still apply. One successful read counts as one suggestion for the day. Import is hidden when that restaurant's daily suggestion limit is 0. A system admin turns menu import on or off for each restaurant. Premium restaurants start with it on. Free, Basic, and Advanced restaurants start with it off. The owner sees **Import menu** in the side list only when it is on.
- Branding: name, English and Spanish tagline and description, logo, colors, phone, address, website, email, currency symbol, publish flag, and links for Facebook, Instagram, TikTok, Waze, WhatsApp, and Uber Eats. A blank link hides that icon on the menu.
- A QR code for that restaurant's public link
- Their own account password
- A read-only plan on the dashboard: the name (Free, Basic, Advanced, or Premium), the date it begins, the date it finishes, and whether it is current, has not begun, or has finished
- The customers registered with that restaurant, listed on the dashboard
- A change log for that restaurant
- Comments sent from that restaurant's menu, with a reply by email
- On Advanced and Premium: dashboards for restaurant reviews and dish reviews
- **Suggest** beside a category or dish name, on both language tabs. It asks OpenAI for an English and Spanish name and description and fills those fields. Nothing is saved until the owner saves the form. Set `ai.api_key` in `config/app.php` on that server. Leave the key empty and Suggest explains that it is missing. The button is hidden when that restaurant's daily limit is 0. On the category and dish pages, when Suggest is shown, a line reads how many suggestions were used today out of the number allowed, such as 2 of 30. If the category has no suggestion cap, the line shows only how many were used today. The number updates after each request. The limit is the number on the restaurant, or, when that field is blank, the number for its category under **Limits**. The count is shared by the restaurant and starts again the next day.

The admin sidebar shows an icon beside each item. A restaurant owner sees Dashboard, Branding, Categories, Dishes, Import menu, QR code, Comments, Reviews, Dish reviews, Change log, and View menu. Import menu appears only when a system admin has turned it on for that restaurant. Reviews and Dish reviews appear only on Advanced and Premium. **View menu** opens that restaurant's public menu in a new tab. A system admin sees Overview, Public directory, Restaurants, Users, Email owners, Limits, Advertising, Comments, Reviews, Dish reviews, and Change log.

System admin:

- Create and edit restaurants, including which account owns each one, both branding languages, and a category: Free, Basic, Advanced, or Premium. Existing restaurants are Free. Reviews are available only to Advanced and Premium. For categories and for dishes, a restaurant can use the category default, a number of its own, or no limit. Suggestions per day use the category number when the restaurant field is blank, or the number entered for that restaurant. **Enable menu import** is on for a new Premium restaurant and off for the other categories. A system admin can turn it on or off later.
- The dates a plan begins and finishes. A new restaurant starts with one year, from today through the same date next year. Both dates can be changed, and the finish must be on or after the start. The restaurant list shows those dates. A restaurant outside them is marked outside the plan and is hidden from guests.
- Menu limits, under **Limits**, set the category defaults for categories, dishes, and suggestions per day. A blank category or dish field means no limit. Suggestions per day start at 30, and **No limit** removes that cap. The category and dish defaults are Free 1 category and 5 dishes, Basic 3 and 15, Advanced 5 categories and no dish limit, and Premium no limit.
- The site logo and the name shown next to it. Leave the name blank to keep WebMenu. The name can be up to 40 characters. On the same page, after the name: the site social links, then phone, address, email, and website. Empty social and contact fields are hidden on the homepage.
- Create users and set or reset any password. The user list filters by name, email, and role as soon as the field changes, and shows the restaurants a customer belongs to.
- Email active restaurant admins from **Email owners**. See [Email](#email).
- Choose the restaurants a registered customer belongs to
- A change log for every restaurant, with the same filters plus the restaurant
- Homepage ads: image, title, description, optional price, show or hide, order, edit, and delete. The list filters by title, description, whether the ad is in the carousel, and whether it has a price, as soon as a field changes.
- Dashboards for every restaurant review and every dish review. The customer stays visible when a review was published without a name.
- Every comment, from the contact page and from restaurant menus. Filter by place, name, email, and status, and reply by email. A reply to a restaurant comment is sent in that restaurant's name.

Photos are JPG, PNG, WEBP, or GIF, up to 5 MB and 8000 pixels on a side. The app asks PHP to allow uploads up to 8 MB (`upload_max_filesize`) and forms up to 16 MB (`post_max_size`).

## Local setup (XAMPP)

This copy was built against XAMPP at `C:\xampp2026` (Apache, PHP 8.2, MariaDB). PHP and MySQL do not need to be on your PATH if you call them from that folder.

1. Start Apache and MySQL from the XAMPP control panel.
2. Point the site at this folder. With the project in `C:\Users\your-user\WebMenu`, a directory junction is enough:

   ```bat
   mklink /J C:\xampp2026\htdocs\webmenu C:\Users\magui\WebMenu
   ```

   Apache needs `AllowOverride All` for `htdocs` and `rewrite_module` loaded, so `/m/{slug}` works.
3. Create the database and demo data:

   ```bat
   C:\xampp2026\mysql\bin\mysql.exe -u root -e "source C:/Users/your-user/WebMenu/sql/schema.sql"
   ```

   `sql/schema.sql` drops and recreates the `webmenu` database. Do not import it over a database you want to keep.
4. Open [http://localhost/webmenu/](http://localhost/webmenu/).

`config/app.php` defaults to host `127.0.0.1`, database `webmenu`, user `root`, and an empty password. Change `pass` if your MySQL root password is not empty. Leave `base_url` empty so the app detects whether it lives at `/` or in a subfolder such as `/webmenu`.

### Demo accounts

These accounts are created by `sql/schema.sql`. Change them before anyone else can reach the site.

| Email | Password | Role |
| --- | --- | --- |
| admin@webmenu.test | Password!Admin | System admin |
| owner@harbor.test | Password!Harbor | Harbor & Rye |
| owner@mesa.test | Password!Mesa | Mesa Verde |
| member@webmenu.test | Password!Guest | Registered user |

Harbor & Rye is at `/m/harbor-and-rye`. Mesa Verde is at `/m/mesa-verde`.

## Email

Welcome, password-reset, comment-reply, and new-owner messages use the site name and logo. Spanish comes first and English follows. When a system admin creates a restaurant and adds an owner, that owner receives the restaurant name, the owner admin page, the username, and a reminder to change the temporary password from Forgot password on the login page. A welcome sent from a restaurant's registration link also names that restaurant and shows its logo when one is on file. If the restaurant has no logo, the message shows the restaurant's initial. A registration that is not tied to a restaurant has no restaurant block. A reply to a restaurant comment uses that restaurant's name, and its logo when one is on file.

**Email owners** is a system admin page. It sends one message to every active restaurant admin, to the active admins of one restaurant, or to people chosen one by one. Disabled admins are left out. Sending to everyone asks for confirmation. The From address is typed on that page and kept for the next message. Use a mailbox on the site's domain. That same address is the To address. The owners are blind copies, so they do not see each other. The message is sent as written, with the site name and logo. After a real send, the page says the email went out and to check the spam folder.

Each of those messages is stored in `sent_emails`: who sent it, the From name and address, the To address, every blind copy, the subject, the plain text, the HTML, how many people were copied, the status, and the time. The page lists the latest 50. A local copy is stored as a local preview. On the hosted site a successful send is stored as sent, and a rejected one as not sent.

- With `env` set to `local`, mail is not sent. After registration, the next page shows the welcome message. On the forgot-password page, a matching account shows the reset message and a button that opens the reset link. A comment reply is shown on the comments page. **Email owners** shows the message on the page instead of sending it.
- With `env` set to `production`, the app sends these messages with PHP `mail()`. Set `mail.from_email` to a real mailbox on the hosted domain (the envelope sender is that address). **Email owners** uses the From address saved on that page, not `mail.from_email`. If the welcome message cannot be sent, the account is still created and the page says so. If the reset message cannot be sent, the reset is cancelled and the page asks you to fix the From address or have a system admin set the password. If a comment reply cannot be sent, the comment stays unanswered. A password reset, a welcome, and a comment reply also say to check the spam folder when the message is sent.

Reset links expire after one hour. A system admin can still set any user's password directly.

## Putting it on WebhostingPad (or similar cPanel hosting)

1. Upload the project into `public_html`, or into a subfolder such as `public_html/WebMenu82`.
2. Use PHP 8.2 or newer. In cPanel's MultiPHP INI Editor, set `upload_max_filesize` to `8M` and `post_max_size` to `16M` if the host default is lower. `.user.ini` and `.htaccess` request the same limits.
3. Create a MySQL database and user in cPanel. The names are usually prefixed, for example `cpaneluser_webmenu`. The host is `localhost`.
4. Import the schema with phpMyAdmin. Remove the `CREATE DATABASE` and `USE webmenu` lines first, and import into the cPanel database. Importing `schema.sql` as-is deletes existing tables.
5. Edit `config/app.php` on the server only:

   - `env` => `production`
   - `db.host` => `localhost`
   - `db.name`, `db.user`, and `db.pass` => the cPanel database account
   - `mail.from_email` => a mailbox on that domain, such as `noreply@yourdomain.com`
   - `ai.api_key` => the OpenAI key for name suggestions and menu import, or leave it empty. `ai.model` is `gpt-4o-mini`
   - leave `base_url` empty unless auto-detect picks the wrong folder

6. Make `uploads/` writable by PHP (typically `755`). The app stores dish photos in `uploads/{restaurantId}/`, ads in `uploads/ads/`, and the site logo in `uploads/site/`. An existing database gains new columns, including the comments table and the suggestion limits, the first time a page loads after an upload. Do not import `schema.sql` over that database.
7. Turn on AutoSSL so the site is served over HTTPS, then print QR codes again. A QR code uses the address of the site where it was generated.
8. Replace the demo passwords.

`config/`, `includes/`, `sql/`, and `storage/` are blocked from the web. Session files are stored in `storage/sessions`, which is also blocked. Do not leave the local `config/app.php` (empty root password, `env` = `local`) on the public server.

Changed files can be uploaded from this computer with `deploy/upload-webhostingpad.ps1`. That folder is not in git. Put the host, FTP user, password, and target folder for `development`, `staging`, and `production` in `deploy/environments.json`. The password can instead be the `WEBHOSTINGPAD_FTP_PASSWORD` environment variable.

```powershell
.\deploy\upload-webhostingpad.ps1 -DryRun
.\deploy\upload-webhostingpad.ps1 -Environment development
.\deploy\upload-webhostingpad.ps1 -Environment staging
.\deploy\upload-webhostingpad.ps1 -Environment production
.\deploy\upload-webhostingpad.ps1 -Environment production -FtpUser "user@host.com" -RemoteDir "public_html/WebMenuBZ"
```

`-DryRun` lists the files and does not connect. `-FtpUser` and `-RemoteDir` override the config for one run. The script always skips `config/app.php`, even if that path is removed from the exclude list, plus `storage/` and `uploads/`. Update `config/app.php` on the server by hand.

A merge into `Development`, `Staging`, or `master` uploads only the files changed in that pull request to the matching WebHostingPad site. See [GitHub branches](#github-branches).

## GitHub branches

The repository is [maguilar30/WebMenu](https://github.com/maguilar30/WebMenu). `Development`, `Staging`, and `master` are protected. Direct commits to those branches are blocked, including for the repository owner. Create a working branch, then open a pull request.

| Branch | How changes land | Approval |
| --- | --- | --- |
| `Development` | Pull request from a working branch | None. A developer can merge the pull request. The merge uploads the files changed in that pull request to WebHostingPad development and deletes the working branch. |
| `Staging` | Pull request from `Development` only | The repository owner must approve. The `require-development` check must pass. The merge uploads the files changed in that pull request to WebHostingPad staging. |
| `master` | Pull request from `Staging` only | The repository owner must approve. The `require-staging` check must pass. The merge uploads the files changed in that pull request to WebHostingPad production. |

1. Branch from `Development`.
2. Open a pull request into `Development` and merge it. No review is required. That merge starts the **Deploy Development** workflow, which uploads only the files changed in that pull request to the WebHostingPad development site. A file deleted in the pull request is removed from that site. Changed files under `docs/` are uploaded with the rest of the pull request. `config/app.php`, `deploy/`, `storage/`, `uploads/`, `.github/`, `README.md`, and `.gitignore` stay off that upload. GitHub then deletes the working branch. `Development`, `Staging`, and `master` stay.
3. Open a pull request from `Development` into `Staging`. A check named `require-development` fails if the source branch is anything other than `Development`. The owner approves that pull request. That merge starts the **Deploy Staging** workflow, which uploads only the files changed in that pull request to the WebHostingPad staging site. The same skip list as Development applies, and `docs/` is uploaded.
4. Open a pull request from `Staging` into `master`. A check named `require-staging` fails if the source branch is anything other than `Staging`. The owner approves that pull request. That merge starts the **Deploy Production** workflow, which uploads only the files changed in that pull request to the WebHostingPad production site. The same skip list as Development applies, and `docs/` is uploaded.

`.github/CODEOWNERS` names the owner as the required reviewer for `Staging` and `master`. A developer pull request into those branches waits for the owner. The owner can merge their own Staging and master pull requests with the repository bypass that applies to pull requests. Direct commits to those branches remain blocked.

The FTP host, user, password, and folder for each site live in GitHub Actions secrets. Those values stay in GitHub.

| Site | Secrets |
| --- | --- |
| Development | `WEBHOSTINGPAD_DEV_FTP_HOST`, `WEBHOSTINGPAD_DEV_FTP_PORT`, `WEBHOSTINGPAD_DEV_FTP_USER`, `WEBHOSTINGPAD_DEV_FTP_PASSWORD`, `WEBHOSTINGPAD_DEV_FTP_REMOTE_DIR` |
| Staging | `WEBHOSTINGPAD_STAGING_FTP_HOST`, `WEBHOSTINGPAD_STAGING_FTP_PORT`, `WEBHOSTINGPAD_STAGING_FTP_USER`, `WEBHOSTINGPAD_STAGING_FTP_PASSWORD`, `WEBHOSTINGPAD_STAGING_FTP_REMOTE_DIR` |
| Production | `WEBHOSTINGPAD_PROD_FTP_HOST`, `WEBHOSTINGPAD_PROD_FTP_PORT`, `WEBHOSTINGPAD_PROD_FTP_USER`, `WEBHOSTINGPAD_PROD_FTP_PASSWORD`, `WEBHOSTINGPAD_PROD_FTP_REMOTE_DIR` |

Each workflow can also be started by hand from the Actions tab. A manual run uploads the files changed in the latest commit on that branch.

## Layout

| Path | Purpose |
| --- | --- |
| `index.php`, `menu.php`, `reviews.php`, `contact.php`, `guide.php` | Public directory, a restaurant menu, that restaurant's reviews, the site contact page, and the owner and guest guide |
| `login.php`, `register.php`, `account.php`, `forgot-password.php`, `reset-password.php` | Accounts |
| `admin/` | Restaurant admin, including the change log, comments, and the review dashboards |
| `system/` | System admin, including ads, menu limits, email to restaurant admins, the change log, comments, and the review dashboards |
| `includes/` | Database, auth, uploads, and page layout |
| `config/app.php` | Environment, database, mail, and the OpenAI key. Updated on the server by hand. |
| `sql/schema.sql` | Fresh database and demo data |
| `uploads/` | Restaurant logos, the site logo, dish photos, and ad images |
| `favicon.ico` | Icon shown in the browser tab |
| `assets/` | CSS and JavaScript, including the language menu |
| `docs/` | Owner and guest guide, architecture notes, and the visual flowchart |
| `.github/` | Code owners, branch source checks, the Development, Staging, and production uploads of pull request files, and deletion of a working branch after it merges into `Development` |
| `deploy/` | Local WebhostingPad upload script and FTP settings. Not in git. |
