=== Stakko – Product Bundles for WooCommerce ===
Contributors: gianfry70it
Tags: woocommerce, product bundles, bundle, mix and match, build your own box
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build configurable product bundles: groups of products your customers pick from, with a fixed or calculated price.

== Description ==

Stakko adds a new product type to WooCommerce: the bundle. A bundle is made of groups, and in each group the customer chooses one or more products. The bundle price can be fixed or calculated from the chosen products.

Typical uses: a gift box where the customer picks the items, a starter kit with a choice of colours, a menu with a main course and side dishes, a "build your own" set.

= Groups =

* As many groups as you need, in the order you want (drag and drop).
* Single choice (exactly one product) or multiple choice (between a minimum and a maximum).
* Required or optional groups.
* Simple and variable products: the customer chooses the variation inside the bundle.

= Prices =

* Fixed price: the bundle costs the regular price you set, whatever the customer chooses.
* Calculated price: the sum of the chosen products.

= Products and stock =

* Out-of-stock products cannot be chosen.
* The stock of the chosen products is reduced with the order and restored if the order is cancelled.

= Cart =

* The bundle is one cart line that lists the chosen products.
* "Edit bundle" in the cart opens the bundle page with the choices already made.
* The Cart and Checkout blocks are supported, as well as the classic cart.
* The server checks every choice again before adding the bundle to the cart.

= Layout =

* Plugin classic style or the style of your theme (block themes included).
* The configurator can go below the product summary, inside it, after the product tabs, or anywhere with the `[stakko_bundle]` shortcode.
* A guide shows the customer what is still missing before the bundle can be added to the cart.

= Stakko Pro =

Stakko Pro is the complete version, sold separately by Nero Digitale. It replaces this plugin and uses the same data. It adds quantity modes, discounts and price rules, paid extra units, personalisation fields, bundle products on separate cart lines, grid and Hero layouts, and copying groups to another site. This plugin works fully on its own and does not need Stakko Pro.

== Installation ==

1. Install and activate WooCommerce.
2. Install Stakko from Plugins → Add New, or upload the `stakko-bundle` folder to `/wp-content/plugins/`, then activate it.
3. Go to Products → Add New, choose the product type "Stakko" and open the "Stakko" tab to add the groups.
4. Choose the price type in the General tab and publish the product.

The settings are in WooCommerce → Bundle Settings, together with a guide and the list of your bundles with their shortcodes.

== Frequently Asked Questions ==

= Does Stakko work with block themes and the Cart and Checkout blocks? =

Yes. The configurator works with classic and block themes, and the bundle is shown correctly in both the classic cart and the Cart and Checkout blocks.

= Can a bundle contain variable products? =

Yes. The customer chooses the variation inside the bundle, and out-of-stock variations cannot be chosen.

= How is the stock handled? =

The bundle itself has no stock. The stock of each chosen product is reduced when the order is placed and restored if the order is cancelled.

= Can I show a bundle on another page? =

Yes, with the shortcode `[stakko_bundle id="123"]`, where 123 is the ID of the bundle. On the page of the bundle itself the ID can be left out.

= What happens to my bundles if I move to Stakko Pro? =

Nothing changes: Stakko Pro uses the same bundles, settings and orders. When Stakko Pro is activated, this plugin is deactivated automatically.

= What is removed when I delete the plugin? =

Deleting the plugin removes its settings. Your bundle products and your orders are kept. If Stakko Pro is installed, the settings are kept too.

== Screenshots ==

1. A bundle product page: the customer builds the bundle right below the product image.
2. A single-choice group with a variable product: the customer picks the size, the summary shows the total.
3. A multiple-choice group with a minimum and a maximum number of products.
4. The bundle editor: instructions for the customer, groups, products and rules.
5. The general settings: front-end style and position of the configurator.

== Changelog ==

= 1.0.1 =
* Fixed: adding a bundle to the cart also showed the error "To buy …, choose the products on the bundle page", although the bundle was added.
* Fixed: the bundle contents in the cart, checkout, orders and emails are now a list with one product per line (and the group titles when the bundle has more than one group), without stray colons, slashes or product IDs. On phones the list stays aligned to the left.

= 1.0.0 =
* First release on WordPress.org.

== Upgrade Notice ==

= 1.0.1 =
Fixes a wrong error message when adding a bundle to the cart, and lists the bundle contents one product per line.

= 1.0.0 =
First release.
