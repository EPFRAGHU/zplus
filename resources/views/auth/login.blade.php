<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · GuardSeva</title>
<meta name="description" content="GuardSeva: manpower records, attendance, GeM billing and payroll.">
@include('partials.favicon')
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
<link href="{{ asset('css/login.css') }}?v={{ \App\Support\Release::version() }}" rel="stylesheet">
</head>
{{-- Sign-in page (owner, 4 Dec 2026): split screen, GuardSeva branding. The form still posts to the same /login
     (AuthController@login: CSRF, rate limits, account lock, role redirects). No "remember me" on purpose: office PCs are shared. --}}
<body class="gs-login">
<div class="gs-split">
  {{-- Left panel (v2.97.0): plain navy, the product named and the month's real order of work; no decoration, no sample figures. --}}
  <aside class="gs-brand">
    <div class="gs-logo"><span class="gs-mark"><i class="bi bi-shield-check" aria-hidden="true"></i></span><span><b>GuardSeva</b><small>Manpower records and GeM billing</small></span></div>
    <div class="gs-pitch">
      <h1>Attendance, billing and payroll for your agencies, month by month.</h1>
      <p>One place for staff records, the monthly attendance certificate, sub-bills and tax invoices, salary payouts and statutory returns.</p>
      <ol class="gs-steps">
        <li><b>Attendance</b><span>Entered, checked and approved by the owner</span></li>
        <li><b>Sub-bills</b><span>Made per project from the approved attendance</span></li>
        <li><b>Tax invoice</b><span>One per work order, combining its sub-bills</span></li>
        <li><b>Payments</b><span>Each bank credit matched to its bills, with TDS</span></li>
      </ol>
    </div>
    <div class="gs-brand-foot">© {{ now()->year }} GuardSeva</div>
  </aside>

  <main class="gs-panel">
    <div class="gs-form-wrap">
      <div class="gs-mobile-logo"><span class="gs-mark"><i class="bi bi-shield-check"></i></span><b>GuardSeva</b></div>

      <form method="post" action="{{ url('/login') }}" class="gs-box" id="gs-form" novalidate>
        @csrf
        <h2>Welcome back</h2>
        <p class="gs-sub">Enter your details to access your workspace.</p>

        <div class="gs-field">
          <label for="email">Email</label>
          <div class="gs-input"><i class="bi bi-envelope"></i>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" inputmode="email" spellcheck="false"
              placeholder="you@example.com" @class(['is-invalid' => $errors->has('email')]) @if($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif></div>
          @error('email')<div class="gs-error" id="email-error" role="alert"><i class="bi bi-x-circle"></i><span>{{ $message }}</span></div>@enderror
        </div>

        <div class="gs-field">
          <label for="password">Password</label>
          <div class="gs-input has-toggle"><i class="bi bi-lock"></i>
            <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="Your password"
              @class(['is-invalid' => $errors->has('password')]) @if($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
            <button type="button" class="gs-eye" id="gs-eye" aria-label="Show password" aria-controls="password" aria-pressed="false"><i class="bi bi-eye"></i></button></div>
          @error('password')<div class="gs-error" id="password-error" role="alert"><i class="bi bi-x-circle"></i><span>{{ $message }}</span></div>@enderror
        </div>

        <div class="gs-row">
          <span class="gs-shared"><i class="bi bi-pc-display"></i><span>On a shared computer, always click <b>Sign out</b> when you finish.</span></span>
          <details class="gs-more"><summary class="gs-link">Forgot password?</summary></details>
        </div>
        <div class="gs-note" id="gs-forgot" hidden>Passwords are set by your administrator. Ask them to reset yours; after signing in you can change it under <b>Change password</b>.</div>

        <button type="submit" class="gs-btn" id="gs-submit"><span class="gs-spin" aria-hidden="true"></span><span class="gs-btn-text">Sign in</span><i class="bi bi-arrow-right" aria-hidden="true"></i></button>

        <div class="gs-secure"><i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
          <span>Secure sign-in over an encrypted connection. After 5 wrong passwords the account is locked for 15 minutes, and every sign-in is recorded.</span></div>
      </form>

      <div class="gs-foot">
        <details class="gs-more"><summary class="gs-link">Privacy Policy</summary>
          <div class="gs-note">This is a private office application. Your agency's records stay on its own server; the site keeps only a sign-in cookie, and signing out clears it from this browser.</div></details>
        <details class="gs-more"><summary class="gs-link">Help Center</summary>
          <div class="gs-note">Trouble signing in? Check the e-mail address and Caps Lock. If your account is locked or switched off, contact your administrator.</div></details>
      </div>
      <div class="gs-version">GuardSeva v{{ \App\Support\Release::version() }} · {{ \App\Support\Release::current()['date']->format('d M Y, h:i A') }} IST</div>
    </div>
  </main>
</div>
<script>
(function () {
  var pw = document.getElementById('password'), eye = document.getElementById('gs-eye');
  eye.addEventListener('click', function () {
    var show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    eye.setAttribute('aria-pressed', show ? 'true' : 'false');
    eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    eye.firstElementChild.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    pw.focus();
  });
  // "Forgot password?" opens the note under the row.
  var forgot = document.querySelector('.gs-row details'), note = document.getElementById('gs-forgot');
  forgot.addEventListener('toggle', function () { note.hidden = !forgot.open; });
  // One click only: the button is disabled while the sign-in is sent (the browser checks the fields first).
  var form = document.getElementById('gs-form'), btn = document.getElementById('gs-submit');
  form.addEventListener('submit', function (e) {
    if (!form.checkValidity()) { e.preventDefault(); form.reportValidity(); return; }
    if (btn.disabled) { e.preventDefault(); return; }
    btn.disabled = true; btn.classList.add('busy'); btn.querySelector('.gs-btn-text').textContent = 'Signing in…';
    pw.type = 'password';
  });
  // Coming back with the browser's Back button: enable the button again.
  window.addEventListener('pageshow', function () { btn.disabled = false; btn.classList.remove('busy'); btn.querySelector('.gs-btn-text').textContent = 'Sign in'; });
})();
</script>
</body></html>
