<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// The class is long, so its methods live in traits, one per area.
require_once SMVA_PATH . 'includes/traits/trait-smva-leads.php';
require_once SMVA_PATH . 'includes/traits/trait-smva-license.php';
require_once SMVA_PATH . 'includes/traits/trait-smva-widget.php';
require_once SMVA_PATH . 'includes/traits/trait-smva-booking.php';
require_once SMVA_PATH . 'includes/traits/trait-smva-agent.php';
require_once SMVA_PATH . 'includes/traits/trait-smva-conversations.php';
require_once SMVA_PATH . 'includes/traits/trait-smva-integrations.php';
require_once SMVA_PATH . 'includes/traits/trait-smva-admin.php';
require_once SMVA_PATH . 'includes/traits/trait-smva-navigation.php';

class SMVA_Plugin {

    use SMVA_Leads;
    use SMVA_License;
    use SMVA_Widget;
    use SMVA_Booking;
    use SMVA_Agent;
    use SMVA_Conversations;
    use SMVA_Integrations;
    use SMVA_Admin;
    use SMVA_Navigation;

    const QUOTA_CACHE_KEY = 'smva_quota_cache';
    const QUOTA_CACHE_KEY_PREFIX = 'smva_quota_cache_v2_';
    const QUOTA_CACHE_TTL = 300; // 5 minutes
    const VOICE_CACHE_KEY_PREFIX = 'smva_voices_cache_';
    const VOICE_CACHE_TTL = 21600; // 6 hours — the catalog changes rarely
    // After a failed call to the StudioMeta API, nothing that runs on its own
    // tries again for this long. See backend_backing_off().
    const BACKEND_BACKOFF_KEY = 'smva_backend_backoff';
    const BACKEND_BACKOFF_TTL = 60;
    // Copies of what the backend last said, so admin pages can render without
    // waiting for it. See get_agent_config() and get_dashboard_data().
    const AGENT_CONFIG_OPTION = 'smva_agent_config_copy';
    const DASHBOARD_OPTION    = 'smva_dashboard_copy';

    // Training on pages. The last two are the backend's own limits.
    const KB_PICKER_MAX_LISTED     = 500;
    const TRAIN_MAX_PAGES          = 200;
    const TRAIN_MAX_CHARS_PER_PAGE = 20000;

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Decode a base64-encoded POST field (used to bypass WAF on long content).
     */
    private function decode_b64_field( $key ) {
        // Nonce + capability are verified by the calling AJAX handler before invoking this helper.
        // Returned raw bytes are sanitized by the caller after base64_decode (cannot sanitize encoded blob).
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( isset( $_POST[ $key . '_b64' ] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $raw = sanitize_text_field( wp_unslash( $_POST[ $key . '_b64' ] ) );
            $decoded = base64_decode( $raw, true );
            return false === $decoded ? null : $decoded;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( isset( $_POST[ $key ] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            return wp_unslash( $_POST[ $key ] );
        }
        return null;
    }

    /**
     * Ensure only site administrators can run admin-only AJAX handlers.
     */
    private function require_admin_capability() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized', 'studiometa-voice-ai' ) ), 403 );
        }
    }

    /**
     * Very small public rate limit for widget quota checks.
     */
    private function check_public_rate_limit( $action, $ttl = 5 ) {
        $key = 'smva_rl_' . md5( $action . '|' . $this->client_ip() );
        if ( get_transient( $key ) ) {
            wp_send_json_error( array( 'message' => __( 'Too many requests. Please try again shortly.', 'studiometa-voice-ai' ) ), 429 );
        }
        set_transient( $key, 1, absint( $ttl ) );
    }

    /**
     * The visitor's address, as rate limits count it.
     *
     * REMOTE_ADDR, or Cloudflare's CF-Connecting-IP when the request comes
     * from a Cloudflare edge. Behind any other proxy or load balancer every
     * visitor arrives from the proxy's own address, so the owner can name the
     * header to trust. No other header is trusted by default, because
     * without a proxy in front anyone can send it. Set it with
     *   define( 'SMVA_TRUSTED_IP_HEADER', 'HTTP_CF_CONNECTING_IP' );
     * or the smva_trusted_ip_header filter.
     *
     * IPv6 is counted per /64, the block one connection is normally given, so
     * stepping through addresses inside it does not reset a limit.
     */
    private function client_ip() {
        $ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $header = apply_filters( 'smva_trusted_ip_header', defined( 'SMVA_TRUSTED_IP_HEADER' ) ? SMVA_TRUSTED_IP_HEADER : '' );
        // Cloudflare needs no setting: when the request really comes from one
        // of its edges, its CF-Connecting-IP header is the visitor. From any
        // other address that header is just text the caller wrote. Without
        // this, every visitor reaching the site through one edge would share
        // one limit.
        if ( ( ! is_string( $header ) || '' === $header ) && self::is_cloudflare_ip( $ip ) ) {
            $header = 'HTTP_CF_CONNECTING_IP';
        }
        if ( is_string( $header ) && '' !== $header && ! empty( $_SERVER[ $header ] ) ) {
            // X-Forwarded-For style lists: the first entry is the client.
            $first = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) )[0] );
            if ( filter_var( $first, FILTER_VALIDATE_IP ) ) {
                $ip = $first;
            }
        }
        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
            $packed = inet_pton( $ip );
            if ( false !== $packed ) {
                $ip = inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
            }
        }
        return '' !== $ip ? $ip : 'unknown';
    }

    /**
     * Whether $ip is one of Cloudflare's published edge addresses
     * (https://www.cloudflare.com/ips/). They change rarely; an edge missing
     * here only means its visitors are counted by the edge address, as before.
     */
    private static function is_cloudflare_ip( $ip ) {
        static $ranges = array(
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        );
        $packed = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
        if ( false === $packed ) {
            return false;
        }
        foreach ( $ranges as $range ) {
            list( $net, $bits ) = explode( '/', $range );
            $net = inet_pton( $net );
            if ( strlen( $net ) !== strlen( $packed ) ) {
                continue;
            }
            $bytes = intdiv( (int) $bits, 8 );
            $rest  = (int) $bits % 8;
            if ( substr( $packed, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
                continue;
            }
            if ( 0 === $rest ) {
                return true;
            }
            $mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
            if ( ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Gutenberg block so the widget can be placed inline via the block
     * inserter, not just the [smva_widget] shortcode.
     */
    public function load_textdomain() {
        // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- the Persian translation ships in this plugin's own languages/ folder, which WordPress's automatic loading does not look in.
        load_plugin_textdomain( 'studiometa-voice-ai', false, dirname( plugin_basename( SMVA_PATH . 'studiometa-voice-ai.php' ) ) . '/languages' );
    }

    /** Guard so the notice-dismissal fallback script is printed at most once. */
    private $notice_js_printed = false;

    private function __construct() {
        // Load the bundled translations (e.g. fa_IR). Without this the .mo files
        // in /languages never loaded for a non-wordpress.org install.
        add_action( 'init',                  array( $this, 'load_textdomain' ) );
        add_action( 'init',                  array( $this, 'register_block' ) );

        // The endpoint every on-site agent tool is called through, then the
        // features that register tools on it.
        SMVA_Site_Tools::instance()->register();

        // WooCommerce Store Assistant — isolated in its own class since it
        // only does anything when WooCommerce is active.
        ( new SMVA_WooCommerce() )->register();
        ( new SMVA_Staff_Requests() )->register();
        add_action( 'admin_menu',            array( $this, 'admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
        add_action( 'wp_enqueue_scripts',    array( $this, 'widget_assets' ) );
        add_action( 'wp_footer',             array( $this, 'inject_widget' ) );
        add_shortcode( 'smva_widget',        array( $this, 'render_widget_shortcode' ) );
        // The availability week view on any page, for administrators only,
        // and on the WordPress dashboard.
        add_shortcode( 'smva_schedule',      array( $this, 'render_schedule_shortcode' ) );
        add_action( 'wp_dashboard_setup',    array( $this, 'register_schedule_dashboard_widget' ) );
        add_action( 'admin_notices',         array( $this, 'maybe_trial_notice' ) );
        add_action( 'admin_notices',         array( $this, 'maybe_review_notice' ) );

        // Existing-license maintenance hook: refreshes quota/settings without starting a trial automatically.
        add_action( 'admin_init',            array( $this, 'maybe_retry_trial_activation' ) );

        // AJAX — admin only
        add_action( 'wp_ajax_smva_activate_license',   array( $this, 'ajax_activate' ) );
        add_action( 'wp_ajax_smva_deactivate_license', array( $this, 'ajax_deactivate' ) );
        add_action( 'wp_ajax_smva_save_settings',      array( $this, 'ajax_save_settings' ) );
        add_action( 'wp_ajax_smva_nav_discover',       array( $this, 'ajax_nav_discover' ) );
        // Smart Navigation's list follows the site's pages, when the owner asks.
        add_action( 'transition_post_status',        array( $this, 'nav_on_status_change' ), 10, 3 );
        add_action( 'wp_trash_post',                 array( $this, 'nav_on_page_leaving' ) );
        add_action( 'before_delete_post',            array( $this, 'nav_on_page_leaving' ) );
        add_action( 'pre_post_update',               array( $this, 'nav_on_pre_update' ), 10, 2 );
        add_action( 'post_updated',                  array( $this, 'nav_on_post_updated' ), 10, 3 );
        add_action( 'wp_ajax_smva_save_agent',         array( $this, 'ajax_save_agent' ) );
        add_action( 'wp_ajax_smva_discover_urls',      array( $this, 'ajax_discover_urls' ) );
        add_action( 'wp_ajax_smva_train_pages',     array( $this, 'ajax_train_pages' ) );
        add_action( 'wp_ajax_smva_train_build',     array( $this, 'ajax_train_build' ) );
        add_action( 'wp_ajax_smva_train_activate',  array( $this, 'ajax_train_activate' ) );
        add_action( 'wp_ajax_smva_train_status',    array( $this, 'ajax_train_status' ) );
        add_action( 'wp_ajax_smva_train_clear',     array( $this, 'ajax_train_clear' ) );
        add_action( 'wp_ajax_smva_optimize_agent',     array( $this, 'ajax_optimize_agent' ) );
        add_action( 'wp_ajax_smva_refresh_quota',      array( $this, 'ajax_refresh_quota' ) );
        add_action( 'wp_ajax_smva_backend_sync',       array( $this, 'ajax_backend_sync' ) );
        add_action( 'wp_ajax_smva_tts_preview',        array( $this, 'ajax_tts_preview' ) );
        add_action( 'wp_ajax_smva_get_voices',         array( $this, 'ajax_get_voices' ) );
        add_action( 'wp_ajax_smva_get_agent_tools',    array( $this, 'ajax_get_agent_tools' ) );
        add_action( 'wp_ajax_smva_get_plans',          array( $this, 'ajax_get_plans' ) );
        add_action( 'wp_ajax_smva_chat_history',       array( $this, 'ajax_chat_history' ) );
        add_action( 'wp_ajax_smva_stripe_checkout',    array( $this, 'ajax_stripe_checkout' ) );
        add_action( 'wp_ajax_smva_poll_new_license',   array( $this, 'ajax_poll_new_license' ) );
        add_action( 'wp_ajax_smva_manage_subscription', array( $this, 'ajax_manage_subscription' ) );
        add_action( 'wp_ajax_smva_dismiss_trial_notice', array( $this, 'ajax_dismiss_trial_notice' ) );
        add_action( 'wp_ajax_smva_dismiss_review_notice', array( $this, 'ajax_dismiss_review_notice' ) );
        add_action( 'wp_ajax_smva_start_trial', array( $this, 'ajax_start_trial' ) );
        add_action( 'wp_ajax_smva_get_leads',   array( $this, 'ajax_get_leads' ) );
        add_action( 'wp_ajax_smva_delete_lead', array( $this, 'ajax_delete_lead' ) );
        add_action( 'wp_ajax_smva_capture_lead_fragment', array( $this, 'ajax_capture_lead_fragment' ) );
        add_action( 'wp_ajax_nopriv_smva_capture_lead_fragment', array( $this, 'ajax_capture_lead_fragment' ) );
        add_action( 'wp_ajax_smva_capture_lead', array( $this, 'ajax_capture_lead' ) );
        add_action( 'wp_ajax_nopriv_smva_capture_lead', array( $this, 'ajax_capture_lead' ) );

        // Back-compat: any lead-notification events still queued on older installs
        // are handled synchronously here so they don't get lost after the upgrade.
        // (Removed a dead cron hook: 'smva_lead_notify_event' was never
        // scheduled anywhere; lead notification is done inline in ajax_capture_lead.)
        add_action( 'wp_ajax_smva_reactivate_here',     array( $this, 'ajax_reactivate_here' ) );
        add_action( 'wp_ajax_smva_health_check',       array( $this, 'ajax_health_check' ) );
        add_action( 'wp_ajax_smva_get_event_logs',     array( $this, 'ajax_get_event_logs' ) );
        add_action( 'wp_ajax_smva_clear_event_logs',   array( $this, 'ajax_clear_event_logs' ) );

        // AJAX — public (widget quota check)
        add_action( 'wp_ajax_nopriv_smva_widget_quota', array( $this, 'ajax_widget_quota' ) );
        add_action( 'wp_ajax_smva_widget_quota',        array( $this, 'ajax_widget_quota' ) );
        // Mints the short-lived widget token so the long-lived credentials never
        // reach the browser. Public, like widget_quota, because a visitor
        // legitimately needs it to use the widget on this site; the token it
        // returns is short-lived and origin-scoped, not the reusable secret.
        add_action( 'wp_ajax_nopriv_smva_ws_token', array( $this, 'ajax_ws_token' ) );
        add_action( 'wp_ajax_smva_ws_token',        array( $this, 'ajax_ws_token' ) );
        // A fresh lead-capture nonce, for pages a cache served after the one
        // printed in their HTML expired.
        add_action( 'wp_ajax_nopriv_smva_widget_nonce', array( $this, 'ajax_widget_nonce' ) );
        add_action( 'wp_ajax_smva_widget_nonce',        array( $this, 'ajax_widget_nonce' ) );
        add_action( 'wp_ajax_smva_voice_sessions',   array( $this, 'ajax_voice_sessions' ) );
        add_action( 'wp_ajax_smva_voice_transcript', array( $this, 'ajax_voice_transcript' ) );
        add_action( 'wp_ajax_smva_voice_summarize',  array( $this, 'ajax_voice_summarize' ) );
        add_action( 'wp_ajax_smva_voice_recording_url', array( $this, 'ajax_voice_recording_url' ) );
        add_action( 'wp_ajax_smva_voice_recording_proxy', array( $this, 'ajax_voice_recording_proxy' ) );

        // ── Privacy ─────────────────────────────────────────────────
        add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
        add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_privacy_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_privacy_eraser' ) );

        // ── Knowledge Base Upload ────────────────────────────────────────────
        add_action( 'wp_ajax_smva_upload_knowledge_file', array( $this, 'ajax_upload_knowledge_file' ) );

        // ── HubSpot Integration ──────────────────────────────────────────────
        add_action( 'wp_ajax_smva_hubspot_save_token', array( $this, 'ajax_hubspot_save_token' ) );
        add_action( 'wp_ajax_smva_hubspot_disconnect', array( $this, 'ajax_hubspot_disconnect' ) );
        add_action( 'wp_ajax_smva_phone_connect',      array( $this, 'ajax_phone_connect' ) );
        add_action( 'wp_ajax_smva_phone_disconnect',   array( $this, 'ajax_phone_disconnect' ) );
        add_action( 'wp_ajax_smva_phone_list_numbers',  array( $this, 'ajax_phone_list_numbers' ) );
        add_action( 'wp_ajax_smva_phone_business_save', array( $this, 'ajax_phone_business_save' ) );
        add_action( 'wp_ajax_smva_phone_forward_test',  array( $this, 'ajax_phone_forward_test' ) );
        add_action( 'wp_ajax_smva_phone_callerid',      array( $this, 'ajax_phone_callerid' ) );
        add_action( 'wp_ajax_smva_save_transfer',      array( $this, 'ajax_save_transfer' ) );
        add_action( 'wp_ajax_smva_urgent_alert_status', array( $this, 'ajax_urgent_alert_status' ) );
        add_action( 'wp_ajax_smva_urgent_alert_save',   array( $this, 'ajax_urgent_alert_save' ) );
        add_action( 'wp_ajax_smva_urgent_alert_test',   array( $this, 'ajax_urgent_alert_test' ) );
        add_action( 'wp_ajax_smva_hubspot_status',     array( $this, 'ajax_hubspot_status' ) );

        // Appointments
        add_action( 'wp_ajax_smva_booking_get_config',      array( $this, 'ajax_booking_get_config' ) );
        add_action( 'wp_ajax_smva_booking_save_config',     array( $this, 'ajax_booking_save_config' ) );
        add_action( 'wp_ajax_smva_info_docs_get',           array( $this, 'ajax_info_docs_get' ) );
        add_action( 'wp_ajax_smva_info_docs_save',          array( $this, 'ajax_info_docs_save' ) );
        add_action( 'wp_ajax_smva_caller_memory_save',      array( $this, 'ajax_caller_memory_save' ) );
        add_action( 'wp_ajax_smva_booking_slots',           array( $this, 'ajax_booking_slots' ) );
        add_action( 'wp_ajax_smva_results',                 array( $this, 'ajax_results' ) );
        add_action( 'wp_ajax_smva_booking_appointments',    array( $this, 'ajax_booking_appointments' ) );
        add_action( 'wp_ajax_smva_booking_mark',            array( $this, 'ajax_booking_mark' ) );
        add_action( 'wp_ajax_smva_schedule_viewers_save',   array( $this, 'ajax_schedule_viewers_save' ) );
        add_action( 'wp_ajax_smva_send_feedback',          array( $this, 'ajax_send_feedback' ) );
        add_action( 'wp_ajax_smva_calendar_status',         array( $this, 'ajax_calendar_status' ) );
        add_action( 'wp_ajax_smva_calendar_connect_url',    array( $this, 'ajax_calendar_connect_url' ) );
        add_action( 'wp_ajax_smva_calendar_disconnect',     array( $this, 'ajax_calendar_disconnect' ) );

        // Business type presets (setup wizard)
        add_action( 'wp_ajax_smva_business_preset_preview', array( $this, 'ajax_business_preset_preview' ) );
        add_action( 'wp_ajax_smva_business_preset_apply',   array( $this, 'ajax_business_preset_apply' ) );
        add_action( 'wp_ajax_smva_onboarding_progress',     array( $this, 'ajax_onboarding_progress' ) );
    }

    // ── Activation / Auto-Trial ─────────────────────────────────────────────

    public static function activate() {
        // Defaults
        $new_site = false === get_option( 'smva_license_key' );
        add_option( 'smva_license_key', '' );
        add_option( 'smva_internal_token', '' );
        add_option( 'smva_plan', '' );
        add_option( 'smva_widget_color', '#2563eb' );
        add_option( 'smva_widget_position', 'bottom-right' );
        add_option( 'smva_widget_style', 'fab' );
        // A site from before this setting keeps the ball it has always had.
        add_option( 'smva_call_effect', $new_site ? 'none' : 'orb' );
        add_option( 'smva_flame_height', 50 );
        add_option( 'smva_flame_strength', 70 );
        add_option( 'smva_flame_colors', 'multi' );
        add_option( 'smva_flame_dark', '1' );
        add_option( 'smva_flame_page', '0' );
        add_option( 'smva_default_tab', 'voice' );
        add_option( 'smva_lang', 'en' );
        add_option( 'smva_extra_langs', '[]' );
        add_option( 'smva_greeting', 'Hello! How can I help you?' );
        add_option( 'smva_business_name', get_bloginfo( 'name' ) );
        add_option( 'smva_voice_enabled', '1' );
        add_option( 'smva_nav_enabled', '1' );
        add_option( 'smva_chat_enabled', '1' );
        add_option( 'smva_suggested_questions', '[]' );
        add_option( 'smva_max_call_duration', 10 );
        add_option( 'smva_silence_timeout', 60 );
        add_option( 'smva_call_cooldown', 30 );
        add_option( 'smva_display_mode', 'sitewide' );
        add_option( 'smva_pill_text', '' );
        add_option( 'smva_tease_sound', '0' );
        add_option( 'smva_chat_speech', '1' );
        add_option( 'smva_chat_speech_default', '0' );
        add_option( 'smva_spoken_invite', '0' );
        add_option( 'smva_invite_text', '' );
        add_option( 'smva_lazy_load_widget', '1' );
        add_option( 'smva_recording_notice', '1' );
        // Off unless the owner turns it on — the backend reads a never-set
        // site as off too, so the two agree from the first call.
        add_option( 'smva_record_audio', '0' );
        add_option( 'smva_debug_events', '1' );

        // Lead notification email (on by default; recipient falls back to admin_email when blank)
        add_option( 'smva_lead_email_notify', '1' );
        add_option( 'smva_lead_email_to', '' );
        add_option( 'smva_workflow_buttons', wp_json_encode( array(
            array( 'label' => 'Book Appointment', 'message' => 'I would like to book an appointment.' ),
            array( 'label' => 'Request Callback', 'message' => 'Please help me request a callback.' ),
            array( 'label' => 'Ask About Services', 'message' => 'Can you tell me about your services?' ),
        ) ) );
        add_option( 'smva_event_logs', array() );

        // Appointments. Off by default: a site that has not set its hours must
        // not have an agent offering 9-5 on its behalf. Both are local mirrors
        // of the backend, which owns the real working hours.
        add_option( 'smva_booking_enabled', '0' );
        add_option( 'smva_booking_config', '' );
        add_option( 'smva_info_documents', '[]' );
        add_option( 'smva_caller_memory_enabled', '0' );

        // Trial state
        add_option( 'smva_trial_attempted', '0' );
        add_option( 'smva_trial_last_attempt', 0 );
        add_option( 'smva_trial_notice_dismissed', '0' );

        // Review-request notice state (shown once the install has been active a while)
        add_option( 'smva_review_notice_dismissed', '0' );
        add_option( 'smva_review_first_seen', 0 );
        add_option( 'smva_review_notice_next', 0 );

        // Site-replaced state (set when this site is auto-deactivated by another)
        add_option( 'smva_site_replaced_notice', '0' );
        add_option( 'smva_site_replaced_message', '' );

        // Do not call the licensing server during plugin activation.
        // Trial activation is started by the admin from the plugin page so external data sharing is explicit.
    }

    public static function deactivate() {
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( ! empty( $license_key ) || ! empty( $internal_token ) ) {
            delete_transient( self::QUOTA_CACHE_KEY_PREFIX . md5( $license_key . '|' . $internal_token ) );
        }
        delete_transient( self::QUOTA_CACHE_KEY );
        // Reset sync flag so settings are re-synced from backend after reinstall
        delete_option( 'smva_synced_from_backend' );
        // The hourly staff-request reminder is scheduled again on the next load.
        wp_clear_scheduled_hook( SMVA_Staff_Requests::CRON_HOOK );
    }

    /**
     * Generate stable site fingerprint. Used so re-installing the plugin
     * on the same site does NOT grant a fresh trial.
     */
    /**
     * Recursively sanitize a decoded JSON structure.
     *
     * json_decode() does not sanitize. Both the KEYS and the VALUES of the
     * decoded structure are attacker-controlled, as is its depth, so every
     * level is walked and cleaned. Non-scalar leaves are dropped, depth is
     * capped, and integer keys are preserved as integers so list arrays stay
     * lists.
     *
     * @param mixed $data  Decoded JSON data.
     * @param int   $depth Current recursion depth.
     * @return mixed Sanitized data.
     */
    private function sanitize_json_recursive( $data, $depth = 0 ) {
        if ( $depth > 10 ) {
            return '';
        }

        if ( is_array( $data ) ) {
            $clean = array();
            foreach ( $data as $key => $value ) {
                $clean_key = is_int( $key )
                    ? $key
                    : sanitize_key( (string) $key );
                if ( '' === $clean_key && ! is_int( $clean_key ) ) {
                    continue;
                }
                $clean[ $clean_key ] = $this->sanitize_json_recursive( $value, $depth + 1 );
            }
            return $clean;
        }

        if ( is_bool( $data ) || is_int( $data ) || is_float( $data ) ) {
            return $data;
        }

        if ( is_string( $data ) ) {
            return sanitize_textarea_field( $data );
        }

        // null, objects, resources, anything unexpected.
        return '';
    }

    /** The answer get_agent_config() gave earlier in this request. */
    private $agent_config_memo = null;

    /**
     * Fire-and-forget webhook call (does not block).
     */
    private function fire_webhook( $url, $payload ) {
        if ( empty( $url ) ) return;
        wp_remote_post( $url, array(
            'headers'  => array( 'Content-Type' => 'application/json' ),
            'body'     => wp_json_encode( $payload ),
            'timeout'  => 3,
            'blocking' => false,
        ) );
    }

    /**
     * URL of a script or stylesheet in assets/.
     *
     * The minified build (see tools/build.mjs) unless SCRIPT_DEBUG is on, in
     * which case the readable source is served. A missing minified file falls
     * back to the source too, so a checkout that was never built still works.
     */
    private function asset_url( $file ) {
        $minified = (bool) apply_filters( 'smva_use_minified_assets', ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) );
        if ( $minified ) {
            $min = preg_replace( '/\.(js|css)$/', '.min.$1', $file );
            if ( file_exists( SMVA_PATH . 'assets/' . $min ) ) {
                $file = $min;
            }
        }
        return SMVA_URL . 'assets/' . $file;
    }

    private function get_api_credentials() {
        return array(
            'license_key'    => get_option( 'smva_license_key', '' ),
            'internal_token' => get_option( 'smva_internal_token', '' ),
        );
    }

    // Every caller passes a /plugin/* path, so the version belongs here rather
    // than repeated at each call site.
    private function api_post_json( $path, $payload, $timeout = 8 ) {
        return wp_remote_post( SMVA_API_V1 . $path, array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( $payload ),
            'timeout' => $timeout,
        ) );
    }









    /**
     * POST to /plugin/urgent-alert/{path} and return the decoded answer. Ends the
     * request with the backend's own reason on failure: it decides what can be
     * saved, and its words are what the owner needs to see.
     */
    private function urgent_alert_backend( $path, $fields = array() ) {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        // A test waits on Telegram and on Twilio, each of which may take a while.
        $response = $this->api_post_json(
            '/plugin/urgent-alert/' . $path,
            array_merge( $this->get_api_credentials(), $fields ),
            30
        );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not reach StudioMeta. Try again in a minute.', 'studiometa-voice-ai' ) ) );
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) >= 400 || ! is_array( $data ) ) {
            $message = is_array( $data ) && ! empty( $data['error'] )
                ? sanitize_text_field( $data['error'] )
                : __( 'StudioMeta could not do that right now. Try again in a minute.', 'studiometa-voice-ai' );
            wp_send_json_error( array( 'message' => $message ) );
        }
        return $data;
    }

    private function send_urgent_alert_status( $data ) {
        wp_send_json_success( array(
            'enabled'         => ! empty( $data['enabled'] ),
            'number'          => sanitize_text_field( (string) ( $data['number'] ?? '' ) ),
            'telegram_linked' => ! empty( $data['telegram_linked'] ),
            'chat_title'      => sanitize_text_field( (string) ( $data['chat_title'] ?? '' ) ),
            'phone_connected' => ! empty( $data['phone_connected'] ),
        ) );
    }

}