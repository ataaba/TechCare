<?php

namespace App\Domains\Media\Actions;

use App\Domains\Media\Jobs\ScanMedia;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Storage\MultipartStorage;
use App\Domains\Platform\Support\Quota;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** CLI-02 : envoi direct avec reprise. Le fichier reste en quarantaine jusqu'à l'analyse. */
class DirectUpload
{
    public function __construct(private MultipartStorage $storage, private StoreMedia $rules) {}

    public function start(Ticket $ticket, string $name, int $size, string $mime, ?User $actor = null, string $stage = 'request'): Media
    {
        [$kind, $extension] = StoreMedia::TYPES[$mime] ?? $this->fail('Formats acceptés : JPEG, PNG, WebP, MP4.');

        if ($size > config("techcare.media.{$kind}.max_bytes")) {
            $this->fail('Fichier trop volumineux.');
        }

        return DB::transaction(function () use ($ticket, $name, $size, $mime, $actor, $stage, $kind, $extension): Media {
            Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $this->rules->ensureRoom($ticket, $stage, $kind);
            app(Quota::class)->ensureStorage($size);

            $path = $this->rules->directory($ticket).'/'.strtolower((string) Str::ulid()).".{$extension}";

            return Media::create([
                'ticket_id' => $ticket->id, 'uploaded_by_id' => $actor?->id, 'stage' => $stage, 'kind' => $kind,
                'path' => $path, 'original_name' => Str::limit(basename($name), 200, ''), 'mime' => $mime,
                'size' => $size, 'status' => 'uploading', 'upload_id' => $this->storage->start($path, $mime),
            ]);
        });
    }

    /**
     * Morceaux qu'il reste à envoyer, avec une adresse signée pour chacun.
     *
     * @return array{id: string, part_size: int, parts: list<array{number: int, url: string}>}
     */
    public function pending(Media $media): array
    {
        $path = $media->getAttribute('path');
        $uploadId = $media->getAttribute('upload_id');
        $received = $this->storage->parts($path, $uploadId);
        $missing = array_values(array_diff(range(1, $this->partCount($media)), array_keys($received)));

        return [
            'id' => $media->id,
            'part_size' => MultipartStorage::PART_SIZE,
            'parts' => array_map(fn (int $n) => ['number' => $n, 'url' => $this->storage->partUrl($path, $uploadId, $n)], $missing),
        ];
    }

    /** La taille et le type annoncés sont revérifiés sur le fichier réellement reçu. */
    public function finish(Media $media): void
    {
        $path = $media->getAttribute('path');
        $uploadId = $media->getAttribute('upload_id');
        $parts = $this->storage->parts($path, $uploadId);

        if (count($parts) !== $this->partCount($media)) {
            $this->fail('L’envoi est incomplet.');
        }

        $this->storage->finish($path, $uploadId, $parts);
        $disk = Storage::disk(config('techcare.media.disk'));
        $stream = $disk->readStream($path);
        $head = (string) fread($stream, 65536);
        fclose($stream);

        if ($disk->size($path) !== $media->getAttribute('size') || (new \finfo(FILEINFO_MIME_TYPE))->buffer($head) !== $media->getAttribute('mime')) {
            $disk->delete($path);
            $media->update(['status' => 'rejected', 'upload_id' => null]);
            $this->fail('Le fichier reçu ne correspond pas à ce qui était annoncé.');
        }

        $media->update(['status' => 'pending', 'upload_id' => null]);
        ScanMedia::dispatch($media->id)->afterCommit();
    }

    public function cancel(Media $media): void
    {
        $this->storage->abort($media->getAttribute('path'), $media->getAttribute('upload_id'));
        $media->delete();
    }

    private function partCount(Media $media): int
    {
        return max(1, (int) ceil($media->getAttribute('size') / MultipartStorage::PART_SIZE));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
