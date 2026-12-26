<?php
/**
 * The public widget: which pages get it, how its script is loaded, and the settings handed to it.
 *
 * Part of SMVA_Plugin, which uses this trait. Split out of class-smva.php
 * so each area can be read and changed on its own; the methods are the
 * same ones, and still share the class's properties, constants and helpers.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait SMVA_Widget {

    public function register_block() {
        register_block_type( SMVA_PATH . 'blocks/widget' );
    }

    // ── Widget ──────────────────────────────────────────────────────────────

    public function widget_assets() {
        $token = get_option( 'smva_internal_token', '' );
        if ( empty( $token ) ) return;

        $display_mode = get_option( 'smva_display_mode', 'sitewide' );
        if ( $display_mode === 'shortcode' && ! is_singular() ) return;

        // Don't render widget if both voice & chat exhausted AND plan is trial
        $mode = $this->get_widget_mode();
        if ( $mode === 'hidden' ) return;

        // "Load the widget after the page" (on by default). The setting was
        // stored and sent to the browser for a long time without anything
        // reading it. Now the page carries only a few lines that fetch
        // widget.js once the page has finished loading and the browser is
        // idle, or at the visitor's first touch, key press or scroll.
        if ( get_option( 'smva_lazy_load_widget', '1' ) === '1' ) {
            // A handle with no file of its own: it prints smvaConfig (attached
            // to this handle further down) and then the loader.
            wp_register_script( 'smva-widget', false, array(), SMVA_VERSION, true );
            wp_enqueue_script( 'smva-widget' );
            wp_add_inline_script( 'smva-widget', $this->widget_loader_js( $this->asset_url( 'widget.js' ) . '?ver=' . rawurlencode( SMVA_VERSION ) ) );
            return;
        }

        // Load in the footer and defer parsing so the widget never blocks
        // first paint. `strategy` needs WP 6.3+; fall back to the plain footer
        // enqueue below that.
        global $wp_version;
        if ( version_compare( $wp_version, '6.3', '>=' ) ) {
            wp_enqueue_script( 'smva-widget', $this->asset_url( 'widget.js' ), array(), SMVA_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
        } else {
            wp_enqueue_script( 'smva-widget', $this->asset_url( 'widget.js' ), array(), SMVA_VERSION, true );
        }
    }

    /**
     * The few lines that stand in for widget.js on a lazily loaded page.
     *
     * Waits for the load event and an idle moment, capped at two seconds so a
     * busy page cannot hold the widget back for long. Does not wait at all
     * when the visitor is already interacting, when a conversation is being
     * carried over from the previous page (the smva_* session keys), or when
     * the address asks for the panel to be open.
     */
    private function widget_loader_js( $src ) {
        return '(function(){var d=false;function go(){if(d)return;d=true;var s=document.createElement("script");s.src=' . wp_json_encode( $src ) . ';s.async=true;s.id="smva-widget-lazy";document.head.appendChild(s);}'
            . 'try{if(/[?&]smva_open=/.test(location.search))return go();for(var i=0;i<sessionStorage.length;i++){if(String(sessionStorage.key(i)).indexOf("smva_")===0)return go();}}catch(e){}'
            . '["pointerdown","keydown","touchstart","scroll"].forEach(function(e){window.addEventListener(e,go,{once:true,passive:true});});'
            . 'function idle(){if("requestIdleCallback" in window){requestIdleCallback(go,{timeout:2000});}else{setTimeout(go,1200);}}'
            . 'if(document.readyState==="complete"){idle();}else{window.addEventListener("load",idle,{once:true});}'
            . '})();';
    }

    /**
     * Determine widget mode based on quota availability.
     * Returns: 'full' | 'voice_only' | 'chat_only' | 'cta' | 'hidden'
     */
    private function get_widget_mode() {
        $voice_enabled = get_option( 'smva_voice_enabled', '1' ) === '1';
        $chat_enabled  = get_option( 'smva_chat_enabled', '1' ) === '1';

        if ( ! $voice_enabled && ! $chat_enabled ) return 'hidden';

        // On a front-end page view, read the cache only — never make the 8s
        // blocking call (or write options) mid-render. If the cache is cold,
        // warm it out of band so the next visitor has a fresh value.
        $on_front = ! is_admin();
        $quota = $this->get_quota_status( false, ! $on_front );
        if ( $on_front && ! empty( $quota['error'] ) && $quota['error'] === 'no_cache' ) {
            $this->warm_quota_cache_async();
        }

        // If backend unavailable, assume everything is fine (graceful)
        if ( empty( $quota ) || ! empty( $quota['error'] ) ) {
            if ( $voice_enabled && $chat_enabled ) return 'full';
            if ( $voice_enabled ) return 'voice_only';
            if ( $chat_enabled )  return 'chat_only';
            return 'hidden';
        }

        $voice_ok = $voice_enabled && ! empty( $quota['voice_available'] );
        $chat_ok  = $chat_enabled  && ! empty( $quota['chat_available'] );

        if ( $voice_ok && $chat_ok )  return 'full';
        if ( $voice_ok && ! $chat_ok ) return 'voice_only';
        if ( ! $voice_ok && $chat_ok ) return 'chat_only';

        // Both exhausted → show CTA upgrade button
        return 'cta';
    }

    private function render_widget_bootstrap() {
        $token = get_option( 'smva_internal_token', '' );
        if ( empty( $token ) ) return '';

        $mode = $this->get_widget_mode();
        if ( $mode === 'hidden' ) return '';

        $quota    = $this->get_quota_status();
        $sq       = get_option( 'smva_suggested_questions', '[]' );
        $sq_arr   = json_decode( $sq, true );
        $wb       = json_decode( get_option( 'smva_workflow_buttons', '[]' ), true );
        // Matching runs in the widget, against what the visitor types. The
        // agent is deliberately never told these pages exist: a tool for it
        // competed with send_info_email, and a pricing question stopped
        // collecting an email address and stopped producing a lead.
        $nav      = get_option( 'smva_nav_enabled', '1' ) === '1'
            ? json_decode( get_option( 'smva_nav_links', '[]' ), true )
            : array();

        // "Call me now" is a flag inside the booking config the owner saves on
        // the Appointments tab. The widget only contacts the backend about it
        // when this is on, so sites that never turned it on make no extra request.
        $booking_cfg = json_decode( (string) get_option( 'smva_booking_config', '' ), true );

        wp_localize_script( 'smva-widget', 'smvaConfig', array(
            'pluginVersion'     => SMVA_VERSION,
            // Absolute, because widget.js writes its own @font-face and runs on
            // pages whose base URL has nothing to do with this directory.
            'assetsUrl'         => SMVA_URL . 'assets/',
            // The long-lived internal_token and the license key used to be
            // printed here, readable by every visitor and every third-party
            // script on the page. They are gone. The widget now fetches a
            // short-lived, origin-scoped token at call time via the
            // smva_ws_token AJAX action, which holds the real credentials
            // server-side. `ready` just tells the widget a licence is present
            // (this block only renders when $token is non-empty).
            'ready'             => true,
            'wsUrl'             => SMVA_WS_URL,
            'apiUrl'            => SMVA_API_URL,
            'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
            'widgetNonce'       => wp_create_nonce( 'smva_widget_nonce' ),
            'pricingUrl'        => SMVA_PRICING_URL,
            'widgetMode'        => $mode,
            'plan'              => get_option( 'smva_plan', '' ),
            'quota'             => ( is_array( $quota ) && empty( $quota['error'] ) ) ? $quota : null,
            // Re-checked on the way out too, so a value stored before
            // sanitize_hex_color was applied on save cannot reach the CSS.
            'primaryColor'      => sanitize_hex_color( get_option( 'smva_widget_color', '#2563eb' ) ) ?: '#2563eb',
            // Empty: the theme decides.
            'buttonTextColor'   => (string) sanitize_hex_color( get_option( 'smva_button_text_color', '' ) ),
            'bgColor'           => (string) sanitize_hex_color( get_option( 'smva_bg_color', '' ) ),
            'textColor'         => (string) sanitize_hex_color( get_option( 'smva_text_color', '' ) ),
            'position'          => get_option( 'smva_widget_position', 'bottom-right' ),
            'widgetStyle'       => get_option( 'smva_widget_style', 'fab' ),
            // '' lets the widget fall back to its own language's wording.
            'pillText'          => (string) get_option( 'smva_pill_text', '' ),
            'teaseSound'        => get_option( 'smva_tease_sound', '0' ) === '1',
            'chatSpeech'        => get_option( 'smva_chat_speech', '1' ) === '1',
            'chatSpeechDefault' => get_option( 'smva_chat_speech_default', '0' ) === '1',
            'inviteAudio'       => $this->invite_audio_url(),
            // Shown on the card while it is said, so the words on screen and
            // the words spoken are the same ones.
            'inviteText'        => $this->invite_audio_url() ? $this->invite_text() : '',
            'widgetTheme'       => get_option( 'smva_widget_theme', 'classic' ),
            'callEffect'        => get_option( 'smva_call_effect', 'orb' ),
            // Fetched by the widget only when a visitor opens it.
            'flameUrl'          => ( 'flame' === get_option( 'smva_call_effect', 'orb' ) || '1' === get_option( 'smva_flame_page', '0' ) ) ? $this->asset_url( 'flame.js' ) . '?ver=' . rawurlencode( SMVA_VERSION ) : '',
            'flameHeight'       => intval( get_option( 'smva_flame_height', 50 ) ),
            'flameStrength'     => intval( get_option( 'smva_flame_strength', 70 ) ),
            'flameColors'       => get_option( 'smva_flame_colors', 'multi' ),
            'flameDark'         => get_option( 'smva_flame_dark', '1' ) === '1',
            'flamePage'         => get_option( 'smva_flame_page', '0' ) === '1',
            'agentLogo'         => esc_url( get_option( 'smva_agent_logo', '' ) ),
            'lang'              => get_option( 'smva_lang', 'en' ),
            'extraLangs'        => json_decode( get_option( 'smva_extra_langs', '[]' ), true ) ?: array(),
            'businessName'      => get_option( 'smva_business_name', '' ),
            'greeting'          => get_option( 'smva_greeting', 'Hello! How can I help you?' ),
            'defaultTab'        => get_option( 'smva_default_tab', 'voice' ),
            'voiceEnabled'      => get_option( 'smva_voice_enabled', '1' ) === '1',
            'chatEnabled'       => get_option( 'smva_chat_enabled', '1' ) === '1',
            'maxCallDuration'   => intval( get_option( 'smva_max_call_duration', 10 ) ),
            'silenceTimeout'    => intval( get_option( 'smva_silence_timeout', 60 ) ),
            'callCooldown'      => intval( get_option( 'smva_call_cooldown', 30 ) ),
            'suggestedQuestions' => is_array( $sq_arr ) ? $sq_arr : array(),
            'workflowButtons'   => is_array( $wb ) ? $wb : array(),
            'navLinks'          => is_array( $nav ) ? $nav : array(),
            'lazyLoadWidget'    => get_option( 'smva_lazy_load_widget', '1' ) === '1',
            'recordingNotice'   => get_option( 'smva_recording_notice', '1' ) === '1',
            'recordAudio'       => get_option( 'smva_record_audio', '0' ) === '1',
            'callbackEnabled'   => is_array( $booking_cfg ) && ! empty( $booking_cfg['callback_enabled'] ),
        ) );
        return '';
    }

    public function inject_widget() {
        if ( get_option( 'smva_display_mode', 'sitewide' ) === 'shortcode' ) return;
        echo $this->render_widget_bootstrap(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    public function render_widget_shortcode() {
        return $this->render_widget_bootstrap();
    }
}
