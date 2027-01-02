# Pluxleaf HMVC modules

Pluxleaf separates the kernel (`src/`) from features delivered as **modules**
in the top-level `modules/` directory. Modules are auto-discovered from their
`module.json` manifest; the kernel never hardcodes module ids (routes,
dashboard cards, menus, special pages, CAPTCHA providers and rich-text
editors are all contributed by modules).

## Directory layout

```
modules/
  MyModule/
    module.json          manifest (required)
    Lang/
      fr_FR.php          module translations (module_name/module_desc + keys)
      en_US.php
      ar_MA.php
    Templates/
      public/            public view overrides (e.g. mymodule.php)
      admin/             admin view overrides
    Controllers/         PSR-4: Pluxleaf\Modules\MyModule\Controllers
    Repositories/        PSR-4: Pluxleaf\Modules\MyModule\Repositories
    Editor/              rich-text editor providers (optional)
    Verifiers/           CAPTCHA verifiers (optional)
    css/                 static styles served under /module-assets/<id>/css/...
    js/                  static scripts served under /module-assets/<id>/js/...
    routes.php           optional route registrar (returned callable)
```

The namespace prefix is `Pluxleaf\Modules\<ModuleDir>\...` mapped to
`modules/` in `composer.json` (run `composer dump-autoload -o` after adding
classes in production).

## `module.json`

```json
{
  "id": "my-module",
  "name_key": "module_name",
  "description_key": "module_desc",
  "version": "1.0.0",
  "locked": false,
  "enabled": true,
  "order": 100,
  "svg_icon": "<svg ...>...</svg>",
  "dashboard": {
    "title_key": "my_module_title",
    "icon": "myicon",
    "route": "/admin/my-module",
    "class": ""
  },
  "menu": {
    "route": "my_module",
    "path": "/my-module",
    "title_key": "my_module",
    "setting": "my_module_in_menu",
    "label_key": "my_module_in_menu",
    "order": 100,
    "default": true
  },
  "special_page": { "path": "/my-module", "title_key": "my_module" },
  "sitemap_paths": ["/my-module"],
  "services": {
    "my-module": "Pluxleaf\\Modules\\MyModule\\Repositories\\MyRepository"
  },
  "bulk_entity": "my_entity"
}
```

| Key | Purpose |
| --- | --- |
| `id` | Unique module id, used in `module_params`, asset URLs and Extensions UI. |
| `name_key` / `description_key` | Translation keys resolved from the module's own `Lang/<locale>.php`. |
| `locked` | `true` for core modules: hidden from Extensions, cannot be disabled. Use only for kernel-owned modules. |
| `enabled` | Default state when `module_params` has no entry yet. |
| `order` | Discovery/registration order (ascending). Also used for module route/asset order. |
| `svg_icon` | Inline SVG shown on the Extensions admin card. |
| `dashboard` | Adds a `card dashboard-card dashboard-nav-card` on the admin dashboard. `route` is a path (e.g. `/admin/my-module`). |
| `menu` | Adds a public menu item (top nav, sidebar, footer) when the module is enabled and its `params.in_menu` is true. `default` sets the initial visibility. |
| `special_page` | Declares a virtual route-backed page (object or list) shown in Admin → Pages and in the "New special page" dialog. It is not a database row. |
| `sitemap_paths` | Paths appended to `/sitemap.xml` when the module is enabled. |
| `services` | Optional map `serviceId => FQCN`. `Runtime::moduleService($id)` instantiates it (injecting `Database` if the constructor asks for it). Used for cross-module integration without hardcoded ids. |
| `bulk_entity` | Registers an entity name for the generic bulk-delete guard in the admin. |
| `provides` | Generic capability map, e.g. `{"captcha":"gd","rich_editor":"trix"}`. Values may be a provider id, a list of ids, or descriptors (`{"id":"...","label_key":"...","class":"..."}`). The kernel resolves providers through `CapabilityRegistry`, so new capabilities need no manifest-key changes in core. |

## Module state and settings

All module state/settings live in the DB `settings` row `module_params` as JSON:

```json
{
  "my-module": { "enabled": true, "params": { "in_menu": true, "api_key": "..." } },
  "captcha-gd": { "enabled": true, "params": { "charset": "...", "length": 6 } }
}
```

Read/write from PHP through `Runtime`:

```php
$rt->modules();                    // discovered modules with resolved enabled state
$rt->moduleEnabled('my-module');   // bool (false when unknown/disabled)
$rt->moduleParams();               // decoded module_params array
$rt->saveModuleParams($params);    // persist JSON to settings.module_params
$rt->moduleService('my-module');   // service instance or null
```

Admins manage modules in **Admin → Extensions**: cards list all non-locked
modules; each module page has a **Module settings** tab (enable/disable plus
module option fields) and a **Language strings** tab with a locale selector
for the module's `Lang/*.php` files.

Secrets (API keys, CAPTCHA secrets) are never stored in `module_params`: they
go to the owner-only secrets store via `$rt->config->secrets()`.

## How module settings HTML fields are generated

The Extensions detail page (`/admin/extensions?module=<id>`) renders its
**Module settings** tab from a declarative schema, never from hardcoded HTML in
the module. For CAPTCHA provider modules the schema comes from the provider's
`static fields(): array` method (declared on `Pluxleaf\Captcha\CaptchaVerifier`):

```php
/** @return array<string, array<string, mixed>> */
public static function fields(): array
{
    return [
        'site_key' => [
            'type' => 'text',
            'label' => 'captcha_site_key',
            'required' => true,
            'default' => '',
            'legacy_storage' => 'captcha_site_key', // optional old settings key
        ],
        'secret' => [
            'type' => 'password',
            'label' => 'captcha_secret',
            'required' => true,
            'default' => '',
            'secret' => true,              // stored in the secrets store, never in DB
            'storage' => 'captcha_secret', // secrets-store key
        ],
    ];
}
```

Flow:

1. `ExtensionsAdminController::extensions()` loads the selected module. If its
   manifest declares `"provides": {"captcha": "gd"}`, it calls
   `Runtime::captchaFieldVars($provider)` which obtains the schema from
   `CaptchaVerifierFactory::fieldsFor($provider)` and current values through
   `Runtime::captchaSettingGetter($provider)` (secrets store for secret fields,
   `module_params[<module id>].params` for everything else, then legacy
   fallback/default).
2. The template `_captcha_fields.php` loops over the schema and emits one
   `<div data-field>` per entry, with the input name `captcha_params[<field>]`
   (the array is posted as a flat field map). The `type` key selects the HTML:
   - `text` → `<input type="text">` prefilled with the current value
   - `number` → `<input type="number">` with `min`/`max` from the schema
   - `bool` → hidden `0` + checkbox/switch `1`
   - `choice` → `<select>` built from `options` (value ⇒ translation key)
   - `password` or `secret: true` → write-only `<input type="password" value="">`
     with a hint and a “set/unset” label; leaving it blank keeps the stored secret
3. On save, `ExtensionsAdminController::saveSettings()` calls
   `AdminController::persistCaptchaParams()`, which validates the posted values
   against the same schema (required, numeric bounds, allowed choices), writes
   non-secret values into `module_params[<module id>].params`, writes non-empty
   secret values into the secrets store, and deletes legacy rows such as
   `captcha_site_key` / `captcha_params`.
4. At runtime `CaptchaVerifierFactory::create()` resolves its options through
   `settingGetter($provider, $config, $rawSetting, $providerParams)`, so a
   verifier only calls `$setting('site_key')` / `$setting('secret')` and never
   touches storage directly.

Because discovery is automatic, adding a new CAPTCHA provider module only
requires implementing `fields()` in its verifier; the Extensions page, field
HTML, validation and storage work with no template edits. Non-provider modules
currently render only the enable/disable switch in the Module settings tab (a
module can still define its own fields by adding a provider schema for its
feature). Labels are translation keys resolved from the active locale (including
the owning module's `Lang/` catalog).

## Routes

Modules register their own Slim routes in `routes.php`:

```php
<?php
declare(strict_types=1);

use Pluxleaf\Core\Runtime;
use Pluxleaf\Modules\MyModule\Controllers\MyAdminController;
use Pluxleaf\Modules\MyModule\Controllers\MyPublicController;
use Slim\App;

return static function (App $app, Runtime $rt): void {
    $public = new MyPublicController($rt);
    $admin = new MyAdminController($rt);
    $app->get('/my-module', [$public, 'index'])->setName('my_module');
    $app->get('/admin/my-module', [$admin, 'index'])->setName('admin_my_module');
};
```

`src/Core/AppFactory.php` loops over `Runtime::moduleRouteFiles()` and requires
only `routes.php` of **enabled** modules; disabling a module removes its routes
automatically. Admin controllers can extend `Pluxleaf\Controllers\AdminController`
(protected helpers: `render()`, `flash()`, `exceptionMessage()`,
`tableListVars()`, `uploadedFile()`, `jsonResponse()`, `persistCaptchaParams()`)
and public controllers can extend `Pluxleaf\Controllers\PublicController`
(protected `renderPublic()`). Admin session/CSRF/auth middleware applies
automatically to `/admin...` routes.

## Templates and assets

`View` searches enabled modules' `Templates/` directories before the core
`src/Templates/` (manifest order), so a module can override core templates or
add its own:

- public templates: `modules/<Dir>/Templates/public/<name>.php`
- admin templates: `modules/<Dir>/Templates/admin/<name>.php`

Shared core partials (e.g. `_bulk_delete_form.php`, `_sort_header.php`) are
included with `include partial_file('_partial.php')` from module templates.
Rendered admin templates receive `$rich_editor_field` (callable
`($name, $html, $label)` returning the configured editor widget) and, on
editor pages, `$rich_editor_assets`.

Static module files are served by the generic
`/module-assets/{module}/{css|js|assets}/{file}` route (only when the module is
enabled and the file exists). Generate URLs with `url('/module-assets/...')`.

## Translations

Each module can ship `Lang/<locale>.php` returning a PHP array. Module
catalogs are lazily loaded per request through `Translations` (APCu keys are
namespaced per module when APCu is enabled) and take precedence over core
`src/Lang/`. Keys are namespaced by convention (`my_module_*`). The module
must define `module_name` and `module_desc`; the Extensions UI edits all
strings through `Translations::saveModule($moduleId, $locale, $values)`,
preserving `locale_*` metadata.

## Capability providers (`provides`)

Modules contribute features through the generic `provides` manifest map instead
of feature-specific keys. Built-in capabilities are `captcha` (interface
`Pluxleaf\Captcha\CaptchaVerifier`) and `rich_editor` (interface
`Pluxleaf\Editor\RichTextEditor`); their provider classes are auto-discovered
through their module directories (`Verifiers/`, `Editor/`).

```json
"provides": {
  "captcha": "gd",
  "rich_editor": "trix",
  "page_block": ["callout", "gallery"],
  "seo": { "id": "default", "label_key": "seo_provider", "class": "Pluxleaf\\Modules\\Seo\\Providers\\SeoProvider" }
}
```

Consume them through Runtime (no module id checks needed):

```php
$rt->capabilityProviders('captcha');              // id => metadata (enabled modules)
$rt->capabilityProvider('captcha', 'gd');         // metadata or null
$rt->capabilityFields('captcha', 'gd');           // provider fields() schema
$rt->capabilitySettingGetter('captcha', 'gd');    // resolved option getter
$rt->capabilityParams('captcha', 'gd');           // module_params params
$rt->moduleProviders($moduleId);                  // all providers declared by one module
```

A third-party module can introduce a **new capability** by choosing a
capability id, implementing an interface/class, and listing it under
`provides` (with explicit `class` when no core adapter exists). Extensions
settings fields are generated automatically for any provided capability whose
class implements `static fields(): array`.

## CAPTCHA providers

1. Add `modules/MyCaptcha/Verifiers/MyCaptchaVerifier.php` implementing
   `Pluxleaf\Captcha\CaptchaVerifier` (`providerId`, `label`, `fields`,
   `create`, `verify`, `renderWidget`, optional `image`).
2. Declare `"provides": {"captcha": "mycaptcha"}` in `module.json`.
3. Option values are declared by `fields()` (types: `text`, `password`, `bool`,
   `number`, `choice`; `secret` fields go to the secrets store) and stored in
   `module_params[<module-id>].params`. The admin CAPTCHA provider selector is
   built dynamically from discovered, enabled modules.

## Rich-text editors

1. Add `modules/MyEditor/Editor/MyEditorProvider.php` implementing
   `Pluxleaf\Editor\RichTextEditor` (`providerId`, `label`, `create`,
   `renderField`, `assets`).
2. Declare `"provides": {"rich_editor": "myeditor"}` in `module.json`.
3. Set the active editor with the `rich_editor` setting (default `trix`);
   Admin → Settings → General lists detected enabled editors. All admin rich
   text fields render through `Runtime::richEditorField()` and fall back to a
   plain `<textarea>` if no editor module is enabled. `assets()` returns
   app-relative CSS/JS paths (typically `/module-assets/<id>/css/...`).

## Example module (minimal)

`modules/Example/module.json`:

```json
{
  "id": "example",
  "name_key": "module_name",
  "description_key": "module_desc",
  "version": "1.0.0",
  "locked": false,
  "enabled": true,
  "order": 50,
  "svg_icon": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><circle cx=\"12\" cy=\"12\" r=\"9\"/></svg>",
  "dashboard": { "title_key": "example", "icon": "pages", "route": "/admin/example" }
}
```

`modules/Example/Lang/en_US.php`:

```php
<?php
return [
    'module_name' => 'Example',
    'module_desc' => 'A minimal example module.',
    'example' => 'Example',
];
```

`modules/Example/Controllers/ExampleAdminController.php`:

```php
<?php
declare(strict_types=1);
namespace Pluxleaf\Modules\Example\Controllers;

use Pluxleaf\Controllers\AdminController;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class ExampleAdminController extends AdminController
{
    public function index(Request $request, Response $response): Response
    {
        return $this->render($request, 'example', ['message' => 'Hello'], 'example');
    }
}
```

`modules/Example/routes.php`:

```php
<?php
declare(strict_types=1);

use Pluxleaf\Core\Runtime;
use Pluxleaf\Modules\Example\Controllers\ExampleAdminController;
use Slim\App;

return static function (App $app, Runtime $rt): void {
    $admin = new ExampleAdminController($rt);
    $app->get('/admin/example', [$admin, 'index'])->setName('admin_example');
};
```

`modules/Example/Templates/admin/example.php`:

```php
<h2><?= e(t('example')) ?></h2>
<p><?= e($message ?? '') ?></p>
```

That's all: the card appears on the dashboard, the module appears in
Extensions with its language tab, and disabling it removes routes/card/menu
entries automatically.
