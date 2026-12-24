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

// Sepet oturumunu başlat
if (!isset($_SESSION['sepet']) || !is_array($_SESSION['sepet'])) {
    $_SESSION['sepet'] = [];
}

// Sepete ürün ekleme işlemi
$mesaj = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sepete_ekle'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $urunId = (int)($_POST['urun_id'] ?? 0);
    $miktar = (float)str_replace(',', '.', (string)($_POST['miktar_kg'] ?? '1'));

    if ($urunId > 0 && $miktar > 0) {
        $_SESSION['sepet'][$urunId] = ($_SESSION['sepet'][$urunId] ?? 0) + $miktar;
        $mesaj = 'Ürün sepete eklendi.';
    }
}

// Arama, kategori ve sıralama parametreleri
$arama = trim((string)($_GET['q'] ?? ''));
$kategori = trim((string)($_GET['kategori'] ?? ''));
$sirala = (string)($_GET['sirala'] ?? 'ad_asc');

$sql = "SELECT id, ad, kategori, kilo_fiyati, aciklama, resim_yolu FROM urunler WHERE aktif = 1";
$params = [];

if ($arama !== '') {
    $sql .= " AND ad LIKE ?";
    $params[] = '%' . $arama . '%';
}

if (in_array($kategori, ['sebze', 'meyve', 'yesillik'], true)) {
    $sql .= " AND kategori = ?";
    $params[] = $kategori;
}

switch ($sirala) {
    case 'fiyat_asc':
        $sql .= " ORDER BY kilo_fiyati ASC";
        break;
    case 'fiyat_desc':
        $sql .= " ORDER BY kilo_fiyati DESC";
        break;
    default:
        $sql .= " ORDER BY ad ASC";
        break;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$urunler = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sepetAdet = count($_SESSION['sepet']);
$kategoriEtiket = ['sebze' => 'Sebze', 'meyve' => 'Meyve', 'yesillik' => 'Yeşillik'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yeşil Market — Ramazan Bey Mahalle Manavı</title>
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
                    <li><a href="index.php" aria-current="page">🛒 Ürünler</a></li>
                    <li><a href="sepet.php">🧺 Sepetim <span class="sepet-rozet"><?= $sepetAdet ?></span></a></li>
                    <li><a href="giris-kayit.php">👤 Giriş / Kayıt</a></li>
                    <li><a href="yonetim.php">⚙️ Manav Paneli</a></li>
                </ul>
            </nav>
        </div>
    </header>

    <section class="kahraman">
        <div class="kapsayici">
            <h1>Günlük Taze Meyve ve Sebze Kapınızda</h1>
            <p>
                Telefonla karışıklık olmadan, kilo fiyatlarını netçe görerek sepetinizi oluşturun.
                Ramazan Bey siparişinizi aynı gün mahalle içine teslim eder.
            </p>
        </div>
    </section>

    <main class="kapsayici">
        <form class="arama-kutusu" method="get" action="index.php" role="search" aria-label="Ürün arama ve filtreleme">
            <div class="form-grup">
                <label for="q">Ürün Ara</label>
                <input class="form-kontrol" type="search" id="q" name="q" value="<?= e($arama) ?>" placeholder="Örn: domates, elma, salatalık...">
            </div>
            <div class="form-grup">
                <label for="kategori">Kategori</label>
                <select class="form-kontrol" id="kategori" name="kategori">
                    <option value="">Tüm Ürünler</option>
                    <option value="sebze" <?= $kategori === 'sebze' ? 'selected' : '' ?>>Sebzeler</option>
                    <option value="meyve" <?= $kategori === 'meyve' ? 'selected' : '' ?>>Meyveler</option>
                    <option value="yesillik" <?= $kategori === 'yesillik' ? 'selected' : '' ?>>Yeşillikler</option>
                </select>
            </div>
            <div class="form-grup">
                <label for="sirala">Sırala</label>
                <select class="form-kontrol" id="sirala" name="sirala">
                    <option value="ad_asc" <?= $sirala === 'ad_asc' ? 'selected' : '' ?>>Ada Göre (A-Z)</option>
                    <option value="fiyat_asc" <?= $sirala === 'fiyat_asc' ? 'selected' : '' ?>>Fiyat: Ucuzdan Pahalıya</option>
                    <option value="fiyat_desc" <?= $sirala === 'fiyat_desc' ? 'selected' : '' ?>>Fiyat: Pahalıdan Ucuza</option>
                </select>
            </div>
            <button type="submit" class="btn btn-ana">🔍 Ara</button>
        </form>

        <?php if ($mesaj !== ''): ?>
            <div class="bildirim" role="status" aria-live="polite"><?= e($mesaj) ?></div>
        <?php endif; ?>

        <section aria-labelledby="urunler-baslik">
            <h2 id="urunler-baslik">Bugünün Taze Ürünleri</h2>
            <div class="urun-izgara">
                <?php if (empty($urunler)): ?>
                    <p>Aradığınız kritere uygun ürün bulunamadı.</p>
                <?php else: ?>
                    <?php foreach ($urunler as $u): ?>
                        <?php
                        $resimYolu = trim((string)($u['resim_yolu'] ?? ''));
                        $resimVar = $resimYolu !== '' && is_file(__DIR__ . '/' . ltrim($resimYolu, '/'));
                        ?>
                        <article class="urun-karti">
                            <?php if ($resimVar): ?>
                                <div class="urun-gorsel">
                                    <img src="<?= e($resimYolu) ?>" alt="<?= e($u['ad']) ?>" style="width:100%;height:100%;object-fit:cover;border-radius:10px;">
                                </div>
                            <?php endif; ?>
                            <div class="urun-ust">
                                <h3 class="urun-adi"><?= e($u['ad']) ?></h3>
                                <span class="urun-kategori"><?= e($kategoriEtiket[$u['kategori']] ?? $u['kategori']) ?></span>
                            </div>
                            <p class="urun-fiyat"><?= number_format((float)$u['kilo_fiyati'], 2, ',', '.') ?> TL / kg</p>
                            <p class="urun-aciklama"><?= e((string)$u['aciklama']) ?></p>

                            <form class="sepet-formu" method="post" action="index.php">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="urun_id" value="<?= (int)$u['id'] ?>">
                                <input class="form-kontrol" type="number" name="miktar_kg" value="1" min="0.5" step="0.5" aria-label="<?= e($u['ad']) ?> miktarı (kg)">
                                <button type="submit" name="sepete_ekle" value="1" class="btn btn-ana">➕ Sepete Ekle</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <footer class="alt-bilgi">
        <div class="kapsayici alt-bilgi-ic">
            <div>
                <strong>Yeşil Market — Ramazan Bey Mahalle Manavı</strong>
                <p>Her gün 08:30 – 20:30 arası mahalleye eve teslim.</p>
            </div>
            <div>
                <p>Takım Leylak (İnternet Programcılığı I)</p>
            </div>
        </div>
    </footer>
</body>
</html>
