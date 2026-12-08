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
  <div class="mm-orders-board" id="ordersTable">
    <div class="mm-orders-head" aria-hidden="true">
      <div>Order &amp; Customer</div>
      <div>Products</div>
      <div>Total &amp; Payment</div>
      <div>Fulfilment</div>
      <div class="text-lg-center">Actions</div>
    </div>

    <?php if (!empty($rows)): ?>
      <div class="mm-orders-list">
        <?php foreach ($rows as $order): ?>
          <?php
            $oId       = (int)($order['id'] ?? 0);
            $oNum      = !empty($order['order_number']) ? $order['order_number'] : ('MX-' . str_pad((string)$oId, 4, '0', STR_PAD_LEFT));
            $oName     = $order['name'] ?? 'Order';
            $itemCount = (int)($order['item_count'] ?? 1);
            $oQty      = (int)($order['quantity'] ?? 1);
            $oItems    = $order['items'] ?? [];
            if (empty($oItems)) {
                $oItems = [['name' => $oName, 'image' => $order['image'] ?? 'placeholder.png', 'quantity' => $oQty]];
            }
            $oAmt      = (float)($order['total_amount'] ?? $order['price'] ?? 0);
            $oDiscount = (float)($order['discount_amount'] ?? 0);
            $pay       = $order['payment'] ?? 'Pending';
            $payMethod = strtoupper((string)($order['payment_method'] ?? 'COD'));
            $del       = $order['delivery'] ?? 'Processing';
            $stamp     = strtotime((string)($order['placed_on'] ?? '')) ?: null;
            $delTone   = $del === 'Delivered' ? 'ok' : ($del === 'Shipped' ? 'info' : ($del === 'Cancelled' ? 'danger' : 'warn'));
            $payTone   = $pay === 'Completed' ? 'ok' : ($pay === 'Refunded' ? 'info' : ($pay === 'Failed' ? 'danger' : 'warn'));
            $delStep   = match ($del) { 'Delivered' => 4, 'Shipped' => 3, 'Cancelled' => 0, default => 2 };
            $detailUrl = url('admin-order-detail') . '&amp;id=' . $oId;
            $thumbSlice= array_slice($oItems, 0, 3);
            $extraThumbs = max(0, count($oItems) - 3);
            $secondName  = $oItems[1]['name'] ?? '';
          ?>
          <article class="mm-order-row is-status-<?= $delTone ?>" id="order-row-<?= $oId ?>">
            <!-- 1. Order & Customer -->
            <div class="mm-order-col-id">
              <a href="<?= $detailUrl ?>" class="mm-order-num" title="View full order details">
                #<?= htmlspecialchars($oNum) ?>
              </a>
              <div class="mm-order-cust">
                <span class="mm-order-cust__avatar">
                  <img src="<?= profileImage($order['customer_image'] ?? 'default_pfp.jpg') ?>" alt="" loading="lazy">
                </span>
                <span class="mm-order-cust__name" title="<?= htmlspecialchars((string)($order['customer_email'] ?? '')) ?>">
                  <?= htmlspecialchars((string)($order['customer'] ?? ('User #' . ($order['user_id'] ?? '—')))) ?>
                </span>
              </div>
              <div class="mm-order-date num">
                <i class="far fa-clock" aria-hidden="true"></i>
                <?php if ($stamp): ?>
                  <span><?= date('d M Y', $stamp) ?> &middot; <?= date('H:i', $stamp) ?></span>
                <?php else: ?>
                  <span>&mdash;</span>
                <?php endif; ?>
              </div>
            </div>

            <!-- 2. Multi-Item Products Preview -->
            <div class="mm-order-col-items">
              <a href="<?= $detailUrl ?>" class="mm-order-items-link">
                <div class="mm-thumb-stack" aria-hidden="true">
                  <?php foreach ($thumbSlice as $ti): ?>
                    <span class="mm-thumb-stack__item">
                      <img src="<?= asset('images/' . ($ti['image'] ?? 'placeholder.png')) ?>"
                           alt=""
                           loading="lazy"
                           data-fallback="<?= asset('images/assets/MediMax_Logo.png') ?>">
                    </span>
                  <?php endforeach; ?>
                  <?php if ($extraThumbs > 0): ?>
                    <span class="mm-thumb-stack__more num">+<?= $extraThumbs ?></span>
                  <?php endif; ?>
                </div>

                <div class="mm-order-items-text">
                  <strong class="mm-order-items-title" title="<?= htmlspecialchars($oName) ?>"><?= htmlspecialchars($oName) ?></strong>
                  <div class="mm-order-items-meta">
                    <span class="num"><?= $itemCount ?> <?= $itemCount === 1 ? 'item' : 'items' ?> &middot; <?= $oQty ?> <?= $oQty === 1 ? 'unit' : 'units' ?></span>
                    <?php if ($itemCount > 1): ?>
                      <span class="mm-more-pill num">+<?= $itemCount - 1 ?> more</span>
                    <?php endif; ?>
                    <?php if (!empty($order['prescription_file'])): ?>
                      <span class="mm-rx-inline">Rx</span>
                    <?php endif; ?>
                  </div>
                </div>
              </a>
            </div>

            <!-- 3. Total & Payment -->
            <div class="mm-order-col-pay">
              <div class="mm-order-total num">&#8377;<?= number_format($oAmt, 2) ?></div>
              <?php if ($oDiscount > 0): ?>
                <div class="mm-order-savings num">
                  Saved &#8377;<?= number_format($oDiscount, 2) ?><?= !empty($order['coupon_code']) ? ' (' . htmlspecialchars($order['coupon_code']) . ')' : '' ?>
                </div>
              <?php endif; ?>
              <div class="mm-order-pay-badges">
                <span class="pill pill--<?= $payTone ?>"><?= htmlspecialchars($pay) ?></span>
              </div>
            </div>

            <!-- 4. Fulfilment Stage -->
            <div class="mm-order-col-fulfil">
              <span class="pill pill--<?= $delTone ?>"><?= htmlspecialchars($del) ?></span>
              <?php if ($del !== 'Cancelled'): ?>
                <div class="mm-mini-progress" title="Stage <?= $delStep ?> of 4">
                  <?php for ($s = 1; $s <= 4; $s++): ?>
                    <span class="mm-mini-progress__bar <?= $delStep >= $s ? 'is-done' : '' ?>"></span>
                  <?php endfor; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- 5. Actions -->
            <?php
              $isPaidDone       = in_array($pay, ['Completed', 'Refunded'], true);
              $isDelivered      = ($del === 'Delivered');
              $isCancelled      = ($del === 'Cancelled');
              $isFullyCompleted = ($isPaidDone && $isDelivered) || $isCancelled;
            ?>
            <div class="mm-order-col-acts<?= $isFullyCompleted ? ' is-single' : '' ?>">
              <a href="<?= $detailUrl ?>" class="btn-mm btn-mm-primary btn-mm-sm mm-order-act-btn" title="View full order details">
                <i class="fas fa-eye" aria-hidden="true"></i><span>View</span>
              </a>
              <?php if (!$isFullyCompleted): ?>
                <button type="button"
                        class="btn-mm btn-mm-danger btn-mm-sm mm-order-act-btn btn-remove-order"
                        data-remove-order="<?= $oId ?>"
                        data-order-num="<?= htmlspecialchars($oNum) ?>"
                        <?= $isDelivered ? 'disabled aria-disabled="true" title="Delivered orders cannot be cancelled"' : 'title="Cancel order"' ?>>
                  <i class="fa-solid fa-ban" aria-hidden="true"></i><span>Cancel</span>
                </button>
                <button type="button"
                        class="mm-order-quick-btn mm-order-act-btn btn-mark-order"
                        data-mark="payment"
                        data-order="<?= $oId ?>"
                        <?= $isPaidDone ? 'disabled aria-disabled="true" title="Payment already completed"' : 'title="Mark payment as completed"' ?>>
                  <i class="fas fa-check" aria-hidden="true"></i><span><?= $isPaidDone ? 'Paid' : 'Mark paid' ?></span>
                </button>
                <button type="button"
                        class="mm-order-quick-btn mm-order-act-btn btn-mark-order"
                        data-mark="delivery"
                        data-order="<?= $oId ?>"
                        <?= $isDelivered ? 'disabled aria-disabled="true" title="Order already delivered"' : 'title="Mark order as delivered"' ?>>
                  <i class="fas fa-truck-fast" aria-hidden="true"></i><span><?= $isDelivered ? 'Delivered' : 'Deliver' ?></span>
                </button>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="mm-table__empty">
        <i class="fas fa-receipt" aria-hidden="true"></i>
        <?php if ($hasActiveFilter): ?>
          No orders match your current filter. <a href="<?= url('admin-orders') ?>">Clear all filters</a>.
        <?php else: ?>
          No orders yet.
        <?php endif; ?>
      </div>
    <?php endif; ?>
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
      var oNum = this.getAttribute('data-order-num') || ('MX-' + oId.padStart(4, '0'));
      if (confirm('Are you sure you want to cancel order #' + oNum + '?')) {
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
