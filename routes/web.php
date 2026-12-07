<?php

use App\Filament\Pages\ConnectionsPage;
use App\Http\Controllers\Agenda\BookingController;
use App\Http\Controllers\Auth\SingleSignOnController;
use App\Http\Controllers\CentralController;
use App\Http\Controllers\CompanyExportController;
use App\Http\Controllers\ConnectionsController;
use App\Http\Controllers\Field\CustomerPortalController;
use App\Http\Controllers\Field\OrderReportController;
use App\Http\Controllers\Field\OrderSyncController;
use App\Http\Controllers\Field\QuoteLinkController;
use App\Http\Controllers\Fleet\StationCheckController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LicenseRefreshController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\Pedidos\TicketController;
use App\Http\Controllers\PersonDocumentFileController;
use App\Http\Controllers\PhoneAlertController;
use App\Http\Controllers\Pmoc\EquipmentPublicController;
use App\Http\Controllers\TimeClock\KioskController;
use App\Http\Controllers\TimeClock\PhoneQueueController;
use App\Http\Controllers\TimeClock\ReceiptController;
use App\Http\Controllers\TimeClock\SignController;
use App\Http\Controllers\TrainingRecordController;
use App\Http\Middleware\EnsureLicense;
use App\Http\Middleware\RevalidateMembership;
use Illuminate\Support\Facades\Route;

/*
| The app's own pages (no company in the address): the companies of the person, the sign-in without a company
| and the return from the Core sign-in.
*/
Route::middleware(['central', 'locale'])->group(function (): void {
    Route::get('/entrar', [CentralController::class, 'home'])->name('central.home');
    Route::get('/entrar/ir', [CentralController::class, 'go'])->name('central.go');
    Route::get('/entrar/conta', [SingleSignOnController::class, 'centralLogin'])->name('central.login');
    Route::get('/auth/callback', [SingleSignOnController::class, 'callback'])->name('sso.callback');
});

/*
| A company's address (app.../<company>/...): sign-in through the Core. The screens themselves are the Filament panel.
*/
Route::middleware(['tenant', 'locale'])->group(function (): void {
    Route::get('/auth/login', [SingleSignOnController::class, 'login'])->name('login');
    Route::get('/auth/signed-out', [SingleSignOnController::class, 'signedOut'])->name('sso.signed-out');

    // Frota: page for the fuel station (no login). Few attempts per minute: codes cannot be guessed.
    Route::get('/posto', [StationCheckController::class, 'show'])->name('fleet.station');
    Route::post('/posto', [StationCheckController::class, 'check'])->middleware('throttle:10,1')->name('fleet.station.check');

    // Ponto: the company tablet as a time clock (no login; only a tablet activated by the manager).
    Route::get('/relogio', [KioskController::class, 'show'])->name('timeclock.kiosk');
    Route::post('/relogio/pin', [KioskController::class, 'pin'])->name('timeclock.kiosk.pin');
    Route::post('/relogio/bater', [KioskController::class, 'punch'])->name('timeclock.kiosk.punch');
    Route::post('/relogio/ciente', [KioskController::class, 'acknowledge'])->name('timeclock.kiosk.acknowledge');

    // Ponto: the employee signs the month's time sheet without a login (long random link sent by WhatsApp).
    Route::get('/ponto/espelho/{token}', [SignController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('timeclock.sign');
    Route::get('/ponto/espelho/{token}/pdf', [SignController::class, 'pdf'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('timeclock.sign.pdf');
    Route::post('/ponto/espelho/{token}', [SignController::class, 'answer'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('timeclock.sign.answer');

    // Campo: the report of a done work order for the customer (signed link, no login) and its PDF.
    Route::get('/os/{order}/relatorio', [OrderReportController::class, 'show'])->middleware('signed')->whereNumber('order')->name('field.report');
    Route::post('/os/{order}/relatorio/nota', [OrderReportController::class, 'rate'])->middleware(['signed', 'throttle:10,1'])->whereNumber('order')->name('field.report.rate');
    Route::post('/os/{order}/relatorio/assinar', [OrderReportController::class, 'sign'])->middleware(['signed', 'throttle:10,1'])->whereNumber('order')->name('field.report.sign');
    Route::get('/os/{order}/relatorio/pdf', [OrderReportController::class, 'pdf'])->middleware('signed')->whereNumber('order')->name('field.report.pdf');

    // Campo: "request a quote", the company's public page (linked from its website). Few requests per minute.
    Route::get('/pedir-orcamento', [\App\Http\Controllers\Field\QuoteRequestController::class, 'show'])->middleware('throttle:30,1')->name('field.quote-request');
    Route::post('/pedir-orcamento', [\App\Http\Controllers\Field\QuoteRequestController::class, 'store'])->middleware('throttle:5,10')->name('field.quote-request.store');

    // Campo: the customer's page of a quote (no login; a long random link). Few answers per minute.
    Route::get('/orcamento/{token}', [QuoteLinkController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->name('field.quote');
    Route::post('/orcamento/{token}', [QuoteLinkController::class, 'answer'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('field.quote.answer');

    // Agenda: the company's public booking page and the client's link (confirm, reschedule, cancel). No login; few tries per minute.
    // PMOC: the page of the QR label stuck on the equipment (no login; long random link).
    Route::get('/pmoc/{token}', [EquipmentPublicController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->name('pmoc.public');
    Route::post('/pmoc/{token}', [EquipmentPublicController::class, 'ask'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:5,10')->name('pmoc.public.ask');

    // The end customer's page: quotes, visits, reports and PMOC equipment in one link (CustomerPortal).
    Route::get('/cliente/{token}', [CustomerPortalController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('field.portal');

    Route::get('/agendar', [BookingController::class, 'show'])->name('agenda.booking');
    Route::post('/agendar', [BookingController::class, 'store'])->middleware('throttle:6,1')->name('agenda.booking.store');
    Route::get('/agendar/{token}', [BookingController::class, 'manage'])->where('token', '[A-Za-z0-9]{48}')->name('agenda.manage');
    Route::post('/agendar/{token}', [BookingController::class, 'update'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('agenda.manage.update');

    // Ponto: the phone's queue (punches kept without signal are sent here when it comes back) and the server's clock.
    Route::middleware(['auth', EnsureLicense::class, RevalidateMembership::class])->group(function (): void {
        Route::get('/ponto/hora', [PhoneQueueController::class, 'clock'])->name('timeclock.clock');
        Route::post('/ponto/enviar', [PhoneQueueController::class, 'send'])->middleware('throttle:60,1')->name('timeclock.queue');

        // Alerts on the person's phone (web push): the phone is kept when the person allows it.
        // A part contracted elsewhere shows up when the person comes back to the tab (see license-sync).
        // Sheets of QR labels to print (PMOC equipment and serialized units): each QR opens the item's card.
        Route::get('/etiquetas/pmoc/{plan}', [LabelController::class, 'pmoc'])->whereNumber('plan')->name('labels.pmoc');
        Route::get('/etiquetas/comodato', [LabelController::class, 'units'])->name('labels.units');
        // Pedidos: the kitchen ticket of an order (receipt printers or any printer).
        Route::get('/pedidos/{order}/comanda', TicketController::class)->whereNumber('order')->name('pedidos.ticket');
        // "Download everything" of the company (owner and administrators).
        Route::get('/empresa/exportacao/{file}', CompanyExportController::class)->name('company.export');

        Route::post('/licenca/atualizar', LicenseRefreshController::class)->middleware('throttle:20,1')->name('license.sync');

        Route::post('/avisos/celular', PhoneAlertController::class)->middleware('throttle:20,1')->name('phone-alerts.subscribe');

        // "Your systems now work together": "Got it" / "Do not show again" of the window (ConnectionCatalog).
        Route::post('/sistemas-juntos/ok', [ConnectionsController::class, 'dismiss'])->middleware('throttle:30,1')->name('connections.dismiss');

        // The old address of the "Integrations" page (it was called "Sistemas juntos"): saved links keep working.
        Route::get('/'.ConnectionsPage::OLD_SLUG, fn () => redirect(ConnectionsPage::getUrl()))->name('connections.old');

        // Campo: the pieces of a work order sent by the technician's phone (also later, without signal).
        Route::post('/campo/os/{order}/enviar', OrderSyncController::class)->whereNumber('order')->middleware('throttle:120,1')->name('field.sync');

        // The file of a person's document (driver's license, medical exam...): only for who may see it.
        Route::get('/documentos/{document}/arquivo', PersonDocumentFileController::class)->whereNumber('document')->name('people.documents.file');

        // "Comprovante de cursos" (PDF) of a person: who takes care of the documents, or the person themselves.
        Route::get('/cursos/{person}/comprovante', TrainingRecordController::class)->whereNumber('person')->name('people.trainings.proof');
    });

    // Ponto: receipt of a punch at a signed address (works without a login, e.g. from the QR code on the tablet).
    Route::get('/ponto/comprovante/{punch}', [ReceiptController::class, 'show'])->middleware('signed')->whereNumber('punch')->name('timeclock.receipt');
    Route::get('/ponto/comprovante/{punch}/pdf', [ReceiptController::class, 'pdf'])->middleware('signed')->whereNumber('punch')->name('timeclock.receipt.pdf');
});

// Language switch (works on the app's own pages and inside every company).
Route::get('/idioma/{locale}', LocaleController::class)->name('locale.switch');

// Installable app (icon on the phone home screen).
Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');
Route::get('/manifest-icon.png', [ManifestController::class, 'icon'])->name('manifest.icon');
