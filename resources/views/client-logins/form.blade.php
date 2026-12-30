@php($editing = $login->exists)
<x-layouts.app :title="$editing ? 'Edit '.$login->name : 'Add client login'" :crumb="'Setup / <a href=\''.route('client-logins.index').'\'>Client logins</a>'" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-person-badge"></i></div>
    <div class="me-auto"><h1>{{ $editing ? 'Edit '.$login->name : 'Add client login' }}</h1>
      <p>A <b>view-only</b> login for the client's officer (for example the Administrative Officer of ICMR). It sees only the clients ticked here, one at a time: never another client, salaries or bank details.</p></div>
    <div class="wo-actions d-flex gap-2"><a class="btn wo-btn-line" href="{{ route('client-logins.index') }}">Cancel</a><button class="btn wo-btn-primary" form="client-login-form">{{ $editing ? 'Save login' : 'Add login' }}</button></div>
  </div>
  <form method="post" action="{{ $editing ? route('client-logins.update', $login->id) : route('client-logins.store') }}" id="client-login-form" class="wo-form">
    @csrf @if($editing) @method('PUT') @endif
    @php($shared = $editing && $elsewhere->isNotEmpty() && \App\Support\Agency\AgencyContext::id() !== null)
    <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>1</span>Officer and client</h2>
    @if($shared)<div class="alert alert-info small py-2">This login is also linked to the other company's clients. Here you can only tick or untick <b>your company's clients</b>. Its name, e-mail, password and Active switch can be changed by a Super Admin working in <b>Both companies</b>.</div>@endif
    <fieldset @disabled($shared) class="contents">
    <div class="row g-3">
      <x-field name="name" label="Name and designation" :value="$login->name" required col="col-md-4" hint="e.g. S. Mishra, Administrative Officer" />
      <x-field name="email" label="E-mail (used to sign in)" type="email" :value="$login->email" required col="col-md-4" :hint="$login->exists ? null : 'If this officer already has a client login (e.g. made by the other company), use the same e-mail: your clients are linked to it.'" />
      <x-field name="phone" label="Mobile" :value="$login->phone" col="col-md-4" />
      </div></fieldset><div class="row g-3 mt-0">
      <div class="col-md-8">
        <span class="form-label d-block">Clients this login may view <span class="text-danger">*</span></span>
        @php($chosen = array_map('intval', old('clients', $ticked)))
        <div class="row g-2 @error('clients') is-invalid @enderror">
          @foreach($clients as $c)
            <div class="col-md-6"><div class="form-check border rounded p-2 ps-4 h-100">
              <input class="form-check-input" type="checkbox" name="clients[]" value="{{ $c->id }}" id="c-{{ $c->id }}" @checked(in_array($c->id, $chosen, true))>
              <label class="form-check-label" for="c-{{ $c->id }}"><b>{{ $c->name }}</b><br><span class="small text-secondary">{{ $c->agency?->name }}</span></label>
            </div></div>
          @endforeach
        </div>
        @error('clients')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        @if($elsewhere->isNotEmpty())
          <div class="small mt-2"><i class="bi bi-link-45deg"></i> Also linked by the other company (kept as it is): @foreach($elsewhere as $c)<b>{{ $c->name }}</b> ({{ $c->agency?->name }})@if(! $loop->last), @endif @endforeach</div>
        @endif
        <div class="form-text">All projects of each ticked client. A client served by both companies is a separate record for each: tick both records (e.g. ICMR of SWACHHA and ICMR of Z Plus) and the officer switches between them after signing in. You see only your company's clients; the other company ticks its own.</div>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="f-password">{{ $editing ? 'New temporary password' : 'Temporary password' }} @unless($editing)<span class="text-danger">*</span>@endunless</label>
        <input id="f-password" type="text" name="password" @disabled($shared) autocomplete="new-password" class="form-control @error('password') is-invalid @enderror" @required(! $editing)>
        @error('password')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">At least 8 characters with letters and numbers. {{ $editing ? 'Leave blank to keep the current password. ' : '' }}The officer must change it at first sign-in.</div>@enderror
      </div>
      <div class="col-md-4 d-flex align-items-end">
        <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="f-active" name="active" @disabled($shared) value="1" @checked(old('active', $login->active ?? true))>
          <label class="form-check-label" for="f-active">Active (can sign in)</label></div>
      </div>
    </div></div>
    <div class="wo-card p-3 small text-secondary"><b>What the officer sees:</b> their client's work orders and projects, staff on post (with UAN and ESIC IP), replacements, approved attendance, sent sub-bills and tax invoices with payments received, and EPF / ESIC challans, logbooks and feedback. <b>Never:</b> bank accounts, Aadhaar, PAN, phone numbers, pay rates, salary sheets, drafts, other clients or the other company. The login cannot change anything.</div>
  </form>
  </div>
</x-layouts.app>
