<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\EadFullMrvAddOn;
use App\Services\Ead\EadFacilityService;
use App\Services\Ead\EadFullMrvAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Super admin: add the EAD Full MRV add-on to a site and year without a
 * payment (a negotiated deal, a pilot, or a payment that went through but was
 * not applied), or withdraw such a grant. A paid add-on is not withdrawn
 * here: refunds go through the payment gateway, and the record stays with
 * its invoice.
 */
class EadFullMrvGrantController extends Controller
{
    public function store(Request $request, Company $company, EadFacilityService $facilities, EadFullMrvAccess $access): RedirectResponse
    {
        $sites = $facilities->abuDhabiLocations($company);

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'in:' . $sites->pluck('id')->implode(',')],
            'year' => 'required|integer|min:2020|max:' . now()->year,
            'note' => 'required|string|max:200',
        ], [
            'location_id.in' => 'Choose one of this company\'s Abu Dhabi sites.',
            'note.required' => 'Say why it is granted, for the record.',
        ]);

        $location = $sites->firstWhere('id', (int) $validated['location_id']);

        try {
            $access->grant($location, (int) $validated['year'], Auth::guard('admin')->id(), 'Granted: ' . $validated['note']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Full MRV granted for {$location->name}, {$validated['year']}.");
    }

    public function destroy(Company $company, EadFullMrvAddOn $addOn): RedirectResponse
    {
        abort_unless((int) $addOn->company_id === (int) $company->id, 404);

        if ($addOn->source !== EadFullMrvAddOn::ADMIN_GRANT) {
            return back()->with('error', 'Only a granted add-on can be withdrawn here. A paid one is refunded through the payment gateway.');
        }

        $addOn->delete();

        return back()->with('success', 'Full MRV grant withdrawn.');
    }
}
