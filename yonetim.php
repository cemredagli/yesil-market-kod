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

// Yönetici yetki kontrolü
if (empty($_SESSION['kullanici_id']) || ($_SESSION['kullanici_rol'] ?? '') !== 'yonetici') {
    http_response_code(403);
    header('Location: giris-kayit.php');
    exit;
}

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
    <title>Manav Yönetim Paneli | Yeşil Market</title>
    <link rel="stylesheet" href="stil.css">
</head>
<body>
    <header class="ust-bant">
        <div class="kapsayici ust-bant-ic">
            <a class="marka" href="index.php">
                <span class="marka-logo" aria-hidden="true">🥬</span>
                <span>
                    <span class="marka-baslik">Yeşil Market — Yönetim</span>
                    <span class="marka-alt">Ramazan Bey Ürün ve Sipariş Ekranı</span>
                </span>
            </a>
            <nav aria-label="Yönetim menüsü">
                <ul class="ana-menu">
                    <li><a href="index.php">🛒 Mağazaya Dön</a></li>
                    <li><a href="sepet.php">🧺 Sepetim <span class="sepet-rozet"><?= $sepetAdet ?></span></a></li>
                    <li><a href="yonetim.php" aria-current="page">⚙️ Manav Paneli</a></li>
                    <li>
                        <form action="giris-kayit.php" method="post" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" name="cikis" value="1" class="btn btn-ikincil">Çıkış Yap</button>
                        </form>
                    </li>
                </ul>
            </nav>
        </div>
    </header>

    <main class="kapsayici">
        <h1>Manav Yönetim Paneli</h1>

        <?php if ($mesaj !== ''): ?>
            <div class="bildirim" role="status"><?= e($mesaj) ?></div>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <div class="teslimat-bilgi-kutu" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <section class="panel" aria-labelledby="siparisler-baslik">
            <h2 id="siparisler-baslik" style="margin-top:0;">Son Gelen Siparişler (<?= count($siparisler) ?>)</h2>
            <?php if (empty($siparisler)): ?>
                <p>Henüz sipariş yok. Sepetim sayfasından deneme siparişi verebilirsiniz.</p>
            <?php else: ?>
                <div class="tablo-sarici">
                    <table class="veri-tablosu">
                        <thead>
                            <tr>
                                <th scope="col">Sipariş No</th>
                                <th scope="col">Müşteri</th>
                                <th scope="col">Telefon / Adres</th>
                                <th scope="col">Tutar</th>
                                <th scope="col">Durum</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($siparisler as $s): ?>
                                <tr>
                                    <td>#<?= (int)$s['id'] ?></td>
                                    <td><?= e((string)$s['ad_soyad']) ?></td>
                                    <td><?= e((string)$s['telefon']) ?><br><small><?= e((string)$s['adres']) ?></small></td>
                                    <td><strong><?= number_format((float)$s['genel_toplam'], 2, ',', '.') ?> TL</strong></td>
                                    <td>
                                        <form method="post" action="yonetim.php" style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="siparis_id" value="<?= (int)$s['id'] ?>">
                                            <select class="form-kontrol" name="durum">
                                                <?php foreach ($durumEtiket as $kod => $etiket): ?>
                                                    <option value="<?= e($kod) ?>" <?= $s['durum'] === $kod ? 'selected' : '' ?>>
                                                        <?= e($etiket) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" name="durum_guncelle" value="1" class="btn btn-ikincil">Kaydet</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="urun-ekle-baslik">
            <h2 id="urun-ekle-baslik" style="margin-top:0;">Yeni Ürün Ekle</h2>
            <form method="post" action="yonetim.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="iki-kart" style="margin:0 0 1rem;">
                    <div class="form-grup">
                        <label for="ad">Ürün Adı</label>
                        <input class="form-kontrol" type="text" id="ad" name="ad" required>
                    </div>
                    <div class="form-grup">
                        <label for="kategori">Kategori</label>
                        <select class="form-kontrol" id="kategori" name="kategori">
                            <option value="sebze">Sebze</option>
                            <option value="meyve">Meyve</option>
                            <option value="yesillik">Yeşillik</option>
                        </select>
                    </div>
                    <div class="form-grup">
                        <label for="kilo_fiyati">Kilo Fiyatı (TL)</label>
                        <input class="form-kontrol" type="number" id="kilo_fiyati" name="kilo_fiyati" step="0.5" min="0.5" required>
                    </div>
                    <div class="form-grup">
                        <label for="aciklama">Açıklama</label>
                        <input class="form-kontrol" type="text" id="aciklama" name="aciklama">
                    </div>
                </div>
                <button type="submit" name="urun_ekle" value="1" class="btn btn-ana">➕ Ürün Ekle</button>
            </form>
        </section>

        <section class="panel" aria-labelledby="mevcut-urunler-baslik">
            <h2 id="mevcut-urunler-baslik" style="margin-top:0;">Mevcut Ürünler (<?= count($urunler) ?>)</h2>
            <div class="tablo-sarici">
                <table class="veri-tablosu">
                    <thead>
                        <tr>
                            <th scope="col">Ürün</th>
                            <th scope="col">Kategori</th>
                            <th scope="col">Fiyat / Durum Güncelle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($urunler as $u): ?>
                            <tr>
                                <td><strong><?= e((string)$u['ad']) ?></strong></td>
                                <td><?= e((string)$u['kategori']) ?></td>
                                <td>
                                    <form method="post" action="yonetim.php" style="display:flex;gap:0.65rem;align-items:center;flex-wrap:wrap;margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="urun_id" value="<?= (int)$u['id'] ?>">
                                        <input class="form-kontrol" type="number" name="kilo_fiyati" step="0.5" min="0.5" value="<?= e((string)$u['kilo_fiyati']) ?>" style="max-width:120px;"> TL
                                        <label><input type="checkbox" name="aktif" <?= (int)$u['aktif'] === 1 ? 'checked' : '' ?>> Aktif</label>
                                        <button type="submit" name="fiyat_guncelle" value="1" class="btn btn-ikincil">Güncelle</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
