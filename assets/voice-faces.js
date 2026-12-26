/**
 * A face for every voice, so an owner can tell them apart at a glance.
 *
 * The portraits in assets/voices are AI-generated and show nobody real. A
 * voice without one, such as a voice the backend added after this release,
 * gets a face drawn here from its id: always the same one, on every site.
 */
(function() {
    'use strict';

    var SKIN = ['#fde0c8', '#f6cbaa', '#eab58f', '#d99a6c', '#bd7c4f', '#9a5f3a', '#7a4728', '#5c351f'];
    var HAIR = ['#1f1a17', '#3b2618', '#5a3a22', '#8a5a2b', '#b8803f', '#d9b26f', '#a2432a', '#6b6f76'];
    var SHIRT = ['#2563eb', '#0f766e', '#7c3aed', '#be185d', '#c2410c', '#334155', '#15803d', '#b91c1c'];
    var BACK = ['#dbeafe', '#ccfbf1', '#ede9fe', '#fce7f3', '#ffedd5', '#fef9c3', '#dcfce7', '#e0f2fe', '#f1f5f9'];

    // Each style is [drawn behind the head, drawn over it].
    var CAP = 'M26 44C24 22 37 14 48 14s24 8 22 30c-3-9-6-14-9-16-7 6-20 8-30 6-2 2-4 5-5 10z';
    var SHE = [
        ['M22 82C18 38 26 13 48 13s30 25 26 69z', CAP],                                           // long
        ['M23 66C20 30 29 13 48 13s28 17 25 53c-6 3-12 2-12 2V38H35v30s-6 1-12-2z', CAP],          // bob
        ['M39 13a9 9 0 1 1 18 0 9 9 0 1 1-18 0z', CAP],                                           // bun
        ['M64 22c14 2 17 20 12 40-3 8-9 8-9 8 6-17 3-30-6-38z', CAP],                             // ponytail
        ['M20 62a10 10 0 0 1 2-18 12 12 0 0 1 4-18 13 13 0 0 1 15-12 12 12 0 0 1 16 1 13 13 0 0 1 14 13 11 11 0 0 1 3 17 10 10 0 0 1 1 18c-6 6-14 4-14 4H35s-9 1-15-5z',
         'M27 40c-3-15 8-25 21-25s24 10 21 25c-4-5-6-9-8-12-5 5-9 1-13 4-4-4-9 1-13-1-2 2-5 5-8 9z'], // curls
        ['M24 76c-8-6 0-13-3-22S20 30 28 22s12-9 20-9 15 1 21 10 3 20 6 29-1 16-6 23c-3-12-6-22-7-32H33c-1 12-4 22-9 33z', CAP], // waves
        ['', 'M27 46C22 24 36 13 50 14c15 1 23 13 19 32-2-8-4-13-7-15-12 9-24 5-33 11z']          // pixie
    ];
    var HE = [
        ['', 'M28 40c-3-16 7-25 20-25s23 9 20 25c-2-6-4-9-7-11-9 3-18 3-26 0-3 2-5 5-7 11z'],     // short
        ['', 'M27 42c-4-19 8-28 22-28 13 0 23 9 20 28-2-8-5-12-8-13-10 2-19-1-23-6-2 8-6 13-11 19z'], // side part
        ['', 'M29 36c1-13 9-19 19-19s18 6 19 19c-5-6-11-8-19-8s-14 2-19 8z'],                     // buzz
        ['', 'M27 40a8 8 0 0 1 2-13 9 9 0 0 1 9-10 10 10 0 0 1 14-2 9 9 0 0 1 12 6 8 8 0 0 1 6 11 7 7 0 0 1-1 9c-4-12-11-14-21-13s-17 1-21 12z'], // curls
        ['', 'M28 40c-4-12 0-20 8-23 2-7 14-10 22-6 9 2 15 14 10 29-2-7-4-11-7-12-8 2-18 2-25-1-4 3-6 7-8 13z'], // quiff
        ['', ''],                                                                                 // bald
        ['M25 62c-6-30 4-49 23-49s29 19 23 49c-4 4-10 4-10 4V38H35v28s-6 0-10-4z', CAP]           // to the collar
    ];

    // FNV-1a, so neighbouring ids do not get neighbouring faces.
    function hash(text) {
        var h = 2166136261;
        for (var i = 0; i < text.length; i++) {
            h ^= text.charCodeAt(i);
            h = Math.imul(h, 16777619);
        }
        return h >>> 0;
    }

    function svg(id, gender) {
        var seed = hash(String(id));
        var n = 0;
        var pick = function(list) { return list[hash(seed + ':' + (n++)) % list.length]; };
        var chance = function(oneIn) { return pick([0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]) < 12 / oneIn; };
        var man = gender === 'm';
        var back = pick(BACK), tone = hash(seed + ':skin') % SKIN.length, skin = SKIN[tone], hair = pick(HAIR), shirt = pick(SHIRT);
        // On the darker tones, features drawn in the usual colours disappear.
        var deep = tone >= 5;
        var ink = deep ? '#120c0a' : '#2b2320';
        var brow = deep ? '#160f0c' : hair;
        var lips = deep ? (man ? '#d69a8a' : '#e8736f') : (man ? '#7c3f34' : '#b4453f');
        // Very dark hair on the deepest skin reads as no hair at all.
        if (deep && hair === HAIR[1]) hair = HAIR[0];
        if (deep && hair === HAIR[2]) hair = HAIR[7];
        var style = pick(man ? HE : SHE);
        var path = function(d, fill) { return d ? '<path d="' + d + '" fill="' + fill + '"/>' : ''; };
        var line = function(d, color, width) { return '<path d="' + d + '" fill="none" stroke="' + color + '" stroke-width="' + width + '" stroke-linecap="round"/>'; };
        var dot = function(x, y, r, fill) { return '<circle cx="' + x + '" cy="' + y + '" r="' + r + '" fill="' + fill + '"/>'; };

        var out = '<rect width="96" height="96" fill="' + back + '"/>' + path(style[0], hair) +
            path('M14 96c2-19 16-27 34-27s32 8 34 27z', shirt) +
            path('M41 58h14v13c-3 6-11 6-14 0z', skin) +
            dot(29, 43, 4.5, skin) + dot(67, 43, 4.5, skin) +
            '<ellipse cx="48" cy="41" rx="19.5" ry="23" fill="' + skin + '"/>';

        if (man && chance(3)) {
            out += path('M29 45c0 14 8 22 19 22s19-8 19-22c-3 8-6 9-9 8-3-3-7-2-10-2s-7-1-10 2c-3 1-6 0-9-8z', hair);
        }
        out += line('M36 36q4-2.500 8 0', brow, 2) + line('M52 36q4-2.500 8 0', brow, 2) +
            // A white behind each eye, so it shows on every skin tone.
            (deep ? dot(40, 42, 3.4, '#fdfaf7') + dot(56, 42, 3.4, '#fdfaf7') : '') +
            dot(40, 42, 2.4, ink) + dot(56, 42, 2.4, ink) +
            line('M48 44q-2 6 1 7', 'rgba(0,0,0,.18)', 1.6) +
            line(pick(['M41 55q7 6 14 0', 'M42 56q6 4 12 0', 'M41 55q7 7 14 0']), lips, 2.4);
        if (!man) {
            out += line('M36 41l-2.500-1.500', ink, 1.4) + line('M60 41l2.500-1.500', ink, 1.4) +
                dot(35, 50, 3, 'rgba(225,90,90,.22)') + dot(61, 50, 3, 'rgba(225,90,90,.22)');
            if (chance(3)) out += dot(28.500, 49, 2.2, '#f59e0b') + dot(67.500, 49, 2.2, '#f59e0b');
        }
        out += path(style[1], hair);
        if (chance(4)) {
            out += '<g fill="none" stroke="#334155" stroke-width="1.6"><rect x="33" y="37" width="13" height="10" rx="4"/><rect x="50" y="37" width="13" height="10" rx="4"/><path d="M46 41h4"/></g>';
        }
        return '<svg class="smva-face" viewBox="0 0 96 96" aria-hidden="true" focusable="false">' + out + '</svg>';
    }

    function html(id, gender) {
        var photos = (window.smvaAdmin && window.smvaAdmin.voicePhotos) || {};
        if ((photos.ids || []).indexOf(String(id)) === -1) return svg(id, gender);
        return '<img class="smva-face" width="160" height="160" loading="lazy" alt="" src="' + photos.base + encodeURIComponent(id) + '.webp?ver=' + encodeURIComponent(photos.ver) + '">';
    }

    window.smvaFaces = { html: html };
})();
