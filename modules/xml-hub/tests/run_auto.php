<?php
// XML Hub otomatik aktarım testleri: biçim tanıma, alan eşleştirme, kategori/marka çözümleme, tek adımda içe aktarma.
require __DIR__ . '/bootstrap.php';
$pass = 0; $fail = 0;
function ok(bool $c, string $n): void { global $pass, $fail; if ($c) { $pass++; echo "  ✓ $n\n"; } else { $fail++; echo "  ✗ $n\n"; } }
function section(string $t): void { echo "\n== $t ==\n"; }
$fx = __DIR__ . '/fixtures/auto/';
$rows = function (string $file) use ($fx): array {
	$ip = XhXml::detectItemPath($fx . $file);
	$s = XhXml::sample($fx . $file, (string) $ip, 10);
	$m = XhMapper::sanitizeMapping(XhAuto::mapping($s));
	$out = [];
	foreach ($s as $it) { $out[] = XhMapper::apply($it, $m, array_merge(XhRepo::DEFAULT_OPTIONS, ['default_brand' => 1, 'default_category' => 1]), null); }
	return [$m, $out, $s];
};

section('Biçim tanıma ve alan eşleştirme (elle işlem yok)');
foreach (['bayi.xml' => 'Bayi/tedarikçi', 'generic.xml' => 'Genel İngilizce', 'google.xml' => 'Google Merchant (g:)', 'ideasoft.xml' => 'İdeasoft', 'ticimax.xml' => 'Ticimax / T-Soft'] as $f => $label) {
	[$m, $r, $s] = $rows($f);
	ok(XhAuto::missing($m, $s) === '', "$label: ad ve fiyat bulundu");
	ok(count(array_filter($r, fn($x) => $x['errors'] === [])) === count($r), "$label: tüm satırlar hatasız");
	ok(count(array_filter($r, fn($x) => $x['images'] !== [])) === count($r), "$label: görseller bulundu");
	ok(count(array_filter($r, fn($x) => $x['category_text'] !== '')) === count($r), "$label: kategori metni bulundu");
	ok(count(array_filter($r, fn($x) => $x['sku'] !== '' || $x['barcode'] !== '')) === count($r), "$label: ürün kimliği (SKU/barkod) bulundu");
}
[$m, $r] = $rows('bayi.xml');
ok($r[0]['price'] == 84.5 && $r[0]['stock'] == 150 && count($r[0]['images']) === 2 && $r[0]['category_text'] === 'Ev Yaşam > Ev Kokuları', 'bayi: Image1+Image2 ve ana+alt kategori birleştirilir');
[$m, $r] = $rows('google.xml');
ok($r[0]['price'] == 1999 && $r[0]['old_price'] == 2499 && $r[0]['stock'] == XhAuto::AVAILABLE_STOCK && $r[1]['stock'] == 0, 'google: "2499.00 TRY", sale_price ve in/out of stock çözülür');
[$m, $r] = $rows('ideasoft.xml');
ok($r[0]['price'] == 899.9 && $r[0]['category_text'] === 'Ev & Yaşam > Mutfak > Termos' && count($r[0]['images']) === 2, 'ideasoft: price1, picture1Path/picture2Path, main+category+subCategory');
[$m, $r] = $rows('ticimax.xml');
ok($r[0]['price'] == 149.9 && $r[0]['old_price'] == 199.9 && count($r[0]['variants']) === 2 && $r[0]['variants'][1]['option1_value'] === 'L' && $r[0]['stock'] == 8, 'ticimax: fiyat/stok seçeneklerden, Beden M/L varyantları');
ok($r[0]['sku'] === '101' && $r[1]['sku'] === 'KL-102', 'ticimax: çok seçenekli üründe ürün kimliği, tek seçenekte stok kodu');
[$m, $r] = $rows('generic.xml');
ok($r[0]['price'] == 2499 && $r[0]['vat'] == 20, 'genel: "2.499,00" ve tax 0.20 → %20');

section('KDV ekleme ve kâr oranı');
[$m, , $s] = $rows('bayi.xml');
$row = XhMapper::apply($s[0], $m, array_merge(XhRepo::DEFAULT_OPTIONS, ['default_brand' => 1, 'default_category' => 1, 'add_vat' => 1, 'price_markup_percent' => 40]), null);
ok(abs($row['price'] - round(84.5 * 1.2 * 1.4, 2)) < 0.01, 'KDV hariç fiyat: +%20 KDV ve +%40 kâr → ' . $row['price']);

section('Kategori ve marka otomatik çözümleme');
xh_fresh_db();
$GLOBALS['db']->exec('ALTER TABLE categories ADD COLUMN id_parent INT DEFAULT 0');
$cats = [[10, 'Elektronik', 0], [11, 'Telefon Aksesuarları', 10], [12, 'Telefon Kılıfı', 11], [13, 'Powerbank', 11], [14, 'Giyilebilir Teknoloji', 10], [15, 'Akıllı Saat', 14], [16, 'Kulaklık', 10],
	[20, 'Ev & Yaşam', 0], [21, 'Ev Kokuları', 20], [22, 'Mutfak', 20], [23, 'Termos', 22], [30, 'Erkek', 1], [31, 'Tişört', 30], [50, 'Kadın', 1], [51, 'Tişört', 50],
	[40, 'Spor & Outdoor', 0], [41, 'Yoga', 40], [42, 'Spor Ayakkabı', 2]];
foreach ($cats as $c) { DB::execute('INSERT INTO categories (id_category, category_name, id_parent, active) VALUES (?,?,?,1)', $c); }
XhAuto::reset();
$exp = ['Elektronik > Telefon Kılıfı' => 12, 'Ev Yaşam > Ev Kokuları' => 21, 'Elektronik > Giyilebilir Teknoloji > Akıllı Saat' => 15, 'Elektronik > Telefon Aksesuarları > Powerbank' => 13,
	'Ayakkabı > Erkek > Spor Ayakkabı' => 42, 'Ev & Yaşam > Mutfak > Kupa' => 22, 'Giyim/Erkek/Tişört' => 31, 'Giyim/Kadın/Tişört' => 51, 'Spor > Fitness > Yoga' => 41, 'Elektronik/Ses/Kulaklıklar' => 16, 'KULAKLIK' => 16];
foreach ($exp as $t => $id) { ok(XhAuto::matchCategory($t) === $id, "\"$t\" → #$id (" . XhAuto::matchCategory($t) . ')'); }
ok(XhAuto::guessCategory('Şeffaf Silikon Telefon Kılıfı iPhone 15') === 12, 'ürün adından kategori: "...Telefon Kılıfı..." → #12');
ok(XhAuto::resolve('category', 'Bahçe > Sulama Hortumu', false) === 0, 'önizlemede bilinmeyen kategori için kayıt oluşturulmaz');
$before = (int) DB::getValue('SELECT COUNT(*) FROM categories');
$other = XhAuto::resolve('category', 'Bahçe > Sulama Hortumu', true);
ok($other > 0 && DB::getValue('SELECT category_name FROM categories WHERE id_category = ?', [$other]) === 'Diğer Ürünler' && (int) DB::getValue('SELECT COUNT(*) FROM categories') === $before + 1, 'eşleşmeyen kategori → "Diğer Ürünler" (bir kez oluşturulur)');
ok(XhAuto::resolve('category', 'Bilinmeyen > Başka', true) === $other, '"Diğer Ürünler" tekrar oluşturulmaz');
$b = XhAuto::resolve('brand', 'Yeni Marka A.Ş.', true);
ok($b > 0 && DB::getValue('SELECT brand_name FROM brands WHERE id_brand = ?', [$b]) === 'Yeni Marka A.Ş.', 'bilinmeyen marka oluşturulur');
ok(XhAuto::resolve('brand', 'markaa', true) === 1, 'marka adı büyük/küçük harf duyarsız eşleşir (yeni marka açılmaz)');

section('Tek adımda içe aktarma (dosya)');
$tmp = sys_get_temp_dir() . '/xh_auto_' . getmypid() . '.xml';
copy($fx . 'bayi.xml', $tmp);
XhHttp::$transport = fn(array $req): array => (($req['sink'])('IMGDATA') ?? true) ? ['status' => 200, 'location' => '', 'error' => ''] : ['status' => 200, 'location' => '', 'error' => ''];
XhUrlGuard::$resolver = fn(string $h): array => ['93.184.216.34'];
$r = XhAuto::start(0, '', ['name' => 'bayi.xml', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)], '', [], 20);
ok($r['success'] && $r['id_connection'] > 0 && $r['id_run'] > 0, 'dosya yüklenince bağlantı + eşleştirme + içe aktarma tek adımda: ' . $r['message']);
$run = XhRepo::run($r['id_run'], 0);
ok($run && $run['status'] === 'done' && (int) $run['created'] === 2 && (int) $run['failed'] === 0, 'iki ürün de oluşturuldu, hata yok (durum: ' . ($run['status'] ?? '?') . ', oluşturulan: ' . ($run['created'] ?? '?') . ')');
$p1 = DB::getRowSafe('products', 'stock_code = ?', ['BZ-1001']);
$p2 = DB::getRowSafe('products', 'stock_code = ?', ['BZ-1002']);
ok($p1 && (int) $p1['id_category'] === 21 && (float) $p1['price'] === 84.5, 'ürün 1: "Ev Yaşam > Ev Kokuları" → Ev Kokuları (#21)');
ok($p2 && (int) $p2['id_category'] === 12, 'ürün 2: "Elektronik > Telefon Kılıfı" → Telefon Kılıfı (#12)');
ok($p1 && DB::getValue('SELECT brand_name FROM brands WHERE id_brand = ?', [(int) $p1['id_brand']]) === 'Bezos', 'yeni marka "Bezos" oluşturuldu ve atandı');
ok($p2 && DB::getValue('SELECT brand_name FROM brands WHERE id_brand = ?', [(int) $p2['id_brand']]) === 'Diğer', 'markasız ürün "Diğer" markasına yazıldı');
$conn = XhRepo::conn($r['id_connection'], 0);
ok($conn['status'] === 'active' && (string) $conn['item_path'] === 'Products/Product' && (XhRepo::mapping($conn)['fields']['price'] ?? '') === 'Price', 'bağlantı aktif, ürün yolu ve eşleştirme kaydedildi (sonradan düzenlenebilir)');
$r2 = XhAuto::start(0, '', ['name' => 'x', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)], '', [], 20);
$run2 = XhRepo::run($r2['id_run'], 0);
ok($r2['success'] && (int) $run2['created'] === 0 && (int) DB::getValue('SELECT COUNT(*) FROM products') === 2, 'aynı XML tekrar yüklenince ürünler çoğalmaz (SKU ile eşleşir)');

section('Satıcı: tek adımda içe aktarma ve izolasyon');
Settings::set('RAFIMDA_PRODUCT_MODERATION', '0');
DB::execute("INSERT INTO rafimda_vendors (owner_user_id, store_name, store_slug, status) VALUES (1,'A','a','active'),(2,'B','b','active')");
copy($fx . 'ticimax.xml', $tmp);
XhAuto::reset();
$rv = XhAuto::start(1, '', ['name' => 't.xml', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)], '', [], 20);
$runv = XhRepo::run($rv['id_run'], 1);
ok($rv['success'] && $runv && (int) $runv['created'] === 2 && (int) $runv['failed'] === 0, 'satıcı Ticimax XML\'i yükledi: 2 ürün oluştu (' . $rv['message'] . ')');
$vp = DB::execute('SELECT p.* FROM products p INNER JOIN rafimda_vendor_products vp ON vp.id_product = p.id_product WHERE vp.id_vendor = 1') ?: [];
ok(count($vp) === 2, 'ürünler satıcıya bağlandı');
$ts = array_values(array_filter($vp, fn($x) => $x['product_name'] === 'Erkek Basic Tişört'))[0] ?? null;
ok($ts && (int) $ts['id_category'] === 31 && (int) DB::getValue('SELECT COUNT(*) FROM product_variations WHERE id_product = ?', [(int) $ts['id_product']]) === 2, 'tişört "Giyim/Erkek/Tişört" → Erkek > Tişört (#31), 2 beden varyantı');
ok(XhRepo::conn($rv['id_connection'], 2) === null && XhRepo::conn($rv['id_connection'], 1) !== null, 'B satıcısı A\'nın bağlantısını göremez');
ok(!XhAuto::hasOpenRun(1), 'açık işlem kalmadı');

section('Hatalı girişler anlaşılır mesaj verir');
ok(!XhAuto::start(0, '', null)['success'] && strpos(XhAuto::start(0, '', null)['message'], 'yapıştırın') !== false, 'boş giriş');
file_put_contents($tmp, 'bu bir xml değil');
$bad = XhAuto::start(0, '', ['name' => 'x', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 16]);
ok(!$bad['success'] && strpos($bad['message'], 'geçerli bir XML değil') !== false, 'XML olmayan dosya reddedilir');
file_put_contents($tmp, '<?xml version="1.0"?><a><b><c>1</c><d>2</d></b><b><c>3</c><d>4</d></b></a>');
$bad = XhAuto::start(0, '', ['name' => 'x', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 80]);
ok(!$bad['success'] && strpos($bad['message'], 'tanınamadı') !== false, 'ad/fiyat olmayan XML: neyin eksik olduğu söylenir');
ok(!XhAuto::start(0, 'http://127.0.0.1/feed.xml', null)['success'], 'özel ağ adresi (SSRF) yine engellenir');
@unlink($tmp);

echo "\n==== SONUÇ: $pass geçti, $fail başarısız ====\n";
exit($fail ? 1 : 0);
