<?php
if (!defined('IN_ADMIN')) { exit; }

$sonuc = '';
$sonucType = 'success';

/** A failed count query must never be mistaken for an empty table. */
$countRows = static function (string $sql, array $params = []): int {
    $value = DB::getValue($sql, $params);
    if ($value === false) {
        throw new RuntimeException('Veritabanı kontrolü başarısız. İşlem güvenlik için durduruldu.');
    }
    return (int) $value;
};

Lang::ensureSchema();

$hasTable = static function (string $table): bool {
    $rows = DB::execute('SHOW TABLES LIKE ?', [$table]);
    if (!is_array($rows)) {
        throw new RuntimeException('Veritabanı tablo kontrolü başarısız: ' . $table);
    }
    return count($rows) > 0;
};

$rootId = Category::getRootId();
$counts = [
    'products' => $countRows('SELECT COUNT(*) FROM products'),
    'brands' => $countRows('SELECT COUNT(*) FROM brands'),
    'categories' => max(0, $countRows('SELECT COUNT(*) FROM categories') - ($rootId > 0 ? 1 : 0)),
];

if (Tools::isSubmit('cleanupCatalog')) {
    $token = (string) Tools::getValue('token');
    $action = (string) Tools::getValue('cleanupCatalog');

    if (!hash_equals((string) $adminToken, $token)) {
        $sonuc = 'Güvenlik doğrulaması başarısız. İşlem yapılmadı.';
        $sonucType = 'danger';
    } else {
        try {
            if ($action === 'products' || $action === 'all') {
                $ids = DB::execute('SELECT id_product FROM products ORDER BY id_product DESC');
                if (!is_array($ids)) {
                    throw new RuntimeException('Ürün listesi okunamadı; silme yapılmadı.');
                }

                $deleted = 0;
                foreach ($ids as $row) {
                    $id = (int) ($row['id_product'] ?? 0);
                    if ($id < 1) {
                        continue;
                    }

                    // Existing model removes product images, variations, options,
                    // language rows and the product record.
                    $result = Product::deleteById($id);
                    if (empty($result['success'])) {
                        throw new RuntimeException('Ürün #' . $id . ' silinemedi. İşlem durduruldu.');
                    }

                    // The model does not own this many-to-many relation.
                    if (DB::execute('DELETE FROM product_category WHERE id_product = ?', [$id]) === false) {
                        throw new RuntimeException('Ürün-kategori bağlantıları temizlenemedi.');
                    }

                    // Clear known catalog references that Product::deleteById does not own.
                    foreach (['favorites' => 'id_product', 'product_logs' => 'id_product', 'marketplace_questions' => 'id_product'] as $table => $column) {
                        if ($hasTable($table) && DB::execute('DELETE FROM `' . $table . '` WHERE `' . $column . '` = ?', [$id]) === false) {
                            throw new RuntimeException($table . ' tablosundaki ürün bağlantıları temizlenemedi.');
                        }
                    }

                    if ($countRows('SELECT COUNT(*) FROM products WHERE id_product = ?', [$id]) !== 0
                        || $countRows('SELECT COUNT(*) FROM product_category WHERE id_product = ?', [$id]) !== 0
                        || $countRows('SELECT COUNT(*) FROM images WHERE id_product = ?', [$id]) !== 0
                        || $countRows('SELECT COUNT(*) FROM product_lang WHERE id_product = ?', [$id]) !== 0) {
                        throw new RuntimeException('Ürün #' . $id . ' kayıtları veya görsel/çeviri bağlantıları tamamen kaldırılamadı.');
                    }
                    $deleted++;
                }

                if ($countRows('SELECT COUNT(*) FROM products') !== 0
                    || $countRows('SELECT COUNT(*) FROM product_category') !== 0
                    || $countRows('SELECT COUNT(*) FROM images') !== 0
                    || $countRows('SELECT COUNT(*) FROM product_lang') !== 0) {
                    throw new RuntimeException('Ürün veya ürün-kategori kayıtları kaldı; sonuç doğrulanamadı.');
                }
                $sonuc = $deleted . ' ürün, ürün görselleri, varyasyonları, seçenekleri ve ürün-kategori bağlantıları silindi.';

                if ($action === 'all') {
                    // Once products are gone, clear all brand records and translations.
                    if ($countRows('SELECT COUNT(*) FROM products WHERE id_brand > 0') !== 0) {
                        throw new RuntimeException('Markalara bağlı ürün kaldı; marka temizliği durduruldu.');
                    }
                    if (DB::execute('DELETE FROM brand_lang') === false
                        || DB::execute('DELETE FROM brands') === false
                        || $countRows('SELECT COUNT(*) FROM brands') !== 0
                        || $countRows('SELECT COUNT(*) FROM brand_lang') !== 0) {
                        throw new RuntimeException('Marka kayıtları tamamen temizlenemedi.');
                    }

                    // Preserve the mandatory root category; remove all other categories.
                    if ($rootId < 1) {
                        throw new RuntimeException('Ana kategori bulunamadı; kategori temizliği durduruldu.');
                    }
                    $categoryRows = DB::execute(
                        'SELECT id_category FROM categories WHERE id_category <> ?',
                        [$rootId]
                    );
                    if (!is_array($categoryRows)) {
                        throw new RuntimeException('Kategori listesi okunamadı; kategori temizliği durduruldu.');
                    }
                    if (DB::execute('DELETE FROM category_lang WHERE id_category <> ?', [$rootId]) === false
                        || DB::execute('DELETE FROM categories WHERE id_category <> ?', [$rootId]) === false
                        || $countRows('SELECT COUNT(*) FROM categories WHERE id_category <> ?', [$rootId]) !== 0
                        || $countRows('SELECT COUNT(*) FROM category_lang WHERE id_category <> ?', [$rootId]) !== 0) {
                        throw new RuntimeException('Kategori kayıtları tamamen temizlenemedi.');
                    }
                    foreach ($categoryRows as $categoryRow) {
                        Category::deleteImage((int) ($categoryRow['id_category'] ?? 0));
                    }
                    $sonuc .= ' Tüm markalar ve kategoriler de silindi; ana kategori korundu.';

                    // This is a demo-site reset: remove transactional/demo customer data too.
                    // Keep configuration tables (customer_groups, payment/cargo settings),
                    // admin accounts, modules, theme files and shop settings untouched.
                    $demoTables = [
                        'order_detail',
                        'orders',
                        'marketplace_orders',
                        'contact_messages',
                        'user_notifications',
                        'user_addresses',
                        'favorites',
                        'coupons',
                        'users',
                    ];
                    foreach ($demoTables as $table) {
                        if ($hasTable($table) && DB::execute('DELETE FROM `' . $table . '`') === false) {
                            throw new RuntimeException($table . ' tablosundaki demo kayıtları silinemedi.');
                        }
                    }
                    foreach (['order_detail', 'orders', 'marketplace_orders', 'users'] as $table) {
                        if ($hasTable($table) && $countRows('SELECT COUNT(*) FROM `' . $table . '`') !== 0) {
                            throw new RuntimeException($table . ' tablosunda demo kayıtları kaldı; temizleme doğrulanamadı.');
                        }
                    }
                    $sonuc .= ' Demo siparişler, sipariş kalemleri, pazar yeri siparişleri, müşteri hesapları, adresler, bildirimler, favoriler, mesajlar ve kuponlar da silindi.';
                }
            } elseif ($action === 'brands') {
                $used = $countRows('SELECT COUNT(*) FROM products WHERE id_brand > 0');
                if ($used > 0) {
                    throw new RuntimeException($used . ' ürün hâlâ markalara bağlı. Önce ürünleri silin; ürünleri koruyarak markaları silmek katalog bağlantılarını bozar.');
                }

                if (DB::execute('DELETE FROM brand_lang') === false
                    || DB::execute('DELETE FROM brands') === false) {
                    throw new RuntimeException('Marka kayıtları silinemedi.');
                }
                if ($countRows('SELECT COUNT(*) FROM brands') !== 0
                    || $countRows('SELECT COUNT(*) FROM brand_lang') !== 0) {
                    throw new RuntimeException('Marka kayıtlarının tamamı silinemedi.');
                }
                $sonuc = 'Tüm marka ve marka çeviri kayıtları silindi.';
            } elseif ($action === 'categories') {
                $used = $countRows('SELECT COUNT(*) FROM products WHERE id_category > 0');
                $linked = $countRows('SELECT COUNT(*) FROM product_category');
                if ($used > 0 || $linked > 0) {
                    throw new RuntimeException('Ürün-kategori bağlantısı bulunan kayıtlar var. Önce ürünleri silin; kategoriler güvenlik için korunuyor.');
                }

                if ($rootId < 1) {
                    throw new RuntimeException('Ana kategori bulunamadı; güvenli silme yapılamadı.');
                }

                $rows = DB::execute(
                    'SELECT id_category FROM categories WHERE id_category <> ?',
                    [$rootId]
                );
                if (!is_array($rows)) {
                    throw new RuntimeException('Kategori listesi okunamadı; silme yapılmadı.');
                }

                if (DB::execute('DELETE FROM category_lang WHERE id_category <> ?', [$rootId]) === false
                    || DB::execute('DELETE FROM categories WHERE id_category <> ?', [$rootId]) === false) {
                    throw new RuntimeException('Kategori kayıtları silinemedi.');
                }

                if ($countRows('SELECT COUNT(*) FROM categories WHERE id_category <> ?', [$rootId]) !== 0
                    || $countRows('SELECT COUNT(*) FROM category_lang WHERE id_category <> ?', [$rootId]) !== 0) {
                    throw new RuntimeException('Bazı kategori kayıtları kaldı; işlem doğrulanamadı.');
                }

                // Remove only the images belonging to categories that were actually deleted.
                foreach ($rows as $row) {
                    Category::deleteImage((int) ($row['id_category'] ?? 0));
                }
                $sonuc = count($rows) . ' kategori ve kategori çeviri kayıtları silindi. Ana kategori korundu.';
            } else {
                throw new RuntimeException('Geçersiz işlem.');
            }

            $rootId = Category::getRootId();
            $counts = [
                'products' => $countRows('SELECT COUNT(*) FROM products'),
                'brands' => $countRows('SELECT COUNT(*) FROM brands'),
                'categories' => max(0, $countRows('SELECT COUNT(*) FROM categories') - ($rootId > 0 ? 1 : 0)),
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
