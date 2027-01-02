<?php

declare(strict_types=1);

namespace Pluxleaf\Core;
use Pluxleaf\Controllers\AdminController;
use Pluxleaf\Controllers\PublicController;
use Pluxleaf\Middleware\AuthMiddleware;
use Pluxleaf\Middleware\CsrfMiddleware;
use Pluxleaf\Middleware\SessionMiddleware;
use Pluxleaf\Services\TranslationCache;

use Slim\App;
use Slim\Factory\AppFactory as SlimAppFactory;

class AppFactory
{
    public static function create(string $root, ?TranslationCache $cache = null): App
    {
        $config = new Config($root);
        $rt = new Runtime($config, $cache);
        $app = SlimAppFactory::create();
        $basePath = $config->baseUrl();
        $app->setBasePath($basePath);
        $public = new PublicController($rt);
        $admin = new AdminController($rt);

        $app->get('/', [$public, 'home'])->setName('home');
        $app->get('/category/{slug}', [$public, 'category'])->setName('category');
        $app->get('/article/{slug}', [$public, 'article'])->setName('article');
        $app->get('/page/{slug}', [$public, 'page'])->setName('page');
        $app->get('/search', [$public, 'search'])->setName('search');
        $app->get('/sitemap', [$public, 'sitemap'])->setName('sitemap');
        $app->get('/sitemap.xml', [$public, 'sitemapXml'])->setName('sitemap_xml');
        $app->get('/downloads', [$public, 'downloads'])->setName('downloads');
        $app->get('/downloads/{id:[0-9]+}/file', [$public, 'downloadFile'])->setName('download_file');
        $app->get('/site/logo', [$public, 'logo'])->setName('site_logo');
        $app->get('/captcha/widget', [$public, 'captchaWidget'])->setName('captcha_widget');
        $app->get('/media/{filename:[A-Za-z0-9._-]+}', [$public, 'media'])->setName('media');
        $app->post('/article/{slug}/comment', [$public, 'comment'])->setName('article_comment');

        $app->get('/admin/login', [$admin, 'loginForm'])->setName('admin_login');
        $app->post('/admin/login', [$admin, 'login'])->setName('admin_login_submit');
        $app->post('/admin/logout', [$admin, 'logout'])->setName('admin_logout');
        $app->get('/admin/slug', [$admin, 'slugAutocomplete'])->setName('admin_slug');
        $app->post('/admin/trix-upload', [$admin, 'uploadTrixImage'])->setName('admin_trix_upload');
        $app->get('/admin', [$admin, 'dashboard'])->setName('admin_dashboard');

        $app->get('/admin/categories', [$admin, 'categories'])->setName('admin_categories');
        $app->get('/admin/categories/new', [$admin, 'categoryNew'])->setName('admin_categories_new');
        $app->post('/admin/categories', [$admin, 'categoryCreate'])->setName('admin_categories_create');
        $app->get('/admin/categories/{id:[0-9]+}/edit', [$admin, 'categoryEdit'])->setName('admin_categories_edit');
        $app->post('/admin/categories/{id:[0-9]+}', [$admin, 'categoryUpdate'])->setName('admin_categories_update');
        $app->post('/admin/categories/{id:[0-9]+}/delete', [$admin, 'categoryDelete'])->setName('admin_categories_delete');

        $app->get('/admin/articles', [$admin, 'articles'])->setName('admin_articles');
        $app->get('/admin/articles/new', [$admin, 'articleNew'])->setName('admin_articles_new');
        $app->post('/admin/articles', [$admin, 'articleCreate'])->setName('admin_articles_create');
        $app->get('/admin/articles/{id:[0-9]+}/edit', [$admin, 'articleEdit'])->setName('admin_articles_edit');
        $app->post('/admin/articles/{id:[0-9]+}', [$admin, 'articleUpdate'])->setName('admin_articles_update');
        $app->post('/admin/articles/{id:[0-9]+}/delete', [$admin, 'articleDelete'])->setName('admin_articles_delete');

        $app->get('/admin/pages', [$admin, 'pages'])->setName('admin_pages');
        $app->get('/admin/pages/new', [$admin, 'pageNew'])->setName('admin_pages_new');
        $app->post('/admin/pages', [$admin, 'pageCreate'])->setName('admin_pages_create');
        $app->get('/admin/pages/{id:[0-9]+}/edit', [$admin, 'pageEdit'])->setName('admin_pages_edit');
        $app->post('/admin/pages/{id:[0-9]+}', [$admin, 'pageUpdate'])->setName('admin_pages_update');
        $app->post('/admin/pages/{id:[0-9]+}/delete', [$admin, 'pageDelete'])->setName('admin_pages_delete');

        $app->get('/admin/downloads', [$admin, 'downloads'])->setName('admin_downloads');
        $app->get('/admin/downloads/new', [$admin, 'downloadNew'])->setName('admin_downloads_new');
        $app->post('/admin/downloads', [$admin, 'downloadCreate'])->setName('admin_downloads_create');
        $app->get('/admin/downloads/{id:[0-9]+}/edit', [$admin, 'downloadEdit'])->setName('admin_downloads_edit');
        $app->post('/admin/downloads/{id:[0-9]+}', [$admin, 'downloadUpdate'])->setName('admin_downloads_update');
        $app->post('/admin/downloads/{id:[0-9]+}/delete', [$admin, 'downloadDelete'])->setName('admin_downloads_delete');
        $app->post('/admin/tree-move', [$admin, 'treeMove'])->setName('admin_tree_move');
        $app->post('/admin/bulk-delete', [$admin, 'bulkDelete'])->setName('admin_bulk_delete');

        $app->get('/admin/translations', [$admin, 'translations'])->setName('admin_translations');
        $app->post('/admin/translations', [$admin, 'translationsSave'])->setName('admin_translations_save');
        $app->get('/admin/settings', [$admin, 'settings'])->setName('admin_settings');
        $app->post('/admin/settings', [$admin, 'settingsSave'])->setName('admin_settings_save');
        $app->post('/admin/settings/test-db', [$admin, 'testDatabase'])->setName('admin_settings_test_db');
        $app->get('/admin/settings/captcha-fields', [$admin, 'captchaFields'])->setName('admin_captcha_fields');
        $app->get('/admin/password', [$admin, 'passwordForm'])->setName('admin_password');
        $app->post('/admin/password', [$admin, 'passwordSave'])->setName('admin_password_save');

        // Request-scoped context gets Slim's native router for named URL generation.
        $rt->setRouter($app->getRouteCollector()->getRouteParser(), $app->getRouteCollector()->getBasePath());

        $app->addRoutingMiddleware();
        // Slim runs middleware LIFO (last added first): Auth before CSRF so
        // an expired session redirects to login (with the expiry notice)
        // instead of failing CSRF validation on the stale token.
        $app->add(new CsrfMiddleware($rt));
        $app->add(new AuthMiddleware($rt));
        $app->add(new SessionMiddleware($rt));
        $errorMiddleware = $app->addErrorMiddleware($config->debug(), true, $config->debug());
        $errorMiddleware->setDefaultErrorHandler(new ErrorHandler($rt));

        return $app;
    }
}
