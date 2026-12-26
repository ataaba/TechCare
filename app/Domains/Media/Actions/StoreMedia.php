<?php

namespace App\Domains\Media\Actions;

use App\Domains\Media\Jobs\ScanMedia;
use App\Domains\Media\Models\Media;
use App\Domains\Platform\Support\Quota;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** CLI-02 : contrôle du type réel, des tailles et des quotas, puis quarantaine. */
class StoreMedia
{
    public const TYPES = [
        'image/jpeg' => ['photo', 'jpg'], 'image/png' => ['photo', 'png'],
        'image/webp' => ['photo', 'webp'], 'video/mp4' => ['video', 'mp4'],
    ];

    public function handle(Ticket $ticket, UploadedFile $file, ?User $actor = null, string $stage = 'request'): Media
    {
        // Type lu dans le contenu, pas dans le nom ni l'en-tête envoyés par le navigateur.
        [$kind, $extension] = self::TYPES[$file->getMimeType()] ?? $this->fail('Formats acceptés : JPEG, PNG, WebP, MP4.');
        $limits = config("techcare.media.{$kind}");

        if ($file->getSize() > $limits['max_bytes']) {
            $this->fail('Fichier trop volumineux.');
        }

        return DB::transaction(function () use ($ticket, $file, $actor, $stage, $kind, $extension): Media {
            Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $this->ensureRoom($ticket, $stage, $kind);
            app(Quota::class)->ensureStorage((int) $file->getSize());

            $path = $file->storeAs($this->directory($ticket), strtolower((string) Str::ulid()).".{$extension}", config('techcare.media.disk'));

            $media = Media::create([
                'ticket_id' => $ticket->id, 'uploaded_by_id' => $actor?->id, 'stage' => $stage, 'kind' => $kind,
                'path' => $path, 'original_name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
                'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'status' => 'pending',
            ]);

            ScanMedia::dispatch($media->id)->afterCommit();

            return $media;
        });
    }

    /** À appeler dans une transaction, le dossier verrouillé. */
    public function ensureRoom(Ticket $ticket, string $stage, string $kind): void
    {
        $count = Media::where('ticket_id', $ticket->id)->where('stage', $stage)->where('kind', $kind)->where('status', '!=', 'rejected')->count();

        if ($count >= config("techcare.media.{$kind}.max_count")) {
            $this->fail('Nombre maximal de fichiers atteint.');
        }
    }

    /** Emplacement de quarantaine d'un nouveau fichier. */
    public function directory(Ticket $ticket): string
    {
        return "quarantine/tenants/{$ticket->getAttribute('tenant_id')}/tickets/{$ticket->id}";
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
