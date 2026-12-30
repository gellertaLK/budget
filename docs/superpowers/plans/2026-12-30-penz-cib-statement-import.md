# CIB Statement Import Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The admin uploads CIB monthly PDF statements for the CIB account; the items before the first bank-synced day are imported in the same shape the bank API gives, after a preview with balance and overlap checks.

**Architecture:** poppler `pdftotext -bbox-layout` turns the PDF into positioned words (`PdfText`); a pure parser (`CibStatementParser`) groups them into lines and statement items and verifies the balance chain; a mapper (`CibItemMapper`) turns items into `BankTransactionData` shaped like the Enable Banking CIB data; `CibStatementImport` computes the cutoff, the overlap comparison and the preview, and imports through the existing `TransactionIngestor` with `source = file`, then runs `TransferDetector` and `Categorizer`. A shared cache lock keeps the import and `budget:sync` apart.

**Tech Stack:** Laravel 13, PHP 8.4, Symfony Process, poppler-utils 22 (Debian bookworm), Inertia 3 + React 19 + TS, Postgres 18.

**Spec:** `docs/superpowers/specs/2026-12-30-penz-cib-statement-import-design.md` (CIB details), `docs/superpowers/specs/2026-12-21-penz-design.md` „Régebbi időszak fájlból” (general file-import rules).

## Global Constraints

- **No real bank data** in the repo, tests, fixtures, logs or exception messages. Tests use invented names, amounts, account numbers and references. Never read a real statement; the controller runs the count-only check command on the real files.
- Logs and exception messages carry no statement text: only counts, item positions and class names.
- User-facing text is Hungarian. Toasts via `Inertia::flash('toast', ['type' => 'success'|'error', 'message' => ...])`.
- Amounts are stored as integer minor units (`amount_minor`, `amount_huf_minor`); CIB statements are HUF only.
- The imported item's date (`booked_on`) is the statement's booking date (line 1 of the item), never the value date.
- Uploaded files are never stored: they live only in PHP's request temp files.
- The parser compares every label (`IBAN SZÁM:`, `IDŐSZAK:`, `ÉRTÉKNAP`, `ÖSSZESEN FORGALOM`, …) and every type test through `TextFold::fold`, so ASCII test PDFs (`IDOSZAK:`) parse the same as the real accented ones. `MiniPdf` writes `Str::ascii($text)` (WinAnsi has no `ő`/`ű`).
- Run commands as `cd /f/myProjects/Penz && docker compose exec -T app <cmd>` (Git Bash). The five checks: `php artisan test`, `composer types:check`, `php artisan wayfinder:generate --with-form` + `npm run types:check`, `npm run check`, `npm run test:js`.
- Commit trailer: `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

### Statement geometry (from the masked real statements, poppler 22.12, A4 595×842 pt)

Every word comes as `xMin yMin xMax yMax text`; y grows downward. Lines are 9.0 pt apart.

| What                                                                                                                                                                                                             | x (xMin)                  | Notes                                |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------- | ------------------------------------ |
| Date words `2026.07.13.` (booking date, then value date on the next line)                                                                                                                                        | 17.0                      | ends at 59.2                         |
| Item text (type line, then description lines)                                                                                                                                                                    | 79.4                      |                                      |
| Amount (`-216,00`, `1.234.567,84`)                                                                                                                                                                               | right-aligned, xMax 476.3 | same yMin as the item's first line   |
| Running balance                                                                                                                                                                                                  | right-aligned, xMax 569.8 | same yMin as the item's first line   |
| Column header line 1: `KÖNYVELÉSI/` 17.0, `TRANZAKCIÓK` 79.4, `TERHELÉSEK(-)/` 412.3–476.2, `EGYENLEG` 525.4–569.8                                                                                               |                           | page 1 yMin 302.1, later pages 100.5 |
| Column header line 2: `ÉRTÉKNAP` 17.0, `JÓVÁÍRÁSOK` 423.4                                                                                                                                                        |                           | +9.3 below line 1                    |
| First item                                                                                                                                                                                                       |                           | ~28 pt below header line 1           |
| Page 1 head: `IDŐSZAK:` 17.0 + value `2026.07.01 - 2026.07.31.` at 99.2; `DEVIZANEM:` + `HUF`; `IBAN SZÁM:` + `HU12 3456 7890 …` at 99.2; `NYITÓ EGYENLEG:` (x 22.7) with the amount right-aligned at xMax 568.4 |                           |                                      |
| Later pages repeat `SZÁMLA:` / `IDŐSZAK:` at the top, then the column header                                                                                                                                     |                           |                                      |
| Page footer: `CIB Bank Zrt. …` at x 56.7, yMin ≥ 778                                                                                                                                                             |                           | ignore                               |
| End of items: `ÖSSZESEN FORGALOM` (x 22.7) with `TERHELÉS:` (192.6), `- 9.999.999,99` (263.1/268.0), `JÓVÁÍRÁS:` (442.3), amount at 523.1                                                                        |                           | everything below is summary text     |
| `ZÁRÓ EGYENLEG:` at x 343.0, amount right-aligned at xMax 569.8, same y                                                                                                                                          |                           | ~19 pt below `ÖSSZESEN FORGALOM`     |

An item: line 1 `date | <type>; <reference>` with amount and balance on the same y; line 2 `date | <first description line>`; further lines at x 79.4 continue the description until the next line with a date at x 17.0, the end marker, or the page footer. An item's description may continue on the next page after the repeated head and column header. The words `Bank által megfizetett tranzakciós illeték: 0,97 HUF` (sometimes `tranzakciós; illeték:` and wrapped over two lines) are information only.

## Review Focus

1. An item whose description continues on the next page: the continuation lines belong to the previous item, the repeated page head never becomes description.
2. Two uploads of the same month (one request with the same file twice, or a later re-upload): no duplicates, the preview says „már betöltve”.
3. An account whose bank sync has no item yet (no cutoff): everything in the statement is importable.
4. A sync running during the import: the import refuses with a Hungarian toast; the new-items push counts only bank items.
5. A credit (no minus sign) and a row whose balance is missing: the chain still checks out against the next printed balance and the closing balance.

---

### Task 1: poppler in the images and `PdfText`

**Files:**

- Modify: `docker/php/Dockerfile` (dev), `deploy/budget/Dockerfile` (stage `php-base`)
- Create: `app/Statements/PdfWord.php`, `app/Statements/PdfText.php`, `app/Statements/StatementException.php`
- Create: `tests/Support/MiniPdf.php`
- Test: `tests/Feature/Statements/PdfTextTest.php`

**Interfaces:**

- Produces: `final readonly class PdfWord { public function __construct(public int $page, public float $x, public float $y, public float $xMax, public string $text) {} }` (`x` = xMin, `y` = yMin, page from 1).
- Produces: `final class PdfText { /** @return list<PdfWord> */ public function words(string $path): array }` — runs `['pdftotext', '-bbox-layout', $path, '-']` with `Symfony\Component\Process\Process`, timeout 30 s; parses the XHTML with `DOMDocument` + `DOMXPath` using `local-name()` (the output has an XHTML namespace); words in document order. Non-zero exit or unparsable output → `StatementException('A fájl nem olvasható PDF.')`.
- Produces: `final class StatementException extends \RuntimeException` (message is user-facing Hungarian, never statement text).
- Produces: `tests/Support/MiniPdf::make(list<array{0:int,1:float,2:float,3:string}> $texts, int $pages = 1): string` — builds valid PDF bytes (A4, Helvetica 8 pt, WinAnsi, ASCII text, xref table) placing each `[page, x, yTop, text]`; `yTop` is the distance from the top edge (the helper converts to PDF coordinates). Tests write it to a temp file.

- [ ] **Step 1: Install poppler** — add `poppler-utils` to the `apt-get install` line in `docker/php/Dockerfile`; in `deploy/budget/Dockerfile` add to stage `php-base` (so the `app` stage has it): `RUN apt-get update && apt-get install -y --no-install-recommends poppler-utils && rm -rf /var/lib/apt/lists/*`. Rebuild the dev app container: `docker compose build app && docker compose up -d app`. Expected: `docker compose exec -T app pdftotext -v` prints `pdftotext version 22.12.0`.
- [ ] **Step 2: Write the failing tests** in `PdfTextTest`:
    - `test_words_come_with_page_and_position`: a 2-page MiniPdf with `[1, 17.0, 100.0, '2026.07.13.']`, `[1, 79.4, 100.0, 'Jutalek;']`, `[2, 79.4, 50.0, 'Kozlemeny:']` → 3 words; page numbers 1,1,2; the first word's `x` within 0.5 of 17.0; the first two share `y` within 0.5; texts exact.
    - `test_a_non_pdf_file_throws_a_hungarian_message`: a temp file with `hello` → `StatementException` with message `A fájl nem olvasható PDF.`
- [ ] **Step 3: Run** `php artisan test --filter=PdfTextTest` — Expected: FAIL (class not found).
- [ ] **Step 4: Implement** `PdfWord`, `StatementException`, `PdfText`, `MiniPdf`.
- [ ] **Step 5: Run** `php artisan test --filter=PdfTextTest` — Expected: PASS.
- [ ] **Step 6: Commit** `feat: read positioned words from PDF files with poppler`

### Task 2: `CibStatementParser` and the count-only check command

**Files:**

- Create: `app/Statements/Cib/CibStatement.php`, `app/Statements/Cib/CibStatementItem.php`, `app/Statements/Cib/CibStatementParser.php`, `app/Console/Commands/CheckStatementCommand.php`
- Create: `tests/Support/CibStatementFixture.php`
- Test: `tests/Unit/Statements/CibStatementParserTest.php`, `tests/Feature/Statements/CheckStatementCommandTest.php`

**Interfaces:**

- Consumes: `PdfWord`, `PdfText`, `StatementException` (Task 1).
- Produces: `final readonly class CibStatementItem { public function __construct(public int $position, public string $bookedOn, public string $valueDate, public string $type, public string $reference, public int $amountMinor, public ?int $balanceMinor, public array $lines) {} }` — `position` from 1 in statement order; dates `Y-m-d`; `type` = text of line 1 before the first `;` (trimmed); `reference` = text after it (trimmed, '' if none); `lines` = `list<string>`, the description lines from line 2 on (without the value date), words joined by single spaces.
- Produces: `final readonly class CibStatement { public function __construct(public string $iban, public string $periodFrom, public string $periodTo, public string $currency, public int $openingMinor, public int $closingMinor, public array $items) {} }` — `iban` without spaces; `items` = `list<CibStatementItem>`.
- Produces: `final class CibStatementParser { /** @param list<PdfWord> $words */ public function parse(array $words): CibStatement }`.
- Produces: `tests/Support/CibStatementFixture` — a builder that emits `list<PdfWord>` with the geometry table above: `CibStatementFixture::new(iban, from, to, openingMinor)->item(bookedOn, valueDate, 'Kimenő azonnali utalás; IA25070100001', -1234500, ['11773016-12345678', 'Minta Bolt Kft.', 'Közlemény: rendelés 42'])->pageBreak()->...->words()` computing balances and the closing balance itself, with `->withBalance(false)` per item and `->breakClosing(int $minor)` to falsify the closing balance; words placed 5.0 pt per character; one page holds 40 lines between header and y 770.
- Produces: artisan `budget:statement-check {paths*}` — for each path prints only `<n>. fájl: <items> tétel, <from> – <to>, egyenleg rendben` or `<n>. fájl: hiba – <exception message>`; never statement text or file names.

**Parsing rules (the algorithm the tests pin):**

- Group words into lines per page: same page, `|y − lineY| ≤ 2.0`; sort lines by y, words by x.
- Amount tokens match `^-?\d{1,3}(\.\d{3})*,\d{2}$`; `-1.234,56` → `-123456`. On an item line, amount tokens with `x ≥ 380` are the amount (xMax ≤ xMin of `EGYENLEG` − 10) and the balance (the rest). Words with `x < 380` are text.
- Item region per page: below the `ÉRTÉKNAP` header line, above the footer (first word `CIB` at x < 70 with yMin ≥ 770) — and on the last page above `ÖSSZESEN FORGALOM`.
- A line starts an item when its first word is a date (`^\d{4}\.\d{2}\.\d{2}\.$`) at x < 75 and the next item-region line (same page or the next page's region) also starts with a date; the second date line is the value-date line. Other lines (x ≥ 75) append to the current item's `lines`.
- Head: `IBAN SZÁM:` line → iban; `IDŐSZAK:` value → period; `DEVIZANEM:` → currency (not `HUF` → `StatementException('Csak forintos kivonat tölthető be.')`); `NYITÓ EGYENLEG:` → opening; `ZÁRÓ EGYENLEG:` → closing.
- Not a CIB statement (no `TRANZAKCIÓK` header, or no `IBAN SZÁM:`) → `StatementException('Ez nem CIB-számlakivonat.')`.
- Chain: running = opening; for each item running += amount; where a balance is printed and differs → `StatementException("A(z) {position}. tételnél nem jön ki az egyenleg.")`; at the end running ≠ closing → `StatementException('A záró egyenleg nem jön ki a tételekből.')`.

- [ ] **Step 1: Write the failing parser tests** (all with the fixture, invented data):
    - `test_reads_the_head_and_items`: 3 items (outgoing transfer, card debit, credit `+250.000,00` printed as `250.000,00`) → iban, period, currency, opening, closing, positions 1–3, dates, `type` `Kimenő azonnali utalás`, `reference` `IA25070100001`, amounts `-1234500`, `-89900`, `25000000`, `lines` exact.
    - `test_the_fee_information_words_stay_in_the_lines` (the mapper removes them later): a `Jutalék` item whose second description line is `Bank által megfizetett tranzakciós illeték: 0,97 HUF;` → `lines` ends with that text and the `0,97` is not taken as an amount.
    - `test_an_item_continues_on_the_next_page`: an item whose last two lines fall after `->pageBreak()` → those lines are in its `lines`; the repeated head (`SZÁMLA:`, `IDŐSZAK:`, column header) is not.
    - `test_a_missing_balance_is_checked_at_the_next_printed_one`: middle item `->withBalance(false)` → parses; `balanceMinor` null.
    - `test_a_wrong_balance_names_the_item`: fixture with item 2's printed balance off by 100 → message `A(z) 2. tételnél nem jön ki az egyenleg.`
    - `test_a_wrong_closing_balance_throws`, `test_a_foreign_currency_statement_is_refused`, `test_a_non_cib_document_is_refused` (words of a random page) → the messages above.
    - `test_summary_numbers_after_the_end_marker_are_ignored`: summary block with `ZÁRÓ EGYENLEG:`, `HITELKERET:`, rates `9,9999%` → still 3 items.
- [ ] **Step 2: Run** `php artisan test --filter=CibStatementParserTest` — Expected: FAIL.
- [ ] **Step 3: Implement** `CibStatementItem`, `CibStatement`, `CibStatementParser`, `CibStatementFixture`.
- [ ] **Step 4: Run** `php artisan test --filter=CibStatementParserTest` — Expected: PASS.
- [ ] **Step 5: Write the failing command test** `CheckStatementCommandTest::test_prints_counts_only`: a MiniPdf built from fixture words (map each `PdfWord` to `[page, x, y, text]`, ASCII-only invented text) → output contains `1. fájl: 2 tétel, 2026-07-01 – 2026-07-31, egyenleg rendben` and does not contain any invented name or reference; a non-PDF path → `2. fájl: hiba – A fájl nem olvasható PDF.`
- [ ] **Step 6: Implement** `CheckStatementCommand`; run `php artisan test --filter=CheckStatementCommandTest` — Expected: PASS.
- [ ] **Step 7: Commit** `feat: parse CIB statements and check their balance chain`
- [ ] **Step 8 (controller, not the implementer): run on the real statements, counts only:**
      `MSYS_NO_PATHCONV=1 docker compose run --rm -T -v "F:/myProjects/CIB kivonatok:/statements:ro" app sh -c 'php artisan budget:statement-check /statements/*.pdf'`
      Expected: 5 lines, each `egyenleg rendben`, item counts 34, 24, 23, 26, 24. On a mismatch, debug with masked bbox dumps only.

### Task 3: `CibItemMapper` — the bank's shape

**Files:**

- Create: `app/Statements/Cib/CibItemMapper.php`
- Test: `tests/Unit/Statements/CibItemMapperTest.php`

**Interfaces:**

- Consumes: `CibStatementItem` (Task 2), `App\Banking\BankTransactionData`.
- Produces: `final class CibItemMapper { public function toBankData(CibStatementItem $item): BankTransactionData }` with `entryReference` = `"cib-pdf:{bookedOn}:{reference}:{amountMinor}"`, `amount` = absolute value as decimal string (`'12345.00'`), `currency` `HUF`, `isDebit` = amount < 0, `bookingDate` = bookedOn, `valueDate` = valueDate, `transactionDate` null, `merchantCategoryCode` null.

**Mapping (decided by the masked comparison with the bank's 76 CIB items; `fold` = `TextFold::fold`):**

- Remove the information sentence first, from the lines joined by `' '`: regex `/\s*;?\s*Bank által megfizetett tranzakciós;?\s*illeték:\s*[\d.,]+\s*HUF;?/u`.
- **Transfer / credit** (`fold(type)` contains `UTALAS` or `JOVAIRAS`): `lines[0]` is the partner account — a giro number (`\d{8}-\d{8}(-\d{8})?`) or an IBAN (`HU\d{2}( \d{4}){6}`); `lines[1]` is the name; the line starting `Közlemény:` gives the notice (text after the label, trimmed); other lines are dropped. `counterpartyName` = name; `counterpartyIban` = the IBAN without spaces when line 0 is an IBAN, else null; `description` = `implode(' ', [giro, name, notice])` without empty parts, where an IBAN becomes its 24-digit domestic part as `12345678-12345678-12345678`.
- **Card debit** (`fold(type)` starts `BANKKARTYA`): `counterpartyName` null; `description` = all lines joined by `' '`, `;` removed, the card number `dddd dddd dddd dddd` → `dddd **** **** dddd`, spaces collapsed.
- **Loan and interest** (`fold(type)` starts `HITEL` or `ELSZAMOLT`): `counterpartyName` null, `description` `''`.
- **Anything else** (`Jutalék`, unknown types): `counterpartyName` null; `description` = all lines joined, `;` removed, spaces collapsed.

- [ ] **Step 1: Write the failing tests**, one per rule, with these exact invented examples:
    - transfer: type `Kimenő azonnali utalás`, lines `['11773016-12345678-00000000', 'Minta Bolt Kft.', 'Közlemény: rendelés 42', 'Bank által megfizetett tranzakciós illeték: 3,00 HUF']` → name `Minta Bolt Kft.`, iban null, description `11773016-12345678-00000000 Minta Bolt Kft. rendelés 42`, isDebit true.
    - credit with IBAN: type `Bejövő azonnali GIRO jóváírás`, lines `['HU42 1177 3016 1111 2222 3333 4444', 'Teszt Elek', 'Közlemény: ajándék', 'Végpontok közti azonosító: 123']` → iban `HU42117730161111222233334444`, description `11773016-11112222-33334444 Teszt Elek ajándék`, isDebit false.
    - card: type `BANKKÁRTYA TERHELÉS`, lines `['4000 1234 5678 9010 20260712 123456; 4590.00 HUF', '5411 348001HU PEKSEG; MINTAVAROS 12 0001234', 'Bank által megfizetett tranzakciós; illeték: 13,77 HUF']` → name null, description `4000 **** **** 9010 20260712 123456 4590.00 HUF 5411 348001HU PEKSEG MINTAVAROS 12 0001234`.
    - fee: type `Jutalék`, lines `['MOBIL ÜZENET DÍJ (Kártyafigyelő DR); Küldött SMS, 3 Db', 'ES8X46 +36 201234567 0E5; Bank által megfizetett tranzakciós', 'illeték: 0,97 HUF;']` → description `MOBIL ÜZENET DÍJ (Kártyafigyelő DR) Küldött SMS, 3 Db ES8X46 +36 201234567 0E5`.
    - loan: type `HITEL TÖRLESZTÉS`, lines `['Bank által megfizetett tranzakciós; illeték: 120,00 HUF']` → description `''`, name null. Interest: type `Elszámolt kamat.` → `''`.
    - reference and amount: `entryReference` `cib-pdf:2026-07-13:SM208247549:-21600`, amount `'216.00'`.
- [ ] **Step 2: Run** `php artisan test --filter=CibItemMapperTest` — Expected: FAIL.
- [ ] **Step 3: Implement** `CibItemMapper`.
- [ ] **Step 4: Run** — Expected: PASS.
- [ ] **Step 5: Commit** `feat: map CIB statement items to the bank's transaction shape`

### Task 4: `CibStatementImport` — cutoff, overlap, preview, import, lock

**Files:**

- Create: `app/Statements/Cib/CibStatementImport.php`, `app/Statements/StatementFileReport.php`, `app/Statements/IngestLock.php`
- Modify: `app/Banking/TransactionIngestor.php` (source parameter), `app/Console/Commands/SyncBanksCommand.php` (lock)
- Test: `tests/Feature/Statements/CibStatementImportTest.php`, `tests/Feature/Banking/BankSyncTest.php` (lock case)

**Interfaces:**

- Consumes: `PdfText`, `CibStatementParser`, `CibItemMapper`, `TransactionIngestor`, `TransferDetector::run(): int`, `Categorizer::run(): int`.
- Modifies: `TransactionIngestor::ingest(Account $account, array $items, CarbonImmutable $importedAt, TransactionSource $source = TransactionSource::Bank): int` — `source` column from the parameter; nothing else changes.
- Produces: `IngestLock` — `public const string NAME = 'budget:ingest'`; `static function forImport(): ?Lock` (`Cache::lock(NAME, 300)->get()` returns the lock or null) and `static function forSync(): Lock` (blocks up to 300 s). `SyncBanksCommand::handle` runs its whole body inside `IngestLock::forSync()` (`block(300, fn () => ...)`); the `$afterId` is taken inside the lock.
- Produces: `final readonly class StatementFileReport { public function __construct(public int $index, public ?string $error, public ?string $periodFrom, public ?string $periodTo, public int $items, public int $toImport, public int $fromBank, public int $alreadyLoaded, public int $compared, public int $matched, public int $sameKey, public int $sameText) {} }` plus `toArray(): array` (snake_case keys) for Inertia.
- Produces: `final class CibStatementImport` with `/** @param list<string> $paths @return list<StatementFileReport> */ public function preview(Account $account, array $paths): array` and `/** @return int imported count */ public function import(Account $account, array $paths): int`.

**Rules:**

- Per file: `PdfText::words` → `parse` → IBAN must equal the account's IBAN (both without spaces, upper-case), else error `Ez a kivonat nem ehhez a számlához tartozik.`; a `StatementException` becomes the file's `error`; other files still get reports.
- Cutoff = the earliest `booked_on` of the account's transactions with `source = bank`; none → no cutoff.
- An item with `bookedOn ≥ cutoff` is never imported (`fromBank`), and is compared: `compared++`; a bank transaction of the account with the same `booked_on` and `amount_minor`, not yet paired in this run → `matched++`; then `sameKey++` when `CounterpartyKey::from(name, description)` of the mapped item equals the bank row's `counterparty_key`, and `sameText++` when `fold(name)` and `fold(description)` both equal the bank row's.
- An item in the 5 days before the cutoff with a bank transaction of the same amount within ±3 days (not yet paired) → `fromBank`, not imported.
- Already loaded: the item's dedup key (`'ref:'.entryReference`) exists for the account → `alreadyLoaded`, not imported. Items repeated across files in the same request count once (the first file imports, later ones report `alreadyLoaded`).
- `import()`: throws `StatementException('Épp banki lekérés fut, próbáld újra pár perc múlva.')` when `IngestLock::forImport()` is null; throws `StatementException('Javítsd vagy vedd ki a hibás fájlt.')` if any report has an error; otherwise ingests the importable items of all files with `source = file` and `importedAt = now('UTC')`, then runs `TransferDetector::run()` and `Categorizer::run()`, releases the lock, and returns the ingested count. No new-items push.

- [ ] **Step 1: Write the failing tests** (invented data; build PDFs with `MiniPdf` from `CibStatementFixture` words, ASCII text; seed bank rows with the factories):
    - `test_preview_counts_items_before_the_cutoff_only`: bank rows from 2026-09-30; statement 2026-09-01 – 2026-09-30 with 3 items on 09-10, 09-29, 09-30 → `toImport` 2, `fromBank` 1, `compared` 1.
    - `test_overlap_comparison_counts_matches_keys_and_texts`: statement items after the cutoff, two matching bank rows (one with the same name and description, one with a different description) and one without a pair → `compared` 3, `matched` 2, `sameText` 1, `sameKey` 2.
    - `test_items_just_before_the_cutoff_that_the_bank_already_has_are_skipped`: item 09-28 amount −5000, bank row 09-30 amount −5000 → `fromBank` 1, `toImport` 0.
    - `test_without_bank_items_everything_is_importable`.
    - `test_a_statement_of_another_account_is_refused` → error `Ez a kivonat nem ehhez a számlához tartozik.`
    - `test_import_inserts_file_items_then_categorizes`: one rule matching an item → the item is in the rule's category; rows have `source` `file`, `booked_on` = booking date, one part each.
    - `test_the_same_statement_twice_adds_nothing`: import, then preview → `alreadyLoaded` = items, `toImport` 0; import again → 0; same file twice in one request → items imported once.
    - `test_import_refuses_while_a_sync_holds_the_lock` (`Cache::lock(IngestLock::NAME, 300)->get()` first) → the Hungarian message, nothing inserted.
    - `test_import_refuses_when_a_file_has_an_error`.
    - `test_loan_items_are_imported_without_text_and_match_the_empty_rule`: an `empty` rule (field any, amount band, debit) → the imported loan item gets its category.
    - In `BankSyncTest`: `test_sync_runs_inside_the_ingest_lock` — bind a fake `BankSync` whose `syncConnection` records `Cache::lock(IngestLock::NAME, 1)->get()`; after `budget:sync` the recorded value is `false` (the lock was held), and afterwards the lock is free again.
- [ ] **Step 2: Run** `php artisan test --filter='CibStatementImportTest|BankSyncTest'` — Expected: the new tests FAIL.
- [ ] **Step 3: Implement** the ingestor parameter, `IngestLock`, `StatementFileReport`, `CibStatementImport`, the sync lock.
- [ ] **Step 4: Run** `php artisan test` — Expected: all PASS.
- [ ] **Step 5: Commit** `feat: preview and import CIB statements with overlap checks`

### Task 5: Upload page, banks link, README

**Files:**

- Create: `app/Http/Controllers/Admin/StatementImportController.php`, `app/Http/Requests/Admin/StatementUploadRequest.php`, `resources/js/pages/admin/statements/import.tsx`
- Modify: `routes/admin.php`, `app/Http/Controllers/BankConnectionController.php` (account row flag), `resources/js/pages/banks/index.tsx`, `README.md`, `docs/superpowers/specs/2026-12-21-penz-design.md` (Képernyők → Beállítások line: „Fájlbetöltés: a Bankjaim oldalon a CIB-számlánál”)
- Test: `tests/Feature/Admin/StatementImportAdminTest.php`

**Interfaces:**

- Consumes: `CibStatementImport` (Task 4), `StatementFileReport::toArray()`.
- Routes (admin group, `{account}` bound by `public_id` like `accounts.update`, `whereUuid`):
    - `GET admin/accounts/{account}/statements` → `create` → page `admin/statements/import` with `account: {public_id, name}`, `report: null`.
    - `POST admin/accounts/{account}/statements/preview` → `preview` → same page with `report: {files: [...], totals: {to_import, from_bank, already_loaded}}`.
    - `POST admin/accounts/{account}/statements` → `store` → redirect to `banks.index` with toast `N tétel betöltve.`; on `StatementException` back with an error toast (5 s) carrying its message.
    - Only accounts whose `bankConnection.aspsp_name` contains `CIB` (case-insensitive) → else 404.
- `StatementUploadRequest`: `files` required array, 1–12 items; `files.*` `file|mimes:pdf|max:10240`. Paths come from `$file->getRealPath()`; nothing is stored.
- Banks page: each account row gets `can_import_statement: bool` (admin and CIB); the row shows a link `Kivonat betöltése` to the GET route.
- Page: heading `Kivonat betöltése – {account name}`; file input (`multiple`, `accept="application/pdf"`); hint „A CIB netbankból letöltött havi PDF-kivonatok. Csak a banki lekérés kezdete előtti tételek kerülnek be.”; button `Előnézet` (POST preview with `forceFormData`); the report table per file: `{n}. fájl`, időszak, „betöltendő”, „már megvan a bankból”, „már betöltve”, „összevetés: {matched}/{compared} megvan, ebből {sameText} szövegre is egyezik, {sameKey} partnerkulcsra”, or the error in red; totals; button `Betöltés` (POST store with the same files) disabled when any file has an error or the total to import is 0. The files stay selected between preview and import.

- [ ] **Step 1: Write the failing tests:** guest → login redirect; member → 403; non-CIB account → 404; preview with a fixture PDF → page `admin/statements/import` with the report numbers; store → redirect `banks.index`, toast `2 tétel betöltve.`, rows with `source` `file`; a non-PDF upload → validation error on `files.0`; the banks page sends `can_import_statement` true only for the admin's CIB account.
- [ ] **Step 2: Run** `php artisan test --filter=StatementImportAdminTest` — Expected: FAIL.
- [ ] **Step 3: Implement** the controller, request, routes, banks flag, page; `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the five checks — Expected: all green.
- [ ] **Step 5: README** — a „CIB-kivonat betöltése” section (Hungarian): where the button is, what gets imported (only before the first bank day), what the preview numbers mean, that re-uploading is safe, that the file is not kept; the local check command `budget:statement-check`.
- [ ] **Step 6: Browser check (controller):** dev server, log in as the dev admin, a CIB dev account with invented bank rows, upload a MiniPdf fixture, see the preview and import; phone width 390 px.
- [ ] **Step 7: Commit** `feat: CIB statement upload page with preview`
