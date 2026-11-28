<p><a href="{$listUrl}">← Ürün listesi</a></p>
{if $xmlAutoOn|default:false}
<div class="rv-card rv-xmlauto" style="max-width:820px;border:2px solid var(--rv-orange)">
	<span class="pill warn" style="background:#ff7a1a;color:#0b1f4b">OTOMATİK</span>
	<h3 style="margin-top:8px">XML ile ürünlerini tek adımda aktar</h3>
	<p>XML adresini yapıştır ya da dosyanı seç ve butona bas. Ürün adı, fiyat, stok, görseller, varyantlar, marka ve kategori <strong>otomatik</strong> tanınır; hiçbir alanı eşleştirmen gerekmez.</p>
	<form method="post" action="{$xmlHubUrl}" enctype="multipart/form-data" class="xh-auto__form"><input type="hidden" name="token" value="{$rvToken}"><input type="hidden" name="xhAction" value="auto_import">
		<label for="rv-xml-url">XML adresi</label><input type="url" id="rv-xml-url" name="url" maxlength="1000" placeholder="https://tedarikci.com/urunler.xml">
		<label for="rv-xml-file">veya XML dosyası (en fazla 50 MB)</label><input type="file" id="rv-xml-file" name="xml_file" accept=".xml,text/xml,application/xml">
		<p><button class="rv-btn" type="submit">Ürünleri Otomatik Aktar</button> <a href="{$xmlHubUrl}">XML bağlantılarım →</a></p>
	</form>
	<p style="color:var(--rv-muted);font-size:13px;margin:0">Adres verirsen fiyat ve stokların her 6 saatte bir otomatik güncellenir. Yeni ürünler onaydan sonra yayına girer.</p>
</div>
{/if}
<div class="rv-card" style="max-width:820px"><h3>CSV ile toplu ürün yükleme</h3>
	<p>Şablonu indirin, doldurun ve yükleyin (UTF-8, ; veya , ayraçlı, en fazla {$maxRows} satır / 2 MB). <strong>stok_kodu</strong> sizin mevcut bir ürününüzle eşleşirse yalnızca fiyat ve stok güncellenir; aksi halde yeni ürün oluşturulur (onay kuralına tabi).</p>
	<p><a class="rv-btn ghost sm" href="{$templateUrl}">Şablonu indir</a></p>
	<form method="post" enctype="multipart/form-data"><input type="hidden" name="token" value="{$rvToken}"><input type="hidden" name="action" value="import_csv">
		<input type="file" name="csv" accept=".csv,.txt,text/csv" required><p><button class="rv-btn" type="submit">Yükle ve işle</button></p></form>
</div>
<div class="rv-grid c2">
	<div class="rv-card"><h3>Kategori numaraları</h3><table><tbody>{foreach $categories as $c}<tr><td>{$c.id_category}</td><td>{$c.category_name}</td></tr>{/foreach}</tbody></table></div>
	<div class="rv-card"><h3>Marka numaraları</h3><table><tbody>{foreach $brands as $b}<tr><td>{$b.id_brand}</td><td>{$b.brand_name}</td></tr>{/foreach}</tbody></table></div>
</div>
<div class="rv-card"><h3>Son yüklemeler</h3>
	{if $history}<div style="overflow-x:auto"><table><thead><tr><th>Tarih</th><th>Dosya</th><th>Yeni</th><th>Güncellenen</th><th>Hatalı</th></tr></thead><tbody>{foreach $history as $h}<tr><td>{$h.date_add}</td><td>{$h.file_name}</td><td>{$h.rows_created}</td><td>{$h.rows_updated}</td><td>{$h.rows_failed}</td></tr>{/foreach}</tbody></table></div>{else}<p style="color:var(--rv-muted)">Henüz yükleme yok.</p>{/if}
</div>
