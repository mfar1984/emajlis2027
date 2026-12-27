<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AdminPackagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    public function test_prices_and_days_change_everywhere_on_the_site(): void
    {
        $this->put('/admin/packages/double', ['price' => 169, 'was' => 189, 'days' => 200, 'recommended' => true])->assertSessionHasNoErrors();
        $this->put('/admin/packages/basic', ['price' => 109, 'was' => null, 'days' => 100, 'recommended' => false])->assertSessionHasNoErrors();
        $this->put('/admin/packages/corporate', ['price' => 599, 'was' => null, 'days' => 365, 'events' => 8, 'recommended' => false])->assertSessionHasNoErrors();

        $this->assertSame('double', config('site.recommended_plan'));
        $this->get('/')->assertSee(['RM109', 'RM169', 'Majlis kedua hanya RM60', 'Galeri aktif 200 hari', 'Bila tempoh 100 hari bermula?', 'Sehingga 8 majlis']);
        $this->actingAs($this->customer(), 'customer')->post('/en/kad-digital/songket/tempah', ['type' => 'resepsi', 'name' => 'Aina & Zaki']);
        $this->get('/en/tempah/pakej')->assertSee(['RM109', 'RM169', 'Gallery open for 200 days']);
        $this->assertSame(['price', 'was', 'days', 'recommended'], array_column(AuditLog::query()->where('event', 'package_updated')->first()->changes, 'field'));
    }

    private function customer(): Customer
    {
        return Customer::query()->create(['name' => 'Aina', 'email' => 'aina@example.com', 'locale' => 'en']);
    }

    public function test_impossible_prices_are_refused(): void
    {
        $this->put('/admin/packages/double', ['price' => 99, 'was' => null, 'days' => 120, 'recommended' => false])->assertSessionHasErrors('price');
        $this->put('/admin/packages/basic', ['price' => 99, 'was' => 50, 'days' => 90, 'recommended' => true])->assertSessionHasErrors('was');
        $this->put('/admin/packages/tiada', [])->assertNotFound();
    }

    public function test_an_add_on_needs_a_price_before_it_is_sold(): void
    {
        $this->put('/admin/packages/addons/hall', ['price' => null, 'on' => true])->assertSessionHasErrors('price');
        $this->put('/admin/packages/addons/hall', ['price' => 49, 'on' => true])->assertSessionHasNoErrors();
        $this->assertSame(['price' => 49, 'on' => true], config('site.addons.hall'));
    }

    public function test_filters_follow_the_demo_and_one_must_stay_on(): void
    {
        $this->put('/admin/packages/filters', ['tones' => []])->assertSessionHasErrors('tones');
        $this->put('/admin/packages/filters', ['tones' => ['mono', 'classic']])->assertSessionHasNoErrors();
        $this->get('/en')->assertSee("camera('classic')", false)->assertDontSee("tone = 'warm'", false);
    }

    public function test_viewing_does_not_allow_changing(): void
    {
        $this->actingAs(Staff::factory()->can(['packages.view'])->create(), 'staff');

        foreach (['packages', 'addons', 'filters'] as $tab) {
            $this->get("/admin/packages?tab=$tab")->assertOk();
        }

        $this->put('/admin/packages/basic', [])->assertForbidden();
        $this->put('/admin/packages/addons/hall', [])->assertForbidden();
        $this->put('/admin/packages/filters', [])->assertForbidden();
    }
}
