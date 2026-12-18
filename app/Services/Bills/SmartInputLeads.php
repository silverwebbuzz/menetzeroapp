<?php

namespace App\Services\Bills;

use App\Models\BillUpload;
use App\Models\SmartInputLead;
use App\Services\EmailTemplateService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Email side of the /smart-inputs demo: the one-time code a visitor signs
 * in with, and the emails that tell the team about each lead and bill.
 *
 * Template placeholders are pasted into the HTML as they are, so every
 * value a visitor typed is escaped here before it is sent.
 */
class SmartInputLeads
{
    public function __construct(private readonly EmailTemplateService $templates)
    {
    }

    /** Send a fresh code, replacing any earlier one. False if the email could not be sent. */
    public function sendCode(SmartInputLead $lead): bool
    {
        $code = (string) random_int(100000, 999999);

        $lead->forceFill([
            'otp_hash' => Hash::make($code),
            'otp_expires_at' => now()->addMinutes((int) config('bills.smart_inputs.otp_minutes')),
            'otp_attempts' => 0,
            'otp_sent_at' => now(),
        ])->save();

        return $this->templates->send('smart_inputs_otp', $lead->email, [
            'lead_name' => e($lead->name),
            'otp_code' => $code,
            'otp_minutes' => (string) config('bills.smart_inputs.otp_minutes'),
        ]);
    }

    /**
     * Check a code. A code works once; after too many wrong tries it stops
     * working and the visitor has to ask for a new one.
     *
     * @return 'ok'|'expired'|'locked'|'wrong'
     */
    public function checkCode(SmartInputLead $lead, string $code): string
    {
        if ($lead->otp_hash === null || $lead->otp_expires_at === null || $lead->otp_expires_at->isPast()) {
            return 'expired';
        }
        if ($lead->otp_attempts >= (int) config('bills.smart_inputs.otp_max_attempts')) {
            return 'locked';
        }

        if (!Hash::check($code, $lead->otp_hash)) {
            $lead->increment('otp_attempts');

            return 'wrong';
        }

        $firstTime = !$lead->isVerified();
        $lead->forceFill([
            'otp_hash' => null,
            'otp_expires_at' => null,
            'otp_attempts' => 0,
            'email_verified_at' => $lead->email_verified_at ?? now(),
            'last_seen_at' => now(),
        ])->save();

        if ($firstTime) {
            $this->tellTeam('smart_inputs_new_lead', $this->leadVariables($lead));
        }

        return 'ok';
    }

    /** One email to the team per bill read, with what was found on it and the file attached. */
    public function billUploaded(SmartInputLead $lead, BillUpload $upload): void
    {
        $data = $upload->data() ?? [];
        $calc = $upload->calculation ?? [];

        $lines = [];
        foreach ($calc['lines'] ?? [] as $line) {
            $quantity = $line['quantity'] === null ? '?' : number_format((float) $line['quantity'], 2);
            $kg = $line['co2e_kg'] === null ? '' : ' = ' . number_format((float) $line['co2e_kg'], 1) . ' kg CO2e';
            $lines[] = e(trim(($line['scope'] ?? '') . ' · ' . ($line['description'] ?? $line['category']) . ": {$quantity} {$line['unit']}{$kg}", ' ·'));
        }

        $this->tellTeam('smart_inputs_bill', $this->leadVariables($lead) + [
            'bill_status' => $upload->status === BillUpload::STATUS_FAILED ? 'Could not be read: ' . e((string) $upload->error) : 'Read successfully',
            'supplier_name' => e($data['supplier_name'] ?? $upload->original_name),
            'bill_period' => e(trim(($data['period_start'] ?? '') . ' to ' . ($data['period_end'] ?? ''), ' to') ?: '–'),
            'bill_lines' => $lines === [] ? '–' : implode('<br>', $lines),
            'total_kg' => number_format((float) ($calc['totals']['total_kg'] ?? 0), 1),
            'bills_used' => (string) $lead->billsUsed(),
            'bill_id' => (string) $upload->id,
            'admin_bill_url' => route('admin.smart-inputs.bill', $upload),
        ], $this->attachment($upload));
    }

    private function leadVariables(SmartInputLead $lead): array
    {
        return [
            'lead_name' => e($lead->name),
            'lead_company' => e($lead->company_name),
            'lead_email' => e($lead->email),
            'lead_phone' => e($lead->phone ?: '–'),
            'lead_source' => e(collect([$lead->utm_source, $lead->utm_medium, $lead->utm_campaign])->filter()->implode(' / ') ?: ($lead->referrer ?: 'direct')),
            'admin_url' => route('admin.smart-inputs.show', $lead),
        ];
    }

    private function attachment(BillUpload $upload): array
    {
        $contents = Storage::disk($upload->disk)->get($upload->path);

        return $contents === null ? [] : [['data' => $contents, 'name' => $upload->original_name, 'mime' => $upload->mime_type]];
    }

    private function tellTeam(string $template, array $variables, array $attachments = []): void
    {
        $to = config('bills.smart_inputs.notify');
        if ($to === []) {
            return;
        }

        // A failed team email must not stop the visitor; it is logged by the template service.
        if (!$this->templates->send($template, $to, $variables, $attachments)) {
            Log::warning('Smart inputs: team email not sent', ['template' => $template]);
        }
    }
}
