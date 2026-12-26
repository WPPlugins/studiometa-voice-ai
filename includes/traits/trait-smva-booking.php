<?php
/**
 * Appointments: working hours, the calendar connection, documents to email, results, and the week view.
 *
 * Part of SMVA_Plugin, which uses this trait. Split out of class-smva.php
 * so each area can be read and changed on its own; the methods are the
 * same ones, and still share the class's properties, constants and helpers.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait SMVA_Booking {

    /** User IDs the owner chose, besides administrators, to see the week view. */
    private function schedule_viewer_ids() {
        $ids = get_option( 'smva_schedule_viewers', array() );
        return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : array();
    }

    /** Administrators, and the people listed under Appointments → Who can see the schedule. */
    private function can_view_schedule() {
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        $uid = get_current_user_id();
        return $uid > 0 && in_array( $uid, $this->schedule_viewer_ids(), true );
    }

    private function require_schedule_viewer() {
        if ( ! $this->can_view_schedule() ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized', 'studiometa-voice-ai' ) ), 403 );
        }
    }

    // ── Availability week view outside the Appointments tab ──────────────────

    /** The week view's script, styles and data, shared by every place it appears. */
    private function enqueue_schedule_assets() {
        wp_enqueue_style( 'smva-schedule', $this->asset_url( 'schedule.css' ), array(), SMVA_VERSION );
        wp_enqueue_script( 'smva-schedule', $this->asset_url( 'schedule.js' ), array(), SMVA_VERSION, true );
        $config = json_decode( (string) get_option( 'smva_booking_config', '' ), true );
        wp_localize_script( 'smva-schedule', 'smvaSchedule', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'smva_nonce' ),
            // The saved hours, for shading closed time. The slots themselves
            // always come fresh from the backend.
            'config'  => is_array( $config ) ? $config : new stdClass(),
            'i18n'    => array(
                'loading'         => __( 'Loading...', 'studiometa-voice-ai' ),
                'previewError'    => __( 'Could not load availability.', 'studiometa-voice-ai' ),
                'previewSlotOne'  => __( 'open slot', 'studiometa-voice-ai' ),
                'previewSlotMany' => __( 'open slots', 'studiometa-voice-ai' ),
                'previewClosed'   => __( 'Closed', 'studiometa-voice-ai' ),
                'previewOpen'     => __( 'open', 'studiometa-voice-ai' ),
                'previewFull'     => __( 'Fully booked', 'studiometa-voice-ai' ),
                'previewOpenSlot' => __( 'Open', 'studiometa-voice-ai' ),
                'previewBooked'   => __( 'Booked', 'studiometa-voice-ai' ),
                'previewAllStaff' => __( 'All staff', 'studiometa-voice-ai' ),
                'previewSomeFree' => __( 'Some staff free', 'studiometa-voice-ai' ),
                'previewDayOff'   => __( 'Day off', 'studiometa-voice-ai' ),
                'apptWith'        => __( 'with', 'studiometa-voice-ai' ),
            ),
        ) );
    }

    private function schedule_markup( $embedded ) {
        $html  = '<div class="smva-schedule' . ( $embedded ? ' smva-schedule-embed' : '' ) . '" data-smva-schedule="1">';
        $html .= '<div class="smva-schedule-top"><div>';
        if ( $embedded ) {
            $html .= '<span class="smva-schedule-title">' . esc_html__( 'Availability this week', 'studiometa-voice-ai' ) . '</span>';
        }
        $html .= '<span class="smva-schedule-summary"></span></div>';
        $html .= '<button type="button" class="smva-schedule-refresh">' . esc_html__( 'Refresh', 'studiometa-voice-ai' ) . '</button></div>';
        $html .= '<div class="smva-schedule-body"></div>';
        if ( $embedded ) {
            $html .= '<p class="smva-schedule-note">' . esc_html__( 'Only administrators and the people chosen under Appointments see this. Everyone else sees nothing here.', 'studiometa-voice-ai' ) . '</p>';
        }
        return $html . '</div>';
    }

    /**
     * [smva_schedule] — the week view on any page, for administrators and the
     * people chosen under Appointments → Who can see the schedule. Anyone else
     * gets an empty string, and the AJAX behind it refuses them too, so the
     * shortcode can sit on a public page without showing anyone's bookings.
     */
    public function render_schedule_shortcode() {
        if ( ! $this->can_view_schedule() ) {
            return '';
        }
        $this->enqueue_schedule_assets();
        return $this->schedule_markup( true );
    }

    public function register_schedule_dashboard_widget() {
        if ( ! $this->can_view_schedule() || '1' !== get_option( 'smva_booking_enabled', '0' ) ) {
            return;
        }
        wp_add_dashboard_widget(
            'smva_schedule_dashboard',
            esc_html__( 'StudioMeta — availability this week', 'studiometa-voice-ai' ),
            function () {
                echo $this->schedule_markup( false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in schedule_markup().
            }
        );
    }

    /**
     * Changes only the length and the gap. The hours, closures and whether
     * booking is on are sent back exactly as the backend gave them.
     *
     * @return string '' on success, otherwise what to tell the owner.
     */
    private function apply_preset_booking( $want ) {
        $failed = __( 'Everything else was saved, but the appointment length could not be updated. Change it under Appointments.', 'studiometa-voice-ai' );
        $creds  = $this->get_api_credentials();
        $r      = $this->api_post_json( '/plugin/booking/config', $creds, 10 );
        $data   = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
        $config = is_array( $data ) ? ( $data['booking_config'] ?? null ) : null;
        if ( ! is_array( $config ) ) {
            return $failed;
        }
        $config['slot_minutes']   = (int) $want['slot_minutes'];
        $config['buffer_minutes'] = (int) $want['buffer_minutes'];
        // A week with every day closed decodes to an empty PHP array, which
        // would go back as [] and fail the backend's check for an object.
        if ( array() === ( $config['hours'] ?? null ) ) {
            $config['hours'] = new stdClass();
        }
        $enabled = ! empty( $data['booking_enabled'] );

        $r     = $this->api_post_json( '/plugin/booking/config/save', array_merge( $creds, array(
            'booking_enabled' => $enabled,
            'booking_config'  => $config,
        ) ), 12 );
        $saved = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
        if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) || empty( $saved['success'] ) ) {
            return $failed;
        }
        update_option( 'smva_booking_enabled', $enabled ? '1' : '0' );
        update_option( 'smva_booking_config', wp_json_encode( $saved['booking_config'] ?? $config ) );
        return '';
    }

    // ── AJAX: Appointments ───────────────────────────────────────────────
    //
    // The backend holds the working hours — the availability engine reads them
    // there, and the agent answers from them mid-call. The options written here
    // are a mirror of the last successful save, so the tab renders instantly and
    // survives a backend blip; they are never the source of truth, and the
    // backend value always wins on load.

    /**
     * The dashboard's Results card: what the agent did for the business in the
     * last 30 days. Bookings, moves and conversations come from the backend;
     * leads and team requests live on this site, so they are counted here.
     */
    public function ajax_results() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $since = current_time( 'timestamp' ) - 30 * DAY_IN_SECONDS;

        $leads = 0;
        foreach ( $this->get_local_leads() as $lead ) {
            $created = isset( $lead['created_at'] ) ? strtotime( (string) $lead['created_at'] ) : false;
            if ( $created && $created >= $since ) {
                $leads++;
            }
        }
        $requests = count( get_posts( array(
            'post_type'      => SMVA_Staff_Requests::POST_TYPE,
            'post_status'    => 'any',
            'fields'         => 'ids',
            'posts_per_page' => 500,
            'date_query'     => array( array( 'after' => gmdate( 'Y-m-d H:i:s', $since ) ) ),
        ) ) );

        $out = array( 'leads' => $leads, 'requests' => $requests, 'backend' => null );

        $creds = $this->get_api_credentials();
        if ( ! empty( $creds['license_key'] ) && ! empty( $creds['internal_token'] ) ) {
            $response = $this->api_post_json( '/plugin/booking/results', array_merge( $creds, array( 'days' => 30 ) ), 10 );
            if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
                $data = json_decode( wp_remote_retrieve_body( $response ), true );
                if ( is_array( $data ) && ! empty( $data['success'] ) ) {
                    $out['backend'] = $this->sanitize_json_recursive( $data );
                }
            }
        }
        wp_send_json_success( $out );
    }

    /** Appointments tab → Appointments: upcoming and the last 30 days, from the backend. */
    public function ajax_booking_appointments() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        // Read-only, so the people chosen to see the schedule may load it too.
        $this->require_schedule_viewer();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }
        $response = $this->api_post_json( '/plugin/booking/appointments', array_merge( $creds, array( 'past_days' => 30 ) ), 10 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || ! is_array( $data ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not load appointments.', 'studiometa-voice-ai' ) ) );
        }
        wp_send_json_success( array(
            'appointments' => is_array( $data['appointments'] ?? null ) ? $this->sanitize_json_recursive( $data['appointments'] ) : array(),
        ) );
    }

    /** Appointments → Who can see the schedule. Administrators only. */
    public function ajax_schedule_viewers_save() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $raw = isset( $_POST['user_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['user_ids'] ) ) : '';
        $ids = array();
        foreach ( explode( ',', $raw ) as $id ) {
            $id = absint( $id );
            // Only real users; administrators already see it and need no entry.
            if ( $id && get_userdata( $id ) && ! user_can( $id, 'manage_options' ) ) {
                $ids[] = $id;
            }
        }
        update_option( 'smva_schedule_viewers', array_values( array_unique( $ids ) ), false );
        wp_send_json_success( array( 'count' => count( $ids ) ) );
    }

    /** Mark a past appointment as a no-show, or undo it. */
    public function ajax_booking_mark() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $id     = isset( $_POST['appointment_id'] ) ? sanitize_text_field( wp_unslash( $_POST['appointment_id'] ) ) : '';
        $status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
        if ( ! preg_match( '/^[0-9a-f-]{36}$/i', $id ) || ! in_array( $status, array( 'no_show', 'confirmed' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid request.', 'studiometa-voice-ai' ) ) );
        }
        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }
        $response = $this->api_post_json( '/plugin/booking/appointments/mark', array_merge( $creds, array(
            'appointment_id' => $id,
            'status'         => $status,
        ) ), 10 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || empty( $data['success'] ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not update the appointment.', 'studiometa-voice-ai' ) ) );
        }
        wp_send_json_success( array( 'status' => $status ) );
    }

    public function ajax_booking_get_config() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $response = $this->api_post_json( '/plugin/booking/config', $creds, 10 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || ! is_array( $data ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not load your working hours.', 'studiometa-voice-ai' ) ) );
        }

        // Keep the local mirror in step with whatever the backend just told us.
        update_option( 'smva_booking_enabled', ! empty( $data['booking_enabled'] ) ? '1' : '0' );
        if ( isset( $data['booking_config'] ) && is_array( $data['booking_config'] ) ) {
            update_option( 'smva_booking_config', wp_json_encode( $data['booking_config'] ) );
        }

        wp_send_json_success( array(
            'booking_enabled' => ! empty( $data['booking_enabled'] ),
            'booking_config'  => is_array( $data['booking_config'] ?? null ) ? $data['booking_config'] : array(),
            'timezone'        => sanitize_text_field( $data['timezone'] ?? 'UTC' ),
        ) );
    }

    public function ajax_booking_save_config() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        // Hard rule: every json_decode of POST data goes through
        // sanitize_json_recursive(). It also lowercases every key via
        // sanitize_key(), which is exactly why the backend schema is snake_case.
        $raw    = isset( $_POST['booking_config'] ) ? sanitize_textarea_field( wp_unslash( $_POST['booking_config'] ) ) : '';
        $config = $this->sanitize_json_recursive( json_decode( $raw, true ) );
        if ( ! is_array( $config ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid working hours.', 'studiometa-voice-ai' ) ) );
        }

        $enabled = isset( $_POST['booking_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['booking_enabled'] ) );

        $response = $this->api_post_json( '/plugin/booking/config/save', array_merge( $creds, array(
            'booking_enabled' => $enabled,
            'booking_config'  => $config,
        ) ), 12 );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || empty( $data['success'] ) ) {
            // The backend validates these hours because they decide what the
            // agent says out loud; surface its reason rather than a generic one.
            $detail = is_array( $data['details'] ?? null ) ? implode( '; ', array_map( 'sanitize_text_field', $data['details'] ) ) : '';
            wp_send_json_error( array(
                'message' => $data['error'] ?? __( 'Could not save your working hours.', 'studiometa-voice-ai' ),
                'details' => $detail,
            ) );
        }

        // Mirror only after the backend accepted, so the two cannot diverge.
        update_option( 'smva_booking_enabled', $enabled ? '1' : '0' );
        update_option( 'smva_booking_config', wp_json_encode( $data['booking_config'] ?? $config ) );

        wp_send_json_success( array(
            'booking_enabled' => $enabled,
            'booking_config'  => $data['booking_config'] ?? $config,
        ) );
    }

    // ── Email a caller, and returning-caller recall ──────────────────────────
    //
    // The backend holds the documents because it is what composes the email
    // mid-call and what decides whether the agent may say it sent anything.
    // The options written here mirror the last successful save so the tab
    // renders instantly; the backend value always wins on load.
    //
    // Both settings save in one call. The backend endpoint writes both columns
    // every time, so sending one without the other would silently clear it.

    public function ajax_info_docs_get() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $response = $this->api_post_json( '/plugin/info-documents', $creds, 10 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || ! is_array( $data ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not load your email settings.', 'studiometa-voice-ai' ) ) );
        }

        $docs = is_array( $data['info_documents'] ?? null ) ? $data['info_documents'] : array();
        update_option( 'smva_info_documents', wp_json_encode( $docs ) );
        update_option( 'smva_caller_memory_enabled', ! empty( $data['caller_memory_enabled'] ) ? '1' : '0' );

        wp_send_json_success( array(
            'info_documents'        => $docs,
            'caller_memory_enabled' => ! empty( $data['caller_memory_enabled'] ),
            // False means no delivery workflow is wired on the backend, which
            // the owner cannot fix from here — the tab says so rather than
            // letting them write documents that will never be sent.
            'email_delivery_available' => ! empty( $data['email_delivery_available'] ),
        ) );
    }

    public function ajax_info_docs_save() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        // Hard rule: every json_decode of POST data goes through
        // sanitize_json_recursive(). It sanitizes every leaf with
        // sanitize_textarea_field(), which keeps the line breaks a price list
        // depends on and strips markup — the workflow escapes it again on the
        // way into the email.
        //
        // Deliberately NOT sanitized before decoding, unlike the booking
        // handler. Verified against this WordPress build: running
        // sanitize_textarea_field() over the raw JSON turns "<" into "&lt;",
        // strips anything tag-shaped, and mangles the surrounding quotes badly
        // enough that json_decode() fails outright with a control-character
        // error. Harmless for a config of times and numbers; fatal for a
        // document body, which legitimately contains "<" ("groups <10 people")
        // and would take the whole save down with it.
        //
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded below and every leaf sanitized by sanitize_json_recursive(); sanitizing the raw JSON first corrupts it (see above).
        $raw  = isset( $_POST['info_documents'] ) ? wp_unslash( $_POST['info_documents'] ) : '';
        $docs = $this->sanitize_json_recursive( json_decode( $raw, true ) );
        if ( ! is_array( $docs ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid documents.', 'studiometa-voice-ai' ) ) );
        }

        // The caller-memory switch now lives on the Phone card and no longer
        // comes with this form. The backend stores both in one save, so keep
        // whatever it has now rather than switching memory off by omission.
        if ( isset( $_POST['caller_memory_enabled'] ) ) {
            $memory = '1' === sanitize_text_field( wp_unslash( $_POST['caller_memory_enabled'] ) );
        } else {
            $current = $this->fetch_info_docs_state( $creds );
            if ( is_wp_error( $current ) ) {
                wp_send_json_error( array( 'message' => $current->get_error_message() ) );
            }
            $memory = $current['caller_memory_enabled'];
        }

        $response = $this->api_post_json( '/plugin/info-documents/save', array_merge( $creds, array(
            'info_documents'        => $docs,
            'caller_memory_enabled' => $memory,
        ) ), 12 );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || empty( $data['success'] ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not save your email settings.', 'studiometa-voice-ai' ) ) );
        }

        // Mirror only after the backend accepted, so the two cannot diverge.
        $saved = is_array( $data['info_documents'] ?? null ) ? $data['info_documents'] : $docs;
        update_option( 'smva_info_documents', wp_json_encode( $saved ) );
        update_option( 'smva_caller_memory_enabled', $memory ? '1' : '0' );

        wp_send_json_success( array(
            'info_documents'        => $saved,
            'caller_memory_enabled' => $memory,
        ) );
    }

    /**
     * What the backend holds for "Email a Caller" and caller memory right now.
     *
     * The backend saves the two together, so changing one means sending the
     * other back unchanged. Read from the backend, not from the local mirror:
     * a mirror that missed a save made on another screen would otherwise
     * delete documents or flip the switch back.
     *
     * @param array $creds License key and internal token.
     * @return array|WP_Error { info_documents: array, caller_memory_enabled: bool }
     */
    private function fetch_info_docs_state( array $creds ) {
        $response = $this->api_post_json( '/plugin/info-documents', $creds, 10 );
        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'smva_connection', __( 'Connection error.', 'studiometa-voice-ai' ) );
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || ! is_array( $data ) || ! is_array( $data['info_documents'] ?? null ) ) {
            return new WP_Error( 'smva_load', __( 'Could not load your settings. Nothing was changed.', 'studiometa-voice-ai' ) );
        }
        return array(
            'info_documents'        => $data['info_documents'],
            'caller_memory_enabled' => ! empty( $data['caller_memory_enabled'] ),
        );
    }

    /**
     * Turn "Recognise returning callers" on or off, from the Phone card.
     *
     * Sends the site's current documents back exactly as the backend has
     * them, so this switch can never change what the agent may email.
     */
    public function ajax_caller_memory_save() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $memory  = isset( $_POST['caller_memory_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['caller_memory_enabled'] ) );
        $current = $this->fetch_info_docs_state( $creds );
        if ( is_wp_error( $current ) ) {
            wp_send_json_error( array( 'message' => $current->get_error_message() ) );
        }

        $response = $this->api_post_json( '/plugin/info-documents/save', array_merge( $creds, array(
            'info_documents'        => $current['info_documents'],
            'caller_memory_enabled' => $memory,
        ) ), 12 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || empty( $data['success'] ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not save.', 'studiometa-voice-ai' ) ) );
        }

        update_option( 'smva_caller_memory_enabled', $memory ? '1' : '0' );
        wp_send_json_success( array( 'caller_memory_enabled' => $memory ) );
    }

    public function ajax_booking_slots() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_schedule_viewer();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $payload = array_merge( $creds, array( 'days' => 7 ) );

        // Only an explicit press of Refresh bypasses the backend's busy-time
        // cache. Without this the button could return a 90-second-old answer,
        // which reads as "the plugin ignores my calendar" to an owner who has
        // just blocked out an afternoon and pressed it to check.
        if ( ! empty( $_POST['refresh'] ) ) {
            $payload['refresh'] = true;
        }

        // An unsaved config previews the effect of an edit before committing it.
        // Only an administrator is editing; a schedule viewer sees the saved one.
        if ( ! empty( $_POST['booking_config'] ) && current_user_can( 'manage_options' ) ) {
            $raw     = sanitize_textarea_field( wp_unslash( $_POST['booking_config'] ) );
            $preview = $this->sanitize_json_recursive( json_decode( $raw, true ) );
            if ( is_array( $preview ) ) {
                $payload['booking_config'] = $preview;
            }
        }

        $response = $this->api_post_json( '/plugin/booking/slots', $payload, 15 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 || ! is_array( $data ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not calculate availability.', 'studiometa-voice-ai' ) ) );
        }

        wp_send_json_success( array(
            'timezone' => sanitize_text_field( $data['timezone'] ?? 'UTC' ),
            'total'    => intval( $data['total'] ?? 0 ),
            // With staff, every slot says who is free and the preview can be
            // filtered to one person.
            'staff'    => is_array( $data['staff'] ?? null ) ? $this->sanitize_json_recursive( $data['staff'] ) : array(),
            // Passed as the backend sent it: sanitize_json_recursive() lowercases
            // keys, which turns localTime into localtime and empties the grid.
            'days'     => is_array( $data['days'] ?? null ) ? $data['days'] : array(),
        ) );
    }

    public function ajax_calendar_status() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $response = $this->api_post_json( '/plugin/booking/calendar/status', $creds, 10 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not read the calendar status.', 'studiometa-voice-ai' ) ) );
        }

        wp_send_json_success( array(
            'connected'     => ! empty( $data['connected'] ),
            'available'     => ! empty( $data['available'] ),
            'needs_reauth'  => ! empty( $data['needs_reauth'] ),
            'account_email' => sanitize_text_field( $data['account_email'] ?? '' ),
        ) );
    }

    /**
     * Mint the Google consent URL.
     *
     * The plugin never sees a client id or a secret — StudioMeta owns the OAuth
     * app, the backend signs a short-lived state, and this handler only relays
     * the URL for the browser to follow.
     */
    public function ajax_calendar_connect_url() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $response = $this->api_post_json( '/plugin/booking/calendar/connect-url', $creds, 10 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        $url  = isset( $data['url'] ) ? esc_url_raw( $data['url'] ) : '';

        // Only ever send the browser to Google. A URL from anywhere else means
        // the response was not what we think it was.
        if ( ! $url || 0 !== strpos( $url, 'https://accounts.google.com/' ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Calendar connection is not available yet.', 'studiometa-voice-ai' ) ) );
        }

        wp_send_json_success( array( 'url' => $url ) );
    }

    public function ajax_calendar_disconnect() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $response = $this->api_post_json( '/plugin/booking/calendar/disconnect', $creds, 12 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $data['success'] ) ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not disconnect the calendar.', 'studiometa-voice-ai' ) ) );
        }

        wp_send_json_success( array( 'disconnected' => ! empty( $data['disconnected'] ) ) );
    }
}
