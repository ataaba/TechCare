<?php

namespace App\Domains\Media\Jobs;

use App\Domains\Media\Models\Media;
use App\Domains\Media\Scanning\VirusScanner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Analyse le fichier en quarantaine, retire les métadonnées des images puis le libère. */
class ScanMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public string $mediaId) {}

    public function handle(VirusScanner $scanner): void
    {
        $media = Media::find($this->mediaId);

        if ($media === null || $media->getAttribute('status') !== 'pending') {
            return;
        }

        $disk = Storage::disk(config('techcare.media.disk'));
        $path = $media->getAttribute('path');
        $stream = $disk->readStream($path);
        $clean = $scanner->isClean($stream);
        is_resource($stream) && fclose($stream);

        $content = $clean && $media->getAttribute('kind') === 'photo' ? $this->reencode((string) $disk->get($path), $media->getAttribute('mime')) : null;

        if (! $clean || $content === false) {
            $disk->delete($path);
            $media->update(['status' => 'rejected']);

            return;
        }

        $released = Str::replaceFirst('quarantine/', '', $path);

        if ($content === null) {
            $disk->move($path, $released);
        } else {
            $disk->put($released, $content);
            $disk->delete($path);
        }

        $media->update(['status' => 'clean', 'path' => $released, 'size' => $disk->size($released)]);
    }

    /** Réécrire l'image supprime EXIF (dont la position GPS) ; l'orientation est appliquée avant. */
    private function reencode(string $binary, string $mime): string|false
    {
        $size = @getimagesizefromstring($binary);

        // Refuse les images illisibles ou démesurées (bombe de décompression).
        if ($size === false || $size[0] * $size[1] > 50_000_000 || ($image = @imagecreatefromstring($binary)) === false) {
            return false;
        }

        if ($mime === 'image/jpeg') {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($binary));
            $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;

            if ($angle !== 0) {
                $image = imagerotate($image, $angle, 0) ?: $image;
            }
        }

        imagesavealpha($image, true);
        ob_start();
        $ok = match ($mime) {
            'image/png' => imagepng($image),
            'image/webp' => imagewebp($image, null, 85),
            default => imagejpeg($image, null, 85),
        };
        $output = (string) ob_get_clean();

        return $ok ? $output : false;
    }
}
