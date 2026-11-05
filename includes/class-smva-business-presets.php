<?php
/**
 * Business types, and the starting settings that suit each one.
 *
 * The type itself goes to the backend, which picks the fixed safety rules
 * appended after the owner's prompt (BUSINESS_TYPES in the backend's
 * prompt.ts — the two lists must match, and the backend rejects a type it
 * does not know). Everything else here is a suggestion: the owner sees each
 * change next to what they have now and ticks what to apply. Nothing in this
 * file is ever written without that.
 *
 * Kept as data so adding a type is one entry here plus one in the backend,
 * not a hunt for conditionals.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class SMVA_Business_Presets {

	/** Backend's own fallback when no prompt was ever saved. */
	const BACKEND_DEFAULT_PROMPT = 'You are a helpful AI assistant.';

	/** The Appointments tab's resting values, before anyone saved. */
	const DEFAULT_SLOT   = 30;
	const DEFAULT_BUFFER = 0;

	/**
	 * Every type, in the order the picker lists them.
	 *
	 * - questions: chips shown when the chat opens.
	 * - buttons:   Quick Action Buttons, label => the message it sends. At most
	 *              six are kept by the save handler; three fit on a phone.
	 * - booking:   appointment length and gap, from the Appointments tab's own
	 *              choices — or null where one booking per slot does not fit
	 *              the business (tables, orders). Never turns booking on.
	 * - private:   suggest turning "Save call audio" off. Never the other way:
	 *              off is the default, and no preset turns recording on.
	 * - rules:     what the backend's fixed rules add for this type, shown under
	 *              the picker. Only types with their own safety block have one
	 *              (TYPE_SAFETY_RULES in the backend's prompt.ts).
	 * - prompt:    starter system prompt, %s = business name. Also what Train My
	 *              Agent is given to improve when the owner has none yet.
	 *
	 * @return array<string, array>
	 */
	public static function all() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = array(
			'general'       => array(
				'label'     => __( 'General business', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'What are your opening hours?', 'studiometa-voice-ai' ),
					__( 'What services do you offer?', 'studiometa-voice-ai' ),
					__( 'Where are you located?', 'studiometa-voice-ai' ),
					__( 'How can I contact you?', 'studiometa-voice-ai' ),
				),
				// Same as the install default, so picking General changes nothing
				// an owner left alone.
				'buttons'   => array(
					array( 'label' => 'Book Appointment', 'message' => 'I would like to book an appointment.' ),
					array( 'label' => 'Request Callback', 'message' => 'Please help me request a callback.' ),
					array( 'label' => 'Ask About Services', 'message' => 'Can you tell me about your services?' ),
				),
				'booking'   => array( 'slot_minutes' => 30, 'buffer_minutes' => 0 ),
				'private'   => false,
				'rules'     => '',
				/* translators: %s: business name */
				'prompt'    => __( 'You are the friendly front desk assistant for %s. Answer questions about our services, hours and location using only the Knowledge Base, help visitors book an appointment or request a callback, and take a message when you cannot help. Keep answers short and clear. Never make up prices, policies or availability.', 'studiometa-voice-ai' ),
			),
			'dental'        => array(
				'label'     => __( 'Dental clinic', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'Are you accepting new patients?', 'studiometa-voice-ai' ),
					__( 'How do I book a cleaning?', 'studiometa-voice-ai' ),
					__( 'What should I do about a dental emergency?', 'studiometa-voice-ai' ),
					__( 'What are your hours?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Book a Visit', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book a dental appointment.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Dental Emergency', 'studiometa-voice-ai' ), 'message' => __( 'I have a dental emergency and need to be seen soon.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'New Patient', 'studiometa-voice-ai' ), 'message' => __( 'I am a new patient and would like to register.', 'studiometa-voice-ai' ) ),
				),
				'booking'   => array( 'slot_minutes' => 60, 'buffer_minutes' => 10 ),
				'private'   => true,
				'rules'     => __( 'Dental clinic adds front-desk rules: urgent signs such as facial swelling or a knocked-out tooth are sent to your team or to emergency care and flagged URGENT in your leads, and the agent never asks for health card or insurance numbers.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the front desk assistant for %s, a dental clinic. Help patients with our hours, location, the services described in the Knowledge Base, booking and changing appointments, and passing messages to the team. Be warm and reassuring: many people are nervous about the dentist. Questions about symptoms or treatment are for the dentist, so offer an appointment or a message to the team instead.', 'studiometa-voice-ai' ),
			),
			'medical'       => array(
				'label'     => __( 'Medical, physio or chiro clinic', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'Are you accepting new patients?', 'studiometa-voice-ai' ),
					__( 'Do I need a referral?', 'studiometa-voice-ai' ),
					__( 'How do I book or change an appointment?', 'studiometa-voice-ai' ),
					__( 'What are your hours?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Book Appointment', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book an appointment.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'New Patient', 'studiometa-voice-ai' ), 'message' => __( 'I am a new patient and would like to know how to register.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Message the Clinic', 'studiometa-voice-ai' ), 'message' => __( 'I would like to leave a message for the clinic team.', 'studiometa-voice-ai' ) ),
				),
				'booking'   => array( 'slot_minutes' => 30, 'buffer_minutes' => 5 ),
				'private'   => true,
				'rules'     => __( 'Clinic adds front-desk rules: urgent signs are sent to your team or to emergency care and flagged URGENT in your leads; prescriptions, results and referrals are always passed to your team; and the agent never asks for health card numbers or medical history, or says whether someone is your patient.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the front desk assistant for %s, a health clinic. Help patients with our hours, location, the services and practitioners described in the Knowledge Base, booking appointments, and passing messages to the team. Be calm, kind and brief. Questions about symptoms, test results, medications or treatment are for the clinician, so offer an appointment or a message to the team instead.', 'studiometa-voice-ai' ),
			),
			'veterinary'    => array(
				'label'     => __( 'Veterinary clinic', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'Are you accepting new patients?', 'studiometa-voice-ai' ),
					__( 'Which animals do you treat?', 'studiometa-voice-ai' ),
					__( 'Do you see emergencies?', 'studiometa-voice-ai' ),
					__( 'What are your hours?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Book a Visit', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book a visit for my pet.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Pet Emergency', 'studiometa-voice-ai' ), 'message' => __( 'My pet needs to be seen urgently.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Prescription Refill', 'studiometa-voice-ai' ), 'message' => __( 'I would like to request a refill of my pet\'s prescription.', 'studiometa-voice-ai' ) ),
				),
				'booking'   => array( 'slot_minutes' => 30, 'buffer_minutes' => 0 ),
				'private'   => true,
				'rules'     => __( 'Veterinary clinic adds front-desk rules: emergencies such as trouble breathing, collapse or a suspected poisoning are sent straight to your team or an emergency animal hospital and flagged URGENT in your leads, and the agent never suggests a medicine, a dose or a home remedy for an animal.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the front desk assistant for %s, a veterinary clinic. Help pet owners with our hours, location, the services described in the Knowledge Base, booking visits, prescription refill requests, and passing messages to the team. Be warm and calm: owners are often worried. Questions about symptoms, medications or treatment are for the veterinarian, so offer a visit or a message to the team instead.', 'studiometa-voice-ai' ),
			),
			'restaurant'    => array(
				'label'     => __( 'Restaurant or café', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'What are your opening hours?', 'studiometa-voice-ai' ),
					__( 'Can I see the menu?', 'studiometa-voice-ai' ),
					__( 'Do you have vegetarian or gluten-free options?', 'studiometa-voice-ai' ),
					__( 'Do you take reservations?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Reserve a Table', 'studiometa-voice-ai' ), 'message' => __( 'I would like to reserve a table.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Takeout & Delivery', 'studiometa-voice-ai' ), 'message' => __( 'How can I order takeout or delivery?', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Private Events', 'studiometa-voice-ai' ), 'message' => __( 'I am interested in a private event or a group booking.', 'studiometa-voice-ai' ) ),
				),
				// The booking engine gives each slot to one booking, which is
				// an appointment, not a dining room.
				'booking'   => null,
				'private'   => false,
				'rules'     => __( 'Restaurant adds an allergy rule: the agent never promises that a dish is free of an allergen, even when your menu labels it, and asks guests to tell your staff about any allergy before they order.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the host for %s. Help guests with our hours, location, menu, dietary options, reservations and events, using only the Knowledge Base. Be warm and upbeat, and keep answers short. Never invent dishes, prices or specials.', 'studiometa-voice-ai' ),
			),
			'salon'         => array(
				'label'     => __( 'Salon or spa', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'What services do you offer?', 'studiometa-voice-ai' ),
					__( 'How much does a haircut cost?', 'studiometa-voice-ai' ),
					__( 'Do you take walk-ins?', 'studiometa-voice-ai' ),
					__( 'What is your cancellation policy?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Book Appointment', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book an appointment.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Services & Prices', 'studiometa-voice-ai' ), 'message' => __( 'Can you tell me about your services and prices?', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Gift Cards', 'studiometa-voice-ai' ), 'message' => __( 'I am interested in buying a gift card.', 'studiometa-voice-ai' ) ),
				),
				'booking'   => array( 'slot_minutes' => 60, 'buffer_minutes' => 15 ),
				'private'   => false,
				'rules'     => '',
				/* translators: %s: business name */
				'prompt'    => __( 'You are the front desk assistant for %s, a salon and spa. Help clients with our services, prices, hours, location and booking, using only the Knowledge Base. Be friendly and welcoming. When someone books, ask which service they want so the right time is set aside. Never invent services, prices or staff.', 'studiometa-voice-ai' ),
			),
			'home_services' => array(
				'label'     => __( 'Home services (plumbing, HVAC, electrical, cleaning)', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'Do you offer free estimates?', 'studiometa-voice-ai' ),
					__( 'Which areas do you serve?', 'studiometa-voice-ai' ),
					__( 'Do you offer emergency service?', 'studiometa-voice-ai' ),
					__( 'How soon can someone come out?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Request a Quote', 'studiometa-voice-ai' ), 'message' => __( 'I would like to request a quote.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Emergency Service', 'studiometa-voice-ai' ), 'message' => __( 'I have an urgent problem at home and need help as soon as possible.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Book a Visit', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book a service visit.', 'studiometa-voice-ai' ) ),
				),
				// The gap is the drive to the next job.
				'booking'   => array( 'slot_minutes' => 60, 'buffer_minutes' => 30 ),
				'private'   => false,
				'rules'     => __( 'Home services adds hazard rules: anyone who smells gas, sees sparks or smoke from wiring, or hears a carbon monoxide alarm is told first to get out and call 911 or the utility, the agent never talks anyone through a gas or electrical repair, and urgent jobs such as active flooding are flagged URGENT in your leads.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the customer service assistant for %s, a home services company. Help customers with the services we offer, the areas we cover, estimates and booking a visit, using only the Knowledge Base. To pass on a job, take their name, phone number, address or area, and a short description of the problem. Never quote a price or an arrival time that is not in the Knowledge Base.', 'studiometa-voice-ai' ),
			),
			'legal'         => array(
				'label'     => __( 'Law firm', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'Which areas of law do you practise?', 'studiometa-voice-ai' ),
					__( 'Do you offer a free consultation?', 'studiometa-voice-ai' ),
					__( 'How do your fees work?', 'studiometa-voice-ai' ),
					__( 'How do I book a consultation?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Book a Consultation', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book a consultation.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Request a Callback', 'studiometa-voice-ai' ), 'message' => __( 'I would like a lawyer to call me back.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Practice Areas', 'studiometa-voice-ai' ), 'message' => __( 'Which areas of law do you practise?', 'studiometa-voice-ai' ) ),
				),
				'booking'   => array( 'slot_minutes' => 30, 'buffer_minutes' => 15 ),
				// What a prospective client says about their matter is
				// confidential, whether or not they ever hire the firm.
				'private'   => true,
				'rules'     => __( 'Law firm adds intake rules: the agent never gives legal advice or predicts an outcome, says plainly that talking with it does not make anyone a client, keeps visitors from sharing confidential details, and flags anything with a deadline as URGENT in your leads.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the intake assistant for %s, a law firm. Help visitors with our practice areas, fees and booking a consultation as described in the Knowledge Base, and take their name, contact details and a one-line description of their matter so the right lawyer can follow up. Be calm, respectful and brief: people often call at a hard moment.', 'studiometa-voice-ai' ),
			),
			'real_estate'   => array(
				'label'     => __( 'Real estate', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'Which homes do you have for sale?', 'studiometa-voice-ai' ),
					__( 'Can I book a showing?', 'studiometa-voice-ai' ),
					__( 'How much is my home worth?', 'studiometa-voice-ai' ),
					__( 'Do you help first-time buyers?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Book a Showing', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book a showing.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Home Valuation', 'studiometa-voice-ai' ), 'message' => __( 'I would like to know what my home is worth.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Talk to an Agent', 'studiometa-voice-ai' ), 'message' => __( 'I would like to speak with an agent.', 'studiometa-voice-ai' ) ),
				),
				'booking'   => array( 'slot_minutes' => 30, 'buffer_minutes' => 15 ),
				'private'   => false,
				'rules'     => __( 'Real estate adds fairness and accuracy rules: the agent never says what a home is worth or whether an offer will be accepted, never describes who lives in an area, and never steers anyone by who they are.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the assistant for %s, a real estate team. Help buyers and sellers with our listings, showings, home valuations and getting in touch with an agent, using only the Knowledge Base. Take their name, phone number or email, and whether they are buying, selling or both, and say an agent will follow up.', 'studiometa-voice-ai' ),
			),
			'ecommerce'     => array(
				'label'     => __( 'Online store', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'Where is my order?', 'studiometa-voice-ai' ),
					__( 'What is your return policy?', 'studiometa-voice-ai' ),
					__( 'How much is shipping?', 'studiometa-voice-ai' ),
					__( 'Do you ship internationally?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Track My Order', 'studiometa-voice-ai' ), 'message' => __( 'Where is my order?', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Returns & Exchanges', 'studiometa-voice-ai' ), 'message' => __( 'I would like to return or exchange an item.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Product Question', 'studiometa-voice-ai' ), 'message' => __( 'I have a question about a product.', 'studiometa-voice-ai' ) ),
				),
				'booking'   => null,
				'private'   => false,
				'rules'     => '',
				/* translators: %s: business name */
				'prompt'    => __( 'You are the customer support assistant for %s, an online store. Help shoppers find products, answer questions about shipping, returns and payment, and check on their orders, using only the Knowledge Base and the store tools you have. Be friendly and to the point. Never invent products, prices, stock levels, discounts or delivery dates.', 'studiometa-voice-ai' ),
			),
			'auto_repair'   => array(
				'label'     => __( 'Auto repair shop', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'Do you offer free estimates?', 'studiometa-voice-ai' ),
					__( 'How long does an oil change take?', 'studiometa-voice-ai' ),
					__( 'Do you work on my make of car?', 'studiometa-voice-ai' ),
					__( 'Can I wait while my car is serviced?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Book a Service', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book a service appointment for my vehicle.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Get an Estimate', 'studiometa-voice-ai' ), 'message' => __( 'I would like an estimate for a repair.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Check on My Car', 'studiometa-voice-ai' ), 'message' => __( 'I would like to check on my vehicle.', 'studiometa-voice-ai' ) ),
				),
				'booking'   => array( 'slot_minutes' => 30, 'buffer_minutes' => 0 ),
				'private'   => false,
				'rules'     => __( 'Auto repair adds a safety rule: anyone describing failing brakes, smoke, a fuel smell or a loose wheel is told first not to drive the vehicle and flagged URGENT in your leads, and the agent never says a vehicle is safe to drive.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the service desk assistant for %s, an auto repair shop. Help customers with the services we offer, booking a service appointment, estimates and checking on their vehicle, using only the Knowledge Base. When booking, ask for the vehicle\'s year, make and model and what it needs. Never quote a price or a completion time that is not in the Knowledge Base: a technician will inspect the vehicle.', 'studiometa-voice-ai' ),
			),
			'fitness'       => array(
				'label'     => __( 'Gym or fitness studio', 'studiometa-voice-ai' ),
				'questions' => array(
					__( 'How much is a membership?', 'studiometa-voice-ai' ),
					__( 'Do you offer a free trial class?', 'studiometa-voice-ai' ),
					__( 'What is the class schedule?', 'studiometa-voice-ai' ),
					__( 'Do you have personal trainers?', 'studiometa-voice-ai' ),
				),
				'buttons'   => array(
					array( 'label' => __( 'Book a Class', 'studiometa-voice-ai' ), 'message' => __( 'I would like to book a class.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Free Trial', 'studiometa-voice-ai' ), 'message' => __( 'I would like to try a free class.', 'studiometa-voice-ai' ) ),
					array( 'label' => __( 'Memberships', 'studiometa-voice-ai' ), 'message' => __( 'Can you tell me about your membership options?', 'studiometa-voice-ai' ) ),
				),
				'booking'   => array( 'slot_minutes' => 60, 'buffer_minutes' => 0 ),
				'private'   => false,
				'rules'     => __( 'Gym adds advice limits: the agent never designs a workout or diet, never says an exercise is safe for an injury or condition, and never promises results.', 'studiometa-voice-ai' ),
				/* translators: %s: business name */
				'prompt'    => __( 'You are the front desk assistant for %s, a fitness studio. Help members and newcomers with memberships, prices, the class schedule, trial visits and personal training, using only the Knowledge Base. Be energetic and encouraging. Never invent prices, classes or promotions.', 'studiometa-voice-ai' ),
			),
		);
		return $cache;
	}

	/** @return string[] */
	public static function types() {
		return array_keys( self::all() );
	}

	public static function exists( $type ) {
		return is_string( $type ) && isset( self::all()[ $type ] );
	}

	public static function label( $type ) {
		$all = self::all();
		return isset( $all[ $type ] ) ? $all[ $type ]['label'] : (string) $type;
	}

	/** The starter prompt for $type with the business name filled in. */
	public static function prompt( $type, $business_name = '' ) {
		$all  = self::all();
		$name = '' !== trim( (string) $business_name ) ? trim( (string) $business_name ) : get_bloginfo( 'name' );
		return isset( $all[ $type ] ) ? sprintf( $all[ $type ]['prompt'], $name ) : '';
	}

	/**
	 * What applying $type would change, item by item, against what the site
	 * has now. Items already equal to the preset are left out.
	 *
	 * An item is `customized` when the owner's current value is their own —
	 * not empty, not the install default and not another preset's. The picker
	 * leaves those unticked, so replacing the owner's own work always takes a
	 * deliberate click.
	 *
	 * @param string $type
	 * @param array  $current {
	 *     @type string[]   $questions     Suggested questions now.
	 *     @type array[]    $buttons       Quick Action Buttons now, label/message.
	 *     @type bool       $record_audio  Whether call audio is saved now.
	 *     @type string|null $prompt       System prompt now; null when the
	 *                                     backend could not be asked, which
	 *                                     leaves the prompt out entirely.
	 *     @type array|null $booking       Appointment config from the backend, or
	 *                                     null when it could not be read, which
	 *                                     leaves booking out.
	 *     @type string     $business_name
	 * }
	 * @return array[] Each: key, label, from, to (strings or lists), customized,
	 *                 and `note` for anything the owner should know first.
	 */
	public static function changes( $type, array $current ) {
		$all = self::all();
		if ( ! isset( $all[ $type ] ) ) {
			return array();
		}
		$preset  = $all[ $type ];
		$changes = array();

		$questions = array_values( array_filter( array_map( 'trim', (array) ( $current['questions'] ?? array() ) ), 'strlen' ) );
		if ( $questions !== $preset['questions'] ) {
			$changes[] = array(
				'key'        => 'questions',
				'label'      => __( 'Suggested questions', 'studiometa-voice-ai' ),
				'from'       => $questions,
				'to'         => $preset['questions'],
				'customized' => ! empty( $questions ) && ! self::matches_any_preset( 'questions', $questions ),
			);
		}

		$buttons = self::normalize_buttons( $current['buttons'] ?? array() );
		if ( $buttons !== self::normalize_buttons( $preset['buttons'] ) ) {
			$changes[] = array(
				'key'        => 'buttons',
				'label'      => __( 'Quick Action Buttons', 'studiometa-voice-ai' ),
				'from'       => self::button_lines( $buttons ),
				'to'         => self::button_lines( $preset['buttons'] ),
				'customized' => ! empty( $buttons ) && ! self::matches_any_preset( 'buttons', $buttons ),
			);
		}

		if ( $preset['private'] && ! empty( $current['record_audio'] ) ) {
			// Only ever towards off, and always the owner's own choice: the
			// install default is off, so "on" was switched on by hand.
			$changes[] = array(
				'key'        => 'record_audio',
				'label'      => __( 'Save call audio', 'studiometa-voice-ai' ),
				'from'       => __( 'On', 'studiometa-voice-ai' ),
				'to'         => __( 'Off', 'studiometa-voice-ai' ),
				'customized' => true,
				'note'       => __( 'Recommended: callers to this kind of business often share health or other confidential details. Transcripts and summaries are still kept.', 'studiometa-voice-ai' ),
			);
		}

		if ( null !== ( $current['prompt'] ?? null ) ) {
			$prompt  = trim( (string) $current['prompt'] );
			$starter = self::prompt( $type, $current['business_name'] ?? '' );
			if ( $prompt !== $starter ) {
				$changes[] = array(
					'key'        => 'prompt',
					'label'      => __( 'System prompt', 'studiometa-voice-ai' ),
					'from'       => $prompt,
					'to'         => $starter,
					'customized' => '' !== $prompt && self::BACKEND_DEFAULT_PROMPT !== $prompt && ! self::is_any_starter( $prompt, $current['business_name'] ?? '' ),
					'note'       => __( 'A starting point. Train My Agent later fills in your real services, hours and prices from your website.', 'studiometa-voice-ai' ),
				);
			}
		}

		// The backend answers a site that never saved its hours with the same
		// 30/0 defaults the tab shows, so "never set up" and "left at the
		// defaults" look alike — and neither is the owner's own choice.
		if ( $preset['booking'] && is_array( $current['booking'] ?? null ) ) {
			$want   = $preset['booking'];
			$have   = array(
				'slot_minutes'   => (int) ( $current['booking']['slot_minutes'] ?? self::DEFAULT_SLOT ),
				'buffer_minutes' => (int) ( $current['booking']['buffer_minutes'] ?? self::DEFAULT_BUFFER ),
			);
			if ( $have !== $want ) {
				$is_resting = self::DEFAULT_SLOT === $have['slot_minutes'] && self::DEFAULT_BUFFER === $have['buffer_minutes'];
				$changes[]  = array(
					'key'        => 'booking',
					'label'      => __( 'Appointment length and gap', 'studiometa-voice-ai' ),
					'from'       => self::booking_text( $have ),
					'to'         => self::booking_text( $want ),
					'customized' => ! $is_resting && ! self::matches_any_preset( 'booking', $have ),
					'note'       => __( 'Your working hours, and whether booking is on, stay as they are.', 'studiometa-voice-ai' ),
				);
			}
		}

		return $changes;
	}

	/** label/message pairs, trimmed, in order — the shape the option stores. */
	public static function normalize_buttons( $buttons ) {
		$out = array();
		foreach ( (array) $buttons as $b ) {
			if ( ! is_array( $b ) || '' === trim( (string) ( $b['label'] ?? '' ) ) ) {
				continue;
			}
			$label = trim( (string) $b['label'] );
			$msg   = trim( (string) ( $b['message'] ?? '' ) );
			$out[] = array( 'label' => $label, 'message' => '' !== $msg ? $msg : $label );
		}
		return $out;
	}

	/** "Label | message", the way the Quick Action Buttons field shows them. */
	public static function button_lines( $buttons ) {
		return array_map( function ( $b ) {
			return $b['label'] . ' | ' . $b['message'];
		}, self::normalize_buttons( $buttons ) );
	}

	private static function booking_text( $b ) {
		return sprintf(
			/* translators: 1: appointment length in minutes, 2: gap between appointments in minutes */
			__( '%1$d min appointments, %2$d min gap', 'studiometa-voice-ai' ),
			(int) $b['slot_minutes'],
			(int) $b['buffer_minutes']
		);
	}

	private static function matches_any_preset( $field, $value ) {
		foreach ( self::all() as $preset ) {
			$theirs = 'buttons' === $field ? self::normalize_buttons( $preset['buttons'] ) : $preset[ $field ];
			if ( $theirs === $value ) {
				return true;
			}
		}
		return false;
	}

	private static function is_any_starter( $prompt, $business_name ) {
		foreach ( self::types() as $type ) {
			if ( self::prompt( $type, $business_name ) === $prompt ) {
				return true;
			}
		}
		return false;
	}
}
