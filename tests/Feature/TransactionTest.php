<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Service;
use App\Models\Transaction;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->cashier());
    }

    public function test_cash_sale_calculates_change_and_unique_invoice(): void
    {
        $first = $this->postJson('/api/transactions', $this->salePayload())->assertCreated();
        $first->assertJsonPath('data.total', 30000)
            ->assertJsonPath('data.change_amount', 20000)
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.plate_number', 'L 1234 AB')
            ->assertJsonPath('data.invoice_number', 'INV-'.today()->format('Ymd').'-0001');
        $this->postJson('/api/transactions', $this->salePayload())->assertJsonPath('data.invoice_number', 'INV-'.today()->format('Ymd').'-0002');
    }

    public function test_retry_with_same_key_never_saves_twice(): void
    {
        $payload = $this->salePayload();
        $id = $this->postJson('/api/transactions', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/transactions', $payload)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('transactions', 1);

        // Kunci sama tetapi isi berbeda: ditolak dan menunjuk ke transaksi yang sudah tersimpan.
        $this->postJson('/api/transactions', [...$payload, 'cash_received' => 100000])
            ->assertStatus(409)->assertJsonPath('code', 'already_saved')->assertJsonPath('transaction_id', $id);
    }

    public function test_insufficient_cash_leaves_no_partial_data(): void
    {
        $this->postJson('/api/transactions', $this->salePayload(['cash_received' => 29999]))->assertStatus(422)->assertJsonPath('code', 'insufficient_cash');
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_items', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_client_cannot_choose_the_price(): void
    {
        $this->postJson('/api/transactions', $this->salePayload(['expected_total' => 2]))->assertStatus(409)->assertJsonPath('code', 'price_changed');
        Service::first()->update(['is_active' => false]);
        $this->postJson('/api/transactions', $this->salePayload())->assertStatus(409)->assertJsonPath('code', 'service_unavailable');
    }

    public function test_qris_is_not_revenue_until_confirmed(): void
    {
        $id = $this->postJson('/api/transactions', $this->salePayload(['payment_method' => 'qris', 'cash_received' => null]))
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->getJson('/api/dashboard/summary')->assertJsonPath('data.today.revenue.value', 0)->assertJsonPath('data.pending_payments', 1);

        $this->postJson("/api/transactions/{$id}/confirm", ['reference' => 'QR-1'])->assertOk()->assertJsonPath('data.status', 'paid');
        $this->postJson("/api/transactions/{$id}/confirm")->assertOk()->assertJsonPath('data.payment_reference', 'QR-1');
        $this->getJson('/api/dashboard/summary')->assertJsonPath('data.today.revenue.value', 30000);
    }

    public function test_only_admin_can_cancel_paid_sale_and_it_is_audited(): void
    {
        $id = $this->postJson('/api/transactions', $this->salePayload())->json('data.id');
        $this->postJson("/api/transactions/{$id}/cancel", ['reason' => 'salah input'])->assertForbidden();

        $this->loginAs($this->admin());
        $this->postJson("/api/transactions/{$id}/cancel", ['reason' => ''])->assertStatus(422);
        $this->postJson("/api/transactions/{$id}/cancel", ['reason' => 'salah input'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/transactions/{$id}/cancel", ['reason' => 'salah input'])->assertStatus(409);
        $this->postJson("/api/transactions/{$id}/confirm")->assertStatus(409);
        $this->assertDatabaseHas('activity_logs', ['action' => 'transaction.cancel', 'subject_id' => $id, 'user_id' => $this->admin()->id]);
        $this->getJson('/api/reports/daily')->assertJsonPath('data.summary.revenue', 0);
    }

    public function test_price_change_does_not_alter_history(): void
    {
        $id = $this->postJson('/api/transactions', $this->salePayload())->json('data.id');
        $service = Service::first();
        $service->update(['price' => 99000, 'name' => 'Nama Baru']);
        $service->delete();
        $this->getJson("/api/transactions/{$id}")->assertJsonPath('data.total', 30000)
            ->assertJsonPath('data.items.0.unit_price', 15000)->assertJsonPath('data.items.0.service_name', 'Cuci Motor Kecil');
    }

    public function test_filters_customer_link_and_csv_export(): void
    {
        $customer = Customer::create(['name' => 'Budi', 'plate_number' => 'L1234AB']);
        $this->postJson('/api/transactions', $this->salePayload(['note' => '=HYPERLINK("x")']))->assertJsonPath('data.customer.id', $customer->id);
        $this->postJson('/api/transactions', $this->salePayload(['payment_method' => 'transfer', 'cash_received' => null, 'plate_number' => null]));

        $this->getJson('/api/transactions?search=l1234')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/transactions?status=pending&payment_method=transfer')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/transactions?date_to='.today()->subDay()->toDateString())->assertJsonPath('meta.total', 0);
        $this->getJson('/api/transactions?service_id='.Service::first()->id.'&sort=total&direction=asc')->assertJsonPath('meta.total', 2);

        $csv = $this->get('/api/transactions/export?status=paid')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(2, substr_count($csv, "\n"));

        $this->loginAs($this->admin())->getJson('/api/customers?search=budi')->assertJsonPath('data.0.total_transactions', 1)->assertJsonPath('data.0.total_spent', 30000);
        $this->assertSame(Transaction::count(), 2);
    }
}
