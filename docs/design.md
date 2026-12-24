# iconshed: tasarım belgesi

> claude.ai'deki tasarım belgesinin 18 Aralık 2026 dışa aktarımı. Görseller metin olarak eklendi.
>
> **24 Aralık 2026:** İlk sürüm yalnızca `icons:list` ve `icons:check` komutlarını içerir. Kapsam, taranacak yerler, çıkış kodları ve Laravel Rust için geçerli kararlar [ADR-0007](adr/0007-first-release-scope.md)’dedir. Aşağıdaki bölümler ve yol haritası henüz buna göre güncellenmedi. İncelemelerde bulunan açık konular ve öneriler: [bilinen bulgular](known-findings.md).

18 Aralık 2026 · Gökberk

## Amaç

Paket iki işi birlikte yapar. Iconify’daki her ikonu adıyla kullandıran bir ikon kütüphanesidir; aynı zamanda projede gerçekten kullanılan ikonları Blade ve PHP kodundan bulur, yalnızca onları projeye SVG olarak yazar ve kullanılmayanları siler. Hedef: tüm setleri kurmak yerine medyan projenin kullandığı 23 ikonu tutmak.

- **Kimin için:** blade-icons, Filament veya kendi SVG klasörünü kullanan Laravel projeleri. v0.2’den itibaren Laravel Rust projeleri.
- **Geliştiriciye kazancı:** Tek paketle tüm Iconify ikonlarına erişim, ikonların sürüm kontrolünde görünmesi, CI’da eksik veya fazla ikonun yakalanması.
- **Sunucuya kazancı:**
  - Set paketleri `vendor` içinden çıkar: set başına 1.288-9.072 SVG ve diskte 6-36 MB; projelerde ortalama 2 set kurulu.
  - `composer install` hızlanır, Docker imajı küçülür (süre ve boyut farkı ölçülecek).
  - Inode limiti olan paylaşımlı hostinglerde binlerce küçük dosya ortadan kalkar.
  - Canlı ortam Iconify’a hiç istek atmaz; Unicon’daki ilk render beklemesi ve dış bağımlılık yoktur.
- **Ziyaretçiye kazancı:** Varsayılan modda HTML değişmez, çünkü Blade zaten yalnızca sayfadaki ikonu basar. Sprite modu (v0.2) aynı ikonun sayfada tekrarlandığı durumlarda HTML’i küçültür; ne kadar küçülttüğü ölçülecek.
- **Ad:** `iconshed`. 18 Aralık 2026’da Packagist, crates.io, npm, GitHub ve Iconify set öneklerinde boş olduğu doğrulandı. Paket `gkberk97/iconshed`, Rust crate’i `iconshed` olur.
- **Lisans:** MIT.

## Ölçümden gelenler

Medyan proje 23 farklı ikon kullanıyor ama 1.288 ile 9.072 arası SVG içeren setler kuruyor. İkonların çoğu Blade’de değil, PHP dizelerinde duruyor. Bu iki bulgu tasarımın ana kararlarını belirliyor.

**Grafik (metin hali): set paketindeki SVG sayısı, medyan projenin kullandığı 23 ikonla karşılaştırma**

| Set paketi | SVG sayısı | Diskte |
| --- | --- | --- |
| Phosphor (`codeat3/blade-phosphor-icons`) | 9.072 | 36 MB |
| Tabler (`secondnetwork/blade-tabler-icons`) | 8.311 | 33 MB |
| Remix (`andreiio/blade-remix-icon`) | 3.229 | 13 MB |
| Lucide (`mallardduck/blade-lucide-icons`) | 2.904 | 12 MB |
| Font Awesome (`owenvoke/blade-fontawesome`) | 2.888 | 12 MB |
| Bootstrap Icons (`davidhsianturi/blade-bootstrap-icons`) | 2.078 | 9 MB |
| Heroicons (`blade-ui-kit/blade-heroicons`) | 1.288 | 6 MB |
| *Medyan projenin kullandığı* | *23* | |

En sık kurulan set Heroicons (196 projede); medyan proje bu setin yalnızca %1,8’ini kullanıyor.

**Örneklem:** GitHub kod aramasıyla `composer.json` dosyasında `laravel/framework` ve blade-icons ailesinden ya da Filament’ten bir paket isteyen 752 depo toplandı. Kopyalar ve küçük projeler (20’den az Blade ve 60’tan az `app/` PHP dosyası) çıkınca 606 proje kaldı; 567’si ikonları adla çağırıyor. Ölçüm tarihi: 18 Aralık 2026.

| Bulgu | Değer | Tasarıma etkisi |
| --- | --- | --- |
| Projede farklı ikon | Medyan 23, %75’lik dilim 58, %90’lık dilim 121 | Çıktı küçük kalır; tarama sonucu kolay incelenir |
| Kurulu ikon seti paketi | Medyan 1, ortalama 2; 197 projede 2 veya daha fazla | Birden çok seti aynı anda yönetmek gerekli |
| İkonların çoğu PHP dizelerinde olan proje | 282 / 567 | PHP taraması ilk sürümün çekirdeği |
| Filament kullanan / enum kullanan | 278 / 66 | Filament dizeleri ve `Heroicon` enum eşlemesi ilk sürümde |
| En az bir dinamik ikon kullanan | 287 / 567 (%51) | `--prune` izin listesi olmadan silmez |
| Dinamik kullanımın payı | Medyan %0,4; %90’lık dilim %13,9 | Dinamik adlar azdır ama kaçırılırsa canlıda ikon kaybolur |
| Kendi SVG sistemini kuran | 82 / 567 (%14) | Tarama kalıpları yapılandırılabilir olmalı |

**Toplam kullanım:** 75.573 PHP dizesi, 20.603 Blade bileşeni, 3.879 kendi sistem çağrısı, 1.942 `@svg`, 1.650 Filament enumu ve 3.552 dinamik kullanım.

**Sınırlar:** GitHub her sorguda en çok 100 sonuç veriyor ve yıldıza göre süzülemiyor. `app/` dışındaki PHP klasörleri taranmadı; bu yüzden PHP payı olduğundan az ölçülmüş olabilir. Sayımlar desenle yapıldı ve katı/geniş iki önek listesiyle aynı sonucu verdi.

## Kapsam

v0.1, ikonları adla çağıran projelerin tamamını kapsar: Blade, PHP dizeleri ve Filament. İkon fontları ve elle yazılmış `<svg>` sonraki sürümlere kalır.

| Özellik | Sürüm | Gerekçe |
| --- | --- | --- |
| Blade bileşeni, `@svg`, `svg()` taraması | v0.1 | blade-icons’ın temel yazımı |
| PHP dize taraması (`->icon('heroicon-o-home')`) | v0.1 | Toplam kullanımın çoğu |
| Filament `Heroicon` enum eşlemesi | v0.1 | 66 projede var |
| Yapılandırılabilir kalıplar (`@icon(...)` gibi) | v0.1 | Projelerin %14’ü kendi sistemini kurmuş |
| `sync`, `--prune`, `--dry-run`, `check` | v0.1 | Paketin çekirdeği |
| Kilit dosyası ve lisans dosyası | v0.1 | Güvenli silme ve lisans uyumu için şart |
| Kütüphane modu (bileşen, geliştirmede indirme) | v0.1 | Set paketlerinin yerini alır; kurulumu tek pakete indirir |
| SVG sprite çıktısı | v0.2 | Ziyaretçiye giden HTML’i küçültebilecek tek özellik |
| `FilamentIcon::resolve` takma adları | v0.2 | Yalnızca 8 projede |
| Laravel Rust crate’i | v0.2 | Laravel Rust kararlı sürüme geçtikten sonra |
| İkon fontundan SVG’ye geçiş | v0.3 | Projelerin %24’ü font kullanıyor; HTML’i değiştiren bir dönüştürücü gerektirir |
| Elle yazılmış `<svg>` bölümlerini sete taşıma | Kapsam dışı | Otomatik eşleme güvenilir değil |
| Laravel dışı PHP projeleri | Kapsam dışı | Komutlar Artisan üzerinden çalışır |

**Desteklenecek sürümler:** PHP 8.2+, Laravel 11-13. Laravel 11 artık güvenlik yaması almıyor; desteğin gerekçesi ve sınırları [ADR-0003](adr/0003-support-laravel-11.md)’te.

### Neden SVG: ikon fontuyla karşılaştırma

İkon fontunun tek güçlü yanı, tek dosyayla binlerce ikonu sınıf adıyla ve derleme adımı olmadan kullanabilmek. Diğer her ölçütte SVG önde; v0.3’teki geçiş özelliğinin gerekçesi bu.

|  | İkon fontu (Font Awesome) | SVG |
| --- | --- | --- |
| İndirilen veri | Sayfada 3 ikon olsa da set: CSS 22 KB (gzip) + solid font 117 KB (woff2) | Yalnızca kullanılanlar: 20 Lucide ikonu 1,3 KB (gzip) |
| Yüklenirken | Font gelene kadar boş veya kare; font engellenirse kalıcı bozuk | HTML ile gelir |
| Renk ve netlik | Tek renk; küçük boyutta bulanıklaşabilir, satır hizası kayar | Tek veya çok renk; her boyutta net |
| Erişilebilirlik | Her ikona `aria-hidden` gerekir | `<title>` veya `aria-label` ile anlamlı ad |
| Önbellek | Font bir kez iner, sonra her sayfada önbellekten | Inline SVG her sayfada tekrar gelir; sprite dosyası önbelleğe alınır |

Boyutlar bu çalışmada örnek bir sayfanın derlenmesiyle ölçüldü (18 Aralık 2026).

## Komutlar

Üç komut yeterli: `sync` projeyi kodla eşitler, `check` CI’da farkı bildirir, `list` ne bulunduğunu gösterir. Silme yalnızca `sync --prune` ile ve açık onayla olur.

```bash
php artisan icons:sync                 # eksikleri indirir, kilit dosyasını günceller
php artisan icons:sync --dry-run       # ne indirileceğini ve silineceğini gösterir, dosyaya dokunmaz
php artisan icons:sync --prune         # kullanılmayanları gösterir, onay alınca siler
php artisan icons:sync --prune --force # onay sormadan siler (CI veya script için)
php artisan icons:check                # eksik veya fazla ikon varsa sıfırdan farklı kodla çıkar
php artisan icons:list                 # bulunan ikonlar, bulunduğu dosyalar, set ve lisans
```

**Çıkış kodları:** `0` fark yok, `1` eksik ikon var, `2` fazla ikon var, `3` taranamayan dinamik kullanım izin listesinde yok. CI adımı bu kodlara göre başarısız olur.

**Örnek GitHub Actions adımı:**

```yaml
- run: php artisan icons:check
```

`check` ağa çıkmaz. Yalnızca kodu, kilit dosyasını ve diskteki SVG’leri karşılaştırır; böylece CI’da Iconify’a bağımlı olmaz.

## Kütüphane modu

Paket set paketlerinin yerini alır: geliştirmede Iconify’daki her ikon adıyla yazılır ve ilk kullanıldığında projeye iner; canlıda yalnızca projedeki dosyalar okunur. Bu mod Unicon’un yaptığı işi kapsar, ama indirmeyi canlıdan geliştirmeye taşır.

| Ortam | Davranış |
| --- | --- |
| Geliştirme (`APP_ENV=local`) | `<x-iconify name="lucide:house" />` yazılır. İkon projede yoksa ilk render’da Iconify’dan indirilir, `resources/svg` ve kilit dosyasına yazılır |
| CI | `icons:check` eksik veya fazla ikonda hata verir |
| Canlı | Ağa çıkılmaz. Eksik ikon için yedek ikon gösterilir ve log yazılır. Canlıda indirme config’le açılabilir, varsayılanı kapalı |

- **Unicon’dan farkı:** Unicon ikonu canlıda ilk render’da indirip `storage` içinde önbelleğe alır. Bu pakette ikon geliştirmede projeye yazılır ve git’te görünür; canlı ortamın Iconify’a bağımlılığı yoktur.
- **Uyumluluk:** İndirilen ikonlar blade-icons setleri olarak kaydedilir. Bu yüzden `<x-heroicon-o-home />`, `@svg(...)` ve Filament dizeleri değişmeden çalışır; `set:ad` biçimindeki Iconify yazımı bunlara ek olarak gelir.
- **Bileşen adı:** blade-icons kendi `<x-icon>` bileşenini zaten tanımlıyor (config’te `components.default`). Çakışmamak için ayrı bir ad gerekir; çalışma adı `<x-iconify>`.
- **Render sırasında indirme:** Kısa bir zaman aşımı vardır (config’ten). İndirme başarısız olursa yedek ikon gösterilir ve aynı ikon için istek bir sonraki `sync`’e kadar tekrarlanmaz.
- **Taramayla ilişkisi:** Render sırasında inmeyen ikonlar (hiç açılmamış sayfalar, Filament dizeleri) `sync` ile tamamlanır. İkisi aynı kilit dosyasını kullanır.

## Tarayıcı mimarisi

Tarama tek bir düzenli ifadeyle değil, bağımsız çıkarıcılarla yapılır. Her çıkarıcı bir yazım biçimini tanır ve aynı biçimde bir sonuç döndürür: ikon adı, dosya, satır, kesin mi dinamik mi.

**Diyagram (metin hali): tarama akışı. Tarama ağa çıkmaz; yalnızca sync eksik ikonları indirir.**

```
Kaynak dosyalar (Blade, PHP, config)
  → Çıkarıcılar (7 yazım biçimi, dosya ve satır)
  → Ad çözümleyici (önek, enum, izin listesi)  --kesin adlar-->
  → Fark (kod ile icons.lock.json)
       ├─ sync:  eksik ikonlar → İndirici (Iconify, yalnızca sync'te) → Yazıcı (SVG, kilit, LICENSES.md)
       └─ CI:    icons:check (ağsız, çıkış kodu 0-3)
```

Fark adımı iki yola ayrılır: `sync` eksikleri indirip yazar, `check` yalnızca sonucu çıkış koduyla bildirir.

| Çıkarıcı | Tanıdığı yazım | Dosya |
| --- | --- | --- |
| `BladeComponent` | `<x-heroicon-o-home />`, `<x-icon name="lucide:house" />` | `*.blade.php` |
| `BladeDirective` | `@svg('heroicon-o-home')`, `svg('...')` | `*.blade.php`, `*.php` |
| `BladeString` | `icon="heroicon-o-home"` gibi bilinen önekli dizeler ([ADR-0004](adr/0004-blade-string-extractor.md)) | `*.blade.php` |
| `PhpString` | `'heroicon-o-home'` gibi bilinen önekli dizeler | `*.php` (Blade hariç) |
| `FilamentEnum` | `Heroicon::OutlinedHome`, `Heroicon::Home` | `*.blade.php`, `*.php` |
| `Custom` | Config’te tanımlanan kalıp, örneğin `@icon('lock')` | Config’te belirtilen |
| `Annotation` | `{{-- icons: lucide:sun lucide:moon --}}` veya `// icons: ...` | Tümü |

**Taranacak yerler:** Varsayılan `app/`, `resources/views/`, `routes/` ve `config/`. `Modules/` veya `packages/` gibi ek klasörler config’ten eklenir; Composer ve npm bağımlılıkları (`vendor/`, `node_modules/`) ile kökteki `storage/` dışarıda kalır. Tek istisna: taranan bir klasördeki dosya, proje içinde bu klasörlerden birindeki bir dosyaya işaret eden bir sembolik linkse okunur, çünkü o dosya bilerek linklenmiştir. Proje dışındaki bir dosyaya işaret eden link uyarıyla atlanır; linklenmiş bir klasör izlenmez, uyarı verilir. Ayrıntı [ADR-0002](adr/0002-excluded-directories.md)’de.

**Bilinen önekler:** Hangi dizenin ikon olduğu, projede kurulu setlerin öneklerinden bilinir: blade-icons config’i ve kilit dosyası. Hiç set yoksa ilk 7 setin önekleri kullanılır; sonradan eklenecek set config’te belirtilir, listede olmayan bir setin öneki görülürse `sync` ve `check` uyarır ([ADR-0005](adr/0005-prefix-list-fallback.md)). Rastgele bir dize (örneğin `'line-through'`) ancak öneki bir sete aitse ikon sayılır. Ölçümde kısa öneklerin yanlış eşleşme ürettiği görüldü.

**Filament enum eşlemesi:** `Heroicon::OutlinedStar` → `heroicon-o-star`. `Heroicon::Star` ise katı (solid) ikondur ve Filament boyutunu bağlama göre seçer. Bu yüzden katı bir enum, katı ikonun tüm boyutlarını kilit dosyasına ekler. Hangi boyut adlarının gerektiği Filament kaynağından doğrulanacak (açık karar).

**Dinamik adlar:** `:name="$icon"`, `name="{{ $icon }}"`, `@svg($icon)` ve `->icon(fn ...)` gibi biçimler bulunur ama adı çıkarılmaz. Dosya ve satırıyla “çözülemeyen” olarak raporlanır. Bunların kullanabileceği ikonlar izin listesinden veya yorum notundan gelir.

**Hata davranışı:** Okunamayan veya bozuk bir dosya taramayı durdurmaz; uyarı olarak raporlanır. Unicon’da görülen hata, yani ikon içermeyen dosyada çökme, testle engellenir.

## Çıktı ve kilit dosyası

İkonlar `resources/svg/<set>/<ad>.svg` olarak yazılır ve blade-icons bunları kendi config’iyle okur. Böylece projedeki `<x-heroicon-o-home />` yazımları hiç değişmez; yalnızca set paketi (`blade-ui-kit/blade-heroicons` gibi) kaldırılır.

**blade-icons bağlantısı:** blade-icons her set için bir önek ve klasör ister; önek benzersiz olmalı ve tire içermemeli ([blade-icons README](https://github.com/driesvints/blade-icons)). Paket config’e her kullanılan set için bir giriş ekler:

```php
// config/blade-icons.php
'sets' => [
    'heroicons' => ['path' => 'resources/svg/heroicons', 'prefix' => 'heroicon'],
    'lucide'    => ['path' => 'resources/svg/lucide',    'prefix' => 'lucide'],
],
```

**Kilit dosyası (`icons.lock.json`):** Paketin indirdiği her ikonu kaydeder. Silme kararı yalnızca buna dayanır.

```json
{
  "version": 1,
  "source": "iconify",
  "sets": {
    "heroicons": { "iconify": "heroicons", "version": "2.2.0", "license": "MIT" }
  },
  "icons": {
    "heroicon-o-home": {
      "file": "resources/svg/heroicons/o-home.svg",
      "iconify": "heroicons:home",
      "sha256": "…",
      "reason": "scanned"
    }
  }
}
```

- `reason`: `scanned` (kodda bulundu), `allowlist` (izin listesinden) veya `annotation` (yorum notundan).
- `sha256`: Dosya elle değiştirilmişse `sync` üzerine yazmaz, uyarır.
- Set sürümü kayıtlı olduğu için aynı kilit dosyası her makinede aynı SVG’leri üretir.

**Ad eşlemesi:** blade-icons adı (`heroicon-o-home`) ile Iconify adı (`heroicons:home`) her sette aynı kuralı izlemez. Her set için küçük bir eşleme sınıfı olur; ilk sürüm ölçümde en çok görülen 7 seti kapsar: Heroicons, Font Awesome, Lucide, Remix, Tabler, Phosphor, Bootstrap Icons.

## Silme güvenliği

`--prune` varsayılan olarak hiçbir şey silmez: önce listeyi gösterir, onay ister. Projelerin %51’inde dinamik ikon olduğu için yanlış bir silme canlıda kaybolan ikon demektir.

1. **Yalnızca kendi dosyaları:** Kilit dosyasında olmayan SVG’ye asla dokunmaz. Elle eklenen ikonlar güvendedir.
2. **Dinamik kullanım varsa durur:** Çözülemeyen dinamik kullanım bulunduğunda ve izin listesi boşsa `--prune` silmeyi reddeder, kullanımları dosya ve satırıyla listeler.
3. **İzin listesi:** `config/iconshed.php` içindeki `keep` dizisi veya kodda `{{-- icons: ... --}}` notu. İkisi de kilit dosyasında `allowlist` / `annotation` nedeniyle tutulur.
4. **Onay:** Etkileşimli terminalde liste gösterilir ve onay istenir. Etkileşimsiz ortamda (CI) `--force` olmadan silmez.
5. **Geri alınabilirlik:** Silme yalnızca projedeki dosyaları etkiler; git geçmişi ve kilit dosyası sayesinde `git restore` ile geri gelir. Paket ayrıca bir yedek klasörü tutmaz.
6. **Aynı ikonu başka set kullanıyorsa:** Dosya başına değil, kilit dosyasındaki ad başına karar verilir; iki ad aynı dosyayı gösteriyorsa ikisi de kullanılmadıkça silinmez.

## İkon kaynağı ve lisanslar

Varsayılan kaynak Iconify API’dir; ağ erişimi olmayan ortamlar için yerel bir Iconify JSON dosyası da kaynak olarak verilebilir. Her iki durumda da indirme yalnızca `sync` sırasında olur, uygulama çalışırken ağa çıkılmaz.

- **İkon verisi:** Aynı setten birden çok ikon tek istekte alınır (`/<set>.json?icons=a,b,c`), böylece 23 ikonluk bir proje birkaç istekle eşitlenir.
- **Set bilgisi ve lisans:** Iconify’ın `/collections` uç noktası her set için ad, sürüm, yazar ve lisansı (SPDX kodu ve bağlantı) döndürür ([Iconify API belgesi](https://iconify.design/docs/api/collections.html)). Paket bunu kilit dosyasına yazar.
- **Lisans dosyası:** `resources/svg/LICENSES.md` her kullanılan set için lisansı, yazarı ve bağlantıyı listeler. Atfı zorunlu tutan lisanslarda (örneğin CC BY 4.0) `icons:list` uyarı verir.
- **Kendi sunucusu:** Iconify API adresi config’ten değiştirilebilir; kendi Iconify sunucusunu kuranlar onu kullanır.
- **Hata durumu:** İkon kaynakta yoksa `sync` hata verir ve adı dosya/satırla gösterir. Unicon’daki gibi her render’da tekrar denenen bir istek olmaz, çünkü çalışma anında ağ kullanılmaz.

## Laravel Rust ve ortak spesifikasyon

Laravel Rust desteği v0.2’de ayrı bir Rust crate’i olarak gelir. PHP paketiyle kod değil, spesifikasyon ve test verisi paylaşır; crate, Laravel Rust kararlı sürüme geçmeden yayınlanmaz.

**Durum:** Laravel Rust 1 Aralık 2026’da beta olarak duyuruldu; ekip yaklaşık 6-8 haftalık geri bildirimden sonra kararlı sürüm ilan etmeyi planlıyor ([Laravel blog](https://laravel.com/blog/laravel-rust-and-laravel-cloud-for-every-framework)).

**Ortak olanlar** (depoda `spec/` klasörü):

- Kilit dosyası biçimi ve JSON şeması
- Set adı eşlemeleri (blade-icons adı ile Iconify adı) JSON verisi olarak
- Yorum notu sözdizimi ve config anahtar adları
- Korpus testleri: aynı girdi, aynı beklenen çıktı; iki uygulama da bunlardan geçer

**Dile özgü olanlar:** tarayıcılar, komutlar ve şablon bileşeni. Unicon’un Rust portu şablonlarda `{{ icon("heroicons:clock") }}` biçimini kullanıyor; Rust tarayıcısı bu biçimle başlar.

**Neden tek bir Rust çekirdeği değil:** PHP kullanıcısı için platforma özel ikili dosya dağıtmak gerekir ve hız kazancı yoktur. 752 projelik ölçümün tamamı 49 saniyede tarandı; tek bir proje saniyenin altında kalır.

**Açık soru:** Laravel Rust duyurusu Inertia ile React, Vue ve Svelte desteğini öne çıkarıyor, sunucu şablon motorundan söz etmiyor. Rust projelerinde ikonların çoğu JavaScript bileşenlerinde duruyorsa Rust tarayıcısının JS/TS dosyalarını da taraması gerekir. Kararlı sürümden sonra birkaç açık kaynak Laravel Rust projesinde ölçülecek.

**Rakip:** Unicon’un Rust portu (0.1.0) var; kilit dosyası, `--prune` ve CI denetimi yok.

## Test ve kabul ölçütleri

v0.1, ölçümde kullanılan 606 projelik kümede sıfır kaçırılan sabit ikonla yayınlanır. Bu küme paketin regresyon testi olur.

| Ölçüt | Hedef | Nasıl ölçülür |
| --- | --- | --- |
| Kaçırılan sabit ikon | 0 | 20 projede elle hazırlanmış doğru listeyle karşılaştırma |
| Yanlış bulunan ikon | Proje başına en çok 1 | Aynı 20 proje |
| Dinamik kullanım tespiti | %100 raporlanır | Aynı 20 proje; ad çıkarılması beklenmez |
| Canlı ortamda dış istek | 0 | `Http::preventStrayRequests` ile canlı ortam testi |
| Tarama süresi | 1.000 Blade + 1.000 PHP dosyasında 2 saniyenin altında | Sabit makinede 5 koşunun medyanı |
| `check` süresi | 1 saniyenin altında | Aynı yöntem |
| Bellek | 128 MB altında | `memory_get_peak_usage` |
| Deploy boyutu | Hedef yok; set paketli haliyle karşılaştırılıp README’ye yazılır | 5 projede `vendor` + `resources/svg` boyutu ve dosya sayısı |
| `composer install --no-dev` süresi | Hedef yok; karşılaştırılır | Aynı 5 proje, GitHub Actions’ta 5 koşu |
| Sprite modunda HTML boyutu (v0.2) | Hedef yok; karşılaştırılır | Tekrar eden ikonlu 3 sayfada inline ile sprite |

Performans hedefleri ilk ölçümle birlikte güncellenecek tahminlerdir: şu an gerçek bir ölçüm yok.

**Test katmanları:**

- **Birim:** Her çıkarıcı için küçük Blade/PHP parçaları; Unicon PR’ında bulunan durumlar (ikonsuz dosya, `name` sırası, `{{ $icon }}`) dahil.
- **Özellik:** Orchestra Testbench ile geçici bir uygulamada `sync`, `--prune`, `check`; Iconify istekleri `Http::fake` ile.
- **Korpus:** 606 projenin tarama sonucu anlık görüntü olarak saklanır; tarama değişince fark görülür.
- **CI matrisi:** PHP 8.2-8.4, Laravel 11-13, Ubuntu ve Windows. Windows işi yol ayraçlarını ve satır sonlarını yakalar.

## Geliştirme ortamı

Proje WSL’in kendi dosya sisteminde geliştirilir; Windows uyumluluğu CI’daki Windows işiyle denetlenir. WSL, sonuçların doğruluğunu etkilemez; yalnızca mutlak süre ölçümlerini etkiler.

| Konu | WSL’de geliştirme | Etkisi |
| --- | --- | --- |
| Tarama doğruluğu (kaçırılan / yanlış ikon) | Aynı sonuç | Yok: tarama deterministik, dosya içeriğine bağlı |
| Test sonuçları | Aynı sonuç | Yok; CI zaten Linux üzerinde çalışır |
| Mutlak süre (saniye) | Makineye özgü | Var: sayılar başka makineye taşınamaz |
| Göreli karşılaştırma (eski sürüm / yeni sürüm) | Geçerli | Aynı makine ve aynı koşullarla ölçülürse yok |
| Dosya `/mnt/c` altındaysa | Belirgin yavaş | Var: dosya erişimi Windows diskine çevrilir |
| Windows’a özgü hatalar (yol ayracı, büyük/küçük harf, CRLF) | Görünmez | Var: CI’da Windows işi şart |

**Ölçüm kuralları:**

1. Kod ve korpus WSL’in kendi dosya sisteminde durur (`/contributed-projects` gibi), `/mnt/c` altında değil.
2. Her performans ölçümü 5 kez koşulur, medyan yazılır; ilk koşu ısınma olarak atılır.
3. Ölçümün yanına ortam yazılır: işlemci, PHP sürümü, OPcache açık/kapalı, WSL veya CI.
4. README’deki sayılar GitHub Actions üzerinde üretilir; herkesin tekrar edebileceği tek ortam o.
5. Karşılaştırmalar (örneğin Unicon’un taramasıyla) aynı ortamda, aynı korpusla yapılır.

## Riskler ve açık kararlar

En büyük risk teknik değil: insanların set paketlerini kaldırıp bu akışa geçmeye değer bulup bulmayacağı. Kazanç ziyaretçiye değil geliştiriciye gidiyor.

| Risk | Etki | Önlem |
| --- | --- | --- |
| Kaçırılan dinamik ikon canlıda kaybolur | Yüksek | `--prune` dinamik kullanım varken izin listesi olmadan silmez |
| Render sırasında indirme canlıya sızar | Yüksek | Yalnızca `APP_ENV=local`; canlı ortamda sıfır dış istek testle doğrulanır |
| Talep düşük kalır | Yüksek | README’de ölçüm sayıları ve geçiş kılavuzu; ilk kullanıcılar kendi projelerin |
| blade-icons ve Iconify adları setten sete farklı | Orta | Set başına eşleme verisi ve korpus testi |
| Iconify’daki SVG, set paketindekiyle birebir aynı değil | Orta | 7 sette görsel karşılaştırma testi; fark varsa set paketinin GitHub kaynağı ikinci kaynak olur |
| Filament sürüm değişikliğinde enum adları değişir | Orta | Enum eşlemesi Filament kaynağından üretilir, CI’da güncel sürümle denetlenir |
| Laravel Rust API’si kararlı sürüme kadar değişir | Orta | Rust crate’i kararlı sürümden sonra; o zamana kadar yalnızca ortak spesifikasyon |
| İki uygulamanın bakım yükü | Orta | Ortak korpus testleri; mantık farklılaşırsa CI yakalar |

**Açık kararlar:**

- [ ] Adı ayırmak: GitHub’da `gkberk97/iconshed` deposu ve Packagist’e ilk sürüm
- [ ] Kütüphane bileşeninin adı (çalışma adı `<x-iconify>`; blade-icons’un `<x-icon>` bileşeniyle çakışmamalı)
- [ ] Katı `Heroicon` enumunun hangi boyut adlarına açılacağı (Filament kaynağından doğrulanacak)
- [x] Desteklenecek en eski Laravel sürümü: 11 ([ADR-0003](adr/0003-support-laravel-11.md))
- [ ] Iconify’daki SVG ile set paketindeki SVG aynı mı (7 sette ölçülecek)
- [ ] Config dosyasının adı ve `keep` listesinin biçimi
- [ ] Laravel Rust projelerinde ikonların nerede durduğu: şablon mu, JS bileşeni mi (kararlı sürümden sonra ölçülecek)

## Yol haritası

v0.1 yaklaşık yedi haftada, 4 Şubat 2027’de yayınlanabilir; kütüphane modu takvime bir hafta ekliyor. Tarihler hedeftir; kabul ölçütleri geçmeden yayın yapılmaz. Laravel Rust crate’i v0.2’de, Laravel Rust kararlı sürüme geçtikten sonra gelir.

**Yol haritası (metin hali): v0.1 hedefi 4 Şubat 2027, kabul ölçütleri geçerse. Tarihler hedeftir.**

| Aşama | Tarih | İçerik | Kapı (aşama sonunda) |
| --- | --- | --- | --- |
| Tasarım | 18-24 Aralık 2026 | Bu belge, açık kararlar | Ad seçildi |
| Çekirdek | 25 Aralık 2026 - 7 Ocak 2027 | Çıkarıcılar, kilit dosyası | |
| Komutlar | 8-21 Ocak 2027 | sync, prune, check, list ve kütüphane bileşeni | |
| Doğrulama | 22-28 Ocak 2027 | 20 projede doğru liste, süre ölçümü | Kabul ölçütleri geçti |
| Yayın | 29 Ocak - 4 Şubat 2027 | Packagist, README, duyuru | |

Sonra: v0.2 sprite, Filament takma adları ve Laravel Rust crate'i · v0.3 ikon fontundan SVG'ye geçiş.

Geliştirme WSL’deki Claude Code ajanlarıyla, her aşama için ayrı sprint kartlarıyla yürütülebilir; bu belge kartların kaynağı olur.
