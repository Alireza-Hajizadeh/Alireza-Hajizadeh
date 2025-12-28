<?php
/**
 * Plugin Name: MA Pricing Bot
 * Description: An advanced and intelligent pricing robot for WooCommerce.
 * Version: 2.0.0
 * Author: Jules for the User
 * Text Domain: ma-pricing-bot
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants
define( 'MA_PRICING_BOT_VERSION', '2.0.0' );
define( 'MA_PRICING_BOT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MA_PRICING_BOT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include module files
require_once MA_PRICING_BOT_PLUGIN_DIR . 'includes/core.php';
require_once MA_PRICING_BOT_PLUGIN_DIR . 'includes/scraper.php';
require_once MA_PRICING_BOT_PLUGIN_DIR . 'includes/telegram.php';
require_once MA_PRICING_BOT_PLUGIN_DIR . 'admin/settings-ui.php';
