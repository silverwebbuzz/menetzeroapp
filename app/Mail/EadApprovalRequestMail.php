<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Asks the operator's responsible person to approve an EAD MRV workbook.
 *
 * Deliberately without the global BCC other mail carries: the link in it is
 * the approval credential, so it goes to the named approver only.
 */
class EadApprovalRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $approverName,
        public string $companyName,
        public string $facilityName,
        public int $year,
        public string $totalTonnes,
        public string $requestedBy,
        public string $url,
        public string $expiresOn,
    ) {}

    public function build(): self
    {
        $e = fn (string $value) => e($value);

        $html = <<<HTML
<p>Dear {$e($this->approverName)},</p>
<p>{$e($this->requestedBy)} has prepared the Abu Dhabi EAD Facility-Level MRV report for
<strong>{$e($this->facilityName)}</strong> ({$e($this->companyName)}), calendar year {$this->year}.</p>
<p>Scope 1 emissions (CO₂ and CH₄): <strong>{$e($this->totalTonnes)} tCO₂e</strong>.</p>
<p>EAD holds the facility operator responsible for what is submitted, so please review the workbook and
approve it, or tell us what needs to change.</p>
<p style="margin:24px 0;"><a href="{$e($this->url)}" style="background:#047857;color:#ffffff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:600;">Review and approve</a></p>
<p style="font-size:13px;color:#64748b;">This link is personal to you and works until {$e($this->expiresOn)}. Please do not forward it.
If you were not expecting this email, you can ignore it.</p>
HTML;

        $from = config('mail.addresses.noreply', config('mail.from'));

        return $this->from($from['address'] ?? config('mail.from.address'), $from['name'] ?? config('mail.from.name'))
            ->subject("Please approve the EAD MRV report for {$this->facilityName} ({$this->year})")
            ->view('emails.template', [
                'bodyHtml' => $html,
                'previewText' => "EAD MRV report for {$this->facilityName}, {$this->year}, is ready for your approval.",
            ]);
    }
}
