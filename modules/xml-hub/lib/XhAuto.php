<?php

/**
 * Tam otomatik XML aktarımı: satıcı (veya yönetici) yalnızca XML adresini yapıştırır ya da dosyayı yükler.
 *
 *  1) Kaynak güvenle alınır ve doğrulanır (XhHttp / XhXml — SSRF/XXE korumaları aynen geçerli).
 *  2) Ürün düğümü otomatik bulunur (XhXml::detectItemPath).
 *  3) Alanlar otomatik eşlenir: alan ADLARI (Türkçe/İngilizce eş anlamlılar, içerme eşleşmesi) + alan DEĞERLERİ
 *     (URL → görsel, sayı → fiyat/stok...) birlikte değerlendirilir. Ticimax, T-Soft, İdeasoft, Google Merchant,
 *     tedarikçi/bayi XML'leri gibi yaygın biçimler elle eşleştirme gerekmeden tanınır.
 *  4) Marka/kategori otomatik çözülür: önce birebir ad, sonra benzerlik (kategori yolu: yaprak → üst), sonra ürün adındaki
 *     kategori adı; hiçbiri tutmazsa ürün "Diğer Ürünler" kategorisine alınır (ürün KAYBOLMAZ, sonradan düzeltilebilir).
 *     Bulunamayan marka oluşturulur; markasız ürün "Diğer" markasına yazılır.
 *  5) İçe aktarma kuyruğa alınır ve hemen işlenmeye başlar; kalan kısım sayfa açıkken ve cron ile devam eder.
 *
 * Elle eşleştirme ekranları kaldırılmadı: otomatik tanıma yanlışsa gelişmiş ayarlardan düzeltilebilir.
 */
class XhAuto
{
	public const FALLBACK_CATEGORY = 'Diğer Ürünler';
	public const FALLBACK_BRAND = 'Diğer';
	/** Stok yalnızca "var/yok" olarak verildiğinde (ör. Google "in stock") varsayılan adet. */
	public const AVAILABLE_STOCK = 10;

	/** @var array<int,array{name:string,parent:int,norm:string,words:list<string>}>|null */
	private static ?array $cats = null;
	/** @var array<string,int> */
	private static array $cache = [];
	/** Kategori tahmininde kullanılan, işlenmekte olan ürünün adı (XhImporter tarafından ayarlanır). */
	public static string $productName = '';

	public static function reset(): void
	{
		self::$cats = null;
		self::$cache = [];
		self::$productName = '';
	}

	// ------------------------------------------------------------------ yardımcılar

	public static function norm(string $s): string
	{
		$s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c', 'Â' => 'a', 'â' => 'a', 'Î' => 'i', 'î' => 'i', 'Û' => 'u', 'û' => 'u']);

		return strtolower($s);
	}

	/** Anahtarın yaprak adı, yalnızca harf/rakam ("UrunSecenek/Secenek@Tanim" → "secenektanim"). */
	private static function keyNorm(string $k): string
	{
		$leaf = preg_replace('#^.*/#', '', $k) ?? $k;

		return preg_replace('/[^a-z0-9]/', '', self::norm($leaf)) ?? '';
	}

	/** Metni kelimelere böler (eşleştirme için; 2 harften kısa kelimeler ve bağlaçlar atılır). @return list<string> */
	public static function words(string $s): array
	{
		$s = preg_replace('/[^a-z0-9]+/', ' ', self::norm(html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? '';
		$out = [];

		foreach (explode(' ', $s) as $w) {
			if (strlen($w) >= 2 && !in_array($w, ['ve', 'ile', 'and', 'the', 'for', 'icin', 'diger', 'other', 'tum', 'all'], true)) {
				$out[] = self::stem($w);
			}
		}

		return $out;
	}

	/** Çok basit Türkçe/İngilizce çoğul eki temizleme: "kulakliklar" → "kulaklik", "shoes" → "shoe". */
	private static function stem(string $w): string
	{
		if (strlen($w) > 5 && preg_match('/(lar|ler)$/', $w)) {
			return substr($w, 0, -3);
		}

		if (strlen($w) > 4 && substr($w, -1) === 's' && substr($w, -2) !== 'ss') {
			return substr($w, 0, -1);
		}

		return $w;
	}

	private static function isUrl($v): bool
	{
		return is_string($v) && preg_match('#^\s*https?://\S+#i', $v) === 1;
	}

	private static function isNumeric($v): bool
	{
		return !is_array($v) && XhMapper::parseNumber((string) $v) !== null && preg_match('/[a-z]{4,}/i', (string) $v) !== 1;
	}

	// ------------------------------------------------------------------ 1) alan eşleştirme

	/**
	 * Örnek ürünlerden eksiksiz bir eşleştirme üretir (XhMapper::suggest + ad/değer sezgileri).
	 *
	 * @param list<array<string,mixed>> $samples XhXml::sample çıktısı
	 * @return array{fields:array<string,string>, variant_source:string, variant_fields:array<string,string>, category_map:array, brand_map:array}
	 */
	public static function mapping(array $samples): array
	{
		// Örneklerdeki tüm anahtarlar; her anahtar için ilk DOLU değer
		$merged = [];

		foreach (array_slice($samples, 0, 25) as $s) {
			if (!is_array($s)) {
				continue;
			}

			foreach ($s as $k => $v) {
				$empty = is_array($v) ? $v === [] : trim((string) $v) === '';

				if (!array_key_exists($k, $merged) || ($empty === false && (is_array($merged[$k]) ? $merged[$k] === [] : trim((string) $merged[$k]) === ''))) {
					$merged[$k] = $v;
				}
			}
		}

		$base = XhMapper::suggest($merged);
		$f = $base['fields'];
		$scalar = []; // anahtar => değer (yalnızca düz alanlar)

		foreach ($merged as $k => $v) {
			$k = (string) $k;

			if ($k === '#text' || (is_array($v) && !self::isList($v))) {
				continue;
			}

			$scalar[$k] = $v;
		}

		$used = array_flip(array_values($f));
		$find = static function (array $contains, array $exclude = [], ?callable $valueOk = null) use ($scalar, &$used): string {
			foreach ($contains as $c) {
				foreach ($scalar as $k => $v) {
					if (isset($used[$k])) {
						continue;
					}

					$n = self::keyNorm($k);

					if ($n === '' || strpos($n, $c) === false) {
						continue;
					}

					foreach ($exclude as $x) {
						if (strpos($n, $x) !== false) {
							continue 2;
						}
					}

					if ($valueOk !== null && !$valueOk($v)) {
						continue;
					}

					return $k;
				}
			}

			return '';
		};
		$set = static function (string $target, string $key) use (&$f, &$used): void {
			if ($key !== '' && !isset($f[$target])) {
				$f[$target] = $key;
				$used[$key] = true;
			}
		};
		$text = static fn($v): bool => !is_array($v) && mb_strlen(trim((string) $v)) >= 2 && !self::isUrl($v);
		$num = static fn($v): bool => self::isNumeric($v);

		$set('name', $find(['urunadi', 'productname', 'urunismi', 'title', 'baslik', 'name', 'isim', 'label', 'adi'], ['brand', 'marka', 'kategori', 'category', 'firma', 'tedarik', 'supplier', 'seo', 'meta', 'secenek', 'option'], $text));
		$set('sku', $find(['stokkodu', 'stockcode', 'productcode', 'urunkodu', 'modelkodu', 'sku', 'kodu', 'code'], ['barkod', 'barcode', 'kategori', 'category', 'marka', 'brand', 'currency', 'para', 'renk', 'color', 'tax', 'vergi'], $text));
		$set('barcode', $find(['barkod', 'barcode', 'ean', 'gtin', 'upc'], [], $text));
		$set('sku', $find(['urunkartiid', 'productid', 'urunid', 'itemid'], [], $text));

		if (!isset($f['sku']) && isset($scalar['id']) && $text($scalar['id'])) {
			$set('sku', 'id');
		}

		// Fiyat: satış fiyatını tercih et; alış/maliyet en son
		if (!isset($f['price'])) {
			$set('price', $find(['satisfiyati', 'satisfiyat', 'saleprice', 'sellingprice', 'price1', 'fiyat1', 'kdvlifiyat', 'pricewithvat', 'price', 'fiyat', 'tutar', 'listprice', 'listefiyati'], ['alis', 'purchase', 'cost', 'maliyet', 'indirim', 'discount', 'kampanya', 'special', 'currency', 'para', 'birim', 'cargo', 'kargo', 'shipping'], $num));
			$set('price', $find(['alisfiyati', 'purchaseprice', 'bayifiyati', 'dealerprice', 'cost', 'maliyet'], [], $num));
		}

		$set('sale_price', $find(['indirimlifiyat', 'indirimli', 'discountprice', 'discountedprice', 'saleprice', 'kampanyafiyati', 'specialprice', 'promoprice'], ['oran', 'rate', 'yuzde', 'percent'], $num));
		$set('stock', $find(['stokadedi', 'stokmiktari', 'stockamount', 'stockquantity', 'quantity', 'stok', 'stock', 'qty', 'miktar', 'adet', 'inventory'], ['kodu', 'code', 'durum', 'status', 'tip', 'type', 'birim', 'unit'], $num));
		$set('stock', $find(['availability', 'stokdurumu', 'stockstatus', 'instock', 'durum'], [], static fn($v): bool => !is_array($v) && self::availability((string) $v) !== null));
		$set('brand', $find(['marka', 'brand', 'manufacturer', 'uretici', 'vendor'], ['id', 'kod', 'code', 'logo'], $text));
		$set('short_description', $find(['onyazi', 'kisaaciklama', 'shortdescription', 'summary', 'ozet', 'spot'], [], $text));
		$set('description', self::longest($scalar, ['aciklama', 'description', 'desc', 'detay', 'detail', 'icerik', 'content', 'body', 'html'], $used));
		$set('vat', $find(['kdvorani', 'kdv', 'vatrate', 'taxrate', 'vat', 'tax', 'vergi'], ['dahil', 'include', 'tutar', 'amount', 'haric', 'exclude', 'tip', 'type'], $num));
		$set('desi', $find(['desi', 'deci', 'volumetric'], [], $num));
		$set('cargo_day', $find(['kargosuresi', 'teslimsuresi', 'deliverytime', 'leadtime', 'shippingtime', 'hazirlik'], [], $num));

		// Kategori: önce tam yol alanı, yoksa ana/alt kategori alanlarını birleştir
		$path = $find(['kategoritree', 'kategoriagaci', 'kategoriyolu', 'categorytree', 'categorypath', 'breadcrumb', 'producttype', 'fullcategory', 'kategoriler'], ['id', 'kod', 'code'], $text);

		if ($path !== '') {
			$f['category'] = $path;
		} else {
			$parts = [];

			foreach ($scalar as $k => $v) {
				$n = self::keyNorm($k);

				if ((strpos($n, 'kategori') !== false || strpos($n, 'category') !== false || $n === 'cat') && !preg_match('/(id|kod|code|google|no|link|url|image|resim)$/', $n) && strpos($n, 'google') === false && $text($v)) {
					$rank = preg_match('/^(ana|main|top|ust|parent|root)/', $n) ? 0 : (preg_match('/(alt|sub|child|leaf)/', $n) ? 2 : 1);

					if (preg_match('/(\d+)$/', $n, $mm)) {
						$rank = 1 + (int) $mm[1] / 10;
					}

					$parts[$k] = $rank + count($parts) / 1000;
				}
			}

			if (count($parts) > 1) {
				asort($parts);
				$f['category'] = implode('+', array_keys($parts));
			} elseif (count($parts) === 1 && !isset($f['category'])) {
				$f['category'] = (string) array_key_first($parts);
			}
		}

		// Görseller: görsel adlı TÜM alanlar (Image1, Image2, picture1Path, image_link, additional_image_link, Resimler/Resim...)
		$imgs = [];

		foreach ($scalar as $k => $v) {
			$n = self::keyNorm($k);
			$parentN = strpos($k, '/') !== false ? self::keyNorm(substr($k, 0, (int) strrpos($k, '/'))) : '';
			$looksImg = preg_match('/(image|img|resim|gorsel|picture|photo|foto|pic)/', $n . ' ' . $parentN) === 1 && !preg_match('/(count|sayisi|adet|alt|title|baslik|width|height|boyut|size)$/', $n);
			$vals = is_array($v) ? $v : [$v];
			$hasUrl = false;

			foreach ($vals as $x) {
				if (self::isUrl($x)) {
					$hasUrl = true;
					break;
				}
			}

			if ($hasUrl && ($looksImg || preg_match('/\.(jpe?g|png|webp|gif)(\?|$)/i', (string) (is_array($v) ? reset($v) : $v)))) {
				$imgs[] = $k;
			}
		}

		if ($imgs !== []) {
			$f['images'] = implode('&', array_values(array_unique(array_merge(isset($f['images']) && strpos($f['images'], '&') === false ? [$f['images']] : [], $imgs))));
		}

		// Varyantlar
		$vs = (string) $base['variant_source'];
		$vf = $base['variant_fields'];

		if ($vs === '') {
			foreach ($merged as $k => $v) {
				if (is_array($v) && $v !== [] && is_array(reset($v)) && !preg_match('/(image|resim|picture|gorsel|photo)/i', (string) $k)) {
					$vs = (string) $k;
					break;
				}
			}
		}

		if ($vs !== '') {
			$rec = [];

			foreach ((array) ($merged[$vs] ?? []) as $r) {
				if (is_array($r)) {
					$rec += $r;
				}
			}

			$vfind = static function (array $contains, array $exclude = [], ?callable $ok = null) use ($rec, &$vf): string {
				$taken = array_flip(array_values($vf));

				foreach ($contains as $c) {
					foreach ($rec as $k => $v) {
						$k = (string) $k;
						$n = self::keyNorm($k);

						if (isset($taken[$k]) || is_array($v) || strpos($n, $c) === false) {
							continue;
						}

						foreach ($exclude as $x) {
							if (strpos($n, $x) !== false) {
								continue 2;
							}
						}

						if ($ok !== null && !$ok($v)) {
							continue;
						}

						return $k;
					}
				}

				return '';
			};
			$vset = static function (string $t, string $k) use (&$vf): void {
				if ($k !== '' && !isset($vf[$t])) {
					$vf[$t] = $k;
				}
			};
			$vset('sku', $vfind(['stokkodu', 'stockcode', 'sku', 'urunkodu', 'productcode', 'kodu', 'code'], ['barkod', 'barcode']));
			$vset('barcode', $vfind(['barkod', 'barcode', 'ean', 'gtin']));
			$vset('price', $vfind(['satisfiyati', 'saleprice', 'sellingprice', 'price', 'fiyat'], ['alis', 'purchase', 'cost', 'indirim', 'discount', 'kampanya', 'special'], $num));
			$vset('sale_price', $vfind(['indirimlifiyat', 'indirimli', 'discountprice', 'kampanyafiyati', 'specialprice'], ['oran', 'rate'], $num));
			$vset('stock', $vfind(['stokadedi', 'stokmiktari', 'quantity', 'stok', 'stock', 'qty', 'miktar', 'adet'], ['kodu', 'code', 'durum', 'status'], $num));
			$vset('size', $vfind(['beden', 'size', 'numara', 'olcu']));
			$vset('color', $vfind(['renk', 'color', 'colour']));

			if (!isset($vf['size']) && !isset($vf['color'])) {
				// "EkSecenekOzellik/Ozellik@Tanim=Beden" + değer gibi ad/değer çiftleri
				foreach ($rec as $k => $v) {
					$k = (string) $k;

					if (!is_array($v) && preg_match('/@(tanim|name|ad|adi|key|type|tip)$/i', $k)) {
						$vf['option_name'] = $k;
						$baseKey = substr($k, 0, (int) strrpos($k, '@'));

						foreach ([$baseKey . '@Deger', $baseKey . '@deger', $baseKey . '@value', $baseKey . '@Value', $baseKey] as $cand) {
							if (array_key_exists($cand, $rec) && !is_array($rec[$cand])) {
								$vf['option_value'] = $cand;
								break;
							}
						}

						break;
					}
				}

				if (!isset($vf['option_value'])) {
					$vset('option_value', $vfind(['secenek', 'ozellik', 'option', 'variant', 'varyant', 'deger', 'value'], ['id', 'kod', 'code', 'fiyat', 'price', 'stok', 'stock']));
				}
			}

			// Varyant kaydı yalnızca kimlik/sayı içermiyorsa (ör. sadece özellik listesi) varyant sayılmaz
			if (!isset($vf['sku']) && !isset($vf['price']) && !isset($vf['stock']) && !isset($vf['size']) && !isset($vf['color']) && !isset($vf['option_value'])) {
				$vs = '';
				$vf = [];
			}
		}

		// Tek seçenekli üründe seçenek alanı düz görünür (UrunSecenek/Secenek/StokKodu); çok seçenekli üründe bu alan yoktur.
		// Kimlik kaybolmasın diye ürün kimliğini yedek olarak ekle.
		if ($vs !== '' && isset($f['sku']) && strpos($f['sku'], $vs . '/') === 0) {
			foreach (['urunkartiid', 'productid', 'urunid', 'itemid', 'id', 'urunkodu', 'productcode'] as $idn) {
				foreach ($scalar as $k => $v) {
					if (strpos($k, '/') === false && self::keyNorm($k) === $idn && !is_array($v) && trim((string) $v) !== '') {
						$f['sku'] .= '|' . $k;
						break 2;
					}
				}
			}
		}

		return ['fields' => $f, 'variant_source' => $vs, 'variant_fields' => $vf, 'category_map' => [], 'brand_map' => []];
	}

	private static function isList($v): bool
	{
		return is_array($v) && $v !== [] && !is_array(reset($v));
	}

	/** @param array<string,mixed> $scalar @param array<string,bool> $used */
	private static function longest(array $scalar, array $contains, array $used): string
	{
		$best = '';
		$len = 0;

		foreach ($scalar as $k => $v) {
			if (isset($used[$k]) || is_array($v)) {
				continue;
			}

			$n = self::keyNorm((string) $k);

			foreach ($contains as $c) {
				if (strpos($n, $c) !== false && !preg_match('/(kisa|short|meta|seo|onyazi)/', $n)) {
					$l = mb_strlen((string) $v);

					if ($l > $len) {
						$best = (string) $k;
						$len = $l;
					}

					break;
				}
			}
		}

		return $best;
	}

	/** "in stock"/"var"/"true" → AVAILABLE_STOCK, "out of stock"/"yok"/"tükendi" → 0, aksi halde null. */
	public static function availability(string $v): ?float
	{
		$n = preg_replace('/[^a-z]/', '', self::norm(trim($v))) ?? '';

		if ($n === '') {
			return null;
		}

		if (in_array($n, ['instock', 'var', 'mevcut', 'stoktavar', 'stokta', 'available', 'yes', 'evet', 'true', 'aktif', 'satista', 'preorder', 'onsiparis'], true)) {
			return (float) self::AVAILABLE_STOCK;
		}

		if (in_array($n, ['outofstock', 'yok', 'stoktayok', 'tukendi', 'tukenmis', 'soldout', 'no', 'hayir', 'false', 'pasif', 'discontinued', 'unavailable'], true)) {
			return 0.0;
		}

		return null;
	}

	/** Otomatik eşleştirme içe aktarma için yeterli mi? @return string boşsa yeterli, değilse kullanıcıya gösterilecek neden */
	public static function missing(array $mapping, array $samples): string
	{
		$f = $mapping['fields'] ?? [];
		$miss = [];

		if (($f['name'] ?? '') === '') {
			$miss[] = 'ürün adı';
		}

		if (($f['price'] ?? '') === '' && (($mapping['variant_fields']['price'] ?? '') === '')) {
			$miss[] = 'fiyat';
		}

		if ($miss === [] && $samples !== []) {
			$ok = 0;

			foreach (array_slice($samples, 0, 10) as $s) {
				$row = XhMapper::apply($s, $mapping, array_merge(XhRepo::DEFAULT_OPTIONS, ['default_brand' => 1, 'default_category' => 1]), null);

				if ($row['name'] !== '' && $row['price'] > 0) {
					$ok++;
				}
			}

			if ($ok === 0) {
				$miss[] = 'geçerli ad/fiyat değeri';
			}
		}

		return $miss === [] ? '' : 'XML\'de ' . implode(' ve ', $miss) . ' alanı tanınamadı.';
	}

	// ------------------------------------------------------------------ 2) marka / kategori çözümleme

	/** @return array<int,array{name:string,parent:int,norm:string,words:list<string>}> */
	private static function categories(): array
	{
		if (self::$cats !== null) {
			return self::$cats;
		}

		self::$cats = [];
		$rows = DB::execute('SELECT * FROM categories WHERE active = 1') ?: [];

		foreach ($rows as $r) {
			$name = trim((string) ($r['category_name'] ?? ''));

			if ($name === '') {
				continue;
			}

			$w = self::words($name);
			self::$cats[(int) $r['id_category']] = ['name' => $name, 'parent' => (int) ($r['id_parent'] ?? 0), 'norm' => implode(' ', $w), 'words' => $w];
		}

		return self::$cats;
	}

	/** Kategori yolunu parçalara ayırır: "A > B > C", "A/B/C", "A >>> B", "A | B", "A » B", "A;B". @return list<string> */
	public static function pathParts(string $text): array
	{
		$parts = preg_split('/\s*(?:>{1,3}|»|\/|\\\\|\||;|->)\s*/u', trim($text)) ?: [];

		return array_values(array_filter(array_map('trim', $parts), static fn(string $p): bool => $p !== ''));
	}

	/** İki kelime listesinin benzerliği (0–1): ortak kelime oranı + kelime içi benzerlik. */
	private static function similarity(array $a, array $b): float
	{
		if ($a === [] || $b === []) {
			return 0.0;
		}

		$hit = 0.0;

		foreach ($a as $x) {
			$best = 0.0;

			foreach ($b as $y) {
				if ($x === $y) {
					$best = 1.0;
					break;
				}

				if (strlen($x) >= 4 && strlen($y) >= 4 && (strpos($x, $y) === 0 || strpos($y, $x) === 0)) {
					$best = max($best, 0.85);
				} else {
					similar_text($x, $y, $pct);
					$best = max($best, $pct >= 85 ? $pct / 100 * 0.9 : 0.0);
				}
			}

			$hit += $best;
		}

		return $hit / max(count($a), count($b));
	}

	/** Kategorinin üst zinciri (kendisi hariç) kelimeleri. @return list<string> */
	private static function ancestorWords(int $id): array
	{
		$cats = self::categories();
		$out = [];
		$guard = 0;
		$p = $cats[$id]['parent'] ?? 0;

		while ($p > 0 && isset($cats[$p]) && $guard++ < 10) {
			$out = array_merge($out, $cats[$p]['words']);
			$p = $cats[$p]['parent'];
		}

		return $out;
	}

	/** Tedarikçi kategori metnini sitedeki kategoriye eşler (oluşturmadan). 0 = bulunamadı. */
	public static function matchCategory(string $text): int
	{
		$parts = self::pathParts($text);

		if ($parts === []) {
			return 0;
		}

		$cats = self::categories();
		$ctx = self::words(implode(' ', $parts));

		// Yapraktan köke: her parça için en iyi aday; bağlam (üst kategoriler) eşitlikleri bozar
		for ($i = count($parts) - 1; $i >= 0; $i--) {
			$w = self::words($parts[$i]);

			if ($w === []) {
				continue;
			}

			$bestId = 0;
			$bestScore = 0.0;

			foreach ($cats as $id => $c) {
				$s = self::similarity($w, $c['words']);

				if ($s < 0.8) {
					continue;
				}

				$s += 0.05 * self::similarity(self::ancestorWords($id), $ctx); // aynı adlı kategorilerde doğru dalı seç

				if ($s > $bestScore) {
					$bestScore = $s;
					$bestId = $id;
				}
			}

			if ($bestId > 0) {
				return $bestId;
			}
		}

		return 0;
	}

	/** Metin (ürün adı / kategori metni) içinde geçen en uzun site kategori adı. 0 = yok. */
	public static function guessCategory(string $text): int
	{
		$hay = ' ' . implode(' ', self::words($text)) . ' ';

		if (trim($hay) === '') {
			return 0;
		}

		$bestId = 0;
		$bestLen = 0;

		foreach (self::categories() as $id => $c) {
			if ($c['norm'] === '' || strlen($c['norm']) < 4) {
				continue;
			}

			if (strpos($hay, ' ' . $c['norm'] . ' ') !== false && strlen($c['norm']) > $bestLen) {
				$bestId = $id;
				$bestLen = strlen($c['norm']);
			}
		}

		return $bestId;
	}

	/**
	 * XhMapper::apply için arama geri çağrımı: marka/kategori metnini kimliğe çevirir.
	 * $create=true ise bulunamayan marka oluşturulur, bulunamayan kategori "Diğer Ürünler"e düşer.
	 */
	public static function resolve(string $kind, string $text, bool $create = true): int
	{
		$text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if ($text === '') {
			return 0;
		}

		$ck = $kind . '|' . ($create ? 1 : 0) . '|' . mb_strtolower($text);

		if ($kind === 'category') {
			// Metne göre eşleşme metin başına bir kez hesaplanır; yalnızca eşleşmeyenlerde ürün adına bakılır.
			$mk = 'match|' . mb_strtolower($text);

			if (!isset(self::$cache[$mk])) {
				$m = XhImporter::lookup('category', $text);
				self::$cache[$mk] = $m > 0 ? $m : self::matchCategory($text);
			}

			$id = self::$cache[$mk];

			if ($id <= 0) {
				$id = self::guessCategory($text . ' ' . self::$productName);
			}

			if ($id <= 0 && $create) {
				$id = self::fallbackId('category');
			}

			return $id;
		}

		if (isset(self::$cache[$ck])) {
			return self::$cache[$ck];
		}

		$id = XhImporter::lookup($kind, $text);

		if ($id <= 0 && $kind === 'brand') {
			$n = implode(' ', self::words($text));
			$rows = DB::execute('SELECT id_brand, brand_name FROM brands WHERE active = 1') ?: [];

			foreach ($rows as $r) {
				if ($n !== '' && implode(' ', self::words((string) $r['brand_name'])) === $n) {
					$id = (int) $r['id_brand'];
					break;
				}
			}

			if ($id <= 0 && $create) {
				$id = self::createBrand(mb_substr($text, 0, 64));
			}
		}

		return self::$cache[$ck] = $id;
	}

	/** "Diğer Ürünler" kategorisi / "Diğer" markası (yoksa oluşturulur). */
	public static function fallbackId(string $kind): int
	{
		$ck = 'fallback|' . $kind;

		if (isset(self::$cache[$ck])) {
			return self::$cache[$ck];
		}

		$name = $kind === 'brand' ? self::FALLBACK_BRAND : self::FALLBACK_CATEGORY;
		$id = XhImporter::lookup($kind, $name);

		if ($id <= 0) {
			$id = $kind === 'brand' ? self::createBrand($name) : self::createCategory($name);
		}

		return self::$cache[$ck] = $id;
	}

	private static function createBrand(string $name): int
	{
		try {
			if (class_exists('Brand') && method_exists('Brand', 'save')) {
				$r = Brand::save(['brand_name' => $name, 'active' => 1]);

				if (!empty($r['success']) && (int) ($r['id'] ?? 0) > 0) {
					return (int) $r['id'];
				}
			}

			return (int) DB::insert('brands', ['brand_name' => $name, 'active' => 1]);
		} catch (\Throwable $e) {
			error_log('xml-hub auto brand: ' . $e->getMessage());

			return 0;
		}
	}

	private static function createCategory(string $name): int
	{
		try {
			if (class_exists('Category') && method_exists('Category', 'save')) {
				$r = Category::save(['category_name' => $name, 'id_parent' => 0, 'active' => 1]);

				if (!empty($r['success']) && (int) ($r['id'] ?? 0) > 0) {
					self::$cats = null;

					return (int) $r['id'];
				}
			}

			$id = (int) DB::insert('categories', ['category_name' => $name, 'active' => 1]);
			self::$cats = null;

			return $id;
		} catch (\Throwable $e) {
			error_log('xml-hub auto category: ' . $e->getMessage());

			return 0;
		}
	}

	// ------------------------------------------------------------------ 3) tek adımda başlat

	/**
	 * Adres veya dosya → bağlantı + otomatik eşleştirme + içe aktarmayı başlatır.
	 *
	 * @param array<string,mixed>|null $file  $_FILES['xml_file']
	 * @param array<string,mixed> $opt  ek ürün seçenekleri (ör. price_markup_percent)
	 * @return array{success:bool,message:string,id_connection:int,id_run:int}
	 */
	public static function start(int $owner, string $url, ?array $file, string $name = '', array $opt = [], int $budgetSeconds = 10): array
	{
		$out = ['success' => false, 'message' => '', 'id_connection' => 0, 'id_run' => 0];

		if (function_exists('set_time_limit')) {
			@set_time_limit(180); // büyük XML indirme + ilk parça; kalan kısım sayfa açıkken / cron ile sürer
		}
		$isFile = is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && trim($url) === '';
		$path = '';

		if (!$isFile && trim($url) === '') {
			$out['message'] = 'XML adresini yapıştırın veya XML dosyası seçin.';

			return $out;
		}

		if ($isFile) {
			if ((int) $file['error'] !== UPLOAD_ERR_OK || !self::isUploaded((string) ($file['tmp_name'] ?? ''))) {
				$out['message'] = 'Dosya yüklenemedi. Lütfen tekrar deneyin.';

				return $out;
			}

			if ((int) $file['size'] > XhXml::MAX_BYTES) {
				$out['message'] = 'Dosya 50 MB sınırını aşıyor.';

				return $out;
			}

			$path = XhStorage::newPath('up');

			if (!self::moveUpload((string) $file['tmp_name'], $path)) {
				$out['message'] = 'Dosya kaydedilemedi.';

				return $out;
			}

			$v = XhXml::validate($path);

			if (!$v['ok']) {
				XhStorage::remove($path);
				$out['message'] = 'Bu dosya geçerli bir XML değil: ' . $v['error'];

				return $out;
			}
		}

		if ($name === '') {
			$host = $isFile ? '' : (string) parse_url(trim($url), PHP_URL_HOST);
			$name = ($isFile ? 'XML dosyası' : ($host !== '' ? $host : 'XML')) . ' · ' . date('d.m.Y H:i');
		}

		$options = array_merge(XhRepo::DEFAULT_OPTIONS, ['auto_match' => 1, 'create_new' => 1, 'update_existing' => 1, 'sync_price' => 1, 'sync_stock' => 1, 'create_variants' => 1], $opt);
		$r = XhRepo::createConnection($owner, [
			'name' => $name, 'source_type' => $isFile ? 'file' : 'url', 'url' => trim($url), 'file_path' => $path,
			'interval_minutes' => $isFile ? 0 : 360, 'options' => $options,
		]);

		if (!$r['success']) {
			XhStorage::remove($path);
			$out['message'] = $r['message'];

			return $out;
		}

		$id = (int) $r['id'];
		$out['id_connection'] = $id;
		$conn = XhRepo::conn($id, null);

		// Örnek: URL ise indir
		if (!$isFile) {
			$path = XhStorage::newPath('sample');
			$f = XhHttp::fetchToFile(trim($url), $path, XhHttp::MAX_BYTES, XhHttp::TIMEOUT, null);

			if (!$f['ok']) {
				@unlink($path);
				XhRepo::setConn($id, ['last_error' => mb_substr('Otomatik: ' . $f['error'], 0, 255)]);
				$out['message'] = 'XML adresine ulaşılamadı: ' . $f['error'] . ' Adresi tarayıcıda açıp XML göründüğünü kontrol edin. Adres kullanıcı adı/şifre istiyorsa bağlantı ayarlarından girebilirsiniz.';

				return $out;
			}

			$v = XhXml::validate($path);

			if (!$v['ok']) {
				XhStorage::remove($path);
				XhRepo::setConn($id, ['last_error' => mb_substr('Otomatik: ' . $v['error'], 0, 255)]);
				$out['message'] = 'Adresten gelen içerik geçerli bir XML değil: ' . $v['error'];

				return $out;
			}
		}

		$itemPath = XhXml::detectItemPath($path) ?? '';

		if ($itemPath === '') {
			XhRepo::setConn($id, ['file_path' => $path, 'last_error' => 'Otomatik: ürün listesi bulunamadı.']);
			$out['message'] = 'XML okundu ancak içinde ürün listesi bulunamadı.';

			return $out;
		}

		$samples = XhXml::sample($path, $itemPath, 25);
		$mapping = XhMapper::sanitizeMapping(self::mapping($samples));
		$miss = self::missing($mapping, $samples);
		XhRepo::setConn($id, ['file_path' => $path, 'item_path' => $itemPath, 'mapping' => json_encode($mapping, JSON_UNESCAPED_UNICODE), 'last_error' => $miss !== '' ? mb_substr('Otomatik: ' . $miss, 0, 255) : '']);

		if ($miss !== '') {
			$out['message'] = $miss . ' Bu XML biçimini bize iletin; tanıma kurallarına ekleyelim. Beklerken bağlantının "Alan eşleştirme" sekmesinden ilgili alanı seçebilirsiniz.';

			return $out;
		}

		$q = XhRunner::enqueue($id, 'import', null, $owner);

		if (!$q['success']) {
			$out['message'] = $q['message'];

			return $out;
		}

		XhRepo::setConn($id, ['status' => 'active']);
		$out['id_run'] = (int) $q['id'];
		$total = XhXml::countItems($path, $itemPath);

		if ($budgetSeconds > 0) {
			XhRunner::tick($budgetSeconds, 2000, $owner);
		}

		$out['success'] = true;
		$out['message'] = $total . ' ürün bulundu, aktarım başladı. Alanlar, marka ve kategoriler otomatik eşleştirildi.';

		return $out;
	}

	/** Testler move_uploaded_file kullanamaz; XH_TEST tanımlıysa normal dosya kabul edilir. */
	private static function isUploaded(string $tmp): bool
	{
		return $tmp !== '' && (is_uploaded_file($tmp) || (defined('XH_TEST') && is_file($tmp)));
	}

	private static function moveUpload(string $tmp, string $dest): bool
	{
		return move_uploaded_file($tmp, $dest) || (defined('XH_TEST') && @copy($tmp, $dest));
	}

	/** Bağlantının son işlemi (ilerleme kutusu için). @return array<string,mixed>|null */
	public static function lastRun(int $idConn): ?array
	{
		$r = DB::execute('SELECT * FROM xh_runs WHERE id_connection = ? ORDER BY id_run DESC LIMIT 1', [$idConn]);

		return $r && isset($r[0]) ? $r[0] : null;
	}

	/** Açık (sırada/çalışan) işlem var mı? */
	public static function hasOpenRun(?int $owner): bool
	{
		$r = $owner === null
			? DB::execute("SELECT id_run FROM xh_runs WHERE status IN ('queued','running') LIMIT 1")
			: DB::execute("SELECT id_run FROM xh_runs WHERE status IN ('queued','running') AND id_vendor = ? LIMIT 1", [$owner]);

		return is_array($r) && $r !== [];
	}
}
