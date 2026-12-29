<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Staff;
use App\Support\CardCatalog;
use App\Support\CardStudio;
use App\Support\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminCardsTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->folder = sys_get_temp_dir().'/koleksi-kad-panel-'.uniqid();
        $catalog = new CardCatalog(public_path('koleksi-kad'), $this->folder);
        $this->app->instance(CardCatalog::class, $catalog);
        $this->app->instance(CardStudio::class, new CardStudio($catalog, $this->folder));
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function values(string $slug, array $changes = []): array
    {
        return array_replace(app(CardStudio::class)->values($slug), $changes);
    }

    private function newCard(array $changes = []): array
    {
        return $this->values('mawar-senja', [
            'from' => 'mawar-senja', 'code' => '',
            'names' => ['ms' => 'Melati putih', 'en' => 'White jasmine', 'zh' => '白茉莉'],
            'stories' => ['ms' => 'Melati di waktu pagi.', 'en' => 'Jasmine in the morning.', 'zh' => '清晨的茉莉。'],
            'active' => false, ...$changes,
        ]);
    }

    public function test_a_price_change_reaches_the_shop_and_only_that_field_is_stored(): void
    {
        $this->post('http://portal.localhost/cards/mawar-senja', $this->values('mawar-senja', ['price' => 33]))->assertSessionHasNoErrors();

        $this->get('/cards/mawar-senja')->assertSee('RM33');
        $this->assertSame(['harga' => 33], File::json("$this->folder/mawar-senja/kad.json"));
        $this->assertSame('price', AuditLog::query()->where('event', 'card_updated')->sole()->changes[0]['field']);
        $this->assertNotNull(app(CardCatalog::class)->find('mawar-senja')['motion']);
    }

    public function test_saving_any_shipped_card_unchanged_stores_nothing(): void
    {
        foreach (app(CardCatalog::class)->all()->keys() as $slug) {
            $this->post("http://portal.localhost/cards/$slug", $this->values($slug))->assertSessionHasNoErrors();
            $this->assertSame([], File::json("$this->folder/$slug/kad.json"), $slug);
        }

        $this->assertDatabaseMissing('audit_logs', ['event' => 'card_updated']);
    }

    public function test_a_new_card_starts_as_a_draft_only_staff_can_preview(): void
    {
        $this->post('http://portal.localhost/cards', $this->newCard(['cover' => UploadedFile::fake()->image('muka.png', 900, 1700)]))
            ->assertSessionHasNoErrors()->assertRedirect('http://portal.localhost/cards/white-jasmine');

        $card = app(CardCatalog::class)->everything()['white-jasmine'];
        $this->assertMatchesRegularExpression('/^BU\d{3}$/', $card['code']);
        $this->assertSame([800, 1480, IMAGETYPE_WEBP], array_slice(getimagesize("$this->folder/white-jasmine/depan.webp"), 0, 3));
        $this->assertSame([480, 888], array_slice(getimagesize("$this->folder/white-jasmine/kecil.webp"), 0, 2));

        $this->get('/cards')->assertDontSee('Melati putih');
        $this->get('/cards/white-jasmine')->assertNotFound();
        $this->get('/cards/white-jasmine/book')->assertNotFound();

        $preview = $this->get('http://portal.localhost/cards/white-jasmine')->assertOk()->viewData('page')['props']['card']['preview'];
        $this->get($preview)->assertOk()->assertSee('Melati putih');

        $this->post('http://portal.localhost/cards/white-jasmine', $this->values('white-jasmine', ['active' => true]))->assertSessionHasNoErrors();
        $this->get('/cards')->assertSee('Melati putih');
        $this->get('/en/cards/white-jasmine/book')->assertOk()->assertSee('White jasmine');
    }

    public function test_a_new_cover_replaces_the_animation(): void
    {
        $this->post('http://portal.localhost/cards/mawar-senja', $this->values('mawar-senja', ['cover' => UploadedFile::fake()->image('muka.jpg', 800, 1480)]))->assertSessionHasNoErrors();

        $this->assertNull(app(CardCatalog::class)->find('mawar-senja')['motion']);
        $this->assertFileDoesNotExist("$this->folder/mawar-senja/muka.jpg");
    }

    public function test_bad_input_is_refused(): void
    {
        $this->post('http://portal.localhost/cards', $this->newCard([
            'code' => 'bu001', 'price' => -1, 'events' => [], 'theme' => 'tiada',
            'colours' => [...app(CardStudio::class)->values('songket')['colours'], 'dinding' => 'red;}body{display:none'],
            'cover' => UploadedFile::fake()->createWithContent('muka.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'),
        ]))->assertSessionHasErrors(['code', 'price', 'events', 'theme', 'colours.dinding', 'cover']);

        $this->assertDirectoryDoesNotExist($this->folder);
    }

    public function test_home_page_designs_stay_published_and_shipped_cards_cannot_be_deleted(): void
    {
        $this->post('http://portal.localhost/cards/songket', $this->values('songket', ['active' => false]))->assertSessionHasErrors('active');
        $this->post('http://portal.localhost/cards/wau-bulan', $this->values('wau-bulan', ['active' => false]))->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertDontSee('/cards/wau-bulan', false);
        $this->delete('http://portal.localhost/cards/wau-bulan')->assertNotFound();

        $this->post('http://portal.localhost/cards', $this->newCard());
        $this->delete('http://portal.localhost/cards/white-jasmine')->assertRedirect('http://portal.localhost/cards?tab=drafts');
        $this->assertDirectoryDoesNotExist("$this->folder/white-jasmine");
    }

    public function test_themes_can_be_added_renamed_and_removed_when_empty(): void
    {
        $this->post('http://portal.localhost/cards/themes', ['names' => ['ms' => 'Pantai', 'en' => 'Beach', 'zh' => '海滩']])->assertSessionHasNoErrors();
        $this->get('/en/cards')->assertSee('Beach');

        $this->put('http://portal.localhost/cards/themes/bunga', ['names' => ['ms' => 'Taman', 'en' => 'Garden', 'zh' => '花园']])->assertSessionHasNoErrors();
        $this->get('/en/cards')->assertSee('Garden');
        $this->delete('http://portal.localhost/cards/themes/bunga')->assertForbidden();

        $this->delete('http://portal.localhost/cards/themes/beach')->assertSessionHasNoErrors();
        $this->get('/en/cards')->assertDontSee('Beach');
    }

    private function event(bool $active): Event
    {
        $customer = Customer::query()->firstOrCreate(['email' => 'nadia@contoh.my'], ['name' => 'Nadia', 'phone' => '60123456789', 'locale' => 'ms']);
        $event = $customer->events()->create(['name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => '2027-01-01 03:00:00']);
        $event->forceFill(['active' => $active, 'plan' => $active ? 'basic' : null])->save();

        return $event;
    }

    public function test_a_new_original_look_reaches_the_shop_but_not_cards_already_active(): void
    {
        $active = $this->event(true);
        $waiting = $this->event(false);
        // Kunci borang rawak setiap kali, dan alamat gambar membawa domain panel selepas permintaan admin dalam ujian.
        $card = fn () => preg_replace('/(name="kunci" value=")[^"]*/', '$1', str_replace('//portal.localhost', '//localhost', $this->get("/k/$active->slug")->assertOk()->getContent()));
        $before = $card();
        $url = 'http://portal.localhost/cards/mawar-senja';

        // Harga bukan rupa, jadi tiada salinan dibuat.
        $this->post($url, $this->values('mawar-senja', ['price' => 41]))->assertSessionHasNoErrors();
        $this->assertNull($active->refresh()->card_version);

        $look = ['font' => 'pacifico', 'opening' => 'surat', 'seal' => 'lilin', 'mark' => 'cincin', 'seal_colour' => '#224466', 'motif' => 'songket', 'cover' => UploadedFile::fake()->image('muka.jpg', 800, 1480)];
        $this->post($url, $this->values('mawar-senja', $look))->assertSessionHasNoErrors();

        foreach (['/cards/mawar-senja', '/cards'] as $page) {
            $this->get($page)->assertOk()->assertSee('data-bukaan="surat"', false)->assertSee('data-huruf="sendiri"', false)->assertSee("--h-nama:'Pacifico'", false);
        }

        $this->get('/cards/mawar-senja')->assertSee('data-segel="lilin"', false)->assertSee('--e-isi:#224466', false);

        // Kad aktif sama tepat seperti sebelumnya, walaupun rekaan diubah berkali-kali.
        $this->assertNotNull($version = $active->refresh()->card_version);
        $this->post($url, $this->values('mawar-senja', ['opening' => 'buku']))->assertSessionHasNoErrors();
        $this->assertSame($version, $active->refresh()->card_version);
        $this->assertSame($before, $card());

        // Majlis yang dibuka kemudian memakai rupa baharu, dan kekal dengannya pula.
        $this->assertNull($waiting->refresh()->card_version);
        $waiting->forceFill(['active' => true, 'plan' => 'basic'])->save();
        $this->get("/k/$waiting->slug")->assertSee('data-bukaan="buku"', false)->assertSee('data-huruf="sendiri"', false)->assertSee('data-segel="lilin"', false);

        $this->actingAs($active->customer, 'customer');
        $this->get('/events')->assertOk();
        $this->get("/events/$active->id/card")->assertOk()->assertSee('data-bukaan="sampul"', false);
        $this->get("/events/$waiting->id/card")->assertOk();
        $this->get("/events/$active->id")->assertOk()->assertSee('data-huruf="skrip"', false);

        // Rekaan yang dipilih semula bermula dengan rupa semasa.
        $active->update(['card' => 'melur']);
        $active->update(['card' => 'mawar-senja']);
        $this->assertNull($active->refresh()->card_version);
        $this->assertSame('buku', app(Invitation::class)->design($active)['opening']);
    }

    public function test_the_customer_can_change_what_the_design_chose(): void
    {
        $this->post('http://portal.localhost/cards/mawar-senja', $this->values('mawar-senja', ['seal' => 'hati', 'mark' => 'bulan', 'seal_colour' => '#224466']))->assertSessionHasNoErrors();
        $event = $this->event(true);
        $this->get("/k/$event->slug")->assertSee('data-segel="hati"', false);
        $event->update(['look' => ['seal' => 'bulat', 'mark' => 'huruf', 'seal_colour' => '#ffeecc']]);
        $this->get("/k/$event->slug")->assertDontSee('data-segel', false)->assertSee('H &amp; N</b>', false)->assertSee('--e-isi:#ffeecc', false);
    }

    public function test_the_preview_draws_unsaved_values_and_saves_nothing(): void
    {
        $url = 'http://portal.localhost/cards/preview';
        $values = [...$this->values('mawar-senja', ['font' => 'cinzel', 'opening' => 'gulung', 'seal' => 'bunga']), 'card' => 'mawar-senja', 'new' => false, 'event' => 'wedding'];
        $this->postJson($url, $values)->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertSee('data-bukaan="gulung"', false)->assertSee("--h-nama:'Cinzel'", false)->assertSee('data-segel="bunga"', false);
        $this->postJson($url, [...$values, 'new' => true])->assertOk()->assertDontSee('data-lukisan', false);
        $this->postJson($url, [...$values, 'cover' => 'blob:http://portal.localhost/ab12-cd34'])->assertOk()->assertSee('src="blob:http://portal.localhost/ab12-cd34"', false);

        foreach (array_keys(config('site.events')) as $event) {
            $this->postJson($url, [...$values, 'event' => $event])->assertOk();
        }

        foreach (['cover' => 'https://jahat.contoh/a.png', 'seal' => 'gambar', 'seal_colour' => 'red;}', 'motif' => '../x', 'font' => 'comic'] as $name => $bad) {
            $this->postJson($url, [...$values, $name => $bad])->assertJsonValidationErrors($name);
        }

        $this->assertDirectoryDoesNotExist($this->folder);
        $this->assertDatabaseCount('events', 0);
        $this->actingAs(Staff::factory()->can(['events.view'])->create(), 'staff');
        $this->postJson($url, $values)->assertForbidden();
    }

    public function test_every_tab_opens_and_viewing_does_not_allow_changing(): void
    {
        foreach (['published', 'drafts', 'themes', 'occasions'] as $tab) {
            $this->get("http://portal.localhost/cards?tab=$tab")->assertInertia(fn (AssertableInertia $page) => $page->component('Cards')->where('tab', $tab));
        }

        $this->actingAs(Staff::factory()->can(['cards.view'])->create(), 'staff');
        $this->get('http://portal.localhost/cards/songket')->assertOk();
        $this->get('http://portal.localhost/cards/create')->assertForbidden();
        $this->post('http://portal.localhost/cards/songket', $this->values('songket'))->assertForbidden();
        $this->post('http://portal.localhost/cards', $this->newCard())->assertForbidden();
        $this->delete('http://portal.localhost/cards/songket')->assertForbidden();
        $this->put('http://portal.localhost/cards/themes/bunga')->assertForbidden();
    }
}
