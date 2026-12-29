<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_1_0($module)
{
    // Archivos de la 1.0.0 que ya no se usan (la actualización no borra los que desaparecen)
    $dir = _PS_MODULE_DIR_ . $module->name . '/';
    foreach (array(
        'controllers/admin/AdminAdminMenuEditorController.php',
        'views/templates/admin/_modals.tpl',
        'views/templates/admin/_tab_item.tpl',
    ) as $file) {
        if (file_exists($dir . $file)) {
            @unlink($dir . $file);
        }
    }

    return $module->ensureSetup() && $module->getUpdater()->registerHooks();
}
