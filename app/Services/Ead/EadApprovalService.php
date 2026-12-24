<?php

namespace App\Services\Ead;

use App\Mail\EadApprovalRequestMail;
use App\Models\EadApproval;
use App\Models\EadFacility;
use App\Models\EadTemplateUpload;
use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Operator sign-off on an EAD workbook. See the ead_approvals migration for
 * why approval is by link and what data_hash protects against.
 */
class EadApprovalService
{
    public const LINK_DAYS = 30;

    /** States shown on the board and the facility page. */
    public const STATES = [
        'none' => ['Not sent for approval', 'bg-gray-50 text-gray-700 border-gray-200'],
        'pending' => ['Waiting for client approval', 'bg-sky-50 text-sky-800 border-sky-200'],
        'expired' => ['Approval link expired', 'bg-amber-50 text-amber-800 border-amber-200'],
        'declined' => ['Client asked for changes', 'bg-red-50 text-red-800 border-red-200'],
        'outdated' => ['Data changed since it was sent', 'bg-amber-50 text-amber-800 border-amber-200'],
        'approved' => ['Approved by client', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
    ];

    public function __construct(
        protected EadWorkbookBuilder $builder,
        protected EadFullMrvAccess $access,
    ) {}

    /**
     * Fingerprint of everything that goes into the workbook. Compared with the
     * stored one to tell whether an approval still matches the data.
     */
    public function dataHash(EadFacility $facility, array $emissions, ?EadTemplateUpload $template): string
    {
        $details = collect($facility->only($facility->getFillable()))
            ->except(['company_id', 'location_id'])
            ->map(fn ($value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value)
            ->all();
        // Left out while empty, so approvals made before the full MRV existed
        // still match; and left out while the site lacks the Full MRV add-on,
        // because the workbook then leaves those sheets out too.
        if (empty($details['mrv']) || ($facility->location && !$this->access->allows($facility->location, (int) $emissions['year']))) {
            unset($details['mrv']);
        }

        return hash('sha256', json_encode($this->sortKeys([
            'company' => $facility->company?->name,
            'facility' => $details,
            'year' => $emissions['year'],
            'total' => $emissions['total_tonnes'],
            'sources' => $emissions['sources'],
            'template' => $template?->sha256,
        ]), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    public function latestFor(int $locationId, int $year): ?EadApproval
    {
        return EadApproval::where('location_id', $locationId)
            ->where('year', $year)
            ->where('status', '!=', EadApproval::CANCELLED)
            ->latest('id')
            ->first();
    }

    /** One of the STATES keys. */
    public function state(?EadApproval $approval, string $currentHash): string
    {
        if (!$approval) {
            return 'none';
        }

        if ($approval->status === EadApproval::DECLINED) {
            return 'declined';
        }

        if (!hash_equals($approval->data_hash, $currentHash)) {
            return 'outdated';
        }

        if ($approval->status === EadApproval::APPROVED) {
            return 'approved';
        }

        return $approval->isExpired() ? 'expired' : 'pending';
    }

    /**
     * Builds the workbook as it stands, stores that exact file, replaces any
     * earlier open request for the same site and year, and emails the link.
     *
     * @param array{name: string, email: string, job_title?: string|null} $approver
     * @return array{approval: EadApproval, url: string, mailed: bool, warnings: string[]}
     */
    public function request(
        EadFacility $facility,
        Location $location,
        array $emissions,
        EadTemplateUpload $template,
        array $approver,
        ?int $requestedBy,
        string $requesterName,
    ): array {
        $built = $this->builder->build($facility, $emissions, Storage::disk($template->disk)->get($template->path));

        $path = "ead-approvals/{$location->company_id}/" . Str::uuid() . '.xlsx';
        Storage::disk('local')->put($path, $built['bytes']);

        $token = Str::random(48);

        $approval = DB::transaction(function () use ($facility, $location, $emissions, $template, $approver, $requestedBy, $path, $built, $token) {
            EadApproval::where('location_id', $location->id)
                ->where('year', $emissions['year'])
                ->where('status', EadApproval::PENDING)
                ->update(['status' => EadApproval::CANCELLED]);

            return EadApproval::create([
                'company_id' => $location->company_id,
                'location_id' => $location->id,
                'year' => $emissions['year'],
                'token_hash' => hash('sha256', $token),
                'approver_name' => $approver['name'],
                'approver_email' => $approver['email'],
                'approver_job_title' => $approver['job_title'] ?? null,
                'requested_by' => $requestedBy,
                'expires_at' => now()->addDays(self::LINK_DAYS),
                'workbook_disk' => 'local',
                'workbook_path' => $path,
                'workbook_sha256' => hash('sha256', $built['bytes']),
                'data_hash' => $this->dataHash($facility, $emissions, $template),
                'total_tonnes' => $emissions['total_tonnes'],
                'status' => EadApproval::PENDING,
            ]);
        });

        $url = route('ead-approval.show', $token);
        $mailed = $this->mail($approval, $facility, $url, $requesterName);

        return ['approval' => $approval, 'url' => $url, 'mailed' => $mailed, 'warnings' => $built['warnings']];
    }

    public function findByToken(string $token): ?EadApproval
    {
        return EadApproval::with(['company', 'location'])
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }

    /** Only a pending, unexpired request can be decided, and only once. */
    public function canDecide(EadApproval $approval): bool
    {
        return $approval->status === EadApproval::PENDING && !$approval->isExpired();
    }

    public function decide(EadApproval $approval, bool $approve, string $typedName, ?string $note, ?string $ip, ?string $userAgent): void
    {
        $approval->update([
            'status' => $approve ? EadApproval::APPROVED : EadApproval::DECLINED,
            'decided_at' => now(),
            'decided_name' => $typedName,
            'decision_note' => $note,
            'decided_ip' => $ip,
            'decided_user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
        ]);
    }

    public function cancel(EadApproval $approval): void
    {
        if ($approval->status === EadApproval::PENDING) {
            $approval->update(['status' => EadApproval::CANCELLED]);
        }
    }

    private function mail(EadApproval $approval, EadFacility $facility, string $url, string $requesterName): bool
    {
        try {
            Mail::mailer(mail_transport_for_mailbox('noreply'))
                ->to($approval->approver_email, $approval->approver_name)
                ->send(new EadApprovalRequestMail(
                    approverName: $approval->approver_name,
                    companyName: (string) $facility->company?->name,
                    facilityName: $facility->facility_name ?: ($facility->location->name ?? 'the facility'),
                    year: $approval->year,
                    totalTonnes: number_format($approval->total_tonnes, 2),
                    requestedBy: $requesterName,
                    url: $url,
                    expiresOn: $approval->expires_at->format('d M Y'),
                ));

            return true;
        } catch (\Throwable $e) {
            // The link is still shown to the requester, who can send it another way.
            Log::warning('EAD approval email failed', ['approval_id' => $approval->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    private function sortKeys(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($v) => $this->sortKeys($v), $value);
    }
}
