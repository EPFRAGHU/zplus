<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AgencyController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\GemContractController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PiPortalController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TaxInvoiceController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Every signed-in user
Route::middleware(['auth', 'active'])->group(function () {
    Route::view('/releases', 'releases.index')->name('releases');
    Route::get('/choose-company', [\App\Http\Controllers\AgencyChoiceController::class, 'show'])->name('agency.choose');
    Route::post('/choose-company', [\App\Http\Controllers\AgencyChoiceController::class, 'store'])->name('agency.choose.store');
    Route::get('/account/password', [AccountController::class, 'edit'])->name('account.password');
    Route::put('/account/password', [AccountController::class, 'update'])->middleware('throttle:6,1')->name('account.password.update');
});

// Client viewer (owner, 30 Dec 2026): read only, one client; never the agency pages.
Route::middleware(['auth', 'active', 'role:client'])->prefix('client')->name('client.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ClientPortalController::class, 'home'])->name('home');
    Route::post('switch', [\App\Http\Controllers\ClientPortalController::class, 'switch'])->middleware('throttle:30,1')->name('switch');
    Route::get('staff', [\App\Http\Controllers\ClientPortalController::class, 'staff'])->name('staff');
    Route::get('replacements', [\App\Http\Controllers\ClientPortalController::class, 'replacements'])->name('replacements');
    Route::get('attendance', [\App\Http\Controllers\ClientPortalController::class, 'attendance'])->name('attendance');
    Route::get('attendance/{sheet}', [\App\Http\Controllers\ClientPortalController::class, 'sheet'])->whereNumber('sheet')->name('sheet');
    Route::get('attendance/{sheet}/certificate', [\App\Http\Controllers\ClientPortalController::class, 'certificate'])->whereNumber('sheet')->middleware('throttle:30,1')->name('certificate');
    Route::get('bills', [\App\Http\Controllers\ClientPortalController::class, 'bills'])->name('bills');
    Route::get('papers', [\App\Http\Controllers\ClientPortalController::class, 'papers'])->name('papers');
    Route::get('papers/{paper}', [\App\Http\Controllers\ClientPortalController::class, 'paper'])->whereNumber('paper')->middleware('throttle:30,1')->name('paper');
    Route::get('tax-invoices/{tax}/pdf', [\App\Http\Controllers\ClientPortalController::class, 'taxPdf'])->whereNumber('tax')->middleware('throttle:30,1')->name('tax-pdf');
    Route::get('tax-invoices/{tax}/payment-status', [\App\Http\Controllers\ClientPortalController::class, 'paymentStatus'])->whereNumber('tax')->middleware('throttle:30,1')->name('payment-status');
    Route::get('bills/{bill}/pdf', [\App\Http\Controllers\ClientPortalController::class, 'billPdf'])->whereNumber('bill')->middleware('throttle:30,1')->name('bill-pdf');
    Route::get('attendance/{sheet}/signed', [\App\Http\Controllers\ClientPortalController::class, 'signed'])->whereNumber('sheet')->middleware('throttle:30,1')->name('signed');
});

// PI portal: a PI sees only the projects they are in charge of
Route::middleware(['auth', 'active', 'role:pi'])->prefix('pi')->name('pi.')->group(function () {
    Route::get('/', [PiPortalController::class, 'home'])->name('home');
    Route::post('/projects/{project}/months', [PiPortalController::class, 'start'])->name('start');
    Route::get('/attendance/{sheet}', [PiPortalController::class, 'sheet'])->name('sheet');
    Route::put('/attendance/{sheet}', [PiPortalController::class, 'save'])->name('save');
    Route::post('/attendance/{sheet}/submit', [PiPortalController::class, 'submit'])->name('submit');
    Route::get('/attendance/{sheet}/pdf', [PiPortalController::class, 'pdf'])->name('pdf');
    Route::post('/attendance/{sheet}/signed', [PiPortalController::class, 'uploadSigned'])->name('signed');
    Route::get('/attendance/{sheet}/signed', [PiPortalController::class, 'signed'])->name('signed.show');
    Route::get('/bills', [PiPortalController::class, 'bills'])->name('bills');
    Route::get('/bills/{invoice}/pdf', [PiPortalController::class, 'billPdf'])->name('bills.pdf');
});

// Agency staff
Route::middleware(['auth', 'active', 'role:admin,accounts,supervisor', \App\Http\Middleware\GuardAgencyInput::class])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('month-tracker', [\App\Http\Controllers\MonthTrackerController::class, 'index'])->name('month-tracker.index');   // owner, 7 Dec 2026
    Route::get('month-check', [\App\Http\Controllers\MonthCheckController::class, 'index'])->name('month-check.index');
    Route::get('client-desk', [\App\Http\Controllers\ClientDeskController::class, 'show'])->name('client-desk.show');   // owner, 9 Dec 2026   // owner, 7 Dec 2026
    // Pin-month bar (owner, 7 Dec 2026)
    Route::post('pinned-month', [\App\Http\Controllers\PinnedMonthController::class, 'pin'])->name('pinned-month');
    Route::get('month-bar/statuses', [\App\Http\Controllers\PinnedMonthController::class, 'statuses'])->name('month-bar.statuses');
    Route::get('month-bar/panel', [\App\Http\Controllers\PinnedMonthController::class, 'panel'])->name('month-bar.panel');

    // Activity log (Super Admin)
    Route::get('activity', [\App\Http\Controllers\ActivityLogController::class, 'index'])->name('activity.index');
    Route::get('backups', [\App\Http\Controllers\BackupStatusController::class, 'index'])->name('backups.index');   // developer only (owner, 26 Nov 2026)
    Route::post('backups/request', [\App\Http\Controllers\BackupStatusController::class, 'request'])->middleware('throttle:6,10')->name('backups.request');   // Take backup now (owner, 7 Dec 2026)
    Route::get('activity/export', [\App\Http\Controllers\ActivityLogController::class, 'export'])->middleware('throttle:20,1')->name('activity.export');

    // Users (Admin)
    Route::get('client-logins', [\App\Http\Controllers\ClientLoginController::class, 'index'])->name('client-logins.index');
    Route::get('client-logins/create', [\App\Http\Controllers\ClientLoginController::class, 'create'])->name('client-logins.create');
    Route::post('client-logins', [\App\Http\Controllers\ClientLoginController::class, 'store'])->middleware('throttle:20,1')->name('client-logins.store');
    Route::get('client-logins/{login}/edit', [\App\Http\Controllers\ClientLoginController::class, 'edit'])->whereNumber('login')->name('client-logins.edit');
    Route::put('client-logins/{login}', [\App\Http\Controllers\ClientLoginController::class, 'update'])->whereNumber('login')->middleware('throttle:20,1')->name('client-logins.update');
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');

    // Masters
    Route::resource('agencies', AgencyController::class)->except(['show', 'destroy']);
    Route::get('agencies/{agency}/logo', [AgencyController::class, 'logo'])->name('agencies.logo');
    Route::get('reports/post-wise', [\App\Http\Controllers\ReportController::class, 'postWise'])->name('reports.post-wise');
    Route::get('reports/post-wise/pdf', [\App\Http\Controllers\ReportController::class, 'postWisePdf'])->name('reports.post-wise.pdf');
    Route::post('contracts/{contract}/setup', [GemContractController::class, 'setup'])->name('contracts.setup');
    Route::get('clients/merge', [\App\Http\Controllers\ClientMergeController::class, 'show'])->name('clients.merge');
    Route::post('clients/merge', [\App\Http\Controllers\ClientMergeController::class, 'store'])->name('clients.merge.store');
    Route::resource('clients', ClientController::class)->except(['show', 'destroy']);
    Route::get('contracts/export', [GemContractController::class, 'export'])->middleware('throttle:20,1')->name('contracts.export');
    Route::resource('contracts', GemContractController::class)->except(['destroy']);
    Route::resource('incharges', \App\Http\Controllers\ProjectInchargeController::class)->except(['show', 'destroy']);
    Route::get('staff', [\App\Http\Controllers\StaffController::class, 'index'])->name('staff.index');
    Route::get('staff/payments', [\App\Http\Controllers\StaffController::class, 'payments'])->name('staff.payments');   // owner, 7 Dec 2026
    Route::post('contracts/{contract}/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::post('delete-mode', function (\Illuminate\Http\Request $request) {
        \Illuminate\Support\Facades\Gate::authorize('delete-masters');
        $request->session()->put('delete_mode', ! \App\Support\DeleteMode::on());

        return back()->with('status', \App\Support\DeleteMode::on() ? 'Delete options shown. Switch them off when you are done.' : 'Delete options hidden.');
    })->name('delete-mode');
    Route::delete('agencies/{agency}', [AgencyController::class, 'destroy'])->name('agencies.destroy');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');
    Route::delete('contracts/{contract}', [GemContractController::class, 'destroy'])->name('contracts.destroy');
    Route::delete('incharges/{incharge}', [\App\Http\Controllers\ProjectInchargeController::class, 'destroy'])->name('incharges.destroy');
    Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::post('projects/{project}/move', [ProjectController::class, 'move'])->name('projects.move');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::get('posts', [PostController::class, 'index'])->name('posts.index');
    Route::get('replacements', [\App\Http\Controllers\PostReplacementController::class, 'index'])->middleware('throttle:60,1')->name('replacements.index');
    Route::get('posts/{post}/history', [PostController::class, 'history'])->name('posts.history');
    Route::post('posts/{post}/fill', [\App\Http\Controllers\PostReplacementController::class, 'fill'])->middleware('throttle:30,1')->name('posts.fill');
    Route::post('posts/{post}/replace', [\App\Http\Controllers\PostReplacementController::class, 'store'])->middleware('throttle:30,1')->name('posts.replace');
    Route::post('posts/quick', [PostController::class, 'quickStore'])->name('posts.quick');
    Route::post('projects/{project}/posts', [PostController::class, 'store'])->name('posts.store');
    Route::put('posts/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::delete('posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');

    Route::resource('employees', EmployeeController::class)->except(['destroy']);
    Route::post('employees/{employee}/send-for-approval', [EmployeeController::class, 'sendForApproval'])->name('employees.send-for-approval');
    Route::patch('employees/{employee}/statutory', [EmployeeController::class, 'statutory'])->name('employees.statutory');
    Route::post('employees/{employee}/account-number', [EmployeeController::class, 'accountNumber'])->name('employees.account-number');
    Route::patch('employees/{employee}/pay-by-neft', [EmployeeController::class, 'payByNeft'])->name('employees.pay-by-neft');
    Route::patch('employees/{employee}/pay-by-hand', [EmployeeController::class, 'payByHand'])->name('employees.pay-by-hand');   // owner, 21 Dec 2026
    Route::patch('employees/{employee}/admin-charges', [EmployeeController::class, 'adminCharges'])->name('employees.admin-charges');   // Bank Letter row
    // Leave from / to with the rejoining date (owner, 20 Dec 2026)
    Route::post('employees/{employee}/leaves', [\App\Http\Controllers\EmployeeLeaveController::class, 'store'])->name('employees.leaves.store');
    Route::patch('employee-leaves/{leave}/rejoin', [\App\Http\Controllers\EmployeeLeaveController::class, 'rejoin'])->name('employee-leaves.rejoin');
    Route::delete('employee-leaves/{leave}', [\App\Http\Controllers\EmployeeLeaveController::class, 'destroy'])->name('employee-leaves.destroy');
    Route::get('employees/{employee}/appointment-letter', [EmployeeController::class, 'appointmentLetter'])->name('employees.appointment-letter');
    Route::post('employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->name('employees.documents.store');
    Route::get('documents/{document}', [EmployeeDocumentController::class, 'show'])->name('documents.show');
    Route::delete('documents/{document}', [EmployeeDocumentController::class, 'destroy'])->name('documents.destroy');

    // Attendance
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('attendance', [AttendanceController::class, 'open'])->name('attendance.open');
    Route::get('attendance/{sheet}', [AttendanceController::class, 'show'])->name('attendance.show');
    Route::put('attendance/{sheet}', [AttendanceController::class, 'update'])->name('attendance.update');
    Route::post('attendance/{sheet}/lock', [AttendanceController::class, 'lock'])->name('attendance.lock');
    Route::post('attendance/{sheet}/unlock', [AttendanceController::class, 'unlock'])->name('attendance.unlock');
    Route::post('attendance/{sheet}/reset', [AttendanceController::class, 'reset'])->name('attendance.reset');
    Route::get('attendance/{sheet}/salary-payouts', [AttendanceController::class, 'payouts'])->name('attendance.payouts');
    // Z Plus pay rules per work order and monthly extras / recovery per project (owner, 9 Dec 2026)
    Route::get('attendance/{sheet}/extras', [\App\Http\Controllers\WageExtraController::class, 'edit'])->name('attendance.extras');
    Route::put('attendance/{sheet}/extras', [\App\Http\Controllers\WageExtraController::class, 'update'])->name('attendance.extras.update');
    Route::get('contracts/{contract}/pay-rules', [\App\Http\Controllers\WageRuleController::class, 'edit'])->name('contracts.pay-rule');
    Route::put('contracts/{contract}/pay-rules', [\App\Http\Controllers\WageRuleController::class, 'update'])->name('contracts.pay-rule.update');
    Route::delete('contracts/{contract}/pay-rules', [\App\Http\Controllers\WageRuleController::class, 'destroy'])->name('contracts.pay-rule.destroy');
    Route::get('attendance/{sheet}/bank-letter', [AttendanceController::class, 'bankLetter'])->name('attendance.bank-letter');
    Route::get('bank-letters', [\App\Http\Controllers\BankLetterController::class, 'index'])->name('bank-letters.index');
    Route::get('bank-letters/pdf', [\App\Http\Controllers\BankLetterController::class, 'pdf'])->name('bank-letters.pdf');
    Route::get('bank-letters/excel', [\App\Http\Controllers\BankLetterController::class, 'excel'])->middleware('throttle:20,1')->name('bank-letters.excel');
    Route::get('bank-letters/neft-excel', [\App\Http\Controllers\BankLetterController::class, 'neftExcel'])->middleware('throttle:20,1')->name('bank-letters.neft-excel');
    Route::get('bank-letters/dcr-excel', [\App\Http\Controllers\BankLetterController::class, 'dcrExcel'])->middleware('throttle:20,1')->name('bank-letters.dcr-excel');
    Route::get('bank-letters/neft-pdf', [\App\Http\Controllers\BankLetterController::class, 'neftPdf'])->middleware('throttle:20,1')->name('bank-letters.neft-pdf');
    Route::get('month-documents.zip', [\App\Http\Controllers\SignedDocumentController::class, 'zip'])->middleware('throttle:20,1')->name('month-documents.zip');
    Route::post('invoices/{invoice}/signed', [\App\Http\Controllers\SignedDocumentController::class, 'storeForInvoice'])->name('invoices.signed');
    Route::post('tax-invoices/{taxInvoice}/signed', [\App\Http\Controllers\SignedDocumentController::class, 'storeForTaxInvoice'])->name('tax-invoices.signed');
    Route::post('salary-payments', [\App\Http\Controllers\SalaryPaymentController::class, 'store'])->name('salary-payments.store');
    Route::post('salary-payments/{salaryPayment}/reopen', [\App\Http\Controllers\SalaryPaymentController::class, 'reopen'])->name('salary-payments.reopen');
    Route::get('salary-payments/{salaryPayment}/proof', [\App\Http\Controllers\SalaryPaymentController::class, 'proof'])->name('salary-payments.proof');
    Route::post('bank-letters/signed', [\App\Http\Controllers\SignedDocumentController::class, 'storeForBankLetter'])->name('bank-letters.signed');
    Route::post('invoices/{invoice}/email', [\App\Http\Controllers\AgencyEmailController::class, 'invoice'])->middleware('throttle:10,1')->name('invoices.email');
    Route::post('tax-invoices/{taxInvoice}/email', [\App\Http\Controllers\AgencyEmailController::class, 'taxInvoice'])->middleware('throttle:10,1')->name('tax-invoices.email');
    Route::post('contracts/{contract}/import', [\App\Http\Controllers\ContractImportController::class, 'upload'])->middleware('throttle:20,1')->name('contracts.import');
    Route::get('contracts/{contract}/import', [\App\Http\Controllers\ContractImportController::class, 'show'])->name('contracts.import.show');
    Route::post('contracts/{contract}/import/save', [\App\Http\Controllers\ContractImportController::class, 'store'])->name('contracts.import.store');
    Route::post('contracts/{contract}/papers', [\App\Http\Controllers\MonthlyPaperController::class, 'store'])->name('papers.store');
    Route::get('papers/{paper}', [\App\Http\Controllers\MonthlyPaperController::class, 'show'])->name('papers.show');
    Route::delete('papers/{paper}', [\App\Http\Controllers\MonthlyPaperController::class, 'destroy'])->name('papers.destroy');
    Route::get('contracts/{contract}/bill-pack', [\App\Http\Controllers\MonthlyPaperController::class, 'pack'])->middleware('throttle:20,1')->name('contracts.bill-pack');
    Route::get('contracts/{contract}/logbook', [\App\Http\Controllers\MonthlyPaperController::class, 'logbook'])->name('contracts.logbook');
    Route::get('contracts/{contract}/feedback-form', [\App\Http\Controllers\MonthlyPaperController::class, 'feedbackForm'])->name('contracts.feedback-form');
    Route::get('approvals', [\App\Http\Controllers\ApprovalController::class, 'index'])->name('approvals.index');
    Route::post('approvals/{approval}/approve', [\App\Http\Controllers\ApprovalController::class, 'approve'])->name('approvals.approve');
    Route::post('approvals/{approval}/return', [\App\Http\Controllers\ApprovalController::class, 'returnBack'])->name('approvals.return');
    Route::post('approvals/{approval}/pull-back', [\App\Http\Controllers\ApprovalController::class, 'pullBack'])->name('approvals.pull-back');
    Route::post('attendance/{sheet}/send-for-approval', [\App\Http\Controllers\ApprovalController::class, 'sendAttendance'])->name('approvals.send.attendance');
    Route::post('invoices/{invoice}/send-for-approval', [\App\Http\Controllers\ApprovalController::class, 'sendInvoice'])->name('approvals.send.invoice');
    Route::post('tax-invoices/{taxInvoice}/send-for-approval', [\App\Http\Controllers\ApprovalController::class, 'sendTaxInvoice'])->name('approvals.send.tax-invoice');
    Route::post('bank-letters/send-for-approval', [\App\Http\Controllers\ApprovalController::class, 'sendPayout'])->name('approvals.send.payout');
    Route::get('signed-documents/{signedDocument}', [\App\Http\Controllers\SignedDocumentController::class, 'show'])->name('signed-documents.show');
    Route::get('attendance/{sheet}/certificate', [AttendanceController::class, 'certificate'])->name('attendance.certificate');
    Route::get('attendance/{sheet}/scan', [AttendanceController::class, 'scan'])->name('attendance.scan');
    Route::get('attendance/{sheet}/submitted-pdf', [AttendanceController::class, 'submittedPdf'])->name('attendance.submitted-pdf');

    // Billing
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('invoices/{invoice}/status', [InvoiceController::class, 'status'])->name('invoices.status');
    Route::post('invoices/{invoice}/undo-submit', [InvoiceController::class, 'undoSubmit'])->name('invoices.undo-submit');
    Route::post('invoices/{invoice}/add-to-tax-invoice', [InvoiceController::class, 'addToTaxInvoice'])->name('invoices.add-to-tax');
    Route::post('submission-date', [InvoiceController::class, 'submissionDate'])->name('submission-date');
    Route::post('invoices/{invoice}/number', [InvoiceController::class, 'renumber'])->name('invoices.number');
    Route::post('invoices/{invoice}/recalculate', [InvoiceController::class, 'recalculate'])->name('invoices.recalculate');
    Route::post('invoices-recalculate-outdated', [InvoiceController::class, 'recalculateOutdated'])->name('invoices.recalculate-outdated');
    Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::get('invoices/{invoice}/excel', [InvoiceController::class, 'excel'])->name('invoices.excel');
    Route::get('invoices/{invoice}/covering-letter', [InvoiceController::class, 'coveringLetter'])->name('invoices.covering-letter');
    // Direct bills of Z Plus work orders with pay rules (owner, 9 Dec 2026): lines added by hand, period and reference.
    Route::post('invoices/{invoice}/extra-lines', [\App\Http\Controllers\DirectBillController::class, 'storeLine'])->name('invoices.extra-lines.store');
    Route::delete('invoices/{invoice}/extra-lines/{line}', [\App\Http\Controllers\DirectBillController::class, 'destroyLine'])->name('invoices.extra-lines.destroy');
    Route::put('invoices/{invoice}/bill-details', [\App\Http\Controllers\DirectBillController::class, 'details'])->name('invoices.bill-details');

    // Month bill: an agency's month in one sheet, one row per work order (internal summary, owner 22 Nov 2026)
    Route::get('month-bill', [\App\Http\Controllers\MonthBillController::class, 'show'])->name('month-bill.show');
    Route::get('month-bill/pdf', [\App\Http\Controllers\MonthBillController::class, 'pdf'])->name('month-bill.pdf');
    Route::get('month-bill/sub-bills', [\App\Http\Controllers\MonthBillController::class, 'subBills'])->name('month-bill.sub-bills');
    Route::get('month-bill/consolidated-tax-invoice', [\App\Http\Controllers\MonthBillController::class, 'consolidated'])->name('month-bill.consolidated');

    // Payments received from the client: receipts split over sub-bills with TDS / GST TDS (owner, 22 Nov 2026)
    Route::get('payments', [\App\Http\Controllers\PaymentReceiptController::class, 'index'])->name('payments.index');
    Route::get('payments/create', [\App\Http\Controllers\PaymentReceiptController::class, 'create'])->name('payments.create');
    Route::post('payments', [\App\Http\Controllers\PaymentReceiptController::class, 'store'])->name('payments.store');
    Route::get('payments/export/{tab}.{format}', [\App\Http\Controllers\PaymentReceiptController::class, 'export'])->name('payments.export');
    Route::get('payments/{receipt}', [\App\Http\Controllers\PaymentReceiptController::class, 'show'])->name('payments.show');
    Route::get('payments/{receipt}/edit', [\App\Http\Controllers\PaymentReceiptController::class, 'edit'])->name('payments.edit');
    Route::put('payments/{receipt}', [\App\Http\Controllers\PaymentReceiptController::class, 'update'])->name('payments.update');
    Route::post('payments/{receipt}/approve', [\App\Http\Controllers\PaymentReceiptController::class, 'approve'])->name('payments.approve');
    Route::post('payments/{receipt}/return', [\App\Http\Controllers\PaymentReceiptController::class, 'sendBack'])->name('payments.return');
    Route::post('payments/{receipt}/pull-back', [\App\Http\Controllers\PaymentReceiptController::class, 'pullBack'])->name('payments.pull-back');
    Route::post('payments/{receipt}/checks', [\App\Http\Controllers\PaymentReceiptController::class, 'checks'])->name('payments.checks');
    Route::delete('payments/{receipt}', [\App\Http\Controllers\PaymentReceiptController::class, 'destroy'])->name('payments.destroy');
    Route::get('payments/{receipt}/advice', [\App\Http\Controllers\PaymentReceiptController::class, 'advice'])->name('payments.advice');

    // Post-wise summary of sub-bills for GeM returns: work order → sub-bill → post (owner, 22 Nov 2026)
    Route::get('post-summary', [\App\Http\Controllers\PostSummaryController::class, 'show'])->name('post-summary.show');
    Route::get('post-summary/pdf', [\App\Http\Controllers\PostSummaryController::class, 'pdf'])->name('post-summary.pdf');
    Route::get('post-summary/excel', [\App\Http\Controllers\PostSummaryController::class, 'excel'])->name('post-summary.excel');

    // Statutory deductions: EPF / ESIC / TDS reports per agency + month, all or one work order / project (owner, 3 Dec 2026)
    Route::get('statutory', [\App\Http\Controllers\StatutoryReportController::class, 'show'])->name('statutory.show');
    Route::get('statutory/{kind}/pdf', [\App\Http\Controllers\StatutoryReportController::class, 'pdf'])->whereIn('kind', ['epf', 'esic', 'tds'])->name('statutory.pdf');
    Route::get('statutory/{kind}/excel', [\App\Http\Controllers\StatutoryReportController::class, 'excel'])->whereIn('kind', ['epf', 'esic', 'tds'])->name('statutory.excel');
    Route::get('wage-register', [\App\Http\Controllers\WageRegisterController::class, 'show'])->name('wage-register.show');
    Route::get('wage-register/pdf', [\App\Http\Controllers\WageRegisterController::class, 'pdf'])->name('wage-register.pdf');
    Route::get('wage-register/slips', [\App\Http\Controllers\WageRegisterController::class, 'slips'])->name('wage-register.slips');
    Route::get('wage-register/excel', [\App\Http\Controllers\WageRegisterController::class, 'excel'])->name('wage-register.excel');

    // Tax invoices (combine a client's sub-bills for a month)
    Route::get('tax-invoices', [TaxInvoiceController::class, 'index'])->name('tax-invoices.index');
    Route::get('tax-invoices/create', [TaxInvoiceController::class, 'create'])->name('tax-invoices.create');
    Route::post('tax-invoices', [TaxInvoiceController::class, 'store'])->name('tax-invoices.store');
    Route::get('tax-invoices/{taxInvoice}', [TaxInvoiceController::class, 'show'])->name('tax-invoices.show');
    Route::post('tax-invoices/{taxInvoice}/status', [TaxInvoiceController::class, 'status'])->name('tax-invoices.status');
    Route::post('tax-invoices/{taxInvoice}/undo-submit', [TaxInvoiceController::class, 'undoSubmit'])->name('tax-invoices.undo-submit');
    Route::post('tax-invoices/{taxInvoice}/number', [TaxInvoiceController::class, 'renumber'])->name('tax-invoices.number');
    Route::post('tax-invoices/{taxInvoice}/recalculate', [TaxInvoiceController::class, 'recalculate'])->name('tax-invoices.recalculate');
    Route::delete('tax-invoices/{taxInvoice}', [TaxInvoiceController::class, 'destroy'])->name('tax-invoices.destroy');
    Route::get('tax-invoices/{taxInvoice}/pdf', [TaxInvoiceController::class, 'pdf'])->name('tax-invoices.pdf');
    Route::get('tax-invoices/{taxInvoice}/excel', [TaxInvoiceController::class, 'excel'])->name('tax-invoices.excel');
    Route::get('tax-invoices/{taxInvoice}/payment-status', [TaxInvoiceController::class, 'paymentStatus'])->name('tax-invoices.payment-status');
    Route::get('tax-invoices/{taxInvoice}/forwarding-letter', [TaxInvoiceController::class, 'forwardingLetter'])->name('tax-invoices.forwarding-letter');

    // Master data from Excel templates
    Route::get('data-upload', [\App\Http\Controllers\MasterImportController::class, 'index'])->name('master-import.index');
    Route::get('data-upload/{type}/template', [\App\Http\Controllers\MasterImportController::class, 'template'])->name('master-import.template');
    Route::post('data-upload/{type}/check', [\App\Http\Controllers\MasterImportController::class, 'preview'])->middleware('throttle:20,1')->name('master-import.preview');
    Route::post('data-upload/{type}/save', [\App\Http\Controllers\MasterImportController::class, 'commit'])->name('master-import.commit');

    // Excel import
    Route::get('import', [ImportController::class, 'create'])->name('import.create');
    Route::post('import/preview', [ImportController::class, 'preview'])->middleware('throttle:20,1')->name('import.preview');
    Route::post('import/commit', [ImportController::class, 'commit'])->name('import.commit');
});
