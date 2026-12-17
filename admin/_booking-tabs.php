<?php
/**
 * Shared page head + tab bar for the merged booking setup pages:
 * Tipe Booking (services.php), Layanan (booking-services.php),
 * Form Booking (form-fields.php), Embed Booking (embed.php).
 *
 * Expects: $bookingTab, optional $bookingSelectedId, optional $bookingActionHtml.
 */
$__btTab = (string)($bookingTab ?? 'tipe');
$__btSel = (int)($bookingSelectedId ?? 0);
$__btTabs = [
    'tipe' => ['label' => 'Tipe Booking', 'icon' => 'calendar', 'href' => 'services.php'],
    'layanan' => ['label' => 'Layanan', 'icon' => 'list', 'href' => 'booking-services.php' . ($__btSel > 0 ? '?book=' . $__btSel : '')],
    'form' => ['label' => 'Form Booking', 'icon' => 'edit', 'href' => 'form-fields.php' . ($__btSel > 0 ? '?service_id=' . $__btSel : '')],
    'embed' => ['label' => 'Embed Booking', 'icon' => 'code', 'href' => 'embed.php' . ($__btSel > 0 ? '?book=' . $__btSel . '#embed-' . $__btSel : '')],
];
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Tipe Booking</h2>
    <p class="sub">Kelola tipe booking, layanan, formulir, dan kode embed booking dalam satu halaman.</p>
  </div>
  <div class="page-head__actions"><?= $bookingActionHtml ?? '' ?></div>
</div>
<nav class="booking-tabs" aria-label="Pengaturan tipe booking">
  <?php foreach ($__btTabs as $__btKey => $__btItem): ?>
    <a class="<?= $__btTab === $__btKey ? 'is-active' : '' ?>" href="<?= h($__btItem['href']) ?>"<?= $__btTab === $__btKey ? ' aria-current="page"' : '' ?>>
      <?= adminActionIcon($__btItem['icon']) ?>
      <span><?= h($__btItem['label']) ?></span>
    </a>
  <?php endforeach; ?>
</nav>
