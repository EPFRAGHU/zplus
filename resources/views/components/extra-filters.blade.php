{{-- Project In-charge / Post / search cards for any filter bar (owner, 21 Dec 2026). $show picks the parts. --}}
@props(['show' => ['pi', 'post'], 'search' => null])
@if(in_array('pi', $show, true))
  <label class="wo-pick"><span>Project In-charge</span>
    <select name="pi" class="form-select"><option value="">All PIs</option>@foreach(\App\Support\Filters\ExtraFilters::incharges() as $pi)<option value="{{ $pi->id }}" @selected(request()->integer('pi') === $pi->id)>{{ $pi->name }}</option>@endforeach</select></label>
@endif
@if(in_array('post', $show, true))
  <label class="wo-pick"><span>Post</span>
    <select name="post" class="form-select"><option value="">All posts</option>@foreach(\App\Support\Filters\ExtraFilters::designations() as $d)<option value="{{ $d }}" @selected(mb_strtolower((string) request('post')) === mb_strtolower($d))>{{ $d }}</option>@endforeach</select></label>
@endif
@if($search)
  <div class="wo-search"><i class="bi bi-search"></i><input class="form-control" name="q" value="{{ request('q') }}" placeholder="{{ $search }}" aria-label="Search"></div>
@endif
