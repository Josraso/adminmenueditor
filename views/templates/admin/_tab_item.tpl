<li class="ame-item"
    data-id="{$item.id_tab}"
    data-class="{$item.class_name|escape:'html':'UTF-8'}"
    data-route="{$item.route_name|escape:'html':'UTF-8'}"
    data-module="{$item.module|escape:'html':'UTF-8'}"
    data-active="{$item.active}"
    data-icon="{$item.icon|escape:'html':'UTF-8'}"
    data-names="{$item.names_json|escape:'html':'UTF-8'}">

  <div class="ame-row">
    <span class="ame-handle" title="Arrastra para mover"><i class="material-icons">drag_indicator</i></span>
    <i class="material-icons ame-icon">{if $item.icon}{$item.icon|escape:'html':'UTF-8'}{else}link_off{/if}</i>
    <span class="ame-name">{if $item.name}{$item.name|escape:'html':'UTF-8'}{else}{$item.class_name|escape:'html':'UTF-8'}{/if}</span>
    {if $item.route_name}<code class="ame-code">route: {$item.route_name|escape:'html':'UTF-8'}</code>{/if}
    {if !$item.active}<span class="badge badge-secondary">oculto</span>{/if}

    <span class="ame-actions">
      <button type="button" class="btn btn-outline-secondary btn-sm ame-edit" title="Editar"><i class="material-icons">edit</i></button>
      {if $item.editable}
        <button type="button" class="btn btn-outline-danger btn-sm ame-delete" title="Eliminar"><i class="material-icons">delete</i></button>
      {/if}
    </span>
  </div>

  <ul class="ame-list" data-parent="{$item.id_tab}">
    {foreach from=$item.children item=child}
      {include file="module:adminmenueditor/views/templates/admin/_tab_item.tpl" item=$child}
    {/foreach}
  </ul>
</li>