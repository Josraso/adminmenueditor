<?php
/**
 * Editor de menús del back-office.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/AdminmenueditorUpdater.php';
require_once dirname(__FILE__) . '/classes/AdminmenueditorMenu.php';

class Adminmenueditor extends Module
{
    /** Módulo que edita los mismos menús: no pueden funcionar los dos a la vez */
    const RIVAL = 'josrafavoritos';

    /** Pestaña que creaba la 1.0.0 */
    const OLD_TAB = 'AdminAdminMenuEditor';

    /** @var AdminmenueditorMenu|null */
    protected $menu;

    public function __construct()
    {
        $this->name = 'adminmenueditor';
        $this->tab = 'administration';
        $this->version = '1.1.0';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => '9.99.99');

        parent::__construct();

        $this->displayName = 'Editor de menús del admin';
        $this->description = 'Reordena, renombra, oculta y añade menús de la barra lateral del back-office.';
        $this->confirmUninstall = 'Se restaurarán los menús originales y se eliminarán los creados con el editor. ¿Continuar?';
    }

    /* ------------------------------------------------------------------ */
    /* Instalación                                                         */
    /* ------------------------------------------------------------------ */

    public function install()
    {
        return parent::install()
            && $this->ensureSetup()
            && $this->getUpdater()->registerHooks();
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();

        try {
            $this->getMenu()->uninstall();
        } catch (Exception $e) {
            $this->_errors[] = 'No se han podido restaurar los menús originales: ' . $e->getMessage();

            return false;
        }

        Configuration::deleteByName('AME_EXTERNAL_LINKS');
        Configuration::deleteByName('ADMINMENUEDITOR_UPD_TS');
        Configuration::deleteByName('ADMINMENUEDITOR_UPD_INFO');
        Configuration::deleteByName('ADMINMENUEDITOR_UPD_SU');
        Configuration::deleteByName('ADMINMENUEDITOR_UPD_LT');

        return parent::uninstall();
    }

    /**
     * Deja lista la tabla, el hook del menú y la copia original. Se llama al instalar, al
     * actualizar y al abrir la configuración (por si los archivos se subieron por FTP).
     */
    public function ensureSetup()
    {
        if (!$this->isRegisteredInHook('displayAdminNavBarBeforeEnd') && !$this->registerHook('displayAdminNavBarBeforeEnd')) {
            return false;
        }

        // Restos de la 1.0.0
        $oldTab = (int) Tab::getIdFromClassName(self::OLD_TAB);
        if ($oldTab) {
            $tab = new Tab($oldTab);
            $tab->delete();
        }
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'tab_ame_backup`');

        return $this->getMenu()->setup();
    }

    /** Desactivado, nadie traduce los enlaces propios: se esconden para que no den error */
    public function disable($force_all = false)
    {
        $result = parent::disable($force_all);
        if ($result) {
            $this->getMenu()->setLinksEnabled(false);
        }

        return $result;
    }

    public function enable($force_all = false)
    {
        $result = parent::enable($force_all);
        if ($result) {
            $this->getMenu()->setLinksEnabled(true);
        }

        return $result;
    }

    public function getUpdater()
    {
        return new AdminmenueditorUpdater($this);
    }

    public function getMenu()
    {
        if ($this->menu === null) {
            $this->menu = new AdminmenueditorMenu();
        }

        return $this->menu;
    }

    /* ------------------------------------------------------------------ */
    /* Hooks                                                               */
    /* ------------------------------------------------------------------ */

    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();

        try {
            // Al actualizar las traducciones, PrestaShop pisa los nombres de los menús
            $this->getMenu()->reapplyNames();
        } catch (Exception $e) {
            // El back-office nunca debe fallar por esto
        }
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /** Pone su dirección de verdad a los menús que son enlaces */
    public function hookDisplayAdminNavBarBeforeEnd($params)
    {
        $map = $this->getMenu()->getLinkTargets();
        if (!$map) {
            return '';
        }
        $json = json_encode($map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if ($json === false) {
            return '';
        }

        return '<script>(function (map) {
            function run() {
                document.querySelectorAll(\'a[href*="controller=AmeLink"]\').forEach(function (a) {
                    var m = /[?&]controller=(AmeLink[A-Za-z0-9]+)/.exec(a.getAttribute("href") || "");
                    var t = m && map[m[1]];
                    if (!t) { return; }
                    if (!t.url) {
                        var li = a.closest("li");
                        if (li && li.id.slice(-m[1].length) === m[1]) { li.style.display = "none"; }
                        return;
                    }
                    a.setAttribute("href", t.url);
                    var own = a.closest("li");
                    if (t.blank && own && own.id.slice(-m[1].length) === m[1]) {
                        a.setAttribute("target", "_blank");
                        a.setAttribute("rel", "noopener");
                    }
                });
            }
            run();
            document.addEventListener("DOMContentLoaded", run);
        })(' . $json . ');</script>';
    }

    /* ------------------------------------------------------------------ */
    /* Configuración                                                       */
    /* ------------------------------------------------------------------ */

    public function getContent()
    {
        if (Tools::getValue('ame_action')) {
            $this->processAjax((string) Tools::getValue('ame_action'));
        }

        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        if ($this->hasRival()) {
            $output .= $this->displayError($this->rivalText());
            $form = '';
        } elseif (!$this->ensureSetup()) {
            $output .= $this->displayError('No se ha podido preparar el módulo en la base de datos: ' . Db::getInstance()->getMsgError());
            $form = '';
        } else {
            $form = $this->renderEditor();
        }

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $form
            : $output . $form . $panel;
    }

    protected function hasRival()
    {
        return Module::isInstalled(self::RIVAL) && Module::isEnabled(self::RIVAL);
    }

    protected function rivalText()
    {
        return 'El editor de menús no funciona mientras el módulo josrafavoritos esté activo, porque los dos cambian los mismos menús. '
            . 'Para usar este, desactiva antes josrafavoritos en Módulos > Gestor de módulos.';
    }

    /** Dirección de la configuración que admite GET y POST en cada versión */
    public function getModuleUrl(array $extra = array())
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            return $this->context->link->getAdminLink('AdminModules', true, array_merge(array(
                'route' => 'admin_module_configure_action',
                'module_name' => $this->name,
            ), $extra));
        }

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_)
            . '/index.php?controller=AdminModules&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules')
            . ($extra ? '&' . http_build_query($extra) : '');
    }

    protected function renderEditor()
    {
        $languages = array();
        foreach (Language::getLanguages(false) as $lang) {
            $languages[] = array('iso' => $lang['iso_code'], 'name' => $lang['name']);
        }
        $data = array(
            'url' => $this->getModuleUrl(),
            'languages' => $languages,
            'icons' => AdminmenueditorMenu::getIcons(),
            'state' => $this->getMenu()->getEditorData(),
        );

        $path = $this->getPathUri() . 'views/';
        $this->context->smarty->assign(array(
            'ame_json' => json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP),
            'ame_css' => $path . 'css/admin.css?v=' . $this->version,
            'ame_js' => $path . 'js/admin.js?v=' . $this->version,
        ));

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . $this->name . '/views/templates/admin/editor.tpl');
    }

    protected function processAjax($action)
    {
        $response = array('ok' => true);
        try {
            if ($this->hasRival()) {
                throw new Exception($this->rivalText());
            }
            if (!$this->active) {
                throw new Exception('El módulo está desactivado: actívalo para cambiar los menús.');
            }
            $payload = json_decode((string) Tools::getValue('ame_data', '{}'), true);
            if (!is_array($payload)) {
                throw new Exception('Los datos han llegado incompletos al servidor. Recarga la página y vuelve a probar.');
            }
            $menu = $this->getMenu();
            switch ($action) {
                case 'order':
                    $menu->saveOrder($payload);
                    break;
                case 'toggle':
                    $menu->toggle($payload);
                    break;
                case 'save':
                    $menu->saveTab($payload);
                    break;
                case 'add':
                    $menu->addTab($payload);
                    break;
                case 'delete':
                    $menu->deleteTab($payload);
                    break;
                case 'undo':
                    $menu->undo();
                    break;
                case 'restore':
                    $menu->restoreCopy($payload);
                    break;
                case 'import':
                    $response['message'] = $menu->import($payload);
                    break;
                case 'export':
                    $response['export'] = $menu->export();
                    break;
                default:
                    throw new Exception('Acción desconocida: ' . $action . '.');
            }
            $response['state'] = $menu->getEditorData();
        } catch (Exception $e) {
            $response = array('ok' => false, 'error' => $e->getMessage());
        } catch (Throwable $e) {
            $response = array('ok' => false, 'error' => 'Fallo interno: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ').');
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($response);
        exit;
    }
}
