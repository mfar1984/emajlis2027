<?php

namespace Tests\Feature;

use App\Models\FloorPlan;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AdminHallsTest extends TestCase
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

    private function item(string $id, array $changes = []): array
    {
        return ['id' => $id, 'kind' => 'table', 'shape' => 'round', 'label' => strtoupper($id), 'seats' => 10, 'role' => 'guest', 'x' => 100, 'y' => 100, 'turn' => 0, ...$changes];
    }

    public function test_a_layout_is_saved_with_its_totals(): void
    {
        $items = [$this->item('m1'), $this->item('m2', ['shape' => 'long', 'seats' => 12, 'role' => 'vip', 'turn' => 90, 'extra' => 'x']), ['id' => 'k1', 'kind' => 'marker', 'what' => 'stage', 'x' => 450, 'y' => 40, 'turn' => 0]];
        $this->post('/admin/halls', ['name' => 'Dewan baharu', 'published' => false, 'items' => $items])->assertSessionHasNoErrors();

        $plan = FloorPlan::query()->where('name', 'Dewan baharu')->sole();
        $this->assertSame([2, 22, false], [$plan->tables, $plan->seats, $plan->published]);
        $this->assertArrayNotHasKey('extra', $plan->items[1]);

        $this->put("/admin/halls/$plan->id", ['name' => 'Dewan baharu', 'published' => true, 'items' => [$items[0]]])->assertSessionHasNoErrors();
        $this->assertSame([1, 10, true], [$plan->refresh()->tables, $plan->seats, $plan->published]);
        $this->get("/admin/halls/$plan->id")->assertOk();
        $this->get("/admin/halls/create?from=$plan->id")->assertOk();
        $this->delete("/admin/halls/$plan->id")->assertRedirect('/admin/halls');
    }

    public function test_starter_layouts_are_valid(): void
    {
        $this->assertSame(3, FloorPlan::query()->count());

        foreach (FloorPlan::all() as $plan) {
            $this->put("/admin/halls/$plan->id", $plan->only(['name', 'published', 'items']))->assertSessionHasNoErrors();
        }

        $this->assertDatabaseMissing('audit_logs', ['event' => 'hall_updated']);
    }

    public function test_impossible_items_are_refused(): void
    {
        $save = fn (array ...$items) => $this->post('/admin/halls', ['name' => 'X', 'published' => false, 'items' => $items]);

        $save($this->item('m1'), $this->item('m2', ['label' => 'm1']))->assertSessionHasErrors('items.1.label');
        $save($this->item('m1', ['x' => 50000]))->assertSessionHasErrors('items.0.x');
        $save($this->item('m1', ['seats' => 0, 'shape' => 'star', 'turn' => 45]))->assertSessionHasErrors(['items.0.seats', 'items.0.shape', 'items.0.turn']);
        $save(['id' => 'k1', 'kind' => 'marker', 'x' => 1, 'y' => 1, 'turn' => 0])->assertSessionHasErrors('items.0.what');
    }

    public function test_defaults_are_shared_with_the_rest_of_the_site(): void
    {
        $this->put('/admin/halls/defaults', ['round_seats' => 12, 'half_seats' => 5, 'square_seats' => 6, 'long_seats' => 14])->assertSessionHasNoErrors();
        $this->put('/admin/halls/defaults', ['markers' => ['surau', 'pelamin']])->assertSessionHasNoErrors();
        $this->put('/admin/halls/defaults', ['seat_numbers' => false, 'lock_reserved' => true])->assertSessionHasNoErrors();

        $this->assertSame(['round_seats' => 12, 'half_seats' => 5, 'square_seats' => 6, 'long_seats' => 14, 'markers' => ['pelamin', 'surau'], 'seat_numbers' => false, 'lock_reserved' => true], config('site.floor'));
    }

    public function test_viewing_does_not_allow_changing(): void
    {
        $this->actingAs(Staff::factory()->can(['halls.view'])->create(), 'staff');

        foreach (['layouts', 'tables', 'markers', 'protocol'] as $tab) {
            $this->get("/admin/halls?tab=$tab")->assertOk();
        }

        $id = FloorPlan::query()->value('id');
        $this->get("/admin/halls/$id")->assertOk();
        $this->get('/admin/halls/create')->assertForbidden();
        $this->put("/admin/halls/$id", [])->assertForbidden();
        $this->put('/admin/halls/defaults', [])->assertForbidden();
        $this->delete("/admin/halls/$id")->assertForbidden();
    }
}
