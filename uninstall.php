<?php
/**
 * Удаление плагина EnJoinSport API — интеграция.
 *
 * Удаляет настройки, лог и все транзиенты кэша.
 *
 * @package EnJoinSport_API
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'kykpro_ejs_settings' );
delete_option( 'kykpro_ejs_log' );
delete_option( 'kykpro_ejs_sdk_load_log' );
delete_option( 'kykpro_ejs_sdk_public_key' );
delete_option( 'kykpro_ejs_portal_page' );
delete_option( 'kykpro_ejs_events_page' );

delete_option( 'kykpro_ejs_portal_require_email_verification' );
delete_option( 'kykpro_ejs_identity_prefix' );

global $wpdb;

$kykpro_ejs_like = $wpdb->esc_like( '_transient_kykpro_ejs_' ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $kykpro_ejs_like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

$kykpro_ejs_like = $wpdb->esc_like( '_transient_timeout_kykpro_ejs_' ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $kykpro_ejs_like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
