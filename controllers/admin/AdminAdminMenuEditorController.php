<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminAdminMenuEditorController extends ModuleAdminController
{
    public function __construct()
    {
        // Garantiza que el controlador encuentre el módulo aunque venga sin &module=
        if (!Tools::getValue('module')) {
            $_GET['module'] = 'adminmenueditor';
        }
        $this->bootstrap = true;
        parent::__construct();
        $this->meta_title = 'Editor de menús';
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addJqueryUI('ui.sortable');
        $this->addCSS($this->module->getPathUri() . 'views/css/admin.css');
        $this->addJS($this->module->getPathUri() . 'views/js/admin.js');
    }

    public function initContent()
    {
        parent::initContent();

        $idLang = (int) $this->context->language->id;

        Media::addJsDef([
            'ameUrl' => $this->context->link->getAdminLink('AdminAdminMenuEditor', true, [], ['module' => 'adminmenueditor']),
            'ameLanguages' => Language::getLanguages(false),
            'ameModuleName' => $this->module->name,
            'ameExternalLinks' => $this->module->getExternalLinks(),
        ]);

        $this->context->smarty->assign([
            'ame_tree' => $this->getTree($idLang),
            'ame_parents' => $this->getFlatParents($idLang),
            'ame_icons' => $this->getIconSuggestions(),
        ]);

        $this->setTemplate('module:adminmenueditor/views/templates/admin/editor.tpl');
    }

    /* ============ Envoltorios de despacho AJAX (compatibles 8 y 9) ============ */

    public function ajaxProcessSaveTree() { $this->doSaveTree(); }
    public function displayAjaxSaveTree() { $this->doSaveTree(); }
    public function ajaxProcessSaveTab() { $this->doSaveTab(); }
    public function displayAjaxSaveTab() { $this->doSaveTab(); }
    public function ajaxProcessAddTab() { $this->doAddTab(); }
    public function displayAjaxAddTab() { $this->doAddTab(); }
    public function ajaxProcessDeleteTab() { $this->doDeleteTab(); }
    public function displayAjaxDeleteTab() { $this->doDeleteTab(); }
    public function ajaxProcessResetAll() { $this->doResetAll(); }
    public function displayAjaxResetAll() { $this->doResetAll(); }

    /* ============================ Lógica AJAX ============================ */

    private function doSaveTree()
    {
        $payload = json_decode((string) Tools::getValue('tree', '[]'), true);
        if (!is_array($payload)) {
            $this->jsonError('Datos no válidos.');
        }

        foreach ($payload as $row) {
            $idTab = (int) ($row['id_tab'] ?? 0);
            $idParent = (int) ($row['id_parent'] ?? 0);
            if ($idTab && $this->createsCycle($idTab, $idParent)) {
                $this->jsonError('No puedes mover un menú dentro de sí mismo o de sus hijos.');
            }
        }

        foreach ($payload as $row) {
            Db::getInstance()->execute('
                UPDATE `' . _DB_PREFIX_ . 'tab`
                SET id_parent = ' . (int) ($row['id_parent'] ?? 0) . ',
                    position = ' . (((int) ($row['position'] ?? 0)) + 1) . '
                WHERE id_tab = ' . (int) ($row['id_tab'] ?? 0)
            );
        }

        $this->jsonOk();
    }

    private function doSaveTab()
    {
        $tab = new Tab((int) Tools::getValue('id_tab'));
        if (!Validate::isLoadedObject($tab)) {
            $this->jsonError('Menú no encontrado.');
        }

        $names = Tools::getValue('names');
        if (is_array($names)) {
            foreach ($names as $idLang => $value) {
                $idLang = (int) $idLang;
                $value = trim((string) $value);
                Db::getInstance()->execute(
                    'DELETE FROM `' . _DB_PREFIX_ . 'tab_lang` WHERE id_tab = ' . (int) $tab->id . ' AND id_lang = ' . $idLang
                );
                if ($value !== '') {
                    Db::getInstance()->execute(
                        'INSERT INTO `' . _DB_PREFIX_ . 'tab_lang` (id_tab, id_lang, name)
                         VALUES (' . (int) $tab->id . ', ' . $idLang . ', \'' . pSQL($value) . '\')'
                    );
                }
            }
        }

        $tab->icon = pSQL((string) Tools::getValue('icon', $tab->icon));
        $tab->active = (int) Tools::getValue('active', $tab->active);

        $idParentOld = (int) $tab->id_parent;
        $idParentNew = (int) Tools::getValue('id_parent', $tab->id_parent);
        if ($idParentNew !== $idParentOld) {
            if ($this->createsCycle((int) $tab->id, $idParentNew)) {
                $this->jsonError('Movimiento no permitido.');
            }
            $tab->id_parent = $idParentNew;
            $tab->position = (int) Db::getInstance()->getValue(
                'SELECT IFNULL(MAX(position), 0) + 1 FROM `' . _DB_PREFIX_ . 'tab` WHERE id_parent = ' . $idParentNew
            );
        }

        if ($tab->module === $this->module->name) {
            $tab->class_name = pSQL((string) Tools::getValue('class_name', $tab->class_name));
            $tab->route_name = pSQL((string) Tools::getValue('route_name', $tab->route_name));

            $external = trim((string) Tools::getValue('external_url', ''));
            if ($external !== '') {
                if (!filter_var($external, FILTER_VALIDATE_URL)) {
                    $this->jsonError('La URL externa no es válida.');
                }
                $this->module->saveExternalLink($tab->class_name, $external);
            }
        }

        if (!$tab->update()) {
            $this->jsonError('No se pudo guardar.');
        }

        if ($idParentNew !== $idParentOld) {
            $this->module->normalizePositions($idParentOld);
            $this->module->normalizePositions($idParentNew);
        }

        $this->jsonOk();
    }

    private function doAddTab()
    {
        $names = [];
        foreach ((array) Tools::getValue('names', []) as $idLang => $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                $names[(int) $idLang] = $value;
            }
        }
        if (!$names) {
            $this->jsonError('Escribe al menos un nombre.');
        }

        $type = (string) Tools::getValue('type', 'group');
        $idParent = (int) Tools::getValue('id_parent', 0);

        $tab = new Tab();
        $tab->module = $this->module->name;
        $tab->active = (int) Tools::getValue('active', 1);
        $tab->icon = pSQL((string) Tools::getValue('icon', ''));
        $tab->id_parent = $idParent;
        $tab->name = $names;
        $tab->position = (int) Db::getInstance()->getValue(
            'SELECT IFNULL(MAX(position), 0) + 1 FROM `' . _DB_PREFIX_ . 'tab` WHERE id_parent = ' . $idParent
        );

        switch ($type) {
            case 'legacy':
                $tab->class_name = preg_replace('/[^A-Za-z0-9_]/', '', (string) Tools::getValue('class_name'));
                if ($tab->class_name === '') {
                    $this->jsonError('Indica el class_name del controlador.');
                }
                break;
            case 'route':
                $tab->route_name = pSQL((string) Tools::getValue('route_name'));
                if ($tab->route_name === '') {
                    $this->jsonError('Indica el route_name.');
                }
                $tab->class_name = 'AdminAmeRoute' . Tools::strtoupper(Tools::passwdGen(6));
                break;
            case 'url':
                $url = trim((string) Tools::getValue('external_url'));
                if (!filter_var($url, FILTER_VALIDATE_URL)) {
                    $this->jsonError('URL no válida.');
                }
                $tab->class_name = 'AmeLink' . Tools::strtoupper(Tools::passwdGen(6));
                $this->module->saveExternalLink($tab->class_name, $url);
                break;
            default:
                $tab->class_name = 'AdminAmeGroup' . Tools::strtoupper(Tools::passwdGen(6));
        }

        if (!$tab->add()) {
            $this->jsonError('No se pudo crear el menú.');
        }

        $this->module->grantAccess((int) $tab->id, 1);
        $this->jsonOk(['id_tab' => (int) $tab->id]);
    }

    private function doDeleteTab()
    {
        $tab = new Tab((int) Tools::getValue('id_tab'));
        if (!Validate::isLoadedObject($tab)) {
            $this->jsonError('Menú no encontrado.');
        }
        if ($tab->module !== $this->module->name) {
            $this->jsonError('Solo se pueden eliminar menús creados con el editor. Para el resto usa "Visible = no".');
        }

        $idParent = (int) $tab->id_parent;
        $idTab = (int) $tab->id;

        if (!$tab->delete()) {
            $this->jsonError('No se pudo eliminar.');
        }
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'access` WHERE id_tab = ' . $idTab);
        $this->module->normalizePositions($idParent);

        $this->jsonOk();
    }

    private function doResetAll()
    {
        $this->module->restoreBackup(false);
        $this->jsonOk();
    }

    /* ============================ Helpers ============================ */

    private function getTree($idLang)
    {
        $names = [];
        foreach ((array) Db::getInstance()->executeS('SELECT id_tab, id_lang, name FROM `' . _DB_PREFIX_ . 'tab_lang`') as $row) {
            $names[(int) $row['id_tab']][(int) $row['id_lang']] = $row['name'];
        }

        $byParent = [];
        foreach ((array) Db::getInstance()->executeS('
            SELECT t.id_tab, t.id_parent, t.position, t.class_name, t.route_name, t.module, t.active, t.icon, tl.name
            FROM `' . _DB_PREFIX_ . 'tab` t
            LEFT JOIN `' . _DB_PREFIX_ . 'tab_lang` tl ON tl.id_tab = t.id_tab AND tl.id_lang = ' . (int) $idLang . '
            ORDER BY t.id_parent ASC, t.position ASC, t.id_tab ASC
        ') as $t) {
            $t['id_tab'] = (int) $t['id_tab'];
            $t['id_parent'] = (int) $t['id_parent'];
            $t['names_json'] = json_encode(isset($names[$t['id_tab']]) ? $names[$t['id_tab']] : []);
            $t['editable'] = ($t['module'] === $this->module->name);
            $byParent[$t['id_parent']][] = $t;
        }

        $build = null;
        $build = function ($idParent, $depth) use (&$build, $byParent) {
            $out = [];
            if ($depth > 4) {
                return $out;
            }
            foreach ($byParent[$idParent] ?? [] as $t) {
                $t['children'] = $build($t['id_tab'], $depth + 1);
                $out[] = $t;
            }

            return $out;
        };

        return $build(0, 0);
    }

    private function getFlatParents($idLang)
    {
        $out = [['id_tab' => 0, 'label' => '— Nivel superior (raíz) —']];
        $walk = null;
        $walk = function ($items, $depth) use (&$walk, &$out) {
            foreach ($items as $item) {
                $label = ($item['name'] !== '' && $item['name'] !== null) ? $item['name'] : $item['class_name'];
                $out[] = ['id_tab' => $item['id_tab'], 'label' => str_repeat('— ', $depth) . $label];
                $walk($item['children'], $depth + 1);
            }
        };
        $walk($this->getTree($idLang), 1);

        return $out;
    }

    private function createsCycle($idTab, $idParent)
    {
        $seen = [];
        $current = (int) $idParent;
        while ($current > 0 && !isset($seen[$current])) {
            if ($current === (int) $idTab) {
                return true;
            }
            $seen[$current] = true;
            $current = (int) Db::getInstance()->getValue(
                'SELECT id_parent FROM `' . _DB_PREFIX_ . 'tab` WHERE id_tab = ' . $current
            );
        }

        return false;
    }

    private function getIconSuggestions()
    {
        return ['dashboard', 'shopping_cart', 'store', 'groups', 'person', 'settings', 'tune', 'build',
            'local_shipping', 'payments', 'receipt_long', 'analytics', 'percent', 'inventory_2', 'category',
            'extension', 'public', 'language', 'link', 'bolt', 'star', 'verified', 'security', 'support_agent',
            'help', 'mail', 'campaign', 'list_alt', 'view_list', 'edit', 'apps', 'widgets', 'layers',
            'schedule', 'event', 'attach_money', 'credit_card', 'account_balance', 'cloud', 'code', 'folder', 'menu'];
    }

    private function jsonOk(array $extra = [])
    {
        header('Content-Type: application/json');
        echo json_encode(array_merge(['success' => true], $extra));
        exit;
    }

    private function jsonError($message)
    {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $message]);
        exit;
    }
}