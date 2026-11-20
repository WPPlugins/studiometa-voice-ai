<?php
/**
 * HubSpot, the Twilio phone number, call transfers and urgent alerts.
 *
 * Part of SMVA_Plugin, which uses this trait. Split out of class-smva.php
 * so each area can be read and changed on its own; the methods are the
 * same ones, and still share the class's properties, constants and helpers.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait SMVA_Integrations {

    // ── HubSpot Integration ─────────────────────────────────────────────────

    public function ajax_hubspot_save_token() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized' ); return; }

        $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
        if ( empty( $token ) ) {
            wp_send_json_error( array( 'message' => __( 'Token is required.', 'studiometa-voice-ai' ) ) );
            return;
        }

        // Verify token works by calling HubSpot API
        $response = wp_remote_get( 'https://api.hubapi.com/crm/v3/objects/contacts?limit=1', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not reach HubSpot. Check your internet connection.', 'studiometa-voice-ai' ) ) );
            return;
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code === 401 ) {
            wp_send_json_error( array( 'message' => __( 'Invalid token. Please check and try again.', 'studiometa-voice-ai' ) ) );
            return;
        }
        if ( $code !== 200 ) {
            wp_send_json_error( array( 'message' => 'HubSpot returned an error (code ' . $code . '). Try again.' ) );
            return;
        }

        update_option( 'smva_hubspot_token',     $token );
        update_option( 'smva_hubspot_connected', '1' );

        wp_send_json_success( array( 'message' => __( 'HubSpot connected successfully.', 'studiometa-voice-ai' ) ) );
    }

    public function ajax_hubspot_disconnect() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized' ); return; }

        update_option( 'smva_hubspot_connected', '0' );
        delete_option( 'smva_hubspot_token' );
        wp_send_json_success( array( 'message' => __( 'HubSpot disconnected.', 'studiometa-voice-ai' ) ) );
    }

    /**
     * Connect the site owner's own Twilio account so their number reaches the agent.
     *
     * The auth token is deliberately NOT stored in WordPress: it is forwarded
     * once to the backend, which validates it against Twilio and keeps it
     * encrypted. Only non-secret display values are kept locally, so a database
     * dump of this site never yields a working Twilio credential.
     */
    public function ajax_phone_connect() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => __( 'License not active.', 'studiometa-voice-ai' ) ) );
        }

        $account_sid  = sanitize_text_field( wp_unslash( $_POST['account_sid'] ?? '' ) );
        $auth_token   = sanitize_text_field( wp_unslash( $_POST['auth_token'] ?? '' ) );
        $phone_number = sanitize_text_field( wp_unslash( $_POST['phone_number'] ?? '' ) );

        if ( empty( $account_sid ) || empty( $auth_token ) || empty( $phone_number ) ) {
            wp_send_json_error( array( 'message' => __( 'Account SID, Auth Token, and phone number are all required.', 'studiometa-voice-ai' ) ) );
        }
        if ( ! preg_match( '/^\+[1-9]\d{6,14}$/', $phone_number ) ) {
            wp_send_json_error( array( 'message' => __( 'Phone number must be in E.164 format, e.g. +15551234567.', 'studiometa-voice-ai' ) ) );
        }

        // Sent only after the owner agreed to replace whatever answers the
        // number today (the backend answers 409 webhook_in_use first).
        $overwrite = '1' === sanitize_text_field( wp_unslash( $_POST['overwrite_webhook'] ?? '' ) );

        $response = $this->api_post_json( '/plugin/phone/connect', array(
            'license_key'       => $license_key,
            'internal_token'    => $internal_token,
            'account_sid'       => $account_sid,
            'auth_token'        => $auth_token,
            'phone_number'      => $phone_number,
            'overwrite_webhook' => $overwrite,
        ), 30 );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not reach StudioMeta. Check your connection and try again.', 'studiometa-voice-ai' ) ) );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 ) {
            wp_send_json_error( array(
                'message' => isset( $data['message'] ) ? sanitize_text_field( $data['message'] ) : __( 'Could not connect that Twilio account.', 'studiometa-voice-ai' ),
                'code'    => isset( $data['code'] ) ? sanitize_key( $data['code'] ) : '',
            ) );
        }

        // The backend forgets the business-number setup when the account or
        // number changes (forwarding pointed at the old number); match it.
        $new_mask = substr( $account_sid, 0, 2 ) . '••••' . substr( $account_sid, -4 );
        if ( get_option( 'smva_phone_number', '' ) !== ( $data['phone_number'] ?? $phone_number )
            || get_option( 'smva_phone_sid_masked', '' ) !== $new_mask ) {
            delete_option( 'smva_phone_business_number' );
            delete_option( 'smva_phone_forward_mode' );
            delete_option( 'smva_phone_callerid_verified' );
        }

        update_option( 'smva_phone_connected',  '1' );
        update_option( 'smva_phone_webhook_auto', ! empty( $data['webhook_auto_set'] ) ? '1' : '0' );
        update_option( 'smva_phone_number',     $data['phone_number'] ?? $phone_number );
        // Masked here rather than trusting the backend to send it back, so the
        // displayed value cannot silently become the full SID.
        update_option( 'smva_phone_sid_masked', substr( $account_sid, 0, 2 ) . '••••' . substr( $account_sid, -4 ) );

        wp_send_json_success( array( 'message' => __( 'Phone number connected.', 'studiometa-voice-ai' ) ) );
    }

    public function ajax_phone_disconnect() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => __( 'License not active.', 'studiometa-voice-ai' ) ) );
        }

        $response = $this->api_post_json( '/plugin/phone/disconnect', array(
            'license_key'    => $license_key,
            'internal_token' => $internal_token,
        ) );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            // Leaving the local flags set keeps this page honest about the fact
            // that the number is still live on the backend.
            wp_send_json_error( array( 'message' => __( 'Could not disconnect. Please try again.', 'studiometa-voice-ai' ) ) );
        }

        update_option( 'smva_phone_connected', '0' );
        delete_option( 'smva_phone_number' );
        delete_option( 'smva_phone_sid_masked' );
        delete_option( 'smva_phone_webhook_auto' );
        delete_option( 'smva_phone_business_number' );
        delete_option( 'smva_phone_forward_mode' );
        delete_option( 'smva_phone_callerid_verified' );

        wp_send_json_success( array( 'message' => __( 'Phone number disconnected.', 'studiometa-voice-ai' ) ) );
    }

    // ── Use your business number ────────────────────────────────────────────
    //
    // The owner keeps their real number with their own carrier and forwards it
    // to the connected Twilio number. These are thin proxies: the backend
    // validates everything and owns the state. WordPress keeps display-only
    // copies, written after the backend confirms, like the other smva_phone_*.

    /**
     * POST to /plugin/phone/{path} and return the decoded answer. Ends the
     * request with the backend's own message on failure: it decides what can
     * be saved, and its words are what the owner needs to see.
     */
    private function phone_backend( $path, $fields = array(), $timeout = 20 ) {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => __( 'License not active.', 'studiometa-voice-ai' ) ) );
        }

        $response = $this->api_post_json( '/plugin/phone/' . $path, array_merge( array(
            'license_key'    => $license_key,
            'internal_token' => $internal_token,
        ), $fields ), $timeout );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not reach StudioMeta. Check your connection and try again.', 'studiometa-voice-ai' ) ) );
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) >= 400 || ! is_array( $data ) ) {
            $message = '';
            if ( is_array( $data ) ) {
                $message = (string) ( $data['message'] ?? $data['error'] ?? '' );
            }
            wp_send_json_error( array(
                'message' => '' !== $message ? sanitize_text_field( $message ) : __( 'StudioMeta could not do that right now. Try again in a minute.', 'studiometa-voice-ai' ),
            ) );
        }
        return $data;
    }

    /**
     * List the voice numbers on the owner's Twilio account, so they pick one
     * instead of typing it. The Account SID and Auth Token are used for this
     * one request and kept nowhere, the same as when connecting.
     */
    public function ajax_phone_list_numbers() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $account_sid = sanitize_text_field( wp_unslash( $_POST['account_sid'] ?? '' ) );
        $auth_token  = sanitize_text_field( wp_unslash( $_POST['auth_token'] ?? '' ) );
        if ( '' === $account_sid || '' === $auth_token ) {
            wp_send_json_error( array( 'message' => __( 'Enter your Account SID and Auth Token first.', 'studiometa-voice-ai' ) ) );
        }

        $data    = $this->phone_backend( 'numbers', array(
            'account_sid' => $account_sid,
            'auth_token'  => $auth_token,
        ), 25 );
        $numbers = array();
        foreach ( (array) ( $data['numbers'] ?? array() ) as $n ) {
            if ( ! is_array( $n ) || empty( $n['phone_number'] ) ) {
                continue;
            }
            $use = isset( $n['use'] ) && in_array( $n['use'], array( 'free', 'ours', 'in_use' ), true ) ? $n['use'] : 'free';
            $numbers[] = array(
                'phone_number'  => sanitize_text_field( (string) $n['phone_number'] ),
                'friendly_name' => sanitize_text_field( (string) ( $n['friendly_name'] ?? '' ) ),
                'use'           => $use,
                'taken'         => ! empty( $n['taken'] ),
            );
        }
        wp_send_json_success( array( 'numbers' => $numbers ) );
    }

    /** Save (or, with an empty number, remove) the owner's business number. */
    public function ajax_phone_business_save() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $number = preg_replace( '/[\s()\-.]/', '', sanitize_text_field( wp_unslash( $_POST['business_number'] ?? '' ) ) );
        $mode   = sanitize_key( wp_unslash( $_POST['forward_mode'] ?? 'no_answer' ) );

        if ( '' !== $number && ! preg_match( '/^\+[1-9]\d{6,14}$/', $number ) ) {
            wp_send_json_error( array( 'message' => __( 'Enter your business number with the country code, e.g. +15551234567.', 'studiometa-voice-ai' ) ) );
        }
        if ( ! in_array( $mode, array( 'no_answer', 'always' ), true ) ) {
            $mode = 'no_answer';
        }

        $data = $this->phone_backend( 'business-number', array(
            'business_number' => $number,
            'forward_mode'    => $mode,
        ) );

        $saved = sanitize_text_field( (string) ( $data['business_number'] ?? '' ) );
        if ( '' === $saved ) {
            delete_option( 'smva_phone_business_number' );
            delete_option( 'smva_phone_forward_mode' );
            delete_option( 'smva_phone_callerid_verified' );
        } else {
            // A different number has not been verified as a caller ID.
            if ( get_option( 'smva_phone_business_number', '' ) !== $saved ) {
                delete_option( 'smva_phone_callerid_verified' );
            }
            update_option( 'smva_phone_business_number', $saved );
            update_option( 'smva_phone_forward_mode', sanitize_key( (string) ( $data['forward_mode'] ?? $mode ) ) );
        }

        wp_send_json_success( array(
            'business_number' => $saved,
            'forward_mode'    => get_option( 'smva_phone_forward_mode', '' ),
        ) );
    }

    /** Live test. step=start returns the backend clock; step=status checks for a call since then. */
    public function ajax_phone_forward_test() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $step = sanitize_key( wp_unslash( $_POST['step'] ?? 'start' ) );
        if ( 'status' === $step ) {
            $data = $this->phone_backend( 'forward-test/status', array(
                'started_at' => sanitize_text_field( wp_unslash( $_POST['started_at'] ?? '' ) ),
            ), 10 );
            wp_send_json_success( array(
                'arrived'              => ! empty( $data['arrived'] ),
                'forwarded_from_match' => ! empty( $data['forwarded_from_match'] ),
            ) );
        }
        $data = $this->phone_backend( 'forward-test/start', array(), 10 );
        wp_send_json_success( array( 'started_at' => sanitize_text_field( (string) ( $data['started_at'] ?? '' ) ) ) );
    }

    /** Caller ID. step=start asks Twilio to call with a code; step=status checks the result. */
    public function ajax_phone_callerid() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $step = sanitize_key( wp_unslash( $_POST['step'] ?? 'start' ) );
        $data = $this->phone_backend( 'status' === $step ? 'caller-id/status' : 'caller-id/start' );

        $verified = ! empty( $data['verified'] ) || ( isset( $data['status'] ) && 'verified' === $data['status'] );
        if ( $verified ) {
            update_option( 'smva_phone_callerid_verified', '1' );
        }
        wp_send_json_success( array(
            'verified'        => $verified,
            'validation_code' => preg_replace( '/\D/', '', (string) ( $data['validation_code'] ?? '' ) ),
        ) );
    }

    /**
     * Save the departments a live phone call may be transferred to.
     *
     * Nothing is stored in WordPress: the list goes to the backend with the rest
     * of the agent config, because the agent reads it mid-call and a local copy
     * could only ever drift out of date. The backend re-validates every number
     * as E.164 before storing it, and what it returns is what is echoed back to
     * the screen — a number it rejected must not keep looking configured here.
     */
    public function ajax_save_transfer() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => __( 'License not active.', 'studiometa-voice-ai' ) ) );
        }

        // JSON blob: decoded, then keys, values and nested structure are all
        // sanitized by sanitize_json_recursive() before being forwarded.
        $config = $this->sanitize_json_recursive(
            json_decode( sanitize_textarea_field( wp_unslash( $_POST['transfer_config'] ?? '' ) ), true )
        );
        if ( ! is_array( $config ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not read those transfer settings.', 'studiometa-voice-ai' ) ) );
        }

        $departments = array();
        $raw_depts   = isset( $config['departments'] ) && is_array( $config['departments'] ) ? $config['departments'] : array();
        foreach ( $raw_depts as $dept ) {
            if ( ! is_array( $dept ) ) {
                continue;
            }
            $name   = sanitize_text_field( $dept['name'] ?? '' );
            $number = preg_replace( '/[\s()\-.]/', '', (string) ( $dept['number'] ?? '' ) );
            if ( '' === $name || ! preg_match( '/^\+[1-9]\d{6,14}$/', $number ) ) {
                // Dropped rather than repaired: a half-valid department is a
                // call routed to a number nobody meant to publish.
                continue;
            }
            $departments[] = array(
                'name'        => $name,
                'number'      => $number,
                'description' => sanitize_text_field( $dept['description'] ?? '' ),
                'hours'       => sanitize_text_field( $dept['hours'] ?? '' ),
            );
            if ( count( $departments ) >= 8 ) {
                break;
            }
        }

        $ring_timeout = (int) ( $config['ring_timeout'] ?? 25 );
        $ring_timeout = max( 10, min( 60, $ring_timeout ) );

        $response = $this->api_post_json( '/plugin/license/agent/settings', array(
            'license_key'     => $license_key,
            'internal_token'  => $internal_token,
            'transfer_config' => array(
                // Enabled with nothing to dial is the same as disabled; the
                // backend collapses this too, but saying so here keeps the
                // response the screen re-seeds from honest.
                'enabled'      => ! empty( $config['enabled'] ) && ! empty( $departments ),
                'ring_timeout' => $ring_timeout,
                'departments'  => $departments,
            ),
        ), 15 );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            wp_send_json_error( array( 'message' => __( 'Could not save transfer settings. Please try again.', 'studiometa-voice-ai' ) ) );
        }

        wp_send_json_success( array(
            'message'     => __( 'Transfer settings saved.', 'studiometa-voice-ai' ),
            'departments' => $departments,
        ) );
    }

    public function ajax_urgent_alert_status() {
        $this->send_urgent_alert_status( $this->urgent_alert_backend( 'status' ) );
    }

    public function ajax_urgent_alert_save() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in urgent_alert_backend().
        $enabled = '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ?? '0' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in urgent_alert_backend().
        $number = preg_replace( '/[\s()\-.]/', '', sanitize_text_field( wp_unslash( $_POST['number'] ?? '' ) ) );

        $this->send_urgent_alert_status( $this->urgent_alert_backend( 'settings', array(
            'enabled' => $enabled,
            'number'  => $number,
        ) ) );
    }

    public function ajax_urgent_alert_test() {
        $data    = $this->urgent_alert_backend( 'test' );
        $results = array();
        foreach ( array( 'telegram', 'call', 'text' ) as $channel ) {
            $results[ $channel ] = sanitize_key( (string) ( $data[ $channel ] ?? 'failed' ) );
        }
        wp_send_json_success( $results );
    }

    public function ajax_hubspot_status() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized' ); return; }

        wp_send_json_success( array(
            'connected' => get_option( 'smva_hubspot_connected', '0' ) === '1',
        ) );
    }
}
