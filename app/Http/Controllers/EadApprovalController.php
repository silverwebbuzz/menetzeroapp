<?php

namespace App\Http\Controllers;

use App\Models\EadApproval;
use App\Services\Ead\EadApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The page behind an approval link: no login, the token is the credential.
 * The approver sees the figures and downloads the exact stored workbook, then
 * approves or asks for changes by typing their name. A decided, cancelled or
 * expired link still opens, to show what happened, but cannot be used again.
 */
class EadApprovalController extends Controller
{
    public function __construct(
        protected EadApprovalService $approvals,
    ) {}

    public function show(string $token)
    {
        $approval = $this->resolve($token);

        return view('ead-approval.show', [
            'approval' => $approval,
            'token' => $token,
            'canDecide' => $this->approvals->canDecide($approval),
        ]);
    }

    public function decide(Request $request, string $token)
    {
        $approval = $this->resolve($token);
        if (!$this->approvals->canDecide($approval)) {
            return redirect()->route('ead-approval.show', $token);
        }

        $approve = $request->input('decision') === 'approve';
        $validated = $request->validate([
            'decision' => 'required|in:approve,decline',
            'typed_name' => 'required|string|max:191',
            'confirm' => $approve ? 'accepted' : 'nullable',
            'note' => ($approve ? 'nullable' : 'required') . '|string|max:2000',
        ], [
            'confirm.accepted' => 'Tick the box to confirm you are authorised to approve for the operator.',
            'note.required' => 'Tell your consultant what needs to change.',
        ]);

        $this->approvals->decide(
            $approval,
            $approve,
            trim($validated['typed_name']),
            $validated['note'] ?? null,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('ead-approval.show', $token)
            ->with('status', $approve ? 'Thank you. The report is approved.' : 'Thank you. Your consultant has been asked to make the changes.');
    }

    public function workbook(string $token)
    {
        $approval = $this->resolve($token);
        abort_if($approval->status === EadApproval::CANCELLED, 404);
        abort_unless(Storage::disk($approval->workbook_disk)->exists($approval->workbook_path), 404);

        $slug = Str::slug($approval->location->name ?? 'facility') ?: 'facility';

        return response(Storage::disk($approval->workbook_disk)->get($approval->workbook_path), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"EAD-MRV-{$approval->year}-{$slug}.xlsx\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    private function resolve(string $token): EadApproval
    {
        $approval = $this->approvals->findByToken($token);
        abort_unless($approval && $approval->location, 404);

        return $approval;
    }
}
