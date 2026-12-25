# iconshed: tasarım belgesi

> 18 Aralık 2026’da yazıldı, 25 Aralık 2026’da ilk sürümün kapsamına göre yenilendi ([ADR-0007](adr/0007-first-release-scope.md)). İndirme ve silmeyi de içeren ilk tasarımın tam metni: [24 Aralık 2026’ya kadarki sürüm](https://github.com/gkberk97/iconshed/blob/889c20ff2f11179f20652228bc90f5b43e195c94/docs/design.md).
>
> **Öneri** diye işaretlenen yerler henüz kararlaştırılmadı; ayrıntısı, yanında adı geçen karttadır. Onaylanmamış kartlardaki ayrıntılar da öneridir. İncelemelerde bulunan açık konular [bilinen bulgulardadır](known-findings.md).

## Amaç

iconshed, bir Laravel projesinin hangi ikonları kullandığını koddan bulur. İlk sürüm iki soruyu yanıtlar:

- **Hangi ikonlar kullanılıyor, hangi ikon paketi gereksiz?** `icons:list` kullanılan ikonları yerleriyle listeler. Kurulu olup hiç kullanılmayan ikon paketlerini, yani blade-icons’a ikon seti ekleyen Composer paketlerini ayrıca gösterir.
- **Kodda var olmayan bir ikonun adı geçiyor mu?** `icons:check` böyle bir ad bulursa CI’da hata verir.

İlk sürüm yalnızca okur: hiçbir şey indirmez, yazmaz ve silmez.

- **Kimin için:** ikonlarını [blade-icons](https://github.com/driesvints/blade-icons) ile çizen Laravel projeleri. Filament ve Mary UI kullananlar da buna dahildir.
- **Kazancı:**
  - Var olmayan bir ad sayfayı hatayla durdurur: `<x-heroicon-o-home />` gibi bir etikette her zaman; `<x-icon>`, `@svg` ve `svg()` ile çizilirken ise yedek ikon tanımlı değilse. `icons:check` bunu yayından önce yakalar.
  - İkon paketleri büyüktür: ilk 7 set 1.288 ile 9.072 arası SVG içerir ve diskte 6-36 MB tutar. Denemede projelerin kendi istediği 139 ikon paketinden 28’i hiç kullanılmıyordu (60 projenin 15’inde).
  - Hız vaadi yoktur. `php artisan optimize` ikon listesini zaten önbelleğe alır.
- **Neden küçük bir ilk sürüm:** En büyük risk talebin düşük kalmasıdır. Okuyan bir sürüm bunu, dosya silen kısım yapılmadan önce gösterir.
- **Ad:** `iconshed`; paket `gkberk97/iconshed`. **Lisans:** MIT.

## Ölçümden gelenler

Medyan proje 23 farklı ikon kullanır. Hem Blade hem PHP taraması ilk sürümün çekirdeğidir; yalnızca birini okumak ikonların önemli bir bölümünü kaçırır.

**Örneklem:** GitHub kod aramasıyla `composer.json` dosyasında `laravel/framework` ve blade-icons ailesinden ya da Filament’ten bir paket isteyen 752 depo toplandı. Kopyalar ve küçük projeler (20’den az Blade ve 60’tan az `app/` PHP dosyası) çıkınca 606 proje kaldı; 567’si ikonları adla çağırıyor. Ölçüm tarihi 18 Aralık 2026, ham veri [`research/`](../research/README.md) klasöründe.

| Bulgu | Değer | Tasarıma etkisi |
| --- | --- | --- |
| Projede farklı ikon | Medyan 23, %75’lik dilim 58, %90’lık dilim 121 | Sonuç gözle incelenebilir |
| Kurulu ikon seti paketi | Medyan 1, ortalama 2; 197 projede 2 veya daha fazla | Birden çok set birlikte ele alınır |
| İkon adlarının çoğu dizelerde olan proje | 282 / 567 | Bileşen etiketi ve `@svg` aramak yetmez |
| Filament kullanan / `Heroicon` enumunu kullanan | 278 / 66 | İkisi de ilk sürümde tanınır |
| En az bir dinamik ikon kullanan | 287 / 567 (%51) | Dinamik kullanım listelenir, tek başına hata sayılmaz |
| Kendi SVG sistemini kuran | 82 / 567 (%14) | Kendi kalıplarını tanımlama özelliği beklemede |

**Sınırlar (24 Aralık 2026’da düzeltildi):**

- Dize sayımı Blade dosyalarındaki dizeleri de içerir, `app/` dışındaki PHP klasörlerini içermez. Bir projenin yaklaşık 5.990 adlık ikon listesi, kopyalarıyla birlikte dize sayısının yarısından fazlasını oluşturur. Bu yüzden ölçüm “ikonların çoğu PHP dosyalarında” demek için yeterli değildir.
- Kendi sistemini kurduğu sayılan projelerin bir kısmı Mary UI kullanır. Mary UI ikonları blade-icons ile çizer, yalnızca adları kısaltır (`o-key`).

Tarayıcı, bu örneklemden rastgele seçilen 60 projede denenir ([S-103](sprints/S-103-php-string-extractor.md)); listesi ve betiği depoya [S-107](sprints/S-107-corpus-tests.md) ile girer. Bu projelerin PHP dosyalarında 7.551 kesin ve 650 dinamik kullanım var. Kesin olanların 5.990’ı tek bir listededir; o liste sayılmazsa kullanımların yaklaşık üçte biri PHP dosyalarında, gerisi Blade’dedir.

## Kapsam

| Özellik | Durum | Kart |
| --- | --- | --- |
| PHP dosyalarındaki adlar ve ikon çağrıları | yapıldı | [S-103](sprints/S-103-php-string-extractor.md) |
| Blade görünümleri, Mary UI’ın kısa adları | ilk sürüm | [S-102](sprints/S-102-blade-extractors.md) |
| PHP’de bugün kaçan yazımlar: `svg($icon)`, `.=`, enumlar | ilk sürüm (**öneri**) | [S-119](sprints/S-119-missed-php-forms.md) |
| Bütün projenin taranması | ilk sürüm | [S-120](sprints/S-120-scanned-folders.md) |
| Setlerin çalışan uygulamadan okunması | ilk sürüm (**öneri**) | [S-121](sprints/S-121-icon-sets.md) |
| `icons:list` ve `icons:check` | ilk sürüm | [S-122](sprints/S-122-icons-list.md), [S-123](sprints/S-123-icons-check.md) |
| `sync`: kullanılan ikonları projeye yazma, kullanılmayanları silme | ilk sürümden sonra karar verilecek | aşağıdaki bölüm |
| SVG sprite çıktısı, `FilamentIcon::resolve` takma adları, ikon fontundan SVG’ye geçiş | aday, planlanmadı | yok |
| Laravel Rust crate’i | aday, planlanmadı | yok |
| Elle yazılmış `<svg>`, JavaScript dosyaları, Laravel dışı PHP projeleri | kapsam dışı | yok |

**Desteklenecek sürümler:** PHP 8.2+, Laravel 11-13. Laravel 11 artık güvenlik yaması almıyor; desteğin gerekçesi ve sınırları [ADR-0003](adr/0003-support-laravel-11.md)’te. PHP 8.2’nin güvenlik desteği 31 Aralık 2026’da bitiyor; ilk sürümde desteklenip desteklenmeyeceği [S-124](sprints/S-124-first-release.md)’te açık sorudur.

## Komutlar

```bash
php artisan icons:list            # kullanılan ikonlar, dinamik kullanımlar, kullanılmayan ikon paketleri
php artisan icons:check           # kodda var olmayan bir ikonun adı geçiyorsa 1 ile çıkar
php artisan icons:check --strict  # dinamik kullanım varsa da 1 ile çıkar
```

GitHub Actions adımı tek satırdır: `- run: php artisan icons:check`.

| Sonuç | Anlamı | `icons:check` |
| --- | --- | --- |
| Kırık ad | Set kurulu, sette bu ikon yok ve bu kesin | 1 ile çıkar |
| Şüpheli ad | Sette bu ikon yok ama kesin değil: `.=` ile tamamlanıyor veya `'bi-weekly'` gibi ikon olmayan bir dize olabilir | listeler (**öneri**, S-123) |
| Dinamik kullanım | İkon var ama adı koddan okunamıyor: `->icon($icon)` | listeler, `--strict` ile 1 |
| Eksik tarama | Tam taranamayan bir dosya, klasör veya yolda bilinmeyen ikonlar olabilir | uyarır, `--strict` ile 1 (**öneri**, S-123) |
| Kullanılmayan paket | Paketi yalnızca proje istiyor ve öneklerinden hiçbiri bir metin dosyasında geçmiyor (**öneri**, S-122) | hata vermez (**öneri**, S-123) |

- **Çıkış kodu** 0 veya 1’dir.
- **“Kırık” yalnızca kesinse denir.** İlk sürüm hiçbir şey silmediği için yanlış alarm, kaçan bir ikondan daha zararlıdır. Hangi durumun kesin sayılacağı öneridir (S-123).
- **Kabul edilenler:** Proje, kaçınamadığı bir adı, dinamik kullanımı veya tam taranamayan yolu config’te kabul edebilir (**öneri**, S-123).
- Komutların kendi kodu ağa çıkmaz, dosya yazmaz ve silmez. Ama uygulamanın ikon setleri yüklenirken başka paketlerin kodu da çalışır: blade-icons, bir Laravel diskinde duran setin klasörünü o diske sorar; seti ekleyen paket bu klasörü oluşturabilir (S-121).

## Tarayıcı mimarisi

```
Proje dosyaları
  → Dosya bulucu: taranacak dosyalar, atlananlar için uyarı
  → Çıkarıcılar: ikon adı veya dinamik kullanım, dosya ve satır
  → Setler: çalışan uygulamadaki blade-icons setleri (öneri, S-121)
       ├─ icons:list    kullanılanlar, dinamikler, kullanılmayan paketler
       └─ icons:check   kırık ve şüpheli adlar, çıkış kodu 0 veya 1
```

Tarama `src/Core/` içindedir ve Laravel’e bağlı değildir. Komutlar, config ve blade-icons’a erişim `src/Laravel/` içindedir.

**Tanınan yazımlar:**

| Yazım | Örnek | Sonuç | Kart |
| --- | --- | --- | --- |
| Bilinen önekli PHP dizesi | `'heroicon-o-home'` | kesin | S-103 |
| İkon çağrısı, yarım ad | `->icon($icon)`, `'heroicon-o-'.$name` | dinamik | S-103 |
| Blade etiketi | `<x-heroicon-o-home />`, `<x-icon name="heroicon-o-home" />` | kesin | S-102 |
| `@svg` ve `svg()` | `@svg('heroicon-o-home')` | kesin | S-102 |
| Blade’deki diğer dizeler ([ADR-0004](adr/0004-blade-string-extractor.md)) | `icon="heroicon-o-home"` | kesin | S-102 |
| Mary UI kısa adı | `icon="o-key"` | kesin | S-102 |
| Blade’de dinamik ad | `:icon="$icon"`, `name="{{ $icon }}"`, `@svg($icon)`, `<x-dynamic-component>` | dinamik | S-102 |
| PHP’de değişkenle çizim | `svg($icon)`, `$route['icon'] .= '-fill'` | dinamik | S-119 |
| Filament enumu | `Heroicon::OutlinedHome` | kullanılan ikon | S-119 |
| Başka enum veya sabit | `['icon' => Phosphor::ChartBarLight]` | dinamik | S-119 |

Kartı henüz yapılmamış satırların ayrıntısı öneridir. Görünümler için ayrı ayrı üç çıkarıcı yerine, görünümü PHP’ye çevirip var olan çıkarıcıyla okuyan tek bir çıkarıcı önerilir (S-102).

**Nadir yazımlar:** Ölçülen 60 projenin hiçbirinde geçmeyen bir yazım için kod yazılmaz. Böyle bir yazım [README](../README.md)’deki bilinen sınırlara eklenir.

**Taranacak yerler:** Varsayılan olarak bütün proje taranır, çünkü `app/`, `resources/views/`, `routes/` ve `config/` ile sınırlı bir tarama 57 uygulamanın 7’sinde 136 adı kaçırıyordu. Composer ve npm bağımlılıkları (`vendor/`, `node_modules/`) ile kökteki `storage/` dışarıda kalır ([ADR-0002](adr/0002-excluded-directories.md)). `public/`, `bootstrap/`, `tests/`, gizli klasörler ve kökteki dosyaların da dışarıda kalması öneridir (S-120). Taranan bir klasördeki dosya, proje içindeki başka bir dosyaya işaret eden sembolik linkse okunur. Proje dışına işaret eden link ve linklenmiş klasör uyarıyla atlanır.

**Bilinen önekler:** Bir dize ancak öneki bir ikon setine aitse ikon sayılır; `'line-through'` ikon değildir. Bugünkü karar, projede kullanılan setlerin önekleri, hiç set yoksa ilk 7 setin önekleridir ([ADR-0005](adr/0005-prefix-list-fallback.md)). İlk sürüm için öneri, setleri çalışan uygulamadaki blade-icons’tan okumaktır (S-121): böylece projenin kendi setleri ve değiştirdiği önekler de bilinir.

**Hata davranışı:** Okunamayan veya bozuk bir dosya taramayı durdurmaz, uyarı olarak bildirilir. İkon içermeyen dosya hata değildir; bunu bir test güvenceye alır.

## Test ve kabul ölçütleri

| Ölçüt | Hedef | Nasıl ölçülür |
| --- | --- | --- |
| Yanlışlıkla kırık denen ad | 0 | Ölçülen projeler (S-107) |
| Yanlışlıkla kullanılmıyor denen paket | 0 | Ölçülen projeler |
| Kaçırılan ad | 0; istisna yalnızca README’deki bilinen sınırlar | Projenin setlerindeki gerçek ikon adlarıyla yapılan düz metin aramasıyla karşılaştırma |
| Dinamik kullanım | Hepsi bildirilir; istisna yalnızca README’deki bilinen sınırlar | 2-3 projede elle hazırlanmış liste |
| Ağ isteği, yazılan veya silinen dosya | 0 | İki komutun testi |
| Tarama süresi | 1.000 Blade ve 1.000 PHP dosyasında 2 saniyenin altında | 5 koşunun medyanı |
| Bellek | 128 MB’ın altında | `memory_get_peak_usage` |

İlk dört satırın ölçme yolu öneridir (S-107, S-124). Bugünkü PHP çıkarıcısı 1.000 PHP dosyasını (3,0 MB) iki ölçümde 508 ve 534 ms’de taradı; ortam ve ayrıntı [S-103](sprints/S-103-php-string-extractor.md)’tedir. Blade dosyaları henüz okunmuyor.

**Test katmanları:** her yazım için birim testi; komutlar için Orchestra Testbench; paketin yeni bir Laravel uygulamasına kurulduğu test (`tests/EndToEnd/install.sh`); ölçülen projelerle, elle çalıştırılan karşılaştırma. **CI:** PHP 8.2-8.4, Laravel 11-13, Ubuntu ve bir Windows işi. PHP 8.5 ve 8.6’yı [S-117](sprints/S-117-small-fixes.md) ekler. Ölçüm kuralları [AGENTS.md](../AGENTS.md)’dedir.

## İlk sürümden sonra: `sync`

İlk tasarımın ikinci yarısı, kullanılan ikonları projeye SVG olarak yazıp ikon paketlerinin yerini almaktı. Yapılıp yapılmayacağına ve hangi biçimde yapılacağına ilk sürümden sonra karar verilecek. O planın ana hatları:

- `icons:sync` eksik ikonları `resources/svg/` altına yazar, blade-icons onları oradan okur. `<x-heroicon-o-home />` gibi yazımlar değişmez.
- `icons.lock.json` paketin yazdığı her dosyayı kaydeder. Şema taslağı [`spec/lock.schema.json`](../spec/lock.schema.json).
- `--prune` yalnızca bu dosyada kayıtlı olanları, onay alarak siler; onay soracak terminal yoksa `--force` ister. Dinamik kullanım varken izin listesi boşsa veya bir dosya tam taranamadıysa hiçbir şey silmez (ikincisi 24 Aralık 2026 kararı, [S-116](sprints/S-116-incomplete-scan-warnings.md)).
- Kütüphane modu, Iconify’daki her ikonu geliştirme sırasında adıyla kullandırır.

İncelemeler bu planın olduğu gibi yapılamayacağını gösterdi. En önemli iki soru: Filament gibi bir paketin istediği set kimindir (F-24), SVG dosyaları nereden gelir (F-25)? Sorular ve öneriler [bilinen bulgularda](known-findings.md) F-24 ile F-33 arasındadır; S-105, S-106 ve S-116 bu yüzden bekler.

## Laravel Rust

Laravel Rust 1 Aralık 2026’da beta olarak duyuruldu ([Laravel blog](https://laravel.com/blog/laravel-rust-and-laravel-cloud-for-every-framework)). iconshed’in Rust crate’i, kararlı sürümden sonra planlanabilecek bir adaydır; o zamana kadar bunun için iş yapılmaz. İki paket kod paylaşmaz. Ortak olabilecekler: kilit dosyası biçimi, ad verisi ve not metni (F-35). Rust projelerinde ikonların şablonda mı yoksa JavaScript bileşenlerinde mi durduğu ölçülmeden karar verilmez.

## Riskler

| Risk | Etki | Önlem |
| --- | --- | --- |
| Talep düşük kalır | Yüksek | Küçük ilk sürüm; `sync` kararı ondan sonra |
| Yanlış alarm güveni bitirir | Yüksek | Yalnızca kesin ad kırık sayılır; ölçülen projelerde yanlış alarm hedefi sıfır |
| Kaçırılan bir yazım yüzünden kullanılan paket gereksiz görünür | Yüksek | Paketin öneki proje metninde de aranır; veritabanındaki adların görülmediği çıktıda söylenir |
| blade-icons’un setleri veren metodu paket içi kullanım içindir (`@internal`) ve değişebilir | Orta | En düşük ve en yeni sürümle test |
| Tarayıcı, gerçek projelerde görülmeyen yazımlar yüzünden büyür | Orta | Nadir yazımlar kuralı; değişiklikler ölçülen projelerde karşılaştırılır |

## Yol haritası

Tarih yoktur; her adım kabul ölçütleri geçince biter. Sıra ve bağımlılıklar [kart listesindedir](sprints/README.md).

1. **Sağlam zemin:** küçük düzeltmeler ve CI (S-117), ölçülen projelerin depoya alınması (S-107).
2. **Tarayıcı:** sadeleştirme (S-118), kaçan yazımlar (S-119), Blade görünümleri (S-102), bütün proje (S-120), setler (S-121).
3. **Komutlar:** `icons:list` (S-122), `icons:check` (S-123).
4. **Yayın:** desteklenen en düşük sürümlerle test (S-108), ilk sürüm (S-124). Sürüm etiketini yalnızca proje sahibi oluşturur.
5. **Karar:** `sync` yapılacak mı, hangi biçimde?
