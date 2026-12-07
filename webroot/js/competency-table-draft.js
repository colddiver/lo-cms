/* lo-cms: the AI draft of a competency table's rows (templates/CompetencyTables/form.php). The
   draft is made from the form's title, job and description; it replaces the rows in the editor
   (competency-table.js), each with the reason given, and lists what the hierarchy lacks. Nothing
   is saved until the author saves; the revision is then marked AI-assisted. */
(function () {
  'use strict';
  var button = document.querySelector('[data-table-draft]');
  var form = button ? button.closest('form') : null;
  if (!form || !window.loCmsRows) { return; }
  var result = document.querySelector('[data-table-draft-result]');
  var runId = document.getElementById('ai-run-id');
  var i18n = JSON.parse(document.getElementById('table-draft').dataset.i18n || '{}');

  function field(name) {
    var input = form.querySelector('[name="' + name + '"]');
    return input ? input.value : '';
  }

  function show(rows, missing, notes) {
    result.textContent = '';
    var p = document.createElement('p');
    p.className = 'text-body-secondary mb-1';
    p.textContent = (i18n.drafted || '').replace('{0}', rows.length);
    result.appendChild(p);
    if (missing.length) {
      var h = document.createElement('div');
      h.className = 'fw-semibold';
      h.textContent = i18n.missing || '';
      result.appendChild(h);
      var ul = document.createElement('ul');
      ul.className = 'mb-1';
      ul.id = 'table-draft-missing';
      missing.forEach(function (m) {
        var li = document.createElement('li');
        li.textContent = m.statement + ' (' + m.code + ')' + (m.reason ? ' — ' + m.reason : '');
        ul.appendChild(li);
      });
      result.appendChild(ul);
    }
    if (notes) {
      var n = document.createElement('p');
      n.className = 'text-body-secondary mb-0';
      n.textContent = notes;
      result.appendChild(n);
    }
  }

  button.addEventListener('click', function () {
    if (window.loCmsRows.count() > 0 && !window.confirm(button.dataset.confirm)) { return; }
    var body = new FormData();
    ['title', 'job', 'description', 'reference_locale', 'id'].forEach(function (name) { body.append(name, field(name)); });
    var csrf = form.querySelector('input[name=_csrfToken]');
    button.disabled = true;
    result.className = 'small mt-1 text-body-secondary';
    result.textContent = i18n.working || '…';
    fetch(button.dataset.url, { method: 'POST', body: body, headers: { 'X-CSRF-Token': csrf ? csrf.value : '', Accept: 'application/json' } })
      .then(function (response) { return response.json(); })
      .then(function (data) {
        if (data.error) {
          result.className = 'small mt-1 text-danger';
          result.textContent = data.error;
          return;
        }
        window.loCmsRows.replace(data.rows.map(function (row) {
          return { id: row.competency_id, environment: row.performance_environment_id, text: row.text, path: row.path, domain: row.domain, note: row.reason };
        }));
        if (runId && data.run_id) { runId.value = data.run_id; }
        result.className = 'small mt-1';
        show(data.rows, data.missing || [], data.notes || '');
      })
      .catch(function () {
        result.className = 'small mt-1 text-danger';
        result.textContent = i18n.failed || '';
      })
      .finally(function () { button.disabled = false; });
  });
})();
