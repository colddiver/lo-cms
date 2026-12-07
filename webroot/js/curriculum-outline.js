/* lo-cms: the curriculum outline editor. The outline is a flat list of rows in reading order:
   groups, and in each its staffing processes, external training and courses. A group moves with
   the rows below it, up to the next group. Nothing is saved until the author saves. */
(function () {
  'use strict';
  var editor = document.getElementById('curriculum-outline-editor');
  if (!editor) { return; }
  var list = editor.querySelector('[data-outline-items]');
  var empty = editor.querySelector('[data-outline-empty]');
  var blank = editor.querySelector('[data-outline-blank]');

  function level(li) { return li.dataset.type === 'group' ? 0 : 1; }

  /* The row and the rows after it that belong to it. */
  function block(li) {
    var out = [li];
    var next = li.nextElementSibling;
    while (next && level(next) > level(li)) {
      out.push(next);
      next = next.nextElementSibling;
    }
    return out;
  }

  /* Input names in order. */
  function refresh() {
    Array.prototype.forEach.call(list.children, function (li, i) {
      li.querySelectorAll('[name^="curriculum_items["]').forEach(function (input) {
        input.name = input.name.replace(/^curriculum_items\[\d+\]/, 'curriculum_items[' + i + ']');
      });
    });
    empty.hidden = list.children.length > 0;
    blank.disabled = list.children.length > 0;
  }

  function make(type, id, text) {
    var template = editor.querySelector('[data-outline-template="' + type + '"]');
    var li = template.content.firstElementChild.cloneNode(true);
    if (type === 'group') {
      li.querySelector('[data-outline-title]').value = text;
    } else {
      li.dataset.id = id;
      li.querySelector('[data-outline-record]').value = id;
      li.querySelector('[data-outline-text]').textContent = text;
    }
    return li;
  }

  editor.querySelectorAll('[data-outline-add]').forEach(function (button) {
    button.addEventListener('click', function () {
      var type = button.dataset.outlineAdd;
      if (type === 'group') {
        var title = document.getElementById('curriculum-group-title');
        list.appendChild(make('group', '', title.value.trim()));
        title.value = '';
      } else {
        var select = editor.querySelector('[data-outline-source="' + type + '"]');
        if (!select.value) { return; }
        list.appendChild(make(type, select.value, select.selectedOptions[0].text));
        select.value = '';
      }
      refresh();
    });
  });

  function moveUp(li) {
    var moving = block(li);
    var target = li.previousElementSibling;
    while (target && level(target) > level(li)) { target = target.previousElementSibling; }
    if (!target) { return; }
    moving.forEach(function (row) { list.insertBefore(row, target); });
  }

  function moveDown(li) {
    var moving = block(li);
    var after = moving[moving.length - 1].nextElementSibling;
    if (!after) { return; }
    var target = level(after) === level(li) ? block(after) : [after];
    var anchor = target[target.length - 1].nextElementSibling;
    moving.forEach(function (row) { list.insertBefore(row, anchor); });
  }

  list.addEventListener('click', function (event) {
    var button = event.target.closest('button[data-outline-action]');
    if (!button) { return; }
    var li = button.closest('li');
    var action = button.dataset.outlineAction;
    if (action === 'up') {
      moveUp(li);
    } else if (action === 'down') {
      moveDown(li);
    } else if (action === 'remove') {
      block(li).forEach(function (row) { row.remove(); });
    }
    refresh();
    if (li.isConnected) { button.focus(); }
  });

  /* Dragging: a row is dropped, with its block, before or after the row under the pointer. */
  var dragged = null;
  list.addEventListener('dragstart', function (event) {
    var li = event.target.closest('li');
    if (!li || event.target.closest('input')) { event.preventDefault(); return; }
    dragged = li;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', '');
    li.classList.add('opacity-50');
  });
  list.addEventListener('dragend', function () {
    if (dragged) { dragged.classList.remove('opacity-50'); }
    dragged = null;
  });
  list.addEventListener('dragover', function (event) {
    if (dragged) { event.preventDefault(); }
  });
  list.addEventListener('drop', function (event) {
    event.preventDefault();
    var target = event.target.closest('li');
    if (!dragged || !target) { return; }
    var moving = block(dragged);
    if (moving.indexOf(target) !== -1) { return; }
    var box = target.getBoundingClientRect();
    var anchor = event.clientY > box.top + box.height / 2 ? target.nextElementSibling : target;
    moving.forEach(function (row) { list.insertBefore(row, anchor); });
    refresh();
  });

  /* AI: draft a qualification process from the chosen competency table. The outline is replaced
     (after confirmation); the row-by-row recommendations are shown below it. */
  var draft = editor.querySelector('[data-curriculum-draft]');
  if (draft) {
    var form = editor.closest('form');
    var result = editor.querySelector('[data-curriculum-draft-result]');
    var i18n = JSON.parse(draft.dataset.i18n || '{}');
    var cell = function (tr, text, className) {
      var td = document.createElement('td');
      td.textContent = text;
      if (className) { td.className = className; }
      tr.appendChild(td);
    };
    var show = function (data) {
      result.textContent = '';
      var table = document.createElement('table');
      table.className = 'table table-sm small mt-2';
      table.id = 'curriculum-draft-rows';
      var head = document.createElement('tr');
      [i18n.row, i18n.competency, i18n.required, i18n.provider, i18n.reason].forEach(function (text) {
        var th = document.createElement('th');
        th.scope = 'col';
        th.textContent = text;
        head.appendChild(th);
      });
      table.createTHead().appendChild(head);
      var tbody = table.createTBody();
      data.recommendations.forEach(function (r) {
        var tr = tbody.insertRow();
        cell(tr, String(r.row));
        cell(tr, r.competency);
        cell(tr, r.required);
        cell(tr, r.provider + ': ' + (r.record ? r.record + (r.reaches.length ? ' (' + r.reaches.join('/') + ')' : '') : i18n.gap),
          r.record ? '' : 'text-danger');
        cell(tr, r.reason);
      });
      result.appendChild(table);
      if (data.notes) {
        var p = document.createElement('p');
        p.className = 'small text-body-secondary mb-0';
        p.textContent = data.notes;
        result.appendChild(p);
      }
    };
    draft.addEventListener('click', function () {
      if (list.children.length > 0 && !window.confirm(draft.dataset.confirm)) { return; }
      var body = new FormData();
      ['competency_table_id', 'reference_locale'].forEach(function (name) {
        var input = form.querySelector('[name="' + name + '"]');
        body.append(name, input ? input.value : '');
      });
      var csrf = form.querySelector('input[name=_csrfToken]');
      draft.disabled = true;
      result.className = 'small mt-1 text-body-secondary';
      result.textContent = i18n.working || '…';
      fetch(draft.dataset.url, { method: 'POST', body: body, headers: { 'X-CSRF-Token': csrf ? csrf.value : '', Accept: 'application/json' } })
        .then(function (response) { return response.json(); })
        .then(function (data) {
          if (data.error) {
            result.className = 'small mt-1 text-danger';
            result.textContent = data.error;
            return;
          }
          while (list.firstChild) { list.removeChild(list.firstChild); }
          data.rows.forEach(function (row) {
            list.appendChild(make(row.type, row.type === 'group' ? '' : row.id, row.type === 'group' ? row.title : row.label));
          });
          refresh();
          var runId = document.getElementById('ai-run-id');
          if (runId && data.run_id) { runId.value = data.run_id; }
          result.className = 'mt-1';
          show(data);
        })
        .catch(function () {
          result.className = 'small mt-1 text-danger';
          result.textContent = i18n.failed || '';
        })
        .finally(function () { draft.disabled = false; });
    });
  }

  refresh();
}());
