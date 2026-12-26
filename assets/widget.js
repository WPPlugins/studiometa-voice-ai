(async function() {
    'use strict';

    window.SMVAAudioDebug = window.SMVAAudioDebug || {};
    window.SMVAAudioDebug.context = 'frontend-widget';
    window.SMVAAudioDebug.loadedAt = Date.now();

    const cfg = window.smvaConfig || {};
    // Stamped from SMVA_VERSION so a trace always names the code that produced
    // it. Never hard-code this — a stale version makes every log ambiguous.
    window.SMVAAudioDebug.version = cfg.pluginVersion || 'unknown';
    window.SMVAAudioDebug.hasConfig = !!window.smvaConfig;
    // The widget used to require cfg.internalToken here, which meant the
    // long-lived token had to be printed into page HTML. It no longer is: the
    // bootstrap now emits a plain `ready` flag (set on the same condition — a
    // licence is present), and the widget fetches a short-lived token at call
    // time via getWsToken(). Accept the legacy internalToken as a fallback so an
    // old bootstrap still loads.
    window.SMVAAudioDebug.hasInternalToken = !!(cfg.ready || cfg.internalToken);
    // The page a call is showing (see smvaShowPage): the call's own widget is
    // already on screen, over this frame.
    try { if (window.frameElement && window.frameElement.id === 'smva-page') return; } catch (e) {}
    if (!cfg.ready && !cfg.internalToken) { window.SMVAAudioDebug.loadError = 'Widget not ready (no licence)'; console.warn('[SMVA] Not ready'); return; }

    const CONFIG = {
        pluginVersion: cfg.pluginVersion || 'unknown',
        assetsUrl: cfg.assetsUrl || '',
        wsUrl: cfg.wsUrl || 'wss://api2.studiometa.io/voice',
        apiUrl: cfg.apiUrl || 'https://api2.studiometa.io',
        ajaxUrl: cfg.ajaxUrl || '',
        widgetNonce: cfg.widgetNonce || '',
        pricingUrl: cfg.pricingUrl || 'https://studiometa.io/pricing/',
        widgetMode: cfg.widgetMode || 'full',
        plan: cfg.plan || '',
        quota: cfg.quota || null,
        position: cfg.position || 'bottom-right',
        primaryColor: cfg.primaryColor || '#2563eb',
        // Empty means the theme's own colour.
        buttonTextColor: cfg.buttonTextColor || '',
        bgColor: cfg.bgColor || '',
        textColor: cfg.textColor || '',
        lang: cfg.lang || 'en',
        businessName: cfg.businessName || 'AI Assistant',
        greeting: cfg.greeting || 'Hello! How can I help you?',
        // Unknown values (an older or newer admin) fall back to the dock
        // rather than rendering a launcher with no styles behind it.
        widgetStyle: ['fab', 'pill', 'capsule', 'orb'].indexOf(cfg.widgetStyle) >= 0 ? cfg.widgetStyle : 'fab',
        // Empty means "use the widget language's own wording" (filled in
        // once the translations are loaded, below).
        pillText: typeof cfg.pillText === 'string' ? cfg.pillText.trim() : '',
        voiceEnabled: cfg.voiceEnabled !== false,
        chatEnabled: cfg.chatEnabled !== false,
        defaultTab: cfg.defaultTab || 'voice',
        // wp_localize_script stringifies every scalar, so a PHP false arrives
        // here as '' and a true as '1' — never as a boolean. Anything falsy
        // means off; a missing key (an install that predates the setting)
        // means on, because the notice is the safe default.
        // "Call me now": arrives as '1' or '' like the flags around it.
        callbackEnabled: !!cfg.callbackEnabled,
        recordingNotice: cfg.recordingNotice === undefined ? true : !!cfg.recordingNotice,
        // Whether the backend keeps call audio, which only changes the notice's
        // wording. Same encoding as above; missing means recorded, so a cached
        // page from before the setting never under-states what is kept.
        recordAudio: cfg.recordAudio === undefined ? true : !!cfg.recordAudio,
        suggestedQuestions: cfg.suggestedQuestions || [],
        workflowButtons: Array.isArray(cfg.workflowButtons) ? cfg.workflowButtons : [],
        navLinks: Array.isArray(cfg.navLinks) ? cfg.navLinks : [],
        callCooldown: parseInt(cfg.callCooldown) || 20,
        // Minutes, and 0 legitimately means "no site limit" — the admin field
        // allows it. A `|| 600` fallback here read as 600 *minutes* further
        // down, so choosing unlimited silently bought a ten-hour ceiling.
        maxCallDuration: (function (v) { var n = parseInt(v, 10); return isNaN(n) || n < 0 ? 0 : n; })(cfg.maxCallDuration),
        silenceTimeout: parseInt(cfg.silenceTimeout) || 60,
        widgetTheme: cfg.widgetTheme || 'classic',
        // What moves while the agent talks: nothing, the glass ball, or the soft flame
        // (flame.js, fetched only when chosen). No address means the ball.
        noEffect: cfg.callEffect === 'none',
        // In the widget and along the page are chosen separately.
        flameWidget: cfg.callEffect === 'flame',
        flameUrl: (cfg.callEffect === 'flame' || cfg.flamePage) && typeof cfg.flameUrl === 'string' ? cfg.flameUrl : '',
        flameHeight: Math.max(20, Math.min(100, parseInt(cfg.flameHeight, 10) || 50)),
        flameStrength: Math.max(20, Math.min(100, parseInt(cfg.flameStrength, 10) || 70)),
        flameColors: cfg.flameColors || 'multi',
        flameDark: !!cfg.flameDark,
        flamePage: !!cfg.flamePage,
        agentLogo: cfg.agentLogo || '',
        // Off unless the owner turns it on in the Widget tab: a site that
        // makes noise unprompted is not a default anyone asked for. Arrives
        // as '1' or '' (see recordingNotice above), so plain truthiness.
        teaseSound: !!cfg.teaseSound,
        // The speaker button in the chat header: the owner decides whether it
        // is offered, the visitor whether it is on. Missing (an install that
        // predates the setting) means not offered.
        chatSpeech: !!cfg.chatSpeech,
        // The owner's choice of where the speaker starts, for a visitor who
        // has not chosen yet. Their own choice always wins once made.
        chatSpeechDefault: !!cfg.chatSpeechDefault,
        // A recording kept in the site's uploads, said with the offer card.
        inviteAudio: typeof cfg.inviteAudio === 'string' ? cfg.inviteAudio : '',
        inviteText: typeof cfg.inviteText === 'string' ? cfg.inviteText : '',
    };

    const isRTL = CONFIG.lang === 'fa' || CONFIG.lang === 'ar';

    /*
     * Panel height. Was a flat 520px, which left a tall window mostly empty
     * while the transcript scrolled inside a small box.
     *
     * Measured off the panel's own bottom edge rather than a fixed viewport
     * subtraction, because the gap beneath it is the launcher dock and that
     * varies per install — one button or two, --smva-dock-h. A flat
     * `100vh - 140px` was tested on a 375x812 phone with the two-button dock
     * and pushed the panel 6px off the top of the screen; measuring puts it
     * at a 16px margin on the same device. Call only while the panel is
     * visible: a hidden element measures zero, which the floor then catches.
     */
    const PANEL_MAX = 680, PANEL_MIN = 320, PANEL_GAP = 16;
    function setPanelHeight(panel) {
        // Deferred a frame: measured in the same tick as the class change that
        // reveals the panel, the rect still describes the hidden layout and
        // came back ~150px short (591px where 680 fits), silently costing the
        // transcript the space this is here to give it.
        requestAnimationFrame(function () {
            const avail = Math.round(panel.getBoundingClientRect().bottom) - PANEL_GAP;
            panel.style.height = Math.max(PANEL_MIN, Math.min(PANEL_MAX, avail)) + 'px';
        });
    }
    const GEM_IC = CONFIG.agentLogo ? '<img src="' + CONFIG.agentLogo + '" style="width:36px;height:36px;object-fit:cover;border-radius:50%;" alt="Agent Logo">' : '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/></svg>';

    const R = CONFIG.position === 'bottom-right';
    /** Blend two #rrggbb colours; t=0 is a, t=1 is b. The orb needs a lighter
     *  and a darker shade of whatever primary colour the owner picked, and the
     *  colour arrives as a plain hex string from the colour input. */
    function mixHex(a, b, t) {
        var pa = /^#?([0-9a-f]{6})$/i.exec(a), pb = /^#?([0-9a-f]{6})$/i.exec(b);
        if (!pa || !pb) return a;
        var x = parseInt(pa[1], 16), y = parseInt(pb[1], 16), out = '#';
        [16, 8, 0].forEach(function (sh) {
            var v = Math.round(((x >> sh) & 255) * (1 - t) + ((y >> sh) & 255) * t);
            out += ('0' + v.toString(16)).slice(-2);
        });
        return out;
    }
    const LS = CONFIG.widgetStyle;
    // Styles with one launcher keep the Voice/Chat tabs inside the panel,
    // because there is no second button outside it to pick the other mode.
    const SINGLE_LAUNCHER = LS === 'pill' || LS === 'orb';
    const side = R ? 'right' : 'left';
    const c = CONFIG.primaryColor;

    const TRANSLATIONS = {
        en: {
            online: 'Online', ready: 'Ready', on_call: 'On call',
            connecting: 'Connecting...', typing: 'Typing...',
            voice: 'Voice', chat: 'Chat', talk: 'Talk', ask_anything: 'Ask me anything',
            start_call: 'Start Call', end_call: 'End Call',
            voice_assistant: 'Voice assistant', not_now: 'Not now', speak_on: 'Read replies aloud', speak_off: 'Stop reading replies aloud', start_chat: 'Start chat',
            placeholder: 'Type a message...',
            speak_hint: '🎙️ Say something to start...',
            upgrade_title: 'Upgrade to continue',
            upgrade_body:  'Your free trial quota has been used. Upgrade to continue using voice & chat.',
            upgrade_btn:   'View Plans',
            limit_reached: 'Limit reached',
            cooldown: 'Please wait a moment before calling again.',
            rate_limit: 'Too many calls. Please wait a few minutes.',
            voice_unavailable: 'Voice calls unavailable — limit reached. Chat is still active.',
            chat_unavailable:  'Chat unavailable — limit reached. Voice is still active.',
            type_response: 'Type your response',
            send: 'Send',
            call_ended_by_agent: 'Call ended by assistant', call_unavailable: 'Voice service is temporarily unavailable. Please try again in a moment.',
            card_email: 'Email', card_phone: 'Phone', card_url: 'Link', card_address: 'Address', card_text: 'Info', card_call: 'Call', card_open: 'Open', card_map: 'Open in Maps', card_copy: 'Copy', card_copied: 'Copied!',
            trial_expired: 'Your trial has expired. Please upgrade your plan.',
            quota_reached: 'Monthly usage limit reached. Please upgrade.',
            license_inactive: 'License inactive. Please check your plan.',
            call_failed: 'Could not start call. Please try again.',
            mic_denied: 'Microphone access denied. Please allow microphone access in your browser settings and try again.',
            mic_missing: 'No microphone detected. Please connect a headset or microphone and try again.',
            mic_busy: 'Microphone is in use by another application. Please close other apps and try again.',
            mic_unsupported: 'Microphone does not support the required audio settings. Please try a different device.',
            one_moment: 'Thanks — one moment…',
            chat_offline: 'Could not connect. Please try again.',
            chat_busy: 'Please wait for the reply before sending more.',
            chat_too_long: 'Your message is too long. Please shorten it.',
            chat_error: 'Something went wrong. Please try again.',
            call_time_up: 'Call time limit reached',
            call_silence_ended: 'Call ended because of inactivity',
            rec_notice: 'Calls are recorded and transcribed.',
            transcript_notice: 'Calls are transcribed. No audio is kept.',
            nav_ask: 'Shall I take you to “%s”?', nav_yes: 'Yes, open it', nav_no: 'No, thanks',
            nav_after_call: '%s — opens after the call',
            ho_waiting: 'Asking the team to join… please stay on this page.',
            ho_joined: '%s from the team joined the chat',
            ho_ended: 'The team member left the chat. The assistant is back.',
            ho_back: 'Back to the assistant',
            ho_slow: 'Please wait a moment before sending more messages.',
            ho_not_delivered: 'That message could not be delivered. Please try again.',
            ho_team: 'team',
            panel_label: 'AI assistant', close: 'Close',
            ho_left: 'Waiting for the team: %s left',
            ho_checking: 'One moment…',
            cb_open: 'Prefer a phone call? We call you',
            cb_title: 'We\'ll call you now',
            cb_name: 'Your name (optional)',
            cb_phone: 'Your phone number (US or Canada)',
            cb_send: 'Text me a code',
            cb_code_sent: 'We texted a code to %s.',
            cb_code: '6-digit code',
            cb_confirm: 'Confirm and call me',
            cb_calling: 'Calling you now. Please pick up in a few seconds.',
            cb_answered: 'Connected. Thanks for talking with us!',
            cb_missed: 'We could not reach you. Please try again.',
            cb_voicemail: 'It looks like voicemail picked up. Please try again.',
            cb_failed: 'The call could not be placed. Please try again.',
            cb_again: 'Try again',
            cb_back: 'Back',
            cb_closed: 'Our calling hours are %s. Please come back then.',
            cb_unavailable: 'Phone callbacks are not available right now.',
            cb_error: 'Something went wrong. Please try again.',
            cb_agree_needed: 'Please tick the box to agree to the call.',
            cb_bad_phone: 'Please enter a US or Canadian phone number.',
            cb_blocked: 'We cannot call that number. Please enter your own mobile or home number.',
            cb_wrong_code: 'That code is not right.',
            cb_expired: 'That code has expired. Please start again.',
            cb_too_soon: 'We already texted you a code. Please check your messages.',
        },
        fa: {
            online: 'آنلاین', ready: 'آماده', on_call: 'در حال مکالمه',
            connecting: 'در حال اتصال...', typing: 'در حال تایپ...',
            voice: 'صوتی', chat: 'چت', talk: 'گفتگو', ask_anything: 'هر سؤالی دارید بپرسید',
            start_call: 'شروع تماس', end_call: 'پایان تماس',
            voice_assistant: 'دستیار صوتی', not_now: 'الان نه', speak_on: 'خواندن پاسخ‌ها با صدا', speak_off: 'قطع صدای پاسخ‌ها', start_chat: 'شروع گفتگو',
            placeholder: 'پیام خود را بنویسید...',
            speak_hint: '🎙️ چیزی بگویید تا شروع شود...',
            upgrade_title: 'برای ادامه ارتقا دهید',
            upgrade_body:  'سهمیه آزمایشی شما تمام شده است. برای ادامه استفاده از صدا و چت، پلن را ارتقا دهید.',
            upgrade_btn:   'مشاهده پلن‌ها',
            limit_reached: 'سهمیه به پایان رسید',
            cooldown: 'لطفاً چند لحظه صبر کنید.',
            rate_limit: 'تماس‌های زیادی. چند دقیقه صبر کنید.',
            voice_unavailable: 'تماس صوتی در دسترس نیست — سهمیه تمام شده. چت همچنان فعال است.',
            chat_unavailable:  'چت در دسترس نیست — سهمیه تمام شده. تماس صوتی همچنان فعال است.',
            type_response: 'پاسخ خود را تایپ کنید',
            send: 'ارسال',
            call_ended_by_agent: 'مکالمه توسط دستیار پایان یافت', call_unavailable: 'تماس صوتی موقتاً در دسترس نیست. لطفاً چند لحظه دیگر دوباره امتحان کنید.',
            card_email: 'ایمیل', card_phone: 'تلفن', card_url: 'لینک', card_address: 'آدرس', card_text: 'اطلاعات', card_call: 'تماس', card_open: 'باز کردن', card_map: 'باز کردن در نقشه', card_copy: 'کپی', card_copied: 'کپی شد',
            trial_expired: 'دوره‌ی آزمایشی تمام شده است. لطفاً پلن خود را ارتقا دهید.',
            quota_reached: 'سهمیه‌ی این ماه تمام شده است. لطفاً پلن خود را ارتقا دهید.',
            license_inactive: 'لایسنس فعال نیست. لطفاً پلن خود را بررسی کنید.',
            call_failed: 'تماس برقرار نشد. لطفاً دوباره امتحان کنید.',
            mic_denied: 'اجازه‌ی استفاده از میکروفون داده نشده است. لطفاً در تنظیمات مرورگر اجازه دهید و دوباره امتحان کنید.',
            mic_missing: 'میکروفونی پیدا نشد. لطفاً هدست یا میکروفون وصل کنید و دوباره امتحان کنید.',
            mic_busy: 'برنامه‌ی دیگری از میکروفون استفاده می‌کند. لطفاً آن را ببندید و دوباره امتحان کنید.',
            mic_unsupported: 'این میکروفون برای تماس مناسب نیست. لطفاً دستگاه دیگری را امتحان کنید.',
            one_moment: 'ممنون، یک لحظه…',
            chat_offline: 'اتصال برقرار نشد. لطفاً دوباره امتحان کنید.',
            chat_busy: 'لطفاً تا رسیدن پاسخ صبر کنید، بعد پیام بعدی را بفرستید.',
            chat_too_long: 'پیام شما خیلی طولانی است. لطفاً کوتاه‌ترش کنید.',
            chat_error: 'مشکلی پیش آمد. لطفاً دوباره امتحان کنید.',
            call_time_up: 'محدودیت زمان تماس به پایان رسید',
            call_silence_ended: 'تماس به دلیل عدم فعالیت پایان یافت',
            rec_notice: 'این مکالمه ضبط و متن آن ذخیره می‌شود.',
            transcript_notice: 'متن این مکالمه ذخیره می‌شود، اما صدا ضبط نمی‌شود.',
            nav_ask: 'می‌خواهید شما را به صفحه‌ی «%s» ببرم؟', nav_yes: 'بله، باز کن', nav_no: 'نه، ممنون',
            nav_after_call: '%s — بعد از تماس باز می‌شود',
            ho_waiting: 'از تیم خواستیم به گفتگو بپیوندند… لطفاً در همین صفحه بمانید.',
            ho_joined: '%s از تیم وارد گفتگو شد',
            ho_ended: 'همکار ما گفتگو را ترک کرد. دستیار دوباره در خدمت شماست.',
            ho_back: 'بازگشت به دستیار',
            ho_slow: 'لطفاً کمی صبر کنید و بعد پیام بعدی را بفرستید.',
            ho_not_delivered: 'این پیام ارسال نشد. لطفاً دوباره امتحان کنید.',
            ho_team: 'تیم',
            panel_label: 'دستیار هوشمند', close: 'بستن',
            ho_left: 'در انتظار پاسخ تیم: %s مانده',
            ho_checking: 'چند لحظه…',
            cb_open: 'تماس تلفنی ترجیح می‌دهید؟ ما به شما زنگ می‌زنیم',
            cb_title: 'همین الان با شما تماس می‌گیریم',
            cb_name: 'نام شما (اختیاری)',
            cb_phone: 'شمارهٔ تلفن شما (آمریکا یا کانادا)',
            cb_send: 'کد را برایم پیامک کنید',
            cb_code_sent: 'کدی به شمارهٔ %s پیامک شد.',
            cb_code: 'کد ۶ رقمی',
            cb_confirm: 'تأیید و تماس با من',
            cb_calling: 'در حال تماس با شما هستیم. لطفاً چند ثانیهٔ دیگر جواب بدهید.',
            cb_answered: 'وصل شدید. ممنون که با ما صحبت کردید!',
            cb_missed: 'نتوانستیم با شما تماس بگیریم. لطفاً دوباره تلاش کنید.',
            cb_voicemail: 'به نظر می‌رسد پیام‌گیر جواب داد. لطفاً دوباره تلاش کنید.',
            cb_failed: 'تماس برقرار نشد. لطفاً دوباره تلاش کنید.',
            cb_again: 'تلاش دوباره',
            cb_back: 'بازگشت',
            cb_closed: 'ساعت‌های تماس ما %s است. لطفاً در آن ساعت‌ها برگردید.',
            cb_unavailable: 'تماس تلفنی در حال حاضر در دسترس نیست.',
            cb_error: 'مشکلی پیش آمد. لطفاً دوباره تلاش کنید.',
            cb_agree_needed: 'برای تماس، لطفاً تیک موافقت را بزنید.',
            cb_bad_phone: 'لطفاً یک شمارهٔ آمریکا یا کانادا وارد کنید.',
            cb_blocked: 'نمی‌توانیم با این شماره تماس بگیریم. لطفاً شمارهٔ موبایل یا منزل خودتان را وارد کنید.',
            cb_wrong_code: 'این کد درست نیست.',
            cb_expired: 'این کد منقضی شده است. لطفاً از ابتدا شروع کنید.',
            cb_too_soon: 'قبلاً یک کد برایتان پیامک کردیم. پیام‌هایتان را بررسی کنید.',
        },
        ar: {
            online: 'متصل', ready: 'جاهز', on_call: 'في مكالمة',
            connecting: 'جار الاتصال...', typing: 'يكتب...',
            voice: 'صوت', chat: 'دردشة', talk: 'تحدث', ask_anything: 'اسألني أي شيء',
            start_call: 'بدء المكالمة', end_call: 'إنهاء المكالمة',
            voice_assistant: 'المساعد الصوتي', not_now: 'ليس الآن', speak_on: 'قراءة الردود بصوت عالٍ', speak_off: 'إيقاف قراءة الردود', start_chat: 'بدء الدردشة',
            placeholder: 'اكتب رسالة...',
            speak_hint: '🎙️ قل شيئاً للبدء...',
            upgrade_title: 'قم بالترقية للمتابعة',
            upgrade_body:  'انتهت حصتك التجريبية. قم بالترقية للاستمرار.',
            upgrade_btn:   'عرض الخطط',
            limit_reached: 'تم الوصول إلى الحد',
            cooldown: 'الرجاء الانتظار لحظة قبل الاتصال مجددًا.',
            rate_limit: 'مكالمات كثيرة. يرجى الانتظار دقائق.',
            voice_unavailable: 'المكالمات الصوتية غير متاحة. الدردشة لا تزال نشطة.',
            chat_unavailable:  'الدردشة غير متاحة. المكالمات الصوتية لا تزال نشطة.',
            type_response: 'اكتب ردك',
            send: 'إرسال',
            call_ended_by_agent: 'انتهت المكالمة من قبل المساعد', call_unavailable: 'خدمة المكالمات الصوتية غير متاحة مؤقتًا. يرجى المحاولة بعد قليل.',
            card_email: 'البريد الإلكتروني', card_phone: 'الهاتف', card_url: 'رابط', card_address: 'العنوان', card_text: 'معلومات', card_call: 'اتصال', card_open: 'فتح', card_map: 'فتح في الخرائط', card_copy: 'نسخ', card_copied: 'تم النسخ',
            trial_expired: 'انتهت الفترة التجريبية. يرجى ترقية خطتك.',
            quota_reached: 'تم بلوغ حد الاستخدام الشهري. يرجى ترقية خطتك.',
            license_inactive: 'الترخيص غير نشط. يرجى التحقق من خطتك.',
            call_failed: 'تعذر بدء المكالمة. يرجى المحاولة مرة أخرى.',
            mic_denied: 'تم رفض الوصول إلى الميكروفون. يرجى السماح به في إعدادات المتصفح والمحاولة مرة أخرى.',
            mic_missing: 'لم يتم العثور على ميكروفون. يرجى توصيل سماعة أو ميكروفون والمحاولة مرة أخرى.',
            mic_busy: 'الميكروفون قيد الاستخدام في تطبيق آخر. يرجى إغلاقه والمحاولة مرة أخرى.',
            mic_unsupported: 'هذا الميكروفون غير مناسب للمكالمة. يرجى تجربة جهاز آخر.',
            one_moment: 'شكرًا، لحظة من فضلك…',
            chat_offline: 'تعذر الاتصال. يرجى المحاولة مرة أخرى.',
            chat_busy: 'يرجى انتظار الرد قبل إرسال رسالة أخرى.',
            chat_too_long: 'رسالتك طويلة جدًا. يرجى اختصارها.',
            chat_error: 'حدث خطأ ما. يرجى المحاولة مرة أخرى.',
            call_time_up: 'تم بلوغ الحد الزمني للمكالمة',
            call_silence_ended: 'انتهت المكالمة بسبب عدم النشاط',
            rec_notice: 'يتم تسجيل المكالمات ونسخها كتابياً.',
            transcript_notice: 'يتم نسخ المكالمات كتابياً، ولا يُحتفظ بالصوت.',
            nav_ask: 'هل تريد أن آخذك إلى صفحة «%s»؟', nav_yes: 'نعم، افتحها', nav_no: 'لا، شكرًا',
            nav_after_call: '%s — تُفتح بعد المكالمة',
            ho_waiting: 'طلبنا من الفريق الانضمام… يرجى البقاء في هذه الصفحة.',
            ho_joined: 'انضم %s من الفريق إلى المحادثة',
            ho_ended: 'غادر عضو الفريق المحادثة. عاد المساعد.',
            ho_back: 'العودة إلى المساعد',
            ho_slow: 'يرجى الانتظار قليلاً قبل إرسال المزيد من الرسائل.',
            ho_not_delivered: 'تعذّر إرسال هذه الرسالة. يرجى المحاولة مرة أخرى.',
            ho_team: 'الفريق',
            panel_label: 'المساعد الذكي', close: 'إغلاق',
            ho_left: 'بانتظار الفريق: تبقى %s',
            ho_checking: 'لحظة…',
            cb_open: 'تفضّل مكالمة هاتفية؟ نحن نتصل بك',
            cb_title: 'سنتصل بك الآن',
            cb_name: 'اسمك (اختياري)',
            cb_phone: 'رقم هاتفك (الولايات المتحدة أو كندا)',
            cb_send: 'أرسلوا لي رمزًا',
            cb_code_sent: 'أرسلنا رمزًا إلى %s.',
            cb_code: 'رمز من 6 أرقام',
            cb_confirm: 'تأكيد والاتصال بي',
            cb_calling: 'نتصل بك الآن. يُرجى الرد خلال ثوانٍ.',
            cb_answered: 'تم الاتصال. شكرًا لحديثك معنا!',
            cb_missed: 'تعذّر الوصول إليك. يُرجى المحاولة مرة أخرى.',
            cb_voicemail: 'يبدو أن البريد الصوتي أجاب. يُرجى المحاولة مرة أخرى.',
            cb_failed: 'تعذّر إجراء المكالمة. يُرجى المحاولة مرة أخرى.',
            cb_again: 'حاول مرة أخرى',
            cb_back: 'رجوع',
            cb_closed: 'ساعات الاتصال لدينا %s. يُرجى العودة في ذلك الوقت.',
            cb_unavailable: 'المكالمات الهاتفية غير متاحة حاليًا.',
            cb_error: 'حدث خطأ ما. يُرجى المحاولة مرة أخرى.',
            cb_agree_needed: 'يُرجى تحديد المربع للموافقة على المكالمة.',
            cb_bad_phone: 'يُرجى إدخال رقم هاتف أمريكي أو كندي.',
            cb_blocked: 'لا يمكننا الاتصال بهذا الرقم. يُرجى إدخال رقم هاتفك المحمول أو المنزلي.',
            cb_wrong_code: 'هذا الرمز غير صحيح.',
            cb_expired: 'انتهت صلاحية الرمز. يُرجى البدء من جديد.',
            cb_too_soon: 'أرسلنا لك رمزًا بالفعل. يُرجى مراجعة رسائلك.',
        },
        fr: {
            online: 'En ligne', ready: 'Prêt', on_call: 'En appel',
            connecting: 'Connexion...', typing: 'En train d\'écrire...',
            voice: 'Voix', chat: 'Chat', talk: 'Parler', ask_anything: 'Posez-moi une question',
            start_call: 'Démarrer', end_call: 'Terminer',
            voice_assistant: 'Assistant vocal', not_now: 'Plus tard', speak_on: 'Lire les réponses à voix haute', speak_off: 'Ne plus lire les réponses', start_chat: 'Démarrer le chat',
            placeholder: 'Tapez un message...',
            speak_hint: '🎙️ Dites quelque chose pour commencer...',
            upgrade_title: 'Passez à la version supérieure',
            upgrade_body:  'Votre quota d\'essai a été utilisé. Mettez à niveau pour continuer.',
            upgrade_btn:   'Voir les plans',
            limit_reached: 'Limite atteinte',
            cooldown: 'Veuillez patienter avant de rappeler.',
            rate_limit: 'Trop d\'appels. Attendez quelques minutes.',
            voice_unavailable: 'Appels vocaux indisponibles. Le chat reste actif.',
            chat_unavailable:  'Chat indisponible. Les appels vocaux restent actifs.',
            type_response: 'Tapez votre réponse',
            send: 'Envoyer',
            call_ended_by_agent: 'Appel terminé par l\'assistant', call_unavailable: 'Le service vocal est temporairement indisponible. Veuillez réessayer dans un instant.',
            card_email: 'E-mail', card_phone: 'Téléphone', card_url: 'Lien', card_address: 'Adresse', card_text: 'Infos', card_call: 'Appeler', card_open: 'Ouvrir', card_map: 'Ouvrir dans Maps', card_copy: 'Copier', card_copied: 'Copié',
            trial_expired: 'Votre période d\'essai est terminée. Veuillez changer de forfait.',
            quota_reached: 'Limite mensuelle atteinte. Veuillez changer de forfait.',
            license_inactive: 'Licence inactive. Veuillez vérifier votre forfait.',
            call_failed: 'Impossible de démarrer l\'appel. Veuillez réessayer.',
            mic_denied: 'Accès au microphone refusé. Autorisez-le dans les paramètres du navigateur, puis réessayez.',
            mic_missing: 'Aucun microphone détecté. Branchez un casque ou un microphone, puis réessayez.',
            mic_busy: 'Le microphone est utilisé par une autre application. Fermez-la, puis réessayez.',
            mic_unsupported: 'Ce microphone ne convient pas pour l\'appel. Essayez un autre appareil.',
            one_moment: 'Merci, un instant…',
            chat_offline: 'Connexion impossible. Veuillez réessayer.',
            chat_busy: 'Veuillez attendre la réponse avant d\'envoyer un autre message.',
            chat_too_long: 'Votre message est trop long. Veuillez le raccourcir.',
            chat_error: 'Un problème est survenu. Veuillez réessayer.',
            call_time_up: 'Durée maximale de l\'appel atteinte',
            call_silence_ended: 'Appel terminé pour cause d\'inactivité',
            rec_notice: 'Les appels sont enregistrés et transcrits.',
            transcript_notice: 'Les appels sont transcrits. Aucun enregistrement audio n’est conservé.',
            nav_ask: 'Voulez-vous que je vous emmène à la page « %s » ?', nav_yes: 'Oui, ouvrir', nav_no: 'Non, merci',
            nav_after_call: '%s : s\'ouvre après l\'appel',
            ho_waiting: 'Nous demandons à l\'équipe de vous rejoindre… restez sur cette page.',
            ho_joined: '%s de l\'équipe a rejoint la conversation',
            ho_ended: 'Le membre de l\'équipe a quitté la conversation. L\'assistant est de retour.',
            ho_back: 'Retour à l\'assistant',
            ho_slow: 'Veuillez patienter un instant avant d\'envoyer d\'autres messages.',
            ho_not_delivered: 'Ce message n\'a pas pu être envoyé. Veuillez réessayer.',
            ho_team: 'équipe',
            panel_label: 'Assistant IA', close: 'Fermer',
            ho_left: "En attente de l'équipe : encore %s",
            ho_checking: 'Un instant…',
            cb_open: 'Vous préférez un appel ? On vous appelle',
            cb_title: 'Nous vous appelons maintenant',
            cb_name: 'Votre nom (facultatif)',
            cb_phone: 'Votre numéro (États-Unis ou Canada)',
            cb_send: 'Envoyez-moi un code',
            cb_code_sent: 'Un code a été envoyé par texto au %s.',
            cb_code: 'Code à 6 chiffres',
            cb_confirm: 'Confirmer et m’appeler',
            cb_calling: 'Nous vous appelons. Veuillez décrocher dans quelques secondes.',
            cb_answered: 'Vous êtes connecté. Merci d’avoir parlé avec nous !',
            cb_missed: 'Nous n’avons pas pu vous joindre. Veuillez réessayer.',
            cb_voicemail: 'Il semble que la messagerie ait répondu. Veuillez réessayer.',
            cb_failed: 'L’appel n’a pas pu être passé. Veuillez réessayer.',
            cb_again: 'Réessayer',
            cb_back: 'Retour',
            cb_closed: 'Nos heures d’appel sont %s. Revenez à ce moment-là.',
            cb_unavailable: 'Les rappels téléphoniques ne sont pas disponibles pour le moment.',
            cb_error: 'Une erreur est survenue. Veuillez réessayer.',
            cb_agree_needed: 'Veuillez cocher la case pour accepter l’appel.',
            cb_bad_phone: 'Veuillez saisir un numéro américain ou canadien.',
            cb_blocked: 'Nous ne pouvons pas appeler ce numéro. Veuillez saisir votre propre numéro de mobile ou de domicile.',
            cb_wrong_code: 'Ce code n’est pas correct.',
            cb_expired: 'Ce code a expiré. Veuillez recommencer.',
            cb_too_soon: 'Nous vous avons déjà envoyé un code. Vérifiez vos messages.',
        },
        es: {
            online: 'En línea', ready: 'Listo', on_call: 'En llamada',
            connecting: 'Conectando...', typing: 'Escribiendo...',
            voice: 'Voz', chat: 'Chat', talk: 'Hablar', ask_anything: 'Pregúntame lo que quieras',
            start_call: 'Iniciar llamada', end_call: 'Terminar',
            voice_assistant: 'Asistente de voz', not_now: 'Ahora no', speak_on: 'Leer las respuestas en voz alta', speak_off: 'Dejar de leer las respuestas', start_chat: 'Iniciar chat',
            placeholder: 'Escribe un mensaje...',
            speak_hint: '🎙️ Di algo para empezar...',
            upgrade_title: 'Actualiza para continuar',
            upgrade_body:  'Se ha agotado su cuota de prueba. Actualice para continuar.',
            upgrade_btn:   'Ver planes',
            limit_reached: 'Límite alcanzado',
            cooldown: 'Espere un momento antes de llamar de nuevo.',
            rate_limit: 'Demasiadas llamadas. Espere unos minutos.',
            voice_unavailable: 'Llamadas de voz no disponibles. El chat sigue activo.',
            chat_unavailable:  'Chat no disponible. Las llamadas de voz siguen activas.',
            type_response: 'Escribe tu respuesta',
            send: 'Enviar',
            call_ended_by_agent: 'Llamada finalizada por el asistente', call_unavailable: 'El servicio de voz no está disponible temporalmente. Inténtelo de nuevo en un momento.',
            card_email: 'Correo', card_phone: 'Teléfono', card_url: 'Enlace', card_address: 'Dirección', card_text: 'Información', card_call: 'Llamar', card_open: 'Abrir', card_map: 'Abrir en Maps', card_copy: 'Copiar', card_copied: 'Copiado',
            trial_expired: 'Su período de prueba ha terminado. Actualice su plan.',
            quota_reached: 'Se alcanzó el límite mensual. Actualice su plan.',
            license_inactive: 'Licencia inactiva. Revise su plan.',
            call_failed: 'No se pudo iniciar la llamada. Inténtelo de nuevo.',
            mic_denied: 'Acceso al micrófono denegado. Permítalo en la configuración del navegador e inténtelo de nuevo.',
            mic_missing: 'No se detectó ningún micrófono. Conecte unos auriculares o un micrófono e inténtelo de nuevo.',
            mic_busy: 'Otra aplicación está usando el micrófono. Ciérrela e inténtelo de nuevo.',
            mic_unsupported: 'Este micrófono no es adecuado para la llamada. Pruebe con otro dispositivo.',
            one_moment: 'Gracias, un momento…',
            chat_offline: 'No se pudo conectar. Inténtelo de nuevo.',
            chat_busy: 'Espere la respuesta antes de enviar otro mensaje.',
            chat_too_long: 'Su mensaje es demasiado largo. Acórtelo.',
            chat_error: 'Algo salió mal. Inténtelo de nuevo.',
            call_time_up: 'Se alcanzó el límite de tiempo de la llamada',
            call_silence_ended: 'Llamada finalizada por inactividad',
            rec_notice: 'Las llamadas se graban y se transcriben.',
            transcript_notice: 'Las llamadas se transcriben. No se guarda el audio.',
            nav_ask: '¿Quieres que te lleve a la página «%s»?', nav_yes: 'Sí, abrir', nav_no: 'No, gracias',
            nav_after_call: '%s: se abre después de la llamada',
            ho_waiting: 'Estamos pidiendo al equipo que se una… por favor, quédese en esta página.',
            ho_joined: '%s del equipo se unió a la conversación',
            ho_ended: 'El miembro del equipo salió de la conversación. El asistente ha vuelto.',
            ho_back: 'Volver al asistente',
            ho_slow: 'Espere un momento antes de enviar más mensajes.',
            ho_not_delivered: 'No se pudo enviar ese mensaje. Inténtelo de nuevo.',
            ho_team: 'equipo',
            panel_label: 'Asistente de IA', close: 'Cerrar',
            ho_left: 'Esperando al equipo: quedan %s',
            ho_checking: 'Un momento…',
            cb_open: '¿Prefiere una llamada? Nosotros le llamamos',
            cb_title: 'Le llamamos ahora mismo',
            cb_name: 'Su nombre (opcional)',
            cb_phone: 'Su teléfono (EE. UU. o Canadá)',
            cb_send: 'Envíenme un código',
            cb_code_sent: 'Enviamos un código por mensaje al %s.',
            cb_code: 'Código de 6 dígitos',
            cb_confirm: 'Confirmar y llamarme',
            cb_calling: 'Le estamos llamando. Conteste en unos segundos.',
            cb_answered: 'Conectado. ¡Gracias por hablar con nosotros!',
            cb_missed: 'No pudimos comunicarnos con usted. Inténtelo de nuevo.',
            cb_voicemail: 'Parece que contestó el buzón de voz. Inténtelo de nuevo.',
            cb_failed: 'No se pudo realizar la llamada. Inténtelo de nuevo.',
            cb_again: 'Intentar de nuevo',
            cb_back: 'Volver',
            cb_closed: 'Nuestro horario de llamadas es %s. Vuelva en ese horario.',
            cb_unavailable: 'Las llamadas de vuelta no están disponibles por ahora.',
            cb_error: 'Algo salió mal. Inténtelo de nuevo.',
            cb_agree_needed: 'Marque la casilla para aceptar la llamada.',
            cb_bad_phone: 'Ingrese un número de EE. UU. o Canadá.',
            cb_blocked: 'No podemos llamar a ese número. Ingrese su propio número de móvil o de casa.',
            cb_wrong_code: 'Ese código no es correcto.',
            cb_expired: 'Ese código venció. Empiece de nuevo.',
            cb_too_soon: 'Ya le enviamos un código. Revise sus mensajes.',
        },
    };

    function t(key) {
        const tr = TRANSLATIONS[CONFIG.lang] || TRANSLATIONS['en'];
        return tr[key] || TRANSLATIONS['en'][key] || key;
    }
    if (!CONFIG.pillText) CONFIG.pillText = t('ask_anything');

    /* ── Live chat with the team ───────────────────────────────────────────
       The backend asks the site's Telegram team group to join; a person who
       takes it writes from Telegram and their messages arrive here as
       staff_message. The visitor never leaves the page. */

    // The handoff notices speak the visitor's language — the script of what
    // they last typed — rather than the site's configured one.
    function hoT(key) {
        for (var i = chatMessages.length - 1; i >= 0; i--) {
            var m = chatMessages[i];
            if (m.kind === 'text' && m.role === 'user') {
                return isRTLText(m.text) ? (TRANSLATIONS.fa[key] || t(key)) : t(key);
            }
        }
        return t(key);
    }

    // '' | 'waiting' | 'connected'. Per tab, like the transcript, so the next
    // page knows to reconnect and pick the conversation with the team back up.
    var SMVA_HO_KEY = 'smva_handoff';
    function hoState() { try { return sessionStorage.getItem(SMVA_HO_KEY) || ''; } catch (e) { return ''; } }
    function setHoState(s) {
        try { if (s) sessionStorage.setItem(SMVA_HO_KEY, s); else sessionStorage.removeItem(SMVA_HO_KEY); } catch (e) {}
        if (s !== 'waiting') { try { sessionStorage.removeItem(SMVA_HO_WAIT_KEY); } catch (e) {} }
        updateChatUI();
        hoArmTimer();
    }

    // The wait, shown as a bar that empties, so the visitor knows how long a
    // person may take to pick up. Kept as an absolute deadline per tab so a
    // page change carries on from where it was instead of starting over. The
    // backend's own timer is what actually decides; at zero this only says
    // "one moment" until its answer (someone joined, or not) arrives.
    var SMVA_HO_WAIT_KEY = 'smva_handoff_wait';
    var hoTimer = null;
    var hoReconnects = 0;
    function hoWait() { try { return JSON.parse(sessionStorage.getItem(SMVA_HO_WAIT_KEY) || 'null'); } catch (e) { return null; } }
    function hoStartWait(seconds, resumed) {
        var w = hoWait();
        if (resumed && w) return;
        var total = Math.max(1, Number(seconds) || 120);
        try { sessionStorage.setItem(SMVA_HO_WAIT_KEY, JSON.stringify({ until: Date.now() + total * 1000, total: total })); } catch (e) {}
    }
    function hoTick() {
        var w = hoWait();
        var fill = document.querySelector('.smva-ho-fill');
        var label = document.querySelector('.smva-ho-left');
        if (!w || !fill || !label) return;
        var left = Math.max(0, Math.round((w.until - Date.now()) / 1000));
        fill.style.width = (100 * left / w.total) + '%';
        label.textContent = left > 0
            ? hoT('ho_left').replace('%s', Math.floor(left / 60) + ':' + ('0' + (left % 60)).slice(-2))
            : hoT('ho_checking');
    }
    function hoArmTimer() {
        clearInterval(hoTimer);
        hoTimer = null;
        if (hoState() !== 'waiting') return;
        hoTick();
        hoTimer = setInterval(hoTick, 1000);
    }

    function pushNotice(text) {
        chatMessages.push({ kind: 'notice', text: text });
        updateChatUI();
        smvaSaveSession(false);
    }

    function smvaHandoffEvent(data) {
        if (data.type === 'staff_message') {
            var name = String(data.name || '');
            var text = String(data.text || '');
            chatMessages.push({ kind: 'text', role: 'staff', name: name, text: text });
            chatHistory.push({ role: 'bot', content: '[' + name + '] ' + text });
            saveChatHistory();
            updateChatUI();
            smvaSaveSession(false);
            return;
        }
        if (data.type === 'handoff_notice') {
            pushNotice(hoT(data.code === 'slow_down' ? 'ho_slow' : 'ho_not_delivered'));
            return;
        }
        var prev = hoState();
        // Sent on every chat connect; only news to a page that was still
        // waiting on, or talking to, the team.
        if (data.state === 'none') {
            if (prev) { setHoState(''); pushNotice(hoT('ho_ended')); }
            return;
        }
        isTyping = false;
        if (data.state === 'waiting') {
            // A resumed state the previous page already announced is not news.
            if (!(data.resumed && prev === 'waiting')) pushNotice(hoT('ho_waiting'));
            hoStartWait(data.wait_seconds, data.resumed);
            setHoState('waiting');
        } else if (data.state === 'connected') {
            if (!(data.resumed && prev === 'connected')) pushNotice(hoT('ho_joined').replace('%s', data.agent_name || hoT('ho_team')));
            setHoState('connected');
        } else if (data.state === 'ended') {
            setHoState('');
            if (data.by !== 'visitor') pushNotice(hoT('ho_ended'));
        } else if (data.state === 'missed') {
            setHoState('');
            if (data.text) {
                addChatMessage('bot', String(data.text));
                chatHistory.push({ role: 'bot', content: String(data.text) });
                saveChatHistory();
            }
        }
    }

    let caps = {
        voice: CONFIG.voiceEnabled && (CONFIG.widgetMode === 'full' || CONFIG.widgetMode === 'voice_only'),
        chat:  CONFIG.chatEnabled  && (CONFIG.widgetMode === 'full' || CONFIG.widgetMode === 'chat_only'),
    };

    let ws = null;
    let chatWs = null;
    let audioContext = null;
    let audioCaptureSource = null;
    let audioCaptureNode = null;
    let mediaStream = null;
    // Kept, but nothing sets it while a text prompt is open any more.
    //
    // It used to: the mic was silenced for as long as request_text_input had a
    // panel up, on the reasoning that typed and spoken answers arriving in the
    // same turn leave a realtime model unsure which to trust. That reasoning
    // was sound when there was no rule about which one wins. There is now — the
    // backend labels typed values as authoritative when it injects them, and
    // the agent is told to discard a spoken value that disagrees.
    //
    // Muting also broke something worse than it fixed: the agent asked for
    // contact details, the visitor answered out loud, and nothing happened at
    // all. Every word was dropped before it reached the socket, with no
    // indication the mic was off. The box is offered because typing an email is
    // more reliable, not because speaking is forbidden.
    let micMuted = false;
    const CALL_OVER_NOTE_MS = 4000;
    let activeTab = CONFIG.defaultTab;
    if (activeTab === 'voice' && !caps.voice) activeTab = 'chat';
    if (activeTab === 'chat' && !caps.chat)   activeTab = 'voice';

    let voiceState = 'idle';
    let chatMessages = [];
    let isTyping = false;
    let callSeconds = 0;
    let callTimer = null;
    // Seconds the backend will actually allow, learned from setup_complete.
    // Falls back to the local setting so the countdown still works against a
    // backend that predates limitMs. 0 = unlimited, bar hidden.
    let callLimitSecs = 0;
    let lastCallEnd = 0;
    let chatSessionId = null;
    let chatHistory = [];
    let chatSavedCount = 0;
    let audioQueue = [];
    let isPlayingAudio = false;
    // ── Orb levels ───────────────────────────────────────────────────
    // The voice orb is drawn from the real audio: the agent's level is read
    // off the playback graph. Only the agent moves it — the visitor's own
    // voice is deliberately ignored, so the orb reads as "it is talking to
    // you" and stays calm while you speak. Everything here is best-effort
    // and wrapped, because a visual must never break the call's audio.
    let orbAnalyser = null, orbAnalyserCtx = null, orbBuf = null;
    function orbTap(node, ctx) {
        try {
            if (orbAnalyserCtx !== ctx) {
                orbAnalyser = ctx.createAnalyser();
                orbAnalyser.fftSize = 256;
                orbAnalyser.smoothingTimeConstant = 0.5;
                orbBuf = new Uint8Array(orbAnalyser.fftSize);
                // Routed on to the output through a muted gain: some browsers
                // only run nodes that lead somewhere.
                var mute = ctx.createGain();
                mute.gain.value = 0;
                orbAnalyser.connect(mute);
                mute.connect(ctx.destination);
                orbAnalyserCtx = ctx;
            }
            node.connect(orbAnalyser);
        } catch (e) {}
    }
    function orbAgentLevel() {
        if (!orbAnalyser || !orbBuf) return 0;
        // An analyser goes on reporting its last block once its sources have
        // ended, so silence is decided from the playback list: with no
        // buffer scheduled or sounding, the agent is not speaking.
        if (!playbackSources.length) return 0;
        try { orbAnalyser.getByteTimeDomainData(orbBuf); } catch (e) { return 0; }
        var sum = 0;
        for (var i = 0; i < orbBuf.length; i++) { var v = (orbBuf[i] - 128) / 128; sum += v * v; }
        return Math.min(1, Math.sqrt(sum / orbBuf.length) * 3.4);
    }
    let playbackAudioContext = null;
    let playbackSources = [];
    let currentPlaybackSource = null;
    let nextPlaybackTime = 0;
    let playbackGeneration = 0;
    // Playback starts only once a small cushion of audio has arrived, and the
    // cushion grows if the stream underruns. See primePlayback()/playNextAudio().
    let playbackPrimed = false;
    let playbackPrimeStartedAt = 0;
    let playbackPrimeTimer = null;
    let playbackStartBuffer = 0.24;
    let playbackRefillTimer = null;
    let lastPiece = null;           // the piece scheduled last: { gain, end, fade }
    let playbackReplyUnderran = false;
    // Barge-in (user interrupting the agent) detection state. See
    // handleCapturedAudio() for why a single loud frame must not interrupt.
    let bargeInFrames = 0;
    let lastInterruptAt = 0;
    let interruptAcked = false;     // this backend confirms an interruption
    let dropAudioUntil = 0;         // sound of a sentence cut off, still arriving
    let playbackStartedAt = 0;
    // False until the call's first reply — the greeting — has played out.
    // See handleCapturedAudio() for why the greeting cannot be cut off here.
    let openingReplyDone = false;
    let openingSettleTimer = null;
    // How long playback must stay silent, with nothing new arriving, before
    // the greeting counts as over. Running dry is not the end of a reply: the
    // engine pauses mid-sentence ("Hello!" … "How can I help you?") for long
    // enough to empty the queue, and treating that as the end let the echo
    // of the second half cut it off.
    const OPENING_SETTLE_MS = 1500;
    let suggestionsShown = true;
    let agentEndedCall = false;
    const widgetSessionId = 'smva_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
    window.SMVAAudioDebug.widgetSessionId = widgetSessionId;

    // ── Call flight recorder ────────────────────────────────────────────────
    // SMVAAudioDebug holds current state, which cannot explain a dropout that
    // has already happened. This keeps a bounded ring of timestamped events
    // plus per-reply delivery statistics, so a call can be reconstructed after
    // the fact and the cause separated into one of two very different classes:
    //
    //   deliveryRatio < 1.0  audio arrived slower than it plays. The stream
    //                        cannot sustain realtime; no local buffer size can
    //                        hide it. Cause is upstream (backend or network).
    //   deliveryRatio ~ 1.0  enough audio arrived, but in bursts. Look at
    //                        gapP95. A larger start cushion does fix this.
    //
    // Timings use performance.now(): monotonic, sub-millisecond, and immune to
    // system clock adjustments that would corrupt interval maths.
    //
    // Only numbers are recorded — message types, byte counts, timings. No
    // transcript text, no lead fields, no audio is retained.
    //
    // Console API: SMVATrace.summary() | SMVATrace.copy() | SMVATrace.dump()
    const TRACE_MAX_EVENTS    = 4000;
    const TRACE_TRIM_CHUNK    = 500;
    const TRACE_STORE_KEY     = 'smva_trace_v1';
    const TRACE_STORE_CALLS   = 3;
    const TRACE_STORE_EVENTS  = 1500;   // keep localStorage well under quota
    const TRACE_MIC_BUCKET_MS = 500;
    const TRACE_GAP_EVENT_MS  = 250;    // only gaps this large become events

    let traceEvents = [];
    let traceCall   = null;
    let traceReply  = null;
    let traceMic    = null;

    function traceNow() { return Math.round(performance.now() * 10) / 10; }
    function traceRound(v, dp) { const m = Math.pow(10, dp || 0); return Math.round(v * m) / m; }

    function traceAdd(type, data) {
        if (traceEvents.length >= TRACE_MAX_EVENTS) traceEvents.splice(0, TRACE_TRIM_CHUNK);
        const ev = { t: traceNow(), type: type };
        if (data) { for (const k in data) ev[k] = data[k]; }
        traceEvents.push(ev);
        return ev;
    }

    function tracePct(sorted, p) {
        if (!sorted.length) return 0;
        const i = Math.min(sorted.length - 1, Math.max(0, Math.round((p / 100) * (sorted.length - 1))));
        return traceRound(sorted[i], 1);
    }

    // navigator.connection is advisory and absent on Safari/Firefox, but where
    // it exists it distinguishes "the visitor is on a weak link" from "our
    // backend is slow" — the single most useful piece of context in a report.
    function traceConnection() {
        const c = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        if (!c) return null;
        return { effectiveType: c.effectiveType || '', downlinkMbps: c.downlink || 0, rttMs: c.rtt || 0, saveData: !!c.saveData };
    }

    function traceCallBegin() {
        traceEvents = [];
        traceMic    = null;
        traceReply  = null;
        traceCall   = {
            sessionId: widgetSessionId,
            pluginVersion: CONFIG.pluginVersion,
            startedAt: new Date().toISOString(),
            t0: traceNow(),
            userAgent: navigator.userAgent,
            lang: CONFIG.lang,
            wsUrl: CONFIG.wsUrl,
            connectionStart: traceConnection(),
            replyCount: 0,
            replies: [],
            micChunks: 0,
            micQuietBuckets: 0,
            micBuckets: 0,
            wsCloseCode: null,
            reason: '',
        };
        traceAdd('call_start', { startBufferMs: Math.round(playbackStartBuffer * 1000) });
    }

    function traceReplyBegin() {
        if (!traceCall) return;
        traceReply = {
            index: traceCall.replyCount + 1,
            firstChunkT: traceNow(),
            lastChunkT: traceNow(),
            chunks: 0, bytes: 0, audioMs: 0,
            gaps: [], underruns: 0, seams: 0, interrupts: 0,
            primeWaitMs: null, primeQueuedMs: null,
            startBufferMs: Math.round(playbackStartBuffer * 1000),
            schedCount: 0, minLookaheadMs: null,
        };
        traceAdd('reply_start', { reply: traceReply.index });
    }

    function traceAudioIn(bytes, sampleRate) {
        if (!traceCall) return;
        if (!traceReply) traceReplyBegin();
        if (!traceReply) return;
        const now = traceNow();
        if (traceReply.chunks) {
            const gap = now - traceReply.lastChunkT;
            traceReply.gaps.push(gap);
            if (gap > TRACE_GAP_EVENT_MS) {
                traceAdd('rx_gap', { reply: traceReply.index, gapMs: traceRound(gap, 1), chunk: traceReply.chunks + 1 });
            }
        }
        traceReply.chunks  += 1;
        traceReply.bytes   += bytes;
        traceReply.audioMs += ((bytes / 2) / (sampleRate || 24000)) * 1000;  // PCM16 mono
        traceReply.lastChunkT = now;
    }

    function traceReplyEnd() {
        if (!traceCall || !traceReply) { traceReply = null; return; }
        const r = traceReply;
        traceReply = null;
        if (!r.chunks) return;

        const wallMs = r.lastChunkT - r.firstChunkT;
        const sorted = r.gaps.slice().sort(function (a, b) { return a - b; });

        // Percentiles alone hide the shape of the distribution. Seven buckets
        // cost nothing to store and show at a glance whether delivery was
        // steady or arrived in clumps.
        const TRACE_GAP_BUCKETS = [20, 50, 100, 200, 400, 800];
        const gapHist = [0, 0, 0, 0, 0, 0, 0];
        for (let gi = 0; gi < r.gaps.length; gi++) {
            let bi = TRACE_GAP_BUCKETS.length;
            for (let bj = 0; bj < TRACE_GAP_BUCKETS.length; bj++) {
                if (r.gaps[gi] < TRACE_GAP_BUCKETS[bj]) { bi = bj; break; }
            }
            gapHist[bi] += 1;
        }
        const summary = {
            reply: r.index,
            chunks: r.chunks,
            kb: traceRound(r.bytes / 1024, 1),
            audioMs: Math.round(r.audioMs),
            wallMs: Math.round(wallMs),
            // The verdict metric. A single-chunk reply has no interval to
            // measure, so it reports null rather than a meaningless number.
            deliveryRatio: (r.chunks > 1 && wallMs > 0) ? traceRound(r.audioMs / wallMs, 2) : null,
            gapP50: tracePct(sorted, 50),
            gapP95: tracePct(sorted, 95),
            gapMax: sorted.length ? traceRound(sorted[sorted.length - 1], 1) : 0,
            gapHist: gapHist,          // counts for <20, <50, <100, <200, <400, <800, 800+ ms
            underruns: r.underruns,
            seams: r.seams || 0,       // harmless timeline joins; should not affect anything
            interrupts: r.interrupts,
            primeWaitMs: r.primeWaitMs,
            primeQueuedMs: r.primeQueuedMs,
            startBufferMs: r.startBufferMs,
            minLookaheadMs: r.minLookaheadMs,
        };
        traceCall.replyCount += 1;
        traceCall.replies.push(summary);
        traceAdd('reply_end', summary);
    }

    function traceMicChunk(maxVal) {
        if (!traceCall) return;
        const now = traceNow();
        if (!traceMic) traceMic = { start: now, n: 0, peak: 0, voiced: 0 };
        traceMic.n    += 1;
        traceMic.peak  = Math.max(traceMic.peak, maxVal || 0);
        if ((maxVal || 0) > 800) traceMic.voiced += 1;
        traceCall.micChunks += 1;
        if ((now - traceMic.start) >= TRACE_MIC_BUCKET_MS) {
            traceAdd('mic', { n: traceMic.n, peak: traceMic.peak, voicedPct: Math.round((traceMic.voiced / traceMic.n) * 100) });
            traceCall.micBuckets += 1;
            if (traceMic.peak < 200) traceCall.micQuietBuckets += 1;
            traceMic = null;
        }
    }

    function traceCallEnd(reason) {
        if (!traceCall) return;
        traceReplyEnd();
        // Guard against a DOM Event arriving here from a listener bound
        // straight to endCall — it would serialise as noise in the report.
        traceCall.reason        = (typeof reason === 'string') ? reason : '';
        traceCall.endedAt       = new Date().toISOString();
        traceCall.durationMs    = Math.round(traceNow() - traceCall.t0);
        traceCall.connectionEnd = traceConnection();
        traceAdd('call_end', { reason: traceCall.reason, durationMs: traceCall.durationMs });
        traceCall.events = traceEvents.slice(-TRACE_STORE_EVENTS);
        traceStore(traceCall);
        traceCall = null;
    }

    // Persisted so a reflexive tab close after a bad call does not destroy the
    // only evidence. Capped hard: three calls, trimmed events.
    function traceStore(call) {
        try {
            const raw  = window.localStorage.getItem(TRACE_STORE_KEY);
            const list = raw ? JSON.parse(raw) : [];
            list.push(call);
            while (list.length > TRACE_STORE_CALLS) list.shift();
            window.localStorage.setItem(TRACE_STORE_KEY, JSON.stringify(list));
        } catch (e) {
            // Private mode, disabled storage, or quota. The live object still
            // works for the current page, so this is not worth surfacing.
            window.SMVAAudioDebug.traceStoreError = String(e && e.message || e);
        }
    }

    function traceVerdict(call) {
        const out  = [];
        const reps = call.replies || [];

        if (!reps.length) {
            out.push('NO AUDIO: the agent never sent any audio in this call.');
        }
        const rated = reps.filter(function (r) { return r.deliveryRatio !== null; });
        const slow  = rated.filter(function (r) { return r.deliveryRatio < 1; });
        if (slow.length) {
            const worst = Math.min.apply(null, slow.map(function (r) { return r.deliveryRatio; }));
            out.push('UPSTREAM: ' + slow.length + '/' + rated.length + ' replies arrived slower than realtime (worst ratio ' + worst + '). No local buffer size can fix this — the backend or the link is the bottleneck.');
        }
        const bursty = rated.filter(function (r) { return r.gapP95 > 300; });
        if (bursty.length) {
            out.push('JITTER: ' + bursty.length + '/' + rated.length + ' replies had p95 arrival gaps over 300ms. Audio is arriving in bursts — a larger start cushion absorbs this.');
        }
        const under = reps.reduce(function (n, r) { return n + r.underruns; }, 0);
        if (under) out.push('UNDERRUNS: ' + under + ' — playback ran dry and the listener heard a break.');

        const firstUnder = reps.filter(function (r) { return r.reply <= 2 && r.underruns > 0; }).length;
        if (firstUnder) out.push('EARLY-CALL: the break happened in the first two replies, when the adaptive cushion is still at its floor.');

        if (call.micChunks === 0) {
            out.push('MIC DEAD: no audio was captured at all. The microphone path failed, not the network.');
        } else if (call.micBuckets && call.micQuietBuckets / call.micBuckets > 0.9) {
            out.push('MIC QUIET: ' + call.micQuietBuckets + '/' + call.micBuckets + ' windows were near-silent. Check the input device.');
        }
        const ints = reps.reduce(function (n, r) { return n + r.interrupts; }, 0);
        if (ints > 2) out.push('BARGE-IN: ' + ints + ' interrupts. Room noise or speaker echo may be cutting the agent off.');

        if (call.wsCloseCode && call.wsCloseCode !== 1000 && call.wsCloseCode !== 1005) {
            out.push('WS CLOSE: code ' + call.wsCloseCode + ' — the connection did not close cleanly.');
        }
        if (!out.length) out.push('CLEAN: audio arrived at or above realtime with no underruns.');
        return out;
    }

    const SMVATrace = {
        current: function () { return traceCall; },
        events:  function () { return traceEvents.slice(); },
        stored:  function () {
            try { return JSON.parse(window.localStorage.getItem(TRACE_STORE_KEY) || '[]'); } catch (e) { return []; }
        },
        clear: function () {
            try { window.localStorage.removeItem(TRACE_STORE_KEY); } catch (e) {}
            traceEvents = [];
            return 'Trace history cleared.';
        },
        dump: function () {
            const calls = SMVATrace.stored();
            if (traceCall) {
                const live = JSON.parse(JSON.stringify(traceCall));
                live.events = traceEvents.slice(-TRACE_STORE_EVENTS);
                live.inProgress = true;
                calls.push(live);
            }
            return JSON.stringify({
                format: 'smva-trace/1',
                pluginVersion: CONFIG.pluginVersion,
                generatedAt: new Date().toISOString(),
                calls: calls,
            }, null, 2);
        },
        // The clipboard API is blocked on plain-http sites, which is exactly
        // where trouble tends to be reported from. Saving a file always works.
        download: function () {
            const blob = new Blob([SMVATrace.dump()], { type: 'application/json' });
            const url  = URL.createObjectURL(blob);
            const a    = document.createElement('a');
            a.href = url;
            a.download = 'smva-trace-' + new Date().toISOString().replace(/[:.]/g, '-') + '.json';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
            return 'Saved to your Downloads folder.';
        },
        copy: function () {
            const text = SMVATrace.dump();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                return navigator.clipboard.writeText(text)
                    .then(function () { return 'Trace copied (' + Math.round(text.length / 1024) + ' KB). Paste it into tools/smva-trace-analyzer.html'; })
                    .catch(function () { console.log(text); return 'Clipboard blocked — the trace was printed above instead.'; });
            }
            console.log(text);
            return 'No clipboard API — the trace was printed above instead.';
        },
        summary: function () {
            const calls = SMVATrace.dump ? JSON.parse(SMVATrace.dump()).calls : [];
            if (!calls.length) { console.log('[SMVA] No calls recorded yet.'); return; }
            calls.forEach(function (call, i) {
                console.group('[SMVA] Call ' + (i + 1) + '/' + calls.length + ' — v' + call.pluginVersion + ' — ' + Math.round((call.durationMs || 0) / 1000) + 's' + (call.inProgress ? ' (in progress)' : ''));
                if (call.connectionStart) console.log('Link:', call.connectionStart.effectiveType, call.connectionStart.downlinkMbps + ' Mbps', 'rtt ' + call.connectionStart.rttMs + 'ms');
                if (call.replies && call.replies.length && console.table) console.table(call.replies);
                traceVerdict(call).forEach(function (line) { console.log('  • ' + line); });
                console.groupEnd();
            });
            return 'Run SMVATrace.copy() to export the full trace.';
        },
    };
    window.SMVATrace = SMVATrace;

    const MIC = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
    const CHAT_IC = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
    const AI_IC = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/></svg>';
    // A handset, not a speech bubble: on a voice-capable site the launcher should
    // say "you can talk to this", which is the one thing a chat widget can't do.
    const PHONE_IC = '<svg class="smva-hs-ic" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
    // Sound leaving the handset. Arcs rather than the expanding box-shadow ring
    // every other chat widget uses — and it echoes the signal marks on a phone.
    const WAVES_SVG = '<svg id="smva-waves" viewBox="0 0 100 100" aria-hidden="true"><path d="M62 30a28 28 0 0 1 0 40"/><path d="M70 22a40 40 0 0 1 0 56"/></svg>';
    const END_IC = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
    const SEND_IC = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>';
    const SPK_ON_IC = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M19 5a10 10 0 0 1 0 14"/></svg>';
    const SPK_OFF_IC = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="22" y1="9" x2="16" y2="15"/><line x1="16" y1="9" x2="22" y2="15"/></svg>';
    const CLOSE_IC = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

    function h(id) { return document.getElementById(id); }
    function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }

    // The nonce printed with the page expires after 12 to 24 hours, and a page
    // cache can serve that HTML for much longer. WordPress then refuses the
    // save with a 403, which used to be swallowed: no lead stored, no email to
    // the owner. So a refused save fetches a fresh nonce and is sent once more.
    function fetchFreshNonce() {
        return fetch(CONFIG.ajaxUrl + '?action=smva_widget_nonce&_=' + Date.now(), { method: 'GET', credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                var n = (j && j.data && j.data.nonce) || '';
                if (n) CONFIG.widgetNonce = n;
                return n;
            })
            .catch(function () { return ''; });
    }
    // POSTs `body` to admin-ajax with the nonce filled in, and resolves to the
    // parsed JSON reply (null when it is not JSON).
    function postWithNonce(body) {
        function send() {
            body.set('nonce', CONFIG.widgetNonce);
            return fetch(CONFIG.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() });
        }
        return (CONFIG.widgetNonce ? send() : fetchFreshNonce().then(send))
            .then(function (r) {
                if (r.status !== 403) return r;
                return fetchFreshNonce().then(function (n) { return n ? send() : r; });
            })
            .then(function (r) { return r.json().catch(function () { return null; }); });
    }

    /*
     * Keyboard and screen-reader behaviour of the panel.
     *
     * It was marked aria-modal, which tells a screen reader the rest of the
     * page is unavailable. It is not: the panel floats over a page that stays
     * fully usable, so that claim is gone. What a dialog does owe a keyboard
     * user is here instead: focus moves into it when they open it, Escape
     * closes it, and focus goes back to the button they opened it with.
     */
    var smvaLastLauncher = null;
    function smvaFocusPanel(launcher) {
        var panel = h('smva-panel');
        if (!panel || panel.classList.contains('hide')) return;
        smvaLastLauncher = launcher || null;
        // Straight to the message box with a mouse and keyboard. On a touch
        // screen that would throw the on-screen keyboard over the panel the
        // visitor has not read yet, so the panel itself takes focus there.
        var input = h('smva-input');
        var fine = !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
        var target = (fine && input && input.offsetParent !== null) ? input : panel;
        try { target.focus({ preventScroll: true }); } catch (e) {}
    }
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' && e.key !== 'Esc') return;
        var panel = h('smva-panel');
        if (!panel || panel.classList.contains('hide')) return;
        // The same thing the close button does, whichever layout is showing.
        var x = h('smva-x');
        if (x) x.click(); else panel.classList.add('hide');
        var back = (smvaLastLauncher && document.body.contains(smvaLastLauncher)) ? smvaLastLauncher : h('smva-fab');
        if (back) { try { back.focus(); } catch (e2) {} }
    });

    function saveLeadFragment(field, label, value, source) {
        if (!CONFIG.ajaxUrl || !value) return;
        const body = new URLSearchParams();
        body.append('action', 'smva_capture_lead_fragment');
        body.append('session_id', widgetSessionId);
        body.append('field', field || 'message');
        body.append('label', label || field || 'Message');
        body.append('value', value);
        body.append('source', source || 'Voice widget');
        postWithNonce(body)
            .then(function(json){
                window.SMVAAudioDebug.lastLeadFragmentSavedAt = Date.now();
                window.SMVAAudioDebug.lastLeadFragmentResponse = json;
            })
            .catch(function(err){
                window.SMVAAudioDebug.lastLeadFragmentError = String(err && err.message || err);
            });
    }
    // Send the WHOLE lead in one request (never split into fragments) so the owner
    // notification email carries the complete record and fires immediately.
    function saveLeadComplete(lead, source) {
        if (!CONFIG.ajaxUrl || !lead) return;
        var name  = lead.name || '';
        var email = lead.email || '';
        var phone = lead.phone || '';
        var notes = lead.notes || lead.message || '';
        if (!name && !email && !phone && !notes) return;
        const body = new URLSearchParams();
        body.append('action', 'smva_capture_lead');
        body.append('session_id', widgetSessionId);
        body.append('name', name);
        body.append('email', email);
        body.append('phone', phone);
        body.append('notes', notes);
        body.append('source', source || 'Voice widget');
        postWithNonce(body)
            .then(function(json){
                window.SMVAAudioDebug.lastLeadResponse = json;
                // Only a stored lead counts. A refused or failed save used to
                // be reported to GTM as a conversion all the same.
                if (!json || !json.success) {
                    window.SMVAAudioDebug.lastLeadError = 'Lead was not stored';
                    return;
                }
                window.SMVAAudioDebug.lastLeadSavedAt = Date.now();
                // Push to GTM's dataLayer so ad platforms (Google Ads, etc.) can fire
                // conversion tags off this event. The widget itself has no tag IDs —
                // wiring the GTM trigger/tag is done in the GTM container, not here.
                if (window.dataLayer && typeof window.dataLayer.push === 'function') {
                    window.dataLayer.push({ event: 'smva_lead_captured', lead_source: source || 'Widget' });
                }
            })
            .catch(function(err){
                window.SMVAAudioDebug.lastLeadError = String(err && err.message || err);
            });
    }
    function setSt(txt) { const e = h('smva-status'); if(e) { e.dir = 'auto'; e.textContent = txt; } }

    // Short-lived, origin-scoped credential for the backend, fetched fresh at
    // call time from the WordPress proxy (which holds the real license key and
    // internal token server-side). The widget never sees those long-lived
    // secrets, so they no longer sit in page source for any visitor or
    // third-party script to lift and replay from another origin.
    var _wsToken = null, _wsTokenExp = 0;
    async function getWsToken() {
        var now = Date.now();
        if (_wsToken && now < _wsTokenExp) return _wsToken;
        if (!CONFIG.ajaxUrl) return null;
        try {
            var res = await fetch(CONFIG.ajaxUrl + '?action=smva_ws_token', { method: 'GET', credentials: 'same-origin' });
            var j = await res.json();
            // WordPress wp_send_json_success wraps the payload in { success, data }.
            var data = (j && j.data) ? j.data : j;
            if (data && data.token) {
                _wsToken = data.token;
                // Refresh a minute before the server's own expiry.
                _wsTokenExp = now + Math.max(0, ((data.expires_in || 900) - 60) * 1000);
                return _wsToken;
            }
        } catch (e) {}
        return null;
    }

    /* ── "Call me now" ─────────────────────────────────────────────────────
       The visitor leaves a US or Canadian number, agrees to an AI call, proves
       the number with a texted code, and the assistant phones them. Everything
       is decided server-side; this only draws the steps. Off unless the owner
       turned it on (CONFIG.callbackEnabled), so other sites never run any of it. */
    var cb = { step: 'form', id: null, cfg: null, busy: false, err: '', name: '', phoneRaw: '', agree: false, endKey: '', retry: false, timer: null };
    var CB_ERR = {
        no_consent: 'cb_agree_needed', bad_phone: 'cb_bad_phone', blocked: 'cb_blocked',
        wrong_code: 'cb_wrong_code', expired: 'cb_expired', too_many: 'cb_expired', too_soon: 'cb_too_soon',
        disabled: 'cb_unavailable', no_line: 'cb_unavailable', no_voice_plan: 'cb_unavailable', over_quota: 'cb_unavailable'
    };

    function cbPost(path, body) {
        return getWsToken().then(function (tok) {
            if (!tok) throw new Error('no token');
            body.session_token = tok;
            return fetch(CONFIG.apiUrl + '/v1/plugin/callback/' + path, {
                method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j || {} }; });
            });
        });
    }

    function cbFinish(key, retry) {
        clearInterval(cb.timer);
        cb.step = 'end'; cb.endKey = key; cb.retry = retry; cb.busy = false;
        cbRender();
    }

    // Outside calling hours the form cannot work, so say when it can, and say it
    // before the visitor has typed a number rather than after.
    function cbClosed() { return !!(cb.cfg && cb.cfg.open_now === false); }
    function cbClosedText() {
        var hours = (cb.cfg && cb.cfg.hours) || '9:00–20:00';
        if (cb.cfg && cb.cfg.timezone) hours += ' (' + cb.cfg.timezone + ')';
        return t('cb_closed').replace('%s', hours);
    }

    function cbRender() {
        var el = h('smva-cb'); if (!el) return;
        var back = '<button type="button" class="smva-cb-back" id="smva-cb-back">' + esc(t('cb_back')) + '</button>';
        var err = cb.err ? '<div class="smva-cb-err" role="alert">' + esc(cb.err) + '</div>' : '';
        var title = '<div class="smva-cb-t">' + esc(t('cb_title')) + '</div>';
        var html = '';
        if (cb.step === 'loading') {
            html = title + '<div class="smva-cb-note">' + esc(t('connecting')) + '</div>';
        } else if (cb.step === 'form') {
            html = title
                + (cbClosed() ? '<div class="smva-cb-note" role="status">' + esc(cbClosedText()) + '</div>' : '')
                + '<input class="smva-cf-input" id="smva-cb-name" type="text" maxlength="120" autocomplete="name" placeholder="' + esc(t('cb_name')) + '" value="' + esc(cb.name) + '">'
                + '<input class="smva-cf-input" id="smva-cb-phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="' + esc(t('cb_phone')) + '" value="' + esc(cb.phoneRaw) + '">'
                + '<label class="smva-cb-consent"><input type="checkbox" id="smva-cb-agree"' + (cb.agree ? ' checked' : '') + '><span>' + esc((cb.cfg && cb.cfg.consent_text) || '') + '</span></label>'
                + err
                + '<button type="button" class="smva-btn smva-btn-start" id="smva-cb-send"' + (cb.busy || cbClosed() ? ' disabled' : '') + '>' + esc(t('cb_send')) + '</button>' + back;
        } else if (cb.step === 'code') {
            html = title
                + '<div class="smva-cb-note">' + esc(t('cb_code_sent').replace('%s', cb.phoneRaw)) + '</div>'
                + '<input class="smva-cf-input" id="smva-cb-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="' + esc(t('cb_code')) + '">'
                + err
                + '<button type="button" class="smva-btn smva-btn-start" id="smva-cb-confirm"' + (cb.busy ? ' disabled' : '') + '>' + esc(t('cb_confirm')) + '</button>' + back;
        } else if (cb.step === 'wait') {
            html = title + '<div class="smva-cb-note" role="status">' + esc(t('cb_calling')) + '</div>' + back;
        } else {
            html = title + '<div class="smva-cb-note" role="status">' + esc(t(cb.endKey)) + '</div>'
                + (cb.retry ? '<button type="button" class="smva-btn smva-btn-start" id="smva-cb-again">' + esc(t('cb_again')) + '</button>' : '')
                + back;
        }
        el.innerHTML = html;
    }

    function cbReadForm() {
        var n = h('smva-cb-name'), p = h('smva-cb-phone'), a = h('smva-cb-agree');
        if (n) cb.name = n.value; if (p) cb.phoneRaw = p.value; if (a) cb.agree = a.checked;
    }

    function cbOpen() {
        var el = h('smva-cb'); if (!el) return;
        el.classList.add('show');
        if (cb.step === 'end' && cb.endKey !== 'cb_unavailable') { cb.step = 'form'; cb.err = ''; }
        // Only the form needs a fresh answer to "are we open"; a call in progress must not be reset.
        if (cb.cfg && (cb.step !== 'form' || Date.now() - cb.cfgAt < 120000)) { cbRender(); return; }
        cb.step = 'loading'; cbRender();
        cbPost('config', { locale: CONFIG.lang }).then(function (r) {
            if (!r.ok || !r.j.available) { cb.cfg = {}; cb.cfgAt = Date.now(); cbFinish('cb_unavailable', false); return; }
            cb.cfg = r.j; cb.cfgAt = Date.now(); cb.step = 'form'; cbRender();
        }).catch(function () { cbFinish('cb_error', false); });
    }

    // What the visitor has asked in the chat, so the call can start from it.
    function cbTopic() {
        var said = [];
        for (var i = 0; i < chatHistory.length; i++) { if (chatHistory[i].role === 'user') said.push(String(chatHistory[i].content || '')); }
        return said.slice(-3).join(' / ').slice(0, 400);
    }

    function cbSend() {
        cbReadForm();
        if (cbClosed()) return;
        if (!cb.agree) { cb.err = t('cb_agree_needed'); cbRender(); return; }
        cb.err = ''; cb.busy = true; cbRender();
        cbPost('request', {
            phone: cb.phoneRaw, name: cb.name, consent: true, locale: CONFIG.lang, topic: cbTopic(),
            page: location.origin + location.pathname
        }).then(function (r) {
            cb.busy = false;
            if (!r.ok && r.j.code === 'outside_hours') {
                // The sheet was opened before the calling hours ended, or the page's clock differs.
                if (cb.cfg) cb.cfg.open_now = false;
                cb.err = ''; cbRender(); return;
            }
            if (!r.ok) { cb.err = t(CB_ERR[r.j.code] || 'cb_error'); cbRender(); return; }
            cb.id = r.j.id; cb.step = 'code'; cbRender();
        }).catch(function () { cb.busy = false; cb.err = t('cb_error'); cbRender(); });
    }

    function cbConfirm() {
        var c = h('smva-cb-code'); var code = c ? c.value.replace(/\D/g, '') : '';
        cb.err = ''; cb.busy = true; cbRender();
        cbPost('verify', { id: cb.id, code: code }).then(function (r) {
            cb.busy = false;
            if (!r.ok) {
                // A dead request cannot be retried with another code: start over.
                if (r.j.code === 'expired' || r.j.code === 'too_many' || r.j.code === 'already_used' || r.j.code === 'not_found') {
                    cb.step = 'form'; cb.id = null;
                }
                cb.err = t(CB_ERR[r.j.code] || 'cb_error'); cbRender(); return;
            }
            cb.step = 'wait'; cbRender(); cbPoll();
        }).catch(function () { cb.busy = false; cb.err = t('cb_error'); cbRender(); });
    }

    function cbPoll() {
        var n = 0;
        clearInterval(cb.timer);
        cb.timer = setInterval(function () {
            n++;
            cbPost('status', { id: cb.id }).then(function (r) {
                var s = r.j && r.j.status;
                if (s === 'answered') cbFinish('cb_answered', false);
                else if (s === 'voicemail') cbFinish('cb_voicemail', true);
                else if (s === 'no_answer') cbFinish('cb_missed', true);
                else if (s === 'failed' || s === 'expired') cbFinish('cb_failed', true);
            }).catch(function () {});
            if (n >= 30) cbFinish('cb_missed', true);
        }, 3000);
    }

    function cbWire() {
        ['smva-cb-open', 'smva-cb-open-chat'].forEach(function (id) { if (h(id)) h(id).addEventListener('click', cbOpen); });
        h('smva-cb').addEventListener('click', function (e) {
            var id = e.target && e.target.id;
            if (id === 'smva-cb-back') { cbReadForm(); h('smva-cb').classList.remove('show'); }
            else if (id === 'smva-cb-send') cbSend();
            else if (id === 'smva-cb-confirm') cbConfirm();
            else if (id === 'smva-cb-again') { cb.step = 'form'; cb.id = null; cb.err = ''; cbRender(); }
        });
    }

    function saveChatHistory() {
        if (!chatHistory.length || !CONFIG.ajaxUrl) return;
        if (!chatSessionId) {
            chatSessionId = sessionStorage.getItem('smva_chat_sid');
            if (!chatSessionId) {
                chatSessionId = 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,function(c){var r=Math.random()*16|0;return(c==='x'?r:(r&0x3|0x8)).toString(16);});
                sessionStorage.setItem('smva_chat_sid', chatSessionId);
            }
        }
        var toSave = chatHistory.slice(chatSavedCount);
        if (!toSave.length) return;
        var savedBefore = chatHistory.length;
        // apiUrl stays the bare host (its hardcoded fallback above depends on
        // that), so the API version goes here.
        fetch(CONFIG.apiUrl + '/v1/plugin/license/chat/save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                session_token: _wsToken,
                session_id: chatSessionId,
                messages: chatHistory.slice(chatSavedCount),
            })
        }).then(function(){ chatSavedCount = savedBefore; sessionStorage.setItem('smva_chat_saved', savedBefore); }).catch(function(){});
    }

    function injectThemeStyles(theme, c) {
        var ts = document.createElement('style');
        ts.id = 'smva-theme-css';
        var existing = document.getElementById('smva-theme-css');
        if (existing) existing.remove();
        var css = '';
        if (theme === 'floating') {
            css = ['#smva-panel{border-radius:20px!important;border:none!important;box-shadow:0 12px 48px rgba(0,0,0,.18)!important}','.smva-hdr{background:#fff!important;border-bottom:0.5px solid #f0f0f0!important}','.smva-hn{color:#111827!important}.smva-hs{color:#10b981!important}','.smva-hs::before{background:#10b981!important}','.smva-x{background:rgba(0,0,0,.06)!important;color:#374151!important}','.smva-msg-bot{box-shadow:0 2px 12px rgba(0,0,0,.08)!important}','.smva-msg-user{box-shadow:0 2px 12px rgba(0,0,0,.15)!important}'].join('');
        } else if (theme === 'soft') {
            css = ['#smva-panel{border-radius:26px!important;box-shadow:0 4px 24px rgba(0,0,0,.08)!important}','.smva-hdr{background:#fff!important;border-bottom:0.5px solid #f0f0f0!important}','.smva-hn{color:#111827!important}.smva-hs{color:#10b981!important}','.smva-hs::before{background:#10b981!important}','.smva-x{background:rgba(0,0,0,.06)!important;color:#374151!important}','.smva-msg-bot{border:0.5px solid #e5e7eb!important}','.smva-voice-ft,.smva-chat-ft{background:#f9fafb!important}','.smva-input{border-radius:20px!important}','.smva-send{border-radius:50%!important}'].join('');
        } else if (theme === 'dark') {
            css = ['#smva-panel{background:#0f172a!important;border:0.5px solid rgba(99,102,241,.3)!important}','.smva-hdr{background:#0f172a!important;border-bottom:0.5px solid rgba(255,255,255,.06)!important}','.smva-hn{color:#e0e7ff!important}.smva-hs{color:#4ade80!important}','.smva-hs::before{background:#4ade80!important}','.smva-x{background:rgba(255,255,255,.1)!important;color:#e0e7ff!important}','.smva-tabs{background:#0f172a!important;border-bottom:0.5px solid rgba(255,255,255,.08)!important}','.smva-tab-btn{color:rgba(255,255,255,.4)!important}','.smva-tab-btn.active{color:#818cf8!important;border-bottom-color:#818cf8!important;background:#1e293b!important}','.smva-msgs{background:#0f172a!important}','.smva-msg-bot{background:rgba(255,255,255,.06)!important;color:#e2e8f0!important;border:0.5px solid rgba(255,255,255,.1)!important}','.smva-msg-user{background:rgba(99,102,241,.4)!important;color:#c7d2fe!important}','.smva-voice-body{background:#0a0f1e!important}','.smva-status-text{color:rgba(255,255,255,.4)!important}','.smva-rec-notice{color:rgba(255,255,255,.3)!important}','.smva-timer{color:#e0e7ff!important}','.smva-voice-ft,.smva-chat-ft{background:#0f172a!important;border-top:0.5px solid rgba(255,255,255,.06)!important}','.smva-input{background:rgba(255,255,255,.06)!important;border:0.5px solid rgba(255,255,255,.12)!important;color:#e2e8f0!important}','.smva-send{background:rgba(99,102,241,.5)!important}','.smva-suggestions{border-top:0.5px solid rgba(255,255,255,.06)!important;background:#0f172a!important}','.smva-chip{background:rgba(255,255,255,.06)!important;border-color:rgba(99,102,241,.4)!important;color:#818cf8!important}','.smva-btn-start{background:#6366f1!important}','#smva-text-panel{background:#1e293b!important;border-top:0.5px solid rgba(255,255,255,.08)!important}','#smva-text-label{color:#818cf8!important}','#smva-cb{background:#0f172a!important;color:#e2e8f0!important}','.smva-cb-note,.smva-cb-consent,.smva-cb-back{color:rgba(226,232,240,.7)!important}','#smva-text-input{background:rgba(255,255,255,.06)!important;border-color:rgba(99,102,241,.4)!important;color:#e2e8f0!important}','.smva-dt{background:rgba(255,255,255,.06)!important;border-color:rgba(255,255,255,.12)!important}','.smva-dt-value{color:#e2e8f0!important}','.smva-dt-label{color:rgba(226,232,240,.6)!important}','.smva-opts-title{color:rgba(226,232,240,.6)!important}','.smva-dt-btn{background:rgba(255,255,255,.1)!important;color:#e2e8f0!important;border-color:rgba(255,255,255,.15)!important}','.smva-dt-primary{background:#6366f1!important;color:#fff!important;border-color:transparent!important}'].join('');
        } else if (theme === 'glass') {
            css = ['#smva-panel{background:rgba(255,255,255,.55)!important;border:1px solid rgba(255,255,255,.8)!important;backdrop-filter:blur(20px) saturate(160%)!important;-webkit-backdrop-filter:blur(20px) saturate(160%)!important;box-shadow:0 8px 32px rgba(0,0,0,.12),inset 0 0.5px 0 rgba(255,255,255,.9)!important;border-radius:20px!important}','.smva-hdr{background:rgba(255,255,255,.35)!important;border-bottom:0.5px solid rgba(255,255,255,.6)!important}','.smva-hn{color:#1e293b!important}','.smva-hs{color:#475569!important}','.smva-hs::before{background:#10b981!important}','.smva-x{background:rgba(0,0,0,.06)!important;color:#374151!important;border:0.5px solid rgba(0,0,0,.1)!important}','.smva-tabs{background:rgba(255,255,255,.25)!important;border-bottom:0.5px solid rgba(0,0,0,.06)!important}','.smva-tab-btn{color:#64748b!important}','.smva-tab-btn.active{color:#1e293b!important;border-bottom-color:#1e293b!important;background:rgba(255,255,255,.4)!important}','.smva-msgs{background:transparent!important}','.smva-msg-bot{background:rgba(255,255,255,.6)!important;color:#1e293b!important;border:0.5px solid rgba(255,255,255,.9)!important;backdrop-filter:blur(8px)!important}','.smva-msg-user{background:rgba(30,41,59,.75)!important;color:#fff!important;backdrop-filter:blur(8px)!important}','.smva-voice-body{background:rgba(255,255,255,.2)!important}','.smva-status-text{color:#64748b!important}','.smva-rec-notice{color:#94a3b8!important}','.smva-timer{color:#1e293b!important}','.smva-btn-start{background:rgba(30,41,59,.8)!important;color:#fff!important;border:none!important}','.smva-btn-end{background:rgba(220,38,38,.15)!important;color:#b91c1c!important}','.smva-voice-ft,.smva-chat-ft{background:rgba(255,255,255,.3)!important;border-top:0.5px solid rgba(0,0,0,.06)!important}','.smva-input{background:rgba(255,255,255,.6)!important;border:0.5px solid rgba(0,0,0,.1)!important;color:#1e293b!important}','.smva-input::placeholder{color:#94a3b8!important}','.smva-send{background:rgba(30,41,59,.8)!important;border:none!important}','.smva-suggestions{background:rgba(255,255,255,.2)!important;border-top:0.5px solid rgba(0,0,0,.05)!important}','.smva-chip{background:rgba(255,255,255,.5)!important;border-color:rgba(0,0,0,.1)!important;color:#374151!important}','.smva-chip:hover{background:rgba(30,41,59,.8)!important;color:#fff!important;border-color:transparent!important}','#smva-text-panel{background:rgba(255,255,255,.4)!important;backdrop-filter:blur(8px)!important}'].join('');
        } else if (theme === 'gradient') {
            css = ['#smva-panel{border-radius:20px!important}','.smva-hdr{background:linear-gradient(135deg,#667eea,#764ba2)!important}','.smva-msg-user{background:linear-gradient(135deg,#667eea,#764ba2)!important}','.smva-send{background:linear-gradient(135deg,#667eea,#764ba2)!important}','.smva-btn-start{background:linear-gradient(135deg,#667eea,#764ba2)!important}','.smva-tab-btn.active{color:#764ba2!important;border-bottom-color:#764ba2!important}','.smva-chip{color:#764ba2!important;border-color:rgba(118,75,162,.3)!important}','.smva-chip:hover{background:#764ba2!important;color:#fff!important}','#smva-text-send{background:linear-gradient(135deg,#667eea,#764ba2)!important}'].join('');
        } else if (theme === 'aurora') {
            // Night glass lit from above by the owner's own colour.
            var aL = mixHex(c, '#ffffff', 0.35);
            css = ['#smva-panel{background:radial-gradient(120% 60% at 50% -10%,'+c+'55 0,transparent 60%),radial-gradient(80% 50% at 100% 0,'+aL+'33 0,transparent 60%),#0b1020!important;border:1px solid rgba(255,255,255,.08)!important;border-radius:22px!important;box-shadow:0 24px 60px -18px rgba(2,6,23,.7)!important}','.smva-hdr{background:transparent!important;border-bottom:1px solid rgba(255,255,255,.06)!important}','.smva-av{background:rgba(255,255,255,.1)!important}','.smva-hn{color:#f8fafc!important}.smva-hs{color:rgba(248,250,252,.6)!important}','.smva-x{background:rgba(255,255,255,.08)!important;color:#e2e8f0!important}','.smva-tabs{background:transparent!important;border-bottom:1px solid rgba(255,255,255,.06)!important}','.smva-tab-btn{color:rgba(248,250,252,.45)!important}','.smva-tab-btn.active{color:#fff!important;border-bottom-color:'+aL+'!important;background:rgba(255,255,255,.04)!important}','.smva-msgs{background:transparent!important}','.smva-msg-bot{background:rgba(255,255,255,.07)!important;color:#e2e8f0!important;border:1px solid rgba(255,255,255,.08)!important}','.smva-msg-user{background:linear-gradient(135deg,'+aL+','+c+')!important;color:#fff!important;box-shadow:0 6px 18px -6px '+c+'aa!important}','.smva-voice-body{background:transparent!important}','.smva-status-text{color:rgba(248,250,252,.55)!important}','.smva-rec-notice{color:rgba(248,250,252,.35)!important}','.smva-timer{color:#f8fafc!important}','.smva-progress{background:rgba(255,255,255,.1)!important}','.smva-voice-ft,.smva-chat-ft{background:rgba(2,6,23,.35)!important;border-top:1px solid rgba(255,255,255,.06)!important}','.smva-input{background:rgba(255,255,255,.06)!important;border:1px solid rgba(255,255,255,.12)!important;color:#f1f5f9!important}','.smva-input::placeholder{color:rgba(241,245,249,.4)!important}','.smva-btn-start{background:linear-gradient(135deg,'+aL+','+c+')!important;box-shadow:0 8px 22px -8px '+c+'!important}','.smva-btn-end{background:rgba(239,68,68,.16)!important;color:#fca5a5!important}','.smva-suggestions{background:transparent!important;border-top:1px solid rgba(255,255,255,.06)!important}','.smva-chip{background:rgba(255,255,255,.05)!important;border-color:rgba(255,255,255,.14)!important;color:#e2e8f0!important}','.smva-typing{background:rgba(255,255,255,.07)!important}','#smva-text-panel{background:rgba(2,6,23,.5)!important;border-top:1px solid rgba(255,255,255,.08)!important}','#smva-text-label{color:'+aL+'!important}','#smva-cb{background:#0b1020!important;color:#f1f5f9!important}','.smva-cb-note,.smva-cb-consent,.smva-cb-back{color:rgba(241,245,249,.7)!important}','#smva-text-input{background:rgba(255,255,255,.06)!important;border-color:rgba(255,255,255,.14)!important;color:#f1f5f9!important}','.smva-dt{background:rgba(255,255,255,.06)!important;border-color:rgba(255,255,255,.12)!important}','.smva-dt-value{color:#e2e8f0!important}','.smva-dt-label,.smva-opts-title{color:rgba(226,232,240,.6)!important}','.smva-dt-btn{background:rgba(255,255,255,.1)!important;color:#e2e8f0!important;border-color:rgba(255,255,255,.15)!important}','.smva-dt-primary{background:'+c+'!important;color:#fff!important;border-color:transparent!important}'].join('');
        } else if (theme === 'minimal') {
            // Ink on paper: the colour is kept for the one button that matters.
            css = ['#smva-panel{border-radius:16px!important;border:1px solid #e7e5e4!important;box-shadow:0 1px 2px rgba(0,0,0,.04),0 20px 44px -20px rgba(0,0,0,.28)!important}','.smva-hdr{background:#fff!important;border-bottom:1px solid #f0efee!important;padding:15px 16px!important}','.smva-av{background:#f5f5f4!important;color:#1c1917!important}','.smva-hn{color:#1c1917!important;font-size:15px!important}','.smva-hs{color:#78716c!important}','.smva-x{background:transparent!important;color:#78716c!important}','.smva-x:hover{background:#f5f5f4!important}','.smva-tabs{background:#fff!important;border-bottom:1px solid #f0efee!important;padding:0 8px!important}','.smva-tab-btn{color:#a8a29e!important}','.smva-tab-btn.active{color:#1c1917!important;border-bottom-color:#1c1917!important;background:#fff!important}','.smva-voice-body{background:#fff!important}','.smva-msg-bot{background:#f5f5f4!important;color:#1c1917!important}','.smva-msg-user{background:#1c1917!important;color:#fafaf9!important;box-shadow:none!important}','.smva-voice-ft,.smva-chat-ft{background:#fff!important;border-top:1px solid #f0efee!important}','.smva-input{border-color:#e7e5e4!important;border-radius:12px!important}','.smva-send{background:#1c1917!important;box-shadow:none!important}','.smva-btn-start{box-shadow:none!important}','.smva-suggestions{border-top:1px solid #f0efee!important}','.smva-chip{border-color:#e7e5e4!important;color:#44403c!important}','.smva-chip:hover{background:#1c1917!important;border-color:#1c1917!important;color:#fff!important}','#smva-text-panel{background:#fafaf9!important;border-top:1px solid #f0efee!important}','#smva-text-label{color:#44403c!important}'].join('');
        }
        if (css) { ts.textContent = css; document.head.appendChild(ts); }
    }

    /**
     * The owner's own background and text colours, over whichever theme is on.
     * The in-between shades (lines, bubbles, quiet text) are mixed from the two,
     * so there is nothing else to choose. During a call in the dark look the
     * theme of that look wins.
     */
    function injectOwnColors() {
        var bg = CONFIG.bgColor, fg = CONFIG.textColor, on = CONFIG.buttonTextColor, css = '';
        // Twice the id: these have to win over every theme rule.
        var day = '#smva#smva:not(.smva-night) ', all = '#smva#smva ';
        var rule = function (scope, list, body) {
            css += list.split(',').map(function (s) { return scope + s; }).join(',') + '{' + body.split(';').map(function (d) { return d + '!important'; }).join(';') + '}';
        };
        // A background alone gets a text colour that can be read on it.
        if (bg && !fg) fg = lightHex(bg) ? '#111827' : '#f8fafc';
        if (bg) {
            var soft = mixHex(bg, fg, 0.07), line = mixHex(bg, fg, 0.16);
            rule(day, '#smva-panel,#smva-cb', 'background:' + bg);
            rule(day, '.smva-tabs,.smva-tab-btn.active,.smva-voice-body,.smva-voice-ft,.smva-chat-ft,.smva-msgs,.smva-suggestions', 'background:transparent;border-color:' + line);
            rule(day, '.smva-msg-bot,.smva-typing,.smva-dt,.smva-ask,.smva-ho-note,#smva-text-panel,#smva-chat-form', 'background:' + soft + ';border-color:' + line);
            rule(day, '.smva-input,.smva-tf-input,.smva-cf-input,#smva-text-input,.smva-chip:not(:hover):not(.smva-opt-picked),.smva-dt-btn:not(.smva-dt-primary)', 'background:' + bg + ';border-color:' + line);
        }
        if (fg) {
            var quiet = bg ? mixHex(fg, bg, 0.3) : fg;
            rule(day, '#smva-cb,.smva-msg-bot,.smva-timer,.smva-tab-btn.active,.smva-dt-value,.smva-ask,.smva-input,.smva-tf-input,.smva-cf-input,#smva-text-input,.smva-chip:not(:hover):not(.smva-opt-picked),.smva-dt-btn:not(.smva-dt-primary),#smva-text-label,.smva-tf-label,.smva-cf-label,.smva-cta-title', 'color:' + fg);
            rule(day, '.smva-tab-btn:not(.active),.smva-status-text,.smva-rec-notice,.smva-dt-label,.smva-opts-title,.smva-cb-note,.smva-cb-consent,.smva-cb-back,.smva-cb-link,.smva-ho-note,.smva-ho-left,.smva-cta-body p', 'color:' + quiet);
        }
        // The header follows the widget where the theme does not paint it in the primary colour.
        var painted = CONFIG.widgetTheme === 'classic' || CONFIG.widgetTheme === 'gradient';
        if (!painted) {
            if (bg) rule(day, '.smva-hdr', 'background:' + bg + ';border-color:' + mixHex(bg, fg, 0.16));
            if (fg) { rule(day, '.smva-hn,.smva-hs,.smva-x', 'color:' + fg); }
        } else if (on) rule(day, '.smva-hdr,.smva-hn,.smva-hs,.smva-x,.smva-av', 'color:' + on);
        if (on) {
            rule(all, '.smva-btn-start,.smva-send,#smva-text-send,.smva-cf-send,.smva-cta-btn,.smva-ask-yes,.smva-msg-user,.smva-dt-primary,.smva-opt-picked,.smva-chip:hover,#smva-call-go,#smva-call-av,.smva-pill-av', 'color:' + on);
            if (LS !== 'pill') rule(all, '#smva-fab', 'color:' + on);
            // These themes paint the visitor's words and the buttons in shades
            // of their own, which the chosen text was not chosen for.
            if (/^(dark|glass|minimal)$/.test(CONFIG.widgetTheme)) rule(day, '.smva-btn-start,.smva-send,.smva-msg-user,.smva-dt-primary', 'background:' + c);
        }
        if (!css) return;
        var s = document.createElement('style');
        s.id = 'smva-own-colors';
        s.textContent = css;
        document.head.appendChild(s);
    }

    function lightHex(hex) {
        var v = parseInt(hex.slice(1), 16);
        return (299 * (v >> 16) + 587 * ((v >> 8) & 255) + 114 * (v & 255)) / 1000 > 140;
    }

    function injectStyles() {
        const cL = mixHex(c, '#ffffff', 0.5), cD = mixHex(c, '#000000', 0.38);
        const s = document.createElement('style');
        s.textContent = [
            /* Vazirmatn for Persian and Arabic, served from this plugin's own
               directory -- never a font CDN, which would hand every visitor of
               every customer site to a third party.

               `unicode-range` is what makes this safe to ship to everyone: a
               page with no Arabic-script text never requests the file, so an
               English site carries zero extra bytes. The subset holds no Latin
               glyphs either, so Latin keeps the system stack below.

               Skipped entirely when assetsUrl is missing (an older PHP paired
               with a newer widget.js), rather than emitting a broken url(). */
            (CONFIG.assetsUrl
                ? '@font-face{font-family:"Vazirmatn";src:url("' + CONFIG.assetsUrl + 'fonts/vazirmatn-nl-variable.woff2") format("woff2-variations");font-weight:100 900;font-style:normal;font-display:swap;unicode-range:U+0600-06FF,U+0750-077F,U+08A0-08FF,U+FB50-FDFF,U+FE70-FEFF,U+200C-200F}'
                : ''),
            '#smva{position:fixed!important;bottom:22px!important;'+side+':22px!important;z-index:999999!important;font-family:"Vazirmatn",-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}',
            // Buttons and boxes do not take the page's font by themselves.
            '#smva button,#smva input,#smva textarea{font-family:inherit}',
            '#smva-fab{width:54px;height:54px;border-radius:50%;background:'+c+';border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;color:#fff;box-shadow:0 4px 16px '+c+'66;transition:all .2s;position:relative;padding:0;font-family:inherit}',
            '#smva-fab:hover{transform:scale(1.08);box-shadow:0 6px 20px '+c+'88}#smva-fab:active{transform:scale(.94)}',

            /* ── Launcher styles ──────────────────────────────────────────
               Every style lives in #smva-dock, so the panel, the offer card
               and the live-call bar are all placed against one measured
               height (--smva-dock-h) whatever the launcher looks like. */
            '#smva.smva-docked #smva-panel{bottom:calc(var(--smva-dock-h, 54px) + 12px)}',
            '#smva.smva-docked #smva-call{bottom:calc(var(--smva-dock-h, 54px) + 14px)}',
            '#smva-panel:not(.hide){animation:smva-in .34s cubic-bezier(.16,1,.3,1)}',
            '@keyframes smva-in{from{opacity:0;transform:translateY(10px) scale(.97)}to{opacity:1;transform:none}}',
            '#smva-panel{transform-origin:'+(R?'100%':'0')+' 100%}',

            // Pill: the owner's logo, a line of invitation, and a status.
            '#smva[data-ls=pill] #smva-fab{width:auto;height:56px;border-radius:999px;background:#fff;color:#0f172a;gap:11px;padding:0 8px 0 7px;border:1px solid rgba(15,23,42,.08);box-shadow:0 1px 2px rgba(15,23,42,.06),0 10px 28px -8px rgba(15,23,42,.28)}',
            '#smva[data-ls=pill] #smva-fab:hover{transform:translateY(-2px);box-shadow:0 2px 4px rgba(15,23,42,.06),0 16px 34px -10px rgba(15,23,42,.34)}',
            '#smva[data-ls=pill] #smva-fab:active{transform:translateY(0)}',
            '.smva-pill-av{width:42px;height:42px;border-radius:50%;background:'+c+';color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;position:relative}',
            '.smva-pill-av img{width:100%!important;height:100%!important}',
            '.smva-pill-tx{display:flex;flex-direction:column;align-items:flex-start;line-height:1.25;text-align:start;max-width:190px}',
            '.smva-pill-t{font-size:14px;font-weight:600;letter-spacing:-.01em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%}',
            '.smva-pill-s{font-size:11.5px;color:#64748b;display:flex;align-items:center;gap:5px}',
            '.smva-pill-s::before{content:"";width:6px;height:6px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 3px #22c55e22}',
            '.smva-pill-go{width:40px;height:40px;border-radius:50%;background:'+c+'14;color:'+c+';display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:background .2s,color .2s}',
            '#smva[data-ls=pill] #smva-fab:hover .smva-pill-go{background:'+c+';color:#fff}',

            // Capsule: two labelled actions in one frosted bar.
            '#smva[data-ls=capsule] #smva-dock{flex-direction:row;align-items:center;gap:4px;padding:5px;border-radius:999px;background:rgba(255,255,255,.86);-webkit-backdrop-filter:blur(14px) saturate(170%);backdrop-filter:blur(14px) saturate(170%);border:1px solid rgba(15,23,42,.08);box-shadow:0 1px 2px rgba(15,23,42,.05),0 14px 34px -12px rgba(15,23,42,.32)}',
            // Hugs its two buttons; on phones #smva spans the screen width.
            '#smva[data-ls=capsule] #smva-dock{width:max-content;margin-'+(R?'left':'right')+':auto}',
            '#smva[data-ls=capsule] #smva-fab,#smva[data-ls=capsule] #smva-fab-2{width:auto;height:46px;border-radius:999px;gap:8px;padding:0 18px 0 15px;font-size:14px;font-weight:600;letter-spacing:-.01em;box-shadow:none;border:none}',
            '#smva[data-ls=capsule] #smva-fab{background:linear-gradient(180deg,'+mixHex(c,'#ffffff',.12)+','+c+');color:#fff;box-shadow:inset 0 1px 0 rgba(255,255,255,.25),0 4px 12px -4px '+c+'aa}',
            '#smva[data-ls=capsule] #smva-fab-2{background:transparent;color:#0f172a}',
            '#smva[data-ls=capsule] #smva-fab-2:hover{background:rgba(15,23,42,.06);transform:none;box-shadow:none}',
            '#smva[data-ls=capsule] #smva-fab:hover{transform:none;filter:brightness(1.07)}',
            '#smva[data-ls=capsule] #smva-fab .smva-hs-ic,#smva[data-ls=capsule] #smva-fab-2 svg{width:17px;height:17px}',
            '#smva[data-ls=capsule] #smva-waves{display:none}',
            '#smva[data-ls=capsule] #smva-fab-2 .smva-dot{top:6px;'+(R?'right':'left')+':8px}',

            // Orb: a slow-turning sphere in the owner's colour. The same orb
            // sits in the voice tab, so the launcher previews the call screen.
            '.smva-orb{position:relative;border-radius:50%;isolation:isolate;flex-shrink:0;overflow:hidden}',
            '.smva-orb::before{content:"";position:absolute;inset:-20%;border-radius:50%;background:conic-gradient(from 0deg,'+c+','+cL+','+cD+','+c+','+cL+','+c+');filter:blur(7px);animation:smva-spin 9s linear infinite;z-index:-2}',
            '.smva-orb::after{content:"";position:absolute;inset:0;border-radius:50%;background:radial-gradient(circle at 34% 28%,rgba(255,255,255,.85) 0,rgba(255,255,255,.18) 26%,rgba(255,255,255,0) 52%),radial-gradient(circle at 70% 85%,'+cD+'99 0,transparent 55%);z-index:-1}',
            '@keyframes smva-spin{to{transform:rotate(360deg)}}',
            '#smva[data-ls=orb] #smva-fab{width:60px;height:60px;background:transparent;box-shadow:0 10px 30px -8px '+c+'cc,0 0 0 1px '+c+'22}',
            '#smva[data-ls=orb] #smva-fab:hover{transform:scale(1.06);box-shadow:0 14px 36px -8px '+c+'ee,0 0 0 6px '+c+'1f}',
            '#smva[data-ls=orb] #smva-fab .smva-orb{position:absolute;inset:0}',
            '#smva[data-ls=orb] #smva-fab > svg{position:relative;filter:drop-shadow(0 1px 2px rgba(0,0,0,.25))}',
            '.smva-orb-tip{position:absolute;'+(R?'right':'left')+':72px;top:50%;transform:translateY(-50%) translateX('+(R?'6px':'-6px')+');background:#0f172a;color:#fff;font-size:12.5px;font-weight:500;padding:7px 12px;border-radius:999px;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .2s,transform .3s cubic-bezier(.16,1,.3,1)}',
            '#smva[data-ls=orb] #smva-fab:hover .smva-orb-tip,#smva[data-ls=orb] #smva-fab:focus-visible .smva-orb-tip,#smva[data-ls=orb].smva-hint .smva-orb-tip{opacity:1;transform:translateY(-50%)}',

            // The voice tab's orb reacts to the call: breathing while idle,
            // turning fast while it connects, ringing while live, swelling
            // while the agent is speaking.
            '.smva-voice-orb{width:116px;height:116px;box-shadow:0 18px 40px -14px '+c+'aa}',
            '.smva-voice-orb canvas{position:absolute;inset:0;width:100%;height:100%;border-radius:50%;display:none}',
            // Once the canvas is drawing, it owns the orb: the CSS stand-in
            // and its keyframes step aside and script drives size and glow.
            '.smva-voice-orb.smva-cv canvas{display:block}',
            '.smva-voice-orb.smva-cv{animation:none!important;will-change:transform}',
            '.smva-voice-orb.smva-cv::before,.smva-voice-orb.smva-cv::after{display:none}',
            '#smva[data-ls=orb][data-voice=active] #smva-fab{transform:scale(calc(1 + var(--smva-lvl, 0) * .14))}',
            '.smva-voice-orb::before{animation-duration:12s}',
            '#smva[data-voice=idle] .smva-voice-orb{animation:smva-breathe 4.5s ease-in-out infinite}',
            '#smva[data-voice=connecting] .smva-voice-orb::before{animation-duration:1.4s}',
            '#smva[data-voice=connecting] .smva-voice-orb{animation:smva-breathe 1.4s ease-in-out infinite}',
            '#smva[data-voice=active] .smva-voice-orb{animation:smva-ringout 2.2s ease-out infinite}',
            '#smva[data-voice=active][data-speaking="1"] .smva-voice-orb{animation:smva-talk .42s ease-in-out infinite alternate,smva-ringout 2.2s ease-out infinite}',
            '@keyframes smva-breathe{0%,100%{transform:scale(1)}50%{transform:scale(1.045)}}',
            '@keyframes smva-ringout{0%{box-shadow:0 18px 40px -14px '+c+'aa,0 0 0 0 '+c+'40}100%{box-shadow:0 18px 40px -14px '+c+'aa,0 0 0 22px '+c+'00}}',
            '@keyframes smva-talk{from{transform:scale(1)}to{transform:scale(1.09)}}',
            '.smva-viz{display:none!important}',

            // Soft flame: light behind everything in the panel, on the call
            // screen and behind the chat while a call goes on.
            '#smva.smva-fl #smva-panel{isolation:isolate}',
            '#smva-flame{position:absolute;left:0;bottom:0;width:100%;height:100%;z-index:-1;pointer-events:none;transition:opacity .5s ease}',
            '#smva-flame-page{position:fixed;left:0;bottom:0;width:100%;height:46vh;z-index:999997;pointer-events:none;opacity:0;transition:opacity .7s ease}',
            '#smva.smva-fl .smva-voice-orb,#smva.smva-nofx .smva-voice-orb{display:none}',
            '#smva.smva-fl .smva-voice-body{background:transparent!important;min-height:330px;justify-content:flex-start;padding-top:44px}',
            '#smva.smva-fl .smva-voice-ft{background:transparent!important;border-top-color:transparent!important}',
            '#smva.smva-fl .smva-status-text{font-size:16px;line-height:1.6}',
            '#smva.smva-fl .smva-btn-end{background:#dc2626!important;color:#fff!important}',
            '#smva.smva-fl.smva-incall .smva-msgs,#smva.smva-fl.smva-incall .smva-chat-ft{background:transparent!important}',
            '#smva.smva-fl.smva-incall:not(.smva-night) .smva-msg-bot{background:#f1f3f6!important}',
            // The night look during a call: bubbles and cards need a ground
            // of their own to stay readable over the light.
            '#smva.smva-night .smva-status-text{color:#f1f5f9!important}',
            '#smva.smva-night .smva-speak-hint{color:#dbeafe!important;background:rgba(255,255,255,.1)!important;border-color:rgba(255,255,255,.25)!important}',
            '#smva.smva-night .smva-rec-notice{color:rgba(248,250,252,.72)!important}',
            '#smva.smva-night .smva-msg-bot,#smva.smva-night .smva-dt{background:rgba(17,23,41,.86)!important}',
            '#smva.smva-night #smva-text-panel{background:rgba(11,16,32,.9)!important}',
            '#smva.smva-night #smva-call-bar{background:rgba(11,16,32,.7)}',
            '#smva.smva-night .smva-cb-lbl,#smva.smva-night .smva-cb-timer{color:#fecaca}',

            // A call must always be visible and endable, even with the panel
            // closed — otherwise the visitor is talking to a hidden window.
            '#smva-live{position:absolute;'+side+':0;bottom:calc(var(--smva-dock-h, 54px) + 12px);display:none;align-items:center;gap:4px;padding:5px;border-radius:999px;background:#0f172a;color:#fff;box-shadow:0 12px 30px -10px rgba(15,23,42,.55);white-space:nowrap}',
            '#smva-live.show{display:flex;animation:smva-in .3s cubic-bezier(.16,1,.3,1)}',
            '#smva-live-open{display:flex;align-items:center;gap:8px;background:none;border:none;color:inherit;font:inherit;font-size:13px;font-weight:600;padding:6px 8px 6px 10px;cursor:pointer;border-radius:999px}',
            '#smva-live-open:hover{background:rgba(255,255,255,.08)}',
            '.smva-live-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;animation:smva-cb-pulse 1.2s ease-in-out infinite}',
            '#smva-live-t{font-variant-numeric:tabular-nums;opacity:.7;font-weight:500}',
            '#smva-live-end{display:flex;align-items:center;gap:6px;background:#ef4444;color:#fff;border:none;font:inherit;font-size:12.5px;font-weight:600;padding:8px 13px;border-radius:999px;cursor:pointer}',
            '#smva-live-end:hover{background:#dc2626}',
            '#smva-live :focus-visible{outline:2px solid #fff;outline-offset:2px}',
            '@keyframes smva-cb-pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.4;transform:scale(.8)}}',
            '@media (prefers-reduced-motion:reduce){.smva-orb::before,.smva-voice-orb,#smva-panel:not(.hide),#smva-live.show,.smva-live-dot{animation:none!important}}',

            /* ── Two launchers ────────────────────────────────────────────
               On a bundle plan the two ways in are separate buttons rather
               than tabs behind one, because a tab nobody opens is a feature
               nobody knows about. They are deliberately not equals: talking is
               what this product does that a chat box cannot, so voice is the
               filled primary and chat is the quiet alternative above it. */
            '#smva-dock{display:flex;flex-direction:column;align-items:'+(R?'flex-end':'flex-start')+';gap:10px}',
            // Same size as the primary; the difference in weight comes from
            // fill against outline, not from scale.
            '#smva-fab-2{width:54px;height:54px;border-radius:50%;background:#fff;border:1px solid rgba(15,23,42,.10);cursor:pointer;display:flex;align-items:center;justify-content:center;color:'+c+';box-shadow:0 1px 2px rgba(15,23,42,.05),0 8px 20px -6px rgba(15,23,42,.22);transition:transform .2s ease,box-shadow .2s ease;position:relative;padding:0}',
            '#smva-fab-2:hover{transform:scale(1.09);box-shadow:0 2px 4px rgba(15,23,42,.06),0 12px 24px -6px rgba(15,23,42,.28)}',
            '#smva-fab-2:active{transform:scale(.94)}',
            '#smva-fab-2:focus-visible{outline:2px solid '+c+';outline-offset:2px}',
            '#smva-panel:focus{outline:none}',
            // Chat does not ring — it arrives, the way a message does.
            '#smva-fab-2.smva-nudge{animation:smva-nudge 1.5s cubic-bezier(.22,1,.36,1) 2}',
            '@keyframes smva-nudge{0%,55%,100%{transform:translateY(0)}18%{transform:translateY(-7px)}34%{transform:translateY(-2px)}}',
            '#smva-fab-2 .smva-dot{position:absolute;top:2px;'+(R?'right':'left')+':2px;width:9px;height:9px;border-radius:50%;background:'+c+';border:2px solid #fff;opacity:0;transform:scale(.4);transition:opacity .25s ease,transform .35s cubic-bezier(.16,1,.3,1)}',
            '#smva-fab-2.smva-nudge .smva-dot,#smva-fab-2.smva-waiting .smva-dot{opacity:1;transform:scale(1)}',
            // The panel and the card both have to clear whichever dock is
            // under them. The offset is measured from the real dock at build
            // time (see buildWidget) rather than a fixed number here — a
            // hardcoded px value went stale the moment the two buttons
            // changed size and started overlapping the panel by 2px.
            '#smva.smva-two #smva-panel{bottom:calc(var(--smva-dock-h, 118px) + 12px)}',
            '#smva.smva-two #smva-call{bottom:calc(var(--smva-dock-h, 118px) + 14px)}',
            '@media (prefers-reduced-motion:reduce){#smva-fab-2.smva-nudge{animation:none}}',
            '@keyframes smva-pulse{0%,100%{box-shadow:0 4px 16px '+c+'66,0 0 0 0 '+c+'44}70%{box-shadow:0 4px 16px '+c+'66,0 0 0 12px rgba(0,0,0,0)}}',
            '#smva-fab.smva-pulse{animation:smva-pulse 1.8s ease-in-out 3}',
            '#smva-bubble{position:absolute;bottom:64px;right:0;background:#fff;border-radius:12px 12px 0 12px;padding:10px 14px;font-size:13px;color:#111827;box-shadow:0 4px 16px rgba(0,0,0,.12);white-space:normal;max-width:200px;width:max-content;line-height:1.4;opacity:0;transform:translateY(6px);transition:opacity .3s,transform .3s;pointer-events:none}',
            '#smva-bubble.show{opacity:1;transform:translateY(0);pointer-events:auto}',
            '#smva-bubble::after{content:"";position:absolute;bottom:-6px;right:14px;width:12px;height:12px;background:#fff;clip-path:polygon(0 0,100% 0,100% 100%)}',

            /* ── Ringing launcher ─────────────────────────────────────────
               A real phone rocks on its axis; it does not jitter sideways.
               Rotation with a decaying amplitude reads as "ringing", and the
               two-ring-then-rest cadence is the one a phone actually uses. */
            '#smva-fab .smva-hs-ic{transform-origin:50% 62%}',
            '#smva-fab.smva-ring .smva-hs-ic{animation:smva-tilt 1.2s cubic-bezier(.36,.07,.19,.97) 2}',
            '@keyframes smva-tilt{0%,42%,100%{transform:rotate(0)}5%{transform:rotate(-14deg)}11%{transform:rotate(12deg)}17%{transform:rotate(-9deg)}23%{transform:rotate(6deg)}29%{transform:rotate(-3deg)}35%{transform:rotate(1deg)}}',
            '#smva-waves{position:absolute;inset:0;width:100%;height:100%;overflow:visible;pointer-events:none;color:'+c+';opacity:0}',
            '#smva-waves path{fill:none;stroke:currentColor;stroke-width:5;stroke-linecap:round;opacity:0;transform-origin:50% 50%}',
            '#smva-fab.smva-ring #smva-waves{opacity:1}',
            '#smva-fab.smva-ring #smva-waves path{animation:smva-wave 1.2s ease-out 2}',
            '#smva-fab.smva-ring #smva-waves path:nth-child(2){animation-delay:.14s}',
            '@keyframes smva-wave{0%{opacity:0;transform:scale(.6)}20%{opacity:.45}100%{opacity:0;transform:scale(1.5)}}',

            /* ── Call card ──────────────────────────────────────────────── */
            '#smva-call{position:absolute;bottom:72px;'+side+':0;width:274px;max-width:calc(100vw - 44px);background:#fff;border:1px solid rgba(15,23,42,.07);border-radius:18px;padding:14px;text-align:'+(isRTL?'right':'left')+';box-shadow:0 1px 2px rgba(15,23,42,.04),0 16px 36px -12px rgba(15,23,42,.28);opacity:0;transform:translateY(12px) scale(.94);transform-origin:'+(R?'calc(100% - 27px)':'27px')+' 100%;transition:opacity .24s ease,transform .5s cubic-bezier(.16,1,.3,1);pointer-events:none;direction:'+(isRTL?'rtl':'ltr')+'}',
            '#smva-call.show{opacity:1;transform:translateY(0) scale(1);pointer-events:auto}',
            '#smva-call-top{display:flex;align-items:center;gap:11px}',
            '#smva-call-av{width:40px;height:40px;border-radius:50%;background:'+c+';color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0}',
            '#smva-call-tx{flex:1;min-width:0}',
            // The eyebrow names what this is. It must never imply someone is
            // actually calling the visitor — the card is an offer, not a ring.
            '#smva-call-eyebrow{font-size:9.5px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:'+c+';display:block;margin-bottom:2px}',
            '#smva-call-name{font-size:14px;font-weight:600;color:#0f172a;letter-spacing:-.012em;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
            '#smva-call-sub{font-size:12px;line-height:1.45;color:#64748b;margin:9px 0 12px;display:block}',
            '#smva-call-acts{display:flex;align-items:center;gap:8px}',
            '#smva-call-go{flex:1;display:inline-flex;align-items:center;justify-content:center;gap:7px;background:'+c+';color:#fff;border:none;border-radius:11px;padding:9px 12px;font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;transition:filter .18s ease,transform .18s ease}',
            '#smva-call-go:hover{filter:brightness(1.08);transform:translateY(-1px)}',
            '#smva-call-go:active{transform:translateY(0)}',
            '#smva-call-no{background:none;border:none;color:#94a3b8;font-size:12.5px;font-family:inherit;cursor:pointer;padding:9px 4px;border-radius:8px;transition:color .18s ease}',
            '#smva-call-no:hover{color:#475569}',
            '#smva-call :focus-visible,#smva-fab:focus-visible{outline:2px solid '+c+';outline-offset:2px}',
            // 36px is a comfortable mouse target and a poor thumb one; on a
            // phone both controls grow to the 44px minimum.
            '@media (max-width:480px){#smva-call-go,#smva-call-no{padding-top:13px;padding-bottom:13px}#smva-call-no{padding-left:10px;padding-right:10px}}',

            /* ── Phones ───────────────────────────────────────────────────
               The panel was a fixed 360px pinned 22px from one edge, so on a
               375px screen its far edge sat 7px off-screen and the first
               character of every line was clipped. Let the whole widget span
               the viewport instead and size the panel to what is actually
               there. The dock also turns horizontal: two stacked buttons cost
               118px of a phone's vertical space, and vertical is the scarce
               axis in a thumb's reach. */
            '@media (max-width:480px){',
            '  #smva{left:12px!important;right:12px!important;bottom:16px!important}',
            '  #smva-panel{width:auto!important;left:0;right:0;max-height:calc(100vh - 130px)}',
            '  #smva-dock{flex-direction:row;justify-content:'+(R?'flex-end':'flex-start')+';gap:12px}',
            '  #smva-call{width:auto!important;max-width:none;left:0;right:0}',
            // No mobile-specific override needed here: --smva-dock-h is read
            // from the dock's real rendered height, which is already the
            // short one-row figure on this breakpoint (the dock itself goes
            // row instead of column above), so the base .smva-two rules
            // already come out right.
            '}',
            // Motion is the whole point here, so when it is unwelcome the card
            // still has to work: it simply appears, and nothing moves.
            '@media (prefers-reduced-motion:reduce){#smva-fab.smva-ring .smva-hs-ic,#smva-fab.smva-ring #smva-waves path{animation:none}#smva-fab.smva-ring #smva-waves{opacity:0}#smva-call{transition:opacity .2s ease}#smva-call,#smva-call.show{transform:none}}',
            '#smva-panel{position:absolute;bottom:66px;'+side+':0;width:360px;background:#fff;border-radius:18px;box-shadow:0 8px 40px rgba(0,0,0,.15);overflow:hidden;display:flex;flex-direction:column;transition:height .3s cubic-bezier(.4,0,.2,1),opacity .2s ease;opacity:1}',
            '#smva-panel.hide{display:none}',
            '.smva-hdr{display:flex;align-items:center;gap:10px;padding:13px 16px;background:'+c+';color:#fff}',
            '.smva-av{width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden}',
            '.smva-hi{flex:1;min-width:0}',
            '.smva-hn{font-size:14px;font-weight:600;display:block;letter-spacing:-.01em}',
            '.smva-hs{font-size:11px;opacity:.8;display:flex;align-items:center;gap:4px}',
            '.smva-hs::before{content:"";width:6px;height:6px;border-radius:50%;background:#4ade80;display:inline-block}',
            '.smva-x{background:rgba(255,255,255,.15);border:none;color:#fff;cursor:pointer;padding:5px;border-radius:6px;opacity:.85;display:flex;align-items:center;justify-content:center;transition:all .15s}.smva-x:hover{opacity:1;background:rgba(255,255,255,.25)}',
            // The speaker shares .smva-x so every theme that restyles the close
            // button restyles it too; only its on and playing states are its own.
            '.smva-spk{opacity:.6}.smva-spk[aria-pressed="true"]{opacity:1;box-shadow:inset 0 0 0 1.5px currentColor}.smva-spk.smva-spk-hide{display:none}',
            '.smva-spk.smva-spk-live svg{animation:smvaSpkPulse 1s ease-in-out infinite}@keyframes smvaSpkPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.18)}}',
            '.smva-tabs{display:flex;border-bottom:1px solid #f0f0f0;background:#fafafa}',
            '.smva-tab-btn{flex:1;padding:11px 8px;border:none;background:none;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px;font-size:13px;color:#9ca3af;border-bottom:2px solid transparent;transition:all .2s;font-weight:500}',
            '.smva-tab-btn.active{color:'+c+';border-bottom-color:'+c+';background:#fff}',
            '.smva-tab-content{display:none;flex:1;min-height:0}.smva-tab-content.active{display:flex;flex-direction:column;overflow:hidden;min-height:0;flex:1}',
            '.smva-voice-body{padding:24px 16px;min-height:140px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;background:#fafafa}',
            '.smva-viz{display:flex;align-items:flex-end;justify-content:center;gap:3px;height:44px;width:100%;display:none}',
            '.smva-viz.show{display:flex}',
            '.smva-bar{width:3px;background:'+c+';border-radius:2px;animation:smvabar 1.1s ease-in-out infinite;opacity:.3}',
            '.smva-viz.active .smva-bar{animation:smvabar2 .55s ease-in-out infinite;opacity:1}',
            '.smva-timer{font-size:15px;font-weight:700;color:#374151;display:none;letter-spacing:.03em}',
            '.smva-timer.show{display:block}',
            // Drains right-to-left under the timer. Width is the only animated
            // property so this stays off the main thread on low-end phones.
            '.smva-progress{width:70%;max-width:200px;height:4px;border-radius:3px;background:#e5e7eb;overflow:hidden;display:none}',
            '.smva-progress.show{display:block}',
            '.smva-progress-fill{height:100%;width:100%;border-radius:3px;background:#22c55e;transition:width 1s linear,background-color 1s linear}',
            '.smva-status-text{font-size:12px;color:#9ca3af;text-align:center;font-weight:500}',
            // Sits under the status line, so it is on screen before the visitor
            // ever presses Start — that click opens the mic with nothing in between.
            ".smva-rec-notice{font-size:10px;line-height:1.45;color:#9ca3af;text-align:center;max-width:230px;margin:0 auto}",
            '.smva-voice-ft{padding:12px 16px;border-top:1px solid #f0f0f0;display:flex;gap:8px;background:#fff}',
            '.smva-btn{flex:1;padding:11px;border-radius:10px;border:none;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:7px;transition:all .15s;letter-spacing:-.01em}',
            '.smva-btn-start{background:'+c+';color:#fff;box-shadow:0 2px 8px '+c+'44}.smva-btn-start:hover{filter:brightness(1.08);box-shadow:0 4px 12px '+c+'55}',
            '.smva-btn-end{background:#fee2e2;color:#b91c1c}.smva-btn-end:hover{background:#fecaca}',
            '.smva-btn.hide{display:none}',
            // "Call me now": a link in the voice tab and a sheet over the panel.
            '.smva-cb-link-chat{display:block;margin:0 auto;padding-top:6px}',
            '.smva-cb-link{background:none;border:none;color:'+c+';font-size:12.5px;cursor:pointer;padding:8px 4px 0;text-decoration:underline;font-family:inherit}',
            '#smva-voice-tab:has(#smva-end:not(.hide)) .smva-cb-link{display:none}',
            // "Shall I take you to that page?", in the chat and on the call screen.
            '.smva-ask{flex-shrink:0;align-self:stretch;margin:8px 0;padding:11px 12px;border-radius:12px;background:'+c+'0f;border:1px solid '+c+'40;color:#1f2937;font-size:13px;line-height:1.6;text-align:start}.smva-ask[hidden]{display:none}',
            '.smva-ask-row{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}',
            '.smva-ask button{font-family:inherit;font-size:12.5px;font-weight:600;line-height:1.4;min-height:34px;padding:6px 14px;border-radius:10px;cursor:pointer;background:none;border:1px solid transparent;color:inherit}',
            '.smva-ask .smva-ask-yes{background:'+c+';color:#fff}.smva-ask .smva-ask-no:hover{border-color:currentColor}.smva-ask button:disabled{opacity:.6;cursor:default}',
            '#smva.smva-night .smva-ask{background:rgba(17,23,41,.86);border-color:rgba(255,255,255,.18);color:#f1f5f9}',
            '#smva-cb{display:none;position:absolute;top:0;right:0;bottom:0;left:0;z-index:6;background:#fff;color:#111827;padding:18px 16px;flex-direction:column;gap:10px;overflow-y:auto;direction:'+(isRTL?'rtl':'ltr')+'}',
            '#smva-cb.show{display:flex}',
            '.smva-cb-t{font-size:16px;font-weight:600}',
            '.smva-cb-note{font-size:12.5px;color:#6b7280;line-height:1.45}',
            '.smva-cb-consent{display:flex;gap:8px;align-items:flex-start;font-size:11.5px;line-height:1.45;color:#4b5563;cursor:pointer}',
            '.smva-cb-consent input{margin-top:2px;flex-shrink:0}',
            '.smva-cb-err{font-size:12.5px;color:#b91c1c}',
            '#smva-cb .smva-btn:disabled{background:#d1d5db!important;color:#6b7280!important;box-shadow:none!important;cursor:not-allowed!important;opacity:1!important}',
            '.smva-cb-back{background:none;border:none;color:#6b7280;font-size:12.5px;cursor:pointer;padding:6px;align-self:center;font-family:inherit}',
            '#smva-cb .smva-btn{flex:none}',
            // NEW: text input panel
            '#smva-text-panel{display:none;padding:12px 16px 14px;border-top:1px solid #e8f0fe;background:#f0f4ff;flex-direction:column;gap:8px;flex-shrink:0}',
            '#smva-text-panel.show{display:flex}',
            '#smva-chat-form{display:flex;flex-direction:column;gap:8px;padding:10px 14px;border-top:1px solid #e8f0fe;background:#f0f4ff;flex-shrink:0}',
            '.smva-cf-row{display:flex;flex-direction:column;gap:3px}',
            '.smva-cf-label{font-size:11px;font-weight:600;color:'+c+'}',
            '.smva-cf-input{border:1.5px solid '+c+'55;border-radius:10px;padding:8px 11px;font-size:13px;font-family:inherit;background:#fff;color:#111827;direction:'+(isRTL?'rtl':'ltr')+'}',
            '.smva-cf-input:focus{outline:none;border-color:'+c+'}',
            '.smva-cf-actions{display:flex;justify-content:flex-end}',
            '.smva-cf-send{padding:8px 16px;border-radius:10px;background:'+c+';color:#fff;border:none;font-size:13px;font-weight:600;cursor:pointer}',
            '#smva-text-label{font-size:12px;font-weight:600;color:'+c+';letter-spacing:-.01em}',
            '.smva-text-input-row{display:flex;gap:8px;align-items:center}',
            '#smva-text-fields{display:none;flex-direction:column;gap:8px}',
            '#smva-text-fields.show{display:flex}',
            '.smva-tf-label{font-size:11px;font-weight:600;color:'+c+';opacity:.85;margin-bottom:3px}',
            '.smva-tf-input{width:100%;box-sizing:border-box;border:1.5px solid '+c+'55;border-radius:10px;padding:9px 12px;font-size:13px;font-family:inherit;background:#fff;direction:'+(isRTL?'rtl':'ltr')+';transition:border-color .2s;color:#111827}',
            '.smva-tf-input:focus{outline:none;border-color:'+c+';box-shadow:0 0 0 3px '+c+'18}',
            '.smva-tf-input:disabled{opacity:.5;cursor:not-allowed}',
            '.smva-text-input-row.smva-hide-single #smva-text-input{display:none}',
            '#smva-text-input{flex:1;border:1.5px solid '+c+'55;border-radius:10px;padding:9px 12px;font-size:13px;font-family:inherit;background:#fff;direction:'+(isRTL?'rtl':'ltr')+';transition:border-color .2s;color:#111827}',
            '#smva-text-input:focus{outline:none;border-color:'+c+';box-shadow:0 0 0 3px '+c+'18}',
            '#smva-text-input:disabled{opacity:.5;cursor:not-allowed}',
            '#smva-text-send{padding:9px 14px;border-radius:10px;background:'+c+';color:#fff;border:none;font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap;transition:filter .15s;display:flex;align-items:center;gap:5px}',
            '#smva-text-send:hover{filter:brightness(1.1)}',
            '#smva-text-send:disabled{opacity:.4;cursor:not-allowed}',
            // Chat
            '.smva-msgs{flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:12px;scroll-behavior:smooth}',
            '.smva-msgs::-webkit-scrollbar{width:4px}.smva-msgs::-webkit-scrollbar-track{background:transparent}.smva-msgs::-webkit-scrollbar-thumb{background:#e5e7eb;border-radius:2px}',
            '.smva-msg{max-width:82%;padding:10px 14px;border-radius:16px;font-size:13.5px;line-height:1.55;word-break:break-word;letter-spacing:-.01em}',
            '.smva-msg-bot{background:#f4f4f5;color:#18181b;align-self:flex-start;border-bottom-left-radius:4px}',
            '.smva-msg-user{background:'+c+';color:#fff;align-self:flex-end;border-bottom-right-radius:4px;box-shadow:0 2px 8px '+c+'33}',
            // Live chat with the team: who is talking, and the state lines between.
            '.smva-msg-staff{background:#ecfdf5;border:1px solid #a7f3d0}',
            '.smva-staff-name{font-size:11px;font-weight:600;color:#047857;margin-bottom:2px}',
            '.smva-ho-note{align-self:center;max-width:92%;text-align:center;font-size:12px;line-height:1.5;color:#52525b;background:#fafafa;border:1px dashed #e4e4e7;border-radius:10px;padding:8px 12px}',
            '.smva-ho-cancel{display:block;margin:6px auto 0;background:none;border:0;padding:2px 4px;color:'+c+';font-size:12px;font-weight:600;text-decoration:underline;cursor:pointer}',
            '.smva-ho-wait{align-self:stretch;margin:2px 4px 0}',
            '.smva-ho-track{height:4px;border-radius:2px;background:#e4e4e7;overflow:hidden}',
            '.smva-ho-fill{height:100%;width:100%;background:'+c+';transition:width 1s linear}',
            '.smva-ho-left{margin-top:5px;font-size:11.5px;color:#71717a;text-align:center}',
            '.smva-typing{display:flex;gap:5px;padding:12px 14px;background:#f4f4f5;border-radius:16px;border-bottom-left-radius:4px;align-self:flex-start}',
            '.smva-typing span{width:7px;height:7px;background:#a1a1aa;border-radius:50%;animation:smvadot 1.2s ease-in-out infinite}',
            '.smva-typing span:nth-child(2){animation-delay:.2s}.smva-typing span:nth-child(3){animation-delay:.4s}',
            '.smva-suggestions{padding:10px 16px 14px;display:flex;flex-wrap:wrap;gap:6px;border-top:0.5px solid #f0f0f0}',
            '.smva-suggestions.hide{display:none}',
            '.smva-chip{font-family:inherit;line-height:1.5;background:#fff;border:1.5px solid '+c+'33;color:'+c+';border-radius:20px;padding:6px 14px;font-size:12px;font-weight:500;cursor:pointer;transition:all .15s;white-space:nowrap;max-width:100%;overflow:hidden;text-overflow:ellipsis}',
            '.smva-chip:hover{background:'+c+'!important;color:#fff!important;border-color:'+c+'!important;transform:translateY(-1px)}',
            '.smva-chat-ft{padding:12px 16px;border-top:1px solid #f0f0f0;background:#fafafa}',
            '.smva-input-row{display:flex;gap:8px;align-items:flex-end}',
            '.smva-input{flex:1;border:1.5px solid #e5e7eb;border-radius:12px;padding:10px 14px;font-size:13.5px;resize:none;max-height:100px;direction:'+(isRTL?'rtl':'ltr')+';background:#fff;line-height:1.4;font-family:inherit;transition:border-color .2s}',
            '.smva-input:focus{outline:none;border-color:'+c+';box-shadow:0 0 0 3px '+c+'18}',
            '.smva-send{width:40px;height:40px;border-radius:11px;background:'+c+';border:none;color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:all .15s;box-shadow:0 2px 8px '+c+'44}',
            '.smva-send:hover{filter:brightness(1.08);transform:scale(1.05)}.smva-send:disabled{opacity:.45;cursor:wait;transform:none}',
            '.smva-limit-banner{padding:10px 16px;background:#fffbeb;color:#92400e;font-size:12px;border-bottom:1px solid #fde68a;text-align:'+(isRTL?'right':'left')+'}',
            '.smva-limit-banner a{color:'+c+';font-weight:600;text-decoration:none}',
            '.smva-cta-body{padding:24px 20px;text-align:center}',
            '.smva-cta-title{font-size:15px;font-weight:700;color:#111827;margin:0 0 8px}',
            '.smva-cta-body p{font-size:12.5px;color:#6b7280;line-height:1.5;margin:0 0 16px}',
            '.smva-cta-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:'+c+';color:#fff;border:none;border-radius:10px;padding:11px 20px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;width:100%;box-sizing:border-box;box-shadow:0 2px 8px '+c+'44}',
            '.smva-cta-btn:hover{filter:brightness(1.08)}',
            '.smva-cta-icon{font-size:36px;margin-bottom:10px}',
            '@keyframes smvabar{0%,100%{height:6px}50%{height:20px}}',
            '@keyframes smvabar2{0%,100%{height:10px}50%{height:36px}}',
            '@keyframes smvadot{0%,80%,100%{transform:scale(0)}40%{transform:scale(1)}}',
        ].join('');
        document.head.appendChild(s);
    }

    function buildCTA() {
        const w = document.createElement('div'); w.id = 'smva';
        w.innerHTML = ''
            + '<div id="smva-panel" class="hide" role="dialog" tabindex="-1" aria-label="' + esc(t('panel_label')) + '">'
                + '<div class="smva-hdr"><div class="smva-av">' + GEM_IC + '</div><div class="smva-hi"><span class="smva-hn">' + esc(CONFIG.businessName) + '</span><span class="smva-hs">' + esc(t('limit_reached')) + '</span></div><button type="button" class="smva-x" id="smva-x" aria-label="' + esc(t('close')) + '">' + CLOSE_IC + '</button></div>'
                + '<div class="smva-cta-body"><div class="smva-cta-icon">💎</div><h3 class="smva-cta-title">' + esc(t('upgrade_title')) + '</h3><p>' + esc(t('upgrade_body')) + '</p><a class="smva-cta-btn" href="' + esc(CONFIG.pricingUrl) + '" target="_blank" rel="noopener">' + esc(t('upgrade_btn')) + ' →</a></div>'
            + '</div>'
            + '<button id="smva-fab" title="' + esc(t('upgrade_title')) + '">' + AI_IC + '</button>';
        document.body.appendChild(w);
        h('smva-fab').addEventListener('click', function() { h('smva-panel').classList.toggle('hide'); smvaFocusPanel(this); });
        h('smva-x').addEventListener('click', function() { h('smva-panel').classList.add('hide'); });
    }

    /*
     * What a quick-action button sends. Normally its message, a full sentence,
     * while the label is only the caption. But an owner who translates the
     * labels often leaves the messages as the English sentences every install
     * starts with, and the agent answers in the language of what it is sent:
     * a Persian button produced an English bubble and an English reply. So
     * the label is sent instead when the two are in different scripts, or,
     * on a widget not set to English, when the message is still one of the
     * English defaults and the label is no longer its English caption. An
     * English site that renamed a label keeps its full sentence.
     */
    var DEFAULT_BUTTONS = {
        'i would like to book an appointment': 'book appointment',
        'please help me request a callback': 'request callback',
        'can you tell me about your services': 'ask about services',
    };
    function chipNorm(s) { return String(s || '').toLowerCase().replace(/[^a-z0-9 ]+/g, '').replace(/\s+/g, ' ').trim(); }
    function chipMessage(b) {
        var label = String(b.label), msg = String(b.message);
        if (isRTLText(label) !== isRTLText(msg)) return label;
        var dflt = DEFAULT_BUTTONS[chipNorm(msg)];
        if (dflt && CONFIG.lang !== 'en' && chipNorm(label) !== dflt) return label;
        return msg;
    }

    window.smvaCallBarI18n = {on_call:'On call', end_call:'End Call'};
    function buildWidget() {
        // expose call-bar i18n for use outside closure
        window.smvaCallBarI18n = { on_call: t('on_call'), end_call: t('end_call') };
        ['email', 'phone', 'url', 'address', 'text', 'call', 'open', 'map', 'copy', 'copied'].forEach(function (k) { window.smvaCallBarI18n[k] = t('card_' + k); });
        if (!caps.voice && !caps.chat) { buildCTA(); return; }

        const questions = Array.isArray(CONFIG.suggestedQuestions) ? CONFIG.suggestedQuestions : [];
        // Quick Action buttons (Voice AI → Automation) were seeded on activation —
        // "Book Appointment" among them — but nothing ever rendered them; this
        // is the only discoverable way a visitor starts a booking conversation
        // rather than having to think to ask for one. Same chip, same click
        // handler as a suggested question: data-q carries the message to send,
        // the button's own label is only ever the caption shown.
        const workflowButtons = Array.isArray(CONFIG.workflowButtons) ? CONFIG.workflowButtons : [];
        const workflowChips = workflowButtons
            .filter(b => b && b.label && b.message)
            .map(b => '<button class="smva-chip smva-wf-chip" data-q="' + esc(chipMessage(b)) + '"' + (CONFIG.callbackEnabled && b.message === 'Please help me request a callback.' ? ' data-cb="1"' : '') + '>' + esc(b.label) + '</button>')
            .join('');
        const chipsHtml = (questions.length > 0 || workflowChips)
            ? '<div class="smva-suggestions" id="smva-suggestions">' + workflowChips
                + questions.map(q => '<button class="smva-chip" data-q="' + esc(q) + '">' + esc(q) + '</button>').join('') + '</div>'
            : '';

        // The dock now IS the voice/chat picker (separate phone and chat
        // buttons). A second picker inside the panel would just repeat that
        // choice, so it only remains for 'pill' — the one style with a single
        // external launcher and therefore no other way to switch.
        const tabsBar = (caps.voice && caps.chat && SINGLE_LAUNCHER)
            ? '<div class="smva-tabs"><button class="smva-tab-btn ' + (activeTab==='voice'?'active':'') + '" id="smva-tab-voice">' + MIC.replace('18','14') + ' ' + t('voice') + '</button><button class="smva-tab-btn ' + (activeTab==='chat'?'active':'') + '" id="smva-tab-chat">' + CHAT_IC.replace('18','14') + ' ' + t('chat') + '</button></div>'
            : '';

        const voicePanel = caps.voice
            ? '<div class="smva-tab-content ' + (activeTab==='voice'?'active':'') + '" id="smva-voice-tab">'
                + '<div class="smva-voice-body">'
                    + '<div class="smva-orb smva-voice-orb" id="smva-voice-orb" aria-hidden="true"><canvas id="smva-orb-cv"></canvas></div>'
                    + '<div class="smva-viz" id="smva-viz"><span class="smva-bar"></span><span class="smva-bar" style="animation-delay:.1s"></span><span class="smva-bar" style="animation-delay:.2s"></span><span class="smva-bar" style="animation-delay:.3s"></span><span class="smva-bar" style="animation-delay:.4s"></span></div>'
                    + '<div class="smva-timer" id="smva-timer">00:00</div>'
                    + '<div class="smva-progress" id="smva-progress"><div class="smva-progress-fill" id="smva-progress-fill"></div></div>'
                    + '<div class="smva-status-text" id="smva-voice-status" aria-live="polite">' + t('ready') + '</div>'
                    + '<div class="smva-ask" id="smva-call-nav" role="status" hidden></div>'
                    + '<div class="smva-speak-hint" id="smva-speak-hint" style="display:none;font-size:11px;color:' + c + ';background:' + c + '11;border:1px solid ' + c + '33;border-radius:20px;padding:5px 14px;margin-top:4px;text-align:center;opacity:0;transition:opacity 1s ease">' + t('speak_hint') + '</div>'
                    + (CONFIG.recordingNotice ? '<div class="smva-rec-notice" id="smva-rec-notice">' + t(CONFIG.recordAudio ? 'rec_notice' : 'transcript_notice') + '</div>' : '')
                    + (CONFIG.callbackEnabled ? '<button type="button" class="smva-cb-link" id="smva-cb-open">' + esc(t('cb_open')) + '</button>' : '')
                + '</div>'
                + '<div class="smva-voice-ft">'
                    + '<button class="smva-btn smva-btn-start" id="smva-start">' + MIC + ' ' + t('start_call') + '</button>'
                    + '<button class="smva-btn smva-btn-end hide" id="smva-end">' + END_IC + ' ' + t('end_call') + '</button>'
                + '</div>'
              + '</div>'
            : '';

        // Typed input panel — hidden by default, shown when the agent requests it.
        // Deliberately a sibling of the tab contents rather than a child of the
        // voice tab: display_text and options both switch the view to the chat
        // tab, which would hide an input living in the voice tab at exactly the
        // moment the agent is waiting for it to be filled in. The visitor then
        // types into the chat box instead, which is a separate session with none
        // of the call's context.
        const textInputPanel = caps.voice
            ? '<div id="smva-text-panel">'
                + '<div id="smva-text-label">' + t('type_response') + '</div>'
                // Populated only when the agent asks for several values at once
                // (request_text_input with `fields`). Empty for a single value,
                // which keeps that case rendering exactly as it always has.
                + '<div id="smva-text-fields"></div>'
                + '<div class="smva-text-input-row">'
                    + '<input type="text" id="smva-text-input" placeholder="" autocomplete="off">'
                    + '<button id="smva-text-send">' + SEND_IC + '</button>'
                + '</div>'
              + '</div>'
            : '';

        const chatPanel = caps.chat
            ? '<div class="smva-tab-content ' + (activeTab==='chat'?'active':'') + '" id="smva-chat-tab">'
                + '<div class="smva-msgs" id="smva-msgs" role="log" aria-live="polite" aria-relevant="additions"></div>'
                + chipsHtml
                + '<div class="smva-chat-ft"><div class="smva-input-row"><textarea class="smva-input" id="smva-input" placeholder="' + t('placeholder') + '" rows="1"></textarea><button class="smva-send" id="smva-send">' + SEND_IC + '</button></div>'
                    // The same sheet as in the voice tab. A visitor who asks the chat
                    // to call them back must be able to find it where they are typing.
                    + (caps.voice && CONFIG.callbackEnabled ? '<button type="button" class="smva-cb-link smva-cb-link-chat" id="smva-cb-open-chat">' + esc(t('cb_open')) + '</button>' : '')
                + '</div>'
              + '</div>'
            : '';

        const w = document.createElement('div'); w.id = 'smva';
        w.innerHTML = ''
            + '<div id="smva-panel" class="hide" role="dialog" tabindex="-1" aria-label="' + esc(t('panel_label')) + '">'
                + '<div class="smva-hdr"><div class="smva-av">' + GEM_IC + '</div><div class="smva-hi"><span class="smva-hn">' + esc(CONFIG.businessName) + '</span><span class="smva-hs" id="smva-status" aria-live="polite">' + t('online') + '</span></div>'
                    + (speechOffered() ? '<button type="button" class="smva-x smva-spk' + (activeTab === 'chat' ? '' : ' smva-spk-hide') + '" id="smva-spk" aria-pressed="false" aria-label="' + esc(t('speak_on')) + '" title="' + esc(t('speak_on')) + '">' + SPK_OFF_IC + '</button>' : '')
                    + '<button type="button" class="smva-x" id="smva-x" aria-label="' + esc(t('close')) + '">' + CLOSE_IC + '</button></div>'
                + tabsBar + voicePanel + chatPanel + textInputPanel
                + (caps.voice && CONFIG.callbackEnabled ? '<div id="smva-cb" role="dialog" aria-label="' + esc(t('cb_title')) + '"></div>' : '')
            + '</div>'
            + buildLauncher();

        function buildLauncher() {
            var chatLabel  = esc(t('start_chat'));
            var voiceLabel = esc(caps.voice ? t('start_call') : t('start_chat'));
            if (LS === 'pill') {
                // Opens the panel; it never dials on its own. The avatar is
                // the owner's logo when one is set.
                return '<div id="smva-dock"><button id="smva-fab" type="button" aria-label="' + esc(CONFIG.pillText) + '">'
                    + '<span class="smva-pill-av">' + GEM_IC + '</span>'
                    + '<span class="smva-pill-tx"><span class="smva-pill-t">' + esc(CONFIG.pillText) + '</span><span class="smva-pill-s">' + esc(t('online')) + '</span></span>'
                    + '<span class="smva-pill-go">' + (caps.voice ? MIC : CHAT_IC) + '</span>'
                    + '</button></div>';
            }
            if (LS === 'orb') {
                return '<div id="smva-dock"><button id="smva-fab" type="button" aria-label="' + esc(CONFIG.pillText) + '">'
                    + '<span class="smva-orb" aria-hidden="true"></span>'
                    + (caps.voice ? MIC.replace('width="18" height="18"', 'width="22" height="22"') : CHAT_IC.replace('width="18" height="18"', 'width="22" height="22"'))
                    + '<span class="smva-orb-tip" aria-hidden="true">' + esc(CONFIG.pillText) + '</span>'
                    + '</button></div>';
            }
            if (LS === 'capsule') {
                // Labelled, so "Talk" dialing straight away is what the
                // button says it will do.
                return '<div id="smva-dock">'
                    + (caps.voice && caps.chat
                        ? '<button id="smva-fab-2" type="button" aria-label="' + chatLabel + '">' + CHAT_IC + '<span>' + esc(t('chat')) + '</span><span class="smva-dot"></span></button>'
                        : '')
                    + '<button id="smva-fab" type="button" aria-label="' + voiceLabel + '">'
                        + (caps.voice ? PHONE_IC + '<span>' + esc(t('talk')) + '</span>' : CHAT_IC + '<span>' + esc(t('chat')) + '</span>')
                    + '</button>'
                  + '</div>';
            }
            // The dock carries one button per capability: a voice-only plan
            // gets a handset, a chat-only plan a bubble, a bundle both.
            return '<div id="smva-dock">'
                + (caps.voice && caps.chat
                    ? '<button id="smva-fab-2" type="button" aria-label="' + chatLabel + '">' + CHAT_IC.replace('width="18" height="18"', 'width="21" height="21"') + '<span class="smva-dot"></span></button>'
                    : '')
                + '<button id="smva-fab" type="button" aria-label="' + voiceLabel + '">'
                    // A chat-only plan gets the same bubble the secondary
                    // button uses, so the mark for "chat" is one thing
                    // everywhere rather than two.
                    + (caps.voice ? PHONE_IC + WAVES_SVG : CHAT_IC.replace('width="18" height="18"', 'width="22" height="22"'))
                + '</button>'
              + '</div>';
        }

        w.setAttribute('data-ls', LS);
        w.setAttribute('data-voice', 'idle');
        document.body.appendChild(w);
        if (LS === 'fab' && caps.voice && caps.chat) w.classList.add('smva-two');
        // Measured, not guessed: border widths, box-sizing and the
        // desktop-stacked vs. mobile-side-by-side dock are all real by this
        // point (the dock is already in the DOM), so this always matches
        // whatever actually rendered. Re-measured on resize because the dock
        // changes shape at the phone breakpoint.
        w.classList.add('smva-docked');
        function measureDock() {
            var dockEl = h('smva-dock');
            if (dockEl && dockEl.offsetHeight) w.style.setProperty('--smva-dock-h', dockEl.offsetHeight + 'px');
        }
        measureDock();
        window.addEventListener('resize', measureDock);

        // ── Live-call bar ────────────────────────────────────────────
        // Closing the panel never hangs up (the call is meant to survive a
        // glance at the page), so while a call runs behind a closed panel
        // this bar is the visible way back to it and the way to end it.
        if (caps.voice) {
            var live = document.createElement('div');
            live.id = 'smva-live';
            live.setAttribute('role', 'status');
            live.innerHTML = '<button id="smva-live-open" type="button"><span class="smva-live-dot"></span><span>' + esc(t('on_call')) + '</span><span id="smva-live-t">00:00</span></button>'
                + '<button id="smva-live-end" type="button">' + END_IC.replace('width="16" height="16"', 'width="13" height="13"') + '<span>' + esc(t('end_call')) + '</span></button>';
            w.appendChild(live);
            h('smva-live-open').addEventListener('click', function () {
                var panel = h('smva-panel');
                if (caps.chat) switchTab('voice');
                if (panel) panel.classList.remove('hide');
            });
            h('smva-live-end').addEventListener('click', function () { endCall('user_ended'); });
            // ── Voice orb renderer ──────────────────────────────────
            // Coloured light moving inside a glass ball. Idle, it drifts.
            // When the agent speaks, the light flares and a waveform runs
            // through it at the level of the actual voice.
            var orbEl = h('smva-voice-orb'), orbCv = h('smva-orb-cv'), orbCtx = null, orbRaf = 0;
            var orbPhase = 0, orbA = 0, orbLast = 0, orbSkip = false;
            var noMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            function orbRgb(hex) {
                var m = /^#?([0-9a-f]{6})$/i.exec(hex) || [0, '2563eb'], n = parseInt(m[1], 16);
                return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
            }
            function orbHue(rgb, deg) {
                // Rotate hue, keeping the colour as light and as strong as it was.
                var r = rgb[0] / 255, g = rgb[1] / 255, b = rgb[2] / 255;
                var mx = Math.max(r, g, b), mn = Math.min(r, g, b), l = (mx + mn) / 2, d = mx - mn, hh = 0, sat = 0;
                if (d) {
                    sat = l > 0.5 ? d / (2 - mx - mn) : d / (mx + mn);
                    hh = mx === r ? ((g - b) / d + (g < b ? 6 : 0)) : mx === g ? ((b - r) / d + 2) : ((r - g) / d + 4);
                    hh *= 60;
                }
                hh = (hh + deg + 360) % 360; sat = Math.max(sat, 0.65); l = Math.min(0.68, Math.max(0.5, l));
                var q = l < 0.5 ? l * (1 + sat) : l + sat - l * sat, pp = 2 * l - q;
                function ch(t) { t = (t + 360) % 360; return Math.round(255 * (t < 60 ? pp + (q - pp) * t / 60 : t < 180 ? q : t < 240 ? pp + (q - pp) * (240 - t) / 60 : pp)); }
                return [ch(hh + 120), ch(hh), ch(hh - 120)];
            }
            var oC = orbRgb(c), oL = orbRgb(mixHex(c, '#ffffff', 0.5)), oD = orbRgb(mixHex(c, '#000000', 0.5));
            var orbBlobs = [
                { col: oL,             sp: 0.9,  ph: 0.0, w: 1.0  },
                { col: orbHue(oC, 48), sp: -0.7, ph: 2.1, w: 0.9  },
                { col: orbHue(oC, -52), sp: 0.55, ph: 4.2, w: 0.85 },
                { col: [255, 255, 255], sp: -1.2, ph: 5.3, w: 0.5  }
            ];
            function rgba(col, a) { return 'rgba(' + col[0] + ',' + col[1] + ',' + col[2] + ',' + a.toFixed(3) + ')'; }
            function orbDraw(state) {
                var S = orbCv.width, R = S / 2, x = orbCtx;
                var floor = state === 'connecting' ? 0.28 + 0.14 * Math.sin(orbPhase * 3) : 0.1;
                var e = Math.max(floor, orbA);
                x.clearRect(0, 0, S, S);
                x.save();
                x.beginPath(); x.arc(R, R, R, 0, Math.PI * 2); x.clip();
                var g = x.createRadialGradient(S * 0.4, S * 0.32, S * 0.04, R, R, S * 0.66);
                g.addColorStop(0, rgba(oC, 1)); g.addColorStop(0.55, rgba(oD, 1)); g.addColorStop(1, 'rgba(4,8,20,1)');
                x.fillStyle = g; x.fillRect(0, 0, S, S);
                x.globalCompositeOperation = 'lighter';
                for (var i = 0; i < orbBlobs.length; i++) {
                    var b = orbBlobs[i], ang = orbPhase * b.sp + b.ph;
                    var orbit = S * (0.11 + 0.17 * e) * (0.7 + 0.3 * Math.sin(orbPhase * 0.6 + b.ph));
                    var bx = R + Math.cos(ang) * orbit, by = R + Math.sin(ang * 1.3) * orbit;
                    var br = S * (0.24 + 0.3 * e) * b.w;
                    var bg = x.createRadialGradient(bx, by, 0, bx, by, br);
                    bg.addColorStop(0, rgba(b.col, 0.3 + 0.55 * e)); bg.addColorStop(1, rgba(b.col, 0));
                    x.fillStyle = bg; x.beginPath(); x.arc(bx, by, br, 0, Math.PI * 2); x.fill();
                }
                if (orbA > 0.02) {
                    // The agent's voice: three strands, pinched at the rim.
                    x.lineCap = 'round';
                    for (var k = 0; k < 3; k++) {
                        x.beginPath();
                        for (var px = 0; px <= S; px += S / 48) {
                            var u = px / S, env = Math.pow(Math.sin(Math.PI * u), 2);
                            var py = R + Math.sin(u * Math.PI * (2.2 + k * 1.3) + orbPhase * (2.4 + k) + k * 1.7) * orbA * S * (0.24 - k * 0.05) * env;
                            if (px === 0) x.moveTo(px, py); else x.lineTo(px, py);
                        }
                        x.lineWidth = S * (0.026 - k * 0.006);
                        x.strokeStyle = k === 0 ? 'rgba(255,255,255,' + Math.min(0.9, 0.35 + orbA).toFixed(3) + ')' : rgba(orbBlobs[k].col, Math.min(0.85, 0.3 + orbA));
                        x.stroke();
                    }
                }
                x.globalCompositeOperation = 'source-over';
                // Glass: a highlight up left, a shaded rim all round.
                var hl = x.createRadialGradient(S * 0.33, S * 0.25, 0, S * 0.33, S * 0.25, S * 0.34);
                hl.addColorStop(0, 'rgba(255,255,255,.55)'); hl.addColorStop(1, 'rgba(255,255,255,0)');
                x.fillStyle = hl; x.fillRect(0, 0, S, S);
                var rim = x.createRadialGradient(R, R, R * 0.72, R, R, R);
                rim.addColorStop(0, 'rgba(0,0,0,0)'); rim.addColorStop(1, 'rgba(2,6,23,.38)');
                x.fillStyle = rim; x.fillRect(0, 0, S, S);
                x.restore();
                orbEl.style.transform = 'scale(' + (1 + orbA * 0.1).toFixed(3) + ')';
                orbEl.style.boxShadow = '0 18px 40px -14px ' + c + 'aa,0 0 ' + Math.round(8 + e * 46) + 'px ' + Math.round(e * 10) + 'px ' + c + (orbA > 0.05 ? '66' : '33');
                return e;
            }
            function orbFrame(now) {
                orbRaf = 0;
                var panel = h('smva-panel'), state = voiceState || 'idle';
                var visible = panel && !panel.classList.contains('hide') && activeTab === 'voice';
                if (!visible && state === 'idle') return;          // nothing to show: stop
                var dt = Math.min(0.05, (now - (orbLast || now)) / 1000); orbLast = now;
                var a = state === 'active' ? orbAgentLevel() : 0;
                // Quick to rise, slow to fall, the way a level meter reads.
                orbA += (a - orbA) * (a > orbA ? 0.45 : 0.1);
                orbPhase += dt * (0.55 + orbA * 3.2 + (state === 'connecting' ? 1.6 : 0));
                // Half rate while nothing is being said.
                orbSkip = state === 'idle' ? !orbSkip : false;
                if (visible && !orbSkip) orbDraw(state);
                if (LS === 'orb') w.style.setProperty('--smva-lvl', orbA.toFixed(2));
                orbRaf = requestAnimationFrame(orbFrame);
            }

            // ── Soft flame ──────────────────────────────────────────
            // Replaces the ball when the owner chose it. If the file or the
            // browser's graphics are missing, the ball simply comes back.
            var flameOn = !!CONFIG.flameUrl && CONFIG.flameWidget, flame = null, flameCv = null, pageFlame = null, pageCv = null;
            var flameRaf = 0, flameLast = 0, flameAsked = false, flameCall = false, flameLoaded = false;
            var pageOn = !!CONFIG.flameUrl && CONFIG.flamePage && !noMotion;
            if (flameOn) w.classList.add('smva-fl');
            if (CONFIG.noEffect) w.classList.add('smva-nofx');
            function flameOff() {
                flameOn = false; pageOn = false; flame = null; pageFlame = null;
                w.classList.remove('smva-fl');
                if (flameCv) flameCv.remove();
                if (pageCv) pageCv.remove();
            }
            function flameCanvas(id, parent) {
                var cv = document.createElement('canvas');
                cv.id = id;
                cv.setAttribute('aria-hidden', 'true');
                parent.appendChild(cv);
                return cv;
            }
            function flameReady() {
                var panel = h('smva-panel');
                var look = { colors: CONFIG.flameColors, brand: c, height: CONFIG.flameHeight, strength: CONFIG.flameStrength };
                if (!window.smvaFlame || !panel) { flameOff(); return; }
                if (flameOn) {
                    flameCv = flameCanvas('smva-flame', panel);
                    flame = window.smvaFlame.make(flameCv, look);
                    if (!flame) { flameOff(); return; }
                }
                flameLoaded = true;
                if (pageOn) {
                    pageCv = flameCanvas('smva-flame-page', document.body);
                    look.dim = 0.7;                    // the page must stay readable
                    pageFlame = window.smvaFlame.make(pageCv, look);
                    if (!pageFlame) { pageCv.remove(); pageCv = null; }
                }
                flameStart();
            }
            /** Night colours for as long as the call lasts, then the owner's theme. */
            function flameLook(inCall) {
                if (inCall === flameCall) return;
                flameCall = inCall;
                if (!flameOn) return;               // the widget keeps its own look
                w.classList.toggle('smva-incall', inCall);
                if (!CONFIG.flameDark) return;
                w.classList.toggle('smva-night', inCall);
                injectThemeStyles(inCall ? 'aurora' : CONFIG.widgetTheme, c);
            }
            function flameFrame(now) {
                flameRaf = 0;
                if (!flame && !pageFlame) return;
                var panel = h('smva-panel'), state = voiceState || 'idle';
                var open = panel && !panel.classList.contains('hide'), inCall = state !== 'idle';
                flameLook(inCall);
                if (pageCv) pageCv.style.opacity = inCall ? '1' : '0';
                if (!inCall && !(open && flame)) return;
                flameRaf = requestAnimationFrame(flameFrame);
                // Thirty pictures a second is plenty for soft light.
                if (now - flameLast < 30) return;
                var dt = flameLast ? (now - flameLast) / 1000 : 0.03; flameLast = now;
                var lvl = state === 'active' ? Math.min(1, orbAgentLevel() * 1.25) : state === 'connecting' ? 0.2 + 0.12 * Math.sin(now / 260) : 0;
                if (open && flame) {
                    // Behind a chat it steps back; with no call it leaves the chat alone.
                    flameCv.style.opacity = activeTab === 'voice' ? '1' : inCall ? '.6' : '0';
                    flame.draw(dt, lvl);
                }
                if (pageFlame && inCall) pageFlame.draw(dt, lvl);
                if (flameOn && LS === 'orb') w.style.setProperty('--smva-lvl', lvl.toFixed(2));
            }
            function flameStart() {
                if (!flameLoaded) {
                    if (flameAsked) return;
                    flameAsked = true;
                    var s = document.createElement('script');
                    s.src = CONFIG.flameUrl;
                    s.onload = flameReady;
                    s.onerror = flameOff;
                    document.head.appendChild(s);
                    return;
                }
                if (noMotion) {
                    // One still picture, and the night look follows the call.
                    flameLook((voiceState || 'idle') !== 'idle');
                    flameCv.style.opacity = activeTab === 'voice' ? '1' : flameCall ? '.6' : '0';
                    flame.set({}); flame.draw(0.1, 0.5);
                    return;
                }
                if (!flameRaf) { flameLast = 0; flameRaf = requestAnimationFrame(flameFrame); }
            }

            function orbStart() {
                if (flameOn) { flameStart(); return; }
                if (pageOn) flameStart();            // beside the ball, or no effect
                // The launcher ball has its own setting and still needs the level.
                if (CONFIG.noEffect && LS !== 'orb') return;
                if (!orbCv || !orbEl) return;
                if (!orbCtx) {
                    try {
                        var dpr = Math.min(2, window.devicePixelRatio || 1);
                        orbCv.width = orbCv.height = Math.round(116 * dpr);
                        orbCtx = orbCv.getContext('2d');
                    } catch (e) { orbCtx = null; }
                    if (!orbCtx) { orbCv = null; return; }
                    orbEl.classList.add('smva-cv');
                    orbDraw('idle');
                }
                // Reduced motion keeps the one still frame drawn above.
                if (noMotion || orbRaf) return;
                orbLast = 0;
                orbRaf = requestAnimationFrame(orbFrame);
            }

            setInterval(function () {
                var panel = h('smva-panel');
                var state = voiceState || 'idle';
                if (state !== 'idle' || (panel && !panel.classList.contains('hide'))) orbStart();
                if (w.getAttribute('data-voice') !== state) w.setAttribute('data-voice', state);
                var speaking = state === 'active' && isPlayingAudio ? '1' : '0';
                if (w.getAttribute('data-speaking') !== speaking) w.setAttribute('data-speaking', speaking);
                var show = state !== 'idle' && panel && panel.classList.contains('hide');
                live.classList.toggle('show', !!show);
                if (show) {
                    var tm = h('smva-timer');
                    h('smva-live-t').textContent = (tm && tm.classList.contains('show')) ? tm.textContent : t('connecting');
                }
            }, 250);
        }

        /** Both launchers open the same panel; they differ only in which side
         *  of it the visitor lands on. */
        function openPanel(tab) {
            var panel = h('smva-panel');
            if (!panel) return;
            var hidden    = panel.classList.contains('hide');
            var switching = !!tab && caps.voice && caps.chat && activeTab !== tab;

            // Pressing the launcher you are already on closes the panel.
            // Pressing the other one moves you there rather than closing it.
            if (!hidden && !switching) {
                panel.classList.add('hide');
                panel.style.height = '';
                return;
            }
            if (switching) switchTab(tab);
            panel.classList.remove('hide');
            if (activeTab === 'chat') {
                setPanelHeight(panel);
                var msgs = h('smva-msgs');
                if (msgs) setTimeout(function(){ msgs.scrollTop = msgs.scrollHeight; }, 50);
            }
        }

        h('smva-fab').addEventListener('click', function() {
            if (!caps.voice) { openPanel('chat'); return; }
            // Pill and orb are general "open the assistant" buttons, not a
            // handset: they open the panel and leave dialing to Start Call.
            if (SINGLE_LAUNCHER) { openPanel(); return; }
            var panel = h('smva-panel');
            // "Already looking at the live voice tab" is the one case this
            // click means close (handled inside openPanel) rather than dial —
            // covers both a fresh open and switching over from chat.
            var closing = panel && !panel.classList.contains('hide') && activeTab === 'voice';
            openPanel('voice');
            // The handset dials on the spot. Landing on a screen whose only
            // content is another "start call" button makes the visitor ask
            // twice for the one thing they already asked for. This is a real
            // click, so the mic prompt is allowed to fire from here. Guarded
            // both ways: a call already running must not be restarted (the ✕
            // hides the panel without hanging up, so voiceState can still be
            // 'active' behind a closed panel), and the close gesture above
            // must never dial.
            if (!closing && voiceState === 'idle') startCall();
            smvaFocusPanel(this);
        });
        if (h('smva-fab-2')) {
            h('smva-fab-2').addEventListener('click', function() {
                h('smva-fab-2').classList.remove('smva-waiting');
                openPanel('chat');
                smvaFocusPanel(this);
            });
        }
        h('smva-x').addEventListener('click', function() {
            var panel = h('smva-panel');
            panel.classList.add('hide');
            panel.style.height = '';
            stopSpeaking();
        });
        if (h('smva-spk')) {
            h('smva-spk').addEventListener('click', function () { setSpeak(!speakOn); });
            setSpeak(speakOn, true);
        }

        // The setup wizard's last step shows the site in a frame with
        // ?smva_open=chat, so the owner lands in the chat instead of hunting
        // for the button. Chat only: a voice call needs a click of its own
        // before the browser will let it use the microphone.
        if (caps.chat && /[?&]smva_open=chat(&|$)/.test(window.location.search)) openPanel('chat');

        // Only present for 'pill' now (see tabsBar above) — guarded rather
        // than gated on widgetStyle again, so this stays correct if that
        // condition ever changes on just one side.
        if (h('smva-cb')) cbWire();
        if (h('smva-tab-voice')) h('smva-tab-voice').addEventListener('click', () => switchTab('voice'));
        if (h('smva-tab-chat'))  h('smva-tab-chat').addEventListener('click',  () => switchTab('chat'));

        if (caps.voice) {
            h('smva-start').addEventListener('click', startCall);
            h('smva-end').addEventListener('click', function () { endCall('user_ended'); });

            // Text input panel submit
            const textSendBtn = h('smva-text-send');
            const textInput   = h('smva-text-input');
            if (textSendBtn && textInput) {
                function submitTextInput() {
                    if (!ws || ws.readyState !== WebSocket.OPEN) return;

                    // Multi-field submit. Every value goes in one message, so
                    // the agent receives the whole form as a single authoritative
                    // answer rather than a stream of half-updates it might act
                    // on before the visitor has finished.
                    const extraEl = h('smva-text-fields');
                    const extraInputs = extraEl && extraEl.classList.contains('show')
                        ? Array.prototype.slice.call(extraEl.querySelectorAll('.smva-tf-input'))
                        : [];

                    if (extraInputs.length) {
                        const values = {};
                        let filled = 0;
                        extraInputs.forEach(function (inp) {
                            const v = inp.value.trim();
                            if (v) { values[inp.dataset.field] = v; filled++; }
                        });
                        // Every field is required: a form submitted half-empty
                        // makes the agent ask again for what it just asked for.
                        if (filled !== extraInputs.length) {
                            const firstEmpty = extraInputs.filter(function (i) { return !i.value.trim(); })[0];
                            if (firstEmpty) firstEmpty.focus();
                            return;
                        }

                        const summary = extraInputs.map(function (inp) {
                            return (inp.dataset.label || inp.dataset.field) + ': ' + inp.value.trim();
                        }).join(', ');

                        extraInputs.forEach(function (inp) {
                            saveLeadFragment(inp.dataset.field, inp.dataset.label || '', inp.value.trim(), 'Voice typed response');
                        });

                        ws.send(JSON.stringify({
                            type: 'text_response',
                            legacyType: 'text_input',
                            eventId: 'txt_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
                            sessionId: widgetSessionId,
                            values: values,
                            text: summary,
                            source: 'widget_text_panel_multi'
                        }));

                        extraInputs.forEach(function (inp) { inp.value = ''; inp.disabled = true; });
                        textSendBtn.disabled = true;
                        const vsMulti = h('smva-voice-status');
                        if (vsMulti) vsMulti.textContent = t('one_moment');
                        setTimeout(function () {
                            const p = h('smva-text-panel');
                            if (p) p.classList.remove('show');
                            if (extraEl) { extraEl.innerHTML = ''; extraEl.classList.remove('show'); }
                            const row = textInput.parentElement;
                            if (row) row.classList.remove('smva-hide-single');
                        }, 400);
                        return;
                    }

                    const val = textInput.value.trim();
                    if (!val) return;
                    const field = textInput.dataset.field || '';
                    const label = textInput.dataset.label || '';
                    const eventId = 'txt_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
                    window.SMVAAudioDebug = window.SMVAAudioDebug || {};
                    window.SMVAAudioDebug.lastTextInputSentAt = Date.now();
                    window.SMVAAudioDebug.lastTextInputField = field;
                    window.SMVAAudioDebug.lastTextInputLabel = label;
                    window.SMVAAudioDebug.lastTextInputEventId = eventId;

                    saveLeadFragment(field, label, val, 'Voice typed response');

                    // Compatibility payload: send the semantic event most voice backends expect.
                    // The legacyType field keeps compatibility with older handlers that called it text_input.
                    const textPayload = {
                        type: 'text_response',
                        legacyType: 'text_input',
                        eventId: eventId,
                        sessionId: widgetSessionId,
                        text: val,
                        value: val,
                        response: val,
                        input: val,
                        field: field,
                        fieldName: field,
                        label: label,
                        source: 'widget_text_panel'
                    };
                    const wsMessageBefore = window.SMVAAudioDebug.lastWsMessageAt || 0;
                    ws.send(JSON.stringify(textPayload));
                    // Fallback for older backends that only listen for `text_input`.
                    setTimeout(function() {
                        if (!ws || ws.readyState !== WebSocket.OPEN) return;
                        const lastAck = window.SMVAAudioDebug.lastTextInputAckAt || 0;
                        const lastMsg = window.SMVAAudioDebug.lastWsMessageAt || 0;
                        if (lastAck < Date.now() - 500 && lastMsg <= wsMessageBefore) {
                            const legacyPayload = Object.assign({}, textPayload, { type: 'text_input', fallback: true });
                            ws.send(JSON.stringify(legacyPayload));
                            window.SMVAAudioDebug.lastTextInputFallbackAt = Date.now();
                        }
                    }, 900);

                    textInput.value = '';
                    textInput.disabled = true;
                    textSendBtn.disabled = true;
                    const vs = h('smva-voice-status');
                    if (vs) vs.textContent = t('one_moment');

                    // If the backend does not acknowledge, do not leave the visitor stuck forever.
                    setTimeout(function() {
                        if (!textInput || !textSendBtn) return;
                        if (textInput.disabled && ws && ws.readyState === WebSocket.OPEN) {
                            textInput.disabled = false;
                            textSendBtn.disabled = false;
                            const status = h('smva-voice-status');
                            if (status && voiceState === 'active') status.textContent = t('on_call');
                            window.SMVAAudioDebug.textInputAckTimeouts = (window.SMVAAudioDebug.textInputAckTimeouts || 0) + 1;
                        }
                    }, 8000);
                }
                textSendBtn.addEventListener('click', submitTextInput);
                textInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') { e.preventDefault(); submitTextInput(); }
                });
                // The dynamic inputs are rebuilt on every multi-field request,
                // so Enter is delegated to their container, which is not. Bound
                // to the container rather than each input for the same reason
                // the card clicks are: the nodes do not survive a re-render.
                const extraFields = h('smva-text-fields');
                if (extraFields) {
                    extraFields.addEventListener('keydown', function (e) {
                        if (e.key !== 'Enter' || !e.target.classList.contains('smva-tf-input')) return;
                        e.preventDefault();
                        // Enter moves to the next empty field and only submits
                        // from the last one — otherwise filling in a name and
                        // pressing Enter sends a form with no email in it.
                        const inputs = Array.prototype.slice.call(extraFields.querySelectorAll('.smva-tf-input'));
                        const next = inputs.filter(function (i) { return !i.value.trim(); })[0];
                        if (next && next !== e.target) { next.focus(); return; }
                        submitTextInput();
                    });
                }
            }
        }

        if (caps.chat) {
            h('smva-send').addEventListener('click', sendChatMessage);
            h('smva-input').addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendChatMessage(); }
            });
            cbSyncLink();
            const suggestionsEl = h('smva-suggestions');
            if (suggestionsEl) {
                suggestionsEl.addEventListener('click', (e) => {
                    const chip = e.target.closest('.smva-chip');
                    if (!chip) return;
                    // With phone callbacks on, "Request Callback" is the call form, not a chat about one.
                    if (chip.getAttribute('data-cb') && h('smva-cb')) { cbOpen(); return; }
                    const q = chip.getAttribute('data-q');
                    if (q) { hideSuggestions(); h('smva-input').value = q; sendChatMessage(); }
                });
            }
        }
    }

    // One way in at a time: while the Request Callback chip is showing, the
    // "Prefer a phone call?" link stays out of the way; it returns once the chips go.
    function cbSyncLink() {
        const link = h('smva-cb-open-chat'); if (!link) return;
        const chip = document.querySelector('#smva-suggestions:not(.hide) [data-cb]');
        link.style.display = chip ? 'none' : '';
    }

    function hideSuggestions() {
        const el = h('smva-suggestions');
        if (el) el.classList.add('hide');
        suggestionsShown = false;
        cbSyncLink();
    }

    function switchTab(tab) {
        if (!caps.voice || !caps.chat) return;
        activeTab = tab;
        // Not present outside 'pill' (see tabsBar) — the panel's own content
        // (voice orb vs. chat thread) already makes the mode unambiguous.
        if (h('smva-tab-voice')) h('smva-tab-voice').classList.toggle('active', tab === 'voice');
        if (h('smva-tab-chat'))  h('smva-tab-chat').classList.toggle('active', tab === 'chat');
        h('smva-voice-tab').classList.toggle('active', tab === 'voice');
        h('smva-chat-tab').classList.toggle('active', tab === 'chat');
        // Spoken replies are a chat thing; a call already speaks.
        if (h('smva-spk')) h('smva-spk').classList.toggle('smva-spk-hide', tab !== 'chat');
        var panel = h('smva-panel');
        if (panel) {
            if (tab === 'chat') {
                var maxH = Math.floor(window.innerHeight * 0.65);
                var targetH = Math.min(maxH, 600);
                // offsetHeight is 0 while the panel is still display:none, and
                // writing that back pins it open at zero height — visible in
                // the DOM, invisible on screen. Only record a real measurement.
                if ((!panel.style.height || panel.style.height === '') && panel.offsetHeight > 0) {
                    panel.style.height = panel.offsetHeight + 'px';
                }
                requestAnimationFrame(function() { panel.style.height = targetH + 'px'; });
            } else {
                panel.style.height = '';
            }
        }
        if (tab === 'chat') {
            var msgs = h('smva-msgs');
            if (msgs) setTimeout(function(){ msgs.scrollTop = msgs.scrollHeight; }, 50);
        }
    }

    async function refreshQuota() {
        if (!CONFIG.ajaxUrl) return;
        try {
            const res = await fetch(CONFIG.ajaxUrl + '?action=smva_widget_quota', { method: 'GET', credentials: 'same-origin' });
            if (!res.ok) return;
            const json = await res.json();
            if (!json || !json.success) return;
            const q = json.data || {};
            const newCaps = { voice: CONFIG.voiceEnabled && !!q.voice_available, chat: CONFIG.chatEnabled && !!q.chat_available };
            if (newCaps.voice === caps.voice && newCaps.chat === caps.chat) return;
            if (voiceState === 'active') return;
            location.reload();
        } catch (e) {}
    }
    setInterval(refreshQuota, 5 * 60 * 1000);

    async function startCall() {
        if (!caps.voice) return;
        stopSpeaking();
        try {
            voiceState = 'connecting';
            if (CONFIG.callCooldown > 0 && lastCallEnd > 0) {
                const elapsed = Math.floor((Date.now() - lastCallEnd) / 1000);
                const remaining = CONFIG.callCooldown - elapsed;
                if (remaining > 0) {
                    var vs = h('smva-voice-status');
                    var startBtn = h('smva-start');
                    var timerEl = h('smva-timer');
                    if (vs) vs.textContent = t('cooldown');
                    if (timerEl) { timerEl.classList.add('show'); timerEl.style.color = '#f59e0b'; }
                    if (startBtn) { startBtn.disabled = true; startBtn.style.opacity = '0.4'; }
                    var rem = remaining;
                    if (timerEl) timerEl.textContent = '⏳ ' + rem + 's';
                    var cdTimer = setInterval(function() {
                        rem--;
                        if (timerEl) timerEl.textContent = '⏳ ' + rem + 's';
                        if (rem <= 0) {
                            clearInterval(cdTimer);
                            if (startBtn) { startBtn.disabled = false; startBtn.style.opacity = ''; }
                            if (timerEl) { timerEl.classList.remove('show'); timerEl.style.color = ''; timerEl.textContent = '00:00'; }
                            if (vs) vs.textContent = t('ready');
                        }
                    }, 1000);
                    // Nothing was dialled: without this the widget stays
                    // 'connecting' for good, and the live-call bar and the
                    // launcher's own idle check both believe a call is up.
                    voiceState = 'idle';
                    return;
                }
            }

            setSt(t('connecting'));
            h('smva-start').classList.add('hide');
            h('smva-end').classList.remove('hide');
            h('smva-voice-status').textContent = t('connecting');

            traceCallBegin();
            openingReplyDone = false;
            if (openingSettleTimer) { clearTimeout(openingSettleTimer); openingSettleTimer = null; }
            window.SMVAAudioDebug.openingBargeInHeld = 0;
            const micRequestedAt = traceNow();
            mediaStream = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, sampleRate: 16000, echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
            traceAdd('mic_ready', { waitMs: Math.round(traceNow() - micRequestedAt) });

            const wsOpenedAt = traceNow();
            const voiceTok = await getWsToken();
            if (!voiceTok) { endCall('token_error'); setSt(t('call_failed')); return; }
            ws = new WebSocket(CONFIG.wsUrl + '?token=' + encodeURIComponent(voiceTok));

            ws.onopen = () => {
                traceAdd('ws_open', { connectMs: Math.round(traceNow() - wsOpenedAt) });
                ws.send(JSON.stringify({ type: 'start', licenseKey: voiceTok, sessionId: widgetSessionId, sessionType: 'voice', isChatOnly: false, features: ['heard'], callCooldown: CONFIG.callCooldown || 20, maxCallDuration: CONFIG.maxCallDuration || 10, silenceTimeout: CONFIG.silenceTimeout || 60 }));
                voiceState = 'active';
                setSt(t('on_call'));
                h('smva-voice-status').textContent = t('on_call');
                h('smva-viz').classList.add('show', 'active');
                h('smva-timer').classList.add('show');
                const hintEl = h('smva-speak-hint');
                if (hintEl) { hintEl.style.opacity = '0'; hintEl.style.display = 'block'; setTimeout(function(){ hintEl.style.opacity = '1'; }, 50); }
                callSeconds = 0;
                // Provisional until setup_complete lands, so the bar is drawn
                // from the first tick instead of appearing a second late.
                callLimitSecs = CONFIG.maxCallDuration > 0 ? CONFIG.maxCallDuration * 60 : 0;
                var pf0 = h('smva-progress-fill');
                if (pf0) { pf0.style.width = '100%'; pf0.style.backgroundColor = progressColor(1); }
                updateTimer();
                callTimer = setInterval(updateTimer, 1000);
                startAudioCapture();
            };

            ws.onmessage = async (e) => {
                try {
                    const data = JSON.parse(e.data);
                    window.SMVAAudioDebug = window.SMVAAudioDebug || {};
                    window.SMVAAudioDebug.lastWsMessageType = data.type || '';
                    window.SMVAAudioDebug.lastWsMessageAt = Date.now();
                    // Audio is traced separately below with its byte count; every
                    // other message is recorded by type only, never by content.
                    if (data.type !== 'audio') traceAdd('rx', { msg: data.type || '?', code: data.code || undefined });

                    // The backend clamps the site's setting against its own
                    // ceiling, so its number — not ours — is the one the
                    // countdown must be drawn against.
                    if (data.type === 'setup_complete' && typeof data.limitMs === 'number' && data.limitMs > 0) {
                        callLimitSecs = Math.round(data.limitMs / 1000);
                    }

                    if (data.type === 'setup_complete') callTakesLinks = Array.isArray(data.features) && data.features.indexOf('links') !== -1;
                    if (data.type === 'setup_complete') { interruptAcked = !!data.interruptAck; dropAudioUntil = 0; }
                    if (data.type === 'interrupt_ack') dropAudioUntil = 0;

                    if (data.type === 'heard') smvaHeard(data.text);

                    if (data.type === 'thinking') {
                        const el = h('smva-voice-status');
                        if (el) { el.textContent = data.text; setTimeout(() => { if (voiceState === 'active') el.textContent = t('on_call'); }, 4000); }
                    }

                    if (data.type === 'audio') {
                        const mime = data.mimeType || 'audio/pcm;rate=24000';
                        const rateM = /rate=(\d+)/i.exec(String(mime));
                        traceAudioIn(Math.floor(String(data.audio || '').length * 3 / 4), rateM ? parseInt(rateM[1], 10) : 24000);
                        // More of the greeting arrived: it was a pause, not the end.
                        if (openingSettleTimer) { clearTimeout(openingSettleTimer); openingSettleTimer = null; }
                        // Sent before the backend knew the visitor cut in.
                        if (Date.now() < dropAudioUntil) return;
                        audioQueue.push({ audio: data.audio, mimeType: mime });
                        if (!isPlayingAudio) playNextAudio();
                        else keepPlaybackFed();
                    } else if (data.type === 'chat_response') {
                        isTyping = false;
                        addChatMessage('bot', data.text);
                        chatHistory.push({ role: 'bot', content: data.text });
                        saveChatHistory();
                        smvaRunPendingNav();

                    // ── Feature A: agent said goodbye → close call + widget ──
                    } else if (data.type === 'end_call') {
                        const delay = typeof data.delay === 'number' ? data.delay : 2000;
                        // Running out of time is not the same as the assistant
                        // deciding it is done: the visitor did not ask to
                        // leave, so the panel says why for a few seconds
                        // before it closes (see minimiseAfterCall).
                        const timeUp = data.reason === 'max_duration' || data.reason === 'silence_timeout';
                        const timeUpKey = data.reason === 'silence_timeout' ? 'call_silence_ended' : 'call_time_up';
                        const vs = h('smva-voice-status');
                        if (vs) vs.textContent = data.message || t(timeUp ? timeUpKey : 'call_ended_by_agent');
                        agentEndedCall = !timeUp;
                        setTimeout(() => {
                            endCall(timeUp ? data.reason : undefined);
                            if (!timeUp) {
                                const panel = h('smva-panel');
                                if (panel) panel.classList.add('hide');
                            } else {
                                const vs2 = h('smva-voice-status');
                                if (vs2) vs2.textContent = t(timeUpKey);
                            }
                        }, delay);

                    // ── Feature B: agent requests typed input → open text panel ──
                    } else if (data.type === 'text_input_request') {
                        const panel   = h('smva-text-panel');
                        const label   = h('smva-text-label');
                        const input   = h('smva-text-input');
                        const sendBtn = h('smva-text-send');
                        const extra   = h('smva-text-fields');
                        if (panel && label && input) {
                            // `fields` is the multi-value form. Anything older
                            // sends only field/label, which is the single input
                            // this panel has always rendered.
                            const fields = Array.isArray(data.fields) && data.fields.length > 1
                                ? data.fields
                                : null;
                            const row = input.parentElement;

                            if (extra) { extra.innerHTML = ''; extra.classList.remove('show'); }
                            if (row) row.classList.remove('smva-hide-single');

                            if (fields && extra) {
                                // Every value gets its own labelled input, and
                                // the panel's single input is hidden rather than
                                // removed — the send button lives in its row and
                                // the single-value path still needs it.
                                label.textContent = data.label || t('type_response');
                                fields.forEach(function (f, i) {
                                    const wrap = document.createElement('div');
                                    const lbl  = document.createElement('div');
                                    const inp  = document.createElement('input');
                                    lbl.className   = 'smva-tf-label';
                                    lbl.textContent = f.label || f.field || '';
                                    inp.className   = 'smva-tf-input';
                                    inp.type        = 'text';
                                    inp.autocomplete = 'off';
                                    inp.placeholder = f.placeholder || '';
                                    inp.value       = f.value || '';
                                    inp.dataset.field = f.field || ('field_' + i);
                                    inp.dataset.label = f.label || '';
                                    wrap.appendChild(lbl);
                                    wrap.appendChild(inp);
                                    extra.appendChild(wrap);
                                });
                                extra.classList.add('show');
                                if (row) row.classList.add('smva-hide-single');
                            } else {
                                label.textContent   = data.label       || t('type_response');
                                input.placeholder   = data.placeholder || '';
                                input.dataset.field = data.field       || '';
                                input.dataset.label = data.label       || '';
                            }

                            input.disabled      = false;
                            if (sendBtn) sendBtn.disabled = false;
                            panel.classList.add('show');
                            const boxes = extra ? Array.from(extra.querySelectorAll('.smva-tf-input')) : [];
                            const first = boxes.filter(function (b) { return !b.value; })[0] || boxes[0] || input;
                            setTimeout(() => first.focus(), 100);
                            // The mic deliberately stays live while the panel is
                            // open, so the visitor can answer by voice, by
                            // typing, or start one way and finish the other.
                            // See the note on micMuted's declaration.
                            micMuted = false;
                        }

                    // ── Feature B: backend confirmed receipt → re-enable input ──
                    } else if (data.type === 'display_text') { renderDisplayText(data);
                    } else if (data.type === 'options') { renderOptions(data);
                    } else if (data.type === 'options_resolved') {
                        if (typeof window.__smvaRetireOptions === 'function') window.__smvaRetireOptions(data.value);
                    } else if (data.type === 'text_input_received' || data.type === 'text_response_received' || data.type === 'lead_captured') {
                        if (data.type === 'lead_captured' && data.lead) {
                            saveLeadComplete(data.lead, 'Voice lead capture');
                        }
                        const input   = h('smva-text-input');
                        const sendBtn = h('smva-text-send');
                        if (input)   { input.disabled = false; input.value = ''; }
                        if (sendBtn) sendBtn.disabled = false;
                        // A multi-field form is spent once acknowledged: clear it
                        // out so the next request_text_input starts from an empty
                        // panel rather than inheriting the last one's inputs.
                        const extraAck = h('smva-text-fields');
                        if (extraAck) { extraAck.innerHTML = ''; extraAck.classList.remove('show'); }
                        if (input && input.parentElement) input.parentElement.classList.remove('smva-hide-single');
                        const panel = h('smva-text-panel');
                        if (panel && (data.type === 'lead_captured' || data.closePanel)) panel.classList.remove('show');
                        const vs = h('smva-voice-status');
                        if (vs && voiceState === 'active') vs.textContent = data.message || t('on_call');
                        window.SMVAAudioDebug.lastTextInputAckAt = Date.now();
                        window.SMVAAudioDebug.lastTextInputAckType = data.type;
                        // Submitted (or the backend moved on without one) — the mic
                        // was only ever muted for the duration of this prompt.
                        micMuted = false;

                    } else if (data.type === 'error' && data.code === 'quota_exceeded') {
                        endCall();
                        setTimeout(refreshQuota, 500);
                    } else if (data.type === 'error' && data.code === 'cooldown_active') {
                        endCall();
                        var waitSec = parseInt((data.message || '').match(/\d+/) || [20]) || 20;
                        var vs = h('smva-voice-status'); if (vs) vs.textContent = t('cooldown');
                        var startBtn = h('smva-start');
                        if (startBtn) {
                            startBtn.disabled = true; startBtn.style.opacity = '0.5';
                            var remaining = waitSec;
                            var cdTimer = setInterval(function() {
                                remaining--;
                                if (startBtn) startBtn.textContent = '⏳ ' + remaining + 's';
                                if (remaining <= 0) { clearInterval(cdTimer); startBtn.disabled = false; startBtn.style.opacity = ''; startBtn.innerHTML = '🎙 ' + t('start_call'); if (vs) vs.textContent = t('ready'); }
                            }, 1000);
                        }
                    } else if (data.type === 'error' && data.code === 'rate_limit') {
                        endCall();
                        var vs2 = h('smva-voice-status'); if (vs2) vs2.textContent = t('rate_limit');
                        var startBtn2 = h('smva-start');
                        if (startBtn2) {
                            startBtn2.disabled = true; startBtn2.style.opacity = '0.5';
                            setTimeout(function() { if (startBtn2) { startBtn2.disabled = false; startBtn2.style.opacity = ''; startBtn2.innerHTML = '🎙 ' + t('start_call'); } if (vs2) vs2.textContent = t('ready'); }, 180000);
                        }
                    }
                } catch (err) { console.error('[SMVA] WS error:', err); }
            };

            ws.onerror = () => { traceAdd('ws_error'); endCall('ws_error'); };
            ws.onclose = (evt) => {
                traceAdd('ws_close', { code: evt.code, wasClean: !!evt.wasClean });
                if (traceCall) traceCall.wsCloseCode = evt.code;
                if (agentEndedCall) { setTimeout(() => { const panel = h('smva-panel'); if (panel) panel.classList.add('hide'); agentEndedCall = false; }, 500); }
                if (evt.code === 4004) { endCall('trial_expired'); setSt(t('trial_expired'));
                } else if (evt.code === 4003) { endCall('quota_exceeded'); setSt(t('quota_reached'));
                } else if (evt.code === 4001 || evt.code === 4002) { endCall('license_inactive'); setSt(t('license_inactive'));
                } else if (evt.code === 4005) { endCall('upstream_unavailable'); setSt(t('call_unavailable'));
                } else if (voiceState !== 'idle') { endCall('ws_closed_' + evt.code); }
            };

        } catch (error) {
            console.error('[SMVA] Start call error:', error);
            var msg = t('call_failed');
            if (error && (error.name === 'NotAllowedError' || error.name === 'PermissionDeniedError')) msg = t('mic_denied');
            else if (error && error.name === 'NotFoundError') msg = t('mic_missing');
            else if (error && error.name === 'NotReadableError') msg = t('mic_busy');
            else if (error && error.name === 'OverconstrainedError') msg = t('mic_unsupported');
            alert(msg);
            endCall();
        }
    }

    /**
     * The call is over, so the panel gets out of the way of the page. What it
     * showed is still there when it is opened again. Not when the visitor has
     * moved on to the chat or a new call, and not after a failure: then the
     * panel is where the reason is written.
     */
    function minimiseAfterCall() {
        const panel = h('smva-panel');
        if (!panel || voiceState !== 'idle' || activeTab !== 'voice' || panel.classList.contains('hide')) return;
        const hadFocus = panel.contains(document.activeElement);
        panel.classList.add('hide');
        panel.style.height = '';
        const fab = h('smva-fab');
        if (hadFocus && fab) { try { fab.focus({ preventScroll: true }); } catch (e) {} }
    }

    function endCall(reason) {
        // Close the trace first: it must see the in-flight reply before
        // stopPlayback() clears the queue. Repeat calls are harmless.
        traceCallEnd(reason || (agentEndedCall ? 'agent_ended' : 'user_ended'));
        if (agentEndedCall) { const panel = h('smva-panel'); if (panel) panel.classList.add('hide'); agentEndedCall = false; }
        voiceState = 'idle';
        micMuted = false;
        lastCallEnd = Date.now();
        setSt(t('ready'));
        const vs = h('smva-voice-status'); if (vs) vs.textContent = t('ready');
        const st = h('smva-start'); if (st) { st.classList.remove('hide'); st.disabled = false; st.style.opacity = ''; }
        const en = h('smva-end'); if (en) en.classList.add('hide');
        const vz = h('smva-viz'); if (vz) vz.classList.remove('show', 'active');
        const tm = h('smva-timer'); if (tm) tm.classList.remove('show');
        const pw = h('smva-progress'); if (pw) pw.classList.remove('show');
        const hint = h('smva-speak-hint'); if (hint) { hint.style.opacity = '0'; hint.style.display = 'none'; }
        // NEW: hide text input panel
        const textPanel = h('smva-text-panel'); if (textPanel) textPanel.classList.remove('show');
        const textInput = h('smva-text-input'); if (textInput) { textInput.value = ''; textInput.disabled = false; }
        const textSend  = h('smva-text-send');  if (textSend)  textSend.disabled = false;
        if (callTimer) { clearInterval(callTimer); callTimer = null; }
        stopPlayback();
        if (ws) { try { ws.send(JSON.stringify({ type: 'stop' })); } catch(e){} try { ws.close(); } catch(e){} ws = null; }
        if (audioCaptureNode) { try { audioCaptureNode.disconnect(); } catch(e) {} if (audioCaptureNode.port) { try { audioCaptureNode.port.onmessage = null; } catch(e) {} } audioCaptureNode = null; }
        if (audioCaptureSource) { try { audioCaptureSource.disconnect(); } catch(e) {} audioCaptureSource = null; }
        if (mediaStream) { mediaStream.getTracks().forEach(tr => tr.stop()); mediaStream = null; }
        if (audioContext) { try { audioContext.suspend(); } catch(e) {} try { audioContext.close(); } catch(e) {} audioContext = null; }
        callSeconds = 0;
        setTimeout(refreshQuota, 1500);
        if (reason === 'user_ended') minimiseAfterCall();
        // Out of time: long enough to read why it stopped.
        else if (reason === 'max_duration' || reason === 'silence_timeout') setTimeout(minimiseAfterCall, CALL_OVER_NOTE_MS);
        smvaOpenCallNav();
    }

    async function startAudioCapture() {
        if (!mediaStream || !ws || ws.readyState !== WebSocket.OPEN) return;
        if (audioCaptureNode) return;

        const TARGET_SAMPLE_RATE = 16000;
        const TARGET_CHUNK_SIZE = 320; // 20ms at 16kHz. Keeps WebSocket audio packets stable.

        // Levels are peak amplitude of a frame, PCM16 so full scale is 32768.
        const VOICE_ACTIVITY_LEVEL = 800;   // ~2.4% — any sound, used only for the UI hint
        const BARGE_IN_LEVEL       = 2600;  // ~8% — deliberate speech, not room noise or echo residue
        const BARGE_IN_FRAMES      = 6;     // 120ms of sustained level before believing it
        const BARGE_IN_GRACE_MS    = 400;   // let a reply get going before it can be cut off
        const BARGE_IN_COOLDOWN_MS = 1000;  // one interrupt per second at most

        audioContext = new (window.AudioContext || window.webkitAudioContext)({ sampleRate: TARGET_SAMPLE_RATE });
        if (audioContext.state === 'suspended') { try { await audioContext.resume(); } catch(e) {} }
        audioCaptureSource = audioContext.createMediaStreamSource(mediaStream);

        // Exposed for troubleshooting from the browser console:
        // window.SMVAAudioDebug
        window.SMVAAudioDebug = window.SMVAAudioDebug || {};
        window.SMVAAudioDebug.inputSampleRate = audioContext.sampleRate;
        window.SMVAAudioDebug.targetSampleRate = TARGET_SAMPLE_RATE;
        window.SMVAAudioDebug.targetChunkSize = TARGET_CHUNK_SIZE;
        window.SMVAAudioDebug.chunksSent = 0;
        window.SMVAAudioDebug.lastChunkLength = 0;
        window.SMVAAudioDebug.lastMaxVal = 0;

        const handleCapturedAudio = (pcmBuffer, maxVal, samplesLength) => {
            if (!ws || ws.readyState !== WebSocket.OPEN || !pcmBuffer) return;
            if (micMuted) return;
            window.SMVAAudioDebug.chunksSent += 1;
            window.SMVAAudioDebug.lastChunkLength = samplesLength || (pcmBuffer.byteLength / 2);
            window.SMVAAudioDebug.lastMaxVal = maxVal || 0;
            window.SMVAAudioDebug.lastSentAt = Date.now();
            // Bucketed to 500ms: at 50 frames/sec, one event per frame would
            // fill the ring in a minute and drown out everything else.
            traceMicChunk(maxVal);

            const bytes = new Uint8Array(pcmBuffer);
            let binary = '';
            const chunkSize = 0x8000;
            for (let i = 0; i < bytes.length; i += chunkSize) {
                binary += String.fromCharCode.apply(null, bytes.subarray(i, i + chunkSize));
            }
            ws.send(JSON.stringify({ type: 'audio', audio: btoa(binary), sampleRate: TARGET_SAMPLE_RATE }));

            // Any sound at all is enough to retire the "speak now" hint.
            if (maxVal > VOICE_ACTIVITY_LEVEL) {
                const hint = h('smva-speak-hint');
                if (hint && hint.style.display !== 'none') { hint.style.opacity = '0'; setTimeout(function(){ hint.style.display = 'none'; }, 1000); }
            }

            // Interrupting the agent is destructive: it stops playback here and
            // makes the backend discard the rest of the generated reply. It must
            // therefore take real speech, not one loud frame. Each frame is 20ms,
            // so a single spike — a cough, a keystroke, or the agent's own voice
            // leaking back through imperfect echo cancellation — used to cut the
            // reply off. Require sustained level, leave the opening of a reply
            // alone, and rate-limit so one noisy moment cannot fire repeatedly.
            if (maxVal > BARGE_IN_LEVEL) { bargeInFrames += 1; } else { bargeInFrames = 0; }

            const nowMs = Date.now();
            const sustained     = bargeInFrames >= BARGE_IN_FRAMES;
            const pastGrace     = playbackStartedAt && (nowMs - playbackStartedAt) > BARGE_IN_GRACE_MS;
            const pastCooldown  = (nowMs - lastInterruptAt) > BARGE_IN_COOLDOWN_MS;

            window.SMVAAudioDebug.bargeInFrames = bargeInFrames;
            window.SMVAAudioDebug.bargeInLevel = BARGE_IN_LEVEL;

            // The greeting is never cut off from here. It plays the moment the
            // call connects, from a phone speaker held close to the mic, before
            // echo cancellation has adapted — so its own echo passes every test
            // above and used to stop it a word or two in, after which the agent
            // sat waiting for the visitor to speak first. Nothing is lost by
            // letting it finish: the mic is still streaming, so the engine
            // hears a visitor who talks over it and answers them.
            if (sustained && isPlayingAudio && pastGrace && pastCooldown && !openingReplyDone) {
                if (!window.SMVAAudioDebug.openingBargeInHeld) traceAdd('interrupt_held', { maxVal: maxVal, sincePlaybackMs: Math.round(nowMs - playbackStartedAt) });
                window.SMVAAudioDebug.openingBargeInHeld = (window.SMVAAudioDebug.openingBargeInHeld || 0) + 1;
                bargeInFrames = 0;
            } else if (sustained && isPlayingAudio && pastGrace && pastCooldown) {
                lastInterruptAt = nowMs;
                if (interruptAcked) dropAudioUntil = nowMs + 1000;
                bargeInFrames = 0;
                window.SMVAAudioDebug.interruptsSent = (window.SMVAAudioDebug.interruptsSent || 0) + 1;
                window.SMVAAudioDebug.lastInterruptMaxVal = maxVal;
                if (traceReply) traceReply.interrupts += 1;
                traceAdd('interrupt', { maxVal: maxVal, sincePlaybackMs: Math.round(nowMs - playbackStartedAt) });
                stopPlayback();
                try { if (ws) ws.send(JSON.stringify({ type: 'interrupt' })); } catch(e) {}
            }
        };

        if (audioContext.audioWorklet && window.AudioWorkletNode) {
            const workletCode = `
                class SMVARecorderProcessor extends AudioWorkletProcessor {
                    constructor() {
                        super();
                        this.targetSampleRate = 16000;
                        this.targetChunkSize = 320;
                        this.inputSampleRate = sampleRate;
                        this.ratio = this.inputSampleRate / this.targetSampleRate;
                        this.sourceOffset = 0;
                        this.pending = [];
                    }
                    flush(maxVal) {
                        while (this.pending.length >= this.targetChunkSize) {
                            const pcm16 = new Int16Array(this.targetChunkSize);
                            for (let i = 0; i < this.targetChunkSize; i++) {
                                pcm16[i] = this.pending.shift();
                            }
                            this.port.postMessage({ pcm: pcm16.buffer, maxVal, samples: pcm16.length, inputSampleRate: this.inputSampleRate }, [pcm16.buffer]);
                        }
                    }
                    process(inputs) {
                        const input = inputs && inputs[0] && inputs[0][0];
                        if (!input || !input.length) return true;

                        let maxVal = 0;
                        // Downsample from the real AudioContext rate (often 48kHz) to 16kHz.
                        while (this.sourceOffset < input.length) {
                            const idx = Math.floor(this.sourceOffset);
                            const sample = Math.max(-1, Math.min(1, input[idx] || 0));
                            const value = sample < 0 ? sample * 0x8000 : sample * 0x7FFF;
                            const intVal = value | 0;
                            this.pending.push(intVal);
                            const abs = Math.abs(intVal);
                            if (abs > maxVal) maxVal = abs;
                            this.sourceOffset += this.ratio;
                        }
                        this.sourceOffset -= input.length;
                        this.flush(maxVal);
                        return true;
                    }
                }
                registerProcessor('smva-recorder-processor', SMVARecorderProcessor);
            `;
            const blob = new Blob([workletCode], { type: 'application/javascript' });
            const workletUrl = URL.createObjectURL(blob);
            try {
                await audioContext.audioWorklet.addModule(workletUrl);
                audioCaptureNode = new AudioWorkletNode(audioContext, 'smva-recorder-processor');
                audioCaptureNode.port.onmessage = (event) => {
                    const data = event.data || {};
                    if (data.inputSampleRate) window.SMVAAudioDebug.inputSampleRate = data.inputSampleRate;
                    handleCapturedAudio(data.pcm, data.maxVal || 0, data.samples || 0);
                };
                const silentGain = audioContext.createGain();
                silentGain.gain.value = 0;
                audioCaptureSource.connect(audioCaptureNode);
                audioCaptureNode.connect(silentGain);
                silentGain.connect(audioContext.destination);
                audioCaptureNode._smvaSilentGain = silentGain;
            } catch (err) {
                window.SMVAAudioDebug.workletError = err && err.message ? err.message : String(err);
                try { if (audioCaptureNode) audioCaptureNode.disconnect(); } catch(e) {}
                audioCaptureNode = null;
            } finally {
                URL.revokeObjectURL(workletUrl);
            }
            if (audioCaptureNode) return;
        }

        // Legacy fallback for older browsers only. Modern browsers use AudioWorkletNode above.
        const downsampleTo16k = (inputData, inputRate) => {
            const ratio = inputRate / TARGET_SAMPLE_RATE;
            const outputLength = Math.floor(inputData.length / ratio);
            const pcm16 = new Int16Array(outputLength);
            let maxVal = 0;
            for (let i = 0; i < outputLength; i++) {
                const start = Math.floor(i * ratio);
                const end = Math.min(Math.floor((i + 1) * ratio), inputData.length);
                let sum = 0;
                let count = 0;
                for (let j = start; j < end; j++) { sum += inputData[j]; count++; }
                const sample = Math.max(-1, Math.min(1, count ? (sum / count) : inputData[start] || 0));
                const value = sample < 0 ? sample * 0x8000 : sample * 0x7FFF;
                pcm16[i] = value;
                const abs = Math.abs(value);
                if (abs > maxVal) maxVal = abs;
            }
            return { pcm16, maxVal };
        };
        let fallbackPending = [];
        audioCaptureNode = audioContext.createScriptProcessor(4096, 1, 1);
        audioCaptureNode.onaudioprocess = (e) => {
            const inputData = e.inputBuffer.getChannelData(0);
            const converted = downsampleTo16k(inputData, audioContext.sampleRate);
            for (let i = 0; i < converted.pcm16.length; i++) fallbackPending.push(converted.pcm16[i]);
            while (fallbackPending.length >= TARGET_CHUNK_SIZE) {
                const chunk = new Int16Array(TARGET_CHUNK_SIZE);
                for (let i = 0; i < TARGET_CHUNK_SIZE; i++) chunk[i] = fallbackPending.shift();
                handleCapturedAudio(chunk.buffer, converted.maxVal, chunk.length);
            }
        };
        const silentGain = audioContext.createGain();
        silentGain.gain.value = 0;
        audioCaptureSource.connect(audioCaptureNode);
        audioCaptureNode.connect(silentGain);
        silentGain.connect(audioContext.destination);
        audioCaptureNode._smvaSilentGain = silentGain;
    }

    // Duration of everything queued, estimated from the base64 length so the
    // pre-roll check doesn't have to decode audio it may not schedule yet.
    function estimateQueuedSeconds() {
        let seconds = 0;
        for (let i = 0; i < audioQueue.length; i++) {
            const item = audioQueue[i];
            const b64 = (item && typeof item === 'object') ? item.audio : item;
            if (!b64) continue;
            const mimeType = (item && typeof item === 'object' && item.mimeType) ? item.mimeType : 'audio/pcm;rate=24000';
            const rateMatch = /rate=(\d+)/i.exec(String(mimeType || ''));
            const rate = rateMatch ? parseInt(rateMatch[1], 10) : 24000;
            const bytes = Math.floor(String(b64).length * 3 / 4);
            seconds += (bytes / 2) / rate;   // PCM16 mono
        }
        return seconds;
    }

    // Arm the pre-roll for the next reply. Only safe once nothing is queued or
    // still scheduled, otherwise mid-reply chunks would be held back and create
    // the very gap the pre-roll exists to prevent.
    function markPlaybackIdle() {
        // The reply is fully played out — close its statistics here, where the
        // arrival window is genuinely over.
        traceReplyEnd();
        // A reply that actually started playing has run dry. The first one is
        // the greeting; once it has stayed quiet for OPENING_SETTLE_MS
        // everything after it may be talked over.
        if (playbackStartedAt && !openingReplyDone) {
            if (openingSettleTimer) clearTimeout(openingSettleTimer);
            openingSettleTimer = setTimeout(function () {
                openingSettleTimer = null;
                if (isPlayingAudio || audioQueue.length) return;
                openingReplyDone = true;
                traceAdd('opening_done', {});
            }, OPENING_SETTLE_MS);
        }
        isPlayingAudio = false;
        playbackPrimed = false;
        playbackPrimeStartedAt = 0;
        // Everything queued has played, so the next reply starts a fresh
        // timeline. Leaving a stale time here would look like an underrun.
        nextPlaybackTime = 0;
        playbackStartedAt = 0;
        // Ease the cushion back down after clean replies so one bad moment
        // doesn't leave every later reply needlessly delayed.
        if (!playbackReplyUnderran) {
            playbackStartBuffer = Math.max(0.24, playbackStartBuffer - 0.02);
        }
        playbackReplyUnderran = false;
        if (playbackPrimeTimer) { clearTimeout(playbackPrimeTimer); playbackPrimeTimer = null; }
    }

    /**
     * Schedule what has arrived before the piece now playing runs out. Waiting
     * for its end is too late: the next one can start 30ms later at the
     * earliest, a hole in the middle of a word. Engines that send sound far
     * ahead hid this; one that sends it live does not.
     */
    function keepPlaybackFed() {
        const REFILL_BELOW_SECONDS = 0.2;
        if (!playbackPrimed || !audioQueue.length || !playbackAudioContext) return;
        if (nextPlaybackTime - playbackAudioContext.currentTime < REFILL_BELOW_SECONDS) playNextAudio();
    }

    async function playNextAudio() {
        if (!audioQueue.length) {
            if (!playbackSources.length) markPlaybackIdle();
            return;
        }

        isPlayingAudio = true;
        const generationAtStart = playbackGeneration;

        // The first chunk of a reply usually arrives alone, so scheduling it
        // immediately leaves almost nothing buffered — one late chunk then
        // underruns and is heard as a break. Wait for a cushion to build first.
        // This is why the stutter only happened at the start of speech: by
        // mid-reply enough audio is queued to ride out the same jitter.
        if (!playbackPrimed) {
            const PRIME_TARGET_SECONDS = 0.35;
            const PRIME_MAX_WAIT_MS = 300;
            if (!playbackPrimeStartedAt) playbackPrimeStartedAt = Date.now();
            const waited = Date.now() - playbackPrimeStartedAt;
            if (estimateQueuedSeconds() < PRIME_TARGET_SECONDS && waited < PRIME_MAX_WAIT_MS) {
                if (playbackPrimeTimer) clearTimeout(playbackPrimeTimer);
                playbackPrimeTimer = setTimeout(function () {
                    playbackPrimeTimer = null;
                    if (generationAtStart === playbackGeneration) playNextAudio();
                }, 40);
                return;
            }
            playbackPrimed = true;
            playbackStartedAt = Date.now();
            window.SMVAAudioDebug = window.SMVAAudioDebug || {};
            window.SMVAAudioDebug.playbackPrimeWaitMs = waited;
            // Whether the pre-roll reached its target or timed out is the
            // difference between a cushion that works and one that only looks
            // like it does. queuedMs well under the target means it gave up.
            const primeQueuedMs = Math.round(estimateQueuedSeconds() * 1000);
            if (traceReply) { traceReply.primeWaitMs = waited; traceReply.primeQueuedMs = primeQueuedMs; }
            traceAdd('prime', { waitMs: waited, queuedMs: primeQueuedMs, targetMs: Math.round(PRIME_TARGET_SECONDS * 1000), timedOut: waited >= PRIME_MAX_WAIT_MS });
        }

        if (!playbackAudioContext) {
            // Dedicated playback context for the engine's audio output.
            // Output is PCM16 at 24kHz; keep mic capture and playback separate.
            playbackAudioContext = new (window.AudioContext || window.webkitAudioContext)();
            nextPlaybackTime = 0;
        }
        if (playbackAudioContext.state === 'suspended') {
            try { await playbackAudioContext.resume(); } catch (e) {}
        }

        window.SMVAAudioDebug = window.SMVAAudioDebug || {};
        window.SMVAAudioDebug.playbackContextSampleRate = playbackAudioContext.sampleRate;

        const OUTPUT_RATE_DEFAULT = 24000;
        const START_BUFFER_SECONDS = playbackStartBuffer;  // adaptive jitter buffer; grows after an underrun
        const START_BUFFER_MAX = 0.60;
        const START_BUFFER_STEP = 0.10;
        const MAX_SCHEDULE_AHEAD_SECONDS = 1.20; // cap latency without cutting every small burst
        const HARD_RESET_DELAY_SECONDS = 2.50;   // only recover from truly bad backlog
        const MAX_COMBINED_MS = 480;             // combine chunks into fewer BufferSource nodes
        const MIN_FADE_SECONDS = 0.006;          // tiny fade to prevent clicks between chunks
        const UNDERRUN_MIN_SECONDS = 0.05;       // below this the timeline seam is inaudible
        const RESUME_OFFSET_SECONDS = 0.06;      // lead time when picking a seam back up

        const decodeItem = (item) => {
            const base64Audio = (item && typeof item === 'object') ? item.audio : item;
            const mimeType = (item && typeof item === 'object' && item.mimeType) ? item.mimeType : 'audio/pcm;rate=24000';
            const rateMatch = /rate=(\d+)/i.exec(String(mimeType || ''));
            const sampleRate = rateMatch ? parseInt(rateMatch[1], 10) : OUTPUT_RATE_DEFAULT;
            const binaryString = atob(base64Audio || '');
            if (!binaryString) return null;
            const bytes = new Uint8Array(binaryString.length);
            for (let i = 0; i < binaryString.length; i++) bytes[i] = binaryString.charCodeAt(i);
            const cleanBuffer = bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength);
            const pcm16 = new Int16Array(cleanBuffer);
            if (!pcm16.length) return null;
            return { pcm16, sampleRate, bytesLength: bytes.byteLength };
        };

        try {
            const now = playbackAudioContext.currentTime;

            // If the previous schedule somehow drifted too far into the future, reset timing.
            // Important: do NOT drop audio for normal small jitter; dropping caused the "tr-tr" sound.
            if (!nextPlaybackTime || nextPlaybackTime < now) {
                // A non-zero nextPlaybackTime now in the past means the
                // scheduled timeline has been passed. That is only a real
                // underrun if it fell meaningfully behind. Audio arrives in
                // bursts well ahead of realtime, so the ordinary case is a
                // seam: the previous burst finished playing microseconds
                // before the next was scheduled, with plenty still queued.
                //
                // Treating that seam as starvation was the stutter. It re-armed
                // the full start cushion mid-sentence — inserting 240ms or more
                // of silence to "recover" from being 1ms late — and ratcheted
                // the cushion up each time, so every later seam inserted more
                // silence than the last. Traces showed six such events in one
                // call, every one with 10+ chunks still waiting in the queue.
                const shortfall = nextPlaybackTime ? (now - nextPlaybackTime) : 0;
                const starved   = shortfall > UNDERRUN_MIN_SECONDS;

                if (starved) {
                    playbackReplyUnderran = true;
                    playbackStartBuffer = Math.min(playbackStartBuffer + START_BUFFER_STEP, START_BUFFER_MAX);
                    window.SMVAAudioDebug.playbackUnderruns = (window.SMVAAudioDebug.playbackUnderruns || 0) + 1;
                    window.SMVAAudioDebug.playbackStartBufferMs = Math.round(playbackStartBuffer * 1000);
                    if (traceReply) traceReply.underruns += 1;
                    traceAdd('underrun', {
                        reply: traceReply ? traceReply.index : null,
                        shortfallMs: Math.round(shortfall * 1000),
                        queueDepth: audioQueue.length,
                        newBufferMs: Math.round(playbackStartBuffer * 1000),
                    });
                } else if (nextPlaybackTime) {
                    // Recorded so a trace still shows these happening, but
                    // nothing is adjusted — there is nothing wrong.
                    if (traceReply) traceReply.seams = (traceReply.seams || 0) + 1;
                    traceAdd('seam', {
                        reply: traceReply ? traceReply.index : null,
                        shortfallMs: Math.round(shortfall * 1000),
                        queueDepth: audioQueue.length,
                    });
                }

                // Resuming mid-reply needs only enough lead time to schedule
                // safely. The full cushion belongs at the start of a reply,
                // where nextPlaybackTime is zero.
                nextPlaybackTime = now + ((nextPlaybackTime && !starved)
                    ? RESUME_OFFSET_SECONDS
                    : Math.max(START_BUFFER_SECONDS, playbackStartBuffer));
            } else if ((nextPlaybackTime - now) > HARD_RESET_DELAY_SECONDS) {
                nextPlaybackTime = now + START_BUFFER_SECONDS;
                window.SMVAAudioDebug.playbackHardResets = (window.SMVAAudioDebug.playbackHardResets || 0) + 1;
            }

            // Keep scheduling until we have enough lookahead. Combine queued chunks by sample rate
            // so the browser plays fewer, longer buffers instead of many tiny BufferSource nodes.
            while (audioQueue.length && generationAtStart === playbackGeneration) {
                const currentNow = playbackAudioContext.currentTime;
                if ((nextPlaybackTime - currentNow) > MAX_SCHEDULE_AHEAD_SECONDS) break;

                const first = decodeItem(audioQueue.shift());
                if (!first) continue;

                const sampleRate = first.sampleRate || OUTPUT_RATE_DEFAULT;
                const maxCombinedSamples = Math.max(first.pcm16.length, Math.floor(sampleRate * (MAX_COMBINED_MS / 1000)));
                const parts = [first.pcm16];
                let totalSamples = first.pcm16.length;
                let totalBytes = first.bytesLength;

                while (audioQueue.length && totalSamples < maxCombinedSamples) {
                    const peek = audioQueue[0];
                    const mimeType = (peek && typeof peek === 'object' && peek.mimeType) ? peek.mimeType : 'audio/pcm;rate=24000';
                    const rateMatch = /rate=(\d+)/i.exec(String(mimeType || ''));
                    const peekRate = rateMatch ? parseInt(rateMatch[1], 10) : OUTPUT_RATE_DEFAULT;
                    if (peekRate !== sampleRate) break;
                    const decoded = decodeItem(audioQueue.shift());
                    if (!decoded) continue;
                    parts.push(decoded.pcm16);
                    totalSamples += decoded.pcm16.length;
                    totalBytes += decoded.bytesLength;
                }

                const merged = new Int16Array(totalSamples);
                let offset = 0;
                for (let i = 0; i < parts.length; i++) {
                    merged.set(parts[i], offset);
                    offset += parts[i].length;
                }

                const audioBuffer = playbackAudioContext.createBuffer(1, merged.length, sampleRate);
                const channelData = audioBuffer.getChannelData(0);
                for (let i = 0; i < merged.length; i++) {
                    channelData[i] = Math.max(-1, Math.min(1, merged[i] / 32768));
                }

                const source = playbackAudioContext.createBufferSource();
                source.buffer = audioBuffer;

                // A tiny fade keeps the start and end of speech from clicking. Two
                // pieces that follow each other without a gap must join at full
                // volume: an engine that sends sound live, 40ms at a time, was
                // faded 25 times a second, heard as a trembling voice.
                const gain = playbackAudioContext.createGain();
                const startAt = Math.max(playbackAudioContext.currentTime + 0.03, nextPlaybackTime);
                const duration = audioBuffer.duration;
                const fade = Math.min(MIN_FADE_SECONDS, duration / 4);
                const joined = !!lastPiece && Math.abs(startAt - lastPiece.end) < 0.001;
                try {
                    if (joined) {
                        lastPiece.gain.gain.cancelScheduledValues(lastPiece.end - lastPiece.fade);
                        lastPiece.gain.gain.setValueAtTime(1, lastPiece.end - lastPiece.fade);
                        gain.gain.setValueAtTime(1, startAt);
                    } else {
                        gain.gain.setValueAtTime(0.0001, startAt);
                        gain.gain.linearRampToValueAtTime(1, startAt + fade);
                    }
                    gain.gain.setValueAtTime(1, Math.max(startAt + fade, startAt + duration - fade));
                    gain.gain.linearRampToValueAtTime(0.0001, startAt + duration);
                } catch (e) {
                    gain.gain.value = 1;
                }

                source.connect(gain);
                gain.connect(playbackAudioContext.destination);
                orbTap(gain, playbackAudioContext);

                nextPlaybackTime = startAt + duration;
                lastPiece = { gain: gain, end: nextPlaybackTime, fade: fade };
                currentPlaybackSource = source;
                playbackSources.push(source);

                window.SMVAAudioDebug.outputSampleRate = sampleRate;
                window.SMVAAudioDebug.lastOutputSamples = merged.length;
                window.SMVAAudioDebug.lastOutputBytes = totalBytes;
                window.SMVAAudioDebug.lastOutputDurationMs = Math.round(duration * 1000);
                window.SMVAAudioDebug.playbackQueueDepth = audioQueue.length;
                window.SMVAAudioDebug.playbackScheduledSources = playbackSources.length;
                window.SMVAAudioDebug.nextPlaybackDelayMs = Math.round(Math.max(0, startAt - playbackAudioContext.currentTime) * 1000);
                window.SMVAAudioDebug.playbackLookaheadMs = Math.round(Math.max(0, nextPlaybackTime - playbackAudioContext.currentTime) * 1000);
                window.SMVAAudioDebug.playbackCombinedChunks = parts.length;
                window.SMVAAudioDebug.playbackDroppedChunks = window.SMVAAudioDebug.playbackDroppedChunks || 0;

                // Lookahead is how much scheduled audio is still ahead of the
                // playhead. Its low-water mark over a reply says how close that
                // reply came to running dry, including the times it did not.
                if (traceReply) {
                    const lookaheadMs = Math.round(Math.max(0, nextPlaybackTime - playbackAudioContext.currentTime) * 1000);
                    traceReply.schedCount += 1;
                    if (traceReply.minLookaheadMs === null || lookaheadMs < traceReply.minLookaheadMs) {
                        traceReply.minLookaheadMs = lookaheadMs;
                    }
                }

                source.onended = () => {
                    playbackSources = playbackSources.filter(s => s !== source);
                    try { source.disconnect(); } catch (e) {}
                    try { gain.disconnect(); } catch (e) {}
                    if (currentPlaybackSource === source) currentPlaybackSource = null;
                    if (generationAtStart !== playbackGeneration) return;
                    if (audioQueue.length) playNextAudio();
                    else if (!playbackSources.length) markPlaybackIdle();
                };

                source.start(startAt);
            }

            if (audioQueue.length && generationAtStart === playbackGeneration) {
                setTimeout(function(){ playNextAudio(); }, 80);
            } else if (generationAtStart === playbackGeneration) {
                // The tail of a sentence is not followed by another arrival.
                if (playbackRefillTimer) clearTimeout(playbackRefillTimer);
                playbackRefillTimer = setTimeout(keepPlaybackFed, Math.max(20, (nextPlaybackTime - playbackAudioContext.currentTime) * 1000 - 180));
            }
        } catch (err) {
            console.error('[SMVA] Audio playback error:', err);
            window.SMVAAudioDebug.playbackError = err && err.message ? err.message : String(err);
            if (audioQueue.length) setTimeout(function(){ playNextAudio(); }, 80);
            else if (!playbackSources.length) markPlaybackIdle();
        }
    }

    function stopPlayback() {
        // An interrupted reply still has statistics worth keeping — close it
        // here so its numbers are not merged into the next one. No-op once the
        // call itself has already ended.
        traceReplyEnd();
        playbackGeneration++;
        audioQueue = [];
        isPlayingAudio = false;
        nextPlaybackTime = 0;

        // Re-prime for the next reply. playbackStartBuffer deliberately keeps
        // whatever it learned about this connection's jitter.
        playbackPrimed = false;
        playbackPrimeStartedAt = 0;
        playbackReplyUnderran = false;
        playbackStartedAt = 0;
        bargeInFrames = 0;
        if (playbackRefillTimer) { clearTimeout(playbackRefillTimer); playbackRefillTimer = null; }
        if (playbackPrimeTimer) { clearTimeout(playbackPrimeTimer); playbackPrimeTimer = null; }

        playbackSources.forEach(function(source) {
            try { source.onended = null; } catch (e) {}
            try { source.stop(0); } catch (e) {}
            try { source.disconnect(); } catch (e) {}
        });
        playbackSources = [];

        if (currentPlaybackSource) {
            try { currentPlaybackSource.onended = null; } catch (e) {}
            try { currentPlaybackSource.stop(0); } catch (e) {}
            try { currentPlaybackSource.disconnect(); } catch (e) {}
            currentPlaybackSource = null;
        }

        if (playbackAudioContext) {
            try { playbackAudioContext.close(); } catch (e) {}
            playbackAudioContext = null;
        }
    }

    /**
     * Green through amber to red across the life of the call.
     *
     * `ratio` is the share of the call still remaining, so it runs 1 → 0. Two
     * linear segments meeting at amber rather than one green→red ramp, which
     * would spend the middle of every call an alarming muddy brown.
     */
    function progressColor(ratio) {
        var GREEN = [34, 197, 94], AMBER = [245, 158, 11], RED = [239, 68, 68];
        var from, to, t;
        if (ratio > 0.4) { from = GREEN; to = AMBER; t = (1 - ratio) / 0.6; }
        else             { from = AMBER; to = RED;   t = (0.4 - ratio) / 0.4; }
        t = Math.max(0, Math.min(1, t));
        return 'rgb(' + Math.round(from[0] + (to[0] - from[0]) * t) + ','
                      + Math.round(from[1] + (to[1] - from[1]) * t) + ','
                      + Math.round(from[2] + (to[2] - from[2]) * t) + ')';
    }

    function updateTimer() {
        callSeconds++;
        // Backend-supplied where available. Its own timer fires marginally
        // earlier (it starts at session setup, this starts at socket open), so
        // in practice the backend ends the call and this is the fallback for
        // when that message never arrives.
        const maxSecs = callLimitSecs;
        if (maxSecs > 0 && callSeconds >= maxSecs) { endCall('max_duration'); return; }
        const mins = Math.floor(callSeconds / 60);
        const secs = callSeconds % 60;
        const el = h('smva-timer');
        if (el) {
            var timeStr = String(mins).padStart(2,'0') + ':' + String(secs).padStart(2,'0');
            if (maxSecs > 0) {
                var remaining = maxSecs - callSeconds;
                if (remaining <= 60) { el.style.color = '#ef4444'; timeStr = '⚠ ' + timeStr; } else { el.style.color = ''; }
            }
            el.textContent = timeStr;
        }
        const wrap = h('smva-progress'), fill = h('smva-progress-fill');
        if (maxSecs > 0) {
            var ratio = Math.max(0, 1 - callSeconds / maxSecs);
            if (wrap) wrap.classList.add('show');
            if (fill) {
                fill.style.width = (ratio * 100).toFixed(2) + '%';
                fill.style.backgroundColor = progressColor(ratio);
            }
        } else if (wrap) {
            // No limit configured — an empty track would imply one.
            wrap.classList.remove('show');
        }
    }

    /**
     * Tap routing for a check_availability chip. renderOptions() is a global
     * function (declared outside this closure, alongside renderDisplayText) so
     * it has no access to ws/chatWs/chatHistory — it calls this bridge instead.
     *
     * Deliberately NOT sendChatMessage(): that function sends {type:'chat'} on
     * `ws` whenever a voice call is live (line below), which the backend's
     * router treats as a brand-new REST conversation on the SAME socket,
     * completely disconnected from the live realtime turn the visitor is
     * actually having. A tap during a voice call must instead become
     * `text_input`, injected into that same live turn via session.provider.sendText().
     * Only when there is no live call is it safe to fall through to the
     * ordinary chat path.
     */
    /**
     * Add a non-text card (options, display_text) to the transcript.
     *
     * The bridge that lets the two globals outside this closure put something
     * in chatMessages, which is the only array updateChatUI rebuilds from and
     * therefore the only place a card survives the next message.
     *
     * Dedupe lives here rather than on a DOM attribute, as it used to: the
     * nodes are transient now, so "have I already shown this?" cannot be
     * answered by looking at the panel. Providers do re-deliver a tool result
     * on a reconnect, and two identical slot pickers stacked in the transcript
     * is the visible symptom.
     */
    window.__smvaPushCard = function (kind, payload) {
        const sig = kind === 'options'
            ? (payload.title || '') + '|' + payload.options.map(function (o) { return o.label; }).join('|')
            : String(payload.text);
        if (chatMessages.some(function (m) { return m.kind === kind && m.sig === sig && !m.consumed; })) return;
        chatMessages.push({ kind: kind, payload: payload, sig: sig, picked: null });
        updateChatUI();
    };

    /**
     * Retire every slot picker still on screen.
     *
     * The tap handler marks its own card consumed, which covers a visitor who
     * clicks a chip. It does not cover the ordinary case for a voice
     * assistant: the visitor SAYS "nine thirty please", the model books it,
     * and the panel never hears about it — so the offered times stayed live
     * and re-tappable for the rest of the conversation, after the appointment
     * had already been made.
     *
     * The backend sends `options_resolved` once book_appointment succeeds.
     */
    window.__smvaRetireOptions = function (chosen) {
        let changed = false;
        chatMessages.slice().reverse().forEach(function (m) {
            if (m.kind !== 'options') return;
            // A time chosen aloud stays, alone, as proof it was heard. A tapped
            // one is already there as the visitor's own message.
            const opt = chosen && !m.picked && m.payload.options.filter(function (o) { return o.value === chosen; })[0];
            if (opt) { m.picked = opt.label; m.spoken = true; chosen = null; changed = true; }
            if (!m.consumed) { m.consumed = true; changed = true; }
        });
        if (changed) updateChatUI();
    };

    /**
     * The agent asked for a few values (name, email...) in a text chat. Shown
     * as a small form above the message box; submitting sends one ordinary
     * chat message ("Your name: ..., Your email: ...") so the backend needs
     * nothing new. Typing in the normal box instead still works — the form
     * just goes away when a reply comes back.
     */
    function showChatForm(data) {
        const tab = h('smva-chat-tab');
        const footer = tab && tab.querySelector('.smva-chat-ft');
        if (!tab || !footer) return;
        const old = h('smva-chat-form');
        if (old) old.remove();

        const fields = Array.isArray(data.fields) && data.fields.length
            ? data.fields
            : [{ field: data.field || 'value', label: data.label || t('type_response'), placeholder: data.placeholder || '' }];

        const form = document.createElement('form');
        form.id = 'smva-chat-form';
        form.setAttribute('novalidate', '');
        const inputs = fields.slice(0, 4).map(function (f, i) {
            const wrap = document.createElement('label');
            wrap.className = 'smva-cf-row';
            const lbl = document.createElement('span');
            lbl.className = 'smva-cf-label';
            lbl.textContent = f.label || f.field || '';
            const inp = document.createElement('input');
            inp.className = 'smva-cf-input';
            inp.type = /email/i.test(f.field || '') ? 'email' : (/phone|tel/i.test(f.field || '') ? 'tel' : 'text');
            inp.autocomplete = /email/i.test(f.field || '') ? 'email' : (/name/i.test(f.field || '') ? 'name' : 'off');
            inp.placeholder = f.placeholder || '';
            inp.value = f.value || '';
            inp.dataset.field = f.field || ('field_' + i);
            inp.dataset.label = f.label || f.field || '';
            wrap.appendChild(lbl);
            wrap.appendChild(inp);
            form.appendChild(wrap);
            return inp;
        });
        const actions = document.createElement('div');
        actions.className = 'smva-cf-actions';
        const send = document.createElement('button');
        send.type = 'submit';
        send.className = 'smva-cf-send';
        send.textContent = t('send') || 'Send';
        actions.appendChild(send);
        form.appendChild(actions);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const empty = inputs.filter(function (i) { return !i.value.trim(); })[0];
            if (empty) { empty.focus(); return; }
            const text = inputs.map(function (i) { return i.dataset.label + ': ' + i.value.trim(); }).join(', ');
            inputs.forEach(function (i) { saveLeadFragment(i.dataset.field, i.dataset.label, i.value.trim(), 'Chat form'); });
            form.remove();
            addChatMessage('user', text);
            chatHistory.push({ role: 'user', content: text });
            isTyping = !hoState();
            updateChatUI();
            if (!chatWs || chatWs.readyState !== WebSocket.OPEN) { connectChatSession(text); }
            else { chatWs.send(chatFrame(text)); }
        });

        tab.insertBefore(form, footer);
        setTimeout(function () { if (inputs[0]) inputs[0].focus(); }, 50);
    }

    window.__smvaOptionTap = function (label) {
        addChatMessage('user', label);
        chatHistory.push({ role: 'user', content: label });
        isTyping = true;
        updateChatUI();
        if (ws && ws.readyState === WebSocket.OPEN) {
            ws.send(JSON.stringify({ type: 'text_input', text: label }));
            return;
        }
        if (!chatWs || chatWs.readyState !== WebSocket.OPEN) { connectChatSession(label); }
        else { chatWs.send(chatFrame(label)); }
    };

    /**
     * Local, client-side fallback for "take me to that page" intents: matches
     * the visitor's own text against the site owner's configured keyword list
     * (CONFIG.navLinks) and offers a clickable link card. This runs entirely
     * in the browser — no round trip to the AI backend — so it works even
     * though the backend has no notion of the site's own pages yet.
     */
    function smvaMatchNavLink(text) {
        if (!Array.isArray(CONFIG.navLinks) || !CONFIG.navLinks.length) return null;
        const said = smvaNavWords(text);
        let best = null;
        let length = 0;
        // The longest keyword wins, not the first page on the list: "kitchen
        // renovation price" names Pricing less exactly than the kitchen page.
        for (const link of CONFIG.navLinks) {
            for (const kw of (Array.isArray(link.keywords) ? link.keywords : [])) {
                const word = smvaNavWords(kw);
                if (word.length > length && smvaHasWord(said, word)) { best = link; length = word.length; }
            }
        }
        return best;
    }

    // One spelling for both sides: Arabic and Persian forms of yeh and kaf, and
    // the half-space, are typed interchangeably.
    function smvaNavWords(text) {
        return String(text || '').toLowerCase()
            .replace(/\u064a/g, '\u06cc').replace(/\u0643/g, '\u06a9')
            .replace(/[\u200c\s]+/g, ' ').trim();
    }

    // A keyword counts from the start of a word, so "art" is not found in
    // "start". Endings are allowed ("price" in "prices", Persian suffixes),
    // except after a very short one, which would match too much.
    function smvaHasWord(said, word) {
        if (!word) return false;
        for (let i = said.indexOf(word); i !== -1; i = said.indexOf(word, i + 1)) {
            if (i > 0 && /[\p{L}\p{N}]/u.test(said[i - 1])) continue;
            const rest = said.slice(i + word.length);
            if (word.length > 3 || !/^[\p{L}\p{N}]/u.test(rest) || /^s(?![\p{L}\p{N}])/u.test(rest)) return true;
        }
        return false;
    }

    const SMVA_SESSION_KEY = 'smva_chat_session';
    const SMVA_CONVO_KEY = 'smva_convo_id';

    /*
     * A matched page is never opened by itself: someone who asked a question
     * is asked first, in the conversation, whether to go there. There used to
     * be an on/off button in the header for this, which a first-time visitor
     * could not have known the meaning of.
     */
    function smvaAskHtml(link) {
        const rtl = isRTLText(link.label) || !!link.rtl;
        const say = function (key) { return rtl && !isRTLText(t(key)) ? TRANSLATIONS.fa[key] : t(key); };
        const at = ' data-smva-nav="' + esc(link.url) + '"';
        return '<div dir="' + (isRTLText(say('nav_ask')) ? 'rtl' : 'ltr') + '"><span>' + esc(say('nav_ask').replace('%s', function () { return link.label; })) + '</span>'
            + '<div class="smva-ask-row"><button type="button" class="smva-ask-yes"' + at + '>' + esc(say('nav_yes')) + '</button>'
            + '<button type="button" class="smva-ask-no"' + at + '>' + esc(say('nav_no')) + '</button></div></div>';
    }

    /** The question, under the reply. */
    function smvaOfferNavLink(link) {
        smvaDropNavLink(link.url);
        chatMessages.push({ kind: 'nav', url: link.url, label: link.label, rtl: !!link.rtl });
        updateChatUI();
        smvaSaveSession(false);
    }

    function smvaDropNavLink(url) {
        chatMessages = chatMessages.filter(function (m) { return !(m.kind === 'nav' && m.url === url); });
    }

    /** Answered, so the question leaves both the chat and the call screen. */
    function smvaAnswerNav(url, yes) {
        if (yes && voiceState !== 'idle') { smvaPressCallNav(url); return; }
        smvaDropNavLink(url);
        if (callNav && callNav.url === url) smvaClearCallNav();
        updateChatUI();
        smvaSaveSession(false);
        if (yes) smvaNavigateTo(url);
    }

    let pendingNav = null;
    let pendingNavTimer = null;
    // One navigation per page load. The keyword match and the 8s fallback can
    // both fire for the same message, and the second would cancel the first
    // mid-flight.
    let navDone = false;

    /*
     * Is the box for typing an email or a number on screen? A page is only
     * ever asked about, never opened by itself, so the question can sit under
     * any reply except while the visitor is filling that box in. Guessing from
     * the reply's wording hid it whenever the agent offered to e-mail a price
     * list, which is most pricing questions.
     */
    function smvaCollectingDetails() {
        const panel = h('smva-text-panel');
        return !!(panel && panel.classList.contains('show'));
    }

    /**
     * Hold a matched destination until the agent has had its say. Navigating
     * the moment a keyword matched tore the socket down mid-answer, so the
     * visitor landed on the right page having been ignored. The page change is
     * the second half of the reply, not a replacement for it.
     *
     * Matching happens here, in the browser, and the agent is never told these
     * pages exist. An earlier version gave it a tool to open them; it competed
     * with send_info_email for the same questions, and a visitor asking about
     * prices stopped being asked for an email and stopped becoming a lead.
     */
    function smvaArmNavLink(link, askedWith) {
        if (!link) return;
        if (smvaCollectingDetails()) return;
        // Talking to a person from the team: the words are for them, not a
        // request to be taken somewhere. On studiometa.io a visitor asking the
        // team member what a plan would "cost" was carried off to Pricing
        // eight seconds later, mid-conversation.
        if (hoState()) return;
        if (smvaOnPage(link)) return;
        // Which language to announce the jump in follows the sentence the
        // visitor actually typed, not CONFIG.lang: that constant is the site's
        // configured language (English here), so a Persian visitor was told
        // "Opening Pricing…" in English. Same reasoning as isRTLText's own
        // comment — the configured language says nothing about the visitor.
        pendingNav = { link: link, rtl: isRTLText(askedWith) };
        // The agent may stay silent (or the socket may drop); the visitor still
        // asked to be taken somewhere, so go anyway rather than stranding them.
        clearTimeout(pendingNavTimer);
        pendingNavTimer = setTimeout(smvaRunPendingNav, 8000);
    }

    function smvaRunPendingNav() {
        if (!pendingNav || navDone) return;
        // Re-checked here: the box can open with the reply.
        if (smvaCollectingDetails()) { pendingNav = null; clearTimeout(pendingNavTimer); return; }
        const link = pendingNav.link;
        const rtl = pendingNav.rtl;
        pendingNav = null;
        clearTimeout(pendingNavTimer);
        smvaOfferNavLink({ label: link.label, url: link.url, rtl: rtl });
    }

    /*
     * The same list, in a call. Loading another page would hang up on the
     * visitor, so a yes shows it behind the widget and the call goes on. Not
     * answered, the question is still in the chat when the call ends.
     */
    let heardText = '';
    let callNav = null;

    function smvaHeard(text) {
        // Speech arrives in pieces that can break mid-word, so they are joined
        // exactly as they came and only the recent end is searched.
        heardText = (heardText + String(text || '')).slice(-200);
        const link = smvaMatchNavLink(heardText);
        if (!link) return;
        heardText = '';
        if (smvaOnPage(link)) return;
        callNav = { label: link.label, url: link.url };
        smvaReportLink(link);
        smvaOfferNavLink(callNav);
        const box = h('smva-call-nav');
        if (!box) return;
        box.innerHTML = smvaAskHtml(callNav);
        box.hidden = false;
        box.onclick = smvaNavClick;
    }

    // Tells the server which page was offered, for the call's transcript.
    // Only a server that said it takes this: an older one answers with an error.
    let callTakesLinks = false;
    function smvaReportLink(link) {
        if (!callTakesLinks || !ws || ws.readyState !== WebSocket.OPEN) return;
        try {
            ws.send(JSON.stringify({ type: 'link_shown', label: link.label, url: new URL(link.url, window.location.href).href }));
        } catch (e) {}
    }

    function smvaClearCallNav() {
        callNav = null;
        const box = h('smva-call-nav');
        if (box) { box.hidden = true; box.innerHTML = ''; }
    }

    /** True if the click was an answer to the question. */
    function smvaNavClick(e) {
        const b = e.target.closest('.smva-ask-yes,.smva-ask-no');
        if (!b) return false;
        smvaAnswerNav(b.getAttribute('data-smva-nav'), b.classList.contains('smva-ask-yes'));
        return true;
    }

    function smvaPressCallNav(url) {
        const said = chatMessages.filter(function (m) { return m.kind === 'nav' && m.url === url; })[0];
        const link = callNav && callNav.url === url ? callNav : { label: said ? said.label : url, url: url };
        const buttons = document.querySelectorAll('#smva .smva-ask button');
        buttons.forEach(function (b) { b.disabled = true; });
        smvaShowPage(url, function (shown) {
            smvaDropNavLink(url);
            updateChatUI();
            smvaSaveSession(false);
            if (callNav && callNav.url !== url) return;
            const box = h('smva-call-nav');
            // Cannot be shown in a frame: it waits for the end of the call.
            if (shown || !box) { smvaClearCallNav(); return; }
            link.pressed = true;
            callNav = link;
            box.textContent = t('nav_after_call').replace('%s', function () { return link.label; });
            box.hidden = false;
            setSt(box.textContent);
        });
    }

    /*
     * Show a page of this site without leaving this one, because leaving hangs
     * up. The page fills the window in a frame under the widget, and the
     * address and title follow it, so to the visitor the page has simply
     * changed. A new tab was tried first: its idle widget looked like the call
     * had ended. The frame stays after the call, since reloading could throw
     * away a form the visitor has begun to fill in.
     */
    function smvaShowPage(url, done) {
        let target;
        try { target = new URL(url, window.location.href); } catch (e) { return done(false); }
        if (target.origin !== window.location.origin) return done(false);
        const old = h('smva-page');
        const frame = document.createElement('iframe');
        let settled = false;
        const settle = function (shown) {
            if (settled) return;
            settled = true;
            clearTimeout(timer);
            if (!shown) { frame.remove(); return done(false); }
            if (old) old.remove();
            frame.style.visibility = 'visible';
            document.documentElement.style.overflow = 'hidden';
            // On a small screen the panel covers the page that was asked for.
            // Closed, it leaves the "on call" bar with its End button.
            if (window.innerWidth <= 480) { const panel = h('smva-panel'); if (panel) panel.classList.add('hide'); }
            done(true);
        };
        const readable = function () {
            // Throws, or stays blank, when the site forbids framing.
            try {
                const d = frame.contentDocument;
                return !!d && !!d.body && d.body.childElementCount > 0 && frame.contentWindow.location.protocol !== 'about:';
            } catch (e) { return false; }
        };
        // Runs again for every page the visitor then follows inside the frame.
        frame.addEventListener('load', function () {
            if (!readable()) { settle(false); return; }
            settle(true);
            const d = frame.contentDocument;
            try { history.replaceState(history.state, '', frame.contentWindow.location.href); } catch (e) {}
            document.title = d.title || document.title;
            d.addEventListener('click', function (e) {
                const a = e.target.closest && e.target.closest('a[href]');
                if (!a || !/^https?:$/.test(a.protocol)) return;
                // Another site rarely allows itself in a frame, and "_top"
                // would replace the page the call runs in.
                if (a.origin !== window.location.origin) { a.target = '_blank'; a.rel = 'noopener'; }
                else if (a.target === '_top' || a.target === '_parent') a.target = '_self';
            }, true);
        });
        // Named before it loads, so the widget inside it knows to stay out.
        frame.id = 'smva-page';
        frame.title = document.title;
        frame.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;border:0;background:#fff;z-index:999998;visibility:hidden';
        const timer = setTimeout(function () { settle(readable()); }, 10000);
        frame.src = target.href;
        document.body.appendChild(frame);
    }

    function smvaOpenCallNav() {
        const link = callNav;
        heardText = '';
        smvaClearCallNav();
        if (link && link.pressed) smvaNavigateTo(link.url);
    }

    /** Already there. Reloading the page a visitor is reading is pure loss. */
    function smvaOnPage(link) {
        try {
            const target = new URL(link.url, window.location.href);
            // With plain permalinks every page has the same path, /?page_id=N.
            const id = url => url.searchParams.get('page_id') || url.searchParams.get('p') || '';
            return target.pathname.replace(/\/+$/, '') === window.location.pathname.replace(/\/+$/, '')
                && id(target) === id(new URL(window.location.href));
        } catch (e) { return false; }
    }

    /**
     * Navigate the page itself, carrying the widget's visible state across the
     * load. The visitor asked the assistant to take them somewhere, so the page
     * behind the widget has to actually change — but a plain navigation would
     * re-init the widget on the other side: panel shut, transcript gone,
     * greeting replayed. Parking the transcript in sessionStorage and picking
     * it up in smvaRestoreAfterNav() keeps the conversation running across what
     * is technically a fresh page load.
     */
    function smvaNavigateTo(url) {
        if (navDone) return;
        // Only ever same-origin. The list travels through the agent and back,
        // so this is the last point that can refuse to hand a visitor to
        // another domain, and it is the one point that knows the real origin.
        let target;
        try {
            target = new URL(url, window.location.href);
        } catch (e) { return; }
        if (target.origin !== window.location.origin) return;
        navDone = true;
        url = target.href;
        smvaSaveSession(true);
        // Let the "Opening …" line paint before the page goes away.
        setTimeout(function () { window.location.href = url; }, 250);
    }

    /**
     * Park the conversation for the next page.
     *
     * Written on every exchange rather than only when the widget navigates:
     * a visitor who clicks the site's own menu mid-conversation is moving
     * between pages just the same, and used to come back to an empty widget.
     * sessionStorage, so it lasts as long as the tab and no longer.
     *
     * Only the transcript lives here. What the AGENT remembers is held by the
     * backend against conversationId, because history the page can edit is
     * history the page can put words in the agent's mouth.
     */
    function smvaSaveSession(navigating) {
        try {
            if (!chatMessages.length) return;
            sessionStorage.setItem(SMVA_SESSION_KEY, JSON.stringify({
                messages: chatMessages,
                tab: activeTab,
                // Reopened on the next page only if it was open on this one.
                // Navigating is itself the widget acting, so it stays open;
                // a visitor who deliberately shut it is left alone.
                wasOpen: navigating || smvaPanelIsOpen(),
            }));
            // The "shall I call you?" bubble popping up over a restored
            // transcript would read as the widget having forgotten the visitor.
            // Only once there is a conversation, though: the greeting the widget
            // puts there itself is saved too, and counting it silenced the offer
            // on every page after the first.
            if (navigating || chatMessages.some(function (m) { return m.role === 'user'; })) {
                sessionStorage.setItem('smva_teased', '1');
            }
        } catch (e) {}
    }

    function smvaConversationId() {
        try { return sessionStorage.getItem(SMVA_CONVO_KEY) || null; } catch (e) { return null; }
    }

    function smvaPanelIsOpen() {
        const panel = h('smva-panel');
        return !!panel && !panel.classList.contains('hide');
    }

    /** Re-hydrate the conversation parked by the previous page. */
    function smvaRestoreSession() {
        let saved = null;
        try {
            const raw = sessionStorage.getItem(SMVA_SESSION_KEY);
            if (raw) saved = JSON.parse(raw);
        } catch (e) {}
        if (!saved || !Array.isArray(saved.messages) || !saved.messages.length) return false;
        chatMessages = saved.messages;
        // chatHistory deliberately stays empty: it is only ever used to build
        // what gets POSTed to WordPress for the owner's records, and those
        // lines were already saved by the page that collected them. Restoring
        // it here would post the whole conversation again on every page.
        const panel = h('smva-panel');
        if (!panel) return false;
        updateChatUI();
        if (!saved.wasOpen) return true;
        // Revealed first: switchTab measures the panel, and measuring one that
        // is still display:none is what wrote a literal 0px height here.
        panel.classList.remove('hide');
        if (saved.tab && caps.voice && caps.chat) switchTab(saved.tab);
        setPanelHeight(panel);
        // The chips are an opener, and sendChatMessage already retires them the
        // moment a visitor types. A restored transcript is mid-conversation, so
        // they have had their turn — but the new page rebuilds the widget from
        // scratch, which brought them back under a conversation already in
        // progress, eating the space the transcript needs.
        hideSuggestions();
        // updateChatUI scrolls to the bottom, but it ran while the panel was
        // still animating open from nothing, so scrollHeight was not yet the
        // real one and the transcript stayed at the top — showing the visitor
        // the start of a conversation they were in the middle of. Repeated
        // once the height transition has settled.
        setTimeout(function () {
            const msgs = h('smva-msgs');
            if (msgs) msgs.scrollTop = msgs.scrollHeight;
        }, 400);
        return true;
    }

    function sendChatMessage() {
        if (!caps.chat) return;
        const input = h('smva-input');
        const text = input.value.trim();
        if (!text) return;
        if (suggestionsShown) hideSuggestions();
        const openForm = h('smva-chat-form');
        if (openForm) openForm.remove();
        addChatMessage('user', text);
        chatHistory.push({ role: 'user', content: text });
        input.value = '';
        // With the team on it the AI does not answer, so there is no reply
        // coming to clear the dots; a person's answer arrives on its own.
        isTyping = !hoState();
        updateChatUI();
        smvaArmNavLink(smvaMatchNavLink(text), text);
        if (ws && ws.readyState === WebSocket.OPEN) { ws.send(JSON.stringify({ type: 'chat', text })); return; }
        // The send click is the gesture a browser wants before it plays sound,
        // and whatever was still being read belongs to a reply already answered.
        if (speakOn) { stopSpeaking(); spkContext(); }
        if (!chatWs || chatWs.readyState !== WebSocket.OPEN) { connectChatSession(text); } else { chatWs.send(chatFrame(text)); }
    }

    /* ── Spoken replies in chat ──────────────────────────────────────────
       With the speaker on, each chat message asks the backend to follow its
       reply with the same words read aloud in the site's own voice. The text
       never waits for the audio: it arrives first, the audio after it in
       pieces, so the first sentence plays while the rest is still being made.
       Off unless the visitor turns it on, and remembered across pages. */
    var SPEAK_KEY = 'smva_speak';
    var speakOn = false;
    try {
        var spkStored = localStorage.getItem(SPEAK_KEY);
        speakOn = spkStored === null ? CONFIG.chatSpeechDefault : spkStored === '1';
    } catch (e) { speakOn = CONFIG.chatSpeechDefault; }
    var spkCtx = null, spkSeq = -1, spkQueue = [], spkNode = null, spkBusy = false;

    function speechOffered() { return !!(caps.chat && caps.voice && CONFIG.chatSpeech); }

    /** One chat message for the backend, asking for speech only while the speaker is on. */
    function chatFrame(text) {
        var f = { type: 'chat', text: text };
        // Every path here starts from a click or a key, the moment a browser
        // allows audio to be unlocked; on by default, nothing else would.
        if (speakOn && speechOffered()) { f.speak = true; spkContext(); }
        return JSON.stringify(f);
    }

    function spkContext() {
        if (!spkCtx) {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return null;
            spkCtx = new AC();
        }
        if (spkCtx.state === 'suspended') spkCtx.resume().catch(function () {});
        return spkCtx;
    }

    function markSpeaking(on) { var b = h('smva-spk'); if (b) b.classList.toggle('smva-spk-live', !!on); }

    function stopSpeaking() {
        spkQueue = [];
        spkBusy = false;
        if (spkNode) { try { spkNode.onended = null; spkNode.stop(); } catch (e) {} spkNode = null; }
        markSpeaking(false);
    }

    function setSpeak(on, quiet) {
        speakOn = !!on && speechOffered();
        if (!quiet) { try { localStorage.setItem(SPEAK_KEY, speakOn ? '1' : '0'); } catch (e) {} }
        var b = h('smva-spk');
        if (b) {
            var label = t(speakOn ? 'speak_off' : 'speak_on');
            b.setAttribute('aria-pressed', speakOn ? 'true' : 'false');
            b.setAttribute('aria-label', label);
            b.title = label;
            b.innerHTML = speakOn ? SPK_ON_IC : SPK_OFF_IC;
        }
        // A click is a gesture: the moment to unlock audio on Safari.
        if (speakOn && !quiet) spkContext();
        if (!speakOn) stopSpeaking();
    }

    /** A piece of a reply read aloud. Pieces of an older reply are dropped. */
    function onChatAudio(data) {
        if (!speakOn || typeof data.seq !== 'number' || data.seq < spkSeq) return;
        if (data.seq > spkSeq) { stopSpeaking(); spkSeq = data.seq; }
        if (voiceState && voiceState !== 'idle') return;
        if (!data.audio) return;
        spkQueue.push(data.audio);
        if (!spkBusy) playNextSpoken();
    }

    function playNextSpoken() {
        var b64 = spkQueue.shift();
        var ctx = b64 ? spkContext() : null;
        if (!b64 || !ctx) { spkBusy = false; markSpeaking(false); return; }
        spkBusy = true;
        markSpeaking(true);
        var seqAt = spkSeq;
        var bin = atob(b64), bytes = new Uint8Array(bin.length);
        for (var i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        ctx.decodeAudioData(bytes.buffer, function (audio) {
            if (seqAt !== spkSeq || !spkBusy) return;
            var src = ctx.createBufferSource();
            src.buffer = audio;
            src.connect(ctx.destination);
            src.onended = function () { if (spkNode === src) { spkNode = null; playNextSpoken(); } };
            spkNode = src;
            src.start();
        }, function () { if (seqAt === spkSeq) playNextSpoken(); });
    }

    async function connectChatSession(firstMessage) {
        try {
            if (chatWs) { chatWs.close(); chatWs = null; }
            const chatTok = await getWsToken();
            if (!chatTok) { return; }
            chatWs = new WebSocket(CONFIG.wsUrl + '?token=' + encodeURIComponent(chatTok));
            let pendingMessage = firstMessage;
            chatWs.onopen = () => { chatWs.send(JSON.stringify({ type: 'start', licenseKey: chatTok, sessionType: 'chat', isChatOnly: true, conversationId: smvaConversationId(), features: ['text_input'] })); };
            chatWs.onmessage = (e) => {
                try {
                    const data = JSON.parse(e.data);
                    if (data.type === 'setup_complete') hoReconnects = 0;
                    if (data.type === 'setup_complete' && data.conversationId) {
                        // Minted by the backend; the widget only ever carries
                        // it. Offering it again on the next page is what lets
                        // the agent keep the thread.
                        try { sessionStorage.setItem(SMVA_CONVO_KEY, data.conversationId); } catch (e) {}
                    }
                    if (data.type === 'setup_complete' && pendingMessage) { chatWs.send(chatFrame(pendingMessage)); pendingMessage = null; }
                    if (data.type === 'lead_captured' && data.lead) { saveLeadComplete(data.lead, 'Chat lead capture'); }
                    if (data.type === 'chat_response') { isTyping = false; addChatMessage('bot', data.text); chatHistory.push({ role: 'bot', content: data.text }); saveChatHistory(); smvaRunPendingNav();
                    // Chat-only mode never wired display_text or options — a tool
                    // that renders either (booking's slot picker, or any site tool
                    // using display_text) showed nothing at all in chat-only mode.
                    } else if (data.type === 'chat_audio') { onChatAudio(data);
                    } else if (data.type === 'display_text') { renderDisplayText(data);
                    } else if (data.type === 'options') { renderOptions(data);
                    } else if (data.type === 'text_input_request') { showChatForm(data);
                    } else if (data.type === 'options_resolved') {
                        if (typeof window.__smvaRetireOptions === 'function') window.__smvaRetireOptions(data.value);
                    } else if (data.type === 'handoff' || data.type === 'staff_message' || data.type === 'handoff_notice') { smvaHandoffEvent(data);
                    } else if (data.type === 'error' && data.code === 'quota_exceeded') { isTyping = false; addChatMessage('bot', '⚠️ ' + t('chat_unavailable')); setTimeout(refreshQuota, 500);
                    } else if (data.type === 'error') { isTyping = false; var msg = t({ chat_busy: 'chat_busy', message_too_long: 'chat_too_long' }[data.code] || 'chat_error'); addChatMessage('bot', '⚠️ ' + msg); }
                } catch (err) { console.error('[SMVA] Chat parse error:', err); }
            };
            chatWs.onerror = () => { isTyping = false; addChatMessage('bot', '⚠️ ' + t('chat_offline')); };
            chatWs.onclose = () => {
                chatWs = null;
                // Waiting for, or talking to, the team: a dropped socket would
                // leave the visitor deaf to the answer — a person's reply, or
                // "nobody is free, here is your reference". Reconnect, a few
                // times, so the backend can hand over whatever happened.
                if (hoState() && hoReconnects < 5) {
                    hoReconnects++;
                    setTimeout(function () { if (!chatWs && hoState()) connectChatSession(null); }, 2000 * hoReconnects);
                }
            };
        } catch (err) { isTyping = false; addChatMessage('bot', '⚠️ ' + t('chat_offline')); }
    }

    function addChatMessage(role, text) {
        if (chatMessages.length > 0) { const last = chatMessages[chatMessages.length - 1]; if (last.role === role && last.text === text) return; }
        chatMessages.push({ kind: 'text', role, text });
        updateChatUI();
        smvaSaveSession(false);
    }

    // Char codes rather than a \uXXXX regex literal: several editors/tools in
    // this pipeline re-render \u escapes for RTL code points as the literal
    // characters themselves, which then corrupts the source file with raw
    // bidi text sitting inside a regex -- exactly what happened building this
    // function the first time. RegExp() from codes sidesteps that entirely.
    var RTL_RANGES = [[0x0591,0x07FF],[0x200F,0x200F],[0xFB1D,0xFDFF],[0xFE70,0xFEFF]];
    var RTL_RE = new RegExp('[' + RTL_RANGES.map(function(r){
      return String.fromCharCode(r[0]) + '-' + String.fromCharCode(r[1]);
    }).join('') + ']');
    function isRTLText(str) {
      // Arabic-script ranges (covers Persian and Arabic -- the two languages
      // isRTL, above, already recognizes) plus Hebrew, Syriac, and Thaana.
      // Deliberately per-string rather than reusing the module-level isRTL:
      // that constant is fixed at widget load from the site's CONFIGURED
      // language, but the agent detects and replies in whatever language the
      // VISITOR actually used, per message -- a site configured for English
      // still needs a Persian reply rendered right-to-left, and a single
      // conversation can legitimately switch scripts turn to turn.
      return RTL_RE.test(str || '');
    }
    function persianToWestern(str) {
      var persian = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
      var arabic  = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
      for (var i = 0; i < 10; i++) {
        str = str.split(persian[i]).join(i);
        str = str.split(arabic[i]).join(i);
      }
      return str;
    }
    /*
     * Message text → HTML, built so that nothing the message says can become
     * markup of its own.
     *
     * The links are found in the RAW text, in one pass, and each piece is
     * escaped on its own as it is written out. The version this replaced
     * escaped first and then ran three regexes over the HTML it had already
     * built; the bare-domain pass could not reliably tell it was inside an
     * href it had just written, inserted a second <a> there, and so let a
     * crafted URL close the attribute and add an event handler. Messages come
     * from the agent and from staff on Telegram, so that was script on the
     * merchant's own origin. Never regex over generated HTML here again.
     *
     * Emphasis is marked before tokenising, with private-use characters, so a
     * **bold** run may still wrap a link; the markers only ever turn into the
     * fixed tags below.
     */
    var SMVA_EM = { bOpen: '', bClose: '', iOpen: '', iClose: '' };
    var SMVA_LINK_RE = new RegExp(
        // [label](https://…)
        '\\[([^\\]\\n]+)\\]\\((https?:\\/\\/[^\\s)\\uE000-\\uE003]+)\\)'
        // https://…
        + '|(https?:\\/\\/[^\\s<>"\'()\\uE000-\\uE003]+)'
        // bare domain, e.g. aarenocare.ca — not the tail of an email or a longer word
        + '|(?<![A-Za-z0-9@._\\/-])((?:[A-Za-z0-9-]+\\.)+(?:ca|com|net|org|io|co|info|biz)(?![A-Za-z0-9-])(?:\\/[^\\s<>"\'()\\uE000-\\uE003]*)?)',
        'g'
    );
    function smvaSafeHref(raw) {
        try {
            var u = new URL(raw);
            return (u.protocol === 'https:' || u.protocol === 'http:') ? u.href : null;
        } catch (e) { return null; }
    }
    function smvaTextHtml(s) {
        return esc(smvaIsolateNumbers(s))
            .replace(//g, '<strong>').replace(//g, '</strong>')
            .replace(//g, '<em>').replace(//g, '</em>')
            .replace(/\n/g, '<br>');
    }
    function smvaLinkHtml(label, href) {
        var safe = smvaSafeHref(href.replace(/[-]/g, ''));
        if (!safe) return smvaTextHtml(label);
        return '<a href="' + esc(safe) + '" target="_blank" rel="noopener nofollow" style="color:inherit;text-decoration:underline;word-break:break-all;">' + smvaTextHtml(label) + '</a>';
    }
    function formatMsg(text) {
      text = persianToWestern(String(text || '')).replace(/[-]/g, '');
      text = text.replace(/\*\*(.+?)\*\*/g, SMVA_EM.bOpen + '$1' + SMVA_EM.bClose)
                 .replace(/\*(.+?)\*/g, SMVA_EM.iOpen + '$1' + SMVA_EM.iClose);
      var out = '', last = 0, m;
      SMVA_LINK_RE.lastIndex = 0;
      while ((m = SMVA_LINK_RE.exec(text)) !== null) {
          var whole = m[0];
          // Sentence punctuation after a URL belongs to the sentence.
          var trail = '';
          if (!m[1]) {
              var t = whole.match(/[.,;:!?]+$/);
              if (t) { trail = t[0]; whole = whole.slice(0, -trail.length); }
          }
          out += smvaTextHtml(text.slice(last, m.index));
          if (m[1]) out += smvaLinkHtml(m[1], m[2]);
          else if (m[3]) out += smvaLinkHtml(whole, whole);
          else out += smvaLinkHtml(whole, 'https://' + whole);
          out += smvaTextHtml(trail);
          last = m.index + m[0].length;
      }
      out += smvaTextHtml(text.slice(last));
      return out;
    }
    function updateChatUI() {
        const container = h('smva-msgs');
        if (!container) return;
        let html = '';
        // Only the latest notice offers a way back, and only while the team
        // is still on the conversation.
        let lastNotice = -1;
        chatMessages.forEach((msg, idx) => { if (msg.kind === 'notice') lastNotice = idx; });
        chatMessages.forEach((msg, idx) => {
            // Cards -- booking's slot picker, and display_text -- live in this
            // array rather than being appendChild'd straight into the panel.
            // This function rebuilds the panel with innerHTML on every new
            // message, so a card that was not in chatMessages survived only
            // until the agent's next reply: the slot chips appeared and then
            // vanished a second later, as soon as the model said "I've put the
            // rest on screen". Anything rendered here survives every rebuild.
            // A spent slot picker is dropped from the panel rather than left
            // greyed out. The chosen time is already in the transcript as the
            // visitor's own message, so nothing is lost by removing the list,
            // and a booked conversation should not keep a wall of dead times
            // in the middle of it.
            //
            // The entry itself stays in chatMessages: __smvaPushCard dedupes
            // against this array, and a provider re-delivering the same tool
            // result on a reconnect would otherwise put the picker straight
            // back.
            if (msg.kind === 'nav') {
                html += '<div class="smva-ask smva-ask-chat">' + smvaAskHtml(msg) + '</div>';
                return;
            }
            if (msg.kind === 'options') {
                if (!msg.consumed || msg.spoken) html += smvaOptionsCardHtml(msg.payload, idx, msg.picked);
                return;
            }
            if (msg.kind === 'display_text') { html += smvaDisplayTextCardHtml(msg.payload); return; }
            if (msg.kind === 'notice') {
                const back = idx === lastNotice && hoState()
                    ? ' <button type="button" class="smva-ho-cancel">' + esc(hoT('ho_back')) + '</button>' : '';
                html += '<div class="smva-ho-note"' + (isRTLText(msg.text) ? ' dir="rtl"' : '') + '>' + esc(msg.text) + back + '</div>';
                return;
            }
            if (msg.role === 'staff') {
                const sDir = isRTLText(msg.text) ? ' dir="rtl" style="text-align:right"' : '';
                html += '<div class="smva-msg smva-msg-bot smva-msg-staff"' + sDir + '><div class="smva-staff-name">'
                    + esc(msg.name || '') + ' · ' + esc(hoT('ho_team')) + '</div>' + formatMsg(msg.text) + '</div>';
                return;
            }
            const cls = msg.role === 'user' ? 'smva-msg-user' : 'smva-msg-bot';
            // Per-message, not the widget-wide isRTL: the agent replies in
            // whatever language the visitor used, per turn, so a Persian
            // reply needs its own text right-aligned even on a site
            // configured lang="en", and a conversation can switch scripts
            // turn to turn. The bubble stays on its usual side (bot left,
            // user right) -- only the text inside follows its own script,
            // same as ChatGPT/Claude's own web UI handles RTL replies.
            const dirAttr = isRTLText(msg.text) ? ' dir="rtl" style="text-align:right"' : '';
            html += '<div class="smva-msg ' + cls + '"' + dirAttr + '>' + formatMsg(msg.text) + '</div>';
        });
        if (isTyping) html += '<div class="smva-typing"><span></span><span></span><span></span></div>';
        if (hoState() === 'waiting' && hoWait()) {
            html += '<div class="smva-ho-wait" role="timer"><div class="smva-ho-track"><div class="smva-ho-fill"></div></div><div class="smva-ho-left"></div></div>';
        }
        container.innerHTML = html;
        hoTick();
        container.scrollTop = container.scrollHeight;
        bindCards(container);
    }

    /**
     * Card clicks, delegated once onto the panel itself.
     *
     * Per-button listeners cannot work here: innerHTML above destroys every
     * node it replaces, listeners included, so a chip bound at render time is
     * dead the moment anything else is said. The panel element is never itself
     * replaced, so one listener on it outlives every rebuild.
     */
    function bindCards(container) {
        if (container.__smvaCardsBound) return;
        container.__smvaCardsBound = true;
        container.addEventListener('click', function (e) {
            if (!e.target || !e.target.closest) return;

            const chip = e.target.closest('.smva-opt-chip');
            if (chip) {
                const entry = chatMessages[Number(chip.getAttribute('data-smva-card'))];
                if (!entry || entry.picked) return;
                const opt = entry.payload.options[Number(chip.getAttribute('data-smva-opt'))];
                if (!opt) return;
                // Recorded on the entry, not as a class on the button: the
                // re-render that follows the tap rebuilds these chips from
                // scratch, and the picked/disabled state has to come back with
                // them or every slot becomes tappable again.
                entry.picked = opt.label;
                entry.consumed = true;
                if (typeof window.__smvaOptionTap === 'function') window.__smvaOptionTap(opt.label);
                return;
            }

            if (smvaNavClick(e)) return;

            const copyBtn = e.target.closest('.smva-dt-copy');
            if (copyBtn) smvaCopyCardValue(copyBtn);

            // In a call, a link to this site opens behind the widget. A link
            // to anywhere else keeps its new tab.
            const pageLink = voiceState !== 'idle' && e.target.closest('a[href]');
            if (pageLink && pageLink.origin === window.location.origin && /^https?:$/.test(pageLink.protocol)) {
                e.preventDefault();
                smvaShowPage(pageLink.href, function (shown) { if (!shown) window.open(pageLink.href, '_blank'); });
            }

            if (e.target.closest('.smva-ho-cancel')) {
                if (chatWs && chatWs.readyState === WebSocket.OPEN) chatWs.send(JSON.stringify({ type: 'handoff_cancel' }));
                setHoState('');
            }
        });
    }

    injectStyles();
    // expose t() for use outside closure
    window.smvaT = t;
    buildWidget();
    injectThemeStyles(CONFIG.widgetTheme, CONFIG.primaryColor);
    injectOwnColors();

    /* ── Attention: the launcher rings ────────────────────────────────────
       A chat widget that pulses is wallpaper by now. This one is a phone and
       the visitor can genuinely talk to it, so it rings like a phone and
       offers a card. Everything below exists to keep that from becoming
       obnoxious: it rings twice at most, forgets nothing the visitor tells it,
       and a dismissal ends it for the whole session. */
    var TEASE_KEY = 'smva_teased';
    var teaseTimer = null;

    /** Two soft notes, synthesised so no audio file ships with the plugin.
     *  Opt-in and default off: a business site that makes noise unprompted
     *  reads as cheap, and most visitors have not asked for it. Browsers also
     *  refuse to play anything before a real gesture, so this stays silent on
     *  a page nobody has touched — by design, not by accident. */
    function chime() {
        if (!CONFIG.teaseSound) return;
        try {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return;
            var ac = new AC();
            if (ac.state === 'suspended') { ac.close(); return; }
            [[880, 0], [1174.66, 0.14]].forEach(function (n) {
                var o = ac.createOscillator(), g = ac.createGain(), at = ac.currentTime + n[1];
                o.type = 'sine'; o.frequency.value = n[0];
                g.gain.setValueAtTime(0, at);
                g.gain.linearRampToValueAtTime(0.05, at + 0.02);
                g.gain.exponentialRampToValueAtTime(0.0001, at + 0.5);
                o.connect(g); g.connect(ac.destination); o.start(at); o.stop(at + 0.55);
            });
            setTimeout(function () { try { ac.close(); } catch (e) {} }, 1200);
        } catch (e) {}
    }

    /* ── Spoken invitation ───────────────────────────────────────────────
       The offer card can also say a short invitation in the agent's voice.
       It is a file recorded once and kept on the site, so saying it costs
       nothing however often it plays. Browsers refuse sound until the visitor
       has clicked, tapped or typed on the page, and a widget that talks at
       people uninvited is the fastest way to have it switched off, so: once
       per visit, never over something they are doing (filling in a form above
       all), and only once the page has had a gesture. */
    var INVITE_KEY = 'smva_invited';
    var inviteEl = null, sawGesture = false;
    var lastFormUse = 0;
    var FORM_QUIET_MS = 60000; // a form touched this recently is still being filled
    ['pointerdown', 'keydown', 'touchstart'].forEach(function (ev) {
        window.addEventListener(ev, function () { sawGesture = true; }, { capture: true, passive: true });
    });

    /** Part of a form: a field, or anything inside one. */
    function inForm(el) {
        if (!el || !el.closest || el.closest('#smva')) return false;
        return !!el.closest('form, input, textarea, select, label, [contenteditable]:not([contenteditable="false"])');
    }

    function fillingForm() {
        return inForm(document.activeElement) || Date.now() - lastFormUse < FORM_QUIET_MS;
    }

    // Starting on a field also cuts off an invitation already being said.
    ['focusin', 'input'].forEach(function (ev) {
        document.addEventListener(ev, function (e) {
            var el = e.target;
            if (!inForm(el) || !el.matches('input, textarea, select, [contenteditable]')) return;
            lastFormUse = Date.now();
            hushInvite();
        }, true);
    });

    function pageActivated() {
        if (navigator.userActivation) return !!navigator.userActivation.hasBeenActive;
        return sawGesture;
    }

    function invitePending() {
        if (!CONFIG.inviteAudio) return false;
        try { if (sessionStorage.getItem(INVITE_KEY)) return false; } catch (e) {}
        return true;
    }

    /** Say the invitation now if allowed; true when it started. */
    function speakInvite() {
        if (!invitePending() || !pageActivated() || fillingForm()) return false;
        if (inviteEl && !inviteEl.ended) return true;
        var panel = h('smva-panel');
        if (panel && !panel.classList.contains('hide')) return false;
        if (voiceState && voiceState !== 'idle') return false;
        var mark = function () { try { sessionStorage.setItem(INVITE_KEY, '1'); } catch (e) {} };
        try {
            inviteEl = new Audio(CONFIG.inviteAudio);
            inviteEl.volume = 0.85;
            var played = inviteEl.play();
            if (played && played.then) played.then(mark).catch(function () { inviteEl = null; });
            else mark();
        } catch (e) { inviteEl = null; return false; }
        return true;
    }

    function hushInvite() {
        if (inviteEl) { try { inviteEl.pause(); } catch (e) {} inviteEl = null; }
    }

    /**
     * The first offer comes four seconds in, before most visitors have touched
     * the page, so it is usually silent. The invitation is therefore said on
     * their first click, with the card it belongs to. A click on the widget
     * ends the offers, one on a form is left alone, and one on a link would be
     * cut off by the next page, so each of those waits for a later click.
     * `click` rather than `pointerdown`: a finger starting a scroll is not one,
     * and the browser counts it as a gesture by the time it fires.
     */
    function armClickInvite() {
        if (!invitePending()) return;
        var onClick = function (e) {
            if (teaseStep >= 99 || !invitePending()) { document.removeEventListener('click', onClick, true); return; }
            var el = e.target;
            if (!el || !el.closest || el.closest('#smva, a[href]:not([href^="#"])')) return;
            if (inForm(el) || fillingForm()) return;
            var card = h('smva-call'), panel = h('smva-panel');
            if (!card || (panel && !panel.classList.contains('hide'))) return;
            if (voiceState && voiceState !== 'idle') return;
            document.removeEventListener('click', onClick, true);
            if (teaseStep === 0) {
                // Not offered yet: make the first offer now instead of at four seconds.
                if (teaseTimer) clearTimeout(teaseTimer);
                tease();
            } else if (speakInvite()) {
                if (!card.classList.contains('show')) setCardMode(teaseQueue[0]);
                card.classList.add('show');
                setTimeout(function () { card.classList.remove('show'); }, 13000);
            }
        };
        document.addEventListener('click', onClick, true);
    }

    function endTease(permanent) {
        hushInvite();
        var fab = h('smva-fab'), fab2 = h('smva-fab-2'), card = h('smva-call');
        if (fab)  fab.classList.remove('smva-ring');
        if (fab2) fab2.classList.remove('smva-nudge', 'smva-waiting');
        if (card) card.classList.remove('show');
        if (teaseTimer) { clearTimeout(teaseTimer); teaseTimer = null; }
        if (cardTimer) { clearTimeout(cardTimer); cardTimer = null; }
        if (permanent) { teaseStep = 99; try { sessionStorage.setItem(TEASE_KEY, '1'); } catch (e) {} }
    }

    /* The order is the argument: offer the call first, because talking is the
       thing worth discovering, and only then offer typing as the easier way
       out. Two moments total — after that the dock stays quiet for good. */
    var teaseStep = 0;
    var cardTimer = null; // the card's short delay before it slides in
    var teaseQueue = [];
    if (caps.voice) teaseQueue.push('voice');
    if (caps.chat)  teaseQueue.push('chat');

    function tease() {
        var panel = h('smva-panel'), card = h('smva-call');
        var mode  = teaseQueue[teaseStep];
        if (!card || !mode) return;
        // Never talk over something the visitor is already doing.
        if (panel && !panel.classList.contains('hide')) return;
        if (voiceState && voiceState !== 'idle') return;

        var isVoice = mode === 'voice';
        var fab = isVoice ? h('smva-fab') : (h('smva-fab-2') || h('smva-fab'));
        if (!fab) return;
        teaseStep += 1;
        setCardMode(mode);
        // The spoken invitation replaces the chime rather than playing over it.
        var spoke = speakInvite();

        if (isVoice) {
            fab.classList.add('smva-ring');
            if (!spoke) chime();
            setTimeout(function () { fab.classList.remove('smva-ring'); }, 2600);
        } else {
            fab.classList.add('smva-nudge');
            setTimeout(function () {
                fab.classList.remove('smva-nudge');
                // The dot stays behind as a quiet marker once the card is gone.
                fab.classList.add('smva-waiting');
            }, 3100);
        }
        cardTimer = setTimeout(function () { cardTimer = null; card.classList.add('show'); }, 420);

        // Ignored is not refused: retract, wait, then make the other offer.
        teaseTimer = setTimeout(function () {
            card.classList.remove('show');
            if (teaseQueue[teaseStep]) teaseTimer = setTimeout(tease, 22000);
        }, 13000);
    }

    /** One card, re-dressed for whichever offer is being made. Rebuilding it
     *  per turn would restart the entrance animation mid-flight. */
    var cardMode = 'voice';
    function setCardMode(mode) {
        var card = h('smva-call');
        if (!card) return;
        cardMode = mode;
        var isVoice = mode === 'voice';
        var mark    = isVoice ? PHONE_IC : CHAT_IC;
        var small   = mark.replace(/width="2[02]" height="2[02]"/, 'width="15" height="15"')
                          .replace(/width="18" height="18"/, 'width="15" height="15"');
        h('smva-call-av').innerHTML      = mark;
        h('smva-call-eyebrow').textContent = isVoice ? t('voice_assistant') : t('chat');
        h('smva-call-go').innerHTML      = small + '<span>' + esc(isVoice ? t('start_call') : t('start_chat')) + '</span>';
        card.setAttribute('aria-label', isVoice ? t('voice_assistant') : t('chat'));
    }

    (function buildCallCard() {
        var fab = h('smva-fab');
        if (!fab || !teaseQueue.length) return;
        try { if (sessionStorage.getItem(TEASE_KEY)) return; } catch (e) {}

        var card = document.createElement('div');
        card.id = 'smva-call';
        card.setAttribute('role', 'dialog');
        card.innerHTML = ''
            + '<div id="smva-call-top">'
                + '<div id="smva-call-av"></div>'
                + '<div id="smva-call-tx">'
                    + '<span id="smva-call-eyebrow"></span>'
                    + '<span id="smva-call-name">' + esc(CONFIG.businessName) + '</span>'
                + '</div>'
            + '</div>'
            + '<span id="smva-call-sub">' + esc(CONFIG.inviteText || CONFIG.greeting || '') + '</span>'
            + '<div id="smva-call-acts">'
                + '<button id="smva-call-go" type="button"></button>'
                + '<button id="smva-call-no" type="button">' + esc(t('not_now')) + '</button>'
            + '</div>';
        // Must land in #smva (the positioned ancestor the card is offset
        // against), and beside the dock rather than inside it — the dock is a
        // column and would lay the card out as a third button. The pill style
        // has no dock, so the fab's own parent is already #smva.
        (h('smva-dock') || fab).parentElement.appendChild(card);
        setCardMode(teaseQueue[0]);

        h('smva-call-go').addEventListener('click', function () {
            var wantVoice = cardMode === 'voice';
            endTease(true);
            var panel = h('smva-panel');
            if (!panel) return;
            if (caps.voice && caps.chat) switchTab(wantVoice ? 'voice' : 'chat');
            panel.classList.remove('hide');
            if (wantVoice) { startCall(); }
            else { setPanelHeight(panel); }
        });
        h('smva-call-no').addEventListener('click', function () { endTease(true); });
        fab.addEventListener('click', function () { endTease(true); });
        if (h('smva-fab-2')) h('smva-fab-2').addEventListener('click', function () { endTease(true); });

        // The panel can also be opened by the page itself or by a link. However
        // it opens, the offer has been taken up and must not sit on top of it.
        var panel = h('smva-panel');
        if (panel && window.MutationObserver) {
            new MutationObserver(function (list, watch) {
                if (panel.classList.contains('hide')) return;
                watch.disconnect();
                endTease(true);
            }).observe(panel, { attributes: true, attributeFilter: ['class'] });
        }

        teaseTimer = setTimeout(tease, 4000);
        armClickInvite();
    })();

    if (!smvaRestoreSession() && CONFIG.greeting && caps.chat) { addChatMessage('bot', CONFIG.greeting); }
    // Waiting for, or talking to, the team on the previous page: reconnect now
    // rather than on the next message, so a person's reply is not held back
    // until the visitor happens to type.
    if (hoState() && caps.chat) connectChatSession(null);
    hoArmTimer();

})();


/* === Feature C: display_text ===
 * And Feature D: options (the tappable slot picker).
 *
 * These two are the widget's only non-text messages, and both used to render
 * by appendChild into .smva-msgs. That panel is rebuilt wholesale by
 * updateChatUI (innerHTML from the chatMessages array) on every new message,
 * so a card appended directly lasted exactly until the agent's next sentence.
 * For booking that was ~one second: the slot chips arrived with the tool
 * result, the model's reply followed immediately, and the visitor watched the
 * times disappear.
 *
 * So these entry points no longer touch the DOM. They surface the panel, then
 * hand the payload to the closure via __smvaPushCard, which appends it to
 * chatMessages like any other message. The Html builders below are what
 * updateChatUI calls while rebuilding, and they are pure string functions on
 * purpose: they run again on every rebuild, so they must hold no state and
 * bind no listeners (clicks are delegated once, in bindCards).
 */

function smvaEscHtml(x){return String(x).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}

/**
 * Keep every number in a string reading left to right, wherever it is shown.
 *
 * A phone number written inside a right-to-left sentence is displayed with its
 * groups in the wrong order: "514-797-6344" in Persian prose comes out as
 * "6344-797-514". The stored value is fine and Copy hands over the right one —
 * only what the visitor reads is wrong, which is worse than an obvious error,
 * because a wrong number looks exactly like a right one.
 *
 * U+2066/U+2069 rather than the markup equivalent, <bdi>: this has to work on
 * the chat bubbles too, and that path escapes the text and then runs several
 * markdown and autolink passes over it. Any tag introduced here would be
 * escaped, and a tag introduced after escaping would have to dodge "&#39;",
 * where a digit-hunting pattern tears the entity in half. Isolate characters
 * are plain text: they survive escaping untouched and no later pass can see
 * them. They are also a true isolate, unlike the LRM this replaces, which set
 * direction without stopping the surrounding text from reordering the run.
 *
 * Runs shorter than seven characters are left alone so that years, prices and
 * ordinary counts are not wrapped.
 */
function smvaIsolateNumbers(raw){
  return String(raw).replace(/\+?\d[\d\s().\-]{5,}\d/g, '⁦$&⁩');
}

/** Bring the chat tab forward so a card is not rendered into a hidden panel. */
function smvaSurfaceChatPanel(){
  var panel=document.querySelector('.smva-msgs')||document.querySelector('.smva-chat-messages')||document.querySelector('.smva-messages');
  if(!panel)return null;
  var tabs=document.querySelectorAll('.smva-tab-btn');
  var contents=document.querySelectorAll('.smva-tab-content');
  var chatTabIdx=-1;
  contents.forEach(function(c,i){if(c.contains(panel)||c.querySelector('.smva-msgs'))chatTabIdx=i;});
  var smvaPanel=document.getElementById('smva-panel');
  if(smvaPanel&&smvaPanel.classList.contains('hide')){smvaPanel.classList.remove('hide');}
  if(chatTabIdx>=0){
    tabs.forEach(function(t){t.classList.remove('active');});
    contents.forEach(function(c){c.classList.remove('active');});
    if(tabs[chatTabIdx])tabs[chatTabIdx].classList.add('active');
    contents[chatTabIdx].classList.add('active');
  }
  return panel;
}

function renderDisplayText(p){
  if(!p||!p.text)return;
  if(!smvaSurfaceChatPanel())return;
  if(typeof window.__smvaPushCard==='function')window.__smvaPushCard('display_text',p);
}

function renderOptions(p){
  if(!p||!Array.isArray(p.options)||!p.options.length)return;
  if(!smvaSurfaceChatPanel())return;
  if(typeof window.__smvaPushCard==='function')window.__smvaPushCard('options',p);
}

/*
 * The link a url card opens, or null for no button. Only http(s). A value
 * starting with one "/" is a page on this site; "//host" and "/\host" look the
 * same at a glance but leave the site, so they must parse back to our own
 * origin to count as one.
 */
function smvaCardUrl(text){
  var raw=String(text||'').trim();
  try{
    if(raw.charAt(0)==='/'){
      var local=new URL(raw,window.location.href);
      return local.origin===window.location.origin?local.href:null;
    }
    var u=new URL(/^https?:\/\//i.test(raw)?raw:'https://'+raw);
    return (u.protocol==='https:'||u.protocol==='http:')?u.href:null;
  }catch(e){return null;}
}

function smvaDtSvg(paths){return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+paths+'</svg>';}
var SMVA_DT_COPY=smvaDtSvg('<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>');
var SMVA_DT_DONE=smvaDtSvg('<path d="M20 6 9 17l-5-5"/>');

function smvaDisplayTextCardHtml(p){
  var text=String(p.text), kind=(p.kind||'text').toLowerCase();
  var tr=window.smvaCallBarI18n||{};
  var label=p.label||tr[kind]||tr.text||'Info';
  // An email has no button: it is nearly always the visitor's own, and writing
  // to yourself is no use. Icons rather than words leave the room to the value.
  var href=null,icon='',primary='';
  if(kind==='phone'){href='tel:'+text.replace(/[^\d+]/g,'');icon='<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.5 2.8.7a2 2 0 0 1 1.7 2z"/>';primary=tr.call||'Call';}
  else if(kind==='url'){href=smvaCardUrl(text);icon='<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/>';primary=tr.open||'Open';}
  else if(kind==='address'){href='https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(text);icon='<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>';primary=tr.map||'Map';}
  var esc=smvaEscHtml;
  // phone/email/url are always written left-to-right regardless of the
  // widget's own language, so the value must carry its own dir rather than
  // inherit the panel's. Left to inherit, a leading '+' in a phone number sat
  // inside an RTL flow gets reordered to the end by the Unicode bidi
  // algorithm \u2014 the digits displayed correctly, only the sign moved, which
  // reads as a wrong number even though the stored value never changed. An
  // address is free text an owner may have written in the RTL language
  // itself, so it is left to inherit direction like any other prose.
  var ltrValue=(kind==='phone'||kind==='email'||kind==='url');
  // The value rides on the element as a data attribute rather than in a
  // closure, because the copy handler is delegated and only ever sees the DOM.
  return '<div class="smva-dt smva-dt-'+esc(kind)+'" data-smva-dt="'+esc(text)+'">'+
    '<div class="smva-dt-body"><div class="smva-dt-label">'+esc(label)+'</div><div class="smva-dt-value"'+(ltrValue?' dir="ltr"':'')+'>'+esc(ltrValue?text:smvaIsolateNumbers(text))+'</div></div>'+
    '<div class="smva-dt-actions">'+
      (href?'<a class="smva-dt-btn smva-dt-primary" href="'+esc(href)+'" target="_blank" rel="noopener" title="'+esc(primary)+'" aria-label="'+esc(primary)+'">'+smvaDtSvg(icon)+'</a>':'')+
      '<button class="smva-dt-btn smva-dt-copy" type="button" title="'+esc(tr.copy||'Copy')+'" aria-label="'+esc(tr.copy||'Copy')+'">'+SMVA_DT_COPY+'</button>'+
    '</div>'+
  '</div>';
}

function smvaOptionsCardHtml(p,cardIdx,picked){
  var esc=smvaEscHtml;
  var title=p.title&&picked==null?('<div class="smva-opts-title">'+esc(p.title)+'</div>'):'';
  return '<div class="smva-opts">'+title+'<div class="smva-opts-row">'+p.options.map(function(o,i){
    if(picked!=null&&o.label!==picked)return '';
    // Once one slot is taken the rest are spent: re-offering them would let a
    // visitor book twice from one list, and the second slot_id may well be
    // stale by then.
    var isPicked=picked!=null&&o.label===picked;
    return '<button type="button" class="smva-chip smva-opt-chip'+(isPicked?' smva-opt-picked':'')+'"'+
      ' data-smva-card="'+cardIdx+'" data-smva-opt="'+i+'"'+(picked!=null?' disabled':'')+'>'+
      esc(o.label)+'</button>';
  }).join('')+'</div></div>';
}

/** Copy handler for a display_text card, reached through the delegated listener. */
function smvaCopyCardValue(btn){
  var card=btn.closest('.smva-dt');
  if(!card)return;
  var text=card.getAttribute('data-smva-dt')||'';
  var tr=window.smvaCallBarI18n||{};
  var show=function(icon,word){btn.innerHTML=icon;btn.title=word;btn.setAttribute('aria-label',word);};
  var done=function(){show(SMVA_DT_DONE,tr.copied||'Copied!');setTimeout(function(){show(SMVA_DT_COPY,tr.copy||'Copy');},1500);};
  if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(text).then(done).catch(function(){smvaDtFallbackCopy(text,done);});}
  else{smvaDtFallbackCopy(text,done);}
}

function smvaDtFallbackCopy(t,done){try{var ta=document.createElement('textarea');ta.value=t;ta.style.position='fixed';ta.style.opacity='0';document.body.appendChild(ta);ta.select();document.execCommand('copy');document.body.removeChild(ta);done();}catch(e){}}

(function(){if(document.getElementById('smva-opts-css'))return;var s=document.createElement('style');s.id='smva-opts-css';
s.textContent='.smva-opts{margin:8px 0}.smva-opts-title{font-size:12px;color:#6b7280;margin-bottom:6px}.smva-opts-row{display:flex;flex-wrap:wrap;gap:6px}.smva-opt-chip:disabled{cursor:default}.smva-opt-picked{background:var(--smva-accent,#2563eb)!important;color:#fff!important;border-color:transparent!important}';
(document.head||document.documentElement).appendChild(s);})();
(function(){if(document.getElementById('smva-dt-css'))return;var s=document.createElement('style');s.id='smva-dt-css';
s.textContent='.smva-dt{display:flex;gap:10px;align-items:center;padding:10px 12px;margin:8px 0;border-radius:12px;background:var(--smva-card-bg,rgba(0,0,0,0.05));border:1px solid var(--smva-border,rgba(0,0,0,0.08))}.smva-dt-body{flex:1;min-width:0}.smva-dt-label{font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.5px;margin-bottom:2px}.smva-dt-value{font-size:14px;font-weight:600;overflow-wrap:anywhere;line-height:1.3;color:#111827}.smva-dt-actions{display:flex;gap:6px;flex-shrink:0}.smva-dt-btn{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;padding:0;box-sizing:border-box;border-radius:8px;cursor:pointer;border:1px solid var(--smva-border,rgba(0,0,0,.15));background:#fff;color:#111;text-decoration:none;font-family:inherit}.smva-dt-primary{background:var(--smva-accent,#2563eb);color:#fff;border-color:transparent}.smva-dt-btn:hover{opacity:.9}[dir="rtl"] .smva-dt-label{letter-spacing:0}.smva-dt-email .smva-dt-value,.smva-dt-url .smva-dt-value{font-size:13.5px}';
(document.head||document.documentElement).appendChild(s);})();


/* === Feature C addon: sticky call-bar in chat tab === */
// expose i18n strings for call-bar (outside closure)
// smvaCallBarI18n is set inside closure by buildWidget()
(function(){
  function initCallBar(){
    // Two timers lead here; a panel opened early got two bars.
    if(document.getElementById('smva-call-bar')) return;
    var chatContent = null;
    document.querySelectorAll('.smva-tab-content').forEach(function(c){
      if(c.querySelector('.smva-msgs')) chatContent = c;
    });
    if(!chatContent) return;

    // inject bar before smva-msgs
    var bar = document.createElement('div');
    bar.id = 'smva-call-bar';
    var _t = window.smvaT || function(k){return k;};
    var _cbI18n = {on_call: _t('on_call'), end_call: _t('end_call')};
    bar.innerHTML =
      '<span class="smva-cb-dot"></span>' +
      '<span class="smva-cb-lbl" id="smva-cb-lbl">' + _cbI18n.on_call + '</span>' +
      '<span class="smva-cb-timer" id="smva-cb-timer"></span>' +
      '<span class="smva-cb-progress" id="smva-cb-progress"><span class="smva-cb-progress-fill" id="smva-cb-progress-fill"></span></span>' +
      '<button class="smva-cb-end" id="smva-cb-end" type="button">' + _cbI18n.end_call + '</button>';
    var msgs = chatContent.querySelector('.smva-msgs');
    chatContent.appendChild(bar);

    // style
    if(!document.getElementById('smva-cb-css')){
      var st = document.createElement('style');
      st.id = 'smva-cb-css';
      st.textContent =
        '#smva-call-bar{display:none;align-items:center;gap:8px;padding:8px 12px;position:sticky;bottom:0;z-index:10;' +
        'background:rgba(220,38,38,.08);border-bottom:1px solid rgba(220,38,38,.15);' +
        'font-size:13px;flex-shrink:0;}' +
        '#smva-call-bar.active{display:flex;}' +
        '.smva-cb-dot{width:8px;height:8px;border-radius:50%;background:#ef4444;' +
        'animation:smva-cb-pulse 1.2s ease-in-out infinite;flex-shrink:0;}' +
        '@keyframes smva-cb-pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.4;transform:scale(.8)}}' +
        '.smva-cb-lbl{color:#b91c1c;font-weight:600;}' +
        '.smva-cb-timer{color:#b91c1c;opacity:.8;font-variant-numeric:tabular-nums;}' +
        '.smva-cb-progress{display:none;flex:1;height:4px;border-radius:3px;background:rgba(0,0,0,.1);overflow:hidden;margin:0 4px;}' +
        '.smva-cb-progress.show{display:block;}' +
        '.smva-cb-progress-fill{display:block;height:100%;width:100%;border-radius:3px;background:#22c55e;' +
        'transition:width 1s linear,background-color 1s linear;}' +
        '.smva-cb-end{margin-left:auto;padding:5px 12px;border-radius:8px;border:none;cursor:pointer;' +
        'background:#ef4444;color:#fff;font-size:12px;font-weight:600;font-family:inherit;}' +
        '.smva-cb-end:hover{background:#dc2626;}';
      (document.head||document.documentElement).appendChild(st);
    }

    // sync timer from voice tab
    function syncTimer(){
      var voiceTimer = document.getElementById('smva-timer');
      var cbTimer = document.getElementById('smva-cb-timer');
      if(voiceTimer && cbTimer) cbTimer.textContent = voiceTimer.textContent;
      // Mirrored from the voice tab's bar rather than recomputed: this runs in
      // its own closure with no access to the call clock, and one source for
      // the countdown means the two bars cannot drift apart.
      var srcWrap = document.getElementById('smva-progress');
      var srcFill = document.getElementById('smva-progress-fill');
      var cbWrap  = document.getElementById('smva-cb-progress');
      var cbFill  = document.getElementById('smva-cb-progress-fill');
      if(srcWrap && srcFill && cbWrap && cbFill){
        if(srcWrap.classList.contains('show')){
          cbWrap.classList.add('show');
          cbFill.style.width = srcFill.style.width;
          cbFill.style.backgroundColor = srcFill.style.backgroundColor;
        } else {
          cbWrap.classList.remove('show');
        }
      }
    }
    setInterval(syncTimer, 500);

    // end call button
    document.getElementById('smva-cb-end').addEventListener('click', function(){
      var endBtn = document.getElementById('smva-end');
      if(endBtn) endBtn.click();
    });

    // observe #smva-end for hide class changes
    var endBtn = document.getElementById('smva-end');
    if(!endBtn) return;
    function syncBar(){
      var active = !endBtn.classList.contains('hide');
      bar.classList.toggle('active', active);
    }
    syncBar();
    new MutationObserver(syncBar).observe(endBtn, {attributes:true, attributeFilter:['class']});
  }

  // wait for widget DOM to be ready
  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', function(){setTimeout(initCallBar, 500);});
  } else {
    setTimeout(initCallBar, 800);
  }
  // fallback: also try after smva-panel first opens
  var panelObs = new MutationObserver(function(mutations, obs){
    var panel = document.getElementById('smva-panel');
    if(panel && !panel.classList.contains('hide')){
      setTimeout(function(){ if(!document.getElementById('smva-call-bar')) initCallBar(); }, 300);
    }
  });
  var panel = document.getElementById('smva-panel');
  if(panel) panelObs.observe(panel, {attributes:true, attributeFilter:['class']});
})();

