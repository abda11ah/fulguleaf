<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\EditorTrix\Controllers;

use Pluxleaf\Controllers\AdminController;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use function Pluxleaf\Helpers\url;

class TrixAdminController extends AdminController
{
    /**
     * AJAX image upload for the Trix "insert image" toolbar button. Stores
     * validated raster images under storage/uploads and returns their URL so
     * Trix can attach them and persist them in the rendered article/page HTML.
     */
    public function uploadTrixImage(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $t = $this->rt->translations();
        $file = $this->uploadedFile($request, 'file');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return $this->jsonResponse(['error' => $t->get('file_required', $locale)], 422);
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            return $this->jsonResponse(['error' => $t->get('upload_failed', $locale)], 422);
        }
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_IMAGE_BYTES) {
            return $this->jsonResponse(['error' => $t->get('file_too_large', $locale)], 422);
        }
        $tmp = $file->getStream()->getMetadata('uri');
        $info = is_string($tmp) && is_file($tmp) ? @getimagesize($tmp) : false;
        $types = [
            IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
            IMAGETYPE_PNG => ['png', 'image/png'],
            IMAGETYPE_GIF => ['gif', 'image/gif'],
            IMAGETYPE_WEBP => ['webp', 'image/webp'],
        ];
        $imageType = is_array($info) ? (int) ($info[2] ?? 0) : 0;
        if (!isset($types[$imageType])) {
            return $this->jsonResponse(['error' => $t->get('trix_image_invalid', $locale)], 422);
        }
        $dir = $this->rt->config->uploadsDir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            return $this->jsonResponse(['error' => $t->get('upload_failed', $locale)], 422);
        }
        $filename = 'trix-' . bin2hex(random_bytes(12)) . '.' . $types[$imageType][0];
        try {
            $file->moveTo($dir . '/' . $filename);
        } catch (\Throwable) {
            return $this->jsonResponse(['error' => $t->get('upload_failed', $locale)], 422);
        }
        @chmod($dir . '/' . $filename, 0640);
        $url = url('/media/' . $filename);
        return $this->jsonResponse([
            'url' => $url,
            'href' => $url,
            'filename' => $filename,
            'content_type' => $types[$imageType][1],
            'size' => $size,
        ]);
    }

}
