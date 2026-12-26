/**
 * Translate a message written in English in this file. PHP supplies the
 * translations, keyed by the English text, in smvaAdmin.strings (see
 * includes/admin-js-strings.php); anything missing there stays English.
 * A new message used here must be added to that file to be translatable.
 */
function smvaNoEmoji(s) { return String(s).replace(/^[\u2600-\u27BF\uFE0F\u{1F300}-\u{1FAFF}\s]+/u, ''); }
function smvaS(text) {
    var table = (window.smvaAdmin && window.smvaAdmin.strings) || {};
    return Object.prototype.hasOwnProperty.call(table, text) && table[text] ? table[text] : text;
}

/* StudioMeta Voice AI - Admin JS */
jQuery(function($) {

    // The settings pages are rendered from a copy of what the backend last
    // said, so they appear at once. Each one carries a marker (.smva-sync)
    // with a hash of what it was rendered from. Here, after the page is on
    // screen, the backend is asked for the current data:
    //   - same hash: the page is right, saving is switched on;
    //   - different: the copy was stale, so the page reloads from the new one
    //     (unless the owner has started typing, who is told instead);
    //   - no answer: the page says so and saving stays off, because saving a
    //     stale or empty form would overwrite the agent's real settings.
    // Once the owner has clicked through to another page, an answer that
    // arrives late must not reload this one out from under that click.
    var smvaLeaving = false;
    window.addEventListener('beforeunload', function () { smvaLeaving = true; });

    $('.smva-sync').each(function () {
        var $n = $(this);
        var kind = $n.attr('data-kind');
        var rendered = String($n.attr('data-hash') || '');
        var hasCopy = $n.attr('data-has-copy') === '1';
        var locks = $n.attr('data-lock') === '1';
        var scope = $n.attr('data-scope');
        var $root = scope ? $(scope) : $n.parent();
        var which = scope
            ? 'button'
            : 'button[type=submit], button[id*="save"], #smva-train-apply, #smva-auto-train-open, #smva-optimize-btn, #smva-add-tool-btn, #smva-kb-upload-btn, #smva-infodoc-add';
        var $locked = $();
        var touched = false;
        var reloadKey = 'smva_sync_reload_' + kind;

        function lock() {
            if (!locks) return;
            $locked = $locked.add($root.find(which).filter(':enabled').prop('disabled', true).attr('title', $n.attr('data-locked-title') || ''));
        }
        function unlock() {
            $locked.prop('disabled', false).removeAttr('title');
            $locked = $();
        }
        function say(type, title, text, retry, reload) {
            $n.removeClass('notice-info notice-error notice-warning smva-load-failed').addClass('notice-' + type);
            if (type === 'error') $n.addClass('smva-load-failed');
            $n.find('.smva-sync-title').text(title || '');
            $n.find('.smva-sync-text').text(text || '');
            $n.find('.smva-sync-retry').prop('hidden', !retry);
            $n.find('.smva-sync-reload').prop('hidden', !reload);
            $n.prop('hidden', false);
        }
        function failed() {
            say('error', $n.attr('data-failed-title'), $n.attr('data-failed'), true, false);
            lock();
        }
        function reloadedJustNow() {
            try { return (Date.now() - parseInt(sessionStorage.getItem(reloadKey) || '0', 10)) < 10000; } catch (e) { return false; }
        }
        function check(force) {
            if (hasCopy) $n.prop('hidden', true); else say('info', '', $n.attr('data-loading'), false, false);
            $.post(smvaAdmin.ajaxUrl, { action: 'smva_backend_sync', nonce: smvaAdmin.nonce, kind: kind, force: force ? 1 : 0 })
                .done(function (res) {
                    if (smvaLeaving) return;
                    if (!res || !res.success || !res.data || !res.data.hash) { failed(); return; }
                    // What is on screen is what the backend holds, or we have
                    // only just reloaded for it and reloading again cannot help.
                    if (String(res.data.hash) === rendered || reloadedJustNow()) {
                        $n.prop('hidden', true);
                        unlock();
                        return;
                    }
                    if (touched) {
                        say('warning', '', $n.attr('data-changed'), false, true);
                        return;
                    }
                    try { sessionStorage.setItem(reloadKey, String(Date.now())); } catch (e) {}
                    window.location.reload();
                })
                .fail(failed);
        }

        $root.on('input change', 'input, textarea, select', function () { touched = true; });
        $n.on('click', '.smva-sync-retry', function () { check(true); });
        $n.on('click', '.smva-sync-reload', function (e) { e.preventDefault(); window.location.reload(); });
        lock();
        check(false);
    });

  function smvaLimStep(id, step) {
    var el = document.getElementById(id);
    if (!el) return;
    var val = parseInt(el.value) || 0;
    var min = parseInt(el.min) || 0;
    var max = parseInt(el.max) || 9999;
    el.value = Math.min(max, Math.max(min, val + step));
  }
  window.smvaLimStep = smvaLimStep;

    window.SMVAAdminDebug = window.SMVAAdminDebug || {};
    window.SMVAAdminDebug.version = '1.3.59';
    window.SMVAAdminDebug.context = 'wp-admin';
    window.SMVAAdminDebug.loadedAt = Date.now();
    window.SMVAAdminDebug.hasAdminConfig = !!window.smvaAdmin;

    var nonce = window.smvaAdmin ? window.smvaAdmin.nonce : '';

    function showLoading(msg) {
        $('#smva-agent-loading').show();
        $('#smva-loading-text').text(msg || smvaS('Processing...'));
        $('#smva-agent-msg').text('').css('color','');
    }
    function hideLoading() {
        $('#smva-agent-loading').hide();
    }
    var ajaxUrl = window.smvaAdmin ? window.smvaAdmin.ajaxUrl : '';
    window.SMVAAdminDebug.ajaxUrl = ajaxUrl;
    window.SMVAAdminDebug.hasNonce = !!nonce;

    // ── License Activation (with confirm-replace flow) ─────────────────────
    function performActivation(key, confirmReplace) {
        var $btn = $('#smva-activate-btn').text(smvaS('Activating...')).prop('disabled', true);
        var $msg = $('#smva-license-msg').removeClass('smva-msg-success smva-msg-error').hide();

        var payload = {
            action: 'smva_activate_license',
            nonce: nonce,
            license_key: key
        };
        if (confirmReplace) payload.confirm_replace = '1';

        $.post(ajaxUrl, payload)
            .done(function(res) {
                if (res.success) {
                    // Backend asks for confirmation (license active elsewhere)
                    if (res.data && res.data.needs_confirmation) {
                        showReplaceConfirmDialog(key, res.data);
                        $btn.text(smvaAdmin.i18n.activate).prop('disabled', false);
                        return;
                    }
                    // Normal success
                    $msg.addClass('smva-msg-success').text(res.data.message).show();
                    if (res.data.reload) setTimeout(function() { location.reload(); }, 1200);
                } else {
                    var errData = res.data || {};
                    $msg.addClass('smva-msg-error').text(errData.message || smvaS('Error')).show();
                    $btn.text(smvaAdmin.i18n.activate).prop('disabled', false);
                }
            })
            .fail(function() {
                $msg.addClass('smva-msg-error').text(smvaAdmin.i18n.connectionError).show();
                $btn.text(smvaAdmin.i18n.activate).prop('disabled', false);
            });
    }

    $('#smva-activate-btn').on('click', function() {
        var key = $('#smva-license-input').val().trim();
        if (!key) return;
        performActivation(key, false);
    });


    $('#smva-start-trial-btn').on('click', function() {
        var $btn = $(this).text(smvaS('Starting trial...')).prop('disabled', true);
        var $msg = $('#smva-trial-msg').removeClass('smva-msg-success smva-msg-error').hide();
        $.post(ajaxUrl, { action: 'smva_start_trial', nonce: nonce })
            .done(function(res) {
                if (res.success) {
                    $msg.addClass('smva-msg-success').text((res.data && res.data.message) || smvaS('Trial activated.')).show();
                    if (res.data && res.data.reload) setTimeout(function() { location.reload(); }, 1000);
                } else {
                    var errData = res.data || {};
                    $msg.addClass('smva-msg-error').text(errData.message || smvaS('Could not start trial.')).show();
                    $btn.text(smvaAdmin.i18n.startFreeTrial).prop('disabled', false);
                }
            })
            .fail(function() {
                $msg.addClass('smva-msg-error').text(smvaAdmin.i18n.connectionError).show();
                $btn.text(smvaAdmin.i18n.startFreeTrial).prop('disabled', false);
            });
    });

    // ── Dialog: Confirm replacing other site ─────────────────────────────
    function showReplaceConfirmDialog(key, data) {
        var currentSite = data.current_active_site || 'another site';
        var html = ''
            + '<div class="smva-modal-overlay" id="smva-replace-modal">'
            + '<div class="smva-modal">'
            +   '<h3 style="margin:0 0 12px;font-size:18px">⚠ License is in use elsewhere</h3>'
            +   '<p style="font-size:14px;color:#374151;margin:0 0 12px">'
            +     smvaS('This license is currently active on:')
            +   '</p>'
            +   '<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:10px 14px;margin-bottom:16px;font-family:monospace;font-size:13px;color:#111827;word-break:break-all">'
            +     esc(currentSite)
            +   '</div>'
            +   '<p style="font-size:13px;color:#6b7280;margin:0 0 8px">'
            +     'Activating here will <strong>deactivate the widget on that site</strong>. '
            +     smvaS('The agent settings on this site will start blank.')
            +   '</p>'
            +   '<p style="font-size:12px;color:#9ca3af;margin:0 0 20px">'
            +     smvaS('If you need the widget on multiple sites, please purchase additional licenses at ')
            +     '<a href="' + esc(window.smvaAdmin.pricingUrl || 'https://studiometa.io/pricing/') + '" target="_blank">studiometa.io/pricing</a>.'
            +   '</p>'
            +   '<div style="display:flex;gap:8px;justify-content:flex-end">'
            +     '<button type="button" id="smva-cancel-replace" class="smva-btn">' + smvaS('Cancel') + '</button>'
            +     '<button type="button" id="smva-confirm-replace" class="smva-btn smva-btn-danger" style="background:#dc2626;color:#fff;border-color:#dc2626">' + smvaS('Yes, deactivate other site') + '</button>'
            +   '</div>'
            + '</div></div>';

        $('body').append(html);

        $('#smva-cancel-replace').on('click', function() {
            $('#smva-replace-modal').remove();
        });
        $('#smva-confirm-replace').on('click', function() {
            $('#smva-replace-modal').remove();
            performActivation(key, true);
        });
    }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    $('#smva-deactivate-btn').on('click', function() {
        if (!confirm(smvaS('Remove license from this site?\n\nThis does not cancel your subscription, so you will still be billed. To cancel it, use Manage Subscription before you deactivate.\n\nThis will disconnect the AI widget. Your license key will be removed from this site — you can re-enter it anytime or use it on a different site.\n\nYour agent settings (KB, prompts, voice) are saved in the cloud and will be restored when you re-activate.'))) return;
        $.post(ajaxUrl, {action:'smva_deactivate_license', nonce:nonce}).done(function(res) { if(res.success && res.data.reload) location.reload(); });
    });

    // Refresh quota (Dashboard / License tabs)
    $(document).on('click', '#smva-refresh-quota', function() {
        var $btn = $(this).prop('disabled', true).text(smvaS('Refreshing…'));
        $.post(ajaxUrl, { action: 'smva_refresh_quota', nonce: nonce })
            .done(function(res) {
                if (!res.success || !res.data) { return; }
                var q = res.data;
                var vUsed  = parseFloat(q.voice_minutes_used  || 0);
                var vLimit = parseInt(q.voice_minutes_limit || 0, 10);
                var cUsed  = parseInt(q.chat_messages_used  || 0, 10);
                var cLimit = parseInt(q.chat_messages_limit || 0, 10);
                var vPct = vLimit > 0 ? Math.min(100, (vUsed / vLimit) * 100) : 0;
                var cPct = cLimit > 0 ? Math.min(100, (cUsed / cLimit) * 100) : 0;

                // Thresholds must match the server-side render in admin-page.php,
                // otherwise a refresh recolours a bar the page load drew differently.
                $('#smva-voice-fill').css('width', vPct + '%')
                    .removeClass('warn danger')
                    .addClass(vPct > 90 ? 'danger' : (vPct > 70 ? 'warn' : ''));
                $('#smva-chat-fill').css('width', cPct + '%')
                    .removeClass('warn danger')
                    .addClass(cPct > 90 ? 'danger' : (cPct > 70 ? 'warn' : ''));
                $('#smva-voice-num').text(vUsed.toFixed(1));
                $('#smva-voice-limit').text('of ' + vLimit);
                $('#smva-chat-num').text(cUsed);
                $('#smva-chat-limit').text('of ' + cLimit);

                // If the plan or engine changed (e.g. trial → paid), reload so the
                // badge and the voice list reflect it immediately rather than
                // staying stale until someone refreshes by hand.
                var known = window.smvaAdmin || {};
                if ((q.plan && known.plan && q.plan !== known.plan) ||
                    (q.engine && known.engine && q.engine !== known.engine)) {
                    location.reload();
                }
            })
            .always(function() { $btn.prop('disabled', false).text(smvaAdmin.i18n.refresh); });
    });

    // Auto-refresh quota every 30s on Dashboard tab
    if (/[?&]tab=dashboard/.test(window.location.search)) {
        setInterval(function() { $('#smva-refresh-quota').trigger('click'); }, 30000);
    }

    // Auto-refresh quota on page load if values appear to be zero/empty
    // Handles: (a) post-reinstall when cache is empty (b) first-load timing
    (function() {
        var $voiceNum = $('#smva-voice-num');
        var $chatNum  = $('#smva-chat-num');
        if (!$voiceNum.length || !$chatNum.length) return;

        function looksEmpty() {
            // A zero limit means the quota has not been fetched yet — the used
            // value alone is ambiguous, since 0 used is legitimate on a fresh plan.
            var vLimit = $('#smva-voice-limit').text().trim();
            var cLimit = $('#smva-chat-limit').text().trim();
            var emptyLimits = ['of 0', ''];
            return emptyLimits.indexOf(vLimit) > -1 || emptyLimits.indexOf(cLimit) > -1;
        }

        // Try 1: after 800ms (backend should be cached by now)
        if (looksEmpty()) {
            setTimeout(function() {
                $('#smva-refresh-quota').trigger('click');
                // Try 2: after 3s if still empty (backend still computing)
                setTimeout(function() {
                    if (looksEmpty()) $('#smva-refresh-quota').trigger('click');
                }, 3000);
            }, 800);
        }
    })();

    $('#smva-color-input').on('input', function() {
        $('#smva-color-val').text($(this).val());
        // The launcher previews are drawn in the chosen colour.
        var grid = document.getElementById('smva-ls-grid');
        if (grid) grid.style.setProperty('--smva-ls-c', $(this).val());
    });
    $(document).on('change', '[name=smva_widget_style]', function() {
        $('.smva-ls-card').removeClass('is-on');
        $(this).closest('.smva-ls-card').addClass('is-on');
        // The text and the opening side only apply to one-button launchers.
        var single = this.value === 'pill' || this.value === 'orb';
        $('.smva-ls-single-only').prop('hidden', !single);
    });
    // Text and background colours. Each is automatic until one is picked.
    (function () {
        var demo = document.getElementById('smva-own-demo');
        if (!demo) return;
        function rgb(hex) { var v = parseInt(hex.slice(1), 16); return [v >> 16, (v >> 8) & 255, v & 255]; }
        function lum(hex) {
            var p = rgb(hex).map(function (x) { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); });
            return 0.2126 * p[0] + 0.7152 * p[1] + 0.0722 * p[2];
        }
        function contrast(a, b) { var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
        function draw() {
            var theme = $('#smva_widget_theme').val();
            var night = theme === 'dark' || theme === 'aurora';
            var pick = function (k) { return $('[name=' + k + ']').val(); };
            var c = pick('smva_widget_color');
            var bg = pick('smva_bg_color') || (night ? '#0f172a' : '#ffffff');
            var text = pick('smva_text_color') || (contrast('#111827', bg) > contrast('#f8fafc', bg) ? '#111827' : '#f8fafc');
            var on = pick('smva_button_text_color') || '#ffffff';
            var auto = { smva_button_text_color: on, smva_bg_color: bg, smva_text_color: text };
            $('.smva-own-color').each(function () {
                var k = $(this).data('for'), v = pick(k);
                $(this).find('input[type=color]').val(v || auto[k]);
                $(this).find('.smva-color-val').text(v || $(this).data('auto'));
                $(this).find('.smva-own-reset').prop('hidden', !v);
            });
            var painted = theme === 'classic' || theme === 'gradient' || !theme;
            demo.style.cssText = '--c:' + c + ';--bg:' + bg + ';--text:' + text + ';--on:' + on + ';--hdr:' + (painted ? c : bg) + ';--hdrt:' + (painted ? on : text);
            $('#smva-own-warn').prop('hidden', contrast(text, bg) >= 4.5 && contrast(on, c) >= 3);
        }
        $(document).on('input', '.smva-own-color input[type=color]', function () {
            $('[name=' + $(this).closest('.smva-own-color').data('for') + ']').val(this.value).trigger('change');
        });
        $(document).on('click', '.smva-own-reset', function () {
            var box = $(this).closest('.smva-own-color');
            $('[name=' + box.data('for') + ']').val('').trigger('change');
            box.find('input[type=color]').trigger('focus');
        });
        $(document).on('input change', '.smva-own-value,#smva-color-input,[name=smva_widget_theme]', draw);
        draw();
    })();
    // The effect while the agent talks, shown live with a made-up voice: the
    // sliders are only useful if their result is on screen while they move.
    (function () {
        var box = document.getElementById('smva-fx-options');
        if (!box) return;
        var stage = document.getElementById('smva-fx-stage');
        var inWidget = null, onPage = null, last = 0, seen = true;
        var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        function val(name) { return $('[name=' + name + ']').val(); }
        function on(name) { return $('[name=' + name + ']').is(':checked'); }
        function look() {
            var flame = $('[name=smva_call_effect]:checked').val() === 'flame';
            $('.smva-fx-card').each(function () { $(this).toggleClass('is-on', $(this).find('input').is(':checked')); });
            var page = on('smva_flame_page');
            box.hidden = !(flame || page);
            $('#smva-fx-dark').toggle(flame);
            $(stage).find('.smva-fx-mini').toggle(flame);
            ['smva_flame_height', 'smva_flame_strength'].forEach(function (k) { $('#' + k + '_out').text(val(k) + '%'); });
            stage.classList.toggle('is-night', flame && on('smva_flame_dark'));
            stage.classList.toggle('is-page', on('smva_flame_page'));
            if (!(flame || page)) return;
            if (!inWidget && window.smvaFlame) {
                inWidget = window.smvaFlame.make(document.getElementById('smva-fx-widget'), {});
                onPage = window.smvaFlame.make(document.getElementById('smva-fx-page'), { dim: 0.7 });
                if (window.IntersectionObserver) new IntersectionObserver(function (es) { seen = es[es.length - 1].isIntersecting; }).observe(stage);
                if (!still) requestAnimationFrame(frame);
            }
            var o = { colors: val('smva_flame_colors'), brand: $('#smva-color-input').val(), height: +val('smva_flame_height'), strength: +val('smva_flame_strength') };
            [inWidget, onPage].forEach(function (f) { if (f) { f.set(o); if (still) f.draw(0.1, 1); } });
        }
        function frame(now) {
            requestAnimationFrame(frame);
            if (box.hidden || !seen || now - last < 30) return;
            var dt = (now - last) / 1000, s = now / 1000; last = now;
            var voice = Math.sin(s * 0.8) > -0.8 ? Math.max(0.12, 0.5 + 0.3 * Math.sin(s * 5.3) * Math.sin(s * 2.1) + 0.18 * Math.sin(s * 8.7)) : 0;
            if (inWidget) inWidget.draw(dt, voice);
            if (onPage && on('smva_flame_page')) onPage.draw(dt, voice);
        }
        $(document).on('input change', '[name=smva_call_effect],[name^=smva_flame_],#smva-color-input', look);
        look();
    })();
    $(document).on('change', '#smva-position-select', function() {
        $('#smva-ls-grid').attr('data-pos', $(this).val());
    });


    var smvaPreviewUtterance = null;
    var smvaPreviewAudio = null;
    var smvaPreviewSynth = window.speechSynthesis || null;

    function getSelectedVoiceMeta() {
        var $opt = $('#smva-voice-select option:selected');
        return {
            label: $opt.data('label') || $opt.val() || 'Aoede',
            tone: $opt.data('tone') || '',
            bestFor: $opt.data('best-for') || '',
            previewRate: parseFloat($opt.data('preview-rate') || 1),
            previewPitch: parseFloat($opt.data('preview-pitch') || 1)
        };
    }

    function updateVoiceMetaCard() {
        if (!$('#smva-voice-meta-card').length) return;
        var meta = getSelectedVoiceMeta();
        $('#smva-voice-meta-name').text(meta.label);
        $('#smva-voice-meta-tone').text(meta.tone);
        $('#smva-voice-meta-best').text(meta.bestFor);
    }

    function getPreviewLanguage() {
        var lang = $('[name=smva_lang]').val() || 'en';
        if (lang === 'fa') return 'fa-IR';
        if (lang === 'ar') return 'ar-SA';
        if (lang === 'fr') return 'fr-FR';
        if (lang === 'es') return 'es-ES';
        return 'en-US';
    }

    function pickBrowserVoice(lang) {
        if (!smvaPreviewSynth || !smvaPreviewSynth.getVoices) return null;
        var voices = smvaPreviewSynth.getVoices() || [];
        if (!voices.length) return null;
        var base = (lang || 'en').split('-')[0].toLowerCase();
        var exact = voices.find(function(v){ return (v.lang || '').toLowerCase() === (lang || '').toLowerCase(); });
        if (exact) return exact;
        var partial = voices.find(function(v){ return (v.lang || '').toLowerCase().indexOf(base) === 0; });
        return partial || voices[0] || null;
    }

    function setPreviewStatus(text, isError) {
        $('#smva-preview-status').text(text || '').toggleClass('is-error', !!isError);
    }

    // Pre-load browser voices at page start; Chrome delivers them async via onvoiceschanged.
    var smvaBrowserVoices = (smvaPreviewSynth && smvaPreviewSynth.getVoices) ? smvaPreviewSynth.getVoices() : [];

    function pickBrowserVoiceFromCache(lang) {
        var voices = smvaBrowserVoices;
        if (!voices || !voices.length) return null;
        var base = (lang || 'en').split('-')[0].toLowerCase();
        var exact = voices.find(function(v){ return (v.lang || '').toLowerCase() === (lang || '').toLowerCase(); });
        if (exact) return exact;
        var partial = voices.find(function(v){ return (v.lang || '').toLowerCase().indexOf(base) === 0; });
        return partial || voices[0] || null;
    }

    function loadBrowserVoices(callback) {
        if (!smvaPreviewSynth || !smvaPreviewSynth.getVoices) {
            callback([]);
            return;
        }
        var voices = smvaPreviewSynth.getVoices() || [];
        if (voices.length) {
            callback(voices);
            return;
        }
        // Voices not ready yet — poll until available (async load in Chrome/Firefox)
        var tries = 0;
        function poll() {
            var v = smvaPreviewSynth.getVoices() || [];
            if (v.length || tries >= 20) {
                callback(v);
                return;
            }
            tries += 1;
            setTimeout(poll, 150);
        }
        poll();
    }

    function stopGreetingPreview() {
        if (smvaPreviewAudio) {
            smvaPreviewAudio.pause();
            smvaPreviewAudio = null;
        }
        if (smvaPreviewSynth && smvaPreviewSynth.speaking) {
            smvaPreviewSynth.cancel();
        }
        smvaPreviewUtterance = null;
        $('#smva-preview-greeting-btn').prop('disabled', false).text(smvaS('▶ Preview Greeting'));
        $('#smva-stop-preview-btn').hide();
    }

    function startGreetingPreview() {
        var $input = $('#smva-first-message');
        var text = ($input.val() || $input.attr('placeholder') || '').trim();
        if (!text) {
            setPreviewStatus(smvaS('Enter a Voice Greeting first.'), true);
            return;
        }

        var meta = getSelectedVoiceMeta();
        var voiceId = $('#smva-voice-select').val() || 'Aoede';

        // Stop any ongoing playback
        if (smvaPreviewAudio) {
            smvaPreviewAudio.pause();
            smvaPreviewAudio = null;
        }

        setPreviewStatus(smvaS('Loading preview...'), false);
        $('#smva-preview-greeting-btn').prop('disabled', true).text(smvaS('Loading...'));
        $('#smva-stop-preview-btn').hide();

        // Played straight from a same-origin URL rather than fetched into a
        // blob: URL first, for the same reason as the call recordings: blob:
        // is not 'self', so a site whose Content-Security-Policy omits
        // media-src — it then falls back to default-src 'self' — has the
        // preview blocked outright, failing instantly and looking like broken
        // audio. An admin-ajax URL is same-origin and every such policy
        // already permits it.
        var previewUrl = window.smvaAdmin.ajaxUrl +
            (window.smvaAdmin.ajaxUrl.indexOf('?') === -1 ? '?' : '&') +
            'action=smva_tts_preview' +
            '&nonce=' + encodeURIComponent(window.smvaAdmin.nonce) +
            '&voice_id=' + encodeURIComponent(voiceId) +
            '&text=' + encodeURIComponent(text) +
            // Defeats any caching of a previous voice or wording; the endpoint
            // is generated fresh each time and cheap to re-request.
            '&_=' + Date.now();

        var audio = new Audio(previewUrl);
        smvaPreviewAudio = audio;

        var resetPreviewButton = function() {
            smvaPreviewAudio = null;
            $('#smva-preview-greeting-btn').prop('disabled', false).text(smvaS('▶ Preview Greeting'));
            $('#smva-stop-preview-btn').hide();
        };

        audio.onplay = function() {
            $('#smva-preview-greeting-btn').prop('disabled', true).text(smvaS('Playing...'));
            $('#smva-stop-preview-btn').show();
            setPreviewStatus(smvaS('Previewing ') + meta.label + ' — ' + meta.tone + '.', false);
        };
        audio.onended = function() {
            resetPreviewButton();
            setPreviewStatus(smvaS('Preview finished.'), false);
        };
        audio.onerror = function() {
            resetPreviewButton();
            // The endpoint answers with JSON on failure, so ask it what went
            // wrong rather than guessing. Only on failure — the happy path
            // stays a single request.
            fetch(previewUrl, { credentials: 'same-origin', cache: 'no-store' })
                .then(function(r) { return r.text(); })
                .then(function(body) {
                    var message = smvaS('Preview could not be played.');
                    try {
                        var parsed = JSON.parse(body);
                        if (parsed && parsed.data && parsed.data.message) {
                            message = smvaS('Preview failed: ') + parsed.data.message;
                        }
                    } catch (e) {
                        // Not JSON, so the response was audio the browser
                        // refused. On a site with a strict policy that is
                        // almost always the policy itself.
                        message = smvaS('Preview could not be played. If this site sets a Content-Security-Policy, it needs "media-src \'self\'".');
                    }
                    setPreviewStatus(message, true);
                })
                .catch(function() {
                    setPreviewStatus(smvaS('Preview could not be played.'), true);
                });
        };

        audio.play().catch(function(err) {
            resetPreviewButton();
            setPreviewStatus(smvaS('Playback blocked by browser: ') + err.message, true);
        });
    }

    // The voices as cards with a face each. The select stays the field that
    // is saved and that everything else reads; the cards only drive it.
    var smvaAccent = '';
    function voiceAccent(option) {
        var found = /\(([^)]+)\)\s*$/.exec($(option).data('label') || '');
        return found ? found[1] : '';
    }
    function renderVoiceGrid() {
        var $grid = $('#smva-voice-grid'), $select = $('#smva-voice-select');
        if (!$grid.length || !window.smvaFaces) return;
        var gender = $('.smva-gender-btn.active').data('gender') || $select.find('option:selected').data('gender') || 'f';
        var $mine = $select.find('option').filter(function() { return $(this).data('gender') === gender; });
        var accents = [];
        $mine.each(function() { var a = voiceAccent(this); if (a && accents.indexOf(a) === -1) accents.push(a); });
        if (accents.indexOf(smvaAccent) === -1 && smvaAccent !== '-') smvaAccent = '';

        var $chips = $('#smva-voice-accents').empty().prop('hidden', !accents.length);
        if (accents.length) {
            [['', $chips.data('all')], ['-', $chips.data('classic')]].concat(accents.map(function(a) { return [a, a]; })).forEach(function(chip) {
                $('<button type="button" class="smva-voice-chip"></button>').text(chip[1])
                    .attr({ 'data-accent': chip[0], 'aria-pressed': chip[0] === smvaAccent }).appendTo($chips);
            });
        }

        $grid.empty().prop('hidden', false);
        $mine.each(function() {
            var accent = voiceAccent(this);
            if (smvaAccent && (smvaAccent === '-' ? accent !== '' : accent !== smvaAccent)) return;
            var id = this.value, name = String($(this).data('label') || id).replace(/\s*\([^)]*\)\s*$/, '');
            var $card = $('<div class="smva-voice-card"></div>').attr('data-voice', id).toggleClass('is-on', id === $select.val());
            $('<button type="button" class="smva-voice-pick"></button>').attr('aria-pressed', id === $select.val())
                .html(window.smvaFaces.html(id, gender))
                .append($('<strong></strong>').text(name), $('<small></small>').text(accent || $(this).data('tone') || ''))
                .appendTo($card);
            $('<button type="button" class="smva-voice-hear">▶</button>').attr('aria-label', $grid.data('listen') + ' ' + name).appendTo($card);
            $grid.append($card);
        });
        $select.addClass('smva-visually-hidden').attr('tabindex', '-1');
    }
    function chooseVoice(id) {
        $('#smva-voice-select').val(id).trigger('change');
        $('#smva-voice-grid .smva-voice-card').each(function() {
            var on = $(this).attr('data-voice') === id;
            $(this).toggleClass('is-on', on).find('.smva-voice-pick').attr('aria-pressed', on);
        });
    }
    $('#smva-voice-grid').on('click', '.smva-voice-pick', function() {
        chooseVoice($(this).parent().attr('data-voice'));
    }).on('click', '.smva-voice-hear', function() {
        // Hearing a voice selects it: what is heard is what Save would keep.
        chooseVoice($(this).parent().attr('data-voice'));
        $('#smva-voice-sample-btn').trigger('click');
    });
    $('#smva-voice-accents').on('click', '.smva-voice-chip', function() {
        smvaAccent = String($(this).data('accent'));
        renderVoiceGrid();
    });
    // After the gender tabs have moved the choice to their side.
    $(document).on('click', '.smva-gender-btn', function() { setTimeout(renderVoiceGrid, 0); });
    $(renderVoiceGrid);

    if ($('#smva-voice-select').length) {
        updateVoiceMetaCard();
        $('#smva-voice-select').on('change', function() {
            updateVoiceMetaCard();
            setPreviewStatus('', false);
        });
    }
    // Listen to a voice: its recorded sample, so going through the whole list
    // costs nothing. Preview Greeting below speaks the owner's own words.
    $('#smva-voice-sample-btn').on('click', function() {
        stopGreetingPreview();
        var sample = smvaPreviewAudio = new Audio(window.smvaAdmin.ajaxUrl +
            (window.smvaAdmin.ajaxUrl.indexOf('?') === -1 ? '?' : '&') +
            'action=smva_tts_preview&sample=1&ver=' + encodeURIComponent(window.smvaAdmin.voicePhotos.ver) +
            '&nonce=' + encodeURIComponent(window.smvaAdmin.nonce) +
            '&voice_id=' + encodeURIComponent($('#smva-voice-select').val() || 'Aoede') +
            '&text=' + encodeURIComponent('Hi, thanks for calling! How can I help you today?'));
        setPreviewStatus(smvaS('Loading preview...'), false);
        sample.onplaying = function() { if (smvaPreviewAudio === sample) setPreviewStatus(smvaS('Playing...'), false); };
        sample.onended = function() { if (smvaPreviewAudio === sample) { smvaPreviewAudio = null; setPreviewStatus('', false); } };
        sample.onerror = function() { if (smvaPreviewAudio === sample) { smvaPreviewAudio = null; setPreviewStatus(smvaS('Error'), true); } };
        sample.play().catch(function() {});
    });
    $(window).on('beforeunload', stopGreetingPreview);
    $('#smva-preview-greeting-btn').on('click', startGreetingPreview);
    $('#smva-stop-preview-btn').on('click', function() {
        stopGreetingPreview();
        setPreviewStatus(smvaS('Preview stopped.'), false);
    });
    if (smvaPreviewSynth && smvaPreviewSynth.onvoiceschanged !== undefined) {
        smvaPreviewSynth.onvoiceschanged = function() {
            smvaBrowserVoices = smvaPreviewSynth.getVoices() || [];
            updateVoiceMetaCard();
        };
    }

    window.smvaSelectStyle = function(val) {
        $('[name=response_style]').each(function() {
            this.checked = this.value === val;
            $(this).closest('label').css('border-color', this.value === val ? '#2563eb' : '#e5e7eb');
        });
    };

    // Save Agent — never sends agent_tools, only Automation tab manages tools
    $('#smva-agent-form').on('submit', function(e) {
        e.preventDefault();
        var $btn = $(this).find('button[type=submit]').prop('disabled', true).text(smvaAdmin.i18n.saving);
        var $msg = $('#smva-agent-msg').text('').css('color', '');
        $.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_save_agent',
            nonce: window.smvaAdmin.nonce,
            agent_name: $('[name=agent_name]').val(),
            first_message: $('[name=first_message]').val(),
            smva_greeting: $('[name=smva_greeting]').val(),
            system_prompt_b64: btoa(unescape(encodeURIComponent($('[name=system_prompt]').val()||''))),
            knowledge_base_b64: btoa(unescape(encodeURIComponent($('[name=knowledge_base]').val()||''))),
            language: $('[name=language]').val(),
            voice_id: $('[name=voice_id]').val(),
            response_style: $('[name=response_style]:checked').val(),
            agent_timezone: $('[name=agent_timezone]').val(),
            smva_suggested_questions: $('[name=smva_suggested_questions]').val()
        }).done(function(res) {
            if (res.success) $msg.text(res.data && res.data.message ? res.data.message : smvaS('Saved')).css('color', '#059669');
            else $msg.text(res.data && res.data.message ? res.data.message : smvaS('Error')).css('color', '#dc2626');
        }).fail(function() { $msg.text(smvaAdmin.i18n.connectionError).css('color', '#dc2626'); })
        .always(function() {
            $btn.prop('disabled', false).text('Save & Sync Agent');
            setTimeout(function() { $msg.text('').css('color', ''); }, 4000);
            // The lists on this form are stored by WordPress, not by the agent.
            // Afterwards, not alongside: both may record the spoken invitation.
            if ($('#smva-nav-links').length) smvaSaveNav();
            if ($('#smva-workflow-buttons').length) {
                $.post(window.smvaAdmin.ajaxUrl, {action: 'smva_save_settings', nonce: window.smvaAdmin.nonce, smva_workflow_buttons: $('#smva-workflow-buttons').val()});
            }
        });
    });

    // Save Voice: only the voice and its greeting, so trying another voice does
    // not send the knowledge base along.
    $('#smva-save-voice-btn').on('click', function() {
        var $btn = $(this).prop('disabled', true);
        var $msg = $('#smva-voice-msg').text(smvaAdmin.i18n.saving).css('color', '');
        $.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_save_agent',
            nonce: window.smvaAdmin.nonce,
            voice_id: $('[name=voice_id]').val(),
            first_message: $('[name=first_message]').val(),
            smva_greeting: $('[name=smva_greeting]').val()
        }).done(function(res) {
            $msg.text(res.success ? smvaS('Saved!') : ((res.data && res.data.message) || smvaS('Error'))).css('color', res.success ? '#059669' : '#dc2626');
        }).fail(function() { $msg.text(smvaAdmin.i18n.connectionError).css('color', '#dc2626'); })
        .always(function() { $btn.prop('disabled', false); });
    });

    // Save General Settings — never sends agent_tools
    $('#smva-settings-form').on('submit', function(e) {
        e.preventDefault();
        var $btn = $(this).find('button[type=submit]').prop('disabled', true).text(smvaAdmin.i18n.saving);
        var $msg = $('#smva-save-msg').text('').css('color', '');

        // Collect extra languages
        var extraLangs = [];
        $('input[name="smva_extra_langs[]"]:checked').each(function() {
            extraLangs.push($(this).val());
        });

        // Save agent identity fields (no agent_tools). The voice is saved on My
        // Agent: sent from here, side by side with the request below, the two
        // could each record the invitation and keep the one in the old voice.
        var agentSave = $.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_save_agent',
            nonce: window.smvaAdmin.nonce,
            agent_name: $('[name=agent_name]').val(),
            agent_timezone: $('[name=agent_timezone]').val(),
            response_style: $('[name=response_style]:checked').val(),
            extra_langs: JSON.stringify(extraLangs),
        });

        // Save WordPress settings
        $.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_save_settings',
            nonce: window.smvaAdmin.nonce,
            smva_lang: $('[name=smva_lang]').val(),
            smva_business_name: $('[name=smva_business_name]').val(),
            smva_business_phone: $('[name=smva_business_phone]').val(),
            smva_business_type: $('[name=smva_business_type]').val(),
            smva_extra_langs: JSON.stringify(extraLangs),
        }).then(function(res) {
            // Both halves have to land before this says Saved.
            return res && res.success ? agentSave : res;
        }).done(function(res) {
            $msg.text(res.success ? smvaS('Saved!') : ((res.data && res.data.message) || smvaS('Error'))).css('color', res.success ? '#059669' : '#dc2626');
        }).fail(function() { $msg.text(smvaAdmin.i18n.connectionError).css('color', '#dc2626'); })
        .always(function(res) { $btn.prop('disabled', false).text(smvaAdmin.i18n.saveGeneralSettings); setTimeout(function() { $msg.text(''); }, res && res.success === false ? 10000 : 3000); });
    });

    // Widget settings save themselves. There is no Save button: a change is sent
    // once it has stopped changing for a moment. The form is compared as a whole
    // rather than listening to each field, because several are filled in by
    // scripts (theme cards, the logo picker, the +/- steppers) and a script
    // setting a value fires no event.
    (function () {
        var $form = $('#smva-widget-form');
        if (!$form.length) return;
        var $msg = $('#smva-widget-save-msg');
        var $retry = $('#smva-widget-retry');
        var lastSaved, lastSeen, settleTimer = null, hideTimer = null, inFlight = false, again = false;
        var $inviteOn = $('input[type=checkbox][name=smva_spoken_invite]'), $inviteText = $('[name=smva_invite_text]');
        var $inviteBtn = $('#smva-invite-play'), $inviteStatus = $('#smva-invite-status'), playInvite = false;

        function sayInvite(text, color) { $inviteStatus.text(text).css('color', color || ''); }

        function payload() {
            return {
                action: 'smva_save_settings',
                nonce: window.smvaAdmin.nonce,
                smva_widget_color: $('[name=smva_widget_color]').val(),
                smva_button_text_color: $('[name=smva_button_text_color]').val(),
                smva_bg_color: $('[name=smva_bg_color]').val(),
                smva_text_color: $('[name=smva_text_color]').val(),
                smva_widget_style: $('[name=smva_widget_style]:checked').val(),
                smva_widget_position: $('[name=smva_widget_position]').val(),
                smva_default_tab: $('[name=smva_default_tab]').val(),
                smva_pill_text: $('[name=smva_pill_text]').val(),
                smva_display_mode: $('[name=smva_display_mode]').val(),
                smva_tease_sound: $('input[type=checkbox][name=smva_tease_sound]').is(':checked') ? '1' : '0',
                smva_call_effect: $('[name=smva_call_effect]:checked').val(),
                smva_flame_height: $('[name=smva_flame_height]').val(),
                smva_flame_strength: $('[name=smva_flame_strength]').val(),
                smva_flame_colors: $('[name=smva_flame_colors]').val(),
                smva_flame_dark: $('[name=smva_flame_dark]').is(':checked') ? '1' : '0',
                smva_flame_page: $('[name=smva_flame_page]').is(':checked') ? '1' : '0',
                smva_chat_speech: $('input[type=checkbox][name=smva_chat_speech]').is(':checked') ? '1' : '0',
                smva_chat_speech_default: $('input[type=checkbox][name=smva_chat_speech_default]').is(':checked') ? '1' : '0',
                smva_spoken_invite: $('input[type=checkbox][name=smva_spoken_invite]').is(':checked') ? '1' : '0',
                smva_invite_text: $('[name=smva_invite_text]').val(),
                smva_voice_enabled: $('[name=smva_voice_enabled]').is(':checked') ? '1' : '0',
                smva_chat_enabled: $('[name=smva_chat_enabled]').is(':checked') ? '1' : '0',
                smva_max_call_duration: $('[name=smva_max_call_duration]').val(),
                smva_silence_timeout: $('[name=smva_silence_timeout]').val(),
                smva_call_cooldown: $('[name=smva_call_cooldown]').val(),
                smva_widget_theme: $('#smva_widget_theme').val(),
                smva_agent_logo: $('[name=smva_agent_logo]').val(),
                smva_lazy_load_widget: $('[name=smva_lazy_load_widget]').is(':checked') ? '1' : '0',
                smva_debug_events: $('[name=smva_debug_events]').is(':checked') ? '1' : '0',
                // Neither was posted before, so the Recording Notice switch never
                // saved — the server side had been ready for it all along.
                smva_record_audio: $('[name=smva_record_audio]').is(':checked') ? '1' : '0',
                smva_recording_notice: $('[name=smva_recording_notice]').is(':checked') ? '1' : '0',
                smva_workflow_buttons: $('[name=smva_workflow_buttons]').val()
            };
        }
        function snapshot() { return JSON.stringify(payload()); }
        function unsaved() { return inFlight || snapshot() !== lastSaved; }

        function say(text, color, keepMs) {
            clearTimeout(hideTimer);
            $msg.text(text).css('color', color || '');
            if (keepMs) hideTimer = setTimeout(function () { $msg.text('').css('color', ''); }, keepMs);
        }

        function save() {
            clearTimeout(settleTimer);
            if (inFlight) { again = true; return; }
            var sent = snapshot();
            if (sent === lastSaved) return;
            inFlight = true;
            $retry.hide();
            say(smvaAdmin.i18n.saving);
            if (playInvite) sayInvite(smvaS('Recording…'));
            $.post(window.smvaAdmin.ajaxUrl, JSON.parse(sent)).done(function (res) {
                if (!res || !res.success) {
                    say((res && res.data && res.data.message) || smvaS('Error'), '#dc2626');
                    $retry.show();
                    return;
                }
                lastSaved = sent;
                say(smvaS('Saved!'), '#059669', 3000);
                // The settings are saved either way; a failed recording only means
                // the invitation is not said until the next save records it.
                var invite = res.data && res.data.invite;
                if (invite) {
                    var $audio = $('#smva-invite-audio');
                    if (invite.url) { if ($audio.attr('src') !== invite.url) $audio.attr('src', invite.url); $audio.show(); }
                    else { $audio.hide(); }
                    if (invite.error) sayInvite(invite.error, '#b45309');
                    else sayInvite(invite.url ? smvaS('Recorded. Visitors will hear it.') : '', '#059669');
                    if (playInvite && invite.url && !again) { playInvite = false; $audio[0].play().catch(function () {}); }
                    if (invite.error) say(smvaS('Saved!') + ' ' + invite.error, '#b45309', 10000);
                }
            }).fail(function () {
                say(smvaAdmin.i18n.connectionError, '#dc2626');
                if (playInvite) sayInvite(smvaAdmin.i18n.connectionError, '#dc2626');
                $retry.show();
            }).always(function () {
                inFlight = false;
                if (again) { again = false; save(); }
                else playInvite = false;
            });
        }

        lastSaved = lastSeen = snapshot();
        // Fields that must be valid before they are worth sending: half-typed
        // JSON in the quick buttons box is waited out rather than saved.
        function sendable() {
            var raw = $('[name=smva_workflow_buttons]').val();
            if (raw) { try { JSON.parse(raw); } catch (e) { return false; } }
            return true;
        }
        setInterval(function () {
            var now = snapshot();
            if (now === lastSeen) return;
            lastSeen = now;
            clearTimeout(settleTimer);
            if (now === lastSaved) return;
            settleTimer = setTimeout(function () { if (sendable()) save(); }, 900);
        }, 500);

        // Recording happens by itself on every save that needs it. The button is
        // for hearing it: it saves what is typed first, so what plays is what
        // visitors will get, and it retries a recording that failed.
        $inviteBtn.on('click', function () {
            playInvite = true;
            lastSaved = null;
            save();
        });
        function inviteReady() { $inviteBtn.prop('disabled', !$inviteOn.is(':checked')); }
        $inviteOn.on('change', inviteReady);
        inviteReady();
        // What was recorded is not what is typed any more.
        $inviteText.on('input', function () { sayInvite(''); });

        $retry.on('click', save);
        // Enter in a text field submits the form: save now instead of waiting.
        $form.on('submit', function (e) { e.preventDefault(); save(); });
        // Leaving with a change not yet sent is the one way this could lose data.
        window.addEventListener('beforeunload', function (e) {
            if (!unsaved()) return;
            e.preventDefault();
            e.returnValue = '';
        });
    })();

    // (the old "Crawl automatically, no page picking" button was removed —
    // "Select Pages to Train From" below now covers both cases: it asks for
    // a URL, then always lets you pick which of its pages to use.)

    // Save Lead Notification Settings (Leads tab)
    $('#smva-leads-settings-form').on('submit', function(e) {
        e.preventDefault();
        var $btn = $(this).find('button[type=submit]').prop('disabled', true).text(smvaAdmin.i18n.saving);
        var $msg = $('#smva-leads-settings-msg').text('').css('color', '');
        $.post(ajaxUrl, {
            action: 'smva_save_settings',
            nonce: nonce,
            smva_lead_email_notify: $('[name=smva_lead_email_notify]').is(':checked') ? '1' : '0',
            smva_lead_email_to: $('[name=smva_lead_email_to]').val()
        }).done(function(res) {
            $msg.text(res.success ? smvaS('Saved!') : smvaS('Error')).css('color', res.success ? '#059669' : '#dc2626');
        }).fail(function() { $msg.text(smvaAdmin.i18n.connectionError).css('color', '#dc2626'); })
        .always(function() { $btn.prop('disabled', false).text(smvaAdmin.i18n.saveNotificationSettings); setTimeout(function() { $msg.text(''); }, 3000); });
    });

    // (the standalone KB page picker that used to live here was removed —
    // the Train My Agent wizard's own URL+picker step is now the one place
    // to import from a URL and pick specific pages.)

    // Optimize
    $('#smva-optimize-btn').on('click', function() {
        var $btn = $(this);
        var $msg = $('#smva-agent-msg');
        var sp = $('[name=system_prompt]').val();
        var kb = $('[name=knowledge_base]').val();
        if (!sp && !kb) { $msg.text(smvaS('Enter system prompt or KB first.')).css('color', '#dc2626'); return; }
        $btn.prop('disabled', true).text(smvaNoEmoji(smvaS('✨ Optimizing...')));
        showLoading(smvaS('AI is analyzing and improving your system prompt and knowledge base...'));
        $.post(window.smvaAdmin.ajaxUrl, {action:'smva_optimize_agent', nonce:window.smvaAdmin.nonce, system_prompt_b64:btoa(unescape(encodeURIComponent(sp||''))), knowledge_base_b64:btoa(unescape(encodeURIComponent(kb||'')))})
        .done(function(res) {
            if (res.success) {
                if (res.data.system_prompt) $('[name=system_prompt]').val(res.data.system_prompt);
                if (res.data.knowledge_base) $('[name=knowledge_base]').val(res.data.knowledge_base);
                $msg.text(smvaS('Optimized!')).css('color', '#059669');
            } else $msg.text(smvaS('Error: ') + (res.data && res.data.message ? res.data.message : smvaS('Failed'))).css('color', '#dc2626');
        }).fail(function() { hideLoading(); $msg.text(smvaAdmin.i18n.connectionError).css('color', '#dc2626'); })
        .always(function() { hideLoading(); $btn.prop('disabled', false).text(smvaNoEmoji(smvaS('✨ Optimize System Prompt & KB'))); setTimeout(function() { $msg.text('').css('color', ''); }, 6000); });
    });

    // ── Auto-train Wizard ──────────────────────────────────────────────
    var trainResult = {};

    function smvaShowTrainStep(step) {
        $('#smva-train-step0, #smva-train-step1, #smva-train-step2, #smva-train-step3').hide();
        $('#smva-train-step' + step).show();
    }

    function smvaFmt(text) {
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return text.replace(/%d|%s/g, function() { return args[i++]; });
    }

    function smvaTrainUpdatePagesCount() {
        var n = $('#smva-train-pages-list input[type=checkbox]:checked').length;
        var max = window.smvaAdmin.trainMaxPages, over = n > max;
        $('#smva-train-pages-count').css('color', over ? '#dc2626' : '#6b7280')
            .text(over ? smvaFmt(smvaS('%d ticked. Up to %d pages can be used.'), n, max) : smvaFmt(smvaS('%d ticked'), n));
        $('#smva-train-pages-continue').prop('disabled', n === 0 || over);
        $('#smva-train-tick-all').toggle($('.smva-train-page-item').length > 1);
    }

    $('#smva-train-tick-all').on('click', function() {
        var $boxes = $('.smva-train-page-item');
        $boxes.prop('checked', $boxes.filter(':checked').length < $boxes.length);
        smvaTrainUpdatePagesCount();
    });

    var smvaTrainDiscoveredUrls = [];

    // Individual blog posts, the blog index, and category/tag archives all
    // change constantly and rarely make good evergreen training content —
    // default those off so the admin has to opt in rather than opt out.
    // `type` comes from which WP sitemap (post-sitemap, page-sitemap, ...)
    // the URL was found in; the path check is a fallback for when no
    // sitemap was available (that path always tags items 'page').
    function smvaTrainIsOffByDefault(item) {
        if (item.type === 'post' || item.type === 'category' || item.type === 'post_tag') return true;
        var t = (item.title || '').replace(/^\/+/, '');
        return t === 'blog' || /^blog\//.test(t) || /^category\//.test(t);
    }

    function smvaTrainRenderPagesList(items) {
        var html = '';
        (items || []).forEach(function(item, i) {
            var onByDefault = !smvaTrainIsOffByDefault(item);
            html += '<label style="display:flex;align-items:center;gap:8px;font-size:13px;color:#374151;cursor:pointer;padding:6px 9px;background:#fff;border:1px solid #e2e8f0;border-radius:7px;margin-bottom:5px">';
            html += '<input type="checkbox" class="smva-train-page-item" value="' + i + '"' + (onByDefault ? ' checked' : '') + ' style="width:15px;height:15px;cursor:pointer;flex:none"> ';
            html += '<span style="flex:1;word-break:break-all">' + $('<div>').text(item.title).html() + '</span></label>';
        });
        $('#smva-train-pages-list').html(html || '<p style="font-size:13px;color:#9ca3af;margin:0">' + smvaS('No pages found.') + '</p>');
        smvaTrainUpdatePagesCount();
    }

    $(document).on('change', '.smva-train-page-item', smvaTrainUpdatePagesCount);

    $('#smva-auto-train-open').on('click', function() {
        trainResult = {};
        smvaShowTrainStep(0);
        $('#smva-train-modal').css('display', 'flex');
        $('#smva-train-pages-error').hide();
        $('#smva-train-pages-list').empty();
        $('#smva-train-pages-count').text('');
        $('#smva-train-tick-all').hide();
        smvaTrainDiscoveredUrls = [];
        $('#smva-train-pages-continue').prop('disabled', true);
    });

    $('#smva-train-find-pages-btn').on('click', function() {
        var url = $('#smva-train-pages-url').val().trim();
        if (!url) { $('#smva-train-pages-error').text(smvaS('Enter a website URL first.')).show(); return; }

        var $btn = $(this).prop('disabled', true).text(smvaS('Finding...'));
        $('#smva-train-pages-error').hide();
        $('#smva-train-pages-list').empty();
        $('#smva-train-pages-loading').show();
        $('#smva-train-pages-count').text('');

        $.post(window.smvaAdmin.ajaxUrl, {action: 'smva_discover_urls', nonce: window.smvaAdmin.nonce, site_url_b64: btoa(unescape(encodeURIComponent(url)))})
        .done(function(res) {
            if (res.success && res.data && res.data.items) {
                smvaTrainDiscoveredUrls = res.data.items;
                smvaTrainRenderPagesList(smvaTrainDiscoveredUrls);
                if (res.data.more) $('#smva-train-pages-error').text(smvaFmt(smvaS('This site has more pages than can be listed. The first %d are shown.'), res.data.items.length)).show();
            } else {
                smvaTrainDiscoveredUrls = [];
                $('#smva-train-pages-error').text(res.data && res.data.message ? res.data.message : smvaS('Could not find pages at that URL.')).show();
            }
        })
        .fail(function() { $('#smva-train-pages-error').text(smvaAdmin.i18n.connectionError).show(); })
        .always(function() { $('#smva-train-pages-loading').hide(); $btn.prop('disabled', false).text(smvaS('Find Pages')); });
    });

    // Read the ticked pages (see assets/train.js), then show what was written
    // from them. Nothing the agent uses changes until Apply.
    $('#smva-train-pages-continue').on('click', function() {
        var urls = $('#smva-train-pages-list input.smva-train-page-item:checked').map(function() {
            var item = smvaTrainDiscoveredUrls[parseInt($(this).val(), 10)];
            return item ? item.url : null;
        }).get().filter(Boolean);
        if (!urls.length) return;

        smvaShowTrainStep(2);
        $('#smva-train-pages-error').hide();
        window.smvaTrain(urls, {
            // The owner's current prompt is not sent: training replaces it, and
            // a stale one would drag old wording along. The business type's
            // starter is, so the result keeps that industry's framing.
            starter: window.smvaAdmin.starterPrompt,
            onProgress: function(done, total) {
                $('#smva-train-progress-bar').css('width', (5 + 85 * done / total) + '%');
                $('#smva-train-progress-text').text(done < total
                    ? smvaFmt(smvaS('Read %d of %d pages'), done, total)
                    : smvaS('Writing the summary and preparing the pages for search...'));
            }
        }).then(function(result) {
            trainResult = result;
            $('#smva-train-result-prompt').val(result.system_prompt);
            $('#smva-train-result-kb').val(result.knowledge_base);
            $('#smva-train-pages-info').text(smvaFmt(smvaS('Learned from %d pages.'), result.pages));

            var $failed = $('#smva-train-failed').toggle(result.failed.length > 0).empty();
            if (result.failed.length) {
                $failed.append($('<div>').text(smvaFmt(smvaS('Pages that could not be read and were left out: %d'), result.failed.length)));
                result.failed.forEach(function(u) { $failed.append($('<div dir="ltr" style="word-break:break-all">').text(u)); });
            }

            var html = '';
            result.suggested_questions.forEach(function(q, i) {
                html += '<label style="display:flex;align-items:center;gap:8px;font-size:13px;color:#374151;cursor:pointer;padding:8px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px">';
                html += '<input type="checkbox" checked data-q="' + i + '" style="width:16px;height:16px;cursor:pointer"> ';
                html += '<span>' + $('<div>').text(q).html() + '</span></label>';
            });
            $('#smva-train-result-questions').html(html || '<p style="font-size:13px;color:#9ca3af">' + smvaS('Could not generate suggestions — edit them by hand below.') + '</p>');
            $('#smva-train-error').hide();
            smvaShowTrainStep(3);
        }).catch(function(e) {
            smvaShowTrainStep(0);
            $('#smva-train-pages-error').text(e.message).show();
        });
    });

    $('#smva-train-cancel0, #smva-train-cancel3').on('click', function() {
        $('#smva-train-modal').hide();
    });

    $('#smva-train-modal').on('click', function(e) {
        if ($(e.target).is('#smva-train-modal')) $(this).hide();
    });

    $('#smva-train-apply').on('click', function() {
        var $btn = $(this).prop('disabled', true).text(smvaAdmin.i18n.saving);
        window.smvaTrain.activate(trainResult.run_id).then(function() {
            $('[name=system_prompt]').val($('#smva-train-result-prompt').val());
            $('[name=knowledge_base]').val($('#smva-train-result-kb').val());
            var qs = $('#smva-train-result-questions input[type=checkbox]:checked').map(function() {
                return trainResult.suggested_questions[$(this).data('q')];
            }).get();
            if (qs.length) $('[name=smva_suggested_questions]').val(qs.join('\n'));
            $('#smva-agent-form').trigger('submit');
            $('#smva-train-modal').hide();
            smvaShowSearchablePages();
        }).catch(function(e) {
            $('#smva-train-error').text(e.message).show();
        }).then(function() { $btn.prop('disabled', false).text(smvaS('✓ Apply & Save')); });
    });

    // The pages the agent can search, under the knowledge base.
    function smvaShowSearchablePages() {
        var $box = $('#smva-searchable-pages');
        if (!$box.length) return;
        $.post(window.smvaAdmin.ajaxUrl, { action: 'smva_train_status', nonce: window.smvaAdmin.nonce }).done(function(res) {
            var n = res.success ? res.data.pages : 0;
            $box.toggle(n > 0).find('span').text(smvaFmt(smvaS('Your agent also searches %d pages of your website for details (trained %s).'), n, n ? res.data.date : ''));
        });
    }
    smvaShowSearchablePages();
    $('#smva-searchable-pages button').on('click', function() {
        if (!confirm(smvaS('Stop using these pages? The agent will only know what is in the knowledge base below, until you train it again.'))) return;
        var $b = $(this).prop('disabled', true);
        $.post(window.smvaAdmin.ajaxUrl, { action: 'smva_train_clear', nonce: window.smvaAdmin.nonce }).done(function(res) {
            if (res.success) $('#smva-searchable-pages').hide();
            else alert(res.data.message);
        }).fail(function() { alert(smvaAdmin.i18n.connectionError); }).always(function() { $b.prop('disabled', false); });
    });

    // Webhook
    $('#smva-save-webhook-btn').on('click', function() {
        var $btn = $(this).prop('disabled', true).text(smvaAdmin.i18n.saving);
        var $msg = $('#smva-webhook-msg').text('').css('color', '');
        $.post(window.smvaAdmin.ajaxUrl, {action:'smva_save_agent', nonce:window.smvaAdmin.nonce, webhook_url:$('#smva-webhook-url').val()})
        .done(function(res) { $msg.text(res.success ? smvaS('Saved!') : smvaS('Error')).css('color', res.success ? '#059669' : '#dc2626'); })
        .fail(function() { $msg.text(smvaAdmin.i18n.connectionError).css('color', '#dc2626'); })
        .always(function() { $btn.prop('disabled', false).text(smvaAdmin.i18n.saveWebhookUrl); setTimeout(function() { $msg.text(''); }, 3000); });
    });

    // Quick Action Buttons (option key smva_workflow_buttons is unchanged — only the admin-facing label was renamed)
    $('#smva-save-workflow-buttons-btn').on('click', function() {
        var $btn = $(this).prop('disabled', true).text(smvaAdmin.i18n.saving);
        var $msg = $('#smva-workflow-buttons-msg').text('').css('color', '');
        $.post(window.smvaAdmin.ajaxUrl, {action:'smva_save_settings', nonce:window.smvaAdmin.nonce, smva_workflow_buttons:$('#smva-workflow-buttons').val()})
        .done(function(res) { $msg.text(res.success ? smvaS('Saved!') : smvaS('Error')).css('color', res.success ? '#059669' : '#dc2626'); })
        .fail(function() { $msg.text(smvaAdmin.i18n.connectionError).css('color', '#dc2626'); })
        .always(function() { $btn.prop('disabled', false).text(smvaAdmin.i18n.saveQuickActionButtons); setTimeout(function() { $msg.text(''); }, 3000); });
    });

    // Business type picker. Pick a type, see each change it would make next
    // to what the site has now, tick what to apply. The server recomputes the
    // list on apply, so only the ticked keys travel, never the values.
    (function() {
        var $modal = $('#smva-preset-modal');
        if (!$modal.length) return;
        // .smva-admin-wrap is its own stacking context (z-index:1), which
        // would keep this overlay under the WordPress menu however high its
        // own z-index is.
        $modal.appendTo(document.body);
        var i18n = smvaAdmin.i18n;
        var $title = $('#smva-preset-title'), $sub = $('#smva-preset-sub');
        var $apply = $('#smva-preset-apply'), $err = $('#smva-preset-error');
        var chosen = '', done = false;

        function showPick(type) {
            done = false;
            $title.text($title.data('pick-title'));
            $sub.show();
            $('#smva-preset-step-review').hide();
            $('#smva-preset-step-pick').show();
            $modal.find('input[name=smva_preset_type]').prop('checked', false)
                .filter(function() { return this.value === type; }).prop('checked', true);
            $('#smva-preset-continue').prop('disabled', !type);
        }

        function column(head, value, isNew) {
            var $col = $('<span class="smva-preset-col">').toggleClass('is-new', !!isNew)
                .append($('<span class="smva-preset-col-h">').text(head));
            if ($.isArray(value)) {
                var $list = $('<span class="smva-preset-list">');
                value.forEach(function(v) { $list.append($('<span>').text(v)); });
                $col.append(value.length ? $list : $('<span>').text(i18n.presetNone));
            } else {
                $col.append($('<span class="smva-preset-text">').text(value || i18n.presetNone));
            }
            return $col;
        }

        function refreshApplyLabel() {
            var n = $('#smva-preset-changes input:checked').length;
            $apply.text(n ? i18n.presetApplyN.replace('%d', n) : i18n.presetSaveOnly);
        }

        function showReview(type) {
            chosen = type;
            done = false;
            $sub.hide();
            $('#smva-preset-step-pick').hide();
            $('#smva-preset-step-review').show();
            $('#smva-preset-review-body').hide();
            $('#smva-preset-loading').text(i18n.presetChecking).show();
            $err.hide().removeClass('is-warning');
            $apply.prop('disabled', true).text(i18n.presetSaveOnly);

            $.post(smvaAdmin.ajaxUrl, {action: 'smva_business_preset_preview', nonce: smvaAdmin.nonce, business_type: type})
            .done(function(res) {
                $('#smva-preset-loading').hide();
                if (!res.success) {
                    $err.text((res.data && res.data.message) || i18n.rqError).show();
                    return;
                }
                var d = res.data;
                $title.text(i18n.presetReviewTitle.replace('%s', d.label));
                $('#smva-preset-rules').text(d.rules || '').toggle(!!d.rules);
                var $list = $('#smva-preset-changes').empty();
                d.changes.forEach(function(c) {
                    var $body = $('<span class="smva-preset-change-body">')
                        .append($('<span class="smva-preset-change-label">').text(c.label));
                    if (c.customized) $body.append($('<span class="smva-preset-yours">').text(i18n.presetYours));
                    $body.append($('<span class="smva-preset-diff">')
                        .append(column(i18n.presetNow, c.from, false))
                        .append(column(i18n.presetNew, c.to, true)));
                    if (c.note) $body.append($('<span class="smva-preset-note">').text(c.note));
                    $list.append($('<label class="smva-preset-change">')
                        .append($('<input type="checkbox">').val(c.key).prop('checked', !c.customized))
                        .append($body));
                });
                if (!d.changes.length) $list.append($('<p class="smva-preset-lead">').text(i18n.presetMatches));
                $('#smva-preset-review-body').show();
                $apply.prop('disabled', false);
                refreshApplyLabel();
            })
            .fail(function() {
                $('#smva-preset-loading').hide();
                $err.text(i18n.connectionError).show();
            });
        }

        function open(type, review) {
            $modal.show();
            if (review && type) showReview(type); else showPick(type);
        }

        function close() { $modal.hide(); }

        $(document).on('click', '[data-smva-preset-open]', function(e) {
            e.preventDefault();
            open($(this).attr('data-smva-preset-open') || '', false);
        });
        $(document).on('click', '[data-smva-preset-open-select]', function(e) {
            e.preventDefault();
            var type = $('#smva-business-type-select').val() || '';
            open(type, !!type);
        });
        $('#smva-business-type-select').on('change', function() {
            $('#smva-business-type-rules').text($(this).find('option:selected').attr('data-rules') || '');
        });

        $modal.on('click', '[data-smva-preset-close]', close);
        $modal.on('click', function(e) { if (e.target === this) close(); });
        $(document).on('keydown', function(e) { if (e.key === 'Escape' && $modal.is(':visible')) close(); });

        $modal.on('change', 'input[name=smva_preset_type]', function() {
            $('#smva-preset-continue').prop('disabled', false);
        });
        $('#smva-preset-continue').on('click', function() {
            var type = $modal.find('input[name=smva_preset_type]:checked').val();
            if (type) showReview(type);
        });
        $('#smva-preset-back').on('click', function() { showPick(chosen); });
        $modal.on('change', '#smva-preset-changes input', refreshApplyLabel);

        // The wizard's step and Train My Agent's starter both come from the
        // saved type, so the page is reloaded rather than patched — except on
        // General, where a reload would throw away whatever else the owner has
        // typed into that form.
        function finish() {
            var $select = $('#smva-business-type-select');
            if (!$select.length) {
                $apply.prop('disabled', true).text(i18n.presetDone);
                window.location.reload();
                return;
            }
            $select.find('option[value=""]').remove();
            $select.val(chosen).trigger('change');
            close();
        }

        $apply.on('click', function() {
            if (done) { finish(); return; }
            var items = $('#smva-preset-changes input:checked').map(function() { return this.value; }).get();
            $apply.prop('disabled', true).text(i18n.saving);
            $err.hide().removeClass('is-warning');
            $.post(smvaAdmin.ajaxUrl, {action: 'smva_business_preset_apply', nonce: smvaAdmin.nonce, business_type: chosen, items: items})
            .done(function(res) {
                if (!res.success) {
                    $err.text((res.data && res.data.message) || i18n.rqError).show();
                    $apply.prop('disabled', false);
                    refreshApplyLabel();
                    return;
                }
                if (res.data.warning) {
                    done = true;
                    $err.addClass('is-warning').text(res.data.warning).show();
                    $apply.prop('disabled', false).text(i18n.presetOk);
                } else {
                    finish();
                }
            })
            .fail(function() {
                $err.text(i18n.connectionError).show();
                $apply.prop('disabled', false);
                refreshApplyLabel();
            });
        });
    })();

    // Smart Navigation links
    function smvaNavMessage(text, colour) {
        $('#smva-nav-links-msg').text(text).css('color', colour || '');
    }

    // Shows the list as it was stored. A line that could not be saved stays in
    // the box, named, until the owner has mended it.
    function smvaNavShow(text, warning, done) {
        if (warning) return smvaNavMessage(warning, '#dc2626');
        $('#smva-nav-links').val(text);
        smvaNavMessage(done, '#059669');
        setTimeout(function () { smvaNavMessage(''); }, 4000);
    }

    function smvaSaveNav() {
        var sent = $('#smva-nav-links').val();
        return $.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_save_settings',
            nonce: window.smvaAdmin.nonce,
            smva_nav_links: sent,
            smva_nav_enabled: $('#smva-nav-enabled').is(':checked') ? '1' : '0',
            smva_nav_auto: $('#smva-nav-auto').is(':checked') ? '1' : '0'
        }).done(function (res) {
            if (!res.success || !res.data.nav) return smvaNavMessage(smvaS('Error'), '#dc2626');
            // Typed on while it was saving: leave the box alone.
            if ($('#smva-nav-links').val() !== sent) return smvaNavMessage(smvaS('Saved!'), '#059669');
            smvaNavShow(res.data.nav.text, res.data.nav.warning, smvaS('Saved!'));
        }).fail(function () { smvaNavMessage(smvaAdmin.i18n.connectionError, '#dc2626'); });
    }

    $('#smva-save-nav-links-btn').on('click', function() {
        var $btn = $(this).prop('disabled', true).text(smvaAdmin.i18n.saving);
        smvaNavMessage('');
        smvaSaveNav().always(function() { $btn.prop('disabled', false).text(smvaAdmin.i18n.saveNavLinks); });
    });

    $('#smva-nav-discover-btn').on('click', function() {
        var $btn = $(this).prop('disabled', true);
        smvaNavMessage(smvaAdmin.i18n.saving);
        $.post(window.smvaAdmin.ajaxUrl, {action: 'smva_nav_discover', nonce: window.smvaAdmin.nonce, smva_nav_links: $('#smva-nav-links').val()})
        .done(function (res) {
            if (!res.success) return smvaNavMessage((res.data && res.data.message) || smvaS('Error'), '#dc2626');
            $('#smva-nav-links').val(res.data.text);
            smvaNavMessage(res.data.warning || res.data.message, res.data.warning ? '#dc2626' : '#059669');
        })
        .fail(function () { smvaNavMessage(smvaAdmin.i18n.connectionError, '#dc2626'); })
        .always(function () { $btn.prop('disabled', false); });
    });

    // Tools
    var toolsList = [];
    try { toolsList = JSON.parse($('#smva-tools-json').val() || '[]'); } catch(e) { toolsList = []; }
    if (toolsList.length && $('#smva-tools-list').length) renderTools();

    window.smvaRemoveTool = function(idx) { toolsList.splice(idx, 1); renderTools(); };

    function renderTools() {
        $('#smva-tools-json').val(JSON.stringify(toolsList));
        var html = '';
        if (!toolsList.length) {
            html = '<p style="color:#9ca3af;font-size:13px;text-align:center;padding:16px 0">' + smvaS('No tools defined yet.') + '</p>';
        } else {
            for (var i = 0; i < toolsList.length; i++) {
                var t = toolsList[i];
                html += '<div style="background:#f9fafb;border-radius:8px;padding:12px;margin-bottom:8px">';
                html += '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">';
                html += '<code style="font-size:13px;font-weight:600">' + t.name + '</code>';
                html += '<div style="display:flex;gap:6px">';
                html += '<button type="button" class="smva-btn" style="padding:4px 10px;font-size:12px;flex:none;background:#e0f2fe;color:#0369a1" onclick="smvaEditTool(' + i + ')">' + smvaS('Edit') + '</button>';
                html += '<button type="button" class="smva-btn smva-btn-danger" style="padding:4px 10px;font-size:12px;flex:none" onclick="smvaRemoveTool(' + i + ')">' + smvaS('Remove') + '</button>';
                html += '</div>';
                html += '</div><div style="font-size:12px;color:#6b7280">' + (t.description || '') + '</div></div>';
            }
        }
        $('#smva-tools-list').html(html);
    }

    // Tool Modal
    var editParams = [];

    window.smvaRemoveParam = function(idx) { editParams.splice(idx, 1); renderParams(); };

    function renderParams() {
        var html = '';
        if (!editParams.length) {
            html = '<p style="color:#9ca3af;font-size:12px;margin:0">' + smvaS('No parameters yet.') + '</p>';
        } else {
            for (var i = 0; i < editParams.length; i++) {
                var p = editParams[i];
                html += '<div style="display:flex;gap:8px;margin-bottom:6px;align-items:center">';
                html += '<input type="text" class="smva-input param-name" style="flex:2" placeholder="param_name" data-i="' + i + '" value="' + (p.name || '') + '">';
                html += '<select class="smva-select param-type" style="flex:1" data-i="' + i + '">';
                html += '<option value="string"' + (p.type === 'string' ? ' selected' : '') + '>string</option>';
                html += '<option value="number"' + (p.type === 'number' ? ' selected' : '') + '>number</option>';
                html += '<option value="boolean"' + (p.type === 'boolean' ? ' selected' : '') + '>boolean</option>';
                html += '</select>';
                html += '<button type="button" style="background:none;border:none;color:#dc2626;cursor:pointer;font-size:18px" onclick="smvaRemoveParam(' + i + ')">x</button>';
                html += '</div>';
            }
        }
        $('#smva-params-list').html(html);
    }

    $(document).on('change', '.param-name', function() { var i = parseInt($(this).data('i')); if(editParams[i]) editParams[i].name = $(this).val(); });
    $(document).on('change', '.param-type', function() { var i = parseInt($(this).data('i')); if(editParams[i]) editParams[i].type = $(this).val(); });

    var editIndex = -1;

    window.smvaEditTool = function(idx) {
        editIndex = idx;
        var t = toolsList[idx];
        $('#smva-tool-name').val(t.name || '');
        $('#smva-tool-desc').val(t.description || '');
        $('#smva-tool-thinking').val(t.thinking_message || '');
        editParams = [];
        if (t.parameters && t.parameters.properties) {
            var req = t.parameters.required || [];
            $.each(t.parameters.properties, function(pname, pval) {
                editParams.push({name: pname, type: pval.type || 'string'});
            });
        }
        renderParams();
        $('#smva-save-tool-btn').text(smvaAdmin.i18n.updateTool);
        $('#smva-tool-modal').css('display', 'flex');
    };

    $('#smva-add-tool-btn').on('click', function() {
        editIndex = -1;
        $('#smva-save-tool-btn').text(smvaAdmin.i18n.saveTool);
        editParams = [];
        $('#smva-tool-name, #smva-tool-desc, #smva-tool-thinking').val('');
        renderParams();
        $('#smva-tool-modal').css('display', 'flex');
    });

    $('#smva-cancel-tool-btn').on('click', function() { editIndex=-1; $('#smva-save-tool-btn').text(smvaAdmin.i18n.saveTool); $('#smva-tool-modal').css('display', 'none'); });
    $('#smva-tool-modal').on('click', function(e) { if (e.target === this) $('#smva-tool-modal').css('display', 'none'); });

    $('#smva-add-param-btn').on('click', function() { editParams.push({name:'', type:'string'}); renderParams(); });

    $('#smva-save-tool-btn').on('click', function() {
        var name = $('#smva-tool-name').val().trim().replace(/\s+/g, '_').toLowerCase();
        var desc = $('#smva-tool-desc').val().trim();
        var thinking = $('#smva-tool-thinking').val().trim();
        if (!name) { alert(smvaS('Tool name required')); return; }
        // Read current values from DOM
        $('#smva-params-list .param-name').each(function() { var i=parseInt($(this).data('i')); if(editParams[i]) editParams[i].name=$(this).val(); });
        $('#smva-params-list .param-type').each(function() { var i=parseInt($(this).data('i')); if(editParams[i]) editParams[i].type=$(this).val(); });
        var props = {}, req = [];
        for (var i = 0; i < editParams.length; i++) {
            var p = editParams[i];
            if (p.name) { props[p.name] = {type: p.type || 'string'}; req.push(p.name); }
        }
        var toolData = {name:name, description:desc, thinking_message:thinking||'Let me check...', parameters:{type:'object', properties:props, required:req}};
        if (editIndex >= 0) { toolsList[editIndex] = toolData; }
        else { toolsList.push(toolData); }
        editIndex = -1;
        renderTools();
        $('#smva-tool-modal').css('display', 'none');
    });


    // ── Upgrade Modal ────────────────────────────────────────────────────

    var smvaPlansCache = null;

    function smvaOpenUpgradeModal() {
        jQuery('#smva-upgrade-modal').show();
        if (smvaPlansCache) return;

        // Load plans via WordPress AJAX (avoids CORS)
        jQuery.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_get_plans',
            nonce: window.smvaAdmin.nonce,
        }).done(function(res) {
            if (res.success && res.data && res.data.plans) {
                smvaPlansCache = res.data.plans;
                smvaRenderPlans(res.data.plans);
            } else {
                jQuery('#smva-plans-grid').html('<div style="grid-column:1/-1;text-align:center;padding:20px;color:#dc2626">' + smvaS('Could not load plans. Please try again.') + '</div>');
            }
        }).fail(function() {
            jQuery('#smva-plans-grid').html('<div style="grid-column:1/-1;text-align:center;padding:20px;color:#dc2626">' + smvaS('Could not load plans. Please try again.') + '</div>');
        });
    }

    function smvaRenderPlans(plans) {
        var planDesigns = {
            voice_starter:  { icon: 'mic', color: '#2563eb', bg: '#eff6ff' },
            voice_pro:      { icon: 'mic', color: '#1d4ed8', bg: '#dbeafe', popular: false },
            chat_starter:   { icon: 'chat', color: '#059669', bg: '#ecfdf5' },
            chat_pro:       { icon: 'chat', color: '#047857', bg: '#d1fae5' },
            bundle_starter: { icon: 'zap', color: '#7c3aed', bg: '#f5f3ff' },
            bundle_pro:     { icon: 'zap', color: '#6d28d9', bg: '#ede9fe', popular: true },
            voice_premium:    { icon: 'gem', color: '#0e7490', bg: '#ecfeff' },
            voice_enterprise: { icon: 'crown', color: '#b45309', bg: '#fffbeb' },
        };

        var html = '';
        plans.forEach(function(plan) {
            var d = planDesigns[plan.id] || { icon: 'box', color: '#374151', bg: '#f9fafb' };
            var minutesRow = plan.minutes > 0
                ? '<div style="font-size:12px;color:#475569;margin-bottom:4px"><i class="smva-ico smva-ico-mic" aria-hidden="true"></i> ' + plan.minutes + ' voice minutes/mo</div>'
                : '';
            var popular = d.popular
                ? '<div style="font-size:10px;font-weight:700;background:' + d.color + ';color:#fff;padding:2px 8px;border-radius:99px;display:inline-block;margin-bottom:8px;letter-spacing:.05em">MOST POPULAR</div>'
                : '';

            html += '<div style="border:' + (d.popular ? '2px solid ' + d.color : '1.5px solid #e2e8f0') + ';border-radius:12px;padding:16px;background:#fff;display:flex;flex-direction:column;gap:4px;cursor:pointer;transition:box-shadow .15s" class="smva-plan-card" data-plan="' + plan.id + '">';
            html += popular;
            html += '<div style="font-size:22px;margin-bottom:4px;line-height:1;color:' + d.color + '"><i class="smva-ico smva-ico-' + d.icon + '" aria-hidden="true"></i></div>';
            html += '<div style="font-size:14px;font-weight:700;color:#0f172a">' + plan.label + '</div>';
            html += '<div style="font-size:22px;font-weight:800;color:' + d.color + ';margin:6px 0">$' + (plan.price_usd || plan.price_cad) + '<span style="font-size:12px;font-weight:500;color:#94a3b8"> USD/mo</span></div>';
            html += minutesRow;
            html += '<div style="font-size:12px;color:#475569;margin-bottom:8px"><i class="smva-ico smva-ico-chat" aria-hidden="true"></i> ' + plan.chat.toLocaleString() + ' chat messages/mo</div>';
            // Without this the higher tiers just look more expensive for the
            // same allowance — the engine is the whole reason for the price.
            if (plan.engine_badge && plan.engine_badge !== 'Standard') {
                html += '<div style="font-size:12px;font-weight:600;color:' + d.color + ';margin-bottom:8px"><i class="smva-ico smva-ico-sparkles" aria-hidden="true"></i> ' + plan.engine_badge + ' AI Engine</div>';
            }
            html += '<button class="smva-btn smva-btn-primary smva-plan-select-btn" data-plan="' + plan.id + '" style="width:100%;justify-content:center;margin-top:auto">' + smvaS('Select →') + '</button>';
            html += '</div>';
        });

        jQuery('#smva-plans-grid').html(html);
    }

    function smvaSelectPlan(planId) {
        var $btn = jQuery('.smva-plan-select-btn[data-plan="' + planId + '"]');
        $btn.prop('disabled', true).text(smvaS('Loading...'));

        jQuery.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_stripe_checkout',
            nonce: window.smvaAdmin.nonce,
            plan_id: planId,
            success_url: window.location.origin + window.location.pathname + '?page=smva&tab=license&upgraded=1',
            cancel_url: window.location.origin + window.location.pathname + '?page=smva&tab=license',
        }).done(function(res) {
            if (res.success && res.data && res.data.url) {
                window.location.href = res.data.url;
            } else {
                alert(smvaS('Could not start checkout. Please try again.'));
                $btn.prop('disabled', false).text(smvaAdmin.i18n.selectArrow);
            }
        }).fail(function() {
            alert(smvaS('Connection error. Please try again.'));
            $btn.prop('disabled', false).text(smvaAdmin.i18n.selectArrow);
        });
    }

    jQuery(document).on('click', '#smva-upgrade-btn', smvaOpenUpgradeModal);

    // Theme card selection
    jQuery(document).on('click', '.smva-theme-card', function() {
        var theme = jQuery(this).data('theme');
        jQuery('#smva_widget_theme').val(theme).trigger('change');
        jQuery('.smva-theme-card').each(function() {
            jQuery(this)[0].style.setProperty('border', '1.5px solid #e2e8f0', 'important');
            jQuery(this)[0].style.setProperty('background', '#fff', 'important');
            jQuery(this).find('.smva-theme-check').hide();
        });
        jQuery(this)[0].style.setProperty('border', '2px solid #2563eb', 'important');
        jQuery(this)[0].style.setProperty('background', '#eff6ff', 'important');
        jQuery(this).find('.smva-theme-check').show();
    });

    // Manage Subscription → Stripe Customer Portal
    jQuery(document).on('click', '#smva-manage-subscription-btn', function() {
        var $btn = jQuery(this).prop('disabled', true).text(smvaS('Loading...'));
        jQuery.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_manage_subscription',
            nonce: window.smvaAdmin.nonce,
            return_url: window.location.origin + window.location.pathname + '?page=smva&tab=license',
        }).done(function(res) {
            if (res.success && res.data && res.data.url) {
                window.location.href = res.data.url;
            } else {
                alert(res.data && res.data.message ? res.data.message : smvaS('Could not open subscription portal. Please try again.'));
                $btn.prop('disabled', false).text(smvaNoEmoji(smvaS('⚙️ Manage Subscription')));
            }
        }).fail(function() {
            alert(smvaS('Connection error. Please try again.'));
            $btn.prop('disabled', false).text(smvaNoEmoji(smvaS('⚙️ Manage Subscription')));
        });
    });
    jQuery('#smva-upgrade-modal-close').on('click', function() { jQuery('#smva-upgrade-modal').hide(); });
    jQuery('#smva-upgrade-modal').on('click', function(e) {
        if (jQuery(e.target).is('#smva-upgrade-modal')) jQuery('#smva-upgrade-modal').hide();
    });
    jQuery(document).on('click', '.smva-plan-select-btn', function() {
        smvaSelectPlan(jQuery(this).data('plan'));
    });

    // After successful payment, poll backend for new license key and auto-activate
    (function() {
        var params = new URLSearchParams(window.location.search);
        if (params.get('upgraded') !== '1') return;

        // Clean URL immediately
        window.history.replaceState({}, '', window.location.pathname + '?page=smva&tab=license');

        var $banner = jQuery('<div id="smva-auto-activating" style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:14px 20px;margin-bottom:16px;font-size:14px;color:#1d4ed8;font-weight:500">⏳ Payment received! Activating your license...</div>');
        jQuery('.smva-tab-content').prepend($banner);

        function checkForNewLicense() {
            jQuery.post(window.smvaAdmin.ajaxUrl, {
                action: 'smva_poll_new_license',
                nonce: window.smvaAdmin.nonce,
            }).done(function(res) {
                if (res.success && res.data && res.data.license_key) {
                    $banner.html(smvaS('⏳ Activating your new license...')).css({'background':'#eff6ff','border-color':'#bfdbfe','color':'#1d4ed8'});
                    jQuery.post(window.smvaAdmin.ajaxUrl, {
                        action: 'smva_activate_license',
                        nonce: window.smvaAdmin.nonce,
                        license_key: res.data.license_key,
                    }).done(function(r) {
                        if (r.success) {
                            $banner.html(smvaS('✅ License activated! Loading your dashboard...')).css({'background':'#d1fae5','border-color':'#6ee7b7','color':'#065f46'});
                            setTimeout(function() {
                                window.location.href = window.location.pathname + '?page=smva&tab=dashboard';
                            }, 1500);
                        } else {
                            showManualFallback(res.data.license_key);
                        }
                    }).fail(function() { showManualFallback(res.data.license_key); });
                } else {
                    // Webhook not arrived yet — try once more after 5s, then fallback
                    setTimeout(function() {
                        jQuery.post(window.smvaAdmin.ajaxUrl, {
                            action: 'smva_poll_new_license',
                            nonce: window.smvaAdmin.nonce,
                        }).done(function(res2) {
                            if (res2.success && res2.data && res2.data.license_key) {
                                checkForNewLicense(); // reuse activate logic
                            } else {
                                showEmailFallback();
                            }
                        }).fail(showEmailFallback);
                    }, 5000);
                }
            }).fail(showEmailFallback);
        }

        function showManualFallback(key) {
            $banner.html('✅ Payment successful! Your key: <strong>' + key + '</strong> — paste it below and click Upgrade.').css({'background':'#fffbeb','border-color':'#fde68a','color':'#92400e'});
            jQuery('#smva-license-input').val(key);
        }

        function showEmailFallback() {
            $banner.html(smvaS('✅ Payment successful! Your license key has been sent to your email. Paste it below and click Upgrade.')).css({'background':'#fffbeb','border-color':'#fde68a','color':'#92400e'});
        }

        // Wait 5s for webhook to arrive, then check once
        setTimeout(checkForNewLicense, 5000);
    })();

    // Language chip toggle
    $(document).on('change', '.smva-lang-chip input[type=checkbox]', function() {
        var $label = $(this).closest('.smva-lang-chip');
        $label.css('border-color', this.checked ? '#2563eb' : '#e5e7eb');
    });

    $('#smva-save-tools-btn').on('click', function() {
        var $btn = $(this).prop('disabled', true).text(smvaAdmin.i18n.saving);
        var $msg = $('#smva-tools-msg').text('').css('color', '');
        $.post(window.smvaAdmin.ajaxUrl, {
            action: 'smva_save_agent',
            nonce: window.smvaAdmin.nonce,
            agent_tools: JSON.stringify(toolsList),
            webhook_url: $('#smva-webhook-url').val(),
            agent_name: $('[name=agent_name]').val() || '',
            voice_id: $('[name=voice_id]').val() || '',
        })
        .done(function(res) { $msg.text(res.success ? smvaS('Tools saved!') : smvaS('Error')).css('color', res.success ? '#059669' : '#dc2626'); })
        .fail(function() { $msg.text(smvaAdmin.i18n.connectionError).css('color', '#dc2626'); })
        .always(function() { $btn.prop('disabled', false).text(smvaAdmin.i18n.saveSyncTools); setTimeout(function() { $msg.text(''); }, 3000); });
    });

});

/* ── Agent Logo Media Uploader ─────────────────────────────────────────────── */
(function($) {
    $(document).ready(function() {
        $('#smva-logo-upload').on('click', function(e) {
            e.preventDefault();
            var frame = wp.media({
                title: smvaS('Select Agent Logo'),
                button: { text: smvaS('Use this image') },
                multiple: false,
                library: { type: 'image' }
            });
            frame.on('select', function() {
                var attachment = frame.state().get('selection').first().toJSON();
                $('#smva_agent_logo').val(attachment.url);
                var preview = $('#smva-logo-preview');
                preview.html('<img src="' + attachment.url + '" style="width:100%;height:100%;object-fit:cover;" id="smva-logo-img" />');
                if (!$('#smva-logo-remove').length) {
                    $('#smva-logo-upload').after('<button type="button" id="smva-logo-remove" class="button" style="margin-left:6px;color:#dc2626;">' + smvaS('Remove') + '</button>');
                    bindRemove();
                }
            });
            frame.open();
        });

        function bindRemove() {
            $(document).on('click', '#smva-logo-remove', function() {
                $('#smva_agent_logo').val('');
                $('#smva-logo-preview').html('<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>');
                $(this).remove();
            });
        }
        bindRemove();
    });
}(jQuery));

/* ── Voice Summary Tab ────────────────────────────────────────────────────── */
/**
 * A localized string, falling back to the English it was written in.
 *
 * The fallback is not decoration: wp_localize_script runs only when the admin
 * script is enqueued with its data, and a stale cached admin.js paired with a
 * newer PHP (or the reverse) leaves keys missing. An undefined label here
 * would blank a field's name rather than show it untranslated, which is the
 * worse of the two failures.
 */
function tr(key, fallback) {
  var d = window.smvaAdmin && window.smvaAdmin.i18n;
  return (d && d[key]) ? d[key] : fallback;
}

(function ($) {
  'use strict';

  window.SMVAAdminDebug = window.SMVAAdminDebug || {};
  window.SMVAAdminDebug.voiceSummary = window.SMVAAdminDebug.voiceSummary || { loadedAt: Date.now() };

  var VS = { currentPage: 1, totalPages: 1, activeSession: null };
  var smvaVoiceSummaryTimezone = (window.smvaAdmin && smvaAdmin.timezone) || (Intl.DateTimeFormat().resolvedOptions().timeZone) || 'UTC';
  var smvaVoiceSummaryRangeDays = parseInt((window.smvaAdmin && smvaAdmin.dateRangeDays) || 30, 10);
  if (!smvaVoiceSummaryRangeDays || smvaVoiceSummaryRangeDays < 1) smvaVoiceSummaryRangeDays = 30;

  function smvaPad2(n) { return String(n).padStart(2, '0'); }

  function smvaDatePartsInTimezone(date, timezone) {
    try {
      var parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit'
      }).formatToParts(date);
      var out = {};
      parts.forEach(function (p) { if (p.type !== 'literal') out[p.type] = p.value; });
      return { year: out.year, month: out.month, day: out.day };
    } catch (e) {
      return { year: date.getFullYear(), month: smvaPad2(date.getMonth() + 1), day: smvaPad2(date.getDate()) };
    }
  }

  function smvaLocalDateInputValue(date) {
    var p = smvaDatePartsInTimezone(date, smvaVoiceSummaryTimezone);
    return p.year + '-' + p.month + '-' + p.day;
  }

  function smvaFormatSessionDate(rawDate) {
    if (!rawDate) return '—';
    var value = String(rawDate).trim();
    var d;

    if (/^\d+$/.test(value)) {
      var num = parseInt(value, 10);
      d = new Date(num < 100000000000 ? num * 1000 : num);
    } else {
      // Convert common MySQL UTC datetime values to ISO-ish values before parsing.
      // If the backend already sends a timezone (Z or +/-hh:mm), leave it intact.
      if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(value)) {
        value = value.replace(' ', 'T');
        if (!/[zZ]|[+-]\d{2}:?\d{2}$/.test(value)) value += 'Z';
      }
      d = new Date(value);
    }

    return d && !isNaN(d.getTime()) ? d.toLocaleString([], { timeZone: smvaVoiceSummaryTimezone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' }) : escHtml(String(rawDate));
  }

  function vsInit() {
    $('#smva-vs-search-btn').on('click', function () { VS.currentPage = 1; vsLoadSessions(); });
    $(document).on('click', '#smva-vs-modal-close', vsCloseModal);
    $('#smva-vs-modal').on('click', function (e) { if ($(e.target).is('#smva-vs-modal')) vsCloseModal(); });
    $(document).on('click', '#smva-vs-summarize-btn', vsGenerateSummary);
    var today = new Date();
    var from = new Date(today.getTime() - (smvaVoiceSummaryRangeDays * 24 * 60 * 60 * 1000));
    $('#smva-vs-date-to').val(smvaLocalDateInputValue(today));
    $('#smva-vs-date-from').val(smvaLocalDateInputValue(from));
    $('#smva-vs-timezone-label').text(smvaAdmin.i18n.timezoneLabel.replace('%s', smvaVoiceSummaryTimezone));
    $('#smva-vs-range-label').text(smvaAdmin.i18n.showingLastDays.replace('%d', smvaVoiceSummaryRangeDays));
    window.SMVAAdminDebug.voiceSummary.timezone = smvaVoiceSummaryTimezone;
    window.SMVAAdminDebug.voiceSummary.rangeDays = smvaVoiceSummaryRangeDays;
    window.SMVAAdminDebug.voiceSummary.localToday = smvaLocalDateInputValue(today);
    window.SMVAAdminDebug.voiceSummary.localDateFrom = smvaLocalDateInputValue(from);
    window.SMVAAdminDebug.voiceSummary.timezoneOffsetMinutes = today.getTimezoneOffset();
    if ($('#smva-vs-tbody').length) { vsLoadSessions(); }
  }

  function vsLoadSessions() {
    var $tbody = $('#smva-vs-tbody');
    $tbody.html('<tr><td colspan="5" style="text-align:center;padding:20px;">' + smvaS('Loading…') + '</td></tr>');
    window.SMVAAdminDebug.voiceSummary.lastRequest = {
      action: 'smva_voice_sessions',
      page_num: VS.currentPage,
      date_from: $('#smva-vs-date-from').val(),
      date_to: $('#smva-vs-date-to').val(),
      timezone: smvaVoiceSummaryTimezone,
      requestedAt: Date.now()
    };
    $.ajax({
      url: smvaAdmin.ajaxUrl,
      data: { action: 'smva_voice_sessions', nonce: smvaAdmin.nonce, page_num: VS.currentPage, date_from: $('#smva-vs-date-from').val(), date_to: $('#smva-vs-date-to').val(), timezone: smvaVoiceSummaryTimezone },
      success: function (res) {
        window.SMVAAdminDebug.voiceSummary.lastResponse = res;
        window.SMVAAdminDebug.voiceSummary.lastResponseAt = Date.now();
        if (!res.success) { $tbody.html('<tr><td colspan="5">' + escHtml(res.data || smvaS('Error')) + '</td></tr>'); return; }
        var payload = res.data || {};
        var sessions = payload.sessions || (payload.data && payload.data.sessions) || payload.items || payload.records || payload.results || payload.conversations || (Array.isArray(payload.data) ? payload.data : []) || [];
        if (!Array.isArray(sessions) && sessions && typeof sessions === 'object') { sessions = Object.keys(sessions).map(function(k){ return sessions[k]; }); }
        var pagination = payload.pagination || payload.meta || payload.paging || {};
        window.SMVAAdminDebug.voiceSummary.parsedSessionCount = sessions.length;
        window.SMVAAdminDebug.voiceSummary.parsedPagination = pagination;
        VS.totalPages = pagination.pages || 1;
        if (!sessions.length) { $tbody.html('<tr><td colspan="5" style="text-align:center;padding:20px;">' + smvaS('No sessions found for the selected date range.') + '</td></tr>'); vsBuildPagination(pagination); return; }
        var rows = '';
        // Returns the first value the backend actually sent. Unlike ||, a real 0
        // is kept, and "nothing was sent" stays distinguishable from "the value is 0".
        function smvaFirstPresent(values) {
          for (var i = 0; i < values.length; i++) {
            if (values[i] !== undefined && values[i] !== null && values[i] !== '') return values[i];
          }
          return undefined;
        }
        sessions.forEach(function (s) {
          var rawDate = s.started_at || s.created_at || s.startedAt || s.createdAt || s.timestamp || s.date || s.created || s.time || '';
          var date = smvaFormatSessionDate(rawDate);
          var durVal = smvaFirstPresent([s.duration_minutes, s.durationMinutes]);
          if (durVal === undefined) {
            var durSecs = smvaFirstPresent([s.duration_seconds, s.durationSeconds]);
            if (durSecs !== undefined) durVal = parseFloat(durSecs) / 60;
          }
          // An unknown duration must not be printed as a measured "0.0 min".
          var dur = (durVal === undefined || isNaN(parseFloat(durVal))) ? '—' : parseFloat(durVal).toFixed(1) + ' min';
          var turnsVal = smvaFirstPresent([s.turn_count, s.turns, s.message_count, s.messageCount]);
          var turns = (turnsVal === undefined) ? '—' : escHtml(String(turnsVal));
          var summaryText = s.ai_summary || s.summary || s.aiSummary || '';
          var summBadge = summaryText ? '<span style="background:#d4edda;color:#155724;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;">✓ Summary</span>' : '<span style="background:#e9ecef;color:#495057;padding:2px 8px;border-radius:10px;font-size:11px;">' + smvaS('No summary') + '</span>';
          var btns = '';
          var sid = s.session_id || s.id || s.sessionId || s.uuid || s.call_id || s.callId || '';
          var recordingUrl = s.recording_url || s.recordingUrl || s.audio_url || s.audioUrl || s.recording || s.recording_link || s.recordingLink || '';
          function smvaTruthyFlag(v) {
            return v === true || v === 1 || v === '1' || String(v).toLowerCase() === 'true' || String(v).toLowerCase() === 'yes';
          }
          var hasRecording = !!recordingUrl || smvaTruthyFlag(s.has_recording) || smvaTruthyFlag(s.hasRecording) || smvaTruthyFlag(s.recording_available) || smvaTruthyFlag(s.recordingAvailable);
          if (sid) { btns += '<button class="smva-btn smva-btn-sm smva-vs-view-btn" data-session="' + escAttr(sid) + '" data-summary="' + escAttr(summaryText) + '">' + smvaS('View') + '</button> '; }
          if (sid && hasRecording) {
            btns += '<button class="smva-btn smva-btn-sm smva-vs-play-btn" data-session="' + escAttr(sid) + '" data-recording-url="' + escAttr(recordingUrl) + '">&#9654; Play</button>';
          } else if (sid) {
            btns += '<span style="color:var(--smva-text-2);font-size:12px;">' + smvaS('No recording') + '</span>';
          }
          if (!btns) { btns = '<span style="color:#999;font-size:12px;">' + smvaS('No session id') + '</span>'; }
          rows += '<tr data-session-id="' + escAttr(sid) + '" data-raw-date="' + escAttr(rawDate) + '"><td>' + date + '</td><td>' + dur + '</td><td>' + turns + '</td><td>' + summBadge + '</td><td>' + btns + '</td></tr>';
        });
        $tbody.html(rows);
        vsBuildPagination(pagination);
        $('.smva-vs-view-btn').on('click', function () { vsOpenModal($(this).data('session'), $(this).data('summary')); });
        $('.smva-vs-play-btn').on('click', function () { vsPlayRecording($(this).data('session'), $(this).attr('data-recording-url') || ''); });
      },
      error: function (xhr, status, err) {
        window.SMVAAdminDebug.voiceSummary.lastError = { status: status, error: err, httpStatus: xhr && xhr.status, responseText: xhr && xhr.responseText, at: Date.now() };
        $tbody.html('<tr><td colspan="5">' + smvaS('Request failed.') + '</td></tr>');
      }
    });
  }

  function vsBuildPagination(p) {
    var $pag = $('#smva-vs-pagination');
    if (!p || p.pages <= 1) { $pag.empty(); return; }
    var html = '<div style="margin-top:12px;display:flex;gap:4px;align-items:center;flex-wrap:wrap;">';
    for (var i = 1; i <= p.pages; i++) {
      var style = i === VS.currentPage ? 'background:#2271b1;color:#fff;border-color:#2271b1;' : '';
      html += '<button class="button smva-page-btn" data-page="' + i + '" style="min-width:34px;' + style + '">' + i + '</button>';
    }
    html += '<span style="margin-left:8px;color:#666;font-size:13px;">Page ' + p.page + ' of ' + p.pages + ' (' + p.total + ' sessions)</span></div>';
    $pag.html(html);
    $('.smva-page-btn').on('click', function () { VS.currentPage = parseInt($(this).data('page')); vsLoadSessions(); });
  }

  function vsOpenModal(sessionId, existingSummary) {
    VS.activeSession = sessionId;
    $('#smva-vs-modal-title').text(smvaS('Session: ') + sessionId.substring(0, 8) + '…');
    $('#smva-vs-transcript-body').html('<p>' + smvaS('Loading transcript…') + '</p>');
    $('#smva-vs-summarize-btn').prop('disabled', false).text(existingSummary ? smvaS('Regenerate Summary') : smvaS('Generate Summary'));
    $('#smva-vs-summary-text').html(existingSummary ? '<p>' + escHtml(existingSummary) + '</p>' : '<em>' + smvaS('No summary yet.') + '</em>');
    $('#smva-vs-modal').css('display', 'flex');
    $.ajax({
      url: smvaAdmin.ajaxUrl,
      data: { action: 'smva_voice_transcript', nonce: smvaAdmin.nonce, session_id: sessionId },
      success: function (res) {
        window.SMVAAdminDebug.voiceSummary.lastTranscriptResponse = res;
        window.SMVAAdminDebug.voiceSummary.lastTranscriptAt = Date.now();
        if (!res.success) { $('#smva-vs-transcript-body').html('<p>Error: ' + escHtml(res.data || smvaS('Failed')) + '</p>'); return; }
        var turns = res.data.transcript || [];
        if (!turns.length) { $('#smva-vs-transcript-body').html('<p><em>' + smvaS('No transcript recorded.') + '</em></p>'); return; }
        var html = '<div style="display:flex;flex-direction:column;gap:10px;">';
        turns.forEach(function (t) {
          var isUser = t.role === 'user';
          var align = isUser ? 'flex-end' : 'flex-start';
          var bg = isUser ? '#dbeafe' : '#f0f0f1';
          var radius = isUser ? '12px 12px 0 12px' : '12px 12px 12px 0';
          html += '<div style="display:flex;flex-direction:column;align-items:' + align + ';max-width:85%;">';
          html += '<span style="font-size:11px;font-weight:600;color:#888;margin-bottom:3px;">' + (isUser ? smvaS('User') : smvaS('Assistant')) + '</span>';
          html += '<p style="margin:0;padding:8px 12px;background:' + bg + ';border-radius:' + radius + ';font-size:13px;line-height:1.5;overflow-wrap:anywhere;">' + linkHtml(t.text) + '</p></div>';
        });
        html += '</div>';
        $('#smva-vs-transcript-body').html(html);
      },
      error: function (xhr, status, err) { window.SMVAAdminDebug.voiceSummary.lastTranscriptError = { status: status, error: err, httpStatus: xhr && xhr.status, at: Date.now() }; $('#smva-vs-transcript-body').html('<p>' + smvaS('Request failed.') + '</p>'); }
    });
  }

  // onError, when given, is called if the audio element cannot play. It
  // receives a callback to hand back a server-side detail string, so the
  // diagnostic request is made only after playback has actually failed.
  function vsShowRecordingPlayer(sessionId, audioUrl, statusText, onError) {
    var $popup = $('<div style="position:fixed;bottom:20px;right:20px;background:#fff;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.2);padding:16px;z-index:999999;min-width:340px;max-width:420px;">' +
      '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">' +
      '<strong style="font-size:13px;">Recording: ' + escHtml(sessionId.substring(0,8)) + '…</strong>' +
      '<button class="smva-close-player" style="background:none;border:none;cursor:pointer;font-size:18px;">&times;</button></div>' +
      '<div class="smva-player-status" style="font-size:12px;color:#666;margin-bottom:8px;">' + escHtml(statusText || smvaS('Ready to play.')) + '</div>' +
      '<audio controls preload="metadata" style="width:100%;" src="' + escAttr(audioUrl) + '"></audio>' +
      '<div class="smva-player-error" style="display:none;margin-top:8px;color:#b32d2e;font-size:12px;line-height:1.45;"></div>' +
      '</div>');
    $('#smva-audio-player').remove();
    $popup.attr('id', 'smva-audio-player').appendTo('body');
    var audio = $popup.find('audio').get(0);
    audio.addEventListener('loadedmetadata', function(){ $popup.find('.smva-player-status').text(smvaS('Ready to play.')); });
    audio.addEventListener('error', function(){
      $popup.find('.smva-player-status').text(smvaS('Recording failed.'));
      window.SMVAAdminDebug.voiceSummary.lastAudioError = { sessionId: sessionId, src: audio.currentSrc || audioUrl, at: Date.now() };

      // A blob: source that fails immediately is almost always the site's own
      // Content-Security-Policy rather than anything wrong with the audio —
      // media-src falls back to default-src 'self', and blob: is not 'self'.
      // Worth naming, because the browser reports it only in the console and
      // the symptom otherwise looks like a corrupt file.
      var isBlob = String(audioUrl).indexOf('blob:') === 0;
      var text = isBlob
        ? smvaS('Recording could not be played. If this site sets a Content-Security-Policy, it likely needs "media-src \'self\' blob:".')
        : smvaS('Recording could not be played.');

      $popup.find('.smva-player-error').text(text).show();

      if (typeof onError === 'function') {
        onError(function(detail, status) {
          var extra = '';
          if (status && status >= 400) {
            extra = ' The backend returned HTTP ' + status + ' for this recording.';
          }
          $popup.find('.smva-player-error').text(text + extra).show();
          if (detail) {
            $popup.find('.smva-player-error').append(
              $('<pre style="white-space:pre-wrap;background:#f6f7f7;border:1px solid #dcdcde;padding:8px;margin:8px 0 0;max-height:120px;overflow:auto;font-size:11px;"></pre>').text(detail)
            );
          }
        });
      }
    });
    $popup.find('.smva-close-player').on('click', function() {
      if (audioUrl && audioUrl.indexOf('blob:') === 0) { URL.revokeObjectURL(audioUrl); }
      $popup.remove();
    });
  }

  function vsShowRecordingError(sessionId, message, detail) {
    var $popup = $('<div style="position:fixed;bottom:20px;right:20px;background:#fff;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.2);padding:16px;z-index:999999;min-width:340px;max-width:420px;border-left:4px solid #d63638;">' +
      '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">' +
      '<strong style="font-size:13px;">' + smvaS('Recording unavailable') + '</strong>' +
      '<button class="smva-close-player" style="background:none;border:none;cursor:pointer;font-size:18px;">&times;</button></div>' +
      '<p style="margin:0 0 8px;color:#3c434a;font-size:13px;line-height:1.45;">' + escHtml(message || smvaS('No audio recording was returned for this session.')) + '</p>' +
      '<p style="margin:0;color:#646970;font-size:11px;line-height:1.45;">Session: ' + escHtml(sessionId) + '</p>' +
      (detail ? '<pre style="white-space:pre-wrap;background:#f6f7f7;border:1px solid #dcdcde;padding:8px;margin:8px 0 0;max-height:120px;overflow:auto;font-size:11px;">' + escHtml(detail) + '</pre>' : '') +
      '</div>');
    $('#smva-audio-player').remove();
    $popup.attr('id', 'smva-audio-player').appendTo('body');
    $popup.find('.smva-close-player').on('click', function() { $popup.remove(); });
  }

  function vsPlayRecording(sessionId, recordingUrl) {
    window.SMVAAdminDebug.voiceSummary.lastPlayRequest = {
      sessionId: sessionId,
      recordingUrl: recordingUrl || '',
      requestedAt: Date.now()
    };

    $.ajax({
      url: smvaAdmin.ajaxUrl,
      data: {
        action: 'smva_voice_recording_url',
        nonce: smvaAdmin.nonce,
        session_id: sessionId,
        recording_url: recordingUrl || ''
      },
      success: function(res) {
        window.SMVAAdminDebug.voiceSummary.lastRecordingUrlResponse = res;
        window.SMVAAdminDebug.voiceSummary.lastRecordingUrlAt = Date.now();
        if (!res.success || !res.data || !res.data.url) {
          var msg = (res.data && (res.data.message || res.data)) || smvaS('Recording not available for this session yet.');
          vsShowRecordingError(sessionId, msg, '');
          return;
        }

        // If the backend/session gave us a direct recording URL, let the browser play it directly.
        // This avoids CORS issues that can happen when fetching signed storage URLs in JS first.
        if (res.data.direct) {
          window.SMVAAdminDebug.voiceSummary.lastRecordingDirectUrl = res.data.url;
          vsShowRecordingPlayer(sessionId, res.data.url, smvaS('Loading direct recording…'));
          return;
        }

        // Play straight from the proxy URL rather than downloading the file and
        // handing <audio> a blob: URL.
        //
        // The blob was there so a missing recording could be reported nicely
        // instead of as a bare console error, and it cost more than it gave. A
        // blob: URL is not 'self', so any site with a Content-Security-Policy
        // that omits media-src — it then falls back to default-src 'self' —
        // has playback blocked outright, with the audio element failing
        // instantly and no hint as to why. That is a real site, not a
        // hypothetical one. It also meant downloading the whole recording
        // before the first second could play, and 30 MB again on every replay.
        //
        // The proxy URL is same-origin, so it satisfies media-src 'self'
        // everywhere, and the browser streams it by range. The friendly error
        // is preserved below: the diagnostic fetch now happens only when
        // playback has actually failed, which is the one time it is worth
        // paying for.
        window.SMVAAdminDebug.voiceSummary.lastRecordingDirectProxyUrl = res.data.url;
        vsShowRecordingPlayer(sessionId, res.data.url, smvaS('Loading recording…'), function(onDetail) {
          fetch(res.data.url, { credentials: 'same-origin', cache: 'no-store' })
            .then(function(response) {
              window.SMVAAdminDebug.voiceSummary.lastRecordingFetchStatus = response.status;
              window.SMVAAdminDebug.voiceSummary.lastRecordingFetchContentType = response.headers.get('content-type') || '';
              return response.text().then(function(text) {
                onDetail(response.ok ? '' : String(text).substring(0, 1000), response.status);
              });
            })
            .catch(function(error) {
              window.SMVAAdminDebug.voiceSummary.lastRecordingFetchError = { sessionId: sessionId, error: String(error), at: Date.now() };
              onDetail('', 0);
            });
        });
      },
      error: function(xhr, status, err) {
        window.SMVAAdminDebug.voiceSummary.lastRecordingUrlError = { status: status, error: err, httpStatus: xhr && xhr.status, responseText: xhr && xhr.responseText, at: Date.now() };
        vsShowRecordingError(sessionId, smvaS('Failed to prepare recording playback URL.'), xhr && xhr.responseText ? xhr.responseText : '');
      }
    });
  }

  function vsCloseModal() {
    $('#smva-vs-modal').hide();
    VS.activeSession = null;
  }

  function vsGenerateSummary() {
    if (!VS.activeSession) return;
    var $btn = $('#smva-vs-summarize-btn');
    $btn.prop('disabled', true).text(smvaS('Generating…'));
    $('#smva-vs-summary-text').html('<em>' + smvaS('Generating summary with AI…') + '</em>');
    $.ajax({
      url: smvaAdmin.ajaxUrl, method: 'POST',
      data: { action: 'smva_voice_summarize', nonce: smvaAdmin.nonce, session_id: VS.activeSession },
      success: function (res) {
        if (!res.success) { $('#smva-vs-summary-text').html('<p style="color:red;">Error: ' + escHtml(res.data || smvaS('Failed')) + '</p>'); $btn.prop('disabled', false).text(smvaS('Retry')); return; }
        var summary = res.data.summary || '';
        $('#smva-vs-summary-text').html('<p>' + escHtml(summary) + '</p>');
        $btn.prop('disabled', false).text(smvaS('Regenerate Summary'));
        $('[data-session-id="' + VS.activeSession + '"] td:nth-child(4)').html('<span style="background:#d4edda;color:#155724;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;">✓ Summary</span>');
        $('[data-session-id="' + VS.activeSession + '"] .smva-vs-view-btn').data('summary', summary);
      },
      error: function () { $('#smva-vs-summary-text').html('<p style="color:red;">' + smvaS('Request failed.') + '</p>'); $btn.prop('disabled', false).text(smvaS('Retry')); }
    });
  }

  function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }
  // Transcript text with its web addresses as links. Escaped first, so nothing
  // said in a call can put markup on the page.
  function linkHtml(str) {
    return escHtml(str).replace(/https?:\/\/(?:(?!&quot;|&lt;|&gt;)\S)+/g, function (found) {
      var url = found.replace(/[.,;:!?)\u060C\u061B\u061F]+$/, '');
      return '<a href="' + url + '" target="_blank" rel="noopener noreferrer" dir="ltr">' + url + '</a>' + found.slice(url.length);
    });
  }

  function escAttr(str) {
    return String(str).replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }

  $(document).ready(function () {
    if ($('#smva-vs-search-btn').length) { vsInit(); vsLoadSessions(); }
  });


  // ── WooCommerce Store Assistant ───────────────────────────────────────────
  (function () {
    var toggleBtn = document.getElementById('smva-woo-toggle');
    if (!toggleBtn) return;

    toggleBtn.addEventListener('click', function () {
      var enabled = toggleBtn.getAttribute('data-enabled') === '1';
      var msg     = document.getElementById('smva-woo-msg');
      var label   = toggleBtn.querySelector('.smva-woo-label');
      var spin    = toggleBtn.querySelector('.smva-woo-spinner');

      if (enabled && !confirm(tr('confirmDisableWoo', 'Disable the store assistant? The agent will stop answering order and product questions.'))) return;

      label.style.display = 'none';
      spin.style.display  = '';
      toggleBtn.disabled  = true;
      msg.className       = 'smva-int-msg';
      msg.textContent     = '';

      fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: enabled ? 'smva_woo_disable' : 'smva_woo_enable', nonce: smvaAdmin.nonce }),
      })
      .then(function(r) { return r.json(); })
      .then(function(data) {
        if (data.success) {
          window.location.reload();
        } else {
          msg.className       = 'smva-int-msg err';
          msg.textContent     = (data.data && data.data.message) || smvaS('Something went wrong. Please try again.');
          label.style.display = '';
          spin.style.display  = 'none';
          toggleBtn.disabled  = false;
        }
      })
      .catch(function() {
        msg.className       = 'smva-int-msg err';
        msg.textContent     = smvaS('Network error. Please try again.');
        label.style.display = '';
        spin.style.display  = 'none';
        toggleBtn.disabled  = false;
      });
    });
  })();


  // ── Store Assistant: coupons the agent may offer ──────────────────────────
  (function () {
    var saveBtn = document.getElementById('smva-woo-coupons-save');
    if (!saveBtn) return;

    saveBtn.addEventListener('click', function () {
      var input = document.getElementById('smva-woo-coupons');
      var msg   = document.getElementById('smva-woo-coupons-msg');
      var label = saveBtn.querySelector('.smva-woo-coupons-label');
      var spin  = saveBtn.querySelector('.smva-woo-coupons-spinner');

      label.classList.add('smva-hidden');
      spin.classList.remove('smva-hidden');
      saveBtn.disabled = true;
      msg.className = 'smva-int-msg';
      msg.textContent = '';

      fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
          action: 'smva_woo_save_coupons',
          nonce: smvaAdmin.nonce,
          coupons: input.value,
        }),
      })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        msg.className = 'smva-int-msg ' + (data.success ? 'ok' : 'err');
        msg.textContent = (data.data && data.data.message) || (data.success ? smvaS('Saved.') : smvaS('Could not save.'));
      })
      .catch(function () {
        msg.className = 'smva-int-msg err';
        msg.textContent = smvaS('Network error. Please try again.');
      })
      .finally(function () {
        label.classList.remove('smva-hidden');
        spin.classList.add('smva-hidden');
        saveBtn.disabled = false;
      });
    });
  })();


  // ── HubSpot Integration ──────────────────────────────────────────────────
  (function () {

    // Save token
    var saveBtn = document.getElementById('smva-hubspot-save');
    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        var token = (document.getElementById('smva-hubspot-token') || {}).value || '';
        var msg   = document.getElementById('smva-hs-msg');
        var label = saveBtn.querySelector('.smva-hs-label');
        var spin  = saveBtn.querySelector('.smva-hs-spinner');

        if (!token) { msg.className = 'smva-int-msg err'; msg.textContent = smvaS('Please enter your Private App Token.'); return; }

        label.style.display = 'none';
        spin.style.display  = '';
        saveBtn.disabled    = true;
        msg.className       = 'smva-int-msg';
        msg.textContent     = '';

        fetch(smvaAdmin.ajaxUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ action: 'smva_hubspot_save_token', nonce: smvaAdmin.nonce, token: token }),
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (data.success) {
            msg.className   = 'smva-int-msg ok';
            msg.textContent = smvaS('Connected successfully! Reloading...');
            setTimeout(function() { window.location.reload(); }, 1200);
          } else {
            msg.className   = 'smva-int-msg err';
            msg.textContent = (data.data && data.data.message) || smvaS('Connection failed. Check your token.');
            label.style.display = '';
            spin.style.display  = 'none';
            saveBtn.disabled    = false;
          }
        })
        .catch(function() {
          msg.className   = 'smva-int-msg err';
          msg.textContent = smvaS('Network error. Please try again.');
          label.style.display = '';
          spin.style.display  = 'none';
          saveBtn.disabled    = false;
        });
      });
    }

    // Disconnect
    var disconnectBtn = document.getElementById('smva-hubspot-disconnect');
    if (disconnectBtn) {
      disconnectBtn.addEventListener('click', function () {
        if (!confirm(tr('confirmDisconnectHubspot', 'Disconnect HubSpot? Leads will no longer sync automatically.'))) return;
        disconnectBtn.textContent = tr('disconnecting', 'Disconnecting...');
        disconnectBtn.disabled    = true;
        fetch(smvaAdmin.ajaxUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ action: 'smva_hubspot_disconnect', nonce: smvaAdmin.nonce }),
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (data.success) { window.location.reload(); }
          else {
            alert(smvaS('Error disconnecting. Please try again.'));
            disconnectBtn.textContent = tr('disconnect', 'Disconnect');
            disconnectBtn.disabled    = false;
          }
        });
      });
    }

  })();


  // ── Use your business number ─────────────────────────────────────────────
  // The owner keeps their real number and forwards it to the connected Twilio
  // number. The codes data comes from includes/data/forwarding-codes.php; this
  // only fills in the Twilio number in each carrier's format, runs the live
  // test and the caller-ID check. Every state change is saved by the backend.
  (function () {
    var card = document.getElementById('smva-biznum-card');
    var dataEl = document.getElementById('smva-biznum-json');
    if (!card || !dataEl) return;

    var state = {};
    try { state = JSON.parse(dataEl.value || '{}'); } catch (e) { state = {}; }
    var codes = state.codes || { carriers: [], families: {} };

    var $id = function (id) { return document.getElementById(id); };
    var numberIn = $id('smva-biznum-number');
    var saveBtn = $id('smva-biznum-save');
    var removeBtn = $id('smva-biznum-remove');
    var carrierSel = $id('smva-biznum-carrier');
    var later = ['smva-biznum-forward', 'smva-biznum-test', 'smva-biznum-callerid'];

    function setMsg(el, kind, text) {
      if (!el) return;
      el.className = kind ? 'smva-int-msg ' + kind : 'smva-int-msg';
      el.textContent = text || '';
    }

    function post(fields) {
      fields.nonce = smvaAdmin.nonce;
      return fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(fields),
      }).then(function (r) { return r.json(); });
    }

    function mode() {
      var checked = card.querySelector('input[name="smva-biznum-mode"]:checked');
      return checked ? checked.value : 'no_answer';
    }

    /** The Twilio number as each carrier wants it typed. */
    function formatNumber(format) {
      var e164 = String(state.twilio_number || '');
      var nanp = /^\+1\d{10}$/.test(e164);
      if (format === 'national' && nanp) return e164.slice(2);
      if (format === '1national' && nanp) return e164.slice(1);
      return e164;
    }

    /** +14385001720 as +1 (438) 500-1720; anything else as it is. */
    function prettyNumber(e164) {
      var m = /^\+1(\d{3})(\d{3})(\d{4})$/.exec(String(e164 || ''));
      return m ? '+1 (' + m[1] + ') ' + m[2] + '-' + m[3] : String(e164 || '');
    }

    function flowPart(className, text) {
      var el = document.createElement('span');
      el.className = className;
      el.textContent = text;
      return el;
    }

    /**
     * One row: the code to dial and what makes it happen, so an owner sees why
     * several codes are needed. The destination, always the agent, is shown
     * once beside the list.
     */
    var SVG_NS = 'http://www.w3.org/2000/svg';
    var ICONS = {
      copy: 'M8 8h11v13H8zM5 16H4V3h11v2',
      dial: 'M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11 11 0 0 0 3.6.6 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.6 3.6a1 1 0 0 1-.25 1z',
      qr: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM19 14h2v2h-2zM14 19h2v2h-2zM18 18h3v3h-3z'
    };

    function icon(name) {
      var svg = document.createElementNS(SVG_NS, 'svg');
      svg.setAttribute('viewBox', '0 0 24 24');
      svg.setAttribute('width', '14');
      svg.setAttribute('height', '14');
      svg.setAttribute('aria-hidden', 'true');
      svg.setAttribute('focusable', 'false');
      var path = document.createElementNS(SVG_NS, 'path');
      path.setAttribute('d', ICONS[name]);
      path.setAttribute('fill', name === 'dial' ? 'currentColor' : 'none');
      path.setAttribute('stroke', 'currentColor');
      path.setAttribute('stroke-width', name === 'dial' ? '0' : '2');
      path.setAttribute('stroke-linejoin', 'round');
      svg.appendChild(path);
      return svg;
    }

    /** A small button or link with an icon and a label. */
    function actionEl(tag, name, label) {
      var el = document.createElement(tag);
      el.className = 'smva-btn smva-btn-ghost smva-btn-sm smva-biznum-act';
      if (tag === 'button') el.type = 'button';
      el.appendChild(icon(name));
      var text = document.createElement('span');
      text.className = 'smva-biznum-act-label';
      text.textContent = label;
      el.appendChild(text);
      return el;
    }

    /** The code as a tel: link. A # must be %23 or it ends the address. */
    function telHref(code) {
      return 'tel:' + String(code).replace(/\s+/g, '').replace(/#/g, '%23');
    }

    function closeQr(except) {
      card.querySelectorAll('.smva-biznum-qr').forEach(function (panel) {
        if (panel === except) return;
        panel.classList.add('smva-hidden');
        var toggle = panel.parentNode.querySelector('.smva-biznum-act-qr');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
      });
    }

    /** The panel under a row that shows the code as a QR code for the business phone's camera. */
    function qrPanel(code, id) {
      var panel = document.createElement('div');
      panel.className = 'smva-biznum-qr smva-hidden';
      panel.id = id;

      var img = document.createElement('img');
      img.className = 'smva-biznum-qr-img';
      img.width = 168;
      img.height = 168;
      img.alt = smvaS('QR code that opens the dialer with this code');
      try {
        var qr = qrcode(0, 'M');
        qr.addData(telHref(code));
        qr.make();
        img.src = qr.createDataURL(6, 4);
      } catch (e) {
        return null;
      }

      var text = document.createElement('div');
      text.className = 'smva-biznum-qr-text';
      var title = document.createElement('strong');
      title.textContent = smvaS('Scan with your business phone');
      var steps = document.createElement('span');
      steps.textContent = smvaS('Open the camera on the phone that has your business number and point it here. Tap the link it shows, then press Call.');
      var typed = document.createElement('code');
      typed.className = 'smva-biznum-code-text';
      typed.textContent = code;
      var fallback = document.createElement('span');
      fallback.className = 'smva-biznum-qr-fallback';
      fallback.textContent = smvaS('If your phone does not accept the code, type it in by hand.');
      text.appendChild(title);
      text.appendChild(steps);
      text.appendChild(typed);
      text.appendChild(fallback);

      panel.appendChild(img);
      panel.appendChild(text);
      return panel;
    }

    var codeSeq = 0;

    /**
     * One row: the code to dial and what makes it happen, so an owner sees why
     * several codes are needed. The destination, always the agent, is shown
     * once beside the list. On a mobile phone's family the row also offers
     * Dial (a tel: link, for when this page is open on the phone itself) and a
     * QR code (for scanning with the phone's camera).
     */
    function codeItem(entry, n, dialable) {
      var code = String(entry.code || '').replace('{n}', n);
      var li = document.createElement('li');
      li.className = 'smva-biznum-flow';

      var codeBox = document.createElement('span');
      codeBox.className = 'smva-biznum-flow-code';
      var c = document.createElement('code');
      c.className = 'smva-biznum-code-text';
      c.textContent = code;
      codeBox.appendChild(c);

      var acts = document.createElement('span');
      acts.className = 'smva-biznum-acts';

      var copy = actionEl('button', 'copy', smvaS('Copy'));
      var copyLabel = copy.querySelector('.smva-biznum-act-label');
      copy.addEventListener('click', function () {
        var done = function () {
          copyLabel.textContent = smvaS('Copied');
          setTimeout(function () { copyLabel.textContent = smvaS('Copy'); }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(code).then(done, function () {});
        }
      });
      acts.appendChild(copy);

      var panel = null;
      if (dialable) {
        var dial = actionEl('a', 'dial', smvaS('Dial'));
        dial.href = telHref(code);
        dial.title = smvaS('Opens the dialer on this device, with the code filled in');
        acts.appendChild(dial);

        if (typeof qrcode === 'function') {
          codeSeq += 1;
          panel = qrPanel(code, 'smva-biznum-qr-' + codeSeq);
          if (panel) {
            var toggle = actionEl('button', 'qr', smvaS('QR code'));
            toggle.classList.add('smva-biznum-act-qr');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-controls', panel.id);
            toggle.addEventListener('click', function () {
              var open = panel.classList.contains('smva-hidden');
              closeQr(open ? panel : null);
              panel.classList.toggle('smva-hidden', !open);
              toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            acts.appendChild(toggle);
          }
        }
      }
      codeBox.appendChild(acts);

      li.appendChild(codeBox);
      li.appendChild(flowPart('smva-biznum-flow-arrow', '→'));
      li.appendChild(flowPart('smva-biznum-flow-when', entry.when || ''));
      if (panel) li.appendChild(panel);
      return li;
    }

    function renderCodes() {
      var box = $id('smva-biznum-codes');
      var carrier = null;
      for (var i = 0; i < codes.carriers.length; i++) {
        if (codes.carriers[i].id === carrierSel.value) carrier = codes.carriers[i];
      }
      if (!carrier) { box.classList.add('smva-hidden'); return; }
      var fam = codes.families[carrier.family] || {};
      var set = fam[mode()] || { on: [], off: [] };
      var n = formatNumber(carrier.format);
      var fill = function (list, el) {
        while (el.firstChild) el.removeChild(el.firstChild);
        list.forEach(function (entry) { el.appendChild(codeItem(entry, n, !!fam.dialable)); });
      };
      $id('smva-biznum-dialhint').classList.toggle('smva-hidden', !fam.dialable || !(set.on || []).length);
      fill(set.on || [], $id('smva-biznum-on'));
      fill(set.off || [], $id('smva-biznum-off'));
      $id('smva-biznum-agent-number').textContent = prettyNumber(state.twilio_number);
      $id('smva-biznum-diagram').classList.toggle('smva-hidden', !(set.on || []).length);
      $id('smva-biznum-on-label').classList.toggle('smva-hidden', !(set.on || []).length);
      card.querySelector('.smva-biznum-off').classList.toggle('smva-hidden', !(set.off || []).length);
      $id('smva-biznum-note').textContent = fam.note || '';
      box.classList.remove('smva-hidden');
      try { localStorage.setItem('smva_biznum_carrier', carrier.id); } catch (e) {}
    }

    // Esc closes an open QR code.
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeQr(null);
    });

    try {
      var remembered = localStorage.getItem('smva_biznum_carrier');
      if (remembered) carrierSel.value = remembered;
    } catch (e) {}
    carrierSel.addEventListener('change', renderCodes);
    card.querySelectorAll('input[name="smva-biznum-mode"]').forEach(function (r) {
      r.addEventListener('change', renderCodes);
    });
    renderCodes();

    function showLater(on) {
      later.forEach(function (id) { $id(id).classList.toggle('smva-hidden', !on); });
      removeBtn.classList.toggle('smva-hidden', !on);
    }

    function save(number) {
      var msg = $id('smva-biznum-msg');
      saveBtn.disabled = true;
      removeBtn.disabled = true;
      setMsg(msg, '', smvaS('Saving...'));
      post({ action: 'smva_phone_business_save', business_number: number, forward_mode: mode() })
        .then(function (res) {
          saveBtn.disabled = false;
          removeBtn.disabled = false;
          if (!res || !res.success) {
            setMsg(msg, 'err', (res && res.data && res.data.message) || smvaS('Could not save. Please try again.'));
            return;
          }
          var saved = res.data.business_number || '';
          if (saved !== state.business_number) {
            // A new number has to be verified again before calls show it.
            $id('smva-biznum-callerid-done').classList.add('smva-hidden');
            $id('smva-biznum-callerid-todo').classList.remove('smva-hidden');
          }
          state.business_number = saved;
          numberIn.value = saved;
          showLater(!!saved);
          setMsg(msg, 'ok', saved ? smvaS('Saved. Now turn on forwarding below.') : smvaS('Removed. Remember to turn forwarding off on your phone.'));
        })
        .catch(function () {
          saveBtn.disabled = false;
          removeBtn.disabled = false;
          setMsg(msg, 'err', smvaS('Network error. Please try again.'));
        });
    }

    saveBtn.addEventListener('click', function () {
      var number = (numberIn.value || '').replace(/[\s()\-.]/g, '');
      if (!/^\+[1-9]\d{6,14}$/.test(number)) {
        setMsg($id('smva-biznum-msg'), 'err', smvaS('Enter your business number with the country code, e.g. +15551234567.'));
        return;
      }
      save(number);
    });
    removeBtn.addEventListener('click', function () {
      if (!confirm(smvaS('Stop using your business number? Turn forwarding off on your phone too, or its calls will keep reaching your agent.'))) return;
      save('');
    });

    // ── Live test: poll for a call that reached the agent after Start.
    var testBtn = $id('smva-biznum-test-start');
    var testMsg = $id('smva-biznum-test-msg');
    var testTimer = null;
    function stopTest() {
      if (testTimer) clearTimeout(testTimer);
      testTimer = null;
      testBtn.disabled = false;
    }
    testBtn.addEventListener('click', function () {
      stopTest();
      testBtn.disabled = true;
      setMsg(testMsg, '', smvaS('Starting...'));
      post({ action: 'smva_phone_forward_test', step: 'start' }).then(function (res) {
        if (!res || !res.success || !res.data.started_at) {
          setMsg(testMsg, 'err', (res && res.data && res.data.message) || smvaS('Could not start the test. Please try again.'));
          stopTest();
          return;
        }
        var startedAt = res.data.started_at;
        var deadline = Date.now() + 3 * 60 * 1000;
        setMsg(testMsg, '', smvaS('Waiting for your call... Call your business number now.'));
        var poll = function () {
          if (document.hidden) { testTimer = setTimeout(poll, 3000); return; }
          if (Date.now() > deadline) {
            setMsg(testMsg, 'err', smvaS('No call reached your agent. Check that you dialled the forwarding code on your business phone, and that you let it ring without answering.'));
            stopTest();
            return;
          }
          post({ action: 'smva_phone_forward_test', step: 'status', started_at: startedAt }).then(function (s) {
            if (s && s.success && s.data.arrived) {
              setMsg(testMsg, 'ok', s.data.forwarded_from_match
                ? smvaS('Forwarding works. Your call was forwarded from your business number and your agent answered.')
                : smvaS('A call reached your agent. Your carrier did not say where it came from, so make sure it was your call to your business number.'));
              stopTest();
              return;
            }
            testTimer = setTimeout(poll, 3000);
          }).catch(function () { testTimer = setTimeout(poll, 5000); });
        };
        testTimer = setTimeout(poll, 3000);
      }).catch(function () {
        setMsg(testMsg, 'err', smvaS('Network error. Please try again.'));
        stopTest();
      });
    });

    // ── Caller ID: Twilio calls the business number; the owner types the code.
    var cidBtn = $id('smva-biznum-callerid-start');
    var cidMsg = $id('smva-biznum-callerid-msg');
    var cidTimer = null;
    function cidDone() {
      if (cidTimer) clearTimeout(cidTimer);
      $id('smva-biznum-callerid-todo').classList.add('smva-hidden');
      $id('smva-biznum-callerid-done').classList.remove('smva-hidden');
    }
    cidBtn.addEventListener('click', function () {
      if (cidTimer) clearTimeout(cidTimer);
      cidBtn.disabled = true;
      setMsg(cidMsg, '', smvaS('Asking Twilio to call...'));
      post({ action: 'smva_phone_callerid', step: 'start' }).then(function (res) {
        if (!res || !res.success) {
          setMsg(cidMsg, 'err', (res && res.data && res.data.message) || smvaS('Could not start the check. Please try again.'));
          cidBtn.disabled = false;
          return;
        }
        if (res.data.verified) { cidDone(); return; }
        $id('smva-biznum-code').textContent = res.data.validation_code || '';
        $id('smva-biznum-code-box').classList.remove('smva-hidden');
        setMsg(cidMsg, '', smvaS('Waiting for the code...'));
        var deadline = Date.now() + 3 * 60 * 1000;
        var poll = function () {
          if (Date.now() > deadline) {
            setMsg(cidMsg, 'err', smvaS('Not verified yet. Click Verify to get a new call and code.'));
            $id('smva-biznum-code-box').classList.add('smva-hidden');
            cidBtn.disabled = false;
            return;
          }
          post({ action: 'smva_phone_callerid', step: 'status' }).then(function (s) {
            if (s && s.success && s.data.verified) { cidDone(); return; }
            cidTimer = setTimeout(poll, 4000);
          }).catch(function () { cidTimer = setTimeout(poll, 6000); });
        };
        cidTimer = setTimeout(poll, 4000);
      }).catch(function () {
        setMsg(cidMsg, 'err', smvaS('Network error. Please try again.'));
        cidBtn.disabled = false;
      });
    });
  })();


  // ── Phone (Twilio) Integration ───────────────────────────────────────────
  // The auth token is posted once and never round-tripped back: the backend
  // stores it encrypted and only ever returns a masked SID, so there is no
  // path by which the secret reaches this page again.
  (function () {
    var saveBtn = document.getElementById('smva-phone-save');
    var msg     = document.getElementById('smva-phone-msg');

    function setMsg(kind, text) {
      if (!msg) return;
      msg.className   = kind ? 'smva-int-msg ' + kind : 'smva-int-msg';
      msg.textContent = text || '';
    }

    // Once the Account SID and Auth Token are typed, list the numbers on that
    // Twilio account so the owner picks one instead of typing it. The
    // credentials are sent for this one request and are not stored.
    var findBtn = document.getElementById('smva-phone-find');
    if (findBtn) {
      var pick = document.getElementById('smva-phone-number-pick');
      var numberInput = document.getElementById('smva-phone-number');
      var findHint = document.getElementById('smva-phone-find-hint');

      pick.addEventListener('change', function () {
        if (pick.value) numberInput.value = pick.value;
      });

      findBtn.addEventListener('click', function () {
        var sid = ((document.getElementById('smva-phone-sid') || {}).value || '').trim();
        var token = ((document.getElementById('smva-phone-token') || {}).value || '').trim();
        if (!sid || !token) {
          setMsg('err', smvaS('Enter your Account SID and Auth Token first.'));
          return;
        }
        findBtn.disabled = true;
        setMsg('', smvaS('Looking up your numbers...'));
        fetch(smvaAdmin.ajaxUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ action: 'smva_phone_list_numbers', nonce: smvaAdmin.nonce, account_sid: sid, auth_token: token }),
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          findBtn.disabled = false;
          if (!res || !res.success) {
            setMsg('err', (res && res.data && res.data.message) || smvaS('Could not look up your numbers. Please try again.'));
            return;
          }
          var list = res.data.numbers || [];
          if (!list.length) {
            pick.classList.add('smva-hidden');
            setMsg('err', smvaS('There are no phone numbers on this Twilio account yet. Buy one in the Twilio Console first.'));
            return;
          }
          while (pick.firstChild) pick.removeChild(pick.firstChild);
          var head = document.createElement('option');
          head.value = '';
          head.textContent = smvaS('Choose your number');
          pick.appendChild(head);
          var usable = [];
          list.forEach(function (n) {
            var o = document.createElement('option');
            o.value = n.phone_number;
            var label = n.phone_number + (n.friendly_name && n.friendly_name !== n.phone_number ? '  (' + n.friendly_name + ')' : '');
            if (n.taken) {
              label += ' – ' + smvaS('already used by another site');
              o.disabled = true;
            } else if (n.use === 'in_use') {
              label += ' – ' + smvaS('answers somewhere else today');
            }
            o.textContent = label;
            pick.appendChild(o);
            if (!n.taken) usable.push(n.phone_number);
          });
          pick.classList.remove('smva-hidden');
          if (usable.length === 1) {
            pick.value = usable[0];
            numberInput.value = usable[0];
          }
          setMsg('ok', usable.length === 1
            ? smvaS('Found your number. Click Connect.')
            : smvaS('Pick your number from the list, then click Connect.'));
          if (findHint) findHint.classList.add('smva-hidden');
        })
        .catch(function () {
          findBtn.disabled = false;
          setMsg('err', smvaS('Network error. Please try again.'));
        });
      });
    }

    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        var sid    = (document.getElementById('smva-phone-sid')    || {}).value || '';
        var token  = (document.getElementById('smva-phone-token')  || {}).value || '';
        var number = (document.getElementById('smva-phone-number') || {}).value || '';
        var label  = saveBtn.querySelector('.smva-phone-label-text');
        var spin   = saveBtn.querySelector('.smva-phone-spinner');

        sid = sid.trim(); token = token.trim(); number = number.trim();

        if (!sid || !token || !number) {
          setMsg('err', smvaS('Account SID, Auth Token, and phone number are all required.'));
          return;
        }
        // Mirrors the backend's E.164 check so an obvious typo is caught
        // before it costs a round trip to Twilio.
        if (!/^\+[1-9]\d{6,14}$/.test(number)) {
          setMsg('err', smvaS('Phone number must be in E.164 format, e.g. +15551234567.'));
          return;
        }

        label.classList.add('smva-hidden');
        spin.classList.remove('smva-hidden');
        saveBtn.disabled = true;
        setMsg('', '');

        var idle = function () {
          label.classList.remove('smva-hidden');
          spin.classList.add('smva-hidden');
          saveBtn.disabled = false;
        };

        // Connecting sets the number's webhook itself. When the number already
        // answers somewhere else (an old phone menu, another app), the backend
        // refuses first and the owner decides; only then is it replaced.
        var connect = function (overwrite) {
          fetch(smvaAdmin.ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
              action: 'smva_phone_connect',
              nonce: smvaAdmin.nonce,
              account_sid: sid,
              auth_token: token,
              phone_number: number,
              overwrite_webhook: overwrite ? '1' : '',
            }),
          })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data.success) {
              setMsg('ok', smvaS('Connected. Reloading...'));
              setTimeout(function () { window.location.reload(); }, 1200);
              return;
            }
            var err = data.data || {};
            if (err.code === 'webhook_in_use' && !overwrite) {
              if (confirm((err.message || '') + '\n\n' + smvaS('Send calls to this number to your agent instead?'))) {
                connect(true);
                return;
              }
              setMsg('err', smvaS('Not connected. Nothing was changed on your Twilio number.'));
              idle();
              return;
            }
            setMsg('err', err.message || smvaS('Connection failed. Check your Twilio credentials.'));
            idle();
          })
          .catch(function () {
            setMsg('err', smvaS('Network error. Please try again.'));
            idle();
          });
        };
        connect(false);
      });
    }

    var disconnectBtn = document.getElementById('smva-phone-disconnect');
    if (disconnectBtn) {
      disconnectBtn.addEventListener('click', function () {
        if (!confirm(tr('confirmDisconnectPhone', 'Disconnect this number? Calls to it will no longer be answered by your agent.'))) return;
        disconnectBtn.textContent = tr('disconnecting', 'Disconnecting...');
        disconnectBtn.disabled    = true;
        fetch(smvaAdmin.ajaxUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ action: 'smva_phone_disconnect', nonce: smvaAdmin.nonce }),
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data.success) { window.location.reload(); }
          else {
            setMsg('err', (data.data && data.data.message) || smvaS('Error disconnecting. Please try again.'));
            disconnectBtn.textContent = tr('disconnect', 'Disconnect');
            disconnectBtn.disabled    = false;
          }
        })
        .catch(function () {
          setMsg('err', smvaS('Network error. Please try again.'));
          disconnectBtn.textContent = tr('disconnect', 'Disconnect');
          disconnectBtn.disabled    = false;
        });
      });
    }

    var copyBtn = document.getElementById('smva-phone-copy-webhook');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var input = document.getElementById('smva-phone-webhook-url');
        if (!input) return;
        // Left selected on every path, so Ctrl+C still works when the
        // clipboard API is unavailable or refuses (it rejects with
        // NotAllowedError whenever the document is not focused).
        input.select();
        input.setSelectionRange(0, 99999);

        var flash = function (label) {
          copyBtn.textContent = label;
          setTimeout(function () { copyBtn.textContent = smvaS('Copy'); }, 1500);
        };
        var fallback = function () {
          var copied = false;
          try { copied = document.execCommand('copy'); } catch (_) {}
          // Don't claim success we didn't get — point at the selection instead.
          flash(copied ? smvaS('Copied') : smvaS('Press Ctrl+C'));
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(input.value).then(function () { flash(smvaS('Copied')); }, fallback);
        } else {
          fallback();
        }
      });
    }
  })();


  // ── Transfer to a human ───────────────────────────────────────────────────
  // Departments live on the backend beside the rest of the agent config, so
  // this only ever sends a proposal: whatever the backend accepts after its own
  // E.164 validation is what the agent will actually dial.
  (function () {
    var card = document.getElementById('smva-transfer-card');
    if (!card) return; // Not on the Integrations tab, or no number connected.

    var listEl    = document.getElementById('smva-transfer-list');
    var bodyEl    = document.getElementById('smva-transfer-body');
    var enabledEl = document.getElementById('smva-transfer-enabled');
    var timeoutEl = document.getElementById('smva-transfer-timeout');
    var saveBtn   = document.getElementById('smva-transfer-save');
    var msg       = document.getElementById('smva-transfer-msg');

    var E164 = /^\+[1-9]\d{6,14}$/;

    var departments = [];
    try {
      var seed = JSON.parse(document.getElementById('smva-transfer-json').value || '{}');
      if (seed && Array.isArray(seed.departments)) departments = seed.departments;
    } catch (_) { departments = []; }

    function setMsg(kind, text) {
      if (!msg) return;
      msg.className   = kind ? 'smva-int-msg ' + kind : 'smva-int-msg';
      msg.textContent = text || '';
    }

    // textContent, never innerHTML — these strings came back from the backend
    // and end up next to a phone number the operator is about to trust.
    function field(row, cls, label, placeholder, value) {
      var wrap = document.createElement('label');
      wrap.className = 'smva-transfer-field';
      var span = document.createElement('span');
      span.className = 'smva-phone-label';
      span.textContent = label;
      var input = document.createElement('input');
      input.type = 'text';
      input.className = 'smva-int-token-input ' + cls;
      input.placeholder = placeholder;
      input.value = value || '';
      wrap.appendChild(span);
      wrap.appendChild(input);
      row.appendChild(wrap);
      return input;
    }

    function render() {
      listEl.textContent = '';

      if (!departments.length) {
        var empty = document.createElement('p');
        empty.className = 'smva-transfer-empty';
        empty.textContent = tr('noDepartments', 'No departments yet. Add one to let the agent transfer callers.');
        listEl.appendChild(empty);
        return;
      }

      departments.forEach(function (dept, i) {
        var row = document.createElement('div');
        row.className = 'smva-transfer-row';

        var head = document.createElement('div');
        head.className = 'smva-transfer-row-head';
        var title = document.createElement('strong');
        title.textContent = dept.name || tr('newDepartment', 'New department');
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'smva-btn smva-btn-ghost smva-btn-sm';
        remove.textContent = tr('remove', 'Remove');
        remove.addEventListener('click', function () { departments.splice(i, 1); render(); });
        head.appendChild(title);
        head.appendChild(remove);
        row.appendChild(head);

        var grid = document.createElement('div');
        grid.className = 'smva-transfer-grid';
        var nameIn = field(grid, 'smva-transfer-name', tr('department', 'Department'), tr('departmentPh', 'Sales'), dept.name);
        var numIn  = field(grid, 'smva-transfer-number', tr('phoneNumber', 'Phone number'), '+15551234567', dept.number);
        row.appendChild(grid);

        var descIn = field(row, 'smva-transfer-desc', tr('whenToTransfer', 'When to transfer here'),
          tr('whenToTransferPh', 'pricing, quotes, new orders'), dept.description);
        var hoursIn = field(row, 'smva-transfer-hours', tr('hoursOptional', 'Hours (optional)'),
          tr('hoursOptionalPh', 'Mon-Fri 9-5'), dept.hours);

        nameIn.addEventListener('input',  function () { dept.name = this.value; title.textContent = this.value || tr('newDepartment', 'New department'); });
        numIn.addEventListener('input',   function () { dept.number = this.value; });
        descIn.addEventListener('input',  function () { dept.description = this.value; });
        hoursIn.addEventListener('input', function () { dept.hours = this.value; });

        listEl.appendChild(row);
      });
    }

    enabledEl.addEventListener('change', function () {
      bodyEl.classList.toggle('smva-hidden', !this.checked);
    });

    document.getElementById('smva-transfer-add').addEventListener('click', function () {
      // The backend caps this at 8; stopping here keeps the message specific
      // instead of silently dropping the ninth on save.
      if (departments.length >= 8) {
        setMsg('err', smvaS('You can configure up to 8 departments.'));
        return;
      }
      setMsg('', '');
      departments.push({ name: '', number: '', description: '', hours: '' });
      render();
    });

    saveBtn.addEventListener('click', function () {
      var label = saveBtn.querySelector('.smva-transfer-label-text');
      var spin  = saveBtn.querySelector('.smva-transfer-spinner');
      var wantEnabled = enabledEl.checked;

      var clean = [];
      for (var i = 0; i < departments.length; i++) {
        var d = departments[i];
        var name   = (d.name || '').trim();
        var number = (d.number || '').replace(/[\s()\-.]/g, '');
        if (!name && !number) continue; // an untouched blank row is not an error
        if (!name) { setMsg('err', smvaS('Every department needs a name.')); return; }
        // Mirrors the backend check so a typo is caught here rather than
        // silently vanishing from the saved list.
        if (!E164.test(number)) {
          setMsg('err', '"' + name + '" needs a phone number in E.164 format, e.g. +15551234567.');
          return;
        }
        clean.push({
          name: name,
          number: number,
          description: (d.description || '').trim(),
          hours: (d.hours || '').trim(),
        });
      }

      if (wantEnabled && !clean.length) {
        setMsg('err', smvaS('Add at least one department, or turn transfers off.'));
        return;
      }

      var timeout = parseInt(timeoutEl.value, 10);
      if (!isFinite(timeout)) timeout = 25;
      timeout = Math.min(60, Math.max(10, timeout));
      timeoutEl.value = timeout;

      label.classList.add('smva-hidden');
      spin.classList.remove('smva-hidden');
      saveBtn.disabled = true;
      setMsg('', '');

      fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
          action: 'smva_save_transfer',
          nonce: smvaAdmin.nonce,
          transfer_config: JSON.stringify({
            enabled: wantEnabled,
            ring_timeout: timeout,
            departments: clean,
          }),
        }),
      })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.success) {
          // Re-seed from what the backend actually stored, so a department it
          // rejected does not keep showing here as if it were live.
          if (data.data && Array.isArray(data.data.departments)) {
            departments = data.data.departments;
            render();
          }
          setMsg('ok', smvaS('Transfer settings saved.'));
        } else {
          setMsg('err', (data.data && data.data.message) || smvaS('Could not save. Please try again.'));
        }
      })
      .catch(function () { setMsg('err', smvaS('Network error. Please try again.')); })
      .finally(function () {
        label.classList.remove('smva-hidden');
        spin.classList.add('smva-hidden');
        saveBtn.disabled = false;
      });
    });

    render();
  })();


  // ── Urgent alerts ─────────────────────────────────────────────────────────
  // The settings live on the backend, which is what sends the alerts and decides
  // what can be saved. A test goes out for real, so it only ever tests what is
  // saved: testing a number you just typed would ring the previous one.
  (function () {
    var card = document.getElementById('smva-urgent-card');
    if (!card) return;

    var enabledEl = document.getElementById('smva-urgent-enabled');
    var bodyEl    = document.getElementById('smva-urgent-body');
    var numberEl  = document.getElementById('smva-urgent-number');
    var saveBtn   = document.getElementById('smva-urgent-save');
    var testBtn   = document.getElementById('smva-urgent-test');
    var msg       = document.getElementById('smva-urgent-msg');
    var telegram  = document.getElementById('smva-urgent-telegram');
    var phone     = document.getElementById('smva-urgent-phone');

    var E164 = /^\+[1-9]\d{6,14}$/;
    var status = null;
    var dirty = false;
    var busy = false;

    function setMsg(kind, text) {
      msg.className   = kind ? 'smva-int-msg ' + kind : 'smva-int-msg';
      msg.textContent = text || '';
    }

    function refreshButtons() {
      saveBtn.disabled = busy || !status;
      testBtn.disabled = busy || !status || dirty || !(status.telegram_linked || (status.phone_connected && status.number));
      testBtn.title = dirty ? tr('urgentSaveFirst', 'Save your changes first, then send a test.') : '';
    }

    function showStatus() {
      enabledEl.checked = !!status.enabled;
      numberEl.value = status.number || '';
      bodyEl.classList.toggle('smva-hidden', !status.enabled);
      telegram.textContent = status.telegram_linked
        ? tr('urgentTelegramOn', 'Telegram: posts to %s').replace('%s', status.chat_title || '')
        : tr('urgentTelegramOff', 'Telegram: not connected. Connect a group under Voice AI → Staff Requests.');
      phone.textContent = !status.phone_connected
        ? tr('urgentPhoneNoTwilio', 'Call and text: connect your Twilio number above first.')
        : (status.number ? tr('urgentPhoneOn', 'Call and text: ready') : tr('urgentPhoneNoNumber', 'Call and text: enter an on-call number below.'));
      dirty = false;
      refreshButtons();
    }

    function post(action, fields) {
      return fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(Object.assign({ action: action, nonce: smvaAdmin.nonce }, fields || {})),
      }).then(function (r) { return r.json(); });
    }

    function markDirty() {
      dirty = true;
      setMsg('', '');
      bodyEl.classList.toggle('smva-hidden', !enabledEl.checked);
      refreshButtons();
    }
    enabledEl.addEventListener('change', markDirty);
    numberEl.addEventListener('input', markDirty);

    saveBtn.addEventListener('click', function () {
      var number = numberEl.value.replace(/[\s()\-.]/g, '');
      if (number && !E164.test(number)) {
        setMsg('err', tr('urgentBadNumber', 'Enter the on-call number in E.164 format, e.g. +15551234567.'));
        return;
      }
      busy = true;
      refreshButtons();
      setMsg('', '');
      post('smva_urgent_alert_save', { enabled: enabledEl.checked ? '1' : '0', number: number })
        .then(function (data) {
          if (data.success) {
            status = data.data;
            showStatus();
            setMsg('ok', tr('urgentSaved', 'Urgent alert settings saved.'));
          } else {
            setMsg('err', (data.data && data.data.message) || smvaS('Could not save. Please try again.'));
          }
        })
        .catch(function () { setMsg('err', smvaS('Network error. Please try again.')); })
        .finally(function () { busy = false; refreshButtons(); });
    });

    testBtn.addEventListener('click', function () {
      busy = true;
      refreshButtons();
      setMsg('', tr('urgentSending', 'Sending a real test alert…'));
      post('smva_urgent_alert_test')
        .then(function (data) {
          if (!data.success) {
            setMsg('err', (data.data && data.data.message) || smvaS('Could not send the test. Please try again.'));
            return;
          }
          var words = {
            sent: tr('urgentResultSent', 'sent'),
            failed: tr('urgentResultFailed', 'FAILED'),
            not_set_up: tr('urgentResultNotSetUp', 'not set up'),
          };
          var r = data.data;
          var failed = r.telegram === 'failed' || r.call === 'failed' || r.text === 'failed';
          setMsg(failed ? 'err' : 'ok', [
            tr('urgentChannelTelegram', 'Telegram') + ': ' + (words[r.telegram] || r.telegram),
            tr('urgentChannelCall', 'Call') + ': ' + (words[r.call] || r.call),
            tr('urgentChannelText', 'Text') + ': ' + (words[r.text] || r.text),
          ].join(' · '));
        })
        .catch(function () { setMsg('err', smvaS('Network error. Please try again.')); })
        .finally(function () { busy = false; refreshButtons(); });
    });

    post('smva_urgent_alert_status')
      .then(function (data) {
        if (!data.success) {
          setMsg('err', (data.data && data.data.message) || tr('urgentCouldNotLoad', 'Could not load these settings. Reload the page to try again.'));
          return;
        }
        status = data.data;
        enabledEl.disabled = false;
        showStatus();
      })
      .catch(function () { setMsg('err', tr('urgentCouldNotLoad', 'Could not load these settings. Reload the page to try again.')); });
  })();


  // ── Email a caller, and returning-caller recall ────────────────────────────
  // The documents live on the backend: it composes the email mid-call and its
  // answer is what decides whether the agent may tell the caller anything was
  // sent. What is edited here is only ever a proposal.
  (function () {
    var listEl = document.getElementById('smva-infodoc-list');
    if (!listEl) return; // Not on the Automation tab.

    var jsonEl   = document.getElementById('smva-infodoc-json');
    var modal    = document.getElementById('smva-infodoc-modal');
    var titleEl  = document.getElementById('smva-infodoc-title');
    var kwEl     = document.getElementById('smva-infodoc-keywords');
    var bodyEl   = document.getElementById('smva-infodoc-body');
    var msgEl    = document.getElementById('smva-infodoc-msg');
    var saveBtn  = document.getElementById('smva-infodoc-save');

    var docs = [];
    var editing = -1; // -1 means "adding", otherwise the index being edited.

    try { docs = JSON.parse(jsonEl.value) || []; } catch (e) { docs = []; }
    if (!Array.isArray(docs)) docs = [];

    function post(action, data) {
      return fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(Object.assign({ action: action, nonce: smvaAdmin.nonce }, data || {})),
      }).then(function (r) { return r.json(); });
    }

    function setMsg(ok, text) {
      msgEl.textContent = text || '';
      msgEl.style.color = text ? (ok ? '#059669' : '#dc2626') : '';
    }

    function render() {
      if (!docs.length) {
        listEl.innerHTML = '<p style="color:#9ca3af;font-size:13px;text-align:center;padding:16px 0">' +
          smvaAdmin.i18n.infodocEmpty + '</p>';
        return;
      }
      listEl.innerHTML = '';
      docs.forEach(function (doc, i) {
        var item = document.createElement('div');
        item.className = 'smva-tool-item';
        item.style.cssText = 'background:#f9fafb;border-radius:8px;padding:12px;margin-bottom:8px';

        var head = document.createElement('div');
        head.style.cssText = 'display:flex;justify-content:space-between;align-items:center;margin-bottom:4px';

        var name = document.createElement('code');
        name.style.cssText = 'font-size:13px;font-weight:600';
        name.textContent = doc.title || '';

        var actions = document.createElement('div');
        actions.style.cssText = 'display:flex;gap:6px';

        var edit = document.createElement('button');
        edit.type = 'button';
        edit.className = 'smva-btn';
        edit.style.cssText = 'padding:4px 10px;font-size:12px;flex:none;background:#e0f2fe;color:#0369a1';
        edit.textContent = smvaS('Edit');
        edit.addEventListener('click', function () { openModal(i); });

        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'smva-btn smva-btn-danger';
        del.style.cssText = 'padding:4px 10px;font-size:12px;flex:none';
        del.textContent = smvaS('Remove');
        del.addEventListener('click', function () {
          docs.splice(i, 1);
          render();
          setMsg(true, smvaS('Removed — press Save to apply.'));
        });

        actions.appendChild(edit);
        actions.appendChild(del);
        head.appendChild(name);
        head.appendChild(actions);

        var preview = document.createElement('div');
        preview.style.cssText = 'font-size:12px;color:#6b7280;white-space:pre-wrap';
        var body = String(doc.body || '');
        preview.textContent = body.length > 140 ? body.slice(0, 140) + '…' : body;

        item.appendChild(head);
        item.appendChild(preview);

        if (doc.keywords && doc.keywords.length) {
          var kw = document.createElement('div');
          kw.style.cssText = 'font-size:11px;color:#9ca3af;margin-top:6px';
          kw.textContent = 'also matches: ' + doc.keywords.join(', ');
          item.appendChild(kw);
        }
        listEl.appendChild(item);
      });
    }

    function openModal(index) {
      editing = typeof index === 'number' ? index : -1;
      var doc = editing >= 0 ? docs[editing] : { title: '', keywords: [], body: '' };
      document.getElementById('smva-infodoc-modal-title').textContent =
        editing >= 0 ? smvaS('Edit Document') : smvaS('Add Document');
      titleEl.value = doc.title || '';
      kwEl.value = (doc.keywords || []).join(', ');
      bodyEl.value = doc.body || '';
      modal.style.display = 'flex';
      titleEl.focus();
    }

    function closeModal() { modal.style.display = 'none'; editing = -1; }

    document.getElementById('smva-infodoc-add').addEventListener('click', function () { openModal(); });
    document.getElementById('smva-infodoc-modal-cancel').addEventListener('click', closeModal);

    document.getElementById('smva-infodoc-modal-save').addEventListener('click', function () {
      var title = titleEl.value.trim();
      var body  = bodyEl.value.trim();
      // The backend drops a document missing either, which would look like the
      // save silently ignoring it. Say so here instead.
      if (!title || !body) {
        window.alert(smvaS('A document needs both a title and something to send.'));
        return;
      }
      var doc = {
        title: title,
        keywords: kwEl.value.split(',').map(function (s) { return s.trim().toLowerCase(); }).filter(Boolean),
        body: body,
      };
      if (editing >= 0) docs[editing] = doc; else docs.push(doc);
      closeModal();
      render();
      setMsg(true, smvaS('Press Save to apply.'));
    });

    saveBtn.addEventListener('click', function () {
      saveBtn.disabled = true;
      setMsg(true, tr('savingEllipsis', 'Saving…'));
      // No caller_memory_enabled: that switch is on the Phone card now, and
      // the server keeps whatever the backend already has.
      post('smva_info_docs_save', {
        info_documents: JSON.stringify(docs),
      }).then(function (res) {
        saveBtn.disabled = false;
        if (res.success) {
          // Re-sync to what the backend actually kept, so the list can never
          // show a document the agent does not have.
          if (Array.isArray(res.data.info_documents)) { docs = res.data.info_documents; render(); }
          setMsg(true, smvaS('Saved.'));
        } else {
          setMsg(false, (res.data && res.data.message) || smvaS('Could not save.'));
        }
      }).catch(function () {
        saveBtn.disabled = false;
        setMsg(false, smvaS('Network error. Please try again.'));
      });
    });

    // Backend is the source of truth; the markup rendered from the local mirror.
    post('smva_info_docs_get').then(function (res) {
      if (!res.success) return; // No license yet — leave what the mirror gave us.
      if (Array.isArray(res.data.info_documents)) { docs = res.data.info_documents; render(); }
      if (!res.data.email_delivery_available) {
        setMsg(false, smvaS('Email delivery is not configured for this account yet — contact support.'));
      }
    });

    render();
  })();


  // ── Recognise returning callers (Phone card, Integrations tab) ────────────
  // Saves as soon as it is ticked: one switch, nothing to fill in first. The
  // server sends the Email a Caller documents back unchanged with it, because
  // the backend stores the two together.
  (function () {
    var box = document.getElementById('smva-caller-memory');
    var card = document.getElementById('smva-callmem-card');
    if (!box || !card) return; // Not on the Integrations tab.
    var msg = document.getElementById('smva-callmem-msg');

    function setMsg(kind, text) {
      msg.className = kind ? 'smva-int-msg ' + kind : 'smva-int-msg';
      msg.textContent = text || '';
    }

    function post(action, data) {
      return fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(Object.assign({ action: action, nonce: smvaAdmin.nonce }, data || {})),
      }).then(function (r) { return r.json(); });
    }

    box.addEventListener('change', function () {
      var wanted = box.checked;
      box.disabled = true;
      setMsg('', tr('savingEllipsis', 'Saving…'));
      post('smva_caller_memory_save', { caller_memory_enabled: wanted ? '1' : '0' }).then(function (res) {
        box.disabled = false;
        if (res.success) {
          box.checked = !!res.data.caller_memory_enabled;
          setMsg('ok', smvaS('Saved.'));
        } else {
          box.checked = !wanted;
          setMsg('err', (res.data && res.data.message) || smvaS('Could not save.'));
        }
      }).catch(function () {
        box.disabled = false;
        box.checked = !wanted;
        setMsg('err', smvaS('Network error. Please try again.'));
      });
    });

    // The page was drawn from the local copy; the backend is what the agent uses.
    if (!card.classList.contains('smva-hidden')) {
      post('smva_info_docs_get').then(function (res) {
        if (res && res.success && !box.disabled) box.checked = !!res.data.caller_memory_enabled;
      }).catch(function () {});
    }
  })();


  /* ── Feedback ────────────────────────────────────────────────────────────
     Deliberately does NOT clear the textarea on failure: the owner has just
     typed the only description of a bug that exists, and losing it to a
     network blip would mean losing the report as well. It clears on success
     only, which is also the only case where the text is safely elsewhere. */
  (function () {
    var sendBtn = document.getElementById('smva-fb-send');
    if (!sendBtn) return;

    var msgEl   = document.getElementById('smva-fb-msg');
    var label   = sendBtn.querySelector('.smva-fb-label');
    var spinner = sendBtn.querySelector('.smva-fb-spinner');
    var diagBox = document.getElementById('smva-fb-diag');
    var diagList = document.getElementById('smva-fb-diag-list');

    function say(ok, text) {
      msgEl.className = 'smva-int-msg' + (text ? (ok ? ' ok' : ' err') : '');
      msgEl.textContent = text || '';
    }

    // Unticking hides the list rather than leaving a promise on screen about
    // data that is no longer going anywhere.
    if (diagBox && diagList) {
      diagBox.addEventListener('change', function () {
        diagList.classList.toggle('smva-hidden', !diagBox.checked);
      });
    }

    sendBtn.addEventListener('click', function () {
      var message = (document.getElementById('smva-fb-message').value || '').trim();
      if (message.length < 10) {
        say(false, tr('feedbackTooShort', 'Please describe it in a little more detail.'));
        return;
      }

      sendBtn.disabled = true;
      label.classList.add('smva-hidden');
      spinner.classList.remove('smva-hidden');
      say(true, '');

      jQuery.post(window.smvaAdmin.ajaxUrl, {
        action: 'smva_send_feedback',
        nonce: window.smvaAdmin.nonce,
        type: document.getElementById('smva-fb-type').value,
        message: message,
        reply_to: document.getElementById('smva-fb-email').value,
        include_diagnostics: (diagBox && diagBox.checked) ? '1' : ''
      }).done(function (res) {
        if (res && res.success) {
          document.getElementById('smva-fb-message').value = '';
          say(true, (res.data && res.data.message) || tr('feedbackSent', 'Thank you — your message is on its way.'));
        } else {
          say(false, (res && res.data && res.data.message) || tr('couldNotSend', 'Could not send your message.'));
        }
      }).fail(function () {
        say(false, tr('networkErrorRetry', 'Network error. Please try again.'));
      }).always(function () {
        sendBtn.disabled = false;
        label.classList.remove('smva-hidden');
        spinner.classList.add('smva-hidden');
      });
    });
  })();

  // ── Appointments ──────────────────────────────────────────────────────────
  // Working hours are validated and stored on the backend — the availability
  // engine and the agent both read from there mid-call. What is built here is
  // only ever a proposal sent to /plugin/booking/config/save; the grid re-syncs
  // to whatever the backend actually accepted, so the two cannot drift apart.
  (function () {
    var root = document.getElementById('smva-appt-hours');
    if (!root) return; // Not on the Appointments tab.

    var DAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    function post(action, data) {
      return fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(Object.assign({ action: action, nonce: smvaAdmin.nonce }, data || {})),
      }).then(function (r) { return r.json(); });
    }

    function dayRow(day) {
      return root.querySelector('.smva-appt-day[data-day="' + day + '"]');
    }

    function setDayOpen(day, open, start, end) {
      var row = dayRow(day);
      if (!row) return;
      row.classList.toggle('is-open', !!open);
      row.querySelector('.smva-appt-day-open').checked = !!open;
      var startEl = row.querySelector('.smva-appt-start');
      var endEl   = row.querySelector('.smva-appt-end');
      startEl.disabled = endEl.disabled = !open;
      if (start) startEl.value = start;
      if (end) endEl.value = end;
    }

    // ── Services, staff and add-ons ─────────────────────────────────────────
    // Rows are built with createElement, never innerHTML: every value here is
    // owner-typed text that also comes back from the backend.
    var DAY_SHORT = { mon: 'Mon', tue: 'Tue', wed: 'Wed', thu: 'Thu', fri: 'Fri', sat: 'Sat', sun: 'Sun' };

    function el(tag, attrs, kids) {
      var n = document.createElement(tag);
      Object.keys(attrs || {}).forEach(function (k) {
        if (k === 'text') n.textContent = attrs[k];
        else if (k === 'className') n.className = attrs[k];
        else n.setAttribute(k, attrs[k]);
      });
      (kids || []).forEach(function (c) { if (c) n.appendChild(c); });
      return n;
    }

    function input(cls, value, placeholder, type, extra) {
      var i = el('input', Object.assign({ type: type || 'text', className: 'smva-appt-in ' + cls, placeholder: placeholder || '' }, extra || {}));
      i.value = value == null ? '' : String(value);
      return i;
    }

    function joinNames(list) { return (list || []).join(', '); }
    function splitNames(text) {
      return String(text || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    }

    function listEl(kind) { return document.getElementById('smva-appt-' + kind); }

    function refreshEmpty(kind) {
      var list = listEl(kind);
      if (!list) return;
      var empty = list.querySelector('.smva-appt-list-empty');
      var rows = list.querySelectorAll('.smva-appt-row').length;
      if (!rows && !empty) list.appendChild(el('div', { className: 'smva-appt-list-empty', text: list.getAttribute('data-empty') || '' }));
      if (rows && empty) empty.remove();
    }

    function addRow(kind, item) {
      var list = listEl(kind);
      if (!list) return;
      item = item || {};
      var cells = [];
      if (kind === 'services') {
        cells.push(input('smva-appt-in-name', item.name, tr('apptServiceName', 'Service, e.g. Haircut'), 'text', { maxlength: '80' }));
        cells.push(input('smva-appt-in-minutes', item.minutes || 30, '', 'number', { min: '5', max: '480', step: '5', title: tr('apptMinutes', 'Minutes') }));
        cells.push(el('span', { className: 'smva-appt-unit', text: tr('apptMin', 'min') }));
        cells.push(input('smva-appt-in-price', item.price, tr('apptPrice', 'Price, e.g. $40'), 'text', { maxlength: '40' }));
      } else if (kind === 'staff') {
        cells.push(input('smva-appt-in-name', item.name, tr('apptStaffName', 'Name, e.g. Andre'), 'text', { maxlength: '60' }));
        var days = el('div', { className: 'smva-appt-days' });
        DAY_KEYS.forEach(function (d) {
          var cb = el('input', { type: 'checkbox', value: d });
          cb.checked = (item.days || []).indexOf(d) !== -1;
          days.appendChild(el('label', { className: 'smva-appt-day-chip' }, [cb, el('span', { text: tr('day_' + d, DAY_SHORT[d]) })]));
        });
        cells.push(days);
        cells.push(input('smva-appt-in-services', joinNames(item.services), tr('apptStaffServices', 'Services they do (empty = all)')));
        cells.push(input('smva-appt-in-about', item.about, tr('apptStaffAbout', 'About, e.g. colour specialist, 10 years'), 'text', { maxlength: '160' }));
      } else {
        cells.push(input('smva-appt-in-name', item.name, tr('apptAddonName', 'Add-on, e.g. Deep conditioning'), 'text', { maxlength: '80' }));
        cells.push(input('smva-appt-in-price', item.price, tr('apptPrice', 'Price, e.g. $40'), 'text', { maxlength: '40' }));
        cells.push(input('smva-appt-in-services', joinNames(item.services), tr('apptAddonServices', 'With services (empty = all)')));
      }
      var row;
      var remove = el('button', { type: 'button', className: 'smva-btn smva-btn-ghost smva-btn-sm smva-appt-remove', 'aria-label': tr('remove', 'Remove'), text: '×' });
      remove.addEventListener('click', function () { row.remove(); refreshEmpty(kind); });
      row = el('div', { className: 'smva-appt-row smva-appt-row-' + kind }, cells.concat([remove]));
      list.appendChild(row);
      refreshEmpty(kind);
    }

    function renderList(kind, items) {
      var list = listEl(kind);
      if (!list) return;
      list.querySelectorAll('.smva-appt-row').forEach(function (r) { r.remove(); });
      (items || []).forEach(function (item) { addRow(kind, item); });
      refreshEmpty(kind);
    }

    function readList(kind) {
      var list = listEl(kind);
      if (!list) return [];
      var out = [];
      list.querySelectorAll('.smva-appt-row').forEach(function (row) {
        var name = (row.querySelector('.smva-appt-in-name').value || '').trim();
        if (!name) return; // An empty row is a row the owner never filled in.
        if (kind === 'services') {
          var mins = parseInt(row.querySelector('.smva-appt-in-minutes').value, 10);
          out.push({ name: name, minutes: Math.min(480, Math.max(5, isNaN(mins) ? 30 : mins)), price: (row.querySelector('.smva-appt-in-price').value || '').trim() });
        } else if (kind === 'staff') {
          var days = [];
          row.querySelectorAll('.smva-appt-days input:checked').forEach(function (cb) { days.push(cb.value); });
          out.push({ name: name, days: days, services: splitNames(row.querySelector('.smva-appt-in-services').value), about: (row.querySelector('.smva-appt-in-about').value || '').trim() });
        } else {
          out.push({ name: name, price: (row.querySelector('.smva-appt-in-price').value || '').trim(), services: splitNames(row.querySelector('.smva-appt-in-services').value) });
        }
      });
      return out;
    }

    document.querySelectorAll('.smva-appt-add').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var kind = btn.getAttribute('data-list');
        addRow(kind);
        var rows = listEl(kind).querySelectorAll('.smva-appt-row');
        var last = rows[rows.length - 1];
        if (last) last.querySelector('.smva-appt-in-name').focus();
      });
    });
    ['services', 'staff', 'addons'].forEach(function (k) { refreshEmpty(k); });

    // Every open day becomes exactly one window. The plugin UI keeps to one
    // window per day on purpose — split days (e.g. a lunch break) are a config
    // the backend already supports, but adding a second row per day here is a
    // v2, not part of this stage.
    function readConfigFromUI() {
      var hours = {};
      DAY_KEYS.forEach(function (day) {
        var row = dayRow(day);
        if (!row || !row.classList.contains('is-open')) return;
        var start = row.querySelector('.smva-appt-start').value || '09:00';
        var end   = row.querySelector('.smva-appt-end').value || '17:00';
        hours[day] = [{ start: start, end: end }];
      });
      return {
        slot_minutes: parseInt(document.getElementById('smva-appt-slot').value, 10) || 30,
        buffer_minutes: parseInt(document.getElementById('smva-appt-buffer').value, 10) || 0,
        min_notice_minutes: parseInt(document.getElementById('smva-appt-notice').value, 10) || 0,
        horizon_days: parseInt(document.getElementById('smva-appt-horizon').value, 10) || 30,
        meeting_type: document.getElementById('smva-appt-meeting-type').value || 'phone',
        location: document.getElementById('smva-appt-location').value || '',
        description: document.getElementById('smva-appt-description').value || '',
        hours: hours,
        services: readList('services'),
        staff: readList('staff'),
        addons: readList('addons'),
        sms_reminders: !!(document.getElementById('smva-appt-sms') || {}).checked,
        confirm_calls: !!(document.getElementById('smva-appt-calls') || {}).checked,
        callback_enabled: !!(document.getElementById('smva-appt-callback') || {}).checked,
      };
    }

    function applyConfigToUI(config) {
      config = config || {};
      var hours = config.hours || {};
      DAY_KEYS.forEach(function (day) {
        var windows = hours[day];
        if (windows && windows.length) {
          setDayOpen(day, true, windows[0].start, windows[0].end);
        } else {
          setDayOpen(day, false);
        }
      });
      if (config.slot_minutes) document.getElementById('smva-appt-slot').value = String(config.slot_minutes);
      document.getElementById('smva-appt-buffer').value = String(config.buffer_minutes || 0);
      if (config.min_notice_minutes !== undefined) document.getElementById('smva-appt-notice').value = String(config.min_notice_minutes);
      if (config.horizon_days) document.getElementById('smva-appt-horizon').value = String(config.horizon_days);
      if (config.meeting_type) document.getElementById('smva-appt-meeting-type').value = config.meeting_type;
      document.getElementById('smva-appt-location').value = config.location || '';
      document.getElementById('smva-appt-description').value = config.description || '';
      renderList('services', config.services);
      renderList('staff', config.staff);
      renderList('addons', config.addons);
      var smsEl = document.getElementById('smva-appt-sms');
      var callsEl = document.getElementById('smva-appt-calls');
      if (smsEl) smsEl.checked = !!config.sms_reminders;
      if (callsEl) callsEl.checked = !!config.confirm_calls;
      var callbackEl = document.getElementById('smva-appt-callback');
      if (callbackEl) callbackEl.checked = !!config.callback_enabled;
      applyMeetingType();
    }

    /**
     * What the Address field means depends entirely on the meeting type, and
     * one static label cannot say it. In person it is the only thing that gets
     * the visitor to the door; for video the joining link is minted by Google
     * per appointment and anything typed here is a fallback at best; on a phone
     * appointment there is nothing to fill in at all.
     *
     * Relabelling rather than hiding: an owner who switches to Phone should
     * still see the address they typed is still stored, not watch it vanish.
     */
    function applyMeetingType() {
      var type    = (document.getElementById('smva-appt-meeting-type') || {}).value || 'phone';
      var input   = document.getElementById('smva-appt-location');
      var hint    = document.getElementById('smva-appt-location-hint');
      var labelEl = document.querySelector('label[for="smva-appt-location"]');
      if (!input || !hint || !labelEl) return;

      if (type === 'in_person') {
        labelEl.textContent = tr('apptAddress', 'Address');
        input.placeholder   = tr('apptAddressPh', 'e.g. 12 High Street, Toronto');
        hint.textContent    = tr('apptAddressHint', 'Required. This is what the agent tells the visitor and what goes on the calendar event.');
      } else if (type === 'video') {
        labelEl.textContent = tr('apptJoinLink', 'Fallback joining link');
        input.placeholder   = tr('apptJoinLinkPh', 'e.g. https://zoom.us/j/your-room');
        hint.textContent    = tr('apptJoinLinkHint', 'Optional. With a calendar connected below, a Google Meet link is created per appointment and used instead of this.');
      } else {
        labelEl.textContent = tr('apptLocation', 'Location');
        input.placeholder   = tr('apptLocationPh', 'Not needed for phone appointments');
        hint.textContent    = tr('apptLocationHint', 'Nothing to fill in — the business calls the visitor on the number they leave.');
      }
      if (type !== 'in_person') clearLocationError();
    }

    // Defined once at file level (see tr() near the top of this file).

    function clearLocationError() {
      var input = document.getElementById('smva-appt-location');
      var hint  = document.getElementById('smva-appt-location-hint');
      if (input) input.classList.remove('smva-field-invalid');
      if (hint) hint.classList.remove('smva-field-warn');
    }

    var meetingTypeEl = document.getElementById('smva-appt-meeting-type');
    if (meetingTypeEl) meetingTypeEl.addEventListener('change', applyMeetingType);
    var locationEl = document.getElementById('smva-appt-location');
    if (locationEl) locationEl.addEventListener('input', function () {
      if (locationEl.value.trim()) clearLocationError();
    });

    // Day-row open/closed toggle.
    root.addEventListener('change', function (e) {
      if (!e.target.classList.contains('smva-appt-day-open')) return;
      var row = e.target.closest('.smva-appt-day');
      setDayOpen(row.getAttribute('data-day'), e.target.checked);
    });

    var copyBtn = document.getElementById('smva-appt-copy-mon');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var mon = dayRow('mon');
        var start = mon.querySelector('.smva-appt-start').value;
        var end   = mon.querySelector('.smva-appt-end').value;
        var open  = mon.classList.contains('is-open');
        DAY_KEYS.forEach(function (day) {
          if (day === 'mon') return;
          setDayOpen(day, open, start, end);
        });
      });
    }

    function setMsg(el, ok, text) {
      el.className = 'smva-int-msg' + (text ? (ok ? ' ok' : ' err') : '');
      el.textContent = text || '';
    }

    function loadConfig() {
      post('smva_booking_get_config').then(function (res) {
        if (!res.success) return; // No license yet — leave the resting defaults.
        var enabled = document.getElementById('smva-booking-enabled');
        enabled.checked = !!res.data.booking_enabled;
        if (res.data.booking_config && Object.keys(res.data.booking_config).length) {
          applyConfigToUI(res.data.booking_config);
        }
        // The page rendered from the local mirror, which can lag the backend.
        // Correct it, so the owner is never told their hours are in a zone the
        // agent isn't actually using.
        var tzEl = document.getElementById('smva-appt-tz');
        if (tzEl && res.data.timezone) tzEl.textContent = res.data.timezone;
        refreshPreview();
      });
    }

    var saveBtn = document.getElementById('smva-appt-save');
    if (saveBtn) {
      var saveLabel = saveBtn.querySelector('.smva-appt-save-label');
      var saveSpin  = saveBtn.querySelector('.smva-appt-save-spinner');
      var msg       = document.getElementById('smva-appt-msg');

      saveBtn.addEventListener('click', function () {
        // Caught here rather than by the backend, which accepts an empty
        // location for any meeting type: an in-person business that saves
        // without an address gets a booking flow that confirms a time and
        // never tells anyone where to go, and nothing anywhere reports it.
        var cfg = readConfigFromUI();
        if (cfg.meeting_type === 'in_person' && !String(cfg.location).trim()) {
          var input = document.getElementById('smva-appt-location');
          var hint  = document.getElementById('smva-appt-location-hint');
          if (input) { input.classList.add('smva-field-invalid'); input.focus(); }
          if (hint) hint.classList.add('smva-field-warn');
          setMsg(msg, false, tr('apptAddressRequired', 'Add the address visitors should come to, or change the meeting type.'));
          return;
        }

        saveBtn.disabled = true;
        saveLabel.classList.add('smva-hidden');
        saveSpin.classList.remove('smva-hidden');
        setMsg(msg, true, '');

        post('smva_booking_save_config', {
          booking_enabled: document.getElementById('smva-booking-enabled').checked ? '1' : '0',
          booking_config: JSON.stringify(cfg),
        }).then(function (res) {
          saveBtn.disabled = false;
          saveLabel.classList.remove('smva-hidden');
          saveSpin.classList.add('smva-hidden');
          if (res.success) {
            setMsg(msg, true, tr('saved', 'Saved.'));
            // Show what the backend kept (duplicates dropped, blanks trimmed),
            // not what was typed.
            if (res.data && res.data.booking_config) applyConfigToUI(res.data.booking_config);
            refreshPreview();
          } else {
            var detail = res.data && res.data.details ? ' (' + res.data.details + ')' : '';
            setMsg(msg, false, ((res.data && res.data.message) || tr('couldNotSave', 'Could not save.')) + detail);
          }
        }).catch(function () {
          saveBtn.disabled = false;
          saveLabel.classList.remove('smva-hidden');
          saveSpin.classList.add('smva-hidden');
          setMsg(msg, false, tr('networkErrorRetry', 'Network error. Please try again.'));
        });
      });
    }

    // Renders the slot's own localTime (a plain "HH:MM" the backend already
    // computed in the site's agent_timezone) rather than reformatting
    // s.startUtc through the browser's Intl — which renders in whatever
    // timezone the admin's own browser happens to be in. An owner in Tehran
    // previewing a Paris business's hours must see Paris time, not Tehran time.
    function formatSlotTime(hhmm) {
      var m = /^(\d{2}):(\d{2})$/.exec(hhmm || '');
      if (!m) return hhmm;
      var h = parseInt(m[1], 10);
      var period = h >= 12 ? 'PM' : 'AM';
      var h12 = h % 12 || 12;
      return h12 + ':' + m[2] + ' ' + period;
    }

    // day.date is already the site's local calendar date. Formatting it in UTC
    // keeps it that date: passing it through the browser's zone can shift it a
    // day for any admin west of UTC.
    function formatSlotDate(dateStr) {
      try {
        return new Date(dateStr + 'T12:00:00Z').toLocaleDateString([], {
          weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC',
        });
      } catch (e) { return dateStr; }
    }

    // The week view itself lives in assets/schedule.js, shared with the
    // [smva_schedule] shortcode and the WordPress dashboard widget. Here it
    // draws from the form as it stands, so an unsaved edit previews too.
    function renderPreview(data, appts) {
      var el = document.getElementById('smva-appt-preview');
      var summary = document.getElementById('smva-appt-preview-summary');
      if (!el || !window.SMVASchedule) return;
      window.SMVASchedule.render(el, data, appts, readConfigFromUI(), summary);
    }

    /**
     * @param {boolean} live  true only when the owner pressed Refresh, which
     *   is what makes the backend re-ask Google instead of serving its cache.
     *   Every other caller here is an incidental redraw (page load, save,
     *   calendar connect) and has no reason to spend a Google round trip.
     */
    function refreshPreview(live) {
      var el = document.getElementById('smva-appt-preview');
      if (el) el.innerHTML = '<div class="smva-appt-preview-empty">' + smvaS('Loading...') + '</div>';
      var args = { booking_config: JSON.stringify(readConfigFromUI()) };
      if (live === true) args.refresh = '1';
      // Booked appointments are drawn too; a failed list just leaves them out.
      var appts = post('smva_booking_appointments').then(function (r) {
        return r && r.success ? (r.data && r.data.appointments) || [] : [];
      }).catch(function () { return []; });
      Promise.all([post('smva_booking_slots', args), appts]).then(function (out) {
        var res = out[0];
        if (res.success) renderPreview(res.data, out[1]);
        else if (el) el.innerHTML = '<div class="smva-appt-preview-empty">' + smvaS('Could not load availability.') + '</div>';
      });
    }

    var refreshBtn = document.getElementById('smva-appt-refresh');
    // Not `addEventListener('click', refreshPreview)`: that hands the click
    // event itself in as the first argument, which is truthy, so every
    // incidental redraw would look like a deliberate Refresh.
    if (refreshBtn) refreshBtn.addEventListener('click', function () { refreshPreview(true); });

    // ── Google Calendar connection ──────────────────────────────────────────
    var gcalSub    = document.getElementById('smva-gcal-sub');
    var gcalBadge  = document.getElementById('smva-gcal-badge');
    var gcalHint   = document.getElementById('smva-gcal-hint');
    var gcalMsg    = document.getElementById('smva-gcal-msg');
    var gcalConn   = document.getElementById('smva-gcal-connect');
    var gcalDisc   = document.getElementById('smva-gcal-disconnect');

    function renderCalendarStatus(res) {
      if (!res.success) {
        gcalSub.textContent = smvaS('Could not check calendar status.');
        return;
      }
      var d = res.data;
      gcalConn.classList.toggle('smva-hidden', !!d.connected);
      gcalDisc.classList.toggle('smva-hidden', !d.connected);

      if (d.connected && d.needs_reauth) {
        gcalBadge.className   = 'smva-int-badge-warn';
        gcalBadge.textContent = smvaS('Reconnect needed');
        gcalBadge.classList.remove('smva-hidden');
        gcalSub.textContent = d.account_email ? d.account_email : smvaS('Connection needs to be renewed.');
        gcalHint.textContent = smvaS('Google access expired or was revoked. Booking still works off your working hours; reconnect to resume calendar sync.');
        gcalConn.classList.remove('smva-hidden'); // Reconnect uses the same button.
        gcalConn.textContent = smvaS('Reconnect Google Calendar');
      } else if (d.connected) {
        gcalBadge.className   = 'smva-int-badge-connected';
        gcalBadge.textContent = smvaS('✓ Connected');
        gcalBadge.classList.remove('smva-hidden');
        gcalSub.textContent = d.account_email || tr('connected', 'Connected');
        gcalHint.textContent = smvaS('New appointments are added to this calendar, and busy times are kept off the availability shown to visitors.');
      } else {
        gcalBadge.classList.add('smva-hidden');
        gcalSub.textContent = d.available === false ? smvaS('Not available yet') : smvaS('Not connected');
        gcalHint.textContent = smvaS('Booking works from your working hours alone until you connect a calendar.');
        gcalConn.textContent = smvaS('Connect Google Calendar');
      }
    }

    function loadCalendarStatus() {
      post('smva_calendar_status').then(renderCalendarStatus);
    }

    if (gcalConn) {
      gcalConn.addEventListener('click', function () {
        gcalConn.disabled = true;
        setMsg(gcalMsg, true, '');
        post('smva_calendar_connect_url').then(function (res) {
          if (res.success && res.data.url) {
            // Full navigation, not a popup: the consent screen needs the whole
            // tab, and the callback lands back on this same wp-admin page.
            window.location.href = res.data.url;
          } else {
            gcalConn.disabled = false;
            setMsg(gcalMsg, false, (res.data && res.data.message) || smvaS('Could not start the connection.'));
          }
        }).catch(function () {
          gcalConn.disabled = false;
          setMsg(gcalMsg, false, smvaS('Network error. Please try again.'));
        });
      });
    }

    if (gcalDisc) {
      gcalDisc.addEventListener('click', function () {
        if (!confirm(tr('confirmDisconnectGcal', 'Disconnect Google Calendar? Booking will keep working from your working hours alone.'))) return;
        gcalDisc.disabled = true;
        gcalDisc.textContent = tr('disconnecting', 'Disconnecting...');
        post('smva_calendar_disconnect').then(function (res) {
          gcalDisc.disabled = false;
          gcalDisc.textContent = tr('disconnect', 'Disconnect');
          if (res.success) { loadCalendarStatus(); refreshPreview(); }
          else setMsg(gcalMsg, false, (res.data && res.data.message) || smvaS('Could not disconnect.'));
        });
      });
    }

    // The OAuth callback 302-redirects here with ?calendar=connected|denied|...
    // rather than rendering its own page (see routes/oauth/google.ts) — this is
    // where that outcome actually gets shown to the owner.
    var calParam = new URLSearchParams(window.location.search).get('calendar');
    if (calParam) {
      var messages = {
        connected: ['ok', smvaS('Google Calendar connected.')],
        denied: ['err', smvaS('Calendar connection was cancelled.')],
        expired: ['err', smvaS('That connection link expired. Please try again.')],
        invalid_state: ['err', smvaS('Could not verify that request. Please try again.')],
        exchange_failed: ['err', smvaS('Google did not confirm the connection. Please try again.')],
      };
      var m = messages[calParam] || ['err', smvaS('Calendar connection could not be completed.')];
      setMsg(gcalMsg, m[0] === 'ok', m[1]);
      var url = new URL(window.location.href);
      url.searchParams.delete('calendar');
      window.history.replaceState({}, '', url.toString());
    }

    // Before loadConfig answers, and whatever it answers: a site with no
    // license yet keeps the resting defaults, and those still need the Address
    // field to say which of its three meanings is in force.
    applyMeetingType();

    loadConfig();
    loadCalendarStatus();
  })();


  // ── Knowledge Base File Upload ───────────────────────────────────────────
  (function () {
    var uploadBtn = document.getElementById('smva-kb-upload-btn');
    if (!uploadBtn) return;

    uploadBtn.addEventListener('click', function () {
      var fileInput = document.getElementById('smva-kb-file');
      var msgEl     = document.getElementById('smva-kb-upload-msg');
      var label     = document.getElementById('smva-kb-upload-label');
      var spinner   = document.getElementById('smva-kb-upload-spinner');

      if (!fileInput.files || !fileInput.files[0]) {
        msgEl.style.display = 'block';
        msgEl.style.color   = '#b91c1c';
        msgEl.textContent   = smvaS('Please select a file first.');
        return;
      }

      var formData = new FormData();
      formData.append('action', 'smva_upload_knowledge_file');
      formData.append('nonce', smvaAdmin.nonce);
      formData.append('file', fileInput.files[0]);

      label.style.display   = 'none';
      spinner.style.display = '';
      uploadBtn.disabled    = true;
      msgEl.style.display   = 'none';

      fetch(smvaAdmin.ajaxUrl, {
        method: 'POST',
        body: formData,
      })
      .then(function(r) { return r.json(); })
      .then(function(data) {
        msgEl.style.display = 'block';
        if (data.success) {
          msgEl.style.color = '#15803d';
          msgEl.textContent = (data.data && data.data.message) || smvaS('File processed successfully.');
          fileInput.value   = '';
        } else {
          msgEl.style.color = '#b91c1c';
          msgEl.textContent = (data.data && data.data.message) || smvaS('Upload failed. Please try again.');
        }
        label.style.display   = '';
        spinner.style.display = 'none';
        uploadBtn.disabled    = false;
      })
      .catch(function() {
        msgEl.style.display = 'block';
        msgEl.style.color   = '#b91c1c';
        msgEl.textContent   = smvaS('Network error. Please try again.');
        label.style.display   = '';
        spinner.style.display = 'none';
        uploadBtn.disabled    = false;
      });
    });
  })();



  // ── Migrated from admin-page.php ──────────────────────────────────────────

(function(){
                        function filterVoices(gender){
                            var sel = document.getElementById('smva-voice-select');
                            if(!sel) return;
                            var opts = sel.options;
                            var firstVisible = null;
                            for(var i=0;i<opts.length;i++){
                                var show = opts[i].dataset.gender === gender;
                                opts[i].style.display = show ? '' : 'none';
                                if(show && firstVisible===null) firstVisible = opts[i].value;
                            }
                            // if current selection is hidden, switch to first visible
                            if(sel.options[sel.selectedIndex] && sel.options[sel.selectedIndex].style.display==='none'){
                                sel.value = firstVisible || sel.options[0].value;
                                sel.dispatchEvent(new Event('change'));
                            }
                        }
                        document.addEventListener('DOMContentLoaded', function(){
                            var tabs = document.querySelectorAll('.smva-gender-btn');
                            var sel  = document.getElementById('smva-voice-select');
                            // init — hide voices of opposite gender
                            var initGender = sel ? (sel.options[sel.selectedIndex]?.dataset.gender || 'f') : 'f';
                            filterVoices(initGender);
                            tabs.forEach(function(btn){
                                btn.addEventListener('click', function(){
                                    tabs.forEach(function(b){b.classList.remove('active');});
                                    btn.classList.add('active');
                                    filterVoices(btn.dataset.gender);
                                });
                            });
                        });
                    })();

function smvaSelectStyle(val) {
        document.querySelectorAll('[name=response_style]').forEach(function(r) {
            r.checked = r.value === val;
            var lbl = r.closest('label');
            if (lbl) lbl.style.borderColor = r.value === val ? '#2563eb' : '#e5e7eb';
        });
    }


jQuery(function($){
        var allSessions = {};
        function loadHistory(){
            $('#smva-history-loading').show();
            $('#smva-history-list, #smva-history-empty').hide();
            $.post(smvaAdmin.ajaxUrl,{action:'smva_chat_history',nonce:smvaAdmin.nonce,limit:100})
            .done(function(res){
                $('#smva-history-loading').hide();
                if(!res.success||!res.data||!res.data.sessions){$('#smva-history-empty').show();return;}
                allSessions = res.data.sessions;
                renderSessions(allSessions);
            }).fail(function(){$('#smva-history-loading').hide();$('#smva-history-empty').text(smvaS('Error.')).show();});
        }
        function esc(s){return $('<div>').text(s).html();}
        function parseMarkdown(text) {
            return esc(text)
                .replace(/\*\*(.+?)\*\*/g,'<strong>$1</strong>')
                .replace(/\*(.+?)\*/g,'<em>$1</em>')
                .replace(/^\* (.+)$/gm,'<li style="margin-left:16px">$1</li>')
                .replace(/\n/g,'<br>');
        }
        function renderSessions(sessions){
            var keys=Object.keys(sessions);
            if(!keys.length){$('#smva-history-empty').show();$('#smva-history-list').hide();return;}
            // Sort sessions by most recent first
            keys.sort(function(a,b){
                var aDate=sessions[a][0]?new Date(sessions[a][0].created_at):0;
                var bDate=sessions[b][0]?new Date(sessions[b][0].created_at):0;
                return bDate-aDate;
            });
            var html='';
            keys.forEach(function(sid,idx){
                var msgs=sessions[sid];
                // Sort messages by created_at ascending
                var sorted=msgs.slice().sort(function(a,b){return new Date(a.created_at)-new Date(b.created_at);});
                var firstUser=sorted.find(function(m){return m.role==='user';});
                var preview=firstUser?firstUser.content:'(no user message)';
                var date=new Date(sorted[0].created_at).toLocaleString();
                var bubbles='';
                sorted.forEach(function(m){
                    var isUser=m.role==='user';
                    var time=new Date(m.created_at).toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'});
                    var content=isUser?esc(m.content):parseMarkdown(m.content);
                    bubbles+='<div class="smva-bubble-wrap" style="align-items:'+(isUser?'flex-end':'flex-start')+';display:flex;flex-direction:column;margin-bottom:4px">'
                        +'<div class="smva-bubble smva-bubble-'+(isUser?'user':'bot')+'">'+content+'</div>'
                        +'<div class="smva-bubble-time" style="text-align:'+(isUser?'right':'left')+'">'+time+'</div></div>';
                });
                var isFirst = idx === 0;
                html+='<div class="smva-session-card">'
                    +'<div class="smva-session-hdr" data-idx="'+idx+'">'
                    +'<div style="flex:1;min-width:0"><div class="smva-session-preview">'+esc(preview)+'</div>'
                    +'<div class="smva-session-meta">'+date+' · '+sorted.length+' messages</div></div>'
                    +'<span class="smva-tog" style="color:#9ca3af;font-size:18px;transition:transform .2s;flex-shrink:0">'+(isFirst?'▴':'▾')+'</span></div>'
                    +'<div class="smva-session-msgs'+(isFirst?' open':'')+'" id="smva-msgs-'+idx+'">'+bubbles+'</div></div>';
            });
            $('#smva-history-list').html(html).css('display','flex').show();
        }
        $(document).on('click','.smva-session-hdr',function(){
            var idx=$(this).data('idx');
            var m=$('#smva-msgs-'+idx);
            m.toggleClass('open');
            $(this).find('.smva-tog').css('transform',m.hasClass('open')?'rotate(180deg)':'');
        });
        $('#smva-history-search').on('input',function(){
            var q=$(this).val().toLowerCase();
            if(!q){renderSessions(allSessions);return;}
            var f={};
            Object.keys(allSessions).forEach(function(sid){
                if(allSessions[sid].some(function(m){return m.content.toLowerCase().indexOf(q)>-1;}))f[sid]=allSessions[sid];
            });
            renderSessions(f);
        });
        $('#smva-history-refresh').on('click',loadHistory);
        loadHistory();
    });

jQuery(function($){
    function esc(s){return $('<div>').text(s || '').html();}
    function renderHealth(data){
        var html=''; Object.keys(data||{}).forEach(function(k){var it=data[k]||{}; var cls=it.ok?'ok':'bad'; var icon=it.ok?'✓':'!'; html+='<div class="smva-health-item '+cls+'"><div class="smva-health-icon">'+icon+'</div><div><div class="smva-health-title">'+esc(it.label)+'</div><div class="smva-health-detail">'+esc(it.detail)+'</div></div><div class="smva-health-state">'+(it.ok?'OK':smvaS('Check'))+'</div></div>';});
        $('#smva-health-results').attr('class','smva-health-grid').html(html || '<div>' + smvaS('No result.') + '</div>');
    }
    function loadLogs(){
        $('#smva-event-logs').html('<div style="color:#94a3b8">' + smvaS('Loading...') + '</div>');
        $.post(smvaAdmin.ajaxUrl,{action:'smva_get_event_logs',nonce:smvaAdmin.nonce},function(r){
            var logs=(r.success&&r.data)||[]; if(!logs.length){$('#smva-event-logs').html('<div style="color:#94a3b8">' + smvaS('No events yet.') + '</div>');return;}
            $('#smva-event-logs').html(logs.map(function(l){return '<div style="border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;direction:ltr!important;text-align:left!important;unicode-bidi:isolate"><div style="display:flex;justify-content:space-between;align-items:center;direction:ltr;text-align:left"><strong style="font-size:12px;color:#334155;font-family:monospace">'+esc(l.type)+'</strong><span style="color:#94a3b8;font-size:11px;font-family:monospace">'+esc(l.time)+'</span></div><div style="font-size:13px;color:#475569;margin-top:3px;direction:ltr;text-align:left">'+esc(l.message)+'</div></div>';}).join(''));
        });
    }
    $('#smva-run-health').on('click',function(){var b=$(this);b.prop('disabled',true).text(smvaS('Checking...'));$.post(smvaAdmin.ajaxUrl,{action:'smva_health_check',nonce:smvaAdmin.nonce},function(r){if(r.success)renderHealth(r.data);else $('#smva-health-results').html('<div style="color:#b91c1c">' + smvaS('Health check failed.') + '</div>');loadLogs();}).always(function(){b.prop('disabled',false).text(smvaAdmin.i18n.runCheck);});});
    $('#smva-refresh-logs').on('click',loadLogs);
    $('#smva-clear-logs').on('click',function(){if(!confirm(smvaS('Clear event logs?')))return;$.post(smvaAdmin.ajaxUrl,{action:'smva_clear_event_logs',nonce:smvaAdmin.nonce},loadLogs);});
    loadLogs();
});



  // ── Leads tab ───────────────────────────────────────────────────────────────
  (function(){
      if(!document.getElementById('smva-leads-tbody'))return; // not on the Leads tab
      var page=1,total=0,limit=20,allLeads=[];
      var smvaLeadsAjaxUrl = smvaAdmin.ajaxUrl;
      var smvaLeadsNonce   = smvaAdmin.nonce;
      function load(p){
          page=p||1;
          jQuery.post(smvaLeadsAjaxUrl,{action:'smva_get_leads',nonce:smvaLeadsNonce,page:page,limit:limit},function(r){
              if(!r || !r.success){
                  var tb=document.getElementById('smva-leads-tbody');
                  if(tb){ tb.innerHTML='<tr><td colspan="8" style="text-align:center;padding:24px;color:#b91c1c">' + smvaS('Could not load leads.') + '</td></tr>'; }
                  return;
              }
              allLeads=(r.data&&r.data.leads)?r.data.leads:[];total=(r.data&&r.data.total)?r.data.total:0;
              render(allLeads);renderPagination();
              document.getElementById('smva-leads-count').textContent=total+' leads total';
          }).fail(function(){
              var tb=document.getElementById('smva-leads-tbody');
              if(tb){ tb.innerHTML='<tr><td colspan="8" style="text-align:center;padding:24px;color:#b91c1c">' + smvaS('Could not load leads.') + '</td></tr>'; }
          });
      }
      function esc(v){
          return String(v == null ? '' : v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c];});
      }
      // How a "call me now" callback ended. Only leads that came from one have a status.
      var CALL_LABELS={answered:['callAnswered','Answered','#ecfdf5','#047857'],calling:['callInProgress','Calling','#eff6ff','#1d4ed8'],verified:['callInProgress','Calling','#eff6ff','#1d4ed8'],voicemail:['callVoicemail','Voicemail','#fffbeb','#92400e'],no_answer:['callNoAnswer','No answer','#fffbeb','#92400e'],failed:['callFailed','Call failed','#fef2f2','#b91c1c'],declined:['callDeclined','Asked not to be called','#fef2f2','#b91c1c']};
      function callText(l){
          var c=l&&CALL_LABELS[l.call_status];
          if(!c)return '';
          var t=tr(c[0],c[1]), s=parseInt(l.call_seconds,10);
          if(l.call_status==='answered'&&s>0)t+=' · '+Math.floor(s/60)+':'+('0'+(s%60)).slice(-2);
          return t;
      }
      function callBadge(l){
          var c=l&&CALL_LABELS[l.call_status];
          if(!c)return '<span style="color:#9ca3af">—</span>';
          return '<span style="font-size:11px;padding:2px 8px;background:'+c[2]+';color:'+c[3]+';border-radius:10px;white-space:nowrap">'+esc(callText(l))+'</span>';
      }
      function render(leads){
          var tb=document.getElementById('smva-leads-tbody');
          if(!leads||!leads.length){tb.innerHTML='<tr><td colspan="8" style="text-align:center;padding:24px;color:#9ca3af">' + smvaS('No leads yet.') + '</td></tr>';return;}
          tb.innerHTML=leads.map(function(l){
              var created = l.created_at ? new Date(l.created_at).toLocaleString() : '—';
              var email = l.email ? String(l.email) : '';
              var phone = l.phone ? String(l.phone) : '';
              // Only outcomes the owner can act on or rely on. 'duplicate' and
              // 'transferred' mean someone already knows.
              var alertBadge = '';
              if (l.alert_status === 'sent') {
                  alertBadge = ' <span style="font-size:11px;padding:2px 8px;background:#ecfdf5;color:#047857;border-radius:10px;white-space:nowrap">'+esc(tr('leadAlertSent','Alert sent'))+'</span>';
              } else if (l.alert_status === 'failed' || l.alert_status === 'rate_limited') {
                  alertBadge = ' <span title="'+esc(tr('leadAlertFailedHelp','This lead was marked urgent, but no alert could be confirmed. Call them back as soon as you can.'))+'" style="font-size:11px;padding:2px 8px;background:#fef2f2;color:#b91c1c;border-radius:10px;white-space:nowrap">'+esc(tr('leadAlertFailed','Alert failed'))+'</span>';
              }
              return '<tr><td style="font-size:12px;white-space:nowrap">'+esc(created)+'</td>'+
              // caller_company: a phone caller who said they call for a company.
              '<td>'+esc(l.name||'—')+(l.caller_company?'<div style="font-size:11px;color:#6b7280">'+esc(l.caller_company)+'</div>':'')+'</td>'+
              '<td>'+(email?'<a href="mailto:'+esc(email)+'">'+esc(email)+'</a>':'—')+'</td>'+ 
              '<td>'+(phone?'<a href="tel:'+esc(phone)+'">'+esc(phone)+'</a>':'—')+'</td>'+ 
              '<td><span style="font-size:11px;padding:2px 8px;background:#eff6ff;color:#1d4ed8;border-radius:10px">'+esc(l.source||'—')+'</span>'+alertBadge+'</td>'+
              '<td>'+callBadge(l)+'</td>'+
              '<td style="font-size:12px;color:#6b7280;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+esc(l.notes||'—')+'</td>'+ 
              '<td><button class="button button-small smva-lead-del" data-id="'+esc(l.id||'')+'">' + smvaS('Delete') + '</button></td></tr>';
          }).join('');
          document.querySelectorAll('.smva-lead-del').forEach(function(b){
              b.addEventListener('click',function(){
                  if(!confirm(smvaS('Delete this lead?')))return;
                  var id=this.dataset.id;
                  jQuery.post(smvaLeadsAjaxUrl,{action:'smva_delete_lead',nonce:smvaLeadsNonce,lead_id:id},function(r){if(r.success)load(page);});
              });
          });
      }
      function renderPagination(){
          var pages=Math.ceil(total/limit),el=document.getElementById('smva-leads-pagination');
          if(pages<=1){el.innerHTML='';return;}
          var h='';for(var i=1;i<=pages;i++)h+='<button type="button" class="button'+(i===page?' button-primary':'')+'" onclick="smvaLP('+i+')">'+i+'</button>';
          el.innerHTML=h;
      }
      window.smvaLP=function(p){load(p);};
      var exportBtn=document.getElementById('smva-leads-export-btn');
      if(exportBtn)exportBtn.addEventListener('click',function(){
          if(!allLeads.length){alert(smvaS('No leads to export'));return;}
          var csv=['Date,Name,Company,Email,Phone,Source,Call,Notes'];
          allLeads.forEach(function(l){csv.push(['"'+(l.created_at||'')+'"','"'+(l.name||'')+'"','"'+String(l.caller_company||'').replace(/"/g,"'")+'"','"'+(l.email||'')+'"','"'+(l.phone||'')+'"','"'+(l.source||'')+'"','"'+callText(l)+'"','"'+(l.notes||'').replace(/"/g,"'")+'"'].join(','));});
          var a=document.createElement('a');
          a.href=URL.createObjectURL(new Blob([csv.join('\n')],{type:'text/csv'}));
          a.download='leads-'+new Date().toISOString().slice(0,10)+'.csv';
          a.click();
      });
      load(1);
  })();


  // ── Reactivate license on this site ─────────────────────────────────────
  (function(){
    var btn = document.getElementById('smva-reactivate-here-btn');
    if (!btn) return;
    btn.addEventListener('click', function() {
      btn.disabled = true;
      btn.textContent = smvaS('Reactivating...');
      var msg = document.getElementById('smva-reactivate-msg');
      var params = new URLSearchParams({
        action: 'smva_reactivate_here',
        nonce: smvaAdmin.nonce
      });
      fetch(smvaAdmin.ajaxUrl, { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: params })
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (data.success) {
          if (msg) { msg.style.color='#16a34a'; msg.textContent=smvaS('✓ Reactivated! Reloading...'); }
          setTimeout(function(){ location.reload(); }, 1200);
        } else {
          btn.disabled = false;
          btn.textContent = smvaS('Reactivate on this site');
          if (msg) { msg.style.color='#dc2626'; msg.textContent = (data.data && data.data.message) ? data.data.message : smvaS('Error. Please try again.'); }
        }
      })
      .catch(function(){
        btn.disabled = false;
        btn.textContent = smvaS('Reactivate on this site');
        if (msg) { msg.style.color='#dc2626'; msg.textContent=smvaS('Connection error.'); }
      });
    });
  })();

  // ── Dismiss trial notice ─────────────────────────────────────────────────
  (function(){
    var n = document.getElementById('smva-trial-notice');
    if (!n) return;
    n.addEventListener('click', function(e){
      if (!e.target.classList.contains('notice-dismiss')) return;
      jQuery.post(smvaAdmin.ajaxUrl, {
        action: 'smva_dismiss_trial_notice',
        nonce: smvaAdmin.nonce
      });
    });
  })();

  // ── Review request notice ────────────────────────────────────────────────
  (function(){
    var n = document.getElementById('smva-review-notice');
    if (!n) return;
    function send(mode){
      jQuery.post(smvaAdmin.ajaxUrl, {
        action: 'smva_dismiss_review_notice',
        nonce: smvaAdmin.nonce,
        mode: mode
      });
    }
    var yes = document.getElementById('smva-review-yes');
    if (yes) yes.addEventListener('click', function(){ send('done'); });
    var done = document.getElementById('smva-review-done');
    if (done) done.addEventListener('click', function(){ send('done'); n.style.display = 'none'; });
    // The X (is-dismissible) just snoozes for another week. Use closest() so a
    // click on the button's inner <span> still counts as dismissing.
    n.addEventListener('click', function(e){
      if (!e.target.closest || !e.target.closest('.notice-dismiss')) return;
      send('later');
    });
  })();

}(jQuery));
// ── Staff Requests tab ─────────────────────────────────────────────────────
(function () {
  var form = document.getElementById('smva-requests-settings-form');
  var list = document.querySelectorAll('.smva-rq-item');
  if (!form && !list.length) return;

  function t(key) { return (smvaAdmin.i18n && smvaAdmin.i18n[key]) || key; }

  function post(action, fields) {
    var body = new URLSearchParams(Object.assign({ action: action, nonce: smvaAdmin.nonce }, fields || {}));
    return fetch(smvaAdmin.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body
    }).then(function (r) { return r.json(); });
  }

  function show(el, ok, text) {
    if (!el) return;
    el.className = el.className.replace(/\s*\b(ok|err)\b/g, '') + (ok ? ' ok' : ' err');
    el.textContent = text || (ok ? '' : t('rqError'));
  }

  function errorText(res) {
    return (res && res.data && res.data.message) || t('rqError');
  }

  // Go to the list the request now sits in, opened at it. Taking or closing
  // one moves it out of "Waiting", so a plain reload would make it vanish.
  function reloadAt(ref, state) {
    var url = new URL(window.location.href);
    if (state) { url.searchParams.set('state', state); url.searchParams.delete('paged'); }
    url.hash = ref;
    if (url.href === window.location.href) { window.location.reload(); } else { window.location.href = url.href; }
  }

  if (form) {
    var settingsMsg = document.getElementById('smva-rq-settings-msg');
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = form.querySelector('button[type=submit]');
      btn.disabled = true;
      var fd = new FormData(form);
      var fields = {};
      fd.forEach(function (v, k) { fields[k] = v; });
      post('smva_requests_save_settings', fields)
        .then(function (res) { show(settingsMsg, res.success, res.success ? res.data.message : errorText(res)); })
        .catch(function () { show(settingsMsg, false, smvaAdmin.i18n.connectionError); })
        .then(function () { btn.disabled = false; });
    });

    var toggle = document.getElementById('smva-rq-toggle');
    if (toggle) {
      toggle.addEventListener('click', function () {
        var on = toggle.getAttribute('data-enabled') === '1';
        if (on && !window.confirm(t('rqConfirmDisable'))) return;
        toggle.disabled = true;
        post(on ? 'smva_requests_disable' : 'smva_requests_enable')
          .then(function (res) {
            if (res.success) { window.location.reload(); return; }
            show(settingsMsg, false, errorText(res));
            toggle.disabled = false;
          })
          .catch(function () { show(settingsMsg, false, smvaAdmin.i18n.connectionError); toggle.disabled = false; });
      });
    }
  }

  document.querySelectorAll('.smva-rq-actions').forEach(function (box) {
    var id  = box.getAttribute('data-id');
    var ref = box.getAttribute('data-ref');
    var msg = box.querySelector('.smva-rq-msg');

    function run(btn, action, fields, confirmText, nextState) {
      if (confirmText && !window.confirm(confirmText)) return;
      btn.disabled = true;
      post(action, Object.assign({ id: id }, fields))
        .then(function (res) {
          if (res.success) { reloadAt(ref, nextState); return; }
          show(msg, false, errorText(res));
          btn.disabled = false;
        })
        .catch(function () { show(msg, false, smvaAdmin.i18n.connectionError); btn.disabled = false; });
    }

    var claim = box.querySelector('.smva-rq-claim');
    if (claim) claim.addEventListener('click', function () { run(claim, 'smva_requests_claim', {}, null, 'claimed'); });

    var note = box.querySelector('.smva-rq-note');
    note.addEventListener('click', function () {
      run(note, 'smva_requests_note', { note: box.querySelector('.smva-rq-note-text').value });
    });

    var resolve = box.querySelector('.smva-rq-resolve');
    resolve.addEventListener('click', function () {
      var picked = box.querySelector('input[type=radio]:checked');
      var mode = picked ? picked.value : 'other';
      run(resolve, 'smva_requests_resolve', {
        mode: mode,
        channel: box.querySelector('.smva-rq-channel').value,
        text: box.querySelector('.smva-rq-resolve-text').value
      }, mode === 'email' ? t('rqConfirmEmail') : null, 'resolved');
    });
  });

  document.querySelectorAll('.smva-rq-closed').forEach(function (box) {
    var btn = box.querySelector('.smva-rq-delete');
    btn.addEventListener('click', function () {
      if (!window.confirm(t('rqConfirmDelete'))) return;
      btn.disabled = true;
      post('smva_requests_delete', { id: box.getAttribute('data-id') })
        .then(function (res) {
          if (res.success) { window.location.reload(); return; }
          show(box.querySelector('.smva-rq-msg'), false, errorText(res));
          btn.disabled = false;
        })
        .catch(function () { show(box.querySelector('.smva-rq-msg'), false, smvaAdmin.i18n.connectionError); btn.disabled = false; });
    });
  });

  // Live chat with the team: connect a Telegram group, set the wait.
  var hoCard = document.getElementById('smva-handoff-card');
  if (hoCard) {
    var hoBadge  = document.getElementById('smva-ho-badge');
    var hoMsg    = document.getElementById('smva-ho-msg');
    var hoWait   = document.getElementById('smva-ho-wait');
    var hoLinked = document.getElementById('smva-ho-linked');
    var hoOff    = document.getElementById('smva-ho-unlinked');
    var hoSteps  = document.getElementById('smva-ho-steps');
    var hoPoll   = null;

    var hoRender = function (s) {
      hoBadge.className = 'smva-badge ' + (s.linked ? 'smva-badge-success' : 'smva-badge-inactive');
      hoBadge.textContent = !s.available ? t('hoUnavailable') : (s.linked ? t('hoConnected') : t('hoNotConnected'));
      document.getElementById('smva-ho-title').textContent = s.chat_title || '';
      hoLinked.hidden = !s.linked;
      document.getElementById('smva-ho-not-admin').hidden = !(s.linked && s.sees_messages === false);
      hoOff.hidden = s.linked || !s.available;
      if (s.linked) hoSteps.hidden = true;
      if (!s.available) show(hoMsg, false, t('hoUnavailableText'));
    };

    var hoRefresh = function () {
      return post('smva_requests_handoff_status').then(function (res) {
        if (!res.success) { show(hoMsg, false, errorText(res)); return null; }
        hoRender(res.data);
        return res.data;
      });
    };

    hoRefresh().catch(function () { show(hoMsg, false, smvaAdmin.i18n.connectionError); });

    document.getElementById('smva-ho-connect').addEventListener('click', function () {
      var btn = this;
      btn.disabled = true;
      post('smva_requests_handoff_link', { wait: hoWait.value })
        .then(function (res) {
          btn.disabled = false;
          if (!res.success) { show(hoMsg, false, errorText(res)); return; }
          var add = document.getElementById('smva-ho-add');
          add.href = res.data.add_url || ('https://t.me/' + encodeURIComponent(res.data.bot_username) + '?startgroup=connect');
          add.textContent = t('hoAdd').replace('%s', res.data.bot_username);
          document.getElementById('smva-ho-command').textContent = res.data.command;
          hoSteps.hidden = false;
          show(hoMsg, true, '');
          // Watch for the group to send the code, until it expires.
          var until = Date.now() + (res.data.expires_in || 600) * 1000;
          clearInterval(hoPoll);
          hoPoll = setInterval(function () {
            if (Date.now() > until) { clearInterval(hoPoll); hoSteps.hidden = true; show(hoMsg, false, t('hoExpired')); return; }
            hoRefresh().then(function (s) {
              if (s && s.linked) { clearInterval(hoPoll); show(hoMsg, true, t('hoLinkedNow')); }
            }).catch(function () {});
          }, 4000);
        })
        .catch(function () { btn.disabled = false; show(hoMsg, false, smvaAdmin.i18n.connectionError); });
    });

    document.getElementById('smva-ho-copy').addEventListener('click', function () {
      var btn = this;
      var text = document.getElementById('smva-ho-command').textContent;
      (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject())
        .then(function () { btn.textContent = t('hoCopied'); })
        .catch(function () { window.getSelection().selectAllChildren(document.getElementById('smva-ho-command')); });
    });

    hoWait.addEventListener('change', function () {
      if (hoLinked.hidden) return; // sent along with the next connect instead
      post('smva_requests_handoff_wait', { wait: hoWait.value })
        .then(function (res) { show(hoMsg, res.success, res.success ? res.data.message : errorText(res)); })
        .catch(function () { show(hoMsg, false, smvaAdmin.i18n.connectionError); });
    });

    document.getElementById('smva-ho-unlink').addEventListener('click', function () {
      if (!window.confirm(t('hoConfirmUnlink'))) return;
      var btn = this;
      btn.disabled = true;
      post('smva_requests_handoff_unlink')
        .then(function (res) {
          btn.disabled = false;
          if (!res.success) { show(hoMsg, false, errorText(res)); return; }
          show(hoMsg, true, res.data.message);
          hoRefresh();
        })
        .catch(function () { btn.disabled = false; show(hoMsg, false, smvaAdmin.i18n.connectionError); });
    });
  }

  // The conversation behind a request. Built with textContent only: every
  // line here was typed by a visitor or said by the model.
  document.querySelectorAll('.smva-rq-transcript').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var out = btn.parentNode.querySelector('.smva-rq-transcript-body');
      out.textContent = t('rqLoading');
      var url = smvaAdmin.ajaxUrl + '?' + new URLSearchParams({
        action: 'smva_voice_transcript', nonce: smvaAdmin.nonce, session_id: btn.getAttribute('data-session')
      });
      fetch(url, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          var turns = (res && res.success && res.data && res.data.transcript) || [];
          out.textContent = '';
          if (!turns.length) { out.textContent = t('rqNoTranscript'); return; }
          turns.forEach(function (turn) {
            var line = document.createElement('div');
            line.style.cssText = 'font-size:13px;margin:4px 0';
            var who = document.createElement('strong');
            who.textContent = (turn.role === 'user' ? t('rqVisitor') : t('rqAssistant')) + ': ';
            line.appendChild(who);
            line.appendChild(document.createTextNode(String(turn.text || '')));
            out.appendChild(line);
          });
        })
        .catch(function () { out.textContent = t('rqTranscriptFailed'); });
    });
  });

  // Arriving from a notification link (#R-7K3Q9A, or #R-12 from before): open that request.
  if (/^#R-[A-Z0-9]+$/.test(window.location.hash)) {
    var target = document.getElementById(window.location.hash.slice(1));
    if (target) { target.open = true; target.scrollIntoView({ block: 'center' }); }
  }
})();

// ── Dashboard: Results ─────────────────────────────────────────────────────
// What the agent did for the business in the last 30 days. Loaded after the
// page so a slow backend never holds up the dashboard; built with textContent
// because every number arrives over the network.
(function () {
  var grid = document.getElementById('smva-results-grid');
  if (!grid || typeof smvaAdmin === 'undefined') return;

  function tile(label, value, sub) {
    var t = document.createElement('div');
    t.className = 'smva-results-tile';
    var v = document.createElement('div');
    v.className = 'smva-results-value';
    v.textContent = String(value);
    var l = document.createElement('div');
    l.className = 'smva-results-label';
    l.textContent = label;
    t.appendChild(v);
    t.appendChild(l);
    if (sub) {
      var s = document.createElement('div');
      s.className = 'smva-results-sub';
      s.textContent = sub;
      t.appendChild(s);
    }
    return t;
  }

  function channels(o) {
    o = o || {};
    return tr('resChat', 'Chat') + ' ' + (o.chat || 0) + ' · ' + tr('resVoice', 'Voice') + ' ' + (o.voice || 0) + ' · ' + tr('resPhone', 'Phone') + ' ' + (o.phone || 0);
  }

  fetch(smvaAdmin.ajaxUrl, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'smva_results', nonce: smvaAdmin.nonce }),
  }).then(function (r) { return r.json(); }).then(function (res) {
    grid.textContent = '';
    if (!res || !res.success) {
      grid.appendChild(tile(tr('resUnavailable', 'Results are unavailable right now.'), '—'));
      return;
    }
    var d = res.data || {};
    var b = d.backend;
    if (b) {
      grid.appendChild(tile(tr('resBooked', 'Appointments booked'), (b.booked || {}).total || 0, channels(b.booked)));
      grid.appendChild(tile(tr('resMoved', 'Kept by moving'), b.moved || 0, tr('resMovedSub', 'Would-be cancellations rebooked')));
      grid.appendChild(tile(tr('resCancelled', 'Cancelled'), b.cancelled || 0));
      grid.appendChild(tile(tr('resUpcoming', 'Upcoming'), b.upcoming || 0, tr('resUpcomingSub', 'Appointments still ahead')));
      grid.appendChild(tile(tr('resNoShows', 'No-shows'), b.no_shows || 0, b.no_show_rate == null ? '' : b.no_show_rate + '% ' + tr('resNoShowRate', 'of past appointments')));
      grid.appendChild(tile(tr('resConversations', 'Conversations'), (b.conversations || {}).total || 0, channels(b.conversations)));
    }
    grid.appendChild(tile(tr('resLeads', 'Leads captured'), d.leads || 0));
    grid.appendChild(tile(tr('resRequests', 'Requests to your team'), d.requests || 0));
    var x = b && b.extras;
    if (x) {
      if (x.texts_sent) grid.appendChild(tile(tr('resTexts', 'Text reminders sent'), x.texts_sent));
      if (x.calls_placed) grid.appendChild(tile(tr('resCalls', 'Confirmation calls'), x.calls_placed, (x.calls_confirmed || 0) + ' ' + tr('resConfirmed', 'confirmed')));
      if (x.addons_sold) grid.appendChild(tile(tr('resAddons', 'Bookings with an add-on'), x.addons_sold));
    }
    if (!b) {
      var note = document.createElement('div');
      note.className = 'smva-results-note';
      note.textContent = tr('resNoBackend', 'Booking and conversation numbers could not be loaded. Check your license under License.');
      grid.appendChild(note);
    }
  }).catch(function () {
    grid.textContent = '';
    grid.appendChild(tile(tr('resUnavailable', 'Results are unavailable right now.'), '—'));
  });
})();

// ── Appointments: list and no-shows ───────────────────────────────────────
// Upcoming appointments and the last 30 days, from the backend. A past one
// can be marked as a no-show (or put back). Built with textContent: names,
// emails and services are visitor- or owner-typed text.
(function () {
  var box = document.getElementById('smva-appt-list');
  if (!box || typeof smvaAdmin === 'undefined') return;
  var summary = document.getElementById('smva-appt-list-summary');

  function post(action, data) {
    return fetch(smvaAdmin.ajaxUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(Object.assign({ action: action, nonce: smvaAdmin.nonce }, data || {})),
    }).then(function (r) { return r.json(); });
  }

  function cell(text, cls) {
    var td = document.createElement('td');
    if (cls) td.className = cls;
    td.textContent = text == null ? '' : String(text);
    return td;
  }

  // In the appointment's own zone, so a Paris business reads Paris times
  // whatever the admin's browser is set to.
  function when(iso, tz) {
    try {
      return new Date(iso).toLocaleString([], { timeZone: tz || 'UTC', weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
    } catch (e) { return iso; }
  }

  function render(list) {
    box.textContent = '';
    if (!list.length) {
      var empty = document.createElement('div');
      empty.className = 'smva-appt-preview-empty';
      empty.textContent = tr('apptListEmpty', 'No appointments in the last 30 days or coming up.');
      box.appendChild(empty);
      if (summary) summary.textContent = '';
      return;
    }
    var now = Date.now();
    var table = document.createElement('table');
    table.className = 'smva-appt-table';
    var body = document.createElement('tbody');
    list.forEach(function (a) {
      var past = Date.parse(a.starts_at) < now;
      var tr_ = document.createElement('tr');
      tr_.appendChild(cell(when(a.starts_at, a.timezone), 'smva-appt-when'));
      tr_.appendChild(cell(a.customer_name || '—'));
      tr_.appendChild(cell([a.customer_email, a.customer_phone].filter(Boolean).join(' · '), 'smva-appt-contact'));
      tr_.appendChild(cell([a.service, a.staff ? tr('apptWith', 'with') + ' ' + a.staff : ''].filter(Boolean).join(' ')));
      var status = a.status === 'no_show' ? tr('apptNoShow', 'No-show') : (past ? tr('apptPast', 'Past') : tr('apptUpcoming', 'Upcoming'));
      var st = cell(status, 'smva-appt-status smva-appt-status-' + (a.status === 'no_show' ? 'noshow' : (past ? 'past' : 'upcoming')));
      tr_.appendChild(st);
      var act = document.createElement('td');
      if (past) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'smva-btn smva-btn-ghost smva-btn-sm';
        btn.textContent = a.status === 'no_show' ? tr('apptUndo', 'Undo') : tr('apptMarkNoShow', 'Mark no-show');
        btn.addEventListener('click', function () {
          btn.disabled = true;
          post('smva_booking_mark', { appointment_id: a.id, status: a.status === 'no_show' ? 'confirmed' : 'no_show' })
            .then(function (res) {
              if (res && res.success) { load(); return; }
              btn.disabled = false;
              window.alert((res && res.data && res.data.message) || tr('couldNotSave', 'Could not save.'));
            })
            .catch(function () { btn.disabled = false; });
        });
        act.appendChild(btn);
      }
      tr_.appendChild(act);
      body.appendChild(tr_);
    });
    table.appendChild(body);
    box.appendChild(table);
    if (summary) summary.textContent = list.length + ' ' + tr('apptCount', 'appointments');
  }

  function load() {
    post('smva_booking_appointments').then(function (res) {
      if (res && res.success) render((res.data && res.data.appointments) || []);
      else {
        box.textContent = '';
        var err = document.createElement('div');
        err.className = 'smva-appt-preview-empty';
        err.textContent = (res && res.data && res.data.message) || tr('apptListError', 'Could not load appointments.');
        box.appendChild(err);
      }
    }).catch(function () {});
  }

  var refresh = document.getElementById('smva-appt-list-refresh');
  if (refresh) refresh.addEventListener('click', load);
  load();
})();

// ── Appointments → Who can see the schedule ───────────────────────────────
(function () {
  var save = document.getElementById('smva-viewers-save');
  if (!save || typeof smvaAdmin === 'undefined') return;
  var box = document.getElementById('smva-viewers');
  var msg = document.getElementById('smva-viewers-msg');
  var filter = document.getElementById('smva-viewers-filter');
  if (filter) {
    filter.addEventListener('input', function () {
      var q = filter.value.trim().toLowerCase();
      box.querySelectorAll('.smva-viewer').forEach(function (row) {
        row.style.display = !q || (row.getAttribute('data-search') || '').indexOf(q) !== -1 ? '' : 'none';
      });
    });
  }
  save.addEventListener('click', function () {
    var ids = [];
    box.querySelectorAll('input[type=checkbox]:checked').forEach(function (cb) { ids.push(cb.value); });
    save.disabled = true;
    msg.className = 'smva-int-msg';
    msg.textContent = '';
    fetch(smvaAdmin.ajaxUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ action: 'smva_schedule_viewers_save', nonce: smvaAdmin.nonce, user_ids: ids.join(',') }),
    }).then(function (r) { return r.json(); }).then(function (res) {
      save.disabled = false;
      msg.className = 'smva-int-msg ' + (res && res.success ? 'ok' : 'err');
      msg.textContent = res && res.success ? tr('saved', 'Saved.') : ((res && res.data && res.data.message) || tr('couldNotSave', 'Could not save.'));
    }).catch(function () {
      save.disabled = false;
      msg.className = 'smva-int-msg err';
      msg.textContent = tr('networkErrorRetry', 'Network error. Please try again.');
    });
  });
})();
