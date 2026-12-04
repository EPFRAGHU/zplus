@props(['employee'])
{{-- "Show" the full account number on click (owner, 4 Dec 2026): only for those who may see bank details, fetched when
     clicked (never in the page itself), every reveal recorded in the Activity log. "Hide" puts the mask back. --}}
@if($employee->exists && $employee->account_last4)
  @can('view-bank-details')
    <span class="acct-reveal" data-url="{{ route('employees.account-number', $employee) }}" data-mask="{{ $employee->maskedAccount() }}">
      <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline acct-btn"><i class="bi bi-eye me-1"></i>Show</button></span>
    @once
      <script>
      document.addEventListener('click', async function (e) {
        const btn = e.target.closest('.acct-reveal .acct-btn'); if (!btn) return;
        e.preventDefault();
        const box = btn.closest('.acct-reveal');
        if (box.dataset.shown) { box.querySelector('.acct-num')?.remove(); delete box.dataset.shown; btn.innerHTML = '<i class="bi bi-eye me-1"></i>Show'; return; }
        btn.disabled = true;
        try {
          const res = await fetch(box.dataset.url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) } });
          if (!res.ok) { btn.textContent = 'Not allowed'; return; }
          const num = document.createElement('span'); num.className = 'acct-num mono fw-semibold ms-1'; num.textContent = (await res.json()).account_number;
          box.prepend(num); box.dataset.shown = '1'; btn.innerHTML = '<i class="bi bi-eye-slash me-1"></i>Hide';
        } finally { btn.disabled = false; }
      });
      </script>
    @endonce
  @endcan
@endif
