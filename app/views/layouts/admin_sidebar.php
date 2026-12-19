<?php
$currentPage = $_GET['page'] ?? 'admin';
$adminUser   = $adminUser ?? ['name' => 'Admin User', 'role' => 'Administrator', 'image' => 'default_pfp.jpg'];

// Grouped so the rail reads as a workspace, not a flat list of links.
$groups = [
    'Overview' => [
        ['page' => 'admin',                 'icon' => 'fa-chart-pie',   'label' => 'Dashboard'],
    ],
    'Catalogue' => [
        ['page' => 'admin-products',        'icon' => 'fa-boxes-stacked', 'label' => 'Products'],
        ['page' => 'admin-add-product',     'icon' => 'fa-plus',          'label' => 'Add product'],
    ],
    'Marketing' => [
        ['page' => 'admin-discounts',       'icon' => 'fa-ticket',        'label' => 'Discounts / Coupons'],
    ],
    'Fulfilment' => [
        ['page' => 'admin-orders',          'icon' => 'fa-truck-fast',    'label' => 'Orders'],
    ],
    'Support' => [
        ['page' => 'admin-messages',        'icon' => 'fa-envelope',      'label' => 'Messages'],
    ],
    'People' => [
        ['page' => 'admin-users',           'icon' => 'fa-users',         'label' => 'Users'],
        ['page' => 'admin-add-user',        'icon' => 'fa-user-plus',     'label' => 'Add user'],
    ],
    'Your account' => [
        ['page' => 'admin-update-profile',  'icon' => 'fa-id-card',       'label' => 'Update profile'],
        ['page' => 'admin-update-password', 'icon' => 'fa-key',           'label' => 'Change password'],
    ],
];
?>
<a class="admin-rail__brand" href="<?= url('admin') ?>">
  <span>MediMax<small>Console</small></span>
</a>

<div class="admin-rail__user">
  <span class="avatar" aria-hidden="true">
    <img src="<?= profileImage($adminUser['image'] ?? 'default_pfp.jpg') ?>" alt="<?= htmlspecialchars($adminUser['name'] ?? 'Admin') ?>">
  </span>
  <div>
    <strong><?= htmlspecialchars($adminUser['name']) ?></strong>
    <span><?= htmlspecialchars($adminUser['role'] ?? 'staff') ?></span>
  </div>
</div>

<?php
$unreadMessagesNav = 0;
try {
    $pdoNav = Database::getConnection();
    if ($pdoNav) {
        $unreadMessagesNav = (int)$pdoNav->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
    }
} catch (Throwable $e) {
    $unreadMessagesNav = 0;
}
?>
<?php foreach ($groups as $groupLabel => $links): ?>
  <div class="admin-rail__group">
    <p><?= htmlspecialchars($groupLabel) ?></p>
    <nav aria-label="<?= htmlspecialchars($groupLabel) ?>">
      <?php foreach ($links as $link): ?>
        <?php
          $isLinkActive = isActive($link['page'], $currentPage)
              || ($link['page'] === 'admin-messages' && $currentPage === 'admin-message-detail')
              || ($link['page'] === 'admin-orders' && $currentPage === 'admin-order-detail');
        ?>
        <a class="rail-link<?= $isLinkActive ? ' is-active' : '' ?>"
           href="<?= url($link['page']) ?>"
           <?= $isLinkActive ? 'aria-current="page"' : '' ?>>
          <i class="fas <?= $link['icon'] ?>" aria-hidden="true"></i>
          <span><?= htmlspecialchars($link['label']) ?></span>
          <?php if ($link['page'] === 'admin-messages' && $unreadMessagesNav > 0): ?>
            <span class="ms-auto badge rounded-pill" style="background:var(--amber,#E67834);color:#fff;font-size:.66rem;"><?= $unreadMessagesNav ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
  </div>
<?php endforeach; ?>

<div class="admin-rail__foot">
  <nav aria-label="Leave the console">
    <a class="rail-link" href="<?= url() ?>"><i class="fas fa-globe" aria-hidden="true"></i>Go to the shop</a>
    <a class="rail-link is-exit" href="<?= url('logout') ?>"><i class="fas fa-arrow-right-from-bracket" aria-hidden="true"></i>Log out</a>
  </nav>
</div>
