<?php

declare(strict_types=1);

use Pluxleaf\Core\Runtime;
use Pluxleaf\Modules\Sitemap\Controllers\SitemapPublicController;
use Slim\App;

return static function (App $app, Runtime $rt): void {
    $public = new SitemapPublicController($rt);
    $app->get('/sitemap', [$public, 'sitemap'])->setName('sitemap');
    $app->get('/sitemap.xml', [$public, 'sitemapXml'])->setName('sitemap_xml');
};
