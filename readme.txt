=== Easy Discounts & Header Countdown for WooCommerce ===
Contributors: excesspronet
Tags: woocommerce, discount, dynamic pricing, countdown, timer
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dynamic pricing rules and countdown timers in one plugin — header bars, product-page timers and discounts that really end when the countdown does.

== Description ==

**Easy Discounts & Header Countdown for WooCommerce** combines a dynamic pricing & discount rules engine with a full countdown timer builder, and links the two: a discount can follow a countdown, so the urgency your shoppers see always matches the price they get.

= Countdown campaigns =

*   **One-time** countdowns to a date (with an optional start date) and **evergreen** countdowns that start from each visitor's first view.
*   Evergreen **detection by cookie or IP address**, and a restart policy: keep expired, restart immediately, or restart on the next page load.
*   **Product pages**: above or below the title, below the review rating, below the price, above or below the "Add to cart" button — on classic themes, **block themes and page builders such as Elementor**.
*   Target all products, specific products or categories, or everything except some — plus "only when in stock" and "only when on sale" conditions.
*   **Header bar**: show any countdown as an announcement bar across the top (or bottom) of every page, dismissible.
*   **Expiry actions**: hide the timer, show a message, redirect, hide the "Add to cart" button, or change product stock status. Add as many as a campaign needs.
*   **Appearance** with a live preview: alignment, units, labels, digit and label colours and sizes, headline text/colour/size/position, and a call-to-action button.
*   Place a timer anywhere with the **Countdown Timer block**, the **Elementor widget**, or the `[ubwc_timer]` shortcode.

= Discount rules =

*   **Product rules** (price struck through on shop, product and cart pages) and **cart rules** (a labelled discount line).
*   **Simple** or **bulk** (quantity tier) discounts: percentage, fixed amount or fixed final price.
*   **Apply when**: apply with other discounts, apply this and discard others, or apply only when no other discount matches. Combined discounts add up on the original price — 10% + 10% is 20%.
*   Start and end dates, priorities, allowed and restricted products (with product search) and categories, "skip items on sale".
*   Customer conditions: login required, allowed roles, don't apply with coupons.
*   Cart conditions: minimum and maximum subtotal, minimum number of items.
*   A "Buy more, save more" table of quantity tiers on product pages, or anywhere with `[ubwc_bulk_table]`.

= Linked offers =

Pick a countdown on a rule's **Schedule & Countdown** tab. The discount starts and stops with the countdown — including each visitor's own evergreen countdown — and the timer shows shoppers "20% off while the timer runs".

= Pro =

A separate Pro edition adds recurring countdowns, restart after a waiting period, user-session detection, coupon expiry, header bar page targeting and colours, advanced timer design and custom CSS, Buy X Get Y, recurring discount days/hours, free-shipping, first-order and loyalty rules, and campaign analytics. The free edition is complete on its own: nothing here stops working without it.

No telemetry, no remote requests, no licence key.

== Installation ==

1.  Upload the `easy-discounts-header-countdown` folder to `/wp-content/plugins/`, or install the zip via *Plugins → Add New → Upload*.
2.  Activate the plugin through the *Plugins* menu.
3.  Go to *Discounts & Countdown* in the admin menu to create your first countdown campaign and discount rule.

WooCommerce must be active. Without it the plugin does nothing and says so on the Plugins screen.

== Frequently Asked Questions ==

= Will this plugin slow my store? =

Discount rules are loaded once per request and cached in memory for that request; the frontend countdown runs in JavaScript using `setInterval`, so the server is not involved once the page has loaded.

= How do linked timers work? =

Create a countdown campaign, then open a discount rule's *Schedule & Countdown* tab and pick it as the linked countdown (or use *Create a linked discount* on the campaign). While the countdown runs, the discount applies; the moment it ends, the discount stops.

= Does the evergreen timer reset if a customer clears cookies? =

Not if you choose *IP address* detection: the start is then also remembered on the server (as a salted hash, never the address itself). With *Cookie* detection, clearing cookies starts a fresh countdown.

= Does this plugin support the new Cart/Checkout blocks? =

Product-scope discounts use core `WooCommerce` price APIs and apply equally to classic and block checkout. Sticky bars and shortcodes render on any front-end page.

= What does the plugin store about my visitors? =

Nothing leaves your site. An evergreen countdown stores a cookie named `ubwc_eg_{campaign ID}` for one year, holding only the time that visitor's countdown started. With *IP address* detection the same start time is also kept on your server for up to 30 days against a salted hash of the address. Closing an announcement bar is remembered in the browser's session storage. Suggested wording for your privacy policy is added under *Settings → Privacy*.

= My product pages are built with Elementor or the Site Editor. Will timers show? =

Yes. Product-page positions work with classic, block and page-builder templates. For exact placement, drop the *Countdown Timer* widget or block into the template, or use `[ubwc_timer]` with no id to show every campaign that targets the product being viewed.

== Screenshots ==

1. A header bar and a product-page countdown, with the linked discount struck through.
2. "Buy more, save more" quantity tiers on the product page.
3. Cart lines show the saving, and cart rules add a labelled discount.
4. Campaign editor — Schedule: one-time or evergreen.
5. Campaign editor — Appearance, with a live preview of the real timer.
6. Campaign editor — Expiry Actions.
7. Countdown campaigns: status, mode, where shown, linked discounts, shortcode.
8. Discount rule editor — General: rule type, method, amount and "Apply when".
9. Discount rules: product and cart rules, with each rule's linked countdown.
10. Dashboard.

== Changelog ==

= 1.2.1 =
* Renamed to "Easy Discounts & Header Countdown for WooCommerce".
* A campaign can now run as many expiry actions as you add; there is no limit of one.
* Markup returned by the shortcodes, the block and the price filters is escaped where it is returned.

= 1.2.0 =
* The editors now show only the settings this plugin provides. Settings of the separate Pro edition are no longer displayed as locked controls. Nothing that worked in 1.1.1 has been removed.
* Information about the Pro edition is now on one "About Pro" page; the banner on Settings and the boxes in the editors are gone.
* "Change product stock status" now runs in small background batches instead of during a visitor's page load.
* The plugin's script and stylesheet are only loaded while a campaign or a discount rule is active, and the script is deferred (WordPress 6.3 and later).
* Privacy: suggested privacy-policy text under Settings → Privacy, describing the countdown cookie.
* Deleting this plugin keeps your campaigns and rules when the Pro edition is installed; on multisite, uninstalling cleans every site.
* WooCommerce is declared as a required plugin (WordPress 6.5 and later) and compatibility with the Cart and Checkout blocks is declared.
* For developers: new filters and actions for adding settings, action types and labels (`ubwc_timer_schema`, `ubwc_rule_schema`, `ubwc_timer_metabox_*`, `ubwc_discount_metabox_*` and others).

= 1.1.1 =
* Security: only users who can manage WooCommerce can create or edit discount rules and countdown campaigns (Authors and Editors previously could).
* Fixed: shop managers could not save the Settings page.
* Fixed: on stores that enter prices including tax, fixed cart discounts and cart subtotal conditions now use the prices shoppers see.
* Fixed: permanently deleting a countdown now ends the discount linked to it.
* Fixed: evergreen countdowns on cached pages now follow each visitor's own start time.
* Fixed: timers show on out-of-stock products in page-builder templates.
* Fixed: "Hide Add to cart" in a header bar no longer hides the button on products the campaign does not target.
* Fixed: "Display on product pages" is respected by the product-mode shortcode, block and widget.
* Fixed: sale prices on products loaded by AJAX (quick view, infinite scroll) show the discount.
* Fixed: empty quantity tiers no longer save example values; unit labels follow the site language.
* Improved: listing screenshots, translation template, clean-up on uninstall.

Earlier versions are listed in changelog.txt.

== Upgrade Notice ==

= 1.2.1 =
New name, and campaigns can run several expiry actions. No settings or data change.

= 1.2.0 =
Cleaner editors, background stock changes, lighter pages and a privacy-policy suggestion. No settings or data change.

= 1.1.1 =
Security fix: restricts discount rules and campaigns to WooCommerce managers. Update recommended.
