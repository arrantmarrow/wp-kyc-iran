(function () {
  'use strict';
  var root = function (el) { return el.closest ? el.closest('.wpkyc') : null; };

  function post(path, body) {
    return fetch(WPKYC.rest + path, {
      method: 'POST',
      headers: { 'X-WP-Nonce': WPKYC.nonce },
      credentials: 'same-origin',
      body: body
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); });
  }

  // submit a step
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.classList || !form.classList.contains('wpkyc-form')) return;
    e.preventDefault();
    var step = form.closest('.wpkyc-step').getAttribute('data-step');
    var msg = form.querySelector('.wpkyc-msg');
    var btn = form.querySelector('.wpkyc-btn');
    btn.disabled = true;
    msg.className = 'wpkyc-msg';
    msg.textContent = '…';
    post('step/' + step, new FormData(form))
      .then(function (res) {
        if (res.ok) {
          msg.className = 'wpkyc-msg is-ok';
          msg.textContent = (res.j && res.j.message) || '';
          setTimeout(function () { location.reload(); }, 500);
        } else {
          msg.textContent = (res.j && res.j.message) || 'Error';
          btn.disabled = false;
        }
      })
      .catch(function () {
        msg.textContent = WPKYC.fail || 'Network error';
        btn.disabled = false;
      });
  });

  document.addEventListener('click', function (e) {
    var t = e.target;

    // level stepper: show that level's panel
    var lvBtn = t.closest && t.closest('.wpkyc-lv button[data-level]');
    if (lvBtn && !lvBtn.disabled) {
      var wrap = root(lvBtn);
      var id = lvBtn.getAttribute('data-level');
      wrap.querySelectorAll('.wpkyc-panel').forEach(function (p) {
        p.hidden = p.getAttribute('data-level') !== id;
      });
      wrap.querySelectorAll('.wpkyc-lv').forEach(function (li) {
        li.classList.toggle('is-active', li.contains(lvBtn));
      });
      return;
    }

    // open / close a step (one open at a time inside a level)
    var head = t.closest && t.closest('.wpkyc-step-head');
    if (head) {
      var card = head.parentNode;
      if (card.classList.contains('is-approved') || card.classList.contains('is-locked') || card.classList.contains('is-needs_review')) return;
      var open = card.classList.contains('is-open');
      card.parentNode.querySelectorAll('.wpkyc-step.is-open').forEach(function (c) { c.classList.remove('is-open'); });
      if (!open) card.classList.add('is-open');
      return;
    }

    // send the SMS code
    var send = t.closest && t.closest('[data-otp-send]');
    if (send) {
      var form = send.closest('form');
      var msg2 = form.querySelector('.wpkyc-msg');
      var fd = new FormData();
      var m = form.querySelector('input[name=mobile]');
      if (m) fd.append('mobile', m.value);
      send.disabled = true;
      msg2.className = 'wpkyc-msg';
      msg2.textContent = '…';
      post('otp/send', fd).then(function (res) {
        if (!res.ok) {
          msg2.textContent = (res.j && res.j.message) || 'Error';
          send.disabled = false;
          return;
        }
        msg2.className = 'wpkyc-msg is-ok';
        msg2.textContent = res.j.message || WPKYC.sent;
        var left = res.j.cooldown || 60, label = send.textContent;
        var timer = setInterval(function () {
          left--;
          send.textContent = left + 's';
          if (left <= 0) { clearInterval(timer); send.textContent = label; send.disabled = false; }
        }, 1000);
        send.textContent = left + 's';
        var otp = form.querySelector('input[name=otp]');
        if (otp) otp.focus();
      }).catch(function () { msg2.textContent = 'Network error'; send.disabled = false; });
    }
  });

  // file chosen: show its name and a thumbnail for images
  document.addEventListener('change', function (e) {
    var input = e.target;
    var drop = input.closest && input.closest('.wpkyc-drop');
    if (!drop || input.type !== 'file') return;
    var text = drop.querySelector('.wpkyc-drop-text');
    var prev = drop.querySelector('.wpkyc-drop-prev');
    var f = input.files && input.files[0];
    var max = drop.getAttribute('data-kind') === 'video' ? 25 * 1048576 : 8 * 1048576;
    if (f && f.size > max) { // too big: say so now instead of failing after a long upload
      input.value = '';
      drop.classList.remove('has-file');
      text.textContent = WPKYC.big || 'File too large';
      if (prev) prev.hidden = true;
      return;
    }
    drop.classList.toggle('has-file', !!f);
    if (!f) return;
    text.textContent = f.name;
    if (prev) {
      if (f.type.indexOf('image/') === 0) {
        prev.src = URL.createObjectURL(f);
        prev.hidden = false;
      } else {
        prev.hidden = true;
      }
    }
  });
})();
