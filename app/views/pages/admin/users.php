<?php
ob_start();

$rows = $users ?? [];
$summary = $summary ?? [
    'total_all'    => count($rows),
    'active_all'   => count(array_filter($rows, fn($u) => isset($u['is_active']) ? ((int)$u['is_active'] === 1) : (($u['status'] ?? 'active') === 'active'))),
    'inactive_all' => 0,
    'by_role'      => [],
];
$filters = $filters ?? [
    'q'        => '',
    'role'     => 'all',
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

$perPage = (int)($pagination['per_page'] ?? 10);
$byRole  = $summary['by_role'] ?? [];

$buildPageUrl = static function (int $targetPage, ?string $overrideStatus = null) use ($filters): string {
    $params = ['page' => 'admin-users'];
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    if ($filters['role'] !== '' && $filters['role'] !== 'all') {
        $params['role'] = $filters['role'];
    }
    $status = $overrideStatus ?? $filters['status'];
    if ($status !== '' && $status !== 'all') {
        $params['status'] = $status;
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

$hasActiveFilter = ($filters['q'] !== '' || ($filters['role'] !== '' && $filters['role'] !== 'all') || $filters['status'] !== 'all');

$roleTone = static function (string $role): string {
    return match ($role) {
        'owner' => 'danger',
        'admin' => 'info',
        default => 'neutral',
    };
};
?>

<div class="admin-section-head">
  <div>
    <p class="eyebrow">People</p>
    <h2 class="title-section mt-2 mb-0">Users</h2>
    <p>
      <span class="num"><?= (int)$summary['total_all'] ?></span> accounts (<span class="num"><?= (int)$summary['active_all'] ?></span> active)
      <?php if ($byRole): ?>
        &middot;
        <?php $bits = []; foreach ($byRole as $r => $n) { $bits[] = $n . ' ' . $r; } echo htmlspecialchars(implode(', ', $bits)); ?>
      <?php endif; ?>
    </p>
  </div>
  <a class="btn-mm btn-mm-amber btn-mm-sm" href="<?= url('admin-add-user') ?>">
    <i class="fas fa-user-plus" aria-hidden="true"></i><span>Add user</span>
  </a>
</div>

<form method="get" action="<?= BASE_URL ?>" class="mm-filter-bar" id="userFilterForm">
  <input type="hidden" name="page" value="admin-users">
  <?php if ($filters['status'] !== 'all'): ?>
    <input type="hidden" name="status" value="<?= htmlspecialchars($filters['status']) ?>">
  <?php endif; ?>

  <div class="mm-filter-bar__search">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <input type="search"
           name="q"
           class="mm-input mm-filter-input"
           value="<?= htmlspecialchars($filters['q']) ?>"
           placeholder="Search by name, @username, or email..."
           aria-label="Search users">
  </div>

  <div class="mm-filter-bar__controls">
    <select name="role" class="mm-input mm-filter-select" aria-label="Filter by role" onchange="this.form.submit()">
      <option value="all">All roles</option>
      <option value="customer" <?= $filters['role'] === 'customer' ? 'selected' : '' ?>>Customer</option>
      <option value="admin" <?= $filters['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
      <option value="owner" <?= $filters['role'] === 'owner' ? 'selected' : '' ?>>Owner</option>
    </select>

    <div class="mm-status-pills" role="group" aria-label="Filter by user status">
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'all')) ?>"
         class="mm-status-pill <?= $filters['status'] === 'all' ? 'is-active' : '' ?>">
        All <span class="num"><?= (int)$summary['total_all'] ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'active')) ?>"
         class="mm-status-pill <?= $filters['status'] === 'active' ? 'is-active' : '' ?>">
        Active <span class="num"><?= (int)$summary['active_all'] ?></span>
      </a>
      <a href="<?= htmlspecialchars($buildPageUrl(1, 'inactive')) ?>"
         class="mm-status-pill <?= $filters['status'] === 'inactive' ? 'is-active' : '' ?>">
        Inactive <span class="num"><?= (int)$summary['inactive_all'] ?></span>
      </a>
    </div>

    <div class="mm-perpage-wrap">
      <label for="userPerPageSelect" class="mm-perpage-label">Show</label>
      <select id="userPerPageSelect" name="per_page" class="mm-input mm-filter-select mm-filter-select--sm" onchange="this.form.submit()">
        <?php foreach ([5, 10, 15, 25, 50] as $opt): ?>
          <option value="<?= $opt ?>" <?= ($perPage === $opt) ? 'selected' : '' ?>><?= $opt ?> / page</option>
        <?php endforeach; ?>
      </select>
    </div>

    <button type="submit" class="btn-mm btn-mm-primary btn-mm-sm">
      <i class="fa-solid fa-filter" aria-hidden="true"></i><span>Apply</span>
    </button>

    <?php if ($hasActiveFilter): ?>
      <a href="<?= url('admin-users') . ($perPage !== 10 ? '&amp;per_page=' . $perPage : '') ?>"
         class="btn-mm btn-mm-light btn-mm-sm" title="Reset filters">
        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Reset</span>
      </a>
    <?php endif; ?>
  </div>
</form>

<div class="mm-table-wrap">
  <div class="mm-table-scroll">
    <table class="mm-table" id="usersTable">
      <thead>
        <tr>
          <th scope="col">ID</th>
          <th scope="col">Person</th>
          <th scope="col">Email</th>
          <th scope="col">Role</th>
          <th scope="col">Status</th>
          <th scope="col" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($rows)): ?>
          <?php $actorRole = strtolower(trim((string)($adminUser['role'] ?? ($_SESSION['user']['role'] ?? 'admin')))); ?>
          <?php foreach ($rows as $user): ?>
            <?php
              $uId      = (int)($user['id'] ?? 0);
              $uUsername= $user['username'] ?? '';
              $uName    = !empty($user['name']) ? $user['name'] : ($uUsername ?: 'User');
              $uRole    = $user['role'] ?? 'customer';
              $uRoleLow = strtolower(trim((string)$uRole));
              $uImage   = $user['image'] ?? '';
              $isActive = isset($user['is_active']) ? ((int)$user['is_active'] === 1) : (($user['status'] ?? 'active') === 'active');

              $canToggleUser = ($uRoleLow === 'customer') || ($uRoleLow === 'admin' && $actorRole === 'owner');
              $canEditUser   = ($uRoleLow === 'customer') || ($actorRole === 'owner');
              $lockReason    = ($uRoleLow === 'owner')
                  ? 'Owner account cannot be deactivated.'
                  : 'Only the Owner can deactivate Administrator accounts.';
            ?>
            <tr id="user-row-<?= $uId ?>" class="<?= $isActive ? '' : 'is-row-inactive' ?>">
              <td><span class="mm-table__id">U<?= str_pad((string) $uId, 3, '0', STR_PAD_LEFT) ?></span></td>
              <td>
                <div class="cell-product">
                  <img class="mm-table__thumb" style="border-radius:50%;object-fit:cover;" src="<?= profileImage($uImage) ?>"
                       alt="" loading="lazy">
                  <div>
                    <strong><?= htmlspecialchars($uName) ?></strong>
                    <?php if (!empty($uUsername)): ?>
                      <span class="num text-primary" style="font-size: .75rem;">@<?= htmlspecialchars($uUsername) ?></span>
                    <?php endif; ?>
                    <span class="text-muted" style="font-size: .75rem;"><?= htmlspecialchars($uRole) ?></span>
                  </div>
                </div>
              </td>
              <td>
                <a href="mailto:<?= htmlspecialchars($user['email'] ?? '') ?>" style="font-size:.86rem;color:var(--navy);text-decoration:none">
                  <?= htmlspecialchars($user['email'] ?? '') ?>
                </a>
              </td>
              <td><span class="pill pill--<?= $roleTone($uRole) ?>"><?= htmlspecialchars(ucfirst($uRole)) ?></span></td>
              <td>
                <?php if ($canToggleUser): ?>
                  <button type="button" 
                          class="status-toggle-btn <?= $isActive ? 'is-active' : 'is-inactive' ?>"
                          data-type="user" 
                          data-id="<?= $uId ?>"
                          title="<?= $isActive ? 'Active: Click to Deactivate' : 'Inactive: Click to Activate' ?>">
                    <span class="status-dot"></span>
                    <span class="status-text"><?= $isActive ? 'Active' : 'Inactive' ?></span>
                  </button>
                <?php else: ?>
                  <span class="pill pill--<?= $isActive ? 'ok' : 'danger' ?>" title="<?= htmlspecialchars($lockReason) ?>">
                    <i class="fa-solid fa-lock" style="font-size:.66rem;" aria-hidden="true"></i>
                    <span><?= $isActive ? 'Active' : 'Inactive' ?></span>
                  </span>
                <?php endif; ?>
              </td>
              <td class="is-actions text-end">
                <div class="mm-table-actions">
                  <?php if ($canEditUser): ?>
                    <a class="btn-mm btn-mm-light btn-mm-sm" href="<?= url('admin-edit-user') ?>&amp;id=<?= $uId ?>">
                      <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span>Edit</span>
                    </a>
                  <?php endif; ?>

                  <?php if ($canToggleUser): ?>
                    <button type="button" 
                            class="btn-mm <?= $isActive ? 'btn-mm-danger' : 'btn-mm-teal' ?> btn-mm-sm action-soft-toggle"
                            data-type="user"
                            data-id="<?= $uId ?>" 
                            data-action="<?= $isActive ? 'deactivate' : 'activate' ?>"
                            data-name="<?= htmlspecialchars($uName) ?>">
                      <i class="fa-solid <?= $isActive ? 'fa-user-slash' : 'fa-user-check' ?>" aria-hidden="true"></i>
                      <span><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
                    </button>
                  <?php else: ?>
                    <span class="pill <?= $uRoleLow === 'owner' ? 'pill--warn' : 'pill--info' ?>" title="<?= htmlspecialchars($lockReason) ?>">
                      <i class="fa-solid <?= $uRoleLow === 'owner' ? 'fa-shield-halved' : 'fa-lock' ?>" aria-hidden="true"></i>
                      <span><?= $uRoleLow === 'owner' ? 'Protected' : 'Owner only' ?></span>
                    </span>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="6" class="mm-table__empty">
              <i class="fas fa-users" aria-hidden="true"></i>
              <?php if ($hasActiveFilter): ?>
                No users match your current filter. <a href="<?= url('admin-users') ?>">Clear all filters</a>.
              <?php else: ?>
                No users yet. <a href="<?= url('admin-add-user') ?>">Add the first one</a>.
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
      'itemLabel'    => 'users',
      'ariaLabel'    => 'Users pagination',
  ]); ?>
</div>

<p class="mt-3 mb-0" style="font-size:.78rem;color:var(--ink-40)">
  <i class="fa-solid fa-circle-info me-1"></i> Deactivating a user preserves all order history and database relations while preventing login. Use the status toggle button or action button to activate or deactivate instantly.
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
  document.querySelectorAll('#usersTable .status-toggle-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      var type = this.getAttribute('data-type');
      var row = document.getElementById('user-row-' + id);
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
          actionBtn.querySelector('i').className = 'fa-solid ' + (isNowActive ? 'fa-user-slash' : 'fa-user-check');
          actionBtn.querySelector('span').textContent = isNowActive ? 'Deactivate' : 'Activate';
        }
      });
    });
  });

  // Handle Deactivate / Activate action button with confirmation
  document.querySelectorAll('#usersTable .action-soft-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      var type = this.getAttribute('data-type');
      var action = this.getAttribute('data-action');
      var name = this.getAttribute('data-name');
      var row = document.getElementById('user-row-' + id);
      var statusBtn = row ? row.querySelector('.status-toggle-btn') : null;

      var promptMsg = (action === 'deactivate') 
        ? "Deactivate user '" + name + "'? Their account will be set to Inactive (soft-deleted) and they will be barred from logging in."
        : "Reactivate user '" + name + "'? Their account will be set to Active.";

      if (!confirm(promptMsg)) return;

      handleStatusToggle(type, id, action, function (data) {
        var isNowActive = (parseInt(data.is_active, 10) === 1);
        
        btn.setAttribute('data-action', isNowActive ? 'deactivate' : 'activate');
        btn.className = 'btn-mm ' + (isNowActive ? 'btn-mm-danger' : 'btn-mm-teal') + ' btn-mm-sm action-soft-toggle';
        btn.querySelector('i').className = 'fa-solid ' + (isNowActive ? 'fa-user-slash' : 'fa-user-check');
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
