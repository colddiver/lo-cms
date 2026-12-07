/* lo-cms: edit lock heartbeat and confirm buttons. */
(function () {
  'use strict';

  // Keep an edit lock alive while an editor is open:
  // <form data-lock-source="Units" data-lock-key="3" data-lock-url="/locks/renew">
  document.querySelectorAll('form[data-lock-url]').forEach(function (form) {
    var csrf = document.querySelector('input[name=_csrfToken]');
    var renew = function () {
      var body = new URLSearchParams({ source: form.dataset.lockSource, key: form.dataset.lockKey });
      fetch(form.dataset.lockUrl, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf ? csrf.value : '', 'Accept': 'application/json' },
        body: body
      }).then(function (r) { return r.json(); }).then(function (data) {
        var note = document.getElementById('lock-status');
        if (note && data.message) { note.textContent = data.message; note.hidden = data.ok; }
      }).catch(function () {});
    };
    setInterval(renew, 5 * 60 * 1000);
  });
})();
