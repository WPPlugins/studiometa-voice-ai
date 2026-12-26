/**
 * Reads a site's pages for training, a few at a time, for My Agent and the
 * guided setup.
 *
 * One request for the whole site stopped at the web host's time limit (often
 * 60 seconds) with nothing to show for it. Here every request is short, a
 * page that fails is tried again by itself, and one that still fails is
 * reported instead of silently missing.
 */
(function($) {
    'use strict';

    var BATCH = 5, AT_ONCE = 2, TRIES = 2, GIVE_UP_AFTER = 4;

    function post(action, data) {
        return $.post(window.smvaAdmin.ajaxUrl, $.extend({ action: action, nonce: window.smvaAdmin.nonce }, data));
    }
    function uuid() {
        var b = window.crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 15) | 64;
        b[8] = (b[8] & 63) | 128;
        return Array.prototype.map.call(b, function(x, i) {
            return ([4, 6, 8, 10].indexOf(i) >= 0 ? '-' : '') + (x + 256).toString(16).slice(1);
        }).join('');
    }
    function b64(s) { return btoa(unescape(encodeURIComponent(s || ''))); }

    /**
     * @param {string[]} urls
     * @param {{starter: string, onProgress: function(number, number)}} opts  onProgress(done, total); done === total once every page was tried
     * @returns {Promise} run_id, system_prompt, knowledge_base, suggested_questions, pages, failed (urls); or an Error with a message to show
     */
    function train(urls, opts) {
        var run = uuid(), failed = [], done = 0, stored = 0, tries = {}, lastError = '', stopped = false, lostInARow = 0;
        var queue = [];
        for (var i = 0; i < urls.length; i += BATCH) queue.push(urls.slice(i, i + BATCH));

        function finished(n) { done += n; opts.onProgress(done, urls.length); }
        function again(list) {
            list.forEach(function(u) {
                tries[u] = (tries[u] || 0) + 1;
                if (tries[u] < TRIES) queue.push([u]);
                else { failed.push(u); finished(1); }
            });
        }
        async function worker() {
            for (var batch = queue.shift(); batch && !stopped; batch = queue.shift()) {
                var res = null;
                try { res = await post('smva_train_pages', { run_id: run, urls: JSON.stringify(batch) }); } catch (e) { lastError = window.smvaAdmin.i18n.connectionError; }
                if (res && res.success) {
                    lostInARow = 0;
                    stored += res.data.stored;
                    finished(batch.length - res.data.failed.length - res.data.left.length);
                    // Not reached before the time limit: no fault of the page.
                    if (res.data.left.length) queue.push(res.data.left);
                    again(res.data.failed);
                } else {
                    if (res && res.data && res.data.message) lastError = res.data.message;
                    // Not worth asking for every page while the service is down.
                    if ((res && res.data && res.data.stop) || ++lostInARow >= GIVE_UP_AFTER) { stopped = true; throw new Error(lastError); }
                    // The request was lost, which says nothing about its pages yet.
                    if (batch.length > 1) batch.forEach(function(u) { queue.push([u]); });
                    else again(batch);
                }
            }
        }

        opts.onProgress(0, urls.length);
        return Promise.all(Array.from({ length: AT_ONCE }, worker)).then(function() {
            // One worker can run out of work just before the other puts a page back.
            return queue.length ? worker() : null;
        }).then(async function() {
            if (!stored) throw new Error(lastError || window.smvaAdmin.i18n.trainNothingRead);
            var res = null;
            try { res = await post('smva_train_build', { run_id: run, system_prompt_b64: b64(opts.starter) }); } catch (e) { /* below */ }
            if (!res || !res.success) throw new Error((res && res.data && res.data.message) || window.smvaAdmin.i18n.connectionError);
            return $.extend({ run_id: run, failed: failed }, res.data);
        });
    }

    /** Put a training the owner accepted into use. */
    train.activate = function(run) {
        return Promise.resolve(post('smva_train_activate', { run_id: run })).then(function(res) {
            if (!res.success) throw new Error((res.data && res.data.message) || window.smvaAdmin.i18n.connectionError);
        }, function() { throw new Error(window.smvaAdmin.i18n.connectionError); });
    };

    window.smvaTrain = train;
})(jQuery);
