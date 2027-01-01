<?php

declare(strict_types=1);

namespace Fulguleaf\Middleware;
use Fulguleaf\Exceptions\ForbiddenException;
use Fulguleaf\Services\Csrf;
use Fulguleaf\Core\Runtime;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\Psr7\Response as SlimResponse;
use function Fulguleaf\Helpers\redirect;
use function Fulguleaf\Helpers\path_without_base;

class CsrfMiddleware implements MiddlewareInterface
{
    private const SAFE = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly Runtime $rt)
    {
    }

    public function process(Request $request, Handler $handler): Response
    {
        // Method-based, not path-based: every non-safe request must carry a
        // valid token, so future POST endpoints are protected automatically.
        // Pages rendering forms start the session that mints the token
        // (admin via SessionMiddleware, article via its controller).
        if (!in_array(strtoupper($request->getMethod()), self::SAFE, true)) {
            // Fresh session for this request, independent of middleware order.
            $this->rt->auth()->sessionStart();
            $data = (array) $request->getParsedBody();
            $token = $data['_csrf'] ?? $request->getHeaderLine('X-CSRF-Token');
            if (!Csrf::validate($token)) {
                // Expired session on the login form: a fresh session has no
                // token yet, so the stale form token cannot match. Send the
                // user back to the login form with the expiry notice —
                // no authentication happens here, so login CSRF gains nothing.
                if (path_without_base($request->getUri()->getPath()) === '/admin/login' && empty($_SESSION['_csrf'])) {
                    $_SESSION['expired'] = true;
                    $res = new SlimResponse();
                    $lang = rawurlencode($this->rt->localeFromRequest($request));
                    return redirect($res, '/admin/login?lang=' . $lang, 303);
                }
                throw new ForbiddenException('Invalid or missing CSRF token.', 'csrf_invalid');
            }
        }
        return $handler->handle($request);
    }
}
