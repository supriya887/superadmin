<?php

use App\Http\Controllers\SuperAdmin\Crm\Api\PushTokenController;
use App\Http\Controllers\SuperAdmin\Crm\ChatController;
use App\Http\Controllers\SuperAdmin\Crm\DashboardController;
use App\Http\Controllers\SuperAdmin\Crm\EmployeeController;
use App\Http\Controllers\SuperAdmin\Crm\FollowUpController;
use App\Http\Controllers\SuperAdmin\Crm\GlobalSearchController;
use App\Http\Controllers\SuperAdmin\Crm\LeadsController;
use App\Http\Controllers\SuperAdmin\Crm\ProfileController;
use App\Http\Controllers\SuperAdmin\Crm\QuotationController;
use App\Http\Controllers\SuperAdmin\Crm\RenewalController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\LeadSourceController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\LeadStatusController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\LeadBifurcationController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\LeadPriorityController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\DesignationController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController;
use App\Http\Controllers\SuperAdmin\Crm\ServicesProviderController;
use Illuminate\Support\Facades\Route;


/*
|--------------------------------------------------------------------------
| CRM Web Routes
|--------------------------------------------------------------------------
|
| CRM routes are accessed from the Super Admin panel.
|
*/

// Browser push service worker (must load without login).
Route::get('/crm/firebase-messaging-sw.js', [PushTokenController::class, 'serviceWorker'])
    ->name('crm.firebase-sw');

Route::prefix('crm')
    ->middleware('adminLoggedIn')
    ->group(function () {

        Route::post('/device-token', [PushTokenController::class, 'store'])->name('crm.device-token.store');
        Route::post('/device-token/remove', [PushTokenController::class, 'destroy'])->name('crm.device-token.remove');

        Route::get('/search', GlobalSearchController::class)
            ->name('crm.search');

        /*
        |--------------------------------------------------------------------------
        | CRM Dashboard
        |--------------------------------------------------------------------------
        */
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('crm.dashboard');

        Route::get('/profile', [ProfileController::class, 'profile'])->name('crm.profile');
        Route::post('/profile', [ProfileController::class, 'updateProfile'])->name('crm.profile.update');
        Route::get('/account-settings', [ProfileController::class, 'settings'])->name('crm.account.settings');
        Route::post('/account-settings/password', [ProfileController::class, 'updatePassword'])->name('crm.account.password');

        Route::get('/reports', [DashboardController::class, 'reports'])
            ->name('crm.reports');
        Route::get('/reports/{report}/export', [DashboardController::class, 'reportExport'])
            ->name('crm.reports.export')
            ->where('report', 'sales|pipeline|won|lost|leads|sources|conversion|unassigned|deals|deals-month|deals-quarter|quotations|sent|discounted|scheduled|overdue|activities|employees');
        Route::get('/reports/{report}', [DashboardController::class, 'reportShow'])
            ->name('crm.reports.show')
            ->where('report', 'sales|pipeline|won|lost|leads|sources|conversion|unassigned|deals|deals-month|deals-quarter|quotations|sent|discounted|scheduled|overdue|activities|employees');

        Route::get('/chat', [ChatController::class, 'index'])->name('crm.chat');
        Route::get('/chat/list', [ChatController::class, 'listWeb'])->name('crm.chat.list');
        Route::post('/chat', [ChatController::class, 'store'])->name('crm.chat.store');
        Route::post('/chat/presence', [ChatController::class, 'presenceWeb'])->name('crm.chat.presence');
        Route::post('/chat/{id}/message', [ChatController::class, 'message'])->whereNumber('id')->name('crm.chat.message');
        Route::post('/chat/{id}/read', [ChatController::class, 'readWeb'])->whereNumber('id')->name('crm.chat.read');
        Route::post('/chat/{id}/unread', [ChatController::class, 'unreadWeb'])->whereNumber('id')->name('crm.chat.unread');
        Route::post('/chat/{id}/pin', [ChatController::class, 'pinWeb'])->whereNumber('id')->name('crm.chat.pin');
        Route::post('/chat/{id}/unpin', [ChatController::class, 'unpinWeb'])->whereNumber('id')->name('crm.chat.unpin');
        Route::delete('/chat/{id}/pin', [ChatController::class, 'unpinWeb'])->whereNumber('id')->name('crm.chat.unpin.delete');
        Route::post('/chat/{id}/delete', [ChatController::class, 'destroyChatWeb'])->whereNumber('id')->name('crm.chat.destroy');
        Route::delete('/chat/{id}', [ChatController::class, 'destroyChatWeb'])->whereNumber('id')->name('crm.chat.destroy.delete');
        Route::post('/chat/{id}/messages/{messageId}/delete', [ChatController::class, 'destroyMessageWeb'])
            ->whereNumber('id')
            ->whereNumber('messageId')
            ->name('crm.chat.messages.destroy.post');
        Route::delete('/chat/{id}/messages/{messageId}', [ChatController::class, 'destroyMessageWeb'])
            ->whereNumber('id')
            ->whereNumber('messageId')
            ->name('crm.chat.messages.destroy');
        Route::get('/chat/{id}/updates', [ChatController::class, 'updatesWeb'])->whereNumber('id')->name('crm.chat.updates');
        Route::post('/chat/broadcasting/auth', [ChatController::class, 'broadcastAuth'])->name('crm.chat.broadcasting.auth');
        //Leads
        Route::get('/leads', [LeadsController::class, 'index'])
            ->name('crm.leads');

        Route::get('/leads/jd-poll', [LeadsController::class, 'pollJustDial'])
            ->name('crm.leads.jd-poll');

        Route::get('/leads/create', [LeadsController::class, 'create'])
            ->name('crm.leads.create');

        Route::post('/leads', [LeadsController::class, 'store'])
            ->name('crm.leads.store');

        Route::get('/leads/uploads/sample', [LeadsController::class, 'downloadSample'])
            ->name('crm.leads.uploads.sample');

        Route::get('/leads/uploads', [LeadsController::class, 'uploads'])
            ->name('crm.leads.uploads');

        Route::post('/leads/uploads/preview', [LeadsController::class, 'uploadPreview'])
            ->name('crm.leads.upload.preview');

        Route::post('/leads/uploads/confirm', [LeadsController::class, 'uploadConfirm'])
            ->name('crm.leads.upload.confirm');

        Route::post('/leads/uploads', [LeadsController::class, 'upload'])
            ->name('crm.leads.upload');

        Route::get('/leads/check-domain', [LeadsController::class, 'checkDomain'])
            ->name('crm.leads.check-domain');

        Route::post('/leads/assign', [LeadsController::class, 'assignEmployees'])
            ->name('crm.leads.assign');
        Route::post('/leads/download', [LeadsController::class, 'download'])
            ->name('crm.leads.download');
        Route::post('/leads/delete', [LeadsController::class, 'bulkDelete'])
            ->name('crm.leads.delete');
        Route::post('/leads/{lead}/update', [LeadsController::class, 'update'])
            ->name('crm.leads.update');
        Route::post('/leads/{lead}/followup', [LeadsController::class, 'updateFollowUp'])
            ->name('crm.leads.followup');
        Route::post('/leads/{lead}/contacts', [LeadsController::class, 'storeContact'])
            ->name('crm.leads.contacts.store');
        Route::post('/leads/{lead}/contacts/{contact}/update', [LeadsController::class, 'updateContact'])
            ->name('crm.leads.contacts.update');
        Route::post('/leads/{lead}/contacts/{contact}/delete', [LeadsController::class, 'destroyContact'])
            ->name('crm.leads.contacts.destroy');
        Route::post('/leads/{lead}/services', [LeadsController::class, 'storeService'])
            ->name('crm.leads.services.store');
        Route::post('/leads/{lead}/services/{leadService}/update', [LeadsController::class, 'updateService'])
            ->name('crm.leads.services.update');
        Route::post('/leads/{lead}/services/{leadService}/delete', [LeadsController::class, 'destroyService'])
            ->name('crm.leads.services.destroy');
        Route::post('/leads/{lead}/documents', [LeadsController::class, 'storeDocuments'])
            ->name('crm.leads.documents.store');
        Route::post('/leads/{lead}/documents/delete', [LeadsController::class, 'destroyDocument'])
            ->name('crm.leads.documents.destroy');

        Route::get('/leads/{lead}', [LeadsController::class, 'show'])
            ->name('crm.leads.show');
        Route::get('/followups', [FollowUpController::class, 'index'])
            ->name('crm.followups');
        Route::get('/followups/poll', [FollowUpController::class, 'poll'])
            ->name('crm.followups.poll');
        Route::post('/notifications/read', [FollowUpController::class, 'markCrmNotificationsRead'])
            ->name('crm.notifications.read');
        Route::post('/notifications/delete', [FollowUpController::class, 'deleteCrmNotification'])
            ->name('crm.notifications.delete');
        Route::post('/followups/add-followup/{lead}', [FollowUpController::class, 'store'])
            ->name('crm.followups.store');
        Route::post('/followups/{lead}/share-meeting', [FollowUpController::class, 'shareMeeting'])
            ->whereNumber('lead')
            ->name('crm.followups.share-meeting');
        Route::get('/followups/{lead}', [FollowUpController::class, 'show'])
            ->name('crm.followups.show');
        Route::get('/renewals', [RenewalController::class, 'index'])
            ->name('crm.renewals');
        Route::get('/renewals/{id}', [RenewalController::class, 'show'])
            ->whereNumber('id')
            ->name('crm.renewals.show');
        Route::get('/quotations', [QuotationController::class, 'index'])
            ->name('crm.quotations');
        Route::get('/discount-approval', [QuotationController::class, 'discountApproval'])
            ->name('crm.discount-approval');
        Route::post('/quotations/{quotation}/discount/{action}', [QuotationController::class, 'decideDiscountWeb'])
            ->whereNumber('quotation')
            ->where('action', 'approve|reject')
            ->name('crm.quotations.discount.decide');
        Route::post('/quotations/{quotation}/discount-request', [QuotationController::class, 'requestDiscountWeb'])
            ->whereNumber('quotation')
            ->name('crm.quotations.discount.request');
        Route::get('/deals', [QuotationController::class, 'deals'])
            ->name('crm.deals');
        Route::get('/deals/{quotation}/view', [QuotationController::class, 'showDeal'])
            ->name('crm.deals.view');
        Route::get('/deals/orders/{id}', [QuotationController::class, 'showDealOrder'])
            ->whereNumber('id')
            ->name('crm.deals.order');
        Route::post('/deals/{quotation}/convert', [QuotationController::class, 'convertToOrder'])
            ->name('crm.deals.convert');
        Route::post('/deals/{quotation}/po', [QuotationController::class, 'saveDealPo'])
            ->name('crm.deals.po.save');
        // View PO PDF is public (see route outside this group)
        Route::get('/quotations/create', [QuotationController::class, 'create'])
            ->name('crm.quotations.create');
        Route::post('/quotations', [QuotationController::class, 'store'])
            ->name('crm.quotations.store');
        Route::post('/quotations/send-mail', [QuotationController::class, 'send'])
            ->name('crm.quotations.send');
        Route::get('/quotations/{quotation}/edit', [QuotationController::class, 'edit'])
            ->name('crm.quotations.edit');
        Route::post('/quotations/{quotation}/update', [QuotationController::class, 'update'])
            ->name('crm.quotations.update');
        Route::post('/quotations/{quotation}/status', [QuotationController::class, 'updateStatuses'])
            ->name('crm.quotations.status');
        Route::get('/quotations/{quotation}/download', [QuotationController::class, 'download'])
            ->name('crm.quotations.download');
        Route::get('/quotations/{quotation}/activity', [QuotationController::class, 'activity'])
            ->name('crm.quotations.activity');
        Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])
            ->name('crm.quotations.show');
        Route::post('/quotations/send-invoice-mail', [QuotationController::class, 'sendInvoice'])
            ->name('crm.quotations.invoice.send');

        // Employee Management
        Route::get('/employee', [EmployeeController::class, 'index'])->name('crm.employees');
        Route::get('/employee/att', [EmployeeController::class, 'attindex'])->name('crm.employee.att');
        Route::get('/employee/att/export', [EmployeeController::class, 'attendanceExport'])->name('crm.employee.att.export');
        Route::get('/employee/att/{id}/export', [EmployeeController::class, 'attendanceExportEmployee'])
            ->whereNumber('id')->name('crm.employee.att.export.employee');
        Route::post('/employee/att/check-in', [EmployeeController::class, 'attendanceCheckIn'])->name('crm.employee.att.check-in');
        Route::post('/employee/att/check-out', [EmployeeController::class, 'attendanceCheckOut'])->name('crm.employee.att.check-out');
        Route::get('/employee/att/{id}', [EmployeeController::class, 'attShow'])->whereNumber('id')->name('crm.employee.att.show');
        Route::get('/employee/permissions', [EmployeeController::class, 'permissions'])->name('crm.employee.permissions');
        Route::post('/employee/permissions', [EmployeeController::class, 'savePermissions'])->name('crm.employee.permissions.save');
        Route::get('/employee/create', [EmployeeController::class, 'create'])->name('crm.employee.create');
        Route::post('/employee/store', [EmployeeController::class, 'store'])->name('crm.employee.store');
        Route::get('/employee/{id}/view', [EmployeeController::class, 'show'])->whereNumber('id')->name('crm.employee.view');
        Route::get('/employee/{id}/edit', [EmployeeController::class, 'edit'])->whereNumber('id')->name('crm.employee.edit');
        Route::post('/employee/{id}/update', [EmployeeController::class, 'update'])->whereNumber('id')->name('crm.employee.update');
        Route::post('/employee/{id}/toggle-status', [EmployeeController::class, 'toggleStatus'])->whereNumber('id')->name('crm.employee.toggle-status');
        Route::post('/employee/{id}/reset-password', [EmployeeController::class, 'resetPassword'])->whereNumber('id')->name('crm.employee.reset-password');
        Route::post('/employee/{id}/delete', [EmployeeController::class, 'destroy'])->whereNumber('id')->name('crm.employee.destroy');

        Route::get('/providers', [ServicesProviderController::class, 'index'])->name('crm.providers');
        Route::get('/providers/{provider}/plans', [ServicesProviderController::class, 'plans'])->name('crm.providers.plans');

        // CRM Settings hub + Lead Sources
        Route::get('/settings', [LeadSourceController::class, 'index'])->name('crm.settings');
        Route::get('/settings/lead-sources', [LeadSourceController::class, 'index'])->name('crm.lead-sources.index');
        Route::get('/crm-settings', [LeadSourceController::class, 'index'])->name('crm.crm-settings');
        Route::get('/crm-settings.php', [LeadSourceController::class, 'index']);
        Route::get('/employee/crm-settings.php', [LeadSourceController::class, 'index']);
        Route::get('/settings/lead-sources/create', [LeadSourceController::class, 'create'])->name('crm.lead-sources.create');
        Route::post('/lead-sources/store', [LeadSourceController::class, 'store'])->name('crm.lead-sources.store');
        Route::get('/lead-sources/{id}/edit', [LeadSourceController::class, 'edit'])->whereNumber('id')->name('crm.lead-sources.edit');
        Route::post('/lead-sources/{id}/update', [LeadSourceController::class, 'update'])->whereNumber('id')->name('crm.lead-sources.update');
        Route::post('/lead-sources/{id}/delete', [LeadSourceController::class, 'destroy'])->whereNumber('id')->name('crm.lead-sources.destroy');

        //Lead-status
        Route::get('/settings/lead-status', [LeadStatusController::class, 'index'])->name('crm.lead-status.index');
        Route::get('/settings/lead-status/create', [LeadStatusController::class, 'create'])->name('crm.lead-status.create');
        Route::post('/lead-status/store', [LeadStatusController::class, 'store'])->name('crm.lead-status.store');
        Route::get('/lead-status/{id}/edit', [LeadStatusController::class, 'edit'])->whereNumber('id')->name('crm.lead-status.edit');
        Route::post('/lead-status/{id}/update', [LeadStatusController::class, 'update'])->whereNumber('id')->name('crm.lead-status.update');
        Route::post('/lead-status/{id}/delete', [LeadStatusController::class, 'destroy'])->whereNumber('id')->name('crm.lead-status.destroy');

        // CRM Settings - Lead Bifurcation
        Route::get('/settings/lead-bifurcation', [LeadBifurcationController::class, 'index'])->name('crm.lead-bifurcation.index');
        Route::get('/settings/lead-bifurcation/create', [LeadBifurcationController::class, 'create'])->name('crm.lead-bifurcation.create');
        Route::post('/lead-bifurcation/store', [LeadBifurcationController::class, 'store'])->name('crm.lead-bifurcation.store');
        Route::get('/lead-bifurcation/{id}/edit', [LeadBifurcationController::class, 'edit'])->whereNumber('id')->name('crm.lead-bifurcation.edit');
        Route::post('/lead-bifurcation/{id}/update', [LeadBifurcationController::class, 'update'])->whereNumber('id')->name('crm.lead-bifurcation.update');
        Route::post('/lead-bifurcation/{id}/delete', [LeadBifurcationController::class, 'destroy'])->whereNumber('id')->name('crm.lead-bifurcation.destroy');

        // CRM Settings - Lead Priority
        Route::get('/settings/lead-priority', [LeadPriorityController::class, 'index'])->name('crm.lead-priority.index');
        Route::get('/settings/lead-priority/create', [LeadPriorityController::class, 'create'])->name('crm.lead-priority.create');
        Route::post('/lead-priority/store', [LeadPriorityController::class, 'store'])->name('crm.lead-priority.store');
        Route::get('/lead-priority/{id}/edit', [LeadPriorityController::class, 'edit'])->whereNumber('id')->name('crm.lead-priority.edit');
        Route::post('/lead-priority/{id}/update', [LeadPriorityController::class, 'update'])->whereNumber('id')->name('crm.lead-priority.update');
        Route::post('/lead-priority/{id}/delete', [LeadPriorityController::class, 'destroy'])->whereNumber('id')->name('crm.lead-priority.destroy');

        // CRM Settings - Designation
        Route::get('/settings/designation', [DesignationController::class, 'index'])->name('crm.designation.index');
        Route::get('/settings/designation/create', [DesignationController::class, 'create'])->name('crm.designation.create');
        Route::post('/designation/store', [DesignationController::class, 'store'])->name('crm.designation.store');
        Route::get('/designation/{id}/edit', [DesignationController::class, 'edit'])->whereNumber('id')->name('crm.designation.edit');
        Route::post('/designation/{id}/update', [DesignationController::class, 'update'])->whereNumber('id')->name('crm.designation.update');
        Route::post('/designation/{id}/delete', [DesignationController::class, 'destroy'])->whereNumber('id')->name('crm.designation.destroy');

        // CRM Settings - Company logo + profile PDF (Admin / Super Admin)
        Route::get('/settings/company-profile', [CompanyProfileController::class, 'index'])->name('crm.company-profile.index');
        Route::get('/settings/company-profile/file', [CompanyProfileController::class, 'file'])->name('crm.company-profile.file');
        Route::get('/settings/company-profile/logo', [CompanyProfileController::class, 'logoFile'])->name('crm.company-profile.logo');
        Route::post('/settings/company-profile', [CompanyProfileController::class, 'update'])->name('crm.company-profile.update');
        Route::post('/settings/company-profile/delete', [CompanyProfileController::class, 'destroy'])->name('crm.company-profile.destroy');
        Route::post('/settings/company-profile/logo', [CompanyProfileController::class, 'updateLogo'])->name('crm.company-profile.logo.update');
        Route::post('/settings/company-profile/logo/delete', [CompanyProfileController::class, 'destroyLogo'])->name('crm.company-profile.logo.destroy');
        Route::post('/settings/company-profile/bank', [CompanyProfileController::class, 'updateBank'])->name('crm.company-profile.bank.update');

        // CRM Settings - Quotation validity + invoice payment due days
        Route::get('/settings/quotation', [QuotationController::class, 'settings'])->name('crm.quotation-settings.index');
        Route::post('/settings/quotation', [QuotationController::class, 'updateSettings'])->name('crm.quotation-settings.update');
    });

// Public company logo (no login) — mobile/RN Image + <img> cannot send CRM auth
Route::get('/crm/company-logo', [CompanyProfileController::class, 'logoFile'])
    ->name('crm.company-profile.logo.public');

// Public company profile PDF (no login) — URL must end with .pdf (mobile openers check extension)
Route::get('/crm/company-profile/{v}.pdf', [CompanyProfileController::class, 'file'])
    ->where('v', '[0-9]+(?:-[0-9]+)?')
    ->name('crm.company-profile.file.public');
Route::get('/crm/company-profile.pdf', [CompanyProfileController::class, 'file'])
    ->name('crm.company-profile.file.public.plain');

Route::get('/crm/quotations/{quotation}/invoice', [QuotationController::class, 'invoice'])
    ->name('crm.quotations.invoice');
// Public invoice PDF (no login) — open inline like quotation, not forced download
Route::get('/crm/quotations/{quotation}/invoice/pdf', [QuotationController::class, 'serveInvoicePdf'])
    ->name('crm.quotations.invoice.pdf');
Route::get('/crm/quotations/{quotation}/invoice/download', [QuotationController::class, 'serveInvoicePdf'])
    ->name('crm.quotations.invoice.download');
Route::get('/crm/quotations/{quotation}/serve', [QuotationController::class, 'serveQuotation'])
    ->name('crm.quotations.serve');

// Public PO document (no admin login required)
Route::get('/crm/deals/{quotation}/po', [QuotationController::class, 'dealPoPdf'])
    ->name('crm.deals.po');

Route::get('/crm/quotation/{quotation}/respond/{action}', [QuotationController::class, 'respond'])
    ->middleware('signed')
    ->where('action', 'approve|reject')
    ->name('crm.quotations.respond');
Route::get('/crm/quotation/{quotation}/respond/{action}/confirm', [QuotationController::class, 'respondApply'])
    ->middleware('signed')
    ->where('action', 'approve|reject')
    ->name('crm.quotations.respond.apply');

Route::get('/crm/quotation/{quotation}/invoice-respond/{action}', [QuotationController::class, 'respondInvoice'])
    ->middleware('signed')
    ->where('action', 'approve|reject')
    ->name('crm.quotations.invoice.respond');
Route::match(['get', 'post'], '/crm/quotation/{quotation}/discount/{action}', [QuotationController::class, 'respondDiscount'])
    ->middleware('signed')
    ->where('action', 'approve|reject')
    ->name('crm.quotations.discount.respond');
Route::get('/crm/quotation/{quotation}/invoice-respond/{action}/confirm', [QuotationController::class, 'respondInvoiceApply'])
    ->middleware('signed')
    ->where('action', 'approve|reject')
    ->name('crm.quotations.invoice.respond.apply');
