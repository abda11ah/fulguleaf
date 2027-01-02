<?php

declare(strict_types=1);

use Pluxleaf\Core\Runtime;
use Pluxleaf\Modules\EditorTrix\Controllers\TrixAdminController;
use Slim\App;

return static function (App $app, Runtime $rt): void {
    $admin = new TrixAdminController($rt);
    $app->post('/admin/trix-upload', [$admin, 'uploadTrixImage'])->setName('admin_trix_upload');
};
