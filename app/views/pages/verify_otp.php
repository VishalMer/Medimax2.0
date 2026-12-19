<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pageTitle ?? 'Verify OTP - MediMax.com' ?></title>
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
      <h2 class="title-page">Verify your identity in two minutes.</h2>
      <ul class="auth-aside__list">
        <li><i class="fas fa-clock" aria-hidden="true"></i><span>Each 6-digit OTP expires automatically after 2 minutes.</span></li>
        <li><i class="fas fa-shield-halved" aria-hidden="true"></i><span>Rate-limited to 5 OTP requests every 24 hours.</span></li>
        <li><i class="fas fa-lock" aria-hidden="true"></i><span>Once verified, you can safely set a brand-new password.</span></li>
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

      <p class="eyebrow">Step 2 of 3 &middot; Enter OTP</p>
      <h1>Verify OTP code</h1>
      <p class="lede">
        We&rsquo;ve sent a 6-digit verification code to <strong style="color:var(--navy)"><?= htmlspecialchars($maskedEmail ?? '') ?></strong>.
      </p>

      <?php if (!empty($flash)): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type'] ?? 'info') ?> d-flex align-items-center gap-2 py-2 px-3 mb-3 rounded-3" role="alert" style="font-size: .88rem; line-height: 1.4;">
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

      <!-- Live 2-Minute Countdown Timer Box (matching MCA_2026) -->
      <?php $rem = max(0, (int)($remainingSeconds ?? 0)); ?>
      <div class="p-3 mb-4 rounded-3 text-center" style="background: var(--ice); border: 1px solid var(--line);">
        <div class="d-flex align-items-center justify-content-center gap-2 mb-1">
          <i class="fa-regular fa-clock" style="color:var(--navy)" aria-hidden="true"></i>
          <span style="font-size:.82rem;font-weight:600;color:var(--ink-60)">OTP Validity (2 minutes):</span>
          <span id="countdownDisplay"
                class="num badge <?= $rem > 0 ? 'bg-primary' : 'bg-danger' ?> px-2 py-1"
                style="font-size:.86rem;">
            <?= sprintf('%02d:%02d', floor($rem / 60), $rem % 60) ?>
          </span>
        </div>
        <p id="timerStatus" class="mb-0" style="font-size:.76rem;color:var(--ink-60)">
          <?= $rem > 0 ? 'Enter the 6-digit OTP before the timer runs out.' : 'This OTP has expired. Click Resend OTP below to get a new code.' ?>
        </p>
      </div>

      <form method="post" id="verifyOtpForm" action="<?= url('verify-otp') ?>" novalidate>
        <input type="hidden" name="action" value="verify_otp">

        <div class="mm-field">
          <label for="otp-digit-1">6-Digit OTP</label>
          <input type="hidden" id="otp" name="otp" value="">
          <div class="mm-otp-boxes" id="otpBoxes" role="group" aria-label="6-digit OTP verification code">
            <?php for ($i = 1; $i <= 6; $i++): ?>
              <input class="mm-input mm-otp-box num"
                     type="text"
                     id="otp-digit-<?= $i ?>"
                     inputmode="numeric"
                     pattern="[0-9]*"
                     maxlength="1"
                     <?= $i === 1 ? 'autocomplete="one-time-code" autofocus' : 'autocomplete="off"' ?>
                     aria-label="OTP digit <?= $i ?> of 6"
                     placeholder="&bull;">
            <?php endfor; ?>
          </div>
        </div>
        <p class="error-text" id="otpError" aria-live="polite"></p>

        <button type="submit" class="btn-mm btn-mm-primary btn-mm-lg btn-mm-block" id="verifyOtpBtn">
          <i class="fas fa-shield-check" aria-hidden="true"></i><span>Verify OTP &amp; Continue</span>
        </button>
      </form>

      <div class="text-center mt-4 pt-3" style="border-top: 1px solid var(--line);">
        <p class="mb-2" style="font-size:.82rem;color:var(--ink-60)">Didn&rsquo;t receive the OTP or did it expire?</p>
        <form method="post" action="<?= url('verify-otp') ?>" id="resendOtpForm">
          <input type="hidden" name="action" value="resend">
          <button type="submit"
                  id="resendBtn"
                  class="btn-mm btn-mm-light btn-mm-sm"
                  <?= $rem > 0 ? 'disabled style="opacity:.55;cursor:not-allowed;"' : '' ?>>
            <i class="fa-solid fa-rotate-right" aria-hidden="true"></i><span>Resend OTP</span>
          </button>
        </form>
      </div>

      <p class="auth-alt mt-3">
        <a href="<?= url('forgot-password') ?>" style="color:var(--ink-60);font-weight:600;">&larr; Try another username or email</a>
      </p>

      <p class="auth-foot">
        <a href="<?= url() ?>" style="color:var(--ink-60)">&larr; Back to the shop</a>
      </p>
    </div>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= asset('js/app.js') ?>"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      var remainingSeconds = <?= (int)$rem ?>;
      var countdownDisplay = document.getElementById('countdownDisplay');
      var timerStatus      = document.getElementById('timerStatus');
      var resendBtn        = document.getElementById('resendBtn');
      var otpHidden        = document.getElementById('otp');
      var otpError         = document.getElementById('otpError');
      var verifyForm       = document.getElementById('verifyOtpForm');
      var otpBoxes         = Array.from(document.querySelectorAll('.mm-otp-box'));

      function syncOtpValue() {
        var code = otpBoxes.map(function (b) { return b.value.replace(/\D/g, ''); }).join('');
        if (otpHidden) otpHidden.value = code;
        otpBoxes.forEach(function (b) {
          b.classList.toggle('is-filled', b.value !== '');
        });
        return code;
      }

      function clearOtpError() {
        if (otpError) otpError.textContent = '';
        otpBoxes.forEach(function (b) { b.classList.remove('is-invalid'); });
      }

      otpBoxes.forEach(function (box, idx) {
        box.addEventListener('focus', function () {
          box.select();
        });

        box.addEventListener('input', function (e) {
          clearOtpError();
          var digits = box.value.replace(/\D/g, '');
          if (digits.length > 1) {
            // Handle SMS autofill or multi-character input
            digits.split('').slice(0, otpBoxes.length - idx).forEach(function (ch, offset) {
              otpBoxes[idx + offset].value = ch;
            });
            var nextFocus = Math.min(otpBoxes.length - 1, idx + digits.length);
            otpBoxes[nextFocus].focus();
          } else {
            box.value = digits;
            if (digits !== '' && idx < otpBoxes.length - 1) {
              otpBoxes[idx + 1].focus();
            }
          }
          syncOtpValue();
        });

        box.addEventListener('keydown', function (e) {
          if (e.key === 'Backspace') {
            clearOtpError();
            if (box.value !== '') {
              box.value = '';
              syncOtpValue();
              e.preventDefault();
            } else if (idx > 0) {
              otpBoxes[idx - 1].value = '';
              otpBoxes[idx - 1].focus();
              syncOtpValue();
              e.preventDefault();
            }
          } else if (e.key === 'ArrowLeft' && idx > 0) {
            e.preventDefault();
            otpBoxes[idx - 1].focus();
          } else if (e.key === 'ArrowRight' && idx < otpBoxes.length - 1) {
            e.preventDefault();
            otpBoxes[idx + 1].focus();
          }
        });

        box.addEventListener('paste', function (e) {
          e.preventDefault();
          clearOtpError();
          var pasted = ((e.clipboardData || window.clipboardData).getData('text') || '').replace(/\D/g, '').slice(0, otpBoxes.length);
          if (!pasted) return;
          pasted.split('').forEach(function (ch, i) {
            if (otpBoxes[i]) otpBoxes[i].value = ch;
          });
          for (var j = pasted.length; j < otpBoxes.length; j++) {
            otpBoxes[j].value = '';
          }
          var focusIdx = Math.min(otpBoxes.length - 1, pasted.length);
          otpBoxes[focusIdx].focus();
          syncOtpValue();
        });
      });

      if (verifyForm) {
        verifyForm.addEventListener('submit', function (e) {
          var code = syncOtpValue();
          if (!/^\d{6}$/.test(code)) {
            e.preventDefault();
            if (otpError) {
              otpError.textContent = 'Please enter all 6 digits of the OTP.';
            }
            var firstEmpty = otpBoxes.find(function (b) { return b.value === ''; }) || otpBoxes[0];
            otpBoxes.forEach(function (b) {
              if (b.value === '') b.classList.add('is-invalid');
            });
            if (firstEmpty) firstEmpty.focus();
          }
        });
      }

      function updateTimer() {
        if (remainingSeconds <= 0) {
          if (countdownDisplay) {
            countdownDisplay.textContent = 'Expired';
            countdownDisplay.className   = 'num badge bg-danger px-2 py-1';
          }
          if (timerStatus) {
            timerStatus.textContent = 'This OTP has expired. Please click Resend OTP to receive a fresh code.';
          }
          if (resendBtn) {
            resendBtn.removeAttribute('disabled');
            resendBtn.style.opacity = '';
            resendBtn.style.cursor = '';
          }
          return;
        }

        var minutes = Math.floor(remainingSeconds / 60);
        var seconds = remainingSeconds % 60;
        if (countdownDisplay) {
          countdownDisplay.textContent = (minutes < 10 ? '0' : '') + minutes + ':' + (seconds < 10 ? '0' : '') + seconds;
        }

        remainingSeconds--;
        setTimeout(updateTimer, 1000);
      }

      if (remainingSeconds > 0 && resendBtn) {
        resendBtn.setAttribute('disabled', 'disabled');
      }
      updateTimer();
    });
  </script>
</body>
</html>
