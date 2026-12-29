<?php
declare(strict_types=1);
require_once __DIR__ . '/fonksiyonlar.php';
$ayar = require __DIR__ . '/ayarlar.php';
$pdo = new PDO(
    "mysql:host={$ayar['host']};dbname={$ayar['db']};charset=utf8mb4",
    $ayar['user'],
    $ayar['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

if (!isset($_SESSION['sepet']) || !is_array($_SESSION['sepet'])) {
    $_SESSION['sepet'] = [];
}

$mesaj = '';
$hata = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cikar'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $urunId = (int)($_POST['urun_id'] ?? 0);
    unset($_SESSION['sepet'][$urunId]);
    $mesaj = 'Ürün sepetten çıkarıldı.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['temizle'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $_SESSION['sepet'] = [];
    $mesaj = 'Sepet temizlendi.';
}

$kalemler = [];
$urunToplam = 0.0;

if (!empty($_SESSION['sepet'])) {
    $ids = array_values(array_filter(array_map('intval', array_keys($_SESSION['sepet'])), static fn(int $i): bool => $i > 0));
    if (!empty($ids)) {
        $yerTutucular = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT id, ad, kilo_fiyati FROM urunler WHERE id IN ($yerTutucular) AND aktif = 1");
        $stmt->execute($ids);
        $bulunanlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $aktifSepet = [];
        foreach ($bulunanlar as $u) {
            $id = (int)$u['id'];
            $miktar = (float)($_SESSION['sepet'][$id] ?? 0.0);
            if (!is_finite($miktar) || $miktar < 0.5) {
                continue;
            }
            $miktar = min(50.0, round($miktar * 2) / 2);
            $aktifSepet[$id] = $miktar;

            $birimFiyat = (float)$u['kilo_fiyati'];
            $araToplam = $miktar * $birimFiyat;
            $urunToplam += $araToplam;

            $kalemler[] = [
                'id' => $id,
                'ad' => (string)$u['ad'],
                'miktar' => $miktar,
                'birim_fiyat' => $birimFiyat,
                'ara_toplam' => $araToplam,
            ];
        }
        $_SESSION['sepet'] = $aktifSepet;
    } else {
        $_SESSION['sepet'] = [];
    }
}

$hesap = teslimat_hesapla($urunToplam);

$varsayilanAd = (string)($_SESSION['kullanici_ad'] ?? '');
$varsayilanTel = (string)($_SESSION['kullanici_telefon'] ?? '');
$varsayilanAdres = (string)($_SESSION['kullanici_adres'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['siparis_ver'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);

    $adSoyad = trim((string)($_POST['ad_soyad'] ?? ''));
    $telefon = trim((string)($_POST['telefon'] ?? ''));
    $adres = trim((string)($_POST['adres'] ?? ''));
    $siparisNotu = trim((string)($_POST['siparis_notu'] ?? ''));

    if (empty($kalemler)) {
        $hata = 'Sepetiniz boş.';
    } elseif ($adSoyad === '' || $telefon === '' || $adres === '') {
        $hata = 'Lütfen ad soyad, telefon ve adres alanlarını doldurun.';
    } else {
        $kullaniciId = isset($_SESSION['kullanici_id']) ? (int)$_SESSION['kullanici_id'] : null;

        try {
            $pdo->beginTransaction();

            $stmtSiparis = $pdo->prepare(
                "INSERT INTO siparisler (kullanici_id, ad_soyad, telefon, adres, siparis_notu, urun_toplam, teslimat_ucreti, genel_toplam)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmtSiparis->execute([
                $kullaniciId,
                $adSoyad,
                $telefon,
                $adres,
                $siparisNotu,
                $hesap['urun_toplam'],
                $hesap['teslimat_ucreti'],
                $hesap['genel_toplam'],
            ]);
            $siparisId = (int)$pdo->lastInsertId();

            $stmtKalem = $pdo->prepare(
                "INSERT INTO siparis_kalemleri (siparis_id, urun_id, miktar_kg, birim_fiyat)
                 VALUES (?, ?, ?, ?)"
            );
            foreach ($kalemler as $k) {
                $stmtKalem->execute([$siparisId, $k['id'], $k['miktar'], $k['birim_fiyat']]);
            }

            $pdo->commit();
            $_SESSION['sepet'] = [];
            $kalemler = [];
            $hesap = teslimat_hesapla(0.0);
            $mesaj = "Siparişiniz başarıyla alındı. Sipariş No: #$siparisId";
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $hata = 'Sipariş kaydedilirken bir hata oluştu.';
        }
    }
}

$sepetAdet = count($_SESSION['sepet']);
$yoneticiMi = ($_SESSION['kullanici_rol'] ?? '') === 'yonetici';
$hesapEtiket = !empty($_SESSION['kullanici_ad']) ? (string)$_SESSION['kullanici_ad'] : 'Giriş / Kayıt';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sepetim ve Sipariş | Yeşil Market</title>
    <link rel="stylesheet" href="stil.css">
</head>
<body>
    <div class="teslimat-bandi" role="status">
        500 TL ve üzeri siparişlerde teslimat ücretsizdir · 500 TL altına 50 TL teslimat ücreti uygulanır
    </div>

    <header class="ust-bant">
        <div class="kapsayici ust-bant-ic">
            <a class="marka" href="index.php">
                <span class="marka-logo" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/>
                        <path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>
                    </svg>
                </span>
                <span>
                    <span class="marka-baslik">Yeşil Market</span>
                    <span class="marka-alt">Ramazan Bey · Mahalle Manavı</span>
                </span>
            </a>

            <nav aria-label="Ana menü">
                <ul class="ana-menu">
                    <li>
                        <a class="nav-link" href="index.php">
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                            <span>Ürünler</span>
                        </a>
                    </li>
                    <li>
                        <a class="nav-link" href="sepet.php" aria-current="page">
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
                            <span>Sepetim</span>
                            <span class="sepet-rozet" id="menu-sepet-sayi"><?= $sepetAdet ?></span>
                        </a>
                    </li>
                    <li>
                        <a class="nav-link" href="giris-kayit.php" id="menu-hesap-link">
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <span id="menu-hesap-etiket"><?= e($hesapEtiket) ?></span>
                        </a>
                    </li>
                    <?php if ($yoneticiMi): ?>
                    <li data-yonetici-link>
                        <a class="nav-link" href="yonetim.php">
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>
                            <span>Manav Paneli</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <li>
                        <button type="button" class="yazi-boyut-btn" id="yazi-boyut-btn" aria-pressed="false">
                            A- Yazıyı Küçült
                        </button>
                    </li>
                </ul>
            </nav>
        </div>
    </header>

    <main class="kapsayici">
        <h1 class="sayfa-baslik">Sepetim ve Teslimat Bilgileri</h1>

        <?php if ($mesaj !== ''): ?>
            <div class="bildirim" role="status"><?= e($mesaj) ?></div>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <div class="teslimat-bilgi-kutu" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <?php if (empty($kalemler)): ?>
            <section class="panel">
                <p>Sepetinizde ürün bulunmuyor. Ürünler sayfasından ekleme yapabilirsiniz.</p>
                <a class="btn btn-ikincil" href="index.php">Ürünlere Dön</a>
            </section>
        <?php else: ?>
            <div class="sepet-duzen">
                <section class="panel" aria-labelledby="sepet-tablo-baslik">
                    <h2 id="sepet-tablo-baslik">Seçtiğiniz Ürünler</h2>
                    <div class="tablo-sarici">
                        <table class="veri-tablosu">
                            <thead>
                                <tr>
                                    <th scope="col">Ürün</th>
                                    <th scope="col">Kilo Fiyatı</th>
                                    <th scope="col">Miktar (kg)</th>
                                    <th scope="col">Ara Toplam</th>
                                    <th scope="col">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($kalemler as $k): ?>
                                    <tr>
                                        <td><strong><?= e($k['ad']) ?></strong></td>
                                        <td><?= number_format($k['birim_fiyat'], 2, ',', '.') ?> TL/kg</td>
                                        <td><?= number_format($k['miktar'], 1, ',', '.') ?> kg</td>
                                        <td><strong><?= number_format($k['ara_toplam'], 2, ',', '.') ?> TL</strong></td>
                                        <td>
                                            <form method="post" action="sepet.php" style="margin:0;">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="urun_id" value="<?= $k['id'] ?>">
                                                <button type="submit" name="cikar" value="1" class="btn btn-tehlike">Çıkar</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div style="margin-top:1.25rem;display:flex;flex-wrap:wrap;gap:0.75rem;">
                        <a class="btn btn-ikincil" href="index.php">Alışverişe Devam Et</a>
                        <form method="post" action="sepet.php" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" name="temizle" value="1" class="btn btn-tehlike">Sepeti Temizle</button>
                        </form>
                    </div>
                </section>

                <aside class="panel" aria-labelledby="ozet-baslik">
                    <h2 id="ozet-baslik">Sipariş Özeti</h2>

                    <div class="ozet-satir">
                        <span>Ürünler Toplamı</span>
                        <strong><?= number_format($hesap['urun_toplam'], 2, ',', '.') ?> TL</strong>
                    </div>
                    <div class="ozet-satir">
                        <span>Teslimat Ücreti</span>
                        <strong><?= $hesap['teslimat_ucreti'] == 0.0 ? 'Ücretsiz (0,00 TL)' : number_format($hesap['teslimat_ucreti'], 2, ',', '.') . ' TL' ?></strong>
                    </div>
                    <div class="ozet-toplam">
                        <span>Genel Toplam</span>
                        <span><?= number_format($hesap['genel_toplam'], 2, ',', '.') ?> TL</span>
                    </div>

                    <?php if ($hesap['teslimat_ucreti'] > 0): ?>
                        <div class="teslimat-bilgi-kutu">
                            Ücretsiz teslimat için sepetinize <strong><?= number_format(500 - $hesap['urun_toplam'], 2, ',', '.') ?> TL</strong> daha ürün ekleyebilirsiniz.
                        </div>
                    <?php else: ?>
                        <div class="teslimat-bilgi-kutu ucretsiz">
                            500 TL sınırını aştınız, <strong>teslimat ücretsizdir</strong>.
                        </div>
                    <?php endif; ?>

                    <form method="post" action="sepet.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="ad_soyad">Adınız Soyadınız</label>
                            <input class="form-kontrol" type="text" id="ad_soyad" name="ad_soyad" value="<?= e($varsayilanAd) ?>" required autocomplete="name" placeholder="Örn: Ayşe Yılmaz">
                        </div>
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="telefon">Telefon Numaranız</label>
                            <input class="form-kontrol" type="tel" id="telefon" name="telefon" value="<?= e($varsayilanTel) ?>" required autocomplete="tel" placeholder="05XX XXX XX XX">
                        </div>
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="adres">Teslimat Adresi (Mahalle, Sokak, Daire)</label>
                            <textarea class="form-kontrol" id="adres" name="adres" rows="3" required autocomplete="street-address" placeholder="Örn: Çınar Mah. 4. Sokak No:12 Daire:3"><?= e($varsayilanAdres) ?></textarea>
                        </div>
                        <div class="form-grup" style="margin-bottom:1.25rem;">
                            <label for="siparis_notu">Ramazan Bey'e Not (İsteğe Bağlı)</label>
                            <input class="form-kontrol" type="text" id="siparis_notu" name="siparis_notu" placeholder="Örn: Zile basın, kapıda ödeme">
                        </div>
                        <button type="submit" name="siparis_ver" value="1" class="btn btn-ana" style="width:100%;">Siparişi Onayla</button>
                    </form>
                </aside>
            </div>
        <?php endif; ?>
    </main>

    <footer class="alt-bilgi">
        <div class="kapsayici alt-bilgi-ic">
            <div><strong>Yeşil Market — Ramazan Bey Mahalle Manavı</strong></div>
            <div>Her gün 08:30 – 20:30 arası mahalleye eve teslim.</div>
        </div>
    </footer>

    <script>
    (function () {
        const key = 'yesil_market_kucuk_yazi';
        const btn = document.getElementById('yazi-boyut-btn');
        let kucuk = false;
        try { kucuk = localStorage.getItem(key) === '1'; } catch (e) {}
        function uygula() {
            document.body.classList.toggle('kucuk-yazi', kucuk);
            if (btn) {
                btn.setAttribute('aria-pressed', String(kucuk));
                btn.textContent = kucuk ? 'A+ Yazıyı Büyüt' : 'A- Yazıyı Küçült';
            }
        }
        uygula();
        if (btn) {
            btn.addEventListener('click', function () {
                kucuk = !kucuk;
                try { localStorage.setItem(key, kucuk ? '1' : '0'); } catch (e) {}
                uygula();
            });
        }
    })();
    </script>
</body>
</html>
