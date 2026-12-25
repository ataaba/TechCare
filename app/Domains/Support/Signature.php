<?php

namespace App\Domains\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Signature dessinée à l'écran, reçue en data URL PNG et conservée en privé. */
class Signature
{
    private const PREFIX = 'data:image/png;base64,';

    public static function store(string $dataUrl, string $tenantId, string $field = 'signature'): string
    {
        $binary = str_starts_with($dataUrl, self::PREFIX) ? base64_decode(substr($dataUrl, strlen(self::PREFIX)), true) : false;
        $size = $binary === false || strlen($binary) > 500_000 ? false : @getimagesizefromstring($binary);

        if ($size === false || $size[2] !== IMAGETYPE_PNG) {
            throw ValidationException::withMessages([$field => 'Signature illisible.']);
        }

        $path = "tenants/{$tenantId}/signatures/".strtolower((string) Str::ulid()).'.png';
        Storage::disk(config('techcare.media.disk'))->put($path, $binary);

        return $path;
    }

    public static function dataUri(string $path): ?string
    {
        $content = Storage::disk(config('techcare.media.disk'))->get($path);

        return $content === null ? null : self::PREFIX.base64_encode($content);
    }
}
