/* Block designer.
 *
 *   state.tree  = a tree of element nodes (see includes/block-design.php)
 *   Every edit  -> debounced POST of the tree to block-preview.php, drawn in the iframe
 *   Save        -> POST JSON to block-designer-save.php
 *
 * A class only has an effect once it is in the compiled stylesheet. The class editor marks each class
 * as compiled (green) or "needs build" (orange): the latter work after `npm run build:css`.
 */
(function () {
  'use strict';
  var boot = JSON.parse(document.getElementById('dz-boot').textContent);
  var compiled = {};
  boot.compiled.forEach(function (c) { compiled[c] = true; });
  var compiledList = boot.compiled.slice().sort();
  var state = { tree: boot.tree, sel: null, key: boot.key, w: 1280, len: 'short', dirty: false };
  var KINDS = { box: 'Container', heading: 'Heading', text: 'Text', button: 'Button', image: 'Photo', video: 'Video', html: 'HTML', slot: 'Slot for blocks', repeat: 'Repeated list' };
  var ICON = { box: '▢', heading: 'H', text: '¶', button: '⬭', image: '▨', video: '▶', html: '</>', slot: '⊕', repeat: '≣' };
  var $ = function (id) { return document.getElementById(id); };
  var seq = 0;

  function el(tag, attrs, kids) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') n.textContent = attrs[k];
      else if (k === 'class') n.className = attrs[k];
      else if (k.indexOf('on') === 0) n.addEventListener(k.slice(2), attrs[k]);
      else n.setAttribute(k, attrs[k]);
    });
    (kids || []).forEach(function (c) { if (c) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return n;
  }

  // --- tree helpers --------------------------------------------------------------
  function walk(list, fn, parent, depth) {
    list.forEach(function (n, i) {
      fn(n, list, i, parent, depth || 0);
      if (n.children) walk(n.children, fn, n, (depth || 0) + 1);
    });
  }
  walk(state.tree, function (n) { var m = /^e(\d+)$/.exec(n.id || ''); if (m) seq = Math.max(seq, +m[1]); });
  function find(id) {
    var r = null;
    walk(state.tree, function (n, list, i, parent) { if (n.id === id) r = { node: n, list: list, index: i, parent: parent }; });
    return r;
  }
  function inRepeat(id) {
    var r = false;
    (function dig(list, under) {
      list.forEach(function (n) {
        if (n.id === id && under) r = true;
        if (n.children) dig(n.children, under || n.kind === 'repeat');
      });
    })(state.tree, false);
    return r;
  }
  function isContainer(n) { return n.kind === 'box' || n.kind === 'repeat'; }
  function usedFields() {
    var s = {};
    walk(state.tree, function (n) { if (n.field) { s[n.field] = true; if (n.kind === 'button') s[n.field + '_link'] = true; } });
    return s;
  }
  function newNode(kind) {
    var used = usedFields(), i = 1, field = null;
    if (['heading', 'text', 'button', 'image', 'video', 'html', 'slot', 'repeat'].indexOf(kind) >= 0) {
      do { field = kind + '_' + i++; } while (used[field] || used[field + '_link']);
    }
    var n = { id: 'e' + (++seq), kind: kind, tag: boot.tags[kind][0], class: '' };
    if (field) { n.field = field; n.label = KINDS[kind]; }
    if (kind === 'heading') n.class = 'text-[1.6rem]';
    if (kind === 'button') n.class = 'btn btn-primary';
    if (kind === 'image') n.class = 'h-auto w-full';
    if (kind === 'video') { n.class = 'aspect-video w-full object-cover'; n.mode = 'player'; }
    if (kind === 'box') n.children = [];
    if (kind === 'repeat') {
      n.item_tag = 'div'; n.item_class = 'border-t border-line py-4';
      n.children = [{ id: 'e' + (++seq), kind: 'heading', tag: 'h3', class: 'm-0', field: 'title', label: 'Title' },
                    { id: 'e' + (++seq), kind: 'text', tag: 'p', class: 'm-0 text-ink-dim', field: 'text', label: 'Text' }];
    }
    return n;
  }

  // --- change tracking + preview -----------------------------------------------------
  var pvTimer = null;
  function changed() {
    state.dirty = true; $('dz-status').textContent = 'Unsaved changes';
    clearTimeout(pvTimer); pvTimer = setTimeout(preview, 300);
    renderPending();
  }
  function preview() {
    $('dz-pv-design').value = JSON.stringify(state.tree);
    $('dz-pv-len').value = state.len;
    $('dz-pv-form').submit();
  }
  var frame = $('dz-frame'), box = $('dz-box'), stage = $('dz-stage');
  function fit() {
    var avail = stage.clientWidth - 36, scale = Math.min(1, avail / state.w), h = 400;
    try { var m = frame.contentDocument.querySelector('main') || frame.contentDocument.body; h = Math.max(Math.ceil(m.getBoundingClientRect().height), 80); } catch (e) {}
    frame.style.width = state.w + 'px'; frame.style.height = h + 'px'; frame.style.transform = 'scale(' + scale + ')';
    box.style.width = Math.round(state.w * scale) + 'px'; box.style.height = Math.round(h * scale) + 'px';
  }
  frame.addEventListener('load', function () {
    fit();
    try {
      var d = frame.contentDocument, m = d.querySelector('main') || d.body;
      if (window.ResizeObserver) new ResizeObserver(fit).observe(m);
      Array.prototype.forEach.call(d.images, function (im) { im.addEventListener('load', fit); });
    } catch (e) {}
  });
  window.addEventListener('resize', fit);
  function seg(id, attr, apply) {
    $(id).addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      Array.prototype.forEach.call($(id).children, function (x) { x.setAttribute('aria-pressed', String(x === b)); });
      apply(b.getAttribute(attr));
    });
  }
  seg('dz-dev', 'data-w', function (v) { state.w = parseInt(v, 10); fit(); });
  seg('dz-len', 'data-len', function (v) { state.len = v; preview(); });

  // Classes that exist in no compiled CSS yet.
  function pendingClasses() {
    var p = {};
    function add(s) { (s || '').split(/\s+/).forEach(function (c) { if (c && !compiled[c]) p[c] = true; }); }
    walk(state.tree, function (n) { add(n.class); add(n.item_class); });
    return Object.keys(p);
  }
  function renderPending() {
    var box2 = $('dz-pending'), p = pendingClasses();
    box2.textContent = '';
    if (!p.length) { box2.appendChild(el('span', { class: 'dz-ok', text: '✓ Every class is already in the compiled CSS.' })); return; }
    box2.appendChild(el('span', { class: 'dz-warn', text: p.length + ' class' + (p.length > 1 ? 'es' : '') + ' not compiled yet: ' }));
    box2.appendChild(document.createTextNode(p.slice(0, 8).join(', ') + (p.length > 8 ? '…' : '') + '. Save, then run '));
    box2.appendChild(el('code', { text: 'npm run build:css' }));
    box2.appendChild(document.createTextNode(' and upload assets/css/tailwind.css. They show here and on the site after that.'));
  }

  // --- structure tree ------------------------------------------------------------------------
  function describe(n) {
    var t = KINDS[n.kind];
    if (n.label && n.kind !== 'box') return t + ': ' + n.label;
    return t + ' <' + n.tag + '>';
  }
  function renderTree() {
    var root = $('dz-tree'); root.textContent = '';
    walk(state.tree, function (n, list, i, parent, depth) {
      var row = el('div', { class: 'dz-row' + (state.sel === n.id ? ' is-sel' : ''), role: 'treeitem', 'data-id': n.id, style: 'padding-left:' + (8 + depth * 16) + 'px' }, [
        el('span', { class: 'dz-ico', text: ICON[n.kind] }),
        el('span', { class: 'dz-name', text: describe(n) }),
        el('span', { class: 'dz-acts' }, [
          el('button', { type: 'button', title: 'Move up', text: '↑', onclick: function (e) { e.stopPropagation(); move(n.id, -1); } }),
          el('button', { type: 'button', title: 'Move down', text: '↓', onclick: function (e) { e.stopPropagation(); move(n.id, 1); } }),
          el('button', { type: 'button', title: 'Duplicate', text: '⧉', onclick: function (e) { e.stopPropagation(); dup(n.id); } }),
          el('button', { type: 'button', title: 'Delete', text: '×', class: 'dz-del', onclick: function (e) { e.stopPropagation(); del(n.id); } })
        ])
      ]);
      row.addEventListener('click', function () { select(n.id); });
      root.appendChild(row);
    });
    if (!state.tree.length) root.appendChild(el('p', { class: 'field-hint', style: 'padding:10px', text: 'Empty. Add an element below.' }));
  }
  function select(id) { state.sel = id; renderTree(); renderInspector(); renderAdd(); }
  function move(id, dir) {
    var f = find(id), j = f.index + dir;
    if (j < 0 || j >= f.list.length) return;
    var t = f.list[f.index]; f.list[f.index] = f.list[j]; f.list[j] = t;
    renderTree(); changed();
  }
  function renameFields(node) {   // a copy needs its own field names
    var used = usedFields();
    walk([node], function (n) {
      if (!n.field) return;
      var base = n.field.replace(/_\d+$/, ''), i = 2, f = n.field;
      while (used[f] || used[f + '_link']) f = base + '_' + i++;
      n.field = f; used[f] = true; if (n.kind === 'button') used[f + '_link'] = true;
    });
  }
  function dup(id) {
    var f = find(id), cp = JSON.parse(JSON.stringify(f.node));
    walk([cp], function (n) { n.id = 'e' + (++seq); });
    renameFields(cp);
    f.list.splice(f.index + 1, 0, cp);
    select(cp.id); changed();
  }
  function del(id) {
    var f = find(id);
    if (!confirm('Delete this element' + (f.node.children && f.node.children.length ? ' and everything inside it' : '') + '?\nText already entered in pages for its fields is kept but no longer shown.')) return;
    f.list.splice(f.index, 1);
    if (state.sel === id) state.sel = null;
    renderTree(); renderInspector(); renderAdd(); changed();
  }
  function renderAdd() {
    var wrap = $('dz-add'); wrap.textContent = '';
    var target = state.sel ? find(state.sel) : null;
    var insideRepeat = target ? (target.node.kind === 'repeat' || inRepeat(target.node.id)) : false;
    var where = !target ? 'at the end' : (isContainer(target.node) ? 'inside the selected ' + KINDS[target.node.kind].toLowerCase() : 'after the selected element');
    wrap.appendChild(el('div', { class: 'dz-panel-title', text: 'Add ' + where }));
    var row = el('div', { class: 'dz-add-row' });
    Object.keys(KINDS).forEach(function (k) {
      var ok = !insideRepeat || ['box', 'heading', 'text'].indexOf(k) >= 0;
      var b = el('button', { type: 'button', class: 'btn-secondary', text: ICON[k] + ' ' + KINDS[k], title: ok ? '' : 'A repeated list can only contain containers, headings and texts', onclick: function () { addNode(k); } });
      b.disabled = !ok;
      row.appendChild(b);
    });
    wrap.appendChild(row);
  }
  function addNode(kind) {
    var n = newNode(kind), t = state.sel ? find(state.sel) : null;
    if (!t) state.tree.push(n);
    else if (isContainer(t.node)) { t.node.children = t.node.children || []; t.node.children.push(n); }
    else t.list.splice(t.index + 1, 0, n);
    select(n.id); changed();
  }

  // --- inspector -----------------------------------------------------------------------------
  function classEditor(value, onChange) {
    var input = el('input', { type: 'text', value: value || '', spellcheck: 'false', autocomplete: 'off', 'aria-label': 'Classes' });
    var chips = el('div', { class: 'dz-chips' }), sug = el('div', { class: 'dz-sug' });
    function drawChips() {
      chips.textContent = '';
      input.value.split(/\s+/).filter(Boolean).forEach(function (c) {
        chips.appendChild(el('span', { class: 'dz-chip ' + (compiled[c] ? 'ok' : 'wait'), title: compiled[c] ? 'In the compiled CSS' : 'Needs npm run build:css', text: c }));
      });
    }
    function drawSug() {
      sug.textContent = '';
      var m = /(\S+)$/.exec(input.value);
      if (!m || document.activeElement !== input) return;
      var q = m[1], out = [];
      for (var i = 0; i < compiledList.length && out.length < 10; i++) {
        var c = compiledList[i];
        if (c !== q && c.indexOf(q) === 0) out.push(c);
      }
      for (var j = 0; j < compiledList.length && out.length < 10; j++) {
        var d = compiledList[j];
        if (d !== q && d.indexOf(q) > 0 && out.indexOf(d) < 0) out.push(d);
      }
      out.forEach(function (c) {
        var b = el('button', { type: 'button', class: 'dz-sug-item', text: c });
        b.addEventListener('mousedown', function (e) {
          e.preventDefault();
          input.value = input.value.replace(/(\S+)$/, c) + ' ';
          input.focus(); fire();
        });
        sug.appendChild(b);
      });
    }
    function fire() { drawChips(); drawSug(); onChange(input.value.replace(/\s+/g, ' ').trim()); }
    input.addEventListener('input', fire);
    input.addEventListener('focus', drawSug);
    input.addEventListener('blur', function () { setTimeout(function () { sug.textContent = ''; }, 120); });
    drawChips();
    return el('div', { class: 'dz-classes' }, [input, sug, chips,
      el('p', { class: 'field-hint', text: 'Tailwind classes. Start typing to see the ones already compiled; any other class is accepted and needs a CSS build.' })]);
  }
  function field(label, node) { return el('div', { class: 'field' }, [el('span', { class: 'field-label', text: label }), node]); }
  function tagSelect(kind, value, onChange) {
    var s = el('select', {});
    boot.tags[kind === 'item' ? 'repeat' : kind].forEach(function (t) { s.appendChild(el('option', { value: t, text: '<' + t + '>' })); });
    if (kind === 'item') { s.textContent = ''; ['div', 'li', 'article', 'section', 'figure'].forEach(function (t) { s.appendChild(el('option', { value: t, text: '<' + t + '>' })); }); }
    s.value = value; s.addEventListener('change', function () { onChange(s.value); });
    return s;
  }
  function renderInspector() {
    var box3 = $('dz-inspector'); box3.textContent = '';
    var f = state.sel ? find(state.sel) : null;
    if (!f) {
      box3.appendChild(el('div', { class: 'dz-panel-title', text: 'Element settings' }));
      box3.appendChild(el('p', { class: 'field-hint', style: 'padding:0 14px', text: 'Select an element in the structure to edit its tag and classes. The preview updates as you type.' }));
      return;
    }
    var n = f.node;
    box3.appendChild(el('div', { class: 'dz-panel-title', text: KINDS[n.kind] }));
    var body = el('div', { class: 'dz-insp-body' });
    if (n.kind !== 'image' && n.kind !== 'button') body.appendChild(field('HTML tag', tagSelect(n.kind, n.tag, function (v) { n.tag = v; renderTree(); changed(); })));
    body.appendChild(field('Classes', classEditor(n.class, function (v) { n.class = v; changed(); })));
    if (n.label !== undefined) {
      var lab = el('input', { type: 'text', value: n.label, maxlength: '60' });
      lab.addEventListener('input', function () { n.label = lab.value; renderTree(); changed(); });
      body.appendChild(field('Name editors see', lab));
      body.appendChild(el('p', { class: 'field-hint', text: 'Internal name: ' + n.field + (n.kind === 'button' ? ' (+ ' + n.field + '_link)' : '') + ' — fixed, so text already entered keeps working when you rename.' }));
    }
    if (n.kind === 'repeat') {
      body.appendChild(field('Each item is a', tagSelect('item', n.item_tag, function (v) { n.item_tag = v; changed(); })));
      body.appendChild(field('Item classes', classEditor(n.item_class, function (v) { n.item_class = v; changed(); })));
      body.appendChild(el('p', { class: 'field-hint', text: 'Elements inside this list are the template of one item: editors add as many items as they want.' }));
    }
    if (n.kind === 'video') {
      var md = el('select', {});
      md.appendChild(el('option', { value: 'player', text: 'Player with controls' }));
      md.appendChild(el('option', { value: 'loop', text: 'Silent loop (starts by itself, with a pause button)' }));
      md.value = n.mode || 'player';
      md.addEventListener('change', function () { n.mode = md.value; changed(); });
      body.appendChild(field('Playback', md));
      body.appendChild(el('p', { class: 'field-hint', text: 'Editors pick the video file and a poster image in the page builder. Classes apply to the <video> element.' }));
    }
    if (n.kind === 'slot') body.appendChild(el('p', { class: 'field-hint', text: 'Editors add any blocks here from the page builder (“+ Add a block inside”). Blocks can be nested up to 3 levels.' }));
    box3.appendChild(body);
  }

  // --- save ------------------------------------------------------------------------------------------
  $('dz-label').value = boot.label; $('dz-desc').value = boot.description;
  $('dz-label').addEventListener('input', changed); $('dz-desc').addEventListener('input', changed);
  $('dz-save').addEventListener('click', function () {
    var btn = $('dz-save'); btn.disabled = true; $('dz-status').textContent = 'Saving…';
    fetch('block-designer-save.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': boot.csrf },
      body: JSON.stringify({ key: state.key, label: $('dz-label').value, description: $('dz-desc').value, design: state.tree })
    }).then(function (r) { return r.json(); }).then(function (j) {
      btn.disabled = false;
      if (!j.ok) { $('dz-status').textContent = ''; alert(j.error || 'Could not save.'); return; }
      state.key = j.key; state.tree = j.design; state.dirty = false;
      $('dz-status').textContent = 'Saved ✓';
      try { history.replaceState(null, '', 'block-designer.php?key=' + encodeURIComponent(j.key)); } catch (e) {}
      renderTree(); renderInspector(); renderPending();
    }).catch(function () { btn.disabled = false; $('dz-status').textContent = ''; alert('Could not save (network or login problem).'); });
  });
  window.addEventListener('beforeunload', function (e) { if (state.dirty) { e.preventDefault(); e.returnValue = ''; } });

  renderTree(); renderInspector(); renderAdd(); renderPending(); preview();
})();
