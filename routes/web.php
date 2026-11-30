<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\QrPdfController;
use App\Livewire\Admin\Establishments;
use App\Livewire\Auth\Login;
use App\Livewire\Client\Menu;
use App\Livewire\Client\Orders as ClientOrders;
use App\Livewire\Kitchen\Board as KitchenBoard;
use App\Livewire\Manager\Dashboard;
use App\Livewire\Manager\MenuEditor;
use App\Livewire\Manager\OpeningHours;
use App\Livewire\Manager\PaymentMethods;
use App\Livewire\Manager\ServiceDay;
use App\Livewire\Manager\Settings;
use App\Livewire\Manager\Staff;
use App\Livewire\Manager\Tables;
use App\Livewire\Waiter\Board as WaiterBoard;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Client : aucun compte, identifié par le QR code de sa place.
Route::livewire('/t/{token}', Menu::class)->name('client.menu');
Route::livewire('/t/{token}/commandes', ClientOrders::class)->name('client.orders');

// Personnel
Route::livewire('/connexion', Login::class)->middleware('guest')->name('login');
Route::livewire('/connexion/{slug}', Login::class)->middleware('guest')->name('login.establishment');
Route::post('/deconnexion', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::livewire('/serveur', WaiterBoard::class)->middleware('role:waiter,manager')->name('waiter.board');
    Route::livewire('/cuisine', KitchenBoard::class)->middleware('role:kitchen,manager')->name('kitchen.board');

    Route::middleware('role:manager')->prefix('gerant')->name('manager.')->group(function () {
        Route::livewire('/', Dashboard::class)->name('dashboard');
        Route::livewire('/menu', MenuEditor::class)->name('menu');
        Route::livewire('/tables', Tables::class)->name('tables');
        Route::get('/tables/qr-codes.pdf', QrPdfController::class)->name('tables.pdf');
        Route::livewire('/paiements', PaymentMethods::class)->name('payments');
        Route::livewire('/personnel', Staff::class)->name('staff');
        Route::livewire('/service', ServiceDay::class)->name('service');
        Route::livewire('/horaires', OpeningHours::class)->name('hours');
        Route::livewire('/reglages', Settings::class)->name('settings');
    });

    Route::livewire('/admin', Establishments::class)->middleware('role:super_admin')->name('admin.establishments');
});
