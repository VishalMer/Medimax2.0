<?php
Controller::partial('layouts/header', ['pageTitle' => $pageTitle ?? 'Products - MediMax.com']);

$productsList    = $products ?? [];
$categoriesList  = $categories ?? [];
$catCounts       = $catCounts ?? [];
$searchQuery     = (string)($searchQuery ?? ($_GET['q'] ?? ''));
$selectedCat     = (string)($selectedCat ?? ($_GET['cat'] ?? 'all'));
$selectedSort    = (string)($selectedSort ?? ($_GET['sort'] ?? ($searchQuery !== '' ? 'relevance' : 'featured')));
$inStockOnly     = !empty($inStockOnly);
$isFuzzy         = !empty($isFuzzy);
$suggestion      = $suggestion ?? null;
$visibleCount    = count($productsList);
$unfilteredCount = (int)($unfilteredCount ?? $visibleCount);
$hasActiveFilter = ($searchQuery !== '' || strcasecmp($selectedCat, 'all') !== 0 || $inStockOnly);

// Build shelf list from active categories (falling back to product categories if needed)
$shelves = [];
foreach ($categoriesList as $catRow) {
    $cName = (string)($catRow['name'] ?? '');
    if ($cName !== '') {
        $shelves[$cName] = (int)($catCounts[$cName] ?? 0);
    }
}
foreach ($catCounts as $cName => $cnt) {
    if (!isset($shelves[$cName])) {
        $shelves[$cName] = (int)$cnt;
    }
}
?>

<div class="page">
  <div class="mm-container">

    <div class="page-head">
      <p class="eyebrow" id="catalogueEyebrow"><?= $searchQuery !== '' ? 'Search results' : 'The full shelf' ?></p>
      <h1 class="title-page" id="catalogueTitle">
        <?php if ($searchQuery !== ''): ?>
          Results for &ldquo;<?= htmlspecialchars($searchQuery) ?>&rdquo;
        <?php else: ?>
          All products
        <?php endif; ?>
      </h1>
      <p class="lede mb-0" id="catalogueLede">
        <?php if ($searchQuery !== ''): ?>
          Found <span class="num"><?= $visibleCount ?></span> matching <?= $visibleCount === 1 ? 'product' : 'products' ?> across our licensed chemist shelves.
        <?php else: ?>
          Everything MediMax dispenses, in one place. Authentic medicines, wellness, and personal care.
        <?php endif; ?>
      </p>
    </div>

    <!-- Fuzzy / Closest Match Notice -->
    <div id="fuzzySearchNotice"
         class="alert d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 <?= ($isFuzzy && $visibleCount > 0) ? '' : 'd-none' ?>"
         style="background: #FFF6EE; border: 1px solid rgba(230,120,52,.35); color: #9A4412; border-radius: var(--r-md);">
      <div>
        <i class="fas fa-wand-magic-sparkles me-2" aria-hidden="true"></i>
        <span id="fuzzyNoticeText">
          No exact match found for <strong>&ldquo;<?= htmlspecialchars($searchQuery) ?>&rdquo;</strong> &mdash; showing closest matching products.
        </span>
      </div>
      <button type="button" class="btn-mm btn-mm-light btn-mm-sm" id="fuzzyClearBtn">Show all products</button>
    </div>

    <!-- Filter Bar -->
    <div class="mm-card p-3 p-md-4 mb-4">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <p class="eyebrow mb-0">Browse by shelf</p>
      </div>

      <div class="chip-row" id="catalogueCategoryChips">
        <button class="chip <?= (strcasecmp($selectedCat, 'all') === 0 || $selectedCat === '') ? 'is-active' : '' ?>" type="button" data-filter="all">
          All shelves <span class="chip__n" id="catCountAll"><?= $unfilteredCount ?></span>
        </button>
        <?php foreach ($shelves as $catName => $count): ?>
          <button class="chip <?= (strcasecmp($selectedCat, $catName) === 0) ? 'is-active' : '' ?>" type="button" data-filter="<?= htmlspecialchars($catName) ?>">
            <?= htmlspecialchars($catName) ?> <span class="chip__n" data-cat-count="<?= htmlspecialchars($catName) ?>"><?= $count ?></span>
          </button>
        <?php endforeach; ?>
      </div>

      <hr class="label-rule">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <p class="mb-0" style="font-size:.82rem;color:var(--ink-60)">
          Showing <span class="num fw-semibold" id="visibleCount"><?= $visibleCount ?></span> of <span class="num" id="totalCatalogCount"><?= $unfilteredCount ?></span> products
        </p>
        <button type="button"
                id="resetAllFiltersBtn"
                class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold <?= $hasActiveFilter ? '' : 'd-none' ?>"
                style="color: var(--teal-700); font-size: .82rem;">
          <i class="fas fa-rotate-left me-1" aria-hidden="true"></i>Reset search &amp; filters
        </button>
      </div>
    </div>

    <!-- Product Grid: Dynamic Active Products from Database -->
    <div class="product-grid" id="catalogue">
      <?php if (!empty($productsList)): ?>
        <?php foreach ($productsList as $i => $product): ?>
          <?php Controller::component('product_card', ['product' => $product, 'index' => $i]); ?>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Empty Results State -->
    <div id="catalogueEmptyState" class="text-center py-5 <?= empty($productsList) ? '' : 'd-none' ?>">
      <div class="mm-card p-5 mx-auto" style="max-width: 520px;">
        <i class="fas fa-magnifying-glass fa-2x mb-3" style="color: var(--teal-700);" aria-hidden="true"></i>
        <h2 class="h5 fw-bold mb-2" style="color: var(--navy);" id="emptySearchTitle">
          <?php if ($searchQuery !== ''): ?>
            No products found for &ldquo;<?= htmlspecialchars($searchQuery) ?>&rdquo;
          <?php else: ?>
            No matching products found
          <?php endif; ?>
        </h2>
        <p class="text-muted mb-4" style="font-size: .9rem;">
          Try checking your spelling, using a shorter keyword (like <em>vitamin</em>, <em>protein</em>, or <em>bandage</em>), or browsing all shelves.
        </p>
        <button type="button" class="btn-mm btn-mm-primary btn-mm-sm" id="emptyResetBtn">
          <i class="fas fa-rotate-left me-1" aria-hidden="true"></i>Show all products
        </button>
      </div>
    </div>

  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var baseUrl        = window.BASE_URL || '/MediMax/';
  var chipsWrap      = document.getElementById('catalogueCategoryChips');
  var gridEl         = document.getElementById('catalogue');
  var emptyEl        = document.getElementById('catalogueEmptyState');
  var emptyTitleEl   = document.getElementById('emptySearchTitle');
  var visibleCountEl = document.getElementById('visibleCount');
  var totalCountEl   = document.getElementById('totalCatalogCount');
  var eyebrowEl      = document.getElementById('catalogueEyebrow');
  var titleEl        = document.getElementById('catalogueTitle');
  var ledeEl         = document.getElementById('catalogueLede');
  var fuzzyNotice    = document.getElementById('fuzzySearchNotice');
  var fuzzyText      = document.getElementById('fuzzyNoticeText');
  var resetBtn       = document.getElementById('resetAllFiltersBtn');
  var emptyResetBtn  = document.getElementById('emptyResetBtn');
  var fuzzyClearBtn  = document.getElementById('fuzzyClearBtn');
  var navInputs      = document.querySelectorAll('#navSearch, #navSearchMobile');

  var state = {
    q: <?= json_encode($searchQuery) ?>,
    cat: <?= json_encode($selectedCat ?: 'all') ?>,
    inStock: <?= $inStockOnly ? 'true' : 'false' ?>
  };

  var activeFetchCtrl = null;

  function syncNavInputs(qVal) {
    navInputs.forEach(function (inp) {
      if (inp.value !== qVal) inp.value = qVal;
      var form = inp.closest('.mm-search');
      var clr = form ? form.querySelector('.mm-search__clear') : null;
      if (clr) clr.classList.toggle('d-none', !qVal.trim());
    });
  }

  function updateBrowserUrl() {
    if (!window.history || !window.history.replaceState) return;
    var params = new URLSearchParams();
    params.set('page', 'products');
    if (state.q) params.set('q', state.q);
    if (state.cat && state.cat.toLowerCase() !== 'all') params.set('cat', state.cat);
    if (state.inStock) params.set('in_stock', '1');
    window.history.replaceState({}, '', baseUrl + '?' + params.toString());
  }

  function refreshCatalogue(pushSearchToNav) {
    if (pushSearchToNav) {
      syncNavInputs(state.q);
    }
    if (resetBtn) {
      var hasFilter = !!(state.q.trim() || (state.cat && state.cat.toLowerCase() !== 'all') || state.inStock);
      resetBtn.classList.toggle('d-none', !hasFilter);
    }

    updateBrowserUrl();

    if (activeFetchCtrl && typeof activeFetchCtrl.abort === 'function') {
      activeFetchCtrl.abort();
    }
    activeFetchCtrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;

    var params = new URLSearchParams();
    params.set('page', 'products');
    params.set('ajax', '1');
    if (state.q) params.set('q', state.q);
    if (state.cat) params.set('cat', state.cat);
    if (state.inStock) params.set('in_stock', '1');

    if (gridEl) gridEl.style.opacity = '0.6';

    var opts = { headers: { 'X-Requested-With': 'XMLHttpRequest' } };
    if (activeFetchCtrl) opts.signal = activeFetchCtrl.signal;

    fetch(baseUrl + '?' + params.toString(), opts)
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (gridEl) gridEl.style.opacity = '1';
        if (!data || !data.success) return;

        if (gridEl) {
          gridEl.innerHTML = data.productsHtml || '';
        }

        if (emptyEl) {
          emptyEl.classList.toggle('d-none', (data.count || 0) > 0);
        }
        if (emptyTitleEl) {
          emptyTitleEl.textContent = data.query
            ? ('No products found for \u201c' + data.query + '\u201d')
            : 'No matching products found';
        }

        if (visibleCountEl) visibleCountEl.textContent = data.count || 0;
        if (totalCountEl) totalCountEl.textContent = data.unfilteredCount || 0;

        if (eyebrowEl) eyebrowEl.textContent = data.query ? 'Search results' : 'The full shelf';
        if (titleEl) {
          titleEl.textContent = data.query
            ? ('Results for \u201c' + data.query + '\u201d')
            : 'All products';
        }
        if (ledeEl) {
          ledeEl.innerHTML = data.query
            ? ('Found <span class="num">' + (data.count || 0) + '</span> matching ' + ((data.count === 1) ? 'product' : 'products') + ' across our licensed chemist shelves.')
            : 'Everything MediMax dispenses, in one place. Authentic medicines, wellness, and personal care.';
        }

        if (fuzzyNotice) {
          var showFuzzy = !!(data.isFuzzy && (data.count || 0) > 0);
          fuzzyNotice.classList.toggle('d-none', !showFuzzy);
          if (showFuzzy && fuzzyText) {
            var tmpDiv = document.createElement('div');
            tmpDiv.textContent = data.query || '';
            fuzzyText.innerHTML = 'No exact match found for <strong>&ldquo;' + tmpDiv.innerHTML + '&rdquo;</strong> &mdash; showing closest matching products.';
          }
        }

        var allChipN = document.getElementById('catCountAll');
        if (allChipN) allChipN.textContent = data.unfilteredCount || 0;
        if (data.catCounts && chipsWrap) {
          chipsWrap.querySelectorAll('[data-cat-count]').forEach(function (badge) {
            var cName = badge.getAttribute('data-cat-count');
            badge.textContent = (data.catCounts[cName] !== undefined) ? data.catCounts[cName] : 0;
          });
        }
      })
      .catch(function (err) {
        if (gridEl) gridEl.style.opacity = '1';
        if (err && err.name === 'AbortError') return;
      });
  }

  function resetAllFilters() {
    state.q = '';
    state.cat = 'all';
    state.inStock = false;
    if (chipsWrap) {
      chipsWrap.querySelectorAll('.chip[data-filter]').forEach(function (c) {
        c.classList.toggle('is-active', c.getAttribute('data-filter') === 'all');
      });
    }
    refreshCatalogue(true);
  }

  if (chipsWrap) {
    chipsWrap.addEventListener('click', function (e) {
      var chip = e.target.closest('.chip[data-filter]');
      if (!chip) return;
      chipsWrap.querySelectorAll('.chip[data-filter]').forEach(function (c) {
        c.classList.remove('is-active');
      });
      chip.classList.add('is-active');
      state.cat = chip.getAttribute('data-filter') || 'all';
      refreshCatalogue(false);
    });
  }

  [resetBtn, emptyResetBtn, fuzzyClearBtn].forEach(function (btn) {
    if (btn) btn.addEventListener('click', resetAllFilters);
  });

  // Expose hook for navbar search bar so searching/clearing on /products updates in-place
  window.MediMax = window.MediMax || {};
  window.MediMax.applyCatalogueSearch = function (newQuery) {
    state.q = String(newQuery || '').trim();
    refreshCatalogue(true);
  };
});
</script>

<?php Controller::partial('layouts/footer'); ?>
