<?php

namespace App\Http\Controllers\Consultant\Agency;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Consultant\Agency\Concerns\ResolvesConsultantAgency;
use App\Services\Ead\EadApprovalService;
use App\Services\Ead\EadBoardService;
use Illuminate\Http\Request;

/**
 * The consultant's view across clients of Abu Dhabi EAD MRV: every site of
 * every active client, its status and approval. Editing happens inside the
 * client's workspace (the "Open" button enters it), so this page only reads.
 */
class EadBoardController extends Controller
{
    use ResolvesConsultantAgency;

    public function __construct(
        protected EadBoardService $board,
    ) {}

    public function index(Request $request)
    {
        $consultantOrg = $this->consultantCompany();

        $year = (int) $request->input('year');
        if ($year < 2020 || $year > now()->year) {
            $year = now()->year - 1;
        }

        return view('consultant.agency.ead.index', [
            'board' => $this->board->forConsultant($consultantOrg, $year),
            'years' => range(now()->year, max(2023, now()->year - 4)),
            'states' => EadApprovalService::STATES,
        ]);
    }
}
