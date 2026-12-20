<?php
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\Database;

Auth::requireAdmin();

$id = (int) ($_GET['id'] ?? 0);
$product = $id ? Database::one('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($id && !$product) {
    http_response_code(404);
    exit('Produk tidak ditemukan.');
}
$categories = Database::all('SELECT id, name, icon FROM categories ORDER BY sort_order, name');
$errors = [];

/** Simpan gambar upload dengan aman: validasi MIME asli, ukuran, dan re-encode via GD. */
function save_upload(array $file): string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload gagal (kode ' . $file['error'] . ').');
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('Ukuran gambar maksimal 2 MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($file['tmp_name'])) {
        throw new RuntimeException('Format gambar harus JPG, PNG, atau WEBP.');
    }
    $name = date('Ym') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = PUBLIC_PATH . '/uploads/' . $name;

    if (function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if (!$img) {
            throw new RuntimeException('Gambar tidak dapat dibaca.');
        }
        // Perkecil ke maks 1000px agar halaman tetap ringan.
        $w = imagesx($img);
        $h = imagesy($img);
        $max = 1000;
        if ($w > $max || $h > $max) {
            $r = min($max / $w, $max / $h);
            $resized = imagescale($img, (int) round($w * $r), (int) round($h * $r));
            imagedestroy($img);
            $img = $resized;
        }
        $ok = match ($ext) {
            'jpg'  => imagejpeg($img, $dest, 85),
            'png'  => (imagesavealpha($img, true) && imagepng($img, $dest, 8)),
            'webp' => imagewebp($img, $dest, 85),
        };
        imagedestroy($img);
        if (!$ok) {
            throw new RuntimeException('Gagal menyimpan gambar.');
        }
    } elseif (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Gagal menyimpan gambar.');
    }
    return $name;
}

if (is_post()) {
    verify_csrf();
    $data = [
        'name'           => trim((string) input('name')),
        'category_id'    => (int) input('category_id') ?: null,
        'description'    => trim((string) input('description')),
        'price'          => (int) preg_replace('/\D/', '', (string) input('price')),
        'original_price' => (int) preg_replace('/\D/', '', (string) input('original_price')) ?: null,
        'stock'          => max(0, (int) input('stock')),
        'unit'           => trim((string) input('unit')) ?: 'pcs',
        'emoji'          => mb_substr(trim((string) input('emoji')), 0, 8) ?: null,
        'is_active'      => input('is_active') ? 1 : 0,
    ];
    $slug = slugify((string) (input('slug') ?: $data['name']));

    if (mb_strlen($data['name']) < 3) $errors[] = 'Nama produk minimal 3 karakter.';
    if ($data['price'] < 100) $errors[] = 'Harga minimal Rp100.';
    if ($data['original_price'] !== null && $data['original_price'] <= $data['price']) $data['original_price'] = null;
    if (Database::value('SELECT 1 FROM products WHERE slug = ? AND id <> ?', [$slug, $id])) {
        $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    }

    $image = $product['image'] ?? null;
    if (!$errors && !empty($_FILES['image']['name'])) {
        try {
            $newImage = save_upload($_FILES['image']);
            if ($image && is_file(PUBLIC_PATH . '/uploads/' . basename($image))) {
                @unlink(PUBLIC_PATH . '/uploads/' . basename($image));
            }
            $image = $newImage;
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }
    if (!$errors && input('remove_image') && $image) {
        @unlink(PUBLIC_PATH . '/uploads/' . basename($image));
        $image = null;
    }

    if (!$errors) {
        $params = [$data['category_id'], $data['name'], $slug, $data['description'], $data['price'], $data['original_price'], $data['stock'], $data['unit'], $data['emoji'], $image, $data['is_active']];
        if ($product) {
            Database::exec(
                'UPDATE products SET category_id=?, name=?, slug=?, description=?, price=?, original_price=?, stock=?, unit=?, emoji=?, image=?, is_active=? WHERE id=?',
                array_merge($params, [$id])
            );
            flash('success', 'Produk diperbarui.');
        } else {
            Database::insert(
                'INSERT INTO products (category_id, name, slug, description, price, original_price, stock, unit, emoji, image, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                $params
            );
            flash('success', 'Produk ditambahkan.');
        }
        redirect('admin/products.php');
    }
    $product = array_merge($product ?? [], $data, ['slug' => $slug, 'image' => $image]);
}

$v = fn (string $k, $d = '') => e($product[$k] ?? $d);
render('admin/header', ['title' => $id ? 'Edit Produk' : 'Tambah Produk', 'active' => 'products']);
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="adm-grid-2">
  <?= csrf_field() ?>
  <div class="panel" style="margin-top:0">
    <div class="panel-head"><h2>Informasi Produk</h2></div>
    <div class="panel-body">
      <div class="form-group"><label>Nama Produk *</label><input class="input" name="name" required maxlength="150" value="<?= $v('name') ?>"></div>
      <div class="form-row">
        <div class="form-group"><label>Kategori</label>
          <select class="input" name="category_id">
            <option value="">— Tanpa kategori —</option>
            <?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>" <?= (int) ($product['category_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['icon'] . ' ' . $c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group"><label>Slug URL</label><input class="input" name="slug" value="<?= $v('slug') ?>" placeholder="otomatis dari nama"></div>
      </div>
      <div class="form-group"><label>Deskripsi</label><textarea class="input" name="description" rows="6"><?= $v('description') ?></textarea></div>
      <div class="form-row">
        <div class="form-group"><label>Harga Jual (Rp) *</label><input class="input" name="price" inputmode="numeric" required value="<?= $v('price') ?>"></div>
        <div class="form-group"><label>Harga Coret (Rp)</label><input class="input" name="original_price" inputmode="numeric" value="<?= $v('original_price') ?>"><div class="help">Isi bila ada diskon. Harus lebih besar dari harga jual.</div></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Stok *</label><input class="input" type="number" name="stock" min="0" required value="<?= $v('stock', '0') ?>"></div>
        <div class="form-group"><label>Satuan</label><input class="input" name="unit" value="<?= $v('unit', 'pcs') ?>" placeholder="pcs, kg, pack, dus"></div>
      </div>
    </div>
  </div>
  <div>
    <div class="panel" style="margin-top:0">
      <div class="panel-head"><h2>Foto Produk</h2></div>
      <div class="panel-body">
        <div class="img-preview" id="img-preview"><?php if (!empty($product['image'])): ?><img src="<?= e(product_image($product)) ?>" alt=""><?php else: ?><?= $v('emoji', '📦') ?><?php endif; ?></div>
        <div class="form-group mt-2"><input type="file" name="image" accept="image/jpeg,image/png,image/webp" id="img-input"><div class="help">JPG/PNG/WEBP, maks 2 MB. Rasio 1:1 disarankan.</div></div>
        <?php if (!empty($product['image'])): ?><label class="switch small"><input type="checkbox" name="remove_image" value="1"> Hapus foto</label><?php endif; ?>
        <div class="form-group mt-2"><label>Emoji (dipakai bila tanpa foto)</label><input class="input" name="emoji" value="<?= $v('emoji') ?>" maxlength="8" style="width:100px;font-size:20px"></div>
      </div>
    </div>
    <div class="panel">
      <div class="panel-body">
        <label class="switch"><input type="checkbox" name="is_active" value="1" <?= ($product['is_active'] ?? 1) ? 'checked' : '' ?>> Tampilkan di toko</label>
        <div class="flex mt-2"><button class="btn btn-primary">Simpan</button><a class="btn btn-ghost" href="<?= url('admin/products.php') ?>">Batal</a></div>
      </div>
    </div>
  </div>
</form>
<script>
document.getElementById('img-input').addEventListener('change', function () {
  const f = this.files[0]; if (!f) return;
  const img = new Image(); img.src = URL.createObjectURL(f);
  const box = document.getElementById('img-preview'); box.innerHTML = ''; box.appendChild(img);
});
</script>
<?php render('admin/footer');
