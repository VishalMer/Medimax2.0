(function () {
  'use strict';

  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  document.addEventListener('DOMContentLoaded', function () {

    /* --- Navbar: condense once the page scrolls & back-to-top animation --- */
    var nav = document.querySelector('.mm-nav');
    var toTop = document.querySelector('.to-top');

    function onScroll() {
      var y = window.scrollY;
      if (nav) nav.classList.toggle('is-stuck', y > 12);
      if (toTop) toTop.classList.toggle('is-visible', y > 520);
    }
    if (nav || toTop) {
      onScroll();
      window.addEventListener('scroll', onScroll, { passive: true });
    }
    if (toTop) {
      toTop.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
      });
    }

    /* --- Profile menu toggle ------------------------------------------- */
    var profileBtn = document.getElementById('profileOptionsBtn');
    var profileMenu = document.getElementById('profileOptions');

    if (profileBtn && profileMenu) {
      profileBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        var isHidden = profileMenu.classList.contains('d-none');
        profileMenu.classList.toggle('d-none');
        profileBtn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
      });

      document.addEventListener('click', function (e) {
        if (!profileMenu.contains(e.target) && !profileBtn.contains(e.target)) {
          profileMenu.classList.add('d-none');
          profileBtn.setAttribute('aria-expanded', 'false');
        }
      });
    }

    /* --- Admin Rail: Preserve scroll position & mobile drawer toggle --- */
    var adminRail = document.getElementById('adminRail');
    var adminBurger = document.querySelector('.admin-burger');
    var adminScrim = document.querySelector('.admin-scrim');

    if (adminRail) {
      // 1. Restore scroll position
      var savedScroll = sessionStorage.getItem('adminRailScroll');
      if (savedScroll !== null) {
        adminRail.scrollTop = parseInt(savedScroll, 10);
        requestAnimationFrame(function () {
          adminRail.scrollTop = parseInt(savedScroll, 10);
        });
      } else {
        var activeLink = adminRail.querySelector('.rail-link.is-active');
        if (activeLink) {
          activeLink.scrollIntoView({ block: 'nearest' });
        }
      }

      // 2. Save scroll position on link click
      adminRail.addEventListener('click', function (e) {
        var link = e.target.closest('a.rail-link');
        if (link) {
          if (link.classList.contains('is-exit')) {
            sessionStorage.removeItem('adminRailScroll');
          } else {
            sessionStorage.setItem('adminRailScroll', adminRail.scrollTop);
          }
        }
      });

      // 3. Also save scroll position on beforeunload
      window.addEventListener('beforeunload', function () {
        if (adminRail) {
          sessionStorage.setItem('adminRailScroll', adminRail.scrollTop);
        }
      });

      // 4. Mobile drawer toggle
      if (adminBurger) {
        adminBurger.addEventListener('click', function () {
          var open = adminRail.classList.toggle('is-open');
          if (adminScrim) adminScrim.classList.toggle('is-open', open);
          adminBurger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
      }
      if (adminScrim) {
        adminScrim.addEventListener('click', function () {
          adminRail.classList.remove('is-open');
          adminScrim.classList.remove('is-open');
          if (adminBurger) adminBurger.setAttribute('aria-expanded', 'false');
        });
      }
    }

    /* --- Password visibility toggler ---------------------------------- */
    document.querySelectorAll('.pw-toggle').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var targetId = btn.getAttribute('data-pw-toggle') || 'password';
        var input = document.getElementById(targetId);
        if (!input) return;
        var icon = btn.querySelector('i');
        if (input.type === 'password') {
          input.type = 'text';
          if (icon) {
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
          }
        } else {
          input.type = 'password';
          if (icon) {
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
          }
        }
      });
    });

    /* --- Scroll reveal ------------------------------------------------- */
    var revealables = document.querySelectorAll('.reveal');
    if (revealables.length) {
      if (reduceMotion || !('IntersectionObserver' in window)) {
        revealables.forEach(function (el) { el.classList.add('is-in'); });
      } else {
        var io = new IntersectionObserver(function (entries) {
          entries.forEach(function (entry) {
            if (entry.isIntersecting) {
              entry.target.classList.add('is-in');
              io.unobserve(entry.target);
            }
          });
        }, { rootMargin: '0px 0px -8% 0px', threshold: 0.06 });
        revealables.forEach(function (el) { io.observe(el); });
      }
    }

    /* --- Shared jQuery form validation ------------------------------- */
    if (window.jQuery) {
      (function ($) {
        function validateField(input) {
          var field = $(input);
          var value = field.val() ? String(field.val()).trim() : '';
          var errorSpan = $('#' + (field.attr('id') || field.attr('name')) + 'Error');
          if (!errorSpan.length) errorSpan = field.siblings('.validation-error, .error-text').first();
          if (!errorSpan.length) {
            var group = field.closest('.input-group, .mm-input-group, .mm-field--pw');
            if (group.length) errorSpan = group.siblings('.validation-error, .error-text').first();
          }
          if (!errorSpan.length) {
            errorSpan = field.closest('.mm-field, .form-group, .mb-3, .col-md-6, .col-12').find('.validation-error, .error-text').first();
          }
          var validationType = field.data('validation') || '';
          var minLength = field.data('min') || 0;
          var maxLength = field.data('max') || 9999;
          var filesize = field.data('filesize') || 0;
          var fileTypes = String(field.data('filetypes') || '').split(',').filter(Boolean);
          var errorMessage = '';

          if (!validationType) return true;

          if (validationType.includes('required') && value === '') {
            errorMessage = 'This field is required.';
          }
          if (!errorMessage && value !== '' && validationType.includes('email') &&
              !/^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(value)) {
            errorMessage = 'Please enter a valid email address.';
          }
          if (!errorMessage && value !== '' && validationType.includes('strongPassword') &&
              !/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,25}$/.test(value)) {
            errorMessage = 'Password must be at least 8 characters, include uppercase, lowercase, number, and special character.';
          }
          if (!errorMessage && validationType.includes('confirmPassword')) {
            var password = $('#' + field.data('password-id')).val().trim();
            if (value !== password) errorMessage = 'Passwords do not match.';
          }
          if (!errorMessage && validationType.includes('terms') && !field.is(':checked')) {
            errorMessage = 'You must agree to the Terms & Conditions.';
          }
          if (!errorMessage && value !== '' && validationType.includes('alpha') && !/^[A-Za-z\s]+$/.test(value)) {
            errorMessage = 'Only letters are allowed.';
          }
          if (!errorMessage && value !== '' && validationType.includes('username') && !/^[A-Za-z0-9_]+$/.test(value)) {
            errorMessage = 'Only letters, numbers, and underscores are allowed.';
          }
          if (!errorMessage && value !== '' && validationType.includes('numeric') && !/^[0-9]+$/.test(value)) {
            errorMessage = 'Only numbers are allowed.';
          }
          if (!errorMessage && value !== '' && validationType.includes('min') && value.length < minLength) {
            errorMessage = 'Must be at least ' + minLength + ' characters.';
          }
          if (!errorMessage && value !== '' && validationType.includes('max') && value.length > maxLength) {
            errorMessage = 'Must be less than ' + maxLength + ' characters.';
          }
          if (!errorMessage && validationType.includes('file')) {
            if (input.files && input.files.length > 0) {
              var file = input.files[0];
              var extension = file.name.split('.').pop().toLowerCase();
              if (fileTypes.length && fileTypes.indexOf(extension) === -1) {
                errorMessage = 'Only JPG, JPEG, or PNG files are allowed.';
              } else if (validationType.includes('filesize') && file.size / 1024 > filesize) {
                errorMessage = 'File size must be less than ' + filesize + ' KB.';
              }
            } else if (validationType.includes('required')) {
              errorMessage = 'Please upload a file.';
            }
          }
          if (!errorMessage && field.is('select') && validationType.includes('required') &&
              (value === '' || field.find('option:selected').index() === 0)) {
            errorMessage = 'Please select an option.';
          }

          if (errorMessage) {
            errorSpan.removeClass('text-success is-success').addClass('text-danger').text(errorMessage).show();
            field.addClass('is-invalid').removeClass('is-valid').attr('aria-invalid', 'true');
          } else {
            errorSpan.removeClass('text-success is-success text-danger').text('').hide();
            field.removeClass('is-invalid').addClass('is-valid').attr('aria-invalid', 'false');
          }
          return !errorMessage;
        }

        function initFieldValidation(field) {
          if (field.prop('required') && !field.data('validation')) {
            field.attr('data-validation', 'required');
          }
          if (!field.data('validation')) return;

          var target = field;
          var group = field.closest('.input-group, .mm-input-group, .mm-field--pw');
          if (group.length) target = group;

          var existing = $('#' + (field.attr('id') || field.attr('name')) + 'Error');
          if (!existing.length) existing = target.siblings('.validation-error, .error-text');
          if (!existing.length) {
            $('<span class="validation-error error-text" role="alert"></span>').insertAfter(target);
          }
        }

        $('input, textarea, select').each(function () {
          initFieldValidation($(this));
        });

        $(document).on('input change blur', 'input, textarea, select', function () {
          if ($(this).data('validation')) validateField(this);
        });

        $('form').on('submit', function (e) {
          var form = this;
          var isValid = true;
          $(form).find('input, textarea, select').each(function () {
            var f = $(this);
            if (f.prop('required') && !f.data('validation')) {
              initFieldValidation(f);
            }
            if (f.data('validation') && !validateField(this)) isValid = false;
          });
          if (!isValid) {
            e.preventDefault();
            $(form).find('.is-invalid').first().trigger('focus');
          }
        });
      })(window.jQuery);
    }

    /* --- Universal data-confirm handler ------------------------------ */
    document.addEventListener('click', function (e) {
      var confirmEl = e.target.closest('[data-confirm]');
      if (!confirmEl) return;
      var promptMsg = confirmEl.getAttribute('data-confirm');
      if (promptMsg && !window.confirm(promptMsg)) {
        e.preventDefault();
        e.stopImmediatePropagation();
        return false;
      }
    }, true);

    /* --- Stepper buttons (- / +) ------------------------------------- */
    document.addEventListener('click', function (e) {
      var stepBtn = e.target.closest('.stepper button[data-step]');
      if (!stepBtn) return;
      var delta = parseInt(stepBtn.getAttribute('data-step'), 10) || 0;
      var stepper = stepBtn.closest('.stepper');
      if (!stepper) return;
      var input = stepper.querySelector('input[type="number"]');
      if (!input) return;
      var curVal = parseInt(input.value, 10) || 1;
      var minVal = parseInt(input.getAttribute('min'), 10) || 1;
      var maxVal = parseInt(input.getAttribute('data-max') || input.getAttribute('max'), 10) || 99;
      var newVal = Math.max(minVal, Math.min(maxVal, curVal + delta));
      input.value = newVal;
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    /* --- Wishlist Heart Toggle Handler (data-act="fav") --------------- */
    function updateHeaderWishlistBadge(count) {
      var badges = document.querySelectorAll('#headerWishlistCount, #headerWishlistCountMobile');
      badges.forEach(function (badge) {
        badge.textContent = count;
        badge.style.display = count > 0 ? '' : 'none';
      });
    }

    function updateHeaderCartBadge(count) {
      var badges = document.querySelectorAll('#headerCartCount, #headerCartCountMobile');
      badges.forEach(function (badge) {
        badge.textContent = count;
        badge.style.display = count > 0 ? '' : 'none';
      });
    }

    document.addEventListener('click', function (e) {
      var favBtn = e.target.closest('[data-act="fav"]');
      if (!favBtn) return;
      e.preventDefault();

      var productId = favBtn.getAttribute('data-id');
      var productName = favBtn.getAttribute('data-name') || 'Product';
      if (!productId) return;

      var baseUrl = window.BASE_URL || '/MediMax/';
      var url = baseUrl + '?page=wishlist/toggle';

      favBtn.disabled = true;

      var fd = new FormData();
      fd.append('product_id', productId);
      fd.append('ajax', '1');

      fetch(url, {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
      })
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP error ' + res.status);
        return res.json();
      })
      .then(function (data) {
        favBtn.disabled = false;
        if (data && data.success) {
          var allSameBtns = document.querySelectorAll('[data-act="fav"][data-id="' + productId + '"]');
          allSameBtns.forEach(function (btn) {
            var icon = btn.querySelector('i');
            if (data.in_wishlist) {
              btn.classList.add('is-fav');
              btn.setAttribute('aria-pressed', 'true');
              btn.setAttribute('title', 'Remove from wishlist');
              btn.setAttribute('aria-label', 'Remove ' + productName + ' from wishlist');
              if (icon) {
                icon.className = 'fas fa-heart';
              }
            } else {
              btn.classList.remove('is-fav');
              btn.setAttribute('aria-pressed', 'false');
              btn.setAttribute('title', 'Save to wishlist');
              btn.setAttribute('aria-label', 'Save ' + productName + ' to wishlist');
              if (icon) {
                icon.className = 'far fa-heart';
              }
            }
          });

          updateHeaderWishlistBadge(data.count);

          if (window.MediMax && window.MediMax.toast) {
            if (data.in_wishlist) {
              window.MediMax.toast('Saved "' + productName + '" to wishlist', 'fa-heart');
            } else {
              window.MediMax.toast('Removed "' + productName + '" from wishlist', 'fa-heart-crack');
            }
          }
        } else {
          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast((data && data.message) || 'Could not update wishlist', 'fa-circle-exclamation');
          }
        }
      })
      .catch(function (err) {
        favBtn.disabled = false;
        console.error('Wishlist toggle error:', err);
        if (window.MediMax && window.MediMax.toast) {
          window.MediMax.toast('Network error updating wishlist', 'fa-circle-exclamation');
        }
      });
    });

    /* --- Format Indian currency helper ------------------------------ */
    function formatINR(val) {
      return parseFloat(val || 0).toLocaleString('en-IN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
    }

    /* --- Add to Cart Handler (data-act="cart") on Product Cards ------- */
    document.addEventListener('click', function (e) {
      var cartBtn = e.target.closest('[data-act="cart"]');
      if (!cartBtn) return;
      var productId = cartBtn.getAttribute('data-id');
      var productName = cartBtn.getAttribute('data-name') || 'Product';
      if (!productId) return;

      e.preventDefault();
      cartBtn.disabled = true;

      var baseUrl = window.BASE_URL || '/MediMax/';
      var url = baseUrl + '?page=cart/add';

      var qty = parseInt(cartBtn.getAttribute('data-qty'), 10) || 1;
      var fd = new FormData();
      fd.append('product_id', productId);
      fd.append('quantity', qty);
      fd.append('ajax', '1');

      fetch(url, {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
      })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        cartBtn.disabled = false;
        if (data && data.success) {
          updateHeaderCartBadge(data.units !== undefined ? data.units : data.count);
          cartBtn.classList.add('is-done');
          setTimeout(function () { cartBtn.classList.remove('is-done'); }, 1200);
          if (window.MediMax && window.MediMax.toast) {
            var msg = qty > 1 ? 'Added ' + qty + 'x "' + productName + '" to cart' : 'Added "' + productName + '" to cart';
            window.MediMax.toast(msg, 'fa-cart-plus');
          }
        } else {
          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast((data && data.message) || 'Could not add product to cart', 'fa-circle-exclamation');
          }
        }
      })
      .catch(function (err) {
        cartBtn.disabled = false;
        console.error('Cart add error:', err);
        if (window.MediMax && window.MediMax.toast) {
          window.MediMax.toast('Network error adding to cart', 'fa-circle-exclamation');
        }
      });
    });

    /* --- Buy Now Handler (data-act="buy-now") ------------------------- */
    document.addEventListener('click', function (e) {
      var buyBtn = e.target.closest('[data-act="buy-now"]');
      if (!buyBtn) return;
      var productId = buyBtn.getAttribute('data-id');
      if (!productId) return;

      e.preventDefault();
      buyBtn.disabled = true;

      var qty = parseInt(buyBtn.getAttribute('data-qty'), 10) || 1;
      var baseUrl = window.BASE_URL || '/MediMax/';
      var url = baseUrl + '?page=cart/add';

      var fd = new FormData();
      fd.append('product_id', productId);
      fd.append('quantity', qty);
      fd.append('ajax', '1');

      fetch(url, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.success) {
          window.location.href = baseUrl + '?page=checkout';
        } else {
          buyBtn.disabled = false;
          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast((data && data.message) || 'Could not proceed to checkout', 'fa-circle-exclamation');
          }
        }
      })
      .catch(function (err) {
        buyBtn.disabled = false;
        window.location.href = baseUrl + '?page=cart';
      });
    });

    /* --- Live Cart Receipt & Summary Updater ------------------------- */
    function updateCartReceipt(data) {
      if (!data) return;

      // Update Header badge
      if (data.units !== undefined) {
        updateHeaderCartBadge(data.units);
      } else if (data.count !== undefined) {
        updateHeaderCartBadge(data.count);
      }

      // Check if cart is now empty
      if (data.is_empty || (data.count !== undefined && data.count === 0)) {
        var cartMainRow = document.getElementById('cartMainRow');
        if (cartMainRow) cartMainRow.style.display = 'none';

        var cartEmptyState = document.getElementById('cartEmptyState');
        if (cartEmptyState) cartEmptyState.style.display = '';

        var cartLede = document.getElementById('cartLede');
        if (cartLede) cartLede.textContent = 'Nothing here yet. Add medicines or wellness products from the shelf and they will land here.';
        return;
      }

      // Summary counts in header
      var countSummary = document.getElementById('cartCountSummary');
      if (countSummary && data.count !== undefined) countSummary.textContent = data.count;

      var countPlural = document.getElementById('cartCountPlural');
      if (countPlural && data.count !== undefined) countPlural.textContent = (data.count === 1 ? 'line' : 'lines');

      var unitsSummary = document.getElementById('cartUnitsSummary');
      if (unitsSummary && data.units !== undefined) unitsSummary.textContent = data.units;

      var unitsPlural = document.getElementById('cartUnitsPlural');
      if (unitsPlural && data.units !== undefined) unitsPlural.textContent = (data.units === 1 ? 'unit' : 'units');

      var panelUnitsBadge = document.getElementById('panelUnitsBadge');
      if (panelUnitsBadge && data.units !== undefined) panelUnitsBadge.textContent = data.units + ' units';

      var receiptItemCount = document.getElementById('receiptItemCount');
      if (receiptItemCount && data.count !== undefined) receiptItemCount.textContent = data.count;

      var cartUnits = document.getElementById('cartUnits');
      if (cartUnits && data.units !== undefined) cartUnits.textContent = data.units;

      // Subtotal
      var cartSubtotal = document.getElementById('cartSubtotal');
      if (cartSubtotal && data.subtotal !== undefined) cartSubtotal.innerHTML = '&#8377;' + formatINR(data.subtotal);

      // Delivery Banner & Row
      var cartDelivery = document.getElementById('cartDelivery');
      var freeDeliveryBanner = document.getElementById('freeDeliveryBanner');
      var freeDeliveryText = document.getElementById('freeDeliveryText');
      var freeDeliveryProgressBar = document.getElementById('freeDeliveryProgressBar');

      if (data.deliveryFee === 0 || data.isFreeDelivery) {
        if (cartDelivery) cartDelivery.innerHTML = '<span class="badge bg-success" style="font-size:0.65rem">FREE</span>';
        if (freeDeliveryBanner) {
          freeDeliveryBanner.style.background = '#E4F3EC';
          freeDeliveryBanner.style.borderColor = 'rgba(31,122,85,.3)';
          freeDeliveryBanner.style.color = '#1F7A55';
        }
        if (freeDeliveryText) {
          freeDeliveryText.innerHTML = '<strong>Congratulations!</strong> Your order qualifies for <strong>FREE Delivery</strong> across India.';
        }
        if (freeDeliveryProgressBar) {
          freeDeliveryProgressBar.style.width = '100%';
          freeDeliveryProgressBar.style.background = '#1F7A55';
        }
      } else {
        if (cartDelivery) cartDelivery.innerHTML = '&#8377;' + formatINR(data.deliveryFee);
        if (freeDeliveryBanner) {
          freeDeliveryBanner.style.background = '#E5F0F8';
          freeDeliveryBanner.style.borderColor = 'rgba(44,110,155,.2)';
          freeDeliveryBanner.style.color = '#2C6E9B';
        }
        if (freeDeliveryText) {
          freeDeliveryText.innerHTML = 'Add <strong>&#8377;' + formatINR(data.freeDeliveryRemaining) + '</strong> more to unlock <strong>FREE Delivery</strong>!';
        }
        if (freeDeliveryProgressBar) {
          freeDeliveryProgressBar.style.width = (data.freeDeliveryPercent || 0) + '%';
          freeDeliveryProgressBar.style.background = 'var(--teal-700, #2C7A80)';
        }
      }

      // Coupon Discount row & Applied/Entry Coupon Card Sync (Cart & Checkout)
      var cartDiscountRow = document.getElementById('cartDiscountRow');
      var cartDiscount = document.getElementById('cartDiscount');
      if (data.discountAmount && data.discountAmount > 0) {
        if (cartDiscountRow) cartDiscountRow.style.display = '';
        if (cartDiscount) cartDiscount.innerHTML = '-&#8377;' + formatINR(data.discountAmount);
      } else {
        if (cartDiscountRow) cartDiscountRow.style.display = 'none';
      }

      var chkSubtotal = document.getElementById('chkSubtotal');
      if (chkSubtotal && data.subtotal !== undefined) {
        chkSubtotal.innerHTML = '&#8377;' + formatINR(data.subtotal);
      }

      var chkDiscountRow = document.getElementById('chkDiscountRow');
      var chkDiscountCode = document.getElementById('chkDiscountCode');
      var chkDiscount = document.getElementById('chkDiscount');
      if (data.discountAmount && data.discountAmount > 0) {
        if (chkDiscountRow) chkDiscountRow.style.removeProperty('display');
        if (chkDiscountCode) chkDiscountCode.textContent = (data.appliedCoupon && data.appliedCoupon.code) ? data.appliedCoupon.code : '';
        if (chkDiscount) chkDiscount.innerHTML = '-&#8377;' + formatINR(data.discountAmount);
      } else {
        if (chkDiscountRow) chkDiscountRow.style.setProperty('display', 'none', 'important');
      }

      var couponAppliedBox = document.getElementById('couponAppliedBox');
      var couponEntryBox = document.getElementById('couponEntryBox');
      var couponCodeText = document.getElementById('couponCodeText');
      var couponTitleText = document.getElementById('couponTitleText');
      if (data.appliedCoupon && data.appliedCoupon.code) {
        if (couponCodeText) couponCodeText.textContent = data.appliedCoupon.code;
        if (couponTitleText) {
          var t = (data.appliedCoupon.title || '') + ' applied';
          if (data.appliedCoupon.category_name) {
            t += ' (' + data.appliedCoupon.category_name + ')';
          }
          couponTitleText.textContent = t;
        }
        if (couponAppliedBox) couponAppliedBox.style.removeProperty('display');
        if (couponEntryBox) couponEntryBox.style.display = 'none';
      } else {
        if (couponAppliedBox) couponAppliedBox.style.setProperty('display', 'none', 'important');
        if (couponEntryBox) couponEntryBox.style.display = '';
      }

      if (data.couponRemovedReason && window.MediMax && window.MediMax.toast) {
        window.MediMax.toast(data.couponRemovedReason, 'fa-triangle-exclamation');
      }

      // Grand Total (Cart & Checkout)
      var cartTotal = document.getElementById('cartTotal');
      if (cartTotal && data.grandTotal !== undefined) {
        cartTotal.innerHTML = '&#8377;' + formatINR(data.grandTotal);
      }
      var chkTotal = document.getElementById('chkTotal');
      if (chkTotal && data.grandTotal !== undefined) {
        chkTotal.innerHTML = '&#8377;' + formatINR(data.grandTotal);
      }
      var placeOrderBtnText = document.getElementById('placeOrderBtnText');
      if (placeOrderBtnText && data.grandTotal !== undefined) {
        placeOrderBtnText.innerHTML = 'Place Order &amp; Pay &#8377;' + formatINR(data.grandTotal);
      }
    }

    /* --- Live Cart Quantity Stepper & Change Debounce ---------------- */
    var cartUpdateTimeout = null;

    function triggerCartQuantityUpdate(input) {
      if (!input) return;
      var cartId = input.getAttribute('data-cart-id');
      var newQty = parseInt(input.value, 10) || 1;
      var lineItem = input.closest('.line-item');
      var maxStock = parseInt(lineItem ? lineItem.getAttribute('data-max-stock') : 10, 10) || 10;

      if (newQty > maxStock) {
        newQty = maxStock;
        input.value = newQty;
        if (window.MediMax && window.MediMax.toast) {
          window.MediMax.toast('Maximum available stock is ' + maxStock + ' units.', 'fa-triangle-exclamation');
        }
      } else if (newQty < 1) {
        newQty = 1;
        input.value = newQty;
      }

      var baseUrl = window.BASE_URL || '/MediMax/';
      var url = baseUrl + '?page=cart/update';

      var fd = new FormData();
      fd.append('cart_id', cartId);
      fd.append('quantity', newQty);
      fd.append('ajax', '1');

      if (cartUpdateTimeout) clearTimeout(cartUpdateTimeout);
      cartUpdateTimeout = setTimeout(function () {
        fetch(url, {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          body: fd
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (data && data.success) {
            var lineSubEl = document.getElementById('lineSubtotal-' + cartId);
            if (lineSubEl && data.line_subtotal !== undefined) {
              lineSubEl.innerHTML = '&#8377;' + formatINR(data.line_subtotal);
            }
            updateCartReceipt(data);
          } else if (data && !data.success) {
            if (window.MediMax && window.MediMax.toast) {
              window.MediMax.toast(data.message || 'Could not update quantity', 'fa-circle-exclamation');
            }
          }
        })
        .catch(function (err) {
          console.error('Cart quantity update error:', err);
        });
      }, 250);
    }

    document.addEventListener('change', function (e) {
      if (e.target && e.target.classList.contains('cart-qty-input')) {
        triggerCartQuantityUpdate(e.target);
      }
    });

    document.addEventListener('click', function (e) {
      var stepBtn = e.target.closest('.line-item .stepper button[data-step]');
      if (!stepBtn) return;
      var input = stepBtn.closest('.stepper').querySelector('.cart-qty-input');
      if (input) {
        // Handled by earlier stepper listener, trigger AJAX shortly after
        setTimeout(function () {
          triggerCartQuantityUpdate(input);
        }, 50);
      }
    });

    /* --- Live Cart Item Removal Handler (data-act="remove-cart") ------ */
    document.addEventListener('click', function (e) {
      var removeBtn = e.target.closest('[data-act="remove-cart"]');
      if (!removeBtn) return;
      e.preventDefault();

      var lineItem = removeBtn.closest('.line-item');
      var cartId = removeBtn.getAttribute('data-cart-id');
      var href = removeBtn.getAttribute('href');
      var productName = (lineItem && lineItem.getAttribute('data-name')) || 'Product';

      var baseUrl = window.BASE_URL || '/MediMax/';
      var url = baseUrl + '?page=cart/remove';

      var fd = new FormData();
      fd.append('cart_id', cartId);
      fd.append('id', cartId);
      fd.append('ajax', '1');

      fetch(url, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.success) {
          if (lineItem) {
            lineItem.style.transition = 'all 0.3s ease-out';
            lineItem.style.opacity = '0';
            lineItem.style.transform = 'translateX(20px)';
            setTimeout(function () {
              lineItem.remove();
              updateCartReceipt(data);
            }, 300);
          } else {
            updateCartReceipt(data);
          }

          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast('Removed "' + productName + '" from cart', 'fa-trash-can');
          }
        } else {
          window.location.href = href;
        }
      })
      .catch(function () {
        window.location.href = href;
      });
    });

    /* --- Move to Wishlist from Cart (data-act="cart-to-wishlist") ----- */
    document.addEventListener('click', function (e) {
      var moveBtn = e.target.closest('[data-act="cart-to-wishlist"]');
      if (!moveBtn) return;
      e.preventDefault();

      var lineItem = moveBtn.closest('.line-item');
      var cartId = moveBtn.getAttribute('data-cart-id');
      var productId = moveBtn.getAttribute('data-product-id');
      var productName = moveBtn.getAttribute('data-name') || 'Product';

      var baseUrl = window.BASE_URL || '/MediMax/';
      var url = baseUrl + '?page=cart/move-to-wishlist';

      var fd = new FormData();
      fd.append('cart_id', cartId);
      fd.append('product_id', productId);
      fd.append('ajax', '1');

      moveBtn.disabled = true;

      fetch(url, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        moveBtn.disabled = false;
        if (data && data.success) {
          if (data.wishlist_count !== undefined) {
            updateHeaderWishlistBadge(data.wishlist_count);
          }
          if (lineItem) {
            lineItem.style.transition = 'all 0.3s ease-out';
            lineItem.style.opacity = '0';
            lineItem.style.transform = 'translateX(20px)';
            setTimeout(function () {
              lineItem.remove();
              updateCartReceipt(data);
            }, 300);
          }

          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast('Saved "' + productName + '" to your wishlist', 'fa-heart');
          }
        } else {
          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast((data && data.message) || 'Could not move product', 'fa-circle-exclamation');
          }
        }
      })
      .catch(function (err) {
        moveBtn.disabled = false;
        console.error('Move to wishlist error:', err);
      });
    });

    /* --- Coupon Form & Quick Chips Handler ---------------------------- */
    function refreshCouponChips(availableCoupons) {
      if (!Array.isArray(availableCoupons)) return;
      var byCode = {};
      availableCoupons.forEach(function (c) {
        if (c && c.code) byCode[String(c.code).toUpperCase()] = c;
      });
      document.querySelectorAll('.coupon-chip').forEach(function (chip) {
        var code = String(chip.getAttribute('data-code') || '').toUpperCase();
        var info = byCode[code];
        if (!info) return;
        chip.classList.toggle('text-dark', !!info.is_eligible);
        chip.classList.toggle('text-muted', !info.is_eligible);
        chip.classList.toggle('opacity-75', !info.is_eligible);
        if (info.is_eligible) {
          chip.setAttribute('title', info.description || ('Save ₹' + formatINR(info.estimated_discount || 0)));
        } else if (info.reason) {
          chip.setAttribute('title', info.reason);
        }
      });
    }

    document.addEventListener('click', function (e) {
      var chip = e.target.closest('.coupon-chip');
      if (!chip) return;
      var code = chip.getAttribute('data-code');
      var input = document.getElementById('couponInput');
      if (input && code) {
        input.value = code;
        var form = document.getElementById('couponForm');
        if (form) {
          form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
        }
      }
    });

    document.addEventListener('submit', function (e) {
      var couponForm = e.target.closest('#couponForm');
      if (!couponForm) return;
      e.preventDefault();

      var input = document.getElementById('couponInput');
      var code = input ? input.value.trim().toUpperCase() : '';
      if (!code) {
        if (window.MediMax && window.MediMax.toast) {
          window.MediMax.toast('Please enter a coupon code.', 'fa-circle-exclamation');
        }
        return;
      }

      var baseUrl = window.BASE_URL || '/MediMax/';
      var url = baseUrl + '?page=cart/apply-coupon';

      var fd = new FormData(couponForm);
      fd.set('coupon_code', code);
      fd.set('ajax', '1');

      fetch(url, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.success) {
          updateCartReceipt(data);
          refreshCouponChips(data.availableCoupons);
          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast(data.message, 'fa-ticket');
          }
        } else {
          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast((data && data.message) || 'Invalid coupon code', 'fa-circle-exclamation');
          }
        }
      })
      .catch(function (err) {
        console.error('Coupon apply error:', err);
      });
    });

    document.addEventListener('click', function (e) {
      var removeCouponBtn = e.target.closest('#removeCouponBtn');
      if (!removeCouponBtn) return;
      e.preventDefault();

      var baseUrl = window.BASE_URL || '/MediMax/';
      var url = baseUrl + '?page=cart/remove-coupon';
      var returnTo = removeCouponBtn.getAttribute('data-return-to') || 'cart';

      var fd = new FormData();
      fd.append('return_to', returnTo);
      fd.append('ajax', '1');

      fetch(url, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.success) {
          var input = document.getElementById('couponInput');
          if (input) input.value = '';
          updateCartReceipt(data);
          refreshCouponChips(data.availableCoupons);
          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast(data.message || 'Coupon removed', 'fa-info-circle');
          }
        }
      })
      .catch(function (err) {
        console.error('Coupon remove error:', err);
      });
    });

    /* --- Wishlist Page: Live Item Removal Handler --------------------- */
    document.addEventListener('click', function (e) {
      var removeBtn = e.target.closest('[data-act="remove-wishlist"]');
      if (!removeBtn) return;
      e.preventDefault();

      var lineItem = removeBtn.closest('.line-item');
      var href = removeBtn.getAttribute('href');
      var productName = (lineItem && lineItem.getAttribute('data-name')) || 'Product';

      fetch(href, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.success) {
          if (lineItem) {
            lineItem.style.transition = 'all 0.3s ease-out';
            lineItem.style.opacity = '0';
            lineItem.style.transform = 'translateX(20px)';
            setTimeout(function () {
              lineItem.remove();

              var remaining = document.querySelectorAll('#wishlistBody .line-item');
              var newCount = remaining.length;
              var newSaved = 0;
              remaining.forEach(function (el) {
                newSaved += parseFloat(el.getAttribute('data-price') || 0);
              });

              updateHeaderWishlistBadge(data.count !== undefined ? data.count : newCount);

              var panelCountEl = document.getElementById('wishlistPanelCount');
              if (panelCountEl) panelCountEl.textContent = newCount + ' saved';

              var summaryCountEl = document.getElementById('wishlistCountSummary');
              if (summaryCountEl) summaryCountEl.textContent = newCount;

              var pluralEl = document.getElementById('wishlistCountPlural');
              if (pluralEl) pluralEl.textContent = newCount === 1 ? 'product' : 'products';

              var totalSavedEl = document.getElementById('wishlistTotalSaved');
              if (totalSavedEl) totalSavedEl.innerHTML = '&#8377;' + newSaved.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

              if (newCount === 0) {
                var panel = document.getElementById('wishlistPanel');
                if (panel) panel.style.display = 'none';

                var emptyState = document.getElementById('wishlistEmptyState');
                if (emptyState) emptyState.style.display = '';

                var lede = document.getElementById('wishlistLede');
                if (lede) lede.textContent = 'Tap the heart on any product to keep it here without buying it yet.';
              }
            }, 300);
          }

          if (window.MediMax && window.MediMax.toast) {
            window.MediMax.toast('Removed "' + productName + '" from wishlist', 'fa-trash-can');
          }
        } else {
          window.location.href = href;
        }
      })
      .catch(function () {
        // Fallback to browser navigation if AJAX fails
        window.location.href = href;
      });
    });

  });

  /* --- Global MediMax helpers --- */
  window.MediMax = window.MediMax || {};
  window.MediMax.toast = function (msg, icon) {
    icon = icon || 'fa-info-circle';
    var container = document.querySelector('.toast-stack');
    if (!container) {
      container = document.createElement('div');
      container.className = 'toast-stack';
      document.body.appendChild(container);
    }

    var toastEl = document.createElement('div');
    toastEl.className = 'toast-msg';

    // Contextual icon color tint
    var iconClass = 'toast-msg__icon';
    if (icon.indexOf('heart') !== -1) {
      iconClass += ' is-heart';
    } else if (icon.indexOf('cart') !== -1) {
      iconClass += ' is-cart';
    } else if (icon.indexOf('exclamation') !== -1 || icon.indexOf('ban') !== -1) {
      iconClass += ' is-danger';
    } else if (icon.indexOf('check') !== -1 || icon.indexOf('user') !== -1 || icon.indexOf('key') !== -1 || icon.indexOf('lock') !== -1 || icon.indexOf('shield') !== -1) {
      iconClass += ' is-success';
    }

    toastEl.innerHTML =
      '<span class="' + iconClass + '"><i class="fas ' + icon + '"></i></span>' +
      '<span class="toast-msg__text">' + msg + '</span>' +
      '<button type="button" class="toast-msg__close" aria-label="Dismiss notification"><i class="fas fa-xmark"></i></button>';

    container.appendChild(toastEl);

    var isClosing = false;
    function dismiss() {
      if (isClosing) return;
      isClosing = true;
      clearTimeout(timer);
      toastEl.classList.add('is-leaving');
      setTimeout(function () {
        if (toastEl.parentNode) {
          toastEl.parentNode.removeChild(toastEl);
        }
      }, 230);
    }

    var toastDuration = iconClass.indexOf('is-danger') !== -1 ? 5000 : 3200;
    var timer = setTimeout(dismiss, toastDuration);

    var closeBtn = toastEl.querySelector('.toast-msg__close');
    if (closeBtn) {
      closeBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        dismiss();
      });
    }

    toastEl.addEventListener('click', function () {
      dismiss();
    });
  };

  // Auto-detect and trigger session / validation toast if #mmSessionToast or .mm-auto-toast exists
  function checkSessionToast() {
    if (!window.MediMax || !window.MediMax.toast) return;
    var toastEls = document.querySelectorAll('#mmSessionToast, .mm-auto-toast');
    toastEls.forEach(function (el, idx) {
      var sMsg = el.getAttribute('data-msg');
      var sIcon = el.getAttribute('data-icon') || 'fa-circle-check';
      if (sMsg) {
        setTimeout(function () {
          window.MediMax.toast(sMsg, sIcon);
        }, 150 + idx * 120);
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', checkSessionToast);
  } else {
    checkSessionToast();
  }

  /* --- Custom Pill Dropdown Enhancer for .mm-filter-select ---------------- */
  function initCustomFilterSelects() {
    var selects = document.querySelectorAll('select.mm-filter-select');
    if (!selects.length) return;

    function closeAll(exceptWrap) {
      document.querySelectorAll('.mm-select-wrap.is-open').forEach(function (w) {
        if (w !== exceptWrap) {
          w.classList.remove('is-open');
          var trig = w.querySelector('.mm-select-trigger');
          if (trig) trig.setAttribute('aria-expanded', 'false');
          w.querySelectorAll('.mm-select-option.is-focused').forEach(function (o) {
            o.classList.remove('is-focused');
          });
        }
      });
    }

    selects.forEach(function (select) {
      if (select.dataset.mmEnhanced === '1') return;
      select.dataset.mmEnhanced = '1';

      var wrap = document.createElement('div');
      wrap.className = 'mm-select-wrap';
      select.parentNode.insertBefore(wrap, select);
      wrap.appendChild(select);
      select.classList.add('mm-select-native');
      select.tabIndex = -1;
      select.setAttribute('aria-hidden', 'true');

      var trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'mm-select-trigger';
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');
      if (select.getAttribute('aria-label')) {
        trigger.setAttribute('aria-label', select.getAttribute('aria-label'));
      }

      var labelSpan = document.createElement('span');
      labelSpan.className = 'mm-select-label';
      var selectedOption = select.options[select.selectedIndex];
      labelSpan.textContent = selectedOption ? selectedOption.textContent.trim() : '';

      var chevron = document.createElement('i');
      chevron.className = 'fa-solid fa-chevron-down mm-select-chevron';
      chevron.setAttribute('aria-hidden', 'true');

      trigger.appendChild(labelSpan);
      trigger.appendChild(chevron);
      wrap.appendChild(trigger);

      var menu = document.createElement('div');
      menu.className = 'mm-select-menu';
      menu.setAttribute('role', 'listbox');

      Array.from(select.options).forEach(function (opt, idx) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'mm-select-option' + (opt.selected ? ' is-selected' : '');
        btn.setAttribute('role', 'option');
        btn.setAttribute('aria-selected', opt.selected ? 'true' : 'false');
        btn.dataset.value = opt.value;
        btn.dataset.index = String(idx);

        var textEl = document.createElement('span');
        textEl.textContent = opt.textContent.trim();

        var checkIcon = document.createElement('i');
        checkIcon.className = 'fa-solid fa-check mm-select-option__check';
        checkIcon.setAttribute('aria-hidden', 'true');

        btn.appendChild(textEl);
        btn.appendChild(checkIcon);

        btn.addEventListener('click', function (e) {
          e.stopPropagation();
          var changed = (select.value !== opt.value);
          select.value = opt.value;
          labelSpan.textContent = opt.textContent.trim();

          menu.querySelectorAll('.mm-select-option').forEach(function (o) {
            var match = (o === btn);
            o.classList.toggle('is-selected', match);
            o.setAttribute('aria-selected', match ? 'true' : 'false');
          });

          closeAll(null);
          trigger.focus();

          if (changed) {
            select.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });

        menu.appendChild(btn);
      });

      wrap.appendChild(menu);

      trigger.addEventListener('click', function (e) {
        e.stopPropagation();
        var isCurrentlyOpen = wrap.classList.contains('is-open');
        closeAll(null);

        if (!isCurrentlyOpen) {
          wrap.classList.add('is-open');
          trigger.setAttribute('aria-expanded', 'true');

          // Align right if menu would overflow viewport right edge
          menu.classList.remove('is-align-right');
          var rect = menu.getBoundingClientRect();
          if (rect.right > window.innerWidth - 12) {
            menu.classList.add('is-align-right');
          }

          var activeOpt = menu.querySelector('.mm-select-option.is-selected');
          if (activeOpt) {
            activeOpt.scrollIntoView({ block: 'nearest' });
          }
        }
      });

      trigger.addEventListener('keydown', function (e) {
        var opts = Array.from(menu.querySelectorAll('.mm-select-option'));
        if (!opts.length) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          if (!wrap.classList.contains('is-open')) {
            trigger.click();
          }
          var focusedIdx = opts.findIndex(function (o) { return o.classList.contains('is-focused'); });
          if (focusedIdx < 0) {
            focusedIdx = opts.findIndex(function (o) { return o.classList.contains('is-selected'); });
          }
          var nextIdx = e.key === 'ArrowDown'
            ? Math.min(opts.length - 1, focusedIdx + 1)
            : Math.max(0, focusedIdx - 1);
          opts.forEach(function (o) { o.classList.remove('is-focused'); });
          opts[nextIdx].classList.add('is-focused');
          opts[nextIdx].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter' && wrap.classList.contains('is-open')) {
          var focused = menu.querySelector('.mm-select-option.is-focused');
          if (focused) {
            e.preventDefault();
            focused.click();
          }
        } else if (e.key === 'Escape') {
          closeAll(null);
        }
      });
    });

    document.addEventListener('click', function () {
      closeAll(null);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeAll(null);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCustomFilterSelects);
  } else {
    initCustomFilterSelects();
  }

  /* --- Storefront Navbar Live Search Autocomplete -------------------- */
  function initLiveNavbarSearch() {
    var forms = document.querySelectorAll('form.mm-search[data-live-search]');
    if (!forms.length) return;

    var baseUrl = window.BASE_URL || '/MediMax/';
    var fallbackImg = baseUrl + 'public/images/assets/MediMax_Logo.png';

    function escHtml(str) {
      return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function highlightText(text, query) {
      var safe = escHtml(text);
      var tokens = String(query || '').trim().split(/[\s,\/]+/).filter(function (t) { return t.length >= 2; });
      if (!tokens.length) return safe;
      var escapedTokens = tokens.slice(0, 5).map(function (t) {
        return escHtml(t).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      });
      try {
        var re = new RegExp('(' + escapedTokens.join('|') + ')', 'ig');
        return safe.replace(re, '<mark>$1</mark>');
      } catch (e) {
        return safe;
      }
    }

    function fmtPrice(num) {
      return Number(num || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    }

    forms.forEach(function (form) {
      var input = form.querySelector('input[name="q"]');
      var clearBtn = form.querySelector('.mm-search__clear');
      var dropdown = form.querySelector('.mm-search__dropdown');
      if (!input || !dropdown) return;

      var debounceTimer = null;
      var activeController = null;
      var highlightIdx = -1;

      function syncClearBtn() {
        if (!clearBtn) return;
        clearBtn.classList.toggle('d-none', !input.value.trim());
      }

      function closeDropdown() {
        dropdown.classList.add('d-none');
        highlightIdx = -1;
      }

      function updateHighlight() {
        var rows = dropdown.querySelectorAll('.mm-search__item');
        rows.forEach(function (row, idx) {
          row.classList.toggle('is-highlighted', idx === highlightIdx);
          if (idx === highlightIdx) {
            row.scrollIntoView({ block: 'nearest' });
          }
        });
      }

      function renderDropdown(data, query) {
        var items = (data && Array.isArray(data.items)) ? data.items : [];
        var cats = (data && Array.isArray(data.categories)) ? data.categories : [];
        var total = (data && typeof data.total === 'number') ? data.total : items.length;
        var isFuzzy = !!(data && data.is_fuzzy);

        highlightIdx = -1;
        var html = '';

        if (cats.length) {
          html += '<div class="mm-search__section-head"><span>Shelves</span></div>';
          html += '<div class="mm-search__cats">';
          cats.forEach(function (c) {
            html += '<a class="mm-search__cat-pill" href="' + escHtml(c.url) + '"><i class="fas fa-tag" style="font-size:.66rem"></i>' + escHtml(c.name) + '</a>';
          });
          html += '</div>';
        }

        if (items.length) {
          html += '<div class="mm-search__section-head"><span>' + (isFuzzy ? 'Closest matches' : 'Products') + '</span><span>' + total + ' found</span></div>';
          html += '<div class="mm-search__list">';
          items.forEach(function (item) {
            var stockBadge = item.stock_quantity > 0
              ? '<span class="text-success fw-semibold">In stock</span>'
              : '<span class="text-secondary">Out of stock</span>';
            var rxBadge = item.requires_prescription
              ? '<span class="badge bg-danger-subtle text-danger" style="font-size:.6rem;padding:1px 5px;">Rx</span>'
              : '';
            html += '<a class="mm-search__item" role="option" href="' + escHtml(item.url) + '">';
            html += '  <img class="mm-search__thumb" src="' + escHtml(item.image_url) + '" alt="' + escHtml(item.name) + '" onerror="this.onerror=null;this.src=\'' + escHtml(fallbackImg) + '\'">';
            html += '  <div class="mm-search__meta">';
            html += '    <div class="mm-search__title">' + highlightText(item.name, query) + '</div>';
            html += '    <div class="mm-search__sub"><span>' + escHtml(item.category) + '</span><span>&middot;</span><span class="num">' + escHtml(item.sku) + '</span><span>&middot;</span>' + stockBadge + ' ' + rxBadge + '</div>';
            html += '  </div>';
            html += '  <div class="mm-search__price num">&#8377;' + fmtPrice(item.price) + '</div>';
            html += '</a>';
          });
          html += '</div>';
          html += '<a class="mm-search__footer" href="' + escHtml(baseUrl + '?page=products&q=' + encodeURIComponent(query)) + '">';
          html += '  <span>See all ' + total + ' results for &ldquo;' + escHtml(query) + '&rdquo;</span>';
          html += '  <i class="fas fa-arrow-right"></i>';
          html += '</a>';
        } else {
          html += '<div class="mm-search__empty">';
          html += '  <div class="mb-2">No products found matching <strong>&ldquo;' + escHtml(query) + '&rdquo;</strong>.</div>';
          html += '  <a href="' + escHtml(baseUrl + '?page=products') + '" class="fw-semibold text-decoration-none" style="color:var(--teal-700)">Browse all shelves &rarr;</a>';
          html += '</div>';
        }

        dropdown.innerHTML = html;
        dropdown.classList.remove('d-none');
      }

      function fetchSuggestions(query) {
        if (activeController && typeof activeController.abort === 'function') {
          activeController.abort();
        }
        activeController = (typeof AbortController !== 'undefined') ? new AbortController() : null;

        var url = baseUrl + '?page=products/search&limit=6&q=' + encodeURIComponent(query);
        var opts = { headers: { 'X-Requested-With': 'XMLHttpRequest' } };
        if (activeController) opts.signal = activeController.signal;

        fetch(url, opts)
          .then(function (res) { return res.json(); })
          .then(function (data) {
            if (input.value.trim() !== query) return;
            if (data && data.success) {
              renderDropdown(data, query);
            }
          })
          .catch(function (err) {
            if (err && err.name === 'AbortError') return;
          });
      }

      syncClearBtn();

      input.addEventListener('input', function () {
        syncClearBtn();
        var q = input.value.trim();
        if (debounceTimer) clearTimeout(debounceTimer);
        if (!q) {
          closeDropdown();
          if (window.MediMax && typeof window.MediMax.applyCatalogueSearch === 'function') {
            window.MediMax.applyCatalogueSearch('');
          }
          return;
        }
        debounceTimer = setTimeout(function () {
          fetchSuggestions(q);
        }, 180);
      });

      input.addEventListener('focus', function () {
        var q = input.value.trim();
        if (q && dropdown.innerHTML.trim() !== '') {
          dropdown.classList.remove('d-none');
        } else if (q.length >= 2) {
          fetchSuggestions(q);
        }
      });

      input.addEventListener('keydown', function (e) {
        if (dropdown.classList.contains('d-none')) return;
        var rows = dropdown.querySelectorAll('.mm-search__item');
        if (!rows.length) {
          if (e.key === 'Escape') closeDropdown();
          return;
        }
        if (e.key === 'ArrowDown') {
          e.preventDefault();
          highlightIdx = Math.min(rows.length - 1, highlightIdx + 1);
          updateHighlight();
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          highlightIdx = Math.max(-1, highlightIdx - 1);
          updateHighlight();
        } else if (e.key === 'Enter' && highlightIdx >= 0 && rows[highlightIdx]) {
          e.preventDefault();
          window.location.href = rows[highlightIdx].getAttribute('href');
        } else if (e.key === 'Escape') {
          closeDropdown();
        }
      });

      if (clearBtn) {
        clearBtn.addEventListener('click', function () {
          input.value = '';
          syncClearBtn();
          closeDropdown();
          if (window.MediMax && typeof window.MediMax.applyCatalogueSearch === 'function') {
            window.MediMax.applyCatalogueSearch('');
          }
          input.focus();
        });
      }

      form.addEventListener('submit', function (e) {
        closeDropdown();
        var q = input.value.trim();
        if (window.MediMax && typeof window.MediMax.applyCatalogueSearch === 'function') {
          e.preventDefault();
          window.MediMax.applyCatalogueSearch(q);
        }
      });

      document.addEventListener('click', function (e) {
        if (!form.contains(e.target)) {
          closeDropdown();
        }
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLiveNavbarSearch);
  } else {
    initLiveNavbarSearch();
  }
})();
