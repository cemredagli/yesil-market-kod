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

$mesaj = '';
$hata = '';

// Sipariş durumunu güncelle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['durum_guncelle'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $siparisId = (int)($_POST['siparis_id'] ?? 0);
    $yeniDurum = (string)($_POST['durum'] ?? '');

    if ($siparisId > 0 && in_array($yeniDurum, ['hazirlaniyor', 'yolda', 'teslim_edildi'], true)) {
        $stmt = $pdo->prepare("UPDATE siparisler SET durum = ? WHERE id = ?");
        $stmt->execute([$yeniDurum, $siparisId]);
        $mesaj = "Sipariş #$siparisId durumu güncellendi.";
    }
}

// Yeni ürün ekle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['urun_ekle'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $ad = trim((string)($_POST['ad'] ?? ''));
    $kategori = (string)($_POST['kategori'] ?? 'sebze');
    $fiyat = (float)str_replace(',', '.', (string)($_POST['kilo_fiyati'] ?? '0'));
    $aciklama = trim((string)($_POST['aciklama'] ?? ''));

    if ($ad === '' || $fiyat <= 0 || !in_array($kategori, ['sebze', 'meyve', 'yesillik'], true)) {
        $hata = 'Lütfen ürün adı, kategori ve geçerli bir fiyat girin.';
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO urunler (ad, kategori, kilo_fiyati, aciklama, aktif) VALUES (?, ?, ?, ?, 1)"
        );
        $stmt->execute([$ad, $kategori, $fiyat, $aciklama]);
        $mesaj = "Yeni ürün eklendi: $ad";
    }
}

// Ürün fiyat güncelle / aktif-pasif yap
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fiyat_guncelle'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $urunId = (int)($_POST['urun_id'] ?? 0);
    $yeniFiyat = (float)str_replace(',', '.', (string)($_POST['kilo_fiyati'] ?? '0'));
    $aktif = isset($_POST['aktif']) ? 1 : 0;

    if ($urunId > 0 && $yeniFiyat > 0) {
        $stmt = $pdo->prepare("UPDATE urunler SET kilo_fiyati = ?, aktif = ? WHERE id = ?");
        $stmt->execute([$yeniFiyat, $aktif, $urunId]);
        $mesaj = 'Ürün bilgileri güncellendi.';
    }
}

// Siparişleri çek
$siparisler = $pdo->query("SELECT * FROM siparisler ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

// Ürünleri çek
$urunler = $pdo->query("SELECT * FROM urunler ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

$sepetAdet = isset($_SESSION['sepet']) && is_array($_SESSION['sepet']) ? count($_SESSION['sepet']) : 0;
$durumEtiket = [
    'hazirlaniyor' => 'Hazırlanıyor',
    'yolda' => 'Yolda',
    'teslim_edildi' => 'Teslim Edildi',
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manav Paneli — Yeşil Market</title>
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

    <main class="container" style="max-width:1000px;margin:24px auto;padding:0 16px;">
        <h1>Manav Yönetim Paneli</h1>

        <?php if ($mesaj !== ''): ?>
            <p style="background:#e6f4ea;color:#1e4620;padding:12px;border-radius:8px;"><?= e($mesaj) ?></p>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <p style="background:#fce8e6;color:#c5221f;padding:12px;border-radius:8px;"><?= e($hata) ?></p>
        <?php endif; ?>

        <section style="margin-bottom:36px;">
            <h2>Gelen Siparişler (<?= count($siparisler) ?>)</h2>
            <?php if (empty($siparisler)): ?>
                <p>Henüz sipariş yok. Sepetim sayfasından deneme siparişi verebilirsiniz.</p>
            <?php else: ?>
                <table style="width:100%;border-collapse:collapse;background:#fff;">
                    <thead>
                        <tr style="border-bottom:2px solid #ccc;text-align:left;">
                            <th style="padding:8px;">No</th>
                            <th style="padding:8px;">Müşteri</th>
                            <th style="padding:8px;">Telefon / Adres</th>
                            <th style="padding:8px;">Tutar</th>
                            <th style="padding:8px;">Durum</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siparisler as $s): ?>
                            <tr style="border-bottom:1px solid #eee;">
                                <td style="padding:8px;">#<?= (int)$s['id'] ?></td>
                                <td style="padding:8px;"><?= e((string)$s['ad_soyad']) ?></td>
                                <td style="padding:8px;"><?= e((string)$s['telefon']) ?><br><small><?= e((string)$s['adres']) ?></small></td>
                                <td style="padding:8px;"><strong><?= number_format((float)$s['genel_toplam'], 2, ',', '.') ?> TL</strong></td>
                                <td style="padding:8px;">
                                    <form method="post" action="yonetim.php" style="display:flex;gap:6px;align-items:center;">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="siparis_id" value="<?= (int)$s['id'] ?>">
                                        <select name="durum">
                                            <?php foreach ($durumEtiket as $kod => $etiket): ?>
                                                <option value="<?= e($kod) ?>" <?= $s['durum'] === $kod ? 'selected' : '' ?>>
                                                    <?= e($etiket) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="durum_guncelle" value="1">Kaydet</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:10px;margin-bottom:32px;">
            <h2>Yeni Ürün Ekle</h2>
            <form method="post" action="yonetim.php" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div>
                    <label for="ad">Ürün Adı</label><br>
                    <input type="text" id="ad" name="ad" required>
                </div>
                <div>
                    <label for="kategori">Kategori</label><br>
                    <select id="kategori" name="kategori">
                        <option value="sebze">Sebze</option>
                        <option value="meyve">Meyve</option>
                        <option value="yesillik">Yeşillik</option>
                    </select>
                </div>
                <div>
                    <label for="kilo_fiyati">Kilo Fiyatı (TL)</label><br>
                    <input type="number" id="kilo_fiyati" name="kilo_fiyati" step="0.5" min="0.5" required style="width:110px;">
                </div>
                <div style="flex:1;min-width:200px;">
                    <label for="aciklama">Açıklama</label><br>
                    <input type="text" id="aciklama" name="aciklama" style="width:100%;">
                </div>
                <button type="submit" name="urun_ekle" value="1" style="padding:8px 16px;cursor:pointer;">Ürün Ekle</button>
            </form>
        </section>

        <section>
            <h2>Mevcut Ürünler (<?= count($urunler) ?>)</h2>
            <table style="width:100%;border-collapse:collapse;background:#fff;">
                <thead>
                    <tr style="border-bottom:2px solid #ccc;text-align:left;">
                        <th style="padding:8px;">Ürün</th>
                        <th style="padding:8px;">Kategori</th>
                        <th style="padding:8px;">Fiyat / Durum Güncelle</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($urunler as $u): ?>
                        <tr style="border-bottom:1px solid #eee;">
                            <td style="padding:8px;"><strong><?= e((string)$u['ad']) ?></strong></td>
                            <td style="padding:8px;"><?= e((string)$u['kategori']) ?></td>
                            <td style="padding:8px;">
                                <form method="post" action="yonetim.php" style="display:flex;gap:10px;align-items:center;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="urun_id" value="<?= (int)$u['id'] ?>">
                                    <input type="number" name="kilo_fiyati" step="0.5" min="0.5" value="<?= e((string)$u['kilo_fiyati']) ?>" style="width:90px;"> TL
                                    <label><input type="checkbox" name="aktif" <?= (int)$u['aktif'] === 1 ? 'checked' : '' ?>> Aktif</label>
                                    <button type="submit" name="fiyat_guncelle" value="1">Güncelle</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </main>
</body>
</html>