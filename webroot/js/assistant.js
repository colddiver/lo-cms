/* lo-cms: the assistant panel (templates/element/assistant_panel.php). The conversation in
   progress is kept in sessionStorage so it follows the person from page to page. Answers come
   back as HTML made safe on the server (App\Service\Content\Markdown); everything else is text. */
(function () {
  'use strict';
  var panel = document.getElementById('assistant');
  if (!panel) { return; }
  var i18n = JSON.parse(panel.dataset.i18n || '{}');
  var urls = JSON.parse(panel.dataset.urls || '{}');
  var log = document.getElementById('assistant-messages');
  var list = document.getElementById('assistant-conversations');
  var form = document.getElementById('assistant-form');
  var input = document.getElementById('assistant-message');
  var send = form.querySelector('button[type=submit]');
  var historyButton = panel.querySelector('[data-assistant-history]');
  var csrf = form.querySelector('input[name=_csrfToken]');
  var KEY = 'loCmsAssistant';
  var conversation = sessionStorage.getItem(KEY) || '';
  var loaded = false;
  var busy = false;

  function request(url, options) {
    options = options || {};
    options.headers = { 'X-CSRF-Token': csrf ? csrf.value : '', Accept: 'application/json' };
    return fetch(url, options).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (data) {
        if (!response.ok) { throw new Error(data.error || i18n.error); }
        return data;
      });
    });
  }

  function add(message) {
    var div = document.createElement('div');
    div.dataset.role = message.role;
    if (message.role === 'user') {
      div.className = 'assistant-user ms-auto mb-2';
      div.textContent = message.text;
    } else if (message.role === 'assistant') {
      div.className = 'assistant-answer mb-2';
      div.innerHTML = message.html;
    } else if (message.role === 'tool') {
      div.className = 'assistant-tool small text-body-secondary mb-1';
      var icon = document.createElement('i');
      icon.className = 'bi ' + (message.error ? 'bi-exclamation-circle' : 'bi-tools') + ' me-1';
      icon.setAttribute('aria-hidden', 'true');
      div.appendChild(icon);
      div.appendChild(document.createTextNode(message.text + (message.detail ? ': ' + message.detail : '')));
      if (message.url) {
        var review = document.createElement('a');
        review.href = message.url;
        review.className = 'btn btn-sm btn-outline-primary d-block mt-1';
        review.textContent = message.link;
        div.appendChild(review);
      }
    } else {
      div.className = 'alert alert-warning py-2 small mb-2';
      div.textContent = message.text;
    }
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
  }

  function empty() {
    log.textContent = '';
    var p = document.createElement('p');
    p.className = 'text-body-secondary small';
    p.dataset.assistantEmpty = '';
    p.textContent = i18n.empty;
    log.appendChild(p);
  }

  function open(id) {
    conversation = String(id || '');
    if (conversation) { sessionStorage.setItem(KEY, conversation); } else { sessionStorage.removeItem(KEY); }
    if (!conversation) { empty(); return Promise.resolve(); }
    return request(urls.view + '/' + conversation).then(function (data) {
      log.textContent = '';
      data.messages.forEach(add);
    }).catch(function () { open(''); });
  }

  function showList(show) {
    list.classList.toggle('d-none', !show);
    historyButton.setAttribute('aria-expanded', show ? 'true' : 'false');
    if (!show) { return; }
    request(urls.index).then(function (data) {
      list.textContent = '';
      if (!data.conversations.length) {
        var none = document.createElement('div');
        none.className = 'list-group-item small text-body-secondary';
        none.textContent = i18n.none;
        list.appendChild(none);
      }
      data.conversations.forEach(function (c) {
        var row = document.createElement('div');
        row.className = 'list-group-item d-flex align-items-center gap-2 py-1' + (String(c.id) === conversation ? ' active' : '');
        var link = document.createElement('button');
        link.type = 'button';
        link.className = 'btn btn-link text-start text-truncate text-decoration-none p-0 flex-grow-1' + (String(c.id) === conversation ? ' link-light' : '');
        link.textContent = c.title;
        link.title = c.modified || '';
        link.addEventListener('click', function () { showList(false); open(c.id); });
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-sm btn-link p-0 ' + (String(c.id) === conversation ? 'link-light' : 'link-secondary');
        remove.title = i18n.delete;
        remove.setAttribute('aria-label', i18n.delete + ': ' + c.title);
        remove.innerHTML = '<i class="bi bi-trash" aria-hidden="true"></i>';
        remove.addEventListener('click', function () {
          if (!window.confirm(i18n.confirmDelete)) { return; }
          request(urls.delete + '/' + c.id, { method: 'POST' }).then(function () {
            if (String(c.id) === conversation) { open(''); }
            showList(true);
          });
        });
        row.appendChild(link);
        row.appendChild(remove);
        list.appendChild(row);
      });
    });
  }

  panel.addEventListener('show.bs.offcanvas', function () {
    if (!loaded) { loaded = true; open(conversation); }
  });
  panel.addEventListener('shown.bs.offcanvas', function () { input.focus(); });
  panel.querySelector('[data-assistant-new]').addEventListener('click', function () {
    showList(false);
    open('');
    input.focus();
  });
  historyButton.addEventListener('click', function () { showList(list.classList.contains('d-none')); });

  input.addEventListener('keydown', function (event) {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      form.requestSubmit();
    }
  });

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    var text = input.value.trim();
    if (!text || busy) { return; }
    busy = true;
    send.disabled = true;
    var placeholder = log.querySelector('[data-assistant-empty]');
    if (placeholder) { placeholder.remove(); }
    add({ role: 'user', text: text });
    input.value = '';
    var waiting = document.createElement('div');
    waiting.className = 'small text-body-secondary mb-2';
    waiting.setAttribute('role', 'status');
    waiting.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>';
    waiting.appendChild(document.createTextNode(i18n.thinking));
    log.appendChild(waiting);
    log.scrollTop = log.scrollHeight;
    var body = new FormData();
    body.append('message', text);
    body.append('conversation_id', conversation);
    body.append('page_title', document.title);
    body.append('page_url', window.location.pathname + window.location.search);
    request(urls.ask, { method: 'POST', body: body }).then(function (data) {
      waiting.remove();
      conversation = String(data.conversation.id);
      sessionStorage.setItem(KEY, conversation);
      // The person's own message is already shown.
      data.messages.filter(function (m) { return m.role !== 'user'; }).forEach(add);
    }).catch(function (error) {
      waiting.remove();
      add({ role: 'notice', text: error.message || i18n.error });
    }).then(function () {
      busy = false;
      send.disabled = false;
      input.focus();
    });
  });
})();
