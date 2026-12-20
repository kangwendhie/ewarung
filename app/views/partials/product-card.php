<?php
/** @var array $p */
$disc = discount_percent($p);
$img = product_image($p);
?>
<a class="product-card" href="<?= url('product.php?slug=' . urlencode($p['slug'])) ?>">
  <div class="pc-thumb" style="background:<?= e(product_tint($p)) ?>">
    <?php if ($img): ?>
      <img src="<?= e($img) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
    <?php else: ?>
      <span class="pc-emoji" aria-hidden="true"><?= e($p['emoji'] ?: ($p['category_icon'] ?? '🛒')) ?></span>
    <?php endif; ?>
    <?php if ($disc > 0): ?><span class="pc-discount">-<?= $disc ?>%</span><?php endif; ?>
    <?php if ((int) $p['stock'] <= 0): ?><span class="pc-soldout">Habis</span><?php endif; ?>
  </div>
  <div class="pc-body">
    <div class="pc-name"><?php if ((int) $p['sold'] >= 1000): ?><span class="tag-star">Star+</span><?php endif; ?><?= e($p['name']) ?></div>
    <div class="pc-tags">
      <?php if ($disc > 0): ?><span class="tag-outline">Diskon <?= $disc ?>%</span><?php endif; ?>
      <span class="tag-outline tag-green">Bisa QRIS</span>
    </div>
    <div class="pc-bottom">
      <span class="pc-price"><?= rupiah($p['price']) ?></span>
      <span class="pc-sold"><?= icon('star', 11) ?><?= e(number_format((float) $p['rating'], 1)) ?> · <?= short_number((int) $p['sold']) ?> terjual</span>
    </div>
  </div>
</a>
