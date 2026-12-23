<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

function guide_figure(string $file, string $key, string $caption): void
{
    $english = url('/docs/images/en/' . $file);
    $spanish = url('/docs/images/es/' . $file);
    echo '<figure class="guide-figure">';
    echo '<img src="' . h($english) . '" data-src-en="' . h($english) . '" data-src-es="' . h($spanish) . '" alt="' . h($caption) . '" data-i18n-alt="' . h($key) . '">';
    echo '<figcaption data-i18n="' . h($key) . '">' . h($caption) . '</figcaption>';
    echo '</figure>';
}

render_header('Guide', ['active' => 'guide', 'i18n' => 'nav.guide']);
?>
<div class="guide">
<div class="page-head">
  <h1 data-i18n="nav.guide">Guide</h1>
  <p class="lead" data-i18n="guide.lead">How restaurant owners set up a menu, and how guests read it, share a dish, write a review, and send a comment.</p>
</div>
<p class="help" data-i18n="guide.note">The pictures follow the language menu and use the sample restaurant Harbor &amp; Rye.</p>

<section class="guide-section">
  <h2 data-i18n="guide.owners">Restaurant owners</h2>
  <p data-i18n="guide.ownersIntro">A system administrator creates the restaurant and the owner account. The public link is chosen then. An owner cannot change that link later.</p>
  <p data-i18n="guide.signIn">Sign in with the email and password from the welcome message. On the login page, Forgot password sends a reset link. Check the spam folder if it does not arrive. Change that temporary password from the name in the top bar, which opens the account page.</p>
  <?php guide_figure('07-login.png', 'guide.fig.login', 'Log in'); ?>

  <h3 data-i18n="nav.menu">Menu</h3>
  <p data-i18n="guide.navLead">After signing in, the restaurant name sits in the top bar. Menu opens the side list. On a wide screen that list stays open.</p>
  <ol>
    <li data-i18n="nav.dashboard">Dashboard</li>
    <li data-i18n="nav.branding">Branding</li>
    <li data-i18n="nav.categories">Categories</li>
    <li data-i18n="nav.dishes">Dishes</li>
    <li data-i18n="guide.navImport">Import menu, when a system administrator has turned it on</li>
    <li data-i18n="nav.qr">QR code</li>
    <li data-i18n="nav.comments">Comments</li>
    <li data-i18n="nav.reviews">Reviews</li>
    <li data-i18n="nav.dishReviews">Dish reviews</li>
    <li data-i18n="nav.changes">Change log</li>
    <li data-i18n="nav.viewMenu">View menu</li>
  </ol>
  <p data-i18n="guide.navReviews">Reviews and Dish reviews appear only when the plan is Advanced or Premium.</p>
  <p data-i18n="guide.navView">View menu opens the public menu in a new tab.</p>
  <?php guide_figure('09-sidebar.png', 'guide.fig.nav', 'Owner menu'); ?>

  <h3 data-i18n="guide.planTitle">1. Check the plan</h3>
  <p data-i18n="guide.planBody">The dashboard is only for this restaurant. The plan card shows the name (Free, Basic, Advanced, or Premium), the day it starts, the day it finishes, and whether it is current. A system administrator sets those dates. Guests cannot open the menu outside them.</p>
  <p data-i18n="guide.planMore">The same page lists people who registered with the restaurant, and shortcuts to dishes, branding, the QR code, and the public menu.</p>
  <?php guide_figure('08-dashboard.png', 'guide.fig.dashboard', 'Dashboard'); ?>

  <h3 data-i18n="guide.brandTitle">2. Set the branding</h3>
  <p data-i18n="guide.brandBody">Branding is what guests see at the top of the menu: the name, logo, colors, tagline, description, phone, address, website, and email.</p>
  <p data-i18n="guide.brandLang">English and Spanish each have a tagline and a description, on separate tabs. A blank Spanish field shows the English text. The restaurant name, prices, photos, and QR code stay the same in both languages. The language menu translates the labels. It does not swap the words typed into the fields.</p>
  <p data-i18n="guide.brandLink">The public link is shown, and it cannot be edited. Only a system administrator can change it.</p>
  <?php guide_figure('10-branding.png', 'guide.fig.brand', 'Branding and the public link'); ?>
  <p data-i18n="guide.brandMore">Further down the same form:</p>
  <ul>
    <li data-i18n="guide.brandCurrency">Currency symbol. New restaurants start with ₡. Prices on the menu use whatever symbol is saved here.</li>
    <li data-i18n="guide.brandColor">Brand color. This colors the menu header.</li>
    <li data-i18n="guide.brandUnavailable">Show unavailable dishes. Guests see those dishes marked unavailable. Leave this off to hide them.</li>
    <li data-i18n="guide.brandPublish">Publish this menu for guests. Leave this on when the menu should be public. Owners can still open an unpublished menu.</li>
    <li data-i18n="guide.brandSocial">Social networks. Facebook, Instagram, TikTok, Waze, WhatsApp, and Uber Eats. A blank link hides that icon.</li>
    <li data-i18n="guide.brandLogo">Logo. A square JPG, PNG, WEBP, or GIF up to 5 MB.</li>
  </ul>
  <p data-i18n="guide.brandSave">Save the form when the fields look right.</p>
  <?php guide_figure('11-branding-publish.png', 'guide.fig.brandMore', 'Currency, color, publish, and logo'); ?>

  <h3 data-i18n="guide.catTitle">3. Add categories</h3>
  <p data-i18n="guide.catBody">Categories are the groups guests tap, such as starters, mains, and drinks. Each one has an English name and description and a Spanish name and description. Leave Spanish blank to show the English text.</p>
  <p data-i18n="guide.catOrder">Up and Down set the order. Hide takes a group off the menu without deleting it. Delete removes it and should be used only when the dishes in it are gone or moved.</p>
  <p data-i18n="guide.catLimit">A plan can limit how many categories a restaurant may add. Items already saved stay and can still be edited. The add form stays hidden once the limit is reached. The line under the title shows how many are in use.</p>
  <?php guide_figure('12-categories.png', 'guide.fig.categories', 'Categories'); ?>
  <p data-i18n="guide.suggest">On the add and edit forms, Suggest can fill the English and Spanish name and description. Nothing is saved until Save is pressed. The button is hidden when the restaurant has no suggestions left for the day. A line on the page shows how many were used.</p>

  <h3 data-i18n="guide.dishTitle">4. Add dishes</h3>
  <p data-i18n="guide.dishBody">Open Dishes. Each category has its own list and an Add dish link. A dish has an English and Spanish name and description, a price, a photo, available or unavailable, and an order changed with Up and Down.</p>
  <p data-i18n="guide.dishSame">The photo, price, and availability stay the same in both languages. Mark unavailable keeps the dish on the menu only when branding is set to show unavailable dishes. Otherwise guests no longer see it.</p>
  <?php guide_figure('13-dishes.png', 'guide.fig.dishes', 'Dishes'); ?>
  <p data-i18n="guide.dishLimit">The dish limit works like the category limit. When a limit is reached, dishes already saved can still be edited.</p>
  <p data-i18n="guide.dishSuggest">Suggest on the dish form works the same way as on a category: it fills both languages, and the owner saves when the words are right.</p>

  <h3 data-i18n="guide.importTitle">Import a menu file</h3>
  <p data-i18n="guide.importBody">Import menu reads a PDF, Word, text, CSV, spreadsheet, or photo and fills English and Spanish names and descriptions. Review the list, uncheck anything you do not want, then save. New groups are created, and dishes can go into an existing category or a new one. A blank price is saved as 0.00. The same daily suggestion limit used by Suggest applies.</p>

  <h3 data-i18n="guide.qrTitle">5. Print the QR code</h3>
  <p data-i18n="guide.qrBody">QR code is the card for the table. Scanning it opens this restaurant only. Copy the link, download a PNG, or print the page. Put the card where guests sit. If a system administrator later changes the public link, print a new card.</p>
  <?php guide_figure('14-qr.png', 'guide.fig.qr', 'QR code'); ?>
  <?php guide_figure('15-qr-actions.png', 'guide.fig.qrActions', 'Copy, download, or print the QR code'); ?>

  <h3 data-i18n="guide.previewTitle">6. Look at the menu</h3>
  <p data-i18n="guide.previewBody">View menu opens the public page. Check the logo, the tagline, the category buttons, the prices, and any dish marked unavailable. Switch the language menu and confirm the Spanish text, or the English fallback where Spanish was left blank.</p>

  <h3 data-i18n="guide.commentTitle">7. Answer comments</h3>
  <p data-i18n="guide.commentBody">Guests can send a comment from the menu without an account. Comments lists those messages. Filter by name, email, or whether a reply was sent. Reply emails the address on the comment. Tell the guest to check the spam folder. The name and message in the picture are an example, not a real guest.</p>
  <?php guide_figure('16-comments.png', 'guide.fig.comments', 'Comments'); ?>

  <h3 data-i18n="guide.reviewTitle">8. Read reviews</h3>
  <p data-i18n="guide.reviewBody">On Advanced and Premium, guests who have an account can review the restaurant and individual dishes. Reviews and Dish reviews in the owner menu show those reviews. The average and the count follow the filters. A review published without a name is shown as anonymous. Owners cannot post reviews, and a published review cannot be edited.</p>
  <p data-i18n="guide.reviewFree">Free and Basic plans do not have these two menu items, and guests do not see a review form.</p>

  <h3 data-i18n="guide.logTitle">9. See what changed</h3>
  <p data-i18n="guide.logBody">Change log lists edits to this restaurant: who did it, whether it was branding, a category, or a dish, and when. Filters apply as soon as a field changes.</p>
</section>

<section class="guide-section">
  <h2 data-i18n="guide.guests">Guests</h2>
  <p data-i18n="guide.guestsLead">No account is required to read a menu.</p>

  <h3 data-i18n="guide.findTitle">Find a restaurant</h3>
  <p data-i18n="guide.findBody">The homepage explains the service and lists published restaurants. Search by name or address. Each card shows the tagline, the address when one is saved, and how many dishes are available. An advertisement carousel may sit beside the introduction. Contact details for the site, and Send a comment, sit under the list when a system administrator has filled them in.</p>
  <?php guide_figure('01-home.png', 'guide.fig.home', 'Homepage'); ?>
  <?php guide_figure('01-directory.png', 'guide.fig.directory', 'Restaurant list'); ?>

  <h3 data-i18n="guide.menuTitle">Read the menu</h3>
  <p data-i18n="guide.menuBody">Open a card. The header shows the logo, the name, the tagline, the description, and the contact details for that restaurant. Category buttons sit above the dishes. The first tap shows only that category. Tapping it again shows every category.</p>
  <?php guide_figure('02-menu-top.png', 'guide.fig.menuTop', 'Menu header'); ?>
  <p data-i18n="guide.dishGuest">Each dish shows its name, description, and price. A photo appears when the owner added one. Share icons send the dish to Facebook, Instagram, X, WhatsApp, email, Telegram, or Pinterest, or copy the link. On a private address such as a personal computer, Facebook and Instagram cannot attach the link, so the address is copied instead.</p>
  <?php guide_figure('03-menu-dish.png', 'guide.fig.dish', 'A dish, with share and reviews'); ?>

  <h3 data-i18n="guide.reviewGuestTitle">Write a review</h3>
  <p data-i18n="guide.reviewGuestBody">Advanced and Premium menus show the average stars and the number of reviews near the restaurant name. Both open the reviews page. Each dish can also show its own average. Reviews on a dish opens the written reviews and the form.</p>
  <p data-i18n="guide.reviewGuestMore">A review is 1 to 5 stars and an optional comment. It can be published without a name. Sign in first. Guests who are not signed in see Log in to write a review. A published review cannot be changed. Owners and system administrators cannot post reviews.</p>
  <?php guide_figure('05-reviews.png', 'guide.fig.reviews', 'Reviews'); ?>

  <h3 data-i18n="guide.commentGuestTitle">Send a comment to the restaurant</h3>
  <p data-i18n="guide.commentGuestBody">Send a comment is beside Write a review. On a menu that does not take reviews, only the comment button is shown. The form is at the bottom of the menu. Name, email, and the comment are required. Phone is optional. The restaurant replies by email.</p>

  <h3 data-i18n="guide.accountTitle">Create an account</h3>
  <p data-i18n="guide.accountBody">Register saves a login. It is optional. From a restaurant's menu, Register with this restaurant ties the new account to that place. Someone who already has an account can sign in with the same email and password to join another restaurant. The account page can also leave a restaurant.</p>
  <p data-i18n="guide.accountReviews">Registered customers are the people who can write reviews.</p>

  <h3 data-i18n="guide.contactTitle">Contact the site</h3>
  <p data-i18n="guide.contactBody">Contact in the public header is for the people who run this site, not for one restaurant. The page repeats the site phone and email when those are filled in, and it has its own comment form.</p>
  <?php guide_figure('06-contact.png', 'guide.fig.contact', 'Contact the site'); ?>
</section>
</div>
<?php render_footer(); ?>
