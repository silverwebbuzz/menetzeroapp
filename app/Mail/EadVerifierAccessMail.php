<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Gives a verifier read-only access to one site's EAD report.
 *
 * Without the global BCC other mail carries: the link in it is the access
 * credential, so it goes to the named verifier only.
 */
class EadVerifierAccessMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $verifierName,
        public string $companyName,
        public string $facilityName,
        public int $year,
        public string $requestedBy,
        public string $url,
        public string $expiresOn,
    ) {}

    public function build(): self
    {
        $e = fn (string $value) => e($value);

        $html = <<<HTML
<p>Dear {$e($this->verifierName)},</p>
<p>{$e($this->requestedBy)} has given you read-only access to the Abu Dhabi EAD Facility-Level MRV report for
<strong>{$e($this->facilityName)}</strong> ({$e($this->companyName)}), calendar year {$this->year}, for verification.</p>
<p>The page shows the emissions EAD counts, every entry behind them with its supporting document, and the
approval status. You can download the workbook and an evidence pack with every invoice and an index.</p>
<p style="margin:24px 0;"><a href="{$e($this->url)}" style="background:#047857;color:#ffffff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:600;">Open the report</a></p>
<p style="font-size:13px;color:#64748b;">This link is personal to you and works until {$e($this->expiresOn)}. Each visit and download is
recorded for the operator. Please do not forward it. If you were not expecting this email, you can ignore it.</p>
HTML;

        $from = config('mail.addresses.noreply', config('mail.from'));

        return $this->from($from['address'] ?? config('mail.from.address'), $from['name'] ?? config('mail.from.name'))
            ->subject("EAD MRV report for verification: {$this->facilityName} ({$this->year})")
            ->view('emails.template', [
                'bodyHtml' => $html,
                'previewText' => "Read-only access to the EAD MRV report for {$this->facilityName}, {$this->year}.",
            ]);
    }
}
