<?php
/**
 * The endpoint the hosted AI backend calls when the agent uses a tool that
 * runs on this site.
 *
 * The backend keeps exactly one webhook_url per site, so every feature that
 * gives the agent a tool here has to share it. Features register a handler
 * per tool name; a call no handler claims is forwarded to the merchant's own
 * automation webhook (n8n/Make/Zapier) if they had one before, so turning a
 * feature on never breaks an existing flow.
 *
 * The route and option names still carry "woo" because the store assistant
 * was the first feature to use this, and live sites have that URL saved on
 * the backend. Renaming them would silently disconnect those sites.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class SMVA_Site_Tools {

	const ROUTE_NAMESPACE   = 'smva-woo/v1';
	const ROUTE             = '/tool';
	const SECRET_OPTION     = 'smva_woo_secret';
	const DOWNSTREAM_OPTION = 'smva_woo_downstream_webhook';

	/** Answered by the router itself, so the preflight never depends on a feature. */
	const PING_TOOL = 'smva_ping';

	private static $instance = null;

	/** Tool name => callable( array $args, array $body ) returning the result. */
	private $handlers = array();

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->add_handler( self::PING_TOOL, function () {
				return 'pong';
			} );
		}
		return self::$instance;
	}

	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function add_handler( $tool_name, $callback ) {
		$this->handlers[ $tool_name ] = $callback;
	}

	public function endpoint_url() {
		return rest_url( self::ROUTE_NAMESPACE . self::ROUTE );
	}

	/** The shared secret the backend sends back on every call, created on first use. */
	public function secret() {
		$secret = get_option( self::SECRET_OPTION, '' );
		if ( empty( $secret ) ) {
			$secret = wp_generate_password( 32, false );
			update_option( self::SECRET_OPTION, $secret );
		}
		return $secret;
	}

	public function register_routes() {
		register_rest_route( self::ROUTE_NAMESPACE, self::ROUTE, array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'handle_tool_call' ),
			'permission_callback' => array( $this, 'verify_request_secret' ),
		) );
	}

	public function verify_request_secret( $request ) {
		$secret = get_option( self::SECRET_OPTION, '' );
		if ( empty( $secret ) ) {
			return false;
		}
		$given = $request->get_header( 'x-smva-secret' );
		if ( empty( $given ) ) {
			$given = $request->get_param( 'secret' );
		}
		return is_string( $given ) && hash_equals( $secret, $given );
	}

	public function handle_tool_call( $request ) {
		$body      = json_decode( $request->get_body(), true );
		$body      = is_array( $body ) ? $body : array();
		$tool_name = isset( $body['tool_name'] ) ? (string) $body['tool_name'] : '';
		$args      = isset( $body['arguments'] ) && is_array( $body['arguments'] ) ? $body['arguments'] : array();

		if ( isset( $this->handlers[ $tool_name ] ) ) {
			return new WP_REST_Response( array( 'result' => call_user_func( $this->handlers[ $tool_name ], $args, $body ) ), 200 );
		}

		// The downstream webhook (if any) already speaks the same
		// {"result": ...} contract on its own, so its response is passed
		// through untouched rather than wrapped again.
		return $this->forward_to_downstream( $body );
	}

	private function forward_to_downstream( $body ) {
		$downstream = get_option( self::DOWNSTREAM_OPTION, '' );
		if ( empty( $downstream ) ) {
			return new WP_REST_Response( array( 'result' => 'Unknown tool.' ), 200 );
		}

		$response = wp_remote_post( $downstream, array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_REST_Response( array( 'result' => 'Downstream webhook unreachable.' ), 200 );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return new WP_REST_Response( is_array( $data ) ? $data : array(), 200 );
	}

	// ── Can the hosted agent reach this site at all? ─────────────────────

	/**
	 * Check the things the hosted agent needs in order to reach this site at
	 * all, and say plainly which one is missing.
	 *
	 * The rules mirrored here are enforced on the other side (see the backend's
	 * assertSafeWebhookUrl and its HTTP client): https only, a publicly
	 * resolvable host, no redirects, and a 10s budget. A site can fail any of
	 * them while looking perfectly healthy in a browser — a bare-domain to
	 * www redirect is the usual one — so this calls the endpoint the way the
	 * agent will and reports what actually came back.
	 */
	public function preflight() {
		$secret   = $this->secret();
		$endpoint = $this->endpoint_url();
		$host     = wp_parse_url( $endpoint, PHP_URL_HOST );

		if ( 'https' !== wp_parse_url( $endpoint, PHP_URL_SCHEME ) ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %s: the site's REST API address */
					__( 'This site is not served over HTTPS (%s). The AI agent only calls secure addresses, so it could never reach your store. Install an SSL certificate and set the WordPress Address to https:// first.', 'studiometa-voice-ai' ),
					esc_html( $endpoint )
				),
			);
		}

		if ( $this->is_unreachable_host( $host ) ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %s: the site's host name */
					__( 'This site answers on %s, which only exists on your own network. The AI agent runs on our servers and cannot reach it. This feature needs a site that is reachable from the public internet.', 'studiometa-voice-ai' ),
					esc_html( (string) $host )
				),
			);
		}

		// The header, not ?secret=: a query string lands in every access log
		// between here and PHP.
		$probe = wp_remote_post( $endpoint, array(
			'headers'     => array(
				'Content-Type'  => 'application/json',
				'X-Smva-Secret' => $secret,
			),
			'body'        => wp_json_encode( array(
				'tool_name' => self::PING_TOOL,
				'arguments' => array(),
			) ),
			'timeout'     => 10,
			// The agent's client refuses redirects outright, so follow none
			// here either: a 301 we quietly followed would hide the failure.
			'redirection' => 0,
		) );

		if ( is_wp_error( $probe ) ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %s: the error reported while calling the site's own API */
					__( 'Could not reach this site\'s own API: %s. Check that the WordPress REST API is enabled and not blocked by a security plugin.', 'studiometa-voice-ai' ),
					esc_html( $probe->get_error_message() )
				),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $probe );

		if ( $code >= 300 && $code < 400 ) {
			$location = wp_remote_retrieve_header( $probe, 'location' );
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: 1: HTTP status code, 2: the address it redirects to */
					__( 'The site redirects its own API (%1$d to %2$s). The AI agent refuses redirects, so every store question would fail. Set the WordPress Address and Site Address to the exact address visitors land on — usually the www or non-www form, whichever your redirect points to.', 'studiometa-voice-ai' ),
					$code,
					esc_html( (string) $location )
				),
			);
		}

		if ( 401 === $code || 403 === $code ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'The site refused a request to its own API (%d). A security plugin, firewall or CDN rule is most likely blocking it. Allow POST requests to /wp-json/smva-woo/ and try again.', 'studiometa-voice-ai' ),
					$code
				),
			);
		}

		if ( 404 === $code ) {
			return array(
				'ok'      => false,
				'message' => __( 'The store endpoint was not found (404). Go to Settings > Permalinks and click Save to refresh WordPress\'s routes, then try again.', 'studiometa-voice-ai' ),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $probe ), true );
		if ( 200 !== $code || ! is_array( $body ) || ! array_key_exists( 'result', $body ) ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'The site\'s API answered unexpectedly (%d). Something is intercepting requests to it — a caching layer or security plugin is the usual cause.', 'studiometa-voice-ai' ),
					$code
				),
			);
		}

		return array( 'ok' => true, 'message' => '' );
	}

	/**
	 * Hosts the agent can never resolve from outside. Kept deliberately narrow:
	 * this only catches the obvious local-development cases, and a public DNS
	 * name pointing at a private address still passes here and is rejected on
	 * the other side.
	 */
	private function is_unreachable_host( $host ) {
		$host = strtolower( (string) $host );
		if ( '' === $host ) {
			return true;
		}
		if ( 'localhost' === $host || '127.0.0.1' === $host || '::1' === $host ) {
			return true;
		}
		foreach ( array( '.local', '.test', '.localhost', '.internal', '.invalid' ) as $suffix ) {
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}
		// Literal private IPv4.
		if ( filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return false;
	}

	// ── Wiring tools into the agent's configuration on the backend ───────

	/**
	 * Add $tool_defs to the agent (replacing any with the same name), remove
	 * the tools named in $remove, and add or remove one feature's block in
	 * the system prompt.
	 *
	 * webhook_url is decided from what is left, not from which feature
	 * asked: it points here while any tool this site handles is still
	 * registered, and goes back to the merchant's own hook only once none
	 * is. A feature turning itself off can then never cut off another one.
	 *
	 * @param string      $prompt_key  Names the feature's prompt block.
	 * @param string|null $prompt_text The block's text; null removes it.
	 * @return array{ok: bool, message: string}
	 */
	public function update_agent( $tool_defs, $remove, $prompt_key, $prompt_text ) {
		$license_key    = get_option( 'smva_license_key', '' );
		$internal_token = get_option( 'smva_internal_token', '' );
		if ( empty( $license_key ) || empty( $internal_token ) ) {
			return array( 'ok' => false, 'message' => 'License not active.' );
		}

		$current = $this->fetch_current_agent( $license_key, $internal_token );
		$tools   = is_array( $current['agent_tools'] ?? null ) ? $current['agent_tools'] : array();
		$webhook = (string) ( $current['webhook_url'] ?? '' );

		$names = array_merge( $remove, wp_list_pluck( $tool_defs, 'name' ) );
		$tools = array_merge( self::remove_tools_by_name( $tools, $names ), $tool_defs );

		$ours_left = false;
		foreach ( $tools as $tool ) {
			if ( is_array( $tool ) && isset( $tool['name'], $this->handlers[ $tool['name'] ] ) ) {
				$ours_left = true;
				break;
			}
		}

		if ( $ours_left ) {
			// Keep a webhook the merchant wired up before as the downstream
			// fallback — unless it is already ours, which it is whenever
			// another feature connected first.
			if ( '' !== $webhook && ! $this->is_our_endpoint( $webhook ) ) {
				update_option( self::DOWNSTREAM_OPTION, esc_url_raw( $webhook ) );
			}
			$new_webhook = $this->endpoint_url() . '?secret=' . rawurlencode( $this->secret() );
		} else {
			$new_webhook = (string) get_option( self::DOWNSTREAM_OPTION, '' );
		}

		$system_prompt = null === $prompt_text
			? trim( $this->strip_prompt_block( $current['system_prompt'] ?? '', $prompt_key ) )
			: $this->add_prompt_block( $current['system_prompt'] ?? '', $prompt_key, $prompt_text );

		$response = wp_remote_post( SMVA_API_V1 . '/plugin/license/agent/settings', array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array(
				'license_key'    => $license_key,
				'internal_token' => $internal_token,
				'agent_tools'    => $tools,
				'webhook_url'    => $new_webhook,
				'system_prompt'  => $system_prompt,
			) ),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'message' => 'Connection error.' );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === (int) wp_remote_retrieve_response_code( $response ) && ! empty( $data['updated'] ) ) {
			if ( ! $ours_left ) {
				delete_option( self::DOWNSTREAM_OPTION );
			}
			return array( 'ok' => true, 'message' => '' );
		}

		return array( 'ok' => false, 'message' => $data['error'] ?? 'Failed to save.' );
	}

	/** Ignores the ?secret= query and a trailing slash, which the stored URL carries and ours does not. */
	private function is_our_endpoint( $url ) {
		$strip = function ( $u ) {
			return untrailingslashit( strtok( (string) $u, '?' ) );
		};
		return $strip( $url ) === $strip( $this->endpoint_url() );
	}

	private function fetch_current_agent( $license_key, $internal_token ) {
		$r = wp_remote_post( SMVA_API_V1 . '/plugin/license/agent/get', array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'license_key' => $license_key, 'internal_token' => $internal_token ) ),
			'timeout' => 15,
		) );
		if ( is_wp_error( $r ) ) {
			return array();
		}
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Rewrite Persian, Arabic and Devanagari digits as ASCII so a number keyed
	 * in the visitor's own script (an order number, a phone number) is read
	 * as the same number.
	 */
	public static function normalize_digits( $text ) {
		$sets = array(
			// Persian ۰-۹, Arabic-Indic ٠-٩, Devanagari ०-९.
			array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ),
			array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ),
			array( '०', '१', '२', '३', '४', '५', '६', '७', '८', '९' ),
		);
		$ascii = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

		foreach ( $sets as $set ) {
			$text = str_replace( $set, $ascii, $text );
		}

		return $text;
	}

	public static function remove_tools_by_name( $tools, $names ) {
		return array_values( array_filter( $tools, function ( $t ) use ( $names ) {
			return ! ( is_array( $t ) && isset( $t['name'] ) && in_array( $t['name'], $names, true ) );
		} ) );
	}

	// ── A feature's block in the system prompt ───────────────────────────
	//
	// Everything the merchant wrote stays untouched; enabling a feature adds
	// its block and disabling removes exactly it, so the two never overwrite
	// each other.

	private function prompt_markers( $key ) {
		return array( '<!-- ' . $key . ':start -->', '<!-- ' . $key . ':end -->' );
	}

	/** Add the block after the merchant's text, replacing an older copy of it. */
	public function add_prompt_block( $system_prompt, $key, $text ) {
		list( $start, $end ) = $this->prompt_markers( $key );
		$base  = trim( $this->strip_prompt_block( $system_prompt, $key ) );
		$block = $start . "\n" . $text . "\n" . $end;
		return '' === $base ? $block : $base . "\n\n" . $block;
	}

	/** Remove the block (and the blank line before it), leaving the rest intact. */
	public function strip_prompt_block( $system_prompt, $key ) {
		if ( ! is_string( $system_prompt ) || '' === $system_prompt ) {
			return '';
		}
		list( $start, $end ) = $this->prompt_markers( $key );
		$pattern = '/\s*' . preg_quote( $start, '/' ) . '.*?' . preg_quote( $end, '/' ) . '/s';
		return (string) preg_replace( $pattern, '', $system_prompt );
	}
}
