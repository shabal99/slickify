(function () {
  'use strict';

  // Book draft: print button (inline handlers are blocked by the CSP).
  document.querySelectorAll('.print-btn').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });

  // Home-screen install: register the service worker, offer to install where the browser allows it.
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(function () {});
  }
  var card = document.querySelector('[data-install]');
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  var dismissed = false;
  try { dismissed = localStorage.getItem('slk-install-dismissed') === '1'; } catch (e) {}
  if (card && !standalone && !dismissed) {
    var isIOS = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var deferred = null;
    if (isIOS) {
      card.hidden = false;
      card.querySelector('.install-ios').hidden = false;
    }
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferred = e;
      if (!/android|mobile/i.test(navigator.userAgent)) {
        // Chrome and Edge on a computer install it as a desktop app, not to a home screen.
        card.querySelector('[data-install-title]').textContent = 'Install Slickify on this computer';
        card.querySelector('[data-install-text]').textContent = 'Open it like an app from your desktop or taskbar.';
        card.querySelector('[data-install-btn]').textContent = 'Install';
      }
      card.hidden = false;
      card.querySelector('.install-android').hidden = false;
    });
    card.querySelector('[data-install-btn]').addEventListener('click', function () {
      if (!deferred) return;
      deferred.prompt();
      deferred.userChoice.finally(function () { card.hidden = true; });
    });
    card.querySelector('[data-install-dismiss]').addEventListener('click', function () {
      card.hidden = true;
      try { localStorage.setItem('slk-install-dismissed', '1'); } catch (e) {}
    });
  }

  // Show a "working" message while the writing help runs, and stop double clicks.
  document.querySelectorAll('form[data-busy]').forEach(function (f) {
    f.addEventListener('submit', function () {
      var b = f.querySelector('button');
      if (b) { b.disabled = true; b.textContent = f.getAttribute('data-busy'); }
    });
  });

  // Ask before destructive actions.
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (!window.confirm(el.getAttribute('data-confirm'))) e.preventDefault();
    });
  });

  // Voice answers: record in the browser, upload, the server transcribes.
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';

  function pickMime() {
    if (!window.MediaRecorder) return null;
    var types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
    for (var i = 0; i < types.length; i++) {
      if (MediaRecorder.isTypeSupported(types[i])) return types[i];
    }
    return '';
  }

  document.querySelectorAll('.recorder').forEach(function (box) {
    var btn = box.querySelector('.record');
    var status = box.querySelector('.rec-status');
    var recorder = null, chunks = [], stream = null, started = 0, timer = null;
    var mime = pickMime();

    if (mime === null || !navigator.mediaDevices) {
      btn.disabled = true;
      status.textContent = 'Voice recording is not available in this browser. You can type your answer, or reply to the email.';
      return;
    }

    function tick() {
      var s = Math.floor((Date.now() - started) / 1000);
      status.textContent = 'Recording... ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0') + '. Press the button again when you are done.';
    }

    function upload(blob) {
      status.textContent = 'Saving your recording...';
      var fd = new FormData();
      fd.append('_csrf', csrf);
      if (box.dataset.question) fd.append('question_id', box.dataset.question);
      var scope = box.closest('section') || document;
      scope.querySelectorAll('[data-voice-field]').forEach(function (f) { if (f.value) fd.append(f.name, f.value); });
      fd.append('audio', blob, 'recording');
      fetch(box.dataset.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
        .then(function (res) {
          if (res.ok) {
            status.textContent = 'Saved. Thank you! You can record more, or pick another question.';
            box.closest('.question').classList.add('done');
          } else {
            status.textContent = res.body.error || 'Something went wrong. Please try again.';
          }
        })
        .catch(function () { status.textContent = 'The upload failed. Check your connection and try again.'; });
    }

    btn.addEventListener('click', function () {
      if (recorder && recorder.state === 'recording') {
        recorder.stop();
        return;
      }
      navigator.mediaDevices.getUserMedia({ audio: true }).then(function (s) {
        stream = s;
        chunks = [];
        recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
        recorder.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
        recorder.onstop = function () {
          clearInterval(timer);
          stream.getTracks().forEach(function (t) { t.stop(); });
          btn.classList.remove('recording');
          btn.innerHTML = '&#9679; Record my answer';
          upload(new Blob(chunks, { type: recorder.mimeType || 'audio/webm' }));
        };
        recorder.start(1000);
        started = Date.now();
        timer = setInterval(tick, 500);
        tick();
        btn.classList.add('recording');
        btn.innerHTML = '&#9632; Stop and save';
      }).catch(function () {
        status.textContent = 'We could not use the microphone. Check that this page is allowed to use it.';
      });
    });
  });
})();

// Protect a detail: highlighting words in the story fills in the box.
(function () {
  'use strict';
  var src = document.querySelector('[data-protect-source]');
  var input = document.getElementById('protect-words');
  if (!src || !input) return;
  function grab() {
    var sel = window.getSelection();
    if (!sel || sel.isCollapsed) return;
    if (!src.contains(sel.anchorNode) || !src.contains(sel.focusNode)) return;
    var text = sel.toString().trim();
    if (text) input.value = text;
  }
  src.addEventListener('mouseup', grab);
  src.addEventListener('touchend', function () { setTimeout(grab, 50); });
  document.addEventListener('selectionchange', function () { if (document.activeElement !== input) grab(); });
})();
