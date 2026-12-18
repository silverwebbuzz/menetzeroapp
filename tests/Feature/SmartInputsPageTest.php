<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Mail\TemplateMail;
use App\Models\BillUpload;
use App\Models\SmartInputLead;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * The public /smart-inputs page: sign up, email code, two bills, approve.
 * The real Anthropic SDK builds each request and a fake transport answers
 * it, so nothing is billed; mail is faked so the code can be read back.
 */
class SmartInputsPageTest extends TestCase
{
    private const ELECTRICITY = 57;

    /** @var list<RequestInterface> */
    private array $sent = [];

    /** @var list<ResponseInterface> */
    private array $replies = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bills.smart_inputs.enabled' => true,
            'bills.smart_inputs.bills_per_lead' => 2,
            'bills.smart_inputs.daily_limit' => 100,
            'bills.smart_inputs.notify' => ['bhavik@menetzero.com', 'menetzero@gmail.com'],
            'services.anthropic.key' => 'test-key',
        ]);
        Storage::fake('local');
        Mail::fake();
        RateLimiter::clear('smart-otp:email:sara@acme.ae');

        $transport = new class($this) implements ClientInterface {
            public function __construct(private SmartInputsPageTest $test) {}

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
            'id' => self::ELECTRICITY, 'name' => 'Electricity', 'description' => 'Purchased electricity',
            'scope' => 'Scope 2', 'quick_input_slug' => 'electricity', 'is_active' => 1,
        ]);
        DB::table('emission_factors')->insert([
            'id' => 10001, 'emission_source_id' => self::ELECTRICITY, 'factor_value' => '0.404100', 'unit' => 'kWh',
            'region' => 'Dubai', 'valid_from' => 2023, 'is_default' => 1, 'source_reference' => 'DEWA Sustainability Report 2023',
            'fuel_type' => null, 'is_active' => 1, 'source_standard' => 'UAE', 'total_co2e_factor' => null,
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public function answer(RequestInterface $request): ResponseInterface
    {
        $this->sent[] = $request;

        return array_shift($this->replies) ?? new Response(500, [], '{"type":"error","error":{"type":"api_error","message":"no reply queued"}}');
    }

    private function replyWithBill(): void
    {
        $this->replies[] = new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => json_encode([
                'document_type' => 'utility_bill', 'supplier_name' => 'DEWA', 'supplier_emirate' => 'Dubai',
                'customer_name' => 'Acme LLC', 'service_address' => '', 'account_number' => '2001234567',
                'premise_number' => '', 'invoice_number' => '', 'issue_date' => '2026-04-05',
                'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'currency' => 'AED',
                'total_amount' => 512.4, 'vat_amount' => 24.4,
                'lines' => [[
                    'category' => 'electricity', 'description' => 'Electricity', 'quantity' => 1000, 'unit' => 'kWh',
                    'unit_as_printed' => 'kWh', 'meter_number' => '', 'previous_reading' => null, 'current_reading' => null,
                    'is_estimated_reading' => false, 'amount' => null, 'confidence' => 'high',
                ]],
                'warnings' => [], 'overall_confidence' => 'high',
            ])]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 3000, 'output_tokens' => 800, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
        ]));
    }

    private function pdf(string $body = 'bill one'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('dewa.pdf', "%PDF-1.4\n% {$body}\n");
    }

    private function signUp(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('smart-inputs.start'), $overrides + [
            'name' => 'Sara <b>Khan</b>',
            'company_name' => 'Acme LLC',
            'email' => 'Sara@Acme.ae',
            'phone' => '+971 50 123 4567',
            'consent' => '1',
        ]);
    }

    private function sentCode(): string
    {
        $code = null;
        Mail::assertSent(TemplateMail::class, function (TemplateMail $mail) use (&$code) {
            if ($mail->template->slug === 'smart_inputs_otp') {
                $code = $mail->variables['otp_code'];
            }

            return true;
        });

        return (string) $code;
    }

    private function signedIn(string $email = 'sara@acme.ae'): SmartInputLead
    {
        $lead = SmartInputLead::create([
            'name' => 'Sara', 'company_name' => 'Acme LLC', 'email' => $email, 'phone' => '+971501234567',
            'email_verified_at' => now(), 'consent_at' => now(),
        ]);
        $this->withCookie('smart_inputs_lead', (string) $lead->id);

        return $lead;
    }

    private function teamMails(string $slug): \Illuminate\Support\Collection
    {
        return Mail::sent(TemplateMail::class, fn (TemplateMail $m) => $m->template->slug === $slug);
    }

    public function test_the_page_is_404_while_switched_off(): void
    {
        config(['bills.smart_inputs.enabled' => false]);

        $this->get(route('smart-inputs.index'))->assertNotFound();
        $this->signUp()->assertNotFound();
    }

    public function test_the_landing_page_explains_and_offers_the_demo(): void
    {
        $this->get(route('smart-inputs.index'))
            ->assertOk()
            ->assertSee('Try it with your own bill')
            ->assertSee('Send my code')
            ->assertSee('bhavik@menetzero.com')
            ->assertSee('menetzero.com')
            ->assertDontSee('noindex');
    }

    public function test_consent_is_required(): void
    {
        $this->signUp(['consent' => null])->assertSessionHasErrors('consent');

        $this->assertSame(0, SmartInputLead::count());
        Mail::assertNothingSent();
    }

    public function test_sign_up_emails_a_code_and_the_code_signs_the_visitor_in(): void
    {
        $this->signUp()->assertRedirect(route('smart-inputs.verify.form'));

        $lead = SmartInputLead::sole();
        $this->assertSame('sara@acme.ae', $lead->email);
        $this->assertNull($lead->email_verified_at);
        $code = $this->sentCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertNotSame($code, $lead->otp_hash, 'The code is stored hashed.');
        $this->assertCount(0, $this->teamMails('smart_inputs_new_lead'));

        $this->get(route('smart-inputs.verify.form'))->assertOk()->assertSee('sara@acme.ae');

        $wrong = $code === '111111' ? '222222' : '111111';
        $this->post(route('smart-inputs.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertSame(1, $lead->fresh()->otp_attempts);

        $this->post(route('smart-inputs.verify'), ['code' => $code])
            ->assertRedirect(route('smart-inputs.workspace'))
            ->assertCookie('smart_inputs_lead', (string) $lead->id);

        $lead->refresh();
        $this->assertNotNull($lead->email_verified_at);
        $this->assertNull($lead->otp_hash, 'A code works once.');

        // The team hears about the lead once, with what the visitor typed escaped.
        $mails = $this->teamMails('smart_inputs_new_lead');
        $this->assertCount(1, $mails);
        $this->assertTrue($mails->first()->hasTo('bhavik@menetzero.com'));
        $this->assertTrue($mails->first()->hasTo('menetzero@gmail.com'));
        $this->assertSame('Sara &lt;b&gt;Khan&lt;/b&gt;', $mails->first()->variables['lead_name']);
        $this->assertSame(route('admin.smart-inputs.show', $lead), $mails->first()->variables['admin_url']);
    }

    public function test_too_many_wrong_codes_lock_the_code(): void
    {
        $this->signUp();
        $code = $this->sentCode();
        $wrong = $code === '111111' ? '222222' : '111111';

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('smart-inputs.verify'), ['code' => $wrong]);
        }

        $this->post(route('smart-inputs.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertNull(SmartInputLead::sole()->email_verified_at);
    }

    public function test_signing_up_again_with_the_same_email_keeps_one_lead(): void
    {
        $this->signUp();
        $this->signUp(['email' => 'sara@acme.ae', 'company_name' => 'Acme Group']);

        $this->assertSame(1, SmartInputLead::count());
        $this->assertSame('Acme Group', SmartInputLead::sole()->company_name);
    }

    public function test_the_demo_needs_a_verified_visitor(): void
    {
        $this->get(route('smart-inputs.workspace'))->assertRedirect(route('smart-inputs.index') . '#try');

        SmartInputLead::create(['name' => 'X', 'company_name' => 'Y', 'email' => 'x@y.ae']);
        $this->withCookie('smart_inputs_lead', (string) SmartInputLead::sole()->id)
            ->get(route('smart-inputs.workspace'))
            ->assertRedirect(route('smart-inputs.index') . '#try');
    }

    public function test_a_bill_is_read_shown_and_sent_to_the_team(): void
    {
        $lead = $this->signedIn();
        $this->replyWithBill();

        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf()]);

        $upload = BillUpload::sole();
        $this->assertSame($lead->id, $upload->smart_input_lead_id);
        $this->assertNull($upload->bill_test_link_id);
        $this->assertSame(BillUpload::STATUS_EXTRACTED, $upload->status);
        $this->assertEqualsWithDelta(404.1, $upload->calculation['totals']['Scope 2'], 0.001);

        $this->get(route('smart-inputs.show', $upload->id))
            ->assertOk()
            ->assertSee('404.1')
            ->assertSee('Scope 2')
            ->assertSee('noindex')
            ->assertDontSee('Reject');

        $mails = $this->teamMails('smart_inputs_bill');
        $this->assertCount(1, $mails);
        $this->assertSame('DEWA', $mails->first()->variables['supplier_name']);
        $this->assertSame('dewa.pdf', $mails->first()->fileAttachments[0]['name']);
        $this->assertSame(route('admin.smart-inputs.bill', $upload), $mails->first()->variables['admin_bill_url']);

        $this->get(route('smart-inputs.workspace'))->assertOk()->assertSee('1 of 2 left');
    }

    public function test_only_two_bills_can_be_read_and_removing_one_does_not_free_a_place(): void
    {
        $this->signedIn();
        $this->replyWithBill();
        $this->replyWithBill();

        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf('one')]);
        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf('two')]);
        $first = BillUpload::orderBy('id')->first();

        $this->post(route('smart-inputs.remove', $first->id))->assertRedirect(route('smart-inputs.workspace'));
        $this->assertNotNull($first->fresh()->removed_by_uploader_at);
        $this->get(route('smart-inputs.show', $first->id))->assertNotFound();

        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf('three')])->assertSessionHasErrors('bill');

        // The removed bill and its file are still kept.
        $this->assertSame(2, BillUpload::count());
        Storage::disk('local')->assertExists($first->path);
        $this->assertCount(2, $this->sent);
    }

    public function test_the_same_file_again_brings_back_the_earlier_result_without_a_new_read(): void
    {
        $this->signedIn();
        $this->replyWithBill();

        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf()]);
        $upload = BillUpload::sole();
        $this->post(route('smart-inputs.remove', $upload->id));

        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf()])
            ->assertRedirect(route('smart-inputs.show', $upload->id));

        $this->assertNull($upload->fresh()->removed_by_uploader_at);
        $this->assertSame(1, BillUpload::count());
        $this->assertCount(1, $this->sent);
    }

    public function test_a_failed_read_does_not_use_up_a_bill(): void
    {
        $lead = $this->signedIn();

        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf()]);

        $this->assertSame(BillUpload::STATUS_FAILED, BillUpload::sole()->status);
        $this->assertSame(2, $lead->billsLeft());
    }

    public function test_approving_shows_where_the_figures_would_be_saved(): void
    {
        $this->signedIn();
        $this->replyWithBill();
        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf()]);
        $upload = BillUpload::sole();

        $this->post(route('smart-inputs.review', $upload->id), [
            'action' => 'approve',
            'supplier_name' => 'DEWA',
            'supplier_emirate' => 'Dubai',
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'total_amount' => '512.40',
            'lines' => [['category' => 'electricity', 'quantity' => '2000', 'unit' => 'kWh']],
        ])->assertRedirect(route('smart-inputs.show', $upload->id));

        $upload->refresh();
        $this->assertSame(BillUpload::STATUS_APPROVED, $upload->status);
        $this->assertSame('Sara', $upload->reviewer_name);
        $this->assertEquals(1000, $upload->extraction['lines'][0]['quantity'], 'What the AI read is kept.');

        $this->get(route('smart-inputs.show', $upload->id))
            ->assertSee('would now be saved as')
            ->assertSee('808.2');
    }

    public function test_one_visitor_cannot_open_another_visitors_bill(): void
    {
        $this->signedIn();
        $this->replyWithBill();
        $this->post(route('smart-inputs.upload'), ['bill' => $this->pdf()]);
        $upload = BillUpload::sole();

        $this->signedIn('other@acme.ae');
        $this->get(route('smart-inputs.show', $upload->id))->assertNotFound();
        $this->get(route('smart-inputs.file', $upload->id))->assertNotFound();
    }
}
