<?php

namespace App\Console\Commands;

use App\Models\Agency;
use App\Models\Post;
use App\Support\Activity\Activity;
use App\Support\Agency\AgencyContext;
use Illuminate\Console\Command;

/**
 * Sets "most duties a day" on the Z Plus posts from their designations (owner, 20 Dec 2026): DEO / MTS 2; security
 * guard, housekeeping, sweeper, labour 3. Only posts still at 1 are changed; SWACHHA posts are never touched.
 * A preview unless --apply. Changes no bill or pay by itself: it only allows the 2 / 3 duty codes in attendance.
 */
class SetZplusDuties extends Command
{
    protected $signature = 'zplus:set-duties {--apply : save (otherwise a preview only)}';

    protected $description = 'Z Plus posts: allow 2 duties a day for DEO / MTS and 3 for guard, housekeeping, labour';

    public function handle(): int
    {
        return AgencyContext::unscoped(function () {
            $agency = Agency::query()->get()->first->isZplus();
            if (! $agency) {
                $this->error('No Z Plus agency (code ZPS) found.');

                return self::FAILURE;
            }
            $posts = Post::query()->with('project.contract')->where('max_duties', 1)
                ->whereHas('project.contract', fn ($q) => $q->where('agency_id', $agency->id))->get()
                ->map(fn (Post $p) => [$p, Post::suggestedDuties((string) $p->designation)])->filter(fn ($x) => $x[1] > 1)->values();
            $this->table(['Work order', 'Project', 'Post', 'Most duties a day'], $posts->map(fn ($x) => [$x[0]->project->contract->contract_no, $x[0]->project->code, $x[0]->designation, '1 → '.$x[1]])->all());
            if (! $this->option('apply')) {
                $this->info($posts->count().' post(s) would change. Run again with --apply to save.');

                return self::SUCCESS;
            }
            foreach ($posts as [$post, $n]) {
                $post->update(['max_duties' => $n]);
            }
            Activity::log('updated', null, [], 'Most duties a day set on '.$posts->count().' Z Plus post(s) from their designations', section: 'Masters', label: 'zplus:set-duties');
            $this->info($posts->count().' post(s) saved.');

            return self::SUCCESS;
        });
    }
}
