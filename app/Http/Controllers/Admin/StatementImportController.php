<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StatementUploadRequest;
use App\Models\Account;
use App\Statements\Cib\CibStatementImport;
use App\Statements\StatementException;
use App\Statements\StatementFileReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StatementImportController extends Controller
{
    public function create(Account $account): Response
    {
        $this->ensureCib($account);

        return $this->page($account, null);
    }

    /** A reload after a preview lands here (the preview URL is POST-only otherwise). */
    public function previewRedirect(Account $account): RedirectResponse
    {
        return to_route('admin.statements.create', $account->public_id);
    }

    public function preview(StatementUploadRequest $request, Account $account, CibStatementImport $import): Response|RedirectResponse
    {
        $this->ensureCib($account);

        try {
            $files = array_map(
                fn (StatementFileReport $report) => $report->toArray(),
                $import->preview($account, $request->paths()),
            );
        } catch (Throwable $e) {
            return $this->failed($account, $e);
        }

        return $this->page($account, [
            'files' => $files,
            'totals' => [
                'to_import' => array_sum(array_column($files, 'to_import')),
                'from_bank' => array_sum(array_column($files, 'from_bank')),
                'already_loaded' => array_sum(array_column($files, 'already_loaded')),
            ],
        ]);
    }

    public function store(StatementUploadRequest $request, Account $account, CibStatementImport $import): RedirectResponse
    {
        $this->ensureCib($account);

        try {
            $imported = $import->import($account, $request->paths());
        } catch (Throwable $e) {
            return $this->failed($account, $e);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$imported} tétel betöltve."]);

        return to_route('banks.index');
    }

    /** @param array<string, mixed>|null $report */
    private function page(Account $account, ?array $report): Response
    {
        return Inertia::render('admin/statements/import', [
            'account' => ['public_id' => $account->public_id, 'name' => $account->name],
            'report' => $report,
        ]);
    }

    private function failed(Account $account, Throwable $e): RedirectResponse
    {
        if ($e instanceof StatementException) {
            $message = $e->getMessage();
        } else {
            // Class name only: the message might carry statement data.
            Log::warning('Statement import failed', ['exception' => $e::class]);
            $message = 'A kivonat feldolgozása nem sikerült.';
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        // Not back(): after a preview the Referer is the POST-only preview URL.
        return to_route('admin.statements.create', $account->public_id);
    }

    private function ensureCib(Account $account): void
    {
        $name = $account->bankConnection?->aspsp_name;

        abort_unless($name !== null && stripos($name, 'CIB') !== false, 404);
    }
}
