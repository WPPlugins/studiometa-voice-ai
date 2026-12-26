<?php
/**
 * The admin screens: menu, assets, notices, general settings, the health check and the event log.
 *
 * Part of SMVA_Plugin, which uses this trait. Split out of class-smva.php
 * so each area can be read and changed on its own; the methods are the
 * same ones, and still share the class's properties, constants and helpers.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait SMVA_Admin {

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

        // Cache only: a notice is not worth holding up every admin page for.
        $quota = $this->get_quota_status( false, false );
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

    // ── Admin Menu ──────────────────────────────────────────────────────────

    public function admin_menu() {
        SMVA_Suite_Menu::add( 'Voice AI', 'smva', array( $this, 'page_main' ) );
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
        wp_enqueue_style( 'smva-admin',  $this->asset_url( 'admin.css' ), array( 'smva-schedule' ), SMVA_VERSION );
        // Hide WP footer and adjust layout on plugin page
        $screen = get_current_screen();
        if ( $screen && $screen->id === 'studiometa_page_smva' ) {
            wp_add_inline_style( 'smva-admin', '#wpfooter{display:none!important}#wpcontent{padding-bottom:0!important}' );
        }
        // The business-number card draws a QR code for each forwarding code.
        // Only that tab needs the library, and admin.js copes without it.
        wp_enqueue_script( 'smva-flame', $this->asset_url( 'flame.js' ), array(), SMVA_VERSION, true );
        wp_enqueue_script( 'smva-voice-faces', $this->asset_url( 'voice-faces.js' ), array(), SMVA_VERSION, true );
        wp_enqueue_script( 'smva-train', $this->asset_url( 'train.js' ), array( 'jquery' ), SMVA_VERSION, true );
        $smva_admin_deps = array( 'jquery', 'smva-schedule', 'smva-voice-faces', 'smva-train' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing which tab's scripts to load; nothing is changed.
        if ( 'integrations' === sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ) ) {
            wp_enqueue_script( 'smva-qrcode', $this->asset_url( 'vendor/qrcode.js' ), array(), SMVA_VERSION, true );
            $smva_admin_deps[] = 'smva-qrcode';
        }
        wp_enqueue_script( 'smva-admin', $this->asset_url( 'admin.js' ), $smva_admin_deps, SMVA_VERSION, true );
        // Guided setup. Its markup and data are on the dashboard only; elsewhere the script finds nothing and returns.
        wp_enqueue_script( 'smva-onboarding', $this->asset_url( 'onboarding.js' ), array( 'jquery', 'smva-admin' ), SMVA_VERSION, true );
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
            'trainMaxPages' => self::TRAIN_MAX_PAGES,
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
            // The messages admin.js writes itself, keyed by their English
            // text. See smvaS() in admin.js.
            'strings'       => require SMVA_PATH . 'includes/admin-js-strings.php',
            // Which voices have a portrait; the rest are drawn. See voice-faces.js.
            'voicePhotos'   => array(
                'base' => plugins_url( 'assets/voices/', SMVA_PATH . 'studiometa-voice-ai.php' ),
                'ver'  => SMVA_VERSION,
                'ids'  => array_map( static function ( $file ) { return basename( $file, '.webp' ); }, glob( SMVA_PATH . 'assets/voices/*.webp' ) ?: array() ),
            ),
            'i18n'          => array(
                'trainNothingRead'         => __( 'Could not read any content from the selected pages.', 'studiometa-voice-ai' ),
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
                'callAnswered'             => __( 'Answered', 'studiometa-voice-ai' ),
                'callInProgress'           => __( 'Calling', 'studiometa-voice-ai' ),
                'callVoicemail'            => __( 'Voicemail', 'studiometa-voice-ai' ),
                'callNoAnswer'             => __( 'No answer', 'studiometa-voice-ai' ),
                'callFailed'               => __( 'Call failed', 'studiometa-voice-ai' ),
                'callDeclined'             => __( 'Asked not to be called', 'studiometa-voice-ai' ),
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
        wp_send_json_success( array( 'message' => __( 'Logs cleared.', 'studiometa-voice-ai' ) ) );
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

        $lang_before         = get_option( 'smva_lang', 'en' );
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

        // Six digits only, as the widget mixes shades from them. Empty is automatic.
        foreach ( array( 'smva_button_text_color', 'smva_bg_color', 'smva_text_color' ) as $key ) {
            $value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : null;
            if ( '' === $value || ( $value && preg_match( '/^#[0-9a-f]{6}$/i', $value ) ) ) update_option( $key, $value );
        }
        if ( isset( $_POST['smva_pill_text'] ) ) {
            // One short line on a button: tags stripped, length capped.
            $pill_text = sanitize_text_field( wp_unslash( $_POST['smva_pill_text'] ) );
            update_option( 'smva_pill_text', function_exists( 'mb_substr' ) ? mb_substr( $pill_text, 0, 40 ) : substr( $pill_text, 0, 40 ) );
        }
        // The effect while the agent talks. Anything unknown is ignored rather
        // than stored, so the widget never receives a value it cannot draw.
        foreach ( array(
            'smva_call_effect'  => array( 'none', 'orb', 'flame' ),
            'smva_flame_colors' => array( 'multi', 'brand', 'warm', 'cool' ),
        ) as $key => $allowed ) {
            $value = isset( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : '';
            if ( in_array( $value, $allowed, true ) ) update_option( $key, $value );
        }
        foreach ( array( 'smva_flame_height', 'smva_flame_strength' ) as $key ) {
            if ( isset( $_POST[ $key ] ) ) update_option( $key, max( 20, min( 100, absint( $_POST[ $key ] ) ) ) );
        }
        foreach ( array( 'smva_flame_dark', 'smva_flame_page' ) as $key ) {
            if ( isset( $_POST[ $key ] ) ) update_option( $key, '1' === $_POST[ $key ] ? '1' : '0' );
        }
        if ( isset( $_POST['smva_tease_sound'] ) ) update_option( 'smva_tease_sound', $_POST['smva_tease_sound'] === '1' ? '1' : '0' );
        if ( isset( $_POST['smva_chat_speech'] ) ) update_option( 'smva_chat_speech', $_POST['smva_chat_speech'] === '1' ? '1' : '0' );
        if ( isset( $_POST['smva_chat_speech_default'] ) ) update_option( 'smva_chat_speech_default', $_POST['smva_chat_speech_default'] === '1' ? '1' : '0' );
        if ( isset( $_POST['smva_spoken_invite'] ) ) update_option( 'smva_spoken_invite', $_POST['smva_spoken_invite'] === '1' ? '1' : '0' );
        if ( isset( $_POST['smva_invite_text'] ) ) update_option( 'smva_invite_text', mb_substr( sanitize_text_field( wp_unslash( $_POST['smva_invite_text'] ) ), 0, 300 ) );
        if ( isset( $_POST['smva_display_mode'] ) ) update_option( 'smva_display_mode', $_POST['smva_display_mode'] === 'shortcode' ? 'shortcode' : 'sitewide' );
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
            // Which voices there are depends on the site's language, and the
            // list is kept for hours: fetch the new language's now.
            if ( isset( $sync['language'] ) && $sync['language'] !== $lang_before && 200 === $code ) {
                $this->get_voice_catalog( true );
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

        if ( isset( $_POST['smva_nav_auto'] ) ) {
            update_option( 'smva_nav_auto', $_POST['smva_nav_auto'] === '1' ? '1' : '0' );
        }

        $nav_saved = null;
        if ( isset( $_POST['smva_nav_links'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parse_nav_lines() sanitises each part.
            $parsed = $this->parse_nav_lines( wp_unslash( $_POST['smva_nav_links'] ) );
            $this->store_nav_links( $parsed['links'] );
            $nav_saved = array(
                'text'    => $this->nav_links_text( $parsed['links'] ),
                'warning' => $this->nav_rejected_message( $parsed['rejected'] ),
            );
        }

        $this->add_event_log( 'settings_saved', 'Plugin settings saved.' );
        // After everything is written: the invitation may say the greeting
        // this same save just changed. Recorded only when its words or voice
        // changed, so an ordinary save costs no request.
        $invite_error = $this->refresh_invite_audio();
        wp_send_json_success( array(
            'message' => __( 'Settings saved.', 'studiometa-voice-ai' ),
            'invite'  => array( 'url' => $this->invite_audio_url(), 'error' => $invite_error ),
            'nav'     => $nav_saved,
        ) );
    }

    // ── Dashboard Data ──────────────────────────────────────────────────────

    /**
     * What the dashboard tab shows, WITHOUT asking the backend: the copy kept
     * from the last refresh, with the cached quota laid over it. The tab used
     * to wait up to 10 seconds here on every view.
     */
    public function get_dashboard_data() {
        $creds = $this->get_api_credentials();

        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            return array( 'error' => __( 'License not configured.', 'studiometa-voice-ai' ) );
        }

        $quota = $this->get_quota_status( false, false );
        $copy  = get_option( self::DASHBOARD_OPTION, array() );
        $data  = is_array( $copy ) && isset( $copy['data'], $copy['for'] ) && is_array( $copy['data'] ) && $this->backend_copy_key() === $copy['for']
            ? $copy['data']
            : array();

        return $this->apply_quota_usage_to_dashboard( $data, $quota );
    }

    /** Identifies what get_dashboard_data() would render right now. */
    public function dashboard_hash() {
        return md5( (string) wp_json_encode( $this->get_dashboard_data() ) );
    }

    private function quota_hash( $quota ) {
        return md5( (string) wp_json_encode( is_array( $quota ) && empty( $quota['error'] ) ? $quota : null ) );
    }

    /**
     * Fetch the dashboard from the backend and keep a copy. Runs from the
     * smva_backend_sync AJAX call, after the page is on screen. A copy less
     * than two minutes old is reused. Returns the new hash, or null when the
     * backend could not be reached.
     */
    private function refresh_dashboard_data( $force = false ) {
        $creds = $this->get_api_credentials();
        if ( empty( $creds['license_key'] ) || empty( $creds['internal_token'] ) ) {
            return null;
        }

        $copy  = get_option( self::DASHBOARD_OPTION, array() );
        $fresh = is_array( $copy ) && isset( $copy['time'], $copy['for'] ) && $this->backend_copy_key() === $copy['for'] && ( time() - (int) $copy['time'] ) < 2 * MINUTE_IN_SECONDS;
        $quota = $this->get_quota_status( $force );

        if ( ! $fresh || $force ) {
            if ( ! $force && $this->backend_backing_off() ) {
                return null;
            }
            $response = $this->api_post_json( '/plugin/license/dashboard', $creds, 10 );
            $data     = is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response )
                ? null
                : json_decode( wp_remote_retrieve_body( $response ), true );
            if ( ! is_array( $data ) || empty( $data ) ) {
                $this->note_backend_failure();
                return null;
            }
            $this->note_backend_success();
            update_option(
                self::DASHBOARD_OPTION,
                array(
                    'for'  => $this->backend_copy_key(),
                    'data' => $data,
                    'time' => time(),
                ),
                false
            );
        }
        unset( $quota );
        return $this->dashboard_hash();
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
}
