=== OtkazPro – Withdrawal Button for WooCommerce ===
Contributors: projectyordanov
Tags: woocommerce, withdrawal, right of withdrawal, returns, gdpr
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The online “withdraw from the contract” button and form required by EU Directive 2023/2673 – for WooCommerce stores in Bulgaria and the EU.

== Description ==

Since 2026, online shops in the EU must let consumers withdraw from a distance contract through an easily accessible online function (EU Directive 2023/2673; in Bulgaria Art. 52a of the Consumer Protection Act, in force since 24 September 2026). OtkazPro adds exactly that to WooCommerce – without forcing the customer to log in or give a reason.

**For the customer – two clicks**

* A clearly labelled **“Withdraw from the contract here”** button: in order emails, in My account → Orders, and on a dedicated page you can link from the footer.
* Guests find their order with the order number + email; links from emails open the order directly.
* All eligible products are pre-selected; the customer can untick products or lower quantities (**partial withdrawal**), then clicks **“Confirm withdrawal”**.
* A confirmation with the statement number, date, time, products and the full text of the statement is emailed immediately (durable medium).

**For the shop**

* Register of all statements (WooCommerce → Withdrawals) with filters, CSV export, IP and user agent as evidence, and “Resend confirmation”.
* **Refund deadline tracking:** every statement shows how many days are left of the 14-day refund deadline. A daily email reminds the store of withdrawals whose deadline is near or past, and a withdrawal is marked as processed automatically when you refund the order.
* **“Prepare refund”** opens the order with the WooCommerce refund form already filled in with the products and quantities of the statement – you check the amount and confirm the refund.
* Order note, order meta box, badge in the orders list and an indicative “in time / late” marker (the form itself never closes).
* Store notification email with a link to the order.
* Products, variations or categories can be marked as **excluded from the right of withdrawal** (e.g. personalised or perishable goods) – soft mode (selectable with a warning) or strict mode. Optional storefront label in product, cart and checkout pages (classic and block checkout).
* Optional custom order status “Withdrawal requested”.

**Built to keep working**

* Works with any theme (shortcode `[otkazpro]`), page builders such as Elementor, classic and block themes.
* If the form page is missing or unpublished, links automatically fall back to a built-in page, so the function never disappears.
* Sends “do not cache” signals to page caches and CDNs and **checks itself** whether the form page is cached (WooCommerce settings and Tools → Site Health).
* Adds the withdrawal link to order emails even when an email template plugin replaces the WooCommerce templates.
* HPOS compatible, WPML / Polylang ready, accessible (keyboard, screen readers), works without JavaScript.
* GDPR: personal data exporter, retention period with automatic deletion, privacy policy text suggestion.

**Languages:** English. Translations, including Bulgarian, are delivered automatically through translate.wordpress.org.

This plugin does not provide legal advice. Your terms and conditions and the information on the right of withdrawal remain your responsibility.

== Installation ==

1. Install and activate the plugin (WooCommerce 8.0 or newer is required).
2. A page “Withdrawal from contract” with the `[otkazpro]` shortcode is created automatically. If a page with that address already exists, you are asked whether to use it or create a new one – nothing is overwritten.
3. Go to **WooCommerce → Settings → Withdrawal** and set the store notification email, accent colour and return instructions.
4. Add a footer / menu link with the text “Withdraw from the contract here” pointing to the form page (the URL is shown in the settings).
5. Exclude the form page from your page cache and run **“Check cache now”** in the settings.
6. Mark products or categories that are excluded from the right of withdrawal (Product → Advanced, or the category edit screen).

== Frequently Asked Questions ==

= Does the customer need an account? =

No. Guests find the order with its number and the email used for the order, or open the direct link from the order email.

= Does the plugin cancel the order or refund the payment? =

No. It records the statement, notifies you and confirms it to the customer. Refunds and returns are processed manually by the shop.

= Does the form close after 14 days? =

No. The function is always available for eligible orders; the indicative deadline is shown only to the shop in the admin.

= Is a reason required? =

No. An optional, never mandatory reason field can be enabled in the settings.

= Is it compatible with my cache plugin? =

The plugin tells page caches not to cache the form page (DONOTCACHEPAGE, Cache-Control, CDN headers, LiteSpeed, FlyingPress, WP Rocket) and the form keeps working even if a cache ignores this. The built-in cache check tells you if the page is still cached and what to exclude.

= Can I change the texts? =

Yes – all texts (buttons, statement template, return instructions) are editable in the settings and translatable with WPML / Polylang. Templates can be overridden in your theme under `woocommerce/otkazpro/`.

= What data is stored? =

Name, email, order, selected products, statement text, date/time, IP address and user agent – as evidence of the statement. Records are deleted automatically after the configured retention period (default 5 years).

= Who can see and process the withdrawals? =

Everyone who can manage the orders in WooCommerce → Orders, for example shop managers and warehouse staff with access to orders. The OtkazPro settings stay limited to users who can manage WooCommerce. Developers can change the capability with the `otkazpro_capability` filter.

= Does the plugin connect to external services? =

No. All data stays in your WordPress database and nothing is sent to third parties. The only HTTP requests the plugin makes are to your own site: the cache check loads your withdrawal form page to verify that it is not served from a page cache.

== Screenshots ==

1. Step 2 – the customer selects products and confirms the withdrawal.
2. Success screen with statement number, date and time.
3. Register of withdrawal statements with the 14-day refund deadline of each withdrawal.
4. Settings.
5. “Prepare refund” fills in the WooCommerce refund form with the products and quantities of the statement.
6. Confirmation email sent to the customer immediately after the withdrawal (durable medium).

== Changelog ==

= 2.4.0 =
* New: “Withdrawn by the customer” for withdrawals submitted by mistake (the customer keeps the goods). The shop writes how the customer confirmed it; the withdrawal is closed without a refund and without a reminder, and the note is added to the order, the statement view and the CSV export.
* New: refund status filter “Withdrawn by the customer” and CSV columns “Processed as” and “Note of the shop”.
* New: step 2 of the form explains in one sentence what a withdrawal is (return of the goods and refund). Change or remove it with the `otkazpro_form_notice` filter.
* Changed: on new installs the withdrawal link is added only to the “Processing order” email by default. Existing shops keep their current emails.
* The shop note is cleared when a withdrawal record is anonymised on an erasure request.

= 2.3.0 =
* New: withdrawals of orders without a received payment (e.g. cash on delivery before delivery, unpaid bank transfer) are marked “No payment to refund” automatically. They get no refund deadline and no reminder. If a payment is received later, the withdrawal is reopened with its refund deadline.
* New: `otkazpro_nothing_to_refund` filter.
* Existing open withdrawals of unpaid orders are updated on upgrade.

= 2.2.0 =
* New: “Send test email” button in WooCommerce → Settings → Withdrawal checks that the store notification email(s) receive the plugin's emails. The settings also warn when the “New withdrawal” email is disabled.
* Fix: users who can manage orders but not the WooCommerce settings (e.g. warehouse staff) can now see and process withdrawals in WooCommerce → Withdrawals. The settings stay limited to shop managers and administrators.
* New: `otkazpro_capability` filter for the capability of the withdrawals register.
* Tested with WordPress 7.2 and WooCommerce 11.3.

= 2.1.0 =
* New: 14-day refund deadline for every withdrawal (days left / overdue) in the register, the statement view and the order.
* New: daily “Withdrawal refund reminder” email to the store for withdrawals whose refund deadline is near or past (WooCommerce → Settings → Emails).
* New: withdrawals are marked as processed automatically when a refund is created in the order; “Mark as processed” / “Reopen” for the rest.
* New: “Prepare refund” fills in the WooCommerce refund form with the products and quantities of the statement.
* New: refund status filter and CSV columns.

= 2.0.0 =
* Published on WordPress.org as OtkazPro (previously distributed as WPOtkaz). Activating OtkazPro deactivates the previous edition and keeps all settings and records.
* Brand-consistent URL parameters, CSS classes and form fields (`otkazpro_*`); old links from emails keep working.
* Fallback page when the form page is missing or unpublished.
* Cache self-check and additional “do not cache” headers.

= 1.3.0 =
* Fixed links in My account when another plugin imitates WPML.

== Upgrade Notice ==

= 2.4.0 =
Adds “Withdrawn by the customer” for withdrawals submitted by mistake, with a note of how the customer confirmed it.

= 2.3.0 =
Withdrawals of unpaid orders (e.g. cash on delivery before delivery) no longer show a refund deadline or trigger reminders.

= 2.2.0 =
Adds a “Send test email” button for the store notifications. Staff who manage orders but not the store settings can now see and process withdrawals.

= 2.1.0 =
Adds refund deadline tracking, a store reminder email and “Prepare refund”. Existing withdrawals of orders that were already refunded are marked as processed.

= 2.0.0 =
If you used WPOtkaz from GitHub: install and activate OtkazPro, then delete WPOtkaz – settings and records are kept.
