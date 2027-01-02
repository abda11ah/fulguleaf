<?php

declare(strict_types=1);

namespace Pluxleaf\Core;
use Pluxleaf\Services\Translations;

use Slim\Interfaces\RouteParserInterface;
use function Pluxleaf\Helpers\e;

class View
{
    /** @var list<string> */
    private readonly array $templateRoots;

    /** @param string|list<string> $templatesDir Core root or ordered root list (modules first). */
    public function __construct(
        string|array $templatesDir,
        private readonly Translations $translations,
        private readonly string $timezone = 'UTC',
        private readonly ?RouteParserInterface $routeParser = null,
        private readonly string $basePath = ''
    ) {
        $roots = is_array($templatesDir) ? $templatesDir : [$templatesDir];
        $this->templateRoots = array_values(array_filter(array_map(
            static fn(string $r): string => rtrim($r, '/'),
            $roots
        )));
    }

    /** @return list<string> */
    public function templateRoots(): array
    {
        return $this->templateRoots;
    }

    /** @param array<string, mixed> $vars */
    private function render(string $template, array $vars): string
    {
        $path = null;
        foreach ($this->templateRoots as $root) {
            $candidate = $root . '/' . $template . '.php';
            if (is_file($candidate)) {
                $path = $candidate;
                break;
            }
        }
        if ($path === null) {
            throw new \RuntimeException('Template not found: ' . $template);
        }
        $render = static function (string $__path, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            include $__path;
            return (string) ob_get_clean();
        };
        return $render($path, $vars);
    }

    private function context(string $locale): ViewContext
    {
        return new ViewContext(
            $this->translations,
            $locale,
            $this->timezone,
            $this->routeParser,
            $this->basePath,
            $this->templateRoots
        );
    }

    /**
     * @param array<string, mixed> $vars
     */
    public function publicPage(
        string $template,
        array $vars,
        string $locale,
        string $theme,
        string $title,
        bool $partial
    ): string {
        ViewContext::set($this->context($locale));
        try {
            $base = [
                'theme' => $theme,
                'title' => $title,
            ];
            $all = array_merge($base, $vars);
            $content = $this->render('public/' . $template, $all);
            if ($partial) {
                return '<title>' . e($title) . "</title>\n" . '<div id="app">' . $content . '</div>';
            }
            return $this->render('public/layout', array_merge($all, ['content' => $content]));
        } finally {
            ViewContext::clear();
        }
    }

    /**
     * @param array<string, mixed> $vars
     */
    public function adminPage(string $template, array $vars, string $title, bool $trix = false): string
    {
        $locale = (string) ($vars['locale'] ?? $this->translations->defaultLocale());
        $theme = (string) ($vars['theme'] ?? 'default');
        ViewContext::set($this->context($locale));
        try {
            $layoutVars = [
                'theme' => $theme,
                'title' => $title,
                'trix' => $trix,
                'admin' => $vars['admin'] ?? null,
            ];
            $all = array_merge($layoutVars, $vars);
            $content = $this->render('admin/' . $template, $all);
            return $this->render('admin/layout', array_merge($all, ['content' => $content]));
        } finally {
            ViewContext::clear();
        }
    }

    /** Render an admin partial fragment without the layout (AJAX endpoints). */
    public function fragment(string $template, array $vars, string $locale): string
    {
        ViewContext::set($this->context($locale));
        try {
            return $this->render('admin/' . $template, $vars);
        } finally {
            ViewContext::clear();
        }
    }

    /**
     * @param array<string, mixed> $vars
     * @param array<string, mixed> $extra Shell/chrome vars (menus, logo, header/footer HTML)
     */
    public function errorPage(string $message, int $status, string $locale, string $theme, bool $partial, array $extra = []): string
    {
        $title = 'Error ' . $status;
        $vars = array_merge($extra, ['message' => $message, 'status' => $status]);
        return $this->publicPage('error', $vars, $locale, $theme, $title, $partial);
    }
}
