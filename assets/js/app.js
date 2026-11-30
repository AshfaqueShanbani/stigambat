document.addEventListener('DOMContentLoaded', function () {
  if (window.jQuery && $.fn.DataTable) $('table.dt').each(function () {
    var t = $(this);
    var dt = t.DataTable({ pageLength: 25, order: [], lengthMenu: [10, 25, 50, 100, 500], autoWidth: false,
      language: { search: '', searchPlaceholder: 'Search in this list…', lengthMenu: 'Show _MENU_', info: '_START_–_END_ of _TOTAL_', infoEmpty: 'No rows',
        infoFiltered: '(filtered from _MAX_)', zeroRecords: 'No matching rows', emptyTable: 'Nothing to show', paginate: { previous: '‹', next: '›' } },
      dom: "<'dt-top'<'dt-len'l><'dt-right'f<'dt-dl'>>>t<'dt-bottom'ip>" });
    // CSV download of exactly what the table shows (search applied, all pages)
    var btn = $('<button type="button" class="btn btn-sm btn-outline-success"><i class="bi bi-download"></i> CSV</button>');
    t.closest('.dataTables_wrapper').find('.dt-dl').append(btn);
    btn.on('click', function () {
      var heads = [], keep = [];
      t.find('thead th').each(function (i) { var h = $(this).text().trim(); if (h !== '') { heads.push(h); keep.push(i); } });
      var q = function (v) { v = String(v).replace(/\s+/g, ' ').trim(); if (/^[=@]|^[+\-](?![\d\s().-]*$)/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; };
      var lines = [heads.map(q).join(',')];
      dt.rows({ search: 'applied' }).nodes().each(function (tr) { var c = $(tr).children('td'); lines.push(keep.map(function (i) { return q(c.eq(i).text()); }).join(',')); });
      var name = (document.querySelector('.topbar h5') || { textContent: 'list' }).textContent.trim().replace(/[^\w]+/g, '-').toLowerCase() + '-' + new Date().toISOString().slice(0, 10) + '.csv';
      var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' })); a.download = name;
      document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    });
  });
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    if (el.tagName !== 'FORM') el.addEventListener('click', function (e) { if (!confirm(el.getAttribute('data-confirm'))) e.preventDefault(); });
    else el.addEventListener('submit', function (e) { if (!confirm(el.getAttribute('data-confirm'))) e.preventDefault(); });
  });
  setTimeout(function () { document.querySelectorAll('.alert-success.alert-dismissible').forEach(function (a) { a.remove(); }); }, 6000);
  // student search typeahead (data-student-search="<url>")
  var inp = document.querySelector('[data-student-search]');
  if (inp) {
    var dl = document.createElement('datalist'); dl.id = 'stu_dl'; inp.setAttribute('list', 'stu_dl'); inp.parentNode.appendChild(dl);
    var t; inp.addEventListener('input', function () {
      clearTimeout(t); var v = inp.value.trim(); if (v.length < 2) return;
      t = setTimeout(function () { fetch(inp.getAttribute('data-student-search') + '?q=' + encodeURIComponent(v)).then(r => r.json()).then(function (rows) {
        dl.innerHTML = ''; rows.forEach(function (r) { var o = document.createElement('option'); o.value = r.student_no; o.label = r.name + ' — ' + r.course; dl.appendChild(o); }); }); }, 250);
    });
  }
});

// ── Image auto-compress before upload ────────────────────────────────────────
// Mobile photos (5-15 MB) are shrunk in the browser to a small JPEG, so they upload even on servers with a 2 MB limit.
(function () {
  function isLogo(inp) { return /^(logo|favicon)$/.test(inp.name); }
  function shrink(inp) {
    var f = inp.files && inp.files[0]; if (!f || !/^image\//.test(f.type) || /gif|svg/.test(f.type)) return;
    var maxSide = isLogo(inp) ? 800 : 1600;
    var keepPng = isLogo(inp) || (f.type === 'image/png' && f.size < 1500000);
    var url = URL.createObjectURL(f), im = new Image();
    var note = inp.parentNode.querySelector('.img-note'); if (!note) { note = document.createElement('div'); note.className = 'img-note form-text'; inp.parentNode.appendChild(note); }
    note.textContent = 'Preparing image…'; inp.dataset.busy = '1';
    im.onload = function () {
      var w = im.naturalWidth, h = im.naturalHeight, s = Math.min(1, maxSide / Math.max(w, h));
      if (s === 1 && f.size < 1200000) { done(f); return; }
      var c = document.createElement('canvas'); c.width = Math.round(w * s); c.height = Math.round(h * s);
      var x = c.getContext('2d'); if (!keepPng) { x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); }
      x.drawImage(im, 0, 0, c.width, c.height);
      c.toBlob(function (b) {
        if (!b) { done(f); return; }
        var nf = new File([b], f.name.replace(/\.[^.]+$/, '') + (keepPng ? '.png' : '.jpg'), { type: b.type, lastModified: Date.now() });
        done(nf.size < f.size ? nf : f);
      }, keepPng ? 'image/png' : 'image/jpeg', 0.85);
    };
    im.onerror = function () { done(f); };
    im.src = url;
    function done(file) {
      URL.revokeObjectURL(url);
      try { if (file !== f) { var dt = new DataTransfer(); dt.items.add(file); inp.files = dt.files; } } catch (e) {}
      note.textContent = 'Ready: ' + (file.size / 1024 < 1024 ? Math.round(file.size / 1024) + ' KB' : (file.size / 1048576).toFixed(1) + ' MB');
      delete inp.dataset.busy;
    }
  }
  document.addEventListener('change', function (e) {
    var t = e.target; if (t && t.tagName === 'INPUT' && t.type === 'file' && /image/.test(t.getAttribute('accept') || '')) shrink(t);
  });
  document.addEventListener('submit', function (e) {   // wait if an image is still being prepared
    var busy = e.target.querySelector && e.target.querySelector('input[type=file][data-busy]');
    if (busy) { e.preventDefault(); setTimeout(function () { e.target.requestSubmit ? e.target.requestSubmit() : e.target.submit(); }, 400); }
  }, true);
})();
