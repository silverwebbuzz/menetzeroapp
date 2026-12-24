<?php

use App\Http\Controllers\ReportController;
use App\Models\Report;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CompanySetupController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\EmissionBoundaryController;
use App\Http\Controllers\Auth\OAuthController;
use App\Http\Controllers\Auth\ForgotPasswordController;

// Public routes
Route::get('/', [HomeController::class, 'index'])->name('home');

// Public marketing + policy pages (required for payment gateway whitelisting)
Route::get('/pricing', [\App\Http\Controllers\PageController::class, 'pricing'])->name('pricing');
Route::get('/contact', [\App\Http\Controllers\PageController::class, 'contact'])->name('contact');
Route::post('/contact', [\App\Http\Controllers\ContactInquiryController::class, 'storePublic'])
    ->middleware('throttle:6,1')
    ->name('contact.submit');
Route::get('/terms', [\App\Http\Controllers\PageController::class, 'show'])->defaults('slug', 'terms')->name('terms');
Route::get('/refunds', [\App\Http\Controllers\PageController::class, 'show'])->defaults('slug', 'refunds')->name('refunds');
Route::get('/privacy', [\App\Http\Controllers\PageController::class, 'show'])->defaults('slug', 'privacy')->name('privacy');
Route::get('/currency/{code}', [\App\Http\Controllers\PageController::class, 'switchCurrency'])->name('currency.switch');

// Public consultant directory (no contact details — leads via platform)
Route::get('/consultant-list', [\App\Http\Controllers\PublicConsultantDirectoryController::class, 'index'])->name('consultant-list.index');
Route::get('/consultant-list/{consultant}', [\App\Http\Controllers\PublicConsultantDirectoryController::class, 'show'])->name('consultant-list.show');
Route::post('/consultant-list/{consultant}/inquire', [\App\Http\Controllers\PublicConsultantDirectoryController::class, 'inquire'])
    ->middleware('throttle:6,1')
    ->name('consultant-list.inquire');

// AI bill reading test page: no login, one link per client (bill-test:link).
Route::prefix('bill_test/{token}')
    ->where(['token' => '[A-Za-z0-9]{32,64}', 'upload' => '[0-9]+'])
    ->name('bill-test.')
    ->controller(\App\Http\Controllers\BillTestController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('/{upload}', 'show')->name('show');
        Route::get('/{upload}/file', 'file')->name('file');
        Route::post('/{upload}/retry', 'retry')->middleware('throttle:10,1')->name('retry');
        Route::post('/{upload}/review', 'review')->middleware('throttle:30,1')->name('review');
    });

// EAD MRV sign-off by the facility operator: no login, the token is the credential.
Route::prefix('ead-approval/{token}')
    ->where(['token' => '[A-Za-z0-9]{48}'])
    ->name('ead-approval.')
    ->controller(\App\Http\Controllers\EadApprovalController::class)
    ->group(function () {
        Route::get('/', 'show')->middleware('throttle:60,1')->name('show');
        Route::post('/', 'decide')->middleware('throttle:10,1')->name('decide');
        Route::get('/workbook', 'workbook')->middleware('throttle:30,1')->name('workbook');
    });

// Read-only access for the site's accredited verifier: no login, the token is the credential.
Route::prefix('ead-verifier/{token}')
    ->where(['token' => '[A-Za-z0-9]{48}'])
    ->name('ead-verifier.')
    ->controller(\App\Http\Controllers\EadVerifierController::class)
    ->group(function () {
        Route::get('/', 'show')->middleware('throttle:60,1')->name('show');
        Route::get('/workbook', 'workbook')->middleware('throttle:30,1')->name('workbook');
        Route::get('/approved-workbook', 'approvedWorkbook')->middleware('throttle:30,1')->name('approved-workbook');
        Route::get('/evidence', 'evidencePack')->middleware('throttle:10,1')->name('evidence');
    });

// Public page for automatic bill entry, and its email-verified demo.
Route::prefix('smart-inputs')
    ->where(['upload' => '[0-9]+'])
    ->name('smart-inputs.')
    ->controller(\App\Http\Controllers\SmartInputsController::class)
    ->group(function () {
        Route::get('/', 'landing')->name('index');
        Route::post('/start', 'start')->middleware('throttle:10,1')->name('start');
        Route::get('/verify', 'verifyForm')->name('verify.form');
        Route::post('/verify', 'verify')->middleware('throttle:10,1')->name('verify');
        Route::post('/verify/resend', 'resend')->middleware('throttle:5,1')->name('resend');
        Route::post('/sign-out', 'signOut')->name('sign-out');
        Route::get('/try', 'workspace')->name('workspace');
        Route::post('/try', 'upload')->middleware('throttle:10,1')->name('upload');
        Route::get('/bills/{upload}', 'show')->name('show');
        Route::get('/bills/{upload}/file', 'file')->name('file');
        Route::post('/bills/{upload}/retry', 'retry')->middleware('throttle:10,1')->name('retry');
        Route::post('/bills/{upload}/review', 'review')->middleware('throttle:30,1')->name('review');
        Route::post('/bills/{upload}/remove', 'remove')->middleware('throttle:30,1')->name('remove');
    });

// MENetZero Consultant portal — consultant = agency (directory + client workspaces)
Route::prefix('consultant')->name('consultant.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Consultant\AuthController::class, 'landing'])->name('landing');
    Route::get('/getting-started', fn () => view('consultant.getting-started'))->name('getting-started');
    Route::get('/register', [\App\Http\Controllers\Consultant\AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [\App\Http\Controllers\Consultant\AuthController::class, 'register'])->name('register.post');
    Route::get('/login', [\App\Http\Controllers\Consultant\AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [\App\Http\Controllers\Consultant\AuthController::class, 'login'])->name('login.post');
    Route::post('/logout', [\App\Http\Controllers\Consultant\AuthController::class, 'logout'])->name('logout');

    // Consultant password reset (own broker + token table — see config/auth.php)
    Route::get('/forgot-password', [\App\Http\Controllers\Consultant\ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\Consultant\ForgotPasswordController::class, 'sendResetLinkEmail'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [\App\Http\Controllers\Consultant\ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\Consultant\ForgotPasswordController::class, 'reset'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    Route::middleware(['ensureConsultant', 'syncConsultantAgencySession'])->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Consultant\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/help', [\App\Http\Controllers\PortalGuideController::class, 'consultant'])->name('help');

        // Zero AI — free ESG assistant backed by the curated knowledge base.
        Route::get('/zero-ai', [\App\Http\Controllers\ZeroAiController::class, 'consultant'])->name('zero-ai');
        Route::post('/zero-ai/ask', [\App\Http\Controllers\ZeroAiController::class, 'askConsultant'])
            ->middleware('throttle:60,1')
            ->name('zero-ai.ask');
        Route::get('/company-portal-guide', [\App\Http\Controllers\PortalGuideController::class, 'company'])->name('company-guide');
        Route::get('/support', [\App\Http\Controllers\ContactInquiryController::class, 'createPortal'])->name('support');
        Route::post('/support', [\App\Http\Controllers\ContactInquiryController::class, 'storePortal'])
            ->middleware('throttle:10,1')
            ->name('support.submit');
        Route::get('/profile', [\App\Http\Controllers\Consultant\ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [\App\Http\Controllers\Consultant\ProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/submit', [\App\Http\Controllers\Consultant\ProfileController::class, 'submitForReview'])->name('profile.submit');
        Route::get('/documents', [\App\Http\Controllers\Consultant\DocumentController::class, 'index'])->name('documents.index');
        Route::post('/documents', [\App\Http\Controllers\Consultant\DocumentController::class, 'store'])->name('documents.store');
        Route::delete('/documents/{document}', [\App\Http\Controllers\Consultant\DocumentController::class, 'destroy'])->name('documents.destroy');
        Route::get('/intro-requests', [\App\Http\Controllers\Consultant\IntroRequestController::class, 'index'])->name('intro-requests.index');
        Route::get('/orders', [\App\Http\Controllers\Consultant\OrderController::class, 'index'])->name('orders.index');
    });

    // Agency hub — /consultant/clients, /consultant/packs, etc.
    Route::middleware(['syncConsultantAgencySession', 'ensureConsultantAgency', 'auth:web', 'setActiveCompany', 'checkCompanyType:consultant'])
        ->group(function () {
            Route::get('/workspace', [\App\Http\Controllers\Consultant\Agency\WorkspaceController::class, 'switcher'])->name('workspace.switcher');
            Route::post('/workspace/enter/{engagement}', [\App\Http\Controllers\Consultant\Agency\WorkspaceController::class, 'enter'])->name('workspace.enter');
            Route::post('/workspace/enter-readonly/{engagement}', [\App\Http\Controllers\Consultant\Agency\WorkspaceController::class, 'enterReadOnly'])->name('workspace.enter-readonly');
            Route::post('/workspace/exit', [\App\Http\Controllers\Consultant\Agency\WorkspaceController::class, 'exit'])->name('workspace.exit');

            // Agency invoices. The agency hub authenticates on the web guard
            // with setActiveCompany, so InvoiceController::canView() resolves
            // the agency's company the same way it does for a client.
            Route::get('/invoices/{invoice}/download', [\App\Http\Controllers\InvoiceController::class, 'download'])->name('invoices.download');

            Route::get('/renewal', [\App\Http\Controllers\Consultant\Agency\RenewalController::class, 'index'])->name('renewal.index');
            Route::post('/renewal', [\App\Http\Controllers\Consultant\Agency\RenewalController::class, 'process'])->name('renewal.process');

            Route::prefix('packs')->name('packs.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Consultant\Agency\PackCheckoutController::class, 'index'])->name('index');
                Route::post('/checkout', [\App\Http\Controllers\Consultant\Agency\PackCheckoutController::class, 'processCheckout'])->name('checkout');
                Route::post('/extra-slots', [\App\Http\Controllers\Consultant\Agency\PackCheckoutController::class, 'processExtraSlots'])->name('extra-slots');
                Route::post('/year-unlock', [\App\Http\Controllers\Consultant\Agency\PackCheckoutController::class, 'processYearUnlock'])->name('year-unlock');
                Route::get('/payment/{transaction}', [\App\Http\Controllers\Consultant\Agency\PackCheckoutController::class, 'paymentCheckout'])->name('payment.checkout');
                Route::post('/payment/razorpay', [\App\Http\Controllers\Consultant\Agency\PackCheckoutController::class, 'razorpayCallback'])->name('payment.razorpay');
            });

            // Abu Dhabi EAD MRV across all clients; editing happens in each client's workspace.
            Route::get('/ead-mrv', [\App\Http\Controllers\Consultant\Agency\EadBoardController::class, 'index'])->name('ead.index');
            Route::post('/ead-mrv/{engagement}/{location}/full-mrv', [\App\Http\Controllers\Consultant\Agency\EadBoardController::class, 'buyFullMrv'])->whereNumber(['engagement', 'location'])->middleware('throttle:10,1')->name('ead.full-mrv.buy');

            Route::resource('clients', \App\Http\Controllers\Consultant\Agency\ManagedClientController::class);
            Route::get('/clients/{client}/move', [\App\Http\Controllers\Consultant\Agency\ManagedClientController::class, 'moveForm'])
                ->name('clients.move');
            Route::post('/clients/{client}/move', [\App\Http\Controllers\Consultant\Agency\ManagedClientController::class, 'move'])
                ->name('clients.move.store');

            // Team & access (same tables as client companies; consultant free trial = view only)
            Route::prefix('team')->name('team.')->group(function () {
                Route::get('/', [\App\Http\Controllers\RoleManagementController::class, 'index'])->name('index');
                Route::get('/roles/create', [\App\Http\Controllers\RoleManagementController::class, 'create'])->name('roles.create');
                Route::post('/roles', [\App\Http\Controllers\RoleManagementController::class, 'store'])->name('roles.store');
                Route::get('/roles/{role}/edit', [\App\Http\Controllers\RoleManagementController::class, 'edit'])->name('roles.edit');
                Route::put('/roles/{role}', [\App\Http\Controllers\RoleManagementController::class, 'update'])->name('roles.update');
                Route::delete('/roles/{role}', [\App\Http\Controllers\RoleManagementController::class, 'destroy'])->name('roles.destroy');

                Route::post('/invites', [\App\Http\Controllers\StaffManagementController::class, 'store'])->name('invites.store');
                Route::get('/invites/{invitation}/success', [\App\Http\Controllers\StaffManagementController::class, 'invitationSuccess'])->name('invites.success');
                Route::post('/invites/{invitation}/resend', [\App\Http\Controllers\StaffManagementController::class, 'resendInvitation'])->name('invites.resend');
                Route::delete('/invites/{invitation}', [\App\Http\Controllers\StaffManagementController::class, 'cancelInvitation'])->name('invites.cancel');
                Route::put('/members/{access}/role', [\App\Http\Controllers\StaffManagementController::class, 'updateRole'])->name('members.update-role');
                Route::delete('/members/{access}', [\App\Http\Controllers\StaffManagementController::class, 'destroy'])->name('members.destroy');
            });
        });
});

// MENetZero 2.0 theme switching (Phase 0 — documentation/redesign.md).
//
// Deliberately open to any visitor: the theme changes appearance only, and
// every route keeps its full middleware stack regardless of theme, so no
// data access changes. See redesign.md section 7A.1 for why the original
// Super Admin restriction was overridden (super admins use the 'admin'
// guard and cannot reach the company portal at all).
//
// There is NO theme UI anywhere in the product — this is URL-only.
// Set THEME_SWITCH_ENABLED=false in .env to disable instantly.
Route::get('/theme/{theme}', function (string $theme) {
    $themes = app(\App\Services\ThemeResolver::class);

    if (! $themes->switchEnabled()) {
        abort(404);
    }

    if ($theme === 'reset' || $theme === 'default') {
        $themes->forget();
    } elseif (! $themes->set($theme)) {
        abort(404);
    }

    return redirect()->back()->withInput();
})->where('theme', '[a-z-]+')->name('theme.switch');

// Authentication routes - Client
Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
Route::post('/register', [RegisterController::class, 'register']);

Route::get('/login', function () {
    return view('auth.login', ['isConsultantLogin' => false]);
})->name('login');

Route::post('/login', function (\Illuminate\Http\Request $request) {
    $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required'],
    ]);

    // Use 'web' guard (users table - clients and staff)
    if (\Illuminate\Support\Facades\Auth::guard('web')->attempt($credentials, true)) {
        $request->session()->regenerate();
        
        $user = auth('web')->user();
        
        // Check if user has multiple company access (owned + staff)
        if ($user && $user->hasMultipleCompanyAccess()) {
            return redirect()->route('account.selector');
        }
        
        $company = $user->getActiveCompany();
        if ($company?->isConsultantOrg()) {
            $consultant = \App\Models\Consultant::where('email', $user->email)
                ->where('is_active', true)
                ->first();

            if ($consultant) {
                \Illuminate\Support\Facades\Auth::guard('consultant')->login($consultant);
                app(\App\Services\ConsultantAccountService::class)->syncWebSession($consultant);
            }

            return redirect()->intended(route('consultant.dashboard'));
        }

        return redirect()->intended(route('client.dashboard'));
    }

    if (\App\Models\Consultant::where('email', $credentials['email'])->where('is_active', true)->exists()) {
        return back()
            ->withErrors(['email' => 'This is a consultant account — sign in at the consultant portal.'])
            ->with('consultant_login_url', route('consultant.login'))
            ->onlyInput('email');
    }

    return back()->withErrors(['email' => 'The provided credentials do not match our records.'])->onlyInput('email');
})->name('login.post');

Route::post('/logout', function () {
    \Illuminate\Support\Facades\Auth::guard('consultant')->logout();
    \Illuminate\Support\Facades\Auth::guard('web')->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect('/');
})->name('logout');

// OAuth routes
Route::get('/auth/google', [OAuthController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/consultant/auth/google', [OAuthController::class, 'redirectToGoogle'])->name('consultant.auth.google');
Route::get('/auth/google/callback', [OAuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');

// Password reset routes
Route::get('/forgot-password', [ForgotPasswordController::class, 'showForgotPasswordForm'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');
Route::get('/password/reset-success', [ForgotPasswordController::class, 'resetSuccess'])->name('password.reset-success');
Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->name('password.update');

// Invitation acceptance route (public)
Route::get('/invitations/accept/{token}', [\App\Http\Controllers\InvitationController::class, 'accept'])->name('invitations.accept');
Route::post('/invitations/accept/{token}', [\App\Http\Controllers\InvitationController::class, 'processAccept'])->name('invitations.accept.process');
Route::get('/invitations/{token}/setup-password/{password_token}', [\App\Http\Controllers\InvitationController::class, 'setupPassword'])->name('invitations.setup-password');
Route::post('/invitations/{token}/setup-password/{password_token}', [\App\Http\Controllers\InvitationController::class, 'processSetupPassword'])->name('invitations.setup-password.process');

// Company setup route (POST only - form is on dashboard, not separate page)
Route::middleware('auth')->group(function () {
    Route::post('/company/setup', [CompanySetupController::class, 'store'])->name('company.setup.store');
});

// Account Switcher (for users with multiple company access - owned + staff)
Route::middleware(['auth:web'])->group(function () {
    Route::get('/account/selector', [\App\Http\Controllers\AccountSelectorController::class, 'index'])->name('account.selector');
    Route::post('/account/switch', [\App\Http\Controllers\AccountSelectorController::class, 'switch'])->name('account.switch');
});

// Profile Routes - Separate for Client and Consultant

// Client Routes - Use web guard (default)
Route::middleware([
    'auth:web',
    'setActiveCompany',
    'ensureConsultantManagedWorkspace',
    'checkCompanyType:client',
    'restrictManagedClientWorkspace',
    'ensureOnboardingComplete',
    // Runs after onboarding so the company exists before we ask it to pay.
    'ensureSubscribed',
])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('client.dashboard');
    Route::get('/help', [\App\Http\Controllers\PortalGuideController::class, 'company'])->name('client.help');

    // Zero AI — free ESG assistant backed by the curated knowledge base.
    Route::get('/zero-ai', [\App\Http\Controllers\ZeroAiController::class, 'company'])->name('client.zero-ai');
    Route::post('/zero-ai/ask', [\App\Http\Controllers\ZeroAiController::class, 'askCompany'])
        ->middleware('throttle:60,1')
        ->name('client.zero-ai.ask');
    Route::get('/support', [\App\Http\Controllers\ContactInquiryController::class, 'createPortal'])->name('client.support');
    Route::post('/support', [\App\Http\Controllers\ContactInquiryController::class, 'storePortal'])
        ->middleware('throttle:10,1')
        ->name('client.support.submit');
    
    // Profile routes
    Route::get('/profile', [ProfileController::class, 'index'])->name('client.profile');
    Route::post('/profile/personal', [ProfileController::class, 'updatePersonal'])->name('profile.update.personal');
    Route::post('/profile/company', [ProfileController::class, 'updateCompany'])->name('profile.update.company');
    Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.update.password');
    
    // Location routes
    Route::resource('locations', LocationController::class);
    Route::post('/locations/{location}/toggle-status', [LocationController::class, 'toggleStatus'])->name('locations.toggle-status');
    Route::post('/locations/{location}/toggle-head-office', [LocationController::class, 'toggleHeadOffice'])->name('locations.toggle-head-office');
    
    // Emission boundaries routes
    Route::get('/locations/{location}/emission-boundaries', [EmissionBoundaryController::class, 'index'])->name('emission-boundaries.index');
    Route::post('/locations/{location}/emission-boundaries', [EmissionBoundaryController::class, 'store'])->name('emission-boundaries.store');
    
    // Legacy measurements UI removed — redirect old URLs to Quick Input
    Route::redirect('/measurements', '/quick-input/entries');
    Route::get('/measurements/{path}', fn () => redirect()->route('quick-input.index'))->where('path', '.*');

    // Upload bill: AI reads a bill, the company approves it into its emissions.
    Route::prefix('bills')->name('bills.')->controller(\App\Http\Controllers\CompanyBillsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'upload')->middleware('throttle:20,1')->name('upload');
        Route::post('/top-up', 'buyTopUp')->middleware('throttle:10,1')->name('top-up');
        Route::get('/{upload}', 'show')->whereNumber('upload')->name('show');
        Route::get('/{upload}/file', 'file')->whereNumber('upload')->name('file');
        Route::post('/{upload}/retry', 'retry')->whereNumber('upload')->middleware('throttle:10,1')->name('retry');
        Route::post('/{upload}/review', 'review')->whereNumber('upload')->middleware('throttle:30,1')->name('review');
    });

    // Quick Input routes
    Route::prefix('quick-input')->name('quick-input.')->group(function () {
        Route::get('/entries', [\App\Http\Controllers\QuickInputController::class, 'index'])->name('index');
        Route::get('/help-guide', [\App\Http\Controllers\QuickInputController::class, 'helpGuide'])->name('help-guide');
        Route::get('/scope3-help-guide', [\App\Http\Controllers\QuickInputController::class, 'scope3HelpGuide'])->name('scope3-help-guide');
        Route::get('/entries/export', [\App\Http\Controllers\QuickInputController::class, 'export'])->name('export');
        // Bulk import has its own page — the two upload panels used to sit above
        // the entries table and pushed the listing off-screen.
        Route::get('/bulk-import', [\App\Http\Controllers\QuickInputController::class, 'bulkImport'])->name('bulk-import.index');
        Route::delete('/entries/bulk-destroy', [\App\Http\Controllers\QuickInputController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::get('/bulk-import/template', [\App\Http\Controllers\Scope12BulkImportController::class, 'downloadTemplate'])->name('bulk-import.template');
        Route::post('/bulk-import', [\App\Http\Controllers\Scope12BulkImportController::class, 'import'])->name('bulk-import.import');
        // Scope 3 has its own template and importer (2 factor conditions vs 6).
        // Must stay above the /{scope}/{slug} wildcard below.
        Route::get('/scope3-bulk-import/template', [\App\Http\Controllers\Scope3BulkImportController::class, 'downloadTemplate'])->name('scope3-bulk-import.template');
        Route::post('/scope3-bulk-import', [\App\Http\Controllers\Scope3BulkImportController::class, 'import'])->name('scope3-bulk-import.import');
        Route::get('/entries/{id}', [\App\Http\Controllers\QuickInputController::class, 'view'])->name('view');
        Route::get('/entries/{id}/documents/{index}/download', [\App\Http\Controllers\QuickInputController::class, 'downloadSupportingDocument'])->name('documents.download');
        Route::get('/entries/{id}/edit', [\App\Http\Controllers\QuickInputController::class, 'edit'])->name('edit');
        Route::put('/entries/{id}', [\App\Http\Controllers\QuickInputController::class, 'update'])->name('update');
        Route::delete('/entries/{id}', [\App\Http\Controllers\QuickInputController::class, 'destroy'])->name('destroy');
        Route::get('/{scope}/{slug}', [\App\Http\Controllers\QuickInputController::class, 'show'])->name('show');
        Route::post('/{scope}/{slug}', [\App\Http\Controllers\QuickInputController::class, 'store'])->name('store');
    });
    
    // Quick Input API routes (AJAX)
    Route::prefix('api/quick-input')->name('api.quick-input.')->group(function () {
        Route::post('/calculate', [\App\Http\Controllers\QuickInputController::class, 'calculate'])->name('calculate');
        Route::get('/fuel-categories/{sourceId}', [\App\Http\Controllers\QuickInputController::class, 'getFuelCategories'])->name('fuel-categories');
        Route::get('/fuel-types/{sourceId}', [\App\Http\Controllers\QuickInputController::class, 'getFuelTypes'])->name('fuel-types');
        Route::get('/units/{sourceId}', [\App\Http\Controllers\QuickInputController::class, 'getUnits'])->name('units');
        Route::get('/vehicle-types/{sourceId}', [\App\Http\Controllers\QuickInputController::class, 'getVehicleTypes'])->name('vehicle-types');
        Route::get('/vehicle-fuel-types/{sourceId}', [\App\Http\Controllers\QuickInputController::class, 'getVehicleFuelTypes'])->name('vehicle-fuel-types');
        Route::get('/vehicle-uoms/{sourceId}', [\App\Http\Controllers\QuickInputController::class, 'getVehicleUoms'])->name('vehicle-uoms');
        Route::get('/get-vehicle-form-fields', [\App\Http\Controllers\QuickInputController::class, 'getFormFieldsForVehicle'])->name('vehicle-form-fields');
    });
    
    // Company reporting methodology settings (Phase 0)
    Route::get('/settings/reporting', [\App\Http\Controllers\CompanyReportingSettingsController::class, 'edit'])->name('settings.reporting');
    Route::post('/settings/reporting', [\App\Http\Controllers\CompanyReportingSettingsController::class, 'update'])->name('settings.reporting.update');

    // Reporting-year context (Phase B). Sets the session year the whole
    // portal reads, so the year stops depending on every link remembering
    // to carry ?fiscal_year=. Same session key the disclosure controllers
    // already use, so the two stay in agreement.
    Route::post('/reporting-year', [\App\Http\Controllers\ReportingYearController::class, 'update'])->name('reporting-year.update');

    // IFRS S1 / S2 disclosures (Phase 1–2)
    Route::prefix('disclosures')->name('disclosures.')->middleware('disclosureAccess')->group(function () {
        Route::get('/', [\App\Http\Controllers\Disclosure\OverviewController::class, 'hub'])->name('hub');
        Route::redirect('/overview', '/disclosures');

        // IFRS S2 (Phase 1)
        Route::prefix('ifrs-s2')->name('s2.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\OverviewController::class, 's2'])->name('overview');
            Route::get('/sections/{section}', [\App\Http\Controllers\Disclosure\SectionController::class, 'editS2'])->name('sections.edit');
            Route::post('/sections/{section}', [\App\Http\Controllers\Disclosure\SectionController::class, 'updateS2'])->name('sections.update');

            Route::get('/climate-risks', [\App\Http\Controllers\Disclosure\ClimateRiskController::class, 'index'])->name('climate-risks.index');
            Route::post('/climate-risks', [\App\Http\Controllers\Disclosure\ClimateRiskController::class, 'store'])->name('climate-risks.store');
            Route::put('/climate-risks/{climateRisk}', [\App\Http\Controllers\Disclosure\ClimateRiskController::class, 'update'])->name('climate-risks.update');
            Route::delete('/climate-risks/{climateRisk}', [\App\Http\Controllers\Disclosure\ClimateRiskController::class, 'destroy'])->name('climate-risks.destroy');

            Route::get('/opportunities', [\App\Http\Controllers\Disclosure\ClimateOpportunityController::class, 'index'])->name('climate-opportunities.index');
            Route::post('/opportunities', [\App\Http\Controllers\Disclosure\ClimateOpportunityController::class, 'store'])->name('climate-opportunities.store');
            Route::put('/opportunities/{climateOpportunity}', [\App\Http\Controllers\Disclosure\ClimateOpportunityController::class, 'update'])->name('climate-opportunities.update');
            Route::delete('/opportunities/{climateOpportunity}', [\App\Http\Controllers\Disclosure\ClimateOpportunityController::class, 'destroy'])->name('climate-opportunities.destroy');

            Route::get('/targets', [\App\Http\Controllers\Disclosure\ReductionTargetController::class, 'index'])->name('targets.index');
            Route::post('/targets', [\App\Http\Controllers\Disclosure\ReductionTargetController::class, 'store'])->name('targets.store');
            Route::put('/targets/{reductionTarget}', [\App\Http\Controllers\Disclosure\ReductionTargetController::class, 'update'])->name('targets.update');
            Route::delete('/targets/{reductionTarget}', [\App\Http\Controllers\Disclosure\ReductionTargetController::class, 'destroy'])->name('targets.destroy');

            Route::get('/report', [\App\Http\Controllers\Disclosure\IfrsS2ReportController::class, 'preview'])->name('report.preview');
            Route::get('/report/pdf', [\App\Http\Controllers\Disclosure\IfrsS2ReportController::class, 'exportPdf'])->name('report.pdf');
        });

        // IFRS S1 (Phase 2)
        Route::prefix('ifrs-s1')->name('s1.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\OverviewController::class, 's1'])->name('overview');
            Route::get('/sections/{section}', [\App\Http\Controllers\Disclosure\SectionController::class, 'editS1'])->name('sections.edit');
            Route::post('/sections/{section}', [\App\Http\Controllers\Disclosure\SectionController::class, 'updateS1'])->name('sections.update');

            Route::get('/material-topics', [\App\Http\Controllers\Disclosure\MaterialTopicsController::class, 'edit'])->name('material-topics');
            Route::post('/material-topics', [\App\Http\Controllers\Disclosure\MaterialTopicsController::class, 'update'])->name('material-topics.update');

            Route::get('/sustainability-risks', [\App\Http\Controllers\Disclosure\SustainabilityRiskController::class, 'index'])->name('sustainability-risks.index');
            Route::post('/sustainability-risks', [\App\Http\Controllers\Disclosure\SustainabilityRiskController::class, 'store'])->name('sustainability-risks.store');
            Route::put('/sustainability-risks/{sustainabilityRisk}', [\App\Http\Controllers\Disclosure\SustainabilityRiskController::class, 'update'])->name('sustainability-risks.update');
            Route::delete('/sustainability-risks/{sustainabilityRisk}', [\App\Http\Controllers\Disclosure\SustainabilityRiskController::class, 'destroy'])->name('sustainability-risks.destroy');

            Route::get('/report', [\App\Http\Controllers\Disclosure\IfrsS1ReportController::class, 'preview'])->name('report.preview');
            Route::get('/report/pdf', [\App\Http\Controllers\Disclosure\IfrsS1ReportController::class, 'exportPdf'])->name('report.pdf');
        });

        // GRI (Phase 3)
        Route::prefix('gri')->name('gri.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\OverviewController::class, 'gri'])->name('overview');
            Route::get('/sections/{section}', [\App\Http\Controllers\Disclosure\SectionController::class, 'editGri'])->name('sections.edit');
            Route::post('/sections/{section}', [\App\Http\Controllers\Disclosure\SectionController::class, 'updateGri'])->name('sections.update');

            Route::get('/material-topics', [\App\Http\Controllers\Disclosure\MaterialTopicsController::class, 'editGri'])->name('material-topics');
            Route::post('/material-topics', [\App\Http\Controllers\Disclosure\MaterialTopicsController::class, 'updateGri'])->name('material-topics.update');

            Route::get('/report', [\App\Http\Controllers\Disclosure\GriReportController::class, 'preview'])->name('report.preview');
            Route::get('/report/pdf', [\App\Http\Controllers\Disclosure\GriReportController::class, 'exportPdf'])->name('report.pdf');
            Route::get('/content-index.csv', [\App\Http\Controllers\Disclosure\GriReportController::class, 'exportContentIndex'])->name('content-index');
            Route::get('/content-index-full.csv', [\App\Http\Controllers\Disclosure\GriReportController::class, 'exportContentIndexExtended'])->name('content-index-full');
            Route::get('/content-index-enterprise.csv', [\App\Http\Controllers\Disclosure\GriReportController::class, 'exportContentIndexEnterprise'])->name('content-index-enterprise');
        });

        Route::get('/esg-dashboard', [\App\Http\Controllers\Disclosure\EsgDashboardController::class, 'index'])->name('esg-dashboard');

        // Phase C — ESG depth (stakeholders, materiality, supply chain, targets)
        Route::get('/esg-depth', [\App\Http\Controllers\Disclosure\EsgDepthController::class, 'overview'])->name('esg-depth.overview');

        Route::prefix('stakeholders')->name('stakeholders.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\StakeholderEngagementController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Disclosure\StakeholderEngagementController::class, 'store'])->name('store');
            Route::put('/{stakeholderEngagement}', [\App\Http\Controllers\Disclosure\StakeholderEngagementController::class, 'update'])->name('update');
            Route::delete('/{stakeholderEngagement}', [\App\Http\Controllers\Disclosure\StakeholderEngagementController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('materiality-matrix')->name('materiality-matrix.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\MaterialityMatrixController::class, 'index'])->name('index');
            // Read-only view for the Overview nav item. The index above stays
            // the editable form under Governance.
            Route::get('/snapshot', [\App\Http\Controllers\Disclosure\MaterialityMatrixController::class, 'snapshot'])->name('snapshot');
            Route::post('/', [\App\Http\Controllers\Disclosure\MaterialityMatrixController::class, 'update'])->name('update');
        });

        Route::prefix('supply-chain')->name('supply-chain.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\SupplyChainSupplierController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Disclosure\SupplyChainSupplierController::class, 'store'])->name('store');
            Route::put('/{supplyChainSupplier}', [\App\Http\Controllers\Disclosure\SupplyChainSupplierController::class, 'update'])->name('update');
            Route::delete('/{supplyChainSupplier}', [\App\Http\Controllers\Disclosure\SupplyChainSupplierController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('esg-targets')->name('esg-targets.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\EsgSustainabilityTargetController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Disclosure\EsgSustainabilityTargetController::class, 'store'])->name('store');
            Route::put('/{esgSustainabilityTarget}', [\App\Http\Controllers\Disclosure\EsgSustainabilityTargetController::class, 'update'])->name('update');
            Route::delete('/{esgSustainabilityTarget}', [\App\Http\Controllers\Disclosure\EsgSustainabilityTargetController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('esg-scorecard')->name('esg-scorecard.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'update'])->name('update');
            Route::post('/sync', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'sync'])->name('sync');
            Route::get('/export.xlsx', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'exportExcel'])->name('export');
            Route::get('/export-enterprise.xlsx', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'exportExcelEnterprise'])->name('export-enterprise');
            Route::get('/import-template.csv', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'downloadImportTemplate'])->name('import-template');
            Route::post('/import', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'importCsv'])->name('import');
            Route::get('/hris-import-template.csv', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'downloadHrisImportTemplate'])->name('hris-import-template');
            Route::post('/hris-import', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'importHrisCsv'])->name('hris-import');
        });

        Route::prefix('sasb')->name('sasb.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\SasbIndexController::class, 'index'])->name('index');
            Route::post('/sector', [\App\Http\Controllers\Disclosure\SasbIndexController::class, 'updateSector'])->name('sector');
            Route::get('/export.csv', [\App\Http\Controllers\Disclosure\SasbIndexController::class, 'exportCsv'])->name('export');
        });

        // UAE ESG Report (unified export)
        Route::prefix('uae-esg-report')->name('uae-esg.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Disclosure\OverviewController::class, 'uaeEsg'])->name('overview');
            Route::get('/sections/{section}', [\App\Http\Controllers\Disclosure\SectionController::class, 'editEsgReport'])->name('sections.edit');
            Route::post('/sections/{section}', [\App\Http\Controllers\Disclosure\SectionController::class, 'updateEsgReport'])->name('sections.update');
            Route::get('/report', [\App\Http\Controllers\Disclosure\UaeEsgReportController::class, 'preview'])->name('report.preview');
            Route::get('/report/pdf', [\App\Http\Controllers\Disclosure\UaeEsgReportController::class, 'exportPdf'])->name('report.pdf');
            Route::get('/report/pdf-enterprise', [\App\Http\Controllers\Disclosure\UaeEsgReportController::class, 'exportPdfEnterprise'])->name('report.pdf-enterprise');
            Route::post('/assurance', [\App\Http\Controllers\Disclosure\UaeEsgReportController::class, 'uploadAssurance'])->name('assurance.upload');
            Route::get('/assurance/download', [\App\Http\Controllers\Disclosure\UaeEsgReportController::class, 'downloadAssurance'])->name('assurance.download');
            Route::delete('/assurance', [\App\Http\Controllers\Disclosure\UaeEsgReportController::class, 'deleteAssurance'])->name('assurance.delete');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | MENetZero 2.0 — six-tab IA (Phase 5.3)
    |--------------------------------------------------------------------------
    |
    | Overview / Environmental / Social / Governance / Reports / Settings.
    |
    | These are ADDITIVE entry points into controllers that already exist.
    | Every /disclosures/* route stays registered and working (requirement 2);
    | nothing is moved, redirected, or deleted.
    |
    | Collision-checked against all 371 existing routes — see the matrix in
    | documentation/redesign.md section 4.2. The /environmental, /social and
    | /governance roots are free. /dashboard, /reports and /settings/reporting
    | already exist and are REUSED rather than re-registered, so they are
    | absent here by design.
    |
    | Routes whose controller extends DisclosureBaseController carry
    | `disclosureAccess`: resolveContext() calls requirePermission('disclosures')
    | and would 403 without the same gate the /disclosures/* group applies.
    |
    | These sit inside the company middleware stack already opened above
    | (auth:web, setActiveCompany, ensureConsultantManagedWorkspace,
    | checkCompanyType:client, restrictManagedClientWorkspace,
    | ensureOnboardingComplete) — requirement 10.
    */

    // --- Environmental -----------------------------------------------------
    Route::prefix('environmental')->name('env.')->group(function () {
        // Emissions dashboard for the pillar. Previously reused
        // EsgDashboardController, which answers a different question (whole-ESG
        // programme health) and so rendered E+S+G content under an
        // Environmental heading. That controller is unchanged and still serves
        // its own pages.
        Route::get('/', [\App\Http\Controllers\Disclosure\EnvironmentalDashboardController::class, 'index'])
            ->middleware('disclosureAccess')
            ->name('overview');

        // Quick Input lives under Environmental > Measure in the new IA.
        Route::get('/measure', [\App\Http\Controllers\QuickInputController::class, 'index'])->name('measure');
        Route::get('/measure/entries', [\App\Http\Controllers\QuickInputController::class, 'index'])->name('measure.entries');
        Route::get('/measure/bulk-import', [\App\Http\Controllers\QuickInputController::class, 'bulkImport'])->name('measure.bulk-import');

        Route::get('/locations', [LocationController::class, 'index'])->name('locations');

        // D2: EmissionBoundaryController@index requires a bound Location, so
        // this lists locations and links each to the existing nested URL.
        Route::get('/boundaries', [LocationController::class, 'index'])->name('boundaries');

        Route::middleware('disclosureAccess')->group(function () {
            Route::get('/climate-risks', [\App\Http\Controllers\Disclosure\ClimateRiskController::class, 'index'])->name('climate-risks');
            Route::get('/opportunities', [\App\Http\Controllers\Disclosure\ClimateOpportunityController::class, 'index'])->name('opportunities');
            // D1: the reduction/climate targets surface, not esg-targets.
            Route::get('/targets', [\App\Http\Controllers\Disclosure\ReductionTargetController::class, 'index'])->name('targets');
        });
    });

    // --- Social ------------------------------------------------------------
    Route::prefix('social')->name('social.')->middleware('disclosureAccess')->group(function () {
        // Workforce dashboard for the pillar. Previously reused
        // EsgDashboardController, which answers a different question.
        Route::get('/', [\App\Http\Controllers\Disclosure\SocialDashboardController::class, 'index'])->name('overview');
        Route::get('/stakeholders', [\App\Http\Controllers\Disclosure\StakeholderEngagementController::class, 'index'])->name('stakeholders');
        Route::get('/supply-chain', [\App\Http\Controllers\Disclosure\SupplyChainSupplierController::class, 'index'])->name('supply-chain');
        Route::get('/scorecard', [\App\Http\Controllers\Disclosure\EsgScorecardController::class, 'index'])->name('scorecard');
    });

    // --- Governance --------------------------------------------------------
    Route::prefix('governance')->name('gov.')->middleware('disclosureAccess')->group(function () {
        // Oversight dashboard for the pillar. Previously reused
        // EsgDashboardController, which answers a different question.
        Route::get('/', [\App\Http\Controllers\Disclosure\GovernanceDashboardController::class, 'index'])->name('overview');
        Route::get('/materiality', [\App\Http\Controllers\Disclosure\MaterialityMatrixController::class, 'index'])->name('materiality');
        // D4: the two risk registers keep their own schemas. Their columns are
        // in fact identical apart from the discriminator (risk_type vs topic),
        // so no migration is needed — see redesign.md section 18.
        Route::get('/risks', [\App\Http\Controllers\Disclosure\SustainabilityRiskController::class, 'index'])->name('risks');
        Route::get('/sasb', [\App\Http\Controllers\Disclosure\SasbIndexController::class, 'index'])->name('sasb');
        // D3: defaults to the S1 'governance' section ("Sustainability Governance").
        Route::get('/policies', [\App\Http\Controllers\Disclosure\SectionController::class, 'editS1'])
            ->defaults('section', 'governance')
            ->name('policies');
    });

    // --- Settings ----------------------------------------------------------
    // /settings/reporting already exists and is left untouched; this adds the
    // parent landing page plus aliases into existing screens.
    Route::prefix('settings')->name('settings.v2.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CompanyReportingSettingsController::class, 'edit'])->name('index');
        Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
        Route::get('/team', [\App\Http\Controllers\RoleManagementController::class, 'index'])->name('team');
        Route::get('/billing', [\App\Http\Controllers\Client\SubscriptionController::class, 'billing'])
            ->middleware('restrictManagedClientBilling')
            ->name('billing');
    });

    // Reports routes
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/show', [ReportController::class, 'show'])->name('show');
        Route::get('/export/excel', [ReportController::class, 'exportExcel'])->name('export.excel');
        Route::get('/export/pdf', [ReportController::class, 'exportPDF'])->name('export.pdf');
        Route::get('/export/ieqt', [\App\Http\Controllers\IeqtExportController::class, 'export'])->name('export.ieqt');
        Route::get('/iso-14064', [\App\Http\Controllers\Iso14064ReportController::class, 'preview'])->name('iso14064');
        Route::get('/iso-14064/pdf', [\App\Http\Controllers\Iso14064ReportController::class, 'exportPdf'])->name('iso14064.pdf');

        // Abu Dhabi EAD Facility-Level MRV: one workbook per site per calendar year.
        Route::get('/ead-mrv', [\App\Http\Controllers\EadMrvController::class, 'index'])->name('ead');
        Route::post('/ead-mrv/template', [\App\Http\Controllers\EadMrvController::class, 'uploadTemplate'])->name('ead.template');
        Route::get('/ead-mrv/{location}', [\App\Http\Controllers\EadMrvController::class, 'edit'])->whereNumber('location')->name('ead.facility');
        Route::put('/ead-mrv/{location}', [\App\Http\Controllers\EadMrvController::class, 'update'])->whereNumber('location')->name('ead.facility.update');
        Route::get('/ead-mrv/{location}/workbook', [\App\Http\Controllers\EadMrvController::class, 'download'])->whereNumber('location')->name('ead.download');
        Route::get('/ead-mrv/{location}/full', [\App\Http\Controllers\EadMrvController::class, 'mrv'])->whereNumber('location')->name('ead.mrv');
        Route::put('/ead-mrv/{location}/full', [\App\Http\Controllers\EadMrvController::class, 'updateMrv'])->whereNumber('location')->name('ead.mrv.update');
        Route::get('/ead-mrv/{location}/evidence', [\App\Http\Controllers\EadMrvController::class, 'evidencePack'])->whereNumber('location')->middleware('throttle:10,1')->name('ead.evidence');
        Route::post('/ead-mrv/{location}/approval', [\App\Http\Controllers\EadMrvController::class, 'requestApproval'])->whereNumber('location')->middleware('throttle:10,1')->name('ead.approval.request');
        Route::delete('/ead-mrv/{location}/approval/{approval}', [\App\Http\Controllers\EadMrvController::class, 'cancelApproval'])->whereNumber(['location', 'approval'])->name('ead.approval.cancel');
        Route::get('/ead-mrv/{location}/approval/{approval}/workbook', [\App\Http\Controllers\EadMrvController::class, 'approvalWorkbook'])->whereNumber(['location', 'approval'])->name('ead.approval.workbook');
        Route::post('/ead-mrv/{location}/full-mrv/buy', [\App\Http\Controllers\EadMrvController::class, 'buyFullMrv'])->whereNumber('location')->middleware('throttle:10,1')->name('ead.full-mrv.buy');
        Route::post('/ead-mrv/{location}/verifiers', [\App\Http\Controllers\EadMrvController::class, 'createVerifierLink'])->whereNumber('location')->middleware('throttle:10,1')->name('ead.verifier.create');
        Route::delete('/ead-mrv/{location}/verifiers/{link}', [\App\Http\Controllers\EadMrvController::class, 'revokeVerifierLink'])->whereNumber(['location', 'link'])->name('ead.verifier.revoke');

        // MENetZero 2.0 (Phase 5.3): Reports tab aliases. The existing
        // /disclosures/*/report URLs keep working unchanged (requirement 2);
        // these are additional entry points to the same previews.
        Route::middleware('disclosureAccess')->group(function () {
            Route::get('/hub', [\App\Http\Controllers\Disclosure\OverviewController::class, 'hub'])->name('hub');
            Route::get('/ifrs-s1', [\App\Http\Controllers\Disclosure\IfrsS1ReportController::class, 'preview'])->name('s1');
            Route::get('/ifrs-s2', [\App\Http\Controllers\Disclosure\IfrsS2ReportController::class, 'preview'])->name('s2');
            Route::get('/gri', [\App\Http\Controllers\Disclosure\GriReportController::class, 'preview'])->name('gri');
            Route::get('/uae-esg', [\App\Http\Controllers\Disclosure\UaeEsgReportController::class, 'preview'])->name('uae-esg');
        });
    });
    
    // Role Management routes - EXPLICIT NAMES for client
    Route::resource('roles', \App\Http\Controllers\RoleManagementController::class)->except(['show'])->names([
        'index' => 'roles.index',
        'create' => 'roles.create',
        'store' => 'roles.store',
        'edit' => 'roles.edit',
        'update' => 'roles.update',
        'destroy' => 'roles.destroy',
    ]);
    
    // Staff Management routes - Redirect to roles page (combined view)
    Route::prefix('staff')->name('staff.')->group(function () {
        Route::get('/', function() { return redirect()->route('roles.index'); })->name('index');
        Route::get('/create', function() { return redirect()->route('roles.index'); })->name('create');
        Route::post('/', [\App\Http\Controllers\StaffManagementController::class, 'store'])->name('store');
        Route::get('/invitations/{invitation}/success', [\App\Http\Controllers\StaffManagementController::class, 'invitationSuccess'])->name('invitation-success');
        Route::post('/invitations/{invitation}/resend', [\App\Http\Controllers\StaffManagementController::class, 'resendInvitation'])->name('resend-invitation');
        Route::put('/{access}/role', [\App\Http\Controllers\StaffManagementController::class, 'updateRole'])->name('update-role');
        Route::delete('/{access}', [\App\Http\Controllers\StaffManagementController::class, 'destroy'])->name('destroy');
        Route::delete('/invitations/{invitation}', [\App\Http\Controllers\StaffManagementController::class, 'cancelInvitation'])->name('cancel-invitation');
    });
    
    // Invoices. Deliberately OUTSIDE the subscriptions group: that group carries
    // restrictManagedClientBilling, and a consultant-managed workspace still needs
    // to reach an invoice that was issued to it. Access is authorised per invoice
    // against its company_id in InvoiceController::canView().
    Route::get('/invoices/{invoice}/download', [\App\Http\Controllers\InvoiceController::class, 'download'])->name('invoices.download');
    Route::get('/invoices/{invoice}', [\App\Http\Controllers\InvoiceController::class, 'view'])->name('invoices.view');

    // Subscription & Billing routes (not for consultant-managed client workspaces)
    Route::prefix('subscriptions')->name('subscriptions.')->middleware('restrictManagedClientBilling')->group(function () {
        Route::get('/', [\App\Http\Controllers\Client\SubscriptionController::class, 'index'])->name('index');
        Route::get('/current-plan', [\App\Http\Controllers\Client\SubscriptionController::class, 'currentPlan'])->name('current-plan');
        Route::get('/upgrade', [\App\Http\Controllers\Client\SubscriptionController::class, 'upgrade'])->name('upgrade');
        Route::post('/upgrade', [\App\Http\Controllers\Client\SubscriptionController::class, 'processUpgrade'])->name('process-upgrade');

        // Coupon preview for the upgrade screen. Read-only: it prices the code
        // against the selected plan so the order summary can show the discount
        // before anyone commits, and redeems nothing.
        Route::post('/coupon/preview', [\App\Http\Controllers\Client\SubscriptionController::class, 'previewCoupon'])->name('coupon.preview');

        // Payment checkout + gateway callbacks
        Route::get('/checkout/{id}', [\App\Http\Controllers\Client\SubscriptionController::class, 'checkout'])->name('checkout');
        Route::post('/payment/razorpay/callback', [\App\Http\Controllers\Client\SubscriptionController::class, 'razorpayCallback'])->name('payment.razorpay');
        Route::get('/billing', [\App\Http\Controllers\Client\SubscriptionController::class, 'billing'])->name('billing');
        Route::get('/payment-history', [\App\Http\Controllers\Client\SubscriptionController::class, 'paymentHistory'])->name('payment-history');
        Route::post('/cancel', [\App\Http\Controllers\Client\SubscriptionController::class, 'cancel'])->name('cancel');
        Route::post('/resume', [\App\Http\Controllers\Client\SubscriptionController::class, 'resume'])->name('resume');
    });

    // Consultant directory (plan-gated visibility) + marketplace checkout (C10)
    Route::prefix('consultants')->name('client.consultants.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Client\ConsultantDirectoryController::class, 'index'])->name('index');
        Route::get('/orders', [\App\Http\Controllers\Client\ConsultantMarketplaceController::class, 'orders'])->name('orders');
        Route::get('/payment/checkout/{id}', [\App\Http\Controllers\Client\ConsultantMarketplaceController::class, 'paymentCheckout'])->name('payment.checkout');
        Route::post('/payment/razorpay', [\App\Http\Controllers\Client\ConsultantMarketplaceController::class, 'razorpayCallback'])->name('payment.razorpay');
        Route::get('/{consultant}/checkout', [\App\Http\Controllers\Client\ConsultantMarketplaceController::class, 'checkout'])->name('checkout');
        Route::post('/{consultant}/checkout', [\App\Http\Controllers\Client\ConsultantMarketplaceController::class, 'processCheckout'])->name('checkout.process');
        Route::get('/{consultant}', [\App\Http\Controllers\Client\ConsultantDirectoryController::class, 'show'])->name('show');
        Route::post('/{consultant}/intro', [\App\Http\Controllers\Client\ConsultantDirectoryController::class, 'requestIntro'])->name('intro');
    });
    
});

// Payment gateway webhooks (public, signature-verified, CSRF-exempt)
Route::prefix('webhooks/payments')->name('webhooks.payments.')->group(function () {
    Route::post('/razorpay', [\App\Http\Controllers\PaymentWebhookController::class, 'razorpay'])->name('razorpay');
});

// API routes for dynamic industry category dropdowns
Route::get('/api/industries', function(Request $request) {
    try {
        $sectorId = $request->get('sector_id');
        if (!$sectorId) {
            return response()->json([]);
        }
        $industries = \App\Models\MasterIndustryCategory::getIndustriesBySector($sectorId);
        return response()->json($industries->map(function($item) {
            return ['id' => $item->id, 'name' => $item->name];
        }));
    } catch (\Exception $e) {
        return response()->json(['error' => 'Failed to fetch industries'], 500);
    }
});

Route::get('/api/subcategories', function(Request $request) {
    try {
        $industryId = $request->get('industry_id');
        if (!$industryId) {
            return response()->json([]);
        }
        $subcategories = \App\Models\MasterIndustryCategory::getSubcategoriesByIndustry($industryId);
        return response()->json($subcategories->map(function($item) {
            return ['id' => $item->id, 'name' => $item->name];
        }));
    } catch (\Exception $e) {
        return response()->json(['error' => 'Failed to fetch subcategories'], 500);
    }
});

// Admin Authentication Routes (Public - outside middleware)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [\App\Http\Controllers\Admin\AdminLoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [\App\Http\Controllers\Admin\AdminLoginController::class, 'login'])->name('login.post');
    Route::post('/logout', [\App\Http\Controllers\Admin\AdminLoginController::class, 'logout'])->name('logout');
});

// Super Admin routes (Protected)
Route::prefix('admin')->name('admin.')->middleware(['ensureSuperAdmin'])->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Admin\SuperAdminController::class, 'dashboard'])->name('dashboard');
        
        // Companies Management
        Route::get('/companies', [\App\Http\Controllers\Admin\SuperAdminController::class, 'companies'])->name('companies.index');
        Route::get('/companies/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'showCompany'])->name('companies.show');
        Route::post('/companies/{company}/grant-subscription', [\App\Http\Controllers\Admin\CompanySubscriptionController::class, 'grant'])->name('companies.grant-subscription');

        // Unified admin package assignment (client plans + consultant agency packs) with DB audit
        Route::get('/package-assignments', [\App\Http\Controllers\Admin\AdminPackageAssignmentController::class, 'index'])->name('package-assignments.index');
        Route::post('/companies/{company}/assign-package', [\App\Http\Controllers\Admin\AdminPackageAssignmentController::class, 'assignToCompany'])->name('companies.assign-package');

        // MENetZero 2.0 (Phase 6) — per-company theme opt-in. Super-admin only.
        // Lets a company be moved to the new theme one at a time, ahead of any
        // change to THEME_DEFAULT. Removable in one step once migration ends.
        Route::post('/companies/{company}/theme', [\App\Http\Controllers\Admin\CompanyThemeController::class, 'update'])->name('companies.theme');

        // EAD Full MRV add-on (sheets 3d1-4J) per site and year: grant without payment, or withdraw a grant.
        Route::post('/companies/{company}/ead-full-mrv', [\App\Http\Controllers\Admin\EadFullMrvGrantController::class, 'store'])->name('companies.ead-full-mrv.store');
        Route::delete('/companies/{company}/ead-full-mrv/{addOn}', [\App\Http\Controllers\Admin\EadFullMrvGrantController::class, 'destroy'])->name('companies.ead-full-mrv.destroy');

        // Permanent deletion. POST-confirmed with a typed name in the controller.
        Route::delete('/companies/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'destroyCompany'])->name('companies.destroy');

        // Smart inputs demo: leads and the bills they uploaded (read-only).
        Route::get('/smart-inputs', [\App\Http\Controllers\Admin\SmartInputLeadController::class, 'index'])->name('smart-inputs.index');
        Route::get('/smart-inputs/export', [\App\Http\Controllers\Admin\SmartInputLeadController::class, 'export'])->name('smart-inputs.export');
        Route::get('/smart-inputs/leads/{lead}', [\App\Http\Controllers\Admin\SmartInputLeadController::class, 'show'])->name('smart-inputs.show');
        Route::get('/smart-inputs/bills/{upload}', [\App\Http\Controllers\Admin\SmartInputLeadController::class, 'bill'])->name('smart-inputs.bill');
        Route::get('/smart-inputs/bills/{upload}/file', [\App\Http\Controllers\Admin\SmartInputLeadController::class, 'file'])->name('smart-inputs.file');

        // Campaign coupons
        Route::get('/coupons', [\App\Http\Controllers\Admin\CouponController::class, 'index'])->name('coupons.index');
        Route::get('/coupons/create', [\App\Http\Controllers\Admin\CouponController::class, 'create'])->name('coupons.create');
        Route::post('/coupons', [\App\Http\Controllers\Admin\CouponController::class, 'store'])->name('coupons.store');
        Route::get('/coupons/{coupon}/edit', [\App\Http\Controllers\Admin\CouponController::class, 'edit'])->name('coupons.edit');
        Route::put('/coupons/{coupon}', [\App\Http\Controllers\Admin\CouponController::class, 'update'])->name('coupons.update');
        Route::delete('/coupons/{coupon}', [\App\Http\Controllers\Admin\CouponController::class, 'destroy'])->name('coupons.destroy');
        
        // Subscription Plans Management
        Route::get('/subscription-plans', [\App\Http\Controllers\Admin\SuperAdminController::class, 'subscriptionPlans'])->name('subscription-plans');
        Route::get('/subscription-plans/create', [\App\Http\Controllers\Admin\SuperAdminController::class, 'createSubscriptionPlan'])->name('subscription-plans.create');
        Route::post('/subscription-plans', [\App\Http\Controllers\Admin\SuperAdminController::class, 'storeSubscriptionPlan'])->name('subscription-plans.store');
        Route::get('/subscription-plans/{id}/edit', [\App\Http\Controllers\Admin\SuperAdminController::class, 'editSubscriptionPlan'])->name('subscription-plans.edit');
        Route::put('/subscription-plans/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'updateSubscriptionPlan'])->name('subscription-plans.update');
        Route::delete('/subscription-plans/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'destroySubscriptionPlan'])->name('subscription-plans.destroy');
        Route::get('/subscription-plans/{id}/entitlements', [\App\Http\Controllers\Admin\PlanEntitlementController::class, 'edit'])->name('subscription-plans.entitlements');
        Route::put('/subscription-plans/{id}/entitlements', [\App\Http\Controllers\Admin\PlanEntitlementController::class, 'update'])->name('subscription-plans.entitlements.update');
        Route::post('/subscription-plans/{id}/entitlements/reset', [\App\Http\Controllers\Admin\PlanEntitlementController::class, 'resetDefaults'])->name('subscription-plans.entitlements.reset');

        // Consultant directory (Phase A) + marketplace orders stub (C10)
        Route::prefix('consultants')->name('consultants.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\ConsultantController::class, 'index'])->name('index');
            Route::get('/intro-requests', [\App\Http\Controllers\Admin\ConsultantIntroRequestController::class, 'index'])->name('intro-requests');
            Route::put('/intro-requests/{introRequest}', [\App\Http\Controllers\Admin\ConsultantIntroRequestController::class, 'update'])->name('intro-requests.update');
            Route::get('/orders', [\App\Http\Controllers\Admin\ConsultantOrderController::class, 'index'])->name('orders');
            Route::post('/orders/{order}/deliver', [\App\Http\Controllers\Admin\ConsultantOrderController::class, 'markDelivered'])->name('orders.deliver');
            Route::post('/orders/{order}/release', [\App\Http\Controllers\Admin\ConsultantOrderController::class, 'releaseEscrow'])->name('orders.release');
            Route::post('/orders/{order}/refund', [\App\Http\Controllers\Admin\ConsultantOrderController::class, 'refundEscrow'])->name('orders.refund');
            Route::get('/{consultant}', [\App\Http\Controllers\Admin\ConsultantController::class, 'show'])->name('show');
            Route::post('/{consultant}/assign-package', [\App\Http\Controllers\Admin\AdminPackageAssignmentController::class, 'assignToConsultant'])->name('assign-package');
            Route::post('/{consultant}/approve', [\App\Http\Controllers\Admin\ConsultantController::class, 'approve'])->name('approve');
            Route::post('/{consultant}/reject', [\App\Http\Controllers\Admin\ConsultantController::class, 'reject'])->name('reject');
            Route::post('/{consultant}/suspend', [\App\Http\Controllers\Admin\ConsultantController::class, 'suspend'])->name('suspend');
            Route::post('/{consultant}/featured', [\App\Http\Controllers\Admin\ConsultantController::class, 'toggleFeatured'])->name('featured');
            Route::put('/{consultant}/notes', [\App\Http\Controllers\Admin\ConsultantController::class, 'updateNotes'])->name('notes');
            Route::delete('/{consultant}', [\App\Http\Controllers\Admin\ConsultantController::class, 'destroy'])->name('destroy');
            Route::get('/{consultant}/documents/{documentId}/download', [\App\Http\Controllers\Admin\ConsultantController::class, 'downloadDocument'])->name('documents.download');
        });
        
        // Pricing Page Content Management (comparison table + Scope 3 add-ons)
        Route::prefix('pricing')->name('pricing.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\PricingContentController::class, 'index'])->name('index');

            Route::get('/feature-rows/create', [\App\Http\Controllers\Admin\PricingContentController::class, 'createFeatureRow'])->name('feature-rows.create');
            Route::post('/feature-rows', [\App\Http\Controllers\Admin\PricingContentController::class, 'storeFeatureRow'])->name('feature-rows.store');
            Route::get('/feature-rows/{id}/edit', [\App\Http\Controllers\Admin\PricingContentController::class, 'editFeatureRow'])->name('feature-rows.edit');
            Route::put('/feature-rows/{id}', [\App\Http\Controllers\Admin\PricingContentController::class, 'updateFeatureRow'])->name('feature-rows.update');
            Route::delete('/feature-rows/{id}', [\App\Http\Controllers\Admin\PricingContentController::class, 'destroyFeatureRow'])->name('feature-rows.destroy');

            Route::get('/addons/create', [\App\Http\Controllers\Admin\PricingContentController::class, 'createAddon'])->name('addons.create');
            Route::post('/addons', [\App\Http\Controllers\Admin\PricingContentController::class, 'storeAddon'])->name('addons.store');
            Route::get('/addons/{id}/edit', [\App\Http\Controllers\Admin\PricingContentController::class, 'editAddon'])->name('addons.edit');
            Route::put('/addons/{id}', [\App\Http\Controllers\Admin\PricingContentController::class, 'updateAddon'])->name('addons.update');
            Route::delete('/addons/{id}', [\App\Http\Controllers\Admin\PricingContentController::class, 'destroyAddon'])->name('addons.destroy');
        });

        // Payment Gateway Settings (Razorpay credentials)
        Route::get('/payment-gateways', [\App\Http\Controllers\Admin\PaymentGatewayController::class, 'index'])->name('payment-gateways.index');
        Route::put('/payment-gateways/{id}', [\App\Http\Controllers\Admin\PaymentGatewayController::class, 'update'])->name('payment-gateways.update');

        // Repair captured-but-unactivated payments. verify() only reads from
        // Razorpay; activate() re-verifies before granting anything.
        Route::get('/payment-recovery', [\App\Http\Controllers\Admin\PaymentRecoveryController::class, 'index'])->name('payment-recovery.index');
        Route::post('/payment-recovery/{transaction}/verify', [\App\Http\Controllers\Admin\PaymentRecoveryController::class, 'verify'])->name('payment-recovery.verify');
        Route::post('/payment-recovery/{transaction}/activate', [\App\Http\Controllers\Admin\PaymentRecoveryController::class, 'activate'])->name('payment-recovery.activate');

        // Site Content (company/contact details, currency, policy pages)
        Route::get('/site-content', [\App\Http\Controllers\Admin\SiteContentController::class, 'index'])->name('site-content.index');
        Route::put('/site-content/settings', [\App\Http\Controllers\Admin\SiteContentController::class, 'updateSettings'])->name('site-content.settings');
        Route::get('/site-content/pages/{id}/edit', [\App\Http\Controllers\Admin\SiteContentController::class, 'editPage'])->name('site-content.pages.edit');
        Route::put('/site-content/pages/{id}', [\App\Http\Controllers\Admin\SiteContentController::class, 'updatePage'])->name('site-content.pages.update');

        Route::get('/email-templates', [\App\Http\Controllers\Admin\EmailTemplateController::class, 'index'])->name('email-templates.index');
        Route::get('/email-templates/{email_template}/edit', [\App\Http\Controllers\Admin\EmailTemplateController::class, 'edit'])->name('email-templates.edit');
        Route::put('/email-templates/{email_template}', [\App\Http\Controllers\Admin\EmailTemplateController::class, 'update'])->name('email-templates.update');
        Route::get('/email-templates/{email_template}/preview', [\App\Http\Controllers\Admin\EmailTemplateController::class, 'preview'])->name('email-templates.preview');

        Route::get('/email-test', [\App\Http\Controllers\Admin\EmailTestController::class, 'index'])->name('email-test.index');
        Route::put('/email-test/global-bcc', [\App\Http\Controllers\Admin\EmailTestController::class, 'updateGlobalBcc'])->name('email-test.global-bcc');
        Route::post('/email-test', [\App\Http\Controllers\Admin\EmailTestController::class, 'send'])->name('email-test.send');

        // Role Templates Management
        Route::get('/role-templates', [\App\Http\Controllers\Admin\SuperAdminController::class, 'roleTemplates'])->name('role-templates');
        Route::get('/role-templates/create', [\App\Http\Controllers\Admin\SuperAdminController::class, 'createRoleTemplate'])->name('role-templates.create');
        Route::post('/role-templates', [\App\Http\Controllers\Admin\SuperAdminController::class, 'storeRoleTemplate'])->name('role-templates.store');
        Route::get('/role-templates/{id}/edit', [\App\Http\Controllers\Admin\SuperAdminController::class, 'editRoleTemplate'])->name('role-templates.edit');
        Route::put('/role-templates/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'updateRoleTemplate'])->name('role-templates.update');
        Route::delete('/role-templates/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'destroyRoleTemplate'])->name('role-templates.destroy');
        
        // Users Management
        Route::get('/users', [\App\Http\Controllers\Admin\SuperAdminController::class, 'users'])->name('users.index');
        Route::get('/users/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'showUser'])->name('users.show');
        
        // Statistics
        Route::get('/statistics', [\App\Http\Controllers\Admin\SuperAdminController::class, 'statistics'])->name('statistics');
        
        // Emission Management
        Route::prefix('emissions')->name('emissions.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'index'])->name('index');
            
            // Emission Sources
            Route::get('/sources', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'sources'])->name('sources');
            Route::get('/sources/create', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'createSource'])->name('sources.create');
            Route::post('/sources', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'storeSource'])->name('sources.store');
            Route::get('/sources/{id}/edit', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'editSource'])->name('sources.edit');
            Route::put('/sources/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'updateSource'])->name('sources.update');
            Route::delete('/sources/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'destroySource'])->name('sources.destroy');
            
            // Emission Factors
            Route::get('/factors', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'factors'])->name('factors');
            Route::get('/factors/create', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'createFactor'])->name('factors.create');
            Route::post('/factors', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'storeFactor'])->name('factors.store');
            Route::get('/factors/{id}/edit', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'editFactor'])->name('factors.edit');
            Route::put('/factors/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'updateFactor'])->name('factors.update');
            Route::delete('/factors/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'destroyFactor'])->name('factors.destroy');
            
            // GWP Values
            Route::get('/gwp-values', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'gwpValues'])->name('gwp-values');
            Route::get('/gwp-values/create', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'createGwpValue'])->name('gwp-values.create');
            Route::post('/gwp-values', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'storeGwpValue'])->name('gwp-values.store');
            Route::get('/gwp-values/{id}/edit', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'editGwpValue'])->name('gwp-values.edit');
            Route::put('/gwp-values/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'updateGwpValue'])->name('gwp-values.update');
            Route::delete('/gwp-values/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'destroyGwpValue'])->name('gwp-values.destroy');
            
            // Unit Conversions
            Route::get('/unit-conversions', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'unitConversions'])->name('unit-conversions');
            Route::get('/unit-conversions/create', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'createUnitConversion'])->name('unit-conversions.create');
            Route::post('/unit-conversions', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'storeUnitConversion'])->name('unit-conversions.store');
            Route::get('/unit-conversions/{id}/edit', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'editUnitConversion'])->name('unit-conversions.edit');
            Route::put('/unit-conversions/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'updateUnitConversion'])->name('unit-conversions.update');
            Route::delete('/unit-conversions/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'destroyUnitConversion'])->name('unit-conversions.destroy');
            
            // Industry Labels
            Route::get('/industry-labels', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'industryLabels'])->name('industry-labels');
            Route::get('/industry-labels/create', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'createIndustryLabel'])->name('industry-labels.create');
            Route::post('/industry-labels', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'storeIndustryLabel'])->name('industry-labels.store');
            Route::get('/industry-labels/{id}/edit', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'editIndustryLabel'])->name('industry-labels.edit');
            Route::put('/industry-labels/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'updateIndustryLabel'])->name('industry-labels.update');
            Route::delete('/industry-labels/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'destroyIndustryLabel'])->name('industry-labels.destroy');
            
            // Selection Rules
            Route::get('/selection-rules', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'selectionRules'])->name('selection-rules');
            Route::get('/selection-rules/create', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'createSelectionRule'])->name('selection-rules.create');
            Route::post('/selection-rules', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'storeSelectionRule'])->name('selection-rules.store');
            Route::get('/selection-rules/{id}/edit', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'editSelectionRule'])->name('selection-rules.edit');
            Route::put('/selection-rules/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'updateSelectionRule'])->name('selection-rules.update');
            Route::delete('/selection-rules/{id}', [\App\Http\Controllers\Admin\EmissionManagementController::class, 'destroySelectionRule'])->name('selection-rules.destroy');
        });
    });
