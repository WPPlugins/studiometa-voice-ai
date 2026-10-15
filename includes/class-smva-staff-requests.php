<?php
/**
 * Staff requests — when a visitor asks for something only a person can
 * decide (an exception, a discount, special terms), the agent records it
 * here instead of answering it or letting it drop.
 *
 * The first answer in a conversation should not make the whole thing look
 * resolved. A request stays open until someone on the team closes it, and
 * what the visitor was told to expect is the merchant's own wording, never
 * something the model made up.
 *
 * Requests are stored on this site, not on our backend: the visitor's
 * contact details stay with the business they gave them to, and WordPress's
 * own privacy tools can reach them.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class SMVA_Staff_Requests {

	const TOOL       = 'request_staff_decision';
	const TOOL_CHECK = 'check_staff_request';
	const POST_TYPE  = 'smva_request';
	const PROMPT_KEY = 'smva-staff-requests';

	/**
	 * A request's reference, as the visitor is given it: R- and six characters
	 * nobody can guess. It used to be the post ID (R-231), which told anyone
	 * who asked twice how busy the site was, and could be walked by counting.
	 * Requests made before keep their R-<id>; reference() still answers for
	 * them. No 0/O/1/I, so it survives being read aloud or typed from memory.
	 */
	const REF_META     = '_smva_ref';
	const REF_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	const REF_LENGTH   = 6;

	/** Wrong reference/contact pairs before looking up is paused, as for orders. */
	const CHECK_FAIL_LIMIT  = 5;
	const CHECK_FAIL_WINDOW = HOUR_IN_SECONDS;

	/** Bumped when the tools the agent is given change, so an enabled site re-registers once. */
	const TOOLS_VERSION        = 2;
	const OPTION_TOOLS_VERSION = 'smva_requests_tools_version';

	const OPTION_ENABLED  = 'smva_requests_enabled';
	const OPTION_PROMISE  = 'smva_requests_promise';
	const OPTION_DEADLINE = 'smva_requests_deadline_hours';

	/**
	 * Two addresses with two jobs. The notify address is private: new
	 * requests and reminders go to it and it is never shown to a visitor.
	 * The public address is the only one a reply to a visitor is ever sent
	 * from; it is empty until the merchant enters one meant for the public,
	 * and until then replying by email is simply not offered. The site's
	 * admin email is never used for that — on most sites it is also the
	 * login, and anyone could get it by asking for something.
	 */
	const OPTION_NOTIFY = 'smva_requests_notify_to';
	const OPTION_PUBLIC = 'smva_requests_public_from';

	const CRON_HOOK = 'smva_requests_reminders';

	/** Ways a request can be answered without email, as recorded on closing. */
	const CHANNELS = array( 'phone', 'whatsapp', 'telegram', 'email', 'in_person', 'other' );

	/** Notification mails per hour, so a flood of sessions cannot mail-bomb the owner. */
	const NOTIFY_CAP_PER_HOUR = 50;

	const DEFAULT_DEADLINE_HOURS = 24;

	/** Requests one conversation may open; past this it is spam, not a customer. */
	const MAX_PER_SESSION = 3;

	/**
	 * A second call in the same conversation within this window updates the
	 * open request instead of opening another — the model often calls again
	 * once the visitor adds a detail.
	 */
	const REPEAT_WINDOW = 30 * MINUTE_IN_SECONDS;

	const STATE_OPEN     = 'open';
	const STATE_CLAIMED  = 'claimed';
	const STATE_RESOLVED = 'resolved';

	public function register() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'schedule_reminders' ) );
		SMVA_Site_Tools::instance()->add_handler( self::TOOL, array( $this, 'handle_request' ) );
		SMVA_Site_Tools::instance()->add_handler( self::TOOL_CHECK, array( $this, 'handle_check' ) );
		add_action( 'admin_init', array( $this, 'sync_tools' ) );

		add_action( 'smva_staff_request_created', array( $this, 'notify_new_request' ) );
		add_action( self::CRON_HOOK, array( $this, 'send_reminders' ) );

		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_privacy_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_privacy_eraser' ) );

		foreach ( array( 'save_settings', 'enable', 'disable', 'claim', 'note', 'resolve', 'delete', 'handoff_status', 'handoff_link', 'handoff_wait', 'handoff_unlink' ) as $action ) {
			add_action( 'wp_ajax_smva_requests_' . $action, array( $this, 'ajax_' . $action ) );
		}
	}

	public function schedule_reminders() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	public function register_post_type() {
		register_post_type( self::POST_TYPE, array(
			'label'               => __( 'Staff requests', 'studiometa-voice-ai' ),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'rewrite'             => false,
			'query_var'           => false,
			'supports'            => array(),
		) );
	}

	public static function is_enabled() {
		return '1' === get_option( self::OPTION_ENABLED, '0' );
	}

	public static function deadline_hours() {
		$hours = (int) get_option( self::OPTION_DEADLINE, self::DEFAULT_DEADLINE_HOURS );
		return $hours > 0 ? $hours : self::DEFAULT_DEADLINE_HOURS;
	}

	// ── The tool ──────────────────────────────────────────────────────────

	public function handle_request( $args, $body ) {
		$promise = trim( (string) get_option( self::OPTION_PROMISE, '' ) );
		if ( ! self::is_enabled() || '' === $promise ) {
			return array(
				'saved'   => false,
				'message' => 'Passing requests to the team is not available on this site. Tell the visitor how to contact the business directly instead.',
			);
		}

		$request = isset( $args['request'] ) ? sanitize_textarea_field( (string) $args['request'] ) : '';
		$request = mb_substr( trim( $request ), 0, 1000 );
		if ( '' === $request ) {
			return array(
				'saved'   => false,
				'message' => 'Say in one or two sentences what the visitor is asking the team to decide, then call again.',
			);
		}

		$email = isset( $args['email'] ) ? sanitize_email( (string) $args['email'] ) : '';
		$email = is_email( $email ) ? strtolower( $email ) : '';
		$phone = isset( $args['phone'] ) ? $this->clean_phone( (string) $args['phone'] ) : '';
		if ( '' === $email && '' === $phone ) {
			return array(
				'saved'   => false,
				'message' => 'Ask the visitor for an email address or phone number the team can reply to, then call again with it.',
			);
		}

		$name       = isset( $args['name'] ) ? mb_substr( sanitize_text_field( (string) $args['name'] ), 0, 100 ) : '';
		$session_id = isset( $body['session_id'] ) ? mb_substr( sanitize_text_field( (string) $body['session_id'] ), 0, 100 ) : '';

		$fields = array(
			'request' => $request,
			'email'   => $email,
			'phone'   => $phone,
			'name'    => $name,
		);

		$id = 0;
		if ( '' !== $session_id ) {
			$earlier = $this->session_requests( $session_id );
			$latest  = $earlier ? $earlier[0] : null;

			if ( $latest
				&& self::STATE_OPEN === get_post_meta( $latest->ID, '_smva_state', true )
				&& time() - (int) get_post_time( 'U', true, $latest ) < self::REPEAT_WINDOW ) {
				$id = $this->update_request( $latest->ID, $fields );
			} elseif ( count( $earlier ) >= self::MAX_PER_SESSION ) {
				return array(
					'saved'   => false,
					'message' => 'This conversation has already sent the team as many requests as it can. Tell the visitor the team has their earlier requests and will answer those.',
				);
			}
		}

		if ( ! $id ) {
			$id = $this->create_request( $fields, $session_id );
		}
		if ( ! $id ) {
			return array(
				'saved'   => false,
				'message' => 'The request could not be recorded. Tell the visitor how to contact the business directly instead.',
			);
		}

		$result = array(
			'saved'        => true,
			'reference'    => self::reference( $id ),
			'tell_visitor' => $promise,
			'note'         => 'Tell the visitor what tell_visitor says, in their language, and give them the reference. Add no promise of your own: do not say the request will be approved, and give no timeframe beyond what tell_visitor says.',
		);

		return $result;
	}

	/**
	 * check_staff_request: where a request the visitor made earlier stands.
	 *
	 * The reference alone is never enough, the same rule as the order lookup
	 * (see SMVA_WooCommerce::tool_order_status): it travels in chat
	 * transcripts and email subjects, so it is a label, not a key. The visitor
	 * must also give the email or phone the request was made with. A wrong
	 * pair and a reference that does not exist get the same answer, and five
	 * misses pause looking up for an hour — per conversation, per reference
	 * and per contact, so neither a list of references nor a list of emails
	 * can be walked.
	 *
	 * What comes back is the state and when, never the team's notes or the
	 * text of their reply: knowing someone's email and reference proves
	 * little enough that the answer itself must not be worth stealing.
	 */
	public function handle_check( $args, $body ) {
		if ( ! self::is_enabled() ) {
			return array( 'found' => false, 'message' => 'Requests cannot be looked up on this site.' );
		}
		$ref        = isset( $args['reference'] ) ? (string) $args['reference'] : '';
		$email      = isset( $args['email'] ) ? strtolower( trim( sanitize_email( (string) $args['email'] ) ) ) : '';
		$phone      = isset( $args['phone'] ) ? $this->clean_phone( (string) $args['phone'] ) : '';
		$session_id = isset( $body['session_id'] ) ? (string) $body['session_id'] : '';

		if ( '' === trim( $ref ) || ( '' === $email && '' === $phone ) ) {
			return array(
				'found'   => false,
				'message' => 'Ask for the reference (it starts with R-) and the email address or phone number the request was made with, then call again with both.',
			);
		}

		$keys = $this->check_fail_keys( $ref, $email . '|' . $phone, $session_id );
		if ( $this->check_locked( $keys ) ) {
			return array( 'found' => false, 'message' => 'Too many tries. Tell the visitor to try again later, or to reply to the email they got when the request was made.' );
		}

		$id    = $this->find_by_reference( $ref );
		$match = false;
		if ( $id ) {
			$on_file_email = strtolower( (string) get_post_meta( $id, '_smva_email', true ) );
			$on_file_phone = (string) get_post_meta( $id, '_smva_phone', true );
			$match = ( '' !== $email && '' !== $on_file_email && hash_equals( $on_file_email, $email ) )
				|| ( '' !== $phone && '' !== $on_file_phone && ltrim( $on_file_phone, '+' ) === ltrim( $phone, '+' ) );
		}
		if ( ! $match ) {
			$this->record_failed_check( $keys );
			return array(
				'found'   => false,
				'message' => 'No request matches that reference and contact detail. Ask the visitor to check both — do not say which one is wrong.',
			);
		}

		$state = (string) get_post_meta( $id, '_smva_state', true );
		$out   = array(
			'found'     => true,
			'reference' => self::reference( $id ),
			'made_on'   => get_the_date( 'Y-m-d', $id ),
		);
		if ( self::STATE_RESOLVED === $state ) {
			$via = '';
			foreach ( array_reverse( (array) get_post_meta( $id, '_smva_history', true ) ) as $event ) {
				if ( isset( $event['event'] ) && 'resolved' === $event['event'] ) {
					$via = (string) ( $event['via'] ?? '' );
					break;
				}
			}
			$out['status']      = 'answered';
			$out['answered_by'] = 'reply_email' === $via || 'email' === $via ? 'email' : ( '' !== $via ? $via : 'the team' );
			$out['note']        = 'Tell the visitor the team has answered it, and how. Do not guess what the answer was.';
		} elseif ( self::STATE_CLAIMED === $state ) {
			$out['status'] = 'in_progress';
			$out['note']   = 'Tell the visitor someone on the team is working on it. Give no timeframe.';
		} else {
			$out['status'] = 'waiting';
			$out['note']   = 'Tell the visitor it is with the team and has not been picked up yet. Give no timeframe beyond what they were told when it was made.';
		}
		return $out;
	}

	/** Transient keys misses are counted under; hashed so no reference or contact is stored. */
	private function check_fail_keys( $ref, $contact, $session_id ) {
		$keys = array(
			'smva_rq_check_fail_r_' . md5( strtoupper( preg_replace( '/[\s\-]+/', '', $ref ) ) ),
			'smva_rq_check_fail_c_' . md5( $contact ),
		);
		if ( '' !== $session_id ) {
			$keys[] = 'smva_rq_check_fail_s_' . md5( $session_id );
		}
		return $keys;
	}

	private function check_locked( $keys ) {
		foreach ( $keys as $key ) {
			if ( (int) get_transient( $key ) >= self::CHECK_FAIL_LIMIT ) {
				return true;
			}
		}
		return false;
	}

	/** Same window rule as the order lookup: it starts at the first miss and is never extended. */
	private function record_failed_check( $keys ) {
		foreach ( $keys as $key ) {
			$count = (int) get_transient( $key );
			if ( 0 === $count ) {
				set_transient( $key, 1, self::CHECK_FAIL_WINDOW );
				set_transient( $key . '_until', time() + self::CHECK_FAIL_WINDOW, self::CHECK_FAIL_WINDOW );
			} else {
				$remaining = (int) get_transient( $key . '_until' ) - time();
				set_transient( $key, $count + 1, max( 1, $remaining ) );
			}
		}
	}

	public static function reference( $id ) {
		$ref = (string) get_post_meta( (int) $id, self::REF_META, true );
		return '' !== $ref ? $ref : 'R-' . (int) $id;
	}

	private function new_reference() {
		for ( $try = 0; $try < 10; $try++ ) {
			$ref = 'R-';
			for ( $i = 0; $i < self::REF_LENGTH; $i++ ) {
				$ref .= self::REF_ALPHABET[ random_int( 0, strlen( self::REF_ALPHABET ) - 1 ) ];
			}
			if ( ! $this->find_by_reference( $ref ) ) {
				return $ref;
			}
		}
		return '';
	}

	/** The request a reference names, or 0. Accepts the old R-<id> form too. */
	private function find_by_reference( $ref ) {
		// Visitors type it every which way: "r-7k3q9a", "R 7K3Q9A", "7K3Q9A".
		$ref = strtoupper( preg_replace( '/[\s\-]+/', '', SMVA_Site_Tools::normalize_digits( (string) $ref ) ) );
		if ( 'R' === substr( $ref, 0, 1 ) && ( self::REF_LENGTH + 1 === strlen( $ref ) || ctype_digit( substr( $ref, 1 ) ) ) ) {
			$ref = substr( $ref, 1 );
		}
		$ref = 'R-' . $ref;
		if ( preg_match( '/^R-(\d+)$/', $ref, $m ) ) {
			$id = (int) $m[1];
			// Only a request that never got a random reference answers to its number.
			return self::POST_TYPE === get_post_type( $id ) && '' === (string) get_post_meta( $id, self::REF_META, true ) ? $id : 0;
		}
		if ( ! preg_match( '/^R-[' . self::REF_ALPHABET . ']{' . self::REF_LENGTH . '}$/', $ref ) ) {
			return 0;
		}
		$found = get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => self::REF_META, // phpcs:ignore WordPress.DB.SlowDBQuery -- private post type, a handful of rows per site
			'meta_value'     => $ref, // phpcs:ignore WordPress.DB.SlowDBQuery -- private post type, a handful of rows per site
			'no_found_rows'  => true,
		) );
		return $found ? (int) $found[0] : 0;
	}

	/** Digits and a leading +, from whatever script the visitor typed them in. */
	private function clean_phone( $phone ) {
		$phone  = SMVA_Site_Tools::normalize_digits( $phone );
		$plus   = 0 === strpos( ltrim( $phone ), '+' ) ? '+' : '';
		$digits = preg_replace( '/\D/', '', $phone );
		$len    = strlen( $digits );
		return ( $len >= 7 && $len <= 15 ) ? $plus . $digits : '';
	}

	/** This conversation's requests, newest first. */
	private function session_requests( $session_id ) {
		return get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => self::MAX_PER_SESSION + 1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_key'       => '_smva_session_id', // phpcs:ignore WordPress.DB.SlowDBQuery -- private post type, a handful of rows per site
			'meta_value'     => $session_id, // phpcs:ignore WordPress.DB.SlowDBQuery -- private post type, a handful of rows per site
			'no_found_rows'  => true,
		) );
	}

	private function create_request( $fields, $session_id ) {
		$id = wp_insert_post( array(
			'post_type'    => self::POST_TYPE,
			// Private, so even a misconfigured theme or query can never
			// render a visitor's request on the front end.
			'post_status'  => 'private',
			'post_title'   => 'Staff request',
			'post_content' => $fields['request'],
		), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}

		$ref = $this->new_reference();
		if ( '' !== $ref ) {
			update_post_meta( $id, self::REF_META, $ref );
		}
		wp_update_post( array( 'ID' => $id, 'post_title' => self::reference( $id ) ) );
		update_post_meta( $id, '_smva_state', self::STATE_OPEN );
		update_post_meta( $id, '_smva_session_id', $session_id );
		update_post_meta( $id, '_smva_email', $fields['email'] );
		update_post_meta( $id, '_smva_phone', $fields['phone'] );
		update_post_meta( $id, '_smva_name', $fields['name'] );
		update_post_meta( $id, '_smva_due', time() + self::deadline_hours() * HOUR_IN_SECONDS );
		$this->add_history( $id, 'created' );

		/** Fires once a new request is stored; notifications hook in here. */
		do_action( 'smva_staff_request_created', $id );
		return $id;
	}

	/** Takes the newer wording, and keeps any contact detail the new call left out. */
	private function update_request( $id, $fields ) {
		wp_update_post( array( 'ID' => $id, 'post_content' => $fields['request'] ) );
		foreach ( array( 'email', 'phone', 'name' ) as $key ) {
			if ( '' !== $fields[ $key ] ) {
				update_post_meta( $id, '_smva_' . $key, $fields[ $key ] );
			}
		}
		$this->add_history( $id, 'updated' );
		return $id;
	}

	private function add_history( $id, $event, $note = '', $via = '' ) {
		$history   = get_post_meta( $id, '_smva_history', true );
		$history   = is_array( $history ) ? $history : array();
		$history[] = array(
			'time'  => time(),
			'event' => $event,
			'user'  => get_current_user_id(),
			'note'  => $note,
			'via'   => $via,
		);
		update_post_meta( $id, '_smva_history', $history );
	}

	// ── Reading requests for the admin screen ─────────────────────────────

	/** @return array{posts: WP_Post[], total: int} */
	public static function query( $state = '', $page = 1, $per_page = 25 ) {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => $per_page,
			'paged'          => max( 1, (int) $page ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( in_array( $state, array( self::STATE_OPEN, self::STATE_CLAIMED, self::STATE_RESOLVED ), true ) ) {
			$args['meta_key']   = '_smva_state'; // phpcs:ignore WordPress.DB.SlowDBQuery -- private post type, a handful of rows per site
			$args['meta_value'] = $state; // phpcs:ignore WordPress.DB.SlowDBQuery -- private post type, a handful of rows per site
		}
		$q = new WP_Query( $args );
		return array( 'posts' => $q->posts, 'total' => (int) $q->found_posts );
	}

	/** Requests nobody has taken yet — the number on the menu. */
	public static function open_count() {
		return self::query( self::STATE_OPEN, 1, 1 )['total'];
	}

	public static function notify_address() {
		foreach ( array( get_option( self::OPTION_NOTIFY, '' ), get_option( 'smva_lead_email_to', '' ), get_option( 'admin_email', '' ) ) as $candidate ) {
			$candidate = sanitize_email( (string) $candidate );
			if ( is_email( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/** '' until the merchant has entered an address meant for the public. */
	public static function public_address() {
		$address = sanitize_email( (string) get_option( self::OPTION_PUBLIC, '' ) );
		return is_email( $address ) ? $address : '';
	}

	// ── Keeping administrator logins out of visitors' inboxes ─────────────
	//
	// WordPress accepts an email address as the username, so the address of
	// any administrator account is half of a login. A reply to a visitor
	// must never carry one — not as the public address the merchant typed,
	// and not as a sender an SMTP plugin forces onto every outgoing email,
	// which on a typical small site is exactly the admin's own address.

	/** Lower-cased emails of every administrator account. */
	public static function admin_emails() {
		$emails = wp_list_pluck( get_users( array( 'role' => 'administrator', 'fields' => array( 'user_email' ) ) ), 'user_email' );
		$emails[] = (string) get_option( 'admin_email', '' );
		return array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'trim', $emails ) ) ) ) );
	}

	public static function is_admin_email( $email ) {
		return in_array( strtolower( trim( (string) $email ) ), self::admin_emails(), true );
	}

	/**
	 * The sender an SMTP plugin will put on a reply to a visitor in place of
	 * the public address, or '' when it will not change it. Covers the two
	 * most common plugins; the send-time check in guard_reply_sender() is a
	 * backstop for the rest, but it cannot see a sender that is applied
	 * after it runs, which is why this has to be right.
	 *
	 * FluentSMTP does not need "force from email" to do this. Unless the
	 * From address belongs to one of its own connections, it sends as the
	 * default connection's sender — found on studiometa.io, where a reply
	 * went out as the administrator's login address with forcing switched
	 * off. So an address FluentSMTP has not been set up to send as is
	 * treated as replaced by the default sender.
	 */
	public static function forced_sender() {
		$fluent = get_option( 'fluentmail-settings' );
		if ( is_array( $fluent ) && ! empty( $fluent['connections'] ) && is_array( $fluent['connections'] ) ) {
			$default = $fluent['misc']['default_connection'] ?? '';
			$conn    = isset( $fluent['connections'][ $default ] ) ? $fluent['connections'][ $default ] : reset( $fluent['connections'] );
			$p       = is_array( $conn ) && isset( $conn['provider_settings'] ) ? $conn['provider_settings'] : array();
			$sender  = strtolower( (string) ( $p['sender_email'] ?? '' ) );
			if ( is_email( $sender ) ) {
				if ( 'yes' === ( $p['force_from_email'] ?? '' ) ) {
					return $sender;
				}
				// Every address FluentSMTP is set up to send as.
				$known = array();
				foreach ( $fluent['connections'] as $c ) {
					$known[] = strtolower( (string) ( $c['provider_settings']['sender_email'] ?? '' ) );
				}
				foreach ( array_keys( (array) ( $fluent['mappings'] ?? array() ) ) as $mapped ) {
					$known[] = strtolower( (string) $mapped );
				}
				$public = strtolower( self::public_address() );
				if ( '' === $public || ! in_array( $public, $known, true ) ) {
					return $sender;
				}
			}
		}

		$wpms = get_option( 'wp_mail_smtp' );
		if ( is_array( $wpms ) && ! empty( $wpms['mail']['from_email_force'] ) && is_email( $wpms['mail']['from_email'] ?? '' ) ) {
			return strtolower( $wpms['mail']['from_email'] );
		}

		return '';
	}

	/** Why replying by email is not possible right now, or '' when it is. */
	public static function reply_blocked_reason() {
		if ( '' === self::public_address() ) {
			return __( 'Add a public reply address in the settings above before replying by email.', 'studiometa-voice-ai' );
		}
		$forced = self::forced_sender();
		if ( '' !== $forced && self::is_admin_email( $forced ) ) {
			return sprintf(
				/* translators: %s: email address */
				__( 'Your SMTP plugin would send replies to visitors as %s, which is also the email of an administrator account on this site. Visitors would see your login address, so replying by email is turned off. Give that administrator a private email address, or set your SMTP plugin up to send as the public reply address.', 'studiometa-voice-ai' ),
				$forced
			);
		}
		return '';
	}

	public static function can_reply_by_email() {
		return '' === self::reply_blocked_reason();
	}

	/**
	 * phpmailer_init, during a reply to a visitor only: if whatever ends up
	 * as the sender is an administrator's address, empty the recipients so
	 * the send fails and the request stays open, instead of mailing it out.
	 */
	public function guard_reply_sender( $phpmailer ) {
		if ( self::is_admin_email( $phpmailer->From ) ) {
			$phpmailer->clearAllRecipients();
			$this->reply_sender_blocked = true;
		}
	}

	/** Set by guard_reply_sender() when it stopped a reply. */
	private $reply_sender_blocked = false;

	// ── Mail to the business ──────────────────────────────────────────────
	//
	// Plain text only, and nothing a visitor typed goes into a header or the
	// subject: those are built from the reference and the site name.

	public function notify_new_request( $id ) {
		$cap_key = 'smva_requests_notify_' . gmdate( 'YmdH' );
		$sent    = (int) get_transient( $cap_key );
		$to      = self::notify_address();
		if ( $sent >= self::NOTIFY_CAP_PER_HOUR || '' === $to ) {
			return;
		}

		$ref  = self::reference( $id );
		$site = self::site_name();
		$due  = (int) get_post_meta( $id, '_smva_due', true );

		/* translators: 1: request reference such as R-12, 2: website name */
		$subject = sprintf( __( 'New request %1$s from a visitor on %2$s', 'studiometa-voice-ai' ), $ref, $site );

		$lines   = $this->request_summary_lines( $id );
		$lines[] = '';
		/* translators: %s: date and time */
		$lines[] = sprintf( __( 'The visitor was told to expect an answer. Deadline: %s', 'studiometa-voice-ai' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $due ) );
		$lines[] = __( 'Open it:', 'studiometa-voice-ai' ) . ' ' . self::admin_link( $id );

		if ( wp_mail( $to, $subject, implode( "\n", $lines ) ) ) {
			set_transient( $cap_key, $sent + 1, HOUR_IN_SECONDS );
		}
	}

	/** Hourly: one reminder per request that is past its deadline and still untaken. */
	public function send_reminders() {
		$to = self::notify_address();
		if ( '' === $to ) {
			return;
		}
		$overdue = get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => 20,
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- private post type, a handful of rows per site
				array( 'key' => '_smva_state', 'value' => self::STATE_OPEN ),
				array( 'key' => '_smva_due', 'value' => time(), 'compare' => '<', 'type' => 'NUMERIC' ),
				array( 'key' => '_smva_reminded', 'compare' => 'NOT EXISTS' ),
			),
		) );

		foreach ( $overdue as $post ) {
			$ref = self::reference( $post->ID );
			/* translators: 1: request reference such as R-12, 2: website name */
			$subject = sprintf( __( 'Request %1$s on %2$s is past its deadline', 'studiometa-voice-ai' ), $ref, self::site_name() );
			$lines   = array_merge(
				array( __( 'Nobody has taken this request yet, and the time the visitor was told to expect an answer has passed.', 'studiometa-voice-ai' ), '' ),
				$this->request_summary_lines( $post->ID ),
				array( '', __( 'Open it:', 'studiometa-voice-ai' ) . ' ' . self::admin_link( $post->ID ) )
			);
			if ( wp_mail( $to, $subject, implode( "\n", $lines ) ) ) {
				update_post_meta( $post->ID, '_smva_reminded', time() );
				$this->add_history( $post->ID, 'reminded' );
			}
		}
	}

	private function request_summary_lines( $id ) {
		$lines = array(
			__( 'What the visitor asked:', 'studiometa-voice-ai' ),
			(string) get_post_field( 'post_content', $id ),
			'',
			__( 'How to reach them:', 'studiometa-voice-ai' ),
		);
		foreach ( array(
			'_smva_name'  => __( 'Name:', 'studiometa-voice-ai' ),
			'_smva_email' => __( 'Email:', 'studiometa-voice-ai' ),
			'_smva_phone' => __( 'Phone:', 'studiometa-voice-ai' ),
		) as $key => $label ) {
			$value = (string) get_post_meta( $id, $key, true );
			if ( '' !== $value ) {
				$lines[] = $label . ' ' . $value;
			}
		}
		return $lines;
	}

	private static function admin_link( $id ) {
		return admin_url( 'admin.php?page=smva&tab=requests#' . self::reference( $id ) );
	}

	/** The site name, made safe to put inside a mail header. */
	private static function site_name() {
		$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return trim( str_replace( array( "\r", "\n", '<', '>', '"' ), '', $name ) );
	}

	// ── WordPress's personal-data export and erase tools ──────────────────
	//
	// A request is found by the email given with it, and also by that email
	// appearing in the request text, since visitors type it there too. A
	// request left with only a phone number cannot be found this way;
	// WordPress's tools work by email.

	const PRIVACY_KEY      = 'studiometa-voice-ai-requests';
	const PRIVACY_PER_PAGE = 50;

	public function register_privacy_exporter( $exporters ) {
		$exporters[ self::PRIVACY_KEY ] = array(
			'exporter_friendly_name' => __( 'StudioMeta Voice AI staff requests', 'studiometa-voice-ai' ),
			'callback'               => array( $this, 'privacy_export' ),
		);
		return $exporters;
	}

	public function register_privacy_eraser( $erasers ) {
		$erasers[ self::PRIVACY_KEY ] = array(
			'eraser_friendly_name' => __( 'StudioMeta Voice AI staff requests', 'studiometa-voice-ai' ),
			'callback'             => array( $this, 'privacy_erase' ),
		);
		return $erasers;
	}

	/** IDs of every request tied to this email address, oldest first. */
	private function ids_for_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( ! is_email( $email ) ) {
			return array();
		}
		$base = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);
		$by_field = get_posts( array_merge( $base, array( 'meta_key' => '_smva_email', 'meta_value' => $email ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- private post type, a handful of rows per site
		$by_text  = get_posts( array_merge( $base, array( 's' => $email, 'search_columns' => array( 'post_content' ) ) ) );
		// 's' matches loosely; keep only real occurrences of the address.
		$by_text = array_filter( $by_text, function ( $id ) use ( $email ) {
			return false !== stripos( (string) get_post_field( 'post_content', $id ), $email );
		} );
		$ids = array_unique( array_map( 'intval', array_merge( $by_field, $by_text ) ) );
		sort( $ids );
		return $ids;
	}

	public function privacy_export( $email_address, $page = 1 ) {
		$ids   = $this->ids_for_email( $email_address );
		$slice = array_slice( $ids, ( max( 1, (int) $page ) - 1 ) * self::PRIVACY_PER_PAGE, self::PRIVACY_PER_PAGE );
		$items = array();

		foreach ( $slice as $id ) {
			$data = array(
				array( 'name' => __( 'Reference', 'studiometa-voice-ai' ), 'value' => self::reference( $id ) ),
				array( 'name' => __( 'Request', 'studiometa-voice-ai' ), 'value' => (string) get_post_field( 'post_content', $id ) ),
				array( 'name' => __( 'Received', 'studiometa-voice-ai' ), 'value' => get_the_date( 'Y-m-d H:i', $id ) ),
				array( 'name' => __( 'Status', 'studiometa-voice-ai' ), 'value' => (string) get_post_meta( $id, '_smva_state', true ) ),
			);
			foreach ( array(
				'_smva_name'         => __( 'Name', 'studiometa-voice-ai' ),
				'_smva_email'        => __( 'Email', 'studiometa-voice-ai' ),
				'_smva_phone'        => __( 'Phone', 'studiometa-voice-ai' ),
				'_smva_continued_on' => __( 'Continued on', 'studiometa-voice-ai' ),
				'_smva_told'         => __( 'What the visitor was told', 'studiometa-voice-ai' ),
			) as $key => $label ) {
				$value = (string) get_post_meta( $id, $key, true );
				if ( '' !== $value ) {
					$data[] = array( 'name' => $label, 'value' => $value );
				}
			}
			$history = get_post_meta( $id, '_smva_history', true );
			foreach ( is_array( $history ) ? $history : array() as $entry ) {
				if ( 'note' === $entry['event'] && '' !== (string) $entry['note'] ) {
					$data[] = array( 'name' => __( 'Note by the team', 'studiometa-voice-ai' ), 'value' => (string) $entry['note'] );
				}
			}

			$items[] = array(
				'group_id'    => 'smva-staff-requests',
				'group_label' => __( 'Requests passed to the team', 'studiometa-voice-ai' ),
				'item_id'     => 'smva-request-' . $id,
				'data'        => $data,
			);
		}

		return array( 'data' => $items, 'done' => count( $slice ) < self::PRIVACY_PER_PAGE );
	}

	/**
	 * Deletes the whole request: it exists only because of this person. What
	 * cannot be reached from here is said in the result rather than implied
	 * to be gone — the conversation on StudioMeta's servers, and any chat the
	 * visitor carried on in WhatsApp or Telegram.
	 */
	public function privacy_erase( $email_address, $page = 1 ) {
		$ids       = array_slice( $this->ids_for_email( $email_address ), 0, self::PRIVACY_PER_PAGE );
		$removed   = 0;
		$messaging = false;
		foreach ( $ids as $id ) {
			if ( '' !== (string) get_post_meta( $id, '_smva_continued_on', true ) ) {
				$messaging = true;
			}
			if ( wp_delete_post( $id, true ) ) {
				$removed++;
			}
		}

		$messages = array();
		if ( $removed > 0 ) {
			$messages[] = __( 'The conversations behind these requests are held on StudioMeta\'s servers and were not removed by this request. Ask StudioMeta to delete them.', 'studiometa-voice-ai' );
		}
		if ( $messaging ) {
			$messages[] = __( 'This visitor continued at least one request on WhatsApp or Telegram. Those chats are in your own messaging account and must be deleted there.', 'studiometa-voice-ai' );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => count( $ids ) < self::PRIVACY_PER_PAGE,
		);
	}

	// ── Admin actions ─────────────────────────────────────────────────────

	private function guard() {
		check_ajax_referer( 'smva_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'studiometa-voice-ai' ) ), 403 );
		}
	}

	private function posted( $key ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- nonce checked in guard(), each value sanitized by its caller
	}

	/** The request named in the POST, or a JSON error. */
	private function posted_request() {
		$id = absint( $this->posted( 'id' ) );
		if ( ! $id || self::POST_TYPE !== get_post_type( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That request no longer exists.', 'studiometa-voice-ai' ) ) );
		}
		return $id;
	}

	public function ajax_save_settings() {
		$this->guard();

		$promise  = mb_substr( trim( sanitize_textarea_field( (string) $this->posted( 'promise' ) ) ), 0, 500 );
		$deadline = min( 168, max( 1, absint( $this->posted( 'deadline' ) ) ) );
		$notify   = sanitize_email( (string) $this->posted( 'notify_to' ) );
		$public   = sanitize_email( (string) $this->posted( 'public_from' ) );

		$errors = array();
		if ( '' === $promise && self::is_enabled() ) {
			$errors[] = __( 'Visitors are told this when a request is recorded, so it cannot be empty while the feature is on.', 'studiometa-voice-ai' );
		}
		if ( '' !== (string) $this->posted( 'notify_to' ) && ! is_email( $notify ) ) {
			$errors[] = __( 'The notification address is not a valid email address.', 'studiometa-voice-ai' );
		}
		if ( '' !== (string) $this->posted( 'public_from' ) && ! is_email( $public ) ) {
			$errors[] = __( 'The public reply address is not a valid email address.', 'studiometa-voice-ai' );
		} elseif ( '' !== $public && self::is_admin_email( $public ) ) {
			$errors[] = __( 'The public reply address is the email of an administrator account, which is half of a login. Use an address meant for the public, such as support@ or hello@.', 'studiometa-voice-ai' );
		}
		if ( $errors ) {
			wp_send_json_error( array( 'message' => implode( ' ', $errors ) ) );
		}

		update_option( self::OPTION_PROMISE, $promise );
		update_option( self::OPTION_DEADLINE, $deadline );
		update_option( self::OPTION_NOTIFY, $notify );
		update_option( self::OPTION_PUBLIC, $public );
		wp_send_json_success( array( 'message' => __( 'Saved.', 'studiometa-voice-ai' ) ) );
	}

	// ── Live chat with the team (Telegram) ───────────────────────────────
	//
	// The live handoff itself runs on the StudioMeta backend, which owns the
	// bot; this site only connects its team group and sets the wait. Nothing
	// here is stored locally except the wait, so it can be shown before a group
	// is connected and sent along when one is.

	const OPTION_HANDOFF_WAIT = 'smva_handoff_wait_seconds';
	const HANDOFF_WAITS       = array( 30, 60, 120, 180, 300, 600 );

	public static function handoff_wait() {
		$wait = absint( get_option( self::OPTION_HANDOFF_WAIT, 120 ) );
		return in_array( $wait, self::HANDOFF_WAITS, true ) ? $wait : 120;
	}

	/** POST to /plugin/handoff/{path} with this site's credentials. */
	private function handoff_backend( $path, $fields = array() ) {
		$response = wp_remote_post( SMVA_API_V1 . '/plugin/handoff/' . $path, array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array_merge( array(
				'license_key'    => get_option( 'smva_license_key', '' ),
				'internal_token' => get_option( 'smva_internal_token', '' ),
			), $fields ) ),
			'timeout' => 10,
		) );
		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'message' => __( 'Could not reach StudioMeta. Try again in a minute.', 'studiometa-voice-ai' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( wp_remote_retrieve_response_code( $response ) >= 400 || ! is_array( $data ) ) {
			$message = is_array( $data ) && ! empty( $data['error'] ) ? sanitize_text_field( $data['error'] ) : __( 'StudioMeta could not do that right now. Try again in a minute.', 'studiometa-voice-ai' );
			return array( 'ok' => false, 'message' => $message );
		}
		return array( 'ok' => true, 'data' => $data );
	}

	private function posted_wait() {
		$wait = absint( $this->posted( 'wait' ) );
		return in_array( $wait, self::HANDOFF_WAITS, true ) ? $wait : self::handoff_wait();
	}

	public function ajax_handoff_status() {
		$this->guard();
		$result = $this->handoff_backend( 'status' );
		if ( ! $result['ok'] ) {
			wp_send_json_error( $result );
		}
		$data = $result['data'];
		wp_send_json_success( array(
			'available'    => ! empty( $data['available'] ),
			'linked'       => ! empty( $data['linked'] ),
			// Only a definite "no" warns; null means Telegram could not be asked.
			'sees_messages' => array_key_exists( 'sees_messages', $data ) && null !== $data['sees_messages'] ? (bool) $data['sees_messages'] : null,
			'chat_title'   => sanitize_text_field( (string) ( $data['chat_title'] ?? '' ) ),
			'bot_username' => sanitize_text_field( (string) ( $data['bot_username'] ?? '' ) ),
			'wait'         => self::handoff_wait(),
		) );
	}

	public function ajax_handoff_link() {
		$this->guard();
		$wait = $this->posted_wait();
		update_option( self::OPTION_HANDOFF_WAIT, $wait, false );
		$result = $this->handoff_backend( 'link-code', array( 'wait_seconds' => $wait ) );
		if ( ! $result['ok'] ) {
			wp_send_json_error( $result );
		}
		$data = $result['data'];
		$add  = esc_url_raw( (string) ( $data['add_url'] ?? '' ), array( 'https' ) );
		wp_send_json_success( array(
			'add_url'      => 0 === strpos( $add, 'https://t.me/' ) ? $add : '',
			'command'      => sanitize_text_field( (string) ( $data['command'] ?? '' ) ),
			'bot_username' => sanitize_text_field( (string) ( $data['bot_username'] ?? '' ) ),
			'expires_in'   => absint( $data['expires_in'] ?? 600 ),
		) );
	}

	public function ajax_handoff_wait() {
		$this->guard();
		$wait = $this->posted_wait();
		update_option( self::OPTION_HANDOFF_WAIT, $wait, false );
		$result = $this->handoff_backend( 'settings', array( 'wait_seconds' => $wait ) );
		$result['ok'] ? wp_send_json_success( array( 'message' => __( 'Saved.', 'studiometa-voice-ai' ) ) ) : wp_send_json_error( $result );
	}

	public function ajax_handoff_unlink() {
		$this->guard();
		$result = $this->handoff_backend( 'unlink' );
		$result['ok'] ? wp_send_json_success( array( 'message' => __( 'Disconnected.', 'studiometa-voice-ai' ) ) ) : wp_send_json_error( $result );
	}

	public function ajax_enable() {
		$this->guard();
		$result = $this->enable();
		$result['ok'] ? wp_send_json_success( array( 'message' => __( 'Staff requests turned on.', 'studiometa-voice-ai' ) ) ) : wp_send_json_error( $result );
	}

	public function ajax_disable() {
		$this->guard();
		$result = $this->disable();
		$result['ok'] ? wp_send_json_success( array( 'message' => __( 'Staff requests turned off.', 'studiometa-voice-ai' ) ) ) : wp_send_json_error( $result );
	}

	public function ajax_claim() {
		$this->guard();
		$id = $this->posted_request();
		if ( self::STATE_OPEN !== get_post_meta( $id, '_smva_state', true ) ) {
			wp_send_json_error( array( 'message' => __( 'Someone has already taken this request.', 'studiometa-voice-ai' ) ) );
		}
		update_post_meta( $id, '_smva_state', self::STATE_CLAIMED );
		update_post_meta( $id, '_smva_owner', get_current_user_id() );
		$this->add_history( $id, 'claimed' );
		wp_send_json_success();
	}

	public function ajax_note() {
		$this->guard();
		$id   = $this->posted_request();
		$note = mb_substr( trim( sanitize_textarea_field( (string) $this->posted( 'note' ) ) ), 0, 1000 );
		if ( '' === $note ) {
			wp_send_json_error( array( 'message' => __( 'Write the note first.', 'studiometa-voice-ai' ) ) );
		}
		$this->add_history( $id, 'note', $note );
		wp_send_json_success();
	}

	/**
	 * Closing always records what the visitor was told, so nobody later has
	 * to guess. Either the reply goes out by email from the public address,
	 * or the person closing it says how they answered and what they said.
	 */
	public function ajax_resolve() {
		$this->guard();
		$id = $this->posted_request();
		if ( self::STATE_RESOLVED === get_post_meta( $id, '_smva_state', true ) ) {
			wp_send_json_error( array( 'message' => __( 'This request is already closed.', 'studiometa-voice-ai' ) ) );
		}

		$mode = (string) $this->posted( 'mode' );
		$text = mb_substr( trim( sanitize_textarea_field( (string) $this->posted( 'text' ) ) ), 0, 5000 );
		if ( '' === $text ) {
			wp_send_json_error( array( 'message' => __( 'Write what the visitor was told before closing.', 'studiometa-voice-ai' ) ) );
		}

		if ( 'email' === $mode ) {
			$from    = self::public_address();
			$to      = sanitize_email( (string) get_post_meta( $id, '_smva_email', true ) );
			$blocked = self::reply_blocked_reason();
			if ( '' !== $blocked ) {
				wp_send_json_error( array( 'message' => $blocked ) );
			}
			if ( ! is_email( $to ) ) {
				wp_send_json_error( array( 'message' => __( 'This visitor left no email address. Close it with how you did reach them.', 'studiometa-voice-ai' ) ) );
			}
			$ref  = self::reference( $id );
			$site = self::site_name();
			/* translators: 1: website name, 2: request reference such as R-12 */
			$subject = sprintf( __( '%1$s: about your request %2$s', 'studiometa-voice-ai' ), $site, $ref );
			$body    = $text . "\n\n— " . $site . "\n" . __( 'Reference:', 'studiometa-voice-ai' ) . ' ' . $ref;
			$headers = array(
				'Content-Type: text/plain; charset=UTF-8',
				'From: ' . $site . ' <' . $from . '>',
				'Reply-To: ' . $from,
			);
			$this->reply_sender_blocked = false;
			add_action( 'phpmailer_init', array( $this, 'guard_reply_sender' ), PHP_INT_MAX );
			$sent = wp_mail( $to, $subject, $body, $headers );
			remove_action( 'phpmailer_init', array( $this, 'guard_reply_sender' ), PHP_INT_MAX );
			if ( $this->reply_sender_blocked ) {
				wp_send_json_error( array( 'message' => __( 'Not sent: this site\'s mail setup would have shown the visitor the email of an administrator account as the sender. The request is still open. Have your SMTP plugin send as a public address, or reach the visitor another way.', 'studiometa-voice-ai' ) ) );
			}
			if ( ! $sent ) {
				wp_send_json_error( array( 'message' => __( 'The email could not be sent, so the request is still open. Check that this site can send mail.', 'studiometa-voice-ai' ) ) );
			}
			$via = 'reply_email';
		} else {
			$via = (string) $this->posted( 'channel' );
			if ( ! in_array( $via, self::CHANNELS, true ) ) {
				wp_send_json_error( array( 'message' => __( 'Choose how you reached the visitor.', 'studiometa-voice-ai' ) ) );
			}
		}

		update_post_meta( $id, '_smva_state', self::STATE_RESOLVED );
		update_post_meta( $id, '_smva_told', $text );
		update_post_meta( $id, '_smva_told_via', $via );
		update_post_meta( $id, '_smva_resolved_by', get_current_user_id() );
		update_post_meta( $id, '_smva_resolved_at', time() );
		$this->add_history( $id, 'resolved', $text, $via );
		wp_send_json_success();
	}

	/** Only closed requests can be deleted, so an unanswered one is never lost by a stray click. */
	public function ajax_delete() {
		$this->guard();
		$id = $this->posted_request();
		if ( self::STATE_RESOLVED !== get_post_meta( $id, '_smva_state', true ) ) {
			wp_send_json_error( array( 'message' => __( 'Close the request before deleting it.', 'studiometa-voice-ai' ) ) );
		}
		wp_delete_post( $id, true );
		wp_send_json_success();
	}

	// ── Connecting the tool to the agent ──────────────────────────────────

	/**
	 * Register the tool with the agent. Refuses without a promise to give the
	 * visitor: the whole point is that what they are told comes from the
	 * business, so there is nothing to fall back to.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public function enable() {
		if ( '' === trim( (string) get_option( self::OPTION_PROMISE, '' ) ) ) {
			return array( 'ok' => false, 'message' => __( 'Write what visitors should be told to expect before turning this on.', 'studiometa-voice-ai' ) );
		}

		$site_tools = SMVA_Site_Tools::instance();
		$preflight  = $site_tools->preflight();
		if ( ! $preflight['ok'] ) {
			return $preflight;
		}

		$result = $site_tools->update_agent( array( $this->tool_def(), $this->check_tool_def() ), array(), self::PROMPT_KEY, $this->prompt_text() );
		if ( $result['ok'] ) {
			update_option( self::OPTION_ENABLED, '1' );
			update_option( self::OPTION_TOOLS_VERSION, self::TOOLS_VERSION );
		}
		return $result;
	}

	/**
	 * A site that turned this on before the agent's tools changed gets the new
	 * set once, the next time someone opens wp-admin — rather than having to
	 * know to turn it off and on again.
	 */
	public function sync_tools() {
		if ( ! self::is_enabled() || (int) get_option( self::OPTION_TOOLS_VERSION, 1 ) >= self::TOOLS_VERSION ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		// Recorded first: a backend that is down must not turn every admin page
		// load into a retry. Turning the feature off and on again still re-syncs.
		update_option( self::OPTION_TOOLS_VERSION, self::TOOLS_VERSION );
		SMVA_Site_Tools::instance()->update_agent( array( $this->tool_def(), $this->check_tool_def() ), array(), self::PROMPT_KEY, $this->prompt_text() );
	}

	/** @return array{ok: bool, message: string} */
	public function disable() {
		$result = SMVA_Site_Tools::instance()->update_agent( array(), array( self::TOOL, self::TOOL_CHECK ), self::PROMPT_KEY, null );
		if ( $result['ok'] ) {
			update_option( self::OPTION_ENABLED, '0' );
		}
		return $result;
	}

	public function tool_def() {
		return array(
			'name'             => self::TOOL,
			'description'      => 'Pass the visitor\'s request to a person on the team when it needs a human decision you cannot make or promise yourself: an exception to a policy, a price or discount you were not given, special terms, or anything that needs someone\'s judgement. It records the request so the team replies later. Get an email address or phone number to reply to first.',
			'thinking_message' => 'Passing this to the team...',
			'parameters'       => array(
				'type'       => 'object',
				'properties' => array(
					'request' => array( 'type' => 'string', 'description' => 'What the visitor is asking the team to decide, in one or two sentences, in their own terms.' ),
					'email'   => array( 'type' => 'string', 'description' => 'Email address the team can reply to.' ),
					'phone'   => array( 'type' => 'string', 'description' => 'Phone number the team can reply to, if the visitor prefers a call.' ),
					'name'    => array( 'type' => 'string', 'description' => 'The visitor\'s name, if they gave it.' ),
				),
				'required'   => array( 'request' ),
			),
		);
	}

	public function check_tool_def() {
		return array(
			'name'             => self::TOOL_CHECK,
			'description'      => 'Look up where a request the visitor made earlier stands. Needs its reference (R- followed by letters and digits) AND the email address or phone number it was made with — never call it with only one of them.',
			'thinking_message' => 'Checking on that...',
			'parameters'       => array(
				'type'       => 'object',
				'properties' => array(
					'reference' => array( 'type' => 'string', 'description' => 'The reference exactly as the visitor gives it, e.g. R-7K3Q9A.' ),
					'email'     => array( 'type' => 'string', 'description' => 'The email address the request was made with, as typed by the visitor.' ),
					'phone'     => array( 'type' => 'string', 'description' => 'Or the phone number it was made with.' ),
				),
				'required'   => array( 'reference' ),
			),
		);
	}

	private function prompt_text() {
		return "When a visitor asks for something only a person on the team can decide — an "
			. "exception, a special price or discount you were not given, special terms — do "
			. "not decide it and do not let it drop: ask for an email address or phone number, "
			. "then call request_staff_decision.\n"
			. "Afterwards tell the visitor exactly what the result's tell_visitor says, in their "
			. "language, and give them the reference. Never say the request will be approved, "
			. "and never give a timeframe the tool did not give. Keep helping with anything else "
			. "they ask; the request stays open for the team either way.\n"
			. "If a visitor asks about a request they made before, ask for its reference and the "
			. "email address or phone number they gave with it, then call check_staff_request. "
			. "Tell them only what it returns. If it finds nothing, ask them to check both details "
			. "and never say which one did not match.";
	}
}
