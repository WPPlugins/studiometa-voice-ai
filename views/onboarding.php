<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
/**
 * Guided setup: seven steps, one at a time, each saved as it is finished.
 *
 * Every step writes through an endpoint a tab already uses (preset preview and
 * apply, Train My Agent's three calls, save agent, save settings, booking
 * config), so the wizard adds no second way of storing anything — it only
 * puts the questions in order. assets/onboarding.js drives it; the step's
 * static copy lives here so it is translated like the rest of the page.
 *
 * Rendered on the dashboard only: the voice catalog below is a backend call.
 */

// Dashicons, which wp-admin already loads: one-colour and drawn like the
// rest of the admin, so the wizard looks native rather than decorated.
$smva_ob_icons = array(
	'general'       => 'store',
	'dental'        => 'smiley',
	'medical'       => 'plus-alt2',
	'veterinary'    => 'pets',
	'restaurant'    => 'food',
	// Dashicons has no scissors, and its brush reads as house painting.
	'salon'         => 'smva-scissors',
	'home_services' => 'hammer',
	'legal'         => 'bank',
	'real_estate'   => 'admin-home',
	'ecommerce'     => 'cart',
	'auto_repair'   => 'car',
	'fitness'       => 'heart',
);
$smva_ob_types = array();
foreach ( SMVA_Business_Presets::all() as $smva_ob_key => $smva_ob_p ) {
	$smva_ob_types[ $smva_ob_key ] = array(
		'label'   => $smva_ob_p['label'],
		'icon'    => $smva_ob_icons[ $smva_ob_key ] ?? 'store',
		'booking' => $smva_ob_p['booking'],
		'private' => (bool) $smva_ob_p['private'],
		'rules'   => $smva_ob_p['rules'],
	);
}

$smva_ob_catalog = $this->get_voice_catalog( false, false );
$smva_ob_voices  = array();
foreach ( (array) ( $smva_ob_catalog['voices'] ?? array() ) as $smva_ob_v ) {
	$smva_ob_voices[] = array(
		'id'     => $smva_ob_v['id'],
		'label'  => $smva_ob_v['label'],
		'tone'   => $smva_ob_v['tone'],
		'gender' => $smva_ob_v['gender'],
	);
}
if ( empty( $smva_ob_voices ) ) {
	// Offline fallback, the same four the General tab would show first.
	foreach ( array( array( 'Aoede', 'Breezy', 'f' ), array( 'Kore', 'Firm', 'f' ), array( 'Puck', 'Upbeat', 'm' ), array( 'Charon', 'Informative', 'm' ) ) as $smva_ob_v ) {
		$smva_ob_voices[] = array( 'id' => $smva_ob_v[0], 'label' => $smva_ob_v[0], 'tone' => $smva_ob_v[1], 'gender' => $smva_ob_v[2] );
	}
}

$smva_ob_type   = get_option( 'smva_business_type', '' );
$smva_ob_config = json_decode( (string) get_option( 'smva_booking_config', '' ), true );
$smva_ob_data   = array(
	'types'    => $smva_ob_types,
	'voices'   => $smva_ob_voices,
	'current'  => array(
		'type'        => $smva_ob_type,
		'phone'       => get_option( 'smva_business_phone', '' ),
		'lang'        => get_option( 'smva_lang', 'en' ),
		'tz'          => get_option( 'smva_agent_timezone', '' ),
		'voice'       => ( $smva_ob_catalog['current_voice'] ?? '' ) ?: ( $smva_ob_catalog['default_voice'] ?? '' ) ?: 'Aoede',
		'recordAudio' => '1' === get_option( 'smva_record_audio', '0' ),
		'booking'     => '1' === get_option( 'smva_booking_enabled', '0' ),
		'address'     => is_array( $smva_ob_config ) ? (string) ( $smva_ob_config['location'] ?? '' ) : '',
		'greeting'    => get_option( 'smva_greeting', '' ),
	),
	'step'     => (int) get_option( 'smva_onboarding_step', 0 ),
	// Only for a site that has not picked a business type yet: an install
	// that is already set up should not be ambushed by a wizard on update.
	'autoOpen' => '' === $smva_ob_type && '1' !== get_option( 'smva_onboarding_done' ) && '1' !== get_option( 'smva_onboarding_dismissed' ),
	'siteUrl'  => home_url( '/' ),
	'tryUrl'   => add_query_arg( 'smva_open', 'chat', home_url( '/' ) ),
	'i18n'     => array(
		/* translators: 1: current step number, 2: number of steps */
		'step'          => __( 'Step %1$d of %2$d', 'studiometa-voice-ai' ),
		/* translators: %d: percent of the setup finished */
		'done'          => __( '%d%% done', 'studiometa-voice-ai' ),
		'continue'      => __( 'Continue', 'studiometa-voice-ai' ),
		'goLive'        => __( 'Go live', 'studiometa-voice-ai' ),
		'saving'        => __( 'Saving…', 'studiometa-voice-ai' ),
		'pickType'      => __( 'Choose a business type first.', 'studiometa-voice-ai' ),
		'checking'      => __( 'Checking your current settings…', 'studiometa-voice-ai' ),
		'now'           => __( 'Now', 'studiometa-voice-ai' ),
		'new'           => __( 'New', 'studiometa-voice-ai' ),
		'none'          => __( '(none)', 'studiometa-voice-ai' ),
		'yours'         => __( 'You set this yourself. Tick it to replace it.', 'studiometa-voice-ai' ),
		'matches'       => __( 'Your settings already match. Only the business type will be saved.', 'studiometa-voice-ai' ),
		'badUrl'        => __( 'Enter your website address, like https://example.com', 'studiometa-voice-ai' ),
		'findFirst'     => __( 'Find your pages first, or choose Do this later.', 'studiometa-voice-ai' ),
		'tickOne'       => __( 'Tick at least one page.', 'studiometa-voice-ai' ),
		'finding'       => __( 'Finding pages…', 'studiometa-voice-ai' ),
		/* translators: %d: highest number of web pages */
		'tooMany'       => __( 'Up to %d pages can be used. Untick some.', 'studiometa-voice-ai' ),
		/* translators: 1: pages read so far, 2: pages in all */
		'reading'       => __( 'Read %1$d of %2$d pages…', 'studiometa-voice-ai' ),
		'writing'       => __( 'Writing your prompt and suggesting questions…', 'studiometa-voice-ai' ),
		/* translators: %d: number of web pages */
		'learned'       => __( 'Learned from %d pages', 'studiometa-voice-ai' ),
		'noQuestions'   => __( 'No suggestions this time. You can add questions on the My Agent tab.', 'studiometa-voice-ai' ),
		'badPhone'      => __( 'Include the country code, like +14385551234, or tick No public phone number.', 'studiometa-voice-ai' ),
		/* translators: %s: city name, e.g. Toronto */
		'youreIn'       => __( 'Looks like you are in %s', 'studiometa-voice-ai' ),
		/* translators: 1: local time, 2: time zone name */
		'itsNow'        => __( 'It is %1$s there now · %2$s', 'studiometa-voice-ai' ),
		'preview'       => __( 'Preview', 'studiometa-voice-ai' ),
		'playing'       => __( 'Playing…', 'studiometa-voice-ai' ),
		'previewFailed' => __( 'Could not play this voice.', 'studiometa-voice-ai' ),
		'previewText'   => __( 'Hi, thanks for calling. How can I help you today?', 'studiometa-voice-ai' ),
		'bookingOffHint'=> __( 'Most businesses like yours take bookings elsewhere, so this starts off.', 'studiometa-voice-ai' ),
		'bookingOnHint' => __( 'The agent offers real open times and books them.', 'studiometa-voice-ai' ),
		/* translators: 1: appointment length in minutes, 2: gap in minutes */
		'bookingLength' => __( '%1$d min appointments, %2$d min gap', 'studiometa-voice-ai' ),
		/* translators: %s: city name of the time zone */
		'bookingWhere'  => __( 'Times are in %s. Fine-tune days and hours under Appointments.', 'studiometa-voice-ai' ),
		'audioPrivate'  => __( 'Recommended off: your callers may share health or confidential details.', 'studiometa-voice-ai' ),
		'audioNormal'   => __( 'Kept 30 days so you can play calls back.', 'studiometa-voice-ai' ),
		'noticeOn'      => __( 'Calls are recorded and transcribed.', 'studiometa-voice-ai' ),
		'noticeOff'     => __( 'Calls are transcribed. No audio is kept.', 'studiometa-voice-ai' ),
		'failed'        => __( 'That did not save. Please try again.', 'studiometa-voice-ai' ),
		'connection'    => __( 'Connection error.', 'studiometa-voice-ai' ),
		'on'            => __( 'On', 'studiometa-voice-ai' ),
		'off'           => __( 'Off', 'studiometa-voice-ai' ),
		'notSet'        => __( 'Not set', 'studiometa-voice-ai' ),
		'skipped'       => __( 'Skipped', 'studiometa-voice-ai' ),
	),
);
$smva_ob_steps = array(
	array( 'tag', __( 'Business type', 'studiometa-voice-ai' ) ),
	array( 'admin-site-alt3', __( 'Train from your website', 'studiometa-voice-ai' ) ),
	array( 'location', __( 'Where you are', 'studiometa-voice-ai' ) ),
	array( 'microphone', __( 'Voice', 'studiometa-voice-ai' ) ),
	array( 'calendar-alt', __( 'Hours and booking', 'studiometa-voice-ai' ) ),
	array( 'lock', __( 'Privacy', 'studiometa-voice-ai' ) ),
	array( 'format-chat', __( 'Try it', 'studiometa-voice-ai' ) ),
);
?>
<script type="application/json" id="smva-ob-data"><?php echo wp_json_encode( $smva_ob_data ); ?></script>

<div id="smva-ob" class="smva-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="smva-ob-title">
	<div class="smva-ob">
		<aside class="smva-ob-side">
			<div class="smva-ob-brand"><?php esc_html_e( 'Set up your AI receptionist', 'studiometa-voice-ai' ); ?></div>
			<ol class="smva-ob-nav">
				<?php foreach ( $smva_ob_steps as $smva_ob_i => $smva_ob_s ) : ?>
				<li data-step="<?php echo esc_attr( $smva_ob_i ); ?>" data-icon="<?php echo esc_attr( $smva_ob_s[0] ); ?>"><span class="smva-ob-dot" aria-hidden="true"><span class="dashicons dashicons-<?php echo esc_attr( $smva_ob_s[0] ); ?>"></span></span><span><?php echo esc_html( $smva_ob_s[1] ); ?></span></li>
				<?php endforeach; ?>
			</ol>
			<div class="smva-ob-progress"><div class="smva-ob-progress-fill" id="smva-ob-progress"></div></div>
			<p class="smva-ob-progress-text" id="smva-ob-progress-text"></p>
		</aside>

		<section class="smva-ob-main">
			<header class="smva-ob-head">
				<div class="smva-ob-head-icon" id="smva-ob-icon" aria-hidden="true"><span class="dashicons dashicons-tag"></span></div>
				<div class="smva-ob-head-text">
					<p class="smva-ob-count" id="smva-ob-count"></p>
					<h2 id="smva-ob-title" class="smva-ob-title"></h2>
					<p class="smva-ob-sub" id="smva-ob-sub"></p>
				</div>
				<button type="button" class="smva-ob-close" id="smva-ob-close"><?php esc_html_e( 'Not now', 'studiometa-voice-ai' ); ?></button>
			</header>

			<div class="smva-ob-body">
				<!-- 0: Business type -->
				<div class="smva-ob-step" data-step="0" data-title="<?php esc_attr_e( 'What kind of business is this?', 'studiometa-voice-ai' ); ?>" data-sub="<?php esc_attr_e( 'Sets the safety rules your agent follows and suggests settings that suit you.', 'studiometa-voice-ai' ); ?>">
					<div class="smva-ob-tiles" id="smva-ob-types"></div>
					<div class="smva-ob-review" id="smva-ob-review" hidden>
						<p class="smva-ob-rules" id="smva-ob-rules" hidden></p>
						<p class="smva-ob-muted"><?php esc_html_e( 'Ticked items will change. Nothing else will.', 'studiometa-voice-ai' ); ?></p>
						<div id="smva-ob-changes" class="smva-preset-changes"></div>
					</div>
				</div>

				<!-- 1: Train -->
				<div class="smva-ob-step" data-step="1" data-skip="1" data-title="<?php esc_attr_e( 'Teach your agent about you', 'studiometa-voice-ai' ); ?>" data-sub="<?php esc_attr_e( 'It reads your own pages and learns your services, hours and prices.', 'studiometa-voice-ai' ); ?>">
					<div id="smva-ob-train-start">
						<label class="smva-ob-label" for="smva-ob-url"><?php esc_html_e( 'Website', 'studiometa-voice-ai' ); ?></label>
						<div class="smva-ob-row">
							<input type="url" id="smva-ob-url" class="smva-input" value="<?php echo esc_attr( home_url( '/' ) ); ?>">
							<button type="button" class="smva-btn smva-btn-ghost" id="smva-ob-find"><?php esc_html_e( 'Find pages', 'studiometa-voice-ai' ); ?></button>
						</div>
						<div class="smva-ob-pages" id="smva-ob-pages"></div>
						<p class="smva-ob-muted smva-ob-small"><?php esc_html_e( 'Training replaces your current system prompt and knowledge base. A site with 100 pages takes a minute or two.', 'studiometa-voice-ai' ); ?></p>
					</div>
					<div id="smva-ob-train-busy" class="smva-ob-busy" hidden><span class="smva-ob-spinner" aria-hidden="true"></span><p id="smva-ob-train-status"></p></div>
					<div id="smva-ob-train-result" hidden>
						<p class="smva-ob-ok" id="smva-ob-learned"></p>
						<label class="smva-ob-label" for="smva-ob-prompt"><?php esc_html_e( 'System prompt', 'studiometa-voice-ai' ); ?></label>
						<textarea id="smva-ob-prompt" class="smva-textarea" rows="5"></textarea>
						<p class="smva-ob-label" style="margin-top:12px"><?php esc_html_e( 'Suggested questions', 'studiometa-voice-ai' ); ?></p>
						<div id="smva-ob-questions" class="smva-ob-questions"></div>
						<p class="smva-ob-muted smva-ob-small"><?php esc_html_e( 'Already optimized. If you edit the prompt by hand later, use Optimize with AI on the My Agent tab.', 'studiometa-voice-ai' ); ?></p>
					</div>
				</div>

				<!-- 2: Where you are -->
				<div class="smva-ob-step" data-step="2" data-title="<?php esc_attr_e( 'Where is your business?', 'studiometa-voice-ai' ); ?>" data-sub="<?php esc_attr_e( 'So hours, bookings and reminders run on your clock.', 'studiometa-voice-ai' ); ?>">
					<div class="smva-ob-card smva-ob-tz" id="smva-ob-tz-auto">
						<span class="smva-ob-card-icon dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
						<div class="smva-ob-grow"><p class="smva-ob-strong" id="smva-ob-tz-city"></p><p class="smva-ob-muted" id="smva-ob-tz-now"></p></div>
						<button type="button" class="smva-btn smva-btn-ghost smva-btn-sm" id="smva-ob-tz-change"><?php esc_html_e( 'Change', 'studiometa-voice-ai' ); ?></button>
					</div>
					<div id="smva-ob-tz-pick" hidden>
						<label class="smva-ob-label" for="smva-ob-tz"><?php esc_html_e( 'Time zone', 'studiometa-voice-ai' ); ?></label>
						<select id="smva-ob-tz" class="smva-select"></select>
					</div>
					<div class="smva-ob-grid2">
						<div>
							<label class="smva-ob-label" for="smva-ob-phone"><?php esc_html_e( 'Business phone', 'studiometa-voice-ai' ); ?></label>
							<input type="tel" id="smva-ob-phone" class="smva-input" placeholder="+14385551234">
						</div>
						<div>
							<label class="smva-ob-label" for="smva-ob-lang"><?php esc_html_e( 'Main language', 'studiometa-voice-ai' ); ?></label>
							<select id="smva-ob-lang" class="smva-select">
								<?php foreach ( array( 'en' => 'English', 'fr' => 'Français', 'es' => 'Español', 'fa' => 'فارسی', 'ar' => 'العربية' ) as $smva_ob_l => $smva_ob_n ) : ?>
								<option value="<?php echo esc_attr( $smva_ob_l ); ?>"><?php echo esc_html( $smva_ob_n ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
					<label class="smva-ob-check"><input type="checkbox" id="smva-ob-nophone"> <?php esc_html_e( 'We have no public phone number', 'studiometa-voice-ai' ); ?></label>
					<label class="smva-ob-label" for="smva-ob-address"><?php esc_html_e( 'Address (optional, for in-person appointments)', 'studiometa-voice-ai' ); ?></label>
					<input type="text" id="smva-ob-address" class="smva-input" placeholder="<?php esc_attr_e( '1234 Main Street, Toronto', 'studiometa-voice-ai' ); ?>">
					<p class="smva-ob-muted smva-ob-small"><?php esc_html_e( 'The phone number is the only one your agent will ever give out.', 'studiometa-voice-ai' ); ?></p>
				</div>

				<!-- 3: Voice -->
				<div class="smva-ob-step" data-step="3" data-skip="1" data-title="<?php esc_attr_e( 'Choose a voice', 'studiometa-voice-ai' ); ?>" data-sub="<?php esc_attr_e( 'How your agent sounds on calls. Press play to hear it.', 'studiometa-voice-ai' ); ?>">
					<div class="smva-ob-seg" role="group">
						<button type="button" class="is-on" data-gender="f"><?php esc_html_e( 'Female', 'studiometa-voice-ai' ); ?></button>
						<button type="button" data-gender="m"><?php esc_html_e( 'Male', 'studiometa-voice-ai' ); ?></button>
					</div>
					<div class="smva-ob-tiles smva-ob-voices" id="smva-ob-voices"></div>
					<p class="smva-hint"><?php esc_html_e( 'The faces are AI-generated and do not show real people.', 'studiometa-voice-ai' ); ?></p>
				</div>

				<!-- 4: Booking -->
				<div class="smva-ob-step" data-step="4" data-skip="1" data-title="<?php esc_attr_e( 'Let it book appointments?', 'studiometa-voice-ai' ); ?>" data-sub="<?php esc_attr_e( 'Optional. You can turn this on or off at any time.', 'studiometa-voice-ai' ); ?>">
					<div class="smva-ob-card">
						<div class="smva-ob-grow"><p class="smva-ob-strong"><?php esc_html_e( 'Appointment booking', 'studiometa-voice-ai' ); ?></p><p class="smva-ob-muted" id="smva-ob-booking-hint"></p></div>
						<button type="button" class="smva-ob-switch" id="smva-ob-booking" role="switch" aria-checked="false"><span></span></button>
					</div>
					<div class="smva-ob-facts" id="smva-ob-booking-facts" hidden>
						<div><p class="smva-ob-muted"><?php esc_html_e( 'Days', 'studiometa-voice-ai' ); ?></p><p class="smva-ob-strong"><?php esc_html_e( 'Monday to Friday', 'studiometa-voice-ai' ); ?></p></div>
						<div><p class="smva-ob-muted"><?php esc_html_e( 'Hours', 'studiometa-voice-ai' ); ?></p><p class="smva-ob-strong">9:00 – 17:00</p></div>
						<div><p class="smva-ob-muted"><?php esc_html_e( 'Length', 'studiometa-voice-ai' ); ?></p><p class="smva-ob-strong" id="smva-ob-booking-len"></p></div>
					</div>
					<p class="smva-ob-muted smva-ob-small" id="smva-ob-booking-where"></p>
				</div>

				<!-- 5: Privacy -->
				<div class="smva-ob-step" data-step="5" data-title="<?php esc_attr_e( 'What gets kept', 'studiometa-voice-ai' ); ?>" data-sub="<?php esc_attr_e( 'Choose what is saved from each call.', 'studiometa-voice-ai' ); ?>">
					<div class="smva-ob-card">
						<div class="smva-ob-grow"><p class="smva-ob-strong"><?php esc_html_e( 'Save call audio', 'studiometa-voice-ai' ); ?></p><p class="smva-ob-muted" id="smva-ob-audio-hint"></p></div>
						<button type="button" class="smva-ob-switch" id="smva-ob-audio" role="switch" aria-checked="false"><span></span></button>
					</div>
					<div class="smva-ob-card"><span class="smva-ob-card-icon dashicons dashicons-media-text" aria-hidden="true"></span><div class="smva-ob-grow"><?php esc_html_e( 'The transcript and AI summary of every call are always kept, for 90 days.', 'studiometa-voice-ai' ); ?></div></div>
					<p class="smva-ob-label" style="margin-top:14px"><?php esc_html_e( 'Visitors will see', 'studiometa-voice-ai' ); ?></p>
					<div class="smva-ob-quote" id="smva-ob-notice"></div>
				</div>

				<!-- 6: Try it -->
				<div class="smva-ob-step" data-step="6" data-title="<?php esc_attr_e( 'Talk to your agent', 'studiometa-voice-ai' ); ?>" data-sub="<?php esc_attr_e( 'This is your real site and your real agent. Ask what your visitors would ask.', 'studiometa-voice-ai' ); ?>">
					<div class="smva-ob-frame"><iframe id="smva-ob-try" title="<?php esc_attr_e( 'Your site, with the chat open', 'studiometa-voice-ai' ); ?>" loading="lazy"></iframe></div>
					<p class="smva-ob-muted smva-ob-small"><?php esc_html_e( 'Each message here counts toward your plan, like any visitor chat.', 'studiometa-voice-ai' ); ?></p>
				</div>

				<!-- Finished -->
				<div class="smva-ob-step" data-step="7" data-title="<?php esc_attr_e( 'You are live', 'studiometa-voice-ai' ); ?>" data-sub="<?php esc_attr_e( 'Your receptionist is answering visitors now.', 'studiometa-voice-ai' ); ?>">
					<div class="smva-ob-facts" id="smva-ob-summary"></div>
					<p class="smva-ob-muted" style="margin-top:14px"><?php esc_html_e( 'You can change any of this later under Voice AI.', 'studiometa-voice-ai' ); ?></p>
				</div>
			</div>

			<p class="smva-ob-error" id="smva-ob-error" role="alert"></p>

			<footer class="smva-ob-foot" id="smva-ob-foot">
				<button type="button" class="smva-btn smva-btn-ghost" id="smva-ob-back">← <?php esc_html_e( 'Back', 'studiometa-voice-ai' ); ?></button>
				<div class="smva-ob-foot-right">
					<button type="button" class="smva-ob-link" id="smva-ob-skip"><?php esc_html_e( 'Do this later', 'studiometa-voice-ai' ); ?></button>
					<button type="button" class="smva-btn smva-btn-primary" id="smva-ob-next"><?php esc_html_e( 'Continue', 'studiometa-voice-ai' ); ?> →</button>
				</div>
			</footer>
			<footer class="smva-ob-foot" id="smva-ob-foot-done" hidden>
				<span></span>
				<button type="button" class="smva-btn smva-btn-primary" id="smva-ob-finish"><?php esc_html_e( 'Go to dashboard', 'studiometa-voice-ai' ); ?></button>
			</footer>
		</section>
	</div>
</div>
