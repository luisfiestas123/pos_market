<?php

namespace Tests\Feature;

use App\Enums\SunatStatus;
use App\Exceptions\SaleException;
use App\Jobs\SendSaleToSunat;
use App\Models\Branch;
use App\Models\Company as CompanyModel;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use App\Services\SaleService;
use App\Services\SunatService;
use Greenter\Factory\FeFactory;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\Error;
use Greenter\Model\Response\StatusCdrResult;
use Greenter\See;
use Greenter\Ws\Services\ConsultCdrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/** Reintentos, plazos y recuperación de comprobantes cuya respuesta se perdió. No se conecta a SUNAT. */
class SunatRetryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private CompanyModel $company;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');

        $this->company = CompanyModel::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'address' => 'AV. PRUEBA 123',
            'ubigeo' => '150101', 'igv_rate' => 18, 'sunat_env' => 'production',
        ]);
        $branch = Branch::create(['company_id' => $this->company->id, 'code' => '0000', 'name' => 'Principal']);
        foreach ([['boleta', 'B001'], ['factura', 'F001']] as [$type, $series]) {
            DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => $type, 'series' => $series]);
        }
        $this->admin = User::create([
            'branch_id' => $branch->id, 'name' => 'Admin', 'email' => 'admin@test.com',
            'password' => 'password', 'role' => 'admin', 'is_active' => true,
        ]);
        $this->admin->markEmailAsVerified();
        app(CashService::class)->open($this->admin, 0);
        $this->product = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 11.80, 'cost_price' => 7, 'igv_affectation' => '10',
            'track_stock' => false, 'is_active' => true,
        ]);
    }

    private function sell(string $type): Sale
    {
        $customer = Customer::firstOrCreate(
            ['doc_type' => '6', 'doc_number' => '20111111111'], ['name' => 'CLIENTE SAC', 'address' => 'LIMA'],
        );

        return app(SaleService::class)->create([
            'document_type' => $type, 'customer_id' => $customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 11.80]],
        ], $this->admin)->fresh();
    }

    private function failure(string $code): BillResult
    {
        $result = new BillResult();
        $result->setSuccess(false)->setError(new Error($code, 'Fallo de prueba'));

        return $result;
    }

    private function consulted(string $code, ?string $cdrCode = null): StatusCdrResult
    {
        $result = (new StatusCdrResult())->setCode($code)->setMessage('Respuesta de consulta');
        $result->setSuccess(true);
        if ($cdrCode !== null) {
            $result->setCdrZip('zip')->setCdrResponse((new CdrResponse())->setCode($cdrCode)->setDescription('Aceptado'));
        }

        return $result;
    }

    /** Servicio con respuestas simuladas de SUNAT: una por envío y, si hace falta, la de la consulta. */
    private function sunat(array $sendResults, ?StatusCdrResult $cdr = null, ?StatusCdrResult $status = null): SunatService
    {
        $factory = Mockery::mock(FeFactory::class);
        $factory->shouldReceive('getLastXml')->andReturn('<a/>');
        $see = Mockery::mock(See::class);
        $see->shouldReceive('getFactory')->andReturn($factory);
        $see->shouldReceive('send')->times(count($sendResults))->andReturn(...($sendResults ?: [null]));

        $consult = Mockery::mock(ConsultCdrService::class);
        $consult->shouldReceive('getStatusCdr')->times($cdr ? 1 : 0)->andReturn($cdr);
        $consult->shouldReceive('getStatus')->times($status ? 1 : 0)->andReturn($status);

        return new class($see, $consult) extends SunatService
        {
            public function __construct(private See $see, private ConsultCdrService $consult) {}

            public function makeSee(CompanyModel $company): See
            {
                return $this->see;
            }

            protected function consultService(CompanyModel $company): ConsultCdrService
            {
                return $this->consult;
            }
        };
    }

    public function test_lost_answer_is_recovered_from_sunat(): void
    {
        $sale = $this->sell('factura');
        $sunat = $this->sunat([$this->failure('HTTP'), $this->failure('1033')], $this->consulted('0004', '0'));

        (new SendSaleToSunat($sale->id))->handle($sunat);
        $this->assertSame(SunatStatus::Error, $sale->fresh()->sunat_status);

        (new SendSaleToSunat($sale->id))->handle($sunat);
        $sale->refresh();
        $this->assertSame(SunatStatus::Accepted, $sale->sunat_status);
        $this->assertSame(2, $sale->send_attempts);
        Storage::disk('local')->assertExists($sale->cdr_path);
    }

    public function test_accepted_without_cdr_is_recovered_by_status(): void
    {
        $sale = $this->sell('factura');
        $sunat = $this->sunat([$this->failure('HTTP'), $this->failure('1033')], $this->consulted('0011'), $this->consulted('0001'));

        $sunat->send($sale);
        $sunat->send($sale->fresh());

        $this->assertSame(SunatStatus::Accepted, $sale->fresh()->sunat_status);
    }

    public function test_number_used_by_another_system_is_rejected_not_accepted(): void
    {
        $sale = $this->sell('factura');

        $this->sunat([$this->failure('1033')])->send($sale);

        $this->assertSame(SunatStatus::Rejected, $sale->fresh()->sunat_status);
        $this->assertStringContainsString('otro comprobante', $sale->fresh()->sunat_message);
    }

    public function test_boleta_with_lost_answer_waits_for_manual_confirmation(): void
    {
        $sale = $this->sell('boleta');
        $sunat = $this->sunat([$this->failure('HTTP'), $this->failure('1033')]);
        $sunat->send($sale);
        $sunat->send($sale->fresh());
        $this->assertSame(SunatStatus::Error, $sale->fresh()->sunat_status);

        $this->actingAs($this->admin)->get(route('sales.show', $sale))->assertOk()->assertSee('No existe en SUNAT');
        $this->actingAs($this->admin)->post(route('sales.confirm-sunat', $sale), ['result' => 'accepted'])->assertSessionHasNoErrors();

        $this->assertSame(SunatStatus::Accepted, $sale->fresh()->sunat_status);
        $this->assertTrue($sale->sunatLogs()->where('action', 'manual')->exists());
    }

    public function test_only_admin_can_confirm_and_only_documents_with_error(): void
    {
        $sale = $this->sell('boleta');
        $this->actingAs($this->admin)->post(route('sales.confirm-sunat', $sale), ['result' => 'accepted'])->assertSessionHasErrors();
        $this->assertSame(SunatStatus::Pending, $sale->fresh()->sunat_status);

        $sale->update(['sunat_status' => SunatStatus::Error]);
        $manager = User::create([
            'branch_id' => $this->admin->branch_id, 'name' => 'Encargado', 'email' => 'enc@test.com',
            'password' => 'password', 'role' => 'manager', 'is_active' => true,
        ]);
        $manager->markEmailAsVerified();
        $this->actingAs($manager)->post(route('sales.confirm-sunat', $sale), ['result' => 'accepted'])->assertForbidden();
    }

    public function test_voided_sale_is_never_sent(): void
    {
        $sale = $this->sell('boleta');
        $stale = $sale->fresh();
        app(SaleService::class)->void($sale, $this->admin, 'Prueba');

        $this->sunat([])->send($stale); // Mockery falla si intenta enviar

        $this->assertSame(0, $sale->fresh()->send_attempts);
    }

    public function test_sale_being_sent_cannot_be_voided(): void
    {
        $sale = $this->sell('boleta');
        $sale->increment('send_attempts'); // el envío ya reservó su intento

        $this->expectException(SaleException::class);
        app(SaleService::class)->void($sale->fresh(), $this->admin, 'Prueba');
    }

    public function test_after_the_deadline_it_is_only_consulted(): void
    {
        $sale = $this->sell('factura');
        $sale->sunatLogs()->create(['action' => 'send', 'code' => 'HTTP', 'message' => 'x', 'success' => false]);
        $sale->update(['sunat_status' => SunatStatus::Error, 'send_attempts' => 1, 'issue_date' => today()->subDays(4)]);

        (new SendSaleToSunat($sale->id))->handle($this->sunat([], $this->consulted('0004', '0')));

        $this->assertSame(SunatStatus::Accepted, $sale->fresh()->sunat_status);
    }

    public function test_command_keeps_retrying_after_ten_attempts_but_spaces_them(): void
    {
        $sale = $this->sell('factura');
        $set = fn (int $attempts, int $minutes) => Sale::whereKey($sale->id)->update([
            'sunat_status' => 'error', 'send_attempts' => $attempts,
            'created_at' => now()->subHours(5), 'updated_at' => now()->subMinutes($minutes),
        ]);

        Queue::fake();
        $set(15, 30);
        $this->artisan('sunat:send-pending')->assertSuccessful();
        Queue::assertNothingPushed();

        $set(15, 61);
        $this->artisan('sunat:send-pending')->assertSuccessful();
        Queue::assertPushed(SendSaleToSunat::class, 1);

        $set(2, 10);
        $this->artisan('sunat:send-pending')->assertSuccessful();
        Queue::assertPushed(SendSaleToSunat::class, 2);
    }
}
