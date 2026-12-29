<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Staff;
use App\Support\HallScreen;
use App\Support\ScreenDecor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScreenDecorTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private string $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        $this->event = Event::query()->create(['customer_id' => $customer->id, 'name' => 'Hari Sukan', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => now()]);
        $this->event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90, 'hall_display' => true])->save();
        $this->page = "/events/{$this->event->id}/screen/design";
        $this->actingAs($customer, 'customer');
    }

    private function logo(): string
    {
        return collect($this->postJson($this->page, ['logo_file' => UploadedFile::fake()->image('logo.png', 60, 30)])->assertOk()->json('decor.logos'))->last()['id'];
    }

    public function test_an_open_screen_follows_the_background_and_logos(): void
    {
        $url = parse_url(HallScreen::url($this->event), PHP_URL_PATH);
        $version = $this->get("$url/items")->assertJsonPath('items.decor.back', null)->assertJsonPath('items.decor.logos', [])->json('version');
        [$one, $two] = [$this->logo(), $this->logo()];
        $this->postJson($this->page, ['back_file' => UploadedFile::fake()->image('latar.jpg', 160, 90)])->assertOk()->assertJsonPath('decor.back', 'photo');
        $this->postJson($this->page, ['logos' => [['id' => $two, 'x' => 100, 'y' => 12.5, 'size' => 20, 'plate' => true]]])->assertOk();

        $decor = $this->get("$url/items?v=$version")->assertOk()->json('items.decor');
        $this->assertSame([$one, $two], array_column($decor['logos'], 'id'));
        // Dua logo baharu tidak bertindih, dan logo yang tidak disentuh kekal di tempatnya.
        $this->assertNotSame(50, $decor['logos'][1]['x']);
        $this->assertEquals(['id' => $two, 'x' => 100, 'y' => 12.5, 'size' => 20, 'plate' => true], $decor['logos'][1]);

        // Komputer dewan tidak log masuk, tetapi alamat rahsianya membuka fail itu.
        auth('customer')->logout();
        $this->get($url)->assertOk()->assertSee('files\/:id', false);
        foreach ([$one, $two, $decor['file']] as $file) {
            $this->get("$url/files/$file")->assertOk();
            $this->get("/screen/aaaa-bbbb-cccc/files/$file")->assertNotFound();
        }
        $this->get("$url/files/lain")->assertNotFound();
    }

    public function test_replaced_and_removed_files_are_deleted(): void
    {
        $id = $this->logo();
        $photo = fn () => $this->postJson($this->page, ['back_file' => UploadedFile::fake()->image('latar.jpg', 160, 90)])->assertOk();
        $photo();
        $photo();
        $this->assertCount(2, Storage::disk('local')->allFiles('skrin'));

        // Warna sementara tidak membuang gambar, jadi ia boleh dipilih semula.
        $this->postJson($this->page, ['back' => 'colour', 'colour' => '#ffffff'])->assertJsonPath('decor.light', true);
        $this->postJson($this->page, ['colour' => '#101010'])->assertJsonPath('decor.light', false);
        $this->postJson($this->page, ['back' => 'photo', 'fade' => 60])->assertJsonPath('decor.back', 'photo')->assertJsonPath('decor.fade', 60);
        $this->postJson($this->page, ['back' => null])->assertJsonPath('decor.back', null);
        $this->postJson($this->page, ['remove' => $id])->assertJsonPath('decor.logos', []);
        $this->assertCount(1, Storage::disk('local')->allFiles('skrin'));
        $this->event->refresh()->delete();
        $this->assertSame([], Storage::disk('local')->allFiles('skrin'));
    }

    public function test_bad_values_and_too_many_logos_are_refused(): void
    {
        $id = $this->logo();
        $this->postJson($this->page, ['back' => 'video'])->assertJsonValidationErrors('back');
        $this->postJson($this->page, ['colour' => 'red;}'])->assertJsonValidationErrors('colour');
        $this->postJson($this->page, ['logos' => [['id' => $id, 'x' => 120, 'y' => 0, 'size' => 90, 'plate' => false]]])->assertJsonValidationErrors(['logos.0.x', 'logos.0.size']);
        $this->postJson($this->page, ['logo_file' => UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml')])->assertJsonValidationErrors('logo_file');

        for ($i = 1; $i < ScreenDecor::LOGOS; $i++) {
            $this->logo();
        }
        $this->postJson($this->page, ['logo_file' => UploadedFile::fake()->image('lebih.png')])->assertJsonValidationErrors('logo_file');
        $this->assertCount(ScreenDecor::LOGOS, Storage::disk('local')->allFiles('skrin'));
    }

    public function test_the_editor_needs_the_hall_screen(): void
    {
        $this->get($this->page)->assertOk()->assertSee('Latar, logo dan tulisan')->assertDontSee('hias.');
        $this->get("/events/{$this->event->id}/screen")->assertSee($this->page);
        // Acara kamera sahaja juga boleh menyusun skrinnya.
        $this->event->update(['camera_only' => true]);
        $this->get($this->page)->assertOk();
        $this->event->forceFill(['hall_display' => false])->save();
        $this->get($this->page)->assertRedirect("/events/{$this->event->id}/screen");
        $this->postJson($this->page, ['back' => 'colour'])->assertForbidden();
    }

    public function test_staff_arrange_it_too_and_it_is_logged(): void
    {
        $admin = "http://portal.localhost/events/{$this->event->id}/screen";
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $this->get($admin)->assertOk()->assertSee('Background, logos and text');
        $this->get("$admin/try")->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $id = $this->postJson($admin, ['logo_file' => UploadedFile::fake()->image('logo.png')])->assertOk()->json('decor.logos.0.id');
        $this->get("$admin/files/$id")->assertOk();
        $this->postJson($admin, ['back' => 'colour', 'colour' => '#6d2c3a'])->assertOk();
        $this->assertSame(2, AuditLog::query()->where('event', 'event_updated')->count());
        $this->assertNotSame('admin.events.screen_back', __('admin.events.screen_back'));
    }

    public function test_the_event_text_can_be_hidden_moved_and_resized(): void
    {
        $url = parse_url(HallScreen::url($this->event), PHP_URL_PATH);
        $first = ['on' => true, 'kind' => true, 'name' => true, 'count' => true, 'x' => null, 'y' => null, 'size' => 100];
        $version = $this->get("$url/items")->assertJsonPath('items.decor.text', $first)->json('version');

        $this->postJson($this->page, ['text' => ['x' => 100, 'y' => 2.5, 'size' => 60, 'count' => false]])->assertOk();
        $logo = $this->logo();
        $decor = $this->get("$url/items?v=$version")->assertOk()->json('items.decor');
        $this->assertEquals([...$first, 'count' => false, 'x' => 100, 'y' => 2.5, 'size' => 60], $decor['text']);
        $this->assertSame([$logo], array_column($decor['logos'], 'id'));

        // Disorok tanpa hilang tempatnya, kemudian kembali ke tempat asal gaya.
        $this->postJson($this->page, ['text' => ['on' => false]])->assertOk()->assertJsonPath('decor.text.on', false)->assertJsonPath('decor.text.size', 60);
        $this->postJson($this->page, ['text' => $first])->assertOk()->assertJsonPath('decor.text', $first);

        foreach ([['x' => 101, 'y' => 1], ['x' => 5], ['size' => 10], ['on' => 'ya'], ['lain' => 1]] as $bad) {
            $this->postJson($this->page, ['text' => $bad])->assertUnprocessable();
        }
    }
}
