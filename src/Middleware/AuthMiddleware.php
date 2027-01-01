<?php

declare(strict_types=1);

namespace Fulguleaf\Middleware;
use Fulguleaf\Core\Config;
use Fulguleaf\Core\Runtime;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\Psr7\Response as SlimResponse;
use function Fulguleaf\Helpers\redirect;
use function Fulguleaf\Helpers\path_without_base;

class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly Runtime $rt)
    {
    }

    public function process(Request $request, Handler $handler): Response
    {
        $path = path_without_base($request->getUri()->getPath());
        if (strpos($path, '/admin') === 0 && $path !== '/admin/login') {
            // An expired DB session row reads back as a fresh empty session:
            // a session cookie was sent but no data came back — treat it as
            // expiry so the login form shows the expiry notice.
            $cookies = $request->getCookieParams();
            if (!empty($cookies[strtolower(Config::SITE_NAME) . '_session'] ?? '')
                && empty($_SESSION['admin_id']) && empty($_SESSION['_csrf']) && empty($_SESSION['expired'])) {
                $_SESSION['expired'] = true;
            }
            if (!$this->rt->auth()->check()) {
                $res = new SlimResponse();
                $lang = rawurlencode($this->rt->localeFromRequest($request));
                return redirect($res, '/admin/login?lang=' . $lang, 303);
            }
        }
        return $handler->handle($request);
    }
}
