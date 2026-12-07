/* lo-cms: the AI environment check on a competency table's page. */
(function () {
  'use strict';
  var button = document.getElementById('environment-check');
  var result = document.getElementById('environment-result');
  if (!button || !result) { return; }
  var csrf = document.querySelector('#csrf-holder input[name=_csrfToken]');
  button.addEventListener('click', function () {
    var label = button.innerHTML;
    button.disabled = true;
    button.textContent = button.dataset.busy;
    result.textContent = '';
    fetch(button.dataset.url, { method: 'POST', headers: { 'X-CSRF-Token': csrf ? csrf.value : '', Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (answer) {
        var box = document.createElement('div');
        box.className = 'alert small mb-0 ' + (answer.error ? 'alert-secondary' : (answer.rows && answer.rows.length ? 'alert-warning' : 'alert-success'));
        if (answer.error) {
          box.textContent = answer.error;
        } else if (!answer.rows.length) {
          box.textContent = button.dataset.fine;
        } else {
          var ul = document.createElement('ul');
          ul.className = 'mb-0';
          answer.rows.forEach(function (row) {
            var li = document.createElement('li');
            li.textContent = button.dataset.row.replace('{0}', row.row) + ': ' + row.problem + ' ' +
              button.dataset.suggested.replace('{0}', row.suggested) + '. ' + row.reason;
            ul.appendChild(li);
          });
          box.appendChild(ul);
        }
        result.appendChild(box);
      })
      .catch(function () {})
      .finally(function () { button.disabled = false; button.innerHTML = label; });
  });
})();
