<?php

declare(strict_types=1);

use Pluxleaf\Core\Runtime;
use Pluxleaf\Modules\Extensions\Controllers\ExtensionsAdminController;
use Slim\App;

return static function (App $app, Runtime $rt): void {
    $admin = new ExtensionsAdminController($rt);
    $app->get('/admin/extensions', [$admin, 'extensions'])->setName('admin_extensions');
    $app->post('/admin/extensions/settings', [$admin, 'saveSettings'])->setName('admin_extensions_settings');
    $app->post('/admin/extensions/lang', [$admin, 'saveLang'])->setName('admin_extensions_lang');
};
