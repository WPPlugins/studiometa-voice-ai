<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SMVA_Plugin {

    const QUOTA_CACHE_KEY = 'smva_quota_cache';
    const QUOTA_CACHE_KEY_PREFIX = 'smva_quota_cache_v2_';
    const QUOTA_CACHE_TTL = 300; // 5 minutes
    const VOICE_CACHE_KEY_PREFIX = 'smva_voices_cache_';
    const VOICE_CACHE_TTL = 21600; // 6 hours — the catalog changes rarely

    // Knowledge base page picker limits.
    const KB_PICKER_MAX_LISTED = 300;          // per post type, keeps the picker payload sane
    const KB_PICKER_MAX_SELECTED = 60;         // pages that can feed one knowledge base
    const KB_PICKER_MAX_CHARS_PER_PAGE = 4000; // per-page truncation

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
            wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
        }
    }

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
            wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
        }
    }

    /**
     * Very small public rate limit for widget quota checks.
     */
    private function check_public_rate_limit( $action, $ttl = 5 ) {
        $key = 'smva_rl_' . md5( $action . '|' . $this->client_ip() );
        if ( get_transient( $key ) ) {
            wp_send_json_error( array( 'message' => 'Too many requests. Please try again shortly.' ), 429 );
        }
        set_transient( $key, 1, absint( $ttl ) );
    }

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
            wp_send_json_error( array( 'message' => 'Too many requests. Please try again shortly.' ), 429 );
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
     * Whether one more contact may go to HubSpot today. These pushes start
     * from a public endpoint, so without a ceiling a script could fill the
     * merchant's CRM with made-up contacts.
     */
    private function hubspot_push_allowed() {
        $key  = 'smva_hs_push_' . gmdate( 'Ymd' );
        $sent = (int) get_transient( $key );
        if ( $sent >= (int) apply_filters( 'smva_hubspot_daily_push_limit', 200 ) ) {
            return false;
        }
        set_transient( $key, $sent + 1, DAY_IN_SECONDS );
        return true;
    }

    /**
     * Whether a NEW local lead may be started this hour. Updates to a lead
     * already stored always go through. Without this, a script could push
     * every real lead out of the 200-lead list in a few minutes.
     */
    private function new_local_lead_allowed() {
        $key   = 'smva_new_leads_' . gmdate( 'YmdH' );
        $count = (int) get_transient( $key );
        if ( $count >= (int) apply_filters( 'smva_new_local_leads_per_hour', 60 ) ) {
            return false;
        }
        set_transient( $key, $count + 1, HOUR_IN_SECONDS );
        return true;
    }

    private function get_local_leads() {
        $leads = get_option( 'smva_local_leads', array() );
        return is_array( $leads ) ? $leads : array();
    }

    private function save_local_leads( $leads ) {
        if ( ! is_array( $leads ) ) {
            $leads = array();
        }
        $leads = array_values( $leads );
        // Keep the local fallback lightweight. When it is over the limit, the
        // oldest leads the owner was never emailed about (fragments, or
        // anything without a request) go first; complete leads are kept.
        $max = 200;
        if ( count( $leads ) > $max ) {
            $excess = count( $leads ) - $max;
            foreach ( $leads as $i => $lead ) {
                if ( $excess <= 0 ) {
                    break;
                }
                if ( empty( $lead['notified_at'] ) ) {
                    unset( $leads[ $i ] );
                    $excess--;
                }
            }
            $leads = array_slice( array_values( $leads ), -$max );
        }
        update_option( 'smva_local_leads', $leads, false );
    }

    private function normalize_lead_field_key( $field, $label, $value ) {
        $haystack = strtolower( trim( (string) $field . ' ' . (string) $label ) );
        $value_l  = strtolower( trim( (string) $value ) );

        if ( false !== strpos( $haystack, 'email' ) || is_email( $value ) ) return 'email';
        if ( preg_match( '/phone|tel|mobile|cell|number|شماره|تلفن|موبایل/', $haystack ) || preg_match( '/^[+()\-\s0-9]{7,}$/', $value_l ) ) return 'phone';
        if ( preg_match( '/name|full_name|firstname|last_name|نام/', $haystack ) ) return 'name';
        if ( preg_match( '/company|business|clinic|شرکت|کسب/', $haystack ) ) return 'company';
        if ( preg_match( '/project|service|message|note|needs|goal|work|پروژه|خدمت|کار|نیاز|پیام/', $haystack ) ) return 'notes';
        return 'notes';
    }

    private function upsert_local_lead_fragment( $session_id, $field, $label, $value, $source = 'widget' ) {
        $session_id = sanitize_key( $session_id ? $session_id : 'session_' . wp_generate_uuid4() );
        $field      = sanitize_text_field( $field );
        $label      = sanitize_text_field( $label );
        $value      = mb_substr( sanitize_text_field( $value ), 0, 1000 );
        $source     = mb_substr( sanitize_text_field( $source ), 0, 100 );

        if ( '' === $value ) {
            return false;
        }

        $key   = $this->normalize_lead_field_key( $field, $label, $value );
        $id    = 'local_' . md5( $session_id );
        $leads = $this->get_local_leads();
        $found = false;

        foreach ( $leads as &$lead ) {
            if ( isset( $lead['id'] ) && $lead['id'] === $id ) {
                $found = true;
                $lead[ $key ] = 'notes' === $key && ! empty( $lead['notes'] ) ? mb_substr( trim( $lead['notes'] . "\n" . $value ), 0, 5000 ) : $value;
                $lead['updated_at'] = current_time( 'mysql' );
                $lead['source'] = $source ?: ( $lead['source'] ?? 'Widget local fallback' );
                break;
            }
        }
        unset( $lead );

        if ( ! $found ) {
            if ( ! $this->new_local_lead_allowed() ) {
                return false;
            }
            $leads[] = array(
                'id'         => $id,
                'created_at' => current_time( 'mysql' ),
                'updated_at' => current_time( 'mysql' ),
                'name'       => 'name' === $key ? $value : '',
                'email'      => 'email' === $key ? $value : '',
                'phone'      => 'phone' === $key ? $value : '',
                'company'    => 'company' === $key ? $value : '',
                'notes'      => 'notes' === $key ? $value : '',
                'source'     => $source ?: 'Widget local fallback',
                'session_id' => $session_id,
                'local'      => true,
            );
        }

        $this->save_local_leads( $leads );
        return $id;
    }

    /**
     * Upsert a full lead in one shot (name/email/phone/company/notes together),
     * keyed by session so it merges with any fragments already stored for the
     * same conversation. Only non-empty incoming fields overwrite existing ones.
     *
     * @return string Local lead id.
     */
    private function upsert_local_lead_complete( $session_id, $fields, $source = 'widget' ) {
        $session_id = sanitize_key( $session_id ? $session_id : 'session_' . wp_generate_uuid4() );
        $source     = mb_substr( sanitize_text_field( $source ), 0, 100 );
        $id         = 'local_' . md5( $session_id );

        $incoming = array();
        foreach ( array( 'name', 'email', 'phone', 'company', 'notes' ) as $k ) {
            $incoming[ $k ] = isset( $fields[ $k ] ) ? mb_substr( sanitize_text_field( $fields[ $k ] ), 0, 'notes' === $k ? 5000 : 200 ) : '';
        }

        $leads = $this->get_local_leads();
        $found = false;
        foreach ( $leads as &$lead ) {
            if ( isset( $lead['id'] ) && $lead['id'] === $id ) {
                $found = true;
                foreach ( $incoming as $k => $v ) {
                    if ( '' === $v ) { continue; }
                    if ( 'notes' === $k && ! empty( $lead['notes'] ) && false === strpos( $lead['notes'], $v ) ) {
                        $lead['notes'] = mb_substr( trim( $lead['notes'] . "\n" . $v ), 0, 5000 );
                    } else {
                        $lead[ $k ] = $v;
                    }
                }
                $lead['updated_at'] = current_time( 'mysql' );
                $lead['source']     = $source ?: ( $lead['source'] ?? 'Widget' );
                break;
            }
        }
        unset( $lead );

        if ( ! $found ) {
            if ( ! $this->new_local_lead_allowed() ) {
                return false;
            }
            $leads[] = array(
                'id'         => $id,
                'created_at' => current_time( 'mysql' ),
                'updated_at' => current_time( 'mysql' ),
                'name'       => $incoming['name'],
                'email'      => $incoming['email'],
                'phone'      => $incoming['phone'],
                'company'    => $incoming['company'],
                'notes'      => $incoming['notes'],
                'source'     => $source ?: 'Widget',
                'session_id' => $session_id,
                'local'      => true,
            );
        }

        $this->save_local_leads( $leads );
        return $id;
    }

    // ── Privacy (WordPress personal-data tooling) ─────────────────────────
    //
    // The only personal data this plugin keeps in the WordPress database is
    // smva_local_leads: contact details a visitor gave the agent. Recordings,
    // transcripts and summaries live on StudioMeta's servers, not here, so the
    // eraser below cannot reach them — it says so rather than reporting a
    // clean wipe it did not perform.

    /**
     * Suggested text for the site's privacy policy, shown to the admin on the
     * Privacy Settings screen for them to review and adopt.
     */
    public function add_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        // Worded from the owner's actual Save call audio setting, so the
        // suggested policy never claims recordings that are not made — or
        // leaves out ones that are.
        $kept = get_option( 'smva_record_audio', '0' ) === '1'
            ? esc_html__( 'Voice conversations are recorded and transcribed. Recordings are deleted 30 days after the call and transcripts after 90 days; a short AI summary of the call is kept until the site owner deletes it.', 'studiometa-voice-ai' )
            : esc_html__( 'Voice conversations are transcribed but not recorded: no audio is kept after the call. Transcripts are deleted 90 days after the call; a short AI summary of the call is kept until the site owner deletes it.', 'studiometa-voice-ai' );
        $content =
            '<p>' . esc_html__( 'This site uses a StudioMeta AI voice and chat agent. When a visitor talks or types to the agent, the conversation is sent to StudioMeta (api2.studiometa.io) so the agent can answer.', 'studiometa-voice-ai' ) . '</p>' .
            '<p>' . $kept . ' ' . esc_html__( 'Contact details a visitor gives the agent (such as a name, email address or phone number) are also stored on this site so the site owner can follow up.', 'studiometa-voice-ai' ) . '</p>' .
            '<p>' . esc_html__( 'If a visitor asks for something the agent cannot decide, the agent can pass the request to the site\'s staff. The request and the contact details given with it are stored on this site until the site owner deletes them, and are used only to answer it.', 'studiometa-voice-ai' ) . '</p>' .
            '<p>' . esc_html__( 'If a chat visitor asks to talk to a person and the site owner has connected a Telegram group, the request, the visitor\'s contact details and the conversation so far are sent to that group through Telegram, and the visitor\'s messages are relayed there while a staff member is chatting with them. Telegram\'s own privacy policy applies to messages in that group, and they stay there until the site owner deletes them.', 'studiometa-voice-ai' ) . '</p>' .
            '<p>' . esc_html__( 'If the site owner has turned on urgent alerts and a visitor or caller reports something urgent, their name and contact details, and on most sites a short description of the request, are sent to the owner\'s Telegram group and by text message through Twilio, and the owner\'s phone is called with the caller\'s number. Telegram\'s and Twilio\'s own privacy policies apply to those messages.', 'studiometa-voice-ai' ) . '</p>' .
            '<p>' . esc_html__( 'Visitor IP addresses, WordPress account names and passwords are not sent to StudioMeta.', 'studiometa-voice-ai' ) . '</p>';

        wp_add_privacy_policy_content( __( 'StudioMeta Voice AI', 'studiometa-voice-ai' ), $content );
    }

    public function register_privacy_exporter( $exporters ) {
        $exporters['studiometa-voice-ai'] = array(
            'exporter_friendly_name' => __( 'StudioMeta Voice AI', 'studiometa-voice-ai' ),
            'callback'               => array( $this, 'privacy_export_leads' ),
        );
        return $exporters;
    }

    public function register_privacy_eraser( $erasers ) {
        $erasers['studiometa-voice-ai'] = array(
            'eraser_friendly_name' => __( 'StudioMeta Voice AI', 'studiometa-voice-ai' ),
            'callback'             => array( $this, 'privacy_erase_leads' ),
        );
        return $erasers;
    }

    /**
     * Find stored leads belonging to an email address. Leads are capped at 200
     * rows in a single option, so everything is handled in one page and $page
     * is ignored.
     */
    private function find_leads_by_email( $email ) {
        $email = strtolower( trim( $email ) );
        if ( '' === $email ) {
            return array();
        }

        $matches = array();
        foreach ( $this->get_local_leads() as $lead ) {
            if ( isset( $lead['email'] ) && strtolower( trim( $lead['email'] ) ) === $email ) {
                $matches[] = $lead;
            }
        }
        return $matches;
    }

    public function privacy_export_leads( $email_address, $page = 1 ) {
        $export_items = array();

        $labels = array(
            'name'       => __( 'Name', 'studiometa-voice-ai' ),
            'email'      => __( 'Email', 'studiometa-voice-ai' ),
            'phone'      => __( 'Phone', 'studiometa-voice-ai' ),
            'company'    => __( 'Company', 'studiometa-voice-ai' ),
            'notes'      => __( 'Notes', 'studiometa-voice-ai' ),
            'source'     => __( 'Captured by', 'studiometa-voice-ai' ),
            'created_at' => __( 'First seen', 'studiometa-voice-ai' ),
            'updated_at' => __( 'Last updated', 'studiometa-voice-ai' ),
        );

        foreach ( $this->find_leads_by_email( $email_address ) as $lead ) {
            $data = array();
            foreach ( $labels as $key => $label ) {
                if ( ! empty( $lead[ $key ] ) ) {
                    $data[] = array( 'name' => $label, 'value' => $lead[ $key ] );
                }
            }
            if ( ! $data ) {
                continue;
            }

            $export_items[] = array(
                'group_id'    => 'smva-leads',
                'group_label' => __( 'Voice AI conversations', 'studiometa-voice-ai' ),
                'item_id'     => 'smva-lead-' . ( isset( $lead['id'] ) ? $lead['id'] : md5( wp_json_encode( $lead ) ) ),
                'data'        => $data,
            );
        }

        return array( 'data' => $export_items, 'done' => true );
    }

    public function privacy_erase_leads( $email_address, $page = 1 ) {
        $email   = strtolower( trim( $email_address ) );
        $removed = 0;

        if ( '' !== $email ) {
            $leads = $this->get_local_leads();
            $kept  = array();
            foreach ( $leads as $lead ) {
                if ( isset( $lead['email'] ) && strtolower( trim( $lead['email'] ) ) === $email ) {
                    $removed++;
                    continue;
                }
                $kept[] = $lead;
            }
            if ( $removed > 0 ) {
                $this->save_local_leads( $kept );
            }
        }

        $messages = array();
        if ( $removed > 0 ) {
            $messages[] = __( 'Conversation recordings, transcripts and summaries are held on StudioMeta\'s servers and were not removed by this request. Ask StudioMeta to delete them.', 'studiometa-voice-ai' );
        }

        return array(
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => $messages,
            'done'           => true,
        );
    }

    /**
     * Email the site owner about a newly captured lead. Runs from the deferred
     * 'smva_lead_notify_event' cron event so the name/phone/email fragment burst
     * has coalesced into one complete record. Sends at most one email per lead
     * (tracked via a 'notified_at' marker on the stored lead) and only when the
     * lead carries a reachable contact channel (email or phone).
     *
     * @param string $lead_id Local lead id (e.g. "local_<md5>").
     */
    public function maybe_notify_owner_of_lead( $lead_id ) {
        if ( get_option( 'smva_lead_email_notify', '1' ) !== '1' ) {
            return;
        }

        $lead_id = sanitize_text_field( $lead_id );
        $leads   = $this->get_local_leads();

        $target = null;
        $index  = null;
        foreach ( $leads as $i => $lead ) {
            if ( isset( $lead['id'] ) && $lead['id'] === $lead_id ) {
                $target = $lead;
                $index  = $i;
                break;
            }
        }

        if ( null === $target ) {
            return;
        }
        // Already emailed for this lead — never send twice.
        if ( ! empty( $target['notified_at'] ) ) {
            return;
        }

        $email   = isset( $target['email'] ) ? trim( (string) $target['email'] ) : '';
        $phone   = isset( $target['phone'] ) ? trim( (string) $target['phone'] ) : '';
        $request = isset( $target['notes'] ) ? trim( (string) $target['notes'] ) : '';
        // Only notify for a "valuable" lead: one we can reply to (email or phone)
        // AND that carries an actual request. This prevents a premature email on a
        // bare greeting/introduction with no stated question — the notification
        // fires once the visitor has said what they want.
        if ( '' === $email && '' === $phone ) {
            return;
        }
        if ( '' === $request ) {
            return;
        }

        // Hourly ceiling so a scripted flood of sessions cannot mail-bomb the owner.
        $cap_key = 'smva_lead_notify_count_' . gmdate( 'YmdH' );
        $sent    = (int) get_transient( $cap_key );
        if ( $sent >= 50 ) {
            return;
        }

        $to = sanitize_email( get_option( 'smva_lead_email_to', '' ) );
        if ( ! is_email( $to ) ) {
            $to = get_option( 'admin_email', '' );
        }
        if ( ! is_email( $to ) ) {
            return;
        }

        $site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $name      = isset( $target['name'] ) ? trim( (string) $target['name'] ) : '';
        $company   = isset( $target['company'] ) ? trim( (string) $target['company'] ) : '';
        $notes     = isset( $target['notes'] ) ? trim( (string) $target['notes'] ) : '';
        $source    = isset( $target['source'] ) ? trim( (string) $target['source'] ) : '';
        $when      = isset( $target['created_at'] ) ? (string) $target['created_at'] : current_time( 'mysql' );

        /* translators: %s: website name */
        $subject = sprintf( __( 'New lead from %s', 'studiometa-voice-ai' ), $site_name );

        $lines = array();
        $lines[] = __( 'A visitor asked to be contacted through your Voice AI assistant.', 'studiometa-voice-ai' );
        $lines[] = '';
        $lines[] = __( 'Their request:', 'studiometa-voice-ai' );
        $lines[] = $notes;
        $lines[] = '';
        $lines[] = __( 'Contact details:', 'studiometa-voice-ai' );
        if ( '' !== $name )    { $lines[] = __( 'Name:', 'studiometa-voice-ai' ) . '    ' . $name; }
        if ( '' !== $email )   { $lines[] = __( 'Email:', 'studiometa-voice-ai' ) . '   ' . $email; }
        if ( '' !== $phone )   { $lines[] = __( 'Phone:', 'studiometa-voice-ai' ) . '   ' . $phone; }
        if ( '' !== $company ) { $lines[] = __( 'Company:', 'studiometa-voice-ai' ) . ' ' . $company; }
        $lines[] = '';
        if ( '' !== $source )  { $lines[] = __( 'Source:', 'studiometa-voice-ai' ) . '  ' . $source; }
        $lines[] = __( 'Received:', 'studiometa-voice-ai' ) . ' ' . $when;
        $lines[] = '';
        $lines[] = __( 'View all leads:', 'studiometa-voice-ai' ) . ' ' . admin_url( 'admin.php?page=smva&tab=leads' );

        $body = implode( "\n", $lines );
        $sent_ok = wp_mail( $to, $subject, $body );

        if ( $sent_ok ) {
            set_transient( $cap_key, $sent + 1, HOUR_IN_SECONDS );
            // Mark the lead so we never email about it again.
            $leads[ $index ]['notified_at'] = current_time( 'mysql' );
            $this->save_local_leads( $leads );
        }
    }

    /**
     * Gutenberg block so the widget can be placed inline via the block
     * inserter, not just the [smva_widget] shortcode.
     */
    public function load_textdomain() {
        // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- the Persian translation ships in this plugin's own languages/ folder, which WordPress's automatic loading does not look in.
        load_plugin_textdomain( 'studiometa-voice-ai', false, dirname( plugin_basename( SMVA_PATH . 'studiometa-voice-ai.php' ) ) . '/languages' );
    }

    public function register_block() {
        register_block_type( SMVA_PATH . 'blocks/widget' );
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
        add_action( 'wp_ajax_smva_save_agent',         array( $this, 'ajax_save_agent' ) );
        add_action( 'wp_ajax_smva_discover_urls',      array( $this, 'ajax_discover_urls' ) );
        add_action( 'wp_ajax_smva_build_kb_from_urls', array( $this, 'ajax_build_kb_from_urls' ) );
        add_action( 'wp_ajax_smva_optimize_agent',     array( $this, 'ajax_optimize_agent' ) );
        add_action( 'wp_ajax_smva_suggest_questions',  array( $this, 'ajax_suggest_questions' ) );
        add_action( 'wp_ajax_smva_refresh_quota',      array( $this, 'ajax_refresh_quota' ) );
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
        add_option( 'smva_license_key', '' );
        add_option( 'smva_internal_token', '' );
        add_option( 'smva_plan', '' );
        add_option( 'smva_widget_color', '#2563eb' );
        add_option( 'smva_widget_position', 'bottom-right' );
        add_option( 'smva_widget_style', 'fab' );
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
            ) ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) ) {
            return array(
                'success' => false,
                'error'   => 'connection_error',
                'message' => 'Could not reach the licensing server. Please try again.',
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 || empty( $data['internal_token'] ) ) {
            return array(
                'success' => false,
                'error'   => $data['error'] ?? 'activation_failed',
                'message' => $data['message'] ?? 'Could not activate trial.',
            );
        }

        update_option( 'smva_license_key',    $data['license_key'] ?? '' );
        update_option( 'smva_internal_token', $data['internal_token'] );
        delete_option( 'smva_uninstalled_at' );
        update_option( 'smva_plan',           $data['plan'] ?? 'trial' );
        update_option( 'smva_trial_attempted', '1' );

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

        if ( is_wp_error( $r ) ) return;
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

        // Restore greeting
        if ( ! empty( $agent['first_message'] ) && is_scalar( $agent['first_message'] ) ) {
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

    public function maybe_retry_trial_activation() {
        // If we have a token, just make sure quota cache is fresh
        if ( get_option( 'smva_internal_token', '' ) ) {
            // Refresh quota cache if it's empty (e.g. after reinstall)
            $cached = get_transient( $this->quota_cache_key() );
            if ( empty( $cached ) ) {
                $this->get_quota_status( true ); // force refresh
            }
            // Sync settings from backend if not done yet (e.g. after reinstall)
            if ( get_option( 'smva_synced_from_backend', '0' ) !== '1' ) {
                $this->sync_settings_from_backend();
            }
            return;
        }
        // No token yet: wait for an explicit admin action to start the free trial.
        return;
    }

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

    // ── Admin Notices ───────────────────────────────────────────────────────

    public function maybe_trial_notice() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        // ── Site replaced notice (highest priority) ──
        if ( get_option( 'smva_site_replaced_notice', '0' ) === '1' ) {
            $msg = get_option( 'smva_site_replaced_message', '' );
            ?>
            <div class="notice notice-error" style="border-left-color:#dc2626">
                <p>
                    <strong>⚠ StudioMeta AI: Widget disabled on this site</strong><br>
                    <?php echo esc_html( $msg ?: 'This license is now active on a different site. The widget has been disabled here.' ); ?>
                </p>
                <p>
                    <button id="smva-reactivate-here-btn" class="button button-primary">Reactivate on this site</button>
                    <a href="<?php echo esc_url( SMVA_PRICING_URL ); ?>" target="_blank" class="button">Buy another license</a>
                    <span id="smva-reactivate-msg" style="margin-left:10px;font-style:italic;color:#6b7280"></span>
                </p>
            </div>

            <?php
            return; // Don't show trial notice on top
        }

        if ( get_option( 'smva_trial_notice_dismissed', '0' ) === '1' ) return;

        $plan = get_option( 'smva_plan', '' );
        if ( $plan !== 'trial' ) return;

        $quota = $this->get_quota_status();
        if ( empty( $quota ) || ! empty( $quota['error'] ) ) return;

        $voice_left = max( 0, ( $quota['voice_minutes_limit'] ?? 0 ) - ( $quota['voice_minutes_used'] ?? 0 ) );
        $chat_left  = max( 0, ( $quota['chat_messages_limit'] ?? 0 ) - ( $quota['chat_messages_used'] ?? 0 ) );
        ?>
        <div class="notice notice-info is-dismissible" id="smva-trial-notice" style="border-left-color:#2563eb">
            <p>
                <strong>🎉 StudioMeta AI Trial Active</strong> —
                You have <strong><?php echo number_format( $voice_left, 1 ); ?> voice minutes</strong>
                and <strong><?php echo intval( $chat_left ); ?> chat messages</strong> remaining.
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=smva&tab=license' ) ); ?>" class="button button-primary" style="margin-left:8px">⬆ Upgrade Plan</a>
            </p>

        </div>
        <?php
        $this->print_notice_dismiss_js();
    }

    public function ajax_dismiss_trial_notice() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        update_option( 'smva_trial_notice_dismissed', '1' );
        wp_send_json_success();
    }

    /**
     * Gentle, one-time "leave a review" nudge in the admin.
     *
     * Only shown to admins of an active install, and only after the install
     * has been active for a while (so we never ask someone who just installed
     * the plugin). It never stacks on the site-replaced error, and it can be
     * snoozed (remind later) or dismissed for good.
     */
    public function maybe_review_notice() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        // Only ask active installs, and never on top of the site-replaced error.
        if ( empty( get_option( 'smva_internal_token', '' ) ) ) return;
        if ( get_option( 'smva_site_replaced_notice', '0' ) === '1' ) return;
        if ( get_option( 'smva_review_notice_dismissed', '0' ) === '1' ) return;

        // Anchor the countdown the first time we see this install active
        // (also covers installs that predate this feature).
        $first_seen = (int) get_option( 'smva_review_first_seen', 0 );
        if ( $first_seen <= 0 ) {
            $first_seen = time();
            update_option( 'smva_review_first_seen', $first_seen, false );
        }

        $snooze_until = (int) get_option( 'smva_review_notice_next', 0 );
        $due          = $snooze_until > 0 ? $snooze_until : ( $first_seen + ( 7 * DAY_IN_SECONDS ) );
        if ( time() < $due ) return;

        $review_url = 'https://wordpress.org/support/plugin/studiometa-voice-ai/reviews/#new-post';
        ?>
        <div class="notice notice-info is-dismissible" id="smva-review-notice" style="border-left-color:#f59e0b">
            <p>
                <strong>⭐ Enjoying StudioMeta Voice AI?</strong>
                If the widget is helping your visitors, a quick five-star review would mean a lot — and it helps other site owners discover it.
            </p>
            <p>
                <a href="<?php echo esc_url( $review_url ); ?>" target="_blank" rel="noopener" class="button button-primary" id="smva-review-yes">★ Leave a 5-star review</a>
                <button type="button" class="button" id="smva-review-done">I already did</button>
                <span style="margin-left:6px;color:#6b7280;font-style:italic">or dismiss to be reminded later</span>
            </p>
        </div>
        <?php
        $this->print_notice_dismiss_js();
    }

    /**
     * Wire up the notice buttons on admin pages that are not ours.
     *
     * Both admin notices render on every admin screen, but admin.js — which
     * carries their click handlers — is only enqueued on the plugin's own
     * pages. Everywhere else the buttons were inert: "I already did" did
     * nothing, and the X only hid the notice for that one pageview because
     * the snooze was never recorded, so it came straight back on the next
     * page load. This prints the same handlers standalone when admin.js is
     * absent, so a dismissal always sticks.
     */
    private function print_notice_dismiss_js() {
        if ( $this->notice_js_printed ) return;
        if ( wp_script_is( 'smva-admin', 'enqueued' ) ) return; // admin.js already handles it
        $this->notice_js_printed = true;

        $data = wp_json_encode( array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'smva_nonce' ),
        ) );

        $js = 'var d=' . $data . ';' . <<<'JS'
function send(action, mode){
  var body = new URLSearchParams({action: action, nonce: d.nonce});
  if (mode) { body.append('mode', mode); }
  fetch(d.ajaxUrl, {method:'POST', credentials:'same-origin', body: body});
}
var r = document.getElementById('smva-review-notice');
if (r) {
  var yes = document.getElementById('smva-review-yes');
  if (yes) yes.addEventListener('click', function(){ send('smva_dismiss_review_notice','done'); });
  var done = document.getElementById('smva-review-done');
  if (done) done.addEventListener('click', function(){
    send('smva_dismiss_review_notice','done');
    r.style.display = 'none';
  });
  r.addEventListener('click', function(e){
    if (e.target.closest && e.target.closest('.notice-dismiss')) {
      send('smva_dismiss_review_notice','later');
    }
  });
}
var t = document.getElementById('smva-trial-notice');
if (t) {
  t.addEventListener('click', function(e){
    if (e.target.closest && e.target.closest('.notice-dismiss')) {
      send('smva_dismiss_trial_notice');
    }
  });
}
JS;

        wp_print_inline_script_tag( $js );
    }

    public function ajax_dismiss_review_notice() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'later';
        if ( 'done' === $mode ) {
            // Clicked the review button or "I already did" — never ask again.
            update_option( 'smva_review_notice_dismissed', '1' );
        } else {
            // Plain dismiss (X) — remind again in a week.
            update_option( 'smva_review_notice_next', time() + ( 7 * DAY_IN_SECONDS ), false );
        }
        wp_send_json_success();
    }

    public function ajax_start_trial() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        if ( get_option( 'smva_internal_token', '' ) ) {
            wp_send_json_success( array( 'message' => 'Trial is already active.', 'reload' => true ) );
        }

        $result = $this->auto_trial_activate();

        // auto_trial_activate() signals success either as boolean true or as an
        // array with a truthy 'success' key — accept both, otherwise a genuinely
        // activated trial gets reported to the user as a connection failure.
        $succeeded = ( true === $result ) || ( is_array( $result ) && ! empty( $result['success'] ) );
        if ( $succeeded ) {
            wp_send_json_success( array( 'message' => '✓ Free trial activated.', 'reload' => true ) );
        }
        $error   = is_array( $result ) ? ( $result['error'] ?? '' ) : '';
        $message = is_array( $result ) ? ( $result['message'] ?? '' ) : '';
        if ( $error === 'trial_exists' ) {
            wp_send_json_error( array(
                'message' => '⚠️ A free trial has already been used for this domain. To continue, please <a href="' . esc_url( SMVA_PRICING_URL ) . '" target="_blank">purchase a plan</a> and enter your license key below.',
                'code'    => 'trial_exists',
            ) );
        }
        wp_send_json_error( array( 'message' => $message ?: 'Could not reach the licensing server. Please try again or enter a license key.' ) );
    }

    // ── Admin Menu ──────────────────────────────────────────────────────────

    public function admin_menu() {
        add_menu_page(
            'Voice AI',
            'Voice AI',
            'manage_options',
            'smva',
            array( $this, 'page_main' ),
            'dashicons-microphone',
            58
        );
    }

    public function admin_assets( $hook ) {
        // The dashboard widget needs only the week view, not the whole admin app.
        if ( 'index.php' === $hook && $this->can_view_schedule() ) {
            $this->enqueue_schedule_assets();
            return;
        }
        if ( strpos( $hook, 'smva' ) === false ) return;
        wp_enqueue_media();
        $this->enqueue_schedule_assets();
        wp_enqueue_style( 'smva-admin',  SMVA_URL . 'assets/admin.css', array( 'smva-schedule' ), SMVA_VERSION );
        // Hide WP footer and adjust layout on plugin page
        $screen = get_current_screen();
        if ( $screen && $screen->id === 'toplevel_page_smva' ) {
            wp_add_inline_style( 'smva-admin', '#wpfooter{display:none!important}#wpcontent{padding-bottom:0!important}' );
        }
        wp_enqueue_script( 'smva-admin', SMVA_URL . 'assets/admin.js',  array( 'jquery', 'smva-schedule' ), SMVA_VERSION, true );
        // Guided setup. Its markup and data are on the dashboard only; elsewhere the script finds nothing and returns.
        wp_enqueue_script( 'smva-onboarding', SMVA_URL . 'assets/onboarding.js', array( 'jquery', 'smva-admin' ), SMVA_VERSION, true );
        $smva_admin_timezone = get_option( 'smva_agent_timezone', '' );
        if ( empty( $smva_admin_timezone ) ) {
            $smva_admin_timezone = wp_timezone_string();
        }
        wp_localize_script( 'smva-admin', 'smvaAdmin', array(
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => esc_attr( wp_create_nonce( 'smva_nonce' ) ),
            'apiUrl'        => SMVA_API_URL,
            'pricingUrl'    => SMVA_PRICING_URL,
            'siteUrl'       => get_site_url(),
            'timezone'      => $smva_admin_timezone ?: 'UTC',
            'dateRangeDays' => 30,
            // The quota poller compares these to decide whether an upgrade has
            // landed and the page needs reloading. It guarded on window.smvaPlan
            // before, which was never assigned, so the check never fired.
            'plan'          => get_option( 'smva_plan', '' ),
            'engine'        => get_option( 'smva_engine', '' ),
            // Train My Agent hands this to the optimizer as the prompt to
            // improve, so a clinic's trained prompt starts from a clinic's
            // framing instead of from nothing. Empty until a type is chosen.
            'starterPrompt' => SMVA_Business_Presets::prompt( get_option( 'smva_business_type', '' ), get_option( 'smva_business_name', '' ) ),
            // admin.js resets a button's own label after every save/request —
            // without these, that reset would silently overwrite the translated
            // label PHP already rendered with a hardcoded English string.
            'i18n'          => array(
                'connectionError'          => __( 'Connection error.', 'studiometa-voice-ai' ),
                'saving'                   => __( 'Saving...', 'studiometa-voice-ai' ),
                'activate'                 => __( 'Activate', 'studiometa-voice-ai' ),
                'startFreeTrial'           => __( 'Start Free Trial', 'studiometa-voice-ai' ),
                'refresh'                  => __( 'Refresh', 'studiometa-voice-ai' ),
                'saveGeneralSettings'      => __( 'Save General Settings', 'studiometa-voice-ai' ),
                'saveWidgetSettings'       => __( 'Save Widget Settings', 'studiometa-voice-ai' ),
                'saveNotificationSettings' => __( 'Save Notification Settings', 'studiometa-voice-ai' ),
                'saveWebhookUrl'           => __( 'Save Webhook URL', 'studiometa-voice-ai' ),
                'saveQuickActionButtons'   => __( 'Save Quick Action Buttons', 'studiometa-voice-ai' ),
                'saveNavLinks'             => __( 'Save Smart Navigation', 'studiometa-voice-ai' ),
                'saveTool'                 => __( 'Save Tool', 'studiometa-voice-ai' ),
                'saveSyncTools'            => __( 'Save & Sync Tools', 'studiometa-voice-ai' ),
                'runCheck'                 => __( 'Run Check', 'studiometa-voice-ai' ),
                'infodocEmpty'             => __( 'Nothing yet. Until you add something, the agent will not offer to email anyone.', 'studiometa-voice-ai' ),
                'updateTool'               => __( 'Update Tool', 'studiometa-voice-ai' ),
                'selectArrow'              => __( 'Select →', 'studiometa-voice-ai' ),
                /* translators: %s: IANA timezone name, e.g. "America/Toronto" */
                'timezoneLabel'            => __( 'Timezone: %s', 'studiometa-voice-ai' ),
                /* translators: %d: number of days */
                'showingLastDays'          => __( 'Showing last %d days by default', 'studiometa-voice-ai' ),

                // Appointments -> the Address field, which means a different
                // thing per meeting type and is relabelled by admin.js as the
                // owner switches. PHP renders the resting label; every other
                // state comes from here, so without these the field would drop
                // back to English the moment it was touched.
                'apptAddress'              => __( 'Address', 'studiometa-voice-ai' ),
                'apptAddressPh'            => __( 'e.g. 12 High Street, Toronto', 'studiometa-voice-ai' ),
                'apptAddressHint'          => __( 'Required. This is what the agent tells the visitor and what goes on the calendar event.', 'studiometa-voice-ai' ),
                'apptJoinLink'             => __( 'Fallback joining link', 'studiometa-voice-ai' ),
                'apptJoinLinkPh'           => __( 'e.g. https://zoom.us/j/your-room', 'studiometa-voice-ai' ),
                'apptJoinLinkHint'         => __( 'Optional. With a calendar connected below, a Google Meet link is created per appointment and used instead of this.', 'studiometa-voice-ai' ),
                'apptLocation'             => __( 'Location', 'studiometa-voice-ai' ),
                'apptLocationPh'           => __( 'Not needed for phone appointments', 'studiometa-voice-ai' ),
                'apptLocationHint'         => __( 'Nothing to fill in — the business calls the visitor on the number they leave.', 'studiometa-voice-ai' ),
                'apptServiceName'          => __( 'Service, e.g. Haircut', 'studiometa-voice-ai' ),
                'apptMinutes'              => __( 'Minutes', 'studiometa-voice-ai' ),
                'apptMin'                  => __( 'min', 'studiometa-voice-ai' ),
                'apptPrice'                => __( 'Price, e.g. $40', 'studiometa-voice-ai' ),
                'apptStaffName'            => __( 'Name, e.g. Andre', 'studiometa-voice-ai' ),
                'apptStaffServices'        => __( 'Services they do (empty = all)', 'studiometa-voice-ai' ),
                'apptStaffAbout'           => __( 'About, e.g. colour specialist, 10 years', 'studiometa-voice-ai' ),
                'apptAddonName'            => __( 'Add-on, e.g. Deep conditioning', 'studiometa-voice-ai' ),
                'apptAddonServices'        => __( 'With services (empty = all)', 'studiometa-voice-ai' ),
                'remove'                   => __( 'Remove', 'studiometa-voice-ai' ),
                'day_mon'                  => __( 'Mon', 'studiometa-voice-ai' ),
                'day_tue'                  => __( 'Tue', 'studiometa-voice-ai' ),
                'day_wed'                  => __( 'Wed', 'studiometa-voice-ai' ),
                'day_thu'                  => __( 'Thu', 'studiometa-voice-ai' ),
                'day_fri'                  => __( 'Fri', 'studiometa-voice-ai' ),
                'day_sat'                  => __( 'Sat', 'studiometa-voice-ai' ),
                'day_sun'                  => __( 'Sun', 'studiometa-voice-ai' ),

                // Dashboard → Results.
                'resChat'                  => __( 'Chat', 'studiometa-voice-ai' ),
                'resVoice'                 => __( 'Voice', 'studiometa-voice-ai' ),
                'resPhone'                 => __( 'Phone', 'studiometa-voice-ai' ),
                'resBooked'                => __( 'Appointments booked', 'studiometa-voice-ai' ),
                'resMoved'                 => __( 'Kept by moving', 'studiometa-voice-ai' ),
                'resMovedSub'              => __( 'Would-be cancellations rebooked', 'studiometa-voice-ai' ),
                'resCancelled'             => __( 'Cancelled', 'studiometa-voice-ai' ),
                'resUpcoming'              => __( 'Upcoming', 'studiometa-voice-ai' ),
                'resUpcomingSub'           => __( 'Appointments still ahead', 'studiometa-voice-ai' ),
                'resConversations'         => __( 'Conversations', 'studiometa-voice-ai' ),
                'resLeads'                 => __( 'Leads captured', 'studiometa-voice-ai' ),
                'resRequests'              => __( 'Requests to your team', 'studiometa-voice-ai' ),
                'resTexts'                 => __( 'Text reminders sent', 'studiometa-voice-ai' ),
                'resCalls'                 => __( 'Confirmation calls', 'studiometa-voice-ai' ),
                'resConfirmed'             => __( 'confirmed', 'studiometa-voice-ai' ),
                'resAddons'                => __( 'Bookings with an add-on', 'studiometa-voice-ai' ),
                'resUnavailable'           => __( 'Results are unavailable right now.', 'studiometa-voice-ai' ),
                'resNoBackend'             => __( 'Booking and conversation numbers could not be loaded. Check your license under License.', 'studiometa-voice-ai' ),
                'resNoShows'               => __( 'No-shows', 'studiometa-voice-ai' ),
                'resNoShowRate'            => __( 'of past appointments', 'studiometa-voice-ai' ),

                // Appointments → list.
                'apptListEmpty'            => __( 'No appointments in the last 30 days or coming up.', 'studiometa-voice-ai' ),
                'apptListError'            => __( 'Could not load appointments.', 'studiometa-voice-ai' ),
                'apptUpcoming'             => __( 'Upcoming', 'studiometa-voice-ai' ),
                'apptPast'                 => __( 'Past', 'studiometa-voice-ai' ),
                'apptNoShow'               => __( 'No-show', 'studiometa-voice-ai' ),
                'apptMarkNoShow'           => __( 'Mark no-show', 'studiometa-voice-ai' ),
                'apptUndo'                 => __( 'Undo', 'studiometa-voice-ai' ),
                'apptWith'                 => __( 'with', 'studiometa-voice-ai' ),
                'apptCount'                => __( 'appointments', 'studiometa-voice-ai' ),
                'previewClosed'            => __( 'Closed', 'studiometa-voice-ai' ),
                'previewOpen'              => __( 'open', 'studiometa-voice-ai' ),
                'previewFull'              => __( 'Fully booked', 'studiometa-voice-ai' ),
                'previewOpenSlot'          => __( 'Open', 'studiometa-voice-ai' ),
                'previewBooked'            => __( 'Booked', 'studiometa-voice-ai' ),
                'previewAllStaff'          => __( 'All staff', 'studiometa-voice-ai' ),
                'previewSomeFree'          => __( 'Some staff free', 'studiometa-voice-ai' ),
                'previewDayOff'            => __( 'Day off', 'studiometa-voice-ai' ),

                // Staff Requests tab.
                'rqConfirmDisable'         => __( 'Turn off staff requests? The assistant will stop passing requests to your team. Requests already recorded are kept.', 'studiometa-voice-ai' ),
                'rqConfirmEmail'           => __( 'Send this reply to the visitor by email and close the request?', 'studiometa-voice-ai' ),
                'rqLoading'                => __( 'Loading…', 'studiometa-voice-ai' ),
                'rqNoTranscript'           => __( 'No transcript is stored for this conversation. Typed chats are listed under Chat History.', 'studiometa-voice-ai' ),
                'rqTranscriptFailed'       => __( 'Could not load the conversation.', 'studiometa-voice-ai' ),
                'rqVisitor'                => __( 'Visitor', 'studiometa-voice-ai' ),
                'rqAssistant'              => __( 'Assistant', 'studiometa-voice-ai' ),
                'rqError'                  => __( 'Something went wrong. Please try again.', 'studiometa-voice-ai' ),
                'rqConfirmDelete'          => __( 'Delete this request and the visitor\'s contact details for good? This cannot be undone.', 'studiometa-voice-ai' ),
                'hoConnected'              => __( 'Connected', 'studiometa-voice-ai' ),
                'hoNotConnected'           => __( 'Not connected', 'studiometa-voice-ai' ),
                'hoUnavailable'            => __( 'Unavailable', 'studiometa-voice-ai' ),
                'hoUnavailableText'        => __( 'Live chat with your team is not available right now.', 'studiometa-voice-ai' ),
                /* translators: %s: the bot's Telegram username */
                'hoAdd'                    => __( 'Add @%s to a group', 'studiometa-voice-ai' ),
                'hoCopied'                 => __( 'Copied', 'studiometa-voice-ai' ),
                'hoLinkedNow'              => __( 'Connected. Try it: open the chat on your website and ask to talk to someone.', 'studiometa-voice-ai' ),
                'hoExpired'                => __( 'The code expired. Click "Connect a Telegram group" for a new one.', 'studiometa-voice-ai' ),
                'hoConfirmUnlink'          => __( 'Disconnect this group? Visitors who ask for a person will have their request saved here instead.', 'studiometa-voice-ai' ),
                'apptAddressRequired'      => __( 'Add the address visitors should come to, or change the meeting type.', 'studiometa-voice-ai' ),
                'saved'                    => __( 'Saved.', 'studiometa-voice-ai' ),

                // Business type picker (setup wizard).
                /* translators: %s: business type, e.g. "Dental clinic" */
                'presetReviewTitle'        => __( 'Suggested settings for %s', 'studiometa-voice-ai' ),
                'presetChecking'           => __( 'Checking your current settings…', 'studiometa-voice-ai' ),
                'presetNow'                => __( 'Now', 'studiometa-voice-ai' ),
                'presetNew'                => __( 'New', 'studiometa-voice-ai' ),
                'presetNone'               => __( '(none)', 'studiometa-voice-ai' ),
                'presetYours'              => __( 'You set this yourself. Tick it to replace it.', 'studiometa-voice-ai' ),
                'presetMatches'            => __( 'Your other settings already match. Only the business type will be saved.', 'studiometa-voice-ai' ),
                'presetSaveOnly'           => __( 'Save business type', 'studiometa-voice-ai' ),
                /* translators: %d: number of ticked changes */
                'presetApplyN'             => __( 'Save and apply %d selected', 'studiometa-voice-ai' ),
                'presetDone'               => __( 'Saved. Reloading…', 'studiometa-voice-ai' ),
                'presetOk'                 => __( 'OK', 'studiometa-voice-ai' ),
                'couldNotSave'             => __( 'Could not save.', 'studiometa-voice-ai' ),
                'networkErrorRetry'        => __( 'Network error. Please try again.', 'studiometa-voice-ai' ),
                'saveWorkingHours'         => __( 'Save Working Hours', 'studiometa-voice-ai' ),

                // Integrations -> the parts of the tab JavaScript builds: the
                // transfer-department editor, the confirm dialogs, and the
                // labels swapped in while a request is in flight.
                'connected'                => __( 'Connected', 'studiometa-voice-ai' ),
                'connect'                  => __( 'Connect', 'studiometa-voice-ai' ),
                'disconnect'               => __( 'Disconnect', 'studiometa-voice-ai' ),
                'disconnecting'            => __( 'Disconnecting...', 'studiometa-voice-ai' ),
                'verifying'                => __( 'Verifying...', 'studiometa-voice-ai' ),
                'confirmDisconnectHubspot' => __( 'Disconnect HubSpot? Leads will no longer sync automatically.', 'studiometa-voice-ai' ),
                'confirmDisconnectPhone'   => __( 'Disconnect this number? Calls to it will no longer be answered by your agent.', 'studiometa-voice-ai' ),
                'confirmDisconnectGcal'    => __( 'Disconnect Google Calendar? Booking will keep working from your working hours alone.', 'studiometa-voice-ai' ),
                'noDepartments'            => __( 'No departments yet. Add one to let the agent transfer callers.', 'studiometa-voice-ai' ),
                /* translators: %s: the name of the connected Telegram group */
                'urgentTelegramOn'         => __( 'Telegram: posts to %s', 'studiometa-voice-ai' ),
                'urgentTelegramOff'        => __( 'Telegram: not connected. Connect a group under Voice AI → Staff Requests.', 'studiometa-voice-ai' ),
                'urgentPhoneOn'            => __( 'Call and text: ready', 'studiometa-voice-ai' ),
                'urgentPhoneNoNumber'      => __( 'Call and text: enter an on-call number below.', 'studiometa-voice-ai' ),
                'urgentPhoneNoTwilio'      => __( 'Call and text: connect your Twilio number above first.', 'studiometa-voice-ai' ),
                'urgentBadNumber'          => __( 'Enter the on-call number in E.164 format, e.g. +15551234567.', 'studiometa-voice-ai' ),
                'urgentSaved'              => __( 'Urgent alert settings saved.', 'studiometa-voice-ai' ),
                'urgentSaveFirst'          => __( 'Save your changes first, then send a test.', 'studiometa-voice-ai' ),
                'urgentSending'            => __( 'Sending a real test alert…', 'studiometa-voice-ai' ),
                'urgentResultSent'         => __( 'sent', 'studiometa-voice-ai' ),
                'urgentResultFailed'       => __( 'FAILED', 'studiometa-voice-ai' ),
                'urgentResultNotSetUp'     => __( 'not set up', 'studiometa-voice-ai' ),
                'urgentChannelTelegram'    => __( 'Telegram', 'studiometa-voice-ai' ),
                'urgentChannelCall'        => __( 'Call', 'studiometa-voice-ai' ),
                'urgentChannelText'        => __( 'Text', 'studiometa-voice-ai' ),
                'urgentCouldNotLoad'       => __( 'Could not load these settings. Reload the page to try again.', 'studiometa-voice-ai' ),
                'leadAlertSent'            => __( 'Alert sent', 'studiometa-voice-ai' ),
                'leadAlertFailed'          => __( 'Alert failed', 'studiometa-voice-ai' ),
                'leadAlertFailedHelp'      => __( 'This lead was marked urgent, but no alert could be confirmed. Call them back as soon as you can.', 'studiometa-voice-ai' ),
                'newDepartment'            => __( 'New department', 'studiometa-voice-ai' ),
                'remove'                   => __( 'Remove', 'studiometa-voice-ai' ),
                'department'               => __( 'Department', 'studiometa-voice-ai' ),
                'departmentPh'             => __( 'Sales', 'studiometa-voice-ai' ),
                'phoneNumber'              => __( 'Phone number', 'studiometa-voice-ai' ),
                'whenToTransfer'           => __( 'When to transfer here', 'studiometa-voice-ai' ),
                'whenToTransferPh'         => __( 'pricing, quotes, new orders', 'studiometa-voice-ai' ),
                'hoursOptional'            => __( 'Hours (optional)', 'studiometa-voice-ai' ),
                'hoursOptionalPh'          => __( 'Mon-Fri 9-5', 'studiometa-voice-ai' ),
                'savingEllipsis'           => __( 'Saving…', 'studiometa-voice-ai' ),

                // Feedback card (Health tab).
                'feedbackTooShort'         => __( 'Please describe it in a little more detail.', 'studiometa-voice-ai' ),
                'feedbackSent'             => __( 'Thank you — your message is on its way.', 'studiometa-voice-ai' ),
                'couldNotSend'             => __( 'Could not send your message.', 'studiometa-voice-ai' ),
            ),
        ) );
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

        // Load in the footer and defer parsing so the 173 KB widget never blocks
        // first paint. `strategy` needs WP 6.3+; fall back to the plain footer
        // enqueue below that.
        global $wp_version;
        if ( version_compare( $wp_version, '6.3', '>=' ) ) {
            wp_enqueue_script( 'smva-widget', SMVA_URL . 'assets/widget.js', array(), SMVA_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
        } else {
            wp_enqueue_script( 'smva-widget', SMVA_URL . 'assets/widget.js', array(), SMVA_VERSION, true );
        }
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
            'position'          => get_option( 'smva_widget_position', 'bottom-right' ),
            'widgetStyle'       => get_option( 'smva_widget_style', 'fab' ),
            'widgetTheme'       => get_option( 'smva_widget_theme', 'classic' ),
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

    // ── Availability week view outside the Appointments tab ──────────────────

    /** The week view's script, styles and data, shared by every place it appears. */
    private function enqueue_schedule_assets() {
        wp_enqueue_style( 'smva-schedule', SMVA_URL . 'assets/schedule.css', array(), SMVA_VERSION );
        wp_enqueue_script( 'smva-schedule', SMVA_URL . 'assets/schedule.js', array(), SMVA_VERSION, true );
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

    // ── API / Cache Helpers ───────────────────────────────────────────────────

    private function quota_cache_key() {
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) && empty( $internal_token ) ) {
            return self::QUOTA_CACHE_KEY;
        }
        return self::QUOTA_CACHE_KEY_PREFIX . md5( $license_key . '|' . $internal_token );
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
    public function get_voice_catalog( $force_refresh = false ) {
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

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/voices', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $creds['license_key'],
                'internal_token' => $creds['internal_token'],
            ) ),
            'timeout' => 8,
        ) );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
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

    public function ajax_get_voices() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
        }
        $catalog = $this->get_voice_catalog( true );
        if ( empty( $catalog['voices'] ) ) {
            wp_send_json_error( array( 'message' => 'Could not load the voice list. Showing the built-in list instead.' ) );
        }
        wp_send_json_success( $catalog );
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
                    $detail['message'] ?? 'This license is now active on a different site.'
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
                return array( 'error' => 'license_deleted', 'message' => 'This license has been removed.' );
            }
        }
        if ( $code !== 200 || ! is_array( $data ) ) {
            return array( 'error' => $data['error'] ?? 'API error ' . $code );
        }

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
            wp_send_json_error( array( 'message' => 'No license key found. Please enter your license key manually.' ) );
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
            wp_send_json_error( array( 'message' => 'Connection error. Please try again.' ) );
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );

        if ( $status === 200 && ! empty( $data['activated'] ) ) {
            update_option( 'smva_internal_token', $data['internal_token'] ?? '' );
            delete_option( 'smva_uninstalled_at' );
            update_option( 'smva_plan',           $data['plan'] ?? '' );
            $this->invalidate_quota_cache();
            wp_send_json_success( array( 'message' => '✓ Reactivated!' ) );
        } else {
            // Restore notice if failed
            update_option( 'smva_site_replaced_notice', '1' );
            wp_send_json_error( array(
                'message' => $data['message'] ?? 'Reactivation failed. Please try again.',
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
            wp_send_json_error( array( 'message' => 'Widget not configured' ), 403 );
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
            wp_send_json_error( array( 'message' => 'Could not obtain session token' ), 502 );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $data['token'] ) ) {
            wp_send_json_error( array( 'message' => 'Invalid token response' ), 502 );
        }

        $expires_in = intval( $data['expires_in'] ?? 900 );
        $out = array( 'token' => (string) $data['token'], 'expires_in' => $expires_in );
        // Cache to ~1 minute short of expiry so a returned token is always live.
        set_transient( 'smva_ws_token_cache', $out, max( 30, $expires_in - 60 ) );
        wp_send_json_success( $out );
    }

    // ── Health / Event Logs ──────────────────────────────────────────────────

    private function add_event_log( $type, $message, $context = array() ) {
        if ( get_option( 'smva_debug_events', '1' ) !== '1' ) { return; }
        $logs = get_option( 'smva_event_logs', array() );
        if ( ! is_array( $logs ) ) { $logs = array(); }
        array_unshift( $logs, array(
            'time'    => current_time( 'mysql' ),
            'type'    => sanitize_key( $type ),
            'message' => sanitize_text_field( $message ),
            'context' => array_map( 'sanitize_text_field', is_array( $context ) ? $context : array() ),
        ) );
        $logs = array_slice( $logs, 0, 50 );
        update_option( 'smva_event_logs', $logs, false );
    }

    public function ajax_get_event_logs() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $logs = get_option( 'smva_event_logs', array() );
        wp_send_json_success( is_array( $logs ) ? $logs : array() );
    }

    public function ajax_clear_event_logs() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        update_option( 'smva_event_logs', array(), false );
        wp_send_json_success( array( 'message' => 'Logs cleared.' ) );
    }

    public function ajax_health_check() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $started = microtime( true );
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $result = array(
            'plugin' => array( 'ok' => true, 'label' => 'Plugin loaded', 'detail' => SMVA_VERSION ),
            'license' => array( 'ok' => ! empty( $internal_token ), 'label' => 'License token', 'detail' => empty( $internal_token ) ? 'Missing' : 'Present' ),
            'quota_api' => array( 'ok' => false, 'label' => 'License / Quota API', 'detail' => 'Not checked' ),
            'voice_ws' => array( 'ok' => ! empty( $internal_token ), 'label' => 'Voice WebSocket config', 'detail' => SMVA_WS_URL ),
            'site' => array( 'ok' => true, 'label' => 'WordPress site', 'detail' => get_site_url() ),
        );

        if ( $license_key && $internal_token ) {
            $r = wp_remote_post( SMVA_API_V1 . '/plugin/license/quota-status', array(
                'headers' => array( 'Content-Type' => 'application/json' ),
                'body'    => wp_json_encode( array( 'license_key' => $license_key, 'internal_token' => $internal_token, 'plugin_version' => SMVA_VERSION ) ),
                'timeout' => 8,
            ) );
            if ( is_wp_error( $r ) ) {
                $result['quota_api']['detail'] = $r->get_error_message();
            } else {
                $code = wp_remote_retrieve_response_code( $r );
                $result['quota_api']['ok'] = ( $code >= 200 && $code < 300 );
                $result['quota_api']['detail'] = 'HTTP ' . $code . ' · ' . round( ( microtime( true ) - $started ) * 1000 ) . 'ms';
            }
        } else {
            $result['quota_api']['detail'] = 'No active license yet';
        }

        // The dashboard's "Test the system" step reads this. A failing check
        // clears it, so a green step always means the last check passed.
        if ( ! in_array( false, array_column( $result, 'ok' ), true ) ) {
            update_option( 'smva_health_passed', time() );
        } else {
            delete_option( 'smva_health_passed' );
        }

        $this->add_event_log( 'health_check', 'Health check completed.', array( 'api' => $result['quota_api']['detail'] ) );
        wp_send_json_success( $result );
    }

    // ── Admin Page ──────────────────────────────────────────────────────────

    public function page_main() {
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $plan           = get_option( 'smva_plan', '' );
        $is_active      = ! empty( $internal_token );
        $is_trial       = ( $plan === 'trial' );
        // Read-only tab switch in admin page render — no state change, capability already enforced by add_menu_page().
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $active_tab     = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : ( $is_active ? 'dashboard' : 'license' );
        if ( $active_tab === 'settings' ) $active_tab = 'general';

        include SMVA_PATH . 'views/admin-page.php';
    }

    // ── AJAX: Activate License (manual paste by user) ───────────────────────

    public function ajax_activate() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $key = sanitize_text_field( wp_unslash( $_POST['license_key'] ?? '' ) );
        if ( empty( $key ) ) wp_send_json_error( array( 'message' => 'License key required.' ) );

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
            wp_send_json_error( array( 'message' => 'Connection error. Please try again.' ) );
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

            wp_send_json_success( array( 'message' => '✓ License activated!', 'reload' => true ) );
        } else {
            wp_send_json_error( array(
                'message' => $data['message'] ?? 'Invalid license key.',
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

    // ── AJAX: Save Settings ─────────────────────────────────────────────────

    public function ajax_save_settings() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        // Validated before anything is written, so a typo means nothing saves
        // and the owner is told why — rather than the rest of the form landing
        // while the number silently doesn't. The agent reads this out loud to
        // visitors, so a wrong number here sends them to a stranger; that is
        // worth one blocking error in the settings screen.
        $business_phone = null;
        if ( isset( $_POST['smva_business_phone'] ) ) {
            $raw = trim( sanitize_text_field( wp_unslash( $_POST['smva_business_phone'] ) ) );
            if ( '' === $raw ) {
                // A deliberate "we have no public phone number", which is a real
                // answer the agent is built to give — not a missing value.
                $business_phone = '';
            } else {
                // Strip what people actually type — spaces, dashes, dots,
                // brackets — then accept '00' as the international prefix, which
                // is how much of the world writes what North America writes '+'.
                $normalized = preg_replace( '/[\s().\-]/', '', $raw );
                if ( 0 === strpos( $normalized, '00' ) ) {
                    $normalized = '+' . substr( $normalized, 2 );
                }
                // Same E.164 shape the backend enforces, checked here too so the
                // owner gets the error next to the field instead of a rejected
                // sync they never see.
                if ( ! preg_match( '/^\+[1-9]\d{6,14}$/', $normalized ) ) {
                    wp_send_json_error( array(
                        'message' => __( 'Business phone must include the country code, e.g. +14385551234. Leave it empty if you have no public phone number.', 'studiometa-voice-ai' ),
                    ) );
                }
                $business_phone = $normalized;
            }
            update_option( 'smva_business_phone', $business_phone );
        }

        // '' is the form's "not chosen yet" placeholder, not a value: it leaves
        // the setting alone so the setup checklist keeps asking.
        $business_type        = null;
        $business_type_before = get_option( 'smva_business_type', '' );
        if ( isset( $_POST['smva_business_type'] ) && '' !== $_POST['smva_business_type'] ) {
            $business_type = sanitize_key( wp_unslash( $_POST['smva_business_type'] ) );
            if ( ! SMVA_Business_Presets::exists( $business_type ) ) {
                wp_send_json_error( array( 'message' => __( 'Unknown business type.', 'studiometa-voice-ai' ) ) );
            }
            update_option( 'smva_business_type', $business_type );
        }

        $record_audio        = null;
        $record_audio_before = get_option( 'smva_record_audio', '0' );
        if ( isset( $_POST['smva_record_audio'] ) ) {
            $record_audio = '1' === $_POST['smva_record_audio'] ? '1' : '0';
            update_option( 'smva_record_audio', $record_audio );
        }

        $fields = array(
            'smva_widget_color'      => 'smva_widget_color',
            'smva_widget_position'   => 'smva_widget_position',
            'smva_widget_style'      => 'smva_widget_style',
            'smva_default_tab'       => 'smva_default_tab',
            'smva_lang'              => 'smva_lang',
            'smva_greeting'          => 'smva_greeting',
            'smva_business_name'     => 'smva_business_name',
            'smva_widget_theme'      => 'smva_widget_theme',
            'smva_agent_logo'        => 'smva_agent_logo',
        'smva_max_call_duration' => 'smva_max_call_duration',
            'smva_silence_timeout'   => 'smva_silence_timeout',
            'smva_call_cooldown'     => 'smva_call_cooldown',
            'smva_lazy_load_widget'   => 'smva_lazy_load_widget',
            'smva_recording_notice'   => 'smva_recording_notice',
            'smva_debug_events'       => 'smva_debug_events',
        );

        foreach ( $fields as $post_key => $option_key ) {
            if ( isset( $_POST[ $post_key ] ) ) {
                $value = sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) );
                // Goes straight into the widget's CSS: only a real colour.
                if ( 'smva_widget_color' === $option_key ) {
                    $value = sanitize_hex_color( $value );
                    if ( ! $value ) {
                        continue;
                    }
                }
                if ( 'smva_agent_logo' === $option_key ) {
                    $value = esc_url_raw( $value, array( 'https', 'http' ) );
                }
                update_option( $option_key, $value );
            }
        }

        if ( isset( $_POST['smva_voice_enabled'] ) ) update_option( 'smva_voice_enabled', $_POST['smva_voice_enabled'] === '1' ? '1' : '0' );
        if ( isset( $_POST['smva_chat_enabled'] ) )  update_option( 'smva_chat_enabled',  $_POST['smva_chat_enabled']  === '1' ? '1' : '0' );
        if ( isset( $_POST['smva_lead_email_notify'] ) ) update_option( 'smva_lead_email_notify', $_POST['smva_lead_email_notify'] === '1' ? '1' : '0' );
        if ( isset( $_POST['smva_lead_email_to'] ) ) {
            $lead_to = sanitize_email( wp_unslash( $_POST['smva_lead_email_to'] ) );
            update_option( 'smva_lead_email_to', is_email( $lead_to ) ? $lead_to : '' );
        }

        // Sync language and the business phone number to the backend agent.
        // The phone has to travel: it is the agent's prompt and the server-side
        // check on what it may put on a visitor's screen, so a value that stays
        // in wp_options only would change nothing about what the agent says.
        $lic_key = get_option( 'smva_license_key', '' );
        $lic_tok = get_option( 'smva_internal_token', '' );
        if ( $lic_key && $lic_tok && ( isset( $_POST['smva_lang'] ) || null !== $business_phone || null !== $business_type || null !== $record_audio ) ) {
            $sync = array(
                'license_key'    => $lic_key,
                'internal_token' => $lic_tok,
            );
            if ( isset( $_POST['smva_lang'] ) ) {
                $sync['language'] = sanitize_text_field( wp_unslash( $_POST['smva_lang'] ) );
            }
            // Sent even when '' — that empty string is what tells the agent to
            // say there is no phone number, so it must overwrite whatever the
            // column held before.
            if ( null !== $business_phone ) {
                $sync['business_phone'] = $business_phone;
            }
            if ( null !== $business_type ) {
                $sync['business_type'] = $business_type;
            }
            if ( null !== $record_audio ) {
                $sync['record_audio'] = '1' === $record_audio;
            }
            $sync_res = wp_remote_post( SMVA_API_V1 . '/plugin/license/agent/settings', array(
                'headers' => array( 'Content-Type' => 'application/json' ),
                'body'    => wp_json_encode( $sync ),
                'timeout' => 10,
            ) );

            // Unlike the rest of this sync, these two make a promise to
            // visitors from the local copy: the recording switch picks the
            // widget's notice ("recorded" or only "transcribed"), and the
            // business type tells the owner the dental rules are in force. If
            // the backend did not take a change, both go back to what they
            // were, so neither says something the server is not doing.
            $changed = ( null !== $record_audio && $record_audio !== $record_audio_before )
                || ( null !== $business_type && $business_type !== $business_type_before );
            $code    = is_wp_error( $sync_res ) ? 0 : (int) wp_remote_retrieve_response_code( $sync_res );
            if ( $changed && ( $code < 200 || $code >= 300 ) ) {
                update_option( 'smva_record_audio', $record_audio_before );
                if ( '' === $business_type_before ) {
                    delete_option( 'smva_business_type' );
                } else {
                    update_option( 'smva_business_type', $business_type_before );
                }
                wp_send_json_error( array(
                    'message' => __( 'Your other settings were saved, but the business type and call audio settings could not reach the StudioMeta server. Please try again.', 'studiometa-voice-ai' ),
                ) );
            }
        }
        if ( isset( $_POST['smva_greeting'] ) ) {
            update_option( 'smva_greeting', sanitize_text_field( wp_unslash( $_POST['smva_greeting'] ) ) );
        }

        if ( isset( $_POST['smva_extra_langs'] ) ) {
            // JSON blob: decoded, then keys, values and nested structure are all
            // sanitized by sanitize_json_recursive() before use.
            $extra = $this->sanitize_json_recursive(
                json_decode( sanitize_textarea_field( wp_unslash( $_POST['smva_extra_langs'] ) ), true )
            );
            if ( is_array( $extra ) ) {
                update_option( 'smva_extra_langs', wp_json_encode( array_values( array_map( 'sanitize_text_field', $extra ) ) ) );
            }
        }

        if ( isset( $_POST['smva_workflow_buttons'] ) ) {
            $raw_buttons = sanitize_textarea_field( wp_unslash( $_POST['smva_workflow_buttons'] ) );
            $buttons = array();
            foreach ( preg_split( '/\r?\n/', $raw_buttons ) as $line ) {
                $line = trim( $line );
                if ( '' === $line ) { continue; }
                $parts = array_map( 'trim', explode( '|', $line, 2 ) );
                $buttons[] = array(
                    'label' => sanitize_text_field( $parts[0] ),
                    'message' => sanitize_text_field( $parts[1] ?? $parts[0] ),
                );
                if ( count( $buttons ) >= 6 ) { break; }
            }
            update_option( 'smva_workflow_buttons', wp_json_encode( $buttons ) );
        }

        if ( isset( $_POST['smva_nav_enabled'] ) ) {
            update_option( 'smva_nav_enabled', $_POST['smva_nav_enabled'] === '1' ? '1' : '0' );
        }

        if ( isset( $_POST['smva_nav_links'] ) ) {
            $raw_nav = sanitize_textarea_field( wp_unslash( $_POST['smva_nav_links'] ) );
            $nav_links = array();
            foreach ( preg_split( '/\r?\n/', $raw_nav ) as $line ) {
                $line = trim( $line );
                if ( '' === $line ) { continue; }
                $parts = array_map( 'trim', explode( '|', $line, 3 ) );
                if ( empty( $parts[2] ) ) { continue; }
                $keywords = array_filter( array_map( 'trim', explode( ',', $parts[1] ?? '' ) ) );
                $nav_links[] = array(
                    'label'    => sanitize_text_field( $parts[0] ),
                    'keywords' => array_map( 'sanitize_text_field', array_map( 'mb_strtolower', $keywords ) ),
                    'url'      => esc_url_raw( $parts[2] ),
                );
                if ( count( $nav_links ) >= 10 ) { break; }
            }
            update_option( 'smva_nav_links', wp_json_encode( $nav_links ) );
        }

        $this->add_event_log( 'settings_saved', 'Plugin settings saved.' );
        wp_send_json_success( array( 'message' => 'Settings saved.' ) );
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

    // ── AJAX: Save Agent Settings ───────────────────────────────────────────

    public function ajax_save_agent() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );

        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => 'License not active.' ) );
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
            wp_send_json_error( array( 'message' => 'Connection error.' ) );
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );

        if ( $status === 200 && ! empty( $data['updated'] ) ) {
            // Mirrored because Appointments and the admin clock read the local
            // copy; before, it only caught up on the next General tab load.
            if ( ! empty( $payload['agent_timezone'] ) ) {
                update_option( 'smva_agent_timezone', $payload['agent_timezone'] );
            }
            if ( isset( $_POST['smva_suggested_questions'] ) ) {
                // Multi-line input — each line sanitized via array_map( 'sanitize_text_field', ... ) below.
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                $raw   = wp_unslash( $_POST['smva_suggested_questions'] );
                $lines = array_filter( array_map( 'sanitize_text_field', explode( "\n", $raw ) ) );
                update_option( 'smva_suggested_questions', wp_json_encode( array_values( $lines ) ) );
            }
            wp_send_json_success( array( 'message' => '✓ Agent settings saved!' ) );
        } else {
            wp_send_json_error( array( 'message' => $data['error'] ?? 'Failed to save.' ) );
        }
    }

    // ── (the old blind "crawl entire site automatically, no page picking"
    //    endpoint that used to live here was removed — ajax_discover_urls +
    //    ajax_build_kb_from_urls below now always let the admin pick which
    //    pages to use, whether it's a quick pass or a curated one.)

    // ── (the old local-DB "list content" / "build KB from post IDs" pickers
    //    that used to live here were replaced by ajax_discover_urls and
    //    ajax_build_kb_from_urls below — both page pickers now discover real
    //    live URLs instead of reading local post rows, so the flow is
    //    identical whether the admin is training from this site or another.) ──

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
            if ( count( $urls ) >= self::KB_PICKER_MAX_LISTED ) {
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
            wp_send_json_error( array( 'message' => 'Enter a website URL first.' ) );
        }
        if ( ! preg_match( '/^https?:\/\//i', $site_url ) ) {
            $site_url = 'https://' . $site_url;
        }
        $site_url = esc_url_raw( untrailingslashit( $site_url ) );
        $host     = wp_parse_url( $site_url, PHP_URL_HOST );
        if ( ! $host ) {
            wp_send_json_error( array( 'message' => 'That does not look like a valid URL.' ) );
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
                wp_send_json_error( array( 'message' => 'Could not reach that website.' ) );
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

        $urls = array_slice( $urls, 0, self::KB_PICKER_MAX_LISTED, true );
        if ( empty( $urls ) ) {
            wp_send_json_error( array( 'message' => 'No pages found at that URL.' ) );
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

        wp_send_json_success( array( 'items' => $items ) );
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

    // ── AJAX: Build knowledge base from discovered URLs ──────────────────────

    /**
     * Fetch specific live URLs (picked from ajax_discover_urls) and turn their
     * rendered HTML into knowledge-base text — for training from a URL that
     * isn't necessarily this WordPress install's own post content.
     */
    public function ajax_build_kb_from_urls() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $urls = array();
        if ( isset( $_POST['urls'] ) ) {
            $decoded = $this->sanitize_json_recursive(
                json_decode( sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ), true )
            );
            if ( is_array( $decoded ) ) {
                foreach ( $decoded as $u ) {
                    $u = esc_url_raw( $u );
                    if ( $u && preg_match( '/^https?:\/\//i', $u ) ) {
                        $urls[] = $u;
                    }
                }
            }
        }
        $urls = array_slice( array_unique( $urls ), 0, self::KB_PICKER_MAX_SELECTED );

        if ( empty( $urls ) ) {
            wp_send_json_error( array( 'message' => 'No pages selected.' ) );
        }

        $blocks = array();
        foreach ( $urls as $url ) {
            $response = wp_remote_get( $url, array( 'timeout' => 15, 'redirection' => 3 ) );
            if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
                continue;
            }
            $html = wp_remote_retrieve_body( $response );

            $title = '';
            if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
                $title = sanitize_text_field( html_entity_decode( trim( $m[1] ), ENT_QUOTES ) );
            }

            // Drop non-content chrome before stripping tags, so nav/menu/footer
            // boilerplate doesn't repeat in every single page's block.
            $body = preg_replace( '/<(script|style|nav|header|footer)\b[^>]*>.*?<\/\1>/is', ' ', $html );
            $text = trim( preg_replace( '/\n{3,}/', "\n\n", wp_strip_all_tags( $body ) ) );

            if ( '' === $text ) {
                continue;
            }
            if ( strlen( $text ) > self::KB_PICKER_MAX_CHARS_PER_PAGE ) {
                $text = substr( $text, 0, self::KB_PICKER_MAX_CHARS_PER_PAGE ) . '…';
            }

            $blocks[] = '## ' . ( $title ?: $url ) . "\n" . $url . "\n\n" . $text;
        }

        if ( empty( $blocks ) ) {
            wp_send_json_error( array( 'message' => 'Could not read any content from the selected pages.' ) );
        }

        wp_send_json_success( array(
            'knowledge_base' => implode( "\n\n", $blocks ),
            'pages_used'     => count( $blocks ),
        ) );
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

    // ── (the old "auto-train" endpoint — blind crawl + optimize + suggest
    //    questions in one backend call, no page picking — was removed along
    //    with the "Crawl entire site instead" fallback UI that called it.
    //    ajax_discover_urls + ajax_build_kb_from_urls + ajax_optimize_agent
    //    now cover the same ground, always with the admin picking pages.) ───

    // ── AJAX: Suggest Questions ──────────────────────────────────────────────

    /**
     * The backend has no endpoint that generates suggested questions from a
     * pre-built knowledge base — only /plugin/license/auto-train does, and it
     * always crawls the site itself (ignoring any knowledge_base we pass),
     * discarding whatever page selection the admin made. So this calls that
     * same endpoint but keeps only its suggested_questions — the system
     * prompt and knowledge base it also returns are thrown away in favor of
     * the curated ones ajax_build_kb_from_urls + ajax_optimize_agent produce.
     * The wizard fires this in parallel with those two, not after, so the
     * extra backend round trip doesn't add to the wait.
     */
    public function ajax_suggest_questions() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $site_url_raw   = sanitize_text_field( $this->decode_b64_field( 'site_url' ) ?? get_site_url() );
        if ( ! empty( $site_url_raw ) && ! preg_match( '/^https?:\/\//i', $site_url_raw ) ) {
            $site_url_raw = 'https://' . $site_url_raw;
        }

        $response = wp_remote_post( SMVA_API_V1 . '/plugin/license/auto-train', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'license_key'    => $license_key,
                'internal_token' => $internal_token,
                'site_url'       => $site_url_raw,
            ) ),
            'timeout' => 90,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => 'Connection error.' ) );
        }
        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );
        if ( $status === 200 && is_array( $data ) && ! empty( $data['suggested_questions'] ) ) {
            wp_send_json_success( array(
                'suggested_questions' => is_array( $data['suggested_questions'] ) ? $data['suggested_questions'] : array(),
            ) );
        }
        wp_send_json_error( array( 'message' => $data['error'] ?? 'Could not generate suggested questions.' ) );
    }

    // ── Dashboard Data ──────────────────────────────────────────────────────

    public function get_dashboard_data() {
        $creds = $this->get_api_credentials();

        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            return array( 'error' => 'License not configured.' );
        }

        $quota = $this->get_quota_status();

        $response = $this->api_post_json( '/plugin/license/dashboard', $creds, 10 );

        if ( is_wp_error( $response ) ) {
            if ( is_array( $quota ) && empty( $quota['error'] ) ) {
                return $this->apply_quota_usage_to_dashboard( array(), $quota );
            }
            return array( 'error' => 'Could not connect to API: ' . $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 || empty( $data ) || ! is_array( $data ) ) {
            if ( is_array( $quota ) && empty( $quota['error'] ) ) {
                return $this->apply_quota_usage_to_dashboard( array(), $quota );
            }
            return array( 'error' => is_array( $data ) ? ( $data['error'] ?? 'API returned error ' . $code ) : 'API returned error ' . $code );
        }

        return $this->apply_quota_usage_to_dashboard( $data, $quota );
    }
    // ── AJAX: TTS Preview ───────────────────────────────────────────────────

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

        if ( empty( $license_key ) || empty( $internal_token ) || empty( $text ) ) {
            wp_send_json_error( array( 'message' => 'Missing parameters.' ) );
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
            wp_send_json_error( array( 'message' => 'Too many preview requests. Please wait a moment.' ) );
        }
        if ( $code !== 200 ) {
            wp_send_json_error( array( 'message' => 'TTS API error.', 'code' => $code ) );
        }

        // Stream verified WAV audio back to browser. Do not escape binary audio bytes.
        if ( strlen( $body ) < 12 || 'RIFF' !== substr( $body, 0, 4 ) || 'WAVE' !== substr( $body, 8, 4 ) ) {
            wp_send_json_error( array( 'message' => 'Invalid TTS audio returned by API.' ) );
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

        $memory = isset( $_POST['caller_memory_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['caller_memory_enabled'] ) );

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
     * Send the owner's feedback to the backend, which mails it on.
     *
     * The diagnostics are assembled HERE rather than taken from the browser:
     * the card shows the owner the exact values it will attach, and a client
     * that could choose them itself would make that display a promise the
     * plugin does not keep. The checkbox decides whether they are sent at all,
     * and nothing else about this payload is caller-controlled except the
     * message and the reply address.
     */
    public function ajax_send_feedback() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Activate your license first.', 'studiometa-voice-ai' ) ) );
        }

        $message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
        if ( mb_strlen( trim( $message ) ) < 10 ) {
            wp_send_json_error( array( 'message' => __( 'Please describe it in a little more detail.', 'studiometa-voice-ai' ) ) );
        }

        $type  = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'question';
        $email = isset( $_POST['reply_to'] ) ? sanitize_email( wp_unslash( $_POST['reply_to'] ) ) : '';

        $payload = array_merge( $creds, array(
            'type'     => $type,
            'message'  => $message,
            'reply_to' => is_email( $email ) ? $email : '',
        ) );

        if ( ! empty( $_POST['include_diagnostics'] ) ) {
            $payload['diagnostics'] = array(
                'plugin_version' => SMVA_VERSION,
                'wp_version'     => get_bloginfo( 'version' ),
                'php_version'    => PHP_VERSION,
                'site_url'       => get_site_url(),
                'locale'         => get_locale(),
                'plan'           => get_option( 'smva_plan', '' ),
            );
        }

        $response = $this->api_post_json( '/plugin/feedback', $payload, 15 );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => __( 'Connection error.', 'studiometa-voice-ai' ) ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
            wp_send_json_error( array( 'message' => $data['error'] ?? __( 'Could not send your message.', 'studiometa-voice-ai' ) ) );
        }

        wp_send_json_success( array( 'message' => __( 'Thank you — your message is on its way.', 'studiometa-voice-ai' ) ) );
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
            wp_send_json_error( array( 'message' => 'Missing parameters.' ) );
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
            wp_send_json_error( array( 'message' => 'Could not fetch plans.' ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! empty( $data['plans'] ) ) {
            wp_send_json_success( $data );
        } else {
            wp_send_json_error( array( 'message' => 'No plans found.' ) );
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
            wp_send_json_error( array( 'message' => 'No active license.' ) );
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
            wp_send_json_error( array( 'message' => 'Connection error.' ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        $code = wp_remote_retrieve_response_code( $response );

        if ( $code === 200 && ! empty( $data['license_key'] ) ) {
            wp_send_json_success( array( 'license_key' => $data['license_key'], 'plan' => $data['plan'] ?? '' ) );
        } else {
            wp_send_json_error( array( 'message' => 'Not ready yet.' ) );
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
            wp_send_json_error( array( 'message' => 'No active license.' ) );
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


    // ── AJAX: Manage Subscription (Stripe Customer Portal) ──────────────


    // ── AJAX: Chat History ───────────────────────────────────────────────
    public function ajax_chat_history() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $limit          = intval( $_POST['limit'] ?? 100 );

        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( [ 'message' => 'Not activated' ] );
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
            wp_send_json_error( [ 'message' => 'API error' ] );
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
            wp_send_json_error( array( 'message' => 'Missing session_id' ) );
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

    public function ajax_get_leads() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized' ); return; }
        $page  = max( 1, intval( isset( $_POST['page'] )  ? $_POST['page']  : 1 ) );
        $limit = min( 100, intval( isset( $_POST['limit'] ) ? $_POST['limit'] : 20 ) );

        $remote_leads = array();
        $remote_total = 0;
        $remote_error = '';
        // POST, not GET with a query string: leads are PII, and the credentials
        // that fetch them must not end up in the backend's access logs.
        $response = $this->api_post_json(
            '/plugin/leads/list',
            array_merge( $this->get_api_credentials(), array( 'page' => $page, 'limit' => $limit ) ),
            15
        );
        if ( is_wp_error( $response ) ) {
            $remote_error = $response->get_error_message();
        } else {
            $data = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( is_array( $data ) ) {
                $remote_leads = $data['leads'] ?? $data['items'] ?? ( isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array() );
                $remote_total = absint( $data['total'] ?? count( $remote_leads ) );
            }
        }

        $local_leads = array_reverse( $this->get_local_leads() );
        $all_leads   = array_merge( is_array( $local_leads ) ? $local_leads : array(), is_array( $remote_leads ) ? $remote_leads : array() );

        wp_send_json_success( array(
            'leads'        => array_slice( $all_leads, 0, $limit ),
            'total'        => count( $local_leads ) + $remote_total,
            'local_total'  => count( $local_leads ),
            'remote_total' => $remote_total,
            'remote_error' => $remote_error,
        ) );
    }

    public function ajax_capture_lead_fragment() {
        check_ajax_referer( 'smva_widget_nonce', 'nonce' );
        // A burst is normal (name, email, phone in a row); a stream is not.
        $this->check_public_rate_quota( 'capture_lead_fragment', 20, 10 * MINUTE_IN_SECONDS );

        $session_id = sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) );
        $field      = sanitize_text_field( wp_unslash( $_POST['field'] ?? '' ) );
        $label      = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
        $value      = sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) );
        $source     = sanitize_text_field( wp_unslash( $_POST['source'] ?? 'Widget local fallback' ) );

        if ( '' === $value ) {
            wp_send_json_error( array( 'message' => 'Missing value' ), 400 );
        }

        $lead_id = $this->upsert_local_lead_fragment( $session_id, $field, $label, $value, $source );
        if ( ! $lead_id ) {
            wp_send_json_error( array( 'message' => 'Could not store lead fragment' ), 500 );
        }
        // Note: owner notification is NOT sent from here. Single typed fields arrive
        // one at a time and would produce partial emails. The complete lead is sent
        // as one payload to ajax_capture_lead(), which emails the full record.

        // Push to HubSpot if connected (non-blocking, best-effort).
        //
        // ONLY the email fragment goes out from here. The v1 createOrUpdate endpoint
        // keys on the address, so re-sending the same one updates the existing contact
        // rather than adding another. A name or phone fragment has no such key: it used
        // to POST /crm/v3/objects/contacts, a plain create, so a visitor who typed name,
        // then phone, then email produced THREE contacts in HubSpot for one person —
        // two of them near-empty — and the complete record pushed from
        // ajax_capture_lead() below made no difference, because those two were already
        // there and nothing could match them back.
        //
        // Name and phone therefore reach HubSpot only as part of the complete record.
        // The email fragment stays because it is idempotent and it is the one field
        // worth having if the visitor abandons the conversation before the model calls
        // save_lead — which is what emits lead_captured, and is not guaranteed.
        $hs_token = get_option( 'smva_hubspot_token', '' );
        if ( 'email' === $field && is_email( $value ) && $hs_token && get_option( 'smva_hubspot_connected', '0' ) === '1'
             && $this->hubspot_push_allowed() ) {
            wp_remote_post( 'https://api.hubapi.com/contacts/v1/contact/createOrUpdate/email/' . rawurlencode( $value ), array(
                'headers'  => array(
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $hs_token,
                ),
                'body'     => wp_json_encode( array( 'properties' => array( array( 'property' => 'email', 'value' => $value ) ) ) ),
                'timeout'  => 5,
                'blocking' => false,
            ) );
        }

        wp_send_json_success( array( 'lead_id' => $lead_id ) );
    }

    /**
     * Capture a COMPLETE lead in a single request (name + email + phone + notes
     * together) and email the site owner immediately. This is the path the widget
     * uses when the agent finishes collecting a lead, so the notification always
     * carries the full record and never depends on WP-Cron.
     */
    public function ajax_capture_lead() {
        check_ajax_referer( 'smva_widget_nonce', 'nonce' );
        $this->check_public_rate_limit( 'capture_lead', 2 );
        $this->check_public_rate_quota( 'capture_lead', 10, HOUR_IN_SECONDS );

        $session_id = sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) );
        $fields = array(
            'name'    => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
            'email'   => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
            'phone'   => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
            'company' => sanitize_text_field( wp_unslash( $_POST['company'] ?? '' ) ),
            'notes'   => sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ),
        );
        if ( ! is_email( $fields['email'] ) ) { $fields['email'] = ''; }

        if ( '' === $fields['name'] && '' === $fields['email'] && '' === $fields['phone'] && '' === $fields['notes'] ) {
            wp_send_json_error( array( 'message' => 'Empty lead' ), 400 );
        }

        $source  = sanitize_text_field( wp_unslash( $_POST['source'] ?? 'Widget' ) );
        $lead_id = $this->upsert_local_lead_complete( $session_id, $fields, $source );
        if ( ! $lead_id ) {
            wp_send_json_error( array( 'message' => 'Could not store lead' ), 500 );
        }

        // Push to HubSpot if connected (non-blocking, best-effort).
        $hs_token = get_option( 'smva_hubspot_token', '' );
        if ( $hs_token && get_option( 'smva_hubspot_connected', '0' ) === '1'
             && ( '' !== $fields['email'] || '' !== $fields['phone'] || '' !== $fields['name'] )
             && $this->hubspot_push_allowed() ) {
            $props = array();
            if ( '' !== $fields['name'] )  { $props['firstname'] = $fields['name']; }
            if ( '' !== $fields['phone'] ) { $props['phone'] = $fields['phone']; }
            if ( '' !== $fields['email'] ) {
                $hs_endpoint = 'https://api.hubapi.com/contacts/v1/contact/createOrUpdate/email/' . rawurlencode( $fields['email'] );
                $hs_props    = array( array( 'property' => 'email', 'value' => $fields['email'] ) );
                foreach ( $props as $p => $v ) { $hs_props[] = array( 'property' => $p, 'value' => $v ); }
                $hs_body = array( 'properties' => $hs_props );
            } else {
                $hs_endpoint = 'https://api.hubapi.com/crm/v3/objects/contacts';
                $hs_body     = array( 'properties' => $props );
            }
            wp_remote_post( $hs_endpoint, array(
                'headers'  => array(
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $hs_token,
                ),
                'body'     => wp_json_encode( $hs_body ),
                'timeout'  => 5,
                'blocking' => false,
            ) );
        }

        // Email the owner right now with the complete record — no WP-Cron needed.
        $this->maybe_notify_owner_of_lead( $lead_id );

        wp_send_json_success( array( 'lead_id' => $lead_id ) );
    }

    public function ajax_delete_lead() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized' ); return; }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $lead_id = sanitize_text_field( wp_unslash( isset( $_POST['lead_id'] ) ? $_POST['lead_id'] : '' ) );
        if ( ! $lead_id ) { wp_send_json_error( 'Missing lead_id' ); return; }

        if ( 0 === strpos( $lead_id, 'local_' ) ) {
            $leads = array_values( array_filter( $this->get_local_leads(), function( $lead ) use ( $lead_id ) {
                return ! isset( $lead['id'] ) || $lead['id'] !== $lead_id;
            } ) );
            $this->save_local_leads( $leads );
            wp_send_json_success();
        }

        $response = $this->api_post_json(
            '/plugin/leads/delete',
            array_merge( $this->get_api_credentials(), array( 'lead_id' => $lead_id ) ),
            15
        );
        if ( is_wp_error( $response ) ) { wp_send_json_error( 'Failed to delete lead' ); return; }
        wp_send_json_success();
    }

    // ── Knowledge Base File Upload ──────────────────────────────────────────

    public function ajax_upload_knowledge_file() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        if ( empty( $_FILES['file'] ) ) {
            wp_send_json_error( array( 'message' => 'No file uploaded.' ) );
            return;
        }

        $uploaded = $_FILES['file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated and sanitized below
        if ( ! isset( $uploaded['name'], $uploaded['type'], $uploaded['tmp_name'], $uploaded['error'], $uploaded['size'] ) ) {
            wp_send_json_error( array( 'message' => 'Incomplete file upload data.' ) );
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
            wp_send_json_error( array( 'message' => 'File type not allowed. Use PDF, DOCX, CSV, or TXT.' ) );
            return;
        }

        if ( $file['size'] > 10 * 1024 * 1024 ) {
            wp_send_json_error( array( 'message' => 'File too large. Maximum size is 10MB.' ) );
            return;
        }

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );

        if ( empty( $license_key ) ) {
            wp_send_json_error( array( 'message' => 'No active license found.' ) );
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
            wp_send_json_error( array( 'message' => 'Connection error. Please try again.' ) );
            return;
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = wp_remote_retrieve_response_code( $response );

        if ( $status === 200 && ! empty( $data['success'] ) ) {
            wp_send_json_success( array(
                'message'      => $data['message'] ?? 'File processed successfully.',
                'chars_added'  => $data['chars_added'] ?? 0,
            ) );
        } else {
            wp_send_json_error( array( 'message' => $data['error'] ?? 'Failed to process file.' ) );
        }
    }

    // ── HubSpot Integration ─────────────────────────────────────────────────

    public function ajax_hubspot_save_token() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized' ); return; }

        $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
        if ( empty( $token ) ) {
            wp_send_json_error( array( 'message' => 'Token is required.' ) );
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
            wp_send_json_error( array( 'message' => 'Could not reach HubSpot. Check your internet connection.' ) );
            return;
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code === 401 ) {
            wp_send_json_error( array( 'message' => 'Invalid token. Please check and try again.' ) );
            return;
        }
        if ( $code !== 200 ) {
            wp_send_json_error( array( 'message' => 'HubSpot returned an error (code ' . $code . '). Try again.' ) );
            return;
        }

        update_option( 'smva_hubspot_token',     $token );
        update_option( 'smva_hubspot_connected', '1' );

        wp_send_json_success( array( 'message' => 'HubSpot connected successfully.' ) );
    }

    public function ajax_hubspot_disconnect() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized' ); return; }

        update_option( 'smva_hubspot_connected', '0' );
        delete_option( 'smva_hubspot_token' );
        wp_send_json_success( array( 'message' => 'HubSpot disconnected.' ) );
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
            wp_send_json_error( array( 'message' => 'License not active.' ) );
        }

        $account_sid  = sanitize_text_field( wp_unslash( $_POST['account_sid'] ?? '' ) );
        $auth_token   = sanitize_text_field( wp_unslash( $_POST['auth_token'] ?? '' ) );
        $phone_number = sanitize_text_field( wp_unslash( $_POST['phone_number'] ?? '' ) );

        if ( empty( $account_sid ) || empty( $auth_token ) || empty( $phone_number ) ) {
            wp_send_json_error( array( 'message' => 'Account SID, Auth Token, and phone number are all required.' ) );
        }
        if ( ! preg_match( '/^\+[1-9]\d{6,14}$/', $phone_number ) ) {
            wp_send_json_error( array( 'message' => 'Phone number must be in E.164 format, e.g. +15551234567.' ) );
        }

        $response = $this->api_post_json( '/plugin/phone/connect', array(
            'license_key'    => $license_key,
            'internal_token' => $internal_token,
            'account_sid'    => $account_sid,
            'auth_token'     => $auth_token,
            'phone_number'   => $phone_number,
        ), 20 );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => 'Could not reach StudioMeta. Check your connection and try again.' ) );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 ) {
            wp_send_json_error( array(
                'message' => $data['message'] ?? 'Could not connect that Twilio account.',
            ) );
        }

        update_option( 'smva_phone_connected',  '1' );
        update_option( 'smva_phone_number',     $data['phone_number'] ?? $phone_number );
        // Masked here rather than trusting the backend to send it back, so the
        // displayed value cannot silently become the full SID.
        update_option( 'smva_phone_sid_masked', substr( $account_sid, 0, 2 ) . '••••' . substr( $account_sid, -4 ) );

        wp_send_json_success( array( 'message' => 'Phone number connected.' ) );
    }

    public function ajax_phone_disconnect() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        if ( empty( $license_key ) || empty( $internal_token ) ) {
            wp_send_json_error( array( 'message' => 'License not active.' ) );
        }

        $response = $this->api_post_json( '/plugin/phone/disconnect', array(
            'license_key'    => $license_key,
            'internal_token' => $internal_token,
        ) );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            // Leaving the local flags set keeps this page honest about the fact
            // that the number is still live on the backend.
            wp_send_json_error( array( 'message' => 'Could not disconnect. Please try again.' ) );
        }

        update_option( 'smva_phone_connected', '0' );
        delete_option( 'smva_phone_number' );
        delete_option( 'smva_phone_sid_masked' );

        wp_send_json_success( array( 'message' => 'Phone number disconnected.' ) );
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
            wp_send_json_error( array( 'message' => 'License not active.' ) );
        }

        // JSON blob: decoded, then keys, values and nested structure are all
        // sanitized by sanitize_json_recursive() before being forwarded.
        $config = $this->sanitize_json_recursive(
            json_decode( sanitize_textarea_field( wp_unslash( $_POST['transfer_config'] ?? '' ) ), true )
        );
        if ( ! is_array( $config ) ) {
            wp_send_json_error( array( 'message' => 'Could not read those transfer settings.' ) );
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
            wp_send_json_error( array( 'message' => 'Could not save transfer settings. Please try again.' ) );
        }

        wp_send_json_success( array(
            'message'     => 'Transfer settings saved.',
            'departments' => $departments,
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