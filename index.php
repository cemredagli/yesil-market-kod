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

    <main class="container">
        <?php if ($mesaj !== ''): ?>
            <p style="background:#e6f4ea;color:#1e4620;padding:12px;border-radius:8px;margin-top:16px;">
                <?= e($mesaj) ?>
            </p>
        <?php endif; ?>

        <section class="filtre-alani" style="margin:24px 0;">
            <form method="get" action="index.php" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;">
                <div>
                    <label for="q">Ürün Ara</label><br>
                    <input type="text" id="q" name="q" value="<?= e($arama) ?>" placeholder="Örn: domates, elma...">
                </div>
                <div>
                    <label for="kategori">Kategori</label><br>
                    <select id="kategori" name="kategori">
                        <option value="">Tüm Ürünler</option>
                        <option value="sebze" <?= $kategori === 'sebze' ? 'selected' : '' ?>>Sebze</option>
                        <option value="meyve" <?= $kategori === 'meyve' ? 'selected' : '' ?>>Meyve</option>
                        <option value="yesillik" <?= $kategori === 'yesillik' ? 'selected' : '' ?>>Yeşillik</option>
                    </select>
                </div>
                <div>
                    <label for="sirala">Sırala</label><br>
                    <select id="sirala" name="sirala">
                        <option value="ad_asc" <?= $sirala === 'ad_asc' ? 'selected' : '' ?>>Ada Göre (A-Z)</option>
                        <option value="fiyat_asc" <?= $sirala === 'fiyat_asc' ? 'selected' : '' ?>>Fiyat (Artan)</option>
                        <option value="fiyat_desc" <?= $sirala === 'fiyat_desc' ? 'selected' : '' ?>>Fiyat (Azalan)</option>
                    </select>
                </div>
                <button type="submit">Ara</button>
            </form>
        </section>

        <h1>Bugünün Taze Ürünleri</h1>
        <div class="urun-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px;margin-bottom:32px;">
            <?php if (empty($urunler)): ?>
                <p>Aradığınız kritere uygun ürün bulunamadı.</p>
            <?php else: ?>
                <?php foreach ($urunler as $u): ?>
                    <article class="urun-kart" style="border:1px solid #ddd;border-radius:10px;padding:16px;background:#fff;">
                        <h3><?= e($u['ad']) ?></h3>
                        <small><?= e($kategoriEtiket[$u['kategori']] ?? $u['kategori']) ?></small>
                        <p><?= e((string)$u['aciklama']) ?></p>
                        <p><strong><?= number_format((float)$u['kilo_fiyati'], 2, ',', '.') ?> TL / kg</strong></p>

                        <form method="post" action="index.php" style="display:flex;gap:8px;align-items:center;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="urun_id" value="<?= (int)$u['id'] ?>">
                            <input type="number" name="miktar_kg" value="1" min="0.5" step="0.5" style="width:70px;"> kg
                            <button type="submit" name="sepete_ekle" value="1">Sepete Ekle</button>
                        </form>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>