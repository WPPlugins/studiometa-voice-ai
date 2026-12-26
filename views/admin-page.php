
<?php
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="smva-admin-wrap">


    <!-- SIDEBAR -->
    <aside class="smva-sidebar">
        <div class="smva-sidebar-brand">
            <div class="smva-sidebar-brand-inner">
                <img class="smva-sb-logo" src="<?php echo esc_url( SMVA_URL . 'assets/logo.png' ); ?>" alt="" width="38" height="38">
                <div>
                    <div class="smva-sb-name">StudioMeta AI</div>
                    <div class="smva-sb-sub"><?php esc_html_e( 'Voice & Chat', 'studiometa-voice-ai' ); ?></div>
                </div>
            </div>
        </div>

        <nav class="smva-sidenav">
            <div class="smva-sidenav-group">
                <div class="smva-sidenav-label"><?php esc_html_e( 'Account', 'studiometa-voice-ai' ); ?></div>
                <a href="?page=smva&tab=license" class="<?php echo $active_tab==='license' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round"><circle cx="8" cy="15" r="4"/><path d="M10.8 12.2 20 3M17 6l2.5 2.5M14.5 8.5 17 11"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'License', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=dashboard" class="<?php echo $active_tab==='dashboard' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Dashboard', 'studiometa-voice-ai' ); ?></span>
                </a>
            </div>
            <div class="smva-sidenav-group">
                <div class="smva-sidenav-label"><?php esc_html_e( 'Configuration', 'studiometa-voice-ai' ); ?></div>
                <a href="?page=smva&tab=general" class="<?php echo $active_tab==='general' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-1.8-.3 1.6 1.6 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1A1.6 1.6 0 0 0 9 19.4a1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0 .3-1.8 1.6 1.6 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1A1.6 1.6 0 0 0 4.6 9a1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H9a1.6 1.6 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 1 1.5 1.6 1.6 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V9a1.6 1.6 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1z"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'General', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=agent" class="<?php echo $active_tab==='agent' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round"><rect x="4" y="8" width="16" height="12" rx="3"/><path d="M12 8V4M9 14h.01M15 14h.01M9.5 17.5h5"/><circle cx="12" cy="3" r="1.4"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'My Agent', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=widget" class="<?php echo $active_tab==='widget' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round"><path d="M12 3a9 9 0 1 0 0 18c.9 0 1.6-.7 1.6-1.6 0-.4-.2-.8-.5-1.1-.3-.3-.4-.6-.4-1 0-.9.7-1.6 1.6-1.6H16a5 5 0 0 0 5-5c0-4-4-7.7-9-7.7Z"/><circle cx="7.5" cy="11" r="1"/><circle cx="12" cy="7.5" r="1"/><circle cx="16.5" cy="11" r="1"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Widget', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=automation" class="<?php echo $active_tab==='automation' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linejoin="round"><path d="M13 2 4.5 13.5H11l-1 8.5 8.5-11.5H12l1-8.5Z"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Automation', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=appointments" class="<?php echo $active_tab==='appointments' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="m9.5 15.5 1.8 1.8 3.4-3.6"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Appointments', 'studiometa-voice-ai' ); ?></span>
                </a>
            </div>
            <div class="smva-sidenav-group">
                <div class="smva-sidenav-label"><?php esc_html_e( 'History', 'studiometa-voice-ai' ); ?></div>
                <a href="?page=smva&tab=history" class="<?php echo $active_tab==='history' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round"><path d="M20 15a3 3 0 0 1-3 3H8l-4 3V6a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3Z"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Chat History', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=voice_summary" class="<?php echo $active_tab==='voice_summary' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round"><rect x="9" y="2.5" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Voice Summary', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=leads" class="<?php echo $active_tab==='leads' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.4"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Leads', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=requests" class="<?php echo $active_tab==='requests' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13h4l2 3h4l2-3h4"/><path d="M5.5 5h13L21 13v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5Z"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Staff Requests', 'studiometa-voice-ai' ); ?></span>
                    <?php $smva_open_requests = SMVA_Staff_Requests::open_count(); ?>
                    <?php if ( $smva_open_requests > 0 ) : ?>
                        <span class="smva-nav-count" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: number of requests nobody has taken yet */ _n( '%d request waiting', '%d requests waiting', $smva_open_requests, 'studiometa-voice-ai' ), $smva_open_requests ) ); ?>"><?php echo (int) $smva_open_requests; ?></span>
                    <?php endif; ?>
                </a>
            </div>
            <div class="smva-sidenav-group">
                <div class="smva-sidenav-label"><?php esc_html_e( 'System', 'studiometa-voice-ai' ); ?></div>
                <a href="?page=smva&tab=health" class="<?php echo $active_tab==='health' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12h4l2.5-6 4 13L15 12h7"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Health Check', 'studiometa-voice-ai' ); ?></span>
                </a>
                <a href="?page=smva&tab=integrations" class="<?php echo $active_tab==='integrations' ? 'active' : ''; ?>">
                    <span class="smva-nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false" stroke-linecap="round"><path d="M10 13a4.5 4.5 0 0 0 6.6.4l2.6-2.6a4.6 4.6 0 0 0-6.5-6.5l-1.5 1.5"/><path d="M14 11a4.5 4.5 0 0 0-6.6-.4l-2.6 2.6a4.6 4.6 0 0 0 6.5 6.5l1.5-1.5"/></svg></span>
                    <span class="smva-nav-label"><?php esc_html_e( 'Integrations', 'studiometa-voice-ai' ); ?></span>
                </a>
            </div>
        </nav>

        <div class="smva-sb-footer">
            <?php
            // This read used to be get_option('smva_plan_type', get_option('smva_license_plan','trial')),
            // and neither of those options is ever written — only smva_plan is.
            // So the sidebar said "Trial Plan" for every customer, paid or not.
            $sb_plan  = get_option( 'smva_plan', '' );
            $sb_label = $sb_plan
                /* translators: %s: plan name, e.g. "Pro" */
                ? sprintf( __( '%s Plan', 'studiometa-voice-ai' ), ucwords( str_replace( '_', ' ', $sb_plan ) ) )
                : __( 'Not activated', 'studiometa-voice-ai' );
            $sb_key   = get_option('smva_license_key','');
            ?>
            <div class="smva-sb-plan">
                <span class="smva-sb-plan-dot"></span>
                <div class="smva-sb-plan-info">
                    <div class="smva-sb-plan-name"><?php echo esc_html( $sb_label ); ?></div>
                    <div class="smva-sb-plan-sub"><?php echo $sb_key ? esc_html( substr($sb_key,0,16) ).'…' : esc_html__( 'Not activated', 'studiometa-voice-ai' ); ?></div>
                </div>
            </div>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <div class="smva-main">
    <?php
        $smva_tab_titles = array(
            'license'       => array( __( 'License Setup', 'studiometa-voice-ai' ), __( 'Activate or manage your StudioMeta subscription.', 'studiometa-voice-ai' ) ),
            'dashboard'     => array( __( 'Command Center', 'studiometa-voice-ai' ), __( 'Monitor usage, setup progress, system status, and recent activity.', 'studiometa-voice-ai' ) ),
            'general'       => array( __( 'General Settings', 'studiometa-voice-ai' ), __( 'Choose the agent language, voice profile, timezone, and greeting.', 'studiometa-voice-ai' ) ),
            'agent'         => array( __( 'Agent Personality', 'studiometa-voice-ai' ), __( 'Tune how your AI agent responds and represents your business.', 'studiometa-voice-ai' ) ),
            'widget'        => array( __( 'Widget Experience', 'studiometa-voice-ai' ), __( 'Customize the floating widget, display behavior, and performance options.', 'studiometa-voice-ai' ) ),
            'automation'    => array( __( 'Automation', 'studiometa-voice-ai' ), __( 'Connect your agent to external tools, define what it can do, and add quick-action buttons to the widget.', 'studiometa-voice-ai' ) ),
            'appointments'  => array( __( 'Appointments', 'studiometa-voice-ai' ), __( 'Set your working hours and let the agent book visitors in.', 'studiometa-voice-ai' ) ),
            'history'       => array( __( 'Chat History', 'studiometa-voice-ai' ), __( 'Review recent conversations and visitor interactions.', 'studiometa-voice-ai' ) ),
            'voice_summary' => array( __( 'Voice Summary', 'studiometa-voice-ai' ), __( 'Review voice sessions and usage details.', 'studiometa-voice-ai' ) ),
            'leads'         => array( __( 'Leads', 'studiometa-voice-ai' ), __( 'See captured visitor leads and contact requests.', 'studiometa-voice-ai' ) ),
            'requests'      => array( __( 'Staff Requests', 'studiometa-voice-ai' ), __( 'Requests the assistant passed to your team because a person has to decide them.', 'studiometa-voice-ai' ) ),
            'health'        => array( __( 'System Health', 'studiometa-voice-ai' ), __( 'Check license, quota API, WebSocket configuration, and plugin logs.', 'studiometa-voice-ai' ) ),
            'integrations'  => array( __( 'Integrations', 'studiometa-voice-ai' ), __( 'Connect your CRM and external tools.', 'studiometa-voice-ai' ) ),
        );
        $smva_current_header = $smva_tab_titles[ $active_tab ] ?? array( __( 'StudioMeta Voice AI', 'studiometa-voice-ai' ), __( 'Manage your voice and chat AI widget.', 'studiometa-voice-ai' ) );
        $smva_voice_on = get_option( 'smva_voice_enabled', '1' ) === '1';
        $smva_chat_on  = get_option( 'smva_chat_enabled', '1' ) === '1';
    ?>
    <div class="smva-main-header-pro">
        <div>
            <div class="smva-main-kicker">StudioMeta Voice AI</div>
            <h1 class="smva-main-title-pro"><?php echo esc_html( $smva_current_header[0] ); ?></h1>
            <div class="smva-main-sub-pro"><?php echo esc_html( $smva_current_header[1] ); ?></div>
        </div>
        <div class="smva-main-actions">
            <span class="smva-status-pill"><span class="smva-status-dot <?php echo $is_active ? '' : 'off'; ?>"></span><?php echo $is_active ? esc_html__( 'License active', 'studiometa-voice-ai' ) : esc_html__( 'License inactive', 'studiometa-voice-ai' ); ?></span>
            <span class="smva-status-pill"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true" focusable="false" stroke-linecap="round"><rect x="9" y="2.5" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg> <span class="smva-status-dot <?php echo $smva_voice_on ? '' : 'off'; ?>"></span><?php echo $smva_voice_on ? esc_html__( 'Voice on', 'studiometa-voice-ai' ) : esc_html__( 'Voice off', 'studiometa-voice-ai' ); ?></span>
            <span class="smva-status-pill"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true" focusable="false" stroke-linecap="round"><path d="M20 15a3 3 0 0 1-3 3H8l-4 3V6a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3Z"/></svg> <span class="smva-status-dot <?php echo $smva_chat_on ? '' : 'off'; ?>"></span><?php echo $smva_chat_on ? esc_html__( 'Chat on', 'studiometa-voice-ai' ) : esc_html__( 'Chat off', 'studiometa-voice-ai' ); ?></span>
        </div>
    </div>
    <div class="smva-header-rule"></div>
    <div class="smva-tab-content">

    <?php // ── LICENSE TAB ─────────────────────────────────────────────── ?>
    <?php if ( ! $is_active || $active_tab === 'license' ) :
        $quota = $is_active ? $this->get_quota_status( false, false ) : null;
        $has_quota = is_array( $quota ) && empty( $quota['error'] );
        if ( $is_active ) {
            $this->render_backend_sync( 'quota', md5( (string) wp_json_encode( $has_quota ? $quota : null ) ), $has_quota );
        }
    ?>

    <?php if ( $is_trial && $has_quota ) : ?>
    <div class="smva-card smva-trial-card">
        <div class="smva-card-header">
            <h2 class="smva-card-title smva-tone-blue smva-ico-gem"><?php esc_html_e( 'Free Trial Active', 'studiometa-voice-ai' ); ?></h2>
            <span class="smva-badge smva-badge-trial"><?php esc_html_e( 'TRIAL', 'studiometa-voice-ai' ); ?></span>
        </div>
        <p class="smva-desc">
            <?php
            printf(
                /* translators: %s: link to the Dashboard tab */
                esc_html__( 'Upgrade to a paid plan to unlock full voice & chat. Usage details are in the %s.', 'studiometa-voice-ai' ),
                '<a href="?page=smva&tab=dashboard">' . esc_html__( 'Dashboard', 'studiometa-voice-ai' ) . '</a>'
            );
            ?>
        </p>
        <div class="smva-card-footer">
            <button id="smva-upgrade-btn" class="smva-btn smva-btn-primary" type="button"><?php esc_html_e( 'Upgrade Plan', 'studiometa-voice-ai' ); ?></button>
        </div>
    </div>
    <?php endif; ?>





    <div class="smva-card">
        <div class="smva-card-header"><h2 class="smva-card-title smva-tone-blue smva-ico-key"><?php esc_html_e( 'License', 'studiometa-voice-ai' ); ?></h2></div>

        <?php if ( ! $is_active && ! empty( get_option( 'smva_license_key' ) ) && get_option( 'smva_uninstalled_at' ) ) : ?>
            <div class="smva-notice" style="margin-bottom:16px">
                <strong><?php esc_html_e( 'Welcome back.', 'studiometa-voice-ai' ); ?></strong>
                <?php esc_html_e( 'Your licence key was kept when the plugin was deleted. Reactivate it on this site to bring back your agent and its settings. If the licence is now used on another site, this moves it back here.', 'studiometa-voice-ai' ); ?>
                <div style="margin-top:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                    <button type="button" id="smva-reactivate-here-btn" class="smva-btn smva-btn-primary smva-btn-sm"><?php esc_html_e( 'Reactivate on this site', 'studiometa-voice-ai' ); ?></button>
                    <span id="smva-reactivate-msg" style="font-size:13px;color:#6b7280"></span>
                </div>
            </div>
        <?php elseif ( ! $is_active && ! empty( get_option('smva_license_key') ) ) : ?>
            <div class="smva-notice smva-notice-error" style="margin-bottom:16px">
                <i class="smva-ico smva-ico-alert" aria-hidden="true"></i> <?php esc_html_e( 'Your subscription has been cancelled or expired.', 'studiometa-voice-ai' ); ?>
                <strong><a href="?page=smva&tab=license" id="smva-upgrade-btn" style="color:inherit"><?php esc_html_e( 'Renew your plan', 'studiometa-voice-ai' ); ?></a></strong> <?php esc_html_e( 'to restore access.', 'studiometa-voice-ai' ); ?>
            </div>
        <?php endif; ?>

        <?php if ( $is_active ) : ?>
            <div class="smva-status-row" style="flex-wrap:wrap;gap:8px">
                <?php if ( $is_trial ) : ?>
                    <span class="smva-badge smva-badge-trial"><?php esc_html_e( 'TRIAL', 'studiometa-voice-ai' ); ?></span>
                <?php else : ?>
                    <span class="smva-badge smva-badge-success">✓ <?php esc_html_e( 'Active', 'studiometa-voice-ai' ); ?></span>
                <?php endif; ?>
                <code style="font-size:13px;color:#374151;background:#f1f5f9;padding:4px 10px;border-radius:6px;letter-spacing:.03em"><?php echo esc_html( get_option( 'smva_license_key', '' ) ); ?></code>
                <?php if ( ! $is_trial ) : ?>
                    <div style="margin-left:auto;display:flex;gap:8px">
                        <button id="smva-manage-subscription-btn" class="smva-btn smva-btn-sm smva-btn-ico smva-ico-gear" type="button"><?php esc_html_e( 'Manage Subscription', 'studiometa-voice-ai' ); ?></button>
                        <button id="smva-deactivate-btn" class="smva-btn smva-btn-danger smva-btn-sm" type="button"><?php esc_html_e( 'Deactivate', 'studiometa-voice-ai' ); ?></button>
                    </div>
                <?php endif; ?>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-top:16px">
                <div style="background:#f8fafc;border-radius:8px;padding:12px 14px">
                    <div style="font-size:11px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px"><?php esc_html_e( 'Plan', 'studiometa-voice-ai' ); ?></div>
                    <?php
                    // Fall back to the locally stored plan, but never invent one —
                    // telling a trial user they are on "Basic" is worse than "—".
                    $smva_plan_name = $quota['plan'] ?? get_option( 'smva_plan', '' );
                    ?>
                    <div style="font-size:14px;font-weight:600;color:#0f172a"><?php echo $smva_plan_name ? esc_html( ucwords( str_replace( '_', ' ', $smva_plan_name ) ) ) : '—'; ?></div>
                </div>
                <div style="background:#f8fafc;border-radius:8px;padding:12px 14px">
                    <div style="font-size:11px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px"><?php esc_html_e( 'AI Engine', 'studiometa-voice-ai' ); ?></div>
                    <?php
                    $smva_engine_name = $quota['engine_label'] ?? get_option( 'smva_engine_label', '' );
                    ?>
                    <div style="font-size:13px;font-weight:600;color:#0f172a"><?php echo $smva_engine_name ? esc_html( $smva_engine_name ) : esc_html__( 'StudioMeta AI Engine', 'studiometa-voice-ai' ); ?></div>
                </div>
                <div style="background:#f8fafc;border-radius:8px;padding:12px 14px">
                    <div style="font-size:11px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px"><?php esc_html_e( 'Active Site', 'studiometa-voice-ai' ); ?></div>
                    <div style="font-size:12px;font-weight:500;color:#475569;word-break:break-all"><?php echo esc_html( get_site_url() ); ?></div>
                </div>
            </div>
            <p style="font-size:12px;color:#94a3b8;margin-top:12px"><?php esc_html_e( 'Each license is single-site. Activating elsewhere will deactivate the widget here.', 'studiometa-voice-ai' ); ?></p>

            <?php if ( $is_trial ) : ?>
                <div style="border-top:1px solid #f3f4f6;margin-top:16px;padding-top:16px">
                    <p class="smva-desc" style="margin-bottom:10px"><strong><?php esc_html_e( 'Already purchased?', 'studiometa-voice-ai' ); ?></strong> <?php esc_html_e( 'Paste the license key from your email below to upgrade instantly.', 'studiometa-voice-ai' ); ?></p>
                    <div style="display:flex;gap:8px">
                        <input type="text" id="smva-license-input" class="smva-input" placeholder="VOICEAI-XXXX-XXXX-XXXX" style="flex:1">
                        <button id="smva-activate-btn" class="smva-btn smva-btn-primary" style="flex:none"><?php esc_html_e( 'Upgrade', 'studiometa-voice-ai' ); ?></button>
                    </div>
                    <span id="smva-license-msg" style="display:block;margin-top:8px;font-size:13px"></span>
                </div>
            <?php endif; ?>

        <?php else : ?>

            <?php // No internal token — ask the administrator to explicitly start a trial or paste a license key. ?>
            <?php $last_attempt = (int) get_option( 'smva_trial_last_attempt', 0 ); ?>
            <div class="smva-notice smva-notice-info">
                <strong><?php esc_html_e( 'Start your free trial.', 'studiometa-voice-ai' ); ?></strong>
                <?php esc_html_e( 'To activate the AI widget, StudioMeta will securely send your site URL, admin email, WordPress version, and plugin version to the StudioMeta licensing server.', 'studiometa-voice-ai' ); ?>
                <?php
                if ( $last_attempt ) {
                    printf(
                        /* translators: %s: human-readable time since the last trial-activation attempt, e.g. "3 hours" */
                        esc_html__( ' Last attempt: %s ago.', 'studiometa-voice-ai' ),
                        esc_html( human_time_diff( $last_attempt ) )
                    );
                }
                ?>
            </div>
            <button id="smva-start-trial-btn" class="smva-btn smva-btn-primary" style="margin-bottom:16px"><?php esc_html_e( 'Start Free Trial', 'studiometa-voice-ai' ); ?></button>
            <span id="smva-trial-msg" style="display:block;margin:0 0 14px;font-size:13px"></span>

            <p style="color:#6b7280;font-size:13px;margin-bottom:16px"><?php esc_html_e( 'Already have a license key? Enter it below.', 'studiometa-voice-ai' ); ?></p>
            <div style="display:flex;gap:8px">
                <input type="text" id="smva-license-input" class="smva-input" placeholder="VOICEAI-XXXX-XXXX-XXXX" style="flex:1">
                <button id="smva-activate-btn" class="smva-btn smva-btn-primary" style="flex:none"><?php esc_html_e( 'Activate', 'studiometa-voice-ai' ); ?></button>
            </div>
            <span id="smva-license-msg" style="display:block;margin-top:8px;font-size:13px"></span>

            <div style="margin-top:16px;padding-top:16px;border-top:1px solid #f3f4f6">
                <p style="font-size:13px;color:#6b7280;margin:0 0 8px"><?php esc_html_e( 'Want to compare plans?', 'studiometa-voice-ai' ); ?></p>
                <a href="<?php echo esc_url( SMVA_PRICING_URL ); ?>" target="_blank" rel="noopener" class="smva-btn smva-btn-primary smva-btn-ico smva-ico-gem"><?php esc_html_e( 'View Pricing', 'studiometa-voice-ai' ); ?></a>
            </div>

        <?php endif; ?>
    </div>

    <?php // ── DASHBOARD TAB ───────────────────────────────────────────── ?>
    <?php elseif ( $active_tab === 'dashboard' ) :
        $dash = $this->get_dashboard_data();
        $usage   = $dash['usage']   ?? array();
        $license = $dash['license'] ?? array();
        $sessions= $dash['recent_sessions'] ?? array();
        $daily   = $dash['daily_usage'] ?? array();
        $error   = $dash['error'] ?? '';
        if ( $is_active ) {
            $this->render_backend_sync( 'dashboard', $this->dashboard_hash(), ! empty( $sessions ) || ! empty( $daily ) || ! empty( $license ) );
        }

        $quota = $this->get_quota_status( false, false );
        $has_quota = is_array( $quota ) && empty( $quota['error'] );
        if ( $has_quota ) {
            if ( ! isset( $usage['voice_minutes_used'] ) || intval( $usage['voice_minutes_limit'] ?? 0 ) === 0 ) {
                $usage['voice_minutes_used']  = floatval( $quota['voice_minutes_used'] ?? 0 );
                $usage['voice_minutes_limit'] = intval( $quota['voice_minutes_limit'] ?? 0 );
            }
            if ( ! isset( $usage['chat_messages_used'] ) || intval( $usage['chat_messages_limit'] ?? 0 ) === 0 ) {
                $usage['chat_messages_used']  = intval( $quota['chat_messages_used'] ?? 0 );
                $usage['chat_messages_limit'] = intval( $quota['chat_messages_limit'] ?? 0 );
            }
        }
    ?>
    <?php if ( $error ) : ?>
        <div class="smva-notice smva-notice-error"><?php echo esc_html( $error ); ?></div>
    <?php else : ?>

        <?php
        $voice_enabled = get_option( 'smva_voice_enabled', '1' ) === '1';
        $chat_enabled  = get_option( 'smva_chat_enabled', '1' ) === '1';
        $widget_mode   = get_option( 'smva_display_mode', 'sitewide' );
        // smva_voice_id is what saves and backend syncs write. The old
        // smva_voice_name was never written by anything, so this card always
        // said "Aoede" whatever voice was chosen.
        $agent_voice   = get_option( 'smva_voice_id', '' ) ?: get_option( 'smva_voice_name', get_option( 'smva_voice', 'Aoede' ) );
        $business_type = get_option( 'smva_business_type', '' );
        ?>
        <?php
        // Steps 1-4 are derived from saved settings. Step 5 is done only once a
        // health check has passed (Health Check → Run Check records it, and a
        // failing check clears it), so it still takes one deliberate action.
        $smva_tested     = (int) get_option( 'smva_health_passed', 0 );
        $smva_steps_done = ( $is_active ? 1 : 0 ) + ( $business_type ? 1 : 0 ) + ( $agent_voice ? 1 : 0 ) + ( $widget_mode ? 1 : 0 ) + ( $smva_tested ? 1 : 0 );
        $smva_step_words = array(
            __( 'No', 'studiometa-voice-ai' ),
            __( 'One', 'studiometa-voice-ai' ),
            __( 'Two', 'studiometa-voice-ai' ),
            __( 'Three', 'studiometa-voice-ai' ),
            __( 'Four', 'studiometa-voice-ai' ),
            __( 'Five', 'studiometa-voice-ai' ),
        );
        $smva_steps_word = $smva_step_words[ $smva_steps_done ] ?? (string) $smva_steps_done;
        ?>
        <div class="smva-card" style="margin-bottom:16px">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-blue smva-ico-checkc"><?php esc_html_e( 'Finish setting up', 'studiometa-voice-ai' ); ?></h2><span class="smva-hint-inline">
                <?php
                if ( 5 === $smva_steps_done ) {
                    esc_html_e( 'All five steps done. Your agent is ready for visitors.', 'studiometa-voice-ai' );
                } else {
                    printf(
                        /* translators: %s: number word, e.g. "Two" */
                        esc_html__( '%s of five steps done — run a system test to go live with confidence.', 'studiometa-voice-ai' ),
                        esc_html( $smva_steps_word )
                    );
                }
                ?>
            </span><button type="button" class="smva-btn smva-btn-primary smva-btn-sm" id="smva-ob-open" style="margin-left:auto"><?php echo '1' === get_option( 'smva_onboarding_done' ) ? esc_html__( 'Run guided setup again', 'studiometa-voice-ai' ) : ( get_option( 'smva_onboarding_step' ) ? esc_html__( 'Continue guided setup', 'studiometa-voice-ai' ) : esc_html__( 'Start guided setup', 'studiometa-voice-ai' ) ); ?></button></div>
            <div class="smva-wizard">
                <a class="smva-wizard-step <?php echo $is_active ? 'is-done' : ''; ?>" href="?page=smva&tab=license"><span class="smva-wizard-num"><?php echo $is_active ? '✓' : '1'; ?></span><span><span class="smva-wizard-title"><?php esc_html_e( 'Activate license', 'studiometa-voice-ai' ); ?></span><span class="smva-wizard-copy"><?php echo $is_active ? esc_html__( 'Connected to StudioMeta.', 'studiometa-voice-ai' ) : esc_html__( 'Connect this site to StudioMeta.', 'studiometa-voice-ai' ); ?></span></span></a>
                <?php // Opens the type picker when JS runs; the link is the no-JS fallback. ?>
                <a class="smva-wizard-step <?php echo $business_type ? 'is-done' : ''; ?>" href="?page=smva&tab=general#smva-business-type" data-smva-preset-open="<?php echo esc_attr( $business_type ); ?>"><span class="smva-wizard-num"><?php echo $business_type ? '✓' : '2'; ?></span><span><span class="smva-wizard-title"><?php esc_html_e( 'Choose your business type', 'studiometa-voice-ai' ); ?></span><span class="smva-wizard-copy"><?php
                    if ( $business_type ) {
                        echo esc_html( SMVA_Business_Presets::label( $business_type ) );
                    } else {
                        esc_html_e( 'Sets safety rules and suggests settings for your industry.', 'studiometa-voice-ai' );
                    }
                ?></span></span></a>
                <a class="smva-wizard-step <?php echo $agent_voice ? 'is-done' : ''; ?>" href="?page=smva&tab=agent#smva-voice-card"><span class="smva-wizard-num"><?php echo $agent_voice ? '✓' : '3'; ?></span><span><span class="smva-wizard-title"><?php esc_html_e( 'Choose a voice', 'studiometa-voice-ai' ); ?></span><span class="smva-wizard-copy"><?php
                    if ( $agent_voice ) {
                        /* translators: %s: chosen voice name, e.g. "Aoede" */
                        printf( esc_html__( '%s, balanced tone.', 'studiometa-voice-ai' ), esc_html( $agent_voice ) );
                    } else {
                        esc_html_e( 'Pick gender, tone, and greeting.', 'studiometa-voice-ai' );
                    }
                ?></span></span></a>
                <a class="smva-wizard-step <?php echo $widget_mode ? 'is-done' : ''; ?>" href="?page=smva&tab=widget"><span class="smva-wizard-num"><?php echo $widget_mode ? '✓' : '4'; ?></span><span><span class="smva-wizard-title"><?php esc_html_e( 'Customize widget', 'studiometa-voice-ai' ); ?></span><span class="smva-wizard-copy"><?php esc_html_e( 'Set display mode and styling.', 'studiometa-voice-ai' ); ?></span></span></a>
                <a class="smva-wizard-step <?php echo $smva_tested ? 'is-done' : ''; ?>" href="?page=smva&tab=health"><span class="smva-wizard-num"><?php echo $smva_tested ? '✓' : '5'; ?></span><span><span class="smva-wizard-title"><?php esc_html_e( 'Test the system', 'studiometa-voice-ai' ); ?></span><span class="smva-wizard-copy"><?php
                    if ( $smva_tested ) {
                        /* translators: %s: how long ago, e.g. "2 hours" */
                        printf( esc_html__( 'Check passed %s ago.', 'studiometa-voice-ai' ), esc_html( human_time_diff( $smva_tested ) ) );
                    } else {
                        esc_html_e( 'Run a health check to finish.', 'studiometa-voice-ai' );
                    }
                ?></span></span></a>
            </div>
        </div>

        <div class="smva-status-grid">
            <div class="smva-status-card"><div class="smva-status-card-top"><div class="smva-status-card-label"><?php esc_html_e( 'License', 'studiometa-voice-ai' ); ?></div><span class="<?php echo $is_active ? 'smva-dot-ok' : 'smva-dot-bad'; ?>"></span></div><div class="smva-status-card-value"><?php echo $is_active ? esc_html__( 'Active', 'studiometa-voice-ai' ) : esc_html__( 'Not activated', 'studiometa-voice-ai' ); ?></div><div class="smva-status-card-sub"><?php echo $is_active ? esc_html__( 'Ready to serve visitors.', 'studiometa-voice-ai' ) : esc_html__( 'Activate to unlock chat and voice.', 'studiometa-voice-ai' ); ?></div></div>
            <div class="smva-status-card"><div class="smva-status-card-top"><div class="smva-status-card-label"><?php esc_html_e( 'Voice', 'studiometa-voice-ai' ); ?></div><span class="<?php echo $voice_enabled ? 'smva-dot-ok' : 'smva-dot-warn'; ?>"></span></div><div class="smva-status-card-value"><?php echo $voice_enabled ? esc_html__( 'Enabled', 'studiometa-voice-ai' ) : esc_html__( 'Disabled', 'studiometa-voice-ai' ); ?></div><div class="smva-status-card-sub"><?php
                if ( $agent_voice ) {
                    /* translators: %s: chosen voice name, e.g. "Aoede" */
                    printf( esc_html__( 'Voice profile: %s', 'studiometa-voice-ai' ), esc_html( $agent_voice ) );
                } else {
                    esc_html_e( 'Default voice profile', 'studiometa-voice-ai' );
                }
            ?></div></div>
            <div class="smva-status-card"><div class="smva-status-card-top"><div class="smva-status-card-label"><?php esc_html_e( 'Chat', 'studiometa-voice-ai' ); ?></div><span class="<?php echo $chat_enabled ? 'smva-dot-ok' : 'smva-dot-warn'; ?>"></span></div><div class="smva-status-card-value"><?php echo $chat_enabled ? esc_html__( 'Enabled', 'studiometa-voice-ai' ) : esc_html__( 'Disabled', 'studiometa-voice-ai' ); ?></div><div class="smva-status-card-sub"><?php echo $chat_enabled ? esc_html__( 'Text assistant available', 'studiometa-voice-ai' ) : esc_html__( 'Text assistant is off', 'studiometa-voice-ai' ); ?></div></div>
            <div class="smva-status-card"><div class="smva-status-card-top"><div class="smva-status-card-label"><?php esc_html_e( 'Widget', 'studiometa-voice-ai' ); ?></div><span class="<?php echo $widget_mode ? 'smva-dot-ok' : 'smva-dot-warn'; ?>"></span></div><div class="smva-status-card-value"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $widget_mode ?: 'shortcode' ) ) ); ?></div><div class="smva-status-card-sub"><?php echo $widget_mode === 'sitewide' ? esc_html__( 'Shows on every page', 'studiometa-voice-ai' ) : esc_html__( 'Shown via [smva_widget] shortcode', 'studiometa-voice-ai' ); ?></div></div>
        </div>

        <?php // Filled in by admin.js (smva_results) so a slow backend never holds up the dashboard. ?>
        <div class="smva-card" id="smva-results" style="margin-bottom:16px">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-blue smva-ico-chart"><?php esc_html_e( 'Results', 'studiometa-voice-ai' ); ?></h2><span class="smva-hint-inline"><?php esc_html_e( 'What your agent did in the last 30 days.', 'studiometa-voice-ai' ); ?></span></div>
            <div class="smva-results-grid" id="smva-results-grid"><div class="smva-results-loading"><?php esc_html_e( 'Loading...', 'studiometa-voice-ai' ); ?></div></div>
        </div>

        <?php
        $dv_used  = floatval( $usage['voice_minutes_used']  ?? 0 );
        $dv_limit = intval(   $usage['voice_minutes_limit'] ?? 0 );
        $dc_used  = intval(   $usage['chat_messages_used']  ?? 0 );
        $dc_limit = intval(   $usage['chat_messages_limit'] ?? 0 );
        $dv_pct = ( $dv_limit > 0 ) ? min( 100, ( $dv_used / $dv_limit ) * 100 ) : 0;
        $dc_pct = ( $dc_limit > 0 ) ? min( 100, ( $dc_used / $dc_limit ) * 100 ) : 0;
        // Never invent a plan name — showing "Basic" to a user on an unknown
        // plan is worse than showing nothing (see the same rule on the License tab).
        $plan_label = $quota['plan'] ?? $license['plan_type'] ?? get_option( 'smva_plan', '' );
        $expires_at = ! empty( $quota['expires_at'] ) ? gmdate('M j, Y', strtotime($quota['expires_at'])) : null;
        ?>
        <div class="smva-card" style="margin-bottom:16px">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-blue smva-ico-pulse"><?php esc_html_e( 'Usage This Month', 'studiometa-voice-ai' ); ?></h2>
                <span class="smva-badge <?php echo $is_trial ? 'smva-badge-trial' : 'smva-badge-success'; ?>">
                    <?php echo $is_trial ? esc_html__( 'TRIAL', 'studiometa-voice-ai' ) : esc_html( $plan_label ? ucfirst(str_replace('_',' ',$plan_label)) : '—' ); ?>
                </span>
                <?php if ( $expires_at ) : ?>
                <span class="smva-hint-inline"><?php echo $is_trial ? esc_html__( 'Expires', 'studiometa-voice-ai' ) : esc_html__( 'Renews', 'studiometa-voice-ai' ); ?> <?php echo esc_html( $expires_at ); ?></span>
                <?php endif; ?>
            </div>

            <div class="smva-usage-hero">
                <?php if ( $dv_limit > 0 ) : ?>
                <div class="smva-usage-metric">
                    <div class="smva-usage-top">
                        <span class="smva-usage-name"><?php esc_html_e( 'Voice minutes', 'studiometa-voice-ai' ); ?></span>
                        <span class="smva-usage-of" id="smva-voice-limit"><?php
                            /* translators: %d: minutes limit */
                            printf( esc_html__( 'of %d', 'studiometa-voice-ai' ), (int) $dv_limit );
                        ?></span>
                    </div>
                    <div class="smva-usage-figure">
                        <span class="smva-usage-big" id="smva-voice-num"><?php echo esc_html( number_format( $dv_used, 1 ) ); ?></span>
                        <span class="smva-usage-of"><?php esc_html_e( 'used', 'studiometa-voice-ai' ); ?></span>
                    </div>
                    <div class="smva-usage-track"><div class="smva-usage-fill <?php echo $dv_pct > 90 ? 'danger' : ( $dv_pct > 70 ? 'warn' : '' ); ?>" id="smva-voice-fill" style="width:<?php echo esc_attr( $dv_pct ); ?>%"></div></div>
                </div>
                <?php endif; ?>
                <div class="smva-usage-metric">
                    <div class="smva-usage-top">
                        <span class="smva-usage-name"><?php esc_html_e( 'Chat messages', 'studiometa-voice-ai' ); ?></span>
                        <span class="smva-usage-of" id="smva-chat-limit"><?php
                            /* translators: %s: message limit, e.g. "1,000" */
                            printf( esc_html__( 'of %s', 'studiometa-voice-ai' ), esc_html( number_format( $dc_limit ) ) );
                        ?></span>
                    </div>
                    <div class="smva-usage-figure">
                        <span class="smva-usage-big" id="smva-chat-num"><?php echo esc_html( number_format( $dc_used ) ); ?></span>
                        <span class="smva-usage-of"><?php esc_html_e( 'used', 'studiometa-voice-ai' ); ?></span>
                    </div>
                    <div class="smva-usage-track"><div class="smva-usage-fill <?php echo $dc_pct > 90 ? 'danger' : ( $dc_pct > 70 ? 'warn' : '' ); ?>" id="smva-chat-fill" style="width:<?php echo esc_attr( $dc_pct ); ?>%"></div></div>
                </div>
            </div>

            <?php
            // Only the backend can report the session count, and there is no local
            // source to derive it from. When it is missing, show an em dash rather
            // than 0 — a fabricated 0 reads as real data and can contradict the
            // usage figures directly above it.
            $smva_sessions = isset( $usage['total_sessions'] )
                ? number_format( $usage['total_sessions'] )
                : '—';
            // The subscription status likewise comes from the backend; fall back to
            // what this site knows for certain (whether it holds a valid token).
            $smva_lic_status = ! empty( $license['status'] )
                ? ucfirst( $license['status'] )
                : ( $is_active ? __( 'Active', 'studiometa-voice-ai' ) : __( 'Inactive', 'studiometa-voice-ai' ) );
            ?>
            <div class="smva-usage-mini-row">
                <div class="smva-usage-mini"><span class="smva-usage-mini-v"><?php echo esc_html( $smva_sessions ); ?></span><span class="smva-usage-mini-l"><?php esc_html_e( 'sessions', 'studiometa-voice-ai' ); ?></span></div>
                <div class="smva-usage-mini"><span class="smva-usage-mini-v"><?php echo esc_html( $usage['days_remaining'] ?? '∞' ); ?></span><span class="smva-usage-mini-l"><?php esc_html_e( 'days remaining', 'studiometa-voice-ai' ); ?></span></div>
                <div class="smva-usage-mini"><span class="smva-usage-mini-v"><?php echo esc_html( $smva_lic_status ); ?></span><span class="smva-usage-mini-l"><?php esc_html_e( 'license status', 'studiometa-voice-ai' ); ?></span></div>
            </div>

            <div class="smva-card-footer" style="border-top:1px solid var(--smva-border);padding-top:12px;margin-top:0">
                <?php if ( $is_trial ) : ?>
                <button id="smva-upgrade-btn" class="smva-btn smva-btn-primary" type="button"><?php esc_html_e( 'Upgrade Plan', 'studiometa-voice-ai' ); ?></button>
                <?php endif; ?>
                <button id="smva-refresh-quota" class="smva-btn" type="button"><?php esc_html_e( 'Refresh', 'studiometa-voice-ai' ); ?></button>
                <span class="smva-hint-inline"><?php esc_html_e( 'Refreshes every 5 min.', 'studiometa-voice-ai' ); ?></span>
            </div>
        </div>

        <?php if ( ! empty($sessions) ) : ?>
        <div class="smva-card" style="margin-top:16px">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-blue smva-ico-list"><?php esc_html_e( 'Recent Sessions', 'studiometa-voice-ai' ); ?></h2></div>
            <table class="smva-table">
                <thead><tr><th><?php esc_html_e( 'Date', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Type', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Duration', 'studiometa-voice-ai' ); ?></th></tr></thead>
                <tbody>
                <?php foreach ( array_slice($sessions, 0, 10) as $s ) : ?>
                <tr>
                    <td><?php echo esc_html( gmdate('M d, H:i', strtotime($s['started_at'])) ); ?></td>
                    <td><?php echo esc_html( isset( $s['session_type'] ) ? ucfirst( $s['session_type'] ) : '—' ); ?></td>
                    <td><?php
                        // Never guess the type: assuming "voice" also sends an unknown
                        // duration down the numeric branch, printing a fabricated 0.0 min.
                        $type = $s['session_type'] ?? '';
                        if ( $type === 'chat' ) {
                            echo '—'; // chat sessions have no duration by definition
                        } elseif ( isset( $s['duration_minutes'] ) ) {
                            /* translators: %s: duration in minutes, e.g. "3.5" */
                            printf( esc_html__( '%s min', 'studiometa-voice-ai' ), esc_html( number_format( $s['duration_minutes'], 1 ) ) );
                        } else {
                            echo '—';
                        }
                    ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php elseif ( ! empty( $usage['chat_messages_used'] ) ) : ?>
        <div class="smva-card" style="margin-top:16px">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-blue smva-ico-list"><?php esc_html_e( 'Recent Sessions', 'studiometa-voice-ai' ); ?></h2></div>
            <div style="padding:16px;color:#6b7280"><?php esc_html_e( 'Chat usage was detected, but recent chat sessions were not returned by the backend yet.', 'studiometa-voice-ai' ); ?></div>
        </div>
        <?php endif; ?>

    <?php endif; ?>

    <?php // ── GENERAL TAB ─────────────────────────────────────────────── ?>
    <?php elseif ( $active_tab === 'general' ) :
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $smva_agent_cfg = $this->get_agent_config();
        $agent          = $smva_agent_cfg['agent'];
        if ( $license_key && $internal_token ) {
            if ( $smva_agent_cfg['ok'] ) {
                // Sync language from backend to local option (survives reinstall)
                if ( ! empty( $agent['language'] ) ) {
                    update_option( 'smva_lang', $agent['language'] );
                }
                // The backend is what records and what writes the prompt, so its
                // values win over a local copy that may have missed a save. Only
                // when present: an older backend sends neither key.
                if ( ! empty( $agent['business_type'] ) ) {
                    update_option( 'smva_business_type', sanitize_key( $agent['business_type'] ) );
                }
                if ( array_key_exists( 'record_audio', $agent ) ) {
                    update_option( 'smva_record_audio', $agent['record_audio'] ? '1' : '0' );
                }
            }
        }
    ?>
    <?php $this->render_agent_load_notice( $smva_agent_cfg ); ?>
    <form id="smva-settings-form">

        <div class="smva-card">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-teal smva-ico-sliders"><?php esc_html_e( 'General Settings', 'studiometa-voice-ai' ); ?></h2>
            </div>
            <div class="smva-form-grid">

                <div class="smva-field">
                    <label><?php esc_html_e( 'Language', 'studiometa-voice-ai' ); ?> <span>— <?php esc_html_e( 'widget UI & agent default', 'studiometa-voice-ai' ); ?></span></label>
                    <select name="smva_lang" class="smva-select" id="smva-lang-select">
                        <?php foreach ( array( 'en' => '🇺🇸 English', 'fa' => '🇮🇷 فارسی', 'ar' => '🇸🇦 العربية', 'fr' => '🇫🇷 Français', 'es' => '🇪🇸 Español' ) as $val => $label ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>" <?php selected( get_option('smva_lang','en'), $val ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="smva-hint"><?php esc_html_e( "Agent auto-detects and switches to the user's language mid-conversation.", 'studiometa-voice-ai' ); ?></p>
                </div>

                <div class="smva-field">
                    <label><?php esc_html_e( 'Business Name', 'studiometa-voice-ai' ); ?></label>
                    <input type="text" name="smva_business_name" class="smva-input" value="<?php echo esc_attr( get_option('smva_business_name','') ); ?>" placeholder="<?php echo esc_attr( get_bloginfo('name') ); ?>">
                </div>

                <div class="smva-field">
                    <label><?php esc_html_e( 'Business Phone', 'studiometa-voice-ai' ); ?> <span>— <?php esc_html_e( 'optional', 'studiometa-voice-ai' ); ?></span></label>
                    <input type="tel" name="smva_business_phone" class="smva-input" value="<?php echo esc_attr( get_option('smva_business_phone','') ); ?>" placeholder="+14385551234">
                    <p class="smva-hint"><?php esc_html_e( 'The only number your agent will ever give out. Include the country code. Leave it empty if you have no public phone number — the agent will say so plainly instead of offering one.', 'studiometa-voice-ai' ); ?></p>
                </div>

                <div class="smva-field" id="smva-business-type">
                    <label><?php esc_html_e( 'Business Type', 'studiometa-voice-ai' ); ?></label>
                    <?php $smva_bt = get_option( 'smva_business_type', '' ); ?>
                    <select name="smva_business_type" class="smva-select" id="smva-business-type-select">
                        <?php if ( '' === $smva_bt ) : ?>
                        <option value="" selected><?php esc_html_e( '— Choose —', 'studiometa-voice-ai' ); ?></option>
                        <?php endif; ?>
                        <?php foreach ( SMVA_Business_Presets::all() as $smva_bt_key => $smva_bt_preset ) : ?>
                        <option value="<?php echo esc_attr( $smva_bt_key ); ?>" data-rules="<?php echo esc_attr( $smva_bt_preset['rules'] ); ?>" <?php selected( $smva_bt, $smva_bt_key ); ?>><?php echo esc_html( $smva_bt_preset['label'] ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="smva-hint"><?php esc_html_e( 'Every agent follows safety rules that your own instructions cannot remove: it never gives medical advice, and it tells anyone describing an emergency to call 911.', 'studiometa-voice-ai' ); ?> <span id="smva-business-type-rules"><?php echo esc_html( '' !== $smva_bt && SMVA_Business_Presets::exists( $smva_bt ) ? SMVA_Business_Presets::all()[ $smva_bt ]['rules'] : '' ); ?></span></p>
                    <p class="smva-hint"><button type="button" class="smva-btn smva-btn-ghost smva-btn-sm" data-smva-preset-open-select="1"><?php esc_html_e( 'Suggested settings for this type…', 'studiometa-voice-ai' ); ?></button></p>
                </div>

            </div>
        </div>

        <div class="smva-card">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-teal smva-ico-bot"><?php esc_html_e( 'Agent Identity', 'studiometa-voice-ai' ); ?></h2>
            </div>
            <div class="smva-form-grid">

                <div class="smva-field">
                    <label><?php esc_html_e( 'Agent Name', 'studiometa-voice-ai' ); ?></label>
                    <input type="text" name="agent_name" class="smva-input" placeholder="<?php esc_attr_e( 'AI Assistant', 'studiometa-voice-ai' ); ?>" value="<?php echo esc_attr( $agent['agent_name'] ?? '' ); ?>">
                </div>

                <div class="smva-field smva-field-full">
                    <label><i class="smva-ico smva-ico-wave" aria-hidden="true"></i><?php esc_html_e( 'Voice', 'studiometa-voice-ai' ); ?></label>
                    <p class="smva-hint"><a href="?page=smva&tab=agent#smva-voice-card"><?php esc_html_e( 'Choose the voice and the voice greeting in My Agent', 'studiometa-voice-ai' ); ?></a></p>
                </div>

                <div class="smva-field">
                    <label><i class="smva-ico smva-ico-clock" aria-hidden="true"></i><?php esc_html_e( 'Timezone', 'studiometa-voice-ai' ); ?></label>
                    <select name="agent_timezone" class="smva-select">
                        <?php
                        $tzones = array(
                            'UTC'               => __( 'UTC', 'studiometa-voice-ai' ),
                            'America/Toronto'   => __( 'Eastern — Toronto', 'studiometa-voice-ai' ),
                            'America/Chicago'   => __( 'Central — Chicago', 'studiometa-voice-ai' ),
                            'America/Denver'    => __( 'Mountain — Denver', 'studiometa-voice-ai' ),
                            'America/Vancouver' => __( 'Pacific — Vancouver', 'studiometa-voice-ai' ),
                            'Europe/London'     => __( 'GMT — London', 'studiometa-voice-ai' ),
                            'Europe/Paris'      => __( 'CET — Paris', 'studiometa-voice-ai' ),
                            'Asia/Tehran'       => __( 'IRST — Tehran', 'studiometa-voice-ai' ),
                            'Asia/Dubai'        => __( 'GST — Dubai', 'studiometa-voice-ai' ),
                            'Asia/Tokyo'        => __( 'JST — Tokyo', 'studiometa-voice-ai' ),
                            'Australia/Sydney'  => __( 'AEDT — Sydney', 'studiometa-voice-ai' ),
                        );
                        // The guided setup saves whatever zone the browser reports
                        // (America/Halifax, Asia/Kolkata…). Without its own option the
                        // select would show UTC and saving this form would write it back.
                        $smva_cur_tz = $agent['agent_timezone'] ?? '';
                        if ( $smva_cur_tz && ! isset( $tzones[ $smva_cur_tz ] ) ) {
                            $tzones[ $smva_cur_tz ] = str_replace( '_', ' ', $smva_cur_tz );
                        }
                        foreach ( $tzones as $val => $label ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $agent['agent_timezone'] ?? 'UTC', $val ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="smva-field">
                    <label><i class="smva-ico smva-ico-sliders" aria-hidden="true"></i><?php esc_html_e( 'Response Style', 'studiometa-voice-ai' ); ?></label>
                    <div style="display:flex;gap:10px;margin-top:6px">
                        <?php
                        $styles = array(
                            'precise'  => array('icon'=>'target','title'=>__('Precise','studiometa-voice-ai'),'desc'=>__('Consistent & factual','studiometa-voice-ai')),
                            'balanced' => array('icon'=>'scale','title'=>__('Balanced','studiometa-voice-ai'),'desc'=>__('Default — works for most','studiometa-voice-ai')),
                            'creative' => array('icon'=>'palette','title'=>__('Creative','studiometa-voice-ai'),'desc'=>__('Varied & expressive','studiometa-voice-ai')),
                        );
                        $cur = $agent['response_style'] ?? 'balanced';
                        foreach ( $styles as $val => $s ) : ?>
                        <label style="flex:1;border:2px solid <?php echo $cur===esc_attr($val)?'#2563eb':'#e5e7eb'; ?>;border-radius:10px;padding:10px;cursor:pointer;text-align:center;transition:all .2s" onclick="smvaSelectStyle('<?php echo esc_attr( $val ); ?>')">
                            <input type="radio" name="response_style" value="<?php echo esc_attr( $val ); ?>" <?php checked($cur,$val); ?> style="display:none">
                            <div style="font-size:20px;margin-bottom:2px;line-height:1"><i class="smva-ico smva-ico-<?php echo esc_attr( $s['icon'] ); ?>" aria-hidden="true"></i></div>
                            <div style="font-size:12px;font-weight:600"><?php echo esc_html( $s['title'] ); ?></div>
                            <div style="font-size:10px;color:#6b7280"><?php echo esc_html( $s['desc'] ); ?></div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div>
        </div>

        <div class="smva-action-bar">
            <span id="smva-save-msg" class="smva-save-msg"></span>
            <a href="?page=smva&tab=health" class="smva-btn smva-btn-ico smva-ico-pulse"><?php esc_html_e( 'Test System', 'studiometa-voice-ai' ); ?></a>
            <button type="submit" class="smva-btn smva-btn-primary smva-btn-ico smva-ico-save"><?php esc_html_e( 'Save General Settings', 'studiometa-voice-ai' ); ?></button>
        </div>

    </form>
    

    <?php // ── AGENT TAB ────────────────────────────────────────────────── ?>
    <?php elseif ( $active_tab === 'agent' ) :
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $smva_agent_cfg = $this->get_agent_config();
        $agent          = $smva_agent_cfg['agent'];
    ?>
    <?php $this->render_agent_load_notice( $smva_agent_cfg ); ?>
    <!-- Auto-train wizard trigger -->
    <div style="margin-bottom:20px;background:linear-gradient(135deg,#eff6ff,#f5f3ff);border:1px solid #c7d2fe;border-radius:12px;padding:16px 20px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
        <div>
            <div style="font-size:15px;font-weight:600;color:#1e1b4b;margin-bottom:4px"><i class="smva-ico smva-ico-rocket" aria-hidden="true"></i> <?php esc_html_e( 'Train My Agent automatically', 'studiometa-voice-ai' ); ?></div>
            <div style="font-size:13px;color:#6b7280"><?php esc_html_e( "We'll read your website, build a knowledge base, write a system prompt, and suggest questions — all in one click.", 'studiometa-voice-ai' ); ?></div>
        </div>
        <button type="button" id="smva-auto-train-open" class="smva-btn smva-btn-primary" style="background:linear-gradient(135deg,#6366f1,#8b5cf6);border:none;white-space:nowrap;flex-shrink:0">
            <i class="smva-ico smva-ico-rocket" aria-hidden="true"></i> <?php esc_html_e( 'Train My Agent', 'studiometa-voice-ai' ); ?>
        </button>
    </div>

    <!-- Auto-train wizard modal -->
    <div id="smva-train-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:99999;align-items:center;justify-content:center">
        <div style="background:#fff;border-radius:16px;padding:32px;width:620px;max-width:95vw;max-height:90vh;overflow-y:auto;box-shadow:0 24px 64px rgba(0,0,0,.2)">

            <!-- Step 0: URL first, then which of its real pages feed the training run -->
            <div id="smva-train-step0">
                <div style="text-align:center;margin-bottom:20px">
                    <div style="margin-bottom:12px;line-height:1"><i class="smva-ico smva-ico-rocket smva-ico-lg" aria-hidden="true"></i></div>
                    <h2 style="font-size:20px;font-weight:700;color:#0f172a;margin:0 0 8px"><?php esc_html_e( 'Train My Agent', 'studiometa-voice-ai' ); ?></h2>
                    <p style="font-size:14px;color:#6b7280;margin:0"><?php esc_html_e( "Enter a website URL, then tick the real pages found there that your agent should learn from.", 'studiometa-voice-ai' ); ?></p>
                </div>

                <div style="margin-bottom:16px">
                    <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:6px"><?php esc_html_e( 'Website URL:', 'studiometa-voice-ai' ); ?></label>
                    <div style="display:flex;gap:8px">
                        <input type="text" id="smva-train-pages-url" class="smva-input" value="<?php echo esc_attr( get_site_url() ); ?>" placeholder="https://yoursite.com" style="flex:1">
                        <button type="button" id="smva-train-find-pages-btn" class="smva-btn smva-btn-green" style="flex:none"><?php esc_html_e( 'Find Pages', 'studiometa-voice-ai' ); ?></button>
                    </div>
                </div>

                <div id="smva-train-pages-loading" style="display:none;padding:32px 0;text-align:center;font-size:13px;color:#6b7280"><?php esc_html_e( 'Finding pages…', 'studiometa-voice-ai' ); ?></div>
                <div id="smva-train-pages-error" style="display:none;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px;font-size:13px;color:#dc2626;margin-bottom:12px"></div>
                <div id="smva-train-pages-list" style="overflow-y:auto;min-height:60px;max-height:34vh;border:1px solid #e2e8f0;border-radius:8px;padding:12px;background:#f8fafc;margin-bottom:16px"></div>

                <div style="display:flex;gap:10px;justify-content:space-between;align-items:center">
                    <span><button type="button" id="smva-train-tick-all" class="button-link" style="display:none;font-size:12px;margin-inline-end:10px"><?php esc_html_e( 'Tick all / none', 'studiometa-voice-ai' ); ?></button><span id="smva-train-pages-count" style="font-size:12px;color:#6b7280"></span></span>
                    <div style="display:flex;gap:10px">
                        <button type="button" id="smva-train-cancel0" class="smva-btn" style="background:#f3f4f6;color:#374151"><?php esc_html_e( 'Cancel', 'studiometa-voice-ai' ); ?></button>
                        <button type="button" id="smva-train-pages-continue" class="smva-btn smva-btn-primary" style="background:linear-gradient(135deg,#6366f1,#8b5cf6);border:none" disabled><?php esc_html_e( 'Train from Selected Pages', 'studiometa-voice-ai' ); ?></button>
                    </div>
                </div>
            </div>

            <!-- (the old "Crawl Entire Site" fallback step that used to live here —
                 blind crawl by URL, no page picking, via ajax_auto_train — was
                 removed; Step 0 above always lets you pick which pages to use.) -->

            <!-- Step 2: Progress -->
            <div id="smva-train-step2" style="display:none;text-align:center;padding:16px 0">
                <div style="margin-bottom:16px;line-height:1"><i class="smva-ico smva-ico-gear smva-ico-lg" aria-hidden="true"></i></div>
                <h2 style="font-size:18px;font-weight:700;color:#0f172a;margin:0 0 8px"><?php esc_html_e( 'Training in progress...', 'studiometa-voice-ai' ); ?></h2>
                <p id="smva-train-progress-text" style="font-size:14px;color:#6b7280;margin:0 0 24px"><?php esc_html_e( 'Reading your website...', 'studiometa-voice-ai' ); ?></p>
                <div style="background:#f1f5f9;border-radius:99px;height:8px;overflow:hidden;margin-bottom:8px">
                    <div id="smva-train-progress-bar" style="height:100%;background:linear-gradient(90deg,#6366f1,#8b5cf6);border-radius:99px;width:10%;transition:width .5s ease"></div>
                </div>
                <p style="font-size:12px;color:#94a3b8"><?php esc_html_e( 'Keep this window open. A site with 100 pages takes a minute or two.', 'studiometa-voice-ai' ); ?></p>
            </div>

            <!-- Step 3: Review -->
            <div id="smva-train-step3" style="display:none">
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px">
                    <div style="width:40px;height:40px;background:#dcfce7;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0">✓</div>
                    <div>
                        <h2 style="font-size:18px;font-weight:700;color:#0f172a;margin:0 0 2px"><?php esc_html_e( 'Training complete!', 'studiometa-voice-ai' ); ?></h2>
                        <p id="smva-train-pages-info" style="font-size:13px;color:#6b7280;margin:0"></p>
                    </div>
                </div>

                <div style="margin-bottom:16px">
                    <label style="display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:6px"><i class="smva-ico smva-ico-file" aria-hidden="true"></i><?php esc_html_e( 'System Prompt', 'studiometa-voice-ai' ); ?></label>
                    <textarea id="smva-train-result-prompt" class="smva-textarea" rows="5" style="width:100%;font-size:13px"></textarea>
                </div>
                <div style="margin-bottom:16px">
                    <label style="display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:6px"><i class="smva-ico smva-ico-book" aria-hidden="true"></i><?php esc_html_e( 'Knowledge Base', 'studiometa-voice-ai' ); ?></label>
                    <p style="font-size:12px;color:#6b7280;margin:0 0 6px"><?php esc_html_e( 'This summary is part of every conversation, so it is kept short. For anything else, the agent searches the full text of the pages.', 'studiometa-voice-ai' ); ?></p>
                    <textarea id="smva-train-result-kb" class="smva-textarea" rows="6" style="width:100%;font-size:13px"></textarea>
                </div>
                <div style="margin-bottom:20px">
                    <label style="display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:8px"><i class="smva-ico smva-ico-bulb" aria-hidden="true"></i><?php esc_html_e( 'Suggested Questions', 'studiometa-voice-ai' ); ?></label>
                    <div id="smva-train-result-questions" style="display:flex;flex-direction:column;gap:6px"></div>
                </div>

                <div id="smva-train-failed" style="display:none;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px;font-size:12px;color:#92400e;margin-bottom:16px;max-height:120px;overflow-y:auto"></div>
                <div id="smva-train-error" style="display:none;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px;font-size:13px;color:#dc2626;margin-bottom:16px"></div>

                <div style="display:flex;gap:10px;justify-content:flex-end">
                    <button type="button" id="smva-train-cancel3" class="smva-btn" style="background:#f3f4f6;color:#374151"><?php esc_html_e( 'Cancel', 'studiometa-voice-ai' ); ?></button>
                    <button type="button" id="smva-train-apply" class="smva-btn smva-btn-primary" style="background:linear-gradient(135deg,#6366f1,#8b5cf6);border:none">✓ <?php esc_html_e( 'Apply & Save', 'studiometa-voice-ai' ); ?></button>
                </div>
            </div>
        </div>
    </div>

    <!-- (the standalone "Select Pages to Train From" URL+picker modal that used
         to live here was removed — the Train My Agent wizard above is now the
         one place to import from a URL and pick specific pages.) -->

    <form id="smva-agent-form">

        <div class="smva-card" id="smva-voice-card">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-teal smva-ico-wave"><?php esc_html_e( 'Voice', 'studiometa-voice-ai' ); ?></h2>
            </div>
            <p class="smva-desc"><?php esc_html_e( 'One voice for everything your agent says: calls, spoken chat replies and the spoken invitation. A preview only plays it; save to use it.', 'studiometa-voice-ai' ); ?></p>
            <div class="smva-form-grid">
                <div class="smva-field smva-field-full">
                    <label><i class="smva-ico smva-ico-wave" aria-hidden="true"></i><?php esc_html_e( 'Voice', 'studiometa-voice-ai' ); ?></label>
                    <?php
                    $voices = array(
                        'Zephyr'        => array( 'label' => 'Zephyr',        'tone' => 'Bright',        'best_for' => 'Energetic welcomes and upbeat brands',         'preview_rate' => '1.02', 'preview_pitch' => '1.08' ),
                        'Puck'          => array( 'label' => 'Puck',          'tone' => 'Upbeat',        'best_for' => 'Friendly sales intros and lively conversations', 'preview_rate' => '1.06', 'preview_pitch' => '1.02' ),
                        'Charon'        => array( 'label' => 'Charon',        'tone' => 'Informative',   'best_for' => 'Clear explanations and service details',       'preview_rate' => '0.97', 'preview_pitch' => '0.95' ),
                        'Kore'          => array( 'label' => 'Kore',          'tone' => 'Firm',          'best_for' => 'Confident professional guidance',             'preview_rate' => '0.96', 'preview_pitch' => '0.94' ),
                        'Fenrir'        => array( 'label' => 'Fenrir',        'tone' => 'Excitable',     'best_for' => 'High-energy promotions and launches',         'preview_rate' => '1.08', 'preview_pitch' => '1.05' ),
                        'Leda'          => array( 'label' => 'Leda',          'tone' => 'Youthful',      'best_for' => 'Modern lifestyle and casual engagement',      'preview_rate' => '1.04', 'preview_pitch' => '1.08' ),
                        'Orus'          => array( 'label' => 'Orus',          'tone' => 'Firm',          'best_for' => 'Straightforward service and support flows',   'preview_rate' => '0.96', 'preview_pitch' => '0.92' ),
                        'Aoede'         => array( 'label' => 'Aoede',         'tone' => 'Breezy',        'best_for' => 'Warm, relaxed greetings',                    'preview_rate' => '1.00', 'preview_pitch' => '1.03' ),
                        'Callirrhoe'    => array( 'label' => 'Callirrhoe',    'tone' => 'Easy-going',    'best_for' => 'Calm concierge and hospitality flows',       'preview_rate' => '0.98', 'preview_pitch' => '1.00' ),
                        'Autonoe'       => array( 'label' => 'Autonoe',       'tone' => 'Bright',        'best_for' => 'Fresh and clear customer greetings',         'preview_rate' => '1.02', 'preview_pitch' => '1.07' ),
                        'Enceladus'     => array( 'label' => 'Enceladus',     'tone' => 'Breathy',       'best_for' => 'Soft luxury and spa experiences',            'preview_rate' => '0.95', 'preview_pitch' => '1.04' ),
                        'Iapetus'       => array( 'label' => 'Iapetus',       'tone' => 'Clear',         'best_for' => 'Clean onboarding and booking steps',         'preview_rate' => '0.99', 'preview_pitch' => '0.98' ),
                        'Umbriel'       => array( 'label' => 'Umbriel',       'tone' => 'Easy-going',    'best_for' => 'Low-pressure support conversations',         'preview_rate' => '0.98', 'preview_pitch' => '1.01' ),
                        'Algieba'       => array( 'label' => 'Algieba',       'tone' => 'Smooth',        'best_for' => 'Polished premium-brand interactions',        'preview_rate' => '0.97', 'preview_pitch' => '0.99' ),
                        'Despina'       => array( 'label' => 'Despina',       'tone' => 'Smooth',        'best_for' => 'Luxury and hospitality welcome flows',       'preview_rate' => '0.97', 'preview_pitch' => '1.00' ),
                        'Erinome'       => array( 'label' => 'Erinome',       'tone' => 'Clear',         'best_for' => 'Direct FAQs and policy explanations',        'preview_rate' => '0.99', 'preview_pitch' => '0.98' ),
                        'Algenib'       => array( 'label' => 'Algenib',       'tone' => 'Gravelly',      'best_for' => 'Grounded, distinctive brand voices',         'preview_rate' => '0.94', 'preview_pitch' => '0.88' ),
                        'Rasalgethi'    => array( 'label' => 'Rasalgethi',    'tone' => 'Informative',   'best_for' => 'Structured answers and instructions',        'preview_rate' => '0.97', 'preview_pitch' => '0.95' ),
                        'Laomedeia'     => array( 'label' => 'Laomedeia',     'tone' => 'Upbeat',        'best_for' => 'Cheerful scheduling and front-desk flows',   'preview_rate' => '1.05', 'preview_pitch' => '1.03' ),
                        'Achernar'      => array( 'label' => 'Achernar',      'tone' => 'Soft',          'best_for' => 'Gentle reassurance and sensitive support',   'preview_rate' => '0.94', 'preview_pitch' => '1.02' ),
                        'Alnilam'       => array( 'label' => 'Alnilam',       'tone' => 'Firm',          'best_for' => 'High-confidence expert-style guidance',      'preview_rate' => '0.96', 'preview_pitch' => '0.93' ),
                        'Schedar'       => array( 'label' => 'Schedar',       'tone' => 'Even',          'best_for' => 'Balanced all-purpose assistants',            'preview_rate' => '1.00', 'preview_pitch' => '1.00' ),
                        'Gacrux'        => array( 'label' => 'Gacrux',        'tone' => 'Mature',        'best_for' => 'Calm authority and premium trust',           'preview_rate' => '0.95', 'preview_pitch' => '0.90' ),
                        'Pulcherrima'   => array( 'label' => 'Pulcherrima',   'tone' => 'Forward',       'best_for' => 'Assertive CTAs and sales moments',           'preview_rate' => '1.03', 'preview_pitch' => '1.00' ),
                        'Achird'        => array( 'label' => 'Achird',        'tone' => 'Friendly',      'best_for' => 'Approachable customer care',                 'preview_rate' => '1.01', 'preview_pitch' => '1.02' ),
                        'Zubenelgenubi' => array( 'label' => 'Zubenelgenubi', 'tone' => 'Casual',        'best_for' => 'Relaxed, conversational brands',             'preview_rate' => '1.01', 'preview_pitch' => '1.01' ),
                        'Vindemiatrix'  => array( 'label' => 'Vindemiatrix',  'tone' => 'Gentle',        'best_for' => 'Empathetic responses and softer support',    'preview_rate' => '0.95', 'preview_pitch' => '1.03' ),
                        'Sadachbia'     => array( 'label' => 'Sadachbia',     'tone' => 'Lively',        'best_for' => 'Fast-paced engagement and promotions',       'preview_rate' => '1.06', 'preview_pitch' => '1.05' ),
                        'Sadaltager'    => array( 'label' => 'Sadaltager',    'tone' => 'Knowledgeable', 'best_for' => 'Expert explainers and consultative flows',   'preview_rate' => '0.97', 'preview_pitch' => '0.96' ),
                        'Sulafat'       => array( 'label' => 'Sulafat',       'tone' => 'Warm',          'best_for' => 'Welcoming, human-sounding introductions',    'preview_rate' => '0.98', 'preview_pitch' => '1.01' ),
                    );
                    $voice_gender = array(
                        'Zephyr'=>'f','Kore'=>'f','Leda'=>'f','Aoede'=>'f','Callirrhoe'=>'f',
                        'Autonoe'=>'f','Despina'=>'f','Erinome'=>'f','Laomedeia'=>'f','Achernar'=>'f',
                        'Pulcherrima'=>'f','Vindemiatrix'=>'f','Gacrux'=>'f','Sulafat'=>'f',
                        'Puck'=>'m','Charon'=>'m','Fenrir'=>'m','Orus'=>'m','Enceladus'=>'m',
                        'Iapetus'=>'m','Umbriel'=>'m','Algieba'=>'m','Algenib'=>'m','Rasalgethi'=>'m',
                        'Alnilam'=>'m','Schedar'=>'m','Sadachbia'=>'m','Achird'=>'m',
                        'Zubenelgenubi'=>'m','Sadaltager'=>'m',
                    );

                    // The list above is now only the offline fallback. Which
                    // voices are valid depends on the plan's engine, so the
                    // backend is authoritative and a new voice no longer needs a
                    // plugin release.
                    $smva_catalog = $this->get_voice_catalog( false, false );
                    if ( ! empty( $smva_catalog['voices'] ) ) {
                        $voices       = array();
                        $voice_gender = array();
                        foreach ( $smva_catalog['voices'] as $smva_v ) {
                            $voices[ $smva_v['id'] ] = array(
                                'label'         => $smva_v['label'],
                                'tone'          => $smva_v['tone'],
                                'best_for'      => $smva_v['best_for'],
                                'preview_rate'  => $smva_v['preview_rate'],
                                'preview_pitch' => $smva_v['preview_pitch'],
                            );
                            $voice_gender[ $smva_v['id'] ] = $smva_v['gender'];
                        }
                    }

                    // Prefer the backend's view of the current voice: on a tier
                    // change it has already been remapped there, and the stored
                    // value would name a voice this engine cannot speak.
                    // ?: not ?? — the catalog returns '' rather than null for an
                    // unset voice, which ?? would happily accept as the answer.
                    $current_voice = ( $smva_catalog['current_voice'] ?? '' )
                        ?: ( $agent['voice_id'] ?? '' )
                        ?: ( $smva_catalog['default_voice'] ?? '' )
                        ?: 'Aoede';
                    $current_gender = $voice_gender[ $current_voice ] ?? 'f';
                    ?>
                    <?php if ( ! empty( $smva_catalog['remapped_from'] ) ) : ?>
                    <p class="smva-hint">
                        <strong><?php esc_html_e( 'Your plan changed.', 'studiometa-voice-ai' ); ?></strong>
                        <?php
                        printf(
                            /* translators: 1: previous voice name, 2: new voice name */
                            esc_html__( 'The %1$s voice is not available on your current engine, so the closest match (%2$s) was selected. Pick a different one below at any time.', 'studiometa-voice-ai' ),
                            esc_html( $smva_catalog['remapped_from'] ),
                            esc_html( $voices[ $current_voice ]['label'] ?? $current_voice )
                        );
                        ?>
                    </p>
                    <?php endif; ?>
                    <div class="smva-gender-tabs" id="smva-gender-tabs">
                        <button type="button" class="smva-gender-btn <?php echo $current_gender==='f'?'active':''; ?>" data-gender="f">
                            <span>♀</span> <?php esc_html_e( 'Female', 'studiometa-voice-ai' ); ?>
                        </button>
                        <button type="button" class="smva-gender-btn <?php echo $current_gender==='m'?'active':''; ?>" data-gender="m">
                            <span>♂</span> <?php esc_html_e( 'Male', 'studiometa-voice-ai' ); ?>
                        </button>
                    </div>
                    <div class="smva-voice-accents" id="smva-voice-accents" data-all="<?php esc_attr_e( 'All', 'studiometa-voice-ai' ); ?>" data-classic="<?php esc_attr_e( 'Original', 'studiometa-voice-ai' ); ?>" hidden></div>
                    <div class="smva-voice-grid" id="smva-voice-grid" data-listen="<?php esc_attr_e( 'Listen', 'studiometa-voice-ai' ); ?>" hidden></div>
                    <select name="voice_id" class="smva-select" id="smva-voice-select">
                        <?php
                        // If the configured voice is not in this map (the backend added a
                        // voice this release does not know), no option would match and the
                        // browser would silently select the first one — showing the wrong
                        // voice and overwriting the real one on save. Carry it explicitly.
                        if ( $current_voice && ! isset( $voices[ $current_voice ] ) ) : ?>
                        <option value="<?php echo esc_attr( $current_voice ); ?>" data-label="<?php echo esc_attr( $current_voice ); ?>" data-tone="" data-best-for="<?php esc_attr_e( 'No description available for this voice yet.', 'studiometa-voice-ai' ); ?>" data-preview-rate="1" data-preview-pitch="1" data-gender="<?php echo esc_attr( $current_gender ); ?>" selected>
                            <?php echo esc_html( $current_voice ); ?>
                        </option>
                        <?php endif; ?>
                        <?php foreach ( $voices as $val => $meta ) :
                            $g = $voice_gender[$val] ?? 'f';
                        ?>
                        <option
                            value="<?php echo esc_attr( $val ); ?>"
                            data-label="<?php echo esc_attr( $meta['label'] ); ?>"
                            data-tone="<?php echo esc_attr( $meta['tone'] ); ?>"
                            data-best-for="<?php echo esc_attr( $meta['best_for'] ); ?>"
                            data-preview-rate="<?php echo esc_attr( $meta['preview_rate'] ); ?>"
                            data-preview-pitch="<?php echo esc_attr( $meta['preview_pitch'] ); ?>"
                            data-gender="<?php echo esc_attr( $g ); ?>"
                            <?php selected( $current_voice, $val ); ?>
                        >
                            <?php echo esc_html( $meta['label'] . ' — ' . $meta['tone'] ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    
                    
                    <?php
                    // Never name the underlying vendor here — this string comes
                    // from the backend's engine registry, which is the only
                    // place tier names exist.
                    $smva_engine_label = ( $smva_catalog['engine_label'] ?? '' )
                        ?: ( get_option( 'smva_engine_label', '' ) ?: 'StudioMeta AI Engine' );
                    ?>
                    <p class="smva-hint">
                        <?php
                        /* translators: %s: AI engine label, e.g. "StudioMeta AI Engine" */
                        printf( esc_html__( 'Pick a face to choose that voice, and press its play button to hear it. Preview uses the %s — same as the live widget.', 'studiometa-voice-ai' ), esc_html( $smva_engine_label ) );
                        ?>
                        <?php esc_html_e( 'The faces are AI-generated and do not show real people.', 'studiometa-voice-ai' ); ?>
                    </p>
                    <p style="margin:8px 0">
                        <button type="button" class="smva-btn" id="smva-voice-sample-btn">▶ <?php esc_html_e( 'Listen to this voice', 'studiometa-voice-ai' ); ?></button>
                    </p>
                    <div class="smva-voice-meta-card" id="smva-voice-meta-card">
                        <div class="smva-voice-meta-top">
                            <div>
                                <?php
                                // A voice the backend added but this map does not know yet
                                // must not borrow Aoede's name and tone — show what is real.
                                $smva_voice_meta = $voices[ $current_voice ] ?? array();
                                ?>
                                <div class="smva-voice-meta-name" id="smva-voice-meta-name"><?php echo esc_html( $smva_voice_meta['label'] ?? $current_voice ); ?></div>
                                <div class="smva-voice-meta-tone" id="smva-voice-meta-tone"><?php echo esc_html( $smva_voice_meta['tone'] ?? '—' ); ?></div>
                            </div>
                            <span class="smva-voice-meta-badge"><?php esc_html_e( 'Voice profile', 'studiometa-voice-ai' ); ?></span>
                        </div>
                        <div class="smva-voice-meta-best" id="smva-voice-meta-best"><?php echo esc_html( $smva_voice_meta['best_for'] ?? __( 'No description available for this voice yet.', 'studiometa-voice-ai' ) ); ?></div>
                        <div class="smva-voice-meta-note">
                            <?php
                            /* translators: %s: AI engine label, e.g. "StudioMeta AI Engine" */
                            printf( esc_html__( 'Preview uses the %s with the selected voice — same as the live widget.', 'studiometa-voice-ai' ), esc_html( $smva_engine_label ) );
                            ?>
                        </div>
                    </div>
                    <div class="smva-voice-greeting-inline">
                        <label><i class="smva-ico smva-ico-mic" aria-hidden="true"></i><?php esc_html_e( 'Voice Greeting', 'studiometa-voice-ai' ); ?> — <span style="color:#9ca3af;font-weight:400"><?php esc_html_e( 'what the agent says when the voice call starts', 'studiometa-voice-ai' ); ?></span></label>
                        <div class="smva-greeting-row">
                            <input type="text" id="smva-first-message" name="first_message" class="smva-input" placeholder="<?php esc_attr_e( 'Hello! How can I help you today?', 'studiometa-voice-ai' ); ?>" value="<?php echo esc_attr( $agent['first_message'] ?? '' ); ?>">
                            <button type="button" class="smva-btn" id="smva-preview-greeting-btn">▶ <?php esc_html_e( 'Preview Greeting', 'studiometa-voice-ai' ); ?></button>
                            <button type="button" class="smva-btn" id="smva-stop-preview-btn" style="display:none">■ <?php esc_html_e( 'Stop', 'studiometa-voice-ai' ); ?></button>
                        </div>
                        <p class="smva-hint"><?php esc_html_e( 'Preview the selected greeting right under the chosen voice to make comparison easier.', 'studiometa-voice-ai' ); ?></p>
                        <div class="smva-preview-status" id="smva-preview-status" aria-live="polite"></div>
                    </div>
                    <div class="smva-voice-greeting-inline">
                        <label><?php esc_html_e( 'Chat Greeting', 'studiometa-voice-ai' ); ?> — <span style="color:#9ca3af;font-weight:400"><?php esc_html_e( 'shown when chat widget opens', 'studiometa-voice-ai' ); ?></span></label>
                        <input type="text" name="smva_greeting" class="smva-input" value="<?php echo esc_attr( get_option( 'smva_greeting', __( 'Hello! How can I help you?', 'studiometa-voice-ai' ) ) ); ?>">
                    </div>
                </div>
            </div>
            <div class="smva-card-footer">
                <button type="button" id="smva-save-voice-btn" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save Voice', 'studiometa-voice-ai' ); ?></button>
                <span id="smva-voice-msg" class="smva-save-msg" aria-live="polite"></span>
            </div>
        </div>

        <div class="smva-card">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-teal smva-ico-book"><?php esc_html_e( 'Knowledge Base', 'studiometa-voice-ai' ); ?></h2>
                <span class="smva-step-badge"><?php esc_html_e( 'Step 1', 'studiometa-voice-ai' ); ?></span>
            </div>
            <p class="smva-desc"><?php esc_html_e( 'Add your business information here. The more detail, the better your agent will perform. You can import it automatically from your website.', 'studiometa-voice-ai' ); ?></p>

            <p class="smva-desc" id="smva-searchable-pages" style="display:none"><i class="smva-ico smva-ico-book" aria-hidden="true"></i><span></span> <button type="button" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'studiometa-voice-ai' ); ?></button></p>
            <p class="smva-desc" style="margin-top:-4px"><?php esc_html_e( 'To import from a website, use the Train My Agent wizard above — it lets you pick exactly which pages to use.', 'studiometa-voice-ai' ); ?></p>
            <div class="smva-field smva-field-full" style="margin-bottom:12px">
                <label style="font-size:12px;color:#6b7280;margin-bottom:4px;display:block"><?php esc_html_e( 'Upload a file to add to knowledge base:', 'studiometa-voice-ai' ); ?></label>
                <div style="display:flex;gap:8px;align-items:center">
                    <input type="file" id="smva-kb-file" accept=".pdf,.docx,.csv,.txt" style="flex:1;font-size:13px;padding:6px;border:1px solid #d1d5db;border-radius:8px;background:#fff">
                    <button type="button" id="smva-kb-upload-btn" class="smva-btn smva-btn-primary" style="flex:none">
                        <span id="smva-kb-upload-label">&#128196; <?php esc_html_e( 'Upload File', 'studiometa-voice-ai' ); ?></span>
                        <span id="smva-kb-upload-spinner" style="display:none"><?php esc_html_e( 'Processing...', 'studiometa-voice-ai' ); ?></span>
                    </button>
                </div>
                <div id="smva-kb-upload-msg" style="font-size:12px;margin-top:6px;display:none"></div>
                <div style="font-size:11px;color:#9ca3af;margin-top:4px"><?php esc_html_e( 'Supported: PDF, DOCX, CSV, TXT — Max 10MB', 'studiometa-voice-ai' ); ?></div>
            </div>

            <textarea name="knowledge_base" class="smva-textarea" rows="8" placeholder="<?php echo esc_attr( __( '## Business Name', 'studiometa-voice-ai' ) . "\n" . __( 'Your Company', 'studiometa-voice-ai' ) . "\n\n" . __( '## Services', 'studiometa-voice-ai' ) . "\n- " . __( 'Service 1', 'studiometa-voice-ai' ) . "\n- " . __( 'Service 2', 'studiometa-voice-ai' ) . "\n\n" . __( '## Hours', 'studiometa-voice-ai' ) . "\n" . __( 'Mon-Fri: 9am-5pm', 'studiometa-voice-ai' ) . "\n\n" . __( '## Contact', 'studiometa-voice-ai' ) . "\nEmail: info@example.com" ); ?>"><?php echo esc_textarea( $agent['knowledge_base'] ?? '' ); ?></textarea>
        </div>

        <div class="smva-card">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-teal smva-ico-file"><?php esc_html_e( 'System Prompt', 'studiometa-voice-ai' ); ?></h2>
                <span class="smva-step-badge"><?php esc_html_e( 'Step 2', 'studiometa-voice-ai' ); ?></span>
            </div>
            <p class="smva-desc"><?php esc_html_e( 'Instructions for how your agent should behave and respond. Fill in the Knowledge Base first, then generate or write your system prompt.', 'studiometa-voice-ai' ); ?></p>

            <textarea name="system_prompt" class="smva-textarea" rows="6" placeholder="<?php esc_attr_e( 'You are a helpful assistant for [Business Name]. You help customers with questions about our services, pricing, and booking appointments. Always be friendly and professional.', 'studiometa-voice-ai' ); ?>"><?php echo esc_textarea( $agent['system_prompt'] ?? '' ); ?></textarea>


        </div>

        <div class="smva-card">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-teal smva-ico-bulb"><?php esc_html_e( 'Suggested Questions', 'studiometa-voice-ai' ); ?></h2>
                <span class="smva-step-badge"><?php esc_html_e( 'Step 3', 'studiometa-voice-ai' ); ?></span>
            </div>
            <p class="smva-desc"><?php esc_html_e( 'Quick question chips shown in the widget. One per line.', 'studiometa-voice-ai' ); ?></p>
            <textarea name="smva_suggested_questions" class="smva-textarea" rows="5" placeholder="<?php echo esc_attr( __( 'What are your opening hours?', 'studiometa-voice-ai' ) . "\n" . __( 'How can I book an appointment?', 'studiometa-voice-ai' ) . "\n" . __( 'What services do you offer?', 'studiometa-voice-ai' ) ); ?>"><?php
                $sq = get_option( 'smva_suggested_questions', '' );
                $sq_arr = json_decode( $sq, true );
                if ( is_array($sq_arr) ) echo esc_textarea( implode("\n", $sq_arr) );
                else echo esc_textarea( $sq );
            ?></textarea>
        </div>

        <div class="smva-card">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-teal smva-ico-zap"><?php esc_html_e( 'Quick Action Buttons', 'studiometa-voice-ai' ); ?></h2></div>
            <p class="smva-desc"><?php esc_html_e( 'Quick-action buttons shown in the widget that send a preset message to the agent — e.g. a visible "Book Appointment" shortcut.', 'studiometa-voice-ai' ); ?></p>
            <div class="smva-field smva-field-full">
                <label><?php esc_html_e( 'Buttons', 'studiometa-voice-ai' ); ?> <span>— <?php esc_html_e( 'one per line: Label | message sent to agent', 'studiometa-voice-ai' ); ?></span></label>
                <textarea name="smva_workflow_buttons" id="smva-workflow-buttons" class="smva-textarea" rows="4" placeholder="<?php echo esc_attr( __( 'Book Appointment | I would like to book an appointment.', 'studiometa-voice-ai' ) . "\n" . __( 'Request Callback | Please help me request a callback.', 'studiometa-voice-ai' ) ); ?>"><?php
                    $wb = json_decode( get_option('smva_workflow_buttons','[]'), true );
                    if ( is_array( $wb ) ) {
                        echo esc_textarea( implode( "\n", array_map( function( $b ) { return ( $b['label'] ?? '' ) . ' | ' . ( $b['message'] ?? $b['label'] ?? '' ); }, $wb ) ) );
                    }
                ?></textarea>
            </div>
            <div class="smva-card-footer">
                <button type="button" id="smva-save-workflow-buttons-btn" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save Quick Action Buttons', 'studiometa-voice-ai' ); ?></button>
                <span id="smva-workflow-buttons-msg" class="smva-save-msg"></span>
            </div>
        </div>

        <div class="smva-card">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-teal smva-ico-compass"><?php esc_html_e( 'Smart Navigation', 'studiometa-voice-ai' ); ?></h2></div>
            <p class="smva-desc"><?php esc_html_e( 'Lets the assistant take a visitor to one of your pages when that page is what answers them. The assistant still replies in words; the page opens once the visitor says yes.', 'studiometa-voice-ai' ); ?></p>
            <div class="smva-field smva-field-full">
                <label><?php esc_html_e( 'Status', 'studiometa-voice-ai' ); ?></label>
                <input type="hidden" name="smva_nav_enabled" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_nav_enabled" id="smva-nav-enabled" value="1" <?php checked( get_option( 'smva_nav_enabled', '1' ), '1' ); ?>> <?php esc_html_e( 'Let the assistant open pages', 'studiometa-voice-ai' ); ?></label>
                <p class="smva-hint"><?php esc_html_e( 'Matches the keywords you list below against what the visitor types or says, in the browser. In a call, the page opens behind the widget and the call goes on. Off means no page is ever offered. Your list is kept either way.', 'studiometa-voice-ai' ); ?></p>
                <p class="smva-hint"><?php esc_html_e( 'Visitors are always asked first: a small question in the conversation, with a Yes and a No button.', 'studiometa-voice-ai' ); ?></p>
            </div>
            <div class="smva-field smva-field-full">
                <button type="button" id="smva-nav-discover-btn" class="smva-btn smva-btn-purple smva-btn-ico smva-ico-sparkles"><?php esc_html_e( 'Find my pages and keywords', 'studiometa-voice-ai' ); ?></button>
                <p class="smva-hint"><?php esc_html_e( 'Adds your published pages to the list below, each with words visitors are likely to use, and saves it. Lines you already have are not changed.', 'studiometa-voice-ai' ); ?></p>
                <input type="hidden" name="smva_nav_auto" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_nav_auto" id="smva-nav-auto" value="1" <?php checked( get_option( 'smva_nav_auto', '0' ), '1' ); ?>> <?php esc_html_e( 'Keep the list up to date when I publish, rename or remove a page', 'studiometa-voice-ai' ); ?></label>
            </div>
            <div class="smva-field smva-field-full">
                <label><?php esc_html_e( 'Pages', 'studiometa-voice-ai' ); ?> <span>— <?php esc_html_e( 'one per line: Label | keyword1, keyword2 | URL', 'studiometa-voice-ai' ); ?></span></label>
                <textarea name="smva_nav_links" id="smva-nav-links" class="smva-textarea" rows="8" dir="ltr" placeholder="<?php echo esc_attr( __( 'Contact Us | contact, reach you, reach out, get in touch | /contact', 'studiometa-voice-ai' ) . "\n" . __( 'Pricing | price, pricing, cost, how much | /pricing', 'studiometa-voice-ai' ) ); ?>"><?php echo esc_textarea( $this->nav_links_text() ); ?></textarea>
            </div>
            <div class="smva-card-footer">
                <button type="button" id="smva-save-nav-links-btn" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save Smart Navigation', 'studiometa-voice-ai' ); ?></button>
                <span id="smva-nav-links-msg" class="smva-save-msg"></span>
            </div>
        </div>

        <!-- Loading indicator -->
        <div id="smva-agent-loading" class="smva-loading-bar">
            <div class="smva-loading-inner">
                <div class="smva-spinner"></div>
                <span id="smva-loading-text" class="smva-loading-text"><?php esc_html_e( 'Processing...', 'studiometa-voice-ai' ); ?></span>
            </div>
        </div>

        <div class="smva-action-bar">
            <span id="smva-agent-msg" class="smva-save-msg"></span>
            <button type="button" id="smva-optimize-btn" class="smva-btn smva-btn-purple smva-btn-ico smva-ico-sparkles"><?php esc_html_e( 'Optimize with AI', 'studiometa-voice-ai' ); ?></button>
            <button type="submit" class="smva-btn smva-btn-primary smva-btn-ico smva-ico-save"><?php esc_html_e( 'Save & Sync Agent', 'studiometa-voice-ai' ); ?></button>
        </div>

    </form>
    

    <?php // ── WIDGET TAB ───────────────────────────────────────────────── ?>
    <?php elseif ( $active_tab === 'widget' ) : ?>
    <form id="smva-widget-form">

        <?php
        $smva_ls_current = get_option( 'smva_widget_style', 'fab' );
        $smva_ls_color   = get_option( 'smva_widget_color', '#2563eb' );
        $smva_ls_styles  = array(
            'fab'     => array( __( 'Floating buttons', 'studiometa-voice-ai' ), __( 'Separate call and chat buttons. The call button dials when clicked.', 'studiometa-voice-ai' ) ),
            'pill'    => array( __( 'Pill', 'studiometa-voice-ai' ), __( 'Your logo and a short invitation. Opens the panel; visitors start the call there.', 'studiometa-voice-ai' ) ),
            'capsule' => array( __( 'Capsule', 'studiometa-voice-ai' ), __( 'Talk and Chat side by side in one bar, each labelled.', 'studiometa-voice-ai' ) ),
            'orb'     => array( __( 'Orb', 'studiometa-voice-ai' ), __( 'A slowly turning orb in your color. Opens the panel.', 'studiometa-voice-ai' ) ),
        );
        if ( ! isset( $smva_ls_styles[ $smva_ls_current ] ) ) { $smva_ls_current = 'fab'; }
        ?>
        <div class="smva-card" style="margin-bottom:16px">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-violet smva-ico-layout"><?php esc_html_e( 'Launcher', 'studiometa-voice-ai' ); ?></h2>
                <span class="smva-hint-inline"><?php esc_html_e( 'the button visitors click to reach your agent', 'studiometa-voice-ai' ); ?></span>
            </div>
            <div class="smva-ls-grid" id="smva-ls-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Launcher style', 'studiometa-voice-ai' ); ?>" style="--smva-ls-c:<?php echo esc_attr( $smva_ls_color ); ?>" data-pos="<?php echo esc_attr( get_option( 'smva_widget_position', 'bottom-right' ) ); ?>">
                <?php foreach ( $smva_ls_styles as $smva_ls_key => $smva_ls_info ) : ?>
                <label class="smva-ls-card<?php echo $smva_ls_key === $smva_ls_current ? ' is-on' : ''; ?>">
                    <input type="radio" name="smva_widget_style" value="<?php echo esc_attr( $smva_ls_key ); ?>" <?php checked( $smva_ls_current, $smva_ls_key ); ?>>
                    <span class="smva-ls-stage smva-ls-<?php echo esc_attr( $smva_ls_key ); ?>" aria-hidden="true">
                        <span class="smva-ls-page"><i></i><i></i><i></i></span>
                        <?php if ( 'fab' === $smva_ls_key ) : ?>
                            <span class="smva-ls-dock"><b class="smva-ls-c2"></b><b class="smva-ls-c1"></b></span>
                        <?php elseif ( 'pill' === $smva_ls_key ) : ?>
                            <span class="smva-ls-dock"><b class="smva-ls-av"></b><b class="smva-ls-lines"><i></i><i></i></b><b class="smva-ls-go"></b></span>
                        <?php elseif ( 'capsule' === $smva_ls_key ) : ?>
                            <span class="smva-ls-dock"><b class="smva-ls-chat"><?php esc_html_e( 'Chat', 'studiometa-voice-ai' ); ?></b><b class="smva-ls-talk"><?php esc_html_e( 'Talk', 'studiometa-voice-ai' ); ?></b></span>
                        <?php else : ?>
                            <span class="smva-ls-dock"><b class="smva-ls-ball"></b></span>
                        <?php endif; ?>
                    </span>
                    <span class="smva-ls-name"><?php echo esc_html( $smva_ls_info[0] ); ?></span>
                    <span class="smva-ls-desc"><?php echo esc_html( $smva_ls_info[1] ); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <div class="smva-form-grid" style="margin-top:16px">
                <div class="smva-field">
                    <label><?php esc_html_e( 'Primary Color', 'studiometa-voice-ai' ); ?></label>
                    <div class="smva-color-row">
                        <div class="smva-color-swatch">
                            <input type="color" id="smva-color-input" name="smva_widget_color" value="<?php echo esc_attr( $smva_ls_color ); ?>">
                        </div>
                        <span id="smva-color-val" class="smva-color-val"><?php echo esc_html( $smva_ls_color ); ?></span>
                    </div>
                </div>
                <?php
                foreach ( array(
                    'smva_button_text_color' => __( 'Text on buttons', 'studiometa-voice-ai' ),
                    'smva_bg_color'          => __( 'Widget background', 'studiometa-voice-ai' ),
                    'smva_text_color'        => __( 'Widget text', 'studiometa-voice-ai' ),
                ) as $smva_own_key => $smva_own_name ) :
                    $smva_own_value = (string) get_option( $smva_own_key, '' );
                    ?>
                <div class="smva-field">
                    <label for="<?php echo esc_attr( $smva_own_key ); ?>_pick"><?php echo esc_html( $smva_own_name ); ?></label>
                    <div class="smva-color-row smva-own-color" data-for="<?php echo esc_attr( $smva_own_key ); ?>" data-auto="<?php esc_attr_e( 'Automatic', 'studiometa-voice-ai' ); ?>">
                        <div class="smva-color-swatch"><input type="color" id="<?php echo esc_attr( $smva_own_key ); ?>_pick" value="<?php echo esc_attr( $smva_own_value ? $smva_own_value : '#ffffff' ); ?>"></div>
                        <span class="smva-color-val"><?php echo esc_html( $smva_own_value ? $smva_own_value : __( 'Automatic', 'studiometa-voice-ai' ) ); ?></span>
                        <button type="button" class="smva-own-reset"<?php echo $smva_own_value ? '' : ' hidden'; ?>><?php esc_html_e( 'Back to automatic', 'studiometa-voice-ai' ); ?></button>
                        <input type="hidden" class="smva-own-value" name="<?php echo esc_attr( $smva_own_key ); ?>" value="<?php echo esc_attr( $smva_own_value ); ?>">
                    </div>
                </div>
                <?php endforeach; ?>
                <div class="smva-field smva-field-full">
                    <div class="smva-own-demo" id="smva-own-demo" aria-hidden="true">
                        <b><?php esc_html_e( 'Preview', 'studiometa-voice-ai' ); ?></b>
                        <div><span><?php esc_html_e( 'Hello! How can I help you?', 'studiometa-voice-ai' ); ?></span><i><?php esc_html_e( 'Book an appointment', 'studiometa-voice-ai' ); ?></i></div>
                    </div>
                    <p class="smva-own-warn" id="smva-own-warn" role="status" hidden><?php esc_html_e( 'These colors are too close to each other. Some visitors will not be able to read the text.', 'studiometa-voice-ai' ); ?></p>
                    <p class="smva-hint"><?php esc_html_e( 'Automatic follows the theme you chose. Pick a color only where you want your own.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-field">
                    <label><?php esc_html_e( 'Widget Position', 'studiometa-voice-ai' ); ?></label>
                    <select name="smva_widget_position" class="smva-select" id="smva-position-select">
                        <option value="bottom-right" <?php selected( get_option('smva_widget_position','bottom-right'), 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right', 'studiometa-voice-ai' ); ?></option>
                        <option value="bottom-left"  <?php selected( get_option('smva_widget_position','bottom-right'), 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left', 'studiometa-voice-ai' ); ?></option>
                    </select>
                </div>
                <?php $smva_ls_single = in_array( $smva_ls_current, array( 'pill', 'orb' ), true ); ?>
                <div class="smva-field smva-ls-single-only"<?php echo $smva_ls_single ? '' : ' hidden'; ?>>
                    <label><?php esc_html_e( 'Invitation Text', 'studiometa-voice-ai' ); ?> <span>— <?php esc_html_e( 'Pill and Orb', 'studiometa-voice-ai' ); ?></span></label>
                    <input type="text" name="smva_pill_text" class="smva-input" maxlength="40" value="<?php echo esc_attr( get_option( 'smva_pill_text', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Ask me anything', 'studiometa-voice-ai' ); ?>">
                    <p class="smva-hint"><?php esc_html_e( 'The line on the Pill, and the label that appears when a visitor points at the Orb. Leave it empty to use the standard wording in your widget language.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-field smva-ls-single-only"<?php echo $smva_ls_single ? '' : ' hidden'; ?>>
                    <label><?php esc_html_e( 'Opens On', 'studiometa-voice-ai' ); ?> <span>— <?php esc_html_e( 'Pill and Orb', 'studiometa-voice-ai' ); ?></span></label>
                    <select name="smva_default_tab" class="smva-select">
                        <option value="voice" <?php selected( get_option('smva_default_tab','voice'), 'voice' ); ?>><?php esc_html_e( 'Voice', 'studiometa-voice-ai' ); ?></option>
                        <option value="chat"  <?php selected( get_option('smva_default_tab','voice'), 'chat' ); ?>><?php esc_html_e( 'Chat', 'studiometa-voice-ai' ); ?></option>
                    </select>
                    <p class="smva-hint"><?php esc_html_e( 'Which side a visitor sees first. The other styles have a button for each, so they do not need this.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-field">
                    <label><?php esc_html_e( 'Where It Appears', 'studiometa-voice-ai' ); ?></label>
                    <select name="smva_display_mode" class="smva-select">
                        <option value="sitewide"  <?php selected( get_option( 'smva_display_mode', 'sitewide' ), 'sitewide' ); ?>><?php esc_html_e( 'On every page', 'studiometa-voice-ai' ); ?></option>
                        <option value="shortcode" <?php selected( get_option( 'smva_display_mode', 'sitewide' ), 'shortcode' ); ?>><?php esc_html_e( 'Only on pages with the shortcode', 'studiometa-voice-ai' ); ?></option>
                    </select>
                    <p class="smva-hint"><?php esc_html_e( 'For the second choice, add [smva_widget] to each page or post that should have the widget.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-field">
                    <label><?php esc_html_e( 'Offer Sound', 'studiometa-voice-ai' ); ?></label>
                    <input type="hidden" name="smva_tease_sound" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_tease_sound" value="1" <?php checked( get_option( 'smva_tease_sound', '0' ), '1' ); ?>> <?php esc_html_e( 'Play a soft chime when the call offer appears', 'studiometa-voice-ai' ); ?></label>
                    <p class="smva-hint"><?php esc_html_e( 'Off by default. Browsers keep it silent until the visitor has clicked somewhere on the page.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-field">
                    <label><?php esc_html_e( 'Spoken Replies in Chat', 'studiometa-voice-ai' ); ?></label>
                    <input type="hidden" name="smva_chat_speech" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_chat_speech" value="1" <?php checked( get_option( 'smva_chat_speech', '1' ), '1' ); ?>> <?php esc_html_e( 'Show a speaker button so visitors can hear chat replies', 'studiometa-voice-ai' ); ?></label>
                    <p class="smva-hint"><?php esc_html_e( 'Replies are read in the same voice as your calls, only for visitors who turn the speaker on. Needs a plan with voice minutes.', 'studiometa-voice-ai' ); ?></p>
                    <input type="hidden" name="smva_chat_speech_default" value="0"><label class="smva-toggle-label" style="margin-top:8px"><input type="checkbox" name="smva_chat_speech_default" value="1" <?php checked( get_option( 'smva_chat_speech_default', '0' ), '1' ); ?>> <?php esc_html_e( 'Start with the speaker on', 'studiometa-voice-ai' ); ?></label>
                    <p class="smva-hint"><?php esc_html_e( 'Every reply is read aloud until the visitor turns it off with one tap. Their choice is remembered.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-field">
                    <label><?php esc_html_e( 'Spoken Invitation', 'studiometa-voice-ai' ); ?></label>
                    <input type="hidden" name="smva_spoken_invite" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_spoken_invite" value="1" <?php checked( get_option( 'smva_spoken_invite', '0' ), '1' ); ?>> <?php esc_html_e( 'Say a short invitation when the widget offers help', 'studiometa-voice-ai' ); ?></label>
                    <input type="text" name="smva_invite_text" class="smva-input" maxlength="300" style="margin-top:8px" value="<?php echo esc_attr( get_option( 'smva_invite_text', '' ) ); ?>" placeholder="<?php echo esc_attr( get_option( 'smva_greeting', '' ) ); ?>">
                    <?php $smva_invite_url = $this->invite_audio_url(); ?>
                    <p class="smva-hint">
                        <?php
                        /* translators: %s: chosen voice name, e.g. "Aoede" */
                        printf( esc_html__( 'Voice: %s', 'studiometa-voice-ai' ), '<strong>' . esc_html( $this->current_voice_label() ) . '</strong>' );
                        ?>
                        · <a href="?page=smva&tab=agent#smva-voice-card"><?php esc_html_e( 'Change voice', 'studiometa-voice-ai' ); ?></a>
                    </p>
                    <button type="button" class="smva-btn" id="smva-invite-play"><?php esc_html_e( 'Record and listen', 'studiometa-voice-ai' ); ?></button>
                    <span id="smva-invite-status" class="smva-save-msg" aria-live="polite"><?php echo $smva_invite_url ? esc_html__( 'Recorded. Visitors will hear it.', 'studiometa-voice-ai' ) : ''; ?></span>
                    <audio id="smva-invite-audio" controls preload="none" style="margin-top:8px;height:32px;<?php echo $smva_invite_url ? '' : 'display:none'; ?>" src="<?php echo esc_url( $smva_invite_url ); ?>"></audio>
                    <p class="smva-hint"><?php esc_html_e( 'One or two short sentences; empty uses your greeting. It is recorded once in your agent voice and stored on your site, so playing it costs nothing. Said at most once per visit, and only after the visitor has clicked or tapped on the page, since browsers block sound before that.', 'studiometa-voice-ai' ); ?></p>
                </div>
            </div>
        </div>

        <?php
        $smva_fx         = get_option( 'smva_call_effect', 'orb' );
        $smva_fx_choices = array(
            'none'  => array( __( 'No effect', 'studiometa-voice-ai' ), __( 'Only the timer and the call status.', 'studiometa-voice-ai' ) ),
            'orb'   => array( __( 'Glass ball', 'studiometa-voice-ai' ), __( 'A ball in your color with the voice moving inside it.', 'studiometa-voice-ai' ) ),
            'flame' => array( __( 'Soft flame', 'studiometa-voice-ai' ), __( 'Colored light rises from the bottom of the widget with the voice.', 'studiometa-voice-ai' ) ),
        );
        $smva_fx_sliders = array(
            'smva_flame_height'   => array( __( 'Flame height', 'studiometa-voice-ai' ), 50, __( 'Short', 'studiometa-voice-ai' ), __( 'Tall', 'studiometa-voice-ai' ) ),
            'smva_flame_strength' => array( __( 'Effect strength', 'studiometa-voice-ai' ), 70, __( 'Soft', 'studiometa-voice-ai' ), __( 'Strong', 'studiometa-voice-ai' ) ),
        );
        $smva_fx_colors  = array(
            'multi' => __( 'Colorful', 'studiometa-voice-ai' ),
            'brand' => __( 'Your primary color', 'studiometa-voice-ai' ),
            'warm'  => __( 'Warm', 'studiometa-voice-ai' ),
            'cool'  => __( 'Cool', 'studiometa-voice-ai' ),
        );
        ?>
        <div class="smva-card" id="smva-fx-card" style="margin-bottom:16px">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-violet smva-ico-layout"><?php esc_html_e( 'Call Effect', 'studiometa-voice-ai' ); ?></h2>
                <span class="smva-hint-inline"><?php esc_html_e( 'what moves while your agent is talking', 'studiometa-voice-ai' ); ?></span>
            </div>
            <div class="smva-fx-cards" role="radiogroup" aria-label="<?php esc_attr_e( 'Call Effect', 'studiometa-voice-ai' ); ?>">
                <?php foreach ( $smva_fx_choices as $smva_fx_key => $smva_fx_info ) : ?>
                <label class="smva-ls-card smva-fx-card<?php echo $smva_fx_key === $smva_fx ? ' is-on' : ''; ?>">
                    <input type="radio" name="smva_call_effect" value="<?php echo esc_attr( $smva_fx_key ); ?>" <?php checked( $smva_fx, $smva_fx_key ); ?>>
                    <span class="smva-fx-pic smva-fx-<?php echo esc_attr( $smva_fx_key ); ?>" aria-hidden="true"></span>
                    <span class="smva-ls-name"><?php echo esc_html( $smva_fx_info[0] ); ?></span>
                    <span class="smva-ls-desc"><?php echo esc_html( $smva_fx_info[1] ); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <?php $smva_fx_page = '1' === get_option( 'smva_flame_page', '0' ); ?>
            <div class="smva-field" style="margin-top:14px">
                <label class="smva-toggle-label"><input type="checkbox" name="smva_flame_page" value="1" <?php checked( $smva_fx_page ); ?>> <?php esc_html_e( 'Flame along the bottom of the page', 'studiometa-voice-ai' ); ?></label>
                <p class="smva-hint"><?php esc_html_e( 'Works with any effect above, including no effect. Shows while a call is on. Clicks go through it.', 'studiometa-voice-ai' ); ?></p>
            </div>
            <div id="smva-fx-options" class="smva-fx-options"<?php echo 'flame' === $smva_fx || $smva_fx_page ? '' : ' hidden'; ?>>
                <div>
                    <?php foreach ( $smva_fx_sliders as $smva_fx_key => $smva_fx_info ) : ?>
                    <div class="smva-field">
                        <label for="<?php echo esc_attr( $smva_fx_key ); ?>"><?php echo esc_html( $smva_fx_info[0] ); ?> <output id="<?php echo esc_attr( $smva_fx_key ); ?>_out" for="<?php echo esc_attr( $smva_fx_key ); ?>"><?php echo intval( get_option( $smva_fx_key, $smva_fx_info[1] ) ); ?>%</output></label>
                        <input type="range" id="<?php echo esc_attr( $smva_fx_key ); ?>" name="<?php echo esc_attr( $smva_fx_key ); ?>" min="20" max="100" step="5" value="<?php echo intval( get_option( $smva_fx_key, $smva_fx_info[1] ) ); ?>">
                        <span class="smva-fx-ends" aria-hidden="true"><span><?php echo esc_html( $smva_fx_info[2] ); ?></span><span><?php echo esc_html( $smva_fx_info[3] ); ?></span></span>
                    </div>
                    <?php endforeach; ?>
                    <div class="smva-field">
                        <label for="smva_flame_colors"><?php esc_html_e( 'Flame colors', 'studiometa-voice-ai' ); ?></label>
                        <select id="smva_flame_colors" name="smva_flame_colors" class="smva-select">
                            <?php foreach ( $smva_fx_colors as $smva_fx_key => $smva_fx_name ) : ?>
                            <option value="<?php echo esc_attr( $smva_fx_key ); ?>" <?php selected( get_option( 'smva_flame_colors', 'multi' ), $smva_fx_key ); ?>><?php echo esc_html( $smva_fx_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="smva-field" id="smva-fx-dark"<?php echo 'flame' === $smva_fx ? '' : ' style="display:none"'; ?>>
                        <label class="smva-toggle-label"><input type="checkbox" name="smva_flame_dark" value="1" <?php checked( get_option( 'smva_flame_dark', '1' ), '1' ); ?>> <?php esc_html_e( 'Dark widget during a call', 'studiometa-voice-ai' ); ?></label>
                        <p class="smva-hint"><?php esc_html_e( 'The light shows best on dark. Your theme comes back when the call ends.', 'studiometa-voice-ai' ); ?></p>
                    </div>
                </div>
                <div class="smva-fx-stage" id="smva-fx-stage" aria-hidden="true">
                    <i></i><i></i><i></i><i></i>
                    <canvas id="smva-fx-page"></canvas>
                    <div class="smva-fx-mini"><canvas id="smva-fx-widget"></canvas><b><?php esc_html_e( 'Preview', 'studiometa-voice-ai' ); ?></b><span></span></div>
                </div>
            </div>
        </div>

        <div class="smva-card" style="margin-bottom:16px">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-violet smva-ico-image"><?php esc_html_e( 'Agent Logo', 'studiometa-voice-ai' ); ?></h2></div>
            <div class="smva-card-body">
                <div class="smva-field">
                    <label><?php esc_html_e( 'Agent Logo', 'studiometa-voice-ai' ); ?></label>
                    <div style="display:flex;align-items:center;gap:12px;margin-top:6px;">
                        <div id="smva-logo-preview" style="width:52px;height:52px;border-radius:50%;border:2px solid #e5e7eb;overflow:hidden;display:flex;align-items:center;justify-content:center;background:#f9fafb;flex-shrink:0;">
                            <?php $logo = get_option('smva_agent_logo',''); ?>
                            <?php if ($logo) : ?>
                            <img src="<?php echo esc_url($logo); ?>" style="width:100%;height:100%;object-fit:cover;" id="smva-logo-img" />
                            <?php else : ?>
                            <svg id="smva-logo-img" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                            <?php endif; ?>
                        </div>
                        <div style="flex:1">
                            <input type="hidden" name="smva_agent_logo" id="smva_agent_logo" value="<?php echo esc_attr( get_option('smva_agent_logo','') ); ?>">
                            <button type="button" id="smva-logo-upload" class="button smva-btn-ico smva-ico-folder"><?php esc_html_e( 'Choose from Media', 'studiometa-voice-ai' ); ?></button>
                            <?php if ( get_option('smva_agent_logo','') ) : ?>
                            <button type="button" id="smva-logo-remove" class="button" style="margin-left:6px;color:#dc2626;"><?php esc_html_e( 'Remove', 'studiometa-voice-ai' ); ?></button>
                            <?php endif; ?>
                            <p style="margin-top:4px;font-size:12px;color:#6b7280"><?php esc_html_e( 'Square image recommended. Leave empty to use default icon.', 'studiometa-voice-ai' ); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="smva-card" style="margin-bottom:16px">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-violet smva-ico-palette"><?php esc_html_e( 'Widget Theme', 'studiometa-voice-ai' ); ?></h2></div>
            <p class="smva-desc"><?php esc_html_e( 'Choose the visual style of your AI widget.', 'studiometa-voice-ai' ); ?></p>
            <div id="smva-theme-grid" style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:8px">
                <?php
                $current_theme = get_option('smva_widget_theme','classic');
                $themes = [
                    'classic'  => [__('Classic','studiometa-voice-ai'),    '#2563eb', '#2563eb', '#fff',    '#f4f4f5'],
                    'floating' => [__('Floating','studiometa-voice-ai'),   '#2563eb', '#fff',    '#111827', '#f0f0f0'],
                    'soft'     => [__('Soft Round','studiometa-voice-ai'), '#3b82f6', '#fff',    '#111827', '#f0f0f0'],
                    'dark'     => [__('Dark Modern','studiometa-voice-ai'),'#818cf8', '#0f172a', '#e0e7ff', '#ffffff12'],
                    'glass'    => [__('Glass','studiometa-voice-ai'),      '#2563eb', '#dbeafe', '#1e3a8a', '#ffffff80'],
                    'gradient' => [__('Gradient','studiometa-voice-ai'),   '#764ba2', '#667eea', '#fff',    '#f4f4f5'],
                    'aurora'   => [__('Aurora','studiometa-voice-ai'),     '#6366f1', '#1e1b4b', '#f8fafc', '#ffffff14'],
                    'minimal'  => [__('Minimal','studiometa-voice-ai'),    '#1c1917', '#ffffff', '#1c1917', '#f5f5f4'],
                ];
                foreach ($themes as $key => $info ) :
                    $is_active = $current_theme === $key;
                    $is_dark   = in_array( $key, array( 'dark', 'aurora' ), true );
                    $border = $is_active ? '2px solid #2563eb' : '1.5px solid #e2e8f0';
                    $bg = $is_active ? '#eff6ff' : '#fff';
                ?>
                <div class="smva-theme-card" data-theme="<?php echo esc_attr($key); ?>"
                     style="border-radius:12px;padding:10px;cursor:pointer;text-align:center;transition:all .15s;border:<?php echo esc_attr( $border ); ?>;background:<?php echo esc_attr( $bg ); ?>">
                    <?php /* Mini widget preview */ ?>
                    <div style="width:100%;border-radius:8px;overflow:hidden;margin-bottom:8px;border:0.5px solid rgba(0,0,0,.08)">
                        <div style="padding:6px 8px;background:<?php echo esc_attr($info[2]); ?>;display:flex;align-items:center;gap:4px">
                            <div style="width:14px;height:14px;border-radius:50%;background:rgba(255,255,255,.25)"></div>
                            <div style="flex:1">
                                <div style="height:4px;border-radius:2px;background:<?php echo esc_attr($info[3]); ?>;opacity:.8;width:60%;margin-bottom:2px"></div>
                                <div style="height:3px;border-radius:2px;background:<?php echo esc_attr($info[3]); ?>;opacity:.4;width:35%"></div>
                            </div>
                        </div>
                        <div style="padding:6px 8px;background:<?php echo $is_dark?'#1e293b':'#f9fafb'; ?>;display:flex;flex-direction:column;gap:3px">
                            <div style="background:<?php echo esc_attr($info[4]); ?>;border-radius:5px 5px 5px 1px;padding:3px 6px;font-size:8px;color:<?php echo $is_dark?'#e2e8f0':'#374151'; ?>;align-self:flex-start;max-width:80%"><?php esc_html_e( 'Hello!', 'studiometa-voice-ai' ); ?></div>
                            <div style="background:<?php echo esc_attr($info[1]); ?>;border-radius:5px 5px 1px 5px;padding:3px 6px;font-size:8px;color:#fff;align-self:flex-end;max-width:70%"><?php esc_html_e( 'Hi there', 'studiometa-voice-ai' ); ?></div>
                        </div>
                        <div style="padding:4px 6px;background:<?php echo $is_dark?'#0f172a':'#fff'; ?>;display:flex;gap:3px;border-top:0.5px solid <?php echo $is_dark?'rgba(255,255,255,.06)':'#f0f0f0'; ?>">
                            <div style="flex:1;height:12px;background:<?php echo $is_dark?'rgba(255,255,255,.06)':'#f3f4f6'; ?>;border-radius:4px"></div>
                            <div style="width:14px;height:12px;background:<?php echo esc_attr($info[1]); ?>;border-radius:3px"></div>
                        </div>
                    </div>
                    <div style="font-size:11px;font-weight:500;color:#374151"><?php echo esc_html($info[0]); ?></div>
                    <div class="smva-theme-check" style="font-size:10px;color:#2563eb;margin-top:2px;<?php echo $is_active?'':'display:none'; ?>">✓ <?php esc_html_e( 'Selected', 'studiometa-voice-ai' ); ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <input type="hidden" name="smva_widget_theme" id="smva_widget_theme" value="<?php echo esc_attr(get_option('smva_widget_theme','classic')); ?>">
        </div>

        <div class="smva-card">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-amber smva-ico-mic"><?php esc_html_e( 'Voice & Chat', 'studiometa-voice-ai' ); ?></h2></div>
            <div class="smva-form-grid">


                <div class="smva-field">
                    <label><?php esc_html_e( 'Enabled Modes', 'studiometa-voice-ai' ); ?></label>
                    <div style="display:flex;gap:16px;margin-top:4px">
                        <label class="smva-toggle-label"><input type="checkbox" name="smva_voice_enabled" value="1" <?php checked( get_option('smva_voice_enabled','1'), '1' ); ?>> <i class="smva-ico smva-ico-mic" aria-hidden="true"></i> <?php esc_html_e( 'Voice', 'studiometa-voice-ai' ); ?></label>
                        <label class="smva-toggle-label"><input type="checkbox" name="smva_chat_enabled"  value="1" <?php checked( get_option('smva_chat_enabled','1'),  '1' ); ?>> <i class="smva-ico smva-ico-chat" aria-hidden="true"></i> <?php esc_html_e( 'Chat', 'studiometa-voice-ai' ); ?></label>
                    </div>
                </div>

            </div>
        </div>

        <div class="smva-card" style="margin-top:16px">
            <div class="smva-card-header"><h2 class="smva-card-title smva-tone-amber smva-ico-zap"><?php esc_html_e( 'Performance', 'studiometa-voice-ai' ); ?></h2></div>
            <div class="smva-form-grid">
                <div class="smva-field">
                    <label><?php esc_html_e( 'Frontend Loading', 'studiometa-voice-ai' ); ?></label>
                    <input type="hidden" name="smva_lazy_load_widget" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_lazy_load_widget" value="1" <?php checked( get_option('smva_lazy_load_widget','1'), '1' ); ?>> <?php esc_html_e( 'Load the widget after the page', 'studiometa-voice-ai' ); ?></label>
                    <p class="smva-hint"><?php esc_html_e( 'The widget is downloaded once your page has finished loading, so it never slows the page down. The chat button appears a moment later. Turn this off to load it with the page.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-field">
                    <label><?php esc_html_e( 'Event Debug Log', 'studiometa-voice-ai' ); ?></label>
                    <input type="hidden" name="smva_debug_events" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_debug_events" value="1" <?php checked( get_option('smva_debug_events','1'), '1' ); ?>> <?php esc_html_e( 'Keep recent plugin events', 'studiometa-voice-ai' ); ?></label>
                    <p class="smva-hint"><?php esc_html_e( 'Stores last 50 non-sensitive plugin events for troubleshooting.', 'studiometa-voice-ai' ); ?></p>
                </div>
            </div>
        </div>

        <div class="smva-card" style="margin-top:16px">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-green smva-ico-shield"><?php esc_html_e( 'Privacy', 'studiometa-voice-ai' ); ?></h2>
                <span class="smva-hint-inline"><?php esc_html_e( 'what is kept, and what visitors are told', 'studiometa-voice-ai' ); ?></span>
            </div>
            <div class="smva-form-grid">
                <div class="smva-field">
                    <label><?php esc_html_e( 'Call Audio', 'studiometa-voice-ai' ); ?></label>
                    <input type="hidden" name="smva_record_audio" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_record_audio" value="1" <?php checked( get_option('smva_record_audio','0'), '1' ); ?>> <?php esc_html_e( 'Save call audio', 'studiometa-voice-ai' ); ?></label>
                    <p class="smva-hint"><?php esc_html_e( 'Off by default. When on, each voice call is kept as audio for 30 days so you can play it back under Voice Summary. When off, no audio is kept — you still get the written transcript (kept 90 days) and the AI summary. Leave it off if callers may share health or other sensitive details.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-field">
                    <label><?php esc_html_e( 'Recording Notice', 'studiometa-voice-ai' ); ?></label>
                    <input type="hidden" name="smva_recording_notice" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_recording_notice" value="1" <?php checked( get_option('smva_recording_notice','1'), '1' ); ?>> <?php esc_html_e( 'Show a recording notice on the voice tab', 'studiometa-voice-ai' ); ?></label>
                    <p class="smva-hint"><?php esc_html_e( 'Tells the visitor, in their own language and before they start a call, that the call is transcribed — and recorded, when Save call audio is on. Some places require everyone in a conversation to be told before recording begins — if you turn this off, disclose it somewhere else on your site.', 'studiometa-voice-ai' ); ?></p>
                </div>
            </div>
        </div>

        <div class="smva-card">
            <div class="smva-card-header">
                <h2 class="smva-card-title smva-tone-amber smva-ico-timer"><?php esc_html_e( 'Call Limits', 'studiometa-voice-ai' ); ?></h2>
                <span class="smva-hint-inline"><?php esc_html_e( 'prevent abuse', 'studiometa-voice-ai' ); ?></span>
            </div>
            <div class="smva-limits-grid">
                <div class="smva-limit-item">
                    <div class="smva-limit-header">
                        <label class="smva-limit-label"><?php esc_html_e( 'Max Call Duration', 'studiometa-voice-ai' ); ?></label>
                        <span class="smva-limit-unit"><?php esc_html_e( 'minutes · 0 = off', 'studiometa-voice-ai' ); ?></span>
                    </div>
                    <div class="smva-limit-ctrl">
                        <button type="button" class="smva-lim-btn" onclick="smvaLimStep('smva_max_call_duration',-1)">&minus;</button>
                        <input type="number" name="smva_max_call_duration" id="smva_max_call_duration" class="smva-lim-input" min="0" max="60" value="<?php echo intval( get_option('smva_max_call_duration',10) ); ?>">
                        <button type="button" class="smva-lim-btn" onclick="smvaLimStep('smva_max_call_duration',1)">+</button>
                    </div>
                    <p class="smva-hint"><?php esc_html_e( 'Auto-disconnect after this many minutes.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-limit-item">
                    <div class="smva-limit-header">
                        <label class="smva-limit-label"><?php esc_html_e( 'Silence Timeout', 'studiometa-voice-ai' ); ?></label>
                        <span class="smva-limit-unit"><?php esc_html_e( 'seconds · 0 = off', 'studiometa-voice-ai' ); ?></span>
                    </div>
                    <div class="smva-limit-ctrl">
                        <button type="button" class="smva-lim-btn" onclick="smvaLimStep('smva_silence_timeout',-5)">&minus;</button>
                        <input type="number" name="smva_silence_timeout" id="smva_silence_timeout" class="smva-lim-input" min="0" max="300" value="<?php echo intval( get_option('smva_silence_timeout',60) ); ?>">
                        <button type="button" class="smva-lim-btn" onclick="smvaLimStep('smva_silence_timeout',5)">+</button>
                    </div>
                    <p class="smva-hint"><?php esc_html_e( 'Auto-disconnect after this many seconds of silence.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <div class="smva-limit-item">
                    <div class="smva-limit-header">
                        <label class="smva-limit-label"><?php esc_html_e( 'Call Cooldown', 'studiometa-voice-ai' ); ?></label>
                        <span class="smva-limit-unit"><?php esc_html_e( 'seconds · 0 = off', 'studiometa-voice-ai' ); ?></span>
                    </div>
                    <div class="smva-limit-ctrl">
                        <button type="button" class="smva-lim-btn" onclick="smvaLimStep('smva_call_cooldown',-10)">&minus;</button>
                        <input type="number" name="smva_call_cooldown" id="smva_call_cooldown" class="smva-lim-input" min="0" max="3600" value="<?php echo intval( get_option('smva_call_cooldown',30) ); ?>">
                        <button type="button" class="smva-lim-btn" onclick="smvaLimStep('smva_call_cooldown',10)">+</button>
                    </div>
                    <p class="smva-hint"><?php esc_html_e( 'Minimum wait between calls to prevent abuse.', 'studiometa-voice-ai' ); ?></p>
                </div>
            </div>


            <div class="smva-card-footer">
                <span class="smva-hint"><?php esc_html_e( 'Changes are saved automatically.', 'studiometa-voice-ai' ); ?></span>
                <button type="button" class="smva-btn smva-btn-primary" id="smva-widget-retry" style="display:none"><?php esc_html_e( 'Try again', 'studiometa-voice-ai' ); ?></button>
                <span id="smva-widget-save-msg" class="smva-save-msg" role="status" aria-live="polite"></span>
            </div>
        </div>

    </form>

    <div class="smva-card" style="margin-top:16px">
        <div class="smva-card-header"><h2 class="smva-card-title smva-tone-violet smva-ico-code"><?php esc_html_e( 'Embed', 'studiometa-voice-ai' ); ?></h2></div>
        <p class="smva-desc"><?php esc_html_e( 'The widget shows on every page unless "Where It Appears" above is set to shortcode only. Use this shortcode to place it on chosen pages.', 'studiometa-voice-ai' ); ?></p>
        <div style="display:flex;align-items:center;gap:12px">
            <code class="smva-code" onclick="navigator.clipboard.writeText('[smva_widget]');this.textContent='<?php echo esc_js( __( 'Copied!', 'studiometa-voice-ai' ) ); ?>';setTimeout(()=>this.textContent='[smva_widget]',2000)">[smva_widget]</code>
            <span class="smva-hint"><?php esc_html_e( 'Click to copy', 'studiometa-voice-ai' ); ?></span>
        </div>
    </div>

    <?php // ── AUTOMATION TAB ───────────────────────────────────────────── ?>
    <?php elseif ( $active_tab === 'automation' ) :
        $license_key    = get_option( 'smva_license_key', '' );
        $internal_token = get_option( 'smva_internal_token', '' );
        $smva_agent_cfg = $this->get_agent_config();
        $adata          = $smva_agent_cfg['agent'];
        $tools_raw = $adata['agent_tools'] ?? [];
        $tools     = is_array($tools_raw) ? json_encode($tools_raw) : ($tools_raw ?: '[]');
        $tools_arr = json_decode( $tools, true ) ?: array();
        $webhook   = $adata['webhook_url'] ?? '';
    ?>
    <?php $this->render_agent_load_notice( $smva_agent_cfg ); ?>

    <div class="smva-card">
        <div class="smva-card-header">
            <h2 class="smva-card-title smva-tone-amber smva-ico-plug"><?php esc_html_e( 'Automation Webhook', 'studiometa-voice-ai' ); ?></h2>
            <span class="smva-badge" style="background:#e0f2fe;color:#0369a1"><?php esc_html_e( 'Agentic', 'studiometa-voice-ai' ); ?></span>
        </div>
        <p class="smva-desc"><?php esc_html_e( 'Connect your AI agent to any automation platform (n8n, Make, Zapier). When the agent needs to take an action, it will call your webhook URL and wait for a result.', 'studiometa-voice-ai' ); ?></p>
        <div class="smva-field smva-field-full" style="margin-bottom:12px">
            <label><?php esc_html_e( 'Webhook URL', 'studiometa-voice-ai' ); ?> — <span style="color:#9ca3af;font-weight:400"><?php esc_html_e( 'your n8n / Make / Zapier webhook', 'studiometa-voice-ai' ); ?></span></label>
            <input type="text" id="smva-webhook-url" class="smva-input" placeholder="https://your-n8n.io/webhook/your-unique-path" value="<?php echo esc_attr($webhook); ?>">
        </div>
        <div class="smva-info-box" style="margin-bottom:12px">
            <?php esc_html_e( 'Your webhook receives:', 'studiometa-voice-ai' ); ?> <code>tool_name</code>, <code>arguments</code>, <code>license_key</code>, <code>session_id</code>. <?php esc_html_e( 'Return:', 'studiometa-voice-ai' ); ?> <code>{"result": "your response"}</code>
        </div>
        <div class="smva-card-footer">
            <button type="button" id="smva-save-webhook-btn" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save Webhook URL', 'studiometa-voice-ai' ); ?></button>
            <span id="smva-webhook-msg" class="smva-save-msg"></span>
        </div>
    </div>

    <div class="smva-card" style="margin-top:16px">
        <div class="smva-card-header"><h2 class="smva-card-title smva-tone-amber smva-ico-wrench"><?php esc_html_e( 'Agent Tools', 'studiometa-voice-ai' ); ?></h2></div>
        <p class="smva-desc"><?php esc_html_e( 'Define what actions your agent can perform. Each tool triggers your webhook with the tool name and collected parameters.', 'studiometa-voice-ai' ); ?></p>

        <div id="smva-tools-list">
            <?php if ( empty($tools_arr) ) : ?>
            <p style="color:#9ca3af;font-size:13px;text-align:center;padding:16px 0"><?php esc_html_e( 'No tools defined yet. Add a tool below.', 'studiometa-voice-ai' ); ?></p>
            <?php else : ?>
            <?php foreach ( $tools_arr as $i => $tool ) : ?>
            <div class="smva-tool-item" style="background:#f9fafb;border-radius:8px;padding:12px;margin-bottom:8px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">
                    <code style="font-size:13px;font-weight:600"><?php echo esc_html($tool['name'] ?? ''); ?></code>
                    <div style="display:flex;gap:6px">
                        <button type="button" class="smva-btn" style="padding:4px 10px;font-size:12px;flex:none;background:#e0f2fe;color:#0369a1" onclick="smvaEditTool(<?php echo (int) $i; ?>)"><?php esc_html_e( 'Edit', 'studiometa-voice-ai' ); ?></button>
                        <button type="button" class="smva-btn smva-btn-danger" style="padding:4px 10px;font-size:12px;flex:none" onclick="smvaRemoveTool(<?php echo (int) $i; ?>)"><?php esc_html_e( 'Remove', 'studiometa-voice-ai' ); ?></button>
                    </div>
                </div>
                <div style="font-size:12px;color:#6b7280"><?php echo esc_html($tool['description'] ?? ''); ?></div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div style="margin-top:12px;text-align:center">
            <button type="button" id="smva-add-tool-btn" class="smva-btn smva-btn-primary" style="flex:none"><?php esc_html_e( 'Add Tool +', 'studiometa-voice-ai' ); ?></button>
        </div>

        <!-- Add Tool Modal -->
        <div id="smva-tool-modal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.5);z-index:999999;align-items:center;justify-content:center">
            <div style="background:#fff;border-radius:14px;padding:28px;width:560px;max-width:95vw;box-shadow:0 20px 60px rgba(0,0,0,.2)">
                <h2 style="font-size:18px;font-weight:700;margin:0 0 20px;text-align:center" id="smva-modal-title"><?php esc_html_e( 'Add Tool', 'studiometa-voice-ai' ); ?></h2>
                <div class="smva-field smva-field-full" style="margin-bottom:14px">
                    <label style="text-align:right;display:block"><?php esc_html_e( 'Tool Name', 'studiometa-voice-ai' ); ?> <span style="color:#9ca3af;font-weight:400">(<?php esc_html_e( 'lowercase, no spaces', 'studiometa-voice-ai' ); ?>)</span></label>
                    <input type="text" id="smva-tool-name" class="smva-input" placeholder="<?php esc_attr_e( 'e.g. book_appointment', 'studiometa-voice-ai' ); ?>">
                </div>
                <div class="smva-field smva-field-full" style="margin-bottom:14px">
                    <label style="text-align:right;display:block"><?php esc_html_e( 'Description', 'studiometa-voice-ai' ); ?> <span style="color:#9ca3af;font-weight:400">(<?php esc_html_e( 'tell the agent when to use this tool', 'studiometa-voice-ai' ); ?>)</span></label>
                    <textarea id="smva-tool-desc" class="smva-textarea" rows="3" placeholder="<?php esc_attr_e( 'Use this tool to book, update, or cancel an appointment...', 'studiometa-voice-ai' ); ?>"></textarea>
                </div>
                <div class="smva-field smva-field-full" style="margin-bottom:14px">
                    <label style="text-align:right;display:block"><?php esc_html_e( 'Thinking Message', 'studiometa-voice-ai' ); ?> <span style="color:#9ca3af;font-weight:400">(<?php esc_html_e( 'shown while processing', 'studiometa-voice-ai' ); ?>)</span></label>
                    <input type="text" id="smva-tool-thinking" class="smva-input" placeholder="<?php esc_attr_e( 'Let me check availability...', 'studiometa-voice-ai' ); ?>">
                </div>
                <div class="smva-field smva-field-full" style="margin-bottom:6px">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
                        <label style="margin:0"><?php esc_html_e( 'Parameters', 'studiometa-voice-ai' ); ?></label>
                        <button type="button" id="smva-add-param-btn" class="smva-btn" style="background:#e0f2fe;color:#0369a1;padding:4px 12px;font-size:12px;flex:none"><?php esc_html_e( 'Add Parameter +', 'studiometa-voice-ai' ); ?></button>
                    </div>
                    <div id="smva-params-list"></div>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px">
                    <button type="button" id="smva-save-tool-btn" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save Tool', 'studiometa-voice-ai' ); ?></button>
                    <button type="button" id="smva-cancel-tool-btn" class="smva-btn" style="background:#f3f4f6;color:#374151"><?php esc_html_e( 'Cancel', 'studiometa-voice-ai' ); ?></button>
                </div>
            </div>
        </div>

        <input type="hidden" id="smva-tools-json" value="<?php echo esc_attr($tools); ?>">
        <div class="smva-card-footer" style="margin-top:12px">
            <button type="button" id="smva-save-tools-btn" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save & Sync Tools', 'studiometa-voice-ai' ); ?></button>
            <span id="smva-tools-msg" class="smva-save-msg"></span>
        </div>
    </div>

    <?php
    // Email a Caller. "Recognise returning callers" used to sit in this card
    // because the backend saves the two together; it is a phone setting, so it
    // now lives on the Phone card (Integrations) and saves through
    // ajax_caller_memory_save, which sends these documents back unchanged.
    $smva_info_docs_json = get_option( 'smva_info_documents', '[]' );
    $smva_info_docs_arr  = json_decode( $smva_info_docs_json, true );
    if ( ! is_array( $smva_info_docs_arr ) ) {
        $smva_info_docs_arr = array();
    }
    ?>
    <div class="smva-card" style="margin-top:16px">
        <div class="smva-card-header"><h2 class="smva-card-title smva-tone-amber smva-ico-mail"><?php esc_html_e( 'Email a Caller', 'studiometa-voice-ai' ); ?></h2></div>
        <p class="smva-desc"><?php esc_html_e( 'Write the things your agent is allowed to email someone who asks for them on a call — a price list, a brochure, your opening hours. The agent will only ever offer what you list here, and it will never claim it sent something unless it actually went out.', 'studiometa-voice-ai' ); ?></p>

        <div id="smva-infodoc-list"></div>

        <div style="margin-top:12px;text-align:center">
            <button type="button" id="smva-infodoc-add" class="smva-btn smva-btn-primary" style="flex:none"><?php esc_html_e( 'Add Document +', 'studiometa-voice-ai' ); ?></button>
        </div>

        <!-- Add / Edit Document Modal -->
        <div id="smva-infodoc-modal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.5);z-index:999999;align-items:center;justify-content:center">
            <div style="background:#fff;border-radius:14px;padding:28px;width:600px;max-width:95vw;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.2)">
                <h2 style="font-size:18px;font-weight:700;margin:0 0 20px;text-align:center" id="smva-infodoc-modal-title"><?php esc_html_e( 'Add Document', 'studiometa-voice-ai' ); ?></h2>
                <div class="smva-field smva-field-full" style="margin-bottom:14px">
                    <label style="text-align:right;display:block"><?php esc_html_e( 'Title', 'studiometa-voice-ai' ); ?> <span style="color:#9ca3af;font-weight:400">(<?php esc_html_e( 'the agent says this out loud', 'studiometa-voice-ai' ); ?>)</span></label>
                    <input type="text" id="smva-infodoc-title" class="smva-input" placeholder="<?php esc_attr_e( 'e.g. Price list', 'studiometa-voice-ai' ); ?>">
                </div>
                <div class="smva-field smva-field-full" style="margin-bottom:14px">
                    <label style="text-align:right;display:block"><?php esc_html_e( 'Also matches', 'studiometa-voice-ai' ); ?> <span style="color:#9ca3af;font-weight:400">(<?php esc_html_e( 'comma separated — other ways callers ask for this', 'studiometa-voice-ai' ); ?>)</span></label>
                    <input type="text" id="smva-infodoc-keywords" class="smva-input" placeholder="<?php esc_attr_e( 'pricing, cost, how much, rates', 'studiometa-voice-ai' ); ?>">
                </div>
                <div class="smva-field smva-field-full" style="margin-bottom:6px">
                    <label style="text-align:right;display:block"><?php esc_html_e( 'What to send', 'studiometa-voice-ai' ); ?> <span style="color:#9ca3af;font-weight:400">(<?php esc_html_e( 'plain text — line breaks are kept', 'studiometa-voice-ai' ); ?>)</span></label>
                    <textarea id="smva-infodoc-body" class="smva-textarea" rows="10" placeholder="<?php echo esc_attr( __( 'Starter — $39/month', 'studiometa-voice-ai' ) . "\n" . __( '100 minutes included', 'studiometa-voice-ai' ) . "\n\n" . __( 'Pro — $79/month', 'studiometa-voice-ai' ) . "\n" . __( '300 minutes included', 'studiometa-voice-ai' ) ); ?>"></textarea>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px">
                    <button type="button" id="smva-infodoc-modal-save" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save Document', 'studiometa-voice-ai' ); ?></button>
                    <button type="button" id="smva-infodoc-modal-cancel" class="smva-btn" style="background:#f3f4f6;color:#374151"><?php esc_html_e( 'Cancel', 'studiometa-voice-ai' ); ?></button>
                </div>
            </div>
        </div>

        <input type="hidden" id="smva-infodoc-json" value="<?php echo esc_attr( wp_json_encode( $smva_info_docs_arr ) ); ?>">
        <div class="smva-card-footer" style="margin-top:12px">
            <button type="button" id="smva-infodoc-save" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save', 'studiometa-voice-ai' ); ?></button>
            <span id="smva-infodoc-msg" class="smva-save-msg"></span>
        </div>
    </div>

    <?php elseif ( $active_tab === 'history' ) : ?>

    <div class="smva-card">
        <div class="smva-card-header">
            <h2 class="smva-card-title smva-tone-blue smva-ico-chat"><?php esc_html_e( 'Chat History', 'studiometa-voice-ai' ); ?></h2>
            <div style="display:flex;gap:8px;align-items:center">
                <input type="text" id="smva-history-search" placeholder="<?php esc_attr_e( 'Search...', 'studiometa-voice-ai' ); ?>" style="border:1px solid #e2e8f0;border-radius:8px;padding:6px 12px;font-size:13px;width:200px">
                <button id="smva-history-refresh" class="smva-btn smva-btn-secondary" style="padding:6px 14px;font-size:13px">↻ <?php esc_html_e( 'Refresh', 'studiometa-voice-ai' ); ?></button>
            </div>
        </div>
        <p class="smva-desc"><?php esc_html_e( 'All chat conversations from your AI widget.', 'studiometa-voice-ai' ); ?></p>
        <div id="smva-history-loading" style="text-align:center;padding:40px;color:#9ca3af"><?php esc_html_e( 'Loading...', 'studiometa-voice-ai' ); ?></div>
        <div id="smva-history-empty" style="display:none;text-align:center;padding:40px;color:#9ca3af"><?php esc_html_e( 'No chat history yet.', 'studiometa-voice-ai' ); ?></div>
        <div id="smva-history-list" style="display:none;flex-direction:column;gap:12px;margin-top:8px"></div>
    </div>





<?php elseif ( $active_tab === 'health' ) : ?>
<div class="smva-card">
    <div class="smva-card-header">
        <h2 class="smva-card-title smva-tone-green smva-ico-pulse"><?php esc_html_e( 'Health Check', 'studiometa-voice-ai' ); ?></h2>
        <button type="button" class="smva-btn smva-btn-primary" id="smva-run-health"><?php esc_html_e( 'Run Check', 'studiometa-voice-ai' ); ?></button>
    </div>
    <p class="smva-desc"><?php esc_html_e( 'Checks plugin configuration, license/quota API connectivity, and WebSocket configuration. Browser microphone playback still needs a frontend test.', 'studiometa-voice-ai' ); ?></p>
    <div id="smva-health-results" style="display:grid;gap:10px;margin-top:14px">
        <div style="padding:14px;border:1px solid #e5e7eb;border-radius:12px;color:#64748b"><?php esc_html_e( 'Click Run Check to start.', 'studiometa-voice-ai' ); ?></div>
    </div>
</div>
<div class="smva-card" style="margin-top:16px">
    <div class="smva-card-header">
        <h2 class="smva-card-title smva-tone-green smva-ico-list"><?php esc_html_e( 'Recent Plugin Events', 'studiometa-voice-ai' ); ?></h2>
        <div style="display:flex;gap:8px"><button type="button" class="smva-btn" id="smva-refresh-logs"><?php esc_html_e( 'Refresh', 'studiometa-voice-ai' ); ?></button><button type="button" class="smva-btn" id="smva-clear-logs"><?php esc_html_e( 'Clear', 'studiometa-voice-ai' ); ?></button></div>
    </div>
    <div id="smva-event-logs" style="display:grid;gap:8px;margin-top:10px"></div>
</div>


<?php
// Feedback. Lives at the end of the Health tab because that is where someone
// goes when something is wrong -- the moment they most want to tell us.
$smva_fb_diag = array(
    __( 'Plugin version', 'studiometa-voice-ai' ) => SMVA_VERSION,
    __( 'WordPress version', 'studiometa-voice-ai' ) => get_bloginfo( 'version' ),
    __( 'PHP version', 'studiometa-voice-ai' ) => PHP_VERSION,
    __( 'Site address', 'studiometa-voice-ai' ) => get_site_url(),
    __( 'Site language', 'studiometa-voice-ai' ) => get_locale(),
    __( 'Plan', 'studiometa-voice-ai' ) => get_option( 'smva_plan', '' ) ?: '-',
);
?>
<div class="smva-card" style="margin-top:16px">
    <div class="smva-card-header">
        <h2 class="smva-card-title smva-tone-blue smva-ico-chat"><?php esc_html_e( 'Send Feedback', 'studiometa-voice-ai' ); ?></h2>
    </div>
    <p class="smva-desc"><?php esc_html_e( 'Found something broken, or thought of something missing? This goes straight to the people who build the plugin.', 'studiometa-voice-ai' ); ?></p>

    <div class="smva-fb-grid">
        <div class="smva-field">
            <label for="smva-fb-type"><?php esc_html_e( 'What is this about?', 'studiometa-voice-ai' ); ?></label>
            <select id="smva-fb-type" class="smva-select">
                <option value="bug"><?php esc_html_e( 'Something is not working', 'studiometa-voice-ai' ); ?></option>
                <option value="suggestion"><?php esc_html_e( 'An idea or request', 'studiometa-voice-ai' ); ?></option>
                <option value="question"><?php esc_html_e( 'A question', 'studiometa-voice-ai' ); ?></option>
            </select>
        </div>
        <div class="smva-field">
            <label for="smva-fb-email"><?php esc_html_e( 'Your email, if you would like a reply', 'studiometa-voice-ai' ); ?></label>
            <input type="email" id="smva-fb-email" class="smva-int-token-input" value="<?php echo esc_attr( get_option( 'admin_email', '' ) ); ?>">
        </div>
    </div>

    <div class="smva-field smva-field-full" style="margin-top:14px">
        <label for="smva-fb-message"><?php esc_html_e( 'Your message', 'studiometa-voice-ai' ); ?></label>
        <textarea id="smva-fb-message" class="smva-textarea" rows="5" maxlength="5000" placeholder="<?php esc_attr_e( 'What happened, and what did you expect instead? For an idea, what would you like to be able to do?', 'studiometa-voice-ai' ); ?>"></textarea>
    </div>

    <label class="smva-transfer-toggle" style="margin-top:12px">
        <input type="checkbox" id="smva-fb-diag" checked>
        <span><?php esc_html_e( 'Include technical details (recommended — most bugs cannot be traced without them)', 'studiometa-voice-ai' ); ?></span>
    </label>
    <div class="smva-fb-diag-list" id="smva-fb-diag-list">
        <?php foreach ( $smva_fb_diag as $smva_fb_k => $smva_fb_v ) : ?>
            <div><span><?php echo esc_html( $smva_fb_k ); ?>:</span> <code><?php echo esc_html( $smva_fb_v ); ?></code></div>
        <?php endforeach; ?>
        <p class="smva-field-hint"><?php esc_html_e( 'Exactly this, and nothing else. No customer data, no conversations, no recordings.', 'studiometa-voice-ai' ); ?></p>
    </div>

    <div class="smva-card-footer">
        <button type="button" class="smva-btn smva-btn-primary" id="smva-fb-send">
            <span class="smva-fb-label"><?php esc_html_e( 'Send Feedback', 'studiometa-voice-ai' ); ?></span>
            <span class="smva-fb-spinner smva-hidden"><?php esc_html_e( 'Sending...', 'studiometa-voice-ai' ); ?></span>
        </button>
        <span id="smva-fb-msg" class="smva-int-msg"></span>
    </div>
</div>

<?php elseif ( $active_tab === 'voice_summary' ) : ?>
<div class="smva-card">
    <div class="smva-card-header"><h2 class="smva-card-title smva-tone-blue smva-ico-wave"><?php esc_html_e( 'Voice Summary', 'studiometa-voice-ai' ); ?></h2></div>
    <p class="smva-desc"><?php esc_html_e( 'Review voice sessions, play recordings, and generate AI summaries of what was discussed.', 'studiometa-voice-ai' ); ?></p>
    <div class="smva-vs-filter-row">
        <label><?php esc_html_e( 'From', 'studiometa-voice-ai' ); ?> <input type="date" id="smva-vs-date-from" class="smva-input" /></label>
        <label><?php esc_html_e( 'To', 'studiometa-voice-ai' ); ?> <input type="date" id="smva-vs-date-to" class="smva-input" /></label>
        <button type="button" class="smva-btn smva-btn-primary" id="smva-vs-search-btn"><?php esc_html_e( 'Search', 'studiometa-voice-ai' ); ?></button>
        <span id="smva-vs-timezone-label" class="smva-hint-inline"></span>
        <span id="smva-vs-range-label" class="smva-hint-inline"></span>
    </div>
    <table class="smva-table smva-vs-table">
        <thead><tr><th><?php esc_html_e( 'Date', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Duration', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Turns', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Summary', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Actions', 'studiometa-voice-ai' ); ?></th></tr></thead>
        <tbody id="smva-vs-tbody"><tr><td colspan="5" style="text-align:center;padding:20px;"><?php esc_html_e( 'Click Search to load sessions.', 'studiometa-voice-ai' ); ?></td></tr></tbody>
    </table>
    <div id="smva-vs-pagination"></div>
</div>

<div id="smva-vs-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:99999;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:16px;width:min(90vw,720px);max-height:85vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 64px rgba(0,0,0,.2)">
        <div style="display:flex;justify-content:space-between;align-items:center;padding:20px 24px;border-bottom:1px solid var(--smva-border)">
            <h2 id="smva-vs-modal-title" style="margin:0;font-size:16px;font-weight:700;color:var(--smva-text)"><?php esc_html_e( 'Session Transcript', 'studiometa-voice-ai' ); ?></h2>
            <button type="button" id="smva-vs-modal-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--smva-text-3);line-height:1">&times;</button>
        </div>
        <div style="padding:24px;overflow-y:auto;flex:1">
            <div style="margin-bottom:16px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
                    <strong style="font-size:13px;color:var(--smva-text)"><?php esc_html_e( 'AI Summary', 'studiometa-voice-ai' ); ?></strong>
                    <button type="button" class="smva-btn smva-btn-sm" id="smva-vs-summarize-btn"><?php esc_html_e( 'Generate Summary', 'studiometa-voice-ai' ); ?></button>
                </div>
                <div id="smva-vs-summary-text" style="background:var(--smva-bg);border-left:4px solid var(--smva-primary);padding:10px 14px;border-radius:0 8px 8px 0;font-size:13px;line-height:1.6;min-height:40px;color:var(--smva-text-2)"><em><?php esc_html_e( 'No summary yet.', 'studiometa-voice-ai' ); ?></em></div>
            </div>
            <hr style="border:none;border-top:1px solid var(--smva-border);margin:16px 0" />
            <div id="smva-vs-transcript-body"><p><?php esc_html_e( 'Loading...', 'studiometa-voice-ai' ); ?></p></div>
        </div>
    </div>
</div>
<?php elseif ( $active_tab === 'leads' ) : ?>
<form id="smva-leads-settings-form">
    <div class="smva-card" style="margin-bottom:16px">
        <div class="smva-card-header">
            <h2 class="smva-card-title smva-tone-amber smva-ico-mail"><?php esc_html_e( 'Lead Notifications', 'studiometa-voice-ai' ); ?></h2>
            <span class="smva-hint-inline"><?php esc_html_e( 'email me new leads', 'studiometa-voice-ai' ); ?></span>
        </div>
        <div class="smva-form-grid">
            <div class="smva-field">
                <label><?php esc_html_e( 'Email Alerts', 'studiometa-voice-ai' ); ?></label>
                <input type="hidden" name="smva_lead_email_notify" value="0"><label class="smva-toggle-label"><input type="checkbox" name="smva_lead_email_notify" value="1" <?php checked( get_option('smva_lead_email_notify','1'), '1' ); ?>> <?php esc_html_e( 'Email me when a new lead comes in', 'studiometa-voice-ai' ); ?></label>
                <p class="smva-hint"><?php esc_html_e( 'Sent the moment a visitor shares an email or phone number — no automation setup required.', 'studiometa-voice-ai' ); ?></p>
            </div>
            <div class="smva-field">
                <label><?php esc_html_e( 'Send Notifications To', 'studiometa-voice-ai' ); ?></label>
                <input type="email" name="smva_lead_email_to" class="smva-input" value="<?php echo esc_attr( get_option('smva_lead_email_to','') ); ?>" placeholder="<?php echo esc_attr( get_option('admin_email','') ); ?>">
                <p class="smva-hint"><?php esc_html_e( 'Leave blank to use your WordPress admin email.', 'studiometa-voice-ai' ); ?></p>
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:12px;margin-top:12px">
            <button type="submit" class="smva-btn smva-btn-primary"><?php esc_html_e( 'Save Notification Settings', 'studiometa-voice-ai' ); ?></button>
            <span id="smva-leads-settings-msg" style="font-size:13px"></span>
        </div>
    </div>
</form>

<div class="smva-card">
    <div class="smva-card-header">
        <h2 class="smva-card-title smva-tone-blue smva-ico-target"><?php esc_html_e( 'Leads', 'studiometa-voice-ai' ); ?></h2>
        <div style="display:flex;gap:8px;align-items:center">
            <span id="smva-leads-count" class="smva-hint-inline"></span>
            <button type="button" class="smva-btn smva-btn-ico smva-ico-download" id="smva-leads-export-btn"><?php esc_html_e( 'Export CSV', 'studiometa-voice-ai' ); ?></button>
        </div>
    </div>
    <table class="widefat striped" style="margin-top:12px">
        <thead><tr><th><?php esc_html_e( 'Date', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Name', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Email', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Phone', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Source', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Call', 'studiometa-voice-ai' ); ?></th><th><?php esc_html_e( 'Notes', 'studiometa-voice-ai' ); ?></th><th></th></tr></thead>
        <tbody id="smva-leads-tbody"><tr><td colspan="8" style="text-align:center;padding:24px;color:#9ca3af"><?php esc_html_e( 'Loading...', 'studiometa-voice-ai' ); ?></td></tr></tbody>
    </table>
    <div id="smva-leads-pagination" style="margin-top:12px;display:flex;gap:8px;justify-content:flex-end"></div>
</div>

<?php elseif ( $active_tab === 'appointments' ) : include __DIR__ . '/appointments-tab.php'; ?>
<?php elseif ( $active_tab === 'integrations' ) : include __DIR__ . '/integrations-tab.php'; ?>
<?php elseif ( $active_tab === 'requests' ) : include __DIR__ . '/requests-tab.php'; ?>
    <?php endif; ?>
    </div><!-- .smva-tab-content -->

    <?php if ( $is_active && 'dashboard' === $active_tab ) { include __DIR__ . '/onboarding.php'; } ?>

    <?php if ( $is_active ) : ?>
    <!-- ── Business type picker ──────────────────────────────────────── -->
    <!-- Opened from the setup wizard and from General → Business Type. The
         review step lists every change next to what the site has now; the
         owner's own values start unticked. admin.js fills it from
         smva_business_preset_preview. -->
    <div id="smva-preset-modal" class="smva-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="smva-preset-title">
        <div class="smva-modal smva-preset-modal">
            <div class="smva-preset-head">
                <div>
                    <h2 id="smva-preset-title" class="smva-preset-title" data-pick-title="<?php esc_attr_e( 'What kind of business is this?', 'studiometa-voice-ai' ); ?>"><?php esc_html_e( 'What kind of business is this?', 'studiometa-voice-ai' ); ?></h2>
                    <p class="smva-preset-sub" id="smva-preset-sub"><?php esc_html_e( 'Your agent follows safety rules for your industry, and you can start from settings that suit it. You see every change before it is made.', 'studiometa-voice-ai' ); ?></p>
                </div>
                <button type="button" class="smva-preset-close" data-smva-preset-close aria-label="<?php esc_attr_e( 'Close', 'studiometa-voice-ai' ); ?>">✕</button>
            </div>

            <div id="smva-preset-step-pick">
                <div class="smva-preset-grid" role="radiogroup" aria-labelledby="smva-preset-title">
                    <?php foreach ( SMVA_Business_Presets::all() as $smva_pt_key => $smva_pt ) : ?>
                    <label class="smva-preset-option"><input type="radio" name="smva_preset_type" value="<?php echo esc_attr( $smva_pt_key ); ?>"> <span><?php echo esc_html( $smva_pt['label'] ); ?></span></label>
                    <?php endforeach; ?>
                </div>
                <div class="smva-preset-actions">
                    <button type="button" class="smva-btn smva-btn-ghost" data-smva-preset-close><?php esc_html_e( 'Cancel', 'studiometa-voice-ai' ); ?></button>
                    <button type="button" class="smva-btn smva-btn-primary" id="smva-preset-continue" disabled><?php esc_html_e( 'Continue', 'studiometa-voice-ai' ); ?></button>
                </div>
            </div>

            <div id="smva-preset-step-review" style="display:none">
                <div id="smva-preset-loading" class="smva-preset-loading"></div>
                <div id="smva-preset-review-body" style="display:none">
                    <p id="smva-preset-rules" class="smva-preset-rules" style="display:none"></p>
                    <p class="smva-preset-lead"><?php esc_html_e( 'Ticked items will change. Nothing else will.', 'studiometa-voice-ai' ); ?></p>
                    <div id="smva-preset-changes" class="smva-preset-changes"></div>
                </div>
                <div id="smva-preset-error" class="smva-preset-error" style="display:none"></div>
                <div class="smva-preset-actions">
                    <button type="button" class="smva-btn smva-btn-ghost" id="smva-preset-back"><?php esc_html_e( 'Back', 'studiometa-voice-ai' ); ?></button>
                    <button type="button" class="smva-btn smva-btn-primary" id="smva-preset-apply" disabled><?php esc_html_e( 'Save business type', 'studiometa-voice-ai' ); ?></button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ── Upgrade Modal ─────────────────────────────────────────────── -->
    <div id="smva-upgrade-modal" class="smva-modal-overlay" style="display:none">
        <div class="smva-modal" style="max-width:700px">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
                <div>
                    <h2 style="margin:0;font-size:18px;font-weight:700;color:#0f172a"><?php esc_html_e( 'Choose Your Plan', 'studiometa-voice-ai' ); ?></h2>
                    <p style="margin:4px 0 0;font-size:13px;color:#64748b"><?php esc_html_e( 'Upgrade to unlock full voice & chat capabilities', 'studiometa-voice-ai' ); ?></p>
                </div>
                <button id="smva-upgrade-modal-close" style="background:none;border:none;cursor:pointer;font-size:20px;color:#94a3b8;padding:4px">✕</button>
            </div>

            <div id="smva-plans-grid" class="smva-plans-grid">
                <!-- Plans loaded via JS -->
                <div style="grid-column:1/-1;text-align:center;padding:20px;color:#94a3b8;font-size:13px"><?php esc_html_e( 'Loading plans...', 'studiometa-voice-ai' ); ?></div>
            </div>

            <p style="font-size:11px;color:#94a3b8;text-align:center;margin:0">
                <?php esc_html_e( 'Secure payment via Stripe · Cancel anytime · License key sent by email after payment', 'studiometa-voice-ai' ); ?>
            </p>
        </div>
    </div>
</div><!-- .smva-tab-content -->
</div><!-- .smva-main -->
</div><!-- .smva-admin-wrap -->
