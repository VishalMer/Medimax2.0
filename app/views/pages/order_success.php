<?php
Controller::partial('layouts/header', ['pageTitle' => $pageTitle ?? 'Order Successful - MediMax.com']);
?>

<div class="page">
  <div class="mm-container">
    <div class="row justify-content-center">
      <div class="col-md-8 col-lg-6">
        
        <div class="mm-card text-center p-4 p-md-5 shadow-sm" style="border-radius: 16px; border: 1px solid var(--line); border-top: 6px solid var(--ok, #1F7A55);">
          
          <div class="mb-4">
            <div class="d-inline-flex align-items-center justify-content-center text-white rounded-circle shadow-sm" style="width: 76px; height: 76px; background: var(--ok, #1F7A55);">
              <i class="fas fa-check fs-2"></i>
            </div>
          </div>

          <h2 class="fw-bold mb-2" style="color: var(--navy, #26547C);">Order Placed Successfully!</h2>
          <p class="text-muted mb-4">Thank you for shopping with MediMax. Your order has been received and is being processed.</p>
          
          <div class="p-3 rounded-3 mb-4 text-start" style="background: var(--ice, #F2F8F9); border: 1px solid var(--line);">
            <div class="row">
              <div class="col-6 mb-2">
                <span class="text-muted d-block" style="font-size: 0.8rem;">Order ID</span>
                <span class="fw-bold num" style="color: var(--ink, #10293C);"><?= htmlspecialchars($orderId) ?></span>
              </div>
              <div class="col-6 mb-2">
                <span class="text-muted d-block" style="font-size: 0.8rem;">Estimated Delivery</span>
                <span class="fw-bold" style="color: var(--ok, #1F7A55);">2–4 Business Days</span>
              </div>
              <div class="col-6 mb-2">
                <span class="text-muted d-block" style="font-size: 0.8rem;">Order Total</span>
                <span class="fw-bold num" style="color: var(--amber, #E67834);">&#8377;<?= htmlspecialchars($amount) ?></span>
              </div>
              <div class="col-6 mb-2">
                <span class="text-muted d-block" style="font-size: 0.8rem;">Payment Method</span>
                <span class="fw-bold" style="color: var(--ink, #10293C);">
                  <?= strtoupper((string)$method) === 'RAZORPAY' ? 'Razorpay Online' : htmlspecialchars(strtoupper((string)$method)) ?>
                </span>
              </div>
              <?php if (!empty($transactionRef)): ?>
                <div class="col-12 mt-1 mb-1">
                  <span class="text-muted d-block" style="font-size: 0.8rem;">Transaction Reference</span>
                  <span class="fw-semibold num" style="color: var(--navy, #26547C);"><?= htmlspecialchars($transactionRef) ?></span>
                </div>
              <?php endif; ?>
              <div class="col-12 mt-2">
                <span class="text-muted d-block mb-1" style="font-size: 0.8rem;">Payment Status</span>
                <?php if ($method === 'COD'): ?>
                  <span class="pill pill--warn pill--plain mb-0"><i class="fas fa-hourglass-half" aria-hidden="true"></i>Payment on Delivery</span>
                <?php else: ?>
                  <span class="pill pill--ok pill--plain mb-0"><i class="fas fa-check-circle" aria-hidden="true"></i>Paid</span>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- Order Status Timeline -->
          <div class="d-flex justify-content-between align-items-center position-relative mb-5 mt-4 mx-3" style="z-index: 1;">
            <div class="position-absolute w-100" style="height: 4px; background-color: #e9ecef; top: 50%; transform: translateY(-50%); z-index: -1;"></div>
            <div class="position-absolute" style="height: 4px; background-color: var(--ok, #1F7A55); width: 25%; top: 50%; transform: translateY(-50%); z-index: -1;"></div>
            
            <div class="text-center bg-white px-1">
              <div class="rounded-circle text-white d-flex justify-content-center align-items-center mx-auto" style="width: 24px; height: 24px; font-size: 0.7rem; background: var(--ok, #1F7A55);"><i class="fas fa-check"></i></div>
              <span style="font-size: 0.7rem; color: var(--ok, #1F7A55);" class="fw-bold mt-1 d-block">Placed</span>
            </div>
            <div class="text-center bg-white px-1">
              <div class="rounded-circle bg-light border border-2 d-flex justify-content-center align-items-center mx-auto" style="width: 24px; height: 24px; font-size: 0.7rem;"></div>
              <span style="font-size: 0.7rem;" class="text-muted mt-1 d-block">Confirmed</span>
            </div>
            <div class="text-center bg-white px-1">
              <div class="rounded-circle bg-light border border-2 d-flex justify-content-center align-items-center mx-auto" style="width: 24px; height: 24px; font-size: 0.7rem;"></div>
              <span style="font-size: 0.7rem;" class="text-muted mt-1 d-block">Packed</span>
            </div>
            <div class="text-center bg-white px-1">
              <div class="rounded-circle bg-light border border-2 d-flex justify-content-center align-items-center mx-auto" style="width: 24px; height: 24px; font-size: 0.7rem;"></div>
              <span style="font-size: 0.7rem;" class="text-muted mt-1 d-block">Shipped</span>
            </div>
            <div class="text-center bg-white px-1">
              <div class="rounded-circle bg-light border border-2 d-flex justify-content-center align-items-center mx-auto" style="width: 24px; height: 24px; font-size: 0.7rem;"></div>
              <span style="font-size: 0.7rem;" class="text-muted mt-1 d-block">Delivered</span>
            </div>
          </div>

          <div class="d-flex gap-3 justify-content-center flex-wrap">
            <a href="<?= url('orders') ?>" class="btn-mm btn-mm-light">
              <i class="fas fa-box-open" aria-hidden="true"></i><span>View Order</span>
            </a>
            <a href="<?= url('products') ?>" class="btn-mm btn-mm-teal">
              <i class="fas fa-arrow-left" aria-hidden="true"></i><span>Continue Shopping</span>
            </a>
          </div>

        </div>
      </div>
    </div>
  </div>
</div>

<?php Controller::partial('layouts/footer'); ?>
