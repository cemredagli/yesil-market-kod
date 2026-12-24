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
    <title>Sepetim — Yeşil Market</title>
    <link rel="stylesheet" href="stil.css">
</head>
<body>
    <header class="ust-bar">
        <div class="container">
            <a href="index.php" class="marka">
                <strong>Yeşil Market</strong>
                <span>Ramazan Bey · Mahalle Manavı</span>
            </a>
            <nav>
                <a href="index.php">Ürünler</a>
                <a href="sepet.php">Sepetim (<?= $sepetAdet ?>)</a>
                <a href="giris-kayit.php">Giriş / Kayıt</a>
                <a href="yonetim.php">Manav Paneli</a>
            </nav>
        </div>
    </header>

    <main class="container" style="max-width:800px;margin:24px auto;padding:0 16px;">
        <h1>Sepetim</h1>

        <?php if ($mesaj !== ''): ?>
            <p style="background:#e6f4ea;color:#1e4620;padding:12px;border-radius:8px;"><?= e($mesaj) ?></p>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <p style="background:#fce8e6;color:#c5221f;padding:12px;border-radius:8px;"><?= e($hata) ?></p>
        <?php endif; ?>

        <?php if (empty($kalemler)): ?>
            <p>Sepetinizde ürün yok. <a href="index.php">Ürünlere dön</a></p>
        <?php else: ?>
            <table style="width:100%;border-collapse:collapse;margin-bottom:20px;">
                <thead>
                    <tr style="border-bottom:2px solid #ccc;text-align:left;">
                        <th style="padding:8px;">Ürün</th>
                        <th style="padding:8px;">Miktar</th>
                        <th style="padding:8px;">Birim Fiyat</th>
                        <th style="padding:8px;">Ara Toplam</th>
                        <th style="padding:8px;"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kalemler as $k): ?>
                        <tr style="border-bottom:1px solid #eee;">
                            <td style="padding:8px;"><?= e($k['ad']) ?></td>
                            <td style="padding:8px;"><?= number_format($k['miktar'], 1, ',', '.') ?> kg</td>
                            <td style="padding:8px;"><?= number_format($k['birim_fiyat'], 2, ',', '.') ?> TL</td>
                            <td style="padding:8px;"><strong><?= number_format($k['ara_toplam'], 2, ',', '.') ?> TL</strong></td>
                            <td style="padding:8px;">
                                <form method="post" action="sepet.php" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="urun_id" value="<?= $k['id'] ?>">
                                    <button type="submit" name="cikar" value="1">Çıkar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div style="background:#f8f9fa;padding:16px;border-radius:8px;margin-bottom:24px;">
                <p>Ürün Toplamı: <strong><?= number_format($hesap['urun_toplam'], 2, ',', '.') ?> TL</strong></p>
                <p>Teslimat Ücreti: <strong><?= number_format($hesap['teslimat_ucreti'], 2, ',', '.') ?> TL</strong>
                    <?php if ($hesap['teslimat_ucreti'] > 0): ?>
                        <small>(500 TL ve üzeri ücretsiz)</small>
                    <?php endif; ?>
                </p>
                <p style="font-size:1.2em;">Genel Toplam: <strong><?= number_format($hesap['genel_toplam'], 2, ',', '.') ?> TL</strong></p>
                <form method="post" action="sepet.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button type="submit" name="temizle" value="1">Sepeti Temizle</button>
                </form>
            </div>

            <h2>Teslimat Bilgileri</h2>
            <form method="post" action="sepet.php" style="display:flex;flex-direction:column;gap:12px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div>
                    <label for="ad_soyad">Ad Soyad</label><br>
                    <input type="text" id="ad_soyad" name="ad_soyad" required style="width:100%;padding:8px;">
                </div>
                <div>
                    <label for="telefon">Telefon</label><br>
                    <input type="text" id="telefon" name="telefon" required style="width:100%;padding:8px;">
                </div>
                <div>
                    <label for="adres">Adres</label><br>
                    <textarea id="adres" name="adres" rows="3" required style="width:100%;padding:8px;"></textarea>
                </div>
                <div>
                    <label for="siparis_notu">Sipariş Notu (isteğe bağlı)</label><br>
                    <input type="text" id="siparis_notu" name="siparis_notu" style="width:100%;padding:8px;">
                </div>
                <button type="submit" name="siparis_ver" value="1" style="padding:12px;font-size:1.1em;cursor:pointer;">Siparişi Tamamla</button>
            </form>
        <?php endif; ?>
    </main>
</body>
</html>