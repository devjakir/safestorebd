// WooCommerce → Orders: live order-number search (server side: inc/order-number.php).
(function () {
  'use strict';

  var CFG = window.sftOrderSearch;
  var input = document.querySelector('#orders-search-input-search-input, #post-search-input');
  if (!CFG || !input || !window.XMLHttpRequest) {
    return;
  }

  var MIN_CHARS = 2;
  var DELAY_MS = 200;

  var wrap = input.parentNode;
  var list = document.createElement('ul');
  var cache = {};
  var timer = 0;
  var request = null;
  var rows = [];
  var active = -1;
  var shownTerm = '';

  wrap.className += ' sft-os';
  list.className = 'sft-os__list';
  list.id = 'sft-os-list';
  list.setAttribute('role', 'listbox');
  list.setAttribute('aria-label', CFG.label);
  list.hidden = true;
  wrap.appendChild(list);

  input.setAttribute('autocomplete', 'off');
  input.setAttribute('role', 'combobox');
  input.setAttribute('aria-autocomplete', 'list');
  input.setAttribute('aria-controls', list.id);
  input.setAttribute('aria-expanded', 'false');

  function esc(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function mark(number, term) {
    var needle = term.replace(/[\s#]+/g, '').toUpperCase();
    var digits = needle.replace(/\D+/g, '');
    var at = number.toUpperCase().indexOf(needle);
    if (at < 0 && digits) {
      needle = digits;
      at = number.indexOf(digits);
    }
    if (at < 0 || !needle) {
      return esc(number);
    }
    return esc(number.slice(0, at)) + '<mark>' + esc(number.slice(at, at + needle.length)) + '</mark>' + esc(number.slice(at + needle.length));
  }

  function close() {
    list.hidden = true;
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
    active = -1;
  }

  function setActive(index) {
    var items = list.querySelectorAll('.sft-os__item');
    if (!items.length) {
      return;
    }
    active = (index + items.length) % items.length;
    for (var i = 0; i < items.length; i++) {
      var on = i === active;
      items[i].className = 'sft-os__item' + (on ? ' is-active' : '');
      items[i].setAttribute('aria-selected', on ? 'true' : 'false');
    }
    input.setAttribute('aria-activedescendant', items[active].id);
  }

  function render(term, data) {
    rows = data || [];
    shownTerm = term;
    active = -1;
    if (!rows.length) {
      list.innerHTML = '<li class="sft-os__empty" role="presentation">' + esc(CFG.none) + '</li>';
    } else {
      var html = '';
      for (var i = 0; i < rows.length; i++) {
        var r = rows[i];
        var who = [r.name, r.phone].filter(Boolean).join(' · ');
        html +=
          '<li class="sft-os__item" id="sft-os-' + i + '" role="option" aria-selected="false">' +
          '<a href="' + esc(r.url) + '" tabindex="-1">' +
          '<span class="sft-os__num">#' + mark(r.number, term) + '</span>' +
          '<span class="sft-os__total">' + esc(r.total) + '</span>' +
          '<span class="sft-os__meta">' + esc(who) + (who && r.date ? ' · ' : '') + esc(r.date) + '</span>' +
          '<span class="sft-os__status">' + esc(r.status) + '</span>' +
          '</a></li>';
      }
      list.innerHTML = html;
    }
    list.hidden = false;
    input.setAttribute('aria-expanded', 'true');
  }

  function search(term) {
    if (Object.prototype.hasOwnProperty.call(cache, term)) {
      render(term, cache[term]);
      return;
    }
    if (request) {
      request.abort();
    }
    var xhr = new XMLHttpRequest();
    request = xhr;
    xhr.open('GET', CFG.url + '?action=safestore_order_number_search&nonce=' + encodeURIComponent(CFG.nonce) + '&term=' + encodeURIComponent(term));
    xhr.onload = function () {
      request = null;
      var res;
      try {
        res = JSON.parse(xhr.responseText);
      } catch (e) {
        return;
      }
      if (!res || !res.success) {
        return;
      }
      cache[term] = res.data;
      if (input.value.trim() === term) {
        render(term, res.data);
      }
    };
    xhr.send();
  }

  input.addEventListener('input', function () {
    var term = input.value.trim();
    clearTimeout(timer);
    if (term.length < MIN_CHARS) {
      close();
      return;
    }
    timer = setTimeout(function () {
      search(term);
    }, DELAY_MS);
  });

  input.addEventListener('focus', function () {
    if (rows.length && input.value.trim() === shownTerm) {
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }
  });

  input.addEventListener('keydown', function (e) {
    if (list.hidden) {
      return;
    }
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      setActive(active + (e.key === 'ArrowDown' ? 1 : -1));
    } else if (e.key === 'Enter' && active >= 0 && rows[active]) {
      e.preventDefault();
      window.location.href = rows[active].url;
    } else if (e.key === 'Escape') {
      close();
    }
  });

  document.addEventListener('click', function (e) {
    if (!wrap.contains(e.target)) {
      close();
    }
  });
})();
