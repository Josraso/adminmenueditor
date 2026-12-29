<link rel="stylesheet" href="{$ame_css|escape:'html':'UTF-8'}">

<div class="panel" id="ame-editor">
  <div class="panel-heading"><i class="icon-list"></i> Editor de menús</div>

  <div class="alert alert-info">
    <p><strong>Arrastra</strong> un menú para cambiarlo de sitio, o suéltalo en el centro de otro para meterlo dentro. El ojo lo muestra u oculta y el lápiz cambia su nombre e icono.</p>
    <p>Los cambios se guardan al momento, valen para todos los empleados y se pueden deshacer. La barra lateral se actualiza al recargar la página.</p>
  </div>

  <div id="ame-message"></div>

  <div class="ame-toolbar">
    <button type="button" class="btn btn-primary" data-ame="add"><i class="icon-plus"></i> Añadir menú</button>
    <button type="button" class="btn btn-default" data-ame="undo"><i class="icon-undo"></i> Deshacer</button>
    <button type="button" class="btn btn-default" data-ame="reload"><i class="icon-refresh"></i> Recargar para ver la barra</button>
    <input type="search" class="form-control" id="ame-search" placeholder="Buscar un menú…" aria-label="Buscar un menú">
  </div>

  <div id="ame-add"></div>
  <div id="ame-tree"></div>
</div>

<div class="panel" id="ame-copies-panel">
  <div class="panel-heading"><i class="icon-archive"></i> Copias, exportar e importar</div>
  <p>Antes de cada cambio se guarda una copia. Se conservan las 30 últimas y siempre la original.</p>
  <div id="ame-copies"></div>
  <div class="panel-footer">
    <button type="button" class="btn btn-default" data-ame="export"><i class="icon-download"></i> Exportar menú</button>
    <button type="button" class="btn btn-default" data-ame="import"><i class="icon-upload"></i> Importar menú</button>
    <input type="file" id="ame-file" accept=".json,application/json" style="display:none">
  </div>
</div>

<script type="application/json" id="ame-data">{$ame_json nofilter}</script>
<script src="{$ame_js|escape:'html':'UTF-8'}"></script>
