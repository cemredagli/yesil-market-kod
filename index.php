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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sepete_ekle'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $urunId = (int)($_POST['urun_id'] ?? 0);
    $miktar = (float)str_replace(',', '.', (string)($_POST['miktar_kg'] ?? '1'));
    $miktar = is_finite($miktar) ? round($miktar * 2) / 2 : 0.0;

    if ($urunId > 0 && $miktar >= 0.5 && $miktar <= 50.0) {
        $kontrol = $pdo->prepare("SELECT id FROM urunler WHERE id = ? AND aktif = 1");
        $kontrol->execute([$urunId]);
        if ($kontrol->fetch()) {
            $mevcut = (float)($_SESSION['sepet'][$urunId] ?? 0.0);
            $yeniMiktar = round(($mevcut + $miktar) * 2) / 2;
            if ($yeniMiktar <= 50.0) {
                $_SESSION['sepet'][$urunId] = $yeniMiktar;
                $mesaj = 'Ürün sepete eklendi.';
            } else {
                $_SESSION['sepet'][$urunId] = 50.0;
                $mesaj = 'Bir üründen tek siparişte en fazla 50 kg eklenebilir.';
            }
        } else {
            $mesaj = 'Seçilen ürün şu anda satışta değil.';
        }
    } else {
        $mesaj = 'Geçerli bir miktar girin (0,5 kg – 50 kg arası).';
    }
}

$arama = trim((string)($_GET['q'] ?? ''));
$kategori = trim((string)($_GET['kategori'] ?? ''));
$sirala = (string)($_GET['sirala'] ?? 'ad_asc');
$sayfa = max(1, (int)($_GET['sayfa'] ?? 1));
$sayfaBasi = 6;

$kosul = " WHERE aktif = 1";
$params = [];

if ($arama !== '') {
    $kosul .= " AND ad LIKE ?";
    $params[] = '%' . $arama . '%';
}

if (in_array($kategori, ['sebze', 'meyve', 'yesillik'], true)) {
    $kosul .= " AND kategori = ?";
    $params[] = $kategori;
}

switch ($sirala) {
    case 'fiyat_asc':
        $orderSql = " ORDER BY kilo_fiyati ASC";
        break;
    case 'fiyat_desc':
        $orderSql = " ORDER BY kilo_fiyati DESC";
        break;
    default:
        $orderSql = " ORDER BY ad ASC";
        break;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM urunler" . $kosul);
$countStmt->execute($params);
$toplamUrun = (int)$countStmt->fetchColumn();
$toplamSayfa = max(1, (int)ceil($toplamUrun / $sayfaBasi));
if ($sayfa > $toplamSayfa) {
    $sayfa = $toplamSayfa;
}
$offset = ($sayfa - 1) * $sayfaBasi;

$sql = "SELECT id, ad, kategori, kilo_fiyati, aciklama, resim_yolu FROM urunler" . $kosul . $orderSql . " LIMIT $sayfaBasi OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$urunler = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sepetAdet = count($_SESSION['sepet']);
$yoneticiMi = ($_SESSION['kullanici_rol'] ?? '') === 'yonetici';
$hesapEtiket = !empty($_SESSION['kullanici_ad']) ? (string)$_SESSION['kullanici_ad'] : 'Giriş / Kayıt';
$kategoriEtiket = ['sebze' => 'Sebze', 'meyve' => 'Meyve', 'yesillik' => 'Yeşillik'];

$queryBase = [];
if ($arama !== '') $queryBase['q'] = $arama;
if ($kategori !== '') $queryBase['kategori'] = $kategori;
if ($sirala !== 'ad_asc') $queryBase['sirala'] = $sirala;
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
                        <a class="nav-link" href="index.php" aria-current="page">
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                            <span>Ürünler</span>
                        </a>
                    </li>
                    <li>
                        <a class="nav-link" href="sepet.php">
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

    <section class="kahraman">
        <div class="kapsayici">
            <h1>Günlük Taze Meyve ve Sebze Kapınızda</h1>
            <p>
                Kilo fiyatlarını netçe görerek sepetinizi kolayca oluşturun.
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
            <button type="submit" class="btn btn-ana">Ara</button>
        </form>

        <?php if ($mesaj !== ''): ?>
            <div class="bildirim" role="status" aria-live="polite"><?= e($mesaj) ?></div>
        <?php endif; ?>

        <section aria-labelledby="urunler-baslik">
            <h2 id="urunler-baslik">Bugünün Taze Ürünleri</h2>
            <div class="urun-izgara" id="urun-listesi">
                <?php if (empty($urunler)): ?>
                    <p>Aradığınız kritere uygun ürün bulunamadı.</p>
                <?php else: ?>
                    <?php foreach ($urunler as $u): ?>
                        <?php
                        $resimYolu = trim((string)($u['resim_yolu'] ?? ''));
                        $resimVar = $resimYolu !== '' && is_file(__DIR__ . '/' . ltrim($resimYolu, '/'));
                        ?>
                        <article class="urun-karti">
                            <div class="urun-gorsel">
                                <?php if ($resimVar): ?>
                                    <img src="<?= e($resimYolu) ?>" alt="<?= e((string)$u['ad']) ?>">
                                <?php else: ?>
                                    <?= e((string)$u['ad']) ?>
                                <?php endif; ?>
                            </div>
                            <div class="urun-ust">
                                <h3 class="urun-adi"><?= e((string)$u['ad']) ?></h3>
                                <span class="urun-kategori"><?= e($kategoriEtiket[$u['kategori']] ?? (string)$u['kategori']) ?></span>
                            </div>
                            <p class="urun-fiyat"><?= number_format((float)$u['kilo_fiyati'], 2, ',', '.') ?> TL / kg</p>
                            <p class="urun-aciklama"><?= e((string)$u['aciklama']) ?></p>

                            <form class="sepet-formu" method="post" action="<?= htmlspecialchars('index.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="urun_id" value="<?= (int)$u['id'] ?>">
                                <label for="kg-<?= (int)$u['id'] ?>" class="sr-only"><?= e((string)$u['ad']) ?> miktarı (kg)</label>
                                <input class="form-kontrol" type="number" id="kg-<?= (int)$u['id'] ?>" name="miktar_kg" value="1" min="0.5" max="50" step="0.5">
                                <button type="submit" name="sepete_ekle" value="1" class="btn btn-ana">Sepete Ekle</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if ($toplamSayfa > 1): ?>
                <nav class="sayfalama" aria-label="Sayfa numaraları">
                    <?php if ($sayfa > 1): ?>
                        <a href="index.php?<?= e(http_build_query(array_merge($queryBase, ['sayfa' => $sayfa - 1]))) ?>">Önceki</a>
                    <?php endif; ?>
                    <?php for ($i = 1; $i <= $toplamSayfa; $i++): ?>
                        <?php if ($i === $sayfa): ?>
                            <span class="aktif" aria-current="page"><?= $i ?></span>
                        <?php else: ?>
                            <a href="index.php?<?= e(http_build_query(array_merge($queryBase, ['sayfa' => $i]))) ?>"><?= $i ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($sayfa < $toplamSayfa): ?>
                        <a href="index.php?<?= e(http_build_query(array_merge($queryBase, ['sayfa' => $sayfa + 1]))) ?>">Sonraki</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    </main>

    <footer class="alt-bilgi">
        <div class="kapsayici alt-bilgi-ic">
            <div>
                <strong>Yeşil Market — Ramazan Bey Mahalle Manavı</strong>
                <div>Her gün 08:30 – 20:30 arası mahalleye eve teslim.</div>
            </div>
            <div>Takım Leylak · İnternet Programcılığı I</div>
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
