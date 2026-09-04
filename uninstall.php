<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
/**
 * Uninstall handler for StudioMeta Voice AI.
 *
 * Triggered by WordPress when the user clicks "Delete" on the plugin
 * (NOT on plain deactivation). Cleans up all plugin data so the
 * database is left in the same state as before the plugin was installed.
 *
 * @package StudioMeta_Voice_AI
 */

// Exit if WordPress did not call this file.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// Best-effort: notify the licensing API that this site is uninstalling
// so the trial / license can be released server-side. Non-blocking.
$license_key    = get_option( 'smva_license_key', '' );
$internal_token = get_option( 'smva_internal_token', '' );

if ( $license_key && $internal_token ) {
    wp_remote_post( 'https://api2.studiometa.io/plugin/license/uninstall', array(
        'headers'  => array( 'Content-Type' => 'application/json' ),
        'body'     => wp_json_encode( array(
            'license_key'    => $license_key,
            'internal_token' => $internal_token,
            'site_url'       => get_site_url(),
        ) ),
        'timeout'  => 3,
        'blocking' => false,
    ) );
}

// ── Delete ALL plugin data ──────────────────────────────────────────────────
//
// Only the two license credentials are kept, so reinstalling restores the
// existing license. EVERYTHING else is removed — including visitor PII
// (smva_local_leads: names, emails, phone numbers) and the third-party
// integration secret (smva_hubspot_token), both of which used to be left behind
// on a site the owner had explicitly deleted the plugin from.
//
// A prefix sweep rather than a hand-maintained list, so an option added in a
// future version cannot be forgotten here.
$smva_keep = array( 'smva_license_key', 'smva_internal_token' );

if ( ! function_exists( 'smva_purge_options' ) ) {
    function smva_purge_options( $keep ) {
        global $wpdb;
        // Regular options (includes transients, stored as _transient_smva_*
        // and _transient_timeout_smva_*).
        $names = $wpdb->get_col(
            "SELECT option_name FROM {$wpdb->options}
             WHERE option_name LIKE 'smva\\_%'
                OR option_name LIKE '\\_transient\\_smva\\_%'
                OR option_name LIKE '\\_transient\\_timeout\\_smva\\_%'
                OR option_name LIKE '\\_transient\\_smva\\_rl\\_%'"
        );
        foreach ( (array) $names as $name ) {
            if ( in_array( $name, $keep, true ) ) { continue; }
            delete_option( $name );
        }
    }
}

smva_purge_options( $smva_keep );

// ── Multisite: clean up across all sites ───────────────────────────────────
if ( is_multisite() ) {
    $sites = get_sites( array( 'number' => 0, 'fields' => 'ids' ) );
    foreach ( $sites as $blog_id ) {
        switch_to_blog( $blog_id );
        smva_purge_options( $smva_keep );
        restore_current_blog();
    }
}
