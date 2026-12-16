=== RM Local Reviews for Google ===
Contributors: redmustangplugins
Tags: google reviews, review widget, google business profile, testimonials, reviews
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.7.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your Google Business Profile reviews with reviewer photos on your site. Sign in with Google, no API key, no external scripts.

== Description ==

RM Local Reviews for Google shows the reviews from your Google Business Profile on your WordPress site. You connect by signing in with the Google account that manages the profile – no API key, no Google Cloud project, no payment card.

* One-click connection: sign in with the Google account that manages the profile and pick the business from a list.
* Rating, review count and the 10 newest reviews with the reviewer's photo and name (free plan of the RM Local service).
* 8 layouts: panel, carousel, grid, masonry, list, quote, badge, floating badge. 4 themes: light, soft, minimal, dark.
* First-run setup wizard and a "Help" page in the dashboard.
* Automatic refresh every 2 weeks and a "Fetch reviews now" button you can use at any time.
* Filters: minimum rating, reviews with text only, manual hiding of selected reviews.
* Elementor "Google Reviews" widget (REDMUSTANG® category) and a block editor block with a preview.
* Manually added reviews (Facebook, e-mail, Booking, etc.) marked with their source.
* Review collection: link and QR code, a printable card, a [rm_review_button] button, a review request by e-mail, SMS or WhatsApp, and a post-purchase review request for WooCommerce (with the customer's consent).
* E-mail notifications about new reviews (with a warning for a rating of 3 stars or lower).
* No external scripts, no jQuery. The style and script load only where reviews are shown.

= Free and paid plans of the RM Local service =

Reviews are fetched through the RM Local service (see "External services"). On the free plan the service returns the rating, the review count and the 10 newest reviews. Everything in this plugin works on the free plan, with no time limit.

An optional paid plan, used by the separate RM Local Reviews for Google Pro add-on (available from REDMUSTANG®, not in this directory), returns all reviews and owner replies and adds replying to reviews from the dashboard and more frequent refreshing.

== External services ==

This plugin connects to RM Local, a service operated by REDMUSTANG Sp. z o.o. (server: https://plugins.redmustang.pl). On Google's consent screen the connection is shown as "RM Local". The service is required: it gives the plugin access to your reviews through the Google Business Profile API, so you do not need your own Google API key.

* When you connect your Google account: your site address and the dashboard return address are sent to RM Local, and you sign in on Google's own page. RM Local stores an encrypted Google access token and your site address.
* When reviews are fetched (automatically every 2 weeks, or when you click "Fetch reviews now") and when you select a business: the plugin sends the connection ID and secret, the site address and the plugin version. RM Local fetches the data from Google and passes it to your site without storing the reviews.
* When you disconnect the account or delete the plugin: the plugin tells RM Local, which revokes access in Google and removes the connection.

Privacy policy: https://plugins.redmustang.pl/polityka-prywatnosci/
Terms of service: https://plugins.redmustang.pl/regulamin/

Reviewer photos: each Google review comes with the reviewer's profile photo, which Google hosts on its image servers (googleusercontent.com, ggpht.com). These photos are review content supplied by Google, not files of this plugin – all of the plugin's own scripts, styles, fonts and images are bundled and loaded from your site. By default ("Store reviewer photos on this server" in Appearance) the plugin downloads each photo once, when reviews are fetched, and serves it from your own uploads folder, so visitors' browsers make no requests to Google. If you turn this option off, or a photo cannot be downloaded, the photo is displayed directly from Google's image server. No account other than the Google account you connect is needed. Google privacy policy: https://policies.google.com/privacy · Google terms: https://policies.google.com/terms

The data comes from Google Business Profile. Google Business Profile API policies: https://developers.google.com/my-business/content/policies
On your site the plugin keeps a copy of the reviews for at most 30 days; if the copy cannot be refreshed for 30 days, it is removed.

== Installation ==

1. Plugins → Add New → search for "RM Local Reviews for Google" or upload the ZIP → Install → Activate.
2. The setup wizard starts on its own: click "Connect with Google", sign in with the account that manages the profile, and pick the business.
3. Add the "Google Reviews" Elementor widget or the "Google Reviews" Gutenberg block (or the shortcode).

== Frequently Asked Questions ==

= Do I need a Google API key or a Google Cloud project? =

No. You sign in with the Google account that manages your Business Profile and pick the business. The connection runs through the RM Local service (see "External services").

= Are reviewer photos shown? =

Yes. By default the plugin downloads each photo once when reviews are fetched and serves it from your own uploads folder, so visitors' browsers make no requests to Google for photos. You can change this in Appearance.

= Does it load external scripts or slow down my site? =

No external scripts and no jQuery. The plugin's style and script load only on pages where reviews are shown. Reviews are stored on your site and refreshed every 2 weeks, or when you click "Fetch reviews now".

= Which data is sent to the RM Local service? =

Only what is described in "External services": your site address, the connection ID and secret, and the plugin version. Reviews are passed through to your site and are not stored by the service. If you publish reviews, check them against your own privacy policy.

= How many reviews can I show? =

On the free plan of the RM Local service you get the rating, the review count and the 10 newest reviews. All reviews and owner replies need the optional paid plan used by the separate Pro add-on.

= Can I hide a review or show only the good ones? =

You can hide selected reviews manually, set a minimum rating and show only reviews with text. Please keep the display honest and do not use these options to hide all critical reviews.

= Does it work with Elementor and the block editor? =

Yes. There is a "Google Reviews" Elementor widget, a block editor block with a preview and the [rm_google_reviews] shortcode.

= Does it add star ratings to Google search results? =

No. The plugin does not add AggregateRating structured data, because Google does not show stars for reviews a business publishes about itself and such markup may be treated as spam.

== Screenshots ==

1. Card grid layout on the front end, with reviewer photos.
2. Dark theme carousel.
3. Review list layout.
4. Masonry layout.
5. Reviews screen: filter, hide and manage reviews.
6. Appearance screen: 8 layouts, 4 themes, live preview.
7. Collect reviews: review link and QR code.

== Shortcode ==

[rm_google_reviews]                          panel: rating + scrolling reviews
[rm_google_reviews layout="grid" limit="3"]  grid of cards
[rm_google_reviews layout="badge"]           rating badge
Attributes: layout (panel, carousel, grid, masonry, list, quote, badge, floating), theme (light, soft, minimal, dark), limit, min_rating, text_only (0/1), replies (0/1), position (left/right), title, name.

== Notes ==

The plugin does not add structured data with a rating (AggregateRating). Google does not show stars in results for reviews a business publishes about itself on its own site, and such markup may be treated as spam.

== Changelog ==

= 0.7.6 =
* Added "Get Pro" links to Settings, Reviews, Help and Overview pages for easy access to the Pro version.

= 0.7.5 =
* Reviewer photos are now stored on your own server by default (new installations).
* Output escaping hardened across the widget and the dashboard.

= 0.7.4 =
* The plugin is now called RM Local Reviews for Google (new name and text domain).

= 0.7.3 =
* Interface texts are now in English (translations will be provided through translate.wordpress.org).
* Reviews refresh automatically every 2 weeks; "Fetch reviews now" works at any time.
* Clearer description of the RM Local service and its plans.
* Add-ons can add their own fields to RM Local requests (rmgr_connect_request_body filter).

= 0.7.2 =
* Fix: a fatal error on servers without the mbstring extension.
* "Write a review" links accept https addresses only.

= 0.7.0 – 0.7.1 =
* Review request by e-mail, SMS or WhatsApp; request queue for WooCommerce; setup wizard; Help page.

= 0.6.0 =
* First public version: connection through RM Local, 8 layouts, 4 themes, Elementor widget, block and shortcode.
