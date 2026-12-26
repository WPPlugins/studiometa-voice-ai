<?php
/**
 * The agent itself: its prompt and knowledge base, training from the site, voices, tools, and business-type presets.
 *
 * Part of SMVA_Plugin, which uses this trait. Split out of class-smva.php
 * so each area can be read and changed on its own; the methods are the
 * same ones, and still share the class's properties, constants and helpers.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait SMVA_Agent {

    /**
     * The agent's settings, for the settings tabs, WITHOUT asking the backend.
     *
     * Returns array( 'ok', 'licensed', 'agent', 'hash' ). The values are the
     * copy kept from the last time the backend was asked (see
     * refresh_agent_config()), so a tab is on screen at once however slow the
     * backend is. 'ok' is false when there is no copy yet. 'hash' identifies
     * exactly what was rendered; admin.js sends it to smva_backend_sync after
     * the page has painted, and reloads if the backend has moved on.
     *
     * The tabs used to call the backend here, in the middle of rendering,
     * with a 10 second timeout each.
     */
    public function get_agent_config() {
        if ( null !== $this->agent_config_memo ) {
            return $this->agent_config_memo;
        }
        $out   = array( 'ok' => false, 'licensed' => false, 'agent' => array(), 'hash' => '' );
        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            return $this->agent_config_memo = $out;
        }
        $out['licensed'] = true;

        $copy = get_option( self::AGENT_CONFIG_OPTION, array() );
        if ( is_array( $copy ) && isset( $copy['agent'], $copy['for'] ) && is_array( $copy['agent'] ) && $this->backend_copy_key() === $copy['for'] ) {
            $out['ok']    = true;
            $out['agent'] = $copy['agent'];
        }
        $out['hash'] = $this->agent_config_hash( $out['agent'], $this->get_voice_catalog( false, false ) );
        return $this->agent_config_memo = $out;
    }

    /** Ties a kept copy to the licence it was fetched for. */
    private function backend_copy_key() {
        $creds = $this->get_api_credentials();
        return md5( $creds['license_key'] . '|' . $creds['internal_token'] );
    }

    private function agent_config_hash( $agent, $voices ) {
        return md5( (string) wp_json_encode( array( $agent, $voices ) ) );
    }

    /**
     * Ask the backend for the agent's settings and keep a copy. Runs from the
     * smva_backend_sync AJAX call, after the page is on screen, never while a
     * page renders. Returns the hash of what the backend holds now, or null
     * when it could not be reached.
     */
    private function refresh_agent_config( $force = false ) {
        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            return null;
        }
        if ( ! $force && $this->backend_backing_off() ) {
            return null;
        }

        $r     = $this->api_post_json( '/plugin/license/agent/get', $creds, 8 );
        $agent = is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r )
            ? null
            : json_decode( wp_remote_retrieve_body( $r ), true );
        if ( ! is_array( $agent ) ) {
            $this->note_backend_failure();
            return null;
        }
        $this->note_backend_success();

        update_option(
            self::AGENT_CONFIG_OPTION,
            array(
                'for'   => $this->backend_copy_key(),
                'agent' => $agent,
                'time'  => time(),
            ),
            false
        );
        $this->agent_config_memo = null;
        return $this->agent_config_hash( $agent, $this->get_voice_catalog() );
    }

    /**
     * The marker admin.js looks for (.smva-sync) to check a page's data
     * against the backend once the page has painted.
     *
     * $kind is 'agent', 'dashboard' or 'quota'. With $lock, the page's save
     * buttons stay off until the check has confirmed the values on screen are
     * current: saving a stale or empty form would overwrite the real
     * settings. $scope narrows that to one part of the page.
     */
    public function render_backend_sync( $kind, $hash, $has_copy, $lock = false, $scope = '' ) {
        ?>
        <div class="notice notice-info inline smva-sync" hidden style="margin:0 0 16px"
            data-kind="<?php echo esc_attr( $kind ); ?>"
            data-hash="<?php echo esc_attr( $hash ); ?>"
            data-has-copy="<?php echo $has_copy ? '1' : '0'; ?>"
            data-lock="<?php echo $lock ? '1' : '0'; ?>"
            data-scope="<?php echo esc_attr( $scope ); ?>"
            data-locked-title="<?php esc_attr_e( 'Saving is off until your settings have loaded.', 'studiometa-voice-ai' ); ?>"
            data-loading="<?php esc_attr_e( 'Loading your settings…', 'studiometa-voice-ai' ); ?>"
            data-failed-title="<?php echo esc_attr( 'agent' === $kind ? __( 'Your agent settings could not be loaded.', 'studiometa-voice-ai' ) : __( 'Could not reach StudioMeta.', 'studiometa-voice-ai' ) ); ?>"
            data-failed="<?php echo esc_attr( 'agent' === $kind ? __( 'StudioMeta did not answer, so the fields below may be empty or out of date. Saving is switched off on this page so nothing gets overwritten.', 'studiometa-voice-ai' ) : __( 'The numbers below may be out of date.', 'studiometa-voice-ai' ) ); ?>"
            data-changed="<?php esc_attr_e( 'These settings were changed somewhere else while you were typing. Reload the page to see them before you save.', 'studiometa-voice-ai' ); ?>">
            <p>
                <strong class="smva-sync-title"></strong>
                <span class="smva-sync-text"></span>
                <button type="button" class="button-link smva-sync-retry" hidden><?php esc_html_e( 'Try again', 'studiometa-voice-ai' ); ?></button>
                <a class="smva-sync-reload" href="" hidden><?php esc_html_e( 'Reload', 'studiometa-voice-ai' ); ?></a>
            </p>
        </div>
        <?php
    }

    /** The agent tabs' marker: locked until checked. */
    public function render_agent_load_notice( $config, $scope = '' ) {
        if ( empty( $config['licensed'] ) ) {
            return;
        }
        $this->render_backend_sync( 'agent', $config['hash'], ! empty( $config['ok'] ), true, $scope );
    }

    /**
     * AJAX: bring one kind of backend data up to date and say what it is now.
     * The page compares the hash with the one it was rendered from.
     */
    public function ajax_backend_sync() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
        $force = ! empty( $_POST['force'] );

        // Settings kept only in WordPress are restored here after a reinstall.
        // This used to run on admin_init and hold up whichever page came first.
        if ( get_option( 'smva_synced_from_backend', '0' ) !== '1' && ( $force || ! $this->backend_backing_off() ) ) {
            $this->sync_settings_from_backend();
        }
        // Once per install: tie the trial to this site's secret, for a site
        // that was already licensed before it got this version. Does nothing
        // once bound, and binding twice with the same secret is harmless.
        if ( ! $this->backend_backing_off() ) {
            $this->maybe_bind_install();
        }

        if ( 'agent' === $kind ) {
            $hash = $this->refresh_agent_config( $force );
        } elseif ( 'dashboard' === $kind ) {
            $hash = $this->refresh_dashboard_data( $force );
        } elseif ( 'quota' === $kind ) {
            $quota = $this->get_quota_status( $force );
            $hash  = is_array( $quota ) && empty( $quota['error'] ) ? $this->quota_hash( $quota ) : null;
        } else {
            wp_send_json_error( array( 'message' => __( 'Invalid request.', 'studiometa-voice-ai' ) ), 400 );
        }

        if ( null === $hash ) {
            wp_send_json_error( array( 'message' => __( 'Could not reach StudioMeta. Check your connection and try again.', 'studiometa-voice-ai' ) ) );
        }
        wp_send_json_success( array( 'hash' => $hash ) );
    }

    /** Keyed like the quota cache, so activating a different licence busts it. */
    private function voice_cache_key() {
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        return self::VOICE_CACHE_KEY_PREFIX . md5( $license_key . '|' . $internal_token );
    }

    /**
     * Voice catalog for this licence's engine, fetched from the backend.
     *
     * Returns an empty array on any failure; callers fall back to the built-in
     * list. Fetching rather than hardcoding means adding a voice no longer
     * requires a plugin release and a WordPress.org review.
     */
    public function get_voice_catalog( $force_refresh = false, $allow_remote = true ) {
        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            return array();
        }

        $cache_key = $this->voice_cache_key();
        if ( ! $force_refresh ) {
            $cached = get_transient( $cache_key );
            if ( is_array( $cached ) ) {
                return $cached;
            }
        }

        // A page that is rendering shows the built-in list rather than wait;
        // the check that follows the page fetches the real one.
        if ( ! $allow_remote ) {
            return array();
        }

        // Called while a settings page renders. With the backend failing, the
        // built-in list is shown at once instead of after an 8 second wait.
        if ( ! $force_refresh && $this->backend_backing_off() ) {
            return array();
        }

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/voices', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $creds['license_key'],
                'internal_token' => $creds['internal_token'],
            ) ),
            'timeout' => 8,
        ) );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            $this->note_backend_failure();
            return array();
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) || empty( $data['voices'] ) || ! is_array( $data['voices'] ) ) {
            return array();
        }

        $voices = array();
        foreach ( $data['voices'] as $voice ) {
            if ( empty( $voice['id'] ) ) {
                continue;
            }
            $voices[] = array(
                'id'            => sanitize_text_field( $voice['id'] ),
                'label'         => sanitize_text_field( $voice['label'] ?? $voice['id'] ),
                'gender'        => ( isset( $voice['gender'] ) && 'm' === $voice['gender'] ) ? 'm' : 'f',
                'tone'          => sanitize_text_field( $voice['tone'] ?? '' ),
                'best_for'      => sanitize_text_field( $voice['best_for'] ?? '' ),
                'preview_rate'  => sanitize_text_field( $voice['preview_rate'] ?? '1.00' ),
                'preview_pitch' => sanitize_text_field( $voice['preview_pitch'] ?? '1.00' ),
                'sample'        => sanitize_text_field( $voice['sample'] ?? '' ),
            );
        }
        if ( empty( $voices ) ) {
            return array();
        }

        $catalog = array(
            'voices'        => $voices,
            'engine_label'  => sanitize_text_field( $data['engine']['display_name'] ?? '' ),
            'engine_badge'  => sanitize_text_field( $data['engine']['badge'] ?? '' ),
            'default_voice' => sanitize_text_field( $data['default_voice'] ?? '' ),
            'current_voice' => sanitize_text_field( $data['current_voice'] ?? '' ),
            'remapped_from' => sanitize_text_field( $data['remapped_from'] ?? '' ),
        );

        set_transient( $cache_key, $catalog, self::VOICE_CACHE_TTL );
        return $catalog;
    }

    /** The name owners know the current voice by; the id itself when the list is not at hand. */
    public function current_voice_label() {
        $catalog = $this->get_voice_catalog( false, false );
        $id      = ( $catalog['current_voice'] ?? '' ) ?: (string) get_option( 'smva_voice_id', '' ) ?: 'Aoede';
        foreach ( $catalog['voices'] ?? array() as $voice ) {
            if ( $voice['id'] === $id ) {
                return $voice['label'];
            }
        }
        return $id;
    }

    /**
     * Record a voice the backend has just accepted.
     *
     * The cached catalog carries `current_voice`, and both the General tab and
     * the guided setup prefer it over everything else. Without this a saved
     * voice showed the old one again on reload for up to VOICE_CACHE_TTL, so
     * owners believed the save had failed and picked it again.
     */
    private function remember_current_voice( $voice_id ) {
        update_option( 'smva_voice_id', $voice_id );

        $cache_key = $this->voice_cache_key();
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            $cached['current_voice'] = $voice_id;
            // The owner chose this voice, so the "your plan changed" note no
            // longer applies.
            $cached['remapped_from'] = '';
            set_transient( $cache_key, $cached, self::VOICE_CACHE_TTL );
        }
        // A new voice means the recorded invitation is in the old one.
        $this->refresh_invite_audio();
    }

    public function ajax_get_voices() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized', 'studiometa-voice-ai' ) ), 403 );
        }
        $catalog = $this->get_voice_catalog( true );
        if ( empty( $catalog['voices'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not load the voice list. Showing the built-in list instead.', 'studiometa-voice-ai' ) ) );
        }
        wp_send_json_success( $catalog );
    }

    // ── AJAX: Business type presets ─────────────────────────────────────────
    //
    // The wizard shows what a preset would change before anything is written,
    // and apply recomputes that list here rather than trusting values from the
    // browser: the owner only chooses which of these keys to apply.

    /**
     * Everything a preset compares against. The prompt, questions and booking
     * hours are read from the backend, which owns them; when it cannot be
     * reached they come back null and that item is left out, so a backend
     * blip can never make an owner's own prompt look empty.
     */
    private function business_preset_current() {
        $creds = $this->get_api_credentials();
        $agent = null;
        $r     = $this->api_post_json( '/plugin/license/agent/get', $creds, 10 );
        if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
            $agent = json_decode( wp_remote_retrieve_body( $r ), true );
        }
        $booking = null;
        $r       = $this->api_post_json( '/plugin/booking/config', $creds, 10 );
        if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
            $data    = json_decode( wp_remote_retrieve_body( $r ), true );
            $booking = is_array( $data['booking_config'] ?? null ) ? $data['booking_config'] : null;
        }

        $questions = is_array( $agent ) ? ( $agent['suggested_questions'] ?? array() ) : get_option( 'smva_suggested_questions', '[]' );
        if ( is_string( $questions ) ) {
            $questions = json_decode( $questions, true );
        }
        $buttons = json_decode( get_option( 'smva_workflow_buttons', '[]' ), true );

        return array(
            'questions'     => is_array( $questions ) ? array_map( 'strval', $questions ) : array(),
            'buttons'       => is_array( $buttons ) ? $buttons : array(),
            'record_audio'  => '1' === get_option( 'smva_record_audio', '0' ),
            'prompt'        => is_array( $agent ) ? (string) ( $agent['system_prompt'] ?? '' ) : null,
            'booking'       => $booking,
            'business_name' => get_option( 'smva_business_name', '' ),
        );
    }

    public function ajax_business_preset_preview() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $type = isset( $_POST['business_type'] ) ? sanitize_key( wp_unslash( $_POST['business_type'] ) ) : '';
        if ( ! SMVA_Business_Presets::exists( $type ) ) {
            wp_send_json_error( array( 'message' => __( 'Unknown business type.', 'studiometa-voice-ai' ) ) );
        }
        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $preset = SMVA_Business_Presets::all()[ $type ];
        wp_send_json_success( array(
            'business_type' => $type,
            'label'         => $preset['label'],
            'rules'         => $preset['rules'],
            'current_type'  => get_option( 'smva_business_type', '' ),
            'changes'       => SMVA_Business_Presets::changes( $type, $this->business_preset_current() ),
        ) );
    }

    public function ajax_business_preset_apply() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $type = isset( $_POST['business_type'] ) ? sanitize_key( wp_unslash( $_POST['business_type'] ) ) : '';
        if ( ! SMVA_Business_Presets::exists( $type ) ) {
            wp_send_json_error( array( 'message' => __( 'Unknown business type.', 'studiometa-voice-ai' ) ) );
        }
        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $picked  = isset( $_POST['items'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['items'] ) ) : array();
        $current = $this->business_preset_current();
        $preset  = SMVA_Business_Presets::all()[ $type ];
        $apply   = array();
        foreach ( SMVA_Business_Presets::changes( $type, $current ) as $change ) {
            if ( in_array( $change['key'], $picked, true ) ) {
                $apply[ $change['key'] ] = true;
            }
        }

        // One request for everything the backend holds, so the type and the
        // prompt written for it land together or not at all.
        $sync = array_merge( $creds, array( 'business_type' => $type ) );
        if ( isset( $apply['record_audio'] ) ) {
            $sync['record_audio'] = false;
        }
        if ( isset( $apply['questions'] ) ) {
            $sync['suggested_questions'] = $preset['questions'];
        }
        if ( isset( $apply['prompt'] ) ) {
            $sync['system_prompt'] = SMVA_Business_Presets::prompt( $type, $current['business_name'] );
        }
        $res  = $this->api_post_json( '/plugin/license/agent/settings', $sync, 15 );
        $code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
        $body = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );
        if ( 200 !== $code || empty( $body['updated'] ) ) {
            wp_send_json_error( array(
                'message' => 'invalid_business_type' === ( $body['code'] ?? '' )
                    ? __( 'Nothing was changed: the StudioMeta server does not offer this business type yet.', 'studiometa-voice-ai' )
                    : __( 'Nothing was changed: the StudioMeta server could not be reached. Please try again.', 'studiometa-voice-ai' ),
            ) );
        }

        // Local copies only after the backend took the update, so the two
        // never disagree about which rules are in force.
        update_option( 'smva_business_type', $type );
        if ( isset( $apply['record_audio'] ) ) {
            update_option( 'smva_record_audio', '0' );
        }
        if ( isset( $apply['questions'] ) ) {
            update_option( 'smva_suggested_questions', wp_json_encode( $preset['questions'] ) );
        }
        if ( isset( $apply['buttons'] ) ) {
            update_option( 'smva_workflow_buttons', wp_json_encode( SMVA_Business_Presets::normalize_buttons( $preset['buttons'] ) ) );
        }

        $warning = '';
        if ( isset( $apply['booking'] ) ) {
            $warning = $this->apply_preset_booking( $preset['booking'] );
            if ( '' !== $warning ) {
                unset( $apply['booking'] );
            }
        }

        $this->add_event_log( 'business_preset_applied', sprintf(
            'Business type set to %s. Applied: %s.',
            $type,
            $apply ? implode( ', ', array_keys( $apply ) ) : 'nothing else'
        ) );
        wp_send_json_success( array(
            'applied'        => array_keys( $apply ),
            'warning'        => $warning,
            // The guided setup trains right after this, in the same page, and
            // needs the new type's starter rather than the one localized at load.
            'starter_prompt' => SMVA_Business_Presets::prompt( $type, $current['business_name'] ),
        ) );
    }

    /**
     * Where the owner is in the guided setup, so closing the tab halfway
     * reopens it on the same step. Every step saves its own settings through
     * the endpoints the tabs already use; this only remembers position.
     */
    public function ajax_onboarding_progress() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        if ( ! empty( $_POST['done'] ) ) {
            update_option( 'smva_onboarding_done', '1' );
            delete_option( 'smva_onboarding_step' );
        } elseif ( ! empty( $_POST['dismissed'] ) ) {
            // "Not now": stop opening by itself, keep the step for the button.
            update_option( 'smva_onboarding_dismissed', '1' );
        } else {
            $step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
            update_option( 'smva_onboarding_step', (string) min( $step, 6 ) );
        }
        wp_send_json_success();
    }

    // ── AJAX: Save Agent Settings ───────────────────────────────────────────

    public function ajax_save_agent() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );

        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => __( 'License not active.', 'studiometa-voice-ai' ) ) );
        }

        // Build payload — only include fields that were actually submitted
        $payload = array(
            'license_key'    => $license_key,
            'internal_token' => $internal_token,
        );

        $text_fields = array(
            'agent_name'     => 'agent_name',
            'first_message'  => 'first_message',
            'language'       => 'language',
            'voice_id'       => 'voice_id',
            'response_style' => 'response_style',
            'agent_timezone' => 'agent_timezone',
            'webhook_url'    => 'webhook_url',
        );
        foreach ( $text_fields as $post_key => $api_key ) {
            if ( isset( $_POST[ $post_key ] ) ) {
                $payload[ $api_key ] = sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) );
            }
        }

        // Textarea fields
        $sp = $this->decode_b64_field( 'system_prompt' );
        if ( $sp !== null ) {
            $payload['system_prompt'] = sanitize_textarea_field( $sp );
        }
        $kb = $this->decode_b64_field( 'knowledge_base' );
        if ( $kb !== null ) {
            $payload['knowledge_base'] = sanitize_textarea_field( $kb );
        }

        // Only send agent_tools if explicitly provided (Automation tab only)
        // Extra languages
        if ( isset( $_POST['extra_langs'] ) ) {
            // JSON blob: decoded, then keys, values and nested structure are all
            // sanitized by sanitize_json_recursive() before use.
            $el = $this->sanitize_json_recursive(
                json_decode( sanitize_textarea_field( wp_unslash( $_POST['extra_langs'] ) ), true )
            );
            if ( is_array( $el ) ) {
                $payload['extra_langs'] = array_values( array_map( 'sanitize_text_field', $el ) );
            }
        }

        if ( isset( $_POST['agent_tools'] ) ) {
            // JSON blob: decoded, then keys, values and nested structure are all
            // sanitized by sanitize_json_recursive() before being forwarded.
            $tools_raw = $this->sanitize_json_recursive(
                json_decode( sanitize_textarea_field( wp_unslash( $_POST['agent_tools'] ) ), true )
            );
            if ( is_array( $tools_raw ) ) {
                $payload['agent_tools'] = array_values( array_filter( $tools_raw, 'is_array' ) );
            }
        }

        // Only send suggested_questions if explicitly provided (Agent tab only)
        if ( isset( $_POST['smva_suggested_questions'] ) ) {
            // Multi-line text input — split by newline, trimmed, and filtered below.
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $raw = wp_unslash( $_POST['smva_suggested_questions'] );
            $payload['suggested_questions'] = array_values( array_filter( array_map( 'sanitize_text_field', explode( "\n", $raw ) ) ) );
        }

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/agent/settings', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( $payload ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );

        if ( $status === 200 && ! empty( $data['updated'] ) ) {
            // Mirrored because Appointments and the admin clock read the local
            // copy; before, it only caught up on the next General tab load.
            if ( ! empty( $payload['agent_timezone'] ) ) {
                update_option( 'smva_agent_timezone', $payload['agent_timezone'] );
            }
            if ( ! empty( $payload['voice_id'] ) ) {
                $this->remember_current_voice( $payload['voice_id'] );
            }
            // The chat greeting sits beside the voice greeting but stays on
            // this site: the backend never needs it.
            if ( isset( $_POST['smva_greeting'] ) ) {
                $greeting = sanitize_text_field( wp_unslash( $_POST['smva_greeting'] ) );
                if ( get_option( 'smva_greeting' ) !== $greeting ) {
                    update_option( 'smva_greeting', $greeting );
                    // The invitation may say these words.
                    $this->refresh_invite_audio();
                }
            }
            if ( isset( $_POST['smva_suggested_questions'] ) ) {
                // Multi-line input — each line sanitized via array_map( 'sanitize_text_field', ... ) below.
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                $raw   = wp_unslash( $_POST['smva_suggested_questions'] );
                $lines = array_filter( array_map( 'sanitize_text_field', explode( "\n", $raw ) ) );
                update_option( 'smva_suggested_questions', wp_json_encode( array_values( $lines ) ) );
            }
            wp_send_json_success( array( 'message' => __( '✓ Agent settings saved!', 'studiometa-voice-ai' ) ) );
        } else {
            wp_send_json_error( array( 'message' => $data['error'] ?? 'Failed to save.' ) );
        }
    }

    /**
     * Read a sitemap index URL and return every URL found in its sub-sitemaps,
     * mapped to a best-guess content type ('post', 'page', 'category', ...).
     * Two naming conventions cover every major source: Yoast SEO, Rank Math,
     * and AIOSEO all use "{type}-sitemap.xml"; WordPress core's own generator
     * uses "wp-sitemap-{group}-{type}-{n}.xml". Returns [] on any failure —
     * callers try the next candidate index URL rather than erroring here.
     */
    private function discover_sitemap_urls( $index_url ) {
        $urls  = array();
        $index = wp_remote_get( $index_url, array( 'timeout' => 15, 'redirection' => 3 ) );
        if ( is_wp_error( $index ) || 200 !== wp_remote_retrieve_response_code( $index ) ) {
            return $urls;
        }
        $index_xml = simplexml_load_string( wp_remote_retrieve_body( $index ) );
        if ( ! $index_xml || ! isset( $index_xml->sitemap ) ) {
            return $urls;
        }
        foreach ( $index_xml->sitemap as $sitemap ) {
            $loc = (string) $sitemap->loc;
            if ( preg_match( '/\/([a-z0-9_]+)-sitemap(?:-\d+)?\.xml(?:\?|$)/i', $loc, $m ) ) {
                $type = strtolower( $m[1] );
            } elseif ( preg_match( '/\/wp-sitemap-[a-z]+-([a-z0-9_]+)-\d+\.xml(?:\?|$)/i', $loc, $m ) ) {
                $type = strtolower( $m[1] );
            } else {
                continue; // not a recognizable post-type/taxonomy sub-sitemap
            }
            $sub = wp_remote_get( $loc, array( 'timeout' => 15, 'redirection' => 3 ) );
            if ( is_wp_error( $sub ) ) {
                continue;
            }
            $sub_xml = simplexml_load_string( wp_remote_retrieve_body( $sub ) );
            if ( ! $sub_xml ) {
                continue;
            }
            foreach ( $sub_xml->url as $entry ) {
                $urls[ (string) $entry->loc ] = $type;
            }
            if ( count( $urls ) > self::KB_PICKER_MAX_LISTED ) {
                break;
            }
        }
        return $urls;
    }

    // ── AJAX: Discover pages at a URL ────────────────────────────────────────

    /**
     * Find real page URLs at a given site by reading its WordPress XML
     * sitemap (falling back to scraping same-host links off the homepage),
     * so the admin can pick specific live pages instead of crawling blind.
     */
    public function ajax_discover_urls() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $site_url = sanitize_text_field( $this->decode_b64_field( 'site_url' ) ?? get_site_url() );
        if ( '' === $site_url ) {
            wp_send_json_error( array( 'message' => __( 'Enter a website URL first.', 'studiometa-voice-ai' ) ) );
        }
        if ( ! preg_match( '/^https?:\/\//i', $site_url ) ) {
            $site_url = 'https://' . $site_url;
        }
        $site_url = esc_url_raw( untrailingslashit( $site_url ) );
        $host     = wp_parse_url( $site_url, PHP_URL_HOST );
        if ( ! $host ) {
            wp_send_json_error( array( 'message' => __( 'That does not look like a valid URL.', 'studiometa-voice-ai' ) ) );
        }

        // Try, in order, every sitemap index URL a WordPress site is likely to
        // serve: core's own ("wp-sitemap.xml", which Yoast/Rank Math redirect
        // to their own index from when active), then the two index paths
        // Yoast/Rank Math and AIOSEO use directly in case that redirect isn't
        // there (e.g. the plugin disabled core's sitemap outright instead of
        // redirecting it). First one that yields any URLs wins.
        $urls = array();
        foreach ( array( '/wp-sitemap.xml', '/sitemap_index.xml', '/sitemap.xml' ) as $index_path ) {
            $urls = $this->discover_sitemap_urls( $site_url . $index_path );
            if ( ! empty( $urls ) ) {
                break;
            }
        }

        // No sitemap (or empty) — fall back to scraping same-host links off the homepage.
        // Type is unknown here, so these are left unmarked (treated as 'page' —
        // opted in by default — since there's no signal to say otherwise).
        if ( empty( $urls ) ) {
            $home = wp_remote_get( $site_url . '/', array( 'timeout' => 15, 'redirection' => 3 ) );
            if ( is_wp_error( $home ) ) {
                wp_send_json_error( array( 'message' => __( 'Could not reach that website.', 'studiometa-voice-ai' ) ) );
            }
            $html = wp_remote_retrieve_body( $home );
            if ( preg_match_all( '/href=["\']([^"\'#]+)["\']/i', $html, $matches ) ) {
                foreach ( $matches[1] as $href ) {
                    $abs = $this->resolve_url( $href, $site_url );
                    if ( $abs && wp_parse_url( $abs, PHP_URL_HOST ) === $host ) {
                        $urls[ $abs ] = 'page';
                    }
                }
            }
        }

        $more = count( $urls ) > self::KB_PICKER_MAX_LISTED;
        $urls = array_slice( $urls, 0, self::KB_PICKER_MAX_LISTED, true );
        if ( empty( $urls ) ) {
            wp_send_json_error( array( 'message' => __( 'No pages found at that URL.', 'studiometa-voice-ai' ) ) );
        }

        $items = array();
        foreach ( $urls as $u => $type ) {
            $path    = wp_parse_url( $u, PHP_URL_PATH );
            $items[] = array(
                'url'   => esc_url_raw( $u ),
                'title' => $path && '/' !== $path ? trim( $path, '/' ) : '(home)',
                'type'  => sanitize_key( $type ),
            );
        }

        wp_send_json_success( array( 'items' => $items, 'more' => $more ) );
    }

    /** Resolve a possibly-relative href against a base URL. */
    private function resolve_url( $href, $base ) {
        if ( preg_match( '/^https?:\/\//i', $href ) ) {
            return $href;
        }
        if ( 0 === strpos( $href, '//' ) ) {
            return ( wp_parse_url( $base, PHP_URL_SCHEME ) ?: 'https' ) . ':' . $href;
        }
        $base_parts = wp_parse_url( $base );
        if ( empty( $base_parts['host'] ) ) {
            return null;
        }
        $scheme = $base_parts['scheme'] ?? 'https';
        $host   = $base_parts['host'];
        if ( 0 === strpos( $href, '/' ) ) {
            return $scheme . '://' . $host . $href;
        }
        $base_path = isset( $base_parts['path'] ) ? preg_replace( '#/[^/]*$#', '/', $base_parts['path'] ) : '/';
        return $scheme . '://' . $host . $base_path . $href;
    }

    // ── AJAX: Train on pages ─────────────────────────────────────────────────
    // assets/train.js sends the chosen pages a few at a time, then asks for the
    // result, then puts it into use once the owner has accepted it.

    /**
     * Cloudflare replaces every email address on a page with "[email protected]"
     * and a coded copy that its script turns back in the browser. Read from
     * here that script never runs, so an agent trained on such a site said the
     * business had no email. Also writes out the address behind a link that
     * shows only words or an icon.
     */
    private function reveal_emails( $html ) {
        $decode = static function ( $hex ) {
            $bytes = strlen( $hex ) % 2 ? '' : (string) hex2bin( $hex );
            $email = '' === $bytes ? '' : substr( $bytes, 1 ) ^ str_repeat( $bytes[0], strlen( $bytes ) - 1 );
            return is_email( $email ) ? $email : '';
        };
        $html = preg_replace_callback( '/<(a|span)\b[^>]*\bdata-cfemail="([0-9a-f]+)"[^>]*>.*?<\/\1>/is', static function ( $m ) use ( $decode ) {
            return $decode( $m[2] ) ?: $m[0];
        }, (string) $html );
        return preg_replace_callback( '/<a\b[^>]*\bhref=["\'](?:mailto:([^"\'?]+)|[^"\']*\/cdn-cgi\/l\/email-protection#([0-9a-f]+))[^>]*>(.*?)<\/a>/is', static function ( $m ) use ( $decode ) {
            $email = '' !== $m[2] ? $decode( $m[2] ) : rawurldecode( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            return is_email( $email ) && false === stripos( $m[3], $email ) ? $m[3] . ' ' . $email . ' ' : $m[3];
        }, (string) $html );
    }

    /**
     * The words on a page, one block per line, so the backend can tell a menu
     * or footer that repeats on every page from the page's own text.
     */
    private function page_text( $html ) {
        $html = preg_replace( '/<!--.*?-->|<(script|style|noscript|svg|template)\b[^>]*>.*?<\/\1>/is', ' ', $html );
        $html = $this->reveal_emails( $html );
        $html = preg_replace( '/\s+/u', ' ', wp_check_invalid_utf8( (string) $html, true ) );
        $html = preg_replace( '/<br\s*\/?>|<\/(p|div|section|article|header|footer|nav|aside|main|li|ul|ol|tr|td|th|table|h[1-6]|blockquote|figcaption|dd|dt)\s*>/i', "\n", (string) $html );
        $text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $text = array_filter( array_map( 'trim', explode( "\n", (string) preg_replace( '/[^\S\n]+/u', ' ', $text ) ) ), 'strlen' );
        return mb_substr( implode( "\n", $text ), 0, self::TRAIN_MAX_CHARS_PER_PAGE );
    }

    /** POST one training step to the backend; ends the request with a message when it fails. */
    private function train_step( $step, $fields, $timeout ) {
        $response = $this->api_post_json( '/plugin/knowledge/' . $step, array_merge( $this->get_api_credentials(), $fields ), $timeout );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not reach StudioMeta. Try again in a minute.', 'studiometa-voice-ai' ) ) );
        }
        $status = (int) wp_remote_retrieve_response_code( $response );
        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( 200 !== $status || ! is_array( $data ) ) {
            wp_send_json_error( array(
                'message' => is_array( $data ) && ! empty( $data['error'] )
                    ? sanitize_text_field( $data['error'] )
                    : __( 'StudioMeta could not do that right now. Try again in a minute.', 'studiometa-voice-ai' ),
                // A refusal will be the same for every page that follows.
                'stop'    => $status >= 400 && $status < 500,
            ) );
        }
        return $data;
    }

    private function train_run_id() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        return isset( $_POST['run_id'] ) ? sanitize_text_field( wp_unslash( $_POST['run_id'] ) ) : '';
    }

    public function ajax_train_pages() {
        $run_id = $this->train_run_id();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in train_run_id().
        $urls = json_decode( isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '[]', true );
        $urls = array_values( array_filter( array_map( 'esc_url_raw', array_filter( (array) $urls, 'is_string' ) ), static function ( $u ) {
            return (bool) preg_match( '/^https?:\/\//i', $u );
        } ) );
        $urls = array_slice( $urls, 0, 10 );

        $started = microtime( true );
        $pages   = array();
        $failed  = array();
        $left    = array();
        foreach ( $urls as $i => $url ) {
            // Web hosts often end a request at 60 seconds. What was not reached
            // goes back to be asked for again.
            if ( $i > 0 && microtime( true ) - $started > 20 ) {
                $left = array_slice( $urls, $i );
                break;
            }
            $response = wp_remote_get( $url, array( 'timeout' => 15, 'redirection' => 3, 'limit_response_size' => 4 * MB_IN_BYTES ) );
            if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
                $failed[] = $url;
                continue;
            }
            $html = wp_remote_retrieve_body( $response );
            $text = $this->page_text( $html );
            if ( '' === $text ) {
                $failed[] = $url;
                continue;
            }
            $title = '';
            if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
                $title = sanitize_text_field( html_entity_decode( trim( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            }
            $pages[] = array( 'url' => $url, 'title' => $title, 'text' => $text );
        }

        if ( $pages ) {
            $this->train_step( 'pages', array( 'run_id' => $run_id, 'pages' => $pages ), 15 );
        }
        wp_send_json_success( array( 'stored' => count( $pages ), 'failed' => $failed, 'left' => $left ) );
    }

    public function ajax_train_build() {
        $run_id = $this->train_run_id();
        @ini_set( 'max_execution_time', '100' ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- the answer can take longer than PHP's default 30 seconds; a no-op where the host forbids it.
        wp_send_json_success( $this->train_step( 'build', array(
            'run_id'        => $run_id,
            'system_prompt' => sanitize_textarea_field( $this->decode_b64_field( 'system_prompt' ) ?? '' ),
        ), 90 ) );
    }

    public function ajax_train_activate() {
        $run_id = $this->train_run_id();
        wp_send_json_success( $this->train_step( 'activate', array( 'run_id' => $run_id ), 20 ) );
    }

    public function ajax_train_status() {
        $this->train_run_id();
        $data = $this->train_step( 'status', array(), 10 );
        $time = strtotime( (string) ( $data['trained_at'] ?? '' ) );
        wp_send_json_success( array(
            'pages' => (int) ( $data['pages'] ?? 0 ),
            'date'  => $time ? wp_date( get_option( 'date_format' ), $time ) : '',
        ) );
    }

    public function ajax_train_clear() {
        $this->train_run_id();
        wp_send_json_success( $this->train_step( 'clear', array(), 15 ) );
    }

    // ── AJAX: Optimize Agent ────────────────────────────────────────────────

    public function ajax_optimize_agent() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        // The optimize call is LLM-backed and can occasionally take longer than PHP's
        // default 30s execution limit — raise it so a slow-but-successful backend
        // response isn't killed mid-request (some hosts disable ini_set or cap this
        // hard regardless, in which case this silently no-ops).
        @ini_set( 'max_execution_time', '100' ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- see the comment above; a no-op where the host forbids it.
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/optimize-agent', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'system_prompt'  => sanitize_textarea_field( $this->decode_b64_field( 'system_prompt' ) ?? '' ),
                'knowledge_base' => sanitize_textarea_field( $this->decode_b64_field( 'knowledge_base' ) ?? '' ),
            ) ),
            'timeout' => 90,
        ) );

        if ( is_wp_error( $response ) ) {
            $is_timeout = false !== strpos( strtolower( $response->get_error_message() ), 'timed out' );
            wp_send_json_error( array(
                'message' => $is_timeout
                    ? 'The AI took too long to respond. This can happen with a large knowledge base — please try again.'
                    : 'Connection error: ' . $response->get_error_message(),
            ) );
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );

        if ( $status === 200 && ( ! empty( $data['system_prompt'] ) || ! empty( $data['knowledge_base'] ) ) ) {
            wp_send_json_success( $data );
        } else {
            wp_send_json_error( array( 'message' => $data['error'] ?? 'Failed to optimize.' ) );
        }
    }

    // ── Spoken invitation ───────────────────────────────────────────────────

    /** The words the widget says with its offer: the owner's own, else the greeting. */
    public function invite_text() {
        $text = trim( (string) get_option( 'smva_invite_text', '' ) );
        if ( '' === $text ) {
            $text = trim( (string) get_option( 'smva_greeting', '' ) );
        }
        return mb_substr( $text, 0, 300 );
    }

    /**
     * The URL of the recorded invitation, or '' when it is off or not recorded.
     * Only a recording of the current words in the current voice counts, so a
     * changed greeting never plays the old one.
     */
    public function invite_audio_url() {
        if ( '1' !== get_option( 'smva_spoken_invite', '0' ) ) {
            return '';
        }
        $saved = get_option( 'smva_invite_audio', array() );
        if ( ! is_array( $saved ) || empty( $saved['url'] ) || empty( $saved['file'] ) || ! file_exists( $saved['file'] ) ) {
            return '';
        }
        return $saved['hash'] === $this->invite_hash() ? $saved['url'] : '';
    }

    private function invite_hash() {
        return md5( $this->invite_text() . '|' . (string) get_option( 'smva_voice_id', '' ) );
    }

    /**
     * Record the invitation, once. It is made with the same speech endpoint as
     * the voice preview and kept in uploads, so every visitor who hears it is
     * served a file from this site: playing it costs nothing, and it is only
     * made again when the words or the voice change.
     *
     * Returns '' on success (or when there is nothing to do), else a message
     * for the owner.
     */
    public function refresh_invite_audio() {
        if ( '1' !== get_option( 'smva_spoken_invite', '0' ) ) {
            return '';
        }
        $text = $this->invite_text();
        if ( '' === $text ) {
            return __( 'Write an invitation, or a greeting, for the widget to say.', 'studiometa-voice-ai' );
        }
        // Recordings from before 1.20.0 are in the text-to-speech voice, which
        // sounds higher than a call. They play on until one replaces them here.
        $current = $this->invite_audio_url();
        $saved   = get_option( 'smva_invite_audio', array() );
        if ( '' !== $current && ! empty( $saved['call_voice'] ) ) {
            return '';
        }

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) || empty( $internal_token ) ) {
            return __( 'License not configured.', 'studiometa-voice-ai' );
        }
        $body  = array(
            'license_key'    => $license_key,
            'internal_token' => $internal_token,
            'text'           => $text,
        );
        $voice = (string) get_option( 'smva_voice_id', '' );
        if ( '' !== $voice ) {
            $body['voice_id'] = $voice;
        }
        $response = wp_remote_post( SMVA_API_V1 . '/plugin/tts/preview', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( $body ),
            'timeout' => 30,
        ) );
        $wav = is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response )
            || strlen( $wav ) < 12 || 'RIFF' !== substr( $wav, 0, 4 ) || 'WAVE' !== substr( $wav, 8, 4 ) ) {
            return '' !== $current ? '' : __( 'The invitation could not be recorded just now. Save again in a minute.', 'studiometa-voice-ai' );
        }

        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) ) {
            return __( 'The uploads folder is not writable, so the invitation could not be stored.', 'studiometa-voice-ai' );
        }
        $dir  = trailingslashit( $uploads['basedir'] ) . 'smva';
        $hash = $this->invite_hash();
        $name = 'invite-' . substr( $hash, 0, 12 ) . '-call.wav';
        global $wp_filesystem;
        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        if ( ! wp_mkdir_p( $dir ) || empty( $wp_filesystem ) || ! $wp_filesystem->put_contents( $dir . '/' . $name, $wav, FS_CHMOD_FILE ) ) {
            return __( 'The uploads folder is not writable, so the invitation could not be stored.', 'studiometa-voice-ai' );
        }

        $old = get_option( 'smva_invite_audio', array() );
        if ( is_array( $old ) && ! empty( $old['file'] ) && $old['file'] !== $dir . '/' . $name ) {
            wp_delete_file( $old['file'] );
        }
        update_option( 'smva_invite_audio', array(
            'hash'       => $hash,
            'file'       => $dir . '/' . $name,
            'url'        => trailingslashit( $uploads['baseurl'] ) . 'smva/' . $name,
            'call_voice' => true,
        ), false );
        return '';
    }

    // ── AJAX: TTS Preview ───────────────────────────────────────────────────

    /** The path of a voice's recorded sample on the StudioMeta server, or ''. */
    private function voice_sample_path( $voice_id ) {
        foreach ( $this->get_voice_catalog( false, false )['voices'] ?? array() as $voice ) {
            if ( $voice['id'] === $voice_id ) {
                $path = $voice['sample'] ?? '';
                return preg_match( '#^/voice-samples/[A-Za-z0-9/-]+\.mp3$#', $path ) ? $path : '';
            }
        }
        return '';
    }

    /**
     * Send a voice's recorded sample and stop; returns when there is none.
     * Passed through this site because its Content-Security-Policy may refuse
     * sound from anywhere else.
     */
    private function send_voice_sample( $voice_id ) {
        $path = $this->voice_sample_path( $voice_id );
        if ( '' === $path ) {
            return;
        }
        $response = wp_remote_get( SMVA_API_URL . $path, array( 'timeout' => 10 ) );
        $mp3      = wp_remote_retrieve_body( $response );
        if ( 200 !== wp_remote_retrieve_response_code( $response ) || '' === $mp3
            || 0 !== strpos( (string) wp_remote_retrieve_header( $response, 'content-type' ), 'audio/' ) ) {
            return;
        }
        while ( ob_get_level() ) {
            ob_end_clean();
        }
        status_header( 200 );
        header( 'Content-Type: audio/mpeg' );
        header( 'Content-Length: ' . strlen( $mp3 ) );
        header_remove( 'Expires' );
        header_remove( 'Pragma' );
        header( 'Cache-Control: private, max-age=86400' );
        echo $mp3; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary audio, sent as audio/mpeg.
        exit;
    }

    public function ajax_tts_preview() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        // $_REQUEST, not $_POST: the preview is now loaded as an <audio> src,
        // which is a GET. A blob: URL — what this used to hand the player —
        // is not 'self', so any site whose Content-Security-Policy omits
        // media-src has preview playback blocked outright. POST still works
        // for anything already calling it that way.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_ajax_referer above
        $text           = sanitize_text_field( wp_unslash( $_REQUEST['text']     ?? '' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_ajax_referer above
        $voice_id       = sanitize_text_field( wp_unslash( $_REQUEST['voice_id'] ?? 'Aoede' ) );

        // Only listening to a voice: play its recording. The words are spoken
        // live below when there is none, or when it cannot be fetched.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_ajax_referer above
        if ( ! empty( $_REQUEST['sample'] ) ) {
            $this->send_voice_sample( $voice_id );
        }

        if ( empty( $license_key ) || empty( $internal_token ) || empty( $text ) ) {
            wp_send_json_error( array( 'message' => __( 'Missing parameters.', 'studiometa-voice-ai' ) ) );
        }

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/tts/preview', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'text'           => $text,
                'voice_id'       => $voice_id,
            ) ),
            'timeout' => 20,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => $response->get_error_message() ) );
        }

        $body = wp_remote_retrieve_body( $response );
        $code = wp_remote_retrieve_response_code( $response );

        if ( $code === 429 ) {
            wp_send_json_error( array( 'message' => __( 'Too many preview requests. Please wait a moment.', 'studiometa-voice-ai' ) ) );
        }
        if ( $code !== 200 ) {
            wp_send_json_error( array( 'message' => __( 'TTS API error.', 'studiometa-voice-ai' ), 'code' => $code ) );
        }

        // Stream verified WAV audio back to browser. Do not escape binary audio bytes.
        if ( strlen( $body ) < 12 || 'RIFF' !== substr( $body, 0, 4 ) || 'WAVE' !== substr( $body, 8, 4 ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid TTS audio returned by API.', 'studiometa-voice-ai' ) ) );
        }

        while ( ob_get_level() ) {
            ob_end_clean();
        }

        status_header( 200 );
        header( 'Content-Type: audio/wav' );
        header( 'Content-Length: ' . strlen( $body ) );
        header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
        header( 'Pragma: no-cache' );
        header( 'X-Content-Type-Options: nosniff' );

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary WAV audio must be streamed unchanged.
        echo $body;
        exit;
    }

    // ── AJAX: Get Agent Tools (used before save to preserve tools) ──────────

    public function ajax_get_agent_tools() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );

        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_success( array( 'agent_tools' => array() ) );
        }

        $r = wp_remote_post( SMVA_API_V1 . '/plugin/license/agent/get', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
            ) ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $r ) ) {
            wp_send_json_success( array( 'agent_tools' => array() ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $r ), true );
        $tools = $data['agent_tools'] ?? array();
        if ( ! is_array( $tools ) ) $tools = array();

        wp_send_json_success( array( 'agent_tools' => $tools ) );
    }

    // ── Knowledge Base File Upload ──────────────────────────────────────────

    public function ajax_upload_knowledge_file() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        if ( empty( $_FILES['file'] ) ) {
            wp_send_json_error( array( 'message' => __( 'No file uploaded.', 'studiometa-voice-ai' ) ) );
            return;
        }

        $uploaded = $_FILES['file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated and sanitized below
        if ( ! isset( $uploaded['name'], $uploaded['type'], $uploaded['tmp_name'], $uploaded['error'], $uploaded['size'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Incomplete file upload data.', 'studiometa-voice-ai' ) ) );
            return;
        }
        $file = array(
            'name'     => sanitize_file_name( wp_unslash( $uploaded['name'] ) ),
            'type'     => sanitize_mime_type( wp_unslash( $uploaded['type'] ) ),
            'tmp_name' => sanitize_text_field( wp_unslash( $uploaded['tmp_name'] ) ),
            'error'    => (int) $uploaded['error'],
            'size'     => (int) $uploaded['size'],
        );
        $ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        $allowed  = array( 'pdf', 'docx', 'csv', 'txt' );

        if ( ! in_array( $ext, $allowed, true ) ) {
            wp_send_json_error( array( 'message' => __( 'File type not allowed. Use PDF, DOCX, CSV, or TXT.', 'studiometa-voice-ai' ) ) );
            return;
        }

        if ( $file['size'] > 10 * 1024 * 1024 ) {
            wp_send_json_error( array( 'message' => __( 'File too large. Maximum size is 10MB.', 'studiometa-voice-ai' ) ) );
            return;
        }

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );

        if ( empty( $license_key ) ) {
            wp_send_json_error( array( 'message' => __( 'No active license found.', 'studiometa-voice-ai' ) ) );
            return;
        }

        // Read file contents and encode as base64
        $file_data = base64_encode( file_get_contents( $file['tmp_name'] ) );

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/knowledge/upload', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'filename'       => sanitize_file_name( $file['name'] ),
                'filetype'       => $ext,
                'filedata'       => $file_data,
            ) ),
            'timeout' => 60,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error. Please try again.', 'studiometa-voice-ai' ) ) );
            return;
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );

        if ( $status === 200 && ! empty( $data['success'] ) ) {
            wp_send_json_success( array(
                'message'      => $data['message'] ?? __( 'File processed successfully.', 'studiometa-voice-ai' ),
                'chars_added'  => $data['chars_added'] ?? 0,
            ) );
        } else {
            wp_send_json_error( array( 'message' => $data['error'] ?? 'Failed to process file.' ) );
        }
    }
}
