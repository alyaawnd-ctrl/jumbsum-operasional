<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BorrowingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\WageController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::middleware(['auth', 'role:owner,admin'])->group(function (): void {
    Route::resource('employees', EmployeeController::class);

    Route::resource('inventory', InventoryController::class)->except(['show']);
    Route::get('/inventory/{inventory}/stock', [InventoryController::class, 'stockForm'])->name('inventory.stock');
    Route::post('/inventory/{inventory}/add-stock', [InventoryController::class, 'addStock'])->name('inventory.add-stock');
    Route::post('/inventory/{inventory}/reduce-stock', [InventoryController::class, 'reduceStock'])->name('inventory.reduce-stock');

    Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::patch('/events/{event}', [EventController::class, 'update']);
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');

    Route::get('/sales/{sale}/edit', [SalesController::class, 'edit'])->name('sales.edit');
    Route::put('/sales/{sale}', [SalesController::class, 'update'])->name('sales.update');
    Route::patch('/sales/{sale}', [SalesController::class, 'update']);
    Route::delete('/sales/{sale}', [SalesController::class, 'destroy'])->name('sales.destroy');

    Route::get('/menus', [MenuController::class, 'index'])->name('menus.index');
    Route::get('/menus/create', [MenuController::class, 'create'])->name('menus.create');
    Route::post('/menus', [MenuController::class, 'store'])->name('menus.store');
    Route::get('/menus/{menu}/edit', [MenuController::class, 'edit'])->name('menus.edit');
    Route::put('/menus/{menu}', [MenuController::class, 'update'])->name('menus.update');
    Route::patch('/menus/{menu}', [MenuController::class, 'update']);
    Route::patch('/menus/{menu}/toggle-status', [MenuController::class, 'toggleStatus'])->name('menus.toggle-status');

    Route::get('/wages/create', [WageController::class, 'create'])->name('wages.create');
    Route::post('/wages', [WageController::class, 'store'])->name('wages.store');
    Route::get('/wages/{wage}/edit', [WageController::class, 'edit'])->name('wages.edit');
    Route::put('/wages/{wage}', [WageController::class, 'update'])->name('wages.update');
    Route::patch('/wages/{wage}', [WageController::class, 'update']);
    Route::delete('/wages/{wage}', [WageController::class, 'destroy'])->name('wages.destroy');
});

Route::middleware(['auth', 'role:admin'])->group(function (): void {
    Route::get('/borrowings/create', [BorrowingController::class, 'create'])->name('borrowings.create');
    Route::post('/borrowings', [BorrowingController::class, 'store'])->name('borrowings.store');
    Route::patch('/borrowings/{borrowing}/verify', [BorrowingController::class, 'verify'])->name('borrowings.verify');
    Route::delete('/borrowings/{borrowing}', [BorrowingController::class, 'destroy'])->name('borrowings.destroy');

    Route::resource('accounts', AccountController::class);
    Route::patch('/accounts/{account}/toggle-status', [AccountController::class, 'toggleStatus'])->name('accounts.toggle-status');
});

Route::middleware(['auth', 'role:karyawan'])->group(function (): void {
    Route::get('/borrowings/{borrowing}/confirm-borrow', [BorrowingController::class, 'confirmBorrowForm'])->name('borrowings.confirm-borrow-form');
    Route::post('/borrowings/{borrowing}/confirm-borrow', [BorrowingController::class, 'confirmBorrow'])->name('borrowings.confirm-borrow');
    Route::get('/borrowings/{borrowing}/return', [BorrowingController::class, 'returnForm'])->name('borrowings.return-form');
    Route::post('/borrowings/{borrowing}/return', [BorrowingController::class, 'submitReturn'])->name('borrowings.submit-return');
});

Route::middleware(['auth', 'role:owner,admin,karyawan'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::get('/sales', [SalesController::class, 'index'])->name('sales.index');
    Route::get('/sales/create', [SalesController::class, 'create'])->name('sales.create');
    Route::post('/sales', [SalesController::class, 'store'])->name('sales.store');
    Route::get('/sales/{sale}', [SalesController::class, 'show'])->name('sales.show');
    Route::get('/wages', [WageController::class, 'index'])->name('wages.index');
    Route::get('/borrowings', [BorrowingController::class, 'index'])->name('borrowings.index');
    Route::get('/borrowings/{borrowing}', [BorrowingController::class, 'show'])->name('borrowings.show');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
