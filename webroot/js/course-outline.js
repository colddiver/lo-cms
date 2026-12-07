/* lo-cms: the course outline editor, and the course's AI drafting (outline proposal, course texts).

   The outline is a flat list of rows in reading order. Each row has a level: a group 0, an activity
   or a learning object in a group 1, a learning object under the activity above it 2. A row moves
   with the rows below it of a higher level (a group with its contents, an activity with its
   learning objects). Nothing is saved until the author saves. */
(function () {
  'use strict';
  var form = document.getElementById('document-form');
  var editor = document.getElementById('outline-editor');
  if (!form || !editor) { return; }
  var list = editor.querySelector('[data-outline-items]');
  var empty = editor.querySelector('[data-outline-empty]');
  var blank = editor.querySelector('[data-outline-blank]');
  var activityObjects = JSON.parse(editor.dataset.activityObjects || '{}');
  var objectLabels = JSON.parse(editor.dataset.objectLabels || '{}');
  var runId = document.getElementById('ai-run-id');
  var csrf = form.querySelector('input[name=_csrfToken]');

  function rows() { return Array.prototype.slice.call(list.children); }
  function level(li) { return li.dataset.type === 'group' ? 0 : parseInt(li.dataset.depth, 10); }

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

  /* Depths that make sense (a learning object is under an activity only right after one), the
     indentation, and the input names in order. */
  function refresh() {
    var underActivity = false;
    rows().forEach(function (li, i) {
      if (li.dataset.type === 'group') {
        underActivity = false;
      } else if (li.dataset.type === 'learning_activity') {
        li.dataset.depth = '1';
        underActivity = true;
      } else {
        if (li.dataset.depth === '2' && !underActivity) { li.dataset.depth = '1'; }
        if (li.dataset.depth === '1') { underActivity = false; }
        var indent = li.querySelector('[data-outline-action=indent]');
        if (indent) {
          var previous = li.previousElementSibling;
          indent.disabled = li.dataset.depth === '1' && !(previous && (previous.dataset.type === 'learning_activity' || previous.dataset.depth === '2'));
          indent.classList.toggle('active', li.dataset.depth === '2');
          indent.setAttribute('aria-pressed', li.dataset.depth === '2' ? 'true' : 'false');
        }
      }
      li.style.marginLeft = li.dataset.type === 'group' ? '' : (li.dataset.depth === '2' ? '3rem' : '1.25rem');
      li.querySelector('[data-outline-depth]').value = li.dataset.depth;
      li.querySelectorAll('[name^="course_outline_items["]').forEach(function (input) {
        input.name = input.name.replace(/^course_outline_items\[\d+\]/, 'course_outline_items[' + i + ']');
      });
    });
    empty.hidden = list.children.length > 0;
    blank.disabled = list.children.length > 0;
  }

  function make(type, id, text, depth) {
    var template = editor.querySelector('[data-outline-template="' + type + '"]');
    var li = template.content.firstElementChild.cloneNode(true);
    if (type === 'group') {
      li.querySelector('[data-outline-title]').value = text;
    } else {
      li.dataset.id = id;
      li.dataset.depth = String(depth || 1);
      li.querySelector('[data-outline-record]').value = id;
      li.querySelector('[data-outline-text]').textContent = text;
    }
    return li;
  }

  function optionText(select, value) {
    var option = select.querySelector('option[value="' + value + '"]');
    return option ? option.text : '#' + value;
  }

  /* Adding --------------------------------------------------------------------------------- */
  editor.querySelectorAll('[data-outline-add]').forEach(function (button) {
    button.addEventListener('click', function () {
      var type = button.dataset.outlineAdd;
      if (type === 'group') {
        var title = document.getElementById('outline-group-title');
        list.appendChild(make('group', '', title.value.trim()));
        title.value = '';
      } else if (type === 'learning_activity') {
        var select = document.getElementById('outline-activity');
        if (!select.value) { return; }
        list.appendChild(make(type, select.value, optionText(select, select.value)));
        (activityObjects[select.value] || []).forEach(function (objectId) {
          list.appendChild(make('learning_object', objectId, objectLabels[objectId] || '#' + objectId, 2));
        });
        select.value = '';
      } else {
        var objects = document.getElementById('outline-object');
        if (!objects.value) { return; }
        list.appendChild(make(type, objects.value, optionText(objects, objects.value), 1));
        objects.value = '';
      }
      refresh();
    });
  });

  /* Moving --------------------------------------------------------------------------------- */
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
    } else if (action === 'indent') {
      li.dataset.depth = li.dataset.depth === '2' ? '1' : '2';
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

  refresh();

  /* AI drafting ------------------------------------------------------------------------------ */
  function post(url, extra) {
    var body = new FormData(form);
    body.delete('_method');
    Object.keys(extra || {}).forEach(function (k) {
      (Array.isArray(extra[k]) ? extra[k] : [extra[k]]).forEach(function (v) { body.append(k + (Array.isArray(extra[k]) ? '[]' : ''), v); });
    });
    return fetch(url, { method: 'POST', body: body, headers: { 'X-CSRF-Token': csrf ? csrf.value : '', Accept: 'application/json' } })
      .then(function (r) { return r.json(); });
  }

  function field(name) { return form.querySelector('[data-reference][data-field="' + name + '"]'); }
  function setField(input, value) {
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
  }

  editor.querySelectorAll('[data-course-ai]').forEach(function (button) {
    var result = editor.querySelector('[data-course-ai-result]');
    button.addEventListener('click', function () {
      var kind = button.dataset.courseAi;
      var extra = {};
      if (kind === 'outline') {
        var ids = rows().filter(function (li) { return li.dataset.type === 'learning_object'; }).map(function (li) { return li.dataset.id; });
        var start = document.getElementById('outline-start');
        Array.prototype.forEach.call(start.selectedOptions, function (o) { if (ids.indexOf(o.value) === -1) { ids.push(o.value); } });
        if (list.children.length && !window.confirm(button.dataset.confirm)) { return; }
        extra.learning_objects = ids;
      } else {
        var filled = ['introduction', 'summary', 'course_standards'].some(function (f) { return field(f) && field(f).value.trim() !== ''; });
        if (filled && !window.confirm(button.dataset.confirm)) { return; }
      }
      var label = button.innerHTML;
      button.disabled = true;
      button.textContent = form.dataset.busy;
      result.textContent = '';
      post(button.dataset.url, extra)
        .then(function (answer) {
          if (answer.error) { result.textContent = answer.error; return; }
          if (answer.run_id) { runId.value = answer.run_id; }
          if (kind === 'outline') {
            list.textContent = '';
            answer.rows.forEach(function (row) {
              if (row.type === 'group') {
                list.appendChild(make('group', '', row.title));
              } else {
                var id = row.type === 'learning_activity' ? row.learning_activity_id : row.learning_object_id;
                list.appendChild(make(row.type, String(id), row.label, row.depth));
              }
            });
            refresh();
            if (answer.schedule && field('schedule') && field('schedule').value.trim() === '') {
              setField(field('schedule'), answer.schedule);
            }
            result.textContent = form.dataset.filled + (answer.notes ? ' ' + answer.notes : '');
          } else {
            Object.keys(answer.fields).forEach(function (f) {
              if (field(f)) { setField(field(f), answer.fields[f]); }
            });
            result.textContent = form.dataset.filled;
          }
        })
        .catch(function () {})
        .finally(function () {
          button.disabled = false;
          button.innerHTML = label;
        });
    });
  });
}());
