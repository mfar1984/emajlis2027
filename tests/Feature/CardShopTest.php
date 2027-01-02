<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Support\CardCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class CardShopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_every_card_folder_is_valid_and_has_its_own_code(): void
    {
        $cards = app(CardCatalog::class)->all();

        $folders = array_diff(array_map(basename(...), File::directories(public_path('koleksi-kad'))), [CardCatalog::RETIRED]);
        $this->assertCount(count($folders), $cards);
        $this->assertCount($cards->count(), $cards->pluck('code')->unique());
        $this->assertSame([], array_diff([...config('site.card_designs'), ...config('site.card_showcase'), ...config('site.card_picks')], $cards->keys()->all()));
    }

    public function test_catalogue_lists_every_card_in_each_language(): void
    {
        foreach (['ms' => '', 'en' => '/en', 'zh' => '/zh'] as $locale => $prefix) {
            $page = $this->get("$prefix/cards")->assertOk();

            foreach (app(CardCatalog::class)->all() as $slug => $card) {
                $page->assertSee($card['names'][$locale])->assertSee(url("$prefix/cards/$slug"), false);
            }
        }
    }

    public function test_every_card_has_a_page_and_an_order_summary(): void
    {
        foreach (app(CardCatalog::class)->all() as $slug => $card) {
            $this->get("/cards/$slug")->assertOk()->assertSee([$card['names']['ms'], $card['code'], "RM{$card['price']}"])
                ->assertSee('hreflang="en" href="'.url("/en/cards/$slug").'"', false);
            $this->get("/en/cards/$slug/book")->assertOk()->assertSee('Fill in your card')
                ->assertSee('name="robots" content="noindex"', false);
        }
    }

    public function test_no_translation_key_leaks_into_the_shop(): void
    {
        $keys = array_keys(json_decode(file_get_contents(lang_path('ms.json')), true));

        foreach (['', '/en', '/zh'] as $prefix) {
            foreach (['cards', 'cards/songket', 'cards/songket/book'] as $page) {
                $text = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $this->get("$prefix/$page")->assertOk()->getContent()));

                foreach ($keys as $key) {
                    $this->assertStringNotContainsString($key, $text);
                }
            }
        }
    }

    public function test_every_occasion_in_the_menu_has_cards_and_its_own_text(): void
    {
        $catalog = app(CardCatalog::class);
        $home = $this->get('/')->assertOk();

        foreach ($catalog->occasions() as $occasion => $event) {
            $home->assertSee('/cards?event='.$occasion, false);
            $this->assertArrayHasKey($event, config('site.events'));

            $cards = $catalog->all()->filter(fn (array $card) => isset($catalog->faces($card)[$occasion]));
            $this->assertGreaterThanOrEqual(3, $cards->count(), "Terlalu sedikit kad untuk $occasion");
        }

        $songket = $catalog->find('songket');
        $this->assertSame('Khatam Quran', $catalog->faces($songket)['khatam-quran']['kind']);
        $this->assertArrayNotHasKey('hari-jadi', $catalog->faces($songket));
    }

    public function test_help_button_offers_whatsapp_and_a_ticket(): void
    {
        $this->get('/cards')->assertSee(['WhatsApp', 'Hantar tiket'])->assertSee(url('/tickets'), false)->assertDontSee('wa.me');
        $this->get('/tickets')->assertOk();

        config(['site.whatsapp' => '60123456789']);
        $this->get('/cards')->assertSee('https://wa.me/60123456789', false);
    }

    public function test_unknown_card_is_not_found(): void
    {
        $this->get('/cards/tiada')->assertNotFound();
        $this->get('/cards/tiada/book')->assertNotFound();
    }

    public function test_every_scene_is_complete(): void
    {
        $catalog = app(CardCatalog::class);
        $this->get('/cards/wisteria')->assertOk()->assertSee('x-data="adegan', false)->assertSee('data-folder="'.asset('koleksi-kad/wisteria/adegan'), false);

        foreach ($catalog->all() as $slug => $card) {
            $this->assertNotNull($card['scene'], $slug);
            $this->assertFileExists(resource_path("js/adegan/$slug.js"));
            $folder = public_path("koleksi-kad/$slug/adegan");
            preg_match_all('#[\w/-]+\.(?:webp|svg|png)#', File::get("$folder/pentas.html").File::get("$folder/adegan.css"), $images);

            foreach (array_unique($images[0]) as $image) {
                $this->assertFileExists("$folder/".Str::after($image, 'adegan/'));
            }
        }
    }

    public function test_a_card_without_its_scene_shows_the_still_artwork(): void
    {
        $path = sys_get_temp_dir().'/koleksi-kad-'.uniqid();
        File::copyDirectory(public_path('koleksi-kad/wisteria'), "$path/wisteria");
        File::copy(public_path('koleksi-kad/tema.json'), "$path/tema.json");
        File::delete("$path/wisteria/adegan/pentas.html");
        $this->app->instance(CardCatalog::class, new CardCatalog($path));

        $card = app(CardCatalog::class)->find('wisteria');
        $this->assertSame([null, 'pintu', 'lilin'], [$card['scene'], $card['opening'], $card['seal']]);
        $this->get('/cards/wisteria')->assertOk()->assertDontSee('x-data="adegan', false);

        File::deleteDirectory($path);
    }

    public function test_retired_designs_leave_the_shop_but_stay_on_cards_that_use_them(): void
    {
        $catalog = app(CardCatalog::class);
        $customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);

        foreach (File::directories(public_path('koleksi-kad/'.CardCatalog::RETIRED)) as $folder) {
            $slug = basename($folder);

            if ($catalog->find($slug)) {
                continue;
            }

            $this->get("/cards/$slug")->assertNotFound();
            $this->get("/cards/$slug/book")->assertNotFound();

            $event = $customer->events()->create(['name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => $slug, 'starts_at' => now()->addMonth()]);
            $event->forceFill(['active' => true, 'plan' => 'basic'])->save();
            $this->get("/k/$event->slug")->assertOk()->assertSee('koleksi-kad/'.CardCatalog::RETIRED."/$slug/", false);
            $this->actingAs($customer, 'customer')->get("/events/$event->id/card")->assertOk()->assertSee('data-design="'.$slug.'"', false);
        }
    }

    #[TestWith(['wisteria', '2027_01_21_000001_keep_old_card_looks'])]
    #[TestWith(['mawar-senja', '2027_01_22_000001_keep_more_old_card_looks'])]
    public function test_a_redrawn_design_keeps_its_old_look_on_cards_already_active(string $slug, string $migration): void
    {
        $own = sys_get_temp_dir().'/koleksi-kad-'.uniqid();
        $this->app->instance(CardCatalog::class, new CardCatalog(public_path('koleksi-kad'), $own));
        $customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        [$paid, $unpaid] = collect([true, false])->map(function (bool $active) use ($customer, $slug) {
            $event = $customer->events()->create(['name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => $slug, 'starts_at' => now()->addMonth()]);
            $event->forceFill(['active' => $active, 'plan' => $active ? 'basic' : null])->save();

            return $event;
        });

        (require database_path("migrations/$migration.php"))->up();

        $this->assertNull($unpaid->refresh()->card_version);
        $this->assertNotNull($paid->refresh()->card_version);
        $this->get("/k/$paid->slug")->assertOk()->assertSee('koleksi-kad/'.CardCatalog::RETIRED."/$slug/", false)->assertDontSee('x-data="adegan', false);

        $unpaid->forceFill(['active' => true, 'plan' => 'basic'])->save();
        $this->get("/k/$unpaid->slug")->assertOk()->assertSee('x-data="adegan', false);

        File::deleteDirectory($own);
    }

    public function test_adding_a_folder_adds_a_card_and_a_broken_folder_is_skipped(): void
    {
        Exceptions::fake();
        $path = sys_get_temp_dir().'/koleksi-kad-'.uniqid();
        File::copyDirectory(public_path('koleksi-kad/songket'), "$path/kad-baharu");
        File::copyDirectory(public_path('koleksi-kad/songket'), "$path/kad-rosak");
        File::copy(public_path('koleksi-kad/tema.json'), "$path/tema.json");
        File::put("$path/kad-rosak/kad.json", '{"kod": "X"}');
        $this->app->instance(CardCatalog::class, new CardCatalog($path));

        $this->get('/cards/kad-baharu')->assertOk()->assertSee('Songket');
        $this->get('/cards/kad-rosak')->assertNotFound();
        Exceptions::assertReported(fn (RuntimeException $error) => str_contains($error->getMessage(), 'kad-rosak'));

        File::deleteDirectory($path);
    }
}
