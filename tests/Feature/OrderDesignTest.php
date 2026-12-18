<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\OrderArt;
use App\Services\OrderDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OrderDesignTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private Branch $branch;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['casamarket.orders_enabled' => true, 'casamarket.order_brand_path' => null]);
        Storage::fake('local');
        $this->company = Company::create(['ruc' => '20000000001', 'legal_name' => 'OTRA EMPRESA SAC', 'trade_name' => 'Rayo Fibras', 'address' => 'Lima', 'ubigeo' => '150101', 'igv_rate' => 18]);
        $this->branch = Branch::create(['company_id' => $this->company->id, 'code' => '0000', 'name' => 'Taller']);
        $this->admin = $this->user('admin');
    }

    private function user(string $role): User
    {
        $user = User::create(['branch_id' => $this->branch->id, 'name' => $role, 'email' => "{$role}@test.com", 'password' => 'password', 'role' => $role, 'is_active' => true]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function save(array $over = []): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('design.update'), $over + ['style' => 'color', 'pattern' => 'racing', 'main' => '#00C8FF', 'dark' => '#101828', 'slogan' => 'Tu moto, como nueva', 'terms' => 'Sin devoluciones']);
    }

    private function theme(): ?array
    {
        return app(OrderDesign::class)->theme($this->company->fresh());
    }

    private function samples(): void
    {
        foreach (['order', 'label'] as $type) {
            $response = $this->actingAs($this->admin)->get(route('design.sample', $type))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_a_new_business_starts_with_its_own_name_and_no_foreign_logo(): void
    {
        $theme = $this->theme();
        $this->assertSame('Rayo Fibras', $theme['name']);
        $this->assertArrayNotHasKey('ship-contact', $theme['images']);
        $this->actingAs($this->admin)->get(route('design.edit'))->assertOk()->assertSee('RAYO FIBRAS')->assertDontSee('Diseño a medida');
        $this->samples();
    }

    public function test_logo_and_colors_are_saved_drawn_and_replaced(): void
    {
        $this->save(['logo' => UploadedFile::fake()->image('logo.png', 600, 300), 'photo' => UploadedFile::fake()->image('moto.jpg', 3000, 2000)])->assertSessionHasNoErrors();
        $theme = $this->theme();
        $this->assertSame(['#00c8ff', '#101828', '#111111', '#ffffff', null], [$theme['main'], $theme['dark'], $theme['onMain'], $theme['onDark'], $theme['name']]);
        $this->assertArrayHasKey('ship-logo', $theme['images']);
        $this->samples();
        $this->actingAs($this->admin)->get(route('design.edit'))->assertOk()->assertSee('Quitar la que está guardada')->assertSee('Tu moto, como nueva')->assertSee('Sin devoluciones');

        $disk = Storage::disk('local');
        $folder = "brand/{$this->company->id}";
        $this->assertCount(2, $disk->files($folder));
        $this->assertLessThanOrEqual(2000, getimagesizefromstring($disk->get($this->company->fresh()->order_design['photo']))[0]);

        // Cambiar solo un color conserva las imágenes; una nueva reemplaza a la anterior y no deja sobras
        $this->save(['main' => '#e11d2e'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->company->fresh()->order_design['logo']);
        $this->assertNotSame($theme['images']['head'], $this->theme()['images']['head']);
        $this->save(['logo' => UploadedFile::fake()->image('nuevo.png', 300, 300), 'remove' => ['photo']])->assertSessionHasNoErrors();
        $this->assertCount(1, $disk->files($folder));
        $this->theme();
        $this->assertCount(1, $disk->directories('brand-cache'));

        $this->save(['header' => UploadedFile::fake()->image('cabecera.jpg', 2480, 690), 'pattern' => 'plain', 'logo_panel' => 1])->assertSessionHasNoErrors();
        $this->samples();
    }

    public function test_simple_and_custom_made_styles(): void
    {
        $this->save(['style' => 'simple', 'terms' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->theme());
        $this->assertSame('', app(OrderDesign::class)->settings($this->company->fresh())['terms']); // vacío = no sale ninguna condición
        $this->actingAs($this->admin)->get(route('design.edit'))->assertOk()->assertSee('sale sin color');
        $this->actingAs($this->admin)->get(route('design.sample', 'order'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('design.sample', 'label'))->assertOk();

        // Una carpeta con diseño a medida se usa sola mientras no se elija otra cosa
        $folder = 'storage/framework/testing/marca';
        @mkdir(base_path($folder), 0777, true);
        $image = imagecreatetruecolor(20, 10);
        foreach (['page', 'head', 'clock', 'notes'] as $name) {
            imagejpeg($image, base_path("{$folder}/{$name}.jpg"));
        }
        config(['casamarket.order_brand_path' => $folder]);
        $this->assertNull($this->theme()); // se respeta lo que eligió
        $this->company->update(['order_design' => null]);
        $this->admin = $this->admin->fresh(); // cada visita real vuelve a leer la empresa
        $this->assertSame('#ffd500', $this->theme()['main']);
        $this->actingAs($this->admin)->get(route('design.edit'))->assertOk()->assertSee('Diseño a medida');
        $this->samples();
        \Illuminate\Support\Facades\File::deleteDirectory(base_path($folder));
        $this->assertNotNull($this->theme()); // si la carpeta desaparece, se dibuja uno
    }

    public function test_wrong_data_is_rejected_and_only_the_admin_enters(): void
    {
        foreach ([
            ['main' => 'rojo'], ['dark' => '#12345'], ['main' => '#fff;}body{x'], ['style' => 'otro'], ['pattern' => 'x'], ['remove' => ['../x']],
            ['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')], ['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
            ['logo' => UploadedFile::fake()->image('chico.png', 20, 20)],
        ] as $bad) {
            $this->save($bad)->assertSessionHasErrors();
        }
        $this->assertNull($this->company->fresh()->order_design);

        foreach (['manager', 'cashier'] as $role) {
            $this->actingAs($this->user($role))->get(route('design.edit'))->assertForbidden();
            $this->post(route('design.update'), [])->assertForbidden();
        }
        config(['casamarket.orders_enabled' => false]);
        $this->actingAs($this->admin)->get(route('design.edit'))->assertNotFound();
    }

    public function test_texts_stay_readable_and_logo_margins_are_cut(): void
    {
        $this->assertSame('#111111', OrderDesign::onColor('#ffd500'));
        $this->assertSame('#ffffff', OrderDesign::onColor('#1b1b1f'));
        $this->save(['main' => '#202020', 'dark' => '#101010']);
        $this->assertSame('#ffffff', $this->theme()['accent']); // dos colores casi iguales: el texto pasa a blanco

        $image = imagecreatetruecolor(400, 400);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 150, 180, 250, 220, imagecolorallocate($image, 255, 0, 0));
        $cut = OrderArt::trim($image);
        $this->assertEqualsWithDelta(100, imagesx($cut), 4);
        $this->assertEqualsWithDelta(40, imagesy($cut), 4);
    }
}
