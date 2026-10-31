/**
 * Guided setup (views/onboarding.php).
 *
 * Seven steps, one screen each. Continue saves that step through the endpoint
 * its tab already uses, then moves on, so closing the window halfway loses
 * nothing and the dashboard button reopens on the same step. The last step
 * shows the real site in a frame with the chat open, which only means
 * something because everything before it has already been saved.
 */
jQuery(function($) {
    var $ob = $('#smva-ob');
    var dataEl = document.getElementById('smva-ob-data');
    if (!$ob.length || !dataEl) return;

    var D = JSON.parse(dataEl.textContent || '{}');
    var T = D.i18n || {};
    var A = window.smvaAdmin || {};
    var LAST = 6, DONE = 7;

    // Same reason as the business type picker: .smva-admin-wrap is a stacking
    // context, which would keep this overlay under the WordPress menu.
    $ob.appendTo(document.body);

    var detectedTz = (function() {
        try { return Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { return ''; }
    })();

    var S = {
        step: Math.min(D.step || 0, LAST),
        type: D.current.type || '',
        reviewing: false,
        changes: [],
        starter: A.starterPrompt || '',
        pages: null,
        trained: null,
        tz: D.current.tz && D.current.tz !== 'UTC' ? D.current.tz : (detectedTz || D.current.tz || 'UTC'),
        voice: D.current.voice,
        gender: 'f',
        booking: !!D.current.booking,
        audio: !!D.current.recordAudio,
        skipped: {},
        busy: false
    };
    var cur = (D.voices || []).filter(function(v) { return v.id === S.voice; })[0];
    if (cur) S.gender = cur.gender === 'm' ? 'm' : 'f';

    function fmt(s) {
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return String(s).replace(/%(\d+\$)?[sd]/g, function(m, pos) {
            var v = pos ? args[parseInt(pos, 10) - 1] : args[i++];
            return v === undefined ? '' : v;
        }).replace(/%%/g, '%');
    }
    // A few icons Dashicons lacks, drawn here in the same plain line style.
    var OWN_ICONS = {
        'smva-scissors': '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M8.6 7.6 20 18M8.6 16.4 20 6"/></svg>'
    };
    function dashicon(name) {
        if (OWN_ICONS[name]) return '<span class="smva-ob-svg">' + OWN_ICONS[name] + '</span>';
        return '<span class="dashicons dashicons-' + String(name || '').replace(/[^a-z0-9-]/g, '') + '"></span>';
    }
    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }
    function city(z) { return String(z || '').split('/').pop().replace(/_/g, ' '); }
    function nowIn(z) {
        try { return new Date().toLocaleTimeString([], { timeZone: z, hour: 'numeric', minute: '2-digit' }); } catch (e) { return ''; }
    }
    function post(action, data) {
        return $.post(A.ajaxUrl, $.extend({ action: action, nonce: A.nonce }, data || {}));
    }
    function b64(s) { return btoa(unescape(encodeURIComponent(s || ''))); }
    function error(msg) { $('#smva-ob-error').text(msg || ''); }
    function preset() { return (D.types || {})[S.type] || null; }

    function setSwitch($el, on) { $el.attr('aria-checked', on ? 'true' : 'false'); }

    function busy(on, label) {
        S.busy = on;
        $('#smva-ob-next').prop('disabled', on).text(on ? T.saving : (S.step === LAST ? T.goLive : T.continue + ' →'));
        if (label) $('#smva-ob-next').text(label);
        $('#smva-ob-back, #smva-ob-skip').prop('disabled', on);
    }

    // ── Chrome ──────────────────────────────────────────────────────────────
    function chrome() {
        var done = S.step === DONE;
        var $step = $ob.find('.smva-ob-step[data-step="' + S.step + '"]');
        $ob.find('.smva-ob-step').removeClass('is-on');
        $step.addClass('is-on');
        $ob.find('.smva-ob-nav li').each(function() {
            var i = parseInt($(this).data('step'), 10);
            $(this).toggleClass('is-current', i === S.step).toggleClass('is-done', done || i < S.step);
            // From the attribute, never the dot's text: WordPress's emoji
            // script swaps the character for an <img>, leaving no text to read.
            $(this).find('.smva-ob-dot').html(dashicon(done || i < S.step ? 'yes' : $(this).attr('data-icon')));
        });
        var pct = done ? 100 : Math.round(S.step / (LAST + 1) * 100);
        $('#smva-ob-progress').css('width', pct + '%');
        $('#smva-ob-progress-text').text(fmt(T.done, pct));
        $('#smva-ob-icon').html(dashicon(done ? 'yes-alt' : $ob.find('.smva-ob-nav li[data-step="' + Math.min(S.step, LAST) + '"]').attr('data-icon')));
        $('#smva-ob-count').text(done ? '' : fmt(T.step, S.step + 1, LAST + 1));
        $('#smva-ob-title').text($step.data('title'));
        $('#smva-ob-sub').text($step.data('sub'));
        $('#smva-ob-foot').prop('hidden', done);
        $('#smva-ob-foot-done').prop('hidden', !done);
        $('#smva-ob-close').prop('hidden', done);
        $('#smva-ob-back').css('visibility', S.step > 0 || S.reviewing ? 'visible' : 'hidden');
        $('#smva-ob-skip').prop('hidden', !$step.data('skip'));
        busy(false);
        error('');
    }

    function render() {
        chrome();
        ({ 0: renderType, 1: renderTrain, 2: renderWhere, 3: renderVoice, 4: renderBooking, 5: renderPrivacy, 6: renderTry, 7: renderDone })[S.step]();
        $ob.find('.smva-ob-body').scrollTop(0);
    }

    function go(step) {
        S.step = step;
        if (step <= LAST) post('smva_onboarding_progress', { step: step });
        render();
    }

    // ── 0: Business type ────────────────────────────────────────────────────
    function renderType() {
        $('#smva-ob-types').prop('hidden', S.reviewing);
        $('#smva-ob-review').prop('hidden', !S.reviewing);
        if (S.reviewing) return;
        var html = '';
        $.each(D.types, function(key, t) {
            html += '<button type="button" class="smva-ob-tile' + (S.type === key ? ' is-on' : '') + '" data-type="' + esc(key) + '">' +
                '<span class="smva-ob-tile-icon" aria-hidden="true">' + dashicon(t.icon) + '</span>' + esc(t.label) + '</button>';
        });
        $('#smva-ob-types').html(html);
    }
    $ob.on('click', '[data-type]', function() {
        S.type = $(this).data('type');
        $ob.find('[data-type]').removeClass('is-on');
        $(this).addClass('is-on');
        error('');
    });

    function column(head, value, isNew) {
        var $c = $('<span class="smva-preset-col">').toggleClass('is-new', !!isNew).append($('<span class="smva-preset-col-h">').text(head));
        if ($.isArray(value)) {
            var $l = $('<span class="smva-preset-list">');
            value.forEach(function(v) { $l.append($('<span>').text(v)); });
            $c.append(value.length ? $l : $('<span>').text(T.none));
        } else {
            $c.append($('<span class="smva-preset-text">').text(value || T.none));
        }
        return $c;
    }

    function showReview(d) {
        S.reviewing = true;
        $('#smva-ob-rules').text(d.rules || '').prop('hidden', !d.rules);
        var $list = $('#smva-ob-changes').empty();
        d.changes.forEach(function(c) {
            var $b = $('<span class="smva-preset-change-body">').append($('<span class="smva-preset-change-label">').text(c.label));
            if (c.customized) $b.append($('<span class="smva-preset-yours">').text(T.yours));
            $b.append($('<span class="smva-preset-diff">').append(column(T.now, c.from)).append(column(T.new, c.to, true)));
            if (c.note) $b.append($('<span class="smva-preset-note">').text(c.note));
            $list.append($('<label class="smva-preset-change">').append($('<input type="checkbox">').val(c.key).prop('checked', !c.customized)).append($b));
        });
        if (!d.changes.length) $list.append($('<p class="smva-ob-muted">').text(T.matches));
        render();
    }

    function nextType() {
        if (!S.type) { error(T.pickType); return; }
        if (!S.reviewing) {
            busy(true, T.checking);
            post('smva_business_preset_preview', { business_type: S.type })
                .done(function(res) {
                    if (!res.success) { busy(false); error((res.data && res.data.message) || T.failed); return; }
                    showReview(res.data);
                })
                .fail(function() { busy(false); error(T.connection); });
            return;
        }
        var items = $('#smva-ob-changes input:checked').map(function() { return this.value; }).get();
        busy(true);
        post('smva_business_preset_apply', { business_type: S.type, items: items })
            .done(function(res) {
                if (!res.success) { busy(false); error((res.data && res.data.message) || T.failed); return; }
                if (res.data.starter_prompt) S.starter = res.data.starter_prompt;
                // A recommended "audio off" the owner ticked is now the truth.
                if (res.data.applied && res.data.applied.indexOf('record_audio') !== -1) S.audio = false;
                if (res.data.applied && res.data.applied.indexOf('booking') !== -1) S.bookingTouched = true;
                S.reviewing = false;
                go(1);
            })
            .fail(function() { busy(false); error(T.connection); });
    }

    // ── 1: Train from your website ──────────────────────────────────────────
    function offByDefault(item) {
        if (item.type === 'post' || item.type === 'category' || item.type === 'post_tag') return true;
        var t = String(item.title || '').replace(/^\/+/, '');
        return t === 'blog' || /^blog\//.test(t) || /^category\//.test(t) || /^tag\//.test(t);
    }
    function renderTrain() {
        $('#smva-ob-train-busy').prop('hidden', true);
        $('#smva-ob-train-start').prop('hidden', !!S.trained);
        $('#smva-ob-train-result').prop('hidden', !S.trained);
        if (S.trained) {
            $('#smva-ob-learned').html(dashicon('yes-alt') + ' ' + esc(fmt(T.learned, S.trained.pages)));
            if (!$('#smva-ob-prompt').data('filled')) $('#smva-ob-prompt').val(S.trained.prompt).data('filled', 1);
            var qs = S.trained.questions || [];
            $('#smva-ob-questions').html(qs.length ? qs.map(function(q, i) {
                return '<label><input type="checkbox" checked value="' + i + '"> ' + esc(q) + '</label>';
            }).join('') : '<p class="smva-ob-muted">' + esc(T.noQuestions) + '</p>');
            return;
        }
        var pages = S.pages || [];
        $('#smva-ob-pages').html(pages.map(function(p, i) {
            return '<label><input type="checkbox" value="' + i + '"' + (p.on ? ' checked' : '') + '> ' + esc(p.title) + '</label>';
        }).join(''));
    }
    $('#smva-ob-find').on('click', function() {
        var url = $.trim($('#smva-ob-url').val());
        if (!/^https?:\/\/[^\s\/?#]+/i.test(url)) { error(T.badUrl); return; }
        error('');
        var $b = $(this).prop('disabled', true).text(T.finding);
        post('smva_discover_urls', { site_url_b64: b64(url) })
            .done(function(res) {
                if (!res.success || !res.data || !res.data.items) { error((res.data && res.data.message) || T.failed); return; }
                S.pages = res.data.items.map(function(it) { return { url: it.url, title: it.title, type: it.type, on: !offByDefault(it) }; });
                renderTrain();
            })
            .fail(function() { error(T.connection); })
            .always(function() { $b.prop('disabled', false).text($b.data('label') || $b.text()); });
    });
    $('#smva-ob-find').data('label', $('#smva-ob-find').text());
    $ob.on('change', '#smva-ob-pages input', function() { S.pages[this.value].on = this.checked; });

    function trainStatus(t) { $('#smva-ob-train-status').text(t); }

    function nextTrain() {
        if (S.trained) {
            var qs = $('#smva-ob-questions input:checked').map(function() { return S.trained.questions[this.value]; }).get();
            busy(true);
            post('smva_save_agent', {
                system_prompt_b64: b64($('#smva-ob-prompt').val()),
                knowledge_base_b64: b64(S.trained.kb),
                smva_suggested_questions: qs.join('\n')
            }).done(function(res) {
                if (!res.success) { busy(false); error((res.data && res.data.message) || T.failed); return; }
                go(2);
            }).fail(function() { busy(false); error(T.connection); });
            return;
        }
        if (!S.pages) { error(T.findFirst); return; }
        var urls = S.pages.filter(function(p) { return p.on; }).map(function(p) { return p.url; });
        if (!urls.length) { error(T.tickOne); return; }
        error('');
        busy(true);
        $('#smva-ob-train-start').prop('hidden', true);
        $('#smva-ob-train-busy').prop('hidden', false);
        trainStatus(fmt(T.reading, urls.length));
        var siteUrl = $.trim($('#smva-ob-url').val());
        var fail = function(msg) { busy(false); renderTrain(); error(msg || T.failed); };

        post('smva_build_kb_from_urls', { urls: JSON.stringify(urls) }).done(function(kbRes) {
            if (!kbRes.success || !kbRes.data.knowledge_base) { fail(kbRes.data && kbRes.data.message); return; }
            var kb = kbRes.data.knowledge_base;
            trainStatus(T.writing);
            var opt = post('smva_optimize_agent', { system_prompt_b64: b64(S.starter), knowledge_base_b64: b64(kb) });
            // Questions are a bonus: a failed request becomes an empty answer
            // rather than throwing away a prompt that was written fine.
            var qs = post('smva_suggest_questions', { site_url_b64: b64(siteUrl) })
                .then(null, function() { return $.Deferred().resolve({ success: false }, 'error'); });
            $.when(opt, qs).done(function(optArr, qArr) {
                var o = optArr[0], q = qArr[0];
                if (!o.success || !o.data) { fail(o.data && o.data.message); return; }
                S.trained = {
                    prompt: o.data.system_prompt || '',
                    kb: o.data.knowledge_base || kb,
                    questions: (q.success && q.data && q.data.suggested_questions) || [],
                    pages: kbRes.data.pages_used || urls.length
                };
                render();
            }).fail(function() { fail(T.connection); });
        }).fail(function() { fail(T.connection); });
    }

    // ── 2: Where you are ────────────────────────────────────────────────────
    var tzFilled = false;
    function renderWhere() {
        $('#smva-ob-tz-city').text(fmt(T.youreIn, city(S.tz)));
        $('#smva-ob-tz-now').text(fmt(T.itsNow, nowIn(S.tz), S.tz));
        if (!tzFilled) {
            var zones = [];
            try { zones = Intl.supportedValuesOf('timeZone'); } catch (e) { zones = []; }
            if (zones.indexOf(S.tz) === -1) zones.unshift(S.tz);
            if (zones.indexOf('UTC') === -1) zones.push('UTC');
            $('#smva-ob-tz').html(zones.map(function(z) {
                return '<option value="' + esc(z) + '"' + (z === S.tz ? ' selected' : '') + '>' + esc(z.replace(/_/g, ' ')) + '</option>';
            }).join(''));
            $('#smva-ob-phone').val(D.current.phone || '');
            $('#smva-ob-lang').val(D.current.lang || 'en');
            $('#smva-ob-address').val(D.current.address || '');
            $('#smva-ob-phone').prop('disabled', $('#smva-ob-nophone').is(':checked'));
            tzFilled = true;
        }
    }
    $('#smva-ob-tz-change').on('click', function() {
        $('#smva-ob-tz-auto').prop('hidden', true);
        $('#smva-ob-tz-pick').prop('hidden', false);
    });
    $('#smva-ob-tz').on('change', function() { S.tz = this.value; });
    $('#smva-ob-nophone').on('change', function() { $('#smva-ob-phone').prop('disabled', this.checked); error(''); });
    $('#smva-ob-phone').on('input', function() { error(''); });

    function nextWhere() {
        var noPhone = $('#smva-ob-nophone').is(':checked');
        var phone = noPhone ? '' : $.trim($('#smva-ob-phone').val()).replace(/[\s().\-]/g, '').replace(/^00/, '+');
        // Same shape the server and the backend enforce; checked here so the
        // owner sees it next to the field instead of after a round trip.
        if (!noPhone && !/^\+[1-9]\d{6,14}$/.test(phone)) { error(T.badPhone); return; }
        busy(true);
        $.when(
            post('smva_save_agent', { agent_timezone: S.tz }),
            post('smva_save_settings', { smva_lang: $('#smva-ob-lang').val(), smva_business_phone: phone })
        ).done(function(a, b) {
            var ra = a[0], rb = b[0];
            if (!ra.success || !rb.success) { busy(false); error(((!rb.success ? rb : ra).data || {}).message || T.failed); return; }
            D.current.phone = phone;
            D.current.address = $.trim($('#smva-ob-address').val());
            go(3);
        }).fail(function() { busy(false); error(T.connection); });
    }

    // ── 3: Voice ────────────────────────────────────────────────────────────
    var audio = null, playing = '';
    function stopAudio() { if (audio) { audio.pause(); audio = null; } playing = ''; }
    function renderVoice() {
        $ob.find('.smva-ob-seg button').each(function() { $(this).toggleClass('is-on', $(this).data('gender') === S.gender); });
        var list = (D.voices || []).filter(function(v) { return (v.gender === 'm' ? 'm' : 'f') === S.gender; });
        $('#smva-ob-voices').html(list.map(function(v) {
            return '<div class="smva-ob-tile' + (S.voice === v.id ? ' is-on' : '') + '" data-voice="' + esc(v.id) + '" role="button" tabindex="0">' +
                '<span>' + esc(v.label) + '<br><small>' + esc(v.tone) + '</small></span>' +
                '<button type="button" class="smva-ob-play' + (playing === v.id ? ' is-playing' : '') + '" data-play="' + esc(v.id) + '" aria-label="' + esc(T.preview + ' ' + v.label) + '">' + dashicon(playing === v.id ? 'controls-pause' : 'controls-play') + '</button></div>';
        }).join(''));
    }
    $ob.on('click', '.smva-ob-seg button', function() { S.gender = $(this).data('gender'); renderVoice(); });
    $ob.on('click keydown', '[data-voice]', function(e) {
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
        S.voice = $(this).data('voice');
        renderVoice();
    });
    $ob.on('click', '[data-play]', function(e) {
        e.stopPropagation();
        var id = $(this).data('play');
        if (playing === id) { stopAudio(); renderVoice(); return; }
        stopAudio();
        playing = id;
        // The same same-origin preview the General tab plays, so a site's
        // Content-Security-Policy treats both alike.
        audio = new Audio(A.ajaxUrl + (A.ajaxUrl.indexOf('?') === -1 ? '?' : '&') + 'action=smva_tts_preview&nonce=' + encodeURIComponent(A.nonce) +
            '&voice_id=' + encodeURIComponent(id) + '&text=' + encodeURIComponent(T.previewText) + '&_=' + Date.now());
        audio.onended = function() { playing = ''; renderVoice(); };
        audio.onerror = function() { playing = ''; renderVoice(); error(T.previewFailed); };
        audio.play().catch(function() {});
        renderVoice();
    });
    function nextVoice() {
        stopAudio();
        busy(true);
        post('smva_save_agent', { voice_id: S.voice }).done(function(res) {
            if (!res.success) { busy(false); error((res.data && res.data.message) || T.failed); return; }
            go(4);
        }).fail(function() { busy(false); error(T.connection); });
    }

    // ── 4: Hours and booking ────────────────────────────────────────────────
    function bookingLen() {
        var p = preset();
        return p && p.booking ? p.booking : { slot_minutes: 30, buffer_minutes: 0 };
    }
    function renderBooking() {
        var p = preset();
        setSwitch($('#smva-ob-booking'), S.booking);
        $('#smva-ob-booking-hint').text(p && !p.booking ? T.bookingOffHint : T.bookingOnHint);
        $('#smva-ob-booking-facts').prop('hidden', !S.booking);
        var len = bookingLen();
        $('#smva-ob-booking-len').text(fmt(T.bookingLength, len.slot_minutes, len.buffer_minutes));
        $('#smva-ob-booking-where').text(S.booking ? fmt(T.bookingWhere, city(S.tz)) : '');
    }
    $('#smva-ob-booking').on('click', function() { S.booking = !S.booking; renderBooking(); });

    function nextBooking() {
        if (S.booking === !!D.current.booking && !S.booking) { go(5); return; }
        busy(true);
        post('smva_booking_get_config').done(function(res) {
            if (!res.success) { busy(false); error((res.data && res.data.message) || T.failed); return; }
            var cfg = res.data.booking_config || {};
            // Only what this step shows changes. Hours stay as they are: a
            // site that never set them gets the backend's Monday to Friday,
            // 9 to 5, which is exactly what the step promised.
            if (S.booking && !D.current.booking) {
                var len = bookingLen();
                cfg.slot_minutes = len.slot_minutes;
                cfg.buffer_minutes = len.buffer_minutes;
            }
            if (S.booking && D.current.address) {
                cfg.meeting_type = 'in_person';
                cfg.location = D.current.address;
            }
            post('smva_booking_save_config', { booking_enabled: S.booking ? '1' : '0', booking_config: JSON.stringify(cfg) })
                .done(function(r2) {
                    if (!r2.success) { busy(false); error(((r2.data && r2.data.message) || T.failed) + (r2.data && r2.data.details ? ' (' + r2.data.details + ')' : '')); return; }
                    D.current.booking = S.booking;
                    go(5);
                }).fail(function() { busy(false); error(T.connection); });
        }).fail(function() { busy(false); error(T.connection); });
    }

    // ── 5: Privacy ──────────────────────────────────────────────────────────
    function renderPrivacy() {
        var p = preset();
        setSwitch($('#smva-ob-audio'), S.audio);
        $('#smva-ob-audio-hint').text(p && p.private ? T.audioPrivate : T.audioNormal);
        $('#smva-ob-notice').text(S.audio ? T.noticeOn : T.noticeOff);
    }
    $('#smva-ob-audio').on('click', function() { S.audio = !S.audio; renderPrivacy(); });
    function nextPrivacy() {
        busy(true);
        post('smva_save_settings', { smva_record_audio: S.audio ? '1' : '0' }).done(function(res) {
            if (!res.success) { busy(false); error((res.data && res.data.message) || T.failed); return; }
            go(6);
        }).fail(function() { busy(false); error(T.connection); });
    }

    // ── 6: Try it ───────────────────────────────────────────────────────────
    function renderTry() {
        var $f = $('#smva-ob-try');
        // Reloaded each visit, so it always shows what was just saved.
        $f.attr('src', D.tryUrl + (D.tryUrl.indexOf('?') === -1 ? '?' : '&') + '_=' + Date.now());
    }
    function nextTry() {
        busy(true);
        post('smva_onboarding_progress', { done: 1 }).always(function() { S.step = DONE; render(); });
    }

    // ── Done ────────────────────────────────────────────────────────────────
    function renderDone() {
        $('#smva-ob-try').attr('src', 'about:blank');
        var p = preset();
        var v = (D.voices || []).filter(function(x) { return x.id === S.voice; })[0];
        var rows = [
            [$ob.find('.smva-ob-nav li[data-step="0"] span:last').text(), p ? p.label : T.notSet],
            [$ob.find('.smva-ob-nav li[data-step="2"] span:last').text(), city(S.tz)],
            [$ob.find('.smva-ob-nav li[data-step="3"] span:last').text(), S.skipped[3] ? T.skipped : (v ? v.label : S.voice)],
            [$ob.find('.smva-ob-nav li[data-step="4"] span:last').text(), S.booking ? T.on : T.off],
            [$ob.find('.smva-ob-nav li[data-step="5"] span:last').text(), S.audio ? T.noticeOn : T.noticeOff]
        ];
        $('#smva-ob-summary').html(rows.map(function(r) {
            return '<div><p class="smva-ob-muted">' + esc(r[0]) + '</p><p class="smva-ob-strong">' + esc(r[1]) + '</p></div>';
        }).join(''));
    }

    // ── Navigation ──────────────────────────────────────────────────────────
    var NEXT = { 0: nextType, 1: nextTrain, 2: nextWhere, 3: nextVoice, 4: nextBooking, 5: nextPrivacy, 6: nextTry };
    $('#smva-ob-next').on('click', function() { if (!S.busy) NEXT[S.step](); });
    $('#smva-ob-skip').on('click', function() { if (S.busy) return; stopAudio(); S.skipped[S.step] = true; go(S.step + 1); });
    $('#smva-ob-back').on('click', function() {
        if (S.busy) return;
        stopAudio();
        if (S.step === 0 && S.reviewing) { S.reviewing = false; render(); return; }
        if (S.step > 0) go(S.step - 1);
    });

    function open() {
        if (S.step === DONE) S.step = 0;
        $ob.show();
        render();
    }
    function close(dismiss) {
        stopAudio();
        $('#smva-ob-try').attr('src', 'about:blank');
        $ob.hide();
        if (dismiss) post('smva_onboarding_progress', { dismissed: 1 });
    }
    $('#smva-ob-close').on('click', function() { close(true); });
    $('#smva-ob-finish').on('click', function() { close(false); window.location.reload(); });
    $(document).on('keydown', function(e) { if (e.key === 'Escape' && $ob.is(':visible') && S.step !== DONE) close(true); });
    $(document).on('click', '#smva-ob-open', function(e) { e.preventDefault(); open(); });

    if (D.autoOpen) open();
});
