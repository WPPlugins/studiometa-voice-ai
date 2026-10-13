<?php
/**
 * WooCommerce Store Assistant — lets the AI agent answer order-status and
 * product questions from the store's own WooCommerce data.
 *
 * Reuses the existing "custom tools" mechanism (agent_tools + webhook_url)
 * that already powers n8n/Make/Zapier integrations: we register two tool
 * definitions with the backend and point webhook_url at a REST endpoint on
 * this site. If the merchant already had their own automation webhook
 * configured, we keep it as a downstream target — any tool call that isn't
 * one of ours is forwarded there unchanged, so enabling the store assistant
 * never breaks an existing n8n/Zapier flow.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class SMVA_WooCommerce {

	const TOOL_ORDER_STATUS = 'woo_get_order_status';
	const TOOL_PRODUCT_SEARCH = 'woo_search_products';

	/**
	 * Marker delimiting the block we append to the merchant's system prompt.
	 * Everything the merchant wrote stays untouched; enabling adds this block
	 * and disabling removes exactly it, so the two never overwrite each other.
	 *
	 * Without this the tools are registered but unusable on any site whose
	 * agent was given a narrow identity ("I only answer questions about our
	 * news coverage"), because the model refuses store questions as out of
	 * scope before it ever considers the tools.
	 */
	const PROMPT_MARKER_START = '<!-- smva-store-assistant:start -->';
	const PROMPT_MARKER_END   = '<!-- smva-store-assistant:end -->';

	/** Catalogs at or under this size are listed in full when a search misses. */
	const CATALOG_SAMPLE_MAX = 40;

	/** Products returned per search; the backend truncates long tool results. */
	const SEARCH_LIMIT = 5;

	/**
	 * Failed order lookups allowed before lookups are paused. Tool calls all
	 * arrive from the hosted backend's IP, so misses are counted per
	 * conversation, per order number and per email instead. Each lock only
	 * reaches the person whose order or email is being guessed at, never the
	 * store as a whole, and the email count is what stops someone who knows a
	 * victim's address from walking sequential order numbers across new calls.
	 */
	const LOOKUP_FAIL_LIMIT  = 5;
	const LOOKUP_FAIL_WINDOW = HOUR_IN_SECONDS;

	/** Same reply for "no such order" and "wrong email", so neither confirms an order exists. */
	const LOOKUP_NO_MATCH = 'No order matches that order number and email. Ask the visitor to check both.';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'wp_ajax_smva_woo_enable', array( $this, 'ajax_enable' ) );
		add_action( 'wp_ajax_smva_woo_disable', array( $this, 'ajax_disable' ) );
		add_action( 'wp_ajax_smva_woo_save_coupons', array( $this, 'ajax_save_coupons' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_apply_coupon_from_link' ), 25 );
	}

	/**
	 * Apply a coupon carried on one of our buy links.
	 *
	 * WooCommerce has no coupon-by-URL handler of its own, and the agent cannot
	 * apply one server-side because it reaches this site without the visitor's
	 * session. The link is the one place where the visitor's own browser runs
	 * the request, so the code travels on the link and is applied here.
	 *
	 * Only a code the merchant explicitly allowed is accepted: the agent is not
	 * trusted to invent discounts, and an open handler would let anyone apply
	 * any coupon in the shop by editing a URL.
	 */
	public function maybe_apply_coupon_from_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see the note on the read below.
		if ( is_admin() || empty( $_GET['smva-coupon'] ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		// No nonce here by design: this runs on a link the agent gives a
		// visitor in chat, which they may open minutes later or on another
		// device, so a nonce would have expired and broken the purchase. What
		// makes it safe is the allow-list below — the only effect is applying
		// a code the merchant already published, and an unlisted one is
		// refused however the URL was built.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code    = wc_format_coupon_code( sanitize_text_field( wp_unslash( $_GET['smva-coupon'] ) ) );
		$allowed = $this->allowed_coupons();

		if ( '' === $code || ! in_array( $code, $allowed, true ) ) {
			return;
		}
		if ( WC()->cart->has_discount( $code ) ) {
			return;
		}

		WC()->cart->apply_coupon( $code );
	}

	/**
	 * The first still-valid approved coupon, described for the agent: what it
	 * takes off, what it requires, and how to put it on a buy link. Expired or
	 * used-up codes are skipped so the agent never offers a discount that
	 * fails at checkout.
	 */
	private function coupon_offer() {
		foreach ( $this->allowed_coupons() as $code ) {
			$id = wc_get_coupon_id_by_code( $code );
			if ( ! $id ) {
				continue;
			}

			$coupon = new WC_Coupon( $id );
			if ( $coupon->get_date_expires() && $coupon->get_date_expires()->getTimestamp() < time() ) {
				continue;
			}
			$limit = $coupon->get_usage_limit();
			if ( $limit && $coupon->get_usage_count() >= $limit ) {
				continue;
			}

			$offer = array(
				'code'     => $coupon->get_code(),
				'discount' => ( 'percent' === $coupon->get_discount_type() )
					? $coupon->get_amount() . '%'
					: $this->format_price( $coupon->get_amount() ),
				'how_to_use' => 'Add &smva-coupon=' . rawurlencode( $coupon->get_code() ) . ' to a buy_url to apply it automatically, or tell the visitor to enter the code at checkout. Only mention this code if it helps the visitor decide.',
			);

			if ( $coupon->get_minimum_amount() ) {
				$offer['minimum_spend'] = $this->format_price( $coupon->get_minimum_amount() );
			}
			if ( $coupon->get_date_expires() ) {
				$offer['expires'] = $coupon->get_date_expires()->date( 'Y-m-d' );
			}

			return $offer;
		}

		return array();
	}

	/** Codes the merchant has cleared for the agent to hand out. */
	private function allowed_coupons() {
		$stored = get_option( 'smva_woo_coupons', '' );
		$codes  = array_filter( array_map( 'trim', explode( ',', (string) $stored ) ) );

		return array_values( array_unique( array_map( 'wc_format_coupon_code', $codes ) ) );
	}

	public function is_woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	// ── REST endpoint the hosted AI backend calls when a tool fires ─────────

	public function register_routes() {
		register_rest_route( 'smva-woo/v1', '/tool', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'handle_tool_call' ),
			'permission_callback' => array( $this, 'verify_request_secret' ),
		) );
	}

	public function verify_request_secret( $request ) {
		$secret = get_option( 'smva_woo_secret', '' );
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
		$tool_name = is_array( $body ) ? ( $body['tool_name'] ?? '' ) : '';
		$args      = is_array( $body ) && isset( $body['arguments'] ) && is_array( $body['arguments'] )
			? $body['arguments']
			: array();

		if ( ! $this->is_woocommerce_active() ) {
			return new WP_REST_Response( array( 'result' => 'WooCommerce is not active on this site.' ), 200 );
		}

		switch ( $tool_name ) {
			case self::TOOL_ORDER_STATUS:
				$session_id = is_array( $body ) && isset( $body['session_id'] ) ? (string) $body['session_id'] : '';
				return new WP_REST_Response( array( 'result' => $this->tool_order_status( $args, $session_id ) ), 200 );

			case self::TOOL_PRODUCT_SEARCH:
				return new WP_REST_Response( array( 'result' => $this->tool_product_search( $args ) ), 200 );

			default:
				// The downstream webhook (if any) already speaks the same
				// {"result": ...} contract on its own, so its response is
				// passed through untouched rather than wrapped again.
				return $this->forward_to_downstream( $body );
		}
	}

	/**
	 * Any tool call that isn't one of ours falls through to the merchant's
	 * own automation webhook (n8n/Make/Zapier), if they had one configured
	 * before enabling the store assistant. Keeps the two features from
	 * stepping on each other.
	 */
	private function forward_to_downstream( $body ) {
		$downstream = get_option( 'smva_woo_downstream_webhook', '' );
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

	// ── Tool implementations ─────────────────────────────────────────────

	private function tool_order_status( $args, $session_id = '' ) {
		$order_id = isset( $args['order_id'] ) ? sanitize_text_field( $args['order_id'] ) : '';
		$email    = isset( $args['email'] ) ? sanitize_email( $args['email'] ) : '';

		if ( empty( $order_id ) ) {
			return array( 'error' => 'order_id is required.' );
		}

		// The email is the only thing a visitor can prove ownership with over
		// chat/voice. Without it an order number alone — sequential on most
		// stores — would read out a stranger's order.
		if ( empty( $email ) ) {
			return array(
				'found'   => false,
				'message' => 'Ask the visitor for the email address used to place the order, then look it up again with both.',
			);
		}

		// Accept "#1234" or "1234", and the same number written in Persian,
		// Arabic or Devanagari digits. Without this a customer who types their
		// order number on a Persian keyboard is told the order does not exist
		// — a false statement about their own purchase, not a near miss.
		$order_id = (int) ltrim( $this->normalize_digits( $order_id ), '#' );
		$email    = strtolower( $email );
		$counters = $this->lookup_fail_keys( $order_id, $email, $session_id );

		if ( $this->lookup_locked( $counters ) ) {
			return array(
				'found'   => false,
				'message' => 'Too many unsuccessful lookups for this order. Ask the visitor to try again in about an hour, or to contact the store directly.',
			);
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order
			|| strtolower( trim( $order->get_billing_email() ) ) !== $email ) {
			$this->record_failed_lookup( $counters );
			return array( 'found' => false, 'message' => self::LOOKUP_NO_MATCH );
		}

		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'     => $item->get_name(),
				'quantity' => $item->get_quantity(),
			);
		}

		return array(
			'found'          => true,
			'order_number'   => $order->get_order_number(),
			'status'         => $order->get_status(),
			'date_created'   => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : '',
			'total'          => html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES ),
			'items'          => $items,
			'tracking_note'  => $this->latest_tracking_note( $order ),
		);
	}

	/** Transient keys the misses are counted under; hashed so no email is stored. */
	private function lookup_fail_keys( $order_id, $email, $session_id ) {
		$keys = array(
			'smva_woo_lookup_fail_o_' . $order_id,
			'smva_woo_lookup_fail_e_' . md5( $email ),
		);
		if ( '' !== $session_id ) {
			$keys[] = 'smva_woo_lookup_fail_s_' . md5( $session_id );
		}
		return $keys;
	}

	private function lookup_locked( $keys ) {
		foreach ( $keys as $key ) {
			if ( (int) get_transient( $key ) >= self::LOOKUP_FAIL_LIMIT ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count a miss against each key. The window starts at the first miss and
	 * is not extended by later ones, so a lock always lifts on its own.
	 */
	private function record_failed_lookup( $keys ) {
		foreach ( $keys as $key ) {
			$count = (int) get_transient( $key );
			if ( 0 === $count ) {
				set_transient( $key, 1, self::LOOKUP_FAIL_WINDOW );
				set_transient( $key . '_until', time() + self::LOOKUP_FAIL_WINDOW, self::LOOKUP_FAIL_WINDOW );
			} else {
				$remaining = (int) get_transient( $key . '_until' ) - time();
				set_transient( $key, $count + 1, max( 1, $remaining ) );
			}
		}
	}

	/**
	 * Best-effort tracking info: reads the most recent order note that looks
	 * like it contains a tracking number/link, since core WooCommerce has no
	 * standard tracking field (that varies per shipping plugin).
	 */
	private function latest_tracking_note( $order ) {
		$notes = wc_get_order_notes( array( 'order_id' => $order->get_id(), 'limit' => 20 ) );
		foreach ( $notes as $note ) {
			if ( stripos( $note->content, 'track' ) !== false ) {
				return wp_strip_all_tags( $note->content );
			}
		}
		return '';
	}

	private function tool_product_search( $args ) {
		$query = isset( $args['query'] ) ? sanitize_text_field( $args['query'] ) : '';
		if ( empty( $query ) ) {
			return array( 'results' => array() );
		}

		$language = isset( $args['language'] ) ? sanitize_text_field( $args['language'] ) : '';
		$products = $this->collapse_translations( $this->find_products( $query ), $language );

		// WooCommerce search is literal: "headphones" misses a product named
		// "Drift Wireless Earbuds" even though it is the thing being asked
		// about. Rather than maintain a synonym list that will never cover a
		// real catalog, fall back to the individual words and then hand the
		// model the shape of the catalog so it can ask again in the shop's own
		// vocabulary — it is far better at that mapping than any keyword index.
		if ( empty( $products ) ) {
			foreach ( $this->split_terms( $query ) as $term ) {
				$products = array_merge( $products, $this->find_products( $term ) );
				if ( count( $products ) >= self::SEARCH_LIMIT ) {
					break;
				}
			}
			$products = $this->unique_products( $products );
		}

		if ( empty( $products ) ) {
			$miss = array(
				'results'      => array(),
				'no_match_for' => $query,
				'categories'   => $this->catalog_categories(),
				'search_hint'  => 'Nothing matched that exact wording, which usually means the shop names the item differently (a search for "headphones" misses a product called "Earbuds"). Do not ask the visitor which category to look in and do not tell them it is unavailable yet: call this tool again yourself with the most likely category name or product name from the lists above, and answer from that.',
			);

			// On a small catalog the whole product list is short enough to hand
			// over, which settles the wording problem outright — the model can
			// see "Drift Wireless Earbuds" and answer the headphones question
			// without a second call. Larger shops get the categories to retry
			// against instead, since a truncated sample would mislead.
			$sample = $this->catalog_sample();
			if ( ! empty( $sample ) ) {
				$miss['all_products'] = $sample;
			}

			$this->record_miss( $query );

			return $miss;
		}

		// One result is someone asking about a specific item, so it can carry a
		// fuller description; five results is a browse, where the same detail
		// five times over would blow the budget the backend truncates at and
		// cost the visitor the last products in the list.
		$detail_budget = ( 1 === count( $products ) ) ? 400 : 140;

		$results = array();
		foreach ( $products as $product ) {
			$entry = array(
				'name'         => $product->get_name(),
				'price'        => $this->describe_price( $product ),
				'in_stock'     => $product->is_in_stock(),
				'stock_status' => $product->get_stock_status(),
				'url'          => $product->get_permalink(),
			);

			// Without these the agent can name a product and its price but
			// cannot answer "is it waterproof?" — the question a shopper
			// actually asks before buying.
			$description = $this->plain_excerpt(
				$product->get_short_description() ?: $product->get_description(),
				$detail_budget
			);
			if ( '' !== $description ) {
				$entry['description'] = $description;
			}

			$specs = $this->describe_attributes( $product );
			if ( ! empty( $specs ) ) {
				$entry['specs'] = $specs;
			}

			// A link, not a cart write. The agent's call reaches this site from
			// our servers with none of the visitor's cookies, so any cart it
			// touched here would belong to nobody. WooCommerce's own
			// ?add-to-cart= handler runs in the visitor's browser under their
			// own session, which is also safe behind a full-page cache.
			$buy = $this->buy_url( $product );
			if ( '' !== $buy ) {
				$entry['buy_url'] = $buy;
			}

			if ( $product->is_on_sale() && ! $product->is_type( 'variable' ) ) {
				$entry['on_sale']       = true;
				$entry['regular_price'] = $this->format_price( $product->get_regular_price() );
			}

			// A variable product's own stock flag is true when any one variation
			// is available, so "do you have it in medium?" needs the per-option
			// breakdown or the agent will answer yes for a sold-out size.
			if ( $product->is_type( 'variable' ) ) {
				$entry['options'] = $this->describe_variations( $product );
			}

			$results[] = $entry;
		}

		$response = array( 'results' => $results );

		// Offered only where the merchant has cleared a code, and described
		// rather than embedded so the agent has to state the code it is giving
		// away instead of quietly widening a discount.
		$offer = $this->coupon_offer();
		if ( ! empty( $offer ) ) {
			$response['coupon'] = $offer;
		}

		// A full page of results means there are probably more behind it. Say
		// so, or the model reads five of thirty-eight as the whole shelf and
		// tells the visitor something is not stocked when it simply was not in
		// the first five.
		if ( count( $results ) >= self::SEARCH_LIMIT ) {
			$total = $this->count_matches( $query );
			if ( $total > count( $results ) ) {
				$response['showing']        = count( $results ) . ' of ' . $total . ' matches';
				$response['more_available'] = 'This list is truncated. Do not conclude anything is unavailable from it — search again with a more specific word if the visitor is asking about something not shown.';
			}
		}

		return $response;
	}

	/**
	 * How many products this query really matches, without loading them.
	 * Counts the category route as well as the text route, because a word like
	 * "kitchen" usually matches a category rather than any product's title —
	 * counting only the text search would report five of five and hide that
	 * there are forty.
	 */
	private function count_matches( $query ) {
		$totals = array( $this->count_query( array( 's' => $query ) ) );

		foreach ( array( 'product_cat' => 'category', 'product_tag' => 'tag' ) as $taxonomy => $key ) {
			$slugs = get_terms( array(
				'taxonomy'   => $taxonomy,
				'name__like' => $query,
				'fields'     => 'slugs',
				'hide_empty' => true,
			) );

			if ( ! is_wp_error( $slugs ) && ! empty( $slugs ) ) {
				$totals[] = $this->count_query( array( $key => $slugs ) );
			}
		}

		return max( $totals );
	}

	private function count_query( $args ) {
		$page = wc_get_products( array_merge( $args, array(
			'limit'    => 1,
			'status'   => 'publish',
			'paginate' => true,
			'return'   => 'ids',
		) ) );

		return isset( $page->total ) ? (int) $page->total : 0;
	}

	/**
	 * Rewrite Persian, Arabic and Devanagari digits as ASCII so a number keyed
	 * in the visitor's own script still identifies the same order.
	 */
	private function normalize_digits( $text ) {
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

	/**
	 * Spelling variants that mean the same word in Persian and Arabic. The two
	 * alphabets share characters that keyboards and content produce
	 * inconsistently — Arabic ي against Persian ی is the common one — so a
	 * product typed one way is invisible to a search typed the other way.
	 * Searching both forms costs one extra pass and removes the whole class.
	 */
	private function spelling_variants( $text ) {
		$normalized = str_replace(
			array( 'ي', 'ك', 'ة', 'أ', 'إ', 'آ', 'ؤ', 'ئ', "\xE2\x80\x8C" ),
			array( 'ی', 'ک', 'ه', 'ا', 'ا', 'ا', 'و', 'ی', ' ' ),
			$text
		);
		// Arabic short vowels and sukun, which are optional in writing.
		$normalized = preg_replace( '/[\x{064B}-\x{0652}]/u', '', $normalized );
		$normalized = trim( preg_replace( '/\s+/u', ' ', (string) $normalized ) );

		$arabic_form = str_replace( array( 'ی', 'ک' ), array( 'ي', 'ك' ), $normalized );

		$variants = array( $text, $normalized, $arabic_form );

		return array_values( array_unique( array_filter( $variants, 'strlen' ) ) );
	}

	/**
	 * One search pass: the built-in text search, plus any product whose
	 * category or tag is named like the query. The taxonomy pass is what makes
	 * "electronics" or "bags" work, since those words often appear nowhere in
	 * a product's own title or description.
	 */
	private function find_products( $term ) {
		$found = array();

		foreach ( $this->spelling_variants( $term ) as $variant ) {
			$found = array_merge( $found, wc_get_products( array(
				's'      => $variant,
				'limit'  => self::SEARCH_LIMIT,
				'status' => 'publish',
			) ) );

			foreach ( array( 'product_cat', 'product_tag' ) as $taxonomy ) {
				$slugs = get_terms( array(
					'taxonomy'   => $taxonomy,
					'name__like' => $variant,
					'fields'     => 'slugs',
					'hide_empty' => true,
				) );

				if ( is_wp_error( $slugs ) || empty( $slugs ) ) {
					continue;
				}

				$key   = ( 'product_cat' === $taxonomy ) ? 'category' : 'tag';
				$found = array_merge( $found, wc_get_products( array(
					$key     => $slugs,
					'limit'  => self::SEARCH_LIMIT,
					'status' => 'publish',
				) ) );
			}

			if ( count( $found ) >= self::SEARCH_LIMIT ) {
				break;
			}
		}

		return $this->unique_products( $found );
	}

	/** Query words worth searching on their own; the noise words are dropped. */
	private function split_terms( $query ) {
		$skip  = array( 'the', 'and', 'for', 'any', 'you', 'have', 'with', 'some', 'are', 'does', 'your' );
		$words = preg_split( '/[^\p{L}\p{N}]+/u', strtolower( $query ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) ) {
			return array();
		}

		$terms = array();
		foreach ( $words as $word ) {
			if ( in_array( $word, $skip, true ) ) {
				continue;
			}
			// Three characters is a reasonable floor for alphabetic scripts,
			// but a Chinese or Japanese word is routinely one or two
			// characters — applying the same floor there discards the only
			// meaningful word in the query.
			$floor = preg_match( '/[\x{3000}-\x{9FFF}\x{AC00}-\x{D7AF}]/u', $word ) ? 1 : 3;
			if ( mb_strlen( $word ) >= $floor ) {
				$terms[] = $word;
			}
		}

		// Longest first: the specific noun is likelier to match than a modifier.
		usort( $terms, function ( $a, $b ) {
			return mb_strlen( $b ) - mb_strlen( $a );
		} );

		return array_slice( $terms, 0, 4 );
	}

	/**
	 * On a translated store the same product exists once per language, so a
	 * word common to both — a brand, a material, a model number — comes back
	 * as two products. Left alone the agent reports the shop stocks two
	 * scarves, and the duplicate also eats a slot in a five-result list.
	 *
	 * Each translation group is reduced to one product: the visitor's language
	 * if the agent told us what it is, then the site's default, then whichever
	 * the search found. Stores without WPML or Polylang are untouched.
	 */
	private function collapse_translations( $products, $language = '' ) {
		if ( count( $products ) < 2 ) {
			return $products;
		}

		$kept = array();
		$seen = array();

		foreach ( $products as $product ) {
			$group = $this->translation_group( $product->get_id() );

			if ( empty( $group ) ) {
				$kept[] = $product;
				continue;
			}

			// Any member of the group identifies the whole group.
			$signature = implode( ',', array_map( 'strval', $this->sorted_values( $group ) ) );
			if ( isset( $seen[ $signature ] ) ) {
				continue;
			}
			$seen[ $signature ] = true;

			$preferred = 0;
			foreach ( array( $language, $this->default_language() ) as $candidate ) {
				if ( '' !== $candidate && ! empty( $group[ $candidate ] ) ) {
					$preferred = (int) $group[ $candidate ];
					break;
				}
			}

			$chosen = $preferred ? wc_get_product( $preferred ) : $product;
			$kept[] = $chosen ? $chosen : $product;
		}

		return $kept;
	}

	/** lang code => post id for this product, empty when the site is not translated. */
	private function translation_group( $product_id ) {
		if ( function_exists( 'pll_get_post_translations' ) ) {
			$group = pll_get_post_translations( $product_id );
			return is_array( $group ) ? $group : array();
		}

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// WPML's own published filter name, which we are calling rather
			// than defining — it cannot carry our prefix and still reach WPML.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$details = apply_filters( 'wpml_element_translations', null, null, array(
				'element_id'   => $product_id,
				'element_type' => 'post_product',
			) );

			$group = array();
			if ( is_array( $details ) ) {
				foreach ( $details as $code => $translation ) {
					if ( isset( $translation->element_id ) ) {
						$group[ $code ] = (int) $translation->element_id;
					}
				}
			}
			return $group;
		}

		return array();
	}

	private function default_language() {
		if ( function_exists( 'pll_default_language' ) ) {
			return (string) pll_default_language();
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// WPML's own published filter name — see the note in translation_group().
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			return (string) apply_filters( 'wpml_default_language', null );
		}
		return '';
	}

	private function sorted_values( $group ) {
		$values = array_values( $group );
		sort( $values );
		return $values;
	}

	private function unique_products( $products ) {
		$seen = array();
		foreach ( $products as $product ) {
			$seen[ $product->get_id() ] = $product;
		}
		return array_slice( array_values( $seen ), 0, self::SEARCH_LIMIT );
	}

	/**
	 * Keep a tally of what shoppers asked for and the shop could not answer.
	 *
	 * This is the one number a merchant can act on: demand for things they do
	 * not stock, or stock under a name nobody searches for. Counts only, no
	 * visitor identity, and capped so it cannot grow without bound.
	 */
	private function record_miss( $query ) {
		$key   = mb_strtolower( trim( $query ) );
		$key   = mb_substr( $key, 0, 60 );
		if ( '' === $key ) {
			return;
		}

		$misses = get_option( 'smva_woo_misses', array() );
		if ( ! is_array( $misses ) ) {
			$misses = array();
		}

		if ( ! isset( $misses[ $key ] ) ) {
			// Drop the least-asked entry rather than refusing new ones, so a
			// burst of one-off phrasings cannot freeze the list.
			if ( count( $misses ) >= 200 ) {
				asort( $misses );
				array_shift( $misses );
			}
			$misses[ $key ] = 0;
		}

		$misses[ $key ]++;
		update_option( 'smva_woo_misses', $misses, false );
	}

	/** What the shop actually sells, so a miss is still a useful answer. */
	private function catalog_categories() {
		$terms = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'number'     => 15,
			'orderby'    => 'count',
			'order'      => 'DESC',
		) );

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$default = (int) get_option( 'default_product_cat' );

		$names = array();
		foreach ( $terms as $term ) {
			// "Uncategorized" is WooCommerce's fallback bucket and describes
			// nothing, so it would only mislead the retry.
			if ( $term->term_id === $default ) {
				continue;
			}
			// The count matters on a large catalog: it tells the model which
			// category is worth searching rather than leaving it to pick one
			// at random from a long list.
			$names[] = $term->name . ' (' . (int) $term->count . ')';
		}

		return $names;
	}

	/**
	 * Every product name, but only when the shop is small enough that the full
	 * list is both short and complete. A partial list of a large catalog is
	 * worse than none: the model would treat the sample as the whole shop and
	 * tell a visitor something is unavailable because it was not in the first
	 * twenty.
	 */
	private function catalog_sample() {
		$ids = wc_get_products( array(
			'limit'  => self::CATALOG_SAMPLE_MAX + 1,
			'status' => 'publish',
			'return' => 'ids',
		) );

		if ( count( $ids ) > self::CATALOG_SAMPLE_MAX ) {
			return array();
		}

		$names = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product && $product->is_visible() ) {
				$names[] = $product->get_name();
			}
		}

		return $names;
	}

	/**
	 * Product copy as readable text: shortcodes executed away, markup and
	 * entities removed, cut on a word boundary so the agent never reads half a
	 * word or a stray block comment aloud.
	 */
	private function plain_excerpt( $html, $limit ) {
		$text = strip_shortcodes( (string) $html );
		$text = wp_strip_all_tags( $text, true );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );

		if ( '' === $text || mb_strlen( $text ) <= $limit ) {
			return $text;
		}

		$cut   = mb_substr( $text, 0, $limit );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > (int) ( $limit * 0.6 ) ) {
			$cut = mb_substr( $cut, 0, $space );
		}

		return rtrim( $cut, " ,;:-" ) . '…';
	}

	/**
	 * The product's own attribute table — material, capacity, compatibility and
	 * so on. Attributes that drive variations are skipped because those are
	 * already reported per option, with their own price and stock.
	 */
	private function describe_attributes( $product ) {
		$specs = array();

		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! is_a( $attribute, 'WC_Product_Attribute' ) || $attribute->get_variation() ) {
				continue;
			}

			if ( $attribute->is_taxonomy() ) {
				$values = wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) );
			} else {
				$values = $attribute->get_options();
			}

			$values = array_filter( array_map( 'trim', (array) $values ) );
			if ( empty( $values ) ) {
				continue;
			}

			$label           = wc_attribute_label( $attribute->get_name(), $product );
			$specs[ $label ] = $this->plain_excerpt( implode( ', ', $values ), 80 );

			if ( count( $specs ) >= 8 ) {
				break;
			}
		}

		return $specs;
	}

	/** Money as the shop renders it, minus the markup wc_price() wraps it in. */
	private function format_price( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES );
	}

	/**
	 * A variable product has no single price. Reporting get_price() alone
	 * returns the cheapest variation, so the agent quotes $24 for a shirt that
	 * costs $29 in large — a wrong price told to a customer, which is worse
	 * than saying nothing.
	 */
	private function describe_price( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$min = $product->get_variation_price( 'min', true );
			$max = $product->get_variation_price( 'max', true );
			if ( '' !== $min && '' !== $max && (float) $min !== (float) $max ) {
				return sprintf(
					/* translators: 1: lowest price, 2: highest price */
					__( '%1$s to %2$s depending on the option chosen', 'studiometa-voice-ai' ),
					$this->format_price( $min ),
					$this->format_price( $max )
				);
			}
			return $this->format_price( $min );
		}

		return $this->format_price( $product->get_price() );
	}

	/**
	 * A link that drops this product in the visitor's cart and sends them to
	 * checkout. Empty when the product cannot be bought in one step — a
	 * variable product needs a chosen variation, so those carry their link per
	 * option instead, and an out-of-stock item gets none at all rather than a
	 * link that fails after the click.
	 */
	private function buy_url( $product, $variation_id = 0 ) {
		if ( ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return '';
		}

		if ( $product->is_type( 'variable' ) && ! $variation_id ) {
			return '';
		}

		$args = array( 'add-to-cart' => $variation_id ? $product->get_id() : $product->get_id() );
		if ( $variation_id ) {
			$args['variation_id'] = $variation_id;
		}

		return add_query_arg( $args, wc_get_checkout_url() );
	}

	/** Each buyable option with its own price and stock, capped to stay short. */
	private function describe_variations( $product ) {
		$options = array();

		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation ) {
				continue;
			}

			$label = implode( ', ', array_filter( array_map( 'ucfirst', $variation->get_variation_attributes() ) ) );

			$option = array(
				'name'     => '' !== $label ? $label : $variation->get_name(),
				'price'    => $this->format_price( $variation->get_price() ),
				'in_stock' => $variation->is_in_stock(),
			);

			if ( $variation->is_in_stock() ) {
				$option['buy_url'] = add_query_arg(
					array(
						'add-to-cart'  => $product->get_id(),
						'variation_id' => $child_id,
					),
					wc_get_checkout_url()
				);
			}

			$options[] = $option;

			if ( count( $options ) >= 10 ) {
				break;
			}
		}

		return $options;
	}

	// ── Enable / disable — wires the tools + webhook into the agent config ──

	public function ajax_enable() {
		check_ajax_referer( 'smva_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions.' ) );
		}
		if ( ! $this->is_woocommerce_active() ) {
			wp_send_json_error( array( 'message' => 'WooCommerce is not active on this site.' ) );
		}

		$license_key    = get_option( 'smva_license_key', '' );
		$internal_token = get_option( 'smva_internal_token', '' );
		if ( empty( $license_key ) || empty( $internal_token ) ) {
			wp_send_json_error( array( 'message' => 'License not active.' ) );
		}

		$secret = get_option( 'smva_woo_secret', '' );
		if ( empty( $secret ) ) {
			$secret = wp_generate_password( 32, false );
			update_option( 'smva_woo_secret', $secret );
		}

		// Refuse to enable into a setup where the agent's calls cannot land.
		// Without this the tools register fine, the admin sees "Enabled", and
		// every store question quietly comes back as "I couldn't find that" —
		// which is indistinguishable from an empty catalog.
		$preflight = $this->preflight_check( $secret );
		if ( ! $preflight['ok'] ) {
			wp_send_json_error( array( 'message' => $preflight['message'] ) );
		}

		$current = $this->fetch_current_agent( $license_key, $internal_token );
		$tools   = is_array( $current['agent_tools'] ?? null ) ? $current['agent_tools'] : array();
		$webhook = $current['webhook_url'] ?? '';

		// If the merchant already had a different webhook wired up, keep it
		// as the downstream fallback (see forward_to_downstream()) instead
		// of silently overwriting their existing automation.
		$our_endpoint = rest_url( 'smva-woo/v1/tool' );
		if ( ! empty( $webhook ) && untrailingslashit( $webhook ) !== untrailingslashit( $our_endpoint ) ) {
			update_option( 'smva_woo_downstream_webhook', esc_url_raw( $webhook ) );
		}

		$tools   = $this->remove_tools_by_name( $tools, array( self::TOOL_ORDER_STATUS, self::TOOL_PRODUCT_SEARCH ) );
		$tools[] = $this->order_status_tool_def();
		$tools[] = $this->product_search_tool_def();

		$payload = array(
			'license_key'    => $license_key,
			'internal_token' => $internal_token,
			'agent_tools'    => $tools,
			'webhook_url'    => $our_endpoint . '?secret=' . rawurlencode( $secret ),
			'system_prompt'  => $this->add_prompt_block( $current['system_prompt'] ?? '' ),
		);

		$response = wp_remote_post( SMVA_API_V1 . '/plugin/license/agent/settings', array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $payload ),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => 'Connection error.' ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ( wp_remote_retrieve_response_code( $response ) === 200 ) && ! empty( $data['updated'] ) ) {
			update_option( 'smva_woo_enabled', '1' );
			wp_send_json_success( array( 'message' => 'Store assistant enabled.' ) );
		}

		wp_send_json_error( array( 'message' => $data['error'] ?? 'Failed to save.' ) );
	}

	public function ajax_disable() {
		check_ajax_referer( 'smva_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions.' ) );
		}

		$license_key    = get_option( 'smva_license_key', '' );
		$internal_token = get_option( 'smva_internal_token', '' );
		if ( empty( $license_key ) || empty( $internal_token ) ) {
			wp_send_json_error( array( 'message' => 'License not active.' ) );
		}

		$current = $this->fetch_current_agent( $license_key, $internal_token );
		$tools   = is_array( $current['agent_tools'] ?? null ) ? $current['agent_tools'] : array();
		$tools   = $this->remove_tools_by_name( $tools, array( self::TOOL_ORDER_STATUS, self::TOOL_PRODUCT_SEARCH ) );

		// Restore whatever webhook the merchant had before, if any.
		$restore_webhook = get_option( 'smva_woo_downstream_webhook', '' );

		$payload = array(
			'license_key'    => $license_key,
			'internal_token' => $internal_token,
			'agent_tools'    => $tools,
			'webhook_url'    => $restore_webhook,
			'system_prompt'  => trim( $this->strip_prompt_block( $current['system_prompt'] ?? '' ) ),
		);

		$response = wp_remote_post( SMVA_API_V1 . '/plugin/license/agent/settings', array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $payload ),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => 'Connection error.' ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ( wp_remote_retrieve_response_code( $response ) === 200 ) && ! empty( $data['updated'] ) ) {
			update_option( 'smva_woo_enabled', '0' );
			delete_option( 'smva_woo_downstream_webhook' );
			wp_send_json_success( array( 'message' => 'Store assistant disabled.' ) );
		}

		wp_send_json_error( array( 'message' => $data['error'] ?? 'Failed to save.' ) );
	}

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
	private function preflight_check( $secret ) {
		$endpoint = rest_url( 'smva-woo/v1/tool' );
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

		$probe = wp_remote_post( $endpoint . '?secret=' . rawurlencode( $secret ), array(
			'headers'     => array( 'Content-Type' => 'application/json' ),
			'body'        => wp_json_encode( array(
				'tool_name' => self::TOOL_PRODUCT_SEARCH,
				'arguments' => array( 'query' => '' ),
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

	/**
	 * Add the store-capability block to whatever the merchant already wrote,
	 * replacing an older copy of the block if one is there. The merchant's
	 * own wording is never read, rewritten, or reordered.
	 */
	private function add_prompt_block( $system_prompt ) {
		$base = trim( $this->strip_prompt_block( $system_prompt ) );

		$block = self::PROMPT_MARKER_START . "\n"
			. "This site also runs an online store, and you have tools to read it: "
			. "look up a customer's order status, and search the product catalog for "
			. "price and stock. When a visitor asks about an order, a product, a price, "
			. "stock, shipping or delivery, use those tools and answer from what they "
			. "return — treat it as part of your job even if the rest of your role is "
			. "about something else.\n"
			. "Every price, stock level and order detail you state must come from a "
			. "tool result in this conversation. Never estimate one, never carry one "
			. "over from memory, and never say an item or order does not exist until a "
			. "search you actually ran came back empty.\n"
			. "The catalog is written in the shop's own language, which may not be the "
			. "visitor's. Search in the shop's language too: translate the visitor's "
			. "words, and try the specific noun as well as the category it belongs to "
			. "(a request for headphones should also be searched as earbuds, audio or "
			. "electronics). Keep replying in the visitor's language.\n"
			. self::PROMPT_MARKER_END;

		return $base === '' ? $block : $base . "\n\n" . $block;
	}

	/** Remove our block (and the blank line before it), leaving the rest intact. */
	private function strip_prompt_block( $system_prompt ) {
		if ( ! is_string( $system_prompt ) || '' === $system_prompt ) {
			return '';
		}
		$pattern = '/\s*' . preg_quote( self::PROMPT_MARKER_START, '/' )
			. '.*?' . preg_quote( self::PROMPT_MARKER_END, '/' ) . '/s';

		return (string) preg_replace( $pattern, '', $system_prompt );
	}

	/**
	 * Save the codes the agent is allowed to offer. Codes that do not exist in
	 * WooCommerce are reported rather than stored, since a typo here would show
	 * up as the agent offering a discount that fails at checkout.
	 */
	public function ajax_save_coupons() {
		check_ajax_referer( 'smva_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions.' ) );
		}

		$raw   = isset( $_POST['coupons'] ) ? sanitize_text_field( wp_unslash( $_POST['coupons'] ) ) : '';
		$codes = array_filter( array_map( 'trim', explode( ',', $raw ) ) );

		$valid   = array();
		$unknown = array();
		foreach ( $codes as $code ) {
			if ( wc_get_coupon_id_by_code( wc_format_coupon_code( $code ) ) ) {
				$valid[] = $code;
			} else {
				$unknown[] = $code;
			}
		}

		update_option( 'smva_woo_coupons', implode( ', ', $valid ) );

		if ( ! empty( $unknown ) ) {
			wp_send_json_error( array(
				'message' => sprintf(
					/* translators: %s: comma-separated list of coupon codes */
					__( 'Saved the rest, but these are not coupons in this store: %s', 'studiometa-voice-ai' ),
					implode( ', ', $unknown )
				),
			) );
		}

		wp_send_json_success( array( 'message' => __( 'Saved.', 'studiometa-voice-ai' ) ) );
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

	private function remove_tools_by_name( $tools, $names ) {
		return array_values( array_filter( $tools, function ( $t ) use ( $names ) {
			return ! ( is_array( $t ) && isset( $t['name'] ) && in_array( $t['name'], $names, true ) );
		} ) );
	}

	private function order_status_tool_def() {
		return array(
			'name'             => self::TOOL_ORDER_STATUS,
			'description'      => 'Look up the status of a WooCommerce order by order number and the email used to place it. Use this whenever a visitor asks about their order, shipment, or delivery.',
			'thinking_message' => 'Checking your order...',
			'parameters'       => array(
				'type'       => 'object',
				'properties' => array(
					'order_id' => array( 'type' => 'string', 'description' => 'The order number, with or without a leading #.' ),
					'email'    => array( 'type' => 'string', 'description' => 'The email address used to place the order, for verification.' ),
				),
				'required'   => array( 'order_id', 'email' ),
			),
		);
	}

	private function product_search_tool_def() {
		return array(
			'name'             => self::TOOL_PRODUCT_SEARCH,
			'description'      => 'Search the store catalog and return each product\'s price, stock, description, specifications and link. Use this whenever a visitor asks about a product — what it costs, whether it is in stock, what it is made of, what size or capacity it is, or whether it suits their purpose. Answer specification questions from the description and specs fields rather than from general knowledge about the brand. When a result carries a buy_url, you may offer it as a one-click way to buy that exact item — it adds it to the visitor\'s cart and opens checkout. Only ever give a buy_url returned by this tool, and for a product with options use the buy_url of the option the visitor chose, never the product\'s own. The search matches the shop\'s own wording, so if nothing is found the response lists the store\'s categories — search again with that wording or a product name before telling the visitor the item is unavailable.',
			'thinking_message' => 'Checking the store...',
			'parameters'       => array(
				'type'       => 'object',
				'properties' => array(
					'query'    => array( 'type' => 'string', 'description' => 'Product name or keyword to search for.' ),
					'language' => array(
						'type'        => 'string',
						'description' => 'Two-letter code for the language the visitor is speaking, e.g. "fr". On a translated store this picks which version of a product to return, so the link you give leads to a page the visitor can read.',
					),
				),
				'required'   => array( 'query' ),
			),
		);
	}
}
