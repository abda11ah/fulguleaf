<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\Downloads\Controllers;

use Pluxleaf\Controllers\AdminController;
use Pluxleaf\Modules\Downloads\Repositories\DownloadRepository;
use Pluxleaf\Exceptions\NotFoundException;
use Pluxleaf\Exceptions\ValidationException;
use Pluxleaf\Services\TableSort;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use function Pluxleaf\Helpers\redirect;
use function Pluxleaf\Helpers\rich_text_store;

class DownloadsAdminController extends AdminController
{
    private function repo(): DownloadRepository
    {
        $repo = $this->rt->moduleService('downloads');
        if (!$repo instanceof DownloadRepository) {
            throw new \RuntimeException('Downloads module repository unavailable.');
        }
        return $repo;
    }

    private function deleteDownloadFile(string $filename): bool
    {
        $stored = basename($filename);
        if ($stored === '' || !preg_match('/^file-[a-f0-9]{24}\.[a-z0-9]{1,10}$/i', $stored)) {
            return true;
        }
        $path = $this->rt->config->downloadsDir() . '/' . $stored;
        if (!is_file($path)) {
            return true;
        }
        return @unlink($path);
    }

    /** @return array{filename: string, original_name: string, mime: string, size: int} */
    private function storeDownloadUpload(UploadedFileInterface $file, string $locale): array
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new ValidationException($this->rt->translations()->get('file_required', $locale));
        }
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_DOWNLOAD_BYTES) {
            throw new ValidationException($this->rt->translations()->get('file_too_large', $locale));
        }
        $original = basename(str_replace('\\', '/', (string) $file->getClientFilename()));
        $original = trim((string) preg_replace('/[\x00-\x1F\x7F"]+/', '', $original));
        if ($original === '') {
            $original = 'download.bin';
        }
        if (mb_strlen($original) > 180) {
            $original = mb_substr($original, 0, 180);
        }
        $ext = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));
        if (!preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
            $ext = 'bin';
        }
        $dir = $this->rt->config->downloadsDir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new ValidationException($this->rt->translations()->get('upload_failed', $locale));
        }
        $stored = 'file-' . bin2hex(random_bytes(12)) . '.' . $ext;
        $target = $dir . '/' . $stored;
        try {
            $file->moveTo($target);
        } catch (\Throwable) {
            throw new ValidationException($this->rt->translations()->get('upload_failed', $locale));
        }
        @chmod($target, 0640);
        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi !== false) {
                $detected = finfo_file($fi, $target);
                if (is_string($detected) && $detected !== '') {
                    $mime = $detected;
                }
            }
        }
        return ['filename' => $stored, 'original_name' => $original, 'mime' => $mime, 'size' => $size];
    }


    public function downloads(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $perPage = $this->rt->itemsPerPage($request);
        $query = $request->getQueryParams();
        $q = trim((string) (is_string($query['q'] ?? null) ? $query['q'] : ''));
        $total = $this->repo()->count($q);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min((int) ($query['page'] ?? '1'), $totalPages));
        $sortVars = TableSort::vars('downloads', $locale, $q, $query, $perPage, $page);
        $vars = array_merge($this->tableListVars('downloads', $sortVars, $q, $page), [
            'perPage' => $perPage,
            'items' => $this->repo()->paginated($q, $perPage, ($page - 1) * $perPage, $sortVars['sort'], $sortVars['dir']),
            'totalPages' => $totalPages,
            'pageUrl' => static fn(int $p): string => TableSort::pageUrl('downloads', $locale, $q, $sortVars['sort'], $sortVars['dir'], $p, $perPage),
        ]);
        return $this->render($request, 'downloads', $vars, 'manage_downloads');
    }

    public function downloadNew(Request $request, Response $response): Response
    {
        $vars = [
            'download' => null,
            'error' => null,
            'old' => ['title' => '', 'description' => ''],
        ];
        return $this->render($request, 'download_form', $vars, 'new_download', 200, true);
    }

    /** @return array{title: string, description: string} */
    private function downloadInput(Request $request): array
    {
        $data = (array) $request->getParsedBody();
        return [
            'title' => trim((string) ($data['title'] ?? '')),
            'description' => trim((string) ($data['description'] ?? '')),
        ];
    }

    public function downloadCreate(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $in = $this->downloadInput($request);
        $old = ['title' => $in['title'], 'description' => $in['description']];
        $stored = null;
        try {
            if ($in['title'] === '') {
                throw new ValidationException($this->rt->translations()->get('title_required', $locale));
            }
            $file = $this->uploadedFile($request, 'file');
            if ($file === null) {
                throw new ValidationException($this->rt->translations()->get('file_required', $locale));
            }
            $stored = $this->storeDownloadUpload($file, $locale);
            $this->repo()->create(
                $in['title'],
                rich_text_store($in['description']),
                $stored['filename'],
                $stored['original_name'],
                $stored['mime'],
                $stored['size']
            );
        } catch (ValidationException $e) {
            if ($stored !== null) {
                @unlink($this->rt->config->downloadsDir() . '/' . $stored['filename']);
            }
            $vars = ['download' => null, 'error' => $this->exceptionMessage($e, $locale), 'old' => $old];
            return $this->render($request, 'download_form', $vars, 'new_download', 422, true);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $locale));
        return redirect($response, '/admin/downloads?lang=' . rawurlencode($locale));
    }

    public function downloadEdit(Request $request, Response $response, array $args): Response
    {
        $download = $this->repo()->find((int) $args['id']);
        if ($download === null) {
            throw new NotFoundException($this->rt->translations()->get('download_not_found', $this->rt->localeFromRequest($request)));
        }
        $vars = ['download' => $download, 'error' => null, 'old' => $download];
        return $this->render($request, 'download_form', $vars, 'edit_download', 200, true);
    }

    public function downloadUpdate(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $locale = $this->rt->localeFromRequest($request);
        $download = $this->repo()->find($id);
        if ($download === null) {
            throw new NotFoundException($this->rt->translations()->get('download_not_found', $locale));
        }
        $in = $this->downloadInput($request);
        $old = ['id' => $id, 'title' => $in['title'], 'description' => $in['description']];
        $stored = null;
        try {
            if ($in['title'] === '') {
                throw new ValidationException($this->rt->translations()->get('title_required', $locale));
            }
            $file = $this->uploadedFile($request, 'file');
            if ($file !== null) {
                $stored = $this->storeDownloadUpload($file, $locale);
            }
            $this->repo()->update($id, $in['title'], rich_text_store($in['description']));
            if ($stored !== null) {
                $this->repo()->setFile($id, $stored['filename'], $stored['original_name'], $stored['mime'], $stored['size']);
                $oldFile = basename((string) $download['filename']);
                if ($oldFile !== '' && $oldFile !== $stored['filename']) {
                    @unlink($this->rt->config->downloadsDir() . '/' . $oldFile);
                }
            }
        } catch (ValidationException $e) {
            if ($stored !== null) {
                @unlink($this->rt->config->downloadsDir() . '/' . $stored['filename']);
            }
            $vars = ['download' => $download, 'error' => $this->exceptionMessage($e, $locale), 'old' => $old];
            return $this->render($request, 'download_form', $vars, 'edit_download', 422, true);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $locale));
        return redirect($response, '/admin/downloads?lang=' . rawurlencode($locale));
    }

    public function downloadDelete(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $locale = $this->rt->localeFromRequest($request);
        $download = $this->repo()->find($id);
        if ($download === null) {
            throw new NotFoundException($this->rt->translations()->get('download_not_found', $locale));
        }
        $this->repo()->delete($id);
        $warning = !$this->deleteDownloadFile((string) $download['filename']);
        $this->flash('success', $this->rt->translations()->get('deleted', $locale));
        if ($warning) {
            $this->flash('error', $this->rt->translations()->get('bulk_file_cleanup_warning', $locale));
        }
        return redirect($response, '/admin/downloads?lang=' . rawurlencode($locale));
    }

}
