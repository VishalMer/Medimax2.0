<?php
ob_start();

$m         = $messageItem ?? [];
$mId       = (int)($m['id'] ?? 0);
$ref       = $ticketRef ?? ('MSG-' . str_pad((string)$mId, 4, '0', STR_PAD_LEFT));
$status    = strtolower((string)($m['status'] ?? 'read'));
$subject   = trim((string)($m['subject'] ?? '')) ?: 'General Pharmacy Inquiry';
$createdTs = !empty($m['created_at']) ? strtotime((string)$m['created_at']) : null;
$repliedTs = !empty($m['replied_at']) ? strtotime((string)$m['replied_at']) : null;
$regUser   = $registeredUser ?? null;

$statusTone = match ($status) {
    'unread'  => 'warn',
    'replied' => 'ok',
    'closed'  => 'info',
    default   => 'info',
};
?>

<div class="admin-section-head mb-4">
  <div>
    <p class="eyebrow">Support Ticket</p>
    <h2 class="title-section mt-2 mb-1">
      <span class="num">#<?= htmlspecialchars($ref) ?></span> &middot; <?= htmlspecialchars($subject) ?>
    </h2>
    <p class="mb-0">
      Received <?= $createdTs ? date('d M Y, h:i A', $createdTs) : '—' ?>
      <?php if ($repliedTs): ?>
        &middot; Last replied <?= date('d M Y, h:i A', $repliedTs) ?>
      <?php endif; ?>
    </p>
  </div>

  <div class="d-flex flex-wrap align-items-center gap-2">
    <span class="pill pill--<?= $statusTone ?>"><?= htmlspecialchars(ucfirst($status)) ?></span>
    <a href="<?= url('admin-messages') ?>" class="btn-mm btn-mm-ghost btn-mm-sm">
      <i class="fas fa-arrow-left" aria-hidden="true"></i><span>All messages</span>
    </a>
  </div>
</div>

<div class="row g-4">
  <!-- Left Column: Inquiry Content & Admin Reply Form -->
  <div class="col-lg-8">
    <div class="panel p-4 mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
        <div>
          <p class="eyebrow mb-1">Customer Inquiry</p>
          <h3 class="h6 fw-bold mb-0" style="color: var(--navy);"><?= htmlspecialchars($subject) ?></h3>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <?php if ($status !== 'unread'): ?>
            <form action="<?= url('admin-update-message') ?>" method="POST" class="d-inline">
              <input type="hidden" name="id" value="<?= $mId ?>">
              <input type="hidden" name="action" value="mark_unread">
              <input type="hidden" name="return_to" value="detail">
              <button type="submit" class="btn-mm btn-mm-light btn-mm-sm">
                <i class="fas fa-envelope" aria-hidden="true"></i><span>Mark unread</span>
              </button>
            </form>
          <?php endif; ?>
          <?php if ($status !== 'closed'): ?>
            <form action="<?= url('admin-update-message') ?>" method="POST" class="d-inline">
              <input type="hidden" name="id" value="<?= $mId ?>">
              <input type="hidden" name="action" value="mark_closed">
              <input type="hidden" name="return_to" value="detail">
              <button type="submit" class="btn-mm btn-mm-light btn-mm-sm">
                <i class="fas fa-circle-check" aria-hidden="true"></i><span>Close ticket</span>
              </button>
            </form>
          <?php else: ?>
            <form action="<?= url('admin-update-message') ?>" method="POST" class="d-inline">
              <input type="hidden" name="id" value="<?= $mId ?>">
              <input type="hidden" name="action" value="reopen">
              <input type="hidden" name="return_to" value="detail">
              <button type="submit" class="btn-mm btn-mm-teal btn-mm-sm">
                <i class="fas fa-rotate-left" aria-hidden="true"></i><span>Reopen</span>
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <div class="p-3 rounded-3" style="background: var(--ice, #F4F8FA); border: 1px solid var(--line); line-height: 1.65; color: var(--ink);">
        <?= nl2br(htmlspecialchars((string)($m['message'] ?? ''))) ?>
      </div>

      <?php if (!empty($m['admin_reply'])): ?>
        <div class="mt-4 pt-3 border-top">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <p class="eyebrow mb-0" style="color: var(--ok, #1F7A55);">
              <i class="fas fa-reply me-1" aria-hidden="true"></i>Recorded Pharmacist / Admin Reply
            </p>
            <span class="text-muted num" style="font-size: .76rem;">
              <?= !empty($m['replied_by_name']) ? ('By ' . htmlspecialchars((string)$m['replied_by_name']) . ' · ') : '' ?>
              <?= $repliedTs ? date('d M Y, h:i A', $repliedTs) : '' ?>
            </span>
          </div>
          <div class="p-3 rounded-3" style="background: #E4F3EC; border: 1px solid rgba(31, 122, 85, .25); color: #10293C; line-height: 1.6;">
            <?= nl2br(htmlspecialchars((string)$m['admin_reply'])) ?>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- Reply Form -->
    <div class="panel p-4">
      <p class="eyebrow mb-1">Response</p>
      <h3 class="h6 fw-bold mb-3" style="color: var(--navy);">
        <?= !empty($m['admin_reply']) ? 'Send an updated reply' : 'Send reply to ' . htmlspecialchars((string)$m['name']) ?>
      </h3>

      <form action="<?= url('admin-update-message') ?>" method="POST">
        <input type="hidden" name="id" value="<?= $mId ?>">
        <input type="hidden" name="action" value="reply">
        <input type="hidden" name="return_to" value="detail">

        <div class="mm-field">
          <label for="replyMessage">Reply message (emailed to <span class="num"><?= htmlspecialchars((string)$m['email']) ?></span> and saved to ticket)</label>
          <textarea class="mm-input" id="replyMessage" name="reply_message" rows="5" required minlength="3" maxlength="3000"
                    placeholder="Write a clear, helpful pharmacy support reply..."></textarea>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <button type="submit" class="btn-mm btn-mm-primary">
            <i class="fas fa-paper-plane" aria-hidden="true"></i><span>Send Reply</span>
          </button>
          <a href="mailto:<?= htmlspecialchars((string)$m['email']) ?>?subject=<?= rawurlencode('Re: ' . $subject . ' [' . $ref . ']') ?>"
             class="btn-mm btn-mm-light">
            <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i><span>Open in email app</span>
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- Right Column: Sender Card -->
  <div class="col-lg-4">
    <div class="panel p-4">
      <p class="eyebrow mb-2">Sender</p>
      <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom">
        <span class="avatar avatar--lg">
          <img src="<?= profileImage($regUser['image'] ?? 'default_pfp.jpg') ?>" alt="<?= htmlspecialchars((string)$m['name']) ?>">
        </span>
        <div class="min-w-0">
          <strong class="d-block" style="font-size: .96rem; color: var(--navy);"><?= htmlspecialchars((string)$m['name']) ?></strong>
          <?php if ($regUser): ?>
            <span class="pill pill--ok mt-1" style="font-size: .68rem; padding: 2px 8px;">Registered <?= htmlspecialchars(ucfirst((string)$regUser['role'])) ?></span>
          <?php else: ?>
            <span class="text-muted" style="font-size: .78rem;">Guest Visitor</span>
          <?php endif; ?>
        </div>
      </div>

      <div class="d-flex flex-column gap-2" style="font-size: .85rem;">
        <div>
          <span class="mm-detail-kv__label">Email Address</span>
          <a href="mailto:<?= htmlspecialchars((string)$m['email']) ?>" class="mm-detail-kv__val num text-decoration-none" style="color: var(--navy);">
            <?= htmlspecialchars((string)$m['email']) ?>
          </a>
        </div>
        <div>
          <span class="mm-detail-kv__label">Phone</span>
          <span class="mm-detail-kv__val num"><?= !empty($m['phone']) ? htmlspecialchars((string)$m['phone']) : 'Not provided' ?></span>
        </div>
        <?php if ($regUser): ?>
          <div class="mt-2 pt-2 border-top d-flex flex-wrap gap-2">
            <a href="<?= url('admin-edit-user') . '&amp;id=' . (int)$regUser['id'] ?>" class="btn-mm btn-mm-light btn-mm-sm">
              <i class="fas fa-user" aria-hidden="true"></i><span>View Account</span>
            </a>
            <a href="<?= url('admin-orders') . '&amp;q=' . urlencode((string)$regUser['email']) ?>" class="btn-mm btn-mm-light btn-mm-sm">
              <i class="fas fa-box-open" aria-hidden="true"></i><span>Customer Orders</span>
            </a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php
$pageContent = ob_get_clean();
require APP_PATH . '/views/layouts/admin_layout.php';
?>