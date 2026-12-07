/* lo-cms: sub-competency form. Similar sub-competencies as the author types (reuse before
   creating), and the AI statement check when a model is connected. */
(function () {
  'use strict';
  var form = document.getElementById('competency-form');
  if (!form) { return; }
  var csrf = form.querySelector('input[name=_csrfToken]');
  var body = document.getElementById('body');
  var verb = document.getElementById('verb-id');

  // Reuse before creating.
  var live = document.getElementById('similar-live');
  if (body && live) {
    var timer = null;
    var exclude = form.dataset.lockKey || '';
    body.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var url = form.dataset.similarUrl + '?' + new URLSearchParams({ body: body.value, exclude: exclude });
        fetch(url, { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            var list = live.querySelector('ul');
            list.textContent = '';
            (data.similar || []).forEach(function (hit) {
              var li = document.createElement('li');
              var a = document.createElement('a');
              a.href = hit.url;
              a.target = '_blank';
              a.textContent = hit.text;
              li.appendChild(a);
              list.appendChild(li);
            });
            live.hidden = !(data.similar || []).length;
          })
          .catch(function () {});
      }, 400);
    });
  }

  // AI statement check.
  var button = document.getElementById('statement-check');
  var result = document.getElementById('statement-result');
  if (button && result && body && verb) {
    button.addEventListener('click', function () {
      var label = button.innerHTML;
      button.disabled = true;
      button.textContent = button.dataset.busy;
      result.textContent = '';
      var data = new URLSearchParams({ verb_id: verb.value, body: body.value, parent_id: button.dataset.parent, id: button.dataset.id });
      fetch(button.dataset.url, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf ? csrf.value : '', Accept: 'application/json' },
        body: data
      })
        .then(function (r) { return r.json(); })
        .then(function (answer) {
          var box = document.createElement('div');
          if (answer.error) {
            box.className = 'alert alert-secondary small mb-0';
            box.textContent = answer.error;
          } else if (answer.verdict === 'ok') {
            box.className = 'alert alert-success small mb-0';
            box.textContent = button.dataset.sound;
          } else {
            box.className = 'alert alert-warning small mb-0';
            var ul = document.createElement('ul');
            ul.className = 'mb-2';
            (answer.issues || []).forEach(function (issue) {
              var li = document.createElement('li');
              li.textContent = issue;
              ul.appendChild(li);
            });
            box.appendChild(ul);
            var s = answer.suggestion || {};
            if (s.body || s.verb_id) {
              var p = document.createElement('p');
              p.className = 'mb-2 fst-italic';
              p.textContent = ((s.verb_name || verb.options[verb.selectedIndex].text) + ' ' + (s.body || body.value)).trim();
              box.appendChild(p);
              var apply = document.createElement('button');
              apply.type = 'button';
              apply.className = 'btn btn-sm btn-outline-primary';
              apply.textContent = button.dataset.apply;
              apply.addEventListener('click', function () {
                if (s.verb_id) { verb.value = String(s.verb_id); }
                if (s.body) { body.value = s.body; body.dispatchEvent(new Event('input')); }
                box.remove();
              });
              box.appendChild(apply);
            }
          }
          result.appendChild(box);
        })
        .catch(function () {})
        .finally(function () { button.disabled = false; button.innerHTML = label; });
    });
  }
})();
