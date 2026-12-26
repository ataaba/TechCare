<?php

namespace Tests\Feature\Tickets;

use App\Domains\Identity\Enums\Role;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Scanning\NullScanner;
use App\Domains\Media\Scanning\VirusScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** Envoi direct contre un vrai serveur compatible S3 (docker compose up -d s3). */
class DirectUploadTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private const SIZE = 6 * 1024 * 1024;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->app->bind(VirusScanner::class, NullScanner::class);
    }

    private function useStorageServer(): void
    {
        $socket = @fsockopen('127.0.0.1', 9100, $code, $error, 1);

        if ($socket === false) {
            $this->markTestSkipped('Serveur de stockage absent : docker compose up -d s3');
        }

        fclose($socket);
        config([
            'techcare.media.disk' => 's3',
            'filesystems.disks.s3.key' => 'test', 'filesystems.disks.s3.secret' => 'test',
            'filesystems.disks.s3.region' => 'us-east-1', 'filesystems.disks.s3.bucket' => 'techcare',
            'filesystems.disks.s3.endpoint' => 'http://127.0.0.1:9100', 'filesystems.disks.s3.use_path_style_endpoint' => true,
        ]);
        Storage::forgetDisk('s3');
    }

    private function video(): string
    {
        $header = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

        return $header.random_bytes(self::SIZE - strlen($header));
    }

    /** @param  list<array{number: int, url: string}>  $parts */
    private function send(string $content, array $parts, int $partSize): void
    {
        foreach ($parts as $part) {
            Http::withBody(substr($content, ($part['number'] - 1) * $partSize, $partSize), 'application/octet-stream')
                ->put($part['url'])->throw();
        }
    }

    public function test_an_interrupted_upload_resumes_with_the_missing_part_only(): void
    {
        $this->useStorageServer();
        $ticket = $this->ticket();
        $admin = $this->member(Role::Admin);
        $base = "/tickets/{$ticket->id}/uploads";
        $content = $this->video();

        $start = $this->actingAs($admin)->postJson($base, ['name' => 'panne.mp4', 'size' => self::SIZE, 'mime' => 'video/mp4'])
            ->assertCreated()->assertJsonCount(2, 'parts')->json();
        $this->send($content, [$start['parts'][0]], $start['part_size']);
        $this->actingAs($admin)->postJson("{$base}/{$start['id']}/complete")->assertJsonValidationErrors('file');

        $resume = $this->actingAs($admin)->getJson("{$base}/{$start['id']}")->assertOk()->assertJsonCount(1, 'parts')->json();
        $this->assertSame(2, $resume['parts'][0]['number']);
        $this->send($content, $resume['parts'], $resume['part_size']);
        $this->actingAs($admin)->postJson("{$base}/{$start['id']}/complete")->assertNoContent();

        $media = $this->inTenant(fn () => Media::sole());
        $this->assertSame(['clean', self::SIZE], [$media->getAttribute('status'), $media->getAttribute('size')]);
        $this->assertStringStartsNotWith('quarantine/', $media->getAttribute('path'));
        $this->assertSame(md5($content), md5((string) Storage::disk('s3')->get($media->getAttribute('path'))));
        $this->actingAs($admin)->get("/media/{$media->id}")->assertRedirect();
    }

    public function test_content_that_is_not_what_was_announced_is_rejected(): void
    {
        $this->useStorageServer();
        $ticket = $this->ticket();
        $this->withSession(["client_tickets.{$ticket->id}" => now()->addHour()->getTimestamp()]);
        $base = "/{$this->tenant->slug}/suivi/dossiers/{$ticket->id}/uploads";

        $start = $this->postJson($base, ['name' => 'faux.mp4', 'size' => 20, 'mime' => 'video/mp4'])->assertCreated()->json();
        $this->send('ceci n’est pas un mp4', [$start['parts'][0]], $start['part_size']);
        $this->postJson("{$base}/{$start['id']}/complete")->assertJsonValidationErrors('file');

        $this->inTenant(fn () => $this->assertSame('rejected', Media::sole()->getAttribute('status')));
    }

    public function test_limits_apply_before_any_byte_is_sent(): void
    {
        $this->useStorageServer();
        $ticket = $this->ticket();
        $admin = $this->member(Role::Admin);
        $base = "/tickets/{$ticket->id}/uploads";
        $video = ['name' => 'v.mp4', 'size' => 1000, 'mime' => 'video/mp4'];

        $this->actingAs($admin)->postJson($base, [...$video, 'size' => 60 * 1024 * 1024])->assertJsonValidationErrors('file');
        $this->actingAs($admin)->postJson($base, [...$video, 'mime' => 'application/pdf'])->assertJsonValidationErrors('file');
        $first = $this->actingAs($admin)->postJson($base, $video)->assertCreated()->json();
        $this->actingAs($admin)->postJson($base, $video)->assertCreated();
        $this->actingAs($admin)->postJson($base, $video)->assertJsonValidationErrors('file');

        // Un envoi annulé libère sa place.
        $this->actingAs($admin)->deleteJson("{$base}/{$first['id']}")->assertNoContent();
        $this->actingAs($admin)->postJson($base, $video)->assertCreated();
    }

    public function test_without_compatible_storage_the_page_is_told_to_upload_normally(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->member(Role::Admin))->postJson("/tickets/{$ticket->id}/uploads", [])->assertStatus(409);
    }
}
