<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminMenuEditor extends Module
{
    const TAB_CLASS = 'AdminAdminMenuEditor';
    const BACKUP_TABLE = 'tab_ame_backup';
    const CFG_LINKS = 'AME_EXTERNAL_LINKS';

    public function __construct()
    {
        $this->name = 'adminmenueditor';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'Tu nombre';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];

        parent::__construct();

        $this->displayName = 'Editor de menús del admin';
        $this->description = 'Reordena, renombra, oculta y añade menús de la barra lateral del back-office (estilo PrestaShop 1.6).';
        $this->confirmUninstall = 'Se restaurarán los menús originales y se eliminarán los creados con el editor. ¿Continuar?';
    }

    public function install()
    {
        return parent::install()
            && $this->createBackupTable()
            && $this->installTab()
            && $this->registerHook('displayAdminNavBarBeforeEnd');
    }

    public function uninstall()
    {
        $this->restoreBackup(true);
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::BACKUP_TABLE . '`');
        Configuration::deleteByName(self::CFG_LINKS);

        return parent::uninstall();
    }

    public function getContent()
    {
        Tools::redirectAdmin(
            $this->context->link->getAdminLink(self::TAB_CLASS, true, [], ['module' => $this->name])
        );
    }

    private function installTab()
    {
        $tab = new Tab();
        $tab->class_name = self::TAB_CLASS;
        $tab->module = $this->name;
        $tab->icon = 'edit';
        $tab->id_parent = (int) Tab::getIdFromClassName('AdminAdvancedParameters');
        $tab->position = (int) Db::getInstance()->getValue(
            'SELECT IFNULL(MAX(position), 0) + 1 FROM `' . _DB_PREFIX_ . 'tab` WHERE id_parent = ' . (int) $tab->id_parent
        );
        $tab->name = [];
        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[(int) $lang['id_lang']] = 'Editor de menús';
        }

        if (!$tab->add()) {
            return false;
        }

        return $this->grantAccess((int) $tab->id, 1);
    }

    public function grantAccess($idTab, $idProfile = 1)
    {
        if (Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'access` WHERE id_profile = ' . (int) $idProfile . ' AND id_tab = ' . (int) $idTab
        )) {
            return true;
        }

        return Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'access` (`id_profile`, `id_tab`, `view`, `add`, `edit`, `delete`)
             VALUES (' . (int) $idProfile . ', ' . (int) $idTab . ', 1, 1, 1, 1)'
        );
    }

    private function createBackupTable()
    {
        if (!Db::getInstance()->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::BACKUP_TABLE . '` (
                `id_tab` INT UNSIGNED NOT NULL,
                `id_parent` INT UNSIGNED NOT NULL DEFAULT 0,
                `position` INT UNSIGNED NOT NULL DEFAULT 0,
                `active` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `icon` VARCHAR(255) DEFAULT NULL,
                PRIMARY KEY (`id_tab`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4
        ')) {
            return false;
        }

        return Db::getInstance()->execute('
            INSERT IGNORE INTO `' . _DB_PREFIX_ . self::BACKUP_TABLE . '` (`id_tab`, `id_parent`, `position`, `active`, `icon`)
            SELECT `id_tab`, `id_parent`, `position`, `active`, `icon` FROM `' . _DB_PREFIX_ . 'tab`
        ');
    }

    public function restoreBackup($removeEditorTab = false)
    {
        $sql = 'SELECT id_tab FROM `' . _DB_PREFIX_ . 'tab` WHERE `module` = \'' . pSQL($this->name) . '\'';
        if (!$removeEditorTab) {
            $sql .= ' AND `class_name` != \'' . pSQL(self::TAB_CLASS) . '\'';
        }
        foreach ((array) Db::getInstance()->executeS($sql) as $row) {
            $tab = new Tab((int) $row['id_tab']);
            if (Validate::isLoadedObject($tab)) {
                $tab->delete();
            }
        }
        Configuration::deleteByName(self::CFG_LINKS);

        if ($this->backupTableExists()) {
            Db::getInstance()->execute('
                UPDATE `' . _DB_PREFIX_ . 'tab` t
                INNER JOIN `' . _DB_PREFIX_ . self::BACKUP_TABLE . '` b ON b.`id_tab` = t.`id_tab`
                SET t.`id_parent` = b.`id_parent`, t.`position` = b.`position`,
                    t.`active` = b.`active`, t.`icon` = b.`icon`
            ');
        }

        foreach ((array) Db::getInstance()->executeS('SELECT DISTINCT id_parent FROM `' . _DB_PREFIX_ . 'tab`') as $row) {
            $this->normalizePositions((int) $row['id_parent']);
        }

        return true;
    }

    public function normalizePositions($idParent)
    {
        $rows = Db::getInstance()->executeS('
            SELECT id_tab FROM `' . _DB_PREFIX_ . 'tab`
            WHERE id_parent = ' . (int) $idParent . '
            ORDER BY position ASC, id_tab ASC
        ');
        $i = 1;
        foreach ((array) $rows as $row) {
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'tab` SET position = ' . ($i++) . ' WHERE id_tab = ' . (int) $row['id_tab']
            );
        }
    }

    private function backupTableExists()
    {
        return (bool) Db::getInstance()->getValue(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = '" . pSQL(_DB_NAME_) . "'
             AND table_name = '" . pSQL(_DB_PREFIX_ . self::BACKUP_TABLE) . "'"
        );
    }

    public function saveExternalLink($className, $url)
    {
        $map = $this->getExternalLinks();
        $map[$className] = $url;
        Configuration::updateValue(self::CFG_LINKS, json_encode($map));
    }

    public function getExternalLinks()
    {
        $map = json_decode((string) Configuration::get(self::CFG_LINKS), true);

        return is_array($map) ? $map : [];
    }

    public function hookDisplayAdminNavBarBeforeEnd()
    {
        $links = $this->getExternalLinks();
        if (!$links) {
            return '';
        }

        return '<script>
        document.addEventListener("DOMContentLoaded", function () {
            var map = ' . json_encode($links) . ';
            document.querySelectorAll(\'a[href*="controller="]\').forEach(function (a) {
                var href = a.getAttribute("href") || "";
                Object.keys(map).forEach(function (cls) {
                    if (href.indexOf("controller=" + cls) !== -1) {
                        a.setAttribute("href", map[cls]);
                    }
                });
            });
        });
        </script>';
    }
}