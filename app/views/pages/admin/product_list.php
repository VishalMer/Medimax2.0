<?php
ob_start();

$rows = $products ?? [];
$categoriesList = $categories ?? [];
$summary = $summary ?? [
    'total_all'       => count($rows),
    'active_all'      => count(array_filter($rows, fn($p) => !isset($p['is_active']) || (int)$p['is_active'] === 1)),
    'inactive_all'    => 0,
    'catalogue_value' => array_sum(array_map(fn($p) => (float)($p['price'] ?? 0), $rows)),
];
$filters = $filters ?? [
    'q'        => '',
    'cat'      => 'all',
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

$currentPage = max(1, (int)$pagination['current_page']);
$totalPages  = max(1, (int)$pagination['total_pages']);
$totalItems  = (int)$pagination['total_items'];
$perPage     = (int)$pagination['per_page'];

// Build page URL preserving active search, category, status, and per_page params
$buildPageUrl = static function (int $targetPage, ?int $overridePerPage = null, ?string $overrideStatus = null) use ($filters): string {
    $params = ['page' => 'admin-products'];
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    if ($filters['cat'] !== '' && $filters['cat'] !== 'all') {
        $params['cat'] = $filters['cat'];
    }
    $status = $overrideStatus ?? $filters['status'];
    if ($status !== '' && $status !== 'all') {
        $params['status'] = $status;
    }
    $pp = $overridePerPage ?? (int)$filters['per_page'];
    if ($pp !== 10) {
        $params['per_page'] = $pp;
    }
    if ($targetPage > 1) {
        $params['pg'] = $targetPage;
    }
    return BASE_URL . '?' . http_build_query($params);
};

$hasActiveFilter = ($filters['q'] !== '' || ($filters['cat'] !== '' && $filters['cat'] !== 'all') || $filters['status'] !== 'all');
?>

<div class="admin-section-head">
  <div>
    <p class="eyebrow">Catalogue</p>
    <h2 class="title-section mt-2 mb-0">Products on the shelf</h2>
    <p>
      <span class="num"><?= (int)$summary['total_all'] ?></span> listed
      (<span class="num" id="activeCatalogueCount"><?= (int)$summary['active_all'] ?></span> active on storefront),
      worth <span class="num">&#8377;<?= number_format((float)$summary['catalogue_value'], 2) ?></span> at list price.
    </p>
  </div>
  <a class="btn-mm btn-mm-amber btn-mm-sm" href="<?= url('admin-add-product') ?>">
    <i class="fas fa-plus" aria-hidden="true"></i><span>Add product</span>
  </a>
</div>

<form method="get" action="<?= BASE_URL ?>" class="mm-filter-bar" id="productFilterForm">
  <input type="hidden" name="page" value="admin-products">
  <?php if ($filters['status'] !== 'all'): ?>
    <input type="hidden" name="status" value="<?= htmlspecialchars($filters['status']) ?>">
  <?php endif; ?>

  <div class="mm-filter-bar__search">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <input type="search"
           name="q"
           class="mm-input mm-filter-input"
           value="<?= htmlspecialchars($filters['q']) ?>"
           placeholder="Search by product name, SKU, or category..."
           aria-label="Search products">
  </div>

  <div class="mm-filter-bar__controls">
    <select name="cat" class="mm-input mm-filter-select" aria-label="Filter by category" onchange="this.form.submit()">
      <option value="all">All categories</option>
      <?php foreach ($categoriesList as $cat): ?>
        <option value="<?= (int)$cat['id'] ?>" <?= ((string)$filters['cat'] === (string)$cat['id']) ? 'selected' : '' ?>>
          <?= htmlspecialchars($cat['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <div class="mm-status-pills" role="group" aria-label="Filter by product status">
      <a href="<?= htmlspecialchars($buildPageUrl(1, null, 'all')) ?>"
         class="mm-status-pill <?= $filters['status'] === 'all' ? 'is-active' : '' ?>">
        All <span class="num"><?= (int)$summary['total_all'] ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, null, 'active')) ?>"
         class="mm-status-pill <?= $filters['status'] === 'active' ? 'is-active' : '' ?>">
        Active <span class="num"><?= (int)$summary['active_all'] ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, null, 'inactive')) ?>"
         class="mm-status-pill <?= $filters['status'] === 'inactive' ? 'is-active' : '' ?>">
        Inactive <span class="num"><?= (int)$summary['inactive_all'] ?></span>
      </a>
    </div>

    <div class="mm-perpage-wrap">
      <label for="perPageSelect" class="mm-perpage-label">Show</label>
      <select id="perPageSelect" name="per_page" class="mm-input mm-filter-select mm-filter-select--sm" onchange="this.form.submit()">
        <?php foreach ([5, 10, 15, 25, 50] as $opt): ?>
          <option value="<?= $opt ?>" <?= ($perPage === $opt) ? 'selected' : '' ?>><?= $opt ?> / page</option>
        <?php endforeach; ?>
      </select>
    </div>

    <button type="submit" class="btn-mm btn-mm-primary btn-mm-sm">
      <i class="fa-solid fa-filter" aria-hidden="true"></i><span>Apply</span>
    </button>

    <?php if ($hasActiveFilter): ?>
      <a href="<?= url('admin-products') . ($perPage !== 10 ? '&amp;per_page=' . $perPage : '') ?>"
         class="btn-mm btn-mm-light btn-mm-sm" title="Reset filters">
        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Reset</span>
      </a>
    <?php endif; ?>
  </div>
</form>

<div class="mm-table-wrap">
  <div class="mm-table-scroll">
    <table class="mm-table" id="productsTable">
      <thead>
        <tr>
          <th scope="col">ID</th>
          <th scope="col">Product</th>
          <th scope="col">Category</th>
          <th scope="col">Price</th>
          <th scope="col">Status</th>
          <th scope="col" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($rows)): ?>
          <?php foreach ($rows as $product): ?>
            <?php
              $pId      = (int)($product['id'] ?? 0);
              $pName    = $product['name'] ?? '';
              $pImage   = $product['image'] ?? '';
              $isActive = isset($product['is_active']) ? ((int)$product['is_active'] === 1) : true;
            ?>
            <tr id="product-row-<?= $pId ?>" class="<?= $isActive ? '' : 'is-row-inactive' ?>">
              <td><span class="mm-table__id">MM<?= str_pad((string) $pId, 3, '0', STR_PAD_LEFT) ?></span></td>
              <td>
                <div class="cell-product">
                  <?php if ($pImage !== ''): ?>
                    <img class="mm-table__thumb" src="<?= asset('images/' . $pImage) ?>"
                         alt="" loading="lazy" data-fallback="<?= asset('images/assets/MediMax_Logo.png') ?>">
                  <?php else: ?>
                    <span class="mm-table__thumb d-grid" style="place-items:center;color:var(--ink-40)">
                      <i class="fa-regular fa-image" aria-hidden="true"></i>
                    </span>
                  <?php endif; ?>
                  <div>
                    <strong><?= htmlspecialchars($pName) ?></strong>
                    <span><?= htmlspecialchars($product['category'] ?? 'Pharmacy') ?></span>
                  </div>
                </div>
              </td>
              <td><span class="pill pill--neutral pill--plain"><?= htmlspecialchars($product['category'] ?? 'Pharmacy') ?></span></td>
              <td><span class="num">&#8377;<?= number_format((float) ($product['price'] ?? 0), 2) ?></span></td>
              <td>
                <button type="button" 
                        class="status-toggle-btn <?= $isActive ? 'is-active' : 'is-inactive' ?>"
                        data-type="product" 
                        data-id="<?= $pId ?>"
                        title="<?= $isActive ? 'Active on store: Click to Deactivate' : 'Inactive (Hidden from store): Click to Activate' ?>">
                  <span class="status-dot"></span>
                  <span class="status-text"><?= $isActive ? 'Active' : 'Inactive' ?></span>
                </button>
              </td>
              <td class="is-actions text-end">
                <div class="mm-table-actions">
                  <a class="btn-mm btn-mm-light btn-mm-sm" href="<?= url('admin-edit-product') ?>&amp;id=<?= $pId ?>">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span>Edit</span>
                  </a>
                  <button type="button" 
                          class="btn-mm <?= $isActive ? 'btn-mm-danger' : 'btn-mm-teal' ?> btn-mm-sm action-soft-toggle"
                          data-type="product"
                          data-id="<?= $pId ?>" 
                          data-action="<?= $isActive ? 'deactivate' : 'activate' ?>"
                          data-name="<?= htmlspecialchars($pName) ?>">
                    <i class="fa-solid <?= $isActive ? 'fa-eye-slash' : 'fa-eye' ?>" aria-hidden="true"></i>
                    <span><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="6" class="mm-table__empty">
              <i class="fas fa-boxes-stacked" aria-hidden="true"></i>
              <?php if ($hasActiveFilter): ?>
                No products match your current filter. <a href="<?= url('admin-products') ?>">Clear all filters</a>.
              <?php else: ?>
                No products yet. <a href="<?= url('admin-add-product') ?>">Add the first one</a>.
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
      'itemLabel'    => 'products',
      'ariaLabel'    => 'Products pagination',
  ]); ?>
</div>

<p class="mt-3 mb-0" style="font-size:.78rem;color:var(--ink-40)">
  <i class="fa-solid fa-circle-info me-1"></i> Inactive products are hidden from the customer storefront and search, but are preserved safely in the database with their sales and order history intact.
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
  document.querySelectorAll('#productsTable .status-toggle-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      var type = this.getAttribute('data-type');
      var row = document.getElementById('product-row-' + id);
      var actionBtn = row ? row.querySelector('.action-soft-toggle') : null;

      handleStatusToggle(type, id, 'toggle', function (data) {
        var isNowActive = (parseInt(data.is_active, 10) === 1);
        
        btn.classList.toggle('is-active', isNowActive);
        btn.classList.toggle('is-inactive', !isNowActive);
        btn.querySelector('.status-text').textContent = isNowActive ? 'Active' : 'Inactive';
        btn.setAttribute('title', isNowActive ? 'Active on store: Click to Deactivate' : 'Inactive (Hidden): Click to Activate');
        
        if (row) {
          row.classList.toggle('is-row-inactive', !isNowActive);
        }
        if (actionBtn) {
          actionBtn.setAttribute('data-action', isNowActive ? 'deactivate' : 'activate');
          actionBtn.className = 'btn-mm ' + (isNowActive ? 'btn-mm-danger' : 'btn-mm-teal') + ' btn-mm-sm action-soft-toggle';
          actionBtn.querySelector('i').className = 'fa-solid ' + (isNowActive ? 'fa-eye-slash' : 'fa-eye');
          actionBtn.querySelector('span').textContent = isNowActive ? 'Deactivate' : 'Activate';
        }
      });
    });
  });

  // Handle Deactivate / Activate action button with confirmation
  document.querySelectorAll('#productsTable .action-soft-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      var type = this.getAttribute('data-type');
      var action = this.getAttribute('data-action');
      var name = this.getAttribute('data-name');
      var row = document.getElementById('product-row-' + id);
      var statusBtn = row ? row.querySelector('.status-toggle-btn') : null;

      var promptMsg = (action === 'deactivate') 
        ? "Deactivate product '" + name + "'? It will be delisted from the customer catalogue but preserved in your inventory records."
        : "Reactivate product '" + name + "'? It will go live on the customer shelf immediately.";

      if (!confirm(promptMsg)) return;

      handleStatusToggle(type, id, action, function (data) {
        var isNowActive = (parseInt(data.is_active, 10) === 1);
        
        btn.setAttribute('data-action', isNowActive ? 'deactivate' : 'activate');
        btn.className = 'btn-mm ' + (isNowActive ? 'btn-mm-danger' : 'btn-mm-teal') + ' btn-mm-sm action-soft-toggle';
        btn.querySelector('i').className = 'fa-solid ' + (isNowActive ? 'fa-eye-slash' : 'fa-eye');
        btn.querySelector('span').textContent = isNowActive ? 'Deactivate' : 'Activate';

        if (row) {
          row.classList.toggle('is-row-inactive', !isNowActive);
        }
        if (statusBtn) {
          statusBtn.classList.toggle('is-active', isNowActive);
          statusBtn.classList.toggle('is-inactive', !isNowActive);
          statusBtn.querySelector('.status-text').textContent = isNowActive ? 'Active' : 'Inactive';
          statusBtn.setAttribute('title', isNowActive ? 'Active on store: Click to Deactivate' : 'Inactive (Hidden): Click to Activate');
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
