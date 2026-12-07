/*
 * SCORM 1.2 adapter of a package made with the package builder of the LMS3 SCORM player (EXT:lms3scormplayer).
 * Finds the API of the LMS in a parent window or the opener. Opened without an LMS, every call does
 * nothing and the package works without tracking.
 */
(function (window) {
  'use strict';

  function findApi(win) {
    var tries = 0;
    while (win && tries < 10) {
      if (win.API) {
        return win.API;
      }
      if (!win.parent || win.parent === win) {
        break;
      }
      win = win.parent;
      tries++;
    }
    return null;
  }

  var api = null;
  try {
    api = findApi(window) || (window.opener ? findApi(window.opener) : null);
  } catch (e) {
    // a parent of another origin is not readable: no LMS
    api = null;
  }

  var active = false;
  var finished = false;
  var startedAt = Date.now();

  function pad(n, l) {
    n = String(n);
    while (n.length < l) {
      n = '0' + n;
    }
    return n;
  }

  window.LMS3Scorm = {
    connected: function () {
      return active;
    },
    start: function () {
      if (api && !active) {
        active = String(api.LMSInitialize('')) === 'true';
      }
      return active;
    },
    get: function (element) {
      return active ? String(api.LMSGetValue(element) || '') : '';
    },
    set: function (element, value) {
      if (active) {
        api.LMSSetValue(element, String(value));
      }
    },
    commit: function () {
      if (active) {
        api.LMSCommit('');
      }
    },
    finish: function (completed) {
      if (!active || finished) {
        return;
      }
      finished = true;
      // an LMS that ended the session before (a runtime that tells it): every call would be refused
      if (typeof api.isTerminated === 'function' && api.isTerminated()) {
        return;
      }
      var seconds = Math.round((Date.now() - startedAt) / 1000);
      // SCORM 1.2 CMITimespan: HHHH:MM:SS
      this.set('cmi.core.session_time', pad(Math.floor(seconds / 3600), 4) + ':' + pad(Math.floor(seconds / 60) % 60, 2) + ':' + pad(seconds % 60, 2));
      this.set('cmi.core.exit', completed ? '' : 'suspend');
      api.LMSCommit('');
      api.LMSFinish('');
    }
  };
})(window);
