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

// Talk with the companion: live voice over WebRTC (OpenAI realtime), or typed.
(function () {
  'use strict';
  var root = document.querySelector('[data-talk]');
  if (!root) return;
  var base = root.dataset.base;
  var name = root.dataset.name || 'Ellie';
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  var csrf = csrfMeta ? csrfMeta.content : '';

  function post(path, fields) {
    var fd = new FormData();
    fd.append('_csrf', csrf);
    Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
    return fetch(base + path, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
      .then(function (r) { return r.json().catch(function () { return { error: 'Something went wrong.' }; }); });
  }
  function line(box, who, text) {
    var p = document.createElement('p');
    var b = document.createElement('strong');
    b.textContent = who + ': ';
    p.appendChild(b);
    p.appendChild(document.createTextNode(text));
    box.appendChild(p);
    box.hidden = false;
    box.scrollTop = box.scrollHeight;
  }

  // ---------- Voice ----------
  var startBtn = root.querySelector('[data-talk-start]');
  var endBtn = root.querySelector('[data-talk-end]');
  var status = root.querySelector('[data-talk-status]');
  var captions = root.querySelector('[data-talk-captions]');
  var audio = root.querySelector('[data-talk-audio]');
  var pc = null, dc = null, mic = null, cid = null, startedAt = 0, timer = null, flushTimer = null, pending = [], maxSeconds = 0, warned = false, ending = false;

  function flush() {
    if (!cid || !pending.length) return Promise.resolve();
    var batch = pending.splice(0, pending.length);
    return post('/' + cid + '/turns', { turns: JSON.stringify(batch) });
  }
  function stopVoice(message) {
    if (ending) return;
    ending = true;
    clearInterval(timer); clearInterval(flushTimer);
    var secs = Math.round((Date.now() - startedAt) / 1000);
    var id = cid;
    flush().then(function () { return id ? post('/' + id + '/end', { seconds: secs }) : null; });
    try { if (dc) dc.close(); if (pc) pc.close(); } catch (e) {}
    if (mic) mic.getTracks().forEach(function (t) { t.stop(); });
    pc = dc = mic = null; cid = null;
    endBtn.hidden = true; startBtn.hidden = false; startBtn.disabled = false;
    startBtn.textContent = 'Talk again';
    status.textContent = message || ('Thank you! ' + name + ' is saving your stories. They will be in My stories in a few minutes.');
  }
  function onEvent(ev) {
    var t = ev.type || '';
    if (t === 'conversation.item.input_audio_transcription.completed' && ev.transcript) {
      pending.push({ role: 'storyteller', text: ev.transcript });
      line(captions, 'You', ev.transcript);
    } else if ((t === 'response.output_audio_transcript.done' || t === 'response.audio_transcript.done') && ev.transcript) {
      pending.push({ role: 'companion', text: ev.transcript });
      line(captions, name, ev.transcript);
    } else if (t === 'error') {
      status.textContent = 'Sorry, the connection had a problem. You can end and start again.';
    }
  }
  function tick() {
    var secs = Math.round((Date.now() - startedAt) / 1000);
    var left = maxSeconds - secs;
    var mins = Math.floor(secs / 60), s = secs % 60;
    status.textContent = 'Talking with ' + name + ' · ' + mins + ':' + (s < 10 ? '0' : '') + s;
    if (!warned && left <= 60 && dc && dc.readyState === 'open') {
      warned = true;
      dc.send(JSON.stringify({ type: 'conversation.item.create', item: { type: 'message', role: 'system',
        content: [{ type: 'input_text', text: 'There is about one minute left. Wrap up warmly now and say goodbye.' }] } }));
      dc.send(JSON.stringify({ type: 'response.create' }));
    }
    if (left <= 0) stopVoice("That's our time for now. Thank you! Your stories will be in My stories in a few minutes.");
  }

  if (startBtn) startBtn.addEventListener('click', function () {
    if (!window.RTCPeerConnection || !navigator.mediaDevices) {
      status.textContent = "Voice isn't available in this browser. You can type instead, below.";
      return;
    }
    startBtn.disabled = true; ending = false; warned = false;
    status.textContent = 'Getting ready…';
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
      mic = stream;
      return post('/start', { mode: 'voice' });
    }).then(function (s) {
      if (!s || s.error) throw new Error(s && s.error ? s.error : 'Could not start.');
      cid = s.conversation_id; maxSeconds = s.max_seconds;
      pc = new RTCPeerConnection();
      pc.ontrack = function (e) { audio.srcObject = e.streams[0]; };
      pc.addTrack(mic.getTracks()[0], mic);
      dc = pc.createDataChannel('oai-events');
      dc.addEventListener('open', function () { dc.send(JSON.stringify({ type: 'response.create' })); });
      dc.addEventListener('message', function (e) { try { onEvent(JSON.parse(e.data)); } catch (x) {} });
      pc.addEventListener('connectionstatechange', function () {
        if (pc && (pc.connectionState === 'failed' || pc.connectionState === 'disconnected')) {
          stopVoice('The connection dropped. Your stories so far will still be saved. You can start again.');
        }
      });
      return pc.createOffer().then(function (offer) {
        return pc.setLocalDescription(offer).then(function () {
          return fetch('https://api.openai.com/v1/realtime/calls', {
            method: 'POST', body: offer.sdp,
            headers: { Authorization: 'Bearer ' + s.client_secret, 'Content-Type': 'application/sdp' }
          });
        });
      });
    }).then(function (r) {
      if (!r.ok) throw new Error('Could not connect.');
      return r.text();
    }).then(function (sdp) {
      return pc.setRemoteDescription({ type: 'answer', sdp: sdp });
    }).then(function () {
      startedAt = Date.now();
      startBtn.hidden = true; endBtn.hidden = false;
      captions.textContent = '';
      timer = setInterval(tick, 1000);
      flushTimer = setInterval(flush, 10000);
      tick();
    }).catch(function (err) {
      var msg = err && err.name === 'NotAllowedError'
        ? 'The microphone was blocked. Allow it in your browser settings, or type instead below.'
        : (err && err.message ? err.message : 'Something went wrong.') + ' You can try again, or type instead below.';
      if (cid) { stopVoice(msg); } else { status.textContent = msg; startBtn.disabled = false; }
      if (mic) mic.getTracks().forEach(function (t) { t.stop(); });
    });
  });
  if (endBtn) endBtn.addEventListener('click', function () { stopVoice(); });
  window.addEventListener('pagehide', function () {
    if (!cid) return;
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('turns', JSON.stringify(pending));
    navigator.sendBeacon(base + '/' + cid + '/turns', fd);
    var fe = new FormData();
    fe.append('_csrf', csrf);
    fe.append('seconds', String(Math.round((Date.now() - startedAt) / 1000)));
    navigator.sendBeacon(base + '/' + cid + '/end', fe);
  });

  // ---------- Typing ----------
  var form = root.querySelector('[data-text-form]');
  if (!form) return;
  var log = root.querySelector('[data-text-log]');
  var tStart = root.querySelector('[data-text-start]');
  var tEnd = root.querySelector('[data-text-end]');
  var tSend = root.querySelector('[data-text-send]');
  var tcid = null;
  tSend.disabled = true;
  tStart.addEventListener('click', function () {
    tStart.disabled = true;
    post('/start', { mode: 'text' }).then(function (s) {
      if (!s || s.error) { line(log, name, s && s.error ? s.error : 'Sorry, something went wrong.'); tStart.disabled = false; return; }
      tcid = s.conversation_id;
      log.textContent = '';
      line(log, name, s.greeting);
      tStart.hidden = true; tEnd.hidden = false; tSend.disabled = false;
      form.message.focus();
    });
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = form.message.value.trim();
    if (!text || !tcid) return;
    line(log, 'You', text);
    form.message.value = '';
    tSend.disabled = true;
    post('/' + tcid + '/say', { message: text }).then(function (r) {
      line(log, name, r.reply || r.error || 'Sorry, something went wrong.');
      tSend.disabled = false;
      if (r.done) endText();
    });
  });
  function endText() {
    if (!tcid) return;
    post('/' + tcid + '/end', {});
    tcid = null;
    tEnd.hidden = true; tStart.hidden = false; tStart.disabled = false; tSend.disabled = true;
    tStart.textContent = 'Start another conversation';
    line(log, name, 'Thank you! Your stories will be in My stories in a few minutes.');
  }
  tEnd.addEventListener('click', endText);
})();
