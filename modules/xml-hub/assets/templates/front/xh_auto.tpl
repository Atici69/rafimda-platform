<div class="xh-card xh-auto">
	<div class="xh-auto__head">
		<span class="xh-auto__badge">OTOMATİK</span>
		<h2>XML ile ürünlerini tek adımda aktar</h2>
		<p class="muted">XML adresini yapıştır ya da dosyayı seç, butona bas. Ürün adı, fiyat, stok, görseller, varyantlar, marka ve kategori <strong>otomatik</strong> tanınır; elle eşleştirme gerekmez. Ticimax, T-Soft, İdeasoft, Google Merchant ve tedarikçi/bayi XML'leri desteklenir.</p>
	</div>
	{if !$xhCanManage}<div class="alert warning">Bu işlem için yetkiniz yok.</div>{else}
	<form method="post" enctype="multipart/form-data" class="xh-auto__form"><input type="hidden" name="token" value="{$xhToken|escape}"><input type="hidden" name="xhAction" value="auto_import">
		<label for="xh-auto-url">XML adresi</label>
		<input type="url" id="xh-auto-url" name="url" maxlength="1000" placeholder="https://tedarikci.com/urunler.xml" class="xh-auto__url">
		<div class="xh-auto__or"><span>veya</span></div>
		<label for="xh-auto-file">XML dosyası (en fazla 50 MB)</label>
		<input type="file" id="xh-auto-file" name="xml_file" accept=".xml,text/xml,application/xml">
		<details class="xh-auto__price"><summary>Fiyat ayarı (isteğe bağlı)</summary>
			<div class="grid g2">
				<div><label for="xh-auto-mk">Fiyatlara kâr ekle (%)</label><input type="number" id="xh-auto-mk" name="price_markup_percent" min="-90" max="500" step="0.1" placeholder="0"></div>
				<div><label class="xh-auto__chk"><input type="checkbox" name="add_vat" value="1"> XML fiyatları KDV hariç; KDV'yi ekle</label></div>
			</div>
		</details>
		<button class="btn xh-auto__btn" type="submit">Ürünleri Otomatik Aktar</button>
		<p class="muted" style="margin:8px 0 0">Adres verdiysen fiyat ve stoklar her 6 saatte bir otomatik güncellenir. Tanınamayan kategori olursa ürün "Diğer Ürünler"e alınır, sonra değiştirebilirsin.</p>
	</form>{/if}
</div>
