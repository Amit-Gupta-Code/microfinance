<?php

namespace App\Services;

use App\Exceptions\FinancialException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Private, encrypted file storage for identity documents, photos, signatures, bills and
 * agreement PDFs.
 *  - Stored on the `local` disk (storage/app/private) — never under public/.
 *  - Contents encrypted with the application key (AES-256-CBC + MAC).
 *  - Random filenames; the original name is kept only in an encrypted column.
 *  - MIME type is detected from file CONTENTS (not the client's claim).
 *  - Served only through authorized controller routes with no-store caching.
 */
class DocumentVault
{
    public const ALLOWED = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf',
    ];

    public const MAX_BYTES = 5 * 1024 * 1024;

    private string $disk = 'local';

    /** @return array{path:string, mime:string, size:int, sha256:string, original_name:string} */
    public function store(UploadedFile $file, string $folder, ?array $allowed = null): array
    {
        $allowed ??= array_keys(self::ALLOWED);
        $bytes = file_get_contents($file->getRealPath());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
        if (! in_array($mime, $allowed, true)) {
            throw new FinancialException(__('File type not allowed. Allowed: JPG, PNG, WEBP, PDF.'));
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new FinancialException(__('File is too large (max 5 MB).'));
        }

        return $this->storeBytes($bytes, $folder, $mime, $this->safeName($file->getClientOriginalName()));
    }

    /** @return array{path:string, mime:string, size:int, sha256:string, original_name:string} */
    public function storeBytes(string $bytes, string $folder, string $mime, string $originalName = 'file'): array
    {
        $folder = trim(preg_replace('/[^a-z0-9_\/-]/i', '', $folder), '/');
        $path = 'vault/'.$folder.'/'.Str::uuid().'.bin';
        Storage::disk($this->disk)->put($path, Crypt::encryptString(base64_encode($bytes)));

        return ['path' => $path, 'mime' => $mime, 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'original_name' => $originalName];
    }

    public function read(string $path): string
    {
        if (! str_starts_with($path, 'vault/') || str_contains($path, '..')) {
            abort(404);
        }
        $raw = Storage::disk($this->disk)->get($path);
        abort_if($raw === null, 404);

        return base64_decode(Crypt::decryptString($raw), true);
    }

    public function exists(?string $path): bool
    {
        return $path && Storage::disk($this->disk)->exists($path);
    }

    public function response(string $path, ?string $mime, string $downloadName, bool $inline = true): Response
    {
        $bytes = $this->read($path);
        $mime ??= (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
        $ext = self::ALLOWED[$mime] ?? 'bin';
        $name = Str::slug(pathinfo($downloadName, PATHINFO_FILENAME)) ?: 'document';

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$name.'.'.$ext.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public function dataUri(string $path, string $mime = 'image/png'): string
    {
        return 'data:'.$mime.';base64,'.base64_encode($this->read($path));
    }

    /** Decode and validate a signature_pad PNG data URL. */
    public function decodeSignature(string $dataUrl): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new FinancialException(__('Invalid signature image.'));
        }
        $bytes = base64_decode($m[1], true);
        if ($bytes === false || ! str_starts_with($bytes, "\x89PNG\r\n\x1a\n") || strlen($bytes) > 600 * 1024 || strlen($bytes) < 100) {
            throw new FinancialException(__('Invalid signature image.'));
        }

        return $bytes;
    }

    private function safeName(string $name): string
    {
        return mb_substr(preg_replace('/[^\pL\pN._ -]/u', '', $name) ?: 'file', 0, 120);
    }
}
