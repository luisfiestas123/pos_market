<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\InternalBarcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductBarcodeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
    }

    private function user(string $role): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => "{$role}@test.com",
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function product(string $code, ?string $barcode): Product
    {
        return Product::create([
            'code' => $code, 'barcode' => $barcode, 'name' => 'Prod '.$code, 'unit_code' => 'NIU',
            'igv_affectation' => '10', 'cost_price' => 1, 'sale_price' => 2, 'min_stock' => 0,
            'track_stock' => false, 'is_active' => true,
        ]);
    }

    private function validEan13(string $c): bool
    {
        return preg_match('/^\d{13}$/', $c) === 1
            && InternalBarcode::withCheckDigit(substr($c, 0, 12)) === $c;
    }

    public function test_check_digit_matches_known_ean13(): void
    {
        $this->assertSame('4006381333931', InternalBarcode::withCheckDigit('400638133393'));
    }

    public function test_first_code_is_valid_and_uses_internal_prefix(): void
    {
        $code = InternalBarcode::next();
        $this->assertTrue($this->validEan13($code));
        $this->assertStringStartsWith('2000', $code);
        $this->assertSame('2000000000015', $code);
    }

    public function test_next_code_increments_and_skips_used_ones_including_deleted(): void
    {
        $first = InternalBarcode::next();
        $p = $this->product($first, $first);
        $second = InternalBarcode::next();
        $this->assertNotSame($first, $second);
        $this->assertTrue($this->validEan13($second));

        $this->product($second, $second)->delete(); // eliminado: su código no se reutiliza
        $this->assertNotSame($second, InternalBarcode::next());
    }

    public function test_skips_code_used_as_product_code(): void
    {
        $taken = InternalBarcode::withCheckDigit('200000000001');
        $this->product($taken, null);
        $this->assertNotSame($taken, InternalBarcode::next());
    }

    public function test_manager_and_admin_can_request_code(): void
    {
        foreach (['admin', 'manager'] as $role) {
            $res = $this->actingAs($this->user($role))->getJson(route('products.next-barcode'));
            $res->assertOk();
            $this->assertTrue($this->validEan13($res->json('code')));
        }
    }

    public function test_cashier_cannot_request_code(): void
    {
        $this->actingAs($this->user('cashier'))
            ->getJson(route('products.next-barcode'))
            ->assertForbidden();
    }
}