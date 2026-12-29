<?php
/**
 * Lee y cambia los menús del back-office (tabla tab), con copias y enlaces propios.
 *
 * Los menús creados aquí se llaman AmeGroup… (contenedores) y AmeLink… (enlaces). No llevan
 * módulo asignado: si lo llevaran, PrestaShop escondería los grupos, y todo lo que
 * tienen dentro, al desactivar este módulo.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminmenueditorMenu
{
    const TABLE = 'ame_backup';
    const CFG_LINKS = 'AME_LINKS';
    const CFG_NAMES = 'AME_NAMES';
    const FORMAT = 'adminmenueditor';
    const KEEP_COPIES = 30;

    /** Pantalla desde la que se llega a este editor: no se puede esconder */
    const MODULES_TAB = 'AdminModulesSf';

    /** @var bool|null */
    protected $hasEnabled;

    /* ------------------------------------------------------------------ */
    /* Preparación                                                         */
    /* ------------------------------------------------------------------ */

    public function setup()
    {
        $ok = Db::getInstance()->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
                `id_backup` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `original` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `label` VARCHAR(255) NOT NULL DEFAULT \'\',
                `date_add` DATETIME NOT NULL,
                `data` LONGTEXT NOT NULL,
                PRIMARY KEY (`id_backup`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8
        ');

        return $ok && $this->syncOriginal();
    }

    /**
     * Guarda cómo eran los menús al instalar y le va sumando los de módulos instalados después.
     */
    protected function syncOriginal()
    {
        $state = $this->getState();
        $original = $this->getOriginal();
        if ($original === null) {
            return $this->insertCopy('Original', $this->snapshot($state, true), true);
        }

        $known = array();
        foreach ($original['items'] as $item) {
            $known[Tools::strtolower($item['class'])] = true;
        }
        $added = false;
        $snapshot = $this->snapshot($state, true);
        foreach ($snapshot['items'] as $item) {
            if (!$item['custom'] && !isset($known[Tools::strtolower($item['class'])])) {
                $original['items'][] = $item;
                $added = true;
            }
        }

        return !$added || Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE . '` SET `data` = \'' . pSQL(json_encode($original), true) . '\' WHERE `original` = 1'
        );
    }

    /**
     * Al desinstalar: menús originales, sin los propios, y sin rastro en la base de datos.
     */
    public function uninstall()
    {
        $original = $this->getOriginal();
        if ($original !== null) {
            $this->applyData($original, true);
        }
        // Por si no había copia original o quedó alguno suelto
        foreach ((array) Db::getInstance()->executeS('SELECT `id_tab`, `class_name` FROM `' . _DB_PREFIX_ . 'tab` WHERE `class_name` LIKE \'Ame%\'') as $row) {
            if (self::isOurs($row['class_name'])) {
                $this->removeTab((int) $row['id_tab'], $row['class_name']);
            }
        }
        Configuration::deleteByName(self::CFG_LINKS);
        Configuration::deleteByName(self::CFG_NAMES);
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    public function setLinksEnabled($enabled)
    {
        if ($this->hasEnabledColumn()) {
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'tab` SET `enabled` = ' . ($enabled ? 1 : 0) . ' WHERE `class_name` LIKE \'AmeLink%\''
            );
        }
    }

    /** La columna enabled no existe en las primeras 1.7 */
    protected function hasEnabledColumn()
    {
        if ($this->hasEnabled === null) {
            $this->hasEnabled = (bool) Db::getInstance()->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'tab` LIKE \'enabled\'');
        }

        return $this->hasEnabled;
    }

    /* ------------------------------------------------------------------ */
    /* Lectura                                                             */
    /* ------------------------------------------------------------------ */

    public static function isOurs($className)
    {
        return (bool) preg_match('/^Ame(Group|Link)[A-Za-z0-9]+$/', (string) $className);
    }

    protected static function isGroup($className)
    {
        return (bool) preg_match('/^AmeGroup[A-Za-z0-9]+$/', (string) $className);
    }

    /**
     * Menús que cuelgan del nivel superior, por id y en orden. Los ocultos de PrestaShop
     * (padre -1) no entran: ni se enseñan ni se tocan.
     */
    protected function getState()
    {
        $byParent = array();
        $rows = Db::getInstance()->executeS('
            SELECT * FROM `' . _DB_PREFIX_ . 'tab`
            WHERE `id_parent` >= 0
            ORDER BY `position` ASC, `id_tab` ASC
        ', true, false);
        foreach ((array) $rows as $row) {
            $byParent[(int) $row['id_parent']][] = $row;
        }

        $state = array();
        $queue = array(0);
        while ($queue) {
            $parent = array_shift($queue);
            if (!isset($byParent[$parent])) {
                continue;
            }
            $position = 0;
            foreach ($byParent[$parent] as $row) {
                $id = (int) $row['id_tab'];
                if (isset($state[$id])) {
                    continue;
                }
                $state[$id] = array(
                    'id' => $id,
                    'parent' => $parent,
                    'position' => ++$position,
                    'active' => (int) $row['active'],
                    'icon' => (string) $row['icon'],
                    'class' => (string) $row['class_name'],
                    'module' => (string) $row['module'],
                );
                $queue[] = $id;
            }
        }

        return $state;
    }

    /** Nombres de todos los menús: id => iso => nombre */
    protected function getNames()
    {
        $names = array();
        $rows = Db::getInstance()->executeS('
            SELECT tl.`id_tab`, tl.`name`, l.`iso_code`
            FROM `' . _DB_PREFIX_ . 'tab_lang` tl
            INNER JOIN `' . _DB_PREFIX_ . 'lang` l ON l.`id_lang` = tl.`id_lang`
        ', true, false);
        foreach ((array) $rows as $row) {
            $names[(int) $row['id_tab']][$row['iso_code']] = (string) $row['name'];
        }

        return $names;
    }

    /** Todo lo que necesita la pantalla del editor */
    public function getEditorData()
    {
        $state = $this->getState();
        $names = $this->getNames();
        $links = $this->readConfig(self::CFG_LINKS);
        $iso = Context::getContext()->language->iso_code;

        $tabs = array();
        $parents = array();
        foreach ($state as $id => $tab) {
            $parents[$tab['parent']] = true;
            $own = isset($names[$id]) ? $names[$id] : array();
            $tabs[] = array(
                'id' => $id,
                'parent' => $tab['parent'],
                'active' => (bool) $tab['active'],
                'icon' => $tab['icon'],
                'class' => $tab['class'],
                'module' => $tab['module'],
                'name' => $this->label($own, $iso, $tab['class']),
                'names' => (object) $own,
                'custom' => self::isOurs($tab['class']),
                'group' => self::isGroup($tab['class']),
                'link' => isset($links[$tab['class']]) ? $links[$tab['class']] : null,
            );
        }

        // Páginas a las que puede llevar un menú nuevo: las que no son contenedores
        $pages = array();
        $rows = Db::getInstance()->executeS('SELECT `id_tab`, `id_parent`, `class_name` FROM `' . _DB_PREFIX_ . 'tab`', true, false);
        foreach ((array) $rows as $row) {
            $parents[(int) $row['id_parent']] = true;
        }
        foreach ((array) $rows as $row) {
            $id = (int) $row['id_tab'];
            if (isset($parents[$id]) || self::isOurs($row['class_name'])) {
                continue;
            }
            $path = array();
            $up = isset($state[$id]) ? $state[$id]['parent'] : 0;
            while ($up && isset($state[$up])) {
                array_unshift($path, $this->label(isset($names[$up]) ? $names[$up] : array(), $iso, $state[$up]['class']));
                $up = $state[$up]['parent'];
            }
            $pages[] = array(
                'class' => $row['class_name'],
                'name' => $this->label(isset($names[$id]) ? $names[$id] : array(), $iso, $row['class_name']),
                'path' => implode(' › ', $path),
                'hidden' => !isset($state[$id]),
            );
        }

        $copies = array();
        foreach ((array) Db::getInstance()->executeS('
            SELECT `id_backup`, `original`, `label`, `date_add` FROM `' . _DB_PREFIX_ . self::TABLE . '`
            ORDER BY `original` ASC, `id_backup` DESC
        ', true, false) as $row) {
            $copies[] = array(
                'id' => (int) $row['id_backup'],
                'original' => (bool) $row['original'],
                'label' => $row['label'],
                'date' => date('d/m/Y H:i', strtotime($row['date_add'])),
            );
        }

        return array('tabs' => $tabs, 'pages' => $pages, 'copies' => $copies);
    }

    protected function label(array $names, $iso, $fallback)
    {
        if (isset($names[$iso]) && $names[$iso] !== '') {
            return $names[$iso];
        }
        foreach ($names as $name) {
            if ($name !== '') {
                return $name;
            }
        }

        return $fallback;
    }

    /* ------------------------------------------------------------------ */
    /* Cambios                                                             */
    /* ------------------------------------------------------------------ */

    /** $data['order']: lista de {id, parent} en el orden en que se ven */
    public function saveOrder(array $data)
    {
        $state = $this->getState();
        $new = $state;
        $order = isset($data['order']) && is_array($data['order']) ? $data['order'] : array();
        $seen = array();
        foreach ($order as $i => $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            if (!isset($state[$id])) {
                throw new Exception('Los menús han cambiado desde que abriste el editor (en otra pestaña o al instalar un módulo). Recarga la página.');
            }
            $seen[$id] = true;
            $new[$id]['parent'] = isset($row['parent']) ? (int) $row['parent'] : 0;
            $new[$id]['position'] = (int) $i + 1;
        }
        if (count($seen) !== count($state)) {
            throw new Exception('Los menús han cambiado desde que abriste el editor (en otra pestaña o al instalar un módulo). Recarga la página.');
        }

        $this->commit($state, $new, 'Antes de mover menús');
    }

    public function toggle(array $data)
    {
        $state = $this->getState();
        $id = $this->requireTab($state, $data);
        $new = $state;
        $new[$id]['active'] = $state[$id]['active'] ? 0 : 1;

        $this->commit($state, $new, ($state[$id]['active'] ? 'Antes de ocultar ' : 'Antes de mostrar ') . $this->nameOf($state[$id]));
    }

    public function saveTab(array $data)
    {
        $state = $this->getState();
        $id = $this->requireTab($state, $data);
        $tab = $state[$id];
        $names = $this->cleanNames(isset($data['names']) ? $data['names'] : array());
        $link = $this->isLink($tab['class']) ? $this->cleanLink(isset($data['link']) ? $data['link'] : null) : null;

        $new = $state;
        $new[$id]['icon'] = $this->cleanIcon(isset($data['icon']) ? $data['icon'] : '');
        $new[$id]['active'] = empty($data['active']) ? 0 : 1;
        $parent = isset($data['parent']) ? (int) $data['parent'] : $tab['parent'];
        if ($parent !== $tab['parent']) {
            $new[$id]['parent'] = $parent;
            $new[$id]['position'] = PHP_INT_MAX;
        }

        $this->commit($state, $new, 'Antes de editar ' . $this->nameOf($tab));

        if (!self::isOurs($tab['class'])) {
            $this->rememberNames($tab['class'], $id, $names);
        }
        $this->writeNames($id, $names);
        if ($link !== null) {
            $links = $this->readConfig(self::CFG_LINKS);
            $links[$tab['class']] = $link;
            $this->writeConfig(self::CFG_LINKS, $links);
        }
    }

    public function addTab(array $data)
    {
        $state = $this->getState();
        $names = $this->cleanNames(isset($data['names']) ? $data['names'] : array());
        $icon = $this->cleanIcon(isset($data['icon']) ? $data['icon'] : '');
        $parent = isset($data['parent']) ? (int) $data['parent'] : 0;
        $group = isset($data['type']) && $data['type'] === 'group';
        $link = $group ? null : $this->cleanLink(isset($data['link']) ? $data['link'] : null);
        $class = $this->newClass($group);

        $new = $state;
        $new['new'] = array(
            'id' => 'new',
            'parent' => $parent,
            'position' => PHP_INT_MAX,
            'active' => empty($data['active']) ? 0 : 1,
            'icon' => $icon,
            'class' => $class,
            'module' => '',
        );

        $this->commit($state, $new, 'Antes de añadir ' . reset($names), array('new' => $names), $link === null ? array() : array($class => $link));
    }

    public function deleteTab(array $data)
    {
        $state = $this->getState();
        $id = $this->requireTab($state, $data);
        $tab = $state[$id];
        if (!self::isOurs($tab['class'])) {
            throw new Exception('Solo se pueden eliminar los menús creados con el editor. Los de PrestaShop y los de otros módulos se pueden ocultar.');
        }

        // Lo que tenía dentro vuelve a su sitio original o, si no lo tiene, sube al padre
        $new = $state;
        unset($new[$id]);
        $home = $this->originalParents($state);
        foreach ($state as $childId => $child) {
            if ($child['parent'] === $id) {
                $target = isset($home[$childId]) ? $home[$childId] : $tab['parent'];
                if ($target === $id || ($target !== 0 && !isset($new[$target])) || $this->isInside($state, $target, $childId)) {
                    $target = $tab['parent'];
                }
                $new[$childId]['parent'] = $target;
                $new[$childId]['position'] = PHP_INT_MAX;
            }
        }

        $this->commit($state, $new, 'Antes de eliminar ' . $this->nameOf($tab));
    }

    /* ------------------------------------------------------------------ */
    /* Copias                                                              */
    /* ------------------------------------------------------------------ */

    public function undo()
    {
        $row = Db::getInstance()->getRow('
            SELECT `id_backup`, `data` FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `original` = 0 ORDER BY `id_backup` DESC
        ', false);
        if (!$row) {
            throw new Exception('No hay ningún cambio que deshacer.');
        }
        $this->applyData($this->decode($row['data']));
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_backup` = ' . (int) $row['id_backup']);
    }

    public function restoreCopy(array $data)
    {
        $id = isset($data['id']) ? (int) $data['id'] : 0;
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_backup` = ' . $id, false);
        if (!$row) {
            throw new Exception('Esa copia ya no existe. Recarga la página para ver las que hay.');
        }
        $copy = $this->decode($row['data']);
        $before = $this->snapshot($this->getState());
        $this->applyData($copy);
        $this->insertCopy($row['original'] ? 'Antes de restaurar el original' : 'Antes de restaurar una copia', $before);
    }

    public function export()
    {
        $data = $this->snapshot($this->getState());
        $data['date'] = date('Y-m-d H:i:s');

        return $data;
    }

    /** @return string resumen para el usuario */
    public function import(array $data)
    {
        if (!isset($data['format']) || $data['format'] !== self::FORMAT || empty($data['items']) || !is_array($data['items'])) {
            throw new Exception('Ese archivo no es un menú exportado con este módulo.');
        }
        $data = $this->cleanImport($data);
        $before = $this->snapshot($this->getState());
        $missing = $this->applyData($data);
        $this->insertCopy('Antes de importar un menú', $before);

        return 'Menú importado.' . ($missing
            ? ' No se han aplicado ' . $missing . ' menús del archivo porque aquí no existen (otra versión de PrestaShop o módulos sin instalar).'
            : '');
    }

    /** Un archivo importado puede traer cualquier cosa: se valida todo antes de usarlo */
    protected function cleanImport(array $data)
    {
        $items = array();
        foreach ($data['items'] as $item) {
            if (!is_array($item) || empty($item['class']) || !is_string($item['class']) || !preg_match('/^[A-Za-z0-9_\\\\]{1,64}$/', $item['class'])) {
                throw new Exception('El archivo está dañado: tiene un menú sin un nombre interno válido.');
            }
            $custom = self::isOurs($item['class']);
            $items[] = array(
                'class' => $item['class'],
                'parent' => isset($item['parent']) && is_string($item['parent']) ? $item['parent'] : '',
                'active' => empty($item['active']) ? 0 : 1,
                'icon' => $this->cleanIcon(isset($item['icon']) ? $item['icon'] : ''),
                'custom' => $custom,
                'names' => $custom ? $this->cleanNames(isset($item['names']) ? $item['names'] : array()) : array(),
                'link' => $custom && $this->isLink($item['class']) ? $this->cleanLink(isset($item['link']) ? $item['link'] : null, false) : null,
            );
        }
        $renames = array();
        foreach (isset($data['renames']) && is_array($data['renames']) ? $data['renames'] : array() as $class => $names) {
            $renames[(string) $class] = $this->cleanNames($names, false);
        }

        return array('format' => self::FORMAT, 'items' => $items, 'renames' => $renames);
    }

    /** Foto de los menús, por nombre interno para que valga en otra tienda */
    protected function snapshot(array $state, $original = false)
    {
        $names = $this->getNames();
        $links = $this->readConfig(self::CFG_LINKS);
        $items = array();
        foreach ($state as $id => $tab) {
            $custom = self::isOurs($tab['class']);
            $items[] = array(
                'class' => $tab['class'],
                'parent' => isset($state[$tab['parent']]) ? $state[$tab['parent']]['class'] : '',
                'active' => $tab['active'],
                'icon' => $tab['icon'],
                'custom' => $custom,
                // Los nombres de PrestaShop solo hacen falta en la copia original
                'names' => ($custom || $original) && isset($names[$id]) ? $names[$id] : array(),
                'link' => isset($links[$tab['class']]) ? $links[$tab['class']] : null,
            );
        }

        return array(
            'format' => self::FORMAT,
            'items' => $items,
            'renames' => $original ? array() : $this->readConfig(self::CFG_NAMES),
        );
    }

    protected function getOriginal()
    {
        $raw = Db::getInstance()->getValue('SELECT `data` FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `original` = 1', false);

        return $raw ? $this->decode($raw) : null;
    }

    protected function decode($raw)
    {
        $data = json_decode((string) $raw, true);
        if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
            throw new Exception('La copia guardada está dañada y no se puede usar.');
        }

        return $data;
    }

    protected function insertCopy($label, array $data, $original = false)
    {
        $json = json_encode($data);
        if ($json === false) {
            throw new Exception('No se ha podido guardar la copia de los menús: ' . json_last_error_msg() . '.');
        }
        $table = _DB_PREFIX_ . self::TABLE;
        $ok = Db::getInstance()->execute('
            INSERT INTO `' . $table . '` (`original`, `label`, `date_add`, `data`)
            VALUES (' . ($original ? 1 : 0) . ', \'' . pSQL(Tools::substr($label, 0, 250)) . '\', \'' . date('Y-m-d H:i:s') . '\', \'' . pSQL($json, true) . '\')
        ');
        if (!$ok) {
            throw new Exception('No se ha podido guardar la copia de los menús: ' . Db::getInstance()->getMsgError());
        }

        $old = Db::getInstance()->executeS('SELECT `id_backup` FROM `' . $table . '` WHERE `original` = 0 ORDER BY `id_backup` DESC LIMIT ' . (int) self::KEEP_COPIES . ', 100', true, false);
        foreach ((array) $old as $row) {
            Db::getInstance()->execute('DELETE FROM `' . $table . '` WHERE `id_backup` = ' . (int) $row['id_backup']);
        }

        return true;
    }

    /**
     * Deja los menús como en $data (copia, original o importación).
     *
     * @return int menús de $data que no existen en esta tienda
     */
    protected function applyData(array $data, $force = false)
    {
        $state = $this->getState();
        $byClass = array();
        foreach ($state as $id => $tab) {
            $key = Tools::strtolower($tab['class']);
            if (!isset($byClass[$key])) {
                $byClass[$key] = $id;
            }
        }

        $new = $state;
        $names = array();
        $links = array();
        $found = array();
        $missing = 0;

        // 1. Qué hay que crear
        foreach ($data['items'] as $item) {
            $key = Tools::strtolower($item['class']);
            if (self::isOurs($item['class'])) {
                if (!isset($byClass[$key])) {
                    $byClass[$key] = 'n' . count($names);
                }
                $names[$byClass[$key]] = $item['names'];
                if (!empty($item['link'])) {
                    $links[$item['class']] = $item['link'];
                }
            } elseif (!isset($byClass[$key])) {
                ++$missing;
            }
        }

        // 2. Sitio, visibilidad e icono de cada uno
        foreach ($data['items'] as $i => $item) {
            $key = Tools::strtolower($item['class']);
            if (!isset($byClass[$key])) {
                continue;
            }
            $id = $byClass[$key];
            $parentKey = Tools::strtolower($item['parent']);
            if ($parentKey === '') {
                $parent = 0;
            } elseif (isset($byClass[$parentKey])) {
                $parent = $byClass[$parentKey];
            } else {
                $parent = isset($state[$id]) ? $state[$id]['parent'] : 0;
            }
            $new[$id] = array(
                'id' => $id,
                'parent' => $parent,
                'position' => (int) $i,
                'active' => (int) $item['active'],
                'icon' => (string) $item['icon'],
                'class' => $item['class'],
                'module' => isset($state[$id]) ? $state[$id]['module'] : '',
            );
            $found[$id] = true;
        }

        // 3. Los nuestros que no están en la copia se van; los demás se quedan, detrás
        foreach ($state as $id => $tab) {
            if (isset($found[$id])) {
                continue;
            }
            if (self::isOurs($tab['class'])) {
                unset($new[$id]);
            } else {
                $new[$id]['position'] = 100000 + $tab['position'];
            }
        }
        foreach ($new as $id => $tab) {
            $parent = $tab['parent'];
            while ($parent !== 0 && !isset($new[$parent])) {
                $parent = isset($state[$parent]) ? $state[$parent]['parent'] : 0;
            }
            $new[$id]['parent'] = $parent;
        }

        if (!$force) {
            $this->validate($state, $new, true);
        }
        $this->write($state, $new, $names, $links, true);
        $this->applyRenames(isset($data['renames']) && is_array($data['renames']) ? $data['renames'] : array());

        return $missing;
    }

    /* ------------------------------------------------------------------ */
    /* Validación y escritura                                              */
    /* ------------------------------------------------------------------ */

    protected function commit(array $state, array $new, $label, array $names = array(), array $links = array())
    {
        $this->validate($state, $new);
        $this->insertCopy($label, $this->snapshot($state));
        $this->write($state, $new, $names, $links);
    }

    protected function validate(array $state, array $new, $restoring = false)
    {
        $children = array();
        foreach ($new as $id => $tab) {
            if ($tab['parent'] !== 0 && !isset($new[$tab['parent']])) {
                throw new Exception('El menú padre elegido ya no existe. Recarga la página.');
            }
            $children[$tab['parent']][] = $id;

            $seen = array();
            $up = $id;
            while ($up !== 0) {
                if (isset($seen[$up])) {
                    throw new Exception('No se puede meter un menú dentro de sí mismo ni de uno que ya está dentro de él.');
                }
                $seen[$up] = true;
                $up = $new[$up]['parent'];
            }
        }

        // PrestaShop no pinta lo que cuelga de un enlace directo del nivel superior (p. ej. Inicio)
        if (!$restoring) {
            foreach ($new as $id => $tab) {
                if (isset($children[$id]) && $this->isLink($tab['class'])) {
                    throw new Exception('«' . $this->nameOf($tab) . '» es un enlace y no puede tener menús dentro. Usa un grupo.');
                }
                if ($tab['parent'] === 0 && isset($children[$id], $state[$id]) && $state[$id]['parent'] === 0
                    && $state[$id]['icon'] !== '' && !$this->hasChildren($state, $id)) {
                    throw new Exception('«' . $this->nameOf($tab) . '» es un enlace directo: PrestaShop no enseña menús dentro de él. Ponlos en una sección o en un grupo.');
                }
            }
        }

        // Sin Módulos a la vista no habría forma de volver a este editor
        foreach ($state as $id => $tab) {
            if ($tab['class'] === self::MODULES_TAB && $this->isVisible($state, $id) && !$this->isVisible($new, $id)) {
                throw new Exception('Con este cambio desaparecería el Gestor de módulos del menú y no podrías volver a este editor. No se ha cambiado nada.');
            }
        }
    }

    /**
     * Escribe en la base de datos solo lo que cambia.
     *
     * @param array $names nombres de los menús a crear, o de los nuestros al restaurar: id => iso => nombre
     * @param array $links enlaces: nombre interno => enlace
     */
    protected function write(array $state, array $new, array $names, array $links, $replaceLinks = false)
    {
        // Una copia se deja tal cual; los iconos solo se ajustan al mover o crear
        if (!$replaceLinks) {
            $new = $this->fixIcons($state, $new);
        }

        // Crear los nuevos y cambiar su identificador provisional por el de verdad
        $ids = array();
        foreach ($new as $id => $tab) {
            if (!isset($state[$id])) {
                $ids[$id] = $this->createTab($tab, isset($names[$id]) ? $names[$id] : array());
            } elseif (isset($names[$id])) {
                $this->writeNames($id, $names[$id]);
            }
        }

        $byParent = array();
        foreach ($new as $id => $tab) {
            $tab['id'] = isset($ids[$id]) ? $ids[$id] : $id;
            $tab['parent'] = isset($ids[$tab['parent']]) ? $ids[$tab['parent']] : $tab['parent'];
            $byParent[$tab['parent']][] = $tab;
        }
        foreach ($byParent as $parent => $tabs) {
            usort($tabs, array($this, 'comparePosition'));
            foreach ($tabs as $i => $tab) {
                $ok = Db::getInstance()->execute('
                    UPDATE `' . _DB_PREFIX_ . 'tab`
                    SET `id_parent` = ' . (int) $parent . ', `position` = ' . ($i + 1) . ',
                        `active` = ' . (int) $tab['active'] . ', `icon` = \'' . pSQL($tab['icon']) . '\'
                    WHERE `id_tab` = ' . (int) $tab['id']
                );
                if (!$ok) {
                    throw new Exception('La base de datos no ha guardado el menú «' . $this->nameOf($tab) . '»: ' . Db::getInstance()->getMsgError());
                }
            }
        }

        $config = $replaceLinks ? array() : $this->readConfig(self::CFG_LINKS);
        foreach ($state as $id => $tab) {
            if (!isset($new[$id])) {
                $this->removeTab($id, $tab['class']);
                unset($config[$tab['class']]);
            }
        }
        $this->writeConfig(self::CFG_LINKS, array_merge($config, $links));
        if (method_exists('Tab', 'resetStaticCache')) {
            Tab::resetStaticCache();
        }
    }

    public function comparePosition($a, $b)
    {
        if ($a['position'] !== $b['position']) {
            return $a['position'] < $b['position'] ? -1 : 1;
        }

        return $a['id'] < $b['id'] ? -1 : 1;
    }

    /**
     * En el nivel superior, PrestaShop pinta como título de sección lo que no tiene icono, y como
     * enlace, sin nada dentro, lo que sí lo tiene. El icono se ajusta para que se vea todo.
     */
    protected function fixIcons(array $state, array $new)
    {
        $original = array();
        $data = $this->getOriginal();
        foreach ($data ? $data['items'] : array() as $item) {
            $original[$item['class']] = $item;
        }
        $children = array();
        foreach ($new as $tab) {
            $children[$tab['parent']] = true;
        }

        foreach ($new as $id => $tab) {
            $moved = !isset($state[$id]) || $state[$id]['parent'] !== $tab['parent'];
            if (self::isGroup($tab['class'])) {
                if ($tab['parent'] === 0) {
                    $new[$id]['icon'] = '';
                } elseif ($tab['icon'] === '') {
                    $new[$id]['icon'] = 'folder';
                }
            } elseif ($tab['parent'] === 0) {
                if (isset($children[$id])) {
                    $new[$id]['icon'] = $moved ? '' : $tab['icon'];
                } elseif ($tab['icon'] === '' && $moved) {
                    $new[$id]['icon'] = 'extension';
                }
            } elseif ($tab['icon'] === '' && $moved && isset($original[$tab['class']])) {
                $new[$id]['icon'] = $original[$tab['class']]['icon'];
            }
        }

        return $new;
    }

    protected function createTab(array $data, array $names)
    {
        $tab = new Tab();
        $tab->class_name = $data['class'];
        $tab->module = '';
        $tab->active = (bool) $data['active'];
        $tab->icon = $data['icon'];
        $tab->id_parent = 0;
        $tab->name = array();
        foreach ($this->fillNames($names) as $idLang => $name) {
            $tab->name[$idLang] = $name;
        }
        if (!$tab->add()) {
            throw new Exception('PrestaShop no ha podido crear el menú: ' . Db::getInstance()->getMsgError());
        }

        // PrestaShop solo da permiso al administrador y a quien lo crea: sin esto, los demás
        // empleados no verían el menú ni lo que lleve dentro
        $access = new Access();
        foreach (Profile::getProfiles((int) Configuration::get('PS_LANG_DEFAULT')) as $profile) {
            $access->updateLgcAccess((int) $profile['id_profile'], (int) $tab->id, 'view', true, false);
        }

        return (int) $tab->id;
    }

    protected function removeTab($id, $class)
    {
        $slug = 'ROLE_MOD_TAB_' . Tools::strtoupper($class) . '_';
        Db::getInstance()->execute('
            DELETE a FROM `' . _DB_PREFIX_ . 'access` a
            INNER JOIN `' . _DB_PREFIX_ . 'authorization_role` r ON r.`id_authorization_role` = a.`id_authorization_role`
            WHERE r.`slug` IN (\'' . pSQL($slug) . 'CREATE\', \'' . pSQL($slug) . 'READ\', \'' . pSQL($slug) . 'UPDATE\', \'' . pSQL($slug) . 'DELETE\')
        ');
        $tab = new Tab((int) $id);
        if (Validate::isLoadedObject($tab)) {
            $tab->delete();
        }
    }

    /* ------------------------------------------------------------------ */
    /* Nombres                                                             */
    /* ------------------------------------------------------------------ */

    /** iso => nombre, solo los rellenos */
    protected function cleanNames($names, $required = true)
    {
        $clean = array();
        foreach (is_array($names) ? $names : array() as $iso => $name) {
            $name = is_string($name) ? trim($name) : '';
            if ($name === '') {
                continue;
            }
            if (!preg_match('/^[^<>{}]+$/u', $name)) {
                throw new Exception('El nombre «' . $name . '» no vale: no puede llevar los signos < > { }.');
            }
            $max = isset(Tab::$definition['fields']['name']['size']) ? (int) Tab::$definition['fields']['name']['size'] : 64;
            if (Tools::strlen($name) > $max) {
                throw new Exception('El nombre «' . $name . '» es demasiado largo: el máximo son ' . $max . ' letras.');
            }
            $clean[(string) $iso] = $name;
        }
        if ($required && !$clean) {
            throw new Exception('Escribe el nombre del menú, al menos en un idioma.');
        }

        return $clean;
    }

    /** id_lang => nombre para todos los idiomas; donde falta, el del idioma principal o el primero */
    protected function fillNames(array $names)
    {
        $filled = array();
        $default = Language::getIsoById((int) Configuration::get('PS_LANG_DEFAULT'));
        $fallback = isset($names[$default]) ? $names[$default] : reset($names);
        foreach (Language::getLanguages(false) as $lang) {
            $filled[(int) $lang['id_lang']] = isset($names[$lang['iso_code']]) ? $names[$lang['iso_code']] : (string) $fallback;
        }

        return $filled;
    }

    protected function writeNames($id, array $names)
    {
        if (!$names) {
            return;
        }
        foreach ($this->fillNames($names) as $idLang => $name) {
            $ok = Db::getInstance()->execute('
                INSERT INTO `' . _DB_PREFIX_ . 'tab_lang` (`id_tab`, `id_lang`, `name`)
                VALUES (' . (int) $id . ', ' . (int) $idLang . ', \'' . pSQL($name) . '\')
                ON DUPLICATE KEY UPDATE `name` = VALUES(`name`)
            ');
            if (!$ok) {
                throw new Exception('La base de datos no ha guardado el nombre «' . $name . '»: ' . Db::getInstance()->getMsgError());
            }
        }
    }

    /** Apunta qué nombres de menús de PrestaShop ha cambiado el usuario */
    protected function rememberNames($class, $id, array $names)
    {
        $all = $this->getNames();
        $current = isset($all[$id]) ? $all[$id] : array();
        $original = $this->originalNames($class);
        $renames = $this->readConfig(self::CFG_NAMES);
        $mine = isset($renames[$class]) ? $renames[$class] : array();
        foreach (Language::getLanguages(false) as $lang) {
            $iso = $lang['iso_code'];
            $filled = $this->fillNames($names);
            $name = $filled[(int) $lang['id_lang']];
            if (isset($original[$iso]) && $original[$iso] === $name) {
                unset($mine[$iso]);
            } elseif (!isset($current[$iso]) || $current[$iso] !== $name) {
                $mine[$iso] = $name;
            }
        }
        if ($mine) {
            $renames[$class] = $mine;
        } else {
            unset($renames[$class]);
        }
        $this->writeConfig(self::CFG_NAMES, $renames);
    }

    protected function originalNames($class)
    {
        $original = $this->getOriginal();
        foreach ($original ? $original['items'] : array() as $item) {
            if ($item['class'] === $class) {
                return $item['names'];
            }
        }

        return array();
    }

    /** Cambia los nombres apuntados por $renames: los que ya no están vuelven al original */
    protected function applyRenames(array $renames)
    {
        $before = $this->readConfig(self::CFG_NAMES);
        $this->writeConfig(self::CFG_NAMES, $renames);
        foreach ($before as $class => $names) {
            $back = array_intersect_key($this->originalNames($class), $names);
            $this->updateNames(array($class => $back));
        }
        $this->updateNames($renames);
    }

    /** Vuelve a poner los nombres del usuario si algo los ha pisado */
    public function reapplyNames()
    {
        $this->updateNames($this->readConfig(self::CFG_NAMES));
    }

    protected function updateNames(array $renames)
    {
        if (!$renames) {
            return;
        }
        $classes = array();
        foreach (array_keys($renames) as $class) {
            $classes[] = '\'' . pSQL((string) $class) . '\'';
        }
        $rows = Db::getInstance()->executeS('
            SELECT t.`id_tab`, t.`class_name`, tl.`id_lang`, tl.`name`, l.`iso_code`
            FROM `' . _DB_PREFIX_ . 'tab` t
            INNER JOIN `' . _DB_PREFIX_ . 'tab_lang` tl ON tl.`id_tab` = t.`id_tab`
            INNER JOIN `' . _DB_PREFIX_ . 'lang` l ON l.`id_lang` = tl.`id_lang`
            WHERE t.`class_name` IN (' . implode(', ', $classes) . ')
        ', true, false);
        foreach ((array) $rows as $row) {
            if (!isset($renames[$row['class_name']][$row['iso_code']])) {
                continue;
            }
            $name = $renames[$row['class_name']][$row['iso_code']];
            if ($name !== '' && $name !== $row['name']) {
                Db::getInstance()->execute('
                    UPDATE `' . _DB_PREFIX_ . 'tab_lang` SET `name` = \'' . pSQL($name) . '\'
                    WHERE `id_tab` = ' . (int) $row['id_tab'] . ' AND `id_lang` = ' . (int) $row['id_lang']
                );
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Enlaces                                                             */
    /* ------------------------------------------------------------------ */

    protected function isLink($class)
    {
        return self::isOurs($class) && !self::isGroup($class);
    }

    protected function cleanLink($link, $checkTarget = true)
    {
        $type = is_array($link) && isset($link['type']) ? (string) $link['type'] : '';
        $value = is_array($link) && isset($link['value']) && is_string($link['value']) ? trim($link['value']) : '';
        $blank = is_array($link) && !empty($link['blank']);

        if ($type === 'url') {
            if (!preg_match('#^https?://#i', $value) || !filter_var($value, FILTER_VALIDATE_URL)) {
                throw new Exception('La dirección «' . $value . '» no es válida. Tiene que ser completa, por ejemplo https://www.midominio.com/pagina.');
            }
        } elseif ($type === 'page') {
            if (!preg_match('/^[A-Za-z0-9_\\\\]{1,64}$/', $value)) {
                throw new Exception('Elige de la lista la página a la que lleva el menú.');
            }
            if ($checkTarget && !Tab::getIdFromClassName($value)) {
                throw new Exception('La página «' . $value . '» no existe en esta tienda.');
            }
        } elseif ($type === 'route') {
            if (!preg_match('/^[A-Za-z0-9_.\-]{1,255}$/', $value)) {
                throw new Exception('Escribe el nombre de la ruta de Symfony, por ejemplo admin_customers_index.');
            }
            if ($checkTarget && $this->routeUrl($value) === '') {
                throw new Exception('La ruta «' . $value . '» no existe en esta tienda o necesita datos que un menú no puede darle.');
            }
        } else {
            throw new Exception('Elige a dónde lleva el menú.');
        }

        return array('type' => $type, 'value' => $value, 'blank' => $blank);
    }

    /**
     * Dirección de cada enlace propio, para el empleado actual. Vacía si la página ya no
     * existe o el empleado no tiene permiso para verla.
     */
    public function getLinkTargets()
    {
        $map = array();
        foreach ($this->readConfig(self::CFG_LINKS) as $class => $link) {
            $url = '';
            if ($link['type'] === 'url') {
                $url = $link['value'];
            } elseif ($link['type'] === 'route') {
                $url = $this->routeUrl($link['value']);
            } else {
                $id = (int) Tab::getIdFromClassName($link['value']);
                if ($id && Tab::checkTabRights($id)) {
                    $url = $this->pageUrl($id);
                }
            }
            $map[$class] = array('url' => $url, 'blank' => !empty($link['blank']));
        }

        return $map;
    }

    protected function pageUrl($id)
    {
        $link = Context::getContext()->link;
        try {
            $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'tab` WHERE `id_tab` = ' . (int) $id);

            return method_exists($link, 'getTabLink') ? (string) $link->getTabLink($row) : (string) $link->getAdminLink($row['class_name']);
        } catch (Exception $e) {
            return '';
        }
    }

    protected function routeUrl($route)
    {
        try {
            return (string) Context::getContext()->link->getAdminLink('AdminDashboard', true, array('route' => $route));
        } catch (Exception $e) {
            return '';
        }
    }

    /* ------------------------------------------------------------------ */
    /* Utilidades                                                          */
    /* ------------------------------------------------------------------ */

    protected function requireTab(array $state, array $data)
    {
        $id = isset($data['id']) ? (int) $data['id'] : 0;
        if (!isset($state[$id])) {
            throw new Exception('Ese menú ya no existe. Recarga la página.');
        }

        return $id;
    }

    protected function nameOf(array $tab)
    {
        $names = $this->getNames();

        return $this->label(isset($names[$tab['id']]) ? $names[$tab['id']] : array(), Context::getContext()->language->iso_code, $tab['class']);
    }

    protected function hasChildren(array $state, $id)
    {
        foreach ($state as $tab) {
            if ($tab['parent'] === $id) {
                return true;
            }
        }

        return false;
    }

    protected function isVisible(array $state, $id)
    {
        while ($id !== 0) {
            if (!isset($state[$id]) || !$state[$id]['active']) {
                return false;
            }
            $id = $state[$id]['parent'];
        }

        return true;
    }

    /** ¿Está $id dentro de $container (o es él mismo)? */
    protected function isInside(array $state, $id, $container)
    {
        while ($id !== 0 && isset($state[$id])) {
            if ($id === $container) {
                return true;
            }
            $id = $state[$id]['parent'];
        }

        return false;
    }

    /** Padre original de cada menú que lo tenga en esta tienda: id => id del padre */
    protected function originalParents(array $state)
    {
        $byClass = array();
        foreach ($state as $id => $tab) {
            $byClass[$tab['class']] = $id;
        }
        $parents = array();
        $original = $this->getOriginal();
        foreach ($original ? $original['items'] : array() as $item) {
            if (!isset($byClass[$item['class']])) {
                continue;
            }
            if ($item['parent'] === '') {
                $parents[$byClass[$item['class']]] = 0;
            } elseif (isset($byClass[$item['parent']])) {
                $parents[$byClass[$item['class']]] = $byClass[$item['parent']];
            }
        }

        return $parents;
    }

    protected function newClass($group)
    {
        do {
            $class = ($group ? 'AmeGroup' : 'AmeLink') . Tools::strtoupper(Tools::passwdGen(8, 'ALPHANUMERIC'));
        } while (Tab::getIdFromClassName($class));

        return $class;
    }

    protected function cleanIcon($icon)
    {
        $icon = is_string($icon) ? trim($icon) : '';
        if (!preg_match('/^[a-z0-9_]{0,32}$/', $icon)) {
            throw new Exception('El icono «' . $icon . '» no vale: elige uno de la lista o escribe su nombre de Material Icons, en minúsculas.');
        }

        return $icon;
    }

    /** En base64 para que Configuration no toque el contenido */
    protected function readConfig($key)
    {
        $raw = (string) Configuration::getGlobalValue($key);
        $data = $raw !== '' ? json_decode(base64_decode($raw), true) : null;

        return is_array($data) ? $data : array();
    }

    protected function writeConfig($key, array $data)
    {
        Configuration::updateGlobalValue($key, $data ? base64_encode(json_encode($data)) : '');
    }

    public static function getIcons()
    {
        return array(
            'home', 'dashboard', 'trending_up', 'shopping_basket', 'shopping_cart', 'store', 'storefront', 'account_circle', 'group', 'person',
            'chat', 'mail', 'phone', 'settings', 'settings_applications', 'tune', 'build', 'local_shipping', 'payment', 'credit_card',
            'attach_money', 'euro_symbol', 'account_balance', 'receipt', 'assessment', 'timeline', 'pie_chart', 'local_offer', 'loyalty', 'card_giftcard',
            'category', 'inventory', 'photo_library', 'image', 'desktop_mac', 'palette', 'extension', 'public', 'language', 'link',
            'open_in_new', 'star', 'favorite', 'bookmark', 'flag', 'security', 'lock', 'vpn_key', 'verified_user', 'help',
            'info', 'warning', 'notifications', 'list', 'view_list', 'view_module', 'edit', 'apps', 'widgets', 'layers',
            'schedule', 'event', 'date_range', 'cloud', 'backup', 'code', 'storage', 'folder', 'description', 'print',
            'search', 'sync', 'menu', 'work', 'school', 'restaurant', 'directions_car', 'place', 'announcement', 'thumb_up',
        );
    }
}
