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

// Yeni ürün ekle (resim yükleme destekli)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['urun_ekle'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $ad = trim((string)($_POST['ad'] ?? ''));
    $kategori = (string)($_POST['kategori'] ?? 'sebze');
    $fiyat = (float)str_replace(',', '.', (string)($_POST['kilo_fiyati'] ?? '0'));
    $aciklama = trim((string)($_POST['aciklama'] ?? ''));
    $resimYolu = '';

    if ($ad === '' || $fiyat <= 0 || !in_array($kategori, ['sebze', 'meyve', 'yesillik'], true)) {
        $hata = 'Lütfen ürün adı, kategori ve geçerli bir fiyat girin.';
    } else {
        if (isset($_FILES['resim']) && $_FILES['resim']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['resim']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['resim']['error'] === UPLOAD_ERR_FORM_SIZE) {
                $hata = 'Görsel boyutu sunucu sınırını aşıyor (en fazla 2 MB).';
            } elseif ($_FILES['resim']['error'] !== UPLOAD_ERR_OK) {
                $hata = 'Görsel yüklenirken bir hata oluştu.';
            } elseif ((int)$_FILES['resim']['size'] > 2 * 1024 * 1024) {
                $hata = 'Görsel boyutu en fazla 2 MB olabilir.';
            } else {
                $uzantiHarita = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];
                $tmp = (string)$_FILES['resim']['tmp_name'];
                $bilgi = is_uploaded_file($tmp) ? @getimagesize($tmp) : false;
                $mime = is_uploaded_file($tmp) ? (string)mime_content_type($tmp) : '';
                if ($bilgi === false || !isset($uzantiHarita[$mime]) || ($bilgi['mime'] ?? '') !== $mime) {
                    $hata = 'Sadece geçerli JPG, PNG veya WebP görsel yükleyebilirsiniz.';
                } else {
                    $klasor = __DIR__ . '/yuklemeler';
                    if (!is_dir($klasor)) {
                        mkdir($klasor, 0755, true);
                    }
                    $dosyaAdi = 'urun_' . bin2hex(random_bytes(8)) . '.' . $uzantiHarita[$mime];
                    if (move_uploaded_file($tmp, $klasor . '/' . $dosyaAdi)) {
                        $resimYolu = 'yuklemeler/' . $dosyaAdi;
                    }
                }
            }
        }

        if ($hata === '') {
            $stmt = $pdo->prepare(
                "INSERT INTO urunler (ad, kategori, kilo_fiyati, aciklama, resim_yolu, aktif) VALUES (?, ?, ?, ?, ?, 1)"
            );
            $stmt->execute([$ad, $kategori, $fiyat, $aciklama, $resimYolu]);
            $mesaj = "Yeni ürün eklendi: $ad";
        }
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

// Ürün sil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['urun_sil'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    $urunId = (int)($_POST['urun_id'] ?? 0);

    if ($urunId > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM urunler WHERE id = ?");
            $stmt->execute([$urunId]);
            $mesaj = 'Ürün silindi.';
        } catch (PDOException $ex) {
            $hata = 'Bu ürün daha önce siparişlerde kullanıldığı için silinemiyor. Pasif hale getirmek için "Aktif" kutusunu kaldırıp güncelleyebilirsiniz.';
        }
    }
}

$siparisler = $pdo->query("SELECT * FROM siparisler ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$urunler = $pdo->query("SELECT * FROM urunler ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

$sepetAdet = isset($_SESSION['sepet']) && is_array($_SESSION['sepet']) ? count($_SESSION['sepet']) : 0;
$durumEtiket = [
    'hazirlaniyor' => 'Hazırlanıyor',
    'yolda' => 'Yolda',
    'teslim_edildi' => 'Teslim Edildi',
];
$kategoriEtiket = [
    'sebze' => 'Sebze',
    'meyve' => 'Meyve',
    'yesillik' => 'Yeşillik',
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
                <span class="marka-logo" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/>
                        <path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>
                    </svg>
                </span>
                <span>
                    <span class="marka-baslik">Yeşil Market — Yönetim</span>
                    <span class="marka-alt">Ramazan Bey Ürün ve Sipariş Ekranı</span>
                </span>
            </a>

            <nav aria-label="Yönetim menüsü">
                <ul class="ana-menu">
                    <li>
                        <a class="nav-link" href="index.php">
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                            <span>Mağaza</span>
                        </a>
                    </li>
                    <li>
                        <a class="nav-link" href="sepet.php">
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
                            <span>Sepetim</span>
                            <span class="sepet-rozet" id="menu-sepet-sayi"><?= $sepetAdet ?></span>
                        </a>
                    </li>
                    <li data-yonetici-link>
                        <a class="nav-link" href="yonetim.php" aria-current="page">
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>
                            <span>Manav Paneli</span>
                        </a>
                    </li>
                    <li>
                        <button type="button" class="yazi-boyut-btn" id="yazi-boyut-btn" aria-pressed="false">
                            A- Yazıyı Küçült
                        </button>
                    </li>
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
        <h1 class="sayfa-baslik">Manav Yönetim Paneli</h1>

        <?php if ($mesaj !== ''): ?>
            <div class="bildirim" role="status"><?= e($mesaj) ?></div>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <div class="teslimat-bilgi-kutu" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <section class="panel" aria-labelledby="siparisler-baslik">
            <h2 id="siparisler-baslik">Son Gelen Siparişler (<?= count($siparisler) ?>)</h2>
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
                                            <select class="form-kontrol" name="durum" aria-label="Sipariş durumu">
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
            <h2 id="urun-ekle-baslik">Yeni Ürün Ekle</h2>
            <form method="post" action="yonetim.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="iki-kart" style="margin:0 0 1rem;">
                    <div class="form-grup">
                        <label for="ad">Ürün Adı</label>
                        <input class="form-kontrol" type="text" id="ad" name="ad" required placeholder="Örn: Elma (Amasya)">
                    </div>
                    <div class="form-grup">
                        <label for="kategori">Kategori</label>
                        <select class="form-kontrol" id="kategori" name="kategori" required>
                            <option value="sebze">Sebze</option>
                            <option value="meyve">Meyve</option>
                            <option value="yesillik">Yeşillik</option>
                        </select>
                    </div>
                    <div class="form-grup">
                        <label for="kilo_fiyati">Kilo Fiyatı (TL)</label>
                        <input class="form-kontrol" type="number" id="kilo_fiyati" name="kilo_fiyati" step="0.5" min="0.5" required placeholder="60">
                    </div>
                    <div class="form-grup">
                        <label for="aciklama">Açıklama</label>
                        <input class="form-kontrol" type="text" id="aciklama" name="aciklama" placeholder="Örn: Günlük taze ürün">
                    </div>
                    <div class="form-grup">
                        <label for="resim">Ürün Fotoğrafı (JPG / PNG / WebP)</label>
                        <input class="form-kontrol" type="file" id="resim" name="resim" accept="image/jpeg,image/png,image/webp">
                    </div>
                </div>
                <button type="submit" name="urun_ekle" value="1" class="btn btn-ana">Ürünü Kaydet</button>
            </form>
        </section>

        <section class="panel" aria-labelledby="mevcut-urunler-baslik">
            <h2 id="mevcut-urunler-baslik">Mevcut Ürünler (<?= count($urunler) ?>)</h2>
            <div class="tablo-sarici">
                <table class="veri-tablosu">
                    <thead>
                        <tr>
                            <th scope="col">Ürün</th>
                            <th scope="col">Kategori</th>
                            <th scope="col">Fiyat / Durum Güncelle</th>
                            <th scope="col">Sil</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($urunler as $u): ?>
                            <tr>
                                <td><strong><?= e((string)$u['ad']) ?></strong></td>
                                <td><?= e($kategoriEtiket[$u['kategori']] ?? (string)$u['kategori']) ?></td>
                                <td>
                                    <form method="post" action="yonetim.php" style="display:flex;gap:0.65rem;align-items:center;flex-wrap:wrap;margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="urun_id" value="<?= (int)$u['id'] ?>">
                                        <input class="form-kontrol" type="number" name="kilo_fiyati" step="0.5" min="0.5" value="<?= e((string)$u['kilo_fiyati']) ?>" style="max-width:120px;" aria-label="<?= e((string)$u['ad']) ?> kilo fiyatı"> TL
                                        <label><input type="checkbox" name="aktif" <?= (int)$u['aktif'] === 1 ? 'checked' : '' ?>> Aktif</label>
                                        <button type="submit" name="fiyat_guncelle" value="1" class="btn btn-ikincil">Güncelle</button>
                                    </form>
                                </td>
                                <td>
                                    <form method="post" action="yonetim.php" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="urun_id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" name="urun_sil" value="1" class="btn btn-tehlike">Sil</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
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
