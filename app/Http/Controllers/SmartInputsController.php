<?php

namespace App\Http\Controllers;

use App\Models\BillUpload;
use App\Models\SmartInputLead;
use App\Services\Bills\BillExtractor;
use App\Services\Bills\BillProcessor;
use App\Services\Bills\BillReviewForm;
use App\Services\Bills\SmartInputLeads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * /smart-inputs: the public page that explains automatic bill entry, and
 * the demo behind it.
 *
 * A visitor gives their name, company, email and WhatsApp number, proves
 * the email with a one-time code, and can then have a few bills read. The
 * demo never writes to measurements -- the visitor has no company -- so
 * "Approve" shows where the figures would be saved instead.
 *
 * The verified visitor is remembered by an encrypted cookie holding their
 * lead id, for a week, so the demo needs no login.
 */
class SmartInputsController extends Controller
{
    private const COOKIE = 'smart_inputs_lead';
    private const PENDING = 'smart_inputs.pending_lead';
    private const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly BillProcessor $processor,
        private readonly SmartInputLeads $leads,
    ) {
    }

    public function landing(Request $request)
    {
        $this->enabled();

        return view('smart-inputs.landing', [
            'lead' => $this->currentLead($request),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $this->enabled();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'company_name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email:filter', 'max:191'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9 ()\-]{7,20}$/'],
            'consent' => ['accepted'],
        ], [
            'phone.regex' => 'Enter a phone number with country code, for example +971 50 123 4567.',
            'consent.accepted' => 'Please agree to how we store your bills before continuing.',
        ]);
        $email = Str::lower(trim($validated['email']));

        // Per address and per network, so the form cannot be used to send
        // code emails to someone else in bulk.
        foreach (['smart-otp:email:' . $email => [3, 3600], 'smart-otp:ip:' . $request->ip() => [10, 86400]] as $key => [$max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['email' => 'Too many codes requested. Please try again later.'])->redirectTo(route('smart-inputs.index') . '#try');
            }
            RateLimiter::hit($key, $decay);
        }

        $lead = SmartInputLead::firstOrNew(['email' => $email]);
        $lead->fill([
            'name' => trim($validated['name']),
            'company_name' => trim($validated['company_name']),
            'phone' => trim($validated['phone']),
            'consent_at' => now(),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);
        if (!$lead->exists) {
            // Where the first visit came from; later visits do not overwrite it.
            $lead->fill([
                'utm_source' => Str::limit((string) $request->input('utm_source'), 100, '') ?: null,
                'utm_medium' => Str::limit((string) $request->input('utm_medium'), 100, '') ?: null,
                'utm_campaign' => Str::limit((string) $request->input('utm_campaign'), 100, '') ?: null,
                'referrer' => Str::limit((string) $request->input('referrer'), 250, '') ?: null,
            ]);
        }
        $lead->save();

        if (!$this->leads->sendCode($lead)) {
            throw ValidationException::withMessages(['email' => 'We could not send the code to this address. Please check it and try again.'])
                ->redirectTo(route('smart-inputs.index') . '#try');
        }

        $request->session()->put(self::PENDING, $lead->id);

        return redirect()->route('smart-inputs.verify.form');
    }

    public function verifyForm(Request $request)
    {
        $this->enabled();
        $lead = $this->pendingLead($request);

        return view('smart-inputs.verify', ['lead' => $lead]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $this->enabled();
        $lead = $this->pendingLead($request);

        $request->validate(['code' => ['required', 'string']]);
        $code = preg_replace('/\D/', '', (string) $request->input('code'));

        $result = $this->leads->checkCode($lead, $code);
        if ($result !== 'ok') {
            throw ValidationException::withMessages(['code' => match ($result) {
                'expired' => 'This code has expired. Ask for a new one below.',
                'locked' => 'Too many wrong tries. Ask for a new code below.',
                default => 'That code is not right. Check the email and try again.',
            }]);
        }

        $request->session()->forget(self::PENDING);
        Cookie::queue(self::COOKIE, (string) $lead->id, 60 * 24 * (int) config('bills.smart_inputs.session_days'));

        return redirect()->route('smart-inputs.workspace');
    }

    public function resend(Request $request): RedirectResponse
    {
        $this->enabled();
        $lead = $this->pendingLead($request);

        $wait = (int) config('bills.smart_inputs.otp_resend_seconds');
        if ($lead->otp_sent_at && $lead->otp_sent_at->gt(now()->subSeconds($wait))) {
            return back()->with('status', "Please wait a minute before asking for another code.");
        }
        $key = 'smart-otp:email:' . $lead->email;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->withErrors(['code' => 'Too many codes requested. Please try again in an hour.']);
        }
        RateLimiter::hit($key, 3600);

        return $this->leads->sendCode($lead)
            ? back()->with('status', "A new code is on its way to {$lead->email}.")
            : back()->withErrors(['code' => 'We could not send the code. Please try again shortly.']);
    }

    public function workspace(Request $request)
    {
        $lead = $this->lead($request);

        return view('smart-inputs.workspace', [
            'lead' => $lead,
            'uploads' => $lead->visibleUploads()->latest()->get(),
            'left' => $lead->billsLeft(),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $lead = $this->lead($request);

        $request->validate([
            'bill' => ['required', 'file', 'mimetypes:' . implode(',', self::MIME_TYPES), 'max:' . config('bills.max_pdf_kb')],
        ], [
            'bill.mimetypes' => 'Upload a PDF, JPG, PNG or WebP file.',
            'bill.max' => 'The file is larger than 10 MB.',
        ]);

        $file = $request->file('bill');
        if (str_starts_with((string) $file->getMimeType(), 'image/') && $file->getSize() > config('bills.max_image_kb') * 1024) {
            throw ValidationException::withMessages(['bill' => 'Photos must be under 5 MB. Take the photo at a lower resolution, or upload a PDF.']);
        }

        // The same file again shows the earlier result and uses nothing up,
        // and brings it back if the visitor had removed it.
        $existing = $lead->uploads()->where('sha256', hash_file('sha256', $file->getRealPath()))->latest()->first();
        if ($existing && $existing->status !== BillUpload::STATUS_FAILED) {
            $existing->update(['removed_by_uploader_at' => null]);

            return redirect()->route('smart-inputs.show', $existing)->with('status', 'You uploaded this file before; here is the result.');
        }

        $this->assertCanRead($lead);

        $upload = $this->processor->store($file, [
            'smart_input_lead_id' => $lead->id,
            'uploaded_by' => $lead->name,
            'uploader_ip' => $request->ip(),
        ]);

        $this->read($lead, $upload);

        return redirect()->route('smart-inputs.show', $upload);
    }

    public function show(Request $request, int $upload)
    {
        $lead = $this->lead($request);
        $upload = $this->ownUpload($lead, $upload);

        return view('smart-inputs.show', [
            'lead' => $lead,
            'upload' => $upload,
            'data' => $upload->data(),
            'calc' => $upload->calculation,
            'categories' => BillExtractor::CATEGORIES,
            'units' => BillExtractor::UNITS,
            'emirates' => BillExtractor::EMIRATES,
        ]);
    }

    public function file(Request $request, int $upload)
    {
        $upload = $this->ownUpload($this->lead($request), $upload);

        return Storage::disk($upload->disk)->response($upload->path, $upload->original_name, [
            'Content-Type' => $upload->mime_type,
            'Content-Disposition' => 'inline',
        ]);
    }

    public function retry(Request $request, int $upload): RedirectResponse
    {
        $lead = $this->lead($request);
        $upload = $this->ownUpload($lead, $upload);

        if ($upload->status === BillUpload::STATUS_FAILED) {
            $this->assertCanRead($lead);
            $this->read($lead, $upload);
        }

        return redirect()->route('smart-inputs.show', $upload);
    }

    public function review(Request $request, int $upload): RedirectResponse
    {
        $lead = $this->lead($request);
        $upload = $this->ownUpload($lead, $upload);
        abort_unless($upload->canReview(), 409);

        $validated = $request->validate(BillReviewForm::rules(['save', 'approve']));
        $data = BillReviewForm::apply($upload->data() ?? [], $validated);

        $status = $validated['action'] === 'approve' ? BillUpload::STATUS_APPROVED : BillUpload::STATUS_EXTRACTED;
        $this->processor->review($upload, $data, $status, $lead->name, $validated['review_notes'] ?? null);

        return redirect()
            ->route('smart-inputs.show', $upload)
            ->with('status', $status === BillUpload::STATUS_APPROVED ? 'Approved.' : 'Changes saved and emissions recalculated.');
    }

    /** Hides the bill from the visitor. The bill and file are kept, as the consent says. */
    public function remove(Request $request, int $upload): RedirectResponse
    {
        $upload = $this->ownUpload($this->lead($request), $upload);
        $upload->update(['removed_by_uploader_at' => now()]);

        return redirect()->route('smart-inputs.workspace')->with('status', 'Bill removed from your list.');
    }

    public function signOut(Request $request): RedirectResponse
    {
        Cookie::queue(Cookie::forget(self::COOKIE));

        return redirect()->route('smart-inputs.index');
    }

    private function read(SmartInputLead $lead, BillUpload $upload): void
    {
        @set_time_limit(180);
        $this->processor->process($upload);
        $lead->update(['last_seen_at' => now()]);
        $this->leads->billUploaded($lead, $upload->refresh());
    }

    private function assertCanRead(SmartInputLead $lead): void
    {
        if ($lead->billsLeft() === 0) {
            $limit = (int) config('bills.smart_inputs.bills_per_lead');
            throw ValidationException::withMessages(['bill' => "You have used your {$limit} free bills. To read more, talk to us at " . config('bills.smart_inputs.contact_email') . '.']);
        }

        $today = BillUpload::whereNotNull('smart_input_lead_id')->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= (int) config('bills.smart_inputs.daily_limit')) {
            throw ValidationException::withMessages(['bill' => 'The demo is very busy today. Please try again tomorrow, or email ' . config('bills.smart_inputs.contact_email') . '.']);
        }
    }

    private function enabled(): void
    {
        abort_unless(config('bills.smart_inputs.enabled'), 404);
    }

    private function currentLead(Request $request): ?SmartInputLead
    {
        $id = $request->cookie(self::COOKIE);

        return ctype_digit((string) $id)
            ? SmartInputLead::whereKey((int) $id)->whereNotNull('email_verified_at')->first()
            : null;
    }

    /** The signed-in visitor, or back to the page's sign-up form. */
    private function lead(Request $request): SmartInputLead
    {
        $this->enabled();

        $lead = $this->currentLead($request);
        if ($lead === null) {
            abort(redirect()->to(route('smart-inputs.index') . '#try'));
        }

        return $lead;
    }

    private function pendingLead(Request $request): SmartInputLead
    {
        $lead = SmartInputLead::find($request->session()->get(self::PENDING));
        if ($lead === null) {
            abort(redirect()->to(route('smart-inputs.index') . '#try'));
        }

        return $lead;
    }

    private function ownUpload(SmartInputLead $lead, int $id): BillUpload
    {
        return $lead->visibleUploads()->whereKey($id)->firstOrFail();
    }
}
