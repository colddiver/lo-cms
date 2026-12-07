/* lo-cms: the competency rows editor (templates/element/competency_rows.php): the rows of a
   competency table, or the competencies external training or a staffing process gives. Rows are
   form fields; this script adds them from the hierarchy picker, moves and removes them, keeps
   their names in order, and shows the environment guideline's warning beside each row. */
(function () {
  'use strict';
  var table = document.getElementById('rows');
  var form = table ? table.closest('form') : null;
  if (!form) { return; }
  var name = table.dataset.name;
  var blank = form.querySelector('[data-rows-blank]');
  var body = table.tBodies[0];
  var empty = document.getElementById('rows-empty');
  var template = document.getElementById('row-template');
  var guideline = JSON.parse(table.dataset.guideline || '{}');
  var codes = JSON.parse(table.dataset.codes || '{}');

  function warn(row) {
    var select = row.querySelector('select');
    var code = codes[select.value];
    var rule = guideline[row.dataset.domain];
    var known = (guideline.known || { codes: [] }).codes;
    var message = rule && code && known.indexOf(code) !== -1 && rule.codes.indexOf(code) === -1 ? rule.message : '';
    row.querySelector('.row-warning').textContent = message ? '⚠ ' + message : '';
  }

  function renumber() {
    Array.prototype.forEach.call(body.rows, function (row, i) {
      row.querySelectorAll('[data-field]').forEach(function (input) {
        input.name = name + '[' + i + '][' + input.dataset.field + ']';
      });
    });
    empty.hidden = body.rows.length > 0;
    if (blank) { blank.disabled = body.rows.length > 0; }
  }

  function current() {
    var checked = body.querySelector('input[name=current_row]:checked');
    return checked ? checked.closest('tr') : null;
  }

  body.addEventListener('click', function (event) {
    var button = event.target.closest('button[data-act]');
    var row = event.target.closest('tr');
    if (!row) { return; }
    if (!button) {
      if (!event.target.closest('select')) { row.querySelector('input[name=current_row]').checked = true; }
      return;
    }
    if (button.dataset.act === 'up' && row.previousElementSibling) {
      body.insertBefore(row, row.previousElementSibling);
    } else if (button.dataset.act === 'down' && row.nextElementSibling) {
      body.insertBefore(row.nextElementSibling, row);
    } else if (button.dataset.act === 'remove') {
      row.remove();
    }
    renumber();
  });

  body.addEventListener('change', function (event) {
    if (event.target.matches('select')) { warn(event.target.closest('tr')); }
  });

  function make(data) {
    var row = template.content.firstElementChild.cloneNode(true);
    row.dataset.domain = data.domain || '';
    row.querySelector('[data-field=competency_id]').value = data.id;
    row.querySelector('.row-path').textContent = data.path || '';
    row.querySelector('.row-text').textContent = data.text || '';
    if (data.environment) { row.querySelector('select').value = String(data.environment); }
    if (data.note) { row.querySelector('.row-note').textContent = data.note; }
    return row;
  }

  document.querySelectorAll('[data-pick]').forEach(function (button) {
    button.addEventListener('click', function () {
      var row = make({ id: button.dataset.pick, domain: button.dataset.domain, path: button.dataset.path, text: button.dataset.text });
      var after = current();
      if (after) { body.insertBefore(row, after.nextElementSibling); } else { body.appendChild(row); }
      row.querySelector('input[name=current_row]').checked = true;
      renumber();
      row.querySelector('select').focus();
    });
  });

  // For the AI draft (competency-table-draft.js): replace every row at once.
  window.loCmsRows = {
    count: function () { return body.rows.length; },
    replace: function (rows) {
      while (body.rows.length) { body.deleteRow(0); }
      rows.forEach(function (data) { var row = make(data); body.appendChild(row); warn(row); });
      renumber();
    }
  };

  var search = document.getElementById('picker-search');
  if (search) {
    search.addEventListener('input', function () {
      var words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
      document.querySelectorAll('.picker-list li').forEach(function (li) {
        var text = li.dataset.search;
        li.hidden = !words.every(function (w) { return text.indexOf(w) !== -1; });
      });
    });
  }

  // The insert point is not data: keep it out of the submission.
  form.addEventListener('submit', function () {
    body.querySelectorAll('input[name=current_row]').forEach(function (radio) { radio.removeAttribute('name'); });
    renumber();
  });

  Array.prototype.forEach.call(body.rows, warn);
  renumber();
})();
