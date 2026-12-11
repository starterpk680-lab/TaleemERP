<?php

namespace App\Core\Files;

use App\Core\Tenancy\TenantContext;
use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Secure uploads: allow-listed extensions per purpose, real MIME sniffing,
 * size limits, random names, private disk, images re-encoded (strips EXIF
 * and any payload hidden in the file).
 */
class FileStorage
{
    private const MIME_MAP = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'woff2' => ['font/woff2', 'application/font-woff2', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ];

    public function __construct(private TenantContext $tenant) {}

    public function store(UploadedFile $file, string $purpose, string $field = 'file'): StoredFile
    {
        $rules = config("taleem.uploads.{$purpose}") ?? throw new \InvalidArgumentException("Unknown upload purpose [{$purpose}]");

        $extension = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType(); // finfo-based, not the browser's claim

        if (! in_array($extension, $rules['extensions'], true) || ! in_array($mime, self::MIME_MAP[$extension] ?? [], true)) {
            throw ValidationException::withMessages([$field => 'This file type is not allowed.']);
        }

        if ($extension === 'woff2' && file_get_contents($file->getRealPath(), false, null, 0, 4) !== 'wOF2') {
            throw ValidationException::withMessages([$field => 'This is not a valid WOFF2 font file.']);
        }

        if ($file->getSize() > $rules['max_kb'] * 1024) {
            throw ValidationException::withMessages([$field => "The file may not be larger than {$rules['max_kb']} KB."]);
        }

        $institutionId = $this->tenant->id();
        $directory = ($institutionId ? "tenants/{$institutionId}" : 'platform')."/{$purpose}/".now()->format('Y/m');
        $name = Str::ulid()->toBase32().'.'.$extension;

        $contents = str_starts_with($mime, 'image/') ? $this->reencodeImage($file->getRealPath(), $extension) : null;

        if ($contents !== null) {
            Storage::disk('local')->put("{$directory}/{$name}", $contents);
        } else {
            Storage::disk('local')->putFileAs($directory, $file, $name);
        }

        $path = "{$directory}/{$name}";

        return StoredFile::query()->create([
            'institution_id' => $institutionId,
            'purpose' => $purpose,
            'disk' => 'local',
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'mime' => $mime,
            'size_bytes' => Storage::disk('local')->size($path),
            'sha256' => hash('sha256', Storage::disk('local')->get($path)),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Total bytes stored by an institution (plan storage limits). */
    public function usageBytes(int $institutionId): int
    {
        return (int) StoredFile::query()->where('institution_id', $institutionId)->sum('size_bytes');
    }

    private function reencodeImage(string $path, string $extension): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $raw = file_get_contents($path);
        $image = $raw !== false ? @imagecreatefromstring($raw) : false;

        if ($image === false) {
            throw ValidationException::withMessages(['file' => 'The image could not be read.']);
        }

        // Downscale very large photos to keep storage and page weight low, but keep
        // 2400 px on the longest side: a full A4 page at about 200 dpi, so small print
        // and handwriting on homework, receipts and notices stay readable.
        $width = imagesx($image);
        $height = imagesy($image);
        $max = 2400;

        if ($width > $max || $height > $max) {
            $ratio = min($max / $width, $max / $height);
            $resized = imagescale($image, (int) round($width * $ratio), (int) round($height * $ratio));
            if ($resized !== false) {
                imagedestroy($image);
                $image = $resized;
            }
        }

        ob_start();
        match ($extension) {
            'png' => (function () use ($image) {
                imagesavealpha($image, true);
                imagepng($image, null, 7);
            })(),
            'webp' => imagewebp($image, null, 82),
            default => imagejpeg($image, null, 85),
        };
        $out = (string) ob_get_clean();
        imagedestroy($image);

        return $out;
    }
}
