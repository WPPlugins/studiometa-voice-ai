<?php
/**
 * Staff Requests tab: the settings for passing visitors' requests to the
 * team, and the requests themselves.
 *
 * Everything shown here that a visitor typed is escaped on output; nothing
 * here is trusted because it came through the agent.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$smva_rq_enabled  = SMVA_Staff_Requests::is_enabled();
$smva_rq_promise  = (string) get_option( SMVA_Staff_Requests::OPTION_PROMISE, '' );
$smva_rq_deadline = SMVA_Staff_Requests::deadline_hours();
$smva_rq_notify   = (string) get_option( SMVA_Staff_Requests::OPTION_NOTIFY, '' );
$smva_rq_public   = (string) get_option( SMVA_Staff_Requests::OPTION_PUBLIC, '' );
$smva_rq_can_mail = SMVA_Staff_Requests::can_reply_by_email();
$smva_rq_no_mail  = SMVA_Staff_Requests::reply_blocked_reason();
$smva_rq_forced   = SMVA_Staff_Requests::forced_sender();
// Only worth a warning once a public address is set; before that, replying
// by email is simply not on offer.
$smva_rq_warn     = '' !== SMVA_Staff_Requests::public_address() && '' !== $smva_rq_no_mail;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter and page number
$smva_rq_state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : 'open';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$smva_rq_page  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$smva_rq_list  = SMVA_Staff_Requests::query( 'all' === $smva_rq_state ? '' : $smva_rq_state, $smva_rq_page );

$smva_rq_states = array(
	'open'     => __( 'Waiting', 'studiometa-voice-ai' ),
	'claimed'  => __( 'Taken', 'studiometa-voice-ai' ),
	'resolved' => __( 'Closed', 'studiometa-voice-ai' ),
	'all'      => __( 'All', 'studiometa-voice-ai' ),
);
$smva_rq_channels = array(
	'phone'     => __( 'Phone call', 'studiometa-voice-ai' ),
	'whatsapp'  => 'WhatsApp',
	'telegram'  => 'Telegram',
	'email'     => __( 'Email from another address', 'studiometa-voice-ai' ),
	'in_person' => __( 'In person', 'studiometa-voice-ai' ),
	'other'     => __( 'Other', 'studiometa-voice-ai' ),
);
$smva_rq_events = array(
	'created'   => __( 'Recorded by the assistant', 'studiometa-voice-ai' ),
	'updated'   => __( 'Visitor added details', 'studiometa-voice-ai' ),
	'continued' => __( 'Visitor moved to', 'studiometa-voice-ai' ),
	'reminded'  => __( 'Deadline passed, reminder sent', 'studiometa-voice-ai' ),
	'claimed'   => __( 'Taken by', 'studiometa-voice-ai' ),
	'note'      => __( 'Note by', 'studiometa-voice-ai' ),
	'resolved'  => __( 'Closed by', 'studiometa-voice-ai' ),
);
$smva_rq_when = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$smva_rq_user = function ( $user_id ) {
	$user = $user_id ? get_userdata( (int) $user_id ) : null;
	return $user ? $user->display_name : '';
};
?>

<form id="smva-requests-settings-form">
<div class="smva-card" style="margin-bottom:16px">
	<div class="smva-card-header">
		<h2 class="smva-card-title smva-tone-amber smva-ico-users"><?php esc_html_e( 'Passing requests to your team', 'studiometa-voice-ai' ); ?></h2>
		<?php if ( $smva_rq_enabled ) : ?>
			<span class="smva-badge smva-badge-success"><?php esc_html_e( 'On', 'studiometa-voice-ai' ); ?></span>
		<?php else : ?>
			<span class="smva-badge smva-badge-inactive"><?php esc_html_e( 'Off', 'studiometa-voice-ai' ); ?></span>
		<?php endif; ?>
	</div>
	<p class="smva-desc"><?php esc_html_e( 'When a visitor asks for something only a person can decide — an exception, a discount you have not given the assistant, special terms — the assistant records it here instead of answering it. It stays open until someone on your team closes it.', 'studiometa-voice-ai' ); ?></p>

	<div class="smva-form-grid">
		<div class="smva-field smva-field-full">
			<label for="smva-rq-promise"><?php esc_html_e( 'What visitors are told to expect', 'studiometa-voice-ai' ); ?></label>
			<textarea id="smva-rq-promise" name="promise" class="smva-textarea" style="min-height:70px" maxlength="500" placeholder="<?php esc_attr_e( 'Someone from our team will email you within one business day.', 'studiometa-voice-ai' ); ?>"><?php echo esc_textarea( $smva_rq_promise ); ?></textarea>
			<p class="smva-hint"><?php esc_html_e( 'The assistant says exactly this, translated into the visitor\'s language, and never promises more. Required before you can turn this on.', 'studiometa-voice-ai' ); ?></p>
		</div>
		<div class="smva-field">
			<label for="smva-rq-deadline"><?php esc_html_e( 'Answer within (hours)', 'studiometa-voice-ai' ); ?></label>
			<input id="smva-rq-deadline" type="number" name="deadline" class="smva-input" min="1" max="168" value="<?php echo esc_attr( $smva_rq_deadline ); ?>">
			<p class="smva-hint"><?php esc_html_e( 'If nobody has taken a request by then, you get a reminder.', 'studiometa-voice-ai' ); ?></p>
		</div>
		<div class="smva-field">
			<label for="smva-rq-notify"><?php esc_html_e( 'Notify', 'studiometa-voice-ai' ); ?> <span><?php esc_html_e( '(private)', 'studiometa-voice-ai' ); ?></span></label>
			<input id="smva-rq-notify" type="email" name="notify_to" class="smva-input" value="<?php echo esc_attr( $smva_rq_notify ); ?>" placeholder="<?php echo esc_attr( SMVA_Staff_Requests::notify_address() ); ?>">
			<p class="smva-hint"><?php esc_html_e( 'New requests and reminders go here. Never shown to visitors. Blank uses your lead notification address.', 'studiometa-voice-ai' ); ?></p>
		</div>
		<div class="smva-field smva-field-full">
			<label for="smva-rq-public"><?php esc_html_e( 'Reply to visitors from', 'studiometa-voice-ai' ); ?> <span><?php esc_html_e( '(public)', 'studiometa-voice-ai' ); ?></span></label>
			<input id="smva-rq-public" type="email" name="public_from" class="smva-input" value="<?php echo esc_attr( $smva_rq_public ); ?>" placeholder="support@example.com">
			<p class="smva-hint"><?php esc_html_e( 'Visitors see this address on your replies. Use one meant for the public, not the address you log in to WordPress with. Leave blank and replying by email is not offered.', 'studiometa-voice-ai' ); ?></p>
			<?php if ( $smva_rq_warn ) : ?>
				<div class="smva-notice smva-notice-warning" style="margin:6px 0 0"><?php echo esc_html( $smva_rq_no_mail ); ?></div>
			<?php elseif ( '' !== $smva_rq_forced ) : ?>
				<p class="smva-hint">
					<?php
					/* translators: %s: email address */
					echo esc_html( sprintf( __( 'Your SMTP plugin will send replies as %s, so visitors will see that as the sender; their answers still come back to the address above.', 'studiometa-voice-ai' ), $smva_rq_forced ) );
					?>
				</p>
			<?php endif; ?>
		</div>
	</div>

	<div style="display:flex;align-items:center;gap:10px;margin-top:14px;flex-wrap:wrap">
		<button type="submit" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save', 'studiometa-voice-ai' ); ?></button>
		<button type="button" id="smva-rq-toggle" class="smva-btn <?php echo $smva_rq_enabled ? 'smva-btn-ghost' : ''; ?>" data-enabled="<?php echo $smva_rq_enabled ? '1' : '0'; ?>">
			<?php echo $smva_rq_enabled ? esc_html__( 'Turn off', 'studiometa-voice-ai' ) : esc_html__( 'Turn on', 'studiometa-voice-ai' ); ?>
		</button>
	</div>
	<div id="smva-rq-settings-msg" class="smva-int-msg"></div>
</div>
</form>

<?php
// Filled in by admin.js from the backend, which owns the bot: rendering it
// here would hold up the whole page on a remote call.
$smva_ho_waits = array(
	30  => __( '30 seconds', 'studiometa-voice-ai' ),
	60  => __( '1 minute', 'studiometa-voice-ai' ),
	120 => __( '2 minutes', 'studiometa-voice-ai' ),
	180 => __( '3 minutes', 'studiometa-voice-ai' ),
	300 => __( '5 minutes', 'studiometa-voice-ai' ),
	600 => __( '10 minutes', 'studiometa-voice-ai' ),
);
?>
<div class="smva-card" id="smva-handoff-card" style="margin-bottom:16px">
	<div class="smva-card-header">
		<h2 class="smva-card-title smva-tone-amber smva-ico-chat"><?php esc_html_e( 'Live chat with your team (Telegram)', 'studiometa-voice-ai' ); ?></h2>
		<span id="smva-ho-badge" class="smva-badge smva-badge-inactive"><?php esc_html_e( 'Checking…', 'studiometa-voice-ai' ); ?></span>
	</div>
	<p class="smva-desc"><?php esc_html_e( 'When a chat visitor asks to talk to a person, your team\'s Telegram group gets their request and the conversation so far. Whoever taps "I\'ll take it" chats with the visitor from Telegram, while the visitor stays on your website. If nobody takes it in time, it is saved below as a request and the visitor is told your team will get back to them.', 'studiometa-voice-ai' ); ?></p>

	<details style="margin:0 0 14px;border:1px solid var(--smva-border);border-radius:8px;padding:10px 14px">
		<summary style="cursor:pointer;font-weight:600"><?php esc_html_e( 'How it works', 'studiometa-voice-ai' ); ?></summary>
		<div style="display:grid;gap:14px;margin-top:10px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr))">
			<div>
				<strong><?php esc_html_e( 'What the visitor sees', 'studiometa-voice-ai' ); ?></strong>
				<ol style="margin:6px 0 0;padding-inline-start:20px;display:grid;gap:4px">
					<li><?php esc_html_e( 'They ask the assistant for a person. It asks what it is about and for an email or phone, in case nobody is free.', 'studiometa-voice-ai' ); ?></li>
					<li><?php esc_html_e( '"Asking the team to join", with a bar showing how long they may wait. They can go back to the assistant at any time.', 'studiometa-voice-ai' ); ?></li>
					<li><?php esc_html_e( '"Sam from the team joined the chat", then your messages, with your first name. They never leave your site and never see Telegram.', 'studiometa-voice-ai' ); ?></li>
					<li><?php esc_html_e( 'If nobody takes it in time: your team is not available right now, the message was passed on, here is the reference. It is saved below.', 'studiometa-voice-ai' ); ?></li>
				</ol>
			</div>
			<div>
				<strong><?php esc_html_e( 'What your team does in Telegram', 'studiometa-voice-ai' ); ?></strong>
				<ol style="margin:6px 0 0;padding-inline-start:20px;display:grid;gap:4px">
					<li><?php esc_html_e( 'A message arrives with the topic, the visitor\'s contact details and the conversation so far.', 'studiometa-voice-ai' ); ?></li>
					<li><?php esc_html_e( 'Whoever taps "I\'ll take it" first has the chat; everyone else sees it is taken.', 'studiometa-voice-ai' ); ?></li>
					<li><?php esc_html_e( 'They simply type in the group. Each message goes to the visitor, and the visitor\'s replies come back into the group.', 'studiometa-voice-ai' ); ?></li>
					<li><?php esc_html_e( 'When done, they send /done or tap "End chat", and the assistant takes over again knowing what was said. /help in the group shows all of this.', 'studiometa-voice-ai' ); ?></li>
				</ol>
			</div>
		</div>
		<p class="smva-hint" style="margin:10px 0 0"><?php esc_html_e( 'Live chat works in text chat. In a voice call, the assistant saves the request below instead.', 'studiometa-voice-ai' ); ?></p>
	</details>

	<div class="smva-field" style="max-width:280px">
		<label for="smva-ho-wait"><?php esc_html_e( 'How long a visitor waits for someone', 'studiometa-voice-ai' ); ?></label>
		<select id="smva-ho-wait" class="smva-select">
			<?php foreach ( $smva_ho_waits as $smva_secs => $smva_label ) : ?>
				<option value="<?php echo esc_attr( $smva_secs ); ?>" <?php selected( $smva_secs, SMVA_Staff_Requests::handoff_wait() ); ?>><?php echo esc_html( $smva_label ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="smva-hint"><?php esc_html_e( 'After this, the request is saved below instead.', 'studiometa-voice-ai' ); ?></p>
	</div>

	<div id="smva-ho-linked" hidden style="margin-top:12px">
		<p style="margin:0 0 10px"><?php esc_html_e( 'Connected to:', 'studiometa-voice-ai' ); ?> <strong id="smva-ho-title"></strong></p>
		<div id="smva-ho-not-admin" class="smva-notice smva-notice-warning" hidden style="margin:0 0 10px">
			<?php esc_html_e( 'Telegram is not showing the bot ordinary messages in this group, so whoever takes a chat has to reply to the bot\'s messages instead of simply typing. To fix it, make the bot an admin of the group (open the group → Edit → Administrators → Add Admin → pick the bot → save; it needs no permissions), or remove the bot from the group and connect the group again.', 'studiometa-voice-ai' ); ?>
		</div>
		<button type="button" id="smva-ho-unlink" class="smva-btn smva-btn-sm smva-btn-ghost"><?php esc_html_e( 'Disconnect this group', 'studiometa-voice-ai' ); ?></button>
	</div>

	<div id="smva-ho-unlinked" hidden style="margin-top:12px">
		<button type="button" id="smva-ho-connect" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Connect a Telegram group', 'studiometa-voice-ai' ); ?></button>
	</div>

	<div id="smva-ho-steps" hidden style="margin-top:12px;background:var(--smva-bg);padding:12px 14px;border-radius:8px">
		<ol style="margin:0;padding-inline-start:20px;display:grid;gap:10px">
			<li>
				<?php esc_html_e( 'Add the StudioMeta bot to your team\'s Telegram group:', 'studiometa-voice-ai' ); ?>
				<a id="smva-ho-add" class="smva-btn smva-btn-sm" href="#" target="_blank" rel="noopener noreferrer" style="margin-inline-start:6px"></a>
				<p class="smva-hint" style="margin:4px 0 0"><?php esc_html_e( 'No group yet? Create one in Telegram with the people who should answer visitors, then add the bot.', 'studiometa-voice-ai' ); ?></p>
			</li>
			<li>
				<?php esc_html_e( 'That usually connects it on its own. If this page has not updated a few seconds later, send this message in the group:', 'studiometa-voice-ai' ); ?>
				<div style="display:flex;gap:8px;align-items:center;margin-top:6px;flex-wrap:wrap">
					<code id="smva-ho-command" dir="ltr" style="padding:6px 10px;font-size:14px;user-select:all"></code>
					<button type="button" id="smva-ho-copy" class="smva-btn smva-btn-sm smva-btn-ghost"><?php esc_html_e( 'Copy', 'studiometa-voice-ai' ); ?></button>
				</div>
				<p class="smva-hint" style="margin:4px 0 0"><?php esc_html_e( 'The code works once and expires in 10 minutes.', 'studiometa-voice-ai' ); ?></p>
			</li>
			<li><?php esc_html_e( 'This page updates by itself once the group is connected.', 'studiometa-voice-ai' ); ?></li>
		</ol>
	</div>

	<div id="smva-ho-msg" class="smva-int-msg"></div>
	<p class="smva-hint" style="margin-top:10px"><?php esc_html_e( 'While someone from your team is chatting, the visitor\'s messages, name and contact details are passed through Telegram. The visitor sees the first name of the person answering. The bot can read the group so whoever takes a chat can simply type; it passes on only that person\'s messages, to that visitor, and keeps nothing else.', 'studiometa-voice-ai' ); ?></p>
</div>

<div class="smva-card">
	<div class="smva-card-header" style="flex-wrap:wrap;gap:10px">
		<h2 class="smva-card-title smva-tone-blue smva-ico-list"><?php esc_html_e( 'Requests', 'studiometa-voice-ai' ); ?></h2>
		<div style="display:flex;gap:6px;flex-wrap:wrap">
			<?php foreach ( $smva_rq_states as $smva_key => $smva_label ) : ?>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'smva', 'tab' => 'requests', 'state' => $smva_key ), admin_url( 'admin.php' ) ) ); ?>" class="smva-btn smva-btn-sm <?php echo $smva_key === $smva_rq_state ? 'smva-btn-primary' : 'smva-btn-ghost'; ?>">
					<?php
					echo esc_html( $smva_label );
					if ( 'open' === $smva_key ) {
						echo ' (' . (int) SMVA_Staff_Requests::open_count() . ')';
					}
					?>
				</a>
			<?php endforeach; ?>
		</div>
	</div>

	<?php if ( ! $smva_rq_list['posts'] ) : ?>
		<p class="smva-desc" style="text-align:center;padding:24px 0"><?php esc_html_e( 'Nothing here.', 'studiometa-voice-ai' ); ?></p>
	<?php endif; ?>

	<?php
	foreach ( $smva_rq_list['posts'] as $smva_post ) :
		$smva_id      = $smva_post->ID;
		$smva_ref     = SMVA_Staff_Requests::reference( $smva_id );
		$smva_state   = (string) get_post_meta( $smva_id, '_smva_state', true );
		$smva_email   = (string) get_post_meta( $smva_id, '_smva_email', true );
		$smva_phone   = (string) get_post_meta( $smva_id, '_smva_phone', true );
		$smva_name    = (string) get_post_meta( $smva_id, '_smva_name', true );
		$smva_due     = (int) get_post_meta( $smva_id, '_smva_due', true );
		$smva_session = (string) get_post_meta( $smva_id, '_smva_session_id', true );
		$smva_moved   = (string) get_post_meta( $smva_id, '_smva_continued_on', true );
		$smva_owner   = $smva_rq_user( get_post_meta( $smva_id, '_smva_owner', true ) );
		$smva_history = get_post_meta( $smva_id, '_smva_history', true );
		$smva_overdue = SMVA_Staff_Requests::STATE_RESOLVED !== $smva_state && $smva_due && $smva_due < time();
		$smva_badge   = array(
			'open'     => 'smva-badge-trial',
			'claimed'  => 'smva-badge-inactive',
			'resolved' => 'smva-badge-success',
		);
		?>
		<details id="<?php echo esc_attr( $smva_ref ); ?>" class="smva-rq-item" style="border-top:1px solid var(--smva-border);padding:12px 0">
			<summary style="cursor:pointer;display:flex;gap:12px;align-items:center;flex-wrap:wrap;list-style:none">
				<strong style="min-width:56px"><?php echo esc_html( $smva_ref ); ?></strong>
				<span class="smva-badge <?php echo esc_attr( $smva_badge[ $smva_state ] ?? 'smva-badge-inactive' ); ?>"><?php echo esc_html( $smva_rq_states[ $smva_state ] ?? $smva_state ); ?></span>
				<?php if ( $smva_overdue ) : ?>
					<span class="smva-badge smva-badge-error"><?php esc_html_e( 'Past deadline', 'studiometa-voice-ai' ); ?></span>
				<?php endif; ?>
				<span style="flex:1;min-width:200px;color:var(--smva-text)"><?php echo esc_html( wp_trim_words( $smva_post->post_content, 18 ) ); ?></span>
				<span class="smva-hint-inline"><?php echo esc_html( '' !== $smva_name ? $smva_name : ( '' !== $smva_email ? $smva_email : $smva_phone ) ); ?></span>
				<span class="smva-hint-inline"><?php echo esc_html( get_the_date( $smva_rq_when, $smva_post ) ); ?></span>
			</summary>

			<div style="padding:12px 0 4px;display:grid;gap:14px">
				<div style="white-space:pre-wrap;background:var(--smva-bg);padding:12px;border-radius:8px"><?php echo esc_html( $smva_post->post_content ); ?></div>

				<div class="smva-hint-inline" style="display:flex;gap:18px;flex-wrap:wrap">
					<?php if ( '' !== $smva_name ) : ?><span><?php esc_html_e( 'Name:', 'studiometa-voice-ai' ); ?> <?php echo esc_html( $smva_name ); ?></span><?php endif; ?>
					<?php if ( '' !== $smva_email ) : ?><span><?php esc_html_e( 'Email:', 'studiometa-voice-ai' ); ?> <a href="<?php echo esc_url( 'mailto:' . $smva_email ); ?>"><?php echo esc_html( $smva_email ); ?></a></span><?php endif; ?>
					<?php if ( '' !== $smva_phone ) : ?><span><?php esc_html_e( 'Phone:', 'studiometa-voice-ai' ); ?> <a href="<?php echo esc_url( 'tel:' . $smva_phone ); ?>" dir="ltr"><?php echo esc_html( $smva_phone ); ?></a></span><?php endif; ?>
					<?php if ( $smva_due ) : ?><span><?php esc_html_e( 'Deadline:', 'studiometa-voice-ai' ); ?> <?php echo esc_html( wp_date( $smva_rq_when, $smva_due ) ); ?></span><?php endif; ?>
					<?php if ( '' !== $smva_moved ) : ?><span><?php esc_html_e( 'Visitor moved to:', 'studiometa-voice-ai' ); ?> <?php echo esc_html( $smva_rq_channels[ $smva_moved ] ?? $smva_moved ); ?></span><?php endif; ?>
					<?php if ( '' !== $smva_owner ) : ?><span><?php esc_html_e( 'Taken by:', 'studiometa-voice-ai' ); ?> <?php echo esc_html( $smva_owner ); ?></span><?php endif; ?>
				</div>

				<?php if ( is_array( $smva_history ) && $smva_history ) : ?>
					<ul style="margin:0;padding-inline-start:18px;font-size:12px;color:var(--smva-text-2)">
						<?php foreach ( $smva_history as $smva_h ) : ?>
							<li>
								<?php
								echo esc_html( wp_date( $smva_rq_when, (int) $smva_h['time'] ) . ' — ' . ( $smva_rq_events[ $smva_h['event'] ] ?? $smva_h['event'] ) );
								if ( in_array( $smva_h['event'], array( 'claimed', 'note', 'resolved' ), true ) ) {
									echo ' ' . esc_html( $smva_rq_user( $smva_h['user'] ) );
								}
								if ( 'continued' === $smva_h['event'] ) {
									echo ' ' . esc_html( $smva_h['note'] );
								}
								if ( 'resolved' === $smva_h['event'] && ! empty( $smva_h['via'] ) ) {
									echo ' (' . esc_html( 'reply_email' === $smva_h['via'] ? __( 'replied by email', 'studiometa-voice-ai' ) : ( $smva_rq_channels[ $smva_h['via'] ] ?? $smva_h['via'] ) ) . ')';
								}
								if ( in_array( $smva_h['event'], array( 'note', 'resolved' ), true ) && '' !== (string) $smva_h['note'] ) {
									echo '<div style="white-space:pre-wrap;color:var(--smva-text);margin:2px 0 6px">' . esc_html( $smva_h['note'] ) . '</div>';
								}
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( '' !== $smva_session ) : ?>
					<div>
						<button type="button" class="smva-btn smva-btn-sm smva-btn-ghost smva-rq-transcript" data-session="<?php echo esc_attr( $smva_session ); ?>"><?php esc_html_e( 'Show the conversation', 'studiometa-voice-ai' ); ?></button>
						<div class="smva-rq-transcript-body" style="margin-top:8px"></div>
					</div>
				<?php endif; ?>

				<?php if ( SMVA_Staff_Requests::STATE_RESOLVED === $smva_state ) : ?>
					<div class="smva-rq-closed" data-id="<?php echo esc_attr( $smva_id ); ?>">
						<button type="button" class="smva-btn smva-btn-sm smva-btn-ghost smva-rq-delete"><?php esc_html_e( 'Delete this request', 'studiometa-voice-ai' ); ?></button>
						<div class="smva-int-msg smva-rq-msg"></div>
					</div>
				<?php endif; ?>

				<?php if ( SMVA_Staff_Requests::STATE_RESOLVED !== $smva_state ) : ?>
					<div class="smva-rq-actions" data-id="<?php echo esc_attr( $smva_id ); ?>" data-ref="<?php echo esc_attr( $smva_ref ); ?>" style="display:grid;gap:10px">
						<?php if ( SMVA_Staff_Requests::STATE_OPEN === $smva_state ) : ?>
							<div><button type="button" class="smva-btn smva-btn-sm smva-rq-claim"><?php esc_html_e( 'I\'ll take this', 'studiometa-voice-ai' ); ?></button></div>
						<?php endif; ?>

						<div style="display:flex;gap:8px;align-items:flex-start">
							<textarea class="smva-textarea smva-rq-note-text" style="min-height:44px;flex:1" maxlength="1000" placeholder="<?php esc_attr_e( 'Internal note — the visitor never sees it', 'studiometa-voice-ai' ); ?>"></textarea>
							<button type="button" class="smva-btn smva-btn-sm smva-btn-ghost smva-rq-note"><?php esc_html_e( 'Add note', 'studiometa-voice-ai' ); ?></button>
						</div>

						<fieldset style="border:1px solid var(--smva-border);border-radius:8px;padding:10px 12px;display:grid;gap:8px">
							<legend style="font-size:12px;font-weight:600;padding:0 4px"><?php esc_html_e( 'Close this request', 'studiometa-voice-ai' ); ?></legend>
							<?php $smva_mail_ok = $smva_rq_can_mail && '' !== $smva_email; ?>
							<label style="font-size:13px">
								<input type="radio" name="smva-rq-mode-<?php echo esc_attr( $smva_id ); ?>" value="email" <?php disabled( ! $smva_mail_ok ); ?> <?php checked( $smva_mail_ok ); ?>>
								<?php esc_html_e( 'Reply by email', 'studiometa-voice-ai' ); ?>
								<?php if ( $smva_rq_warn ) : ?>
									<span class="smva-hint-inline">— <?php esc_html_e( 'turned off, see the warning in the settings above', 'studiometa-voice-ai' ); ?></span>
								<?php elseif ( ! $smva_rq_can_mail ) : ?>
									<span class="smva-hint-inline">— <?php esc_html_e( 'add a public reply address above first', 'studiometa-voice-ai' ); ?></span>
								<?php elseif ( '' === $smva_email ) : ?>
									<span class="smva-hint-inline">— <?php esc_html_e( 'this visitor left no email address', 'studiometa-voice-ai' ); ?></span>
								<?php endif; ?>
							</label>
							<label style="font-size:13px;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
								<input type="radio" name="smva-rq-mode-<?php echo esc_attr( $smva_id ); ?>" value="other" <?php checked( ! $smva_mail_ok ); ?>>
								<?php esc_html_e( 'I reached them another way:', 'studiometa-voice-ai' ); ?>
								<select class="smva-select smva-rq-channel" style="width:auto">
									<?php foreach ( $smva_rq_channels as $smva_ch => $smva_ch_label ) : ?>
										<option value="<?php echo esc_attr( $smva_ch ); ?>" <?php selected( $smva_ch, '' !== $smva_moved ? $smva_moved : 'phone' ); ?>><?php echo esc_html( $smva_ch_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<textarea class="smva-textarea smva-rq-resolve-text" style="min-height:80px" maxlength="5000" placeholder="<?php esc_attr_e( 'The reply to send, or what you told them — this is kept on the request either way', 'studiometa-voice-ai' ); ?>"></textarea>
							<div><button type="button" class="smva-btn smva-btn-sm smva-btn-primary smva-rq-resolve"><?php esc_html_e( 'Close request', 'studiometa-voice-ai' ); ?></button></div>
						</fieldset>
						<div class="smva-int-msg smva-rq-msg"></div>
					</div>
				<?php endif; ?>
			</div>
		</details>
	<?php endforeach; ?>

	<?php
	$smva_rq_pages = (int) ceil( $smva_rq_list['total'] / 25 );
	if ( $smva_rq_pages > 1 ) :
		?>
		<div style="display:flex;gap:6px;justify-content:flex-end;margin-top:12px">
			<?php for ( $smva_p = 1; $smva_p <= $smva_rq_pages; $smva_p++ ) : ?>
				<a class="smva-btn smva-btn-sm <?php echo $smva_p === $smva_rq_page ? 'smva-btn-primary' : 'smva-btn-ghost'; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'smva', 'tab' => 'requests', 'state' => $smva_rq_state, 'paged' => $smva_p ), admin_url( 'admin.php' ) ) ); ?>"><?php echo (int) $smva_p; ?></a>
			<?php endfor; ?>
		</div>
	<?php endif; ?>
</div>
