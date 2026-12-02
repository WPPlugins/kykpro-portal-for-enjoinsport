<?php
/**
 * Plugin Name:       Kyk.pro Portal for EnJoinSport
 * Description:       Add athlete sign-in, registration, profiles and a competition calendar to your organization's site using EnJoinSport.
 * Version:           1.4.6
 * Requires at least: 5.3
 * Requires PHP:      7.3
 * Author:            Kyk.pro
 * Author URI:        https://kyk.pro/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kykpro-portal-for-enjoinsport
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

// These earlier packages use the same PHP classes and shortcodes.
$kykpro_previous_plugins = array(
	'enjoinsport-api/enjoinsport-api.php',
	'athlete-portal-for-enjoinsport/athlete-portal-for-enjoinsport.php',
);
$kykpro_active_plugins = (array) get_option( 'active_plugins', array() );
if ( is_multisite() ) {
	$kykpro_active_plugins = array_merge( $kykpro_active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
}
if ( array_intersect( $kykpro_previous_plugins, $kykpro_active_plugins ) ) {
	register_activation_hook( __FILE__, function () {
		wp_die( esc_html__( 'Перед включением плагина «Kyk.pro Кабинет EnJoinSport» деактивируйте прежнюю версию интеграции. Настройки подключения сохранятся.', 'kykpro-portal-for-enjoinsport' ) );
	} );
	return;
}

/**
 * Copy only known partner options. Old account links keep their original identity
 * keys so existing roles, email verification links and ownership checks still work.
 */
function kykpro_athlete_portal_upgrade_storage() {
	if ( false === get_option( 'kykpro_ejs_identity_prefix' ) ) {
		$legacy = false !== get_option( 'ejs_settings' );
		if ( $legacy ) {
			foreach ( array( 'settings', 'log', 'sdk_public_key', 'sdk_load_log', 'portal_page', 'events_page', 'portal_require_email_verification' ) as $suffix ) {
				$value = get_option( 'ejs_' . $suffix, null );
				if ( null !== $value ) {
					add_option( 'kykpro_ejs_' . $suffix, $value, '', false );
				}
			}
		}
		add_option( 'kykpro_ejs_identity_prefix', $legacy ? 'ejs_' : 'kykpro_ejs_' );
	}
}
kykpro_athlete_portal_upgrade_storage();
define( 'KYKPRO_EJS_IDENTITY_PREFIX', 'ejs_' === get_option( 'kykpro_ejs_identity_prefix' ) ? 'ejs_' : 'kykpro_ejs_' );

define( 'KYKPRO_EJS_VERSION', '1.4.6' );
define( 'KYKPRO_EJS_PLUGIN_FILE', __FILE__ );
define( 'KYKPRO_EJS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KYKPRO_EJS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once KYKPRO_EJS_PLUGIN_DIR . 'includes/class-ejs-api.php';
require_once KYKPRO_EJS_PLUGIN_DIR . 'includes/class-ejs-admin.php';
require_once KYKPRO_EJS_PLUGIN_DIR . 'includes/class-ejs-shortcodes.php';
require_once KYKPRO_EJS_PLUGIN_DIR . 'includes/class-ejs-export.php';
require_once KYKPRO_EJS_PLUGIN_DIR . 'includes/class-ejs-portal.php';

/**
 * Активация плагина: записываем настройки по умолчанию.
 */
function kykpro_athlete_portal_activate() {
	if ( false === get_option( 'kykpro_ejs_settings' ) ) {
		add_option(
			'kykpro_ejs_settings',
			array(
				'api_url'   => 'https://api.enjoinsport.ru/',
				'token'     => '',
				'email'     => '',
				'password'  => '',
				'cache_ttl' => 300,
			)
		);
	}

	if ( false === get_option( 'kykpro_ejs_log' ) ) {
		add_option( 'kykpro_ejs_log', array() );
	}
}
register_activation_hook( __FILE__, 'kykpro_athlete_portal_activate' );

/**
 * Инициализация плагина.
 */
function kykpro_athlete_portal_init() {
	if ( is_admin() ) {
		new KYKPRO_EJS_Admin();
		new KYKPRO_EJS_Export();
	}
	new KYKPRO_EJS_Shortcodes();
	new KYKPRO_EJS_Portal();
}
add_action( 'plugins_loaded', 'kykpro_athlete_portal_init' );
