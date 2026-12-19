<?php

use App\Http\Controllers\Procurement\ContractController;
use App\Http\Controllers\Procurement\ContractReminderController;
use App\Http\Controllers\Procurement\TenderController;
use App\Http\Controllers\Procurement\TenderDocumentController;
use App\Http\Controllers\Procurement\TenderMailController;
use App\Http\Controllers\Reports\ContractReportController;
use App\Http\Controllers\Reports\ProcurementReportController;
use App\Http\Middleware\AuthorizePagePermission;
use App\Http\Middleware\RequireActiveSubscription;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', RequireActiveSubscription::class, AuthorizePagePermission::class, ResolveOrganization::class])->group(function (): void {
    Route::get('/app/reports/procurement-contracts', [ContractReportController::class, 'page'])->name('app.reports.procurement-contracts');
    Route::get('/app/reports/procurement', [ProcurementReportController::class, 'page'])->name('app.reports.procurement');
    Route::get('/app/purchases/contracts', [ContractController::class, 'page'])->name('app.purchases.contracts');
    Route::get('/app/purchases/tenders', [TenderController::class, 'page'])->name('app.purchases.tenders');
});

Route::get('/api/reports/procurement-contracts', [ContractReportController::class, 'index'])->middleware(['auth', 'verified', ResolveOrganization::class]);
Route::get('/api/reports/procurement-contracts/export', [ContractReportController::class, 'export'])->middleware(['auth', 'verified', ResolveOrganization::class]);

Route::get('/api/reports/procurement', [ProcurementReportController::class, 'index'])->middleware(['auth', 'verified', ResolveOrganization::class]);

Route::middleware(['auth', 'verified', ResolveOrganization::class])->prefix('api/procurement/tenders')->group(function (): void {
    Route::get('/', [TenderController::class, 'index']);
    Route::post('/', [TenderController::class, 'store']);
    Route::patch('/{tender}', [TenderController::class, 'update'])->whereNumber('tender');
    Route::get('/{tender}/budget-review', [TenderController::class, 'budgetReview'])->whereNumber('tender');
    Route::post('/{tender}/ai-review', [TenderController::class, 'aiReview'])->whereNumber('tender')->middleware('throttle:5,1');
    Route::get('/mail/settings', [TenderMailController::class, 'settings']);
    Route::patch('/mail/settings', [TenderMailController::class, 'configure']);
    Route::get('/{tender}/mail/recipients', [TenderMailController::class, 'recipients'])->whereNumber('tender');
    Route::post('/{tender}/mail/recipients/{invitation}', [TenderMailController::class, 'send'])->whereNumber(['tender', 'invitation']);
    Route::patch('/policy', [TenderController::class, 'configurePolicy']);
    Route::get('/policy/history', [TenderController::class, 'policyHistory']);
    Route::get('/{tender}/approvals', [TenderController::class, 'approvalHistory'])->whereNumber('tender');
    Route::post('/{tender}/approvals/{approval}/review', [TenderController::class, 'review'])->whereNumber(['tender', 'approval']);
    Route::get('/{tender}/documents', [TenderDocumentController::class, 'index'])->whereNumber('tender');
    Route::post('/{tender}/documents', [TenderDocumentController::class, 'store'])->whereNumber('tender');
    Route::get('/{tender}/documents/{document}', [TenderDocumentController::class, 'download'])->whereNumber(['tender', 'document']);
    Route::patch('/{tender}/documents/{document}/archive', [TenderDocumentController::class, 'archive'])->whereNumber(['tender', 'document']);
    Route::post('/{tender}/publish', [TenderController::class, 'publish'])->whereNumber('tender');
    Route::post('/{tender}/close', [TenderController::class, 'close'])->whereNumber('tender');
    Route::post('/{tender}/cancel', [TenderController::class, 'cancel'])->whereNumber('tender');
    Route::post('/{tender}/invite', [TenderController::class, 'invite'])->whereNumber('tender');
    Route::post('/{tender}/offers/{invitation}', [TenderController::class, 'recordOffer'])->whereNumber(['tender', 'invitation']);
    Route::get('/{tender}/offers/{invitation}/attachment', [TenderController::class, 'downloadOfferAttachment'])->whereNumber(['tender', 'invitation'])->middleware('throttle:30,1');
    Route::patch('/{tender}/offers/{invitation}/score', [TenderController::class, 'score'])->whereNumber(['tender', 'invitation']);
    Route::post('/{tender}/award', [TenderController::class, 'award'])->whereNumber('tender');
    Route::post('/{tender}/purchase-order', [TenderController::class, 'convert'])->whereNumber('tender');
});

Route::get('/supplier-tender/{token}', [TenderController::class, 'portal'])->where('token', '[a-f0-9]{64}')->middleware('throttle:30,1')->name('supplier-tender.show');
Route::get('/supplier-tender/{token}/documents/{document}', [TenderController::class, 'supplierDocument'])->where('token', '[a-f0-9]{64}')->whereNumber('document')->middleware('throttle:30,1')->name('supplier-tender.document');
Route::post('/supplier-tender/{token}', [TenderController::class, 'submit'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('supplier-tender.submit');

Route::middleware(['auth', 'verified', ResolveOrganization::class])->prefix('api/procurement/contracts')->group(function (): void {
    Route::get('/', [ContractController::class, 'index']);
    Route::post('/', [ContractController::class, 'store']);
    Route::get('/reminders/settings', [ContractReminderController::class, 'settings']);
    Route::patch('/reminders/settings', [ContractReminderController::class, 'configure']);
    Route::patch('/{contract}', [ContractController::class, 'update'])->whereNumber('contract');
    Route::patch('/policy', [ContractController::class, 'policy']);
    Route::get('/policy/history', [ContractController::class, 'policyHistory']);
    Route::get('/{contract}/attachments', [ContractController::class, 'attachments'])->whereNumber('contract');
    Route::post('/{contract}/attachments', [ContractController::class, 'attach'])->whereNumber('contract')->middleware('throttle:20,1');
    Route::get('/{contract}/attachments/{attachment}', [ContractController::class, 'downloadAttachment'])->whereNumber(['contract', 'attachment']);
    Route::patch('/{contract}/attachments/{attachment}/archive', [ContractController::class, 'archiveAttachment'])->whereNumber(['contract', 'attachment']);
    Route::get('/{contract}/history', [ContractController::class, 'history'])->whereNumber('contract');
    Route::post('/{contract}/approvals/{approval}/review', [ContractController::class, 'review'])->whereNumber(['contract', 'approval']);
    Route::post('/{contract}/transition', [ContractController::class, 'transition'])->whereNumber('contract');
    Route::post('/{contract}/obligations', [ContractController::class, 'addObligation'])->whereNumber('contract');
    Route::patch('/{contract}/obligations/{obligation}', [ContractController::class, 'resolveObligation'])->whereNumber(['contract', 'obligation']);
});
