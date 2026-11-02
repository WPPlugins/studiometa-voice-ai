/**
 * The week view of availability: seven day columns on a time axis, with open
 * times, booked appointments and closed hours, today marked, and — with staff
 * — a selector for one person's week.
 *
 * Shared by the Appointments tab's Availability Preview, the [smva_schedule]
 * shortcode and the WordPress dashboard widget. Built with DOM nodes, never
 * innerHTML: labels on booked blocks are visitor-typed.
 *
 * window.SMVASchedule.render(el, data, appts, cfg, summaryEl)
 *   data  — what /plugin/booking/slots returned (timezone, days, staff)
 *   appts — what /plugin/booking/appointments returned
 *   cfg   — the booking config: hours, slot_minutes, closed_dates
 * window.SMVASchedule.mount(rootEl) — fetches both and renders, for the
 *   shortcode and the dashboard widget, using window.smvaSchedule.
 */
(function () {
  'use strict';

  var DAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
  var PX_PER_MIN = 0.8; // 48px an hour

  function t(key, fallback) {
    var d = (window.smvaSchedule && window.smvaSchedule.i18n) || (window.smvaAdmin && window.smvaAdmin.i18n);
    return (d && d[key]) ? d[key] : fallback;
  }

  function hm(hhmm) {
    var m = /^(\d{1,2}):(\d{2})/.exec(hhmm || '');
    return m ? parseInt(m[1], 10) * 60 + parseInt(m[2], 10) : null;
  }

  function weekdayKey(dateStr) {
    return DAY_KEYS[(new Date(dateStr + 'T12:00:00Z').getUTCDay() + 6) % 7];
  }

  function addDays(dateStr, n) {
    var d = new Date(dateStr + 'T12:00:00Z');
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
  }

  // The date and minute-of-day an instant reads as in the business's zone.
  function localParts(iso, tz) {
    try {
      var parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: tz || 'UTC', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
      }).formatToParts(new Date(iso));
      var get = function (k) { return (parts.filter(function (p) { return p.type === k; })[0] || {}).value; };
      return { date: get('year') + '-' + get('month') + '-' + get('day'), mins: parseInt(get('hour'), 10) * 60 + parseInt(get('minute'), 10) };
    } catch (e) { return null; }
  }

  // The site's own local date and time, never the viewer's browser zone.
  function formatTime(hhmm) {
    var m = /^(\d{2}):(\d{2})$/.exec(hhmm || '');
    if (!m) return hhmm;
    var h = parseInt(m[1], 10);
    return (h % 12 || 12) + ':' + m[2] + ' ' + (h >= 12 ? 'PM' : 'AM');
  }

  function formatDate(dateStr) {
    try {
      return new Date(dateStr + 'T12:00:00Z').toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC' });
    } catch (e) { return dateStr; }
  }

  function hourLabel(mins) {
    var h = Math.floor(mins / 60);
    return (h % 12 || 12) + (h >= 12 ? ' PM' : ' AM');
  }

  function node(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }

  function sameName(a, b) { return String(a || '').trim().toLowerCase() === String(b || '').trim().toLowerCase(); }

  function initials(name) {
    return String(name || '').trim().split(/\s+/).map(function (w) { return w.charAt(0); }).join('').slice(0, 2).toUpperCase();
  }

  // Side by side only where they overlap: each run of overlapping bookings
  // is split into as many lanes as it needs, and a booking on its own keeps
  // the full width.
  function laneUp(blocks) {
    blocks.sort(function (a, b) { return a.start - b.start; });
    var cluster = [], clusterEnd = -1, ends = [];
    var close = function () {
      var n = Math.max(1, ends.length);
      cluster.forEach(function (b) { b.lanes = n; });
      cluster = []; ends = [];
    };
    blocks.forEach(function (b) {
      if (cluster.length && b.start >= clusterEnd) close();
      var lane = 0;
      while (lane < ends.length && ends[lane] > b.start) lane++;
      ends[lane] = b.end;
      b.lane = lane;
      cluster.push(b);
      clusterEnd = cluster.length === 1 ? b.end : Math.max(clusterEnd, b.end);
    });
    close();
  }

  function render(el, data, appts, cfg, summary) {
    if (!el) return;
    // Which staff member is shown; '' is everyone. Kept on the element so a
    // Refresh does not throw the owner back to "All staff".
    el.__smvaLast = { data: data, appts: appts, cfg: cfg, summary: summary };
    el.textContent = '';

    cfg = cfg || {};
    var hours = cfg.hours || {};
    var len = cfg.slot_minutes || (data && data.slot_minutes) || 30;
    var tz = (data && data.timezone) || 'UTC';
    var staff = ((data && data.staff) || []).map(function (s) { return { name: s.name, days: s.days || [] }; });
    var chosen = el.__smvaStaff || '';
    if (chosen && !staff.some(function (s) { return sameName(s.name, chosen); })) chosen = el.__smvaStaff = '';
    var person = chosen ? staff.filter(function (s) { return sameName(s.name, chosen); })[0] : null;
    var works = function (member, d) { return !member.days.length || member.days.indexOf(weekdayKey(d)) !== -1; };

    var now = localParts(new Date().toISOString(), tz);
    var first = (data && data.days && data.days[0] && data.days[0].date) || (now && now.date);
    if (!first) return;
    if (now && now.date < first) first = now.date;

    var dates = [];
    for (var i = 0; i < 7; i++) dates.push(addDays(first, i));

    var slotsByDate = {};
    ((data && data.days) || []).forEach(function (d) {
      slotsByDate[d.date] = (d.slots || []).filter(function (s) {
        return !person || (s.staff || []).some(function (n) { return sameName(n, person.name); });
      });
    });

    // Upcoming confirmed appointments in the same seven days, in the business's zone.
    // One person's view keeps their own bookings and any with nobody assigned.
    var bookedByDate = {};
    (appts || []).forEach(function (a) {
      if (a.status !== 'confirmed') return;
      if (person && a.staff && !sameName(a.staff, person.name)) return;
      var s = localParts(a.starts_at, tz), e = localParts(a.ends_at, tz);
      if (!s || dates.indexOf(s.date) === -1) return;
      var end = e && e.date === s.date ? e.mins : s.mins + len;
      (bookedByDate[s.date] = bookedByDate[s.date] || []).push({ start: s.mins, end: end, label: a.service || a.customer_name || '', who: a.customer_name || '', staff: a.staff || '' });
    });

    // The vertical range: from the earliest opening to the latest closing in the week.
    var lo = 24 * 60, hi = 0;
    dates.forEach(function (d) {
      (hours[weekdayKey(d)] || []).forEach(function (w) { lo = Math.min(lo, hm(w.start)); hi = Math.max(hi, hm(w.end)); });
      (bookedByDate[d] || []).forEach(function (b) { lo = Math.min(lo, b.start); hi = Math.max(hi, b.end); });
    });
    if (lo >= hi) { lo = 9 * 60; hi = 17 * 60; }
    lo = Math.floor(lo / 60) * 60;
    hi = Math.ceil(hi / 60) * 60;
    var height = (hi - lo) * PX_PER_MIN;
    var y = function (mins) { return (Math.max(lo, Math.min(hi, mins)) - lo) * PX_PER_MIN; };

    var total = 0;
    dates.forEach(function (d) { total += (slotsByDate[d] || []).length; });
    if (summary) summary.textContent = total + ' ' + (total === 1 ? t('previewSlotOne', 'open slot') : t('previewSlotMany', 'open slots')) + ' · ' + tz;

    // Staff selector: everyone, or one person's own week.
    if (staff.length) {
      var bar = node('div', 'smva-week-staffbar');
      [{ name: '', label: t('previewAllStaff', 'All staff') }].concat(staff.map(function (m) { return { name: m.name, label: m.name }; })).forEach(function (opt) {
        var b = node('button', 'smva-week-staffbtn' + (sameName(opt.name, chosen) ? ' is-active' : ''), opt.label);
        b.type = 'button';
        b.addEventListener('click', function () {
          el.__smvaStaff = opt.name;
          var last = el.__smvaLast;
          render(el, last.data, last.appts, last.cfg, last.summary);
        });
        bar.appendChild(b);
      });
      el.appendChild(bar);
    }

    var week = node('div', 'smva-week');
    var head = node('div', 'smva-week-head');
    head.appendChild(node('div', 'smva-week-corner'));
    var body = node('div', 'smva-week-body');
    var axis = node('div', 'smva-week-axis');
    axis.style.height = height + 'px';
    for (var m = lo; m <= hi; m += 60) {
      var lab = node('div', 'smva-week-hour', hourLabel(m));
      lab.style.top = y(m) + 'px';
      axis.appendChild(lab);
    }
    body.appendChild(axis);

    dates.forEach(function (d) {
      var open = slotsByDate[d] || [];
      var booked = bookedByDate[d] || [];
      var windows = hours[weekdayKey(d)] || [];
      var working = staff.filter(function (mb) { return works(mb, d); });
      var closedDay = !windows.length || (cfg.closed_dates || []).indexOf(d) !== -1 || (person && !works(person, d));

      var h = node('div', 'smva-week-day' + (now && d === now.date ? ' is-today' : ''));
      h.appendChild(node('div', 'smva-week-dname', formatDate(d)));
      h.appendChild(node('div', 'smva-week-dcount',
        closedDay ? (person && windows.length ? t('previewDayOff', 'Day off') : t('previewClosed', 'Closed'))
          : open.length ? open.length + ' ' + t('previewOpen', 'open')
          : t('previewFull', 'Fully booked')));
      head.appendChild(h);

      var col = node('div', 'smva-week-col' + (closedDay ? ' is-closed' : ''));
      col.style.height = height + 'px';
      col.style.backgroundSize = '100% ' + (60 * PX_PER_MIN) + 'px';

      // Shade everything outside the working windows.
      if (!closedDay) {
        var edges = [lo];
        windows.forEach(function (w) { edges.push(hm(w.start), hm(w.end)); });
        edges.push(hi);
        for (var k = 0; k + 1 < edges.length; k += 2) {
          if (edges[k + 1] > edges[k]) {
            var off = node('div', 'smva-week-off');
            off.style.top = y(edges[k]) + 'px';
            off.style.height = (y(edges[k + 1]) - y(edges[k])) + 'px';
            col.appendChild(off);
          }
        }
      }

      if (!closedDay) open.forEach(function (s) {
        var tm = hm(s.localTime);
        if (tm == null) return;
        var free = (s.staff || []).length;
        var partial = !person && working.length > 1 && free < working.length;
        var b = node('div', 'smva-week-slot' + (partial ? ' is-partial' : ''));
        b.style.top = (y(tm) + 1) + 'px';
        b.style.height = Math.max(6, len * PX_PER_MIN - 2) + 'px';
        var who = !person && free ? ' · ' + (s.staff || []).join(', ') : '';
        b.title = formatDate(d) + ' · ' + formatTime(s.localTime) + ' · ' + t('previewOpenSlot', 'Open') + who;
        if (len * PX_PER_MIN >= 18) {
          b.appendChild(node('span', '', formatTime(s.localTime) + (!person && working.length > 1 ? '  ' + free + '/' + working.length : '')));
        }
        col.appendChild(b);
      });

      laneUp(booked);
      booked.forEach(function (bk) {
        var lanes = bk.lanes || 1;
        var b = node('div', 'smva-week-booked');
        b.style.top = (y(bk.start) + 1) + 'px';
        b.style.height = Math.max(8, (y(bk.end) - y(bk.start)) - 2) + 'px';
        if (lanes > 1) {
          b.style.left = 'calc(4px + ' + (bk.lane * 100 / lanes) + '% - ' + (bk.lane * 8 / lanes) + 'px)';
          b.style.right = 'auto';
          b.style.width = 'calc(' + (100 / lanes) + '% - ' + (8 / lanes + 2) + 'px)';
        }
        b.title = [bk.who, bk.label !== bk.who ? bk.label : '', bk.staff ? t('apptWith', 'with') + ' ' + bk.staff : ''].filter(Boolean).join(' · ');
        b.appendChild(node('span', '', (bk.staff && !person ? initials(bk.staff) + ' · ' : '') + (bk.label || t('previewBooked', 'Booked'))));
        col.appendChild(b);
      });

      if (now && d === now.date && now.mins > lo && now.mins < hi) {
        var line = node('div', 'smva-week-now');
        line.style.top = y(now.mins) + 'px';
        col.appendChild(line);
      }
      body.appendChild(col);
    });

    week.appendChild(head);
    week.appendChild(body);

    var legend = node('div', 'smva-week-legend');
    var keys = [['smva-week-key-open', t('previewOpenSlot', 'Open')]];
    if (staff.length > 1 && !person) keys.push(['smva-week-key-partial', t('previewSomeFree', 'Some staff free')]);
    keys.push(['smva-week-key-booked', t('previewBooked', 'Booked')], ['smva-week-key-off', t('previewClosed', 'Closed')]);
    keys.forEach(function (k) {
      var item = node('span', 'smva-week-key');
      item.appendChild(node('i', k[0]));
      item.appendChild(document.createTextNode(k[1]));
      legend.appendChild(item);
    });

    var scroller = node('div', 'smva-week-scroll');
    scroller.appendChild(week);
    el.appendChild(scroller);
    el.appendChild(legend);
  }

  function post(action, extra) {
    var cfg = window.smvaSchedule || {};
    return fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(Object.assign({ action: action, nonce: cfg.nonce }, extra || {})),
    }).then(function (r) { return r.json(); });
  }

  // For the shortcode and the dashboard widget: the saved config, not an edit in progress.
  function mount(root) {
    var body = root.querySelector('.smva-schedule-body');
    var summary = root.querySelector('.smva-schedule-summary');
    var refresh = root.querySelector('.smva-schedule-refresh');
    var load = function (live) {
      if (!body.childNodes.length) body.appendChild(node('div', 'smva-schedule-msg', t('loading', 'Loading...')));
      var appts = post('smva_booking_appointments').then(function (r) {
        return r && r.success ? (r.data && r.data.appointments) || [] : [];
      }).catch(function () { return []; });
      Promise.all([post('smva_booking_slots', live ? { refresh: '1' } : {}), appts]).then(function (out) {
        var res = out[0];
        if (res && res.success) {
          render(body, res.data, out[1], (window.smvaSchedule && window.smvaSchedule.config) || {}, summary);
        } else {
          body.textContent = '';
          body.appendChild(node('div', 'smva-schedule-msg', (res && res.data && res.data.message) || t('previewError', 'Could not load availability.')));
        }
      }).catch(function () {
        body.textContent = '';
        body.appendChild(node('div', 'smva-schedule-msg', t('previewError', 'Could not load availability.')));
      });
    };
    if (refresh) refresh.addEventListener('click', function () { load(true); });
    load(false);
  }

  window.SMVASchedule = { render: render, mount: mount };

  function boot() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-smva-schedule]'), mount);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
