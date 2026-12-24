<?php
/**
 * Plugin Name: LearnDash PRO Dashboard
 * Plugin URI:  https://freesolution.site
 * Description: AJAX-powered frontend dashboard for LearnDash (Admin, Group Leader, Student): ProPanel-style reports, content management, taxonomies, notifications and memberships. Built by Dany.
 * Version:     2.16.0
 * Author:      Dany
 * Author URI:  https://freesolution.site
 * Text Domain: ld-pro-dashboard
 * Domain Path: /languages
 *
 * STRUCTURE
 *   admin/     -> everything you see in wp-admin (settings page, shortcode copy box, login page option, settings reader)
 *   frontend/  -> everything visitors see (shortcode, layout, sections, modals, AJAX, CSS, JS)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

define( 'LDDASH_VER', '2.16.0' );
define( 'LDDASH_DIR', plugin_dir_path( __FILE__ ) );
define( 'LDDASH_URL', plugin_dir_url( __FILE__ ) );

/* ---- TRANSLATIONS ---- */
// Loads languages/ld-pro-dashboard-{locale}.mo. A Spanish locale without its own file (es_MX, es_AR, es_CO ...) falls back to the bundled Spanish (es_ES).
add_action( 'init', function () {
    load_plugin_textdomain( 'ld-pro-dashboard', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    $locale = determine_locale();
    if ( ! is_textdomain_loaded( 'ld-pro-dashboard' ) && ( 'es' === $locale || 0 === strpos( $locale, 'es_' ) ) ) {
        load_textdomain( 'ld-pro-dashboard', LDDASH_DIR . 'languages/ld-pro-dashboard-es_ES.mo' );
    }
}, 0 );

/* ---- ADMIN (backend) ---- */
require_once LDDASH_DIR . 'admin/config.php';
require_once LDDASH_DIR . 'admin/membership-plans.php';
require_once LDDASH_DIR . 'admin/course-pricing.php';          // settings reader (needed on both sides)
if ( is_admin() ) {
    require_once LDDASH_DIR . 'admin/settings.php';    // wp-admin settings page only
}

/* ---- FRONTEND ---- */
require_once LDDASH_DIR . 'frontend/helpers.php';
require_once LDDASH_DIR . 'frontend/data.php';
require_once LDDASH_DIR . 'frontend/renderers.php';
require_once LDDASH_DIR . 'frontend/sections.php';
require_once LDDASH_DIR . 'frontend/modals.php';
require_once LDDASH_DIR . 'frontend/ajax.php';
require_once LDDASH_DIR . 'frontend/export.php';         // Excel (.xlsx) export next to CSV
require_once LDDASH_DIR . 'frontend/quiz-detail.php';    // quiz attempt details popup (View button)
require_once LDDASH_DIR . 'frontend/content.php';        // courses / lessons / topics / quizzes / certificates / taxonomies / assignments
require_once LDDASH_DIR . 'frontend/reports.php';        // ProPanel-style reports, charts and CSV
require_once LDDASH_DIR . 'frontend/notifications.php';  // bell + notifications page
require_once LDDASH_DIR . 'frontend/student.php';        // learner progress screens
require_once LDDASH_DIR . 'frontend/achievements.php';   // LearnDash Achievements + points        // learner progress screens
require_once LDDASH_DIR . 'frontend/membership.php';     // plans, subscriptions, company seats
require_once LDDASH_DIR . 'frontend/acf-fields.php';     // registration fields (ACF) + data consent on New account / Edit user
require_once LDDASH_DIR . 'frontend/seats.php';          // group seats: bought / used / left (WooCommerce or admin)
require_once LDDASH_DIR . 'frontend/woocommerce.php';    // WooCommerce orders + official subscriptions
require_once LDDASH_DIR . 'frontend/shortcode.php';
require_once LDDASH_DIR . 'frontend/plans-shortcode.php';

/* Stop the daily membership expiry job when the plugin is deactivated. */
register_deactivation_hook( __FILE__, function() { wp_clear_scheduled_hook( 'lddash_mem_cron' ); } );
