<?php

namespace Tests\Feature\Admin;

use App\Enums\TransactionSource;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CibStatementFixture;
use Tests\TestCase;

class StatementImportAdminTest extends TestCase
{
    use RefreshDatabase;

    private const IBAN = 'HU12 3456 7890 1234 5678 9012 3456';

    private const SHOP = ['11773016-12345678', 'Minta Bolt Kft.', 'Kozlemeny: rendeles 42'];

    private function cibAccount(User $user, string $bank = 'CIB Bank Zrt.'): Account
    {
        $connection = BankConnection::factory()->for($user)->create(['aspsp_name' => $bank]);

        return Account::factory()->create([
            'user_id' => $user->id,
            'bank_connection_id' => $connection->id,
            'iban' => str_replace(' ', '', self::IBAN),
            'name' => 'CIB fo',
        ]);
    }

    private function pdf(string $name = 'kivonat.pdf'): UploadedFile
    {
        $contents = CibStatementFixture::new(self::IBAN, '2026-09-01', '2026-09-30', 10000000)
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -1234500, self::SHOP)
            ->item('2026-09-20', '2026-09-20', 'Kimeno azonnali utalas; IA26092000002', -300000, self::SHOP)
            ->pdf();

        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    public function test_guest_is_sent_to_login(): void
    {
        $account = $this->cibAccount(User::factory()->admin()->create());

        $this->get(route('admin.statements.create', $account->public_id))->assertRedirect(route('login'));
    }

    public function test_member_is_forbidden(): void
    {
        $member = User::factory()->create();
        $account = $this->cibAccount($member);

        $this->actingAs($member)->get(route('admin.statements.create', $account->public_id))->assertForbidden();
        $this->actingAs($member)->post(route('admin.statements.store', $account->public_id), ['files' => [$this->pdf()]])->assertForbidden();
    }

    public function test_non_cib_account_is_not_found(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin, 'Teszt Bank');

        $this->actingAs($admin)->get(route('admin.statements.create', $account->public_id))->assertNotFound();
        $this->actingAs($admin)->post(route('admin.statements.preview', $account->public_id), ['files' => [$this->pdf()]])->assertNotFound();
    }

    public function test_create_renders_the_empty_page(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin, 'Cib bank');

        $this->actingAs($admin)->get(route('admin.statements.create', $account->public_id))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/statements/import')
                ->where('account', ['public_id' => $account->public_id, 'name' => 'CIB fo'])
                ->where('report', null));
    }

    public function test_preview_reports_the_numbers_and_stores_nothing(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin);

        $this->actingAs($admin)->post(route('admin.statements.preview', $account->public_id), ['files' => [$this->pdf()]])
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/statements/import')
                ->where('report.totals', ['to_import' => 2, 'from_bank' => 0, 'already_loaded' => 0])
                ->where('report.files.0.index', 0)
                ->where('report.files.0.error', null)
                ->where('report.files.0.period_from', '2026-09-01')
                ->where('report.files.0.period_to', '2026-09-30')
                ->where('report.files.0.to_import', 2));

        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_store_imports_and_redirects_with_a_toast(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin);

        $this->actingAs($admin)->post(route('admin.statements.store', $account->public_id), ['files' => [$this->pdf()]])
            ->assertRedirect(route('banks.index'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '2 tétel betöltve.']);

        $this->assertSame(2, Transaction::query()->where('account_id', $account->id)->where('source', TransactionSource::File)->count());
    }

    public function test_store_with_a_statement_for_another_account_flashes_the_error(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin);
        $account->update(['iban' => 'HU99111122223333444455556666']);

        $this->actingAs($admin)->from(route('admin.statements.create', $account->public_id))
            ->post(route('admin.statements.store', $account->public_id), ['files' => [$this->pdf()]])
            ->assertRedirect(route('admin.statements.create', $account->public_id))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Javítsd vagy vedd ki a hibás fájlt.']);

        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_a_failed_import_after_a_preview_returns_to_the_upload_page(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin);
        $account->update(['iban' => 'HU99111122223333444455556666']);

        $this->actingAs($admin)->from(route('admin.statements.preview', $account->public_id))
            ->post(route('admin.statements.store', $account->public_id), ['files' => [$this->pdf()]])
            ->assertRedirect(route('admin.statements.create', $account->public_id))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Javítsd vagy vedd ki a hibás fájlt.']);
    }

    public function test_get_on_the_preview_url_redirects_to_the_upload_page(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin);

        $this->actingAs($admin)->get(route('admin.statements.preview.show', $account->public_id))
            ->assertRedirect(route('admin.statements.create', $account->public_id));
    }

    public function test_unexpected_failure_gets_a_generic_toast_and_a_class_only_log(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin);
        // The import is final and cannot be mocked, so hook the transactions query it runs; a failing query inside it stands in for any unexpected error.
        DB::listen(function ($query): void {
            if (str_contains($query->sql, '"transactions"')) {
                throw new \RuntimeException('secret statement text');
            }
        });
        Log::shouldReceive('warning')->once()->with('Statement import failed', ['exception' => \RuntimeException::class]);

        $this->actingAs($admin)->from(route('admin.statements.create', $account->public_id))
            ->post(route('admin.statements.preview', $account->public_id), ['files' => [$this->pdf()]])
            ->assertRedirect(route('admin.statements.create', $account->public_id))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'A kivonat feldolgozása nem sikerült.']);
    }

    public function test_a_non_pdf_upload_is_a_validation_error(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin);

        $this->actingAs($admin)->post(route('admin.statements.preview', $account->public_id), [
            'files' => [UploadedFile::fake()->create('kivonat.txt', 1, 'text/plain')],
        ])->assertSessionHasErrors('files.0');

        $this->actingAs($admin)->post(route('admin.statements.preview', $account->public_id), [])->assertSessionHasErrors('files');
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_files_together_over_20_mb_are_refused(): void
    {
        $admin = User::factory()->admin()->create();
        $account = $this->cibAccount($admin);
        $files = array_map(fn (string $name) => UploadedFile::fake()->create($name, 9000, 'application/pdf'), ['a.pdf', 'b.pdf', 'c.pdf']);

        $this->actingAs($admin)->post(route('admin.statements.preview', $account->public_id), ['files' => $files])
            ->assertSessionHasErrors(['files' => 'A fájlok együtt legfeljebb 20 MB-osak lehetnek.']);
    }

    public function test_banks_page_flags_only_the_admins_cib_account(): void
    {
        Http::fake();
        $admin = User::factory()->admin()->create();
        $cib = $this->cibAccount($admin);
        $other = BankConnection::factory()->for($admin)->create(['aspsp_name' => 'Teszt Bank']);
        Account::factory()->create(['user_id' => $admin->id, 'bank_connection_id' => $other->id]);

        $this->actingAs($admin)->get(route('banks.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('connections.0.aspsp_name', 'CIB Bank Zrt.')
                ->where('connections.0.accounts.0.public_id', $cib->public_id)
                ->where('connections.0.accounts.0.can_import_statement', true)
                ->where('connections.1.accounts.0.can_import_statement', false));

        $member = User::factory()->create();
        $this->cibAccount($member);

        $this->actingAs($member)->get(route('banks.index'))
            ->assertInertia(fn (Assert $page) => $page->where('connections.0.accounts.0.can_import_statement', false));
    }
}
