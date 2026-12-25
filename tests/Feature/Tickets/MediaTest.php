<?php

namespace Tests\Feature\Tickets;

use App\Domains\Identity\Enums\Role;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Scanning\VirusScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Storage::fake('local');
    }

    private function scanner(bool $clean): void
    {
        $this->app->bind(VirusScanner::class, fn () => new class($clean) implements VirusScanner
        {
            public function __construct(private bool $clean) {}

            public function isClean($stream): bool
            {
                return $this->clean;
            }
        });
    }

    public function test_a_clean_photo_leaves_quarantine_and_an_infected_one_is_deleted(): void
    {
        $ticket = $this->ticket();
        $admin = $this->member(Role::Admin);

        foreach ([true, false] as $clean) {
            $this->scanner($clean);
            $this->actingAs($admin)->post("/tickets/{$ticket->id}/media", [
                'file' => UploadedFile::fake()->image('photo.jpg', 40, 40), 'stage' => 'request',
            ])->assertSessionHasNoErrors();
        }

        $this->inTenant(function () use ($admin) {
            [$ok, $bad] = Media::orderBy('id')->get();
            $this->assertSame('clean', $ok->getAttribute('status'));
            $this->assertStringStartsWith('tenants/', $ok->getAttribute('path'));
            $this->assertSame('rejected', $bad->getAttribute('status'));
            Storage::disk('local')->assertMissing($bad->getAttribute('path'));
            $this->actingAs($admin)->get("/media/{$ok->id}")->assertOk();
            $this->actingAs($admin)->get("/media/{$bad->id}")->assertNotFound();
        });
    }

    public function test_a_disguised_file_and_a_sixth_photo_are_refused(): void
    {
        $this->scanner(true);
        $ticket = $this->ticket();
        $admin = $this->member(Role::Admin);
        $send = fn (UploadedFile $f) => $this->actingAs($admin)->post("/tickets/{$ticket->id}/media", ['file' => $f, 'stage' => 'request']);

        // Un vrai fichier : les faux de Laravel déduisent le type du nom.
        $path = (string) tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, '<?php echo 1;');
        $send(new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true))->assertSessionHasErrors('file');

        foreach (range(1, 5) as $i) {
            $send(UploadedFile::fake()->image("p{$i}.png"))->assertSessionHasNoErrors();
        }
        $send(UploadedFile::fake()->image('p6.png'))->assertSessionHasErrors('file');
    }
}
