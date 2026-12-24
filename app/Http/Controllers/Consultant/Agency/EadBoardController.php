<?php

namespace App\Http\Controllers\Consultant\Agency;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Consultant\Agency\Concerns\ResolvesConsultantAgency;
use App\Models\ConsultantClientEngagement;
use App\Models\Location;
use App\Services\Ead\EadApprovalService;
use App\Services\Ead\EadBoardService;
use App\Services\Ead\EadFacilityService;
use App\Services\Ead\EadFullMrvAccess;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The consultant's view across clients of Abu Dhabi EAD MRV: every site of
 * every active client, its status and approval. Editing happens inside the
 * client's workspace (the "Open" button enters it), so this page only reads,
 * apart from buying Full MRV for a client site: the agency pays for its
 * managed clients, at the partner price.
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
            'partnerPrice' => EadFullMrvAccess::partnerPrice(),
        ]);
    }

    public function buyFullMrv(
        Request $request,
        ConsultantClientEngagement $engagement,
        Location $location,
        EadFacilityService $facilities,
        EadFullMrvAccess $access,
        PaymentService $payments,
    ) {
        $consultantOrg = $this->consultantCompany();
        abort_unless((int) $engagement->consultant_company_id === (int) $consultantOrg->id && $engagement->status === 'active', 404);
        abort_unless((int) $location->company_id === (int) $engagement->managed_company_id, 404);

        $client = $engagement->managedCompany;
        abort_unless($client && $facilities->abuDhabiLocations($client)->contains('id', $location->id), 404);

        $year = (int) $request->validate(['year' => 'required|integer|min:2000|max:' . now()->year])['year'];

        try {
            $transaction = $access->startPurchase($consultantOrg, $location->setRelation('company', $client), $year, true, $payments);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('consultant.packs.payment.checkout', $transaction->id);
    }
}
