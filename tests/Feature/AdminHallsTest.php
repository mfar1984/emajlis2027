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
        $this->post('http://portal.localhost/halls', ['name' => 'Dewan baharu', 'published' => false, 'items' => $items])->assertSessionHasNoErrors();

        $plan = FloorPlan::query()->where('name', 'Dewan baharu')->sole();
        $this->assertSame([2, 22, false], [$plan->tables, $plan->seats, $plan->published]);
        $this->assertArrayNotHasKey('extra', $plan->items[1]);

        $this->put("http://portal.localhost/halls/$plan->id", ['name' => 'Dewan baharu', 'published' => true, 'items' => [$items[0]]])->assertSessionHasNoErrors();
        $this->assertSame([1, 10, true], [$plan->refresh()->tables, $plan->seats, $plan->published]);
        $this->get("http://portal.localhost/halls/$plan->id")->assertOk();
        $this->get("http://portal.localhost/halls/create?from=$plan->id")->assertOk();
        $this->delete("http://portal.localhost/halls/$plan->id")->assertRedirect('http://portal.localhost/halls');
    }

    public function test_starter_layouts_are_valid(): void
    {
        $this->assertSame(3, FloorPlan::query()->count());

        foreach (FloorPlan::all() as $plan) {
            $this->put("http://portal.localhost/halls/$plan->id", $plan->only(['name', 'published', 'items']))->assertSessionHasNoErrors();
        }

        $this->assertDatabaseMissing('audit_logs', ['event' => 'hall_updated']);
    }

    public function test_impossible_items_are_refused(): void
    {
        $save = fn (array ...$items) => $this->post('http://portal.localhost/halls', ['name' => 'X', 'published' => false, 'items' => $items]);

        $save($this->item('m1'), $this->item('m2', ['label' => 'm1']))->assertSessionHasErrors('items.1.label');
        $save($this->item('m1', ['x' => 50000]))->assertSessionHasErrors('items.0.x');
        $save($this->item('m1', ['seats' => 0, 'shape' => 'star', 'turn' => 45]))->assertSessionHasErrors(['items.0.seats', 'items.0.shape', 'items.0.turn']);
        $save(['id' => 'k1', 'kind' => 'marker', 'x' => 1, 'y' => 1, 'turn' => 0])->assertSessionHasErrors('items.0.what');
    }

    public function test_defaults_are_shared_with_the_rest_of_the_site(): void
    {
        $this->put('http://portal.localhost/halls/defaults', ['round_seats' => 12, 'half_seats' => 5, 'square_seats' => 6, 'long_seats' => 14])->assertSessionHasNoErrors();
        $this->put('http://portal.localhost/halls/defaults', ['markers' => ['surau', 'pelamin']])->assertSessionHasNoErrors();
        $this->put('http://portal.localhost/halls/defaults', ['seat_numbers' => false, 'lock_reserved' => true])->assertSessionHasNoErrors();

        $this->assertSame(['round_seats' => 12, 'half_seats' => 5, 'square_seats' => 6, 'long_seats' => 14, 'markers' => ['pelamin', 'surau'], 'seat_numbers' => false, 'lock_reserved' => true], config('site.floor'));
    }

    public function test_viewing_does_not_allow_changing(): void
    {
        $this->actingAs(Staff::factory()->can(['halls.view'])->create(), 'staff');

        foreach (['layouts', 'tables', 'markers', 'protocol'] as $tab) {
            $this->get("http://portal.localhost/halls?tab=$tab")->assertOk();
        }

        $id = FloorPlan::query()->value('id');
        $this->get("http://portal.localhost/halls/$id")->assertOk();
        $this->get('http://portal.localhost/halls/create')->assertForbidden();
        $this->put("http://portal.localhost/halls/$id", [])->assertForbidden();
        $this->put('http://portal.localhost/halls/defaults', [])->assertForbidden();
        $this->delete("http://portal.localhost/halls/$id")->assertForbidden();
    }
}
