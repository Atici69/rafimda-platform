<?php
if (!defined('IN_ADMIN')) { exit; }

$sonuc = '';
$sonucType = 'success';
$counts = [
    'products' => (int) DB::getValue('SELECT COUNT(*) FROM products'),
    'brands' => (int) DB::getValue('SELECT COUNT(*) FROM brands'),
    'categories' => max(0, (int) DB::getValue('SELECT COUNT(*) FROM categories') - (Category::getRootId() > 0 ? 1 : 0)),
];

if (Tools::isSubmit('cleanupCatalog')) {
    $token = (string) Tools::getValue('token');
    $action = (string) Tools::getValue('cleanupCatalog');
    if (!hash_equals((string) $adminToken, $token)) {
        $sonuc = 'Güvenlik doğrulaması başarısız. İşlem yapılmadı.';
        $sonucType = 'danger';
    } else {
        try {
            Lang::ensureSchema();
            if ($action === 'products') {
                $ids = DB::execute('SELECT id_product FROM products ORDER BY id_product DESC');
                if (!is_array($ids)) { throw new RuntimeException('Ürün listesi okunamadı; silme yapılmadı.'); }
                $deleted = 0;
                foreach ($ids as $row) {
                    $id = (int) ($row['id_product'] ?? 0);
                    if ($id < 1) { continue; }
                    $result = Product::deleteById($id);
                    if (empty($result['success'])) {
                        throw new RuntimeException('Ürün #' . $id . ' silinemedi. İşlem durduruldu.');
                    }
                    DB::execute('DELETE FROM product_category WHERE id_product = ?', [$id]);
                    DB::execute('DELETE FROM product_lang WHERE id_product = ?', [$id]);
                    if ((int) DB::getValue('SELECT COUNT(*) FROM products WHERE id_product = ?', [$id]) !== 0) {
                        throw new RuntimeException('Ürün #' . $id . ' veritabanından kaldırılamadı.');
                    }
                    $deleted++;
                }
                if ((int) DB::getValue('SELECT COUNT(*) FROM products') !== 0) { throw new RuntimeException('Bazı ürün kayıtları kaldı; sonuç doğrulanamadı.'); }
                $sonuc = $deleted . ' ürün ve Product sınıfının yönettiği ürün görselleri/varyasyonları silindi.';
            } elseif ($action === 'brands') {
                $used = (int) DB::getValue('SELECT COUNT(*) FROM products WHERE id_brand > 0');
                if ($used > 0) {
                    throw new RuntimeException($used . ' ürün hâlâ markalara bağlı. Önce ürünleri silin; ürünleri koruyarak marka kayıtlarını silmek ürün kataloğunu bozabilir.');
                }
                DB::execute('DELETE FROM brand_lang');
                DB::execute('DELETE FROM brands');
                if ((int) DB::getValue('SELECT COUNT(*) FROM brands') !== 0) { throw new RuntimeException('Marka kayıtlarının tamamı silinemedi.'); }
                $sonuc = 'Tüm marka ve marka çeviri kayıtları silindi.';
            } elseif ($action === 'categories') {
                $used = (int) DB::getValue('SELECT COUNT(*) FROM products WHERE id_category > 0');
                if ($used > 0) {
                    throw new RuntimeException($used . ' ürün hâlâ kategorilere bağlı. Önce ürünleri silin; ürünleri koruyarak kategorileri silmek ürün kataloğunu bozabilir.');
                }
                $rootId = Category::getRootId();
                if ($rootId < 1) {
                    throw new RuntimeException('Ana kategori bulunamadı; güvenli silme yapılamadı.');
                }
                $rows = DB::execute('SELECT id_category FROM categories WHERE id_category <> ?', [$rootId]) ?: [];
                foreach ($rows as $row) {
                    Category::deleteImage((int) $row['id_category']);
                }
                DB::execute('DELETE FROM category_lang WHERE id_category <> ?', [$rootId]);
                DB::execute('DELETE FROM categories WHERE id_category <> ?', [$rootId]);
                if ((int) DB::getValue('SELECT COUNT(*) FROM categories WHERE id_category <> ?', [$rootId]) !== 0) { throw new RuntimeException('Bazı kategori kayıtları kaldı; işlem doğrulanamadı.'); }
                $sonuc = count($rows) . ' kategori ve kategori çeviri kayıtları silindi. Ana kategori korundu.';
            } else {
                throw new RuntimeException('Geçersiz işlem.');
            }
            $counts = [
                'products' => (int) DB::getValue('SELECT COUNT(*) FROM products'),
                'brands' => (int) DB::getValue('SELECT COUNT(*) FROM brands'),
                'categories' => max(0, (int) DB::getValue('SELECT COUNT(*) FROM categories') - (Category::getRootId() > 0 ? 1 : 0)),
            ];
        } catch (Throwable $e) {
            $sonuc = $e->getMessage();
            $sonucType = 'danger';
        }
    }
}

$smarty->assign([
    'cleanupCounts' => $counts,
    'cleanupMessage' => $sonuc,
    'cleanupMessageType' => $sonucType,
]);
AdminPage::add('catalog-cleanup', 'Demo Katalog Temizliği');
