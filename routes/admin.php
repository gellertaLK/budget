<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\RuleController;
use App\Http\Controllers\Admin\StatementImportController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::patch('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');

    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    Route::patch('categories/{category}/move', [CategoryController::class, 'move'])->name('categories.move');

    Route::get('rules', [RuleController::class, 'index'])->name('rules.index');
    Route::get('rules/create', [RuleController::class, 'create'])->name('rules.create');
    Route::post('rules', [RuleController::class, 'store'])->name('rules.store');
    Route::get('rules/{rule}/edit', [RuleController::class, 'edit'])->whereNumber('rule')->name('rules.edit');
    Route::put('rules/{rule}', [RuleController::class, 'update'])->whereNumber('rule')->name('rules.update');
    Route::delete('rules/{rule}', [RuleController::class, 'destroy'])->whereNumber('rule')->name('rules.destroy');
    Route::patch('rules/{rule}/move', [RuleController::class, 'move'])->whereNumber('rule')->name('rules.move');

    Route::get('accounts/{account}/statements', [StatementImportController::class, 'create'])->whereUuid('account')->name('statements.create');
    Route::get('accounts/{account}/statements/preview', [StatementImportController::class, 'previewRedirect'])->whereUuid('account')->name('statements.preview.show');
    Route::post('accounts/{account}/statements/preview', [StatementImportController::class, 'preview'])->whereUuid('account')->name('statements.preview');
    Route::post('accounts/{account}/statements', [StatementImportController::class, 'store'])->whereUuid('account')->name('statements.store');
});
