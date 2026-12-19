<?php
ob_start();

$rows = $messages ?? [];
$summary = $summary ?? [
    'total_all'   => count($rows),
    'unread_all'  => 0,
    'read_all'    => 0,
    'replied_all' => 0,
    'closed_all'  => 0,
];
$filters = $filters ?? [
    'q'        => '',
    'status'   => 'all',
    'per_page' => 10,
];
$pagination = $pagination ?? [
    'current_page' => 1,
    'per_page'     => 10,
    'total_items'  => count($rows),
    'total_pages'  => 1,
    'showing_from' => count($rows) > 0 ? 1 : 0,
    'showing_to'   => count($rows),
];

$perPage      = (int)($pagination['per_page'] ?? 10);
$statusFilter = strtolower(trim((string)($filters['status'] ?? 'all')));
$totalAll     = (int)($summary['total_all'] ?? 0);
$unreadAll    = (int)($summary['unread_all'] ?? 0);
$readAll      = (int)($summary['read_all'] ?? 0);
$repliedAll   = (int)($summary['replied_all'] ?? 0);
$closedAll    = (int)($summary['closed_all'] ?? 0);

$statusTone = static function (string $status): array {
    return match ($status) {
        'unread'  => ['tone' => 'warn',   'icon' => 'fa-envelope',       'label' => 'Unread'],
        'replied' => ['tone' => 'ok',     'icon' => 'fa-reply',          'label' => 'Replied'],
        'closed'  => ['tone' => 'info',   'icon' => 'fa-circle-check',   'label' => 'Closed'],
        default   => ['tone' => 'info',   'icon' => 'fa-envelope-open',  'label' => 'Read'],
    };
};

$buildPageUrl = static function (int $targetPage, ?string $overrideStatus = null) use ($filters): string {
    $params = ['page' => 'admin-messages'];
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    $s = $overrideStatus ?? $filters['status'];
    if ($s !== '' && $s !== 'all') {
        $params['status'] = $s;
    }
    $pp = (int)$filters['per_page'];
    if ($pp !== 10) {
        $params['per_page'] = $pp;
    }
    if ($targetPage > 1) {
        $params['pg'] = $targetPage;
    }
    return BASE_URL . '?' . http_build_query($params);
};

$hasActiveFilter = ($filters['q'] !== '' || $statusFilter !== 'all');
?>

<div class="admin-section-head">
  <div>
    <p class="eyebrow">Support Desk</p>
    <h2 class="title-section mt-2 mb-0">Customer Messages</h2>
    <p>
      <span class="num"><?= $totalAll ?></span> total inquiries
      (<span class="num fw-semibold"><?= $unreadAll ?></span> unread,
       <span class="num"><?= $repliedAll ?></span> replied).
    </p>
  </div>
</div>

<div class="stat-grid mb-4">
  <?php Controller::component('stat_card', [
      'title' => 'Unread inquiries', 'value' => $unreadAll, 'icon' => 'fas fa-envelope', 'tone' => 'amber', 'link' => $buildPageUrl(1, 'unread'),
  ]); ?>
  <?php Controller::component('stat_card', [
      'title' => 'Replied', 'value' => $repliedAll, 'icon' => 'fas fa-reply', 'tone' => 'navy', 'link' => $buildPageUrl(1, 'replied'),
  ]); ?>
  <?php Controller::component('stat_card', [
      'title' => 'Total messages', 'value' => $totalAll, 'icon' => 'fas fa-inbox', 'link' => $buildPageUrl(1, 'all'),
  ]); ?>
</div>

<form method="get" action="<?= BASE_URL ?>" class="mm-filter-bar" id="messageFilterForm">
  <input type="hidden" name="page" value="admin-messages">
  <?php if ($statusFilter !== 'all'): ?>
    <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
  <?php endif; ?>

  <div class="mm-filter-bar__search">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <input type="search"
           name="q"
           class="mm-input mm-filter-input"
           value="<?= htmlspecialchars($filters['q']) ?>"
           placeholder="Search by sender, email, subject, or message..."
           aria-label="Search customer messages">
  </div>

  <div class="mm-filter-bar__controls">
    <div class="mm-status-pills" role="group" aria-label="Filter by inquiry status">
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'all')) ?>"
         class="mm-status-pill <?= $statusFilter === 'all' ? 'is-active' : '' ?>">
        All <span class="num"><?= $totalAll ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'unread')) ?>"
         class="mm-status-pill <?= $statusFilter === 'unread' ? 'is-active' : '' ?>">
        Unread <span class="num"><?= $unreadAll ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'read')) ?>"
         class="mm-status-pill <?= $statusFilter === 'read' ? 'is-active' : '' ?>">
        Read <span class="num"><?= $readAll ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'replied')) ?>"
         class="mm-status-pill <?= $statusFilter === 'replied' ? 'is-active' : '' ?>">
        Replied <span class="num"><?= $repliedAll ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'closed')) ?>"
         class="mm-status-pill <?= $statusFilter === 'closed' ? 'is-active' : '' ?>">
        Closed <span class="num"><?= $closedAll ?></span>
      </a>
    </div>

    <div class="mm-perpage-wrap">
      <label for="msgPerPageSelect" class="mm-perpage-label">Show</label>
      <select id="msgPerPageSelect" name="per_page" class="mm-input mm-filter-select mm-filter-select--sm" onchange="this.form.submit()">
        <?php foreach ([5, 10, 15, 25, 50] as $opt): ?>
          <option value="<?= $opt ?>" <?= ($perPage === $opt) ? 'selected' : '' ?>><?= $opt ?> / page</option>
        <?php endforeach; ?>
      </select>
    </div>

    <button type="submit" class="btn-mm btn-mm-primary btn-mm-sm">
      <i class="fa-solid fa-filter" aria-hidden="true"></i><span>Apply</span>
    </button>

    <?php if ($hasActiveFilter): ?>
      <a href="<?= url('admin-messages') . ($perPage !== 10 ? '&amp;per_page=' . $perPage : '') ?>"
         class="btn-mm btn-mm-light btn-mm-sm" title="Reset filters">
        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Reset</span>
      </a>
    <?php endif; ?>
  </div>
</form>

<div class="mm-table-wrap">
  <div class="mm-table-scroll">
    <table class="mm-table" id="messagesTable">
      <thead>
        <tr>
          <th scope="col">Ticket</th>
          <th scope="col">Sender</th>
          <th scope="col">Subject &amp; Preview</th>
          <th scope="col">Received</th>
          <th scope="col">Status</th>
          <th scope="col" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($rows)): ?>
          <?php foreach ($rows as $m): ?>
            <?php
              $mId       = (int)($m['id'] ?? 0);
              $ticketRef = 'MSG-' . str_pad((string)$mId, 4, '0', STR_PAD_LEFT);
              $status    = strtolower((string)($m['status'] ?? 'unread'));
              $meta      = $statusTone($status);
              $subj      = trim((string)($m['subject'] ?? '')) ?: 'General Inquiry';
              $bodyRaw   = trim((string)($m['message'] ?? ''));
              $preview   = mb_strlen($bodyRaw) > 85 ? (mb_substr($bodyRaw, 0, 82) . '...') : $bodyRaw;
              $createdTs = !empty($m['created_at']) ? strtotime((string)$m['created_at']) : null;
            ?>
            <tr id="msg-row-<?= $mId ?>" class="<?= $status === 'closed' ? 'is-row-inactive' : '' ?>">
              <td>
                <a href="<?= url('admin-message-detail') ?>&amp;id=<?= $mId ?>" class="mm-table__id text-decoration-none">
                  #<?= $ticketRef ?>
                </a>
              </td>
              <td>
                <strong style="<?= $status === 'unread' ? 'color:var(--navy);' : '' ?>"><?= htmlspecialchars((string)$m['name']) ?></strong>
                <div style="font-size:.78rem;color:var(--ink-60);"><?= htmlspecialchars((string)$m['email']) ?></div>
                <?php if (!empty($m['phone'])): ?>
                  <div class="num" style="font-size:.74rem;color:var(--ink-40);"><?= htmlspecialchars((string)$m['phone']) ?></div>
                <?php endif; ?>
              </td>
              <td style="max-width: 320px;">
                <a href="<?= url('admin-message-detail') ?>&amp;id=<?= $mId ?>" class="text-decoration-none" style="color:var(--ink);font-weight:<?= $status === 'unread' ? '700' : '600' ?>;">
                  <?= htmlspecialchars($subj) ?>
                </a>
                <div class="text-truncate" style="font-size:.78rem;color:var(--ink-60);max-width:300px;">
                  <?= htmlspecialchars($preview) ?>
                </div>
              </td>
              <td>
                <span class="num" style="font-size:.82rem;"><?= $createdTs ? date('d M Y', $createdTs) : '—' ?></span>
                <div class="num" style="font-size:.72rem;color:var(--ink-40);"><?= $createdTs ? date('h:i A', $createdTs) : '' ?></div>
              </td>
              <td>
                <span class="pill pill--<?= $meta['tone'] ?>">
                  <i class="fa-solid <?= $meta['icon'] ?>" aria-hidden="true"></i>
                  <span><?= htmlspecialchars($meta['label']) ?></span>
                </span>
              </td>
              <td class="is-actions text-end">
                <div class="mm-table-actions">
                  <a class="btn-mm btn-mm-primary btn-mm-sm" href="<?= url('admin-message-detail') ?>&amp;id=<?= $mId ?>">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i><span>View / Reply</span>
                  </a>
                  <?php if ($status !== 'closed'): ?>
                    <form action="<?= url('admin-update-message') ?>" method="POST" class="d-inline">
                      <input type="hidden" name="id" value="<?= $mId ?>">
                      <input type="hidden" name="action" value="mark_closed">
                      <button type="submit" class="btn-mm btn-mm-light btn-mm-sm" title="Close inquiry">
                        <i class="fa-solid fa-check" aria-hidden="true"></i><span>Close</span>
                      </button>
                    </form>
                  <?php else: ?>
                    <form action="<?= url('admin-update-message') ?>" method="POST" class="d-inline">
                      <input type="hidden" name="id" value="<?= $mId ?>">
                      <input type="hidden" name="action" value="reopen">
                      <button type="submit" class="btn-mm btn-mm-teal btn-mm-sm" title="Reopen inquiry">
                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Reopen</span>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="6" class="mm-table__empty">
              <i class="fas fa-envelope-open" aria-hidden="true"></i>
              <?php if ($hasActiveFilter): ?>
                No messages match your current filter. <a href="<?= url('admin-messages') ?>">Clear all filters</a>.
              <?php else: ?>
                No customer messages received yet.
              <?php endif; ?>
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php Controller::component('admin_pagination', [
      'pagination'   => $pagination,
      'buildPageUrl' => $buildPageUrl,
      'itemLabel'    => 'messages',
      'ariaLabel'    => 'Messages pagination',
  ]); ?>
</div>

<?php
$pageContent = ob_get_clean();
require APP_PATH . '/views/layouts/admin_layout.php';
?>