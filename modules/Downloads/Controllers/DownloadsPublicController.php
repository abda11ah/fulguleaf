<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\Downloads\Controllers;

use Pluxleaf\Controllers\PublicController;
use Pluxleaf\Modules\Downloads\Repositories\DownloadRepository;
use Pluxleaf\Exceptions\NotFoundException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as SlimResponse;
use Slim\Psr7\Stream;

class DownloadsPublicController extends PublicController
{
    private function repo(): DownloadRepository
    {
        $repo = $this->rt->moduleService('downloads');
        if (!$repo instanceof DownloadRepository) {
            throw new \RuntimeException('Downloads module repository unavailable.');
        }
        return $repo;
    }

    public function downloads(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $vars = [
            'downloads' => $this->repo()->all(),
            'title' => $this->rt->translations()->get('downloads', $locale),
        ];
        return $this->renderPublic($request, 'downloads', $vars, $locale);
    }

    public function downloadFile(Request $request, Response $response, array $args): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $download = $this->repo()->find((int) $args['id']);
        if ($download === null) {
            throw new NotFoundException($this->rt->translations()->get('download_not_found', $locale));
        }
        $filename = basename((string) $download['filename']);
        $path = $this->rt->config->downloadsDir() . '/' . $filename;
        if ($filename === '' || !is_file($path)) {
            throw new NotFoundException($this->rt->translations()->get('download_not_found', $locale));
        }
        $original = str_replace(["\r", "\n", '"'], '', (string) $download['original_name']);
        if ($original === '') {
            $original = $filename;
        }
        $stream = new Stream(fopen($path, 'rb'));
        $res = new SlimResponse();
        $res = $res->withBody($stream)
            ->withHeader('Content-Type', (string) ($download['mime'] ?: 'application/octet-stream'))
            ->withHeader('Content-Length', (string) filesize($path))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $original . '"; filename*=UTF-8\'\'' . rawurlencode($original));
        return $res;
    }

}
