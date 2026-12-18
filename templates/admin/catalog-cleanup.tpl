{if $cleanupMessage}
<div class="alert alert-{$cleanupMessageType|escape} mb-3" role="alert">{$cleanupMessage|escape}</div>
{/if}
<div class="admin-panel mb-3 p-3">
  <h5 class="mb-2">Demo kataloğunu temizle</h5>
  <p class="text-muted mb-0">Bu işlemler kalıcıdır. Ürünler silinirken ürün görselleri ve Product sınıfının yönettiği varyasyon/seçenek kayıtları da temizlenir. Marka ve kategori silme işlemleri, bağlı ürün varsa katalog bozulmasın diye durdurulur. Tam demo temizliğinde siparişler ve müşteriler de silinir; ana kategori, yönetici hesabı, tema, modüller ve site ayarları korunur.</p>
</div>
<div class="admin-panel mb-3 p-3 border border-danger">
  <h4 class="text-danger mb-2">Tüm Demo Kataloğunu Tek Tuşla Sil</h4>
  <p class="text-muted">Ürünler, ürün görselleri/varyasyonları, markalar, kategoriler ve katalog bağlantıları tek işlemde temizlenir. Sistemin zorunlu ana kategorisi korunur. Siparişler, müşteriler, demo mesajları ve ilişkili demo kayıtları da silinir. Yönetici hesabı, tema, modüller ve site ayarları korunur.</p>
  <form method="post"><input type="hidden" name="token" value="{$adminToken|escape}">
    <button type="submit" name="cleanupCatalog" value="all" class="btn btn-danger btn-lg js-admin-confirm" data-confirm-title="Tüm demo kataloğu tamamen silinsin mi?" data-confirm-message="Demo ürünleri, görselleri, markalar, kategoriler, siparişler, müşteriler, adresler, mesajlar ve ilişkili demo kayıtları kalıcı olarak silinecek. Yönetici hesabı, tema, modüller ve site ayarları korunacak. Devam etmek istiyor musunuz?">TÜM DEMO KATALOĞUNU SİL</button>
  </form>
</div>
<div class="row g-3">
  <div class="col-lg-4"><div class="admin-panel p-3 h-100">
    <h5>Tüm Ürünleri Sil</h5><div class="display-6 mb-3">{$cleanupCounts.products}</div>
    <form method="post"><input type="hidden" name="token" value="{$adminToken|escape}">
      <button type="submit" name="cleanupCatalog" value="products" class="btn btn-danger js-admin-confirm" data-confirm-title="Tüm ürünler kalıcı olarak silinsin mi?" data-confirm-message="Tüm ürünler, ürün görselleri, varyasyonları ve seçenekleri silinecek. Bu işlem geri alınamaz.">Tüm Ürünleri Kalıcı Olarak Sil</button>
    </form>
  </div></div>
  <div class="col-lg-4"><div class="admin-panel p-3 h-100">
    <h5>Tüm Markaları Sil</h5><div class="display-6 mb-3">{$cleanupCounts.brands}</div>
    <form method="post"><input type="hidden" name="token" value="{$adminToken|escape}">
      <button type="submit" name="cleanupCatalog" value="brands" class="btn btn-danger js-admin-confirm" data-confirm-title="Tüm markalar silinsin mi?" data-confirm-message="Marka kayıtları ve çevirileri kalıcı olarak silinecek. Bağlı ürün varsa işlem güvenlik için durdurulur.">Tüm Markaları Kalıcı Olarak Sil</button>
    </form>
  </div></div>
  <div class="col-lg-4"><div class="admin-panel p-3 h-100">
    <h5>Tüm Kategorileri Sil</h5><div class="display-6 mb-3">{$cleanupCounts.categories}</div>
    <form method="post"><input type="hidden" name="token" value="{$adminToken|escape}">
      <button type="submit" name="cleanupCatalog" value="categories" class="btn btn-danger js-admin-confirm" data-confirm-title="Tüm kategoriler silinsin mi?" data-confirm-message="Ana kategori dışındaki kategoriler, çevirileri ve kategori görselleri silinecek. Bağlı ürün varsa işlem güvenlik için durdurulur.">Tüm Kategorileri Kalıcı Olarak Sil</button>
    </form>
  </div></div>
</div>
