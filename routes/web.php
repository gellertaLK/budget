<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BankConnectionController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransactionPartsController;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Facades\Route;

// Resolved through the visibility scope, so a member gets the same 404 for a row she may not see as for a missing one.
Route::bind('transaction', fn (string $id) => Transaction::query()->visibleTo(request()->user())->where('public_id', $id)->firstOrFail());
Route::bind('account', fn (string $id) => Account::query()->visibleTo(request()->user())->where('public_id', $id)->firstOrFail());

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/transactions');

    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::patch('transactions/{transaction}/hidden', [TransactionController::class, 'hide'])->whereUuid('transaction')->name('transactions.hide');
    Route::put('transactions/{transaction}/parts', [TransactionPartsController::class, 'update'])->whereUuid('transaction')->name('transactions.parts.update');

    Route::get('banks', [BankConnectionController::class, 'index'])->name('banks.index');
    Route::post('banks', [BankConnectionController::class, 'store'])->name('banks.store');
    Route::get('bank/callback', [BankConnectionController::class, 'callback'])->name('banks.callback');
    Route::patch('accounts/{account}', [AccountController::class, 'update'])->whereUuid('account')->name('accounts.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
