<?php

namespace Tests\Concerns;

use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Tickets\Actions\CreateRequest;
use App\Domains\Tickets\Models\Ticket;

trait CreatesTickets
{
    use InteractsWithTenant;

    protected ServiceCategory $category;

    protected function setUpTickets(): void
    {
        $this->setUpTenant();
        $this->category = $this->inTenant(fn () => ServiceCategory::create(['name' => 'Informatique']));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function requestData(array $overrides = []): array
    {
        return [
            'name' => 'Fatou Ndiaye', 'contact_name' => 'Fatou Ndiaye', 'phone' => '77 123 45 67',
            'email' => 'fatou@example.com', 'category_id' => $this->category->id,
            'description' => "L'écran reste noir.", 'consent' => true, ...$overrides,
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    protected function ticket(array $overrides = []): Ticket
    {
        return $this->inTenant(fn () => app(CreateRequest::class)->handle($this->requestData($overrides)));
    }

    protected function signature(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(20, 10));

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
