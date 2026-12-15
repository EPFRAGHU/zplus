<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\User;
use App\Services\Masters\ClientMerge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_developer_merges_an_agencys_clients_into_the_nihr_client(): void
    {
        $swh = Agency::query()->create(['code' => 'SWH', 'name' => 'SWACHHA']);
        $zps = Agency::query()->create(['code' => 'ZPS', 'name' => 'M/S Z Plus Surakhya Seva']);
        $icmr = Client::query()->create(['agency_id' => $swh->id, 'name' => 'ICMR-NIHR (RMRCBB), Bhubaneswar', 'short_code' => 'ICMR']);
        $ccrh = Client::query()->create(['agency_id' => $swh->id, 'name' => 'CCRH GOVT OF INDIA', 'short_code' => 'CCRH']);
        $hta = Client::query()->create(['agency_id' => $swh->id, 'name' => 'Regional Resource Hub for HTA', 'short_code' => 'HTA']);
        $zClient = Client::query()->create(['agency_id' => $zps->id, 'name' => 'Z client', 'short_code' => 'ZC']);
        foreach ([[$icmr, 'GEMC-1'], [$ccrh, 'GEMC-2'], [$hta, 'GEMC-3']] as [$c, $no]) {
            GemContract::query()->create(['agency_id' => $swh->id, 'client_id' => $c->id, 'bid_no' => 'B-'.$no, 'contract_no' => $no]);
        }
        Employee::query()->create(['emp_code' => 'SW-1001', 'name' => 'Staff', 'agency_id' => $swh->id, 'client_id' => $ccrh->id, 'status' => 'active']);
        $payer = User::factory()->create();
        $receipt = \App\Models\PaymentReceipt::query()->create(['agency_id' => $swh->id, 'client_id' => $ccrh->id, 'gem_contract_id' => GemContract::query()->where('contract_no', 'GEMC-2')->value('id'),
            'mode' => 'neft', 'utr_no' => 'UTRMERGE', 'credit_date' => '2026-11-20', 'amount' => '100.00', 'status' => 'pending', 'entered_by' => $payer->id]);

        $dev = $this->makeDeveloper(User::factory()->create());
        $this->actingAs($dev)->get(route('clients.merge'))->assertOk()->assertSee('CCRH GOVT OF INDIA')->assertSee('name="merge[]"', false);
        $this->get(route('clients.index'))->assertSee('Merge into one client');

        $form = ['agency_id' => $swh->id, 'target_id' => $icmr->id, 'name' => 'The Administrative Officer'];
        $this->post(route('clients.merge.store'), $form + ['confirm' => 'merge', 'merge' => [$ccrh->id]])->assertSessionHasErrors('confirm');
        $this->post(route('clients.merge.store'), $form + ['confirm' => 'MERGE'])->assertSessionHasErrors('merge');   // nothing ticked
        $this->post(route('clients.merge.store'), $form + ['confirm' => 'MERGE', 'merge' => [$icmr->id]])->assertSessionHasErrors('merge');   // only the one kept
        $this->assertSame(3, Client::query()->where('agency_id', $swh->id)->count());

        // Owner, 15 Dec 2026: only the ticked duplicate (CCRH) is merged; HTA, not ticked, stays as it is.
        $this->post(route('clients.merge.store'), $form + ['confirm' => 'MERGE', 'merge' => [$ccrh->id]])->assertRedirect(route('clients.merge'))
            ->assertSessionHas('status', 'SWACHHA: 1 client(s) merged into The Administrative Officer. Moved 1 work orders, 1 employees, 0 tax invoices and 1 payments.');
        $this->assertSame($icmr->id, $receipt->fresh()->client_id);   // payments move too
        $this->assertNull(Client::query()->find($ccrh->id));
        $this->assertEqualsCanonicalizing(['The Administrative Officer', 'Regional Resource Hub for HTA'], Client::query()->where('agency_id', $swh->id)->pluck('name')->all());
        $this->assertSame([$icmr->id, $hta->id], GemContract::query()->distinct()->orderBy('client_id')->pluck('client_id')->all());
        $this->assertSame($icmr->id, Employee::query()->value('client_id'));
        $this->assertSame('Z client', $zClient->fresh()->name);   // the other agency is untouched
        $this->assertDatabaseHas('activity_logs', ['action' => 'client_merged']);
    }

    public function test_only_the_developer_can_merge(): void
    {
        $swh = Agency::query()->create(['code' => 'SWH', 'name' => 'SWACHHA']);
        $c = Client::query()->create(['agency_id' => $swh->id, 'name' => 'C', 'short_code' => 'C']);
        $owner2 = User::factory()->create(['role' => 'admin']);
        $owner2->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($owner2)->get(route('clients.merge'))->assertForbidden();
        $this->post(route('clients.merge.store'), ['agency_id' => $swh->id, 'target_id' => $c->id, 'name' => 'X', 'confirm' => 'MERGE'])->assertForbidden();
        $this->assertSame('C', $c->fresh()->name);
    }
}
