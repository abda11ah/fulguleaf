<?php

declare(strict_types=1);

namespace Fulguleaf\Middleware;
use Fulguleaf\Controllers\PublicController;
use Fulguleaf\Core\Runtime;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use function Fulguleaf\Helpers\path_without_base;

class SessionMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly Runtime $rt)
    {
    }

    public function process(Request $request, Handler $handler): Response
    {
        $path = path_without_base($request->getUri()->getPath());
        // Admin pages only. Public pages rendering a form start their own
        // session in the controller (see PublicController::article());
        // non-safe requests get one from CsrfMiddleware.
        if (strpos($path, '/admin') === 0) {
            $this->rt->auth()->sessionStart();
        }
        return $handler->handle($request);
    }
}
