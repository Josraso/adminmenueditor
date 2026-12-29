{* ---- Editar ---- *}
<div class="modal fade" id="ame-modal-edit" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Editar menú</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="ame-edit-id">
        <div class="form-group"><label>Nombre</label><div id="ame-edit-names"></div></div>
        <div class="form-group">
          <label for="ame-edit-icon">Icono (Material Icons)</label>
          <input type="text" class="form-control" id="ame-edit-icon" list="ame-icons" placeholder="p. ej. dashboard">
        </div>
        <div class="form-group">
          <label for="ame-edit-parent">Menú padre</label>
          <select id="ame-edit-parent" class="form-control custom-select">
            {foreach from=$ame_parents item=p}<option value="{$p.id_tab}">{$p.label|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="form-check mb-3">
          <input type="checkbox" class="form-check-input" id="ame-edit-active">
          <label class="form-check-label" for="ame-edit-active">Visible en el menú</label>
        </div>
        <hr>
        <div class="ame-advanced">
          <p class="text-muted small">Solo editable en menús creados con el editor:</p>
          <div class="form-group">
            <label for="ame-edit-class">class_name (controlador legacy)</label>
            <input type="text" class="form-control" id="ame-edit-class">
          </div>
          <div class="form-group">
            <label for="ame-edit-route">route_name (página Symfony)</label>
            <input type="text" class="form-control" id="ame-edit-route">
          </div>
          <div class="form-group">
            <label for="ame-edit-external">URL externa</label>
            <input type="text" class="form-control" id="ame-edit-external" placeholder="https://...">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-primary" id="ame-edit-save">Guardar</button>
      </div>
    </div>
  </div>
</div>

{* ---- Añadir ---- *}
<div class="modal fade" id="ame-modal-add" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Añadir menú</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label for="ame-add-type">Tipo</label>
          <select id="ame-add-type" class="form-control custom-select">
            <option value="group">Contenedor / grupo desplegable</option>
            <option value="legacy">Página de un controlador legacy (AdminXxx)</option>
            <option value="route">Página Symfony (route_name)</option>
            <option value="url">Enlace externo (URL)</option>
          </select>
        </div>
        <div class="form-group">
          <label for="ame-add-parent">Menú padre</label>
          <select id="ame-add-parent" class="form-control custom-select">
            {foreach from=$ame_parents item=p}<option value="{$p.id_tab}">{$p.label|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="form-group"><label>Nombre</label><div id="ame-add-names"></div></div>
        <div class="form-group">
          <label for="ame-add-icon">Icono</label>
          <input type="text" class="form-control" id="ame-add-icon" list="ame-icons" placeholder="p. ej. bolt">
        </div>
        <div class="form-check mb-3">
          <input type="checkbox" class="form-check-input" id="ame-add-active" checked>
          <label class="form-check-label" for="ame-add-active">Visible en el menú</label>
        </div>
        <div class="form-group" id="ame-add-field-legacy" style="display:none">
          <label for="ame-add-class">class_name</label>
          <input type="text" class="form-control" id="ame-add-class" placeholder="AdminCustomers, AdminMiModulo...">
        </div>
        <div class="form-group" id="ame-add-field-route" style="display:none">
          <label for="ame-add-route">route_name</label>
          <input type="text" class="form-control" id="ame-add-route" placeholder="admin_customers_index, ruta_de_tu_modulo...">
        </div>
        <div class="form-group" id="ame-add-field-url" style="display:none">
          <label for="ame-add-url">URL externa</label>
          <input type="text" class="form-control" id="ame-add-url" placeholder="https://...">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-primary" id="ame-add-save">Añadir</button>
      </div>
    </div>
  </div>
</div>