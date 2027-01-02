<?php

declare(strict_types=1);

use Pluxleaf\Core\Runtime;
use Pluxleaf\Modules\Translations\Controllers\TranslationsAdminController;
use Slim\App;

return static function (App $app, Runtime $rt): void {
    $admin = new TranslationsAdminController($rt);
    $app->get('/admin/translations', [$admin, 'translations'])->setName('admin_translations');
    $app->post('/admin/translations', [$admin, 'translationsSave'])->setName('admin_translations_save');
};
