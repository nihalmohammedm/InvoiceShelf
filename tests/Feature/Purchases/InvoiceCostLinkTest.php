<?php

use App\Domains\Purchases\Models\Expense;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;

beforeEach(function () {
    purchaseFixtures($this);

    $this->invoice = Invoice::factory()->create([
        'company_id' => $this->companyId,
        'total' => 50000,
        'base_total' => 50000,
        'exchange_rate' => 1,
    ]);
});

test('a bill can be linked to an invoice and unlinked again', function () {
    $data = [...purchaseBillPayload($this, 12000), 'invoice_id' => $this->invoice->id];

    $bill = $this->postJson('/api/v1/bills', $data)
        ->assertSuccessful()
        ->assertJsonPath('data.invoice_id', $this->invoice->id)
        ->json('data');

    $this->putJson('/api/v1/bills/'.$bill['id'], [...$data, 'invoice_id' => null])
        ->assertSuccessful()
        ->assertJsonPath('data.invoice_id', null);
});

test('a bill cannot be linked to a deleted invoice or one that does not exist', function () {
    $this->postJson('/api/v1/bills', [...purchaseBillPayload($this), 'invoice_id' => 999999])->assertUnprocessable();

    $this->invoice->delete();

    $this->postJson('/api/v1/bills', [...purchaseBillPayload($this), 'invoice_id' => $this->invoice->id])->assertUnprocessable();
});

test('an expense can be linked to an invoice', function () {
    $expense = Expense::factory()->raw(['amount' => 150, 'exchange_rate' => 1, 'base_amount' => 150, 'invoice_id' => $this->invoice->id]);

    $this->postJson('/api/v1/expenses', $expense)
        ->assertStatus(201)
        ->assertJsonPath('data.invoice_id', $this->invoice->id);

    $this->assertDatabaseHas('expenses', ['invoice_id' => $this->invoice->id, 'amount' => 150]);
});

test('an invoice lists its linked costs, what they cost and what is already billed', function () {
    $expense = Expense::factory()->create([
        'company_id' => $this->companyId,
        'invoice_id' => $this->invoice->id,
        'amount' => 3000,
        'base_amount' => 3000,
    ]);

    $billId = $this->postJson('/api/v1/bills', [...purchaseBillPayload($this, 12000), 'invoice_id' => $this->invoice->id])
        ->assertSuccessful()
        ->json('data.id');

    $costs = $this->getJson('/api/v1/invoices/'.$this->invoice->id)
        ->assertOk()
        ->assertJsonPath('data.linked_costs.total_cost', 15000)
        ->assertJsonPath('data.linked_costs.margin', 35000)
        ->json('data.linked_costs.items');

    expect($costs)->toHaveCount(2)
        ->and(collect($costs)->every(fn (array $cost): bool => $cost['billed'] === false))->toBeTrue();

    InvoiceItem::factory()->create([
        'invoice_id' => $this->invoice->id,
        'company_id' => $this->companyId,
        'expense_id' => $expense->id,
    ]);

    $costs = collect($this->getJson('/api/v1/invoices/'.$this->invoice->id)->json('data.linked_costs.items'));

    expect($costs->firstWhere('type', 'expense')['billed'])->toBeTrue()
        ->and($costs->firstWhere('type', 'bill')['id'])->toBe($billId)
        ->and($costs->firstWhere('type', 'bill')['billed'])->toBeFalse();
});

test('cloning an invoice does not carry the billed costs over', function () {
    $expense = Expense::factory()->create(['company_id' => $this->companyId, 'invoice_id' => $this->invoice->id]);
    InvoiceItem::factory()->create(['invoice_id' => $this->invoice->id, 'company_id' => $this->companyId, 'expense_id' => $expense->id]);

    $cloneId = $this->postJson('/api/v1/invoices/'.$this->invoice->id.'/clone')->assertSuccessful()->json('data.id');

    expect(InvoiceItem::where('invoice_id', $cloneId)->whereNotNull('expense_id')->exists())->toBeFalse();
});

test('an existing expense or bill can be attached to an invoice and detached again', function () {
    $expense = Expense::factory()->create(['company_id' => $this->companyId, 'invoice_id' => null]);
    $billId = $this->postJson('/api/v1/bills', purchaseBillPayload($this, 5000))->assertSuccessful()->json('data.id');

    $this->postJson("/api/v1/invoices/{$this->invoice->id}/linked-costs", ['type' => 'expense', 'id' => $expense->id])
        ->assertOk()->assertJson(['success' => true]);
    $this->postJson("/api/v1/invoices/{$this->invoice->id}/linked-costs", ['type' => 'bill', 'id' => $billId])
        ->assertOk();

    expect($expense->fresh()->invoice_id)->toBe($this->invoice->id);
    $this->getJson("/api/v1/bills/{$billId}")->assertJsonPath('data.invoice_id', $this->invoice->id);

    $this->deleteJson("/api/v1/invoices/{$this->invoice->id}/linked-costs/expense/{$expense->id}")->assertOk();
    $this->deleteJson("/api/v1/invoices/{$this->invoice->id}/linked-costs/bill/{$billId}")->assertOk();

    expect($expense->fresh()->invoice_id)->toBeNull();
    $this->getJson("/api/v1/bills/{$billId}")->assertJsonPath('data.invoice_id', null);
});

test('a cost claimed by another invoice is refused, and so is detaching one that is billed', function () {
    $other = Invoice::factory()->create(['company_id' => $this->companyId]);
    $expense = Expense::factory()->create(['company_id' => $this->companyId, 'invoice_id' => $other->id]);

    $this->postJson("/api/v1/invoices/{$this->invoice->id}/linked-costs", ['type' => 'expense', 'id' => $expense->id])
        ->assertUnprocessable();
    $this->deleteJson("/api/v1/invoices/{$this->invoice->id}/linked-costs/expense/{$expense->id}")->assertUnprocessable();

    InvoiceItem::factory()->create(['invoice_id' => $other->id, 'company_id' => $this->companyId, 'expense_id' => $expense->id]);

    $this->deleteJson("/api/v1/invoices/{$other->id}/linked-costs/expense/{$expense->id}")->assertUnprocessable();
    expect($expense->fresh()->invoice_id)->toBe($other->id);
});

test('the expense and bill lists show their invoice and can be narrowed to unlinked costs', function () {
    $linked = Expense::factory()->create(['company_id' => $this->companyId, 'invoice_id' => $this->invoice->id]);
    $free = Expense::factory()->create(['company_id' => $this->companyId, 'invoice_id' => null]);

    $rows = collect($this->getJson('/api/v1/expenses?limit=50')->assertOk()->json('data'));
    expect($rows->firstWhere('id', $linked->id)['invoice']['invoice_number'])->toBe($this->invoice->invoice_number);

    $unlinked = collect($this->getJson('/api/v1/expenses?unlinked=1&limit=50')->json('data'))->pluck('id');
    expect($unlinked)->toContain($free->id)->not->toContain($linked->id);

    $billId = $this->postJson('/api/v1/bills', [...purchaseBillPayload($this), 'invoice_id' => $this->invoice->id])->json('data.id');
    $bills = collect($this->getJson('/api/v1/bills')->assertOk()->json('data'));
    expect($bills->firstWhere('id', $billId)['invoice']['id'])->toBe($this->invoice->id);
    expect($this->getJson('/api/v1/bills?unlinked=1')->json('data'))->toBe([]);
});
