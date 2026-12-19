<?php
ob_start();

$rows = $coupons ?? [];
$summary = $summary ?? [
    'total_all'     => count($rows),
    'active_all'    => 0,
    'scheduled_all' => 0,
];
$filters = $filters ?? [
    'q'        => '',
    'filter'   => 'all',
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

$perPage        = (int)($pagination['per_page'] ?? 10);
$filter         = strtolower(trim((string)($filters['filter'] ?? 'all')));
$activeCount    = (int)($summary['active_all'] ?? 0);
$scheduledCount = (int)($summary['scheduled_all'] ?? 0);
$totalAll       = (int)($summary['total_all'] ?? count($rows));

$buildPageUrl = static function (int $targetPage, ?string $overrideFilter = null) use ($filters): string {
    $params = ['page' => 'admin-discounts'];
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    $f = $overrideFilter ?? $filters['filter'];
    if ($f !== '' && $f !== 'all') {
        $params['filter'] = $f;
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

$hasActiveFilter = ($filters['q'] !== '' || $filter !== 'all');
?>

<div class="admin-section-head">
  <div>
    <p class="eyebrow">Marketing</p>
    <h2 class="title-section mt-2 mb-0">Discount & Coupons</h2>
    <p><span class="num"><?= $totalAll ?></span> campaigns (<span class="num"><?= $activeCount ?></span> active, <span class="num"><?= $scheduledCount ?></span> scheduled/inactive).</p>
  </div>
  <a class="btn-mm btn-mm-amber btn-mm-sm" href="<?= url('admin-add-discount') ?>">
    <i class="fas fa-plus" aria-hidden="true"></i><span>Add discount</span>
  </a>
</div>

<form method="get" action="<?= BASE_URL ?>" class="mm-filter-bar" id="discountFilterForm">
  <input type="hidden" name="page" value="admin-discounts">
  <?php if ($filter !== 'all'): ?>
    <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
  <?php endif; ?>

  <div class="mm-filter-bar__search">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <input type="search"
           name="q"
           class="mm-input mm-filter-input"
           value="<?= htmlspecialchars($filters['q']) ?>"
           placeholder="Search by coupon code or description..."
           aria-label="Search coupons">
  </div>

  <div class="mm-filter-bar__controls">
    <div class="mm-status-pills" role="group" aria-label="Filter by coupon status">
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'all')) ?>"
         class="mm-status-pill <?= $filter === 'all' ? 'is-active' : '' ?>">
        All <span class="num"><?= $totalAll ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'active')) ?>"
         class="mm-status-pill <?= $filter === 'active' ? 'is-active' : '' ?>">
        Active <span class="num"><?= $activeCount ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'scheduled')) ?>"
         class="mm-status-pill <?= ($filter === 'scheduled' || $filter === 'inactive') ? 'is-active' : '' ?>">
        Scheduled / Inactive <span class="num"><?= $scheduledCount ?></span>
      </a>
    </div>

    <div class="mm-perpage-wrap">
      <label for="discountPerPageSelect" class="mm-perpage-label">Show</label>
      <select id="discountPerPageSelect" name="per_page" class="mm-input mm-filter-select mm-filter-select--sm" onchange="this.form.submit()">
        <?php foreach ([5, 10, 15, 25, 50] as $opt): ?>
          <option value="<?= $opt ?>" <?= ($perPage === $opt) ? 'selected' : '' ?>><?= $opt ?> / page</option>
        <?php endforeach; ?>
      </select>
    </div>

    <button type="submit" class="btn-mm btn-mm-primary btn-mm-sm">
      <i class="fa-solid fa-filter" aria-hidden="true"></i><span>Apply</span>
    </button>

    <?php if ($hasActiveFilter): ?>
      <a href="<?= url('admin-discounts') . ($perPage !== 10 ? '&amp;per_page=' . $perPage : '') ?>"
         class="btn-mm btn-mm-light btn-mm-sm" title="Reset filters">
        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Reset</span>
      </a>
    <?php endif; ?>
  </div>
</form>

<div class="mm-table-wrap">
  <div class="mm-table-scroll">
    <table class="mm-table" id="discountsTable">
      <thead>
        <tr>
          <th scope="col">Code &amp; Offer</th>
          <th scope="col">Discount</th>
          <th scope="col">Min. Order &amp; Scope</th>
          <th scope="col">Redemptions</th>
          <th scope="col">Valid Until</th>
          <th scope="col">Status</th>
          <th scope="col" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($rows)): ?>
          <?php $todayStr = date('Y-m-d'); ?>
          <?php foreach ($rows as $c): ?>
            <?php
              $cId = (int)($c['id'] ?? 0);
              $isActive = !empty($c['isActive']);
              $code = $c['code'] ?? '';
              $usedCount = (int)($c['usedCount'] ?? 0);
              $usageLimit = !empty($c['usageLimit']) ? (int)$c['usageLimit'] : null;
              $limitReached = ($usageLimit !== null && $usedCount >= $usageLimit);
              $isExpired = (!empty($c['expiryDate']) && $c['expiryDate'] < $todayStr);
              $catName = $c['applicableCategoryName'] ?? 'All Products';
              $totalSaved = (float)($c['totalDiscountGiven'] ?? 0);
            ?>
            <tr id="discount-row-<?= $cId ?>" class="<?= $isActive ? '' : 'is-row-inactive' ?>">
              <td>
                <strong><?= htmlspecialchars($code) ?></strong>
                <div style="font-size: .76rem; color: var(--ink-60);">
                  <?= htmlspecialchars((string)($c['title'] ?? '')) ?>
                </div>
              </td>
              <td>
                <?php if (($c['discountType'] ?? '') === 'percentage'): ?>
                  <span class="fw-semibold num"><?= htmlspecialchars((string)($c['discountValue'] ?? 0)) ?>%</span>
                  <div style="font-size: .74rem; color: var(--ink-40);">
                    <?= !empty($c['maximumDiscount']) ? ('Max &#8377;' . number_format((float)$c['maximumDiscount'], 2)) : 'No max cap' ?>
                  </div>
                <?php else: ?>
                  <span class="fw-semibold num">&#8377;<?= number_format((float)($c['discountValue'] ?? 0), 2) ?></span>
                  <div style="font-size: .74rem; color: var(--ink-40);">Flat</div>
                <?php endif; ?>
              </td>
              <td>
                <span class="num">&#8377;<?= number_format((float) ($c['minimumOrderValue'] ?? 0), 2) ?></span>
                <div style="font-size: .74rem; color: var(--ink-60);">
                  <?= htmlspecialchars($catName) ?>
                </div>
              </td>
              <td>
                <span class="num fw-semibold"><?= $usedCount ?></span><?= $usageLimit ? ' / <span class="num">' . $usageLimit . '</span>' : ' <span style="color:var(--ink-40);font-size:.74rem;">/ &infin;</span>' ?>
                <?php if ($limitReached): ?>
                  <span class="pill pill--warn ms-1" style="font-size:.66rem;padding:1px 6px;">Limit reached</span>
                <?php endif; ?>
                <?php if ($totalSaved > 0): ?>
                  <div class="num" style="font-size:.73rem;color:var(--ink-40);">&#8377;<?= number_format($totalSaved, 2) ?> saved</div>
                <?php endif; ?>
              </td>
              <td>
                <span class="num"><?= !empty($c['expiryDate']) ? date('d M Y', strtotime($c['expiryDate'])) : 'N/A' ?></span>
                <?php if ($isExpired): ?>
                  <div style="font-size:.7rem;color:var(--danger,#b42318);font-weight:600;">Expired</div>
                <?php endif; ?>
              </td>
              <td>
                <button type="button" 
                        class="status-toggle-btn <?= $isActive ? 'is-active' : 'is-inactive' ?>"
                        data-type="discount" 
                        data-id="<?= $cId ?>"
                        title="<?= $isActive ? 'Active: Click to Deactivate' : 'Inactive: Click to Activate' ?>">
                  <span class="status-dot"></span>
                  <span class="status-text"><?= $isActive ? 'Active' : 'Inactive' ?></span>
                </button>
              </td>
              <td class="is-actions text-end">
                <div class="mm-table-actions">
                  <a class="btn-mm btn-mm-light btn-mm-sm" href="<?= url('admin-edit-discount') ?>&amp;id=<?= $cId ?>">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span>Edit</span>
                  </a>
                  <button type="button" 
                          class="btn-mm <?= $isActive ? 'btn-mm-danger' : 'btn-mm-teal' ?> btn-mm-sm action-soft-toggle"
                          data-type="discount"
                          data-id="<?= $cId ?>" 
                          data-action="<?= $isActive ? 'deactivate' : 'activate' ?>"
                          data-name="<?= htmlspecialchars($code) ?>">
                    <i class="fa-solid <?= $isActive ? 'fa-ban' : 'fa-check' ?>" aria-hidden="true"></i>
                    <span><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="7" class="mm-table__empty">
              <i class="fas fa-ticket" aria-hidden="true"></i>
              <?php if ($hasActiveFilter): ?>
                No discounts match your current filter. <a href="<?= url('admin-discounts') ?>">Clear all filters</a>.
              <?php else: ?>
                No discounts found. <a href="<?= url('admin-add-discount') ?>">Add a discount</a>.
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
      'itemLabel'    => 'coupons',
      'ariaLabel'    => 'Discounts pagination',
  ]); ?>
</div>

<p class="mt-3 mb-0" style="font-size:.78rem;color:var(--ink-40)">
  <i class="fa-solid fa-circle-info me-1"></i> Deactivating a coupon prevents customers from applying it at checkout while preserving usage tracking and order audit records.
</p>

<script>
document.addEventListener('DOMContentLoaded', function () {
  function handleStatusToggle(type, id, action, callback) {
    var url = '<?= url("admin-toggle-status") ?>&type=' + encodeURIComponent(type) + '&id=' + encodeURIComponent(id) + '&action=' + encodeURIComponent(action) + '&ajax=1';
    
    fetch(url, {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (res) { return res.json(); })
    .then(function (data) {
      if (data.success && typeof callback === 'function') {
        callback(data);
        if (window.MediMax && window.MediMax.toast) {
          window.MediMax.toast(data.message || 'Status updated successfully.', 'fa-circle-check');
        }
      } else if (!data.success) {
        if (window.MediMax && window.MediMax.toast) {
          window.MediMax.toast(data.message || 'Operation failed.', 'fa-circle-exclamation');
        } else {
          alert(data.message || 'Operation failed.');
        }
      }
    })
    .catch(function (err) {
      console.error(err);
      window.location.reload();
    });
  }

  // Handle direct click on Status pill button
  document.querySelectorAll('#discountsTable .status-toggle-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      var type = this.getAttribute('data-type');
      var row = document.getElementById('discount-row-' + id);
      var actionBtn = row ? row.querySelector('.action-soft-toggle') : null;

      handleStatusToggle(type, id, 'toggle', function (data) {
        var isNowActive = (parseInt(data.is_active, 10) === 1);
        
        btn.classList.toggle('is-active', isNowActive);
        btn.classList.toggle('is-inactive', !isNowActive);
        btn.querySelector('.status-text').textContent = isNowActive ? 'Active' : 'Inactive';
        btn.setAttribute('title', isNowActive ? 'Active: Click to Deactivate' : 'Inactive: Click to Activate');
        
        if (row) {
          row.classList.toggle('is-row-inactive', !isNowActive);
        }
        if (actionBtn) {
          actionBtn.setAttribute('data-action', isNowActive ? 'deactivate' : 'activate');
          actionBtn.className = 'btn-mm ' + (isNowActive ? 'btn-mm-danger' : 'btn-mm-teal') + ' btn-mm-sm action-soft-toggle';
          actionBtn.querySelector('i').className = 'fa-solid ' + (isNowActive ? 'fa-ban' : 'fa-check');
          actionBtn.querySelector('span').textContent = isNowActive ? 'Deactivate' : 'Activate';
        }
      });
    });
  });

  // Handle Deactivate / Activate action button with confirmation
  document.querySelectorAll('#discountsTable .action-soft-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      var type = this.getAttribute('data-type');
      var action = this.getAttribute('data-action');
      var name = this.getAttribute('data-name');
      var row = document.getElementById('discount-row-' + id);
      var statusBtn = row ? row.querySelector('.status-toggle-btn') : null;

      var promptMsg = (action === 'deactivate') 
        ? "Deactivate coupon code '" + name + "'? It will be disabled at checkout."
        : "Reactivate coupon code '" + name + "'? It will become valid for customers.";

      if (!confirm(promptMsg)) return;

      handleStatusToggle(type, id, action, function (data) {
        var isNowActive = (parseInt(data.is_active, 10) === 1);
        
        btn.setAttribute('data-action', isNowActive ? 'deactivate' : 'activate');
        btn.className = 'btn-mm ' + (isNowActive ? 'btn-mm-danger' : 'btn-mm-teal') + ' btn-mm-sm action-soft-toggle';
        btn.querySelector('i').className = 'fa-solid ' + (isNowActive ? 'fa-ban' : 'fa-check');
        btn.querySelector('span').textContent = isNowActive ? 'Deactivate' : 'Activate';

        if (row) {
          row.classList.toggle('is-row-inactive', !isNowActive);
        }
        if (statusBtn) {
          statusBtn.classList.toggle('is-active', isNowActive);
          statusBtn.classList.toggle('is-inactive', !isNowActive);
          statusBtn.querySelector('.status-text').textContent = isNowActive ? 'Active' : 'Inactive';
          statusBtn.setAttribute('title', isNowActive ? 'Active: Click to Deactivate' : 'Inactive: Click to Activate');
        }
      });
    });
  });
});
</script>

<?php
$pageContent = ob_get_clean();
require APP_PATH . '/views/layouts/admin_layout.php';
?>
