<div class="rt-wrap rt-top{if !$rtVendor} rt-top--solo{/if}">
<section class="rt-hero rt-slider{if $rtHeroImage} rt-hero--img{/if}" data-rt-slider data-interval="{$rtSlideSeconds|default:6|escape}" aria-roledescription="carousel" aria-label="Rafımda" tabindex="0"{if $rtHeroImage} style="background-image:url('{$rtHeroImage|escape}')"{/if}>
	<span class="rt-hero__ring" aria-hidden="true"></span>
	<div class="rt-slide is-active" role="group" aria-roledescription="slide" aria-label="1">
		<div class="rt-hero__inner">
			<div class="rt-hero__txt">
				<span class="rt-pill">{$rtKicker|escape}</span>
				<h1 class="rt-hero__title">{$rtTitleA|escape}{if $rtTitleB}<br><span>{$rtTitleB|escape}</span>{/if}</h1>
				<p class="rt-hero__sub">{$rtSubtitle|escape}</p>
				<div class="rt-hero__cta">
					<a class="rt-btn rt-btn--orange" href="{$rtBase|escape}#rt-urunler">Alışverişe Başla</a>
					{if $rtVendor}<a class="rt-btn rt-btn--ghost" href="{$rtRegisterUrl|escape}">Satıcı Ol</a>{/if}
					{if $rtDealer}<a class="rt-btn rt-btn--ghost" href="{$rtDealerApplyUrl|escape}">Bayi Ol</a>{/if}
				</div>
			</div>
			{if !$rtHeroImage}
			<div class="rt-shelf" aria-hidden="true">
				<div class="rt-shelf__row"><i style="width:54px;height:80px;background:#ff7a1a"></i><i style="width:70px;height:56px;background:#fff"></i><i style="width:40px;height:90px;background:#ffb273;border-radius:20px 20px 8px 8px"></i><i style="width:80px;height:64px;background:#3a5089"></i></div>
				<div class="rt-shelf__board"></div>
				<div class="rt-shelf__legs"><b></b><b></b></div>
				<div class="rt-shelf__row"><i style="width:90px;height:50px;background:#fff"></i><i style="width:48px;height:84px;background:#e8650a"></i><i style="width:64px;height:64px;background:#ffb273;border-radius:50%"></i><i style="width:52px;height:72px;background:#3a5089"></i></div>
				<div class="rt-shelf__board"></div>
			</div>
			{/if}
		</div>
	</div>
	{foreach $rtSlides|default:[] as $sl}
	<div class="rt-slide{if $sl.image} rt-slide--img{/if}" role="group" aria-roledescription="slide" aria-label="{$sl@iteration+1}" aria-hidden="true"{if $sl.image} style="background-image:url('{$sl.image|escape}')"{/if}>
		<div class="rt-hero__inner">
			<div class="rt-hero__txt">
				<h2 class="rt-hero__title">{$sl.title|escape}</h2>
				{if $sl.text}<p class="rt-hero__sub">{$sl.text|escape}</p>{/if}
				{if $sl.link && $sl.cta}<div class="rt-hero__cta"><a class="rt-btn rt-btn--orange" href="{$sl.link|escape}" tabindex="-1">{$sl.cta|escape}</a></div>{/if}
			</div>
		</div>
	</div>
	{/foreach}
	{if $rtSlides|default:[]|count > 0}
	<button class="rt-nav rt-nav--prev" type="button" aria-label="Önceki slayt">‹</button>
	<button class="rt-nav rt-nav--next" type="button" aria-label="Sonraki slayt">›</button>
	<div class="rt-dots" role="tablist" aria-label="Slayt seçimi">
		<button class="rt-dot is-active" type="button" aria-label="Slayt 1"></button>
		{foreach $rtSlides as $sl}<button class="rt-dot" type="button" aria-label="Slayt {$sl@iteration+1}"></button>{/foreach}
	</div>
	{/if}
</section>
{if $rtVendor}
<aside class="rt-side">
	<a class="rt-sidecard rt-sidecard--orange" href="{$rtRegisterUrl|escape}">
		<span class="rt-sidecard__k">SATICILAR İÇİN</span>
		<span class="rt-sidecard__t">Sadece %{$rtCommission|escape} komisyon.<br>Aidat yok.</span>
		<span class="rt-sidecard__x">Mağazanı ücretsiz aç, yalnızca tamamlanan satıştan öde.</span>
		<span class="rt-sidecard__btn">Hemen Satıcı Ol →</span>
	</a>
	<a class="rt-sidecard rt-sidecard--white" href="{$rtLoginUrl|escape}">
		<span class="rt-sidecard__ico" aria-hidden="true"><svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#0B1F4B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1-5h16l1 5M3 9h18v2a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0zM5 13v8h14v-8M10 21v-5h4v5"/></svg></span>
		<span><span class="rt-sidecard__t2">Satıcı Paneli</span><span class="rt-sidecard__x2">Ürün, sipariş ve kazancını tek panelden yönet.</span></span>
	</a>
</aside>
{/if}
</div>
<div class="rt-wrap">
	<ul class="rt-trust" aria-label="Avantajlar">
		<li><span class="rt-trust__i" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#C2410C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5zM9 12l2 2 4-4"/></svg></span><span><b>Güvenli Ödeme</b><small>SSL ile korunan ödeme</small></span></li>
		<li><span class="rt-trust__i" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#C2410C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 10h4l3 3v3h-7"/><circle cx="5.5" cy="18" r="2"/><circle cx="17.5" cy="18" r="2"/></svg></span><span><b>Hızlı Kargo</b><small>Siparişini adım adım takip et</small></span></li>
		<li><span class="rt-trust__i" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#C2410C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7M3 3v6h6"/></svg></span><span><b>Kolay İade</b><small>İade talebini hesabından oluştur</small></span></li>
		<li><span class="rt-trust__i" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#C2410C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg></span><span><b>Onaylı Satıcılar</b><small>Başvurusu incelenmiş mağazalar</small></span></li>
	</ul>
{if $rtCategories}
	<div class="rt-sec__head"><h2 class="rt-sec__h">Popüler Kategoriler</h2></div>
	<nav class="rt-cats" aria-label="Kategoriler">
		{foreach $rtCategories as $c}
		<a class="rt-cat" href="{$c.url|escape}">
			{if $c.image}<img src="{$c.image|escape}" alt="" loading="lazy" width="72" height="72">{else}<span class="rt-cat__ph rt-cat__ph--{$c@index % 4}">{$c.initial|escape}</span>{/if}
			<span>{$c.name|escape}</span>
		</a>
		{/foreach}
	</nav>
{/if}
</div>
