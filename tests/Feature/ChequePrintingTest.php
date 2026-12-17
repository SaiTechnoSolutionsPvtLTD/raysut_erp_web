<?php

declare(strict_types=1);

use App\Livewire\Finance\BankAccountManagement;
use App\Livewire\Finance\ChequeManagement;
use App\Livewire\Finance\ChequeTemplateManagement;
use App\Livewire\Finance\VoucherManagement;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Cheque;
use App\Models\ChequeTemplate;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ChequePrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeChequePrintUser(Branch $branch, string $username, array $actionCodes): User
{
    $role = Role::create(['role_name' => 'ChqPrt ' . $username]);
    $permIds = Permission::where('module_name', 'Finance — Core Accounting')
        ->whereIn('action_code', $actionCodes)
        ->pluck('permission_id')
        ->all();
    $role->permissions()->sync($permIds);

    $user = User::create([
        'username' => $username,
        'full_name' => 'User ' . $username,
        'email' => $username . '@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $branch->branch_id,
        'is_active' => true,
    ]);
    $user->roles()->attach($role->role_id);
    $user->load('roles.permissions');

    return $user;
}

beforeEach(function () {
    $this->travelTo('2026-12-09 10:00:00');
    config(['finance.auto_post' => true]);
    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');

    $fy = FiscalYear::firstOrCreate(
        ['year_name' => 'FY 2026'],
        ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
    );
    FiscalPeriod::updateOrCreate(
        ['fiscal_year_id' => $fy->fiscal_year_id, 'period_name' => 'December 2026'],
        ['period_name' => 'December 2026', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
    );

    $this->bankAccount = BankAccount::firstOrCreate(
        ['gl_account_id' => $this->accounts['1120']],
        [
            'bank_name' => 'Bank Muscat',
            'branch_name' => 'Ruwi Main',
            'account_no' => '0301-998877-001',
            'iban' => 'OM230270301998877001',
            'currency_code' => 'OMR',
            'is_active' => true,
        ]
    );
});

test('route authorization requires EDIT permission on Finance Core Accounting for cheque print', function () {
    $cheque = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => 'CHQ-AUTH-01',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Muscat Supplies LLC',
        'amount' => 100.000,
        'status' => 'PENDING',
        'created_by' => $this->admin->user_id,
    ]);

    $this->get(route('finance.cheques.print', $cheque))->assertRedirect();

    $viewer = makeChequePrintUser($this->branch, 'chq_viewer', ['VIEW']);
    $this->actingAs($viewer)
        ->get(route('finance.cheques.print', $cheque))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->get(route('finance.bank-accounts.cheque-test', $this->bankAccount))
        ->assertOk();

    $editor = makeChequePrintUser($this->branch, 'chq_editor', ['VIEW', 'EDIT']);
    $this->actingAs($editor)
        ->get(route('finance.cheques.print', $cheque))
        ->assertOk();
});

test('words and figures agree for 0.500, 1,234.567, and 100.000 in split and single template modes', function () {
    $service = app(ChequePrintService::class);
    $splitFields = ChequePrintService::defaultFields();
    $splitTemplate = ChequeTemplate::create([
        'template_name' => 'Split Leaf Template',
        'bank_name' => 'National Sample Bank',
        'width_mm' => 188.00,
        'height_mm' => 80.00,
        'amount_mode' => 'SPLIT',
        'date_format' => 'd/m/Y',
        'default_print_mode' => 'LEAF',
        'fields' => $splitFields,
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);

    $singleFields = ChequePrintService::defaultFields();
    $singleFields['crossing_text']['enabled'] = true;
    $singleFields['strike_or_bearer']['enabled'] = true;
    $singleTemplate = ChequeTemplate::create([
        'template_name' => 'Single Box Template',
        'bank_name' => 'Coastal Sample Bank',
        'width_mm' => 174.40,
        'height_mm' => 80.00,
        'amount_mode' => 'SINGLE',
        'date_format' => 'd/m/Y',
        'default_print_mode' => 'LEAF',
        'fields' => $singleFields,
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);

    $cases = [
        [0.500, '0', '500', '0.500', 'Five Hundred Baisa Only'],
        [1234.567, '1,234', '567', '1,234.567', 'One Thousand Two Hundred Thirty Four Omani Rials and Five Hundred Sixty Seven Baisa Only'],
        [100.000, '100', '000', '100.000', 'One Hundred Omani Rials Only'],
    ];

    foreach ($cases as [$amt, $expRials, $expBaisa, $expFigures, $expWords]) {
        $chq = new Cheque([
            'direction' => 'ISSUED',
            'cheque_no' => 'TST-' . $amt,
            'cheque_date' => '2026-12-09',
            'bank_account_id' => $this->bankAccount->bank_account_id,
            'party_name' => 'oman logistics llc',
            'amount' => $amt,
            'status' => 'PENDING',
        ]);

        // Split mode template
        $this->bankAccount->update(['cheque_template_id' => $splitTemplate->template_id]);
        $splitData = $service->buildPrintData($this->bankAccount->fresh('chequeTemplate'), $chq);
        $combinedWords = trim($splitData['values']['amount_words_line1'] . ' ' . $splitData['values']['amount_words_line2']);
        expect($splitData['values']['date'])->toBe('09/12/2026')
            ->and($splitData['values']['payee'])->toBe('OMAN LOGISTICS LLC')
            ->and($splitData['values']['amount_rials'])->toBe($expRials)
            ->and($splitData['values']['amount_baisa'])->toBe($expBaisa)
            ->and($splitData['fields']['amount_rials']['enabled'])->toBeTrue()
            ->and($splitData['fields']['amount_baisa']['enabled'])->toBeTrue()
            ->and($splitData['fields']['amount_figures']['enabled'])->toBeFalse()
            ->and($combinedWords)->toBe($expWords)
            ->and(str_ends_with($combinedWords, 'Only'))->toBeTrue();

        // Single box mode template
        $this->bankAccount->update(['cheque_template_id' => $singleTemplate->template_id]);
        $singleData = $service->buildPrintData($this->bankAccount->fresh('chequeTemplate'), $chq);
        expect($singleData['values']['amount_figures'])->toBe($expFigures)
            ->and($singleData['fields']['amount_figures']['enabled'])->toBeTrue()
            ->and($singleData['fields']['amount_rials']['enabled'])->toBeFalse()
            ->and($singleData['fields']['crossing_text']['enabled'])->toBeTrue()
            ->and($singleData['fields']['strike_or_bearer']['enabled'])->toBeTrue();
    }
});

test('first print and reprint update print metadata, audit logs, and output only variable fields with no stationery text', function () {
    $cheque = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => '889900',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Al Noor Hardware Co.',
        'amount' => 1234.567,
        'status' => 'PENDING',
        'created_by' => $this->admin->user_id,
    ]);

    // First print
    $resp1 = $this->actingAs($this->admin)->get(route('finance.cheques.print', $cheque));
    $resp1->assertOk();
    $html1 = $resp1->getContent();

    $dom = new \DOMDocument;
    @$dom->loadHTML($html1);
    $xpath = new \DOMXPath($dom);
    $canvasNodes = $xpath->query("//div[@id='chequeCanvas']");
    expect($canvasNodes->length)->toBe(1);
    $canvasHtml = (string) $dom->saveHTML($canvasNodes->item(0));

    $outsideWarnings = $xpath->query("//div[contains(@class, 'warn-line') and not(ancestor::div[@id='chequeCanvas'])]");
    $insideWarnings = $xpath->query("//div[@id='chequeCanvas']//div[contains(@class, 'warn-line')]");
    $outsideWarningText = collect(iterator_to_array($outsideWarnings))
        ->map(fn ($node) => trim((string) preg_replace('/\s+/', ' ', (string) $node->textContent)))
        ->implode(' ');

    $cheque->refresh();
    expect($cheque->printed_at)->not->toBeNull()
        ->and($cheque->printed_by)->toBe($this->admin->user_id)
        ->and($cheque->print_count)->toBe(1)
        ->and($resp1->headers->get('X-Cheque-Print-Label'))->toBeNull()
        ->and($html1)->toContain('09/12/2026')
        ->and($html1)->toContain('AL NOOR HARDWARE CO.')
        ->and($html1)->toContain('1,234')
        ->and($html1)->toContain('567')
        ->and($html1)->toContain('margin: 0;')
        ->and($canvasHtml)->not->toContain('889900')
        ->and($outsideWarningText)->toContain('Check that the pre-printed number on the leaf matches cheque no. 889900')
        ->and($insideWarnings->length)->toBe(0)
        ->and($html1)->not->toContain('0301-998877-001')
        ->and($html1)->not->toContain('OM230270301998877001')
        ->and($html1)->not->toContain('MICR')
        ->and($html1)->not->toContain('Reprint');

    expect(AuditLog::where('action', 'CHEQUE_PRINTED')->where('record_id', $cheque->cheque_id)->exists())->toBeTrue();

    // Second print -> labeled Reprint
    $resp2 = $this->actingAs($this->admin)->get(route('finance.cheques.print', $cheque));
    $resp2->assertOk();
    expect($resp2->headers->get('X-Cheque-Print-Label'))->toBe('Reprint')
        ->and($resp2->getContent())->toContain('Reprint (#2)')
        ->and($cheque->fresh()->print_count)->toBe(2);

    expect(AuditLog::where('action', 'CHEQUE_REPRINTED')->where('record_id', $cheque->cheque_id)->exists())->toBeTrue();
});

test('CANCELLED, BOUNCED, RECEIVED cheques are blocked and Spoiled sheet reuses cancel/reversal flow', function () {
    $received = Cheque::create([
        'direction' => 'RECEIVED',
        'cheque_no' => 'RCV-501',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'party_name' => 'Customer A',
        'amount' => 50.000,
        'status' => 'PENDING',
        'created_by' => $this->admin->user_id,
    ]);
    $this->actingAs($this->admin)->get(route('finance.cheques.print', $received))->assertStatus(422);

    $bounced = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => 'BND-502',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'party_name' => 'Supplier B',
        'amount' => 50.000,
        'status' => 'BOUNCED',
        'reason' => 'NSF',
        'created_by' => $this->admin->user_id,
    ]);
    $this->actingAs($this->admin)->get(route('finance.cheques.print', $bounced))->assertStatus(422);

    // Issue real BANK_PAYMENT voucher + ISSUED PENDING cheque
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'BANK_PAYMENT')
        ->set('voucher_date', '2026-12-09')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('payee_name', 'Al Maha Contracting')
        ->set('credit_account_id', (string) $this->accounts['1120'])
        ->set('cheque_no', 'SPL-503')
        ->set('cheque_date', '2026-12-09')
        ->set('lines', [['account_id' => (string) $this->accounts['5210'], 'amount' => '125.000', 'narration' => 'Supplies']])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $spoiled = Cheque::where('cheque_no', 'SPL-503')->firstOrFail();

    // Voucher screen displays Print Cheque control and warning text exists on modal
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->assertSee('SPL-503')
        ->assertSee('Print Cheque');

    // Register pre-print modal shows exact leaf warning
    Livewire::actingAs($this->admin)
        ->test(ChequeManagement::class)
        ->call('openPrintModal', $spoiled->cheque_id)
        ->assertSee('Check that the pre-printed number on the leaf matches cheque no.')
        ->assertSee('SPL-503');

    // Spoiled sheet cancels cheque & reverses payment voucher
    Livewire::actingAs($this->admin)
        ->test(ChequeManagement::class)
        ->call('openSpoiledModal', $spoiled->cheque_id)
        ->call('executeTransition')
        ->assertHasNoErrors();

    expect($spoiled->fresh()->status)->toBe('CANCELLED')
        ->and(JournalEntry::where('reversed_of_journal_id', $spoiled->voucher_id)->exists())->toBeTrue();

    // Now printing that CANCELLED spoiled cheque is blocked
    $this->actingAs($this->admin)->get(route('finance.cheques.print', $spoiled))->assertStatus(422);
});

test('BankAccountManagement nudges legacy layout by 0.5mm, converts to template, and warns when payee name truncates', function () {
    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->call('openLayoutModal', $this->bankAccount->bank_account_id)
        ->set('layout_amount_mode', 'single')
        ->call('nudgeLayout', 0.5, -0.5)
        ->set('cheque_width_mm', '175.00')
        ->set('cheque_height_mm', '80.00')
        ->call('saveLayout')
        ->assertHasNoErrors();

    $this->bankAccount->refresh();
    expect((float) $this->bankAccount->cheque_width_mm)->toBe(175.00)
        ->and((float) $this->bankAccount->cheque_height_mm)->toBe(80.00)
        ->and((float) $this->bankAccount->cheque_layout['nudge_x_mm'])->toBe(0.5)
        ->and((float) $this->bankAccount->cheque_layout['nudge_y_mm'])->toBe(-0.5)
        ->and($this->bankAccount->cheque_layout['amount_mode'])->toBe('single');

    $longPayeeCheque = new Cheque([
        'direction' => 'ISSUED',
        'cheque_no' => 'LONG-1',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'party_name' => str_repeat('VERY LONG TRADING COMPANY NAME ', 4),
        'amount' => 45.000,
        'status' => 'PENDING',
    ]);

    $data = app(ChequePrintService::class)->buildPrintData($this->bankAccount, $longPayeeCheque);
    expect($data['payee_truncated'])->toBeTrue()
        ->and(collect($data['warnings'])->contains(fn ($w) => str_contains($w, 'truncated')))->toBeTrue();

    // Convert legacy layout to a reusable ChequeTemplate without deleting legacy columns
    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->call('convertToTemplate', $this->bankAccount->bank_account_id)
        ->assertHasNoErrors();

    $this->bankAccount->refresh();
    expect($this->bankAccount->cheque_template_id)->not->toBeNull()
        ->and($this->bankAccount->cheque_layout)->toBeArray();
});

test('ChequeTemplateManagement creates template with private image, calculates aspect height, and blocks deleting used templates', function () {
    Storage::fake('local');

    $fakeScan = UploadedFile::fake()->image('leaf.png', 1800, 900);

    Livewire::actingAs($this->admin)
        ->test(ChequeTemplateManagement::class)
        ->call('openCreateModal')
        ->set('template_name', 'Main Branch Corporate Leaf')
        ->set('bank_name', 'Oman Commercial Bank')
        ->set('branch_name', 'Main Branch')
        ->set('imageUpload', $fakeScan)
        ->set('width_mm', '200')
        ->set('amount_mode', 'SPLIT')
        ->set('default_print_mode', 'FULL')
        ->call('save')
        ->assertHasNoErrors();

    $tpl = ChequeTemplate::where('template_name', 'Main Branch Corporate Leaf')->first();
    expect($tpl)->not->toBeNull()
        ->and((float) $tpl->width_mm)->toBe(200.0)
        ->and((float) $tpl->height_mm)->toBe(100.0)
        ->and($tpl->image_width_px)->toBe(1800)
        ->and($tpl->image_height_px)->toBe(900);
    Storage::disk('local')->assertExists($tpl->image_path);

    // Assign template to two separate bank accounts
    $secondGl = ChartOfAccount::create([
        'account_code' => '1128',
        'account_name' => 'Second Bank Account GL',
        'account_type_id' => $this->bankAccount->glAccount->account_type_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);
    $secondBank = BankAccount::create([
        'bank_name' => 'Oman Commercial Bank',
        'branch_name' => 'Salalah Branch',
        'account_no' => '9988-776655-002',
        'currency_code' => 'OMR',
        'gl_account_id' => $secondGl->account_id,
        'cheque_template_id' => $tpl->template_id,
        'is_active' => true,
    ]);
    $this->bankAccount->update(['cheque_template_id' => $tpl->template_id]);

    // Deleting a used template is blocked by both policy and Livewire component
    expect($this->admin->can('delete', $tpl))->toBeFalse();
    Livewire::actingAs($this->admin)
        ->test(ChequeTemplateManagement::class)
        ->call('executeDelete', $tpl->template_id);
    expect(ChequeTemplate::find($tpl->template_id))->not->toBeNull();

    // Unlink both accounts -> now duplicate & delete succeed cleanly
    $this->bankAccount->update(['cheque_template_id' => null]);
    $secondBank->update(['cheque_template_id' => null]);
    expect($this->admin->fresh()->can('delete', $tpl->fresh()))->toBeTrue();

    Livewire::actingAs($this->admin)
        ->test(ChequeTemplateManagement::class)
        ->call('executeDuplicate', $tpl->template_id, 'Salalah Branch Copy', 'Salalah');

    $copy = ChequeTemplate::where('template_name', 'Salalah Branch Copy')->first();
    expect($copy)->not->toBeNull()
        ->and($copy->branch_name)->toBe('Salalah')
        ->and($copy->image_path)->not->toBe($tpl->image_path);
});

test('FULL mode prints image tag with exact color adjust while LEAF mode omits image tag and test mode shows preview image', function () {
    Storage::fake('local');
    $scanPath = UploadedFile::fake()->image('scan.png', 1600, 800)->store('cheque-templates', 'local');

    $tpl = ChequeTemplate::create([
        'template_name' => 'Dual Mode Template',
        'bank_name' => 'Test Commercial Bank',
        'image_path' => $scanPath,
        'image_width_px' => 1600,
        'image_height_px' => 800,
        'width_mm' => 180.00,
        'height_mm' => 90.00,
        'amount_mode' => 'SPLIT',
        'date_format' => 'd/m/Y',
        'default_print_mode' => 'LEAF',
        'fields' => ChequePrintService::defaultFields(),
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);
    $this->bankAccount->update(['cheque_template_id' => $tpl->template_id]);

    // Image route authorization check
    $noPermUser = makeChequePrintUser($this->branch, 'noperm_img', []);
    $viewerUser = makeChequePrintUser($this->branch, 'viewer_img', ['VIEW']);
    $this->get(route('finance.cheque-templates.image', $tpl))->assertRedirect(route('login'));
    $this->actingAs($noPermUser)->get(route('finance.cheque-templates.image', $tpl))->assertRedirect();
    $this->actingAs($viewerUser)->get(route('finance.cheque-templates.image', $tpl))->assertOk();

    $cheque = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => '554433',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Gulf Supplies Co.',
        'amount' => 150.250,
        'status' => 'PENDING',
    ]);

    // LEAF mode: no <img> tag emitted at all
    $leafHtml = $this->actingAs($this->admin)
        ->get(route('finance.cheques.print', ['cheque' => $cheque->cheque_id, 'mode' => 'LEAF']))
        ->assertOk()
        ->getContent();
    expect($leafHtml)->not->toContain('<img')
        ->and($leafHtml)->toContain('GULF SUPPLIES CO.');

    // FULL mode: contains real <img> pointing to template image route & print-color-adjust
    $fullHtml = $this->actingAs($this->admin)
        ->get(route('finance.cheques.print', ['cheque' => $cheque->cheque_id, 'mode' => 'FULL']))
        ->assertOk()
        ->getContent();
    expect($fullHtml)->toContain('<img')
        ->and($fullHtml)->toContain(route('finance.cheque-templates.image', $tpl))
        ->and($fullHtml)->toContain('print-color-adjust: exact');

    // Alignment test (LEAF default) shows preview-only <img> underneath with dashed field boxes
    $testHtml = $this->actingAs($this->admin)
        ->get(route('finance.bank-accounts.cheque-test', $this->bankAccount))
        ->assertOk()
        ->getContent();
    expect($testHtml)->toContain('preview-only-img')
        ->and($testHtml)->toContain(route('finance.cheque-templates.image', $tpl));
});

test('long amount words shrink cleanly instead of clipping and line 2 starts at its own configured x', function () {
    $fields = ChequePrintService::defaultFields();
    $fields['amount_words_line1']['x'] = 12.0;
    $fields['amount_words_line1']['w'] = 42.0;
    $fields['amount_words_line1']['font_size'] = 12.0;
    $fields['amount_words_line2']['x'] = 18.0;
    $fields['amount_words_line2']['w'] = 48.0;
    $fields['amount_words_line2']['font_size'] = 12.0;

    $tpl = ChequeTemplate::create([
        'template_name' => 'Narrow Words Box Template',
        'bank_name' => 'Generic Test Bank',
        'width_mm' => 180.00,
        'height_mm' => 80.00,
        'amount_mode' => 'SINGLE',
        'date_format' => 'd/m/Y',
        'default_print_mode' => 'LEAF',
        'fields' => $fields,
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);
    $this->bankAccount->update(['cheque_template_id' => $tpl->template_id]);

    $longAmtCheque = new Cheque([
        'direction' => 'ISSUED',
        'cheque_no' => 'LONGW-1',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'party_name' => 'Test Vendor',
        'amount' => 987654.321,
        'status' => 'PENDING',
    ]);

    $data = app(ChequePrintService::class)->buildPrintData($this->bankAccount->fresh('chequeTemplate'), $longAmtCheque);
    $combined = trim($data['values']['amount_words_line1'] . ' ' . $data['values']['amount_words_line2']);

    expect($combined)->toBe($data['words_full'])
        ->and($data['words_shrunk'])->toBeTrue()
        ->and($data['fields']['amount_words_line1']['font_size'])->toBeLessThan(12.0)
        ->and((float) $data['fields']['amount_words_line2']['left_mm'])->toBe(round(0.18 * 180.0, 2));
});

test('ChequePrintService contains no hard-coded bank names', function () {
    $src = file_get_contents(app_path('Services/ChequePrintService.php'));
    $lower = strtolower((string) $src);

    expect($lower)->not->toContain('muscat')
        ->and($lower)->not->toContain('dhofar');
});

test('print and test views match template page size, position line 2 by x%, hide SINGLE rials/baisa boxes, and render outlines only in test mode', function () {
    $fields = ChequePrintService::defaultFields();
    $fields['amount_words_line1']['x'] = 14.0;
    $fields['amount_words_line1']['w'] = 50.0;
    $fields['amount_words_line2']['x'] = 24.5;
    $fields['amount_words_line2']['w'] = 55.0;

    $tpl = ChequeTemplate::create([
        'template_name' => 'Single Precision Print Template',
        'bank_name' => 'Precision Test Bank',
        'width_mm' => 185.50,
        'height_mm' => 82.25,
        'amount_mode' => 'SINGLE',
        'date_format' => 'd/m/Y',
        'default_print_mode' => 'LEAF',
        'fields' => $fields,
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);
    $this->bankAccount->update(['cheque_template_id' => $tpl->template_id]);

    $cheque = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => '991122',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Horizon Engineering LLC',
        'amount' => 1234.567,
        'status' => 'PENDING',
        'created_by' => $this->admin->user_id,
    ]);

    $expectedLine2Left = number_format(round((24.5 / 100.0) * 185.50, 2), 2, '.', '') . 'mm';

    // Real print HTML
    $printHtml = str_replace("\r\n", "\n", $this->actingAs($this->admin)
        ->get(route('finance.cheques.print', $cheque))
        ->assertOk()
        ->getContent());

    expect($printHtml)->toContain('size: 185.50mm 82.25mm;')
        ->and($printHtml)->toContain('margin: 0;')
        ->and($printHtml)->toContain(".no-print,\n            .warn-line,")
        ->and($printHtml)->toContain('display: none !important;')
        ->and($printHtml)->toContain('data-field="amount_words_line2"')
        ->and($printHtml)->toContain("left: {$expectedLine2Left};")
        ->and($printHtml)->not->toContain('data-field="amount_rials"')
        ->and($printHtml)->not->toContain('data-field="amount_baisa"')
        ->and($printHtml)->not->toContain('class="cheque-field cheque-field-outline"')
        ->and($printHtml)->not->toContain('cheque-canvas-outline');

    // ?test=1 HTML
    $testPrintHtml = $this->actingAs($this->admin)
        ->get(route('finance.cheques.print', ['cheque' => $cheque->cheque_id, 'test' => 1]))
        ->assertOk()
        ->getContent();

    expect($testPrintHtml)->toContain("left: {$expectedLine2Left};")
        ->and($testPrintHtml)->not->toContain('data-field="amount_rials"')
        ->and($testPrintHtml)->not->toContain('data-field="amount_baisa"')
        ->and($testPrintHtml)->toContain('cheque-field-outline')
        ->and($testPrintHtml)->toContain('cheque-canvas-outline');

    // Dedicated template alignment test route
    $tplTestHtml = $this->actingAs($this->admin)
        ->get(route('finance.cheque-templates.test', $tpl))
        ->assertOk()
        ->getContent();

    expect($tplTestHtml)->toContain("left: {$expectedLine2Left};")
        ->and($tplTestHtml)->not->toContain('data-field="amount_rials"')
        ->and($tplTestHtml)->not->toContain('data-field="amount_baisa"')
        ->and($tplTestHtml)->toContain('cheque-field-outline');
});

test('mPDF renders exact single-page cheque PDF for LEAF, FULL, Arabic payee, and test routes without double counting recordPrint', function () {
    Storage::fake('local');
    $scanPath = UploadedFile::fake()->image('scan.png', 1600, 800)->store('cheque-templates', 'local');

    $tpl = ChequeTemplate::create([
        'template_name' => 'Arabic & Full PDF Template',
        'bank_name' => 'Oman International Bank',
        'image_path' => $scanPath,
        'image_width_px' => 1600,
        'image_height_px' => 800,
        'width_mm' => 188.00,
        'height_mm' => 86.36,
        'amount_mode' => 'SINGLE',
        'date_format' => 'd/m/Y',
        'default_print_mode' => 'LEAF',
        'fields' => ChequePrintService::defaultFields(),
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);
    $this->bankAccount->update(['cheque_template_id' => $tpl->template_id]);

    // 1. Test sheet PDF records nothing & links cleanly from HTML test preview
    $tplTestHtml = $this->actingAs($this->admin)
        ->get(route('finance.cheque-templates.test', ['template' => $tpl->template_id, 'mode' => 'FULL']))
        ->assertOk()
        ->getContent();
    expect($tplTestHtml)->toContain(route('finance.cheque-templates.test.pdf', ['template' => $tpl->template_id, 'mode' => 'FULL']));

    $testPdfResp = $this->actingAs($this->admin)
        ->get(route('finance.cheque-templates.test.pdf', ['template' => $tpl->template_id, 'mode' => 'FULL']))
        ->assertOk();
    expect($testPdfResp->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($testPdfResp->headers->get('Content-Disposition'))->toContain('inline;');

    $testPdfBytes = $testPdfResp->getContent();
    expect(str_starts_with($testPdfBytes, '%PDF-'))->toBeTrue()
        ->and(preg_match_all('/\/Type\s*\/Page\b/', $testPdfBytes))->toBe(1)
        ->and(AuditLog::whereIn('action', ['CHEQUE_PRINTED', 'CHEQUE_REPRINTED'])->count())->toBe(0);

    // Check exact MediaBox in points (188.00mm = ~532.91pt, 86.36mm = ~244.80pt)
    expect(preg_match('/\/MediaBox\s*\[\s*0\s+0\s+([0-9.]+)\s+([0-9.]+)\s*\]/', $testPdfBytes, $m))->toBe(1);
    expect(abs((float) $m[1] - (188.00 * 72 / 25.4)))->toBeLessThan(0.5)
        ->and(abs((float) $m[2] - (86.36 * 72 / 25.4)))->toBeLessThan(0.5);

    // 2. Real cheque with Arabic payee name: HTML preview + Print Cheque PDF button does NOT double count
    $cheque = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => 'ARB-7701',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'شركة النور للتجارة',
        'amount' => 450.500,
        'status' => 'PENDING',
        'created_by' => $this->admin->user_id,
    ]);

    // Step A: Open HTML preview -> records print #1
    $previewHtml = $this->actingAs($this->admin)
        ->get(route('finance.cheques.print', ['cheque' => $cheque->cheque_id, 'mode' => 'LEAF']))
        ->assertOk()
        ->getContent();
    expect($cheque->fresh()->print_count)->toBe(1);

    // Extract Print Cheque PDF href from HTML preview
    expect(preg_match('/href="([^"]*\/cheques\/' . $cheque->cheque_id . '\/pdf[^"]*)"/', $previewHtml, $linkMatch))->toBe(1);
    $pdfHref = html_entity_decode($linkMatch[1], ENT_QUOTES);

    // Step B: Clicking Print Cheque opens PDF inline & keeps print_count === 1 (no double counting!)
    $leafPdfResp = $this->actingAs($this->admin)->get($pdfHref)->assertOk();
    $leafPdfBytes = $leafPdfResp->getContent();
    expect($leafPdfResp->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($leafPdfResp->headers->get('Content-Disposition'))->toContain('inline;')
        ->and(str_starts_with($leafPdfBytes, '%PDF-'))->toBeTrue()
        ->and(preg_match_all('/\/Type\s*\/Page\b/', $leafPdfBytes))->toBe(1)
        ->and($leafPdfBytes)->not->toContain('/Subtype /Image')
        ->and($cheque->fresh()->print_count)->toBe(1);

    // Step C: Direct call to PDF route records a new print (#2 Reprint) + FULL embeds image
    $fullPdfResp = $this->actingAs($this->admin)
        ->get(route('finance.cheques.pdf', ['cheque' => $cheque->cheque_id, 'mode' => 'FULL']))
        ->assertOk();
    $fullPdfBytes = $fullPdfResp->getContent();
    expect($fullPdfResp->headers->get('X-Cheque-Print-Label'))->toBe('Reprint')
        ->and($fullPdfBytes)->toContain('/Subtype /Image')
        ->and(preg_match_all('/\/Type\s*\/Page\b/', $fullPdfBytes))->toBe(1)
        ->and($cheque->fresh()->print_count)->toBe(2);

    // Authorization guard on PDF route
    $viewer = makeChequePrintUser($this->branch, 'pdf_viewer', ['VIEW']);
    $this->actingAs($viewer)->get(route('finance.cheques.pdf', $cheque))->assertForbidden();
});

test('Cheque Register shows A5 Cheque Received Slip for non-cancelled/non-bounced RECEIVED cheques without altering print_count or assertPrintable', function () {
    $receivedPending = Cheque::create([
        'direction' => 'RECEIVED',
        'cheque_no' => 'RCV-8801',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => 'National Customer Bank',
        'party_name' => 'Oman Horizon LLC',
        'amount' => 250.500,
        'status' => 'PENDING',
        'notes' => 'Advance settlement against invoice',
        'created_by' => $this->admin->user_id,
    ]);

    $receivedBounced = Cheque::create([
        'direction' => 'RECEIVED',
        'cheque_no' => 'RCV-8802',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => 'National Customer Bank',
        'party_name' => 'Blocked Party LLC',
        'amount' => 75.000,
        'status' => 'BOUNCED',
        'reason' => 'Insufficient funds',
        'created_by' => $this->admin->user_id,
    ]);

    $issuedPending = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => 'ISS-8803',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Vendor One LLC',
        'amount' => 120.000,
        'status' => 'PENDING',
        'created_by' => $this->admin->user_id,
    ]);

    $issuedCancelled = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => 'ISS-8804',
        'cheque_date' => '2026-12-09',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Cancelled Vendor',
        'amount' => 90.000,
        'status' => 'CANCELLED',
        'created_by' => $this->admin->user_id,
    ]);

    // Register shows received-slip link only for non-cancelled/non-bounced RECEIVED cheques, and leaf print modal for ISSUED
    Livewire::actingAs($this->admin)
        ->test(ChequeManagement::class)
        ->assertSee(route('finance.cheques.received-slip', $receivedPending), false)
        ->assertDontSee(route('finance.cheques.received-slip', $receivedBounced), false)
        ->assertSee("openPrintModal({$issuedPending->cheque_id})", false)
        ->assertDontSee("openPrintModal({$issuedCancelled->cheque_id})", false);

    // Permissions: guest & no-perm redirected, VIEW-only allowed
    $noPerm = makeChequePrintUser($this->branch, 'slip_noperm', []);
    $viewer = makeChequePrintUser($this->branch, 'slip_viewer', ['VIEW']);
    $this->get(route('finance.cheques.received-slip', $receivedPending))->assertRedirect(route('login'));
    $this->actingAs($noPerm)->get(route('finance.cheques.received-slip', $receivedPending))->assertRedirect();

    $slipHtml = $this->actingAs($viewer)
        ->get(route('finance.cheques.received-slip', $receivedPending))
        ->assertOk()
        ->getContent();

    expect($slipHtml)->toContain('size: A5 portrait;')
        ->and($slipHtml)->toContain('Cheque Received Slip')
        ->and($slipHtml)->toContain('RCV-8801')
        ->and($slipHtml)->toContain('09/12/2026')
        ->and($slipHtml)->toContain('Oman Horizon LLC')
        ->and($slipHtml)->toContain('National Customer Bank')
        ->and($slipHtml)->toContain($this->bankAccount->bank_name)
        ->and($slipHtml)->toContain('250.500')
        ->and($slipHtml)->toContain('OMR')
        ->and($slipHtml)->toContain('Two Hundred Fifty and Five Hundred Baisa Only')
        ->and($slipHtml)->toContain('PENDING')
        ->and($slipHtml)->toContain('Advance settlement against invoice')
        ->and($slipHtml)->toContain('Received By / Signature');

    // Does not touch print_count or create cheque print audit logs
    expect((int) ($receivedPending->fresh()->print_count ?? 0))->toBe(0)
        ->and(AuditLog::whereIn('action', ['CHEQUE_PRINTED', 'CHEQUE_REPRINTED'])->where('record_id', $receivedPending->cheque_id)->exists())->toBeFalse();

    // Blocked for BOUNCED, CANCELLED, and ISSUED on received-slip route
    $this->actingAs($this->admin)->get(route('finance.cheques.received-slip', $receivedBounced))->assertStatus(422);
    $this->actingAs($this->admin)->get(route('finance.cheques.received-slip', $issuedPending))->assertStatus(422);

    // assertPrintable() and cheque leaf routes still block RECEIVED cheques
    $this->actingAs($this->admin)->get(route('finance.cheques.print', $receivedPending))->assertStatus(422);
    $this->actingAs($this->admin)->get(route('finance.cheques.pdf', $receivedPending))->assertStatus(422);
});

test('Cheque Register pre-print popup renders visible Proceed to Print in LEAF and FULL modes with cheque CHQ-765433 real data and single print count', function () {
    Storage::fake('local');
    $scanPath = UploadedFile::fake()->image('scan.png', 1600, 800)->store('cheque-templates', 'local');

    $tpl = ChequeTemplate::create([
        'template_name' => 'Corporate Dual Mode Template',
        'bank_name' => 'Oman Corporate Bank',
        'image_path' => $scanPath,
        'image_width_px' => 1600,
        'image_height_px' => 800,
        'width_mm' => 188.00,
        'height_mm' => 86.36,
        'amount_mode' => 'SINGLE',
        'date_format' => 'd/m/Y',
        'default_print_mode' => 'LEAF',
        'fields' => ChequePrintService::defaultFields(),
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);
    $this->bankAccount->update(['cheque_template_id' => $tpl->template_id]);

    $cheque = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => 'CHQ-765433',
        'cheque_date' => '2026-12-11',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Sheema R',
        'amount' => 6000.000,
        'status' => 'PENDING',
        'created_by' => $this->admin->user_id,
    ]);

    // Switching printMode to FULL keeps Proceed to Print visible with inline styling pointing to real cheque route
    $expectedFullUrl = route('finance.cheques.print', ['cheque' => $cheque->cheque_id, 'mode' => 'FULL']);
    Livewire::actingAs($this->admin)
        ->test(ChequeManagement::class)
        ->call('openPrintModal', $cheque->cheque_id)
        ->assertSet('printChequeId', $cheque->cheque_id)
        ->assertSet('printChequeNo', 'CHQ-765433')
        ->assertSet('printBankAccountId', $this->bankAccount->bank_account_id)
        ->assertSee('Proceed to Print')
        ->set('printMode', 'FULL')
        ->assertSet('printMode', 'FULL')
        ->assertSee('Proceed to Print')
        ->assertSee('background-color: #4f46e5', false)
        ->assertSee($expectedFullUrl, false);

    // Real cheque HTML preview + PDF handoff shows SHEEMA R, 6,000.000, 11/12/2026, Six Thousand Omani Rials Only, embeds image in FULL, and counts once
    $html = $this->actingAs($this->admin)
        ->get($expectedFullUrl)
        ->assertOk()
        ->getContent();

    expect($html)->toContain('SHEEMA R')
        ->and($html)->toContain('6,000.000')
        ->and($html)->toContain('11/12/2026')
        ->and($html)->toContain('Six Thousand Omani Rials Only')
        ->and($html)->not->toContain('ALIGNMENT TEST')
        ->and($html)->toContain(route('finance.cheque-templates.image', $tpl))
        ->and($cheque->fresh()->print_count)->toBe(1);

    expect(preg_match('/href="([^"]*\/cheques\/' . $cheque->cheque_id . '\/pdf[^"]*)"/', $html, $m))->toBe(1);
    $pdfResp = $this->actingAs($this->admin)->get(html_entity_decode($m[1], ENT_QUOTES))->assertOk();
    expect($pdfResp->getContent())->toContain('/Subtype /Image')
        ->and($cheque->fresh()->print_count)->toBe(1);

    // Bank account without template in FULL mode shows clear message instead of hiding button
    $this->bankAccount->update(['cheque_template_id' => null]);
    Livewire::actingAs($this->admin)
        ->test(ChequeManagement::class)
        ->call('openPrintModal', $cheque->cheque_id)
        ->set('printMode', 'FULL')
        ->assertSee('requires an assigned Cheque Template')
        ->assertSee('Proceed to Reprint');
});

test('print page sets dot-decimal @page size, hides toolbar in @media print, excludes dashed borders from print, positions line 2 by x%, and omits rials/baisa in SINGLE mode', function () {
    $fields = ChequePrintService::defaultFields();
    $fields['amount_words_line2']['x'] = 18.75;
    $fields['amount_words_line2']['enabled'] = true;

    $tpl = ChequeTemplate::create([
        'template_name' => 'Single Precision Print Template',
        'bank_name' => 'Gulf Bank Oman',
        'width_mm' => 192.45,
        'height_mm' => 84.10,
        'amount_mode' => 'SINGLE',
        'date_format' => 'd/m/Y',
        'default_print_mode' => 'LEAF',
        'fields' => $fields,
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);
    $this->bankAccount->update(['cheque_template_id' => $tpl->template_id]);

    $cheque = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => '994411',
        'cheque_date' => '2026-12-12',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Muscat Precision Engineering LLC',
        'amount' => 1234.567,
        'status' => 'PENDING',
        'created_by' => $this->admin->user_id,
    ]);

    $expectedLine2Left = number_format(round((18.75 / 100.0) * 192.45, 2), 2, '.', '') . 'mm';

    $realPrintHtml = str_replace("\r\n", "\n", $this->actingAs($this->admin)
        ->get(route('finance.cheques.print', $cheque))
        ->assertOk()
        ->getContent());

    expect($realPrintHtml)->toContain('@page {')
        ->and($realPrintHtml)->toContain('size: 192.45mm 84.10mm;')
        ->and($realPrintHtml)->toContain('margin: 0;')
        ->and($realPrintHtml)->toContain(".no-print,\n            .warn-line,")
        ->and($realPrintHtml)->toContain('display: none !important;')
        ->and($realPrintHtml)->not->toContain('cheque-field-outline')
        ->and($realPrintHtml)->not->toContain('cheque-canvas-outline')
        ->and($realPrintHtml)->not->toContain('dashed')
        ->and($realPrintHtml)->toContain("left: {$expectedLine2Left};")
        ->and($realPrintHtml)->toContain('data-field="amount_figures"')
        ->and($realPrintHtml)->not->toContain('data-field="amount_rials"')
        ->and($realPrintHtml)->not->toContain('data-field="amount_baisa"');

    $testHtml = $this->actingAs($this->admin)
        ->get(route('finance.cheques.print', ['cheque' => $cheque->cheque_id, 'test' => 1]))
        ->assertOk()
        ->getContent();

    $printMediaBlock = explode('@media print', $testHtml)[1] ?? '';

    expect($testHtml)->toContain('cheque-field-outline')
        ->and($testHtml)->toContain('cheque-canvas-outline')
        ->and($testHtml)->toContain("left: {$expectedLine2Left};")
        ->and($testHtml)->toContain('data-field="amount_figures"')
        ->and($testHtml)->not->toContain('data-field="amount_rials"')
        ->and($testHtml)->not->toContain('data-field="amount_baisa"')
        ->and($printMediaBlock)->not->toContain('dashed')
        ->and($printMediaBlock)->toContain('border: none !important;')
        ->and($printMediaBlock)->toContain('outline: none !important;');
});
