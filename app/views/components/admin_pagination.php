<?php
/**
 * Reusable Admin Table Pagination Component
 * Renders: "Showing X–Y of Z <itemLabel>  Page N / M" + "<< < 1..10 > >>"
 *
 * Expected variables:
 * - array    $pagination    ['current_page', 'per_page', 'total_items', 'total_pages', 'showing_from', 'showing_to']
 * - callable $buildPageUrl  fn(int $targetPage): string
 * - string   $itemLabel     Plural noun label (e.g., 'products', 'users', 'orders', 'coupons')
 * - string   $ariaLabel     Accessible nav label
 */

$pagination  = $pagination ?? [];
$totalItems  = (int)($pagination['total_items'] ?? 0);
if ($totalItems <= 0) {
    return;
}

$currentPage = max(1, (int)($pagination['current_page'] ?? 1));
$totalPages  = max(1, (int)($pagination['total_pages'] ?? 1));
$showingFrom = (int)($pagination['showing_from'] ?? 0);
$showingTo   = (int)($pagination['showing_to'] ?? 0);
$itemLabel   = $itemLabel ?? 'items';
$ariaLabel   = $ariaLabel ?? 'Table pagination';

// Sliding 10-page window: <<  <  1 2 3 4 5 6 7 8 9 10  >  >>
$maxVisiblePages = 10;
$windowStart = max(1, $currentPage - (int)floor($maxVisiblePages / 2));
$windowEnd   = min($totalPages, $windowStart + $maxVisiblePages - 1);
if (($windowEnd - $windowStart + 1) < $maxVisiblePages) {
    $windowStart = max(1, $windowEnd - $maxVisiblePages + 1);
}
?>
<div class="mm-table-foot">
  <div class="mm-table-foot__info">
    Showing <span class="num fw-semibold"><?= $showingFrom ?>&ndash;<?= $showingTo ?></span> of
    <span class="num fw-semibold"><?= $totalItems ?></span> <?= htmlspecialchars($itemLabel) ?>
    <span class="mm-page-badge">Page <span class="num"><?= $currentPage ?></span> / <span class="num"><?= $totalPages ?></span></span>
  </div>

  <nav class="mm-pagination" aria-label="<?= htmlspecialchars($ariaLabel) ?>">
    <?php if ($currentPage > 1): ?>
      <a class="mm-page-btn mm-page-btn--nav"
         href="<?= htmlspecialchars($buildPageUrl(1)) ?>"
         title="First page" aria-label="First page">
        <i class="fa-solid fa-angles-left" aria-hidden="true"></i>
      </a>
      <a class="mm-page-btn mm-page-btn--nav"
         href="<?= htmlspecialchars($buildPageUrl($currentPage - 1)) ?>"
         title="Previous page" aria-label="Previous page">
        <i class="fa-solid fa-angle-left" aria-hidden="true"></i>
      </a>
    <?php else: ?>
      <span class="mm-page-btn mm-page-btn--nav is-disabled" aria-disabled="true" title="First page">
        <i class="fa-solid fa-angles-left" aria-hidden="true"></i>
      </span>
      <span class="mm-page-btn mm-page-btn--nav is-disabled" aria-disabled="true" title="Previous page">
        <i class="fa-solid fa-angle-left" aria-hidden="true"></i>
      </span>
    <?php endif; ?>

    <div class="mm-pagination__pages">
      <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
        <?php if ($p === $currentPage): ?>
          <span class="mm-page-btn is-active" aria-current="page"><?= $p ?></span>
        <?php else: ?>
          <a class="mm-page-btn" href="<?= htmlspecialchars($buildPageUrl($p)) ?>"><?= $p ?></a>
        <?php endif; ?>
      <?php endfor; ?>
    </div>

    <?php if ($currentPage < $totalPages): ?>
      <a class="mm-page-btn mm-page-btn--nav"
         href="<?= htmlspecialchars($buildPageUrl($currentPage + 1)) ?>"
         title="Next page" aria-label="Next page">
        <i class="fa-solid fa-angle-right" aria-hidden="true"></i>
      </a>
      <a class="mm-page-btn mm-page-btn--nav"
         href="<?= htmlspecialchars($buildPageUrl($totalPages)) ?>"
         title="Last page" aria-label="Last page">
        <i class="fa-solid fa-angles-right" aria-hidden="true"></i>
      </a>
    <?php else: ?>
      <span class="mm-page-btn mm-page-btn--nav is-disabled" aria-disabled="true" title="Next page">
        <i class="fa-solid fa-angle-right" aria-hidden="true"></i>
      </span>
      <span class="mm-page-btn mm-page-btn--nav is-disabled" aria-disabled="true" title="Last page">
        <i class="fa-solid fa-angles-right" aria-hidden="true"></i>
      </span>
    <?php endif; ?>
  </nav>
</div>
