<?php

namespace App\Http\Controllers;

use App\Banking\TransferDetector;
use App\Http\Requests\AccountUpdateRequest;
use App\Models\Account;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AccountController extends Controller
{
    public function update(AccountUpdateRequest $request, Account $account, TransferDetector $detector): RedirectResponse
    {
        DB::transaction(function () use ($request, $account, $detector): void {
            $account->update($request->validated());

            if ($request->has('is_hidden') && $account->is_hidden) {
                $detector->hideLegsPointingAt($account);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Számla mentve.']);

        return back();
    }
}
