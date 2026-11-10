<?php
/**
 * Chat history, voice sessions, transcripts, summaries and call recordings, as the admin screens show them.
 *
 * Part of SMVA_Plugin, which uses this trait. Split out of class-smva.php
 * so each area can be read and changed on its own; the methods are the
 * same ones, and still share the class's properties, constants and helpers.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait SMVA_Conversations {

    // ── AJAX: Manage Subscription (Stripe Customer Portal) ──────────────


    // ── AJAX: Chat History ───────────────────────────────────────────────
    public function ajax_chat_history() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $limit          = intval( $_POST['limit'] ?? 100 );

        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( [ 'message' => __( 'Not activated', 'studiometa-voice-ai' ) ] );
        }

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/chat/history', [
            'timeout' => 15,
            'headers' => [ 'Content-Type' => 'application/json' ],
            'body'    => wp_json_encode( [
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'limit'          => $limit,
            ] ),
        ] );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( [ 'message' => __( 'API error', 'studiometa-voice-ai' ) ] );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        wp_send_json_success( $body );
    }

    public function ajax_voice_sessions() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $api_url        = SMVA_API_V1;
        $page        = isset( $_GET['page_num'] ) ? intval( $_GET['page_num'] ) : 1;
        $date_from   = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
        $date_to     = sanitize_text_field( wp_unslash( $_GET['date_to']   ?? '' ) );
        $query = http_build_query( array_filter( [
            'license_key'    => $license_key,
            'internal_token' => $internal_token,
            'page'           => $page,
            'per_page'    => 20,
            'date_from'   => $date_from,
            'date_to'     => $date_to,
            'timezone'    => get_option( 'smva_agent_timezone', wp_timezone_string() ),
        ] ) );
        $response = wp_remote_get( "{$api_url}/plugin/voice-summary/sessions?{$query}", [
            'timeout' => 15,
            'headers' => [ 'x-license-key' => $license_key, 'x-internal-token' => $internal_token ],
        ] );
        if ( is_wp_error( $response ) ) { wp_send_json_error( $response->get_error_message() ); }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $body ) ) { $body = array(); }
        $sessions = array();
        if ( isset( $body['sessions'] ) && is_array( $body['sessions'] ) ) { $sessions = $body['sessions']; }
        elseif ( isset( $body['data']['sessions'] ) && is_array( $body['data']['sessions'] ) ) { $sessions = $body['data']['sessions']; }
        elseif ( isset( $body['items'] ) && is_array( $body['items'] ) ) { $sessions = $body['items']; }
        elseif ( isset( $body['data'] ) && is_array( $body['data'] ) && array_keys( $body['data'] ) === range( 0, count( $body['data'] ) - 1 ) ) { $sessions = $body['data']; }
        elseif ( array_keys( $body ) === range( 0, count( $body ) - 1 ) ) { $sessions = $body; }
        $pagination = isset( $body['pagination'] ) && is_array( $body['pagination'] ) ? $body['pagination'] : array(
            'page'  => $page,
            'pages' => isset( $body['pages'] ) ? absint( $body['pages'] ) : 1,
            'total' => isset( $body['total'] ) ? absint( $body['total'] ) : count( $sessions ),
        );
        wp_send_json_success( array( 'sessions' => $sessions, 'pagination' => $pagination, 'raw' => $body ) );
    }

    public function ajax_voice_transcript() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }
        $license_key = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $api_url     = SMVA_API_V1;
        $session_id  = sanitize_text_field( wp_unslash( $_GET['session_id'] ?? '' ) );
        if ( ! $session_id ) { wp_send_json_error( 'Missing session_id' ); }
        // Credentials go in headers, never the query string: a key in the URL
        // lands in the backend's access logs and in redirect Location headers.
        $response = wp_remote_get(
            "{$api_url}/plugin/voice-summary/sessions/{$session_id}/transcript",
            [ 'timeout' => 15, 'headers' => [ 'x-license-key' => $license_key, 'x-internal-token' => $internal_token ] ]
        );
        if ( is_wp_error( $response ) ) { wp_send_json_error( $response->get_error_message() ); }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        wp_send_json_success( $body );
    }

    public function ajax_voice_summarize() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }
        $license_key = get_option( 'smva_license_key', '' );
        $api_url     = SMVA_API_V1;
        $internal_token = get_option( 'smva_internal_token', '' );
        $session_id  = sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) );
        if ( ! $session_id ) { wp_send_json_error( 'Missing session_id' ); }
        $response = wp_remote_post(
            "{$api_url}/plugin/voice-summary/sessions/{$session_id}/summarize",
            [ 'timeout' => 30, 'headers' => [ 'x-license-key' => $license_key, 'x-internal-token' => $internal_token, 'Content-Type' => 'application/json' ], 'body' => '{}' ]
        );
        if ( is_wp_error( $response ) ) { wp_send_json_error( $response->get_error_message() ); }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! empty( $body['error'] ) ) { wp_send_json_error( $body['error'] ); }
        wp_send_json_success( $body );
    }

    public function ajax_voice_recording_url() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }

        $session_id    = sanitize_text_field( wp_unslash( $_GET['session_id'] ?? '' ) );
        $recording_url = esc_url_raw( wp_unslash( $_GET['recording_url'] ?? '' ) );

        if ( ! $session_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing session_id', 'studiometa-voice-ai' ) ) );
        }

        // If the session already includes a direct HTTPS recording URL, return it to the admin UI.
        // Direct browser playback avoids unnecessary server-side proxying and supports signed storage URLs.
        if ( $this->is_safe_direct_playback_url( $recording_url ) ) {
            wp_send_json_success( array(
                'url'    => esc_url_raw( $recording_url ),
                'direct' => true,
            ) );
        }

        // Otherwise return a same-origin WordPress proxy URL. The JS now fetches this URL first
        // and shows a friendly message if the backend does not have an audio file for the session.
        $args = array(
            'action'     => 'smva_voice_recording_proxy',
            'nonce'      => wp_create_nonce( 'smva_nonce' ),
            'session_id' => $session_id,
        );

        if ( $this->is_allowed_api_url( $recording_url ) ) {
            $args['source_url'] = rawurlencode( $recording_url );
        }

        wp_send_json_success( array(
            'url'    => add_query_arg( $args, admin_url( 'admin-ajax.php' ) ),
            'direct' => false,
        ) );
    }

    private function is_safe_direct_playback_url( $url ) {
        if ( empty( $url ) ) {
            return false;
        }

        $scheme = wp_parse_url( $url, PHP_URL_SCHEME );
        $host   = wp_parse_url( $url, PHP_URL_HOST );

        if ( 'https' !== $scheme || empty( $host ) ) {
            return false;
        }

        $host = strtolower( $host );
        if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || '.local' === substr( $host, -6 ) ) {
            return false;
        }

        return true;
    }

    private function is_allowed_api_url( $url ) {
        if ( empty( $url ) ) {
            return false;
        }

        // Host comparison only, so this stays on the unversioned constant on
        // purpose: a recording URL handed back by the backend may point at
        // either prefix, and both are equally ours.
        $api_host = wp_parse_url( SMVA_API_URL, PHP_URL_HOST );
        $url_host = wp_parse_url( $url, PHP_URL_HOST );
        $scheme   = wp_parse_url( $url, PHP_URL_SCHEME );

        return 'https' === $scheme && $api_host && $url_host && strtolower( $api_host ) === strtolower( $url_host );
    }

    private function voice_recording_candidates( $session_id, $track, $source_url = '' ) {
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $api_url        = untrailingslashit( SMVA_API_V1 );
        $session_id_enc = rawurlencode( $session_id );
        $track_enc      = rawurlencode( $track );
        // Credentials are sent as x-license-key / x-internal-token headers by the
        // proxy below (the backend accepts either). They are deliberately NOT put
        // in the query string any more: a key in the URL lands in the backend's
        // access logs and in redirect Location headers.
        $track_qs       = "track={$track_enc}";

        $candidates = array();
        if ( $this->is_allowed_api_url( $source_url ) ) {
            $candidates[] = $source_url;
        }

        $candidates[] = "{$api_url}/plugin/voice-summary/sessions/{$session_id_enc}/recording?{$track_qs}";
        $candidates[] = "{$api_url}/plugin/voice-summary/sessions/{$session_id_enc}/recording";
        $candidates[] = "{$api_url}/plugin/voice-summary/sessions/{$session_id_enc}/audio?{$track_qs}";
        $candidates[] = "{$api_url}/plugin/voice-summary/sessions/{$session_id_enc}/audio";
        $candidates[] = "{$api_url}/plugin/voice-summary/recordings/{$session_id_enc}?{$track_qs}";
        $candidates[] = "{$api_url}/plugin/voice-sessions/{$session_id_enc}/recording?{$track_qs}";
        $candidates[] = "{$api_url}/plugin/voice-sessions/{$session_id_enc}/audio";

        return array_values( array_unique( $candidates ) );
    }

    public function ajax_voice_recording_proxy() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Unauthorized', '', array( 'response' => 403 ) ); }

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $session_id     = sanitize_text_field( wp_unslash( $_GET['session_id'] ?? '' ) );
        $track          = sanitize_text_field( wp_unslash( $_GET['track'] ?? 'main' ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw sanitizes the value
        $source_url     = esc_url_raw( rawurldecode( wp_unslash( $_GET['source_url'] ?? '' ) ) );

        if ( ! $session_id ) { wp_die( 'Missing session_id', '', array( 'response' => 400 ) ); }

        $last_code = 404;
        $last_body = '';
        $headers   = array(
            'x-license-key'    => $license_key,
            'x-internal-token' => $internal_token,
        );

        // Forward the browser's Range header. The <audio> element asks for
        // byte ranges as it plays and seeks, and the backend answers them, so
        // passing it through means each request pulls a slice rather than the
        // whole recording. Without it a five-minute call was 30 MB in a PHP
        // string on every single request, and seeking did not work at all.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- matched against a strict pattern below
        $range = isset( $_SERVER['HTTP_RANGE'] ) ? wp_unslash( $_SERVER['HTTP_RANGE'] ) : '';
        if ( is_string( $range ) && preg_match( '/^bytes=\d*-\d*$/', trim( $range ) ) ) {
            $headers['Range'] = trim( $range );
        }

        foreach ( $this->voice_recording_candidates( $session_id, $track, $source_url ) as $url ) {
            // No redirects: the licence key and internal token ride in these
            // headers, and a followed redirect would hand them to whatever
            // host it pointed at.
            $response = wp_remote_get( $url, array( 'timeout' => 30, 'headers' => $headers, 'redirection' => 0 ) );
            if ( is_wp_error( $response ) ) {
                continue;
            }

            $code      = (int) wp_remote_retrieve_response_code( $response );
            $body      = wp_remote_retrieve_body( $response );
            $last_code = $code;
            $last_body = $body;

            // 206 is success too, and is what every playing browser gets.
            if ( ( 200 === $code || 206 === $code ) && ! empty( $body ) ) {
                // Served from wp-admin's own origin, so only ever as audio:
                // text/html from upstream here would run as a page inside the
                // admin.
                $content_type = strtolower( trim( strtok( (string) wp_remote_retrieve_header( $response, 'content-type' ), ';' ) ) );
                if ( ! preg_match( '#^audio/[a-z0-9.+-]+$#', $content_type ) ) {
                    $content_type = 'audio/wav';
                }

                $content_range = wp_remote_retrieve_header( $response, 'content-range' );

                if ( 206 === $code ) {
                    status_header( 206 );
                    if ( ! empty( $content_range ) ) {
                        header( 'Content-Range: ' . sanitize_text_field( $content_range ) );
                    }
                }

                header( 'Content-Type: ' . $content_type );
                header( 'X-Content-Type-Options: nosniff' );
                header( 'Content-Length: ' . strlen( $body ) );
                header( 'Accept-Ranges: bytes' );
                header( 'Cache-Control: no-cache' );
                // Binary audio output. Escaping would corrupt the recording stream.
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $body;
                exit;
            }
        }

        $message = 'Recording not found. The session exists, but the backend did not return an audio file for this session yet.';
        if ( ! empty( $last_body ) && strlen( $last_body ) < 500 ) {
            $message .= ' Backend response: ' . wp_strip_all_tags( $last_body );
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- max() returns an integer
        wp_die( esc_html( $message ), '', array( 'response' => max( 404, absint( $last_code ) ) ) );
    }
}
