<?php

namespace Tests\Feature;

use App\Enums\SunatStatus;
use App\Exceptions\SaleException;
use App\Jobs\SendCreditNote;
use App\Models\Branch;
use App\Models\Company as CompanyModel;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use App\Services\CreditNoteService;
use App\Services\InventoryService;
use App\Services\SaleService;
use App\Services\SunatService;
use App\Services\SunatVoidService;
use DOMDocument;
use Greenter\Factory\FeFactory;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\Error;
use Greenter\See;
use Greenter\Xml\Builder\NoteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/** Notas de crédito por el total. No se conecta a SUNAT. */
class CreditNoteTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');

        $company = CompanyModel::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'address' => 'AV. PRUEBA 123',
            'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        foreach ([['boleta', 'B001'], ['factura', 'F001'], ['nota_credito', 'FC01'], ['nota_credito', 'BC01']] as [$type, $series]) {
            DocumentSeries::create(['branch_id' => $this->branch->id, 'document_type' => $type, 'series' => $series]);
        }
        $this->admin = $this->user('admin');
        app(CashService::class)->open($this->admin, 0);
        $this->product = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 11.80, 'cost_price' => 7, 'igv_affectation' => '10',
        ]);
        app(InventoryService::class)->increase($this->product->fresh(), $this->branch->id, 10, 'purchase', $this->admin->id);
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

    private function acceptedSale(string $type = 'factura', array $extra = []): Sale
    {
        $customer = Customer::firstOrCreate(
            ['doc_type' => '6', 'doc_number' => '20111111111'], ['name' => 'CLIENTE SAC', 'address' => 'LIMA'],
        );
        $sale = app(SaleService::class)->create([
            'document_type' => $type, 'customer_id' => $customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 35.40]],
        ] + $extra, $this->admin);
        $sale->update(['sunat_status' => SunatStatus::Accepted]);

        return $sale->fresh();
    }

    private function answer(?string $cdrCode, ?string $errorCode = null): BillResult
    {
        $result = new BillResult();
        if ($cdrCode !== null) {
            $result->setCdrZip('zip')->setCdrResponse((new CdrResponse())->setCode($cdrCode)->setDescription('Aceptada'));
            $result->setSuccess(true);
        } else {
            $result->setSuccess(false)->setError(new Error($errorCode, 'Fallo de prueba'));
        }

        return $result;
    }

    private function service(BillResult ...$answers): CreditNoteService
    {
        $factory = Mockery::mock(FeFactory::class);
        $factory->shouldReceive('getLastXml')->andReturn('<a/>');
        $see = Mockery::mock(See::class);
        $see->shouldReceive('getFactory')->andReturn($factory);
        $see->shouldReceive('send')->times(count($answers))->andReturn(...$answers);

        $sunat = new class($see) extends SunatService
        {
            public function __construct(private See $see) {}

            public function makeSee(CompanyModel $company): See
            {
                return $this->see;
            }
        };

        return new CreditNoteService($sunat, app(SaleService::class));
    }

    private function issue(Sale $sale, string $code = '01'): CreditNote
    {
        return app(CreditNoteService::class)->issue($sale, $this->admin, $code, 'Prueba');
    }

    private function stock(): float
    {
        return $this->product->stockIn($this->branch->id);
    }

    public function test_accepted_note_voids_the_sale_and_returns_stock_once(): void
    {
        $sale = $this->acceptedSale();
        $this->assertEquals(7.0, $this->stock());

        $note = $this->issue($sale);
        Queue::assertPushed(SendCreditNote::class, 1);
        $this->assertSame('FC01-00000001', $note->full_number);
        $this->assertSame('completed', $sale->fresh()->status); // aún no responde SUNAT

        (new SendCreditNote($note->id))->handle($this->service($this->answer('0')));

        $this->assertSame('accepted', $note->fresh()->status);
        $this->assertSame('voided', $sale->fresh()->status);
        $this->assertEquals(10.0, $this->stock());
        Storage::disk('local')->assertExists($note->fresh()->cdr_path);

        app(SaleService::class)->applyVoid($sale, $this->admin->id, 'Otra vez');
        $this->assertEquals(10.0, $this->stock());
    }

    public function test_boleta_uses_its_own_series(): void
    {
        $this->assertSame('BC01', $this->issue($this->acceptedSale('boleta'), '06')->series);
    }

    public function test_rejected_note_keeps_the_sale_and_allows_a_new_one(): void
    {
        $sale = $this->acceptedSale();
        $note = $this->issue($sale);

        $this->service($this->answer(null, '2800'))->send($note);

        $this->assertSame('rejected', $note->fresh()->status);
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertSame(2, $this->issue($sale)->number);
    }

    public function test_connection_failure_can_be_retried(): void
    {
        $sale = $this->acceptedSale();
        $note = $this->issue($sale);
        $service = $this->service($this->answer(null, 'HTTP'), $this->answer('0'));

        $service->send($note);
        $this->assertSame('error', $note->fresh()->status);
        $this->assertTrue($note->fresh()->uncertain);

        $service->send($note->fresh());
        $this->assertSame('accepted', $note->fresh()->status);
        $this->assertSame(2, $note->fresh()->attempts);
    }

    public function test_number_already_used_by_another_system_is_rejected(): void
    {
        $note = $this->issue($this->acceptedSale());

        $this->service($this->answer(null, '1033'))->send($note);

        $this->assertSame('rejected', $note->fresh()->status);
    }

    public function test_only_one_cancellation_per_sale(): void
    {
        $sale = $this->acceptedSale();
        $this->issue($sale);

        try {
            $this->issue($sale);
            $this->fail('Se esperaba que la segunda nota fuera rechazada.');
        } catch (SaleException) {
            $this->assertSame(1, CreditNote::count());
        }

        $this->expectException(SaleException::class);
        app(SunatVoidService::class)->request($sale, $this->admin, 'Baja');
    }

    public function test_sale_not_accepted_or_without_series_is_refused(): void
    {
        $sale = $this->acceptedSale();
        $sale->update(['sunat_status' => SunatStatus::Pending]);
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), ['reason_code' => '01', 'reason' => 'x'])->assertSessionHasErrors();

        $sale->update(['sunat_status' => SunatStatus::Accepted]);
        DocumentSeries::where('document_type', 'nota_credito')->delete();
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), ['reason_code' => '01', 'reason' => 'x'])->assertSessionHasErrors();

        $this->assertSame(0, CreditNote::count());
    }

    public function test_xml_matches_the_original_totals_even_with_discount(): void
    {
        $sale = $this->acceptedSale('factura', ['discount_type' => 'percent', 'discount_value' => 10]);
        $note = $this->issue($sale)->fresh();

        $xml = (new NoteBuilder())->build(app(CreditNoteService::class)->buildNote($note));
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml));

        $text = fn (string $tag) => $dom->getElementsByTagNameNS('*', $tag)->item(0)->nodeValue;
        $this->assertSame('CreditNote', $dom->documentElement->localName);
        $this->assertSame('FC01-1', $text('ID'));
        $this->assertSame('F001-1', $text('ReferenceID'));
        $this->assertSame('01', $text('ResponseCode'));
        $this->assertEquals((float) $sale->total, (float) $text('PayableAmount'));
        $this->assertEquals(31.86, (float) $text('PayableAmount'));
    }

    public function test_screens_and_permissions(): void
    {
        $sale = $this->acceptedSale();
        $this->actingAs($this->user('cashier'))->post(route('credit-notes.store', $sale), ['reason_code' => '01', 'reason' => 'x'])->assertForbidden();

        $this->actingAs($this->admin)->get(route('sales.show', $sale))->assertOk()->assertSee('Emitir nota de crédito por el total');
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), ['reason_code' => '06', 'reason' => 'Devolvió todo'])->assertSessionHasNoErrors();

        $note = CreditNote::firstOrFail();
        $this->actingAs($this->admin)->get(route('sales.show', $sale))->assertOk()->assertSee($note->full_number);
        $this->actingAs($this->admin)->get(route('credit-notes.pdf', $note))->assertOk();
    }

    public function test_admin_confirms_manually_and_series_stay_active_by_letter(): void
    {
        $sale = $this->acceptedSale('boleta');
        $note = $this->issue($sale);
        $note->update(['status' => 'error', 'uncertain' => true]);
        $this->actingAs($this->admin)->post(route('credit-notes.confirm', $note), ['result' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame('voided', $sale->fresh()->status);

        $this->actingAs($this->admin)->post(route('series.store'), ['document_type' => 'nota_credito', 'series' => 'FC02'])->assertSessionHasNoErrors();
        $active = DocumentSeries::where('document_type', 'nota_credito')->where('is_active', true)->orderBy('series')->pluck('series')->all();
        $this->assertSame(['BC01', 'FC02'], $active);
    }
}
