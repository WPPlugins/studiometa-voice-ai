<?php
/**
 * The licence, the free trial, the quota cache, and the calls that keep them in step with the StudioMeta API.
 *
 * Part of SMVA_Plugin, which uses this trait. Split out of class-smva.php
 * so each area can be read and changed on its own; the methods are the
 * same ones, and still share the class's properties, constants and helpers.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait SMVA_License {

    /**
     * Allow at most $max calls per visitor in $window seconds. Unlike
     * check_public_rate_limit() this lets a short burst through — the widget
     * saves a name, an email and a phone one right after another — while still
     * capping how much one visitor can send.
     *
     * The key is the action and the visitor, never anything else the request
     * says: a key that included the posted field name let every new field
     * name start a fresh limit.
     */
    private function check_public_rate_quota( $action, $max, $window ) {
        $key   = 'smva_rlq_' . md5( $action . '|' . $this->client_ip() );
        $count = (int) get_transient( $key );
        if ( $count >= $max ) {
            wp_send_json_error( array( 'message' => __( 'Too many requests. Please try again shortly.', 'studiometa-voice-ai' ) ), 429 );
        }
        if ( 0 === $count ) {
            set_transient( $key . '_until', time() + $window, $window );
            set_transient( $key, 1, $window );
        } else {
            $remaining = (int) get_transient( $key . '_until' ) - time();
            set_transient( $key, $count + 1, max( 1, $remaining ) );
        }
    }

    /**
     * Stable, non-secret identifier for this site.
     *
     * Deliberately derived only from public site data. WordPress authentication
     * secrets (AUTH_KEY and friends) must never leave the site, so they are not
     * used here. This value is an identifier only - it carries no authority and
     * must not be treated as a shared secret by any consumer.
     */
    private function site_fingerprint() {
        $site_url    = get_site_url();
        $admin_email = get_option( 'admin_email', '' );
        return hash( 'sha256', $site_url . '|' . $admin_email );
    }

    /**
     * A random secret that only this installation knows.
     *
     * The fingerprint above is built from public data, so it cannot be what
     * proves to the backend that a returning site is the one that started its
     * trial. This can: it is generated here once, never shown, kept across an
     * uninstall (so a reinstall gets its own trial back), and the backend keeps
     * only its hash.
     */
    private function install_secret() {
        $secret = (string) get_option( 'smva_install_secret', '' );
        if ( ! preg_match( '/^[a-f0-9]{64}$/', $secret ) ) {
            $secret = bin2hex( random_bytes( 32 ) );
            update_option( 'smva_install_secret', $secret, false );
            delete_option( 'smva_install_bound' );
        }
        return $secret;
    }

    /**
     * Record this install's secret against the current licence (once).
     *
     * Trials started before the secret existed have none on the backend, and
     * only a site holding the licence token can add one, which is why this
     * uses the token rather than the trial request. Runs from the post-paint
     * backend sync, never while a page is rendering. An older backend without
     * the endpoint answers 404; that is retried a day later.
     */
    public function maybe_bind_install() {
        if ( '1' === get_option( 'smva_install_bound', '' ) || get_transient( 'smva_install_bind_wait' ) ) {
            return;
        }
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( ! $license_key || ! $internal_token ) {
            return;
        }
        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/bind-install', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'install_secret' => $this->install_secret(),
            ) ),
            'timeout' => 5,
        ) );
        $code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
        if ( 200 === $code ) {
            update_option( 'smva_install_bound', '1', false );
            return;
        }
        // 409: the licence is already bound to another install, which only
        // support can change; asking again daily costs nothing.
        set_transient( 'smva_install_bind_wait', 1, DAY_IN_SECONDS );
    }

    /**
     * Call backend /plugin/license/trial-activate. Safe to call multiple times.
     * Backend is expected to return the SAME trial license for the same fingerprint.
     */
    public function auto_trial_activate() {
        // Already have a license token? Validate it's still active.
        // If valid → nothing to do. If invalid (site_replaced, expired, etc.) → re-activate.
        $existing_token = get_option( 'smva_internal_token', '' );
        if ( $existing_token ) {
            $license_key = get_option( 'smva_license_key', '' );
            if ( $license_key ) {
                $check = wp_remote_post( SMVA_API_V1 . '/plugin/license/quota-status', array(
                    'headers' => array( 'Content-Type' => 'application/json' ),
                    'body'    => wp_json_encode( array(
                        'license_key'    => $license_key,
                        'internal_token' => $existing_token,
                        'plugin_version' => SMVA_VERSION,
                    ) ),
                    'timeout' => 5,
                ) );
                $check_code = is_wp_error( $check ) ? 0 : wp_remote_retrieve_response_code( $check );
                // 200 = still valid, update quota cache and return
                if ( $check_code === 200 ) {
                    $quota_data = json_decode( wp_remote_retrieve_body( $check ), true );
                    if ( ! empty( $quota_data ) && empty( $quota_data['error'] ) ) {
                        $this->set_quota_cache( $quota_data );
                    }
                    return true;
                }
                // Token invalid/expired/replaced — clear and re-activate
                update_option( 'smva_internal_token', '' );
                update_option( 'smva_license_key', '' );
                update_option( 'smva_plan', '' );
                update_option( 'smva_trial_attempted', '0' );
            } else {
                update_option( 'smva_internal_token', '' );
                update_option( 'smva_license_key', '' );
                update_option( 'smva_plan', '' );
                update_option( 'smva_trial_attempted', '0' );
            }
        }

        update_option( 'smva_trial_last_attempt', time() );

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/trial-activate', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'site_url'         => get_site_url(),
                'admin_email'      => get_option( 'admin_email', '' ),
                'business_name'    => get_bloginfo( 'name' ),
                'site_fingerprint' => $this->site_fingerprint(),
                'wp_version'       => get_bloginfo( 'version' ),
                'plugin_version'   => SMVA_VERSION,
                'language'         => get_option( 'smva_lang', 'en' ),
                'install_secret'   => $this->install_secret(),
            ) ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) ) {
            return array(
                'success' => false,
                'error'   => 'connection_error',
                'message' => __( 'Could not reach the licensing server. Please try again.', 'studiometa-voice-ai' ),
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 || empty( $data['internal_token'] ) ) {
            if ( 409 === $code && 'install_mismatch' === ( $data['error'] ?? '' ) ) {
                return array(
                    'success' => false,
                    'error'   => 'install_mismatch',
                    'message' => __( 'This site already has a free trial, linked to another installation of the plugin. If you reinstalled WordPress or moved the site, contact support@studiometa.io and we will move it for you.', 'studiometa-voice-ai' ),
                );
            }
            return array(
                'success' => false,
                'error'   => $data['error'] ?? 'activation_failed',
                'message' => $data['message'] ?? __( 'Could not activate trial.', 'studiometa-voice-ai' ),
            );
        }

        update_option( 'smva_license_key',    $data['license_key'] ?? '' );
        update_option( 'smva_internal_token', $data['internal_token'] );
        delete_option( 'smva_uninstalled_at' );
        update_option( 'smva_plan',           $data['plan'] ?? 'trial' );
        update_option( 'smva_trial_attempted', '1' );
        // A new trial is bound on creation. A trial from before install
        // secrets is not: bind it now, while the admin is waiting on this
        // click anyway, with the token that just came back.
        if ( ! empty( $data['install_bound'] ) ) {
            update_option( 'smva_install_bound', '1', false );
        } else {
            delete_option( 'smva_install_bound' );
            delete_transient( 'smva_install_bind_wait' );
            $this->maybe_bind_install();
        }

        // Seed quota cache from response if provided
        if ( ! empty( $data['quota'] ) ) {
            $this->set_quota_cache( array(
                'voice_minutes_used'  => 0,
                'voice_minutes_limit' => intval( $data['quota']['voice_minutes'] ?? SMVA_TRIAL_VOICE_MINUTES ),
                'chat_messages_used'  => 0,
                'chat_messages_limit' => intval( $data['quota']['chat_messages'] ?? SMVA_TRIAL_CHAT_MESSAGES ),
                'plan'                => $data['plan'] ?? 'trial',
                'voice_available'     => true,
                'chat_available'      => true,
                'expires_at'          => $data['expires_at'] ?? null,
            ) );
        }

        // Fire welcome email via n8n (best-effort, non-blocking)
        $this->fire_webhook( SMVA_N8N_ACTIVATED, array(
            'event'     => 'license_activated',
            'email'     => get_option( 'admin_email', '' ),
            'name'      => get_bloginfo( 'name' ),
            'site_url'  => get_site_url(),
            'plan'      => $data['plan'] ?? 'trial',
        ) );

        return true;
    }

    /**
     * Sync language, suggested_questions, and other agent settings from backend.
     * Called after reinstall to restore settings that were stored only in WP options.
     */
    private function sync_settings_from_backend() {
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) || empty( $internal_token ) ) return;

        $r = wp_remote_post( SMVA_API_V1 . '/plugin/license/agent/get', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
            ) ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
            $this->note_backend_failure();
            return;
        }
        $agent = json_decode( wp_remote_retrieve_body( $r ), true );
        if ( empty( $agent ) || ! is_array( $agent ) ) return;

        // Everything below came over the network. Each value is sanitized for
        // what it is before it is stored, because these options reach the
        // widget on every page: a compromised or spoofed backend must not be
        // able to plant markup or CSS on the merchant's site through them.
        $text = function ( $key ) use ( $agent ) {
            return isset( $agent[ $key ] ) && is_scalar( $agent[ $key ] ) ? sanitize_text_field( (string) $agent[ $key ] ) : '';
        };

        // Restore language
        if ( '' !== $text( 'language' ) ) {
            update_option( 'smva_lang', $text( 'language' ) );
        }

        // Restore extra languages
        if ( isset( $agent['extra_langs'] ) && is_array( $agent['extra_langs'] ) ) {
            update_option( 'smva_extra_langs', wp_json_encode( array_values( array_map( 'sanitize_text_field', array_filter( $agent['extra_langs'], 'is_scalar' ) ) ) ) );
        }

        // Restore suggested questions
        if ( isset( $agent['suggested_questions'] ) ) {
            $sq = $agent['suggested_questions'];
            if ( is_string( $sq ) && '' !== $sq ) {
                $sq = json_decode( $sq, true );
            }
            if ( is_array( $sq ) ) {
                update_option( 'smva_suggested_questions', wp_json_encode( array_values( array_map( 'sanitize_text_field', array_filter( $sq, 'is_scalar' ) ) ) ) );
            }
        }

        // Restore greeting, unless this site already has its own chat greeting:
        // the backend only holds the voice one.
        $chat_greeting = (string) get_option( 'smva_greeting', '' );
        $unset         = in_array( $chat_greeting, array( '', 'Hello! How can I help you?', __( 'Hello! How can I help you?', 'studiometa-voice-ai' ) ), true );
        if ( $unset && ! empty( $agent['first_message'] ) && is_scalar( $agent['first_message'] ) ) {
            update_option( 'smva_greeting', sanitize_textarea_field( (string) $agent['first_message'] ) );
        }

        // Restore agent identity settings
        $plain = array(
            'agent_name'      => 'smva_agent_name',
            'voice_id'        => 'smva_voice_id',
            'agent_timezone'  => 'smva_agent_timezone',
            'response_style'  => 'smva_response_style',
            'widget_position' => 'smva_widget_position',
            'widget_style'    => 'smva_widget_style',
        );
        foreach ( $plain as $field => $option ) {
            if ( '' !== $text( $field ) ) {
                update_option( $option, $text( $field ) );
            }
        }
        if ( '' !== $text( 'webhook_url' ) ) {
            update_option( 'smva_webhook_url', esc_url_raw( $text( 'webhook_url' ), array( 'https', 'http' ) ) );
        }
        $color = sanitize_hex_color( $text( 'primary_color' ) );
        if ( $color ) {
            update_option( 'smva_widget_color', $color );
        }

        // Mark as synced
        update_option( 'smva_synced_from_backend', '1' );
    }

    /**
     * Whether a call to the StudioMeta API failed in the last minute.
     *
     * The quota check and the settings sync run by themselves on admin page
     * loads. Without this, an unreachable API made every one of those loads
     * wait out an 8 to 10 second timeout, for as long as the outage lasted.
     * Now the first failure is remembered and the next minute's requests skip
     * the call. Anything the owner asks for by hand (Refresh, Run Check) still
     * goes through.
     */
    private function backend_backing_off() {
        return (bool) get_transient( self::BACKEND_BACKOFF_KEY );
    }

    private function note_backend_failure() {
        set_transient( self::BACKEND_BACKOFF_KEY, 1, self::BACKEND_BACKOFF_TTL );
    }

    private function note_backend_success() {
        if ( get_transient( self::BACKEND_BACKOFF_KEY ) ) {
            delete_transient( self::BACKEND_BACKOFF_KEY );
        }
    }

    public function maybe_retry_trial_activation() {
        // admin_init also fires for admin-ajax.php, which is where the public
        // widget's requests arrive. A visitor saving a lead must never be the
        // one who waits on the admin's quota refresh.
        if ( wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }
        // No token yet: wait for an explicit admin action to start the free trial.
        if ( ! get_option( 'smva_internal_token', '' ) ) {
            return;
        }
        // Warm an empty quota cache (e.g. after reinstall) without making this
        // page wait: a non-blocking request to our own AJAX endpoint does the
        // fetch. The plugin's own pages also refresh it after they paint (see
        // ajax_backend_sync), which is where the settings sync moved to.
        $cached = get_transient( $this->quota_cache_key() );
        if ( empty( $cached ) && ! $this->backend_backing_off() ) {
            $this->warm_quota_cache_async();
        }
    }

    public function ajax_start_trial() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        if ( get_option( 'smva_internal_token', '' ) ) {
            wp_send_json_success( array( 'message' => __( 'Trial is already active.', 'studiometa-voice-ai' ), 'reload' => true ) );
        }

        $result = $this->auto_trial_activate();

        // auto_trial_activate() signals success either as boolean true or as an
        // array with a truthy 'success' key — accept both, otherwise a genuinely
        // activated trial gets reported to the user as a connection failure.
        $succeeded = ( true === $result ) || ( is_array( $result ) && ! empty( $result['success'] ) );
        if ( $succeeded ) {
            wp_send_json_success( array( 'message' => __( '✓ Free trial activated.', 'studiometa-voice-ai' ), 'reload' => true ) );
        }
        $error   = is_array( $result ) ? ( $result['error'] ?? '' ) : '';
        $message = is_array( $result ) ? ( $result['message'] ?? '' ) : '';
        if ( $error === 'trial_exists' ) {
            wp_send_json_error( array(
                'message' => '⚠️ A free trial has already been used for this domain. To continue, please <a href="' . esc_url( SMVA_PRICING_URL ) . '" target="_blank">purchase a plan</a> and enter your license key below.',
                'code'    => 'trial_exists',
            ) );
        }
        wp_send_json_error( array( 'message' => $message ?: __( 'Could not reach the licensing server. Please try again or enter a license key.', 'studiometa-voice-ai' ) ) );
    }

    // ── API / Cache Helpers ───────────────────────────────────────────────────

    private function quota_cache_key() {
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) && empty( $internal_token ) ) {
            return self::QUOTA_CACHE_KEY;
        }
        return self::QUOTA_CACHE_KEY_PREFIX . md5( $license_key . '|' . $internal_token );
    }

    private function normalize_quota_payload( $data ) {
        $voice_used  = $data['voice_minutes_used']  ?? $data['usage']['voice_minutes_used']  ?? $data['usage']['voice_minutes']  ?? 0;
        $voice_limit = $data['voice_minutes_limit'] ?? $data['quota']['voice_minutes_limit'] ?? $data['quota']['voice_minutes'] ?? $data['usage']['voice_minutes_limit'] ?? 0;
        $chat_used   = $data['chat_messages_used']  ?? $data['usage']['chat_messages_used']  ?? $data['usage']['chat_messages']  ?? 0;
        $chat_limit  = $data['chat_messages_limit'] ?? $data['quota']['chat_messages_limit'] ?? $data['quota']['chat_messages'] ?? $data['usage']['chat_messages_limit'] ?? 0;

        return array(
            'voice_minutes_used'  => floatval( $voice_used ),
            'voice_minutes_limit' => intval( $voice_limit ),
            'voice_available'     => array_key_exists( 'voice_available', $data ) ? ! empty( $data['voice_available'] ) : ( intval( $voice_limit ) > 0 ? floatval( $voice_used ) < floatval( $voice_limit ) : false ),
            'chat_messages_used'  => intval( $chat_used ),
            'chat_messages_limit' => intval( $chat_limit ),
            'chat_available'      => array_key_exists( 'chat_available', $data ) ? ! empty( $data['chat_available'] ) : ( intval( $chat_limit ) > 0 ? intval( $chat_used ) < intval( $chat_limit ) : false ),
            'plan'                => sanitize_text_field( $data['plan'] ?? $data['license']['plan'] ?? get_option( 'smva_plan', '' ) ),
            // This array is the only gate through which backend fields reach the
            // plugin — anything not listed here is silently dropped.
            'engine'              => sanitize_text_field( $data['engine']['badge'] ?? get_option( 'smva_engine', '' ) ),
            'engine_label'        => sanitize_text_field( $data['engine']['display_name'] ?? get_option( 'smva_engine_label', '' ) ),
            'expires_at'          => $data['expires_at'] ?? $data['license']['expires_at'] ?? null,
        );
    }

    private function apply_quota_usage_to_dashboard( $dashboard, $quota ) {
        $dashboard['usage']    = is_array( $dashboard['usage'] ?? null ) ? $dashboard['usage'] : array();
        $dashboard['license']  = is_array( $dashboard['license'] ?? null ) ? $dashboard['license'] : array();
        $dashboard['recent_sessions'] = is_array( $dashboard['recent_sessions'] ?? null ) ? $dashboard['recent_sessions'] : array();
        $dashboard['daily_usage']     = is_array( $dashboard['daily_usage'] ?? null ) ? $dashboard['daily_usage'] : array();

        if ( is_array( $quota ) && empty( $quota['error'] ) ) {
            $dashboard['usage']['voice_minutes_used']  = floatval( $quota['voice_minutes_used'] ?? 0 );
            $dashboard['usage']['voice_minutes_limit'] = intval( $quota['voice_minutes_limit'] ?? 0 );
            $dashboard['usage']['voice_available']     = ! empty( $quota['voice_available'] );
            $dashboard['usage']['chat_messages_used']  = intval( $quota['chat_messages_used'] ?? 0 );
            $dashboard['usage']['chat_messages_limit'] = intval( $quota['chat_messages_limit'] ?? 0 );
            $dashboard['usage']['chat_available']      = ! empty( $quota['chat_available'] );
            if ( empty( $dashboard['license']['plan'] ) && ! empty( $quota['plan'] ) ) {
                $dashboard['license']['plan'] = $quota['plan'];
            }
            if ( empty( $dashboard['license']['expires_at'] ) && ! empty( $quota['expires_at'] ) ) {
                $dashboard['license']['expires_at'] = $quota['expires_at'];
            }
        }

        // The backend normally supplies days_remaining, but it is absent whenever
        // the dashboard endpoint is unreachable and we fall back to the quota
        // cache alone. Derive it from the expiry date so the figure can never
        // contradict the "Expires <date>" line rendered next to it.
        if ( ! isset( $dashboard['usage']['days_remaining'] ) ) {
            $expires_at = $dashboard['license']['expires_at'] ?? ( $quota['expires_at'] ?? '' );
            $expires_ts = $expires_at ? strtotime( $expires_at ) : false;
            if ( $expires_ts ) {
                $dashboard['usage']['days_remaining'] = max( 0, (int) ceil( ( $expires_ts - time() ) / DAY_IN_SECONDS ) );
            }
        }

        return $dashboard;
    }

    // ── Quota Status (cached) ───────────────────────────────────────────────

    /**
     * Get quota status with 5-minute transient cache.
     * Structure:
     *   array(
     *     'voice_minutes_used'  => float,
     *     'voice_minutes_limit' => int,
     *     'voice_available'     => bool,
     *     'chat_messages_used'  => int,
     *     'chat_messages_limit' => int,
     *     'chat_available'      => bool,
     *     'plan'                => string,
     *     'expires_at'          => string|null,
     *   )
     */
    /**
     * Warm the quota cache without blocking the current render. Fires one
     * non-blocking loopback request to our own admin-ajax endpoint, which does
     * the real (cached) fetch server-side. A short in-flight flag stops every
     * visitor on a cold cache from firing one at once.
     */
    private function warm_quota_cache_async() {
        if ( get_transient( 'smva_quota_warming' ) ) return;
        set_transient( 'smva_quota_warming', 1, 30 );
        wp_remote_get( admin_url( 'admin-ajax.php?action=smva_widget_quota' ), array(
            'timeout'   => 0.01,
            'blocking'  => false,
            'sslverify' => false,
        ) );
    }

    public function get_quota_status( $force_refresh = false, $allow_remote = true ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( $this->quota_cache_key() );
            if ( is_array( $cached ) ) return $cached;
        }

        // Front-end render must never block on the network (or write options)
        // while a visitor waits for the page. When the cache is cold and remote
        // fetching is disallowed, return empty (callers treat this as "assume
        // available") and warm the cache out of band instead.
        if ( ! $allow_remote ) {
            return array( 'error' => 'no_cache' );
        }

        // The API failed moments ago: do not make this request wait for it to
        // fail again. A forced refresh is the owner asking, so it goes through.
        if ( ! $force_refresh && $this->backend_backing_off() ) {
            return array( 'error' => 'Connection error', 'backing_off' => true );
        }

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );

        if ( empty( $license_key ) || empty( $internal_token ) ) {
            return array( 'error' => 'No license' );
        }

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/quota-status', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'plugin_version' => SMVA_VERSION,
            ) ),
            'timeout' => 8,
        ) );

        if ( is_wp_error( $response ) ) {
            $this->note_backend_failure();
            return array( 'error' => 'Connection error' );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        // ── Site has been auto-deactivated (license used elsewhere) ──
        // Backend returns HTTP 410 with code='site_replaced'.
        if ( $code === 410 ) {
            $detail = isset( $data['detail'] ) && is_array( $data['detail'] ) ? $data['detail'] : $data;
            $reason_code = $detail['code'] ?? 'site_replaced';

            if ( $reason_code === 'site_replaced' ) {
                // Mark site as replaced. Widget will hide. Admin notice will show.
                update_option( 'smva_site_replaced_notice', '1' );
                update_option( 'smva_site_replaced_message', sanitize_text_field(
                    $detail['message'] ?? __( 'This license is now active on a different site.', 'studiometa-voice-ai' )
                ) );
                // Also clear the internal_token so widget stops loading on frontend
                update_option( 'smva_internal_token', '' );
                $this->invalidate_quota_cache();
                return array( 'error' => 'site_replaced', 'message' => $detail['message'] ?? '' );
            }
        }

        // License deleted or invalid — clear local options so widget hides
        if ( $code === 401 || $code === 404 ) {
            $error_code = $data['code'] ?? $data['error'] ?? '';
            if ( in_array( $error_code, array( 'invalid_token', 'not_found' ), true ) ) {
                update_option( 'smva_license_key', '' );
                update_option( 'smva_internal_token', '' );
                update_option( 'smva_plan', '' );
                update_option( 'smva_trial_attempted', '0' );
                $this->invalidate_quota_cache();
                return array( 'error' => 'license_deleted', 'message' => __( 'This license has been removed.', 'studiometa-voice-ai' ) );
            }
        }
        if ( $code !== 200 || ! is_array( $data ) ) {
            $this->note_backend_failure();
            return array( 'error' => is_array( $data ) && isset( $data['error'] ) ? $data['error'] : 'API error ' . $code );
        }

        $this->note_backend_success();
        $normalized = $this->normalize_quota_payload( $data );

        // If plan upgraded in backend (e.g. user bought subscription),
        // sync local option so admin UI reflects it.
        if ( $normalized['plan'] && $normalized['plan'] !== get_option( 'smva_plan', '' ) ) {
            update_option( 'smva_plan', $normalized['plan'] );
            // Reset trial-notice if plan upgraded from trial → paid
            if ( $normalized['plan'] !== 'trial' ) {
                update_option( 'smva_trial_notice_dismissed', '0' );
            }
        }

        // Persist the engine so the badge still renders when the API is
        // unreachable, and drop the cached voice catalog when the tier changes —
        // the two engines share no voice names.
        if ( $normalized['engine'] && $normalized['engine'] !== get_option( 'smva_engine', '' ) ) {
            update_option( 'smva_engine', $normalized['engine'] );
            update_option( 'smva_engine_label', $normalized['engine_label'] );
            delete_transient( $this->voice_cache_key() );
        }

        $this->set_quota_cache( $normalized );
        return $normalized;
    }

    private function set_quota_cache( $data ) {
        set_transient( $this->quota_cache_key(), $data, self::QUOTA_CACHE_TTL );
        // Clean up legacy cache key if present.
        delete_transient( self::QUOTA_CACHE_KEY );
    }

    public function invalidate_quota_cache() {
        delete_transient( $this->quota_cache_key() );
        delete_transient( self::QUOTA_CACHE_KEY );
    }

    // ── AJAX: Refresh Quota (admin) ─────────────────────────────────────────

    public function ajax_refresh_quota() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $quota = $this->get_quota_status( true );
        wp_send_json_success( $quota );
    }

    // ── AJAX: Reactivate this site (after being replaced by another) ────────

    public function ajax_reactivate_here() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key = get_option( 'smva_license_key', '' );
        if ( empty( $license_key ) ) {
            wp_send_json_error( array( 'message' => __( 'No license key found. Please enter your license key manually.', 'studiometa-voice-ai' ) ) );
        }

        // Clear old token so activation proceeds fresh
        update_option( 'smva_internal_token', '' );
        update_option( 'smva_site_replaced_notice', '0' );
        update_option( 'smva_site_replaced_message', '' );

        // Call activate with confirm_replace=true
        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/activate', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'      => $license_key,
                'site_url'         => get_site_url(),
                'site_fingerprint' => $this->site_fingerprint(),
                'wp_version'       => get_bloginfo( 'version' ),
                'plugin_version'   => SMVA_VERSION,
                'confirm_replace'  => true,
            ) ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error. Please try again.', 'studiometa-voice-ai' ) ) );
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );

        if ( $status === 200 && ! empty( $data['activated'] ) ) {
            update_option( 'smva_internal_token', $data['internal_token'] ?? '' );
            delete_option( 'smva_uninstalled_at' );
            update_option( 'smva_plan',           $data['plan'] ?? '' );
            $this->invalidate_quota_cache();
            wp_send_json_success( array( 'message' => __( '✓ Reactivated!', 'studiometa-voice-ai' ) ) );
        } else {
            // Restore notice if failed
            update_option( 'smva_site_replaced_notice', '1' );
            wp_send_json_error( array(
                'message' => $data['message'] ?? __( 'Reactivation failed. Please try again.', 'studiometa-voice-ai' ),
            ) );
        }
    }

    // ── AJAX: Widget Quota Check (public) ───────────────────────────────────
    //
    // Called by widget.js every few minutes to refresh quota without
    // reloading the page. Uses transient cache so backend is not hit
    // more than once per QUOTA_CACHE_TTL.

    public function ajax_widget_quota() {
        $this->check_public_rate_limit( 'widget_quota', 5 );
        $quota = $this->get_quota_status();
        if ( empty( $quota ) || ! empty( $quota['error'] ) ) {
            wp_send_json_error( array( 'message' => $quota['error'] ?? 'Unavailable' ) );
        }

        // Expose only what the widget needs (no secrets)
        wp_send_json_success( array(
            'voice_available' => ! empty( $quota['voice_available'] ),
            'chat_available'  => ! empty( $quota['chat_available'] ),
            'voice_used'      => floatval( $quota['voice_minutes_used']  ?? 0 ),
            'voice_limit'     => intval(   $quota['voice_minutes_limit'] ?? 0 ),
            'chat_used'       => intval(   $quota['chat_messages_used']  ?? 0 ),
            'chat_limit'      => intval(   $quota['chat_messages_limit'] ?? 0 ),
            'plan'            => sanitize_text_field( $quota['plan'] ?? '' ),
        ) );
    }

    /**
     * Hand the widget a fresh lead-capture nonce.
     *
     * The nonce printed with the page lives 12 to 24 hours, and a page cache
     * (LiteSpeed, Cloudflare APO, a host's own) can serve that HTML for far
     * longer. Every lead saved from such a page was refused with a 403, so
     * the owner got no email and nothing reached HubSpot. The widget now
     * asks here for a new nonce when a save is refused, and tries once more.
     *
     * Public for the same reason the printed nonce is: any visitor already
     * gets one with the page. This hands out nothing a page view does not.
     */
    public function ajax_widget_nonce() {
        nocache_headers();
        wp_send_json_success( array( 'nonce' => wp_create_nonce( 'smva_widget_nonce' ) ) );
    }

    /**
     * Mint a short-lived widget token by calling the backend with the real
     * license key + internal token (held here in options, never sent to the
     * browser). Cached briefly so a burst of page loads does not hammer the
     * backend. Returns { token, expires_in } to the widget.
     */
    public function ajax_ws_token() {
        $this->check_public_rate_limit( 'ws_token', 3 );

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => __( 'Widget not configured', 'studiometa-voice-ai' ) ), 403 );
        }

        // Serve a still-valid cached token rather than minting on every call.
        $cached = get_transient( 'smva_ws_token_cache' );
        if ( is_array( $cached ) && ! empty( $cached['token'] ) ) {
            wp_send_json_success( $cached );
        }

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/session-token', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
            ) ),
            'timeout' => 8,
        ) );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            wp_send_json_error( array( 'message' => __( 'Could not obtain session token', 'studiometa-voice-ai' ) ), 502 );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $data['token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid token response', 'studiometa-voice-ai' ) ), 502 );
        }

        $expires_in = intval( $data['expires_in'] ?? 900 );
        $out = array( 'token' => (string) $data['token'], 'expires_in' => $expires_in );
        // Cache to ~1 minute short of expiry so a returned token is always live.
        set_transient( 'smva_ws_token_cache', $out, max( 30, $expires_in - 60 ) );
        wp_send_json_success( $out );
    }

    // ── AJAX: Activate License (manual paste by user) ───────────────────────

    public function ajax_activate() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $key = sanitize_text_field( wp_unslash( $_POST['license_key'] ?? '' ) );
        if ( empty( $key ) ) wp_send_json_error( array( 'message' => __( 'License key required.', 'studiometa-voice-ai' ) ) );

        $confirm_replace = isset( $_POST['confirm_replace'] ) && $_POST['confirm_replace'] === '1';

        $body = array(
            'license_key'      => $key,
            'site_url'         => get_site_url(),
            'admin_email'      => get_option( 'admin_email', '' ),
            'site_fingerprint' => $this->site_fingerprint(),
            'wp_version'       => get_bloginfo( 'version' ),
            'plugin_version'   => SMVA_VERSION,
            'confirm_replace'  => $confirm_replace,
        );

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/activate', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( $body ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error. Please try again.', 'studiometa-voice-ai' ) ) );
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );

        // Backend says: license is active elsewhere — confirm with user first
        if ( $status === 200 && ! empty( $data['needs_confirmation'] ) ) {
            wp_send_json_success( array(
                'needs_confirmation'  => true,
                'current_active_site' => $data['current_active_site'] ?? '',
                'message'             => $data['message'] ?? '',
                'plan'                => $data['plan'] ?? '',
            ) );
        }

        // Normal success
        if ( $status === 200 && ! empty( $data['activated'] ) ) {
            update_option( 'smva_license_key',    $key );
            update_option( 'smva_internal_token', $data['internal_token'] ?? '' );
            delete_option( 'smva_uninstalled_at' );
            update_option( 'smva_plan',           $data['plan'] ?? '' );
            update_option( 'smva_business_name',  $data['business_name'] ?? get_bloginfo( 'name' ) );
            update_option( 'smva_trial_notice_dismissed', '1' );
            update_option( 'smva_site_replaced_notice', '0' );  // clear if previously set
            delete_option( 'smva_synced_from_backend' ); // force re-sync to load settings from new license

            $this->invalidate_quota_cache();

            $this->fire_webhook( SMVA_N8N_ACTIVATED, array(
                'event'    => 'license_activated',
                'email'    => get_option( 'admin_email', '' ),
                'name'     => get_bloginfo( 'name' ),
                'site_url' => get_site_url(),
                'plan'     => $data['plan'] ?? '',
            ) );

            wp_send_json_success( array( 'message' => __( '✓ License activated!', 'studiometa-voice-ai' ), 'reload' => true ) );
        } else {
            wp_send_json_error( array(
                'message' => $data['message'] ?? __( 'Invalid license key.', 'studiometa-voice-ai' ),
                'code'    => $data['code'] ?? '',
            ) );
        }
    }

    // ── AJAX: Deactivate License ────────────────────────────────────────────

    public function ajax_deactivate() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $key      = get_option( 'smva_license_key', '' );
        $token    = get_option( 'smva_internal_token', '' );
        $site_url = get_site_url();

        // Send the internal token too: the backend prefers it as the strong
        // second factor, so a license key alone can no longer deactivate a site.
        wp_remote_post( SMVA_API_V1 . '/plugin/license/deactivate', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array( 'license_key' => $key, 'internal_token' => $token, 'site_url' => $site_url ) ),
            'timeout' => 10,
        ) );

        delete_option( 'smva_license_key' );
        delete_option( 'smva_internal_token' );
        delete_option( 'smva_plan' );
        $this->invalidate_quota_cache();

        wp_send_json_success( array( 'reload' => true ) );
    }

    // ── AJAX: Stripe Checkout ────────────────────────────────────────────

    public function ajax_stripe_checkout() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $plan_id        = sanitize_text_field( wp_unslash( $_POST['plan_id']      ?? '' ) );
        $success_url    = esc_url_raw( wp_unslash( $_POST['success_url'] ?? admin_url( 'admin.php?page=smva&tab=license&upgraded=1' ) ) );
        $cancel_url     = esc_url_raw( wp_unslash( $_POST['cancel_url']  ?? admin_url( 'admin.php?page=smva&tab=license' ) ) );

        if ( empty( $license_key ) || empty( $internal_token ) || empty( $plan_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Missing parameters.', 'studiometa-voice-ai' ) ) );
        }

        $response = wp_remote_post( SMVA_API_V1 . '/stripe/checkout', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'plan_id'        => $plan_id,
                'success_url'    => $success_url,
                'cancel_url'     => $cancel_url,
            ) ),
            'timeout' => 20,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => $response->get_error_message() ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        $code = wp_remote_retrieve_response_code( $response );

        if ( $code === 200 && ! empty( $data['url'] ) ) {
            wp_send_json_success( array( 'url' => $data['url'] ) );
        } else {
            wp_send_json_error( array( 'message' => $data['error'] ?? 'Checkout failed.' ) );
        }
    }

    // ── AJAX: Get Plans ──────────────────────────────────────────────────

    public function ajax_get_plans() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $response = wp_remote_get( SMVA_API_V1 . '/stripe/plans', array( 'timeout' => 10 ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not fetch plans.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! empty( $data['plans'] ) ) {
            wp_send_json_success( $data );
        } else {
            wp_send_json_error( array( 'message' => __( 'No plans found.', 'studiometa-voice-ai' ) ) );
        }
    }

    // ── AJAX: Get Plans ──────────────────────────────────────────────────


    // ── AJAX: Poll for New License after Stripe Payment ─────────────────

    public function ajax_poll_new_license() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );

        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => __( 'No active license.', 'studiometa-voice-ai' ) ) );
        }

        // Ask backend if a new license was created for this trial
        $response = wp_remote_post( SMVA_API_V1 . '/stripe/poll-new-license', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'trial_license_key' => $license_key,
                'internal_token'    => $internal_token,
            ) ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        $code = wp_remote_retrieve_response_code( $response );

        if ( $code === 200 && ! empty( $data['license_key'] ) ) {
            wp_send_json_success( array( 'license_key' => $data['license_key'], 'plan' => $data['plan'] ?? '' ) );
        } else {
            wp_send_json_error( array( 'message' => __( 'Not ready yet.', 'studiometa-voice-ai' ) ) );
        }
    }

    // ── AJAX: Manage Subscription (Stripe Customer Portal) ──────────────

    public function ajax_manage_subscription() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $return_url     = esc_url_raw( wp_unslash( $_POST['return_url'] ?? admin_url( 'admin.php?page=smva&tab=license' ) ) );

        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => __( 'No active license.', 'studiometa-voice-ai' ) ) );
        }

        $response = wp_remote_post( SMVA_API_V1 . '/stripe/portal', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'return_url'     => $return_url,
            ) ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => $response->get_error_message() ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        $code = wp_remote_retrieve_response_code( $response );

        if ( $code === 200 && ! empty( $data['url'] ) ) {
            wp_send_json_success( array( 'url' => $data['url'] ) );
        } else {
            wp_send_json_error( array( 'message' => $data['message'] ?? $data['error'] ?? 'Could not open portal.' ) );
        }
    }
}
