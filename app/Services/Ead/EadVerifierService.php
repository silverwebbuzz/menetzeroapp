<?php

namespace App\Services\Ead;

use App\Mail\EadVerifierAccessMail;
use App\Models\EadVerifierLink;
use App\Models\EadVerifierLinkEvent;
use App\Models\Location;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Read-only access to one site's EAD report for its accredited verifier.
 *
 * EAD requires third-party verification from reporting year 2026, with a site
 * visit. The verifier needs the figures, the workbook and every invoice behind
 * them, but has no business with a login to the operator's account. So, like
 * approval, access is by link: shown once, stored as a hash, valid for a set
 * number of days and revocable. Each view and download is logged.
 */
class EadVerifierService
{
    public const EVENT_LABELS = [
        'viewed' => 'Opened the page',
        'workbook' => 'Downloaded the current workbook',
        'approved_workbook' => 'Downloaded the approved workbook',
        'evidence_pack' => 'Downloaded the evidence pack',
    ];

    /**
     * @param array{name: string, email: string, organisation?: string|null} $verifier
     * @return array{link: EadVerifierLink, url: string, mailed: bool}
     */
    public function create(Location $location, int $year, array $verifier, int $days, ?int $createdBy, string $requesterName): array
    {
        $token = Str::random(48);

        $link = EadVerifierLink::create([
            'company_id' => $location->company_id,
            'location_id' => $location->id,
            'year' => $year,
            'token_hash' => hash('sha256', $token),
            'verifier_name' => $verifier['name'],
            'verifier_email' => $verifier['email'],
            'verifier_organisation' => $verifier['organisation'] ?? null,
            'created_by' => $createdBy,
            'expires_at' => now()->addDays($days)->endOfDay(),
        ]);

        $url = route('ead-verifier.show', $token);

        return ['link' => $link, 'url' => $url, 'mailed' => $this->mail($link, $location, $url, $requesterName)];
    }

    public function findByToken(string $token): ?EadVerifierLink
    {
        return EadVerifierLink::with(['location', 'company'])->where('token_hash', hash('sha256', $token))->first();
    }

    /** @return Collection<int, EadVerifierLink> newest first, with their events */
    public function linksFor(int $locationId, int $year): Collection
    {
        return EadVerifierLink::with(['events' => fn ($q) => $q->latest('id')])
            ->where('location_id', $locationId)
            ->where('year', $year)
            ->latest('id')
            ->get();
    }

    public function revoke(EadVerifierLink $link): void
    {
        if ($link->revoked_at === null) {
            $link->update(['revoked_at' => now()]);
        }
    }

    public function log(EadVerifierLink $link, string $action, ?string $ip, ?string $userAgent): void
    {
        EadVerifierLinkEvent::create([
            'ead_verifier_link_id' => $link->id,
            'action' => $action,
            'ip' => $ip,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
        ]);

        if ($action === 'viewed') {
            $link->update(['last_viewed_at' => now()]);
        }
    }

    private function mail(EadVerifierLink $link, Location $location, string $url, string $requesterName): bool
    {
        try {
            Mail::mailer(mail_transport_for_mailbox('noreply'))
                ->to($link->verifier_email, $link->verifier_name)
                ->send(new EadVerifierAccessMail(
                    verifierName: $link->verifier_name,
                    companyName: (string) $location->company?->name,
                    facilityName: $location->name,
                    year: $link->year,
                    requestedBy: $requesterName,
                    url: $url,
                    expiresOn: $link->expires_at->format('d M Y'),
                ));

            return true;
        } catch (\Throwable $e) {
            // The link is still shown to the requester, who can send it another way.
            Log::warning('EAD verifier email failed', ['verifier_link_id' => $link->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
