<?php

namespace App\Support\Filters;

use App\Models\Post;
use App\Models\Project;
use App\Models\ProjectIncharge;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Project In-charge and Post (designation) filters, the same on every page (owner, 21 Dec 2026). Both narrow to
 * projects: a PI's projects, or the projects that have a post of that designation. Agency-scoped through the models.
 */
final class ExtraFilters
{
    public static function incharges(): Collection
    {
        return ProjectIncharge::query()->orderBy('name')->get(['id', 'agency_id', 'name']);
    }

    /** @return list<string> designations in use, A–Z, one per spelling ignoring case / extra spaces */
    public static function designations(): array
    {
        return Post::query()->whereNotNull('designation')->pluck('designation')
            ->map(fn ($d) => trim(preg_replace('/\s+/', ' ', (string) $d)))->filter()
            ->unique(fn ($d) => mb_strtolower($d))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    public static function pi(Request $r): ?int
    {
        return $r->integer('pi') ?: null;
    }

    public static function post(Request $r): ?string
    {
        $p = trim((string) $r->query('post', ''));

        return $p === '' ? null : $p;
    }

    /** Project ids the PI / post filters allow, or null when neither is set. */
    public static function projectIds(Request $r): ?array
    {
        $pi = self::pi($r);
        $post = self::post($r);
        if (! $pi && ! $post) {
            return null;
        }

        return Project::query()
            ->when($pi, fn ($q, $id) => $q->where('project_incharge_id', $id))
            ->when($post, fn ($q, $d) => $q->whereHas('posts', fn ($p) => self::designationIs($p, $d)))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Posts of this designation (case and spaces ignored). */
    public static function designationIs($q, string $designation)
    {
        return $q->whereRaw('lower(trim(designation)) = ?', [mb_strtolower(trim(preg_replace('/\s+/', ' ', $designation)))]);
    }
}
