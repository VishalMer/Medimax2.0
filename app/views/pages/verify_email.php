<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pageTitle ?? 'Account Verification - MediMax.com' ?></title>
  <meta name="theme-color" content="#26547C">
  <link rel="icon" type="image/png" href="<?= asset('images/assets/MediMax_Favicon.png') ?>">
  <!-- Bootstrap CSS CDN -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Font Awesome CDN -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <!-- custom.css -->
  <link rel="stylesheet" href="<?= asset('css/custom.css') ?>">
</head>
<body class="auth-body">

  <main class="auth-main" style="min-height: 100vh; display: flex; align-items: center; justify-content: center; width: 100%; padding: 2rem 1rem;">
    <div class="auth-card text-center" style="max-width: 520px; width: 100%; margin: 0 auto;">
      <a class="auth-card__brand justify-content-center" href="<?= url() ?>">
        MediMax
      </a>

      <div class="my-4">
        <?php if (!empty($verified)): ?>
          <div class="display-3 mb-3" style="color: var(--teal-700, #2C7A80); font-size: 3.5rem;">
            <i class="fa-solid fa-circle-check"></i>
          </div>
          <h2 class="h3 fw-bold mb-2">Account Activated!</h2>
          <p class="text-muted" style="font-size: .9rem;">Your email address has been successfully verified.</p>
        <?php else: ?>
          <div class="display-3 mb-3 text-danger" style="font-size: 3.5rem;">
            <i class="fa-solid fa-circle-xmark"></i>
          </div>
          <h2 class="h3 fw-bold mb-2">Verification Failed</h2>
          <p class="text-muted" style="font-size: .9rem;">We could not activate your account with this link.</p>
        <?php endif; ?>
      </div>

      <div class="alert alert-<?= $type ?? 'info' ?> text-start mb-4 py-2 px-3 rounded-3" role="alert" style="font-size: .88rem; line-height: 1.5;">
        <i class="fa-solid <?= (!empty($verified) ? 'fa-circle-check' : 'fa-circle-exclamation') ?> me-2"></i>
        <?= $message ?? '' ?>
      </div>

      <div class="d-grid gap-2 mb-3">
        <a href="<?= url('login') ?>" class="btn-mm btn-mm-primary btn-mm-block text-center py-2" style="text-decoration:none;">
          <i class="fa-solid fa-right-to-bracket me-2"></i><span>Sign In Now</span>
        </a>
        <a href="<?= url() ?>" class="btn-mm btn-mm-light btn-mm-block text-center py-2" style="text-decoration:none;">
          <i class="fa-solid fa-house me-2"></i><span>Back to Home</span>
        </a>
      </div>

      <?php if (!empty($verified)): ?>
        <p class="num mt-3 mb-0" style="font-size:.78rem;color:var(--ink-40)">
          <i class="fa-solid fa-spinner fa-spin me-1"></i> Redirecting to Sign In in <span id="countdown">3</span> seconds...
        </p>
      <?php endif; ?>
    </div>
  </main>

  <script>
    // Auto-redirect to login after 3 seconds on successful activation (matching MCA_2026)
    <?php if (!empty($verified)): ?>
      var seconds = 3;
      var el = document.getElementById('countdown');
      var timer = setInterval(function() {
        seconds--;
        if (el) el.textContent = seconds;
        if (seconds <= 0) {
          clearInterval(timer);
          window.location.href = '<?= url("login") ?>';
        }
      }, 1000);
    <?php endif; ?>
  </script>
</body>
</html>
