(function () {
  'use strict';

  var root = document.getElementById('ame-editor');
  var source = document.getElementById('ame-data');
  if (!root || !source) { return; }

  var config = JSON.parse(source.textContent);
  var state = config.state;
  var tree = document.getElementById('ame-tree');
  var addBox = document.getElementById('ame-add');
  var message = document.getElementById('ame-message');
  var search = document.getElementById('ame-search');
  var file = document.getElementById('ame-file');
  var dragged = null;
  var editing = null;

  /* ---------- utilidades ---------- */

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (key) {
      if (key === 'text') { node.textContent = attrs[key]; }
      else if (key === 'on') { Object.keys(attrs.on).forEach(function (ev) { node.addEventListener(ev, attrs.on[ev]); }); }
      else if (attrs[key] === true) { node.setAttribute(key, ''); }
      else if (attrs[key] !== false && attrs[key] !== null && attrs[key] !== undefined) { node.setAttribute(key, attrs[key]); }
    });
    (children || []).forEach(function (child) { if (child) { node.appendChild(child); } });
    return node;
  }

  function icon(name) { return el('i', { 'class': 'material-icons', 'aria-hidden': 'true', text: name }); }

  function button(iconClass, title, handler, danger) {
    return el('button', {
      type: 'button', 'class': 'btn btn-xs ' + (danger ? 'btn-danger' : 'btn-default'), title: title, 'aria-label': title,
      on: { click: function (e) { e.stopPropagation(); handler(); } }
    }, [el('i', { 'class': iconClass })]);
  }

  function say(text, type) {
    message.innerHTML = '';
    if (!text) { return; }
    message.appendChild(el('div', { 'class': 'alert alert-' + (type || 'success'), role: type === 'danger' ? 'alert' : 'status', text: text }));
    if (type === 'danger') { message.scrollIntoView({ block: 'nearest' }); }
  }

  function childrenOf(parent) { return state.tabs.filter(function (t) { return t.parent === parent; }); }

  function find(id) { return state.tabs.filter(function (t) { return t.id === id; })[0]; }

  function isInside(id, container) {
    while (id) {
      if (id === container) { return true; }
      var tab = find(id);
      id = tab ? tab.parent : 0;
    }
    return false;
  }

  function send(action, data, done, undoLocal) {
    root.classList.add('ame-busy');
    var body = new URLSearchParams();
    body.append('ame_action', action);
    body.append('ame_data', JSON.stringify(data || {}));
    fetch(config.url, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (res) {
        return res.text().then(function (text) {
          try { return JSON.parse(text); } catch (e) {
            throw new Error('El servidor no ha respondido como se esperaba (código ' + res.status + '). Puede que tu sesión haya caducado: recarga la página y entra otra vez.');
          }
        });
      }, function () { throw new Error('No se ha podido contactar con el servidor. Comprueba tu conexión y vuelve a probar.'); })
      .then(function (res) {
        if (!res.ok) { throw new Error(res.error); }
        if (res.state) { state = res.state; }
        root.classList.remove('ame-busy');
        done(res);
      })
      .catch(function (error) {
        root.classList.remove('ame-busy');
        if (undoLocal) { undoLocal(); }
        say(error.message, 'danger');
        render();
      });
  }

  function change(action, data, text) {
    send(action, data, function (res) {
      editing = null;
      addBox.innerHTML = '';
      say(res.message || text);
      render();
    });
  }

  /* ---------- árbol ---------- */

  function describeLink(link) {
    if (!link) { return ''; }
    if (link.type !== 'page') { return link.value; }
    var page = state.pages.filter(function (p) { return p.class === link.value; })[0];
    return page ? page.name : link.value + ' (ya no existe)';
  }

  function renderItem(tab, depth) {
    var kids = childrenOf(tab.id);
    var notes = [];
    if (!tab.active) { notes.push('oculto'); }
    if (tab.custom) { notes.push(tab.group ? 'grupo tuyo' : 'enlace tuyo a ' + describeLink(tab.link)); }
    if (depth >= 3) { notes.push('no sale en la barra: es una pestaña dentro de la página'); }

    var row = el('div', { 'class': 'ame-row' + (depth === 0 && !tab.icon ? ' ame-section' : ''), draggable: 'true' }, [
      icon('drag_indicator'),
      tab.icon ? icon(tab.icon) : null,
      el('span', { 'class': 'ame-name', text: tab.name, title: tab.class }),
      notes.length ? el('span', { 'class': 'ame-note', text: notes.join(' · ') }) : null,
      el('span', { 'class': 'ame-actions' }, [
        button('icon-arrow-up', 'Subir', function () { step(tab, -1); }),
        button('icon-arrow-down', 'Bajar', function () { step(tab, 1); }),
        button(tab.active ? 'icon-eye' : 'icon-eye-slash', tab.active ? 'Ocultar' : 'Mostrar', function () {
          change('toggle', { id: tab.id }, tab.active ? '«' + tab.name + '» ya no se ve en el menú.' : '«' + tab.name + '» vuelve a verse en el menú.');
        }),
        button('icon-pencil', 'Editar', function () { editing = editing === tab.id ? null : tab.id; render(); }),
        tab.custom ? button('icon-trash', 'Eliminar', function () {
          if (window.confirm('¿Eliminar «' + tab.name + '»?' + (kids.length ? ' Los menús que tiene dentro no se borran: vuelven a su sitio.' : ''))) {
            change('delete', { id: tab.id }, '«' + tab.name + '» eliminado.');
          }
        }, true) : null
      ])
    ]);
    bindDrag(row, tab);

    var item = el('li', { 'class': 'ame-item' + (tab.active ? '' : ' ame-off'), 'data-id': tab.id }, [row]);
    if (editing === tab.id) { item.appendChild(form(tab)); }
    if (kids.length) { item.appendChild(el('ul', {}, kids.map(function (k) { return renderItem(k, depth + 1); }))); }
    return item;
  }

  function render() {
    tree.innerHTML = '';
    tree.appendChild(el('ul', {}, childrenOf(0).map(function (t) { return renderItem(t, 0); })));
    root.querySelector('[data-ame="undo"]').disabled = !state.copies.some(function (c) { return !c.original; });
    renderCopies();
    filter();
  }

  function plain(text) { return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }

  function filter() {
    var query = plain(search.value.trim());
    var visible = {};
    var hits = {};
    if (query) {
      state.tabs.forEach(function (tab) {
        if (plain(tab.name + ' ' + tab.class).indexOf(query) === -1) { return; }
        hits[tab.id] = true;
        for (var t = tab; t; t = find(t.parent)) { visible[t.id] = true; }
      });
    }
    tree.querySelectorAll('.ame-item').forEach(function (item) {
      var id = item.getAttribute('data-id');
      item.classList.toggle('ame-hidden', !!query && !visible[id]);
      item.classList.toggle('ame-hit', !!hits[id]);
    });
  }

  /* ---------- mover ---------- */

  function place(tab, target, where) {
    var before = state.tabs;
    var tabs = before.filter(function (t) { return t.id !== tab.id; });
    var moved = Object.assign({}, tab, { parent: where === 'inside' ? target.id : target.parent });
    if (where === 'inside') { tabs.push(moved); }
    else { tabs.splice(tabs.indexOf(target) + (where === 'after' ? 1 : 0), 0, moved); }
    state.tabs = tabs;
    render();
    send('order', { order: tabs.map(function (t) { return { id: t.id, parent: t.parent }; }) }, function () {
      say('«' + tab.name + '» movido.');
      render();
    }, function () { state.tabs = before; });
  }

  function step(tab, delta) {
    var siblings = childrenOf(tab.parent);
    var target = siblings[siblings.indexOf(tab) + delta];
    if (target) { place(tab, target, delta < 0 ? 'before' : 'after'); }
  }

  function zone(row, event) {
    var box = row.getBoundingClientRect();
    var y = (event.clientY - box.top) / box.height;
    return y < 0.3 ? 'before' : (y > 0.7 ? 'after' : 'inside');
  }

  function clearMarks() {
    tree.querySelectorAll('.ame-before, .ame-after, .ame-inside').forEach(function (r) {
      r.classList.remove('ame-before', 'ame-after', 'ame-inside');
    });
  }

  function bindDrag(row, tab) {
    row.addEventListener('dragstart', function (e) {
      dragged = tab;
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', String(tab.id));
      row.parentNode.classList.add('ame-dragging');
    });
    row.addEventListener('dragend', function () {
      dragged = null;
      clearMarks();
      row.parentNode.classList.remove('ame-dragging');
    });
    row.addEventListener('dragover', function (e) {
      if (!dragged || isInside(tab.id, dragged.id)) { return; }
      e.preventDefault();
      clearMarks();
      row.classList.add('ame-' + zone(row, e));
    });
    row.addEventListener('drop', function (e) {
      if (!dragged || isInside(tab.id, dragged.id)) { return; }
      e.preventDefault();
      var moving = dragged;
      dragged = null;
      place(moving, tab, zone(row, e));
    });
  }

  /* ---------- formulario de añadir y editar ---------- */

  function group(label, control, help) {
    return el('div', { 'class': 'form-group' }, [el('label', { text: label }), control, help ? el('p', { 'class': 'help-block', text: help }) : null]);
  }

  function select(options, value) {
    var node = el('select', { 'class': 'form-control' }, options.map(function (o) { return el('option', { value: o[0], text: o[1] }); }));
    if (value !== undefined && value !== null) { node.value = String(value); }
    return node;
  }

  function parentOptions(tab) {
    var out = [[0, 'Nivel superior']];
    (function walk(parent, depth) {
      childrenOf(parent).forEach(function (t) {
        if (tab && t.id === tab.id) { return; }
        if (!t.custom || t.group) { out.push([t.id, new Array(depth + 2).join('— ') + t.name]); }
        walk(t.id, depth + 1);
      });
    })(0, 0);
    return out;
  }

  function pageOptions() {
    var visible = [];
    var hidden = [];
    state.pages.forEach(function (p) {
      (p.hidden ? hidden : visible).push([p.class, (p.path ? p.path + ' › ' : '') + p.name + (p.hidden ? ' (' + p.class + ')' : '')]);
    });
    function sort(a, b) { return a[1].localeCompare(b[1]); }
    return { visible: visible, hidden: hidden.sort(sort) };
  }

  function pageSelect(value) {
    var pages = pageOptions();
    var node = el('select', { 'class': 'form-control' }, [
      el('option', { value: '', text: 'Elige una página…' }),
      el('optgroup', { label: 'Páginas del menú' }, pages.visible.map(function (o) { return el('option', { value: o[0], text: o[1] }); })),
      el('optgroup', { label: 'Páginas que no salen en el menú' }, pages.hidden.map(function (o) { return el('option', { value: o[0], text: o[1] }); }))
    ]);
    node.value = value || '';
    return node;
  }

  function iconPicker(value) {
    var input = el('input', { type: 'text', 'class': 'form-control', maxlength: 32, placeholder: 'Sin icono' });
    input.value = value || '';
    var grid = el('div', { 'class': 'ame-icons' }, config.icons.map(function (name) {
      return el('button', { type: 'button', title: name, 'aria-label': name, 'data-icon': name, on: { click: function () {
        input.value = input.value === name ? '' : name;
        mark();
      } } }, [icon(name)]);
    }));
    function mark() {
      grid.querySelectorAll('button').forEach(function (b) { b.classList.toggle('ame-on', b.getAttribute('data-icon') === input.value.trim()); });
    }
    input.addEventListener('input', mark);
    mark();
    return { node: el('div', {}, [input, grid]), input: input };
  }

  function form(tab) {
    var isLink = tab ? tab.custom && !tab.group : true;
    var link = (tab && tab.link) || { type: 'page', value: '', blank: false };

    var names = config.languages.map(function (l) {
      var input = el('input', { type: 'text', 'class': 'form-control', maxlength: 128, 'aria-label': 'Nombre en ' + l.name });
      input.value = (tab && tab.names[l.iso]) || '';
      return { iso: l.iso, input: input };
    });
    var nameBox = el('div', {}, names.map(function (n) {
      return el('div', { 'class': 'ame-lang' }, [config.languages.length > 1 ? el('span', { text: n.iso }) : null, n.input]);
    }));

    var type = select(tab
      ? [['page', 'Una página de esta tienda'], ['url', 'Una dirección de internet'], ['route', 'Una ruta de Symfony (avanzado)']]
      : [['page', 'Una página de esta tienda'], ['url', 'Una dirección de internet'], ['group', 'Nada: es un grupo para meter otros menús dentro'], ['route', 'Una ruta de Symfony (avanzado)']], link.type);
    var page = pageSelect(link.type === 'page' ? link.value : '');
    var url = el('input', { type: 'url', 'class': 'form-control', placeholder: 'https://…' });
    url.value = link.type === 'url' ? link.value : '';
    var route = el('input', { type: 'text', 'class': 'form-control', placeholder: 'admin_customers_index' });
    route.value = link.type === 'route' ? link.value : '';
    var blank = el('input', { type: 'checkbox' });
    blank.checked = !!link.blank;

    var pageGroup = group('Página', page);
    var urlGroup = group('Dirección', url);
    var routeGroup = group('Nombre de la ruta', route);
    var blankGroup = el('div', { 'class': 'checkbox form-group' }, [el('label', {}, [blank, document.createTextNode(' Abrir en una pestaña nueva')])]);
    function showType() {
      pageGroup.style.display = type.value === 'page' ? '' : 'none';
      urlGroup.style.display = type.value === 'url' ? '' : 'none';
      routeGroup.style.display = type.value === 'route' ? '' : 'none';
      blankGroup.style.display = type.value === 'group' ? 'none' : '';
    }
    type.addEventListener('change', showType);
    showType();

    var parent = select(parentOptions(tab), tab ? tab.parent : 0);
    var picker = iconPicker(tab ? tab.icon : '');
    var active = el('input', { type: 'checkbox' });
    active.checked = tab ? tab.active : true;

    function save() {
      var data = { names: {}, icon: picker.input.value.trim(), active: active.checked, parent: parseInt(parent.value, 10) || 0 };
      names.forEach(function (n) { data.names[n.iso] = n.input.value; });
      if (isLink) {
        data.link = { type: type.value, value: type.value === 'page' ? page.value : (type.value === 'url' ? url.value : route.value), blank: blank.checked };
      }
      if (tab) {
        data.id = tab.id;
        change('save', data, 'Menú guardado.');
      } else {
        data.type = type.value === 'group' ? 'group' : 'link';
        change('add', data, 'Menú añadido.');
      }
    }

    return el('div', { 'class': 'ame-form' }, [
      group('Nombre', nameBox, config.languages.length > 1 ? 'Si dejas un idioma vacío, se usa el nombre del idioma principal.' : ''),
      isLink ? group('A dónde lleva', type) : null,
      isLink ? pageGroup : null,
      isLink ? urlGroup : null,
      isLink ? routeGroup : null,
      isLink ? blankGroup : null,
      group('Dentro de', parent),
      group('Icono', picker.node, 'En el nivel superior, un grupo sale como título de sección, sin icono.'),
      el('div', { 'class': 'checkbox form-group' }, [el('label', {}, [active, document.createTextNode(' Se ve en el menú')])]),
      el('button', { type: 'button', 'class': 'btn btn-primary', text: tab ? 'Guardar' : 'Añadir', on: { click: save } }),
      document.createTextNode(' '),
      el('button', { type: 'button', 'class': 'btn btn-default', text: 'Cancelar', on: { click: function () { editing = null; addBox.innerHTML = ''; render(); } } })
    ]);
  }

  /* ---------- copias ---------- */

  function renderCopies() {
    var box = document.getElementById('ame-copies');
    box.innerHTML = '';
    box.appendChild(el('table', { 'class': 'table' }, [
      el('thead', {}, [el('tr', {}, [el('th', { text: 'Fecha' }), el('th', { text: 'Copia' }), el('th', {})])]),
      el('tbody', {}, state.copies.map(function (copy) {
        return el('tr', {}, [
          el('td', { text: copy.date }),
          el('td', { text: copy.original ? 'Menús originales' : copy.label }),
          el('td', { 'class': 'text-right' }, [el('button', { type: 'button', 'class': 'btn btn-default btn-xs', text: 'Restaurar', on: { click: function () {
            var question = copy.original
              ? '¿Volver a los menús originales? Se quitarán los que has creado y tus cambios de nombre, sitio e icono.'
              : '¿Dejar los menús como estaban el ' + copy.date + '?';
            if (window.confirm(question)) { change('restore', { id: copy.id }, 'Menús restaurados.'); }
          } } })])
        ]);
      }))
    ]));
  }

  function download(data) {
    var link = el('a', {
      href: URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' })),
      download: 'menu-' + String(data.date || '').slice(0, 10) + '.json'
    });
    document.body.appendChild(link);
    link.click();
    link.remove();
  }

  file.addEventListener('change', function () {
    var chosen = file.files[0];
    file.value = '';
    if (!chosen) { return; }
    var reader = new FileReader();
    reader.onload = function () {
      var data;
      try { data = JSON.parse(reader.result); } catch (e) { say('«' + chosen.name + '» no es un menú exportado con este módulo.', 'danger'); return; }
      if (window.confirm('¿Cambiar los menús de esta tienda por los de «' + chosen.name + '»? Se guarda una copia antes.')) { change('import', data, 'Menú importado.'); }
    };
    reader.onerror = function () { say('No se ha podido leer «' + chosen.name + '».', 'danger'); };
    reader.readAsText(chosen);
  });

  /* ---------- botones ---------- */

  var actions = {
    add: function () {
      if (addBox.firstChild) { addBox.innerHTML = ''; return; }
      addBox.appendChild(form(null));
      addBox.querySelector('input').focus();
    },
    undo: function () { change('undo', {}, 'Último cambio deshecho.'); },
    reload: function () { window.location.reload(); },
    export: function () { send('export', {}, function (res) { download(res.export); say('Menú exportado.'); }); },
    import: function () { file.click(); }
  };
  document.querySelectorAll('[data-ame]').forEach(function (b) {
    b.addEventListener('click', function () { actions[b.getAttribute('data-ame')](); });
  });
  search.addEventListener('input', filter);

  render();
})();
