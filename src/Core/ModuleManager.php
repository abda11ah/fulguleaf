<?php

declare(strict_types=1);

namespace Pluxleaf\Core;

/**
 * Discovers HMVC modules under modules/ from module.json manifests and
 * resolves their enabled state from the module_params DB setting
 * (JSON: {"<module_id>": {"enabled": bool}}). Locked (core) modules are
 * always enabled.
 */
class ModuleManager
{
    /**
     * @return list<array<string, mixed>> Discovered modules sorted by order/id.
     */
    public static function discover(string $root): array
    {
        $modules = [];
        $patterns = [
            $root . '/modules/*/module.json',
            $root . '/modules/*/*/module.json',
        ];
        foreach ($patterns as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                $data = json_decode((string) @file_get_contents($file), true);
                if (!is_array($data) || !is_string($data['id'] ?? null) || trim($data['id']) === '') {
                    continue;
                }
                $dir = dirname($file);
                $manifest = array_merge([
                    'id' => trim($data['id']),
                    'name_key' => 'module_name',
                    'description_key' => 'module_desc',
                    'version' => '1.0.0',
                    'locked' => false,
                    'enabled' => true,
                    'order' => 100,
                ], $data);
                $manifest['id'] = trim((string) $manifest['id']);
                $manifest['locked'] = (bool) ($manifest['locked'] ?? false);
                $manifest['enabled'] = (bool) ($manifest['enabled'] ?? true);
                $manifest['order'] = is_numeric($manifest['order'] ?? null) ? (int) $manifest['order'] : 100;
                $modules[$manifest['id']] = [
                    'id' => $manifest['id'],
                    'dir' => $dir,
                    'manifest' => $manifest,
                    'locked' => $manifest['locked'],
                    'lang_dir' => $dir . '/Lang',
                    'templates_dir' => $dir . '/Templates',
                    'css_dir' => $dir . '/css',
                    'js_dir' => $dir . '/js',
                ];
            }
        }
        $list = array_values($modules);
        usort($list, static function (array $a, array $b): int {
            $byOrder = ((int) $a['manifest']['order']) <=> ((int) $b['manifest']['order']);
            return $byOrder !== 0 ? $byOrder : strcmp((string) $a['id'], (string) $b['id']);
        });
        return $list;
    }

    /**
     * @param list<array<string, mixed>> $modules Discovered modules.
     * @return array<string, mixed> Module id => stored params/state array.
     */
    public static function decodeParams(string $json): array
    {
        $trimmed = trim($json);
        if ($trimmed === '') {
            return [];
        }
        $data = json_decode($trimmed, true);
        return is_array($data) ? $data : [];
    }

    /**
     * @param list<array<string, mixed>> $discovered
     * @return list<array<string, mixed>> Modules with 'enabled' resolved.
     */
    public static function withState(array $discovered, string $paramsJson): array
    {
        $params = self::decodeParams($paramsJson);
        foreach ($discovered as $i => $module) {
            $id = (string) $module['id'];
            $stored = $params[$id] ?? null;
            $enabled = $module['locked']
                ? true
                : (is_array($stored) && array_key_exists('enabled', $stored)
                    ? (bool) $stored['enabled']
                    : (bool) ($module['manifest']['enabled'] ?? true));
            $discovered[$i] = array_merge($module, [
                'enabled' => $enabled,
                'params' => is_array($stored) ? $stored : [],
            ]);
        }
        return $discovered;
    }
}
