=== PingLoop for WooCommerce ===
Contributors: lynxtechorg
Tags: woocommerce, whatsapp, order tracking, courier, notifications
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your WooCommerce store to PingLoop so customers get WhatsApp order updates with their courier and tracking details.

== Description ==

PingLoop for WooCommerce is the store-side companion of the PingLoop WhatsApp messaging service. It requires a PingLoop account.

* **Courier and tracking popup.** When staff move an order to the status you choose, a popup asks for the courier and the tracking number or link. Add your own couriers, and give each one a tracking-link start so staff only type the number.
* **No details, no dispatch.** Optionally refuse the status change without courier details.
* **WhatsApp status on every order.** A column on the orders list and a box on each order show the customer's order-confirmation reply and whether the dispatch message went out.
* **Send now / Resend.** Send a waiting message immediately, or resend after fixing a wrong tracking number, from the order page.
* **Mobile number check.** Optional check, for customers of any country, that the billing phone is a valid mobile number, so WhatsApp messages can be delivered. Local and international formats are both accepted.
* **Choose when the dispatch message goes out.** When an order is marked dispatched, pick Now, in 4 hours, in 8 hours (default) or a time of your choice.
* **Optional Dispatched status.** Add a "Dispatched" order status if your store does not have one.

Works with High-Performance Order Storage and the classic checkout.

== External services ==

This plugin works together with the PingLoop service (https://lynxtech.org/pingloop/), operated by Lynx Tech. PingLoop sends the WhatsApp messages; this plugin does not contact WhatsApp or Meta itself.

The plugin contacts PingLoop only after you enter a "PingLoop webhook URL" and secret in WooCommerce > PingLoop (entering them is your opt-in), and only in these two cases:

1. When a staff member clicks "Resend dispatch message": the WooCommerce order ID is sent, signed with the webhook secret.
2. When you press Save on the settings page with a dispatch-timing option chosen: that one setting (the order status that triggers the dispatch message) is sent, signed with the webhook secret.

The "Create webhooks for me" button creates two WooCommerce webhooks on your own site; it sends nothing itself. Nothing else is sent automatically by the plugin.

Separately, the WooCommerce webhook that you set up to deliver orders to PingLoop sends order data (customer name, phone number, order details and the courier details saved by this plugin) to that same address. That is a standard WooCommerce feature that you configure yourself.

* Service: https://lynxtech.org/pingloop/
* Terms of service and privacy policy: https://lynxtech.org/pingloop/ (see the Terms and Privacy links on that page)

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. If you used the older "PingLoop WhatsApp Status" plugin, deactivate it.
3. Go to WooCommerce > PingLoop and choose the status at which courier details are collected.
4. (Optional) Enter the PingLoop webhook URL and secret to enable the Resend button.

== Frequently Asked Questions ==

= Does it work without a PingLoop account? =
The popup, courier list and order box work on their own, but nothing is sent to customers without PingLoop.

= Which tracking links can I use? =
Any courier that lets a tracking number be placed at the end of a web address, for example https://postex.pk/tracking?cn= followed by the number. Couriers without such an address can use the tracking number alone, or a pasted full link.

= Does it work with the block checkout? =
The mobile number check uses the classic checkout. Everything else is independent of the checkout type.

== Changelog ==

= 2.4.0 =
* New: when an order is marked dispatched, choose when the customer's WhatsApp message goes out: now, in 4 hours, in 8 hours (default) or a time you pick.
* New: orders show "Scheduled" until the message is sent, with a "Send now" button.
* Changed: one "Dispatched status" setting replaces the separate "ask at" and "send when" settings.

= 2.2.3 =
* Changed: contributor username; the old-plugin notice can now be dismissed.

= 2.2.2 =
* Changed: tested with WordPress 7.1.

= 2.2.1 =
* Changed: TCS and Leopards tracking-link starts are now included for new installs.
* Changed: the readme now lists every request the plugin makes to PingLoop.

= 2.2.0 =
* New: "Create webhooks for me" button creates the Order created and Order updated webhooks from the saved URL and secret.

= 2.1.0 =
* New: choose the order status that triggers the dispatch message (sent to your PingLoop account when you save).
* New: optional "Dispatched" order status.
* Changed: the mobile number check now works for any country and saves a cleaned international number on the order.

= 2.0.0 =
* New: WooCommerce > PingLoop settings page.
* New: courier and tracking popup, saved on the order for PingLoop to use.
* New: Resend dispatch message button.
* New: optional Pakistan mobile number check at checkout.
* Replaces the single-file "PingLoop WhatsApp Status" plugin and keeps its order data.

= 1.0.0 =
* WhatsApp status column and order box.
