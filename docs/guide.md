# How to use WebMenuCR

This guide is for restaurant owners and for guests. The pictures use the sample restaurant Harbor & Rye in English. On the site, the Guide page shows these pictures in English and the same pages in Spanish when the language menu is set to Spanish.

A system administrator creates the restaurant and the owner account. The public link, such as `/m/harbor-and-rye`, is chosen then. An owner cannot change that link later.

## Restaurant owners

Sign in with the email and password from the welcome message. On the login page, **Forgot password** sends a reset link. Check the spam folder if it does not arrive. Change that temporary password from the name in the top bar, which opens the account page.

![Log in](images/en/07-login.png)

After signing in, the restaurant name sits in the top bar. **Menu** opens the side list. On a wide screen that list stays open.

The owner menu is:

1. Dashboard
2. Branding
3. Categories
4. Dishes
5. Import menu, when a system administrator has turned it on
6. QR code
7. Comments
8. Reviews
9. Dish reviews
10. Change log
11. View menu

**Reviews** and **Dish reviews** appear only when the plan is Advanced or Premium. **View menu** opens the public menu in a new tab.

![Owner menu](images/en/09-sidebar.png)

### 1. Check the plan

The dashboard is only for this restaurant. The plan card shows the name (Free, Basic, Advanced, or Premium), the day it starts, the day it finishes, and whether it is current. A system administrator sets those dates. Guests cannot open the menu outside them.

The same page lists people who registered with the restaurant, and shortcuts to dishes, branding, the QR code, and the public menu.

![Dashboard](images/en/08-dashboard.png)

### 2. Set the branding

**Branding** is what guests see at the top of the menu: the name, logo, colors, tagline, description, phone, address, website, and email.

English and Spanish each have a tagline and a description, on separate tabs. A blank Spanish field shows the English text. The restaurant name, prices, photos, and QR code stay the same in both languages. The language menu translates the labels. It does not swap the words typed into the fields.

The public link is shown, and it cannot be edited. Only a system administrator can change it.

![Branding and the public link](images/en/10-branding.png)

Further down the same form:

- **Currency symbol.** New restaurants start with ₡. Prices on the menu use whatever symbol is saved here.
- **Brand color.** This colors the menu header.
- **Show unavailable dishes.** Guests see those dishes marked unavailable. Leave this off to hide them.
- **Publish this menu for guests.** Leave this on when the menu should be public. Owners can still open an unpublished menu.
- **Social networks.** Facebook, Instagram, TikTok, Waze, WhatsApp, and Uber Eats. A blank link hides that icon.
- **Logo.** A square JPG, PNG, WEBP, or GIF up to 5 MB.

Save the form when the fields look right.

![Currency, color, publish, and logo](images/en/11-branding-publish.png)

### 3. Add categories

Categories are the groups guests tap, such as starters, mains, and drinks. Each one has an English name and description and a Spanish name and description. Leave Spanish blank to show the English text.

**Up** and **Down** set the order. **Hide** takes a group off the menu without deleting it. **Delete** removes it and should be used only when the dishes in it are gone or moved.

A plan can limit how many categories a restaurant may add. Items already saved stay and can still be edited. The add form stays hidden once the limit is reached. The line under the title shows how many are in use.

![Categories](images/en/12-categories.png)

On the add and edit forms, **Suggest** can fill the English and Spanish name and description. Nothing is saved until **Save** is pressed. The button is hidden when the restaurant has no suggestions left for the day. A line on the page shows how many were used, such as 1 of 1 suggestions used today.

### 4. Add dishes

Open **Dishes**. Each category has its own list and an **Add dish** link. A dish has:

- English and Spanish name and description
- A price
- A photo
- Available or unavailable
- An order, changed with **Up** and **Down**

The photo, price, and availability stay the same in both languages. **Mark unavailable** keeps the dish on the menu only when branding is set to show unavailable dishes. Otherwise guests no longer see it.

![Dishes](images/en/13-dishes.png)

The dish limit works like the category limit. Harbor has no dish limit, so **Add a dish** stays available. When a limit is reached, dishes already saved can still be edited.

### Import a menu file

**Import menu** reads a PDF, Word, text, CSV, spreadsheet, or photo. It asks for English and Spanish names and descriptions, then shows a review list. Uncheck anything you do not want, edit the words, and choose a category for each dish. Saving creates new categories and dishes. A dish can go into a category that already exists or into a new one. Existing items are not overwritten. A blank price is saved as 0.00. The same daily suggestion limit used by Suggest applies. A system administrator turns this on or off for the restaurant. Premium restaurants start with it on. Other restaurants start with it off. The side list shows Import menu only when it is on.

**Suggest** on the dish form works the same way as on a category: it fills both languages, and the owner saves when the words are right.

### 5. Print the QR code

**QR code** is the card for the table. Scanning it opens this restaurant only. Copy the link, download a PNG, or print the page. Put the card where guests sit. If a system administrator later changes the public link, print a new card.

![QR code](images/en/14-qr.png)

![Copy, download, or print the QR code](images/en/15-qr-actions.png)

### 6. Look at the menu

**View menu** opens the public page. Check the logo, the tagline, the category buttons, the prices, and any dish marked unavailable. Switch the language menu and confirm the Spanish text, or the English fallback where Spanish was left blank.

### 7. Answer comments

Guests can send a comment from the menu without an account. **Comments** lists those messages. Filter by name, email, or whether a reply was sent. **Reply** emails the address on the comment. Tell the guest to check the spam folder. The name and message in the picture below are an example, not a real guest.

![Comments](images/en/16-comments.png)

### 8. Read reviews

On Advanced and Premium, guests who have an account can review the restaurant and individual dishes. **Reviews** and **Dish reviews** in the owner menu show those reviews. The average and the count follow the filters. A review published without a name is shown as anonymous. Owners cannot post reviews, and a published review cannot be edited.

Free and Basic plans do not have these two menu items, and guests do not see a review form.

### 9. See what changed

**Change log** lists edits to this restaurant: who did it, whether it was branding, a category, or a dish, and when. Filters apply as soon as a field changes.

## Guests

No account is required to read a menu.

### Find a restaurant

The homepage explains the service and lists published restaurants. Search by name or address. Each card shows the tagline, the address when one is saved, and how many dishes are available. An advertisement carousel may sit beside the introduction. Contact details for the site, and **Send a comment**, sit under the list when a system administrator has filled them in.

![Homepage](images/en/01-home.png)

![Restaurant list](images/en/01-directory.png)

### Read the menu

Open a card. The header shows the logo, the name, the tagline, the description, and the contact details for that restaurant. Category buttons sit above the dishes. The first tap shows only that category. Tapping it again shows every category.

![Menu header](images/en/02-menu-top.png)

Each dish shows its name, description, and price. A photo appears when the owner added one. Share icons send the dish to Facebook, Instagram, X, WhatsApp, email, Telegram, or Pinterest, or copy the link. On a private address such as a personal computer, Facebook and Instagram cannot attach the link, so the address is copied instead.

![A dish, with share and reviews](images/en/03-menu-dish.png)

### Write a review

Advanced and Premium menus show the average stars and the number of reviews near the restaurant name. Both open the reviews page. Each dish can also show its own average. **Reviews** on a dish opens the written reviews and the form.

A review is 1 to 5 stars and an optional comment. It can be published without a name. Sign in first. Guests who are not signed in see **Log in to write a review**. A published review cannot be changed. Owners and system administrators cannot post reviews.

![Reviews](images/en/05-reviews.png)

### Send a comment to the restaurant

**Send a comment** is beside **Write a review**. On a menu that does not take reviews, only the comment button is shown. The form is at the bottom of the menu. Name, email, and the comment are required. Phone is optional. The restaurant replies by email.

### Create an account

**Register** saves a login. It is optional. From a restaurant's menu, **Register with this restaurant** ties the new account to that place. Someone who already has an account can sign in with the same email and password to join another restaurant. The account page can also leave a restaurant.

Registered customers are the people who can write reviews.

### Contact the site

**Contact** in the public header is for the people who run WebMenuCR, not for one restaurant. The page repeats the site phone and email when those are filled in, and it has its own comment form.

![Contact the site](images/en/06-contact.png)
