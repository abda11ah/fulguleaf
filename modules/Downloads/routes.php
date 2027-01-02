<?php

declare(strict_types=1);

use Pluxleaf\Core\Runtime;
use Pluxleaf\Modules\Downloads\Controllers\DownloadsAdminController;
use Pluxleaf\Modules\Downloads\Controllers\DownloadsPublicController;
use Slim\App;

return static function (App $app, Runtime $rt): void {
    $public = new DownloadsPublicController($rt);
    $admin = new DownloadsAdminController($rt);

    $app->get('/downloads', [$public, 'downloads'])->setName('downloads');
    $app->get('/downloads/{id:[0-9]+}/file', [$public, 'downloadFile'])->setName('download_file');

    $app->get('/admin/downloads', [$admin, 'downloads'])->setName('admin_downloads');
    $app->get('/admin/downloads/new', [$admin, 'downloadNew'])->setName('admin_downloads_new');
    $app->post('/admin/downloads', [$admin, 'downloadCreate'])->setName('admin_downloads_create');
    $app->get('/admin/downloads/{id:[0-9]+}/edit', [$admin, 'downloadEdit'])->setName('admin_downloads_edit');
    $app->post('/admin/downloads/{id:[0-9]+}', [$admin, 'downloadUpdate'])->setName('admin_downloads_update');
    $app->post('/admin/downloads/{id:[0-9]+}/delete', [$admin, 'downloadDelete'])->setName('admin_downloads_delete');
};
