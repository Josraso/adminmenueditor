 $(function () {
  var URL = window.ameUrl;
  var LANGS = window.ameLanguages || [];
  var EXT = window.ameExternalLinks || {};

  function parse(res) { return typeof res === 'string' ? JSON.parse(res) : res; }

  function toast(msg, ok) {
    var $t = $('#ame-toast');
    if (!$t.length) { $t = $('<div id="ame-toast"></div>').appendTo('body'); }
    $t.removeClass('ok ko').addClass(ok ? 'ok' : 'ko').text(msg)
      .stop(true, true).fadeIn(150).delay(2200).fadeOut(400);
  }

  function setDirty(d) {
    $('#ame-save').prop('disabled', !d);
    $('#ame-status').text(d ? 'Cambios sin guardar' : '');
  }

  /* ---------- drag & drop ---------- */
  $('#ame-tree ul.ame-list').sortable({
    connectWith: '#ame-tree ul.ame-list',
    items: '> li.ame-item',
    handle: '.ame-handle',
    placeholder: 'ame-placeholder',
    cursor: 'move',
    tolerance: 'pointer',
    start: function (e, ui) { ui.item.addClass('ame-dragging'); },
    stop: function (e, ui) {
      ui.item.removeClass('ame-dragging');
      var $target = ui.item.closest('.ame-list');
      if (ui.item.find('.ame-list').has($target).length) {
        $(this).sortable('cancel'); // no soltar dentro de su propio subárbol
        return;
      }
      setDirty(true);
    }
  });
  $('#ame-tree').disableSelection();

  function collect() {
    var out = [];
    $('#ame-tree .ame-list').each(function () {
      var parent = parseInt($(this).attr('data-parent'), 10) || 0;
      $(this).children('li.ame-item').each(function (i) {
        out.push({ id_tab: parseInt($(this).attr('data-id'), 10), id_parent: parent, position: i });
      });
    });
    return out;
  }

  $('#ame-save').on('click', function () {
    $.post(URL + '&ajax=1&action=saveTree', { tree: JSON.stringify(collect()) })
      .done(function (res) {
        var r = parse(res);
        if (r.success) { toast('Orden guardado.', true); setDirty(false); }
        else { toast(r.error || 'Error', false); }
      })
      .fail(function () { toast('Error de comunicación.', false); });
  });

  /* ---------- nombres multiidioma ---------- */
  function buildNameInputs($container, names) {
    $container.empty();
    LANGS.forEach(function (l) {
      var $input = $('<input type="text" class="form-control ame-name-input">')
        .attr('data-lang', l.id_lang).val(names[l.id_lang] || '');
      $container.append(
        $('<div class="ame-lang-row"></div>')
          .append($('<span class="ame-lang"></span>').text(l.iso_code))
          .append($input)
      );
    });
  }

  function collectNames(selector) {
    var names = {};
    $(selector).each(function () { names[$(this).data('lang')] = $(this).val(); });
    return names;
  }

  /* ---------- editar ---------- */
  $('#ame-tree').on('click', '.ame-edit', function () {
    var $li = $(this).closest('.ame-item');
    var names = {};
    try { names = JSON.parse($li.attr('data-names') || '{}'); } catch (e) {}

    buildNameInputs($('#ame-edit-names'), names);

    var cls = $li.attr('data-class') || '';
    var isOurs = $li.attr('data-module') === window.ameModuleName;

    $('#ame-edit-id').val($li.attr('data-id'));
    $('#ame-edit-icon').val($li.attr('data-icon') || '');
    $('#ame-edit-active').prop('checked', $li.attr('data-active') === '1');
    $('#ame-edit-parent').val($li.closest('.ame-list').attr('data-parent'));
    $('#ame-edit-class').val(cls);
    $('#ame-edit-route').val($li.attr('data-route') || '');
    $('#ame-edit-external').val(EXT[cls] || '');

    $('#ame-modal-edit .ame-advanced input').prop('disabled', !isOurs);
    $('#ame-modal-edit').modal('show');
  });

  $('#ame-edit-save').on('click', function () {
    $.post(URL + '&ajax=1&action=saveTab', {
      id_tab: $('#ame-edit-id').val(),
      names: collectNames('#ame-edit-names .ame-name-input'),
      icon: $('#ame-edit-icon').val(),
      active: $('#ame-edit-active').is(':checked') ? 1 : 0,
      id_parent: $('#ame-edit-parent').val(),
      class_name: $('#ame-edit-class').val(),
      route_name: $('#ame-edit-route').val(),
      external_url: $('#ame-edit-external').val()
    }).done(function (res) {
      var r = parse(res);
      if (r.success) { $('#ame-modal-edit').modal('hide'); location.reload(); }
      else { toast(r.error || 'Error', false); }
    });
  });

  /* ---------- eliminar ---------- */
  $('#ame-tree').on('click', '.ame-delete', function () {
    if (!window.confirm('¿Eliminar este menú?')) { return; }
    $.post(URL + '&ajax=1&action=deleteTab', { id_tab: $(this).closest('.ame-item').attr('data-id') })
      .done(function (res) {
        var r = parse(res);
        if (r.success) { location.reload(); }
        else { toast(r.error || 'Error', false); }
      });
  });

  /* ---------- añadir ---------- */
  $('#ame-add').on('click', function () {
    buildNameInputs($('#ame-add-names'), {});
    $('#ame-add-type').val('group').trigger('change');
    $('#ame-modal-add').modal('show');
  });

  $('#ame-add-type').on('change', function () {
    var t = $(this).val();
    $('#ame-add-field-legacy').toggle(t === 'legacy');
    $('#ame-add-field-route').toggle(t === 'route');
    $('#ame-add-field-url').toggle(t === 'url');
  });

  $('#ame-add-save').on('click', function () {
    $.post(URL + '&ajax=1&action=addTab', {
      type: $('#ame-add-type').val(),
      id_parent: $('#ame-add-parent').val(),
      names: collectNames('#ame-add-names .ame-name-input'),
      icon: $('#ame-add-icon').val(),
      active: $('#ame-add-active').is(':checked') ? 1 : 0,
      class_name: $('#ame-add-class').val(),
      route_name: $('#ame-add-route').val(),
      external_url: $('#ame-add-url').val()
    }).done(function (res) {
      var r = parse(res);
      if (r.success) { $('#ame-modal-add').modal('hide'); location.reload(); }
      else { toast(r.error || 'Error', false); }
    });
  });

  /* ---------- restaurar ---------- */
  $('#ame-reset').on('click', function () {
    if (!window.confirm('Se restaurarán posiciones, visibilidad e iconos originales, y se eliminarán los menús añadidos con el editor. ¿Continuar?')) { return; }
    $.post(URL + '&ajax=1&action=resetAll')
      .done(function (res) {
        var r = parse(res);
        if (r.success) { location.reload(); }
        else { toast(r.error || 'Error', false); }
      });
  });
});