<?php

namespace App\Console\Commands;

use App\Models\Agency;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\User;
use App\Support\Activity\Activity;
use App\Support\Agency\AgencyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off set-up of the Archaeological Survey of India (ASI) work orders of Z Plus (owner, 9 Dec 2026): 7 GeM
 * contracts, one per unit (US-I … US-VII), each with one project and one "Unskilled" post paid per day, as in the
 * owner's October 2026 bills. Contracts that already exist (same contract number) are left as they are. Staff are not
 * added here: enter them on the posts (Data Upload or Fill vacancy). Without --apply it only shows what it would do.
 */
class SetupAsiWorkOrders extends Command
{
    protected $signature = 'zplus:setup-asi {--apply : save (otherwise a preview only)}';

    protected $description = 'Create the 7 ASI work orders of Z Plus with their project and Unskilled day-rate post (preview unless --apply)';

    /** Unit, GeM contract number, contract date, staff sanctioned, rate per day (₹). From the October 2026 bills. */
    public const UNITS = [
        ['US-I', 'GEMC-511687779673659', '2026-06-27', 2, '556'],
        ['US-II', 'GEMC-511687766773118', '2026-07-08', 1, '483'],
        ['US-III', 'GEMC-511687762780449', '2026-07-09', 1, '483'],
        ['US-IV', 'GEMC-511687722775736', '2026-07-21', 2, '483'],
        ['US-V', 'GEMC-511687772493629', '2026-07-08', 3, '483'],
        ['US-VI', 'GEMC-511687739931758', '2026-07-08', 3, '483'],
        ['US-VII', 'GEMC-511687715503614', '2026-07-09', 2, '483'],
    ];

    public const CLIENT = [
        'name' => 'Archaeological Survey of India', 'short_code' => 'ASI', 'letter_code' => 'ASI',
        'addressee' => 'The Assistant Superintending Archaeologist',
        'billing_address' => "First Floor, Puratatwa Bhawan, Samantarapur,\nBhubaneswar", 'district' => 'Khordha', 'state_code' => '21',
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        return AgencyContext::unscoped(function () use ($apply) {
            $agency = Agency::query()->where('code', 'ZPS')->first();
            if (! $agency) {
                $this->error('Agency Z Plus (code ZPS) not found.');

                return self::FAILURE;
            }
            $user = User::query()->where('is_developer', true)->first() ?? User::query()->orderBy('id')->first();
            $client = Client::query()->where('agency_id', $agency->id)->where('name', 'like', '%Archaeological Survey%')->orderBy('id')->first();
            $this->line($client ? "Client: {$client->name} (already there, id {$client->id})" : 'Client: '.self::CLIENT['name'].' (will be added)');

            $rows = [];
            DB::beginTransaction();
            try {
                if (! $client) {
                    $client = Client::query()->create(self::CLIENT + ['agency_id' => $agency->id, 'status' => 'active']);
                    $apply && Activity::log('created', $client, [], 'Client added by zplus:setup-asi', $user, section: 'Masters');
                }
                foreach (self::UNITS as [$unit, $no, $date, $qty, $rate]) {
                    if (GemContract::query()->where('contract_no', $no)->exists()) {
                        $rows[] = [$unit, $no, $date, $qty, $rate, 'already there: left as it is'];

                        continue;
                    }
                    $contract = GemContract::query()->create([
                        'agency_id' => $agency->id, 'client_id' => $client->id, 'contract_type' => 'online', 'bid_no' => '', 'contract_no' => $no,
                        'contract_date' => $date, 'billing_type' => 'daily', 'sac_code' => '998514', 'service_charge_percent' => '3.85',
                        'service_charge_includes_gst' => true, 'gst_percent' => '18', 'epf_percent' => '13', 'esic_percent' => '3.25',
                        'inter_state' => false, 'status' => 'active',
                    ]);
                    $project = $contract->projects()->create(['name' => "ASI {$unit}, Bhubaneswar", 'code' => "ASI-{$unit}", 'location' => 'Bhubaneswar']);
                    $project->posts()->create(['designation' => 'Unskilled', 'sanctioned_qty' => $qty, 'shifts_per_day' => 1, 'rate' => $rate, 'man_day_rate' => true]);
                    // Standard Z Plus pay rules: at most 26 / 27 days paid, EPF on wages (owner, 9 Dec 2026)
                    \App\Models\WageRule::query()->create(['agency_id' => $agency->id, 'gem_contract_id' => $contract->id, 'day_cap' => true, 'epf_base' => 'wages', 'extra_hour_mode' => 'double', 'updated_by' => $user?->id]);
                    if ($apply) {
                        Activity::log('created', $contract, [], "ASI work order {$no} ({$unit}) added by zplus:setup-asi: project ASI-{$unit}, {$qty} Unskilled at ₹{$rate}/day", $user, section: 'Work orders');
                    }
                    $rows[] = [$unit, $no, $date, $qty, $rate, $apply ? 'added' : 'would be added'];
                }
                $apply ? DB::commit() : DB::rollBack();
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $this->table(['Unit', 'Contract no.', 'Date', 'Staff', '₹/day', 'Result'], $rows);
            $this->info($apply ? 'Saved. Now add the staff on each post (Data Upload or Fill vacancy).' : 'Preview only: nothing saved. Run again with --apply to save.');

            return self::SUCCESS;
        });
    }
}
