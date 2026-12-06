(function () {
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.classList || !form.classList.contains('wpkyc-form')) return;
    e.preventDefault();
    var step = form.closest('.wpkyc-step').getAttribute('data-step');
    var msg = form.querySelector('.wpkyc-msg');
    var btn = form.querySelector('button');
    btn.disabled = true;
    msg.textContent = '…';
    fetch(WPKYC.rest + 'step/' + step, {
      method: 'POST',
      headers: { 'X-WP-Nonce': WPKYC.nonce },
      credentials: 'same-origin',
      body: new FormData(form)
    })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (res.ok) {
          location.reload();
        } else {
          msg.textContent = (res.j && res.j.message) || 'Error';
          btn.disabled = false;
        }
      })
      .catch(function () {
        msg.textContent = 'Network error';
        btn.disabled = false;
      });
  });
})();
