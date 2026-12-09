(function ($) {
  'use strict';

  var icons = { ok: 'bi-check-circle-fill text-success', warn: 'bi-exclamation-triangle-fill text-warning', fail: 'bi-x-circle-fill text-danger', info: 'bi-info-circle-fill text-primary' };

  // Menggunakan textContent (bukan innerHTML) untuk semua teks dari server.
  function render(box, res) {
    box.textContent = '';
    if (!res.ok) {
      var a = document.createElement('div');
      a.className = 'alert alert-danger';
      a.textContent = res.error || 'Uji gagal.';
      box.appendChild(a);
      return;
    }
    var head = document.createElement('div');
    head.className = 'alert alert-' + (res.reachable ? 'success' : 'danger') + ' fw-semibold';
    head.textContent = res.reachable
      ? 'ClamAV TERDETEKSI (' + res.method + ')' + (res.version ? ' — ' + res.version : '') + (res.eicar === true ? ' · lolos uji EICAR' : '')
      : 'ClamAV TIDAK terdeteksi';
    box.appendChild(head);

    var list = document.createElement('ul');
    list.className = 'list-unstyled small mb-3';
    (res.checks || []).forEach(function (c) {
      var li = document.createElement('li');
      li.className = 'mb-2 d-flex gap-2';
      var i = document.createElement('i');
      i.className = 'bi ' + (icons[c.level] || icons.info);
      var d = document.createElement('div');
      var t = document.createElement('div');
      t.className = 'fw-semibold';
      t.textContent = c.title;
      d.appendChild(t);
      if (c.detail) {
        var p = document.createElement('div');
        p.className = 'text-muted text-break';
        p.style.whiteSpace = 'pre-line';
        p.textContent = c.detail;
        d.appendChild(p);
      }
      li.appendChild(i);
      li.appendChild(d);
      list.appendChild(li);
    });
    box.appendChild(list);

    if ((res.hints || []).length) {
      var h = document.createElement('div');
      h.className = 'alert alert-warning small mb-0';
      var title = document.createElement('div');
      title.className = 'fw-bold mb-1';
      title.textContent = 'Cara memperbaiki';
      h.appendChild(title);
      var ol = document.createElement('ol');
      ol.className = 'mb-0 ps-3';
      res.hints.forEach(function (x) {
        var li = document.createElement('li');
        li.textContent = x;
        ol.appendChild(li);
      });
      h.appendChild(ol);
      box.appendChild(h);
    }
  }

  $(document).on('click', '#clamav-test', function () {
    var btn = $(this), box = document.getElementById('clamav-result');
    var data = {};
    ['clamdSocket', 'clamdHost', 'clamdPort', 'clamscanPath'].forEach(function (k) {
      var el = document.getElementById('f-' + k);
      if (el) { data[k] = el.value; }
    });
    data[Repo.csrfName] = Repo.csrfToken;
    btn.prop('disabled', true).find('i').removeClass('bi-activity').addClass('bi-hourglass-split');
    box.textContent = 'Menguji… (bisa sampai beberapa detik)';
    $.ajax({ url: btn.data('url'), method: 'POST', data: data, dataType: 'json', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .done(function (res) { render(box, res); })
      .fail(function () { render(box, { ok: false, error: 'Permintaan gagal (sesi berakhir atau server tidak merespons).' }); })
      .always(function () { btn.prop('disabled', false).find('i').removeClass('bi-hourglass-split').addClass('bi-activity'); });
  });

  // Ingat tab terakhir yang dibuka (hanya kenyamanan per-pengguna).
  $(function () {
    try {
      var last = localStorage.getItem('rp-settings-tab');
      if (last && !document.querySelector('.settings-tabs .active.has-error')) {
        var el = document.querySelector('[data-bs-target="' + last + '"]');
        if (el && !document.querySelector('#settings-form .is-invalid, #settings-form .invalid-feedback')) { bootstrap.Tab.getOrCreateInstance(el).show(); }
      }
      $('.settings-tabs [data-bs-toggle="list"]').on('shown.bs.tab', function (e) { localStorage.setItem('rp-settings-tab', e.target.getAttribute('data-bs-target')); });
    } catch (e) { /* localStorage tidak tersedia */ }
  });
})(jQuery);
