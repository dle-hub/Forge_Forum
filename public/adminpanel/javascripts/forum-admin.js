/*
=====================================================
 Forge Forum — DLE 22 admin yardımcı scriptleri
-----------------------------------------------------
 - forumOpenDialog(): Bootstrap modal çağrılarını DLE 22
   DLEdialog bileşenine yönlendirir.
 - Kategori ağacı expand/collapse (eski nestable yerine)
 - data-toggle="collapse" köprüsü
=====================================================
*/
(function (window, document) {
  'use strict';

  window.forumOpenDialog = function (id, title, width) {
    var element = document.getElementById(id);
    if (!element) {
      return false;
    }

    if (typeof window.DLEdialog === 'function') {
      var instance = window.DLEdialog(element, 'instance');
      if (!instance) {
        window.DLEdialog(element, {
          title: title || element.getAttribute('data-title') || '',
          width: width || 760,
          modal: true,
          autoOpen: true
        });
      } else {
        window.DLEdialog(element, 'open');
      }
    } else {
      element.style.display = 'block';
    }

    if (window.jQuery) {
      window.jQuery(element).trigger('shown.bs.modal');
    }

    return false;
  };

  // Kategori ağacında tüm dalları aç / kapat
  document.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('.nestable-action') : null;
    if (!button) {
      return;
    }
    var root = document.getElementById('forum-nestable');
    if (!root) {
      return;
    }

    var action = button.getAttribute('data-action');
    var items = root.querySelectorAll('li.category-item');

    for (var i = 0; i < items.length; i++) {
      var list = items[i].querySelector(':scope > ol.category-children');
      var toggle = items[i].querySelector(':scope > .category-row > .category-toggle');
      if (action === 'collapse-all') {
        if (list) {
          list.hidden = true;
        }
        if (toggle && !toggle.disabled) {
          toggle.setAttribute('aria-expanded', 'false');
        }
      } else {
        if (list) {
          list.hidden = false;
        }
        if (toggle && !toggle.disabled) {
          toggle.setAttribute('aria-expanded', 'true');
        }
      }
    }
  });

  // Kategori okuna tıklayınca alt dalları aç/kapa
  document.addEventListener('click', function (event) {
    var toggle = event.target.closest ? event.target.closest('#forum-nestable .category-toggle') : null;
    if (!toggle || toggle.disabled) {
      return;
    }
    var row = toggle.closest('.category-row');
    var item = row ? row.parentElement : null;
    if (!item || !item.classList.contains('category-item')) {
      return;
    }
    var list = item.querySelector(':scope > ol.category-children');
    if (!list) {
      return;
    }
    list.hidden = !list.hidden;
    toggle.setAttribute('aria-expanded', String(!list.hidden));
  });

  // Eski Bootstrap data-toggle="collapse" köprüsü
  document.addEventListener('click', function (event) {
    var trigger = event.target.closest ? event.target.closest('[data-toggle="collapse"][data-target]') : null;
    if (!trigger) {
      return;
    }
    var selector = trigger.getAttribute('data-target');
    if (!selector || selector.charAt(0) !== '#') {
      return;
    }
    var pane = document.getElementById(selector.slice(1));
    if (!pane) {
      return;
    }

    event.preventDefault();
    var isOpen = pane.classList.contains('in') || (pane.hidden === false && !pane.classList.contains('collapse'));
    if (pane.classList.contains('collapse')) {
      pane.classList.toggle('in', !isOpen);
      pane.hidden = isOpen;
    } else {
      pane.hidden = !pane.hidden;
      pane.classList.toggle('in', !pane.hidden);
    }
    trigger.setAttribute('aria-expanded', String(!pane.hidden));
  });
})(window, document);
