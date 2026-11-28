{if $rtBanners || $rtSections || $rtStores|default:[] || $rtVendor || $rtDealer}<div class="rt-wrap">
{if $rtBanners}
<section class="rt-banners" aria-label="Kampanyalar">
	{foreach $rtBanners as $b}
	{if $b.link}<a class="rt-banner" href="{$b.link|escape}"{if $b.image} style="background-image:url('{$b.image|escape}')"{/if}>{else}<div class="rt-banner"{if $b.image} style="background-image:url('{$b.image|escape}')"{/if}>{/if}
		<span class="rt-banner__t">{$b.title|escape}</span>
		{if $b.text}<span class="rt-banner__x">{$b.text|escape}</span>{/if}
		{if $b.link && $b.cta}<span class="rt-banner__c">{$b.cta|escape}</span>{/if}
	{if $b.link}</a>{else}</div>{/if}
	{/foreach}
</section>
{/if}
{foreach $rtSections as $s}
<section class="rt-sec rt-sec--{$s.key|escape}"{if $s@first} id="rt-urunler"{/if} data-section="{$s.key|escape}">
	<div class="rt-sec__head">
		<div class="rt-sec__l">
			{if $s.key == 'deals'}<span class="rt-sec__bolt" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="#0B1F4B"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg></span>{/if}
			<h2 class="rt-sec__h">{$s.title|escape}</h2>
		</div>
	</div>
	<div class="rt-grid">
	{foreach $s.products as $p}
		<a class="rt-card" href="{$p.url|escape}">
			<span class="rt-card__img">{if $p.image_url}<img src="{$p.image_url|escape}" alt="{$p.product_name|escape}" loading="lazy">{/if}{if $p.has_discount}<i class="rt-card__tag">İndirim</i>{/if}</span>
			<span class="rt-card__body">
				{if $p.brand_name|default:''}<span class="rt-card__b">{$p.brand_name|escape}</span>{/if}
				<span class="rt-card__n">{$p.product_name|escape}</span>
				<span class="rt-card__p"><b>{$p.price_formatted|escape}</b>{if $p.has_discount} <s>{$p.old_price_formatted|escape}</s>{/if}</span>
				<span class="rt-card__btn">Ürünü İncele</span>
			</span>
		</a>
	{/foreach}
	</div>
</section>
{/foreach}
{if $rtStores|default:[]}
<section class="rt-stores-sec">
	<div class="rt-sec__head"><h2 class="rt-sec__h">Öne Çıkan Mağazalar</h2></div>
	<div class="rt-stores">
	{foreach $rtStores|default:[] as $st}
		<a class="rt-store" href="{$st.url|escape}">
			<span class="rt-store__cover rt-store__cover--{$st@index % 4}"{if $st.cover} style="background-image:url('{$st.cover|escape}')"{/if}>
				<span class="rt-store__logo">{if $st.logo}<img src="{$st.logo|escape}" alt="" width="58" height="58" loading="lazy">{else}{$st.initials|escape}{/if}</span>
			</span>
			<span class="rt-store__body">
				<span class="rt-store__row"><b class="rt-store__n">{$st.name|escape}</b>{if $st.score}<span class="rt-store__score">{$st.score|escape}</span>{/if}</span>
				<span class="rt-store__m">{$st.products|escape} ürün{if $st.city} · {$st.city|escape}{/if}</span>
			</span>
		</a>
	{/foreach}
	</div>
</section>
{/if}
{if $rtVendor}
<section class="rt-band">
	<span class="rt-band__ring" aria-hidden="true"></span>
	<div class="rt-band__l">
		<span class="rt-band__k">RAFIMDA SATICI PROGRAMI</span>
		<h2>Rafında Yoksa,<br><span>Rafımda Var!</span></h2>
		<p>Mağazanı ücretsiz aç. Üyelik ücreti, paket ya da aidat yok — yalnızca tamamlanan satışlardan %{$rtCommission|escape} komisyon.</p>
		<div class="rt-band__cta">
			<a class="rt-btn rt-btn--orange" href="{$rtRegisterUrl|escape}">Ücretsiz Mağaza Aç</a>
			<a class="rt-band__link" href="{$rtLoginUrl|escape}">Satıcı Girişi →</a>
		</div>
	</div>
	<ol class="rt-band__steps" aria-label="Satıcı olma adımları">
		<li><b>1</b><strong>Başvur</strong><span>Firma bilgilerini gir, birkaç dakikada başvurunu tamamla.</span></li>
		<li><b>2</b><strong>Ürünlerini Yükle</strong><span>Excel veya XML ile ürünlerini aktar, kategoriler otomatik eşleşsin.</span></li>
		<li><b>3</b><strong>Satmaya Başla</strong><span>Siparişlerini panelden yönet, kazancını düzenli al.</span></li>
	</ol>
</section>
{/if}
{if $rtDealer}
<section class="rt-band rt-band--dealer">
	<div class="rt-band__l">
		<span class="rt-band__k">BAYİLİK</span>
		<h2>RAFIMDA BAYİSİ OLMAK İSTER MİSİNİZ?</h2>
		<p>Rafımda ailesine katılın, kendi bayi ağınızı oluşturun ve birlikte büyüyelim.</p>
		<div class="rt-band__cta">
			<a class="rt-btn rt-btn--orange" href="{$rtDealerApplyUrl|escape}">BAYİ BAŞVURUSU YAP</a>
			<a class="rt-band__link" href="{$rtDealerLoginUrl|escape}">Bayi Girişi →</a>
		</div>
	</div>
</section>
{/if}
</div>{/if}
