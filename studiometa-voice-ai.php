<?php
/**
 * Plugin Name: StudioMeta – Voice AI Receptionist & WooCommerce Chatbot
 * Plugin URI:  https://studiometa.io/
 * Description: AI voice and chat receptionist that answers 24/7, books appointments, and answers order and product questions from your WooCommerce store. Includes a free trial (30 voice minutes + 100 chat messages).
 * Version:           1.22.2
 * Author:      StudioMeta
 * Author URI:  https://studiometa.io
 * License:     GPL-2.0+
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Text Domain: studiometa-voice-ai
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SMVA_VERSION',        '1.22.2' );
define( 'SMVA_PATH',           plugin_dir_path( __FILE__ ) );
define( 'SMVA_URL',            plugin_dir_url( __FILE__ ) );
define( 'SMVA_WS_URL',         'wss://api2.studiometa.io/voice' );
define( 'SMVA_API_URL',        'https://api2.studiometa.io' );
// Versioned base for every /plugin/* and /stripe/* call. The backend serves
// both this and the unprefixed form, so an older plugin copy keeps working —
// but new releases target /v1 so a future breaking change can ship as /v2
// without touching installs that never update. SMVA_API_URL itself stays
// unversioned: it is also the Twilio webhook URL shown to the customer (which
// must keep matching what is already configured on their number) and the base
// handed to the widget.
define( 'SMVA_API_V1',         SMVA_API_URL . '/v1' );

// ── n8n Webhook URLs ────────────────────────────────────────────────────
define( 'SMVA_N8N_ACTIVATED',   'https://n8n.studiometa.io/webhook/license-activated' );
define( 'SMVA_N8N_USAGE_ALERT', 'https://n8n.studiometa.io/webhook/usage-alert' );

// ── Commerce URLs ───────────────────────────────────────────────────────
define( 'SMVA_PRICING_URL',    'https://studiometa.io/pricing/' );

// ── Trial Defaults (used if backend does not override) ──────────────────
define( 'SMVA_TRIAL_VOICE_MINUTES', 30 );
define( 'SMVA_TRIAL_CHAT_MESSAGES', 100 );

require_once SMVA_PATH . 'includes/class-smva-business-presets.php';
require_once SMVA_PATH . 'includes/class-smva-suite-menu.php';
require_once SMVA_PATH . 'includes/class-smva.php';
require_once SMVA_PATH . 'includes/class-smva-site-tools.php';
require_once SMVA_PATH . 'includes/class-smva-woocommerce.php';
require_once SMVA_PATH . 'includes/class-smva-staff-requests.php';

register_activation_hook( __FILE__, array( 'SMVA_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SMVA_Plugin', 'deactivate' ) );

SMVA_Plugin::get_instance();
