<div class="row justify-content-center">
  <div class="col-lg-10">
    <div class="panel">
      <div class="panel-heading">
        <i class="material-icons">low_priority</i> Editor de menús del back-office
      </div>

      <div class="alert alert-info">
        <strong>Arrastra</strong> los menús con el asa (&#9776;) para reordenarlos o meterlos dentro de otro menú y pulsa <strong>Guardar orden</strong>.
        Los cambios afectan a la barra lateral de todos los empleados (los permisos por perfil se gestionan en Parámetros avanzados &gt; Equipo &gt; Perfiles).
      </div>

      <div class="ame-toolbar">
        <button type="button" class="btn btn-primary" id="ame-add"><i class="material-icons">add</i> Añadir menú</button>
        <button type="button" class="btn btn-success" id="ame-save" disabled><i class="material-icons">save</i> Guardar orden</button>
        <button type="button" class="btn btn-outline-secondary" id="ame-reset"><i class="material-icons">restore</i> Restaurar original</button>
        <span class="ame-status" id="ame-status"></span>
      </div>

      <div id="ame-tree">
        <ul class="ame-list ame-root" data-parent="0">
          {foreach from=$ame_tree item=item}
            {include file="module:adminmenueditor/views/templates/admin/_tab_item.tpl" item=$item}
          {/foreach}
        </ul>
      </div>
    </div>
  </div>
</div>

<datalist id="ame-icons">
  {foreach from=$ame_icons item=ic}<option value="{$ic|escape:'html':'UTF-8'}"></option>{/foreach}
</datalist>

{include file="module:adminmenueditor/views/templates/admin/_modals.tpl"}