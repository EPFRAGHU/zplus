<x-layouts.app :title="$employee->name" :crumb="'Masters / <a href=\''.route('employees.index').'\'>Employees</a>'" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-person"></i></div>
    <div class="me-auto"><h1>{{ $employee->name }} <span class="mono small text-secondary">{{ $employee->emp_code }}</span> <x-status :value="$employee->status" />@if($employee->leaveOn(now())) <span class="badge c-LV fs-6">On leave</span>@endif @if($employee->is_reliever) <span class="badge text-bg-warning fs-6">Reliever · not paid</span>@endif @if($employee->pay_by_hand) <span class="badge text-bg-secondary fs-6">Paid by hand</span>@endif</h1>
      <p>Agency: <b class="text-body">{{ $employee->agency?->name ?? '—' }}</b> · Client: <b class="text-body">{{ $employee->client?->name ?? 'not assigned' }}</b>
        @if($employee->post)· work order <a class="mono" href="{{ route('contracts.show', $employee->post->project->contract) }}">{{ $employee->post->project->contract->contract_no }}</a>@endif</p></div>
    <div class="wo-actions d-flex gap-2 flex-wrap align-items-center">
    @can('manage-masters')
    @if($employee->post)<a class="btn wo-btn-pdf" href="{{ route('employees.appointment-letter', $employee) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Appointment letter</a> <x-word-button :href="route('employees.appointment-letter', $employee)" label="Appointment letter (Word)" />@endif
    <a class="btn btn-primary" href="{{ route('employees.edit', $employee) }}"><i class="bi bi-pencil me-1"></i>Edit</a>
    @can('show-delete')<x-delete-button :action="route('employees.destroy', $employee)" :small="false" label="Delete employee" :blocked="\App\Support\SafeDelete::employee($employee)" :confirm="'Delete '.$employee->emp_code.' '.$employee->name.'? Only for a record entered by mistake.'" />@endcan
  @endcan
    </div>
  </div>
  <div class="wo-kpis">
    <div class="wo-kpi k-blue"><i class="bi bi-person-badge"></i><div><div class="l">Post</div><div class="v"><span style="font-size:.92rem;line-height:1.25;display:block">{{ $employee->post?->designation ?? '—' }}</span></div></div></div>
    <div class="wo-kpi k-violet"><i class="bi bi-diagram-3"></i><div><div class="l">Project</div><div class="v"><span style="font-size:1rem">{{ $employee->post?->project->code ?? '—' }}</span></div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-currency-rupee"></i><div><div class="l">Monthly rate</div><div class="v" style="font-size:1.2rem">{{ inr($employee->rate()) }}</div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-calendar-check"></i><div><div class="l">Joined</div><div class="v"><span style="font-size:1.1rem">{{ $employee->joining_date?->format('d M Y') ?? '—' }}</span></div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-bank"></i><div><div class="l">Bank details</div><div class="v" style="font-size:1.2rem">{!! $employee->bankComplete() ? '<span class="text-success">Complete</span>' : '<span class="text-danger">Missing</span>' !!}</div></div></div>
  </div>

  @include('partials.staff-approval')
  <div class="row g-3">
    <div class="col-lg-7">
      <div class="z-card p-3 h-100">
        <div class="row g-3"><div class="col-md-6"><div class="small fw-semibold text-uppercase text-secondary mb-2" style="letter-spacing:.05em">Work</div>
        <dl class="row small mb-0">
          <dt class="col-sm-4 text-secondary fw-normal">Employee ID</dt><dd class="col-sm-8 mono">{{ $employee->emp_code }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Status</dt><dd class="col-sm-8"><x-status :value="$employee->status" /></dd>
          <dt class="col-sm-4 text-secondary fw-normal">Agency</dt><dd class="col-sm-8">{{ $employee->agency?->name ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Client</dt><dd class="col-sm-8">{{ $employee->client?->name ?? 'Not assigned to a client yet' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Post</dt><dd class="col-sm-8">{{ $employee->post?->designation ?? 'Not linked to a post' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Project</dt><dd class="col-sm-8">@if($employee->post)<a href="{{ route('contracts.show', $employee->post->project->contract) }}">{{ $employee->post->project->label() }}</a>@else — @endif</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Work order</dt><dd class="col-sm-8 mono">{{ $employee->post?->project->contract->contract_no ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Monthly rate</dt><dd class="col-sm-8">{{ inr($employee->rate()) }} @if($employee->rate_override)<span class="badge text-bg-light border">differs from post</span>@endif</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Joined</dt><dd class="col-sm-8">{{ $employee->joining_date?->format('d M Y') ?? '—' }}</dd>
          @if($employee->exit_date)<dt class="col-sm-4 text-secondary fw-normal">Last working day</dt><dd class="col-sm-8">{{ $employee->exit_date->format('d M Y') }}</dd>@endif
          @if($rb = $employee->replacedBy)<dt class="col-sm-4 text-secondary fw-normal">Replaced by</dt><dd class="col-sm-8">@if($rb->newEmployee)<a href="{{ route('employees.show', $rb->newEmployee) }}">{{ $rb->newEmployee->name }}</a> ({{ $rb->newEmployee->emp_code }})@endif from {{ $rb->joining_date->format('d M Y') }} · {{ $rb->reasonLabel() }}@if($employee->post) · <a href="{{ route('posts.history', $employee->post) }}">post history</a>@endif</dd>@endif
          @if($rf = $employee->replacementFor)<dt class="col-sm-4 text-secondary fw-normal">Replacement for</dt><dd class="col-sm-8">@if($rf->oldEmployee)<a href="{{ route('employees.show', $rf->oldEmployee) }}">{{ $rf->oldEmployee->name }}</a> ({{ $rf->oldEmployee->emp_code }})@endif, last working day {{ $rf->last_working_day->format('d M Y') }}</dd>@endif
        </dl></div>
        <div class="col-md-6"><div class="small fw-semibold text-uppercase text-secondary mb-2" style="letter-spacing:.05em">Bank &amp; personal</div>
        <dl class="row small mb-0">
          <dt class="col-sm-4 text-secondary fw-normal">Mobile</dt><dd class="col-sm-8">{{ $employee->mobile ?? '—' }}</dd>
          @php($bankWait = \App\Services\Approvals\StaffChanges::pendingBank([$employee->id])[$employee->id] ?? [])
          <dt class="col-sm-4 text-secondary fw-normal">Bank</dt><dd @class(['col-sm-8', 'bank-pending rounded px-1' => $bankWait])>{{ $employee->bank_name ?? '—' }} <span class="mono">{{ $employee->maskedAccount() }}</span><x-show-account :employee="$employee" /> <span class="mono">{{ $employee->ifsc }}</span>
            @if(! $employee->bankComplete())<span class="badge text-bg-danger">Incomplete</span>@endif
            <x-bank-pending :changes="$bankWait" /></dd>
          <dt class="col-sm-4 text-secondary fw-normal">PAN</dt><dd class="col-sm-8 mono">{{ (auth()->user()->can('view-bank-details') ? $employee->pan : $employee->maskedPan()) ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Aadhaar</dt><dd class="col-sm-8 mono">{{ $employee->aadhaar_last4 ? 'XXXX XXXX '.$employee->aadhaar_last4 : '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Salary paid</dt><dd class="col-sm-8"><x-paid-by :employee="$employee" />@if((float) $employee->admin_charges > 0) <span class="small text-secondary ms-1">Admin charges ₹{{ rtrim(rtrim((string) $employee->admin_charges, '0'), '.') }} a month deducted</span>@endif</dd>
          <dt class="col-sm-4 text-secondary fw-normal">EPF / ESIC / TDS</dt><dd class="col-sm-8">@foreach(['pf_applicable' => 'EPF', 'esic_applicable' => 'ESIC', 'tds_applicable' => 'TDS'] as $f => $n)<span class="badge rounded-pill me-1 {{ $employee->{$f} ? 'text-bg-success' : 'text-bg-light border text-secondary' }}">{{ $n }} {{ $employee->{$f} ? 'on' : 'off' }}</span>@endforeach</dd>
        </dl></div></div>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="z-card h-100">
        <div class="z-card-h"><h2>Letters</h2></div>
        <ul class="list-group list-group-flush small">
          @forelse($letters as $l)<li class="list-group-item d-flex justify-content-between"><span>{{ str_replace('_', ' ', ucfirst($l->type)) }}</span><span class="mono">{{ $l->number }}</span></li>
          @empty<li class="list-group-item text-secondary">No letters yet.</li>@endforelse
        </ul>
      </div>
    </div>
    <div class="col-12">
      {{-- Leave from / to and rejoining (owner, 20 Dec 2026): leave days are not shown in attendance and not paid. --}}
      <div class="z-card" id="leave">
        <div class="z-card-h"><h2>Leave</h2>
          @if($onLeave = $employee->leaveOn(now()))<span class="badge c-LV">On leave now · {{ $onLeave->label() }}</span>@else<span class="small text-secondary">Not on leave today.</span>@endif</div>
        <div class="p-3">
          @if($employee->leaves->isNotEmpty())
          <table class="table table-sm align-middle"><thead><tr><th>From</th><th>To</th><th>Rejoined</th><th>Reason</th><th></th></tr></thead><tbody>
            @foreach($employee->leaves as $lv)
              <tr><td>{{ $lv->from_date->format('d.m.Y') }}</td><td>{{ $lv->to_date?->format('d.m.Y') ?? 'open' }}</td>
                <td>@if($lv->rejoin_date){{ $lv->rejoin_date->format('d.m.Y') }}@else
                  @can('manage-masters')<form method="post" action="{{ route('employee-leaves.rejoin', $lv) }}" class="d-flex gap-1">@csrf @method('patch')
                    <input type="date" name="rejoin_date" class="form-control form-control-sm w-auto" required data-no-said><button class="btn btn-sm btn-outline-success">Rejoined</button></form>@else — @endcan @endif</td>
                <td class="small">{{ $lv->reason ?: '—' }}</td>
                <td class="text-end">@can('manage-masters')<form method="post" action="{{ route('employee-leaves.destroy', $lv) }}" onsubmit="return confirm('Remove this leave? The days are shown again in attendance.')">@csrf @method('delete')<button class="btn btn-sm btn-outline-danger">Remove</button></form>@endcan</td></tr>
            @endforeach
          </tbody></table>
          @endif
          @can('manage-masters')
          <form method="post" action="{{ route('employees.leaves.store', $employee) }}" class="row g-2 align-items-end">@csrf
            <div class="col-auto"><label class="form-label small mb-0">On leave from</label><input type="date" name="from_date" class="form-control form-control-sm" required></div>
            <div class="col-auto"><label class="form-label small mb-0">To (blank = not known)</label><input type="date" name="to_date" class="form-control form-control-sm"></div>
            <div class="col"><label class="form-label small mb-0">Reason</label><input name="reason" maxlength="300" class="form-control form-control-sm" placeholder="e.g. Medical, family"></div>
            <div class="col-auto"><button class="btn btn-sm wo-btn-primary">Save leave</button></div>
            <div class="col-12 small text-secondary">Leave days are not shown in attendance and are not paid (code LV). Enter the rejoining date when the person comes back: attendance shows again from that day. Locked months are not changed.</div>
          </form>
          @endcan
        </div>
      </div>
    </div>
    <div class="col-12">
      {{-- Where this record is used (owner, 8 Dec 2026): the same rule as the Delete button. --}}
      @php($used = $usage['attendance']->isNotEmpty() || $usage['lines']->isNotEmpty())
      <div class="z-card" id="usage">
        <div class="z-card-h"><h2>Where this employee is used</h2>
          @if($used)<span class="small text-secondary">Attendance in {{ $usage['attendance']->count() }} month(s) · {{ $usage['lines']->count() }} sub-bill line(s). Kept for the history: to stop using it, set the status to Inactive.</span>
          @else<span class="badge text-bg-success">Not used</span><span class="small text-secondary">No attendance or sub-bill: this record can be deleted (Super Admin, "Show delete options"){{ $letters->isNotEmpty() ? '. Its '.$letters->count().' letter number(s) go with it and are noted in the Activity log' : '' }}.</span>@endif</div>
        @if($sameName->isNotEmpty())
          <div class="alert alert-warning m-3 mb-0 py-2 small"><b>Same name:</b> @foreach($sameName as $o)<a href="{{ route('employees.show', $o) }}" class="mono">{{ $o->emp_code }}</a> {{ $o->name }} ({{ $o->status }})@if(! $loop->last), @endif @endforeach. If one of them is a duplicate, delete the one that is not used, or set it Inactive.</div>
        @endif
        @if($used)
        <div class="row g-0">
          <div class="col-lg-6"><div class="table-responsive"><table class="table table-sm align-middle m-0">
            <thead><tr><th>Attendance month</th><th>Project</th><th class="num">Paid days</th><th>Sheet</th><th>Wage slip</th></tr></thead>
            <tbody>@forelse($usage['attendance'] as $en)<tr><td>{{ $en->sheet->month->format('M Y') }}</td><td><span class="wo-code">{{ $en->sheet->project?->code }}</span></td><td class="num">{{ $en->paid_days }}</td>
              <td><a href="{{ route('attendance.show', $en->sheet) }}">{{ ucfirst($en->sheet->status) }}</a></td>
              {{-- Wage slip of the month (owner, 14 Dec 2026), once the attendance is approved. --}}
              <td class="text-nowrap">@if($en->sheet->status === 'locked')@can('billing')<a class="btn btn-sm wo-btn-pdf py-0 px-2" href="{{ route('wage-register.slips', ['agency' => $employee->agency_id, 'month' => $en->sheet->month->format('Y-m'), 'employee' => $employee->id]) }}" target="_blank"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
                <a class="btn btn-sm wo-btn-word py-0 px-2" href="{{ route('wage-register.slips', ['agency' => $employee->agency_id, 'month' => $en->sheet->month->format('Y-m'), 'employee' => $employee->id, 'format' => 'word']) }}" title="Word"><i class="bi bi-file-earmark-word"></i></a>@endcan @else<span class="small text-secondary">—</span>@endif</td></tr>@empty<tr><td colspan="5" class="text-secondary small">No attendance.</td></tr>@endforelse</tbody>
          </table></div></div>
          <div class="col-lg-6 border-start"><div class="table-responsive"><table class="table table-sm align-middle m-0">
            <thead><tr><th>Sub-bill</th><th>Month</th><th class="num">Days</th><th class="num">Amount</th></tr></thead>
            <tbody>@forelse($usage['lines'] as $l)<tr><td><a class="mono" href="{{ route('invoices.show', $l->invoice) }}">{{ $l->invoice->invoice_no }}</a></td><td>{{ $l->invoice->month?->format('M Y') }}</td><td class="num">{{ $l->paid_days }}</td><td class="num">{{ inr($l->amount) }}</td></tr>@empty<tr><td colspan="4" class="text-secondary small">No sub-bill lines.</td></tr>@endforelse</tbody>
          </table></div></div>
        </div>
        @endif
      </div>
    </div>
    <div class="col-12">
      <div class="z-card">
        <div class="z-card-h"><h2>Documents</h2></div>
        <div class="table-responsive"><table class="table align-middle wo-table m-0">
          <thead><tr><th>Type</th><th>File</th><th>Expires</th><th>Uploaded</th><th></th></tr></thead>
          <tbody>
          @forelse($employee->documents as $d)
            <tr><td>{{ \App\Models\Employee::DOCUMENT_TYPES[$d->type] ?? $d->type }}</td>
              <td>@can('view-bank-details')<a href="{{ route('documents.show', $d) }}" target="_blank">{{ $d->original_name }}</a>@else{{ $d->original_name }}@endcan</td>
              <td>@if($d->expires_on)<span class="{{ $d->expires_on->isPast() ? 'text-danger fw-semibold' : '' }}">{{ $d->expires_on->format('d M Y') }}</span>@else — @endif</td>
              <td>{{ $d->created_at->format('d M Y') }}</td>
              <td class="text-end">@can('manage-masters')<form method="post" action="{{ route('documents.destroy', $d) }}" onsubmit="return confirm('Delete this document?')">@csrf @method('delete')<button class="btn btn-sm btn-link text-danger">Delete</button></form>@endcan</td></tr>
          @empty
            <tr><td colspan="5" class="text-secondary text-center py-3">No documents uploaded.</td></tr>
          @endforelse
          </tbody></table></div>
        @can('manage-masters')
        <form method="post" action="{{ route('employees.documents.store', $employee) }}" enctype="multipart/form-data" class="row g-2 p-3 border-top align-items-end">
          @csrf
          <div class="col-md-3"><label class="form-label small text-secondary mb-1" for="doc-type">Type</label><select id="doc-type" name="type" class="form-select form-select-sm">@foreach(\App\Models\Employee::DOCUMENT_TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
          <div class="col-md-5"><label class="form-label small text-secondary mb-1" for="doc-file">File (PDF, JPG or PNG, up to 5 MB)</label><input id="doc-file" type="file" name="file" class="form-control form-control-sm" required accept=".pdf,.jpg,.jpeg,.png"></div>
          <div class="col-md-2"><label class="form-label small text-secondary mb-1" for="doc-exp">Expires on</label><input id="doc-exp" type="date" name="expires_on" class="form-control form-control-sm"></div>
          <div class="col-md-2 d-grid"><button class="btn btn-sm btn-outline-primary">Upload</button></div>
        </form>
        @endcan
      </div>
    </div>
  </div>
  </div>
</x-layouts.app>
