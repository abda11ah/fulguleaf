<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\Translations\Controllers;

use Pluxleaf\Controllers\AdminController;
use Pluxleaf\Exceptions\ValidationException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use function Pluxleaf\Helpers\redirect;

class TranslationsAdminController extends AdminController
{
    public function translations(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $all = $this->rt->translations();
        $vars = [
            'editLocale' => $locale,
            'keys' => $all->keys(),
            'values' => $all->all($locale),
        ];
        return $this->render($request, 'translations', $vars, 'manage_translations');
    }

    public function translationsSave(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $rawLocale = is_string($data['locale'] ?? null) ? $data['locale'] : $this->rt->translations()->defaultLocale();
        $redirectLocale = $this->rt->translations()->normalizeLocale($rawLocale);
        $strings = $data['strings'] ?? [];
        try {
            if (!is_array($strings)) {
                throw new ValidationException('Invalid translation payload.', 'invalid_translation_payload');
            }
            $clean = [];
            foreach ($strings as $k => $v) {
                if (is_string($k)) {
                    $clean[$k] = (string) $v;
                }
            }
            $this->rt->translations()->save($rawLocale, $clean);
            $this->flash('success', $this->rt->translations()->get('saved', $rawLocale));
        } catch (ValidationException $e) {
            $this->flash('error', $this->exceptionMessage($e, $redirectLocale));
        }
        return redirect($response, '/admin/translations?lang=' . rawurlencode($redirectLocale));
    }

}
