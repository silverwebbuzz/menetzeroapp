<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Models\BillTestLink;
use App\Models\BillUpload;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * The /bill_test page end to end, with the real Anthropic SDK building the
 * request and a fake transport answering it, so the wire format is checked
 * and nothing is billed.
 */
class BillTestPageTest extends TestCase
{
    private const ELECTRICITY = 57;
    private const FUEL = 53;

    /** @var list<RequestInterface> */
    private array $sent = [];

    /** @var list<ResponseInterface> */
    private array $replies = [];

    private BillTestLink $link;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bills.test.enabled' => true,
            'bills.model' => 'claude-sonnet-5-5',
            'bills.effort' => 'low',
            'bills.fallbacks' => true,
            'services.anthropic.key' => 'test-key',
        ]);
        Storage::fake('local');

        $transport = new class($this) implements ClientInterface {
            public function __construct(private BillTestPageTest $test) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                return $this->test->answer($request);
            }
        };
        $this->app->instance(Client::class, new Client(
            apiKey: 'test-key',
            requestOptions: ['transporter' => $transport, 'maxRetries' => 0],
        ));

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('emission_sources_master')->insert([
            ['id' => self::ELECTRICITY, 'name' => 'Electricity', 'description' => 'Purchased electricity', 'scope' => 'Scope 2', 'quick_input_slug' => 'electricity', 'is_active' => 1],
            ['id' => self::FUEL, 'name' => 'Fuel', 'description' => 'Stationary combustion', 'scope' => 'Scope 1', 'quick_input_slug' => 'fuel', 'is_active' => 1],
        ]);
        $factor = ['fuel_type' => null, 'is_active' => 1, 'source_standard' => 'UAE', 'total_co2e_factor' => null];
        DB::table('emission_factors')->insert([
            ['id' => 10001, 'emission_source_id' => self::ELECTRICITY, 'factor_value' => '0.404100', 'unit' => 'kWh', 'region' => 'Dubai', 'valid_from' => 2023, 'is_default' => 1, 'source_reference' => 'DEWA Sustainability Report 2023'] + $factor,
            ['id' => 10004, 'emission_source_id' => self::ELECTRICITY, 'factor_value' => '0.358200', 'unit' => 'kWh', 'region' => 'UAE', 'valid_from' => 2023, 'is_default' => 1, 'source_reference' => 'IEA Emissions Factors 2025'] + $factor,
            ['id' => 420, 'emission_source_id' => self::FUEL, 'factor_value' => '3203.911430', 'unit' => 'tonnes', 'region' => 'UAE', 'valid_from' => 2026, 'is_default' => 0, 'source_reference' => 'DESNZ 2026', 'fuel_type' => 'Diesel (100% mineral diesel)'] + $factor,
            ['id' => 421, 'emission_source_id' => self::FUEL, 'factor_value' => '2.661550', 'unit' => 'litres', 'region' => 'UAE', 'valid_from' => 2026, 'is_default' => 1, 'source_reference' => 'DESNZ 2026', 'fuel_type' => 'Diesel (100% mineral diesel)'] + $factor,
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->link = BillTestLink::create(['name' => 'Test Client', 'token' => str_repeat('a', 40)]);
    }

    public function answer(RequestInterface $request): ResponseInterface
    {
        $this->sent[] = $request;

        return array_shift($this->replies) ?? new Response(500, [], '{"type":"error","error":{"type":"api_error","message":"no reply queued"}}');
    }

    private function replyWith(array $bill): void
    {
        $this->replies[] = new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => json_encode($bill)]],
            'stop_reason' => 'end_turn',
            'stop_sequence' => null,
            'usage' => [
                'input_tokens' => 3000,
                'output_tokens' => 800,
                'cache_creation_input_tokens' => 0,
                'cache_read_input_tokens' => 1200,
            ],
        ]));
    }

    private function dewaBill(): array
    {
        $line = [
            'meter_number' => null, 'previous_reading' => null, 'current_reading' => null,
            'is_estimated_reading' => false, 'amount' => null, 'confidence' => 'high',
        ];

        return [
            'document_type' => 'utility_bill',
            'supplier_name' => 'DEWA',
            'supplier_emirate' => 'Dubai',
            'customer_name' => 'Test LLC',
            'service_address' => 'Al Quoz, Dubai',
            'account_number' => '2001234567',
            'premise_number' => null,
            'invoice_number' => null,
            'issue_date' => '2026-04-05',
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'currency' => 'AED',
            'total_amount' => 512.4,
            'vat_amount' => 24.4,
            'lines' => [
                ['category' => 'electricity', 'description' => 'Electricity', 'quantity' => 1000, 'unit' => 'kWh', 'unit_as_printed' => 'kWh'] + $line,
                ['category' => 'water', 'description' => 'Water', 'quantity' => 2000, 'unit' => 'IG', 'unit_as_printed' => 'IG'] + $line,
            ],
            'warnings' => [],
            'overall_confidence' => 'high',
        ];
    }

    private function pdf(string $body = 'bill one'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('dewa.pdf', "%PDF-1.4\n% {$body}\n");
    }

    private function url(string $name = 'index', array $extra = []): string
    {
        return route("bill-test.{$name}", array_merge([$this->link->token], $extra));
    }

    public function test_pages_are_404_while_the_feature_is_off(): void
    {
        config(['bills.test.enabled' => false]);

        $this->get($this->url())->assertNotFound();
    }

    public function test_unknown_or_disabled_links_are_404(): void
    {
        $this->get(route('bill-test.index', str_repeat('b', 40)))->assertNotFound();

        $this->link->update(['is_active' => false]);
        $this->get($this->url())->assertNotFound();
    }

    public function test_a_dewa_bill_is_read_stored_and_split_by_scope(): void
    {
        $this->replyWith($this->dewaBill());

        $response = $this->post($this->url('store'), ['bill' => $this->pdf(), 'uploaded_by' => 'Sara']);

        $upload = BillUpload::sole();
        $response->assertRedirect($this->url('show', [$upload->id]));
        $this->assertSame(BillUpload::STATUS_EXTRACTED, $upload->status);
        Storage::disk('local')->assertExists($upload->path);
        $this->assertSame('application/pdf', $upload->mime_type);
        $this->assertSame('Sara', $upload->uploaded_by);

        // Electricity: 1000 kWh x Dubai grid 0.4041 = 404.1 kg, Scope 2.
        $calc = $upload->calculation;
        $this->assertSame('Scope 2', $calc['lines'][0]['scope']);
        $this->assertEqualsWithDelta(404.1, $calc['lines'][0]['co2e_kg'], 0.001);
        $this->assertSame('Dubai', $calc['lines'][0]['factor']['region']);
        $this->assertEqualsWithDelta(404.1, $calc['totals']['Scope 2'], 0.001);
        $this->assertSame(2026, $calc['reporting_year']);

        // Water: Scope 3, not calculated, 2000 IG = 9.092 m3.
        $this->assertSame('Scope 3', $calc['lines'][1]['scope']);
        $this->assertNull($calc['lines'][1]['co2e_kg']);
        $this->assertEqualsWithDelta(9.092, $calc['water_m3'], 0.001);

        // Usage and cost: 3000 x $2 + 800 x $10 + 1200 x $0.10, per million.
        $this->assertSame(3000, $upload->input_tokens);
        $this->assertSame(1200, $upload->cache_read_tokens);
        $this->assertEqualsWithDelta(0.01412, (float) $upload->cost_usd, 0.000001);

        // What went over the wire.
        $this->assertCount(1, $this->sent);
        $request = $this->sent[0];
        $this->assertStringEndsWith('/v1/messages', $request->getUri()->getPath());
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('claude-sonnet-5-5', $body['model']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame('ephemeral', $body['system'][0]['cache_control']['type']);
        $this->assertSame('document', $body['messages'][0]['content'][0]['type']);
        $this->assertSame('application/pdf', $body['messages'][0]['content'][0]['source']['media_type']);
        $this->assertSame('low', $body['output_config']['effort']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        // The schema's own keys must reach the API untouched.
        $this->assertFalse($body['output_config']['format']['schema']['additionalProperties']);
        $this->assertContains('supplier_emirate', $body['output_config']['format']['schema']['required']);

        $this->get($this->url('show', [$upload->id]))
            ->assertOk()
            ->assertSee('DEWA')
            ->assertSee('404.1')
            ->assertSee('Scope 2');
        $this->get($this->url())->assertOk()->assertSee('DEWA');
    }

    public function test_the_same_file_twice_is_not_sent_again(): void
    {
        $this->replyWith($this->dewaBill());
        $this->post($this->url('store'), ['bill' => $this->pdf()]);

        $response = $this->post($this->url('store'), ['bill' => $this->pdf()]);

        $response->assertRedirect($this->url('show', [BillUpload::sole()->id]));
        $this->assertCount(1, $this->sent);
    }

    public function test_the_daily_limit_stops_uploads(): void
    {
        $this->link->update(['daily_limit' => 1]);
        $this->replyWith($this->dewaBill());
        $this->post($this->url('store'), ['bill' => $this->pdf('first')]);

        $this->post($this->url('store'), ['bill' => $this->pdf('second')])->assertSessionHasErrors('bill');

        $this->assertSame(1, BillUpload::count());
        $this->assertCount(1, $this->sent);
    }

    public function test_an_api_error_keeps_the_file_and_can_be_retried(): void
    {
        $this->replies[] = new Response(401, ['Content-Type' => 'application/json'],
            '{"type":"error","error":{"type":"authentication_error","message":"invalid x-api-key"}}');

        $this->post($this->url('store'), ['bill' => $this->pdf()]);

        $upload = BillUpload::sole();
        $this->assertSame(BillUpload::STATUS_FAILED, $upload->status);
        $this->assertStringContainsString('API key', $upload->error);
        Storage::disk('local')->assertExists($upload->path);

        $this->replyWith($this->dewaBill());
        $this->post($this->url('retry', [$upload->id]))->assertRedirect($this->url('show', [$upload->id]));

        $this->assertSame(BillUpload::STATUS_EXTRACTED, $upload->fresh()->status);
    }

    public function test_a_missing_key_fails_without_calling_out(): void
    {
        config(['services.anthropic.key' => null]);

        $this->post($this->url('store'), ['bill' => $this->pdf()]);

        $this->assertSame(BillUpload::STATUS_FAILED, BillUpload::sole()->status);
        $this->assertCount(0, $this->sent);
    }

    public function test_review_recalculates_keeps_the_original_and_approves(): void
    {
        $this->replyWith($this->dewaBill());
        $this->post($this->url('store'), ['bill' => $this->pdf()]);
        $upload = BillUpload::sole();

        $this->post($this->url('review', [$upload->id]), [
            'action' => 'approve',
            'supplier_name' => 'DEWA',
            'supplier_emirate' => 'Dubai',
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'lines' => [
                ['category' => 'electricity', 'quantity' => '2000', 'unit' => 'kWh'],
                ['category' => 'water', 'quantity' => '2000', 'unit' => 'IG', 'remove' => '1'],
            ],
            'reviewer_name' => 'Bhavik',
            'review_notes' => 'Quantity was misread',
        ])->assertRedirect($this->url('show', [$upload->id]));

        $upload->refresh();
        $this->assertSame(BillUpload::STATUS_APPROVED, $upload->status);
        $this->assertNotNull($upload->reviewed_at);
        $this->assertSame(1000, $upload->extraction['lines'][0]['quantity']);
        $this->assertEquals(2000, $upload->reviewed_data['lines'][0]['quantity']);
        $this->assertCount(1, $upload->reviewed_data['lines']);
        // Fields the form does not show survive the edit.
        $this->assertSame('high', $upload->reviewed_data['lines'][0]['confidence']);
        $this->assertEqualsWithDelta(808.2, $upload->calculation['totals']['total_kg'], 0.001);
    }

    public function test_a_fuel_receipt_photo_is_scope_1(): void
    {
        $bill = $this->dewaBill();
        $bill['document_type'] = 'fuel_receipt';
        $bill['supplier_name'] = 'ADNOC Distribution';
        $bill['supplier_emirate'] = 'Abu Dhabi';
        $bill['lines'] = [array_merge($bill['lines'][0], [
            'category' => 'diesel', 'description' => 'Diesel', 'quantity' => 50, 'unit' => 'litres', 'unit_as_printed' => 'Ltr',
        ])];
        $this->replyWith($bill);

        $this->post($this->url('store'), ['bill' => UploadedFile::fake()->image('receipt.jpg', 400, 600)]);

        $upload = BillUpload::sole();
        $line = $upload->calculation['lines'][0];
        $this->assertSame('Scope 1', $line['scope']);
        // 50 L x 2.66155: the per-litre factor, not the per-tonne one.
        $this->assertSame('litres', $line['factor']['unit']);
        $this->assertEqualsWithDelta(133.078, $line['co2e_kg'], 0.001);

        $body = json_decode((string) $this->sent[0]->getBody(), true);
        $this->assertSame('image', $body['messages'][0]['content'][0]['type']);
        $this->assertSame('image/jpeg', $body['messages'][0]['content'][0]['source']['media_type']);
    }

    public function test_uploads_from_one_link_are_not_visible_on_another(): void
    {
        $this->replyWith($this->dewaBill());
        $this->post($this->url('store'), ['bill' => $this->pdf()]);
        $other = BillTestLink::create(['name' => 'Other', 'token' => str_repeat('c', 40)]);

        $this->get(route('bill-test.show', [$other->token, BillUpload::sole()->id]))->assertNotFound();
        $this->get(route('bill-test.file', [$other->token, BillUpload::sole()->id]))->assertNotFound();
    }

    /**
     * The API rejects a structured-output schema with more than 16 union
     * (anyOf / type-array) fields or 24 optional ones as "too complex" --
     * a 400 the fake transport would never show.
     */
    public function test_the_schema_stays_within_structured_output_limits(): void
    {
        $unions = 0;
        $optional = 0;
        $walk = function (array $schema) use (&$walk, &$unions, &$optional): void {
            if (isset($schema['anyOf']) || (isset($schema['type']) && is_array($schema['type']))) {
                $unions++;
            }
            if (isset($schema['properties'])) {
                $optional += count(array_diff(array_keys($schema['properties']), $schema['required'] ?? []));
                $this->assertFalse($schema['additionalProperties']);
                foreach ($schema['properties'] as $property) {
                    $walk($property);
                }
            }
            if (isset($schema['items'])) {
                $walk($schema['items']);
            }
        };
        $walk(\App\Services\Bills\BillExtractor::schema());

        $this->assertLessThanOrEqual(16, $unions);
        $this->assertLessThanOrEqual(24, $optional);
    }

    public function test_blank_text_becomes_null_and_bad_dates_are_dropped(): void
    {
        $bill = $this->dewaBill();
        $bill['invoice_number'] = '';
        $bill['period_start'] = 'February 2024';
        $bill['lines'][0]['meter_number'] = '';
        $this->replyWith($bill);

        $this->post($this->url('store'), ['bill' => $this->pdf()]);

        $data = BillUpload::sole()->extraction;
        $this->assertNull($data['invoice_number']);
        $this->assertNull($data['period_start']);
        $this->assertNull($data['lines'][0]['meter_number']);
        $this->assertSame('2026-03-31', $data['period_end']);
        $this->assertStringContainsString('period_start', end($data['warnings']));
    }

    public function test_link_command_is_a_dry_run_without_force(): void
    {
        $this->artisan('bill-test:link', ['name' => 'Acme'])->assertSuccessful();
        $this->assertSame(0, BillTestLink::where('name', 'Acme')->count());

        $this->artisan('bill-test:link', ['name' => 'Acme', '--limit' => 5, '--force' => true])->assertSuccessful();
        $link = BillTestLink::where('name', 'Acme')->sole();
        $this->assertSame(5, $link->daily_limit);
        $this->assertSame(40, strlen($link->token));

        $this->artisan('bill-test:link', ['--disable' => $link->id, '--force' => true])->assertSuccessful();
        $this->assertFalse($link->fresh()->is_active);
    }
}
