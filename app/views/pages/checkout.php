<?php
Controller::partial('layouts/header', ['pageTitle' => $pageTitle ?? 'Checkout - MediMax.com']);

$items                = $cartItems ?? [];
$savedAddresses       = $savedAddresses ?? [];
$requiresPrescription = !empty($requiresPrescription);
$rxItems              = $rxItems ?? [];
$stockIssues          = $stockIssues ?? [];
$oldInput             = $oldInput ?? [];

$count = count($items);
$units = 0;
foreach ($items as $it) { $units += (int) ($it['quantity'] ?? 1); }
$subtotal       = (float)($subtotal ?? 0.0);
$deliveryFee    = (float)($deliveryFee ?? 0.0);
$discountAmount = (float)($discountAmount ?? 0.0);
$grandTotal     = (float)($grandTotal ?? 0.0);
$appliedCoupon  = $appliedCoupon ?? ($_SESSION['applied_coupon'] ?? null);

// Pre-select default/first saved address when not returning from a failed POST
$defaultAddr = null;
if (empty($oldInput) && !empty($savedAddresses)) {
    $defaultAddr = $savedAddresses[0];
}

$valName    = $oldInput['shipping_name']          ?? ($defaultAddr['full_name']     ?? ($_SESSION['user']['name'] ?? ''));
$valMobile  = $oldInput['shipping_mobile']        ?? ($defaultAddr['mobile']        ?? ($_SESSION['user']['phone'] ?? ''));
$valEmail   = $oldInput['shipping_email']         ?? ($defaultAddr['email']         ?? ($_SESSION['user']['email'] ?? ''));
$valAddr1   = $oldInput['shipping_address_line1'] ?? ($defaultAddr['address_line1'] ?? '');
$valAddr2   = $oldInput['shipping_address_line2'] ?? ($defaultAddr['address_line2'] ?? '');
$valCity    = $oldInput['shipping_city']          ?? ($defaultAddr['city']          ?? '');
$valState   = $oldInput['shipping_state']         ?? ($defaultAddr['state']         ?? 'Gujarat');
$valPincode = $oldInput['shipping_pincode']       ?? ($defaultAddr['pincode']       ?? '');
$valNotes   = $oldInput['order_notes']            ?? '';
$valAddrType= $oldInput['address_type']           ?? ($defaultAddr['address_type']  ?? 'Home');
$valSaveAddr= isset($oldInput['save_address']) ? ($oldInput['save_address'] === '1') : empty($savedAddresses);
$valPayMethod = strtoupper($oldInput['payment_method'] ?? 'UPI');
if (!in_array($valPayMethod, ['UPI', 'CARD', 'NETBANK', 'COD'], true)) {
    $valPayMethod = 'UPI';
}

$indianStates = [
    'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh',
    'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jharkhand',
    'Karnataka', 'Kerala', 'Madhya Pradesh', 'Maharashtra', 'Manipur',
    'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Punjab', 'Rajasthan',
    'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh',
    'Uttarakhand', 'West Bengal', 'Chandigarh', 'Puducherry', 'Jammu and Kashmir'
];
?>

<div class="page bg-light pb-5">
  <div class="mm-container">
    
    <div class="page-head mb-4">
      <p class="eyebrow mb-1">Final Step</p>
      <h1 class="title-page">Secure Checkout</h1>
      <p class="lede mb-0">Complete your delivery, prescription, and payment details below.</p>
    </div>

    <?php if (!empty($items)): ?>

      <?php if (!empty($stockIssues)): ?>
        <div class="alert alert-danger d-flex align-items-start gap-2 rounded-3 shadow-sm mb-4" role="alert">
          <i class="fas fa-triangle-exclamation mt-1 flex-shrink-0"></i>
          <div>
            <strong>Inventory check required:</strong>
            <ul class="mb-0 ps-3 mt-1">
              <?php foreach ($stockIssues as $issue): ?>
                <li><?= htmlspecialchars($issue) ?></li>
              <?php endforeach; ?>
            </ul>
            <a href="<?= url('cart') ?>" class="btn-mm btn-mm-ghost btn-mm-sm mt-2">
              <i class="fas fa-cart-shopping"></i><span>Adjust quantities in Cart</span>
            </a>
          </div>
        </div>
      <?php endif; ?>

      <div class="row g-4">
        <!-- Left Column: Forms -->
        <div class="col-lg-7 col-xl-8">
          
          <!-- Delivery Information -->
          <div class="mm-card mb-4 shadow-sm" style="border: none; border-radius: 12px; overflow: hidden;">
            <div class="p-3 text-white d-flex align-items-center gap-2" style="background-color: var(--navy, #26547C);">
              <i class="fas fa-truck-fast text-white"></i>
              <h4 class="mb-0 fs-5 fw-bold text-white" style="color: #ffffff !important;">1. Delivery Information</h4>
            </div>
            
            <div class="p-4">
              <!-- Saved Addresses (Loaded from user_addresses table) -->
              <div class="mb-4">
                <p class="eyebrow mb-2">Saved Addresses</p>
                <?php if (!empty($savedAddresses)): ?>
                  <div class="d-flex flex-wrap gap-3">
                    <?php foreach ($savedAddresses as $idx => $addr): ?>
                      <?php
                        $aId    = (int)$addr['id'];
                        $aType  = $addr['address_type'] ?? 'Home';
                        $aIcon  = $aType === 'Work' ? 'fa-building' : ($aType === 'Other' ? 'fa-location-dot' : 'fa-home');
                        $isSel  = ($defaultAddr && (int)$defaultAddr['id'] === $aId);
                      ?>
                      <button type="button"
                              class="saved-addr-card saved-addr-btn<?= $isSel ? ' is-selected' : '' ?>"
                              data-id="<?= $aId ?>"
                              data-type="<?= htmlspecialchars($aType) ?>"
                              data-name="<?= htmlspecialchars($addr['full_name']) ?>"
                              data-mobile="<?= htmlspecialchars($addr['mobile']) ?>"
                              data-email="<?= htmlspecialchars($addr['email'] ?? '') ?>"
                              data-address="<?= htmlspecialchars($addr['address_line1']) ?>"
                              data-area="<?= htmlspecialchars($addr['address_line2'] ?? '') ?>"
                              data-city="<?= htmlspecialchars($addr['city']) ?>"
                              data-state="<?= htmlspecialchars($addr['state']) ?>"
                              data-pincode="<?= htmlspecialchars($addr['pincode']) ?>">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                          <span class="saved-addr-badge">
                            <i class="fas <?= $aIcon ?>"></i> <?= htmlspecialchars($aType) ?>
                            <?php if (!empty($addr['is_default'])): ?>
                              <span class="saved-addr-default">&bull; Default</span>
                            <?php endif; ?>
                          </span>
                          <i class="fas fa-circle-check addr-check-icon" style="display: <?= $isSel ? 'inline-block' : 'none' ?>; font-size: 0.95rem; color: #2C7A80;"></i>
                        </div>
                        <div class="fw-bold saved-addr-name" style="font-size: 0.88rem; color: #1E293B;"><?= htmlspecialchars($addr['full_name']) ?></div>
                        <div class="text-muted text-truncate" style="font-size: 0.78rem;">
                          <?= htmlspecialchars($addr['city']) ?>, <?= htmlspecialchars($addr['state']) ?> - <?= htmlspecialchars($addr['pincode']) ?>
                        </div>
                      </button>
                    <?php endforeach; ?>

                    <button type="button" class="saved-addr-card-add" id="clearAddrBtn">
                      <i class="fas fa-plus-circle fs-6"></i> Add New Address
                    </button>
                  </div>
                <?php else: ?>
                  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 rounded-3" style="background: var(--mist, #E4F0F2); border: 1px dashed var(--line-strong, #cbd5e1);">
                    <span class="text-muted" style="font-size: .84rem;">
                      <i class="fas fa-location-dot me-1" style="color: var(--teal-700, #2C7A80);"></i>
                      No saved addresses yet. Enter your delivery details below and save this address for faster checkout next time.
                    </span>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Address & Prescription Form -->
              <form id="checkoutForm" action="<?= url('checkout/place-order') ?>" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="payment_method" id="selectedPaymentMethod" value="<?= htmlspecialchars($valPayMethod) ?>">

                <div class="row g-3">
                  <div class="col-md-6 mm-field mb-3">
                    <label class="form-label fw-bold" style="font-size: 0.85rem;">Full Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="shipping_name" id="delName" required value="<?= htmlspecialchars($valName) ?>">
                  </div>
                  <div class="col-md-6 mm-field mb-3">
                    <label class="form-label fw-bold" style="font-size: 0.85rem;">Mobile Number <span class="text-danger">*</span></label>
                    <input type="tel" class="form-control" name="shipping_mobile" id="delMobile" required pattern="[0-9]{10}" maxlength="10" placeholder="10 digit number" value="<?= htmlspecialchars($valMobile) ?>">
                  </div>
                  
                  <div class="col-md-12 mm-field mb-3">
                    <label class="form-label fw-bold" style="font-size: 0.85rem;">Email <span class="text-danger">*</span></label>
                    <input type="email" class="form-control" name="shipping_email" id="delEmail" required value="<?= htmlspecialchars($valEmail) ?>">
                  </div>

                  <div class="col-12 mm-field mb-3">
                    <label class="form-label fw-bold" style="font-size: 0.85rem;">Flat, House no., Building, Company, Apartment <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="shipping_address_line1" id="delAddress" required value="<?= htmlspecialchars($valAddr1) ?>">
                  </div>

                  <div class="col-12 mm-field mb-3">
                    <label class="form-label fw-bold" style="font-size: 0.85rem;">Area, Street, Sector, Village</label>
                    <input type="text" class="form-control" name="shipping_address_line2" id="delArea" value="<?= htmlspecialchars($valAddr2) ?>">
                  </div>

                  <div class="col-md-4 mm-field mb-3">
                    <label class="form-label fw-bold" style="font-size: 0.85rem;">Town/City <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="shipping_city" id="delCity" required value="<?= htmlspecialchars($valCity) ?>">
                  </div>

                  <div class="col-md-4 mm-field mb-3">
                    <label class="form-label fw-bold" style="font-size: 0.85rem;">State <span class="text-danger">*</span></label>
                    <select class="form-select" name="shipping_state" id="delState" required>
                      <option value="">Select State</option>
                      <?php foreach ($indianStates as $st): ?>
                        <option value="<?= htmlspecialchars($st) ?>" <?= strcasecmp($valState, $st) === 0 ? 'selected' : '' ?>><?= htmlspecialchars($st) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <div class="col-md-4 mm-field mb-3">
                    <label class="form-label fw-bold" style="font-size: 0.85rem;">Pincode <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="shipping_pincode" id="delPincode" required pattern="[0-9]{6}" maxlength="6" placeholder="6 digits" value="<?= htmlspecialchars($valPincode) ?>">
                  </div>

                  <!-- Address Type & Save Address Option -->
                  <div class="col-12 pt-1">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 p-3 rounded-3" style="background: var(--mist, #F4F6F8); border: 1px solid var(--line, #e2e8f0);">
                      <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="fw-semibold" style="font-size: .82rem;">Address label:</span>
                        <?php foreach (['Home', 'Work', 'Other'] as $lbl): ?>
                          <div class="form-check form-check-inline mb-0">
                            <input class="form-check-input" type="radio" name="address_type" id="addrType<?= $lbl ?>" value="<?= $lbl ?>" <?= $valAddrType === $lbl ? 'checked' : '' ?>>
                            <label class="form-check-label" for="addrType<?= $lbl ?>" style="font-size: .82rem;"><?= $lbl ?></label>
                          </div>
                        <?php endforeach; ?>
                      </div>
                      <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="save_address" id="saveAddressChk" value="1" <?= $valSaveAddr ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="saveAddressChk" style="font-size: .82rem; color: var(--navy, #26547C);">
                          Save this address for future orders
                        </label>
                      </div>
                    </div>
                  </div>

                  <!-- Prescription Upload Section -->
                  <div class="col-12 mt-3">
                    <div class="p-3 rounded-3" style="background: <?= $requiresPrescription ? '#FFF8F3' : 'var(--mist, #F4F6F8)' ?>; border: 1px solid <?= $requiresPrescription ? 'rgba(230, 120, 52, 0.45)' : 'var(--line, #e2e8f0)' ?>;">
                      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <label for="prescriptionFile" class="form-label fw-bold mb-0" style="font-size: .88rem; color: var(--navy, #26547C);">
                          <i class="fas fa-file-prescription me-1 <?= $requiresPrescription ? 'text-danger' : '' ?>" <?= $requiresPrescription ? '' : 'style="color: var(--teal-700, #2C7A80);"' ?>></i>
                          Doctor&rsquo;s Prescription
                          <?php if ($requiresPrescription): ?>
                            <span class="badge bg-danger ms-1" style="font-size: .7rem;">Required</span>
                          <?php else: ?>
                            <span class="badge bg-secondary-subtle text-secondary ms-1" style="font-size: .7rem;">Optional</span>
                          <?php endif; ?>
                        </label>
                        <span class="text-muted" style="font-size: .75rem;">JPG, PNG, WebP or PDF (max 5 MB)</span>
                      </div>

                      <?php if ($requiresPrescription): ?>
                        <p class="mb-2 text-danger" style="font-size: .8rem;">
                          Mandatory for: <strong><?= htmlspecialchars(implode(', ', $rxItems)) ?></strong>
                        </p>
                      <?php else: ?>
                        <p class="mb-2 text-muted" style="font-size: .78rem;">
                          No items in your cart require a prescription, but you may attach one if you want a pharmacist to verify it.
                        </p>
                      <?php endif; ?>

                      <div class="d-flex flex-wrap align-items-center gap-2">
                        <label for="prescriptionFile" class="btn-mm btn-mm-ghost btn-mm-sm mb-0" style="cursor: pointer;">
                          <i class="fas fa-cloud-arrow-up me-1"></i><span>Choose prescription file</span>
                        </label>
                        <input type="file"
                               class="d-none"
                               id="prescriptionFile"
                               name="prescription_file"
                               accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                               <?= $requiresPrescription ? 'required' : '' ?>>
                        <span id="rxFileNameDisplay" class="text-muted" style="font-size: .8rem;">No file chosen</span>
                      </div>
                      <p class="error-text mt-1 mb-0" id="rxFileError" aria-live="polite"></p>
                    </div>
                  </div>

                  <!-- Optional Order Notes -->
                  <div class="col-12 mt-2">
                    <label for="orderNotes" class="form-label fw-bold" style="font-size: 0.85rem;">Delivery Instructions / Order Notes <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="text" class="form-control" name="order_notes" id="orderNotes" maxlength="300" placeholder="e.g. Call upon arrival, leave at reception" value="<?= htmlspecialchars($valNotes) ?>">
                  </div>
                </div>
              </form>
            </div>
          </div>

          <!-- Payment Method -->
          <div class="mm-card mb-4 shadow-sm" style="border: none; border-radius: 12px; overflow: hidden;">
            <div class="p-3 text-white d-flex align-items-center gap-2" style="background-color: var(--navy, #26547C);">
              <i class="fas fa-credit-card text-white"></i>
              <h4 class="mb-0 fs-5 fw-bold text-white" style="color: #ffffff !important;">2. Payment Method</h4>
            </div>
            
            <div class="p-0">
              <div class="accordion" id="paymentAccordion">
                
                <!-- UPI -->
                <div class="accordion-item border-0 border-bottom">
                  <h2 class="accordion-header">
                    <button class="accordion-button bg-transparent shadow-none <?= $valPayMethod === 'UPI' ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#payUPI" aria-expanded="<?= $valPayMethod === 'UPI' ? 'true' : 'false' ?>" onclick="selectPayment('UPI')">
                      <div class="d-flex align-items-center gap-3">
                        <input class="form-check-input mt-0" type="radio" name="paymentMethodRadio" id="radioUPI" value="UPI" <?= $valPayMethod === 'UPI' ? 'checked' : '' ?>>
                        <i class="fas fa-qrcode fs-4" style="color: var(--navy, #26547C)"></i>
                        <div>
                          <span class="fw-bold d-block">UPI Options</span>
                          <small class="text-muted">Pay via Google Pay, PhonePe, Paytm, etc.</small>
                        </div>
                      </div>
                    </button>
                  </h2>
                  <div id="payUPI" class="accordion-collapse collapse <?= $valPayMethod === 'UPI' ? 'show' : '' ?>" data-bs-parent="#paymentAccordion">
                    <div class="accordion-body bg-light">
                      <div class="mb-3">
                        <label class="form-label fw-bold" style="font-size: 0.85rem;">Enter your UPI ID <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="upiId" name="upi_id" form="checkoutForm" placeholder="username@upi" <?= $valPayMethod === 'UPI' ? 'required' : '' ?>>
                        <div class="form-text">A payment request will be sent to your UPI app.</div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Credit/Debit Card -->
                <div class="accordion-item border-0 border-bottom">
                  <h2 class="accordion-header">
                    <button class="accordion-button bg-transparent shadow-none <?= $valPayMethod === 'CARD' ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#payCARD" aria-expanded="<?= $valPayMethod === 'CARD' ? 'true' : 'false' ?>" onclick="selectPayment('CARD')">
                      <div class="d-flex align-items-center gap-3">
                        <input class="form-check-input mt-0" type="radio" name="paymentMethodRadio" id="radioCARD" value="CARD" <?= $valPayMethod === 'CARD' ? 'checked' : '' ?>>
                        <i class="fas fa-credit-card fs-4" style="color: var(--navy, #26547C)"></i>
                        <div>
                          <span class="fw-bold d-block">Credit / Debit Card</span>
                          <small class="text-muted">Visa, Mastercard, RuPay, Maestro</small>
                        </div>
                      </div>
                    </button>
                  </h2>
                  <div id="payCARD" class="accordion-collapse collapse <?= $valPayMethod === 'CARD' ? 'show' : '' ?>" data-bs-parent="#paymentAccordion">
                    <div class="accordion-body bg-light">
                      <div class="row g-3">
                        <div class="col-12">
                          <label class="form-label fw-bold" style="font-size: 0.85rem;">Card Number <span class="text-danger">*</span></label>
                          <input type="text" class="form-control" id="cardNumber" name="card_number" form="checkoutForm" placeholder="0000 0000 0000 0000" maxlength="19" <?= $valPayMethod === 'CARD' ? 'required' : '' ?>>
                        </div>
                        <div class="col-6">
                          <label class="form-label fw-bold" style="font-size: 0.85rem;">Valid Through <span class="text-danger">*</span></label>
                          <input type="text" class="form-control" id="cardExpiry" name="card_expiry" form="checkoutForm" placeholder="MM/YY" maxlength="5" <?= $valPayMethod === 'CARD' ? 'required' : '' ?>>
                        </div>
                        <div class="col-6">
                          <label class="form-label fw-bold" style="font-size: 0.85rem;">CVV <span class="text-danger">*</span></label>
                          <div class="input-group">
                            <input type="password" class="form-control" id="cardCvv" name="card_cvv" form="checkoutForm" placeholder="123" maxlength="4" <?= $valPayMethod === 'CARD' ? 'required' : '' ?>>
                            <button class="btn btn-outline-secondary" type="button" id="toggleCvv"><i class="fas fa-eye"></i></button>
                          </div>
                        </div>
                        <div class="col-12">
                          <label class="form-label fw-bold" style="font-size: 0.85rem;">Name on Card <span class="text-danger">*</span></label>
                          <input type="text" class="form-control" id="cardName" name="card_name" form="checkoutForm" placeholder="Cardholder Name" <?= $valPayMethod === 'CARD' ? 'required' : '' ?>>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Net Banking -->
                <div class="accordion-item border-0 border-bottom">
                  <h2 class="accordion-header">
                    <button class="accordion-button bg-transparent shadow-none <?= $valPayMethod === 'NETBANK' ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#payNETBANK" aria-expanded="<?= $valPayMethod === 'NETBANK' ? 'true' : 'false' ?>" onclick="selectPayment('NETBANK')">
                      <div class="d-flex align-items-center gap-3">
                        <input class="form-check-input mt-0" type="radio" name="paymentMethodRadio" id="radioNETBANK" value="NETBANK" <?= $valPayMethod === 'NETBANK' ? 'checked' : '' ?>>
                        <i class="fas fa-building-columns fs-4" style="color: var(--navy, #26547C)"></i>
                        <div>
                          <span class="fw-bold d-block">Net Banking</span>
                          <small class="text-muted">Select from all major banks</small>
                        </div>
                      </div>
                    </button>
                  </h2>
                  <div id="payNETBANK" class="accordion-collapse collapse <?= $valPayMethod === 'NETBANK' ? 'show' : '' ?>" data-bs-parent="#paymentAccordion">
                    <div class="accordion-body bg-light">
                      <div class="mb-3">
                        <label class="form-label fw-bold" style="font-size: 0.85rem;">Select Bank <span class="text-danger">*</span></label>
                        <select class="form-select" id="bankSelect" name="bank_name" form="checkoutForm" <?= $valPayMethod === 'NETBANK' ? 'required' : '' ?>>
                          <option value="">Choose your bank...</option>
                          <option value="State Bank of India">State Bank of India</option>
                          <option value="HDFC Bank">HDFC Bank</option>
                          <option value="ICICI Bank">ICICI Bank</option>
                          <option value="Axis Bank">Axis Bank</option>
                          <option value="Kotak Mahindra Bank">Kotak Mahindra Bank</option>
                          <option value="Bank of Baroda">Bank of Baroda</option>
                        </select>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Cash on Delivery -->
                <div class="accordion-item border-0">
                  <h2 class="accordion-header">
                    <button class="accordion-button bg-transparent shadow-none <?= $valPayMethod === 'COD' ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#payCOD" aria-expanded="<?= $valPayMethod === 'COD' ? 'true' : 'false' ?>" onclick="selectPayment('COD')">
                      <div class="d-flex align-items-center gap-3">
                        <input class="form-check-input mt-0" type="radio" name="paymentMethodRadio" id="radioCOD" value="COD" <?= $valPayMethod === 'COD' ? 'checked' : '' ?>>
                        <i class="fas fa-money-bill-wave fs-4" style="color: var(--navy, #26547C)"></i>
                        <div>
                          <span class="fw-bold d-block">Cash on Delivery</span>
                          <small class="text-muted">Pay when your order arrives.</small>
                        </div>
                      </div>
                    </button>
                  </h2>
                  <div id="payCOD" class="accordion-collapse collapse <?= $valPayMethod === 'COD' ? 'show' : '' ?>" data-bs-parent="#paymentAccordion">
                    <div class="accordion-body bg-light">
                      <p class="mb-0 text-success fw-bold"><i class="fas fa-check-circle me-1"></i> Cash on Delivery is available for this order. No extra charges apply.</p>
                    </div>
                  </div>
                </div>

              </div>
            </div>
          </div>
          
          <div class="d-flex align-items-center justify-content-center gap-2 mb-4 text-muted" style="font-size: 0.8rem;">
            <i class="fas fa-lock"></i> Secure Encrypted Checkout &amp; Transaction Logging.
          </div>
          
        </div>

        <!-- Right Column: Order Summary -->
        <div class="col-lg-5 col-xl-4">
          <div class="mm-card sticky-top shadow-sm" style="top: 100px; border-radius: 12px; overflow: hidden; border: none;">
            <div class="p-3 text-white d-flex align-items-center gap-2" style="background-color: var(--navy, #26547C);">
              <i class="fas fa-receipt text-white"></i>
              <h4 class="mb-0 fs-5 fw-bold text-white" style="color: #ffffff !important;">Order Summary</h4>
            </div>
            
            <div class="p-3 bg-light border-bottom" style="max-height: 250px; overflow-y: auto;">
              <?php foreach ($items as $item): ?>
                <?php
                  $iName  = $item['name'] ?? 'Product';
                  $iPrice = (float) ($item['price'] ?? 0);
                  $iQty   = (int) ($item['quantity'] ?? 1);
                  $iImg   = $item['image'] ?? 'placeholder.png';
                  $iRx    = !empty($item['requires_prescription']);
                  $iStock = (int) ($item['stock_quantity'] ?? 0);
                ?>
                <div class="d-flex gap-2 mb-2 pb-2 border-bottom">
                  <img src="<?= asset('images/' . $iImg) ?>" alt="<?= htmlspecialchars($iName) ?>" 
                       style="width: 50px; height: 50px; object-fit: contain;"
                       data-fallback="<?= asset('images/assets/MediMax_Logo.png') ?>">
                  <div class="flex-grow-1">
                    <div class="fw-bold" style="font-size: 0.85rem; color: var(--navy, #26547C)">
                      <?= htmlspecialchars($iName) ?>
                      <?php if ($iRx): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1" style="font-size: .65rem;">Rx</span>
                      <?php endif; ?>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-1">
                      <span class="text-muted" style="font-size: 0.8rem;">
                        Qty: <?= $iQty ?>
                        <?php if ($iStock > 0 && $iStock <= 5): ?>
                          <span class="text-warning-emphasis ms-1">(<?= $iStock ?> left)</span>
                        <?php endif; ?>
                      </span>
                      <span class="fw-bold" style="font-size: 0.85rem;">&#8377;<?= number_format($iPrice * $iQty, 2) ?></span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="p-3">
              <div class="d-flex justify-content-between mb-2" style="font-size: 0.9rem;">
                <span class="text-muted">Subtotal (MRP)</span>
                <span class="fw-bold" id="chkSubtotal">&#8377;<?= number_format($subtotal, 2) ?></span>
              </div>
              <?php if ($discountAmount > 0): ?>
              <div class="d-flex justify-content-between mb-2 text-success" style="font-size: 0.9rem;">
                <span><i class="fas fa-ticket me-1"></i>Coupon Discount (<?= htmlspecialchars($appliedCoupon['code'] ?? '') ?>)</span>
                <span class="fw-bold" id="chkDiscount">-&#8377;<?= number_format($discountAmount, 2) ?></span>
              </div>
              <?php endif; ?>
              <div class="d-flex justify-content-between mb-3" style="font-size: 0.9rem;">
                <span class="text-muted">Delivery</span>
                <span class="fw-bold" id="chkDelivery">
                  <?php if ($deliveryFee === 0.00): ?>
                    &#8377;0.00 <span class="badge bg-success" style="font-size:0.65rem">FREE</span>
                  <?php else: ?>
                    &#8377;<?= number_format($deliveryFee, 2) ?>
                  <?php endif; ?>
                </span>
              </div>

              <hr>

              <div class="d-flex justify-content-between align-items-center mb-4">
                <span class="fs-5 fw-bold" style="color: var(--navy, #26547C)">Total Payable</span>
                <span class="fs-4 fw-bold" id="chkTotal" style="color: var(--amber, #E67834)">&#8377;<?= number_format($grandTotal, 2) ?></span>
              </div>

              <button type="submit"
                      form="checkoutForm"
                      id="placeOrderBtn"
                      <?= !empty($stockIssues) ? 'disabled' : '' ?>
                      class="btn-mm btn-mm-amber btn-mm-block btn-mm-lg shadow"
                      style="background-color: var(--amber, #E67834); color: #ffffff !important; border: none; border-radius: var(--r-pill, 999px);">
                <i class="fas fa-lock me-2 text-white" aria-hidden="true"></i><span id="placeOrderBtnText" class="text-white fw-bold">Place Order &amp; Pay &#8377;<?= number_format($grandTotal, 2) ?></span>
              </button>
            </div>
          </div>
        </div>
      </div>

    <?php else: ?>

      <?php Controller::component('empty_state', [
          'title'      => 'Your cart is empty',
          'message'    => 'You need to add products to your cart before checking out.',
          'buttonText' => 'Continue Shopping',
          'buttonLink' => url('products'),
          'icon'       => 'fa-cart-shopping',
      ]); ?>

    <?php endif; ?>

  </div>
</div>

<script>
window.selectPayment = function (method) {
  method = String(method || 'UPI').toUpperCase();
  var hidden = document.getElementById('selectedPaymentMethod');
  if (hidden) hidden.value = method;
  var radio = document.getElementById('radio' + method);
  if (radio) radio.checked = true;

  var upiEl   = document.getElementById('upiId');
  var cardNos = document.getElementById('cardNumber');
  var cardExp = document.getElementById('cardExpiry');
  var cardCvv = document.getElementById('cardCvv');
  var cardNm  = document.getElementById('cardName');
  var bankEl  = document.getElementById('bankSelect');

  if (upiEl)   upiEl.required   = (method === 'UPI');
  if (cardNos) cardNos.required = (method === 'CARD');
  if (cardExp) cardExp.required = (method === 'CARD');
  if (cardCvv) cardCvv.required = (method === 'CARD');
  if (cardNm)  cardNm.required  = (method === 'CARD');
  if (bankEl)  bankEl.required  = (method === 'NETBANK');
};

document.addEventListener('DOMContentLoaded', function () {
  var hiddenMethod = document.getElementById('selectedPaymentMethod');
  if (hiddenMethod) {
    window.selectPayment(hiddenMethod.value || 'UPI');
  }

  document.querySelectorAll('.saved-addr-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.saved-addr-btn').forEach(function(b){
        b.classList.remove('is-selected');
        var chk = b.querySelector('.addr-check-icon');
        if (chk) chk.style.display = 'none';
      });
      btn.classList.add('is-selected');
      var thisChk = btn.querySelector('.addr-check-icon');
      if (thisChk) thisChk.style.display = 'inline-block';

      if (document.getElementById('delName')) document.getElementById('delName').value = btn.dataset.name || '';
      if (document.getElementById('delMobile')) document.getElementById('delMobile').value = btn.dataset.mobile || '';
      if (document.getElementById('delEmail')) document.getElementById('delEmail').value = btn.dataset.email || '';
      if (document.getElementById('delAddress')) document.getElementById('delAddress').value = btn.dataset.address || '';
      if (document.getElementById('delArea')) document.getElementById('delArea').value = btn.dataset.area || '';
      if (document.getElementById('delCity')) document.getElementById('delCity').value = btn.dataset.city || '';
      if (document.getElementById('delState')) document.getElementById('delState').value = btn.dataset.state || '';
      if (document.getElementById('delPincode')) document.getElementById('delPincode').value = btn.dataset.pincode || '';

      var addrType = btn.dataset.type || 'Home';
      var typeRadio = document.getElementById('addrType' + addrType);
      if (typeRadio) typeRadio.checked = true;

      var saveChk = document.getElementById('saveAddressChk');
      if (saveChk) saveChk.checked = false;
    });
  });

  var clearBtn = document.getElementById('clearAddrBtn');
  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      document.querySelectorAll('.saved-addr-btn').forEach(function(b){
        b.classList.remove('is-selected');
        var chk = b.querySelector('.addr-check-icon');
        if (chk) chk.style.display = 'none';
      });
      ['delName', 'delMobile', 'delEmail', 'delAddress', 'delArea', 'delCity', 'delPincode'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.value = '';
      });
      var saveChk = document.getElementById('saveAddressChk');
      if (saveChk) saveChk.checked = true;
      var firstInput = document.getElementById('delName');
      if (firstInput) firstInput.focus();
    });
  }

  // Prescription file selection feedback & client validation
  var rxInput = document.getElementById('prescriptionFile');
  var rxDisplay = document.getElementById('rxFileNameDisplay');
  var rxError = document.getElementById('rxFileError');
  if (rxInput) {
    rxInput.addEventListener('change', function () {
      if (this.files && this.files[0]) {
        var file = this.files[0];
        var ext = file.name.split('.').pop().toLowerCase();
        var allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        if (!allowed.includes(ext)) {
          if (rxError) { rxError.textContent = 'Only JPG, JPEG, PNG, WebP, or PDF files are allowed.'; rxError.style.display = 'block'; }
          this.value = '';
          if (rxDisplay) { rxDisplay.textContent = 'Invalid file type'; rxDisplay.className = 'text-danger'; }
          return;
        }
        if (file.size > 5 * 1024 * 1024) {
          if (rxError) { rxError.textContent = 'Prescription file must be smaller than 5 MB.'; rxError.style.display = 'block'; }
          this.value = '';
          if (rxDisplay) { rxDisplay.textContent = 'File exceeds 5 MB'; rxDisplay.className = 'text-danger'; }
          return;
        }
        if (rxError) { rxError.textContent = ''; rxError.style.display = 'none'; }
        if (rxDisplay) {
          rxDisplay.textContent = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
          rxDisplay.className = 'text-success fw-semibold';
        }
      } else if (rxDisplay) {
        rxDisplay.textContent = 'No file chosen';
        rxDisplay.className = 'text-muted';
      }
    });
  }

  // CVV visibility toggle
  var toggleCvv = document.getElementById('toggleCvv');
  var cvvInput = document.getElementById('cardCvv');
  if (toggleCvv && cvvInput) {
    toggleCvv.addEventListener('click', function () {
      var icon = this.querySelector('i');
      if (cvvInput.type === 'password') {
        cvvInput.type = 'text';
        if (icon) { icon.classList.remove('fa-eye'); icon.classList.add('fa-eye-slash'); }
      } else {
        cvvInput.type = 'password';
        if (icon) { icon.classList.remove('fa-eye-slash'); icon.classList.add('fa-eye'); }
      }
    });
  }

  // Radio button click synchronization
  document.querySelectorAll('input[name="paymentMethodRadio"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      if (this.checked) {
        window.selectPayment(this.value);
      }
    });
  });

  // Validation feedback and loading state on place order button
  var chkForm = document.getElementById('checkoutForm');
  var orderBtn = document.getElementById('placeOrderBtn');
  if (chkForm && orderBtn) {
    chkForm.addEventListener('submit', function (e) {
      if (rxInput && rxInput.required && (!rxInput.files || rxInput.files.length === 0)) {
        e.preventDefault();
        if (rxError) {
          rxError.textContent = 'Please upload a valid doctor prescription before placing this order.';
          rxError.style.display = 'block';
        }
        rxInput.closest('div').scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
      if (chkForm.checkValidity()) {
        orderBtn.disabled = true;
        var btnText = document.getElementById('placeOrderBtnText');
        if (btnText) {
          btnText.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing Order...';
        }
      }
    });

    orderBtn.addEventListener('click', function () {
      if (rxInput && rxInput.required && (!rxInput.files || rxInput.files.length === 0)) {
        if (rxError) {
          rxError.textContent = 'Please upload a valid doctor prescription before placing this order.';
          rxError.style.display = 'block';
        }
      }
      if (!chkForm.checkValidity()) {
        chkForm.reportValidity();
        var invalidEl = chkForm.querySelector(':invalid');
        if (invalidEl) {
          invalidEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
          invalidEl.focus();
        }
      }
    });
  }
});
</script>

<?php Controller::partial('layouts/footer'); ?>
