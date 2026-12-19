<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pageTitle ?? 'Set New Password - MediMax.com' ?></title>
  <meta name="theme-color" content="#26547C">
  <link rel="icon" type="image/png" href="<?= asset('images/assets/MediMax_Favicon.png') ?>">
  <!-- Bootstrap CSS CDN -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Font Awesome CDN -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <!-- custom.css -->
  <link rel="stylesheet" href="<?= asset('css/custom.css') ?>">
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
</head>
<body class="auth-body">

  <aside class="auth-aside">
    <a class="auth-aside__brand" href="<?= url() ?>">
      MediMax
    </a>

    <div>
      <p class="eyebrow">Licensed chemist &middot; Since 2019</p>
      <h2 class="title-page">Choose a strong new password.</h2>
      <ul class="auth-aside__list">
        <li><i class="fas fa-check" aria-hidden="true"></i><span>8 to 25 characters in length.</span></li>
        <li><i class="fas fa-check" aria-hidden="true"></i><span>Include uppercase, lowercase, and at least one number.</span></li>
        <li><i class="fas fa-check" aria-hidden="true"></i><span>Include a special symbol (@$!%*?&amp;).</span></li>
      </ul>
    </div>

    <p class="num" style="font-size:.72rem;color:rgba(255,255,255,.5)">
      Mon&ndash;Sat&nbsp;&middot;&nbsp;08:00&ndash;22:00 IST&nbsp;&middot;&nbsp;+91 12345 67890
    </p>
  </aside>

  <main class="auth-main">
    <div class="auth-card">
      <a class="auth-card__brand" href="<?= url() ?>">
        MediMax
      </a>

      <p class="eyebrow">Step 3 of 3 &middot; Change password</p>
      <h1>Set new password</h1>
      <p class="lede">
        OTP verified for <strong style="color:var(--navy)"><?= htmlspecialchars($maskedEmail ?? '') ?></strong>. Enter and confirm your new password below.
      </p>

      <?php if (!empty($flash)): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type'] ?? 'success') ?> d-flex align-items-center gap-2 py-2 px-3 mb-3 rounded-3" role="alert" style="font-size: .88rem; line-height: 1.4;">
          <i class="fas fa-circle-check flex-shrink-0"></i>
          <div><?= $flash['message'] ?? '' ?></div>
        </div>
      <?php endif; ?>

      <?php if (!empty($errorMessage)): ?>
        <div class="alert alert-danger d-flex align-items-center gap-2 py-2 px-3 mb-3 rounded-3" role="alert" style="font-size: .88rem; line-height: 1.4;">
          <i class="fas fa-circle-exclamation flex-shrink-0 text-danger"></i>
          <div><?= $errorMessage ?></div>
        </div>
      <?php endif; ?>

      <form method="post" id="resetPasswordForm" action="<?= url('reset-password') ?>" novalidate>
        <div class="mm-field">
          <label for="new_password">New Password</label>
          <div class="mm-field--pw">
            <input class="mm-input" type="password" id="new_password" name="new_password"
                   autocomplete="new-password" placeholder="At least 8 characters" required
                   data-validation="required strongPassword min max" data-min="8" data-max="25">
            <button class="pw-toggle" type="button" data-pw-toggle="new_password" aria-label="Show new password">
              <i class="far fa-eye" aria-hidden="true"></i>
            </button>
          </div>
          <p class="mb-0 mt-1" style="font-size:.74rem;color:var(--ink-40)">
            Must be 8&ndash;25 chars with uppercase, lowercase, number, and symbol (@$!%*?&amp;).
          </p>
        </div>
        <p class="error-text" id="new_passwordError" aria-live="polite"></p>

        <div class="mm-field">
          <label for="confirm_password">Confirm New Password</label>
          <div class="mm-field--pw">
            <input class="mm-input" type="password" id="confirm_password" name="confirm_password"
                   autocomplete="new-password" placeholder="Repeat your new password" required
                   data-validation="required confirmPassword" data-password-id="new_password">
            <button class="pw-toggle" type="button" data-pw-toggle="confirm_password" aria-label="Show confirm password">
              <i class="far fa-eye" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <p class="error-text" id="confirm_passwordError" aria-live="polite"></p>

        <button type="submit" class="btn-mm btn-mm-primary btn-mm-lg btn-mm-block">
          <i class="fas fa-key" aria-hidden="true"></i><span>Save New Password</span>
        </button>

        <p class="auth-alt">Remember your password? <a href="<?= url('login') ?>">Sign in</a></p>
      </form>

      <p class="auth-foot">
        <a href="<?= url() ?>" style="color:var(--ink-60)">&larr; Back to the shop</a>
      </p>
    </div>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
