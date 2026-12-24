<?php
declare(strict_types=1);
$ayar = require __DIR__ . '/ayarlar.php';
$pdo = new PDO(
    "mysql:host={$ayar['host']};dbname={$ayar['db']};charset=utf8mb4",
    $ayar['user'],
    $ayar['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
require_once __DIR__ . '/fonksiyonlar.php';

if (!isset($_SESSION['sepet']) || !is_array($_SESSION['sepet'])) {
    $_SESSION['sepet'] = [];
}

$mesaj = '';
$hata = '';

// Sepetten ürün çıkarma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cikar'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $urunId = (int)($_POST['urun_id'] ?? 0);
    unset($_SESSION['sepet'][$urunId]);
    $mesaj = 'Ürün sepetten çıkarıldı.';
}

// Sepeti temizleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['temizle'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $_SESSION['sepet'] = [];
    $mesaj = 'Sepet temizlendi.';
}

// Sepetteki ürünlerin güncel fiyatlarını veritabanından çek
$kalemler = [];
$urunToplam = 0.0;

if (!empty($_SESSION['sepet'])) {
    $ids = array_map('intval', array_keys($_SESSION['sepet']));
    $yerTutucular = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, ad, kilo_fiyati FROM urunler WHERE id IN ($yerTutucular)");
    $stmt->execute($ids);
    $bulunanlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($bulunanlar as $u) {
        $id = (int)$u['id'];
        $miktar = (float)$_SESSION['sepet'][$id];
        $birimFiyat = (float)$u['kilo_fiyati'];
        $araToplam = $miktar * $birimFiyat;
        $urunToplam += $araToplam;

        $kalemler[] = [
            'id' => $id,
            'ad' => $u['ad'],
            'miktar' => $miktar,
            'birim_fiyat' => $birimFiyat,
            'ara_toplam' => $araToplam,
        ];
    }
}

$hesap = teslimat_hesapla($urunToplam);

// Siparişi veritabanına kaydet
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
            $mesaj = "Siparişiniz başarıyla alındı! Sipariş No: #$siparisId";
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $hata = 'Sipariş kaydedilirken bir hata oluştu.';
        }
    }
}

$sepetAdet = count($_SESSION['sepet']);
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
        🚚 500 TL ve üzeri siparişlerde TESLİMAT ÜCRETSİZ · 500 TL altına 50 TL teslimat ücreti
    </div>

    <header class="ust-bant">
        <div class="kapsayici ust-bant-ic">
            <a class="marka" href="index.php">
                <span class="marka-logo" aria-hidden="true">🥬</span>
                <span>
                    <span class="marka-baslik">Yeşil Market</span>
                    <span class="marka-alt">Ramazan Bey · Mahalle Manavı</span>
                </span>
            </a>
            <nav aria-label="Ana menü">
                <ul class="ana-menu">
                    <li><a href="index.php">🛒 Ürünler</a></li>
                    <li><a href="sepet.php" aria-current="page">🧺 Sepetim <span class="sepet-rozet"><?= $sepetAdet ?></span></a></li>
                    <li><a href="giris-kayit.php">👤 Giriş / Kayıt</a></li>
                    <li><a href="yonetim.php">⚙️ Manav Paneli</a></li>
                </ul>
            </nav>
        </div>
    </header>

    <main class="kapsayici">
        <h1>Sepetim ve Teslimat Bilgileri</h1>

        <?php if ($mesaj !== ''): ?>
            <div class="bildirim" role="status"><?= e($mesaj) ?></div>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <div class="teslimat-bilgi-kutu" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <?php if (empty($kalemler)): ?>
            <section class="panel">
                <p>Sepetinizde ürün yok.</p>
                <a class="btn btn-ikincil" href="index.php">← Ürünlere Dön</a>
            </section>
        <?php else: ?>
            <div class="sepet-duzen">
                <section class="panel" aria-labelledby="sepet-tablo-baslik">
                    <h2 id="sepet-tablo-baslik" style="margin-top:0;">Seçtiğiniz Ürünler</h2>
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
                        <a class="btn btn-ikincil" href="index.php">← Alışverişe Devam Et</a>
                        <form method="post" action="sepet.php" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" name="temizle" value="1" class="btn btn-tehlike">Sepeti Temizle</button>
                        </form>
                    </div>
                </section>

                <aside class="panel" aria-labelledby="ozet-baslik">
                    <h2 id="ozet-baslik" style="margin-top:0;">Sipariş Özeti</h2>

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
                            🎉 Tebrikler! 500 TL sınırını aştınız, <strong>teslimat ücretsiz</strong>.
                        </div>
                    <?php endif; ?>

                    <form method="post" action="sepet.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="ad_soyad">Adınız Soyadınız</label>
                            <input class="form-kontrol" type="text" id="ad_soyad" name="ad_soyad" required placeholder="Örn: Ayşe Yılmaz">
                        </div>
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="telefon">Telefon Numaranız</label>
                            <input class="form-kontrol" type="tel" id="telefon" name="telefon" required placeholder="05XX XXX XX XX">
                        </div>
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="adres">Teslimat Adresi (Mahalle, Sokak, Daire)</label>
                            <textarea class="form-kontrol" id="adres" name="adres" rows="3" required placeholder="Örn: Çınar Mah. 4. Sokak No:12 Daire:3"></textarea>
                        </div>
                        <div class="form-grup" style="margin-bottom:1.25rem;">
                            <label for="siparis_notu">Ramazan Bey'e Not (İsteğe Bağlı)</label>
                            <input class="form-kontrol" type="text" id="siparis_notu" name="siparis_notu" placeholder="Örn: Zile basın, kapıda ödeme">
                        </div>
                        <button type="submit" name="siparis_ver" value="1" class="btn btn-ana" style="width:100%;">✅ Siparişi Onayla</button>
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
</body>
</html>
