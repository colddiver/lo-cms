/* lo-cms: the AI checks on a course page (timeframe, alignment). They only show a model's reading
   of the course; nothing is changed. */
(function () {
  'use strict';
  var box = document.getElementById('course-checks');
  if (!box) { return; }
  var result = document.getElementById('course-check-result');
  var labels = JSON.parse(document.getElementById('course-check-labels').innerHTML);
  var csrf = document.querySelector('#course-check-form input[name=_csrfToken]');

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) { node.className = className; }
    if (text !== undefined) { node.textContent = text; }
    return node;
  }

  function format(template) {
    var args = Array.prototype.slice.call(arguments, 1);
    return template.replace(/\{(\d+)\}/g, function (m, i) { return args[i] !== undefined ? args[i] : m; });
  }

  function timeframe(data) {
    var out = el('div');
    if (data.status === 'no_duration') {
      out.appendChild(el('p', 'mb-1', labels.no_duration));
    } else if (data.status === 'fits') {
      out.appendChild(el('p', 'mb-1', format(labels.fits, data.delivered_text, data.planned_text)));
    } else {
      out.appendChild(el('p', 'mb-1 fw-semibold', format(labels.over, data.delivered_text, data.excess_text, data.planned_text)));
      var list = el('ul', 'list-group mb-2');
      data.options.forEach(function (option) {
        var item = el('li', 'list-group-item');
        var head = el('div', 'd-flex flex-wrap gap-2 align-items-baseline');
        head.appendChild(el('span', 'badge text-bg-secondary', labels.kinds[option.kind] || option.kind));
        head.appendChild(el('span', 'small text-body-secondary', option.minutes_text));
        item.appendChild(head);
        if (option.competencies.length) {
          item.appendChild(el('div', 'small', option.competencies.join('; ')));
        }
        item.appendChild(el('div', '', option.effect));
        list.appendChild(item);
      });
      out.appendChild(list);
    }
    if (data.unknown > 0) {
      out.appendChild(el('p', 'small text-body-secondary mb-0', labels.unknown));
    }
    return out;
  }

  function alignment(data) {
    if (!data.findings.length) {
      return el('p', '', labels.none);
    }
    var list = el('ul', 'list-group');
    var classes = { ok: 'text-bg-success', warning: 'text-bg-warning', problem: 'text-bg-danger' };
    data.findings.forEach(function (finding) {
      var item = el('li', 'list-group-item');
      var head = el('div', 'd-flex flex-wrap gap-2 align-items-baseline');
      head.appendChild(el('span', 'badge ' + (classes[finding.severity] || 'text-bg-secondary'), labels.severities[finding.severity] || finding.severity));
      head.appendChild(el('span', 'fw-semibold', finding.competency));
      item.appendChild(head);
      item.appendChild(el('div', '', finding.finding));
      if (finding.suggestion) {
        var hint = el('div', 'small text-body-secondary');
        hint.appendChild(el('span', 'fw-semibold', labels.suggestion + ' '));
        hint.appendChild(document.createTextNode(finding.suggestion));
        item.appendChild(hint);
      }
      list.appendChild(item);
    });
    return list;
  }

  box.querySelectorAll('[data-course-check]').forEach(function (button) {
    button.addEventListener('click', function () {
      var kind = button.dataset.courseCheck;
      box.querySelectorAll('[data-course-check]').forEach(function (b) { b.disabled = true; });
      result.replaceChildren(el('p', 'small text-body-secondary', box.dataset.busy));
      fetch(button.dataset.url, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf ? csrf.value : '', Accept: 'application/json' },
      })
        .then(function (response) {
          return response.json().then(function (data) { return { ok: response.ok, data: data }; });
        })
        .then(function (answer) {
          if (!answer.ok || answer.data.error) {
            result.replaceChildren(el('div', 'alert alert-warning', answer.data.error || ''));
            return;
          }
          var shown = el('div', 'border rounded p-2');
          shown.dataset.checkResult = kind;
          shown.appendChild(kind === 'timeframe' ? timeframe(answer.data) : alignment(answer.data));
          result.replaceChildren(shown);
        })
        .catch(function () {
          result.replaceChildren(el('div', 'alert alert-warning', labels.failed));
        })
        .finally(function () {
          box.querySelectorAll('[data-course-check]').forEach(function (b) { b.disabled = false; });
        });
    });
  });
}());
