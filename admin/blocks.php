<?php
// Block library: every block type you can add to a page. A searchable list on the left,
// a live preview on the right (device sizes, layout options, short/long sample text),
// and the block's details underneath. Custom blocks can be created and edited here.
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/block-types-store.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        $_SESSION['bt_flash'] = ['error', 'Your session expired — please try again.'];
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $r = bt_delete((string) ($_POST['key'] ?? ''));
        $_SESSION['bt_flash'] = $r['ok'] ? ['success', 'Block deleted.'] : ['error', $r['error']];
    }
    header('Location: blocks.php');
    exit;
}
$flash = $_SESSION['bt_flash'] ?? null;
unset($_SESSION['bt_flash']);

$types = enw_block_types();
$usage = bt_usage();
$presets = enw_block_presets();
$pagesAll = enw_pages_all();
// Built-in block => the designer starter that imitates it ("Customize a copy").
$starterFor = [];
foreach (bt_design_starters() as $sid => $st) { if ($st['builtin'] !== '') $starterFor[$st['builtin']] = $sid; }

// Where each block type fits in the "add a block" list.
$catBuiltin = ['hero' => 'Headers', 'page-intro' => 'Headers', 'card-list' => 'Content', 'steps' => 'Content',
               'text-stat' => 'Content', 'figure' => 'Media', 'image-strip' => 'Media', 'cta' => 'Calls to action',
               'contact-form' => 'Forms', 'divider' => 'Layout', 'ref' => 'Shared', 'video' => 'Media', 'html' => 'Content'];
$catPreset = ['section' => 'Content', 'columns' => 'Content', 'media-text' => 'Media', 'gallery' => 'Media'];
$badgeColor = ['Headers' => '#7c5cbf', 'Content' => '#2f7d9d', 'Media' => '#c2703a', 'Calls to action' => '#FF1400',
               'Forms' => '#3e8e5a', 'Layout' => '#777', 'Shared' => '#b0882b', 'Other' => '#555'];

$items = [];
foreach ($types as $key => $t) {
    $custom = !empty($t['custom']);
    $cat = !empty($t['ref']) ? 'Shared' : ($custom ? ($catPreset[$t['preset']] ?? 'Content') : ($catBuiltin[$key] ?? 'Other'));
    $fields = [];
    $options = [];
    foreach ($t['fields'] as $fd) {
        if ($fd['type'] === 'select' && $key !== 'ref') {
            $choices = [];
            foreach ($fd['options'] as $v => $l) $choices[] = [(string) $v, (string) $l];
            $options[] = ['name' => $fd['name'], 'label' => $fd['label'], 'default' => (string) ($fd['default'] ?? $choices[0][0]), 'choices' => $choices];
        } else {
            $fields[] = ['label' => $fd['label'], 'type' => $fd['type']];
        }
    }
    $used = [];
    foreach (($usage[$key] ?? []) as $pk => $pl) $used[] = ['key' => $pk, 'label' => $pl];
    $items[] = [
        'key' => $key, 'label' => $t['label'], 'desc' => $t['description'] ?? '', 'cat' => $cat,
        'color' => $badgeColor[$cat] ?? '#555', 'custom' => $custom,
        'layout' => $custom ? ($presets[$t['preset']]['label'] ?? 'Designed block') : '', 'ref' => !empty($t['ref']),
        'designed' => !empty($t['design']), 'starter' => $starterFor[$key] ?? '',
        'fields' => $fields, 'options' => $options, 'used' => $used,
    ];
}
$cats = [];
foreach ($items as $it) $cats[$it['cat']] = true;
$boot = ['items' => $items, 'cats' => array_keys($cats), 'csrf' => admin_csrf_token()];
$bootJson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$pageTitle = 'Block library';
$mainClass = 'admin-main-wide';
require __DIR__ . '/includes/layout-header.php';
?>

<div class="bl-head">
  <h1>Block library</h1>
  <div class="bl-head-actions">
    <a class="btn-secondary" href="builder.php?page=library&amp;lang=en">Reusable blocks</a>
    <a class="btn-secondary" href="block-type-edit.php">+ Quick block (preset)</a>
    <a class="btn-primary" href="block-designer.php">+ Design a block</a>
  </div>
</div>
<?php if ($flash): ?><div class="alert alert-<?php echo h($flash[0]); ?>"><?php echo h($flash[1]); ?></div><?php endif; ?>

<div class="bl-app" id="bl-app">
  <aside class="bl-side">
    <div class="bl-search"><input type="search" id="bl-q" placeholder="Search blocks…  ( / )" autocomplete="off" aria-label="Search blocks"></div>
    <div class="bl-chips" id="bl-chips" role="group" aria-label="Filter by category"></div>
    <div class="bl-count" id="bl-count" aria-live="polite"></div>
    <ul class="bl-list" id="bl-list" role="listbox" aria-label="Blocks"></ul>
  </aside>

  <section class="bl-main">
    <div class="bl-toolbar">
      <div class="bl-title" id="bl-title"></div>
      <div class="bl-seg" id="bl-len" role="group" aria-label="Sample text">
        <button type="button" data-len="short" aria-pressed="true">Short text</button>
        <button type="button" data-len="long" aria-pressed="false">Long text</button>
      </div>
      <div class="bl-seg" id="bl-dev" role="group" aria-label="Screen size">
        <button type="button" data-w="1280" aria-pressed="true">Desktop</button>
        <button type="button" data-w="768" aria-pressed="false">Tablet</button>
        <button type="button" data-w="375" aria-pressed="false">Mobile</button>
      </div>
      <a class="btn-secondary" id="bl-open" href="#" target="_blank" rel="noopener">Open full size</a>
    </div>
    <div class="bl-stage" id="bl-stage">
      <div class="bl-frame-box" id="bl-box" hidden><iframe id="bl-frame" title="Block preview" tabindex="-1"></iframe></div>
      <div class="bl-note" id="bl-note"></div>
    </div>
  </section>

  <aside class="bl-detail" id="bl-detail" aria-label="Block details"></aside>
</div>

<script type="application/json" id="bl-boot"><?php echo $bootJson; ?></script>
<script>
(function () {
  var boot = JSON.parse(document.getElementById('bl-boot').textContent);
  var items = boot.items, byKey = {};
  items.forEach(function (it) { byKey[it.key] = it; });
  var TYPE_NAMES = { text: 'Text', textarea: 'Long text', image: 'Photo', gallery: 'Photos', repeater: 'List', link: 'Link', checkbox: 'Option', select: 'Choice' };
  var $ = function (id) { return document.getElementById(id); };
  var listEl = $('bl-list'), qEl = $('bl-q'), chipsEl = $('bl-chips'), countEl = $('bl-count');
  var frame = $('bl-frame'), box = $('bl-box'), stage = $('bl-stage'), note = $('bl-note'), detail = $('bl-detail');
  var state = { q: '', cat: 'All', key: null, w: 1280, len: 'short', opts: {} };
  try { var sw = parseInt(sessionStorage.getItem('bl-w'), 10); if ([1280, 768, 375].indexOf(sw) >= 0) state.w = sw; } catch (e) {}

  function el(tag, attrs, kids) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') n.textContent = attrs[k]; else if (k === 'class') n.className = attrs[k]; else n.setAttribute(k, attrs[k]);
    });
    (kids || []).forEach(function (c) { if (c) n.appendChild(c); });
    return n;
  }

  // --- list + filters ---------------------------------------------------------
  function visible() {
    var q = state.q.trim().toLowerCase();
    return items.filter(function (it) {
      if (state.cat === 'Custom' ? !it.custom : (state.cat !== 'All' && it.cat !== state.cat)) return false;
      if (!q) return true;
      var hay = (it.label + ' ' + it.desc + ' ' + it.cat + ' ' + it.layout + ' ' + it.fields.map(function (f) { return f.label; }).join(' ')).toLowerCase();
      return q.split(/\s+/).every(function (w) { return hay.indexOf(w) >= 0; });
    });
  }
  function renderChips() {
    chipsEl.textContent = '';
    ['All', 'Custom'].concat(boot.cats).forEach(function (c) {
      var b = el('button', { type: 'button', 'class': 'bl-chip', text: c, 'aria-pressed': String(state.cat === c) });
      b.addEventListener('click', function () { state.cat = c; renderChips(); renderList(); });
      chipsEl.appendChild(b);
    });
  }
  function renderList() {
    var vis = visible();
    listEl.textContent = '';
    countEl.textContent = vis.length + (vis.length === 1 ? ' block' : ' blocks');
    if (!vis.length) listEl.appendChild(el('li', { 'class': 'bl-empty', text: 'No block matches. Try another word, or clear the filter.' }));
    vis.forEach(function (it) {
      var li = el('li', { 'class': 'bl-item', role: 'option', tabindex: '-1', 'data-key': it.key, 'aria-selected': String(it.key === state.key) }, [
        el('div', { 'class': 'bl-badge', text: it.label.charAt(0).toUpperCase(), style: 'background:' + it.color }),
        el('div', { 'class': 'bl-text' }, [
          el('div', { 'class': 'bl-name' }, [el('span', { text: it.label }), it.custom ? el('span', { 'class': 'you-tag', text: 'custom' }) : null]),
          el('div', { 'class': 'bl-desc', text: it.desc || it.cat })
        ]),
        it.used.length ? el('div', { 'class': 'bl-used', text: it.used.length + (it.used.length === 1 ? ' page' : ' pages') }) : null
      ]);
      li.addEventListener('click', function () { select(it.key, true); });
      listEl.appendChild(li);
    });
    if (state.key && !vis.some(function (v) { return v.key === state.key; }) && vis.length) select(vis[0].key, false);
  }

  // --- preview --------------------------------------------------------------------
  function previewUrl(it, forFrame) {
    var p = [], opts = state.opts[it.key] || {};
    p.push('type=' + encodeURIComponent(it.key));
    if (state.len === 'long') p.push('len=long');
    it.options.forEach(function (o) { if (opts[o.name] && opts[o.name] !== o.default) p.push('o%5B' + encodeURIComponent(o.name) + '%5D=' + encodeURIComponent(opts[o.name])); });
    return 'block-preview.php?' + p.join('&');
  }
  function fit() {
    // Show the page at its real width, scaled down to fit the stage.
    var avail = stage.clientWidth - 36, scale = Math.min(1, avail / state.w);
    // Measure the block itself (not the document, which is never shorter than the frame).
    var doc = null, h = 400;
    try {
      doc = frame.contentDocument;
      var m = doc.querySelector('main') || doc.body;
      h = Math.max(Math.ceil(m.getBoundingClientRect().height), 80);
    } catch (e) {}
    frame.style.width = state.w + 'px';
    frame.style.height = h + 'px';
    frame.style.transform = 'scale(' + scale + ')';
    box.style.width = Math.round(state.w * scale) + 'px';
    box.style.height = Math.round(h * scale) + 'px';
  }
  frame.addEventListener('load', function () {
    fit();
    try {
      var doc = frame.contentDocument;
      if (window.ResizeObserver) new ResizeObserver(fit).observe(doc.querySelector('main') || doc.body);
      Array.prototype.forEach.call(doc.images, function (im) { im.addEventListener('load', fit); });
    } catch (e) {}
  });
  window.addEventListener('resize', fit);

  function loadPreview(it) {
    if (it.ref && !it.options.length && !it.used) { /* nothing special */ }
    var url = previewUrl(it);
    $('bl-open').setAttribute('href', url);
    box.hidden = false; note.textContent = '';
    if (frame.getAttribute('data-url') !== url) { frame.setAttribute('data-url', url); frame.src = url; } else { fit(); }
  }

  // --- details ------------------------------------------------------------------------
  function section(title, nodes) { return el('div', {}, [el('h4', { text: title })].concat(nodes)); }
  function renderDetail(it) {
    detail.textContent = '';
    var about = [el('p', { text: it.desc || '—' })];
    about.push(el('p', {}, [el('span', { 'class': 'you-tag', text: it.cat }), document.createTextNode(' '), el('span', { 'class': 'you-tag', text: it.custom ? 'custom · ' + it.layout : 'built-in' })]));
    if (it.custom) {
      var act = el('p', {});
      act.appendChild(el('a', { href: (it.designed ? 'block-designer.php?key=' : 'block-type-edit.php?key=') + encodeURIComponent(it.key), text: it.designed ? 'Open in the designer' : 'Edit this block' }));
      act.appendChild(document.createTextNode('  ·  '));
      var del = el('button', { type: 'button', 'class': 'link-button', text: 'Delete' });
      del.addEventListener('click', function () {
        if (!confirm('Delete the block “' + it.label + '”?')) return;
        var f = el('form', { method: 'post', style: 'display:none' }, [
          el('input', { type: 'hidden', name: 'csrf_token', value: boot.csrf }), el('input', { type: 'hidden', name: 'action', value: 'delete' }), el('input', { type: 'hidden', name: 'key', value: it.key })]);
        document.body.appendChild(f); f.submit();
      });
      act.appendChild(del);
      about.push(act);
    }
    if (!it.custom && !it.ref) {   // built-in blocks are code: offer an editable copy
      var cp = el('p', {});
      cp.appendChild(it.starter
        ? el('a', { href: 'block-designer.php?from=' + encodeURIComponent(it.starter), text: 'Customize a copy in the designer' })
        : el('a', { href: 'block-designer.php', text: 'Design a similar block' }));
      about.push(cp);
    }
    detail.appendChild(section('About', about));

    if (it.options.length) {
      var opts = state.opts[it.key] = state.opts[it.key] || {};
      var ctr = [];
      it.options.forEach(function (o) {
        var sel = el('select', { 'aria-label': o.label });
        o.choices.forEach(function (c) { sel.appendChild(el('option', { value: c[0], text: c[1] })); });
        sel.value = opts[o.name] || o.default;
        sel.addEventListener('change', function () { opts[o.name] = sel.value; loadPreview(it); });
        ctr.push(el('div', { 'class': 'bl-opt' }, [el('span', { text: o.label }), sel]));
      });
      ctr.push(el('p', { 'class': 'field-hint', text: 'Try the layout options. They are only for previewing here.' }));
      detail.appendChild(section('Try the options', ctr));
    }

    var fl = el('ul', {});
    it.fields.forEach(function (f) { fl.appendChild(el('li', { text: f.label + ' — ' + (TYPE_NAMES[f.type] || f.type) })); });
    detail.appendChild(section('What editors fill in', [it.fields.length ? fl : el('p', { text: 'Nothing: layout options only.' })]));

    var us = [];
    if (it.used.length) {
      var ul = el('ul', {});
      it.used.forEach(function (u) { ul.appendChild(el('li', {}, [el('a', { href: 'builder.php?page=' + encodeURIComponent(u.key) + '&lang=en', text: u.label })])); });
      us.push(ul);
    } else {
      us.push(el('p', { text: 'Not used on any page yet.' }));
    }
    if (it.ref) us.push(el('p', { 'class': 'field-hint', text: 'Shows a block from Reusable blocks. Edit that block once and every page follows.' }));
    detail.appendChild(section('Used on', us));
  }

  function select(key, focus) {
    var it = byKey[key]; if (!it) return;
    state.key = key;
    try { history.replaceState(null, '', '#' + key); } catch (e) {}
    Array.prototype.forEach.call(listEl.children, function (li) {
      var on = li.getAttribute('data-key') === key;
      li.setAttribute('aria-selected', String(on));
      if (on) { li.scrollIntoView({ block: 'nearest' }); if (focus) li.focus(); }
    });
    $('bl-title').textContent = '';
    $('bl-title').appendChild(el('span', { text: it.label }));
    renderDetail(it);
    loadPreview(it);
  }

  // --- controls ----------------------------------------------------------------------------
  function seg(id, attr, apply) {
    $(id).addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      Array.prototype.forEach.call($(id).children, function (x) { x.setAttribute('aria-pressed', String(x === b)); });
      apply(b.getAttribute(attr));
    });
  }
  seg('bl-dev', 'data-w', function (v) { state.w = parseInt(v, 10); try { sessionStorage.setItem('bl-w', v); } catch (e) {} fit(); });
  seg('bl-len', 'data-len', function (v) { state.len = v; if (state.key) loadPreview(byKey[state.key]); });
  Array.prototype.forEach.call($('bl-dev').children, function (b) { b.setAttribute('aria-pressed', String(parseInt(b.getAttribute('data-w'), 10) === state.w)); });

  qEl.addEventListener('input', function () { state.q = qEl.value; renderList(); });
  document.addEventListener('keydown', function (e) {
    var tag = (e.target.tagName || '').toLowerCase();
    if (e.key === '/' && tag !== 'input' && tag !== 'select' && tag !== 'textarea') { e.preventDefault(); qEl.focus(); qEl.select(); return; }
    if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && (tag === 'input' ? e.target === qEl : tag !== 'select' && tag !== 'textarea')) {
      var vis = visible(); if (!vis.length) return;
      var i = vis.findIndex(function (v) { return v.key === state.key; });
      i = e.key === 'ArrowDown' ? Math.min(vis.length - 1, i + 1) : Math.max(0, i - 1);
      e.preventDefault(); select(vis[i].key, tag !== 'input');
    }
    if (e.key === 'Escape' && e.target === qEl) { qEl.value = ''; state.q = ''; renderList(); }
  });

  renderChips();
  var start = (location.hash || '').replace('#', '');
  if (!byKey[start]) start = items.length ? items[0].key : null;
  state.key = start;
  renderList();
  if (start) select(start, false);
  else note.textContent = 'No blocks yet.';
})();
</script>

<?php require __DIR__ . '/includes/layout-footer.php'; ?>
