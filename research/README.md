# Ölçüm verisi (18 Aralık 2026)

Tasarım belgesindeki "Ölçümden gelenler" bölümünün ham verisi. Paketle dağıtılmaz (`.gitattributes` ile `export-ignore`).

| Dosya | İçerik |
| --- | --- |
| `repos.txt` | GitHub kod aramasıyla bulunan 752 depo (`composer.json` içinde `laravel/framework` ve blade-icons ailesinden veya Filament'ten bir paket) |
| `scan.py` | Sayım betiği: `python3 scan.py <klonlar klasörü> <çıktı.json>` |
| `scan-results.json` | Depo başına sayımlar: `blade`, `php`, `bi_comp`, `bi_svg`, `bi_lit`, `enum`, `alias`, `own`, `dyn`, `font`, `inline`, `uniq` |

Klonlama: her depo `git clone --depth 1 --filter=blob:none --no-checkout`, ardından sparse checkout ile yalnızca `/composer.json`, `*.blade.php` ve `/app/**/*.php`.

Ayıklama: kopyalar çıkarıldı; 20'den az Blade ve 60'tan az `app/` PHP dosyası olan projeler küçük sayıldı. Sonuç: 606 proje, 567'si ikonları adla çağırıyor. Kopyaların hangi kurala göre ayrıldığı kaydedilmemiş, bu yüzden sayılar birebir tekrarlanamıyor. En yakın sonucu, depo adı ve farklı ikon sayısı (`uniq`) aynı olan projeleri bir kez saymak veriyor: 606 ve 568.

Sınırlar: GitHub sorgu başına en çok 100 sonuç veriyor; `app/` dışındaki PHP klasörleri taranmadı; sayımlar düzenli ifadeyle yapıldı. Bir projenin yaklaşık 5.990 adlık ikon listesi, kopyalarıyla birlikte `bi_lit` toplamının yarısından fazlasıdır. Bu veri, ölçülen 60 projenin ([S-107](../docs/sprints/S-107-corpus-tests.md)) seçildiği listedir; doğru sonuç listesi değildir.
