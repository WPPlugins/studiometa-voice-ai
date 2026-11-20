<?php
/**
 * Call-forwarding codes for the "Use your business number" wizard.
 *
 * The owner keeps their number with their own carrier and dials one of these
 * codes on it, so its calls ring the connected Twilio number. A wrong code is
 * the main way the wizard can fail, so each carrier lists the page its codes
 * were checked against and when. Re-check those pages before changing a code.
 *
 * Templates: {n} is replaced with the Twilio number in the carrier's format:
 *   national  10 digits, no +1  (5145550100)
 *   1national 1 + 10 digits     (15145550100)
 *   e164      +15145550100
 * A "national" format falls back to e164 when the Twilio number is not +1.
 *
 * A family with 'dialable' => true is dialled on a mobile phone, so the card
 * can offer a Dial link and a QR code; a landline handset has no such thing.
 *
 * Every code is array( 'code' => ..., 'when' => ... ). `when` is the plain
 * sentence shown beside it: a mobile phone needs one code per condition (no
 * answer, busy, switched off), and the owner has to see why there are several.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'carriers' => array(
		array(
			'id'       => 'rogers',
			'label'    => __( 'Rogers (mobile)', 'studiometa-voice-ai' ),
			'family'   => 'gsm_single',
			'format'   => 'national',
			// Verified 2026-11-20: *61* no reply, *67* busy, *62* not reachable,
			// *21* all, ## to cancel. The page also says conditional forwarding
			// does not work while voicemail is switched on.
			'source'   => 'https://rogers.com/support/mobility/use-call-forwarding',
		),
		array(
			'id'       => 'tmobile',
			'label'    => __( 'T-Mobile (mobile)', 'studiometa-voice-ai' ),
			'family'   => 'gsm_double',
			'format'   => '1national',
			// Verified 2026-11-20: **21*1+number#, **61* no reply, ##004# resets.
			'source'   => 'https://www.t-mobile.com/support/plans-features/self-service-short-codes/',
		),
		array(
			'id'       => 'verizon',
			'label'    => __( 'Verizon (mobile)', 'studiometa-voice-ai' ),
			'family'   => 'verizon',
			'format'   => 'national',
			// Verified 2026-11-20: *71 unanswered/busy, *72 all, *73 off.
			'source'   => 'https://www.verizon.com/support/how-to-use-call-forwarding',
		),
		array(
			'id'       => 'gsm_na',
			'label'    => __( 'Another mobile in Canada or the US (Bell, Telus, AT&T, Fido, Koodo, Freedom, Vidéotron…)', 'studiometa-voice-ai' ),
			'family'   => 'gsm_double',
			'format'   => 'national',
			// Standard GSM supplementary-service codes (3GPP TS 22.030). Not
			// every carrier's own page lists them; the card says to call the
			// carrier if one is refused.
			'source'   => 'https://en.wikipedia.org/wiki/Call_forwarding',
		),
		array(
			'id'       => 'landline_na',
			'label'    => __( 'Landline or office line in Canada or the US', 'studiometa-voice-ai' ),
			'family'   => 'na_landline',
			'format'   => 'national',
			// Verified 2026-11-20 on Rogers Home Phone: *72/*73 all, *90/*91
			// busy, *92/*93 no answer. Same star codes on Bell and AT&T lines;
			// providers vary, hence the note.
			'source'   => 'https://www.rogers.com/support/home-phone/how-to-set-up-call-features-using-star-codes-or-online-manager',
		),
		array(
			'id'       => 'gsm_intl',
			'label'    => __( 'A mobile outside Canada and the US', 'studiometa-voice-ai' ),
			'family'   => 'gsm_double',
			'format'   => 'e164',
			'source'   => 'https://en.wikipedia.org/wiki/Call_forwarding',
		),
		array(
			'id'       => 'voip',
			'label'    => __( 'A phone system or internet phone (RingCentral, Google Voice, Ooma, Vonage…)', 'studiometa-voice-ai' ),
			'family'   => 'voip',
			'format'   => 'e164',
			'source'   => '',
		),
	),

	// For each mode: the codes to dial one after another to turn it on, and to
	// turn it off again. The note is shown under the codes.
	'families' => array(
		'gsm_single'  => array(
			'dialable'  => true,
			'no_answer' => array(
				'on'  => array(
					array( 'code' => '*61*{n}#', 'when' => __( 'You don\'t answer', 'studiometa-voice-ai' ) ),
					array( 'code' => '*67*{n}#', 'when' => __( 'Your line is busy', 'studiometa-voice-ai' ) ),
					array( 'code' => '*62*{n}#', 'when' => __( 'Your phone is off or has no signal', 'studiometa-voice-ai' ) ),
				),
				'off' => array(
					array( 'code' => '##61#', 'when' => __( 'Stops forwarding when you don\'t answer', 'studiometa-voice-ai' ) ),
					array( 'code' => '##67#', 'when' => __( 'Stops forwarding when your line is busy', 'studiometa-voice-ai' ) ),
					array( 'code' => '##62#', 'when' => __( 'Stops forwarding when your phone is off', 'studiometa-voice-ai' ) ),
				),
			),
			'always'    => array(
				'on'  => array( array( 'code' => '*21*{n}#', 'when' => __( 'Every call', 'studiometa-voice-ai' ) ) ),
				'off' => array( array( 'code' => '##21#', 'when' => __( 'Stops forwarding every call', 'studiometa-voice-ai' ) ) ),
			),
			'note'      => __( 'Dial each code like a phone number and press Call, one after the other. Each one tells your phone company when to send a call to your agent, so missed calls reach your agent instead of your voicemail. This does not work while your phone company\'s voicemail is switched on: if it does not, ask them to turn it off.', 'studiometa-voice-ai' ),
		),
		'gsm_double'  => array(
			'dialable'  => true,
			'no_answer' => array(
				'on'  => array(
					array( 'code' => '**61*{n}#', 'when' => __( 'You don\'t answer', 'studiometa-voice-ai' ) ),
					array( 'code' => '**67*{n}#', 'when' => __( 'Your line is busy', 'studiometa-voice-ai' ) ),
					array( 'code' => '**62*{n}#', 'when' => __( 'Your phone is off or has no signal', 'studiometa-voice-ai' ) ),
				),
				'off' => array(
					array( 'code' => '##61#', 'when' => __( 'Stops forwarding when you don\'t answer', 'studiometa-voice-ai' ) ),
					array( 'code' => '##67#', 'when' => __( 'Stops forwarding when your line is busy', 'studiometa-voice-ai' ) ),
					array( 'code' => '##62#', 'when' => __( 'Stops forwarding when your phone is off', 'studiometa-voice-ai' ) ),
				),
			),
			'always'    => array(
				'on'  => array( array( 'code' => '**21*{n}#', 'when' => __( 'Every call', 'studiometa-voice-ai' ) ) ),
				'off' => array( array( 'code' => '##21#', 'when' => __( 'Stops forwarding every call', 'studiometa-voice-ai' ) ) ),
			),
			'note'      => __( 'Dial each code like a phone number and press Call, one after the other. Each one tells your phone company when to send a call to your agent, so missed calls reach your agent instead of your voicemail. If your phone says a code failed, or missed calls still reach voicemail, call your phone company: ask them to forward busy, unanswered and unreachable calls to the number below, and to turn their voicemail off.', 'studiometa-voice-ai' ),
		),
		'verizon'     => array(
			'dialable'  => true,
			'no_answer' => array(
				'on'  => array( array( 'code' => '*71{n}', 'when' => __( 'You don\'t answer or your line is busy', 'studiometa-voice-ai' ) ) ),
				'off' => array( array( 'code' => '*73', 'when' => __( 'Stops all forwarding', 'studiometa-voice-ai' ) ) ),
			),
			'always'    => array(
				'on'  => array( array( 'code' => '*72{n}', 'when' => __( 'Every call', 'studiometa-voice-ai' ) ) ),
				'off' => array( array( 'code' => '*73', 'when' => __( 'Stops all forwarding', 'studiometa-voice-ai' ) ) ),
			),
			'note'      => __( 'Dial the code and press Call. You will hear a confirmation tone or message.', 'studiometa-voice-ai' ),
		),
		'na_landline' => array(
			'dialable'  => false,
			'no_answer' => array(
				'on'  => array(
					array( 'code' => '*92 {n}', 'when' => __( 'You don\'t answer', 'studiometa-voice-ai' ) ),
					array( 'code' => '*90 {n}', 'when' => __( 'Your line is busy', 'studiometa-voice-ai' ) ),
				),
				'off' => array(
					array( 'code' => '*93', 'when' => __( 'Stops forwarding when you don\'t answer', 'studiometa-voice-ai' ) ),
					array( 'code' => '*91', 'when' => __( 'Stops forwarding when your line is busy', 'studiometa-voice-ai' ) ),
				),
			),
			'always'    => array(
				'on'  => array( array( 'code' => '*72 {n}', 'when' => __( 'Every call', 'studiometa-voice-ai' ) ) ),
				'off' => array( array( 'code' => '*73', 'when' => __( 'Stops forwarding every call', 'studiometa-voice-ai' ) ) ),
			),
			'note'      => __( 'Pick up the handset, dial the star code, wait for the tone, then dial the number. Codes differ between providers: if one does not work, call your phone company and ask for "call forward busy and no answer" to the number below.', 'studiometa-voice-ai' ),
		),
		'voip'        => array(
			'dialable'  => false,
			'no_answer' => array( 'on' => array(), 'off' => array() ),
			'always'    => array( 'on' => array(), 'off' => array() ),
			'note'      => __( 'These systems forward calls from their own settings page, not with a code. Open your phone system\'s call-forwarding or call-handling settings and forward calls to the number below: when unanswered, or always, to match your choice above.', 'studiometa-voice-ai' ),
		),
	),
);
