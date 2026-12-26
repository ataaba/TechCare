<?php

namespace App\Domains\Media\Storage;

use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

/**
 * Envoi en morceaux vers un stockage compatible S3 (Cloudflare R2) : le navigateur envoie chaque
 * morceau à une adresse signée, et ne renvoie que ceux qui manquent après une coupure.
 */
class MultipartStorage
{
    /** Taille minimale imposée par S3, hors dernier morceau. */
    public const PART_SIZE = 5 * 1024 * 1024;

    public function available(): bool
    {
        return config('filesystems.disks.'.config('techcare.media.disk').'.driver') === 's3';
    }

    public function start(string $key, string $mime): string
    {
        return $this->client()->createMultipartUpload([...$this->object($key), 'ContentType' => $mime])['UploadId'];
    }

    public function partUrl(string $key, string $uploadId, int $number): string
    {
        $command = $this->client()->getCommand('UploadPart', [...$this->object($key), 'UploadId' => $uploadId, 'PartNumber' => $number]);

        return (string) $this->client()->createPresignedRequest($command, '+60 minutes')->getUri();
    }

    /** @return array<int, array{PartNumber: int, ETag: string}> morceaux déjà reçus, indexés par numéro */
    public function parts(string $key, string $uploadId): array
    {
        $parts = [];

        foreach ($this->client()->getPaginator('ListParts', [...$this->object($key), 'UploadId' => $uploadId]) as $page) {
            foreach ($page['Parts'] ?? [] as $part) {
                $parts[(int) $part['PartNumber']] = ['PartNumber' => (int) $part['PartNumber'], 'ETag' => $part['ETag']];
            }
        }

        ksort($parts);

        return $parts;
    }

    /** @param  array<int, array{PartNumber: int, ETag: string}>  $parts */
    public function finish(string $key, string $uploadId, array $parts): void
    {
        $this->client()->completeMultipartUpload([
            ...$this->object($key), 'UploadId' => $uploadId, 'MultipartUpload' => ['Parts' => array_values($parts)],
        ]);
    }

    public function abort(string $key, string $uploadId): void
    {
        $this->client()->abortMultipartUpload([...$this->object($key), 'UploadId' => $uploadId]);
    }

    /** @return array{Bucket: string, Key: string} */
    private function object(string $key): array
    {
        return ['Bucket' => (string) config('filesystems.disks.'.config('techcare.media.disk').'.bucket'), 'Key' => $key];
    }

    private function client(): S3Client
    {
        $disk = Storage::disk(config('techcare.media.disk'));
        throw_unless($disk instanceof AwsS3V3Adapter, \LogicException::class, 'Le stockage des fichiers n’est pas compatible S3.');

        return $disk->getClient();
    }
}
