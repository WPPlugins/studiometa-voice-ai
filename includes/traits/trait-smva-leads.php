<?php
/**
 * Leads captured by the widget: storing them, emailing the owner, and the privacy export and erase hooks.
 *
 * Part of SMVA_Plugin, which uses this trait. Split out of class-smva.php
 * so each area can be read and changed on its own; the methods are the
 * same ones, and still share the class's properties, constants and helpers.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait SMVA_Leads {

    /**
     * Count one use against every allowance listed, or against none of them
     * when any is used up. So a visitor who has spent their own share takes
     * nothing more from the allowance everyone else depends on.
     *
     * @param array $limits Transient key => array( maximum, seconds to keep ).
     */
    private function take_allowances( $limits ) {
        $used = array();
        foreach ( $limits as $key => $limit ) {
            $used[ $key ] = (int) get_transient( $key );
            if ( $used[ $key ] >= (int) $limit[0] ) {
                return false;
            }
        }
        foreach ( $limits as $key => $limit ) {
            set_transient( $key, $used[ $key ] + 1, $limit[1] );
        }
        return true;
    }

    /**
     * Whether one more contact may go to HubSpot today. These pushes start
     * from a public endpoint, so without a ceiling a script could fill the
     * merchant's CRM with made-up contacts. Each visitor gets a small part of
     * the site's ceiling, so one script cannot use it all up and stop real
     * contacts from being sent.
     */
    private function hubspot_push_allowed() {
        $key = 'smva_hs_push_' . gmdate( 'Ymd' );
        return $this->take_allowances( array(
            $key . '_' . md5( $this->client_ip() ) => array( apply_filters( 'smva_hubspot_daily_push_limit_per_visitor', 20 ), DAY_IN_SECONDS ),
            $key                                   => array( apply_filters( 'smva_hubspot_daily_push_limit', 200 ), DAY_IN_SECONDS ),
        ) );
    }

    /**
     * Whether a NEW local lead may be started. Updates to a lead already
     * stored always go through. Without this, a script could push every real
     * lead out of the 200-lead list in a few minutes.
     *
     * Each visitor has an hourly and a daily share, so one script cannot use
     * up the site's hourly ceiling and have real leads refused. Half-typed
     * leads and complete ones are counted apart, so a flood of the first
     * never blocks the second.
     *
     * @param string $kind 'fragment' or 'complete'.
     */
    private function new_local_lead_allowed( $kind ) {
        $hour    = gmdate( 'YmdH' );
        $visitor = md5( $this->client_ip() );
        return $this->take_allowances( array(
            'smva_new_leads_' . $hour . '_' . $visitor         => array( apply_filters( 'smva_new_local_leads_per_visitor_hour', 10 ), HOUR_IN_SECONDS ),
            'smva_new_leads_' . gmdate( 'Ymd' ) . '_' . $visitor => array( apply_filters( 'smva_new_local_leads_per_visitor_day', 30 ), DAY_IN_SECONDS ),
            'smva_new_leads_' . $kind . '_' . $hour            => array( apply_filters( 'smva_new_local_leads_per_hour', 60 ), HOUR_IN_SECONDS ),
        ) );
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
            if ( ! $this->new_local_lead_allowed( 'fragment' ) ) {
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
            if ( ! $this->new_local_lead_allowed( 'complete' ) ) {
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
            '<p>' . esc_html__( 'If the site owner has turned on "Call me now", a visitor who asks for a call gives a phone number and an optional name and agrees to the call. A code is texted to that number through the owner\'s Twilio account to confirm it, and the owner\'s voice assistant then phones it. StudioMeta stores the number, the name, the wording the visitor agreed to, the time, the page the request came from, and a one-way hash of the visitor\'s IP address as proof of consent. A visitor who asks not to be called again is not called again from that site.', 'studiometa-voice-ai' ) . '</p>' .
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
            wp_send_json_error( array( 'message' => __( 'Missing value', 'studiometa-voice-ai' ) ), 400 );
        }

        $lead_id = $this->upsert_local_lead_fragment( $session_id, $field, $label, $value, $source );
        if ( ! $lead_id ) {
            wp_send_json_error( array( 'message' => __( 'Could not store lead fragment', 'studiometa-voice-ai' ) ), 500 );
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
            wp_send_json_error( array( 'message' => __( 'Empty lead', 'studiometa-voice-ai' ) ), 400 );
        }

        $source  = sanitize_text_field( wp_unslash( $_POST['source'] ?? 'Widget' ) );
        $lead_id = $this->upsert_local_lead_complete( $session_id, $fields, $source );
        if ( ! $lead_id ) {
            wp_send_json_error( array( 'message' => __( 'Could not store lead', 'studiometa-voice-ai' ) ), 500 );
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
}
