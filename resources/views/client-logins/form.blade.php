@php($editing = $login->exists)
<x-layouts.app :title="$editing ? 'Edit '.$login->name : 'Add client login'" :crumb="'Setup / <a href=\''.route('client-logins.index').'\'>Client logins</a>'" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-person-badge"></i></div>
    <div class="me-auto"><h1>{{ $editing ? 'Edit '.$login->name : 'Add client login' }}</h1>
      <p>A <b>view-only</b> login for the client's officer (for example the Administrative Officer of ICMR). It sees only the client chosen here: never another client, the other company, salaries or bank details.</p></div>
    <div class="wo-actions d-flex gap-2"><a class="btn wo-btn-line" href="{{ route('client-logins.index') }}">Cancel</a><button class="btn wo-btn-primary" form="client-login-form">{{ $editing ? 'Save login' : 'Add login' }}</button></div>
  </div>
  <form method="post" action="{{ $editing ? route('client-logins.update', $login->id) : route('client-logins.store') }}" id="client-login-form" class="wo-form">
    @csrf @if($editing) @method('PUT') @endif
    <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>1</span>Officer and client</h2>
    <div class="row g-3">
      <x-field name="name" label="Name and designation" :value="$login->name" required col="col-md-4" hint="e.g. S. Mishra, Administrative Officer" />
      <x-field name="email" label="E-mail (used to sign in)" type="email" :value="$login->email" required col="col-md-4" />
      <x-field name="phone" label="Mobile" :value="$login->phone" col="col-md-4" />
      <div class="col-md-8">
        <label class="form-label" for="f-client">Client this login may view <span class="text-danger">*</span></label>
        <select id="f-client" name="client_id" class="form-select @error('client_id') is-invalid @enderror" required>
          <option value="">Choose…</option>
          @foreach($clients as $c)<option value="{{ $c->id }}" @selected((string) old('client_id', $login->client_id) === (string) $c->id)>{{ $c->name }} · {{ $c->agency?->name }}</option>@endforeach
        </select>
        @error('client_id')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">All projects of this client. A client served by both companies is a separate record for each: choose the one of the company whose staff the officer should see.</div>@enderror
      </div>
      <div class="col-md-4">
        <label class="form-label" for="f-password">{{ $editing ? 'New temporary password' : 'Temporary password' }} @unless($editing)<span class="text-danger">*</span>@endunless</label>
        <input id="f-password" type="text" name="password" autocomplete="new-password" class="form-control @error('password') is-invalid @enderror" @required(! $editing)>
        @error('password')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">At least 8 characters with letters and numbers. {{ $editing ? 'Leave blank to keep the current password. ' : '' }}The officer must change it at first sign-in.</div>@enderror
      </div>
      <div class="col-md-4 d-flex align-items-end">
        <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="f-active" name="active" value="1" @checked(old('active', $login->active ?? true))>
          <label class="form-check-label" for="f-active">Active (can sign in)</label></div>
      </div>
    </div></div>
    <div class="wo-card p-3 small text-secondary"><b>What the officer sees:</b> their client's work orders and projects now; staff on post (with UAN and ESIC IP), approved attendance, sent sub-bills and tax invoices, payment status and EPF/ESIC challans are being added. <b>Never:</b> bank accounts, Aadhaar, PAN, phone numbers, pay rates, salary sheets, drafts, other clients or the other company. The login cannot change anything.</div>
  </form>
  </div>
</x-layouts.app>
