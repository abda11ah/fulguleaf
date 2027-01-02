<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\Extensions\Controllers;

use Pluxleaf\Controllers\AdminController;
use Pluxleaf\Exceptions\ValidationException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use function Pluxleaf\Helpers\base_path;
use function Pluxleaf\Helpers\redirect;

class ExtensionsAdminController extends AdminController
{
    public function extensions(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $t = $this->rt->translations();
        // Locked (core) modules are never shown: not editable, not disableable.
        $modules = [];
        foreach ($this->rt->modules() as $module) {
            if (!empty($module['locked'])) {
                continue;
            }
            $manifest = $module['manifest'];
            $catalog = $t->allModule((string) $module['id'], $locale);
            if ($catalog === []) {
                $catalog = $t->allModule((string) $module['id'], $t->defaultLocale());
            }
            $modules[] = [
                'id' => $module['id'],
                'enabled' => (bool) $module['enabled'],
                'name' => (string) ($catalog[(string) ($manifest['name_key'] ?? 'module_name')] ?? $manifest['name_key'] ?? $module['id']),
                'desc' => (string) ($catalog[(string) ($manifest['description_key'] ?? 'module_desc')] ?? $manifest['description_key'] ?? ''),
                'version' => (string) ($manifest['version'] ?? ''),
                'svg_icon' => (string) ($manifest['svg_icon'] ?? ''),
                'lang_locales' => $t->moduleLocales((string) $module['id']),
                'providers' => $this->rt->moduleProviders((string) $module['id']),
            ];
        }
        $selected = trim((string) ($request->getQueryParams()['module'] ?? ''));
        $selectedModule = null;
        foreach ($modules as $module) {
            if ($module['id'] === $selected) {
                $selectedModule = $module;
                break;
            }
        }
        $editLocale = $locale;
        $langValues = [];
        $providerFieldSets = [];
        if ($selectedModule !== null) {
            $locales = $selectedModule['lang_locales'];
            $editLocale = in_array($locale, $locales, true) ? $locale : ($locales[0] ?? $locale);
            $langValues = $t->allModule($selected, $editLocale);
            foreach ($this->rt->moduleProviders($selected) as $providerMeta) {
                $varsForProvider = $this->providerFieldVars((string) $providerMeta['capability'], (string) $providerMeta['id']);
                if (!empty($varsForProvider['provider_fields'])) {
                    $providerFieldSets[] = array_merge($varsForProvider, [
                        'capability' => (string) $providerMeta['capability'],
                        'provider' => $providerMeta,
                    ]);
                }
            }
        }
        $vars = [
            'modules' => $modules,
            'selectedModule' => $selectedModule,
            'editLocale' => $editLocale,
            'langValues' => $langValues,
            'provider_field_sets' => $providerFieldSets,
        ];
        if ($selectedModule !== null) {
            $vars['breadcrumbs'] = [
                [
                    'label' => $t->get('extensions', $locale),
                    'url' => base_path() . '/admin/extensions?lang=' . rawurlencode($locale),
                ],
                ['label' => $selectedModule['name']],
            ];
        }
        return $this->render($request, 'extensions', $vars, 'extensions');
    }

    public function saveSettings(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $data = (array) $request->getParsedBody();
        $id = trim((string) ($data['module'] ?? ''));
        $module = $this->findModule($id);
        if ($module === null || !empty($module['locked'])) {
            $this->flash('error', $this->rt->translations()->get('extensions_not_found', $locale));
            return redirect($response, '/admin/extensions?lang=' . rawurlencode($locale));
        }
        try {
            foreach ($this->rt->moduleProviders($id) as $providerMeta) {
                if (!empty($this->rt->capabilityFields((string) $providerMeta['capability'], (string) $providerMeta['id']))) {
                    $this->persistProviderParams((string) $providerMeta['capability'], (string) $providerMeta['id'], $data, $locale);
                }
            }
            $enabled = isset($data['enabled']) && (string) $data['enabled'] === '1';
            $params = $this->rt->moduleParams();
            $params[$id] = array_merge(is_array($params[$id] ?? null) ? $params[$id] : [], ['enabled' => $enabled]);
            $this->rt->saveModuleParams($params);
            $this->flash('success', $this->rt->translations()->get('saved', $locale));
        } catch (ValidationException $e) {
            $this->flash('error', $this->exceptionMessage($e, $locale));
        }
        return redirect(
            $response,
            '/admin/extensions?module=' . rawurlencode($id) . '&lang=' . rawurlencode($locale)
        );
    }

    public function saveLang(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $data = (array) $request->getParsedBody();
        $id = trim((string) ($data['module'] ?? ''));
        $editLocale = trim((string) ($data['locale'] ?? $locale));
        $strings = $data['strings'] ?? [];
        try {
            if ($this->findModule($id) === null || !is_array($strings)) {
                throw new ValidationException($this->rt->translations()->get('extensions_not_found', $locale));
            }
            $clean = [];
            foreach ($strings as $k => $v) {
                if (is_string($k)) {
                    $clean[$k] = (string) $v;
                }
            }
            $this->rt->translations()->saveModule($id, $editLocale, $clean);
            $this->flash('success', $this->rt->translations()->get('saved', $locale));
        } catch (ValidationException $e) {
            $this->flash('error', $this->exceptionMessage($e, $locale));
        }
        return redirect(
            $response,
            '/admin/extensions?module=' . rawurlencode($id) . '&lang=' . rawurlencode($editLocale)
        );
    }

    /** @return array<string, mixed>|null */
    private function findModule(string $id): ?array
    {
        foreach ($this->rt->modules() as $module) {
            if ((string) $module['id'] === $id) {
                return $module;
            }
        }
        return null;
    }
}
