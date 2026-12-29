<?php

declare(strict_types=1);

namespace Fulguleaf;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;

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
                throw new ForbiddenException('Invalid or missing CSRF token.');
            }
        }
        return $handler->handle($request);
    }
}
