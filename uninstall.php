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

// Tell the licensing API this site is uninstalling, so it stops accepting
// this site's internal token. Blocking, with a short timeout: a fire-and-
// forget request can be cut off when PHP exits right after, and then the
// token would stay live. Deleting a plugin is rare, so waiting up to five
// seconds is the better trade. A failure never stops the uninstall.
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
        'timeout'  => 5,
    ) );
}

// ── Delete ALL plugin data ──────────────────────────────────────────────────
//
// Only the licence key is kept, so a reinstall can bring the licence back
// with one click (the licence tab offers "Reactivate on this site"). A key is
// not a secret on its own. The internal token is: it used to be kept too, and
// stayed live in the database and in every backup after the owner had deleted
// the plugin. It is now deleted here, and the call above makes the backend
// stop accepting it. EVERYTHING else is removed too, including visitor PII
// (smva_local_leads: names, emails, phone numbers) and the third-party
// integration secret (smva_hubspot_token).
//
// A prefix sweep rather than a hand-maintained list, so an option added in a
// future version cannot be forgotten here.
// The install secret stays too, with whether it is bound: it is what lets a
// reinstall of this same site get its own trial back (see install_secret()).
$smva_keep = array( 'smva_license_key', 'smva_install_secret', 'smva_install_bound' );

if ( ! function_exists( 'smva_purge_options' ) ) {
    function smva_purge_options( $keep ) {
        global $wpdb;
        // The recorded spoken invitation lives in uploads, not the database.
        $smva_invite = get_option( 'smva_invite_audio', array() );
        if ( is_array( $smva_invite ) && ! empty( $smva_invite['file'] ) ) {
            wp_delete_file( $smva_invite['file'] );
        }
        // Regular options (includes transients, stored as _transient_smva_*
        // and _transient_timeout_smva_*).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no API to list options by prefix, and caching a one-time uninstall sweep would serve nothing.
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
        // Lets the licence tab tell "you reinstalled, reactivate" apart from
        // "your subscription ended" after a reinstall, since both look like a
        // key with no token.
        if ( get_option( 'smva_license_key', '' ) ) {
            update_option( 'smva_uninstalled_at', time(), false );
        }
    }
}

// Staff requests are posts, not options, and they hold visitors' names,
// emails and phone numbers. The post type is not registered while
// uninstall.php runs, so every status is named outright rather than 'any',
// which only covers the statuses WordPress knows the type to use.
if ( ! function_exists( 'smva_purge_requests' ) ) {
    function smva_purge_requests() {
        $ids = get_posts( array(
            'post_type'        => 'smva_request',
            'post_status'      => array( 'private', 'publish', 'draft', 'pending', 'future', 'trash' ),
            'posts_per_page'   => -1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
        ) );
        foreach ( (array) $ids as $id ) {
            wp_delete_post( (int) $id, true );
        }
    }
}

smva_purge_options( $smva_keep );
smva_purge_requests();

// ── Multisite: clean up across all sites ───────────────────────────────────
if ( is_multisite() ) {
    $sites = get_sites( array( 'number' => 0, 'fields' => 'ids' ) );
    foreach ( $sites as $blog_id ) {
        switch_to_blog( $blog_id );
        smva_purge_options( $smva_keep );
        smva_purge_requests();
        restore_current_blog();
    }
}
