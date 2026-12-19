<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pageTitle ?? 'Forgot Password - MediMax.com' ?></title>
  <meta name="theme-color" content="#26547C">
  <meta name="description" content="Reset your MediMax account password to regain access to your orders, prescriptions, and saved medicines.">
  <link rel="icon" type="image/png" href="<?= asset('images/assets/MediMax_Favicon.png') ?>">
  <!-- Bootstrap CSS CDN -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Font Awesome CDN -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <!-- custom.css (loads the type stack) -->
  <link rel="stylesheet" href="<?= asset('css/custom.css') ?>">
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
</head>
<body class="auth-body">

  <!-- Left: the counter you are walking up to --------------------------- -->
  <aside class="auth-aside">
    <a class="auth-aside__brand" href="<?= url() ?>">
      MediMax
    </a>

    <div>
      <p class="eyebrow">Licensed chemist &middot; Since 2019</p>
      <h2 class="title-page">Your medicine cabinet, kept in order.</h2>
      <ul class="auth-aside__list">
        <li><i class="fas fa-shield-halved" aria-hidden="true"></i><span>Encrypted, time-limited 6-digit OTP verification.</span></li>
        <li><i class="fas fa-envelope-circle-check" aria-hidden="true"></i><span>One-time code sent straight to your registered email.</span></li>
        <li><i class="fas fa-headset" aria-hidden="true"></i><span>Our pharmacy support desk is available Mon&ndash;Sat.</span></li>
      </ul>
    </div>

    <p class="num" style="font-size:.72rem;color:rgba(255,255,255,.5)">
      Mon&ndash;Sat&nbsp;&middot;&nbsp;08:00&ndash;22:00 IST&nbsp;&middot;&nbsp;+91 12345 67890
    </p>
  </aside>

  <!-- Right: the form ---------------------------------------------------- -->
  <main class="auth-main">
    <div class="auth-card">
      <a class="auth-card__brand" href="<?= url() ?>">
        MediMax
      </a>

      <p class="eyebrow">Step 1 of 3 &middot; Password recovery</p>
      <h1>Forgot password</h1>
      <p class="lede">Enter your registered username or email address. We&rsquo;ll verify your account and send a 6-digit OTP valid for 2 minutes.</p>

      <?php if (!empty($errorMessage)): ?>
        <div class="alert alert-danger d-flex align-items-center gap-2 py-2 px-3 mb-3 rounded-3" role="alert" style="font-size: .88rem; line-height: 1.4;">
          <i class="fas fa-circle-exclamation flex-shrink-0 text-danger"></i>
          <div><?= $errorMessage ?></div>
        </div>
      <?php endif; ?>

      <form method="post" id="forgotPasswordForm" action="<?= url('forgot-password') ?>" novalidate>
        <div class="mm-field">
          <label for="identifier">Username or email</label>
          <input class="mm-input" type="text" id="identifier" name="identifier"
                 autocomplete="username" placeholder="e.g. vishal or you@example.com" required
                 data-validation="required min" data-min="3"
                 onblur="checkForgotAccount()"
                 value="<?= htmlspecialchars($identifier ?? '') ?>">
          <p class="mb-0 mt-1" style="font-size: .74rem; color: var(--ink-40);">
            Max <?= (int)($maxAttempts ?? 5) ?> OTP requests allowed per 24 hours &middot; OTP valid for 2 minutes.
          </p>
        </div>
        <p class="error-text" id="identifierError" aria-live="polite"></p>

        <button type="submit" class="btn-mm btn-mm-primary btn-mm-lg btn-mm-block" id="submitOtpBtn">
          <i class="fas fa-paper-plane" aria-hidden="true"></i><span>Send Verification OTP</span>
        </button>

        <p class="auth-alt">Remember your password? <a href="<?= url('login') ?>">Sign in</a></p>
        <p class="auth-alt mt-1">New to MediMax? <a href="<?= url('register') ?>">Create an account</a></p>
      </form>

      <p class="auth-foot">
        <a href="<?= url() ?>" style="color:var(--ink-60)">&larr; Back to the shop</a>
      </p>

    </div>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= asset('js/app.js') ?>"></script>
  <script>
    function checkForgotAccount() {
      var val = $('#identifier').val().trim();
      if (val.length < 3) return;

      $.ajax({
        url: '<?= url("check-forgot-account") ?>',
        type: 'GET',
        dataType: 'json',
        data: { identifier: val },
        success: function (res) {
          var errEl = $('#identifierError');
          var inputEl = $('#identifier');
          if (res && res.exists && res.active) {
            inputEl.removeClass('is-invalid').addClass('is-valid').removeAttr('data-account-invalid');
            errEl.text(res.message)
                 .css({ color: 'var(--ok, #1F7A55)', display: 'block' })
                 .removeClass('text-danger')
                 .addClass('text-success is-success');
            $('#submitOtpBtn').prop('disabled', false);
          } else {
            inputEl.addClass('is-invalid').removeClass('is-valid').attr('data-account-invalid', '1');
            errEl.text((res && res.message) ? res.message : 'Account not found or inactive.')
                 .css({ color: 'var(--danger, #B4342B)', display: 'block' })
                 .removeClass('text-success is-success')
                 .addClass('text-danger');
            $('#submitOtpBtn').prop('disabled', true);
          }
        }
      });
    }
    window.checkForgotAccount = checkForgotAccount;

    $(document).ready(function () {
      $(document).on('input', '#identifier', function () {
        $('#submitOtpBtn').prop('disabled', false);
        $(this).removeClass('is-invalid is-valid').removeAttr('data-account-invalid');
        $('#identifierError').hide().text('').removeClass('text-danger text-success is-success');
      });

      $('#forgotPasswordForm').on('submit', function (e) {
        if ($('#identifier').attr('data-account-invalid') === '1') {
          e.preventDefault();
          $('#identifier').addClass('is-invalid').removeClass('is-valid');
          $('#identifierError').show();
          return false;
        }
      });
    });
  </script>
</body>
</html>
