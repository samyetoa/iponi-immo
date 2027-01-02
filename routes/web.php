<?php

use App\Http\Controllers\Auth\PhoneCodeController;
use App\Http\Controllers\Manager;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Tenant\PortalController;
use App\Http\Middleware\SetLocale;
use App\Support\DocumentPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// No landing page: the public link opens the login page (signed-in users go on to their dashboard).
Route::redirect('/', '/login')->name('home');

Route::post('locale', function (Request $request) {
    $data = $request->validate(['locale' => ['required', 'in:'.implode(',', SetLocale::SUPPORTED)]]);
    // Remembered on the account (any device, next sign-in) and on this device (the login page too).
    $request->user()?->forceFill(['locale' => $data['locale']])->saveQuietly();
    cookie()->queue(cookie(SetLocale::COOKIE, $data['locale'], 60 * 24 * 365));

    // The switcher saves in the background and changes the texts itself: answer at once instead of
    // redirecting to the whole page again (that reload of every list was what made switching slow).
    return $request->expectsJson() ? response()->noContent() : back();
})->name('locale.update');

Route::middleware('guest')->group(function () {
    Route::get('login/code', [PhoneCodeController::class, 'show'])->name('login.code');
    Route::post('login/code', [PhoneCodeController::class, 'verify'])->middleware('throttle:phone-code')->name('login.code.verify');
    Route::post('login/code/resend', [PhoneCodeController::class, 'resend'])->middleware('throttle:phone-code')->name('login.code.resend');
});

Route::middleware(['auth'])->group(function () {
    // What the browser needs to draw PDFs in the template chosen in Settings (managers and tenants).
    Route::get('pdf/settings', fn () => response()->json(DocumentPdf::settings()))->name('pdf.settings');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
    // Manager workspace
    Route::middleware('portal:manager')->group(function () {
        Route::get('dashboard', [Manager\DashboardController::class, 'index'])->name('dashboard');
        Route::get('agenda', [Manager\AgendaController::class, 'index'])->name('agenda');
        Route::get('activity', [Manager\ActivityController::class, 'index'])->name('activity');
        Route::get('shops', [Manager\ShopController::class, 'index'])->name('shops.index');
        Route::get('shops/occupancy/pdf', [Manager\ShopController::class, 'occupancyPdf'])->middleware('permission:View reports')->name('shops.occupancy.pdf');
        Route::post('shops', [Manager\ShopController::class, 'store'])->name('shops.store');
        Route::post('shops/{shop:code}/end-lease', [Manager\LeaseController::class, 'end'])->name('leases.end');
        Route::patch('shops/{shop:code}', [Manager\ShopController::class, 'update'])->name('shops.update');
        Route::post('zones', [Manager\ZoneController::class, 'store'])->name('zones.store');
        Route::patch('zones/{zone:slug}', [Manager\ZoneController::class, 'update'])->name('zones.update');
        Route::delete('zones/{zone:slug}', [Manager\ZoneController::class, 'destroy'])->name('zones.destroy');
        Route::get('shops/{id}', [Manager\ShopController::class, 'show'])->name('shops.show');
        Route::get('tenants', [Manager\TenantController::class, 'index'])->name('tenants.index');
        Route::patch('tenants/{tenant:slug}', [Manager\TenantController::class, 'update'])->name('tenants.update');
        Route::post('tenants/{tenant:slug}/statement', [Manager\TenantController::class, 'statement'])->middleware('throttle:20,1')->name('tenants.statement');
        Route::get('zones', [Manager\ZoneController::class, 'index'])->name('zones.index');
        Route::get('collections', [Manager\CollectionController::class, 'index'])->middleware('permission:View reports')->name('collections.index');
        Route::get('collections/report/pdf', [Manager\CollectionController::class, 'pdf'])->middleware('permission:View reports')->name('collections.pdf');
        Route::get('reminders', [Manager\ReminderController::class, 'index'])->name('reminders.index');
        Route::post('reminders', [Manager\ReminderController::class, 'store'])->name('reminders.store');
        Route::get('issues', [Manager\IssueController::class, 'index'])->name('issues.index');
        Route::post('issues', [Manager\IssueController::class, 'store'])->name('issues.store');
        Route::patch('issues/{issue}', [Manager\IssueController::class, 'update'])->name('issues.update');
        Route::post('issues/{issue}/comments', [Manager\IssueController::class, 'comment'])->name('issues.comments.store');
        Route::get('operations', [Manager\OperationController::class, 'index'])->name('operations.index');
        Route::post('operations', [Manager\OperationController::class, 'store'])->name('operations.store');
        Route::patch('operations/{workOrder}', [Manager\OperationController::class, 'update'])->name('operations.update');
        Route::get('tenants/{id}', [Manager\TenantController::class, 'show'])->name('tenants.show');
        Route::get('subscriptions', [Manager\LeaseController::class, 'index'])->name('leases.index');
        Route::post('subscriptions', [Manager\LeaseController::class, 'store'])->name('leases.store');
        Route::get('invoices', [Manager\InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('invoices', [Manager\InvoiceController::class, 'store'])->name('invoices.store');
        Route::post('invoices/{invoice:slug}/payments', [Manager\InvoiceController::class, 'storePayment'])->name('invoices.payments.store');
        Route::get('invoices/{id}/pay', [Manager\InvoiceController::class, 'pay'])->name('invoices.pay');
        Route::get('receipts', [Manager\ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('receipts/{id}', [Manager\ReceiptController::class, 'show'])->name('receipts.show');
        Route::get('reports/commission', [Manager\CommissionController::class, 'report'])->middleware('permission:View reports')->name('reports.commission');
        Route::get('reports/commission/{beneficiary}', [Manager\CommissionController::class, 'reportDetail'])->whereNumber('beneficiary')->middleware('permission:View reports')->name('reports.commission.detail');
        Route::get('reports/{kind}', [Manager\ReportController::class, 'show'])->middleware('permission:View reports')->name('reports.show');
        Route::get('commissions', [Manager\CommissionController::class, 'index'])->name('commissions');
        Route::post('commissions/pay', [Manager\CommissionController::class, 'payMany'])->name('commissions.pay-many');
        Route::get('commissions/{month}', [Manager\CommissionController::class, 'show'])->where('month', '\d{4}-\d{2}')->name('commissions.show');
        Route::post('commissions/{month}/pay', [Manager\CommissionController::class, 'pay'])->where('month', '\d{4}-\d{2}')->name('commissions.pay');
        Route::get('stats', [Manager\StatsController::class, 'index'])->middleware('permission:View reports')->name('stats');
        Route::get('configuration/general', [Manager\SettingsController::class, 'index'])->name('configuration.general');
        Route::patch('configuration/general', [Manager\SettingsController::class, 'update'])->name('configuration.general.update');
        Route::patch('configuration/automation', [Manager\SettingsController::class, 'automation'])->name('configuration.automation.update');
        Route::get('configuration/profile', [Manager\ProfileController::class, 'index'])->name('configuration.profile');
        Route::patch('configuration/profile', [Manager\ProfileController::class, 'update'])->name('configuration.profile.update');
        Route::put('configuration/profile/password', [Manager\ProfileController::class, 'updatePassword'])->name('configuration.profile.password');
        Route::post('configuration/users', [Manager\UserController::class, 'store'])->name('configuration.users.store');
        // Administrators: delete rows of any list, one or many at once (refused when other records depend on them).
        Route::post('records/delete', Manager\DeleteController::class)->name('records.delete');
        Route::post('configuration/users/active', [Manager\UserController::class, 'setActive'])->name('configuration.users.active');
        Route::patch('configuration/users/{user}', [Manager\UserController::class, 'update'])->name('configuration.users.update');
        Route::post('configuration/users/{user}/revoke-sessions', [Manager\UserController::class, 'revokeSessions'])->name('configuration.users.revoke-sessions');
        Route::post('configuration/users/{user}/role', [Manager\UserController::class, 'setRole'])->name('configuration.users.role');
        Route::post('configuration/roles/permissions', [Manager\UserController::class, 'setRolePermission'])->name('configuration.roles.permissions');
        Route::get('configuration/users', [Manager\UserController::class, 'index'])->name('configuration.users');
        // Administrators: tenants who rented before the app, with their old debt as an opening balance.
        Route::get('configuration/existing-tenants', [Manager\ExistingTenantController::class, 'index'])->name('configuration.existing-tenants');
        Route::post('configuration/existing-tenants', [Manager\ExistingTenantController::class, 'store'])->name('configuration.existing-tenants.store');
        Route::patch('configuration/existing-tenants/{lease}', [Manager\ExistingTenantController::class, 'update'])->name('configuration.existing-tenants.update');
        Route::get('configuration/existing-tenants/template', [Manager\ExistingTenantController::class, 'template'])->name('configuration.existing-tenants.template');
        Route::post('configuration/existing-tenants/read', [Manager\ExistingTenantController::class, 'read'])->name('configuration.existing-tenants.read');
        Route::post('configuration/existing-tenants/sign-in', [Manager\ExistingTenantController::class, 'sendSignIn'])->name('configuration.existing-tenants.sign-in');
        Route::get('configuration/commission-rates', [Manager\CommissionBeneficiaryController::class, 'index'])->name('configuration.commission-rates');
        Route::post('configuration/commission-rates', [Manager\CommissionBeneficiaryController::class, 'store'])->name('configuration.commission-rates.store');
        Route::post('configuration/commission-rates/bulk', [Manager\CommissionBeneficiaryController::class, 'bulk'])->name('configuration.commission-rates.bulk');
        Route::patch('configuration/commission-rates/{beneficiary}', [Manager\CommissionBeneficiaryController::class, 'update'])->name('configuration.commission-rates.update');
        Route::delete('configuration/commission-rates/{beneficiary}', [Manager\CommissionBeneficiaryController::class, 'destroy'])->name('configuration.commission-rates.destroy');
    });

    // Tenant portal
    Route::prefix('tenant')->name('tenant.')->middleware('portal:tenant')->group(function () {
        Route::get('/', [PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('shops', [PortalController::class, 'shops'])->name('shops');
        Route::get('invoices', [PortalController::class, 'invoices'])->name('invoices');
        Route::get('receipts', [PortalController::class, 'receipts'])->name('receipts');
        Route::get('issues', [PortalController::class, 'issues'])->name('issues');
        Route::get('profile', [PortalController::class, 'profile'])->name('profile');
        Route::get('subscriptions', [PortalController::class, 'subscriptions'])->name('subscriptions');
        Route::get('receipts/export/pdf', [PortalController::class, 'receiptsPdf'])->name('receipts.pdf');
        Route::get('receipts/{id}/pdf', [PortalController::class, 'receiptPdf'])->name('receipts.show.pdf');
        Route::get('receipts/{id}', [PortalController::class, 'receipt'])->name('receipts.show');
        Route::post('issues', [PortalController::class, 'reportIssue'])->name('issues.store');
        Route::post('issues/{issue}/comments', [PortalController::class, 'comment'])->name('issues.comments.store');
        Route::patch('profile', [PortalController::class, 'updateProfile'])->name('profile.update');
        Route::put('profile/password', [PortalController::class, 'updatePassword'])->name('profile.password');
        Route::get('invoices/{id}/pay', [PortalController::class, 'invoicePay'])->name('invoices.pay');
    });
});

require __DIR__.'/settings.php';
