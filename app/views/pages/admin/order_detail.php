<?php
ob_start();

$o        = $order ?? [];
$oId      = (int)($o['id'] ?? 0);
$orderNum = !empty($o['order_number']) ? $o['order_number'] : ('MX-' . str_pad((string)$oId, 4, '0', STR_PAD_LEFT));
$pay      = $o['payment_status'] ?? 'Pending';
$payMethod= strtoupper((string)($o['payment_method'] ?? 'COD'));
$del      = $o['delivery_status'] ?? 'Processing';
$placedTs = !empty($o['placed_at']) ? strtotime((string)$o['placed_at']) : null;
$updTs    = !empty($o['updated_at']) ? strtotime((string)$o['updated_at']) : null;

$subtotal  = (float)($o['subtotal'] ?? 0);
$discount  = (float)($o['discount_amount'] ?? 0);
$delFee    = (float)($o['delivery_fee'] ?? 0);
$grandTotal= (float)($o['total_amount'] ?? 0);

$itemRows  = $items ?? [];
$payRows   = $payments ?? [];
$totalUnits= 0;
foreach ($itemRows as $it) {
    $totalUnits += (int)($it['quantity'] ?? 1);
}
if ($subtotal <= 0 && !empty($itemRows)) {
    foreach ($itemRows as $it) {
        $subtotal += (float)($it['subtotal'] ?? ((float)$it['unit_price'] * (int)$it['quantity']));
    }
}

$delTone = $del === 'Delivered' ? 'ok' : ($del === 'Shipped' ? 'info' : ($del === 'Cancelled' ? 'danger' : 'warn'));
$payTone = $pay === 'Completed' ? 'ok' : ($pay === 'Refunded' ? 'info' : ($pay === 'Failed' ? 'danger' : 'warn'));
$delStep = match ($del) {
    'Delivered' => 4,
    'Shipped'   => 3,
    'Cancelled' => 0,
    default     => 2,
};

$custName  = $o['customer_name'] ?: (!empty($o['customer_username']) ? '@' . $o['customer_username'] : ($o['shipping_name'] ?? 'Customer'));
$custEmail = $o['customer_email'] ?: ($o['shipping_email'] ?? '');
$custPhone = $o['customer_phone'] ?: ($o['shipping_mobile'] ?? '');
$rxPath    = trim((string)($o['prescription_file'] ?? ''));
$rxExt     = $rxPath !== '' ? strtolower(pathinfo($rxPath, PATHINFO_EXTENSION)) : '';
$rxUrl     = $rxPath !== '' ? (BASE_URL . 'public/' . ltrim($rxPath, '/')) : '';
?>

<div class="admin-section-head mb-4">
  <div>
    <p class="eyebrow">Order #MX-<?= str_pad((string)$oId, 4, '0', STR_PAD_LEFT) ?></p>
    <h2 class="title-section mt-2 mb-1">
      <span class="num">#<?= htmlspecialchars($orderNum) ?></span>
    </h2>
    <p class="mb-0">
      Placed <?= $placedTs ? date('d M Y, h:i A', $placedTs) : '—' ?>
      &middot; <span class="num"><?= count($itemRows) ?></span> <?= count($itemRows) === 1 ? 'product' : 'products' ?>
      (<span class="num"><?= $totalUnits ?></span> <?= $totalUnits === 1 ? 'unit' : 'units' ?>)
      <?php if ($updTs): ?>
        &middot; Last updated <?= date('d M Y, h:i A', $updTs) ?>
      <?php endif; ?>
    </p>
  </div>

  <div class="d-flex flex-wrap align-items-center gap-2">
    <span class="pill pill--<?= $payTone ?>"><?= htmlspecialchars($pay) ?> (<?= htmlspecialchars($payMethod) ?>)</span>
    <span class="pill pill--<?= $delTone ?>"><?= htmlspecialchars($del) ?></span>
    <button type="button" class="btn-mm btn-mm-light btn-mm-sm" onclick="window.print()">
      <i class="fas fa-print" aria-hidden="true"></i><span>Print</span>
    </button>
    <a href="<?= url('admin-orders') ?>" class="btn-mm btn-mm-ghost btn-mm-sm">
      <i class="fas fa-arrow-left" aria-hidden="true"></i><span>All orders</span>
    </a>
  </div>
</div>

<!-- Fulfilment Progress & Admin Quick Actions -->
<div class="panel p-4 mb-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <div>
      <p class="eyebrow mb-1">Fulfilment &amp; Actions</p>
      <h3 class="h6 fw-bold mb-0" style="color: var(--navy);">Update payment or delivery stage</h3>
    </div>

    <div class="d-flex flex-wrap gap-2">
      <?php if ($pay !== 'Completed' && $del !== 'Cancelled'): ?>
        <form action="<?= url('admin-update-order-status') ?>" method="POST" class="d-inline">
          <input type="hidden" name="order_id" value="<?= $oId ?>">
          <input type="hidden" name="action" value="mark_payment">
          <input type="hidden" name="return_to" value="detail">
          <button type="submit" class="btn-mm btn-mm-teal btn-mm-sm">
            <i class="fas fa-check" aria-hidden="true"></i><span>Mark Paid</span>
          </button>
        </form>
      <?php endif; ?>

      <?php if ($del === 'Processing'): ?>
        <form action="<?= url('admin-update-order-status') ?>" method="POST" class="d-inline">
          <input type="hidden" name="order_id" value="<?= $oId ?>">
          <input type="hidden" name="action" value="mark_shipped">
          <input type="hidden" name="return_to" value="detail">
          <button type="submit" class="btn-mm btn-mm-primary btn-mm-sm">
            <i class="fas fa-truck-fast" aria-hidden="true"></i><span>Mark Shipped</span>
          </button>
        </form>
      <?php endif; ?>

      <?php if ($del !== 'Delivered' && $del !== 'Cancelled'): ?>
        <form action="<?= url('admin-update-order-status') ?>" method="POST" class="d-inline">
          <input type="hidden" name="order_id" value="<?= $oId ?>">
          <input type="hidden" name="action" value="mark_delivery">
          <input type="hidden" name="return_to" value="detail">
          <button type="submit" class="btn-mm btn-mm-primary btn-mm-sm">
            <i class="fas fa-check-double" aria-hidden="true"></i><span>Mark Delivered</span>
          </button>
        </form>

        <form action="<?= url('admin-update-order-status') ?>" method="POST" class="d-inline"
              onsubmit="return confirm('Cancel order #<?= htmlspecialchars($orderNum) ?>?');">
          <input type="hidden" name="order_id" value="<?= $oId ?>">
          <input type="hidden" name="action" value="cancel">
          <input type="hidden" name="return_to" value="detail">
          <button type="submit" class="btn-mm btn-mm-danger btn-mm-sm">
            <i class="fas fa-ban" aria-hidden="true"></i><span>Cancel Order</span>
          </button>
        </form>
      <?php endif; ?>

      <?php if ($pay === 'Completed' && $del === 'Cancelled'): ?>
        <form action="<?= url('admin-update-order-status') ?>" method="POST" class="d-inline">
          <input type="hidden" name="order_id" value="<?= $oId ?>">
          <input type="hidden" name="action" value="mark_refunded">
          <input type="hidden" name="return_to" value="detail">
          <button type="submit" class="btn-mm btn-mm-light btn-mm-sm">
            <i class="fas fa-rotate-left" aria-hidden="true"></i><span>Mark Refunded</span>
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($del !== 'Cancelled'): ?>
    <div class="d-flex justify-content-between align-items-center position-relative pt-2 mx-2 mx-md-4" style="z-index: 1;">
      <div class="position-absolute w-100" style="height: 3px; background-color: #e2e8f0; top: 18px; z-index: -1;"></div>
      <?php $progWidth = match ($delStep) { 2 => '33%', 3 => '66%', 4 => '100%', default => '0%' }; ?>
      <div class="position-absolute" style="height: 3px; background-color: var(--ok); width: <?= $progWidth ?>; top: 18px; z-index: -1;"></div>

      <?php
      $steps = [
          1 => 'Placed',
          2 => 'Processing',
          3 => 'Shipped',
          4 => 'Delivered',
      ];
      foreach ($steps as $idx => $label):
          $done = ($delStep >= $idx);
      ?>
        <div class="text-center bg-white px-2">
          <div class="rounded-circle d-flex align-items-center justify-content-center mx-auto"
               style="width: 24px; height: 24px; font-size: .68rem; <?= $done ? 'background: var(--ok); color: #fff;' : 'background: #f8fafc; border: 2px solid #cbd5e1; color: var(--ink-40);' ?>">
            <i class="fas <?= $done ? 'fa-check' : 'fa-circle' ?>" style="<?= $done ? '' : 'font-size:.35rem;' ?>"></i>
          </div>
          <span style="font-size: .74rem; color: <?= $done ? 'var(--ok)' : 'var(--ink-40)' ?>;" class="fw-semibold mt-1 d-block">
            <?= $label ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="p-3 rounded-3 d-flex align-items-center gap-2" style="background: var(--danger-bg); color: var(--danger); font-size: .86rem; font-weight: 600;">
      <i class="fas fa-circle-xmark" aria-hidden="true"></i>
      <span>This order has been cancelled.</span>
    </div>
  <?php endif; ?>
</div>

<div class="mm-order-detail-grid">

  <!-- Left Column: Ordered Products, Financial Summary, Payments -->
  <div class="d-flex flex-column gap-4">

    <!-- All Ordered Products -->
    <div class="mm-table-wrap">
      <div class="p-3 px-4 border-bottom d-flex align-items-center justify-content-between" style="background: var(--ice);">
        <div>
          <p class="eyebrow mb-1">Line Items</p>
          <h3 class="h6 fw-bold mb-0" style="color: var(--navy);">Products in this order</h3>
        </div>
        <span class="pill pill--neutral"><?= count($itemRows) ?> <?= count($itemRows) === 1 ? 'item' : 'items' ?> &middot; <?= $totalUnits ?> units</span>
      </div>

      <div class="mm-table-scroll">
        <table class="mm-table">
          <thead>
            <tr>
              <th scope="col">Product</th>
              <th scope="col">SKU</th>
              <th scope="col">Unit Price</th>
              <th scope="col">Qty</th>
              <th scope="col" class="text-end">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($itemRows)): ?>
              <?php foreach ($itemRows as $it): ?>
                <?php
                  $pName  = $it['product_name'] ?? 'Product';
                  $pSku   = $it['product_sku'] ?? '—';
                  $pImg   = !empty($it['product_image']) ? $it['product_image'] : 'placeholder.png';
                  $pPrice = (float)($it['unit_price'] ?? 0);
                  $pQty   = (int)($it['quantity'] ?? 1);
                  $pSub   = (float)($it['subtotal'] ?? ($pPrice * $pQty));
                  $isRx   = !empty($it['requires_prescription']);
                  $cat    = $it['category_name'] ?? '';
                ?>
                <tr>
                  <td>
                    <div class="cell-product">
                      <img class="mm-table__thumb" src="<?= asset('images/' . $pImg) ?>" alt="<?= htmlspecialchars($pName) ?>"
                           data-fallback="<?= asset('images/assets/MediMax_Logo.png') ?>">
                      <div>
                        <strong>
                          <?= htmlspecialchars($pName) ?>
                          <?php if ($isRx): ?>
                            <span class="mm-rx-inline ms-1">Rx</span>
                          <?php endif; ?>
                        </strong>
                        <?php if ($cat !== ''): ?>
                          <span><?= htmlspecialchars($cat) ?></span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td class="mm-col-nowrap"><span class="mm-table__id"><?= htmlspecialchars($pSku) ?></span></td>
                  <td class="mm-col-nowrap"><span class="num">&#8377;<?= number_format($pPrice, 2) ?></span></td>
                  <td class="mm-col-nowrap"><span class="num fw-bold">&times;<?= $pQty ?></span></td>
                  <td class="mm-col-nowrap text-end"><span class="num fw-bold" style="color: var(--navy);">&#8377;<?= number_format($pSub, 2) ?></span></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="5" class="mm-table__empty">No line items recorded for this order.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Financial Breakdown Footer -->
      <div class="p-4 border-top" style="background: rgba(242, 248, 249, .55);">
        <div class="ms-auto" style="max-width: 340px;">
          <div class="d-flex justify-content-between mb-2" style="font-size: .88rem; color: var(--ink-60);">
            <span>Items Subtotal</span>
            <span class="num fw-semibold" style="color: var(--ink);">&#8377;<?= number_format($subtotal, 2) ?></span>
          </div>

          <div class="d-flex justify-content-between mb-2" style="font-size: .88rem; color: <?= $discount > 0 ? 'var(--ok)' : 'var(--ink-60)' ?>;">
            <span>
              Discount
              <?php if (!empty($o['coupon_code'])): ?>
                <span class="pill pill--ok ms-1" style="padding: 1px 7px; font-size: .68rem;">
                  <i class="fas fa-ticket" aria-hidden="true"></i><?= htmlspecialchars($o['coupon_code']) ?>
                </span>
              <?php endif; ?>
            </span>
            <span class="num fw-bold">
              <?= $discount > 0 ? ('-&minus;&#8377;' . number_format($discount, 2)) : '&#8377;0.00' ?>
            </span>
          </div>

          <?php if (!empty($o['coupon_title']) && $discount > 0): ?>
            <div class="text-end mb-2" style="font-size: .74rem; color: var(--ink-40);">
              Applied offer: <?= htmlspecialchars($o['coupon_title']) ?>
            </div>
          <?php endif; ?>

          <div class="d-flex justify-content-between mb-3" style="font-size: .88rem; color: var(--ink-60);">
            <span>Delivery Fee</span>
            <span class="num fw-semibold" style="color: <?= $delFee <= 0 ? 'var(--ok)' : 'var(--ink)' ?>;">
              <?= $delFee > 0 ? ('&#8377;' . number_format($delFee, 2)) : 'FREE' ?>
            </span>
          </div>

          <div class="d-flex justify-content-between align-items-center pt-3 border-top">
            <span class="fw-bold" style="font-size: 1rem; color: var(--navy);">Grand Total</span>
            <span class="num fw-bold" style="font-size: 1.35rem; color: var(--amber);">&#8377;<?= number_format($grandTotal, 2) ?></span>
          </div>
        </div>
      </div>
    </div>

    <!-- Payment & Transaction Log -->
    <div class="panel p-4">
      <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
        <div>
          <p class="eyebrow mb-1">Billing</p>
          <h3 class="h6 fw-bold mb-0" style="color: var(--navy);">Payment &amp; Transaction Details</h3>
        </div>
        <span class="pill pill--<?= $payTone ?>"><?= htmlspecialchars($pay) ?></span>
      </div>

      <?php if (!empty($payRows)): ?>
        <?php foreach ($payRows as $pr): ?>
          <div class="p-3 rounded-3 mb-2" style="background: var(--ice); border: 1px solid var(--line);">
            <div class="mm-detail-kv">
              <div>
                <span class="mm-detail-kv__label">Payment Method</span>
                <span class="mm-detail-kv__val"><?= htmlspecialchars(strtoupper((string)$pr['payment_method'])) ?></span>
              </div>
              <div>
                <span class="mm-detail-kv__label">Transaction Ref</span>
                <span class="mm-detail-kv__val num"><?= !empty($pr['transaction_ref']) ? htmlspecialchars($pr['transaction_ref']) : 'N/A (COD)' ?></span>
              </div>
              <div>
                <span class="mm-detail-kv__label">Amount</span>
                <span class="mm-detail-kv__val num">&#8377;<?= number_format((float)$pr['amount'], 2) ?></span>
              </div>
              <div>
                <span class="mm-detail-kv__label">Recorded At</span>
                <span class="mm-detail-kv__val num"><?= !empty($pr['created_at']) ? date('d M Y, H:i', strtotime($pr['created_at'])) : '—' ?></span>
              </div>
            </div>
            <?php if (!empty($pr['payment_details'])): ?>
              <div class="mt-2 pt-2 border-top" style="font-size: .82rem; color: var(--ink-60);">
                <strong style="color: var(--ink);">Details:</strong> <?= htmlspecialchars($pr['payment_details']) ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="mm-detail-kv">
          <div>
            <span class="mm-detail-kv__label">Payment Method</span>
            <span class="mm-detail-kv__val"><?= htmlspecialchars($payMethod) ?></span>
          </div>
          <div>
            <span class="mm-detail-kv__label">Payment Status</span>
            <span class="mm-detail-kv__val"><?= htmlspecialchars($pay) ?></span>
          </div>
          <div>
            <span class="mm-detail-kv__label">Amount</span>
            <span class="mm-detail-kv__val num">&#8377;<?= number_format($grandTotal, 2) ?></span>
          </div>
        </div>
      <?php endif; ?>
    </div>

  </div>

  <!-- Right Column: Customer, Shipping Address, Prescription -->
  <div class="d-flex flex-column gap-4">

    <!-- Customer Card -->
    <div class="panel p-4">
      <p class="eyebrow mb-2">Customer</p>
      <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom">
        <span class="avatar avatar--lg">
          <img src="<?= profileImage($o['customer_image'] ?? 'default_pfp.jpg') ?>" alt="<?= htmlspecialchars($custName) ?>">
        </span>
        <div class="min-w-0">
          <strong class="d-block" style="font-size: .96rem; color: var(--navy);"><?= htmlspecialchars($custName) ?></strong>
          <?php if (!empty($o['customer_username'])): ?>
            <span class="num d-block" style="font-size: .78rem; color: var(--teal-700);">@<?= htmlspecialchars($o['customer_username']) ?></span>
          <?php endif; ?>
          <span class="mm-table__id">U<?= str_pad((string)($o['user_id'] ?? 0), 3, '0', STR_PAD_LEFT) ?></span>
        </div>
      </div>

      <div class="d-flex flex-column gap-2" style="font-size: .84rem;">
        <div>
          <span class="mm-detail-kv__label">Account Email</span>
          <span class="mm-detail-kv__val num"><?= htmlspecialchars($custEmail ?: '—') ?></span>
        </div>
        <div>
          <span class="mm-detail-kv__label">Contact Phone</span>
          <span class="mm-detail-kv__val num"><?= htmlspecialchars($custPhone ?: '—') ?></span>
        </div>
        <?php if (!empty($o['user_id'])): ?>
          <div class="mt-2">
            <a href="<?= url('admin-edit-user') . '&amp;id=' . (int)$o['user_id'] ?>" class="btn-mm btn-mm-light btn-mm-sm">
              <i class="fas fa-user-pen" aria-hidden="true"></i><span>View / Edit User</span>
            </a>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Shipping Address Card -->
    <div class="panel p-4">
      <p class="eyebrow mb-2">Delivery Address</p>
      <h3 class="h6 fw-bold mb-2" style="color: var(--navy);"><?= htmlspecialchars($o['shipping_name'] ?? 'Recipient') ?></h3>
      <p class="mb-2" style="font-size: .86rem; color: var(--ink-60); line-height: 1.55;">
        <?= htmlspecialchars($o['shipping_address_line1'] ?? '') ?><br>
        <?php if (!empty($o['shipping_address_line2'])): ?>
          <?= htmlspecialchars($o['shipping_address_line2']) ?><br>
        <?php endif; ?>
        <?= htmlspecialchars($o['shipping_city'] ?? '') ?>, <?= htmlspecialchars($o['shipping_state'] ?? '') ?> &ndash;
        <span class="num fw-bold" style="color: var(--ink);"><?= htmlspecialchars($o['shipping_pincode'] ?? '') ?></span>
      </p>

      <div class="pt-2 border-top d-flex flex-column gap-1" style="font-size: .82rem;">
        <div><i class="fas fa-phone me-2 text-muted"></i><span class="num"><?= htmlspecialchars($o['shipping_mobile'] ?? '—') ?></span></div>
        <div><i class="fas fa-envelope me-2 text-muted"></i><span class="num"><?= htmlspecialchars($o['shipping_email'] ?? '—') ?></span></div>
      </div>

      <?php if (!empty($o['order_notes'])): ?>
        <div class="mt-3 p-3 rounded-3" style="background: var(--warn-bg); color: var(--warn); font-size: .82rem;">
          <strong class="d-block mb-1"><i class="fas fa-note-sticky me-1"></i>Delivery Instructions</strong>
          <?= htmlspecialchars($o['order_notes']) ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Prescription Card -->
    <div class="panel p-4">
      <div class="d-flex align-items-center justify-content-between mb-3">
        <div>
          <p class="eyebrow mb-1">Verification</p>
          <h3 class="h6 fw-bold mb-0" style="color: var(--navy);">Doctor&rsquo;s Prescription</h3>
        </div>
        <?php if ($rxPath !== ''): ?>
          <span class="pill pill--ok">Attached</span>
        <?php else: ?>
          <span class="pill pill--neutral">None</span>
        <?php endif; ?>
      </div>

      <?php if ($rxPath !== ''): ?>
        <?php if (in_array($rxExt, ['jpg', 'jpeg', 'png', 'webp'], true)): ?>
          <a href="<?= htmlspecialchars($rxUrl) ?>" target="_blank" rel="noopener noreferrer" class="d-block mb-3">
            <img src="<?= htmlspecialchars($rxUrl) ?>" alt="Customer Prescription" class="mm-rx-preview-img">
          </a>
        <?php else: ?>
          <div class="p-3 rounded-3 mb-3 d-flex align-items-center gap-3" style="background: var(--ice); border: 1px solid var(--line);">
            <i class="fas fa-file-pdf fs-2" style="color: var(--danger);"></i>
            <div class="min-w-0">
              <strong class="d-block" style="font-size: .86rem;">PDF Prescription</strong>
              <span class="num text-muted" style="font-size: .74rem;"><?= htmlspecialchars(basename($rxPath)) ?></span>
            </div>
          </div>
        <?php endif; ?>
        <a href="<?= htmlspecialchars($rxUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn-mm btn-mm-primary btn-mm-sm btn-mm-block">
          <i class="fas fa-up-right-from-square" aria-hidden="true"></i><span>Open Full Prescription</span>
        </a>
      <?php else: ?>
        <p class="mb-0 text-muted" style="font-size: .84rem;">
          No prescription document was uploaded for this order.
        </p>
      <?php endif; ?>
    </div>

  </div>

</div>

<?php
$pageContent = ob_get_clean();
require APP_PATH . '/views/layouts/admin_layout.php';
?>
