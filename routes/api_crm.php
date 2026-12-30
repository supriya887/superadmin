<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\SuperAdmin\Crm\Api\AuthController;
use App\Http\Controllers\Crm\JustDialLeadController;
use App\Http\Controllers\SuperAdmin\Crm\Api\DashboardController;
use App\Http\Controllers\SuperAdmin\Crm\Api\LeadsController;
use App\Http\Controllers\SuperAdmin\Crm\Api\LocationController;
use App\Http\Controllers\SuperAdmin\Crm\Api\QuotationController;
use App\Http\Controllers\SuperAdmin\Crm\Api\FollowUpController;
use App\Http\Controllers\SuperAdmin\Crm\Api\RenewalController;
use App\Http\Controllers\SuperAdmin\Crm\Api\EmployeeController;
use App\Http\Controllers\SuperAdmin\Crm\Api\SettingController;
use App\Http\Controllers\SuperAdmin\Crm\Api\ReportController;
use App\Http\Controllers\SuperAdmin\Crm\Api\ChatController;
use App\Http\Controllers\SuperAdmin\Crm\Api\NotificationController;
use App\Http\Controllers\SuperAdmin\Crm\Api\PushTokenController;
use App\Http\Controllers\SuperAdmin\Crm\Api\AttendanceController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController;
use App\Http\Controllers\SuperAdmin\Crm\GlobalSearchController;

Route::prefix('crm')->name('crm.')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | JustDial
    |--------------------------------------------------------------------------
    */

    Route::match(
        ['get', 'post'],
        '/leads/justdial',
        [JustDialLeadController::class, 'store']
    )->name('leads.justdial');


    /*
    |--------------------------------------------------------------------------
    | Public Auth
    |--------------------------------------------------------------------------
    */

    Route::prefix('auth')->name('auth.')->group(function () {

        Route::post('/login', [AuthController::class, 'login'])
            ->name('login');

        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
            ->name('forgot-password');

        Route::post('/reset-password', [AuthController::class, 'resetPassword'])
            ->name('reset-password');
    });

    // Public: view deal PO PDF (no CRM token)
    Route::get('/deals/{quotation}/po', [QuotationController::class, 'dealsPo'])
        ->whereNumber('quotation')
        ->name('api.deals.po.public');

    // Public company profile PDF — path ends with .pdf (mobile openers check extension)
    Route::get('/company-profile/{v}.pdf', [CompanyProfileController::class, 'file'])
        ->where('v', '[0-9]+(?:-[0-9]+)?')
        ->name('api.company-profile.file.public');
    Route::get('/company-profile.pdf', [CompanyProfileController::class, 'file'])
        ->name('api.company-profile.file.public.plain');

    /*
    |--------------------------------------------------------------------------
    | Protected Routes
    |--------------------------------------------------------------------------
    */

    Route::middleware('auth:crm')->group(function () {

        Route::get('/search', GlobalSearchController::class)->name('search.global');

        // FCM push — register / remove this phone, test send
        Route::post('/device-token', [PushTokenController::class, 'store'])->name('device-token.store');
        Route::post('/device-token/remove', [PushTokenController::class, 'destroy'])->name('device-token.remove');
        Route::post('/device-token/test-push', [PushTokenController::class, 'test'])->name('device-token.test');

        Route::prefix('attendance')->name('attendance.')->group(function () {
            Route::get('/status', [AttendanceController::class, 'status'])->name('status');
            Route::post('/', [AttendanceController::class, 'action'])->name('action');
        });

        /*
        |--------------------------------------------------------------------------
        | Auth
        |--------------------------------------------------------------------------
        */

        Route::prefix('auth')->name('auth.')->group(function () {

            Route::post('/logout', [AuthController::class, 'logout'])
                ->name('logout');

            Route::get('/profile', [AuthController::class, 'profile'])
                ->name('profile');

            Route::match(['post', 'put', 'patch'], '/profile/update', [AuthController::class, 'updateProfile'])
                ->name('profile.update');

            Route::get('/account', [AuthController::class, 'account'])
                ->name('account');

            Route::match(['post', 'put', 'patch'], '/account/update', [AuthController::class, 'updateAccount'])
                ->name('account.update');

            Route::post('/change-password', [AuthController::class, 'changePassword'])
                ->name('change-password');

            Route::post('/profile/change-password', [AuthController::class, 'changePassword'])
                ->name('profile.change-password');
        });

        // Aliases without /auth prefix (mobile / Postman often call these)
        Route::get('/profile', [AuthController::class, 'profile'])
            ->name('profile.show');
        Route::match(['post', 'put', 'patch'], '/profile/update', [AuthController::class, 'updateProfile'])
            ->name('profile.update.alias');
        Route::post('/profile/change-password', [AuthController::class, 'changePassword'])
            ->name('profile.change-password.alias');
        Route::get('/account', [AuthController::class, 'account'])
            ->name('account.show');
        Route::match(['post', 'put', 'patch'], '/account/update', [AuthController::class, 'updateAccount'])
            ->name('account.update.alias');
        Route::post('/change-password', [AuthController::class, 'changePassword'])
            ->name('change-password.alias');


        /*
        |--------------------------------------------------------------------------
        | Sidebar / common (call from any page)
        |--------------------------------------------------------------------------
        */
        Route::get('/monthly-target', [DashboardController::class, 'monthlyTarget'])
            ->name('monthly-target');
        Route::get('/sidebar/monthly-target', [DashboardController::class, 'monthlyTarget'])
            ->name('sidebar.monthly-target');

        /*
        |--------------------------------------------------------------------------
        | Dashboard
        |--------------------------------------------------------------------------
        */

        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');
        Route::get('/account-team/orders/dashboard', [DashboardController::class, 'accountTeamOrders'])
            ->name('account-team.orders.dashboard');
        Route::get('/account-team/orders/{order}', [DashboardController::class, 'accountTeamOrderDetails'])
            ->whereNumber('order')
            ->name('account-team.orders.show');

        // One location API: countries / states / cities / validate via query params
        Route::match(['get', 'post'], '/locations', [LocationController::class, 'index'])->name('locations');


        /*
        |--------------------------------------------------------------------------
        | Leads
        |--------------------------------------------------------------------------
        */

        Route::post('/lead-create', [LeadsController::class, 'store'])->name('lead-create');
        Route::post('/quotation-create', [QuotationController::class, 'store'])->name('quotation-create');
        Route::post('/add-followup/{lead}', [FollowUpController::class, 'store'])->name('add-followup');

        Route::prefix('leads')->name('leads.')->group(function () {
            Route::get('/check-domain', [LeadsController::class, 'checkDomain'])->name('check-domain');
            Route::get('/assign-options', [LeadsController::class, 'assignOptions'])->name('assign.options');
            Route::post('/assign', [LeadsController::class, 'assignEmployees'])->name('assign');
            Route::get('/create', [LeadsController::class, 'create'])->name('create');
            Route::get('/uploads/sample', [LeadsController::class, 'downloadSample'])->name('uploads.sample');
            Route::post('/uploads/preview', [LeadsController::class, 'uploadPreview'])->name('uploads.preview');
            Route::post('/uploads/confirm', [LeadsController::class, 'uploadConfirm'])->name('uploads.confirm');
            Route::post('/upload', [LeadsController::class, 'upload'])->name('upload.file');
            Route::post('/uploads', [LeadsController::class, 'upload'])->name('upload');
            Route::match(['get', 'post'], '/download', [LeadsController::class, 'download'])->name('download');
            Route::post('/delete', [LeadsController::class, 'bulkDelete'])->name('delete');
            Route::get('/', [LeadsController::class, 'index'])->name('index');
            Route::post('/', [LeadsController::class, 'store'])->name('store');

            Route::post('/{lead}/update', [LeadsController::class, 'update'])->name('update');
            Route::get('/{lead}/timeline', [LeadsController::class, 'timeline'])->whereNumber('lead')->name('timeline');
            Route::post('/{lead}/followup', [LeadsController::class, 'updateFollowUp'])->name('followup');
            Route::post('/{lead}/follow-up', [LeadsController::class, 'updateFollowUp'])->name('follow-up');
            Route::post('/{lead}/contacts', [LeadsController::class, 'storeContact'])->name('contacts.store');
            Route::post('/{lead}/contacts/{contact}/update', [LeadsController::class, 'updateContact'])->name('contacts.update');
            Route::post('/{lead}/contacts/{contact}/delete', [LeadsController::class, 'destroyContact'])->name('contacts.destroy');
            Route::post('/{lead}/services', [LeadsController::class, 'storeService'])->name('services.store');
            Route::post('/{lead}/services/{leadService}/update', [LeadsController::class, 'updateService'])->name('services.update');
            Route::post('/{lead}/services/{leadService}/delete', [LeadsController::class, 'destroyService'])->name('services.destroy');
            Route::post('/{lead}/documents', [LeadsController::class, 'storeDocuments'])->name('documents.store');
            Route::post('/{lead}/documents/delete', [LeadsController::class, 'destroyDocument'])->name('documents.destroy');
            Route::post('/{lead}/delete', [LeadsController::class, 'destroy'])->name('destroy');
            Route::get('/{lead}', [LeadsController::class, 'show'])->name('show');
        });


        /*
        |--------------------------------------------------------------------------
        | Quotations
        |--------------------------------------------------------------------------
        */

        Route::prefix('deals')->name('api.deals.')->group(function () {
            Route::get('/', [QuotationController::class, 'dealsIndex'])->name('index');
            Route::post('/send-invoice', [QuotationController::class, 'dealsSendInvoice'])->name('send-invoice');
            Route::post('/payment-status', [QuotationController::class, 'dealsUpdatePaymentStatus'])->name('payment-status');
            Route::get('/{quotation}', [QuotationController::class, 'dealsShow'])->whereNumber('quotation')->name('show');
            Route::post('/{quotation}/convert', [QuotationController::class, 'dealsConvert'])->whereNumber('quotation')->name('convert');
            Route::post('/{quotation}/activate', [QuotationController::class, 'dealsActivate'])->whereNumber('quotation')->name('activate');
            Route::post('/{quotation}/po', [QuotationController::class, 'dealsSavePo'])->whereNumber('quotation')->name('po.save');
            Route::post('/{quotation}/payment-status', [QuotationController::class, 'dealsUpdatePaymentStatus'])->whereNumber('quotation')->name('payment-status.by-id');
            // File endpoints used by link fields in deals detail / invoice download JSON
            Route::get('/{quotation}/invoice/pdf', [QuotationController::class, 'dealsInvoicePdf'])->whereNumber('quotation')->name('invoice.pdf');
            Route::get('/{quotation}/quotation/pdf', [QuotationController::class, 'dealsQuotationPdf'])->whereNumber('quotation')->name('quotation.pdf');
            // GET PO PDF is also available publicly (see route outside auth group)
        });

        Route::prefix('quotations')->name('api.quotations.')->group(function () {
            Route::get('/', [QuotationController::class, 'index'])->name('index');
            Route::get('/create', [QuotationController::class, 'create'])->name('create');
            Route::post('/create', [QuotationController::class, 'store'])->name('create.store');
            Route::get('/check-domain', [LeadsController::class, 'checkDomain'])->name('check-domain');
            Route::match(['get', 'post'], '/gstin', [QuotationController::class, 'gstin'])->name('gstin');
            Route::post('/', [QuotationController::class, 'store'])->name('store');
            Route::post('/send-mail', [QuotationController::class, 'send'])->name('send');
            Route::post('/send-invoice-mail', [QuotationController::class, 'sendInvoice'])->name('invoice.send');
            // One API: email dropdown (q=) OR lead prefill (email= / lead_id= / mobile=)
            Route::get('/emails', [QuotationController::class, 'emails'])->name('emails');
            // Alias used by React add-quotation
            Route::get('/email-suggestions', [QuotationController::class, 'emailSuggestions'])->name('email-suggestions');
            Route::post('/{quotation}/update', [QuotationController::class, 'update'])->name('update');
            Route::get('/discount-requests', [QuotationController::class, 'discountRequests'])->name('discount.index');
            Route::get('/discount-requests/pending', [QuotationController::class, 'discountPending'])->name('discount.pending');
            Route::get('/{quotation}/discount-request', [QuotationController::class, 'discountRequestShow'])->whereNumber('quotation')->name('discount.show');
            Route::post('/{quotation}/discount-request', [QuotationController::class, 'discountRequest'])->whereNumber('quotation')->name('discount.request');
            Route::post('/{quotation}/discount-request/respond', [QuotationController::class, 'discountRespond'])->whereNumber('quotation')->name('discount.respond');
            Route::post('/{quotation}/status', [QuotationController::class, 'updateStatuses'])->name('status');
            Route::get('/{quotation}/activity', [QuotationController::class, 'activity'])->name('activity');
            Route::get('/{quotation}/download', [QuotationController::class, 'download'])->name('download');
            Route::get('/{quotation}/invoice', [QuotationController::class, 'invoice'])->name('invoice');
            Route::get('/{quotation}/invoice/download', [QuotationController::class, 'downloadInvoice'])->name('invoice.download');
            Route::get('/{quotation}', [QuotationController::class, 'show'])->whereNumber('quotation')->name('show');
            Route::get('{quotation}/serve',[QuotationController::class, 'serveQuotation'])->name('quotations.serve');
            Route::get('/{quotation}/invoice/file', [QuotationController::class, 'serveInvoice'])->name('invoice.file');
             });


        /*
        |--------------------------------------------------------------------------
        | Follow-ups
        |--------------------------------------------------------------------------
        */

        Route::prefix('followups')->name('api.followups.')->group(function () {
            Route::get('/', [FollowUpController::class, 'index'])->name('index');
            Route::get('/poll', [FollowUpController::class, 'poll'])->name('poll');
            Route::get('/assign-options', [FollowUpController::class, 'assignOptions'])->name('assign.options');
            Route::post('/assign', [FollowUpController::class, 'bulkAssign'])->name('assign');
            Route::match(['get', 'post'], '/download', [FollowUpController::class, 'bulkDownload'])->name('download');
            Route::post('/delete', [FollowUpController::class, 'bulkDelete'])->name('delete');
            Route::get('/{lead}/share-meeting', [FollowUpController::class, 'shareMeetingOptions'])->name('share-meeting.options');
            Route::post('/{lead}/share-meeting', [FollowUpController::class, 'shareMeeting'])->name('share-meeting');
            Route::get('/{lead}', [FollowUpController::class, 'show'])->name('show');
        });

        /*
        |--------------------------------------------------------------------------
        | Notifications (tab + bell popup)
        |--------------------------------------------------------------------------
        */
        Route::prefix('notifications')->name('api.notifications.')->group(function () {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::get('/popup', [NotificationController::class, 'popup'])->name('popup');
            Route::post('/read', [NotificationController::class, 'read'])->name('read');
            Route::match(['post', 'delete'], '/delete', [NotificationController::class, 'destroy'])->name('delete');
        });

        Route::prefix('renewals')->name('api.renewals.')->group(function () {
            Route::get('/', [RenewalController::class, 'index'])->name('index');
            Route::get('/{id}', [RenewalController::class, 'show'])
                ->whereNumber('id')
                ->name('show');
        });

        Route::prefix('chat')->name('api.chat.')->group(function () {
            Route::get('/', [ChatController::class, 'index'])->name('index');
            Route::get('/search', [ChatController::class, 'search'])->name('search');
            // Used only by Pusher/Echo SDK (not called manually by app screens)
            Route::post('/broadcasting/auth', [ChatController::class, 'broadcastAuth'])->name('broadcasting.auth');
            Route::post('/create', [ChatController::class, 'store'])->name('create');
            Route::post('/presence', [ChatController::class, 'presence'])->name('presence');
            Route::post('/pin', [ChatController::class, 'pinBulk'])->name('pin.bulk');
            Route::post('/unpin', [ChatController::class, 'unpinBulk'])->name('unpin.bulk');
            Route::post('/delete', [ChatController::class, 'destroyBulk'])->name('destroy.bulk');
            Route::get('/{id}/updates', [ChatController::class, 'updates'])->whereNumber('id')->name('updates');
            Route::get('/{id}/presence', [ChatController::class, 'presenceShow'])->whereNumber('id')->name('presence.show');
            Route::get('/{id}', [ChatController::class, 'show'])->whereNumber('id')->name('show');
            Route::delete('/{id}', [ChatController::class, 'destroy'])->whereNumber('id')->name('destroy');
            Route::post('/{id}/delete', [ChatController::class, 'destroy'])->whereNumber('id')->name('destroy.post');
            Route::post('/{id}/message', [ChatController::class, 'message'])->whereNumber('id')->name('message');
            Route::post('/{id}/reply', [ChatController::class, 'reply'])->whereNumber('id')->name('reply');
            Route::post('/{id}/read', [ChatController::class, 'read'])->whereNumber('id')->name('read');
            Route::post('/{id}/unread', [ChatController::class, 'unread'])->whereNumber('id')->name('unread');
            Route::post('/{id}/pin', [ChatController::class, 'pin'])->whereNumber('id')->name('pin');
            Route::post('/{id}/unpin', [ChatController::class, 'unpin'])->whereNumber('id')->name('unpin');
            Route::delete('/{id}/pin', [ChatController::class, 'unpin'])->whereNumber('id')->name('unpin.delete');
            Route::post('/{id}/messages/delete', [ChatController::class, 'destroyMessagesBulk'])
                ->whereNumber('id')
                ->name('messages.destroy.bulk');
            Route::post('/{id}/messages/{messageId}/delete', [ChatController::class, 'destroyMessage'])
                ->whereNumber('id')
                ->whereNumber('messageId')
                ->name('messages.destroy.post');
            Route::delete('/{id}/messages/{messageId}', [ChatController::class, 'destroyMessage'])
                ->whereNumber('id')
                ->whereNumber('messageId')
                ->name('messages.destroy');
        });

        Route::prefix('reports')->name('api.reports.')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::get('/{report}', [ReportController::class, 'show'])
                ->where('report', 'sales|pipeline|won|lost|leads|sources|conversion|unassigned|deals|deals-month|deals-quarter|quotations|sent|discounted|scheduled|overdue|activities')
                ->name('show');
            // Same filters as web: from, to, date_type, employee, status, source, search
        });


        /*
        |--------------------------------------------------------------------------
        | Manage
        |--------------------------------------------------------------------------
        */

        Route::prefix('employees')->name('api.employees.')->group(function () {
            Route::get('/', [EmployeeController::class, 'index'])->name('index');
            // GET = empty create form + options | POST = store employee
            Route::get('/create', [EmployeeController::class, 'createForm'])->name('create.form');
            Route::post('/create', [EmployeeController::class, 'store'])->name('create');
            // One API for role + employee permissions
            Route::get('/permissions', [EmployeeController::class, 'permissions'])->name('permissions');
            Route::post('/permissions', [EmployeeController::class, 'savePermissions'])->name('permissions.save');
            // Same as web /crm/employee/att — list + filters + summary in one API
            Route::get('/attendance', [EmployeeController::class, 'attendance'])->name('attendance');
            Route::get('/attendance/{id}', [EmployeeController::class, 'attendanceShow'])->whereNumber('id')->name('attendance.show');
            Route::get('/{id}', [EmployeeController::class, 'show'])->whereNumber('id')->name('show');
            Route::post('/{id}/update', [EmployeeController::class, 'update'])->whereNumber('id')->name('update');
            Route::post('/{id}/status', [EmployeeController::class, 'toggleStatusApi'])->whereNumber('id')->name('status');
            Route::post('/{id}/delete', [EmployeeController::class, 'destroy'])->whereNumber('id')->name('delete');
        });

        Route::prefix('settings')->name('api.settings.')->group(function () {
            Route::get('/lead-sources', [SettingController::class, 'sources'])->name('sources');
            Route::post('/lead-sources/create', [SettingController::class, 'storeSource'])->name('sources.create');
            Route::post('/lead-sources/{id}/update', [SettingController::class, 'updateSource'])->whereNumber('id')->name('sources.update');
            Route::post('/lead-sources/{id}/delete', [SettingController::class, 'deleteSource'])->whereNumber('id')->name('sources.delete');

            Route::get('/lead-status', [SettingController::class, 'statuses'])->name('statuses');
            Route::post('/lead-status/create', [SettingController::class, 'storeStatus'])->name('statuses.create');
            Route::post('/lead-status/{id}/update', [SettingController::class, 'updateStatus'])->whereNumber('id')->name('statuses.update');
            Route::post('/lead-status/{id}/delete', [SettingController::class, 'deleteStatus'])->whereNumber('id')->name('statuses.delete');

            Route::get('/lead-bifurcation', [SettingController::class, 'bifurcations'])->name('bifurcations');
            Route::post('/lead-bifurcation/create', [SettingController::class, 'storeBifurcation'])->name('bifurcations.create');
            Route::post('/lead-bifurcation/{id}/update', [SettingController::class, 'updateBifurcation'])->whereNumber('id')->name('bifurcations.update');
            Route::post('/lead-bifurcation/{id}/delete', [SettingController::class, 'deleteBifurcation'])->whereNumber('id')->name('bifurcations.delete');

            Route::get('/lead-priority', [SettingController::class, 'priorities'])->name('priorities');
            Route::post('/lead-priority/create', [SettingController::class, 'storePriority'])->name('priorities.create');
            Route::post('/lead-priority/{id}/update', [SettingController::class, 'updatePriority'])->whereNumber('id')->name('priorities.update');
            Route::post('/lead-priority/{id}/delete', [SettingController::class, 'deletePriority'])->whereNumber('id')->name('priorities.delete');

            Route::get('/designation', [SettingController::class, 'designations'])->name('designations');
            Route::post('/designation/create', [SettingController::class, 'storeDesignation'])->name('designations.create');
            Route::post('/designation/{id}/update', [SettingController::class, 'updateDesignation'])->whereNumber('id')->name('designations.update');
            Route::post('/designation/{id}/delete', [SettingController::class, 'deleteDesignation'])->whereNumber('id')->name('designations.delete');

            // Company logo + profile PDF (Admin / Super Admin)
            Route::get('/company-profile', [SettingController::class, 'companyProfile'])->name('company-profile');
            Route::post('/company-profile', [SettingController::class, 'updateCompanyProfile'])->name('company-profile.update');
            Route::post('/company-profile/delete', [SettingController::class, 'deleteCompanyProfile'])->name('company-profile.delete');
            Route::post('/company-profile/logo', [SettingController::class, 'updateCompanyLogo'])->name('company-profile.logo.update');
            Route::post('/company-profile/logo/delete', [SettingController::class, 'deleteCompanyLogo'])->name('company-profile.logo.delete');
            Route::post('/company-profile/bank', [SettingController::class, 'updateCompanyBank'])->name('company-profile.bank.update');

            // Quotation validity + invoice payment due days
            Route::get('/quotation', [SettingController::class, 'quotationSettings'])->name('quotation');
            Route::post('/quotation', [SettingController::class, 'updateQuotationSettings'])->name('quotation.update');
        });

        // Same data as web: /crm/providers and /crm/providers/{id}/plans
        Route::prefix('providers')->name('api.providers.')->group(function () {
            Route::get('/', [\App\Http\Controllers\SuperAdmin\Crm\Api\ProviderController::class, 'index'])->name('index');
            Route::get('/{provider}/plans', [\App\Http\Controllers\SuperAdmin\Crm\Api\ProviderController::class, 'plans'])
                ->whereNumber('provider')
                ->name('plans');
        });

        // Short aliases (React sometimes omits /quotations)
        Route::get('/email-suggestions', [QuotationController::class, 'emailSuggestions'])
            ->name('api.email-suggestions');
        Route::get('/emails', [QuotationController::class, 'emails'])
            ->name('api.emails');

        /*
        |--------------------------------------------------------------------------
        | Admin
        |--------------------------------------------------------------------------
        */

        Route::middleware('admin')
            ->prefix('admin')
            ->name('admin.')
            ->group(function () {

                Route::get('/dashboard', function () {

                    return response()->json([
                        'success' => true,
                        'message' => 'Admin Dashboard',
                        'data' => null,
                    ]);

                })->name('dashboard');
            });
    });
});


/*
|--------------------------------------------------------------------------
| Fallback
|--------------------------------------------------------------------------
*/

Route::fallback(function () {

    return response()->json([
        'success' => false,
        'error' => true,
        'message' => 'CRM API endpoint not found.',
        'data' => null,
    ], 404);

});