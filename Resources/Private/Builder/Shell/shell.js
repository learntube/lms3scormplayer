/*
 * LMS3 learning module (the shell of EXT:lms3scormplayer, Builder\ModuleShell): pages of which one shows at a
 * time on a stage that scrolls, and the learner's progress for the LMS: the current page as bookmark
 * (cmi.core.lesson_location, 1 = first page) and the pages seen in cmi.suspend_data, e.g.
 * "lms3module|v=3|n=12|s=fff|c=1|p=12":
 *   v  version of the content (other pages or another order are a new version: the pages seen start again)
 *   n  number of pages
 *   s  pages seen, a bit per page in hex digits (4 pages per digit, page 1 = highest bit)
 *   c  1 once the module was completed; it stays completed in later versions
 *   p  the page the learner was on last (1 = first). An LMS need not hand back the bookmark as it was set
 *      last, so the place to go on is kept here as well and wins over the bookmark.
 *   r  the score of the module (0 to 100), once a script of the add-on reported one (LMS3Shell.result())
 *   g  p = passed (it stays passed), f = failed; missing: neither
 *   any other key ([a-z]{1,8}): data of the add-on (LMS3Shell.setData()), '%', '|', '=' and control
 *      characters written as %XX. Dropped with the pages seen in another version; r and g are kept.
 * The module is completed when all pages were seen (completion "all") or when the last page was reached
 * ("last"), or once it was passed. cmi.core.lesson_status is passed, failed (when not passed before),
 * completed or incomplete. Service\Progress\Decoder\ModuleDecoder of the player reads the same format.
 *
 * For scripts of the add-on (loaded after this one): window.LMS3Shell.current() (index of the page,
 * 0 = first), .total(), .go(index), .on('pagechange', function (event) {...}) with event.index,
 * event.previous, event.total; .on('ready', fn) (at once when the shell is ready already), .data(key),
 * .setData(key, value), .interaction({...}), .result({score, passed}), .save(). See the developer
 * documentation of EXT:lms3scormplayer, "The shell of a learning module".
 *
 * A page may have audio: the player in the middle of the bar below plays the audio of the page the learner is
 * on, never by itself; a change of the page pauses it, and the player is hidden on a page without audio.
 */
(function (window, document) {
  'use strict';

  var config = window.LMS3_SHELL || {};
  var root = document.documentElement;
  var $ = function (selector) { return document.querySelector(selector); };
  var all = function (selector) { return Array.prototype.slice.call(document.querySelectorAll(selector)); };
  var pages = all('.shell-stage > .shell-page');
  var total = pages.length;
  var version = Number(config.version) || 1;
  var completionRule = config.completion === 'last' ? 'last' : 'all';
  var labels = config.labels || {};
  var titles = config.pages || [];
  var noScorm = function () { return ''; };
  var scorm = window.LMS3Scorm || { start: noScorm, get: noScorm, set: noScorm, commit: noScorm, finish: noScorm };

  var seen = [];
  var completed = false;
  var current = -1;
  var place = 0;
  var listeners = { pagechange: [], ready: [] };
  var ready = false;

  // SCORM 1.2 keeps at most 4096 characters of cmi.suspend_data
  var MAX_STATE = 4096;
  var SHELL_KEYS = ['v', 'n', 's', 'c', 'p', 'r', 'g'];
  var score = null;      // 0..100 or null: no score reported
  var grade = '';        // 'p' passed, 'f' failed, '' neither
  var data = Object.create(null);
  var dataKeys = [];     // the keys of the add-on in the order they were set first
  var interactions = 0;  // answers sent in this session

  function warn(message) {
    if (window.console) {
      window.console.warn('LMS3Shell: ' + message);
    }
  }

  // --- state -----------------------------------------------------------------------------------------

  function decode(text) {
    var parts = Object.create(null);
    if (text.indexOf('lms3module|') !== 0) {
      return null;
    }
    text.split('|').slice(1).forEach(function (part) {
      var at = part.indexOf('=');
      if (at > 0) {
        parts[part.substring(0, at)] = part.substring(at + 1);
      }
    });
    return parts;
  }

  // a value of the add-on in the state: no '|' or '=' (the separators), no line breaks (SCORM 1.2 refuses
  // them in suspend data)
  function escapeValue(value) {
    return value.replace(/[%|=\u0000-\u001f\u007f\u2028\u2029]/g, encodeURIComponent);
  }

  function unescapeValue(value) {
    try {
      return decodeURIComponent(value);
    } catch (e) {
      return '';
    }
  }

  function isDataKey(key) {
    return typeof key === 'string' && /^[a-z]{1,8}$/.test(key) && SHELL_KEYS.indexOf(key) < 0;
  }

  var droppedWarning = '';
  // the state as text; data of the add-on that does not fit into the 4096 characters is left out
  function encode() {
    var hex = '';
    for (var i = 0; i < total; i += 4) {
      var nibble = 0;
      for (var b = 0; b < 4; b++) {
        nibble = (nibble << 1) | (seen[i + b] ? 1 : 0);
      }
      hex += nibble.toString(16);
    }
    var text = 'lms3module|v=' + version + '|n=' + total + '|s=' + hex + '|c=' + (completed ? 1 : 0) + '|p=' + (current + 1)
      + (score !== null ? '|r=' + score : '') + (grade !== '' ? '|g=' + grade : '');
    var dropped = [];
    dataKeys.forEach(function (key) {
      var part = '|' + key + '=' + escapeValue(data[key]);
      if (text.length + part.length <= MAX_STATE) {
        text += part;
      } else {
        dropped.push(key);
      }
    });
    var notice = dropped.join(',');
    if (notice !== droppedWarning) {
      droppedWarning = notice;
      if (notice !== '') {
        warn('the data "' + dropped.join('", "') + '" does not fit into the ' + MAX_STATE + ' characters of the suspend data and is not saved');
      }
    }
    return { text: text, dropped: dropped };
  }

  function restore() {
    for (var i = 0; i < total; i++) {
      seen[i] = false;
    }
    var state = decode(scorm.get('cmi.suspend_data'));
    if (!state) {
      return;
    }
    completed = state.c === '1';
    if (/^[0-9]+$/.test(state.p || '')) {
      place = Number(state.p);
    }
    // score and passed/failed stay in every version, like the completion
    if (/^[0-9]{1,3}$/.test(state.r || '') && Number(state.r) <= 100) {
      score = Number(state.r);
    }
    if (state.g === 'p' || state.g === 'f') {
      grade = state.g;
    }
    if (grade === 'p') {
      completed = true;
    }
    // pages seen and data of the add-on only count for the same version: the pages may have changed
    if (Number(state.v) === version && Number(state.n) === total && /^[0-9a-f]*$/.test(state.s || '')) {
      for (var d = 0; d < state.s.length; d++) {
        var nibble = parseInt(state.s.charAt(d), 16);
        for (var b = 0; b < 4; b++) {
          if (d * 4 + b < total) {
            seen[d * 4 + b] = ((nibble >> (3 - b)) & 1) === 1;
          }
        }
      }
      Object.keys(state).forEach(function (key) {
        var value = isDataKey(key) ? unescapeValue(state[key]) : '';
        if (value !== '') {
          data[key] = value;
          dataKeys.push(key);
        }
      });
    }
  }

  function lessonStatus() {
    if (grade === 'p') {
      return 'passed';
    }
    if (grade === 'f') {
      return 'failed';
    }
    return completed ? 'completed' : 'incomplete';
  }

  function pad(n, length) {
    n = String(n);
    while (n.length < length) {
      n = '0' + n;
    }
    return n;
  }

  var writtenState = '';
  var reportedStatus = '';
  var reportedScore = null;
  // the state, the status and the score to the LMS, what changed only; commit: and save it
  function store(commit) {
    var text = encode().text;
    if (text !== writtenState) {
      scorm.set('cmi.suspend_data', text);
      writtenState = text;
    }
    if (score !== null && score !== reportedScore) {
      scorm.set('cmi.core.score.raw', score);
      scorm.set('cmi.core.score.min', 0);
      scorm.set('cmi.core.score.max', 100);
      reportedScore = score;
    }
    var status = lessonStatus();
    if (status !== reportedStatus) {
      scorm.set('cmi.core.lesson_status', status);
      reportedStatus = status;
    }
    if (commit) {
      scorm.commit();
    }
    root.setAttribute('data-shell-seen', String(seen.filter(Boolean).length));
    root.setAttribute('data-shell-completed', completed ? '1' : '0');
    root.setAttribute('data-shell-status', status);
    if (score !== null) {
      root.setAttribute('data-shell-score', String(score));
    }
  }

  function report(index) {
    seen[index] = true;
    if (!completed) {
      completed = completionRule === 'last'
        ? index === total - 1
        : seen.every(function (s) { return s; });
    }
    scorm.set('cmi.core.lesson_location', index + 1);
    store(true);
  }

  // --- results of the add-on -------------------------------------------------------------------------

  var TYPES = ['true-false', 'choice', 'fill-in', 'matching', 'performance', 'sequencing', 'likert', 'numeric'];

  // SCORM 1.2 CMITimespan: HHHH:MM:SS.SS
  function timespan(seconds) {
    var hundredths = Math.min(Math.round(seconds * 100), 9999 * 360000 + 359999);
    var whole = Math.floor(hundredths / 100);
    return pad(Math.floor(whole / 3600), 4) + ':' + pad(Math.floor(whole / 60) % 60, 2) + ':' + pad(whole % 60, 2)
      + '.' + pad(hundredths % 100, 2);
  }

  // a response or a correct response: CMIFeedback, at most 255 characters on one line
  function feedback(value, name) {
    var text = String(value).replace(/[\u0000-\u001f\u007f\u2028\u2029]/g, ' ');
    if (text.length > 255) {
      warn(name + ' is cut to 255 characters');
      text = text.substring(0, 255);
    }
    return text;
  }

  // one answer as cmi.interactions.<n>.*, n = the number of answers sent in this session (the LMS appends
  // an interaction at the index it counts, whatever index is written); returns n, -1 when nothing was sent
  function interaction(answer) {
    answer = answer || {};
    var id = typeof answer.id === 'string' || typeof answer.id === 'number' ? String(answer.id) : '';
    var type = String(answer.type || '');
    if (!/^[!-~]{1,255}$/.test(id) || TYPES.indexOf(type) < 0) {
      warn('an interaction needs an id (CMIIdentifier: no spaces, at most 255 characters) and a type of SCORM 1.2 (' + TYPES.join(', ') + ')');
      return -1;
    }
    var result = answer.result;
    if (result === true || result === 'incorrect' || result === false) {
      result = result === true ? 'correct' : 'wrong';
    }
    if (typeof result === 'number' && isFinite(result)) {
      result = String(Math.round(Math.max(0, result) * 100) / 100);
    }
    if (result !== undefined && result !== null && !/^(correct|wrong|unanticipated|neutral|[0-9]{1,3}(\.[0-9]+)?)$/.test(String(result))) {
      warn('the result "' + result + '" of ' + id + ' is none of SCORM 1.2 (correct, wrong, unanticipated, neutral, a number) and is left out');
      result = null;
    }
    // the LMS counts the interactions it has; without one (or without an answer) the shell counts
    var counted = scorm.connected && scorm.connected() ? scorm.get('cmi.interactions._count') : '';
    var n = /^[0-9]+$/.test(counted) ? Number(counted) : interactions;
    var prefix = 'cmi.interactions.' + n + '.';
    var now = new Date();
    // id first: it opens the interaction, then what describes it, then the answer
    scorm.set(prefix + 'id', id);
    scorm.set(prefix + 'type', type);
    scorm.set(prefix + 'time', pad(now.getHours(), 2) + ':' + pad(now.getMinutes(), 2) + ':' + pad(now.getSeconds(), 2));
    var weighting = Number(answer.weighting);
    if (answer.weighting !== undefined && answer.weighting !== null && answer.weighting !== '' && isFinite(weighting)) {
      scorm.set(prefix + 'weighting', String(Math.round(Math.max(-100, Math.min(100, weighting)) * 100) / 100));
    }
    if (answer.response !== undefined && answer.response !== null) {
      scorm.set(prefix + 'student_response', feedback(answer.response, 'the response of ' + id));
    }
    if (answer.correct !== undefined && answer.correct !== null && answer.correct !== '') {
      scorm.set(prefix + 'correct_responses.0.pattern', feedback(answer.correct, 'the correct response of ' + id));
    }
    if (result !== undefined && result !== null) {
      scorm.set(prefix + 'result', String(result));
    }
    var latency = Number(answer.latencySeconds);
    if (answer.latencySeconds !== undefined && answer.latencySeconds !== null && answer.latencySeconds !== '' && isFinite(latency) && latency >= 0) {
      scorm.set(prefix + 'latency', timespan(latency));
    }
    interactions = n + 1;
    store(true);
    return n;
  }

  // the score (0..100, rounded) and passed/failed of the module: passed stays, failed only when the learner
  // did not pass before, null: neither (the completion rule decides)
  function setResult(outcome) {
    outcome = outcome || {};
    if (typeof outcome.score === 'number' && isFinite(outcome.score)) {
      score = Math.round(Math.max(0, Math.min(100, outcome.score)));
    }
    if (grade !== 'p') {
      grade = outcome.passed === true ? 'p' : (outcome.passed === false ? 'f' : '');
    }
    if (grade === 'p') {
      completed = true;
    }
    store(true);
  }

  function setData(key, value) {
    if (!isDataKey(key)) {
      warn('a key of data is 1 to 8 letters a-z and none of the shell (' + SHELL_KEYS.join(' ') + '): "' + key + '"');
      return false;
    }
    value = value === undefined || value === null ? '' : String(value);
    if (value === '') {
      delete data[key];
      dataKeys = dataKeys.filter(function (k) { return k !== key; });
      return true;
    }
    if (!(key in data)) {
      dataKeys.push(key);
    }
    data[key] = value;
    return encode().dropped.indexOf(key) < 0;
  }

  function emitTo(listener, event) {
    try {
      listener(event);
    } catch (e) {
      // a script of a page must not stop the module
      if (window.console) {
        window.console.error(e);
      }
    }
  }

  function emit(type, event) {
    listeners[type].slice().forEach(function (listener) {
      emitTo(listener, event);
    });
  }

  // --- pages, bars and menu --------------------------------------------------------------------------

  var stage = $('.shell-stage');
  var menu = $('.shell-menu');
  var backdrop = $('.shell-backdrop');
  var openButton = $('.shell-menu-open');
  var items = all('.shell-menu__item');
  var menuOpen = false;

  function format(label, page) {
    return String(label).replace('%1$d', page).replace('%2$d', total).replace('%d', page);
  }

  function titleOf(index) {
    return titles[index] && titles[index].title ? titles[index].title : format(labels.page || 'Page %d', index + 1);
  }

  // the current page in the bars and in the menu, and the pages seen
  function update(index) {
    var heading = $('.shell-heading__page');
    if (heading) {
      heading.textContent = titleOf(index);
    }
    all('.shell-position').forEach(function (position) {
      var short = position.querySelector('.shell-position__short');
      var long = position.querySelector('.shell-sr');
      if (short) {
        short.textContent = (index + 1) + ' / ' + total;
      }
      if (long) {
        long.textContent = format(labels.position || 'Page %1$d of %2$d', index + 1);
      }
    });
    var bar = $('.shell-progress span');
    if (bar) {
      bar.style.width = ((index + 1) / total * 100) + '%';
    }
    all('.shell-previous').forEach(function (previous) {
      previous.disabled = index <= 0;
    });
    all('.shell-next').forEach(function (next) {
      next.disabled = index >= total - 1;
    });
    items.forEach(function (button, i) {
      button.classList.toggle('is-visited', !!seen[i]);
      if (i === index) {
        button.setAttribute('aria-current', 'true');
      } else {
        button.removeAttribute('aria-current');
      }
      var state = button.querySelector('.shell-sr');
      if (state) {
        state.textContent = i === index ? ' (' + (labels.current || 'current page') + ')' : (seen[i] ? ' (' + (labels.visited || 'visited') + ')' : '');
      }
    });
    document.title = config.title ? config.title + ' \u00b7 ' + titleOf(index) : titleOf(index);
  }

  // A screen reader goes on at the start of the new page: its first heading, or the page itself
  function focusPage(page) {
    var target = page.querySelector('h1, h2, h3, h4, h5, h6') || page;
    if (!target.hasAttribute('tabindex')) {
      target.setAttribute('tabindex', '-1');
    }
    try {
      target.focus({ preventScroll: true });
    } catch (e) {
      target.focus();
    }
  }

  function show(index, moveFocus) {
    index = Math.max(0, Math.min(total - 1, Math.floor(Number(index) || 0)));
    if (index === current || total === 0) {
      return;
    }
    var previous = current;
    pages.forEach(function (page, i) {
      page.hidden = i !== index;
      page.classList.toggle('is-current', i === index);
    });
    current = index;
    if (stage) {
      stage.scrollTop = 0;
    }
    root.setAttribute('data-shell-page', String(index + 1));
    report(index);
    update(index);
    showAudio(index);
    if (moveFocus) {
      focusPage(pages[index]);
    }
    if (previous >= 0) {
      emit('pagechange', { type: 'pagechange', index: index, previous: previous, total: total });
    }
  }

  function go(index) {
    show(index, true);
  }

  // while the menu is open, the rest of the module is out of reach of mouse and keyboard
  function setInert(inert) {
    ['.shell-bar--top', '.shell-stage', '.shell-bar--bottom'].forEach(function (selector) {
      var element = $(selector);
      if (element) {
        element.inert = inert;
      }
    });
  }

  function openMenu() {
    if (!menu || menuOpen) {
      return;
    }
    menuOpen = true;
    menu.hidden = false;
    backdrop.hidden = false;
    openButton.setAttribute('aria-expanded', 'true');
    setInert(true);
    var item = items[current] || items[0];
    if (item) {
      item.focus({ preventScroll: true });
      item.scrollIntoView({ block: 'center' });
    }
    root.setAttribute('data-shell-menu', '1');
  }

  function closeMenu(returnFocus) {
    if (!menu || !menuOpen) {
      return;
    }
    menuOpen = false;
    menu.hidden = true;
    backdrop.hidden = true;
    openButton.setAttribute('aria-expanded', 'false');
    setInert(false);
    if (returnFocus) {
      openButton.focus();
    }
    root.setAttribute('data-shell-menu', '0');
  }

  // Tab stays in the open menu
  function trapFocus(event) {
    var focusable = all('.shell-menu button:not([disabled])');
    if (focusable.length === 0) {
      return;
    }
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    if (event.shiftKey && (document.activeElement === first || !menu.contains(document.activeElement))) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && (document.activeElement === last || !menu.contains(document.activeElement))) {
      event.preventDefault();
      first.focus();
    }
  }

  // keys of the module are not taken from what the learner types into
  function inField(element) {
    if (!element || element.nodeType !== 1) {
      return false;
    }
    if (element.isContentEditable) {
      return true;
    }
    var tag = element.tagName;
    return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || tag === 'VIDEO' || tag === 'AUDIO'
      || element.closest('[contenteditable=""], [contenteditable="true"], [role="slider"], [role="textbox"], [role="spinbutton"]') !== null;
  }

  // --- audio of the page -----------------------------------------------------------------------------

  // The player in the bar below, there only when a page has audio: one <audio> per page with audio (preload
  // none: nothing is loaded before the learner plays it), play/pause, a slider and the time of the audio of
  // the current page.
  var player = $('.shell-audio');
  var audios = all('.shell-audio__media');
  var toggle = $('.shell-audio__toggle');
  var seek = $('.shell-audio__seek');
  var clock = $('.shell-audio__time');
  var sound = null;  // the <audio> of the current page, null: it has none

  function clockText(seconds) {
    var whole = Math.max(0, Math.floor(seconds || 0));
    var minutes = Math.floor(whole / 60);
    return (minutes >= 60 ? Math.floor(minutes / 60) + ':' + pad(minutes % 60, 2) : String(minutes)) + ':' + pad(whole % 60, 2);
  }

  function durationOf(audio) {
    return isFinite(audio.duration) && audio.duration > 0 ? audio.duration : 0;
  }

  // the controls show the state of the audio of the current page
  function paintAudio() {
    if (!sound) {
      return;
    }
    var playing = !sound.paused && !sound.ended;
    var label = playing ? (labels.pause || 'Pause') : (labels.play || 'Play');
    var duration = durationOf(sound);
    var time = duration ? Math.min(sound.currentTime || 0, duration) : 0;
    var text = duration ? clockText(time) + ' / ' + clockText(duration) : clockText(time);
    player.classList.toggle('is-playing', playing);
    toggle.setAttribute('aria-label', label);
    toggle.title = label;
    toggle.disabled = sound.getAttribute('data-failed') === '1';
    seek.max = String(duration);
    seek.value = String(time);
    seek.disabled = !duration;
    seek.setAttribute('aria-valuetext', text);
    seek.style.setProperty('--shell-audio-done', (duration ? time / duration * 100 : 0) + '%');
    clock.textContent = text;
    root.setAttribute('data-shell-audio', playing ? 'playing' : 'paused');
  }

  // the audio of the page the learner is on, or none; what played before is paused
  function showAudio(index) {
    if (!player) {
      return;
    }
    sound = null;
    audios.forEach(function (audio) {
      if (Number(audio.getAttribute('data-page')) === index + 1) {
        sound = audio;
      } else if (!audio.paused) {
        audio.pause();
      }
    });
    player.hidden = sound === null;
    if (sound) {
      player.setAttribute('aria-label', sound.getAttribute('data-label') || labels.audio || 'Audio');
      paintAudio();
    } else {
      root.setAttribute('data-shell-audio', 'none');
    }
  }

  function seekBy(seconds) {
    var duration = durationOf(sound);
    if (duration) {
      sound.currentTime = Math.max(0, Math.min(duration, sound.currentTime + seconds));
      paintAudio();
    }
  }

  if (player) {
    audios.forEach(function (audio) {
      ['play', 'pause', 'ended', 'timeupdate', 'loadedmetadata', 'durationchange', 'seeked', 'emptied'].forEach(function (type) {
        audio.addEventListener(type, function () {
          if (audio === sound) {
            paintAudio();
          }
        });
      });
      // a file that cannot be played (missing, a type the browser does not know): nothing to press
      var source = audio.querySelector('source');
      if (source) {
        source.addEventListener('error', function () {
          audio.setAttribute('data-failed', '1');
          if (audio === sound) {
            paintAudio();
          }
        });
      }
    });
    toggle.addEventListener('click', function () {
      if (!sound) {
        return;
      }
      if (sound.paused || sound.ended) {
        var started = sound.play();
        if (started && started.catch) {
          // paused before it started (a change of the page), or not playable: the controls say so
          started.catch(function () { paintAudio(); });
        }
      } else {
        sound.pause();
      }
      paintAudio();
    });
    seek.addEventListener('input', function () {
      if (sound && durationOf(sound)) {
        sound.currentTime = Number(seek.value);
        paintAudio();
      }
    });
    // arrows: 5 seconds, page up/down: 30 seconds; Home and End as the slider has them
    seek.addEventListener('keydown', function (event) {
      var steps = { ArrowLeft: -5, ArrowDown: -5, ArrowRight: 5, ArrowUp: 5, PageDown: -30, PageUp: 30 };
      if (sound && Object.prototype.hasOwnProperty.call(steps, event.key)) {
        event.preventDefault();
        seekBy(steps[event.key]);
      }
    });
  }

  // --- the frame in the LMS --------------------------------------------------------------------------

  // A bar of the page that stays at the top of its window (a sticky header) covers that much of the window:
  // what is left below it is the room the frame has.
  function coveredTop(view) {
    var covered = 0;
    try {
      var element = view.document.elementFromPoint(Math.floor(view.innerWidth / 2), 2);
      while (element && element.nodeType === 1) {
        var position = view.getComputedStyle(element).position;
        if (position === 'fixed' || position === 'sticky') {
          var box = element.getBoundingClientRect();
          // a bar, not a layer over the whole page
          if (box.top <= 2 && box.height <= view.innerHeight / 3 && box.width >= view.innerWidth / 2) {
            covered = Math.max(covered, box.bottom);
          }
        }
        element = element.parentElement;
      }
    } catch (e) {
      covered = 0;
    }
    return covered;
  }

  // The pages scroll inside the module, so the frame in the LMS takes the room the window leaves below a
  // sticky header, less a little space, and both bars are in view at once; at least 320 px. Only possible in
  // a frame of the same site.
  function fitFrame() {
    var frame = null;
    var view = null;
    try {
      frame = window.frameElement;
      view = window.parent;
      if (!frame || frame.tagName !== 'IFRAME' || !view.innerHeight) {
        return;
      }
    } catch (e) {
      return;
    }
    if (document.fullscreenElement) {
      return;
    }
    var height = Math.max(320, Math.floor(view.innerHeight - coveredTop(view) - 16));
    if (frame.clientWidth > 0 && Math.abs(frame.offsetHeight - height) > 1) {
      frame.style.height = height + 'px';
    }
  }

  // --- start -----------------------------------------------------------------------------------------

  window.LMS3Shell = {
    current: function () {
      return current;
    },
    total: function () {
      return total;
    },
    go: function (index) {
      go(index);
    },
    // 'pagechange': after every change of the page; 'ready': once the state is restored (at once when the
    // shell is ready already, as it is for a script of the add-on that comes after lib/shell.js)
    on: function (type, listener) {
      if (!listeners[type] || typeof listener !== 'function') {
        return;
      }
      if (type === 'ready' && ready) {
        emitTo(listener, readyEvent());
        return;
      }
      listeners[type].push(listener);
    },
    // a string the add-on keeps in the state, '' when there is none
    data: function (key) {
      return isDataKey(key) && key in data ? data[key] : '';
    },
    // keeps the value (a string, '' removes it) for the next commit; false when the key is not allowed or
    // the value does not fit into the suspend data
    setData: function (key, value) {
      return setData(key, value);
    },
    interaction: function (answer) {
      return interaction(answer);
    },
    result: function (outcome) {
      setResult(outcome);
    },
    // the state and a commit now
    save: function () {
      store(true);
    },
    score: function () {
      return score;
    },
    status: function () {
      return lessonStatus();
    }
  };

  function readyEvent() {
    return { type: 'ready', index: current, total: total };
  }

  function markReady() {
    ready = true;
    root.setAttribute('data-shell-ready', '1');
    var waiting = listeners.ready;
    listeners.ready = [];
    waiting.forEach(function (listener) {
      emitTo(listener, readyEvent());
    });
  }

  if (total === 0) {
    markReady();
    return;
  }

  scorm.start();
  restore();
  // where the learner was last: from the state when it says so, else the bookmark of the LMS
  var bookmark = place >= 1 && place <= total ? place : Number(scorm.get('cmi.core.lesson_location'));
  show(bookmark >= 1 && bookmark <= total ? bookmark - 1 : 0, false);

  fitFrame();
  window.addEventListener('resize', fitFrame);
  document.addEventListener('fullscreenchange', fitFrame);
  try {
    if (window.parent !== window) {
      window.parent.addEventListener('resize', fitFrame);
    }
  } catch (e) {
    // a frame of another site: its size is not ours to change
  }

  function on(selector, handler) {
    all(selector).forEach(function (element) {
      element.addEventListener('click', handler);
    });
  }
  on('.shell-previous', function () { go(current - 1); });
  on('.shell-next', function () { go(current + 1); });
  on('.shell-menu-open', openMenu);
  on('.shell-menu-close', function () { closeMenu(true); });
  on('.shell-backdrop', function () { closeMenu(false); });
  items.forEach(function (button) {
    button.addEventListener('click', function () {
      closeMenu(false);
      go(Number(button.getAttribute('data-index')));
    });
  });

  document.addEventListener('keydown', function (event) {
    if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) {
      return;
    }
    if (menuOpen) {
      if (event.key === 'Escape' || event.key === 'm' || event.key === 'M') {
        event.preventDefault();
        closeMenu(true);
      } else if (event.key === 'Tab') {
        trapFocus(event);
      }
      return;
    }
    if (inField(event.target)) {
      return;
    }
    if (event.key === 'm' || event.key === 'M') {
      event.preventDefault();
      openMenu();
    } else if (event.key === 'ArrowRight' && !event.shiftKey && current < total - 1) {
      event.preventDefault();
      go(current + 1);
    } else if (event.key === 'ArrowLeft' && !event.shiftKey && current > 0) {
      event.preventDefault();
      go(current - 1);
    }
  });

  var fullscreen = $('.shell-fullscreen');
  if (fullscreen) {
    if (!document.fullscreenEnabled) {
      fullscreen.hidden = true;
    }
    fullscreen.addEventListener('click', function () {
      if (document.fullscreenElement) {
        document.exitFullscreen();
      } else {
        root.requestFullscreen().catch(function () {});
      }
    });
  }

  function leave() {
    // data set since the last commit; finish() commits
    store(false);
    scorm.finish(completed);
  }
  window.addEventListener('pagehide', leave);
  window.addEventListener('beforeunload', leave);

  markReady();
})(window, document);
