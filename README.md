# WooCommerce Shipping Time

WooCommerce plugin that displays a dynamic shipping countdown on product, cart, and checkout pages.

## Features

- Shipping countdown with automatic day calculation (`today` or next active shipping day)
- Per-day cutoff times (with global fallback cutoff)
- Configurable active shipping days (Mon-Sun)
- Recurring blocked dates in `MM-DD` format (e.g. holidays)
- Optional custom message override
- Customizable colors (accent, text, background, border)
- Live admin preview for selected date/time via AJAX
- Shortcode support: `[shipping_counter_text]`
- Product exclusion logic for product ID `149642` (and its variations) on product/cart/checkout contexts

## Installation

1. Copy the plugin folder to `wp-content/plugins/woocommerce-shipping-time`.
2. Activate **WooCommerce Shipping Time** in WordPress admin.
3. Open **Czas wysyłki** in admin menu and configure settings.

## Configuration

In the plugin settings page you can configure:

- cutoff time for each weekday
- active shipping days
- blocked dates (`MM-DD`, one per line)
- custom message mode
- visual styles/colors

## How It Works

- The plugin calculates remaining time to the cutoff using WordPress site time (`current_time('timestamp')`).
- If cutoff has passed, current day is inactive, or current date is blocked, it finds the next valid shipping day.
- Countdown values are rendered in HTML and updated every second by `wst-countdown.js`.

## Files

- `woocommerce-shipping-time.php` - main plugin logic and admin UI
- `wst-countdown.js` - frontend countdown updates
- `wst-styles.css` - frontend styles
- `wst-admin.css` - admin panel styles
