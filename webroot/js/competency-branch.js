/* lo-cms: reviewing an AI draft of a hierarchy branch (templates/Competencies/draft_branch.php).
   A competency left out leaves out what is under it: their boxes are disabled and dimmed. */
(function () {
  'use strict';
  var list = document.getElementById('branch-nodes');
  function sync() {
    var off = {};
    list.querySelectorAll('li').forEach(function (li) {
      var box = li.querySelector('[data-branch-keep]');
      var parentOff = off[li.dataset.parent] === true;
      if (box) {
        box.disabled = parentOff;
        li.classList.toggle('opacity-50', parentOff || !box.checked);
        off[li.dataset.ref] = parentOff || !box.checked;
      } else {
        off[li.dataset.ref] = parentOff;
      }
    });
  }
  list.addEventListener('change', sync);
  sync();
})();
