<?php
ob_start();
$old = $oldInput ?? [];
$cats = $categories ?? [];
$valCode     = (string)($old['code'] ?? '');
$valTitle    = (string)($old['title'] ?? '');
$valDesc     = (string)($old['description'] ?? '');
$valType     = (string)($old['discountType'] ?? 'percentage');
$valValue    = (string)($old['discountValue'] ?? '');
$valMinOrder = (string)($old['minimumOrderValue'] ?? '0');
$valMaxDisc  = (string)($old['maximumDiscount'] ?? '');
$valCatId    = (string)($old['applicableCategoryId'] ?? '');
$valLimit    = (string)($old['usageLimit'] ?? '');
$valExpiry   = (string)($old['expiryDate'] ?? date('Y-m-d', strtotime('+30 days')));
$valActive   = empty($old) || !empty($old['isActive']);
?>

<div class="form-card" style="max-width: 640px;">
  <div class="form-card__head">
    <p class="eyebrow">Marketing</p>
    <h2 class="title-page">Add a discount</h2>
    <p>Create a new coupon code to offer discounts to customers.</p>
  </div>

  <form action="<?= url('admin-add-discount') ?>" method="POST">
    <div class="row">
      <div class="col-md-6 mm-field">
        <label for="code">Coupon Code</label>
        <input class="mm-input" type="text" id="code" name="code" required value="<?= htmlspecialchars($valCode) ?>" placeholder="e.g. SUMMER20" style="text-transform: uppercase;">
      </div>
      <div class="col-md-6 mm-field">
        <label for="title">Discount Name</label>
        <input class="mm-input" type="text" id="title" name="title" required value="<?= htmlspecialchars($valTitle) ?>" placeholder="20% Summer Sale">
      </div>
    </div>

    <div class="mm-field">
      <label for="description">Description <span style="font-weight: 400; color: var(--ink-40);">(optional)</span></label>
      <input class="mm-input" type="text" id="description" name="description" maxlength="255" value="<?= htmlspecialchars($valDesc) ?>" placeholder="Short customer-facing description">
    </div>

    <div class="row">
      <div class="col-md-6 mm-field">
        <label for="discountType">Discount Type</label>
        <select class="mm-input" id="discountType" name="discountType" required>
          <option value="percentage" <?= $valType === 'percentage' ? 'selected' : '' ?>>Percentage (%)</option>
          <option value="fixed" <?= $valType === 'fixed' ? 'selected' : '' ?>>Fixed Amount (&#8377;)</option>
        </select>
      </div>
      <div class="col-md-6 mm-field">
        <label for="discountValue">Value</label>
        <input class="mm-input num" type="number" step="0.01" min="0.01" id="discountValue" name="discountValue" required value="<?= htmlspecialchars($valValue) ?>" placeholder="20">
      </div>
    </div>

    <div class="row">
      <div class="col-md-6 mm-field">
        <label for="minimumOrderValue">Minimum Order (&#8377;)</label>
        <input class="mm-input num" type="number" step="0.01" min="0" id="minimumOrderValue" name="minimumOrderValue" required value="<?= htmlspecialchars($valMinOrder) ?>" placeholder="499">
      </div>
      <div class="col-md-6 mm-field" id="maxDiscountWrap">
        <label for="maximumDiscount">Maximum Discount (&#8377;)</label>
        <input class="mm-input num" type="number" step="0.01" min="0" id="maximumDiscount" name="maximumDiscount" value="<?= htmlspecialchars($valMaxDisc) ?>" placeholder="Leave empty for no cap">
      </div>
    </div>

    <div class="row">
      <div class="col-md-6 mm-field">
        <label for="applicableCategoryId">Applicable Category</label>
        <select class="mm-input" id="applicableCategoryId" name="applicableCategoryId">
          <option value="">All Products</option>
          <?php foreach ($cats as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>" <?= ((string)$cat['id'] === $valCatId) ? 'selected' : '' ?>>
              <?= htmlspecialchars($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6 mm-field">
        <label for="usageLimit">Usage Limit <span style="font-weight: 400; color: var(--ink-40);">(optional)</span></label>
        <input class="mm-input num" type="number" min="1" id="usageLimit" name="usageLimit" value="<?= htmlspecialchars($valLimit) ?>" placeholder="Leave empty for unlimited">
      </div>
    </div>

    <div class="mm-field">
      <label for="expiryDate">Expiry Date</label>
      <input class="mm-input" type="date" id="expiryDate" name="expiryDate" required value="<?= htmlspecialchars($valExpiry) ?>">
    </div>

    <div class="mm-field form-check">
      <input class="form-check-input" type="checkbox" id="isActive" name="isActive" <?= $valActive ? 'checked' : '' ?>>
      <label class="form-check-label" for="isActive">Active</label>
    </div>

    <div class="form-actions mt-4">
      <button type="submit" class="btn-mm btn-mm-primary btn-mm-lg btn-mm-block">
        <i class="fas fa-plus" aria-hidden="true"></i><span>Create discount</span>
      </button>
      <a class="btn-mm btn-mm-ghost btn-mm-block" href="<?= url('admin-discounts') ?>">
        <i class="fas fa-arrow-left" aria-hidden="true"></i><span>Cancel</span>
      </a>
    </div>
  </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var typeSel = document.getElementById('discountType');
  var maxInput = document.getElementById('maximumDiscount');
  var valInput = document.getElementById('discountValue');
  function syncDiscountType() {
    if (!typeSel || !maxInput) return;
    var isPct = typeSel.value === 'percentage';
    maxInput.disabled = !isPct;
    if (valInput) {
      if (isPct) valInput.setAttribute('max', '100');
      else valInput.removeAttribute('max');
    }
  }
  if (typeSel) {
    typeSel.addEventListener('change', syncDiscountType);
    syncDiscountType();
  }
});
</script>

<?php
$pageContent = ob_get_clean();
require APP_PATH . '/views/layouts/admin_layout.php';
?>
