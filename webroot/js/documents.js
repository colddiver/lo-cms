/* lo-cms: the courseware editor. Ordered link lists (included references, covered learning
   objects), AI translation and language sync into the translation fields, AI drafting. Every AI
   result only fills the form: nothing is saved until the author saves. */
(function () {
  'use strict';
  var form = document.getElementById('document-form');
  if (!form) { return; }
  var csrf = form.querySelector('input[name=_csrfToken]');
  var runId = document.getElementById('ai-run-id');

  /* Ordered lists ---------------------------------------------------------------------------- */
  document.querySelectorAll('[data-ordered]').forEach(function (box) {
    var name = box.dataset.ordered;
    var key = box.dataset.key;
    var list = box.querySelector('[data-ordered-items]');
    var source = box.querySelector('[data-ordered-source]');
    var empty = box.querySelector('[data-ordered-empty]');
    var blank = box.querySelector('[data-ordered-blank]');
    var template = box.querySelector('[data-ordered-template]');

    function renumber() {
      Array.prototype.forEach.call(list.children, function (li, i) {
        li.querySelector('input[type=hidden]').name = name + '[' + i + '][' + key + ']';
      });
      empty.hidden = list.children.length > 0;
      blank.disabled = list.children.length > 0;
    }

    function row(id, text) {
      var li = template.content.firstElementChild.cloneNode(true);
      li.dataset.id = id;
      li.querySelector('[data-ordered-text]').textContent = text;
      li.querySelector('input[type=hidden]').value = id;
      return li;
    }

    box.querySelector('[data-ordered-add]').addEventListener('click', function () {
      var id = source.value;
      if (!id) { return; }
      // One already in the list stays where it is.
      if (!list.querySelector('[data-id="' + id + '"]')) {
        list.appendChild(row(id, source.options[source.selectedIndex].text));
      }
      source.value = '';
      renumber();
    });
    list.addEventListener('click', function (event) {
      var button = event.target.closest('button[data-move]');
      if (!button) { return; }
      var li = button.closest('li');
      if (button.dataset.move === 'up' && li.previousElementSibling) {
        list.insertBefore(li, li.previousElementSibling);
      } else if (button.dataset.move === 'down' && li.nextElementSibling) {
        list.insertBefore(li.nextElementSibling, li);
      } else if (button.dataset.move === 'remove') {
        li.remove();
      }
      renumber();
    });
  });

  /* Shared ----------------------------------------------------------------------------------- */
  function referenceValue(field) {
    var input = form.querySelector('[data-reference][data-field="' + field + '"]');
    return input ? input.value : '';
  }

  function post(url, data) {
    var body = new FormData();
    Object.keys(data).forEach(function (k) {
      var v = data[k];
      if (Array.isArray(v)) {
        v.forEach(function (item) { body.append(k + '[]', item); });
      } else if (v !== null && typeof v === 'object') {
        Object.keys(v).forEach(function (f) { body.append(k + '[' + f + ']', v[f]); });
      } else {
        body.append(k, v);
      }
    });
    return fetch(url, { method: 'POST', body: body, headers: { 'X-CSRF-Token': csrf ? csrf.value : '', Accept: 'application/json' } })
      .then(function (r) { return r.json(); });
  }

  function busy(button, on) {
    if (on) {
      button.dataset.label = button.innerHTML;
      button.disabled = true;
      button.textContent = form.dataset.busy;
    } else {
      button.disabled = false;
      button.innerHTML = button.dataset.label;
    }
  }

  function setField(input, value) {
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
  }

  var fields = JSON.parse(form.dataset.fields || '[]');
  function referenceText() {
    var out = {};
    fields.forEach(function (f) { out[f] = referenceValue(f); });
    return out;
  }
  function referenceLocale() {
    var select = document.getElementById('reference-locale');
    return select ? select.value : '';
  }

  /* Translation ------------------------------------------------------------------------------ */
  document.querySelectorAll('[data-ai="translate"], [data-ai="sync"]').forEach(function (button) {
    button.addEventListener('click', function () {
      var locale = button.dataset.locale;
      var result = document.querySelector('[data-ai-result="' + locale + '"]');
      var translation = {};
      fields.forEach(function (f) {
        var input = form.querySelector('[data-locale="' + locale + '"][data-field="' + f + '"]');
        translation[f] = input ? input.value : '';
      });
      var url = button.dataset.ai === 'sync' ? form.dataset.syncUrl : form.dataset.translateUrl;
      busy(button, true);
      result.textContent = '';
      post(url, { locale: locale, reference_locale: referenceLocale(), reference: referenceText(), translation: translation })
        .then(function (answer) {
          if (answer.error) { result.textContent = answer.error; return; }
          Object.keys(answer.fields || {}).forEach(function (f) {
            var input = form.querySelector('[data-locale="' + locale + '"][data-field="' + f + '"]');
            if (input) { setField(input, answer.fields[f]); }
          });
          if (answer.run_id) { runId.value = answer.run_id; }
          form.querySelector('[data-review="' + locale + '"]').value = '1';
          var reviewed = form.querySelector('[data-reviewed="' + locale + '"]');
          reviewed.hidden = false;
          reviewed.querySelector('input').checked = false;
          result.textContent = form.dataset.filled;
        })
        .catch(function () {})
        .finally(function () { busy(button, false); });
    });
  });
  document.querySelectorAll('[data-reviewed] input').forEach(function (box) {
    box.addEventListener('change', function () {
      var locale = box.closest('[data-reviewed]').dataset.reviewed;
      form.querySelector('[data-review="' + locale + '"]').value = box.checked ? '0' : '1';
    });
  });

  /* Drafting --------------------------------------------------------------------------------- */
  function chosen(name) {
    return Array.prototype.map.call(form.querySelectorAll('input[name^="' + name + '["][type=hidden]'), function (i) { return i.value; })
      .filter(function (v) { return v !== ''; });
  }

  function append(field, text) {
    var input = form.querySelector('[data-reference][data-field="' + field + '"]');
    if (!input) { return; }
    setField(input, input.value.replace(/\s+$/, '') + (input.value.trim() ? '\n\n' : '') + text);
  }

  document.querySelectorAll('[data-ai-draft]').forEach(function (button) {
    var result = button.parentElement.querySelector('[data-ai-draft-result]');
    button.addEventListener('click', function () {
      var kind = button.dataset.aiDraft;
      var data = { reference_locale: referenceLocale(), title: referenceValue('title') };
      if (kind === 'fields') {
        var filled = ['reference_information', 'instructor_information', 'workbook_information'].some(function (f) { return referenceValue(f).trim() !== ''; });
        if (filled && !window.confirm(button.dataset.confirm)) { return; }
        data.competency_id = (document.getElementById('competency-id') || {}).value || '';
        data.references = chosen('learning_object_references');
      } else if (kind === 'activities') {
        data.learning_objects = chosen('learning_activity_objects');
        data.performance_environment_id = (document.getElementById('environment-id') || {}).value || '';
      } else if (kind === 'exam-items') {
        var select = document.getElementById('exam-competencies');
        data.competencies = Array.prototype.filter.call(select.options, function (o) { return o.selected; }).map(function (o) { return o.value; });
      }
      busy(button, true);
      result.textContent = '';
      post(button.dataset.url, data)
        .then(function (answer) {
          if (answer.error) { result.textContent = answer.error; return; }
          if (answer.run_id) { runId.value = answer.run_id; }
          if (kind === 'fields') {
            Object.keys(answer.fields).forEach(function (f) {
              var input = form.querySelector('[data-reference][data-field="' + f + '"]');
              if (input) { setField(input, answer.fields[f]); }
            });
            result.textContent = form.dataset.filled;
          } else if (kind === 'exam-items') {
            var questions = [];
            var answers = [];
            var marking = [];
            answer.items.forEach(function (item, i) {
              var n = (i + 1) + '. ';
              var indent = function (t) { return t.replace(/\n/g, '\n   '); };
              questions.push(n + indent(item.question));
              answers.push(n + indent(item.answer) + '\n   *' + button.dataset.assesses.replace('{0}', item.competency) + '*');
              marking.push(n + indent(item.marking));
            });
            append('learner_copy', questions.join('\n'));
            append('answer_key', answers.join('\n'));
            append('marking_guide', marking.join('\n'));
            result.textContent = form.dataset.filled;
          } else if (kind === 'activities') {
            showSuggestions(answer.activities, button);
          }
        })
        .catch(function () {})
        .finally(function () { busy(button, false); });
    });
  });

  function showSuggestions(activities, button) {
    var box = document.getElementById('activity-suggestions');
    box.textContent = '';
    activities.forEach(function (activity) {
      var item = document.createElement('div');
      item.className = 'list-group-item';
      var head = document.createElement('div');
      head.className = 'd-flex justify-content-between gap-2';
      var title = document.createElement('strong');
      title.textContent = activity.title + ' – ' + activity.environment + ', ' + button.dataset.minutes.replace('{0}', activity.delivery_minutes);
      var use = document.createElement('button');
      use.type = 'button';
      use.className = 'btn btn-sm btn-outline-primary';
      use.textContent = button.dataset.use;
      head.appendChild(title);
      head.appendChild(use);
      var aim = document.createElement('div');
      aim.textContent = activity.aim;
      item.appendChild(head);
      item.appendChild(aim);
      box.appendChild(item);
      use.addEventListener('click', function () {
        var titleInput = form.querySelector('[data-reference][data-field="title"]');
        if (!titleInput.value.trim()) { setField(titleInput, activity.title); }
        if (activity.performance_environment_id) { document.getElementById('environment-id').value = activity.performance_environment_id; }
        document.getElementById('delivery-minutes').value = activity.delivery_minutes;
        form.querySelectorAll('[data-lookup=strategy]').forEach(function (c) { c.checked = activity.strategies.indexOf(parseInt(c.value, 10)) !== -1; });
        form.querySelectorAll('[data-lookup=resource]').forEach(function (c) { c.checked = activity.resources.indexOf(parseInt(c.value, 10)) !== -1; });
        var aimInput = form.querySelector('[data-reference][data-field="aim"]');
        if (aimInput) { setField(aimInput, activity.aim); }
        box.querySelectorAll('.list-group-item').forEach(function (other) { other.classList.toggle('active', other === item); });
      });
    });
  }
})();
