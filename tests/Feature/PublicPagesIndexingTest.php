<?php

namespace Tests\Feature;

use App\Services\ConsultantDirectoryService;
use Tests\TestCase;

/**
 * Pricing and contact also exist on menetzero.com, which is the copy search
 * engines should list. The app's copies stay reachable but out of the index,
 * and so do near-copies of the consultant list.
 */
class PublicPagesIndexingTest extends TestCase
{
    private const NOINDEX = '<meta name="robots" content="noindex, follow">';

    public function test_pages_duplicated_on_the_website_are_not_indexed(): void
    {
        $this->get(route('pricing'))->assertOk()->assertSee(self::NOINDEX, false);
        $this->get(route('contact'))->assertOk()->assertSee(self::NOINDEX, false);
    }

    public function test_other_public_pages_stay_indexable(): void
    {
        config(['bills.smart_inputs.enabled' => true]);

        $this->get(route('home'))->assertOk()->assertDontSee('name="robots"', false);
        $this->get(route('smart-inputs.index'))->assertOk()->assertDontSee('name="robots"', false);
    }

    public function test_an_empty_consultant_list_is_not_indexed(): void
    {
        $this->get(route('consultant-list.index'))->assertOk()->assertSee(self::NOINDEX, false);
    }

    public function test_only_the_full_consultant_list_is_indexed(): void
    {
        $this->partialMock(ConsultantDirectoryService::class)->shouldReceive('approvedCount')->andReturn(3);

        $this->get(route('consultant-list.index'))->assertOk()->assertDontSee('name="robots"', false);
        foreach ([['emirate' => 'Ajman'], ['specialty' => 'GRI standards'], ['page' => 2]] as $query) {
            $this->get(route('consultant-list.index', $query))->assertOk()->assertSee(self::NOINDEX, false);
        }
    }

    public function test_pages_link_to_icon_files_that_exist(): void
    {
        foreach (['favicon.ico', 'favicon.svg', 'favicon-192.png', 'apple-touch-icon.png'] as $file) {
            $this->assertFileExists(public_path('images/favicon/' . $file));
        }

        foreach (['home', 'login', 'admin.login'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('images/favicon/favicon.ico', false);
        }
    }
}
