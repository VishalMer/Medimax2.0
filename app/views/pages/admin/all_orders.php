<?php
ob_start();

$rows = $orders ?? [];
$summary = $summary ?? [
    'total_all'         => count($rows),
    'awaiting_payment'  => 0,
    'awaiting_delivery' => 0,
    'total_revenue'     => 0.0,
];
$filters = $filters ?? [
    'q'        => '',
    'payment'  => 'all',
    'delivery' => 'all',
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

$perPage          = (int)($pagination['per_page'] ?? 10);
$revenue          = (float)($summary['total_revenue'] ?? 0);
$awaitingPay      = (int)($summary['awaiting_payment'] ?? 0);
$awaitingDelivery = (int)($summary['awaiting_delivery'] ?? 0);

$buildPageUrl = static function (int $targetPage) use ($filters): string {
    $params = ['page' => 'admin-orders'];
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    if ($filters['payment'] !== '' && $filters['payment'] !== 'all') {
        $params['payment'] = $filters['payment'];
    }
    if ($filters['delivery'] !== '' && $filters['delivery'] !== 'all') {
        $params['delivery'] = $filters['delivery'];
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

$hasActiveFilter = ($filters['q'] !== '' || $filters['payment'] !== 'all' || $filters['delivery'] !== 'all');
?>

<div class="admin-section-head">
  <div>
    <p class="eyebrow">Fulfilment</p>
    <h2 class="title-section mt-2 mb-0">All orders</h2>
    <p><span class="num"><?= (int)$summary['total_all'] ?></span> orders &middot; <span class="num">&#8377;<?= number_format($revenue, 2) ?></span> booked</p>
  </div>
</div>

<div class="stat-grid mb-4">
  <?php Controller::component('stat_card', [
      'title' => 'Awaiting payment', 'value' => $awaitingPay, 'icon' => 'fas fa-hourglass-half', 'tone' => 'amber',
  ]); ?>
  <?php Controller::component('stat_card', [
      'title' => 'Still in transit', 'value' => $awaitingDelivery, 'icon' => 'fas fa-truck-fast', 'tone' => 'navy',
  ]); ?>
  <?php Controller::component('stat_card', [
      'title' => 'Booked value', 'value' => '₹' . number_format($revenue, 2), 'icon' => 'fas fa-indian-rupee-sign',
  ]); ?>
</div>

<form method="get" action="<?= BASE_URL ?>" class="mm-filter-bar" id="orderFilterForm">
  <input type="hidden" name="page" value="admin-orders">

  <div class="mm-filter-bar__search">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <input type="search"
           name="q"
           class="mm-input mm-filter-input"
           value="<?= htmlspecialchars($filters['q']) ?>"
           placeholder="Search by order #, customer, email, or product..."
           aria-label="Search orders">
  </div>

  <div class="mm-filter-bar__controls">
    <select name="payment" class="mm-input mm-filter-select" aria-label="Filter by payment status" onchange="this.form.submit()">
      <option value="all">All payments</option>
      <?php foreach (['Pending', 'Completed', 'Failed', 'Refunded'] as $pStatus): ?>
        <option value="<?= $pStatus ?>" <?= $filters['payment'] === $pStatus ? 'selected' : '' ?>><?= $pStatus ?></option>
      <?php endforeach; ?>
    </select>

    <select name="delivery" class="mm-input mm-filter-select" aria-label="Filter by delivery status" onchange="this.form.submit()">
      <option value="all">All delivery</option>
      <?php foreach (['Processing', 'Shipped', 'Delivered', 'Cancelled'] as $dStatus): ?>
        <option value="<?= $dStatus ?>" <?= $filters['delivery'] === $dStatus ? 'selected' : '' ?>><?= $dStatus ?></option>
      <?php endforeach; ?>
    </select>

    <div class="mm-perpage-wrap">
      <label for="orderPerPageSelect" class="mm-perpage-label">Show</label>
      <select id="orderPerPageSelect" name="per_page" class="mm-input mm-filter-select mm-filter-select--sm" onchange="this.form.submit()">
        <?php foreach ([5, 10, 15, 25, 50] as $opt): ?>
          <option value="<?= $opt ?>" <?= ($perPage === $opt) ? 'selected' : '' ?>><?= $opt ?> / page</option>
        <?php endforeach; ?>
      </select>
    </div>

    <button type="submit" class="btn-mm btn-mm-primary btn-mm-sm">
      <i class="fa-solid fa-filter" aria-hidden="true"></i><span>Apply</span>
    </button>

    <?php if ($hasActiveFilter): ?>
      <a href="<?= url('admin-orders') . ($perPage !== 10 ? '&amp;per_page=' . $perPage : '') ?>"
         class="btn-mm btn-mm-light btn-mm-sm" title="Reset filters">
        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Reset</span>
      </a>
    <?php endif; ?>
  </div>
</form>

<div class="mm-table-wrap">
  <div class="mm-table-scroll">
    <table class="mm-table" id="ordersTable">
      <thead>
        <tr>
          <th scope="col">Order</th>
          <th scope="col">Product</th>
          <th scope="col">Qty</th>
          <th scope="col">Amount</th>
          <th scope="col">Payment</th>
          <th scope="col">Delivery</th>
          <th scope="col">Placed</th>
          <th scope="col" class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($rows)): ?>
          <?php foreach ($rows as $order): ?>
            <?php
              $oId   = $order['id'] ?? '';
              $oName = $order['name'] ?? 'Product';
              $oQty  = (int) ($order['quantity'] ?? 1);
              $oAmt  = (float) ($order['price'] ?? 0) * $oQty;
              $pay   = $order['payment']  ?? 'Pending';
              $del   = $order['delivery'] ?? 'Processing';
              $stamp = strtotime((string) ($order['placed_on'] ?? '')) ?: null;
              $delTone = $del === 'Delivered' ? 'ok' : ($del === 'Shipped' ? 'info' : 'warn');
            ?>
            <tr id="order-row-<?= $oId ?>">
              <td>
                <span class="mm-table__id">#MX-<?= str_pad((string) $oId, 4, '0', STR_PAD_LEFT) ?></span><br>
                <span style="font-size:.7rem;color:var(--ink-40)">user <?= htmlspecialchars((string) ($order['user_id'] ?? '—')) ?></span>
              </td>
              <td>
                <div class="cell-product">
                  <img class="mm-table__thumb" src="<?= asset('images/' . ($order['image'] ?? '')) ?>" alt="" loading="lazy"
                       data-fallback="<?= asset('images/assets/MediMax_Logo.png') ?>">
                  <div>
                    <strong><?= htmlspecialchars($oName) ?></strong>
                    <span>&#8377;<?= number_format((float) ($order['price'] ?? 0), 2) ?> each</span>
                  </div>
                </div>
              </td>
              <td><span class="num">&times;<?= $oQty ?></span></td>
              <td><span class="num">&#8377;<?= number_format($oAmt, 2) ?></span></td>
              <td>
                <span class="pill pill--<?= $pay === 'Completed' ? 'ok' : 'warn' ?>"><?= htmlspecialchars($pay) ?></span>
                <?php if ($pay !== 'Completed'): ?>
                  <button type="button" class="btn-mm btn-mm-light btn-mm-sm mt-2 btn-mark-order" data-mark="payment" data-order="<?= $oId ?>">
                    <i class="fas fa-check" aria-hidden="true"></i><span>Mark paid</span>
                  </button>
                <?php endif; ?>
              </td>
              <td>
                <span class="pill pill--<?= $delTone ?>"><?= htmlspecialchars($del) ?></span>
                <?php if ($del !== 'Delivered'): ?>
                  <button type="button" class="btn-mm btn-mm-light btn-mm-sm mt-2 btn-mark-order" data-mark="delivery" data-order="<?= $oId ?>">
                    <i class="fas fa-check" aria-hidden="true"></i><span>Mark delivered</span>
                  </button>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($stamp): ?>
                  <span class="num"><?= date('d M Y', $stamp) ?></span><br>
                  <span class="num" style="font-size:.7rem;color:var(--ink-40)"><?= date('H:i', $stamp) ?></span>
                <?php else: ?>
                  <span style="color:var(--ink-40)">&mdash;</span>
                <?php endif; ?>
              </td>
              <td class="is-actions text-end">
                <button type="button" class="btn-mm btn-mm-danger btn-mm-sm btn-remove-order"
                        data-remove-order="<?= $oId ?>">
                  <i class="fa-solid fa-ban" aria-hidden="true"></i><span>Cancel</span>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="8" class="mm-table__empty">
              <i class="fas fa-receipt" aria-hidden="true"></i>
              <?php if ($hasActiveFilter): ?>
                No orders match your current filter. <a href="<?= url('admin-orders') ?>">Clear all filters</a>.
              <?php else: ?>
                No orders yet.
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
      'itemLabel'    => 'orders',
      'ariaLabel'    => 'Orders pagination',
  ]); ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  function handleOrderAction(orderId, action) {
    var url = '<?= url("admin-update-order-status") ?>&action=' + encodeURIComponent(action) + '&order_id=' + encodeURIComponent(orderId) + '&ajax=1';
    fetch(url, {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
      if (data.success) {
        window.location.reload();
      } else {
        if (window.MediMax && window.MediMax.toast) {
          window.MediMax.toast(data.message || 'Operation failed.', 'fa-circle-exclamation');
        } else {
          alert(data.message || 'Operation failed.');
        }
      }
    })
    .catch(function(err) {
      console.error(err);
      window.location.reload();
    });
  }

  document.querySelectorAll('.btn-mark-order').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var oId = this.getAttribute('data-order');
      var type = this.getAttribute('data-mark');
      handleOrderAction(oId, type === 'payment' ? 'mark_payment' : 'mark_delivery');
    });
  });

  document.querySelectorAll('.btn-remove-order').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var oId = this.getAttribute('data-remove-order');
      if (confirm('Are you sure you want to cancel order #MX-' + oId.padStart(4, '0') + '?')) {
        handleOrderAction(oId, 'remove_order');
      }
    });
  });
});
</script>

<?php
$pageContent = ob_get_clean();
require APP_PATH . '/views/layouts/admin_layout.php';
?>
