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

// Çıkış yapma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cikis'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    unset($_SESSION['kullanici_id'], $_SESSION['kullanici_ad'], $_SESSION['kullanici_rol']);
    $mesaj = 'Başarıyla çıkış yaptınız.';
}

// Kayıt olma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kayit'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);

    $adSoyad = trim((string)($_POST['ad_soyad'] ?? ''));
    $eposta = trim((string)($_POST['eposta'] ?? ''));
    $telefon = trim((string)($_POST['telefon'] ?? ''));
    $sifre = (string)($_POST['sifre'] ?? '');

    if ($adSoyad === '' || $eposta === '' || $telefon === '' || strlen($sifre) < 6) {
        $hata = 'Lütfen tüm alanları doldurun (şifre en az 6 karakter olmalı).';
    } elseif (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
        $hata = 'Geçerli bir e-posta adresi girin.';
    } else {
        $kontrol = $pdo->prepare("SELECT id FROM kullanicilar WHERE eposta = ?");
        $kontrol->execute([$eposta]);
        if ($kontrol->fetch()) {
            $hata = 'Bu e-posta adresi zaten kayıtlı.';
        } else {
            $sifreHash = password_hash($sifre, PASSWORD_DEFAULT);
            $ekle = $pdo->prepare(
                "INSERT INTO kullanicilar (ad_soyad, eposta, telefon, sifre_hash, rol) VALUES (?, ?, ?, ?, 'musteri')"
            );
            $ekle->execute([$adSoyad, $eposta, $telefon, $sifreHash]);
            $mesaj = 'Kayıt başarılı! Şimdi giriş yapabilirsiniz.';
        }
    }
}

// Giriş yapma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['giris'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);

    $eposta = trim((string)($_POST['eposta'] ?? ''));
    $sifre = (string)($_POST['sifre'] ?? '');

    if ($eposta === '' || $sifre === '') {
        $hata = 'Lütfen e-posta ve şifrenizi girin.';
    } else {
        $stmt = $pdo->prepare("SELECT id, ad_soyad, sifre_hash, rol FROM kullanicilar WHERE eposta = ?");
        $stmt->execute([$eposta]);
        $kullanici = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($kullanici && password_verify($sifre, (string)$kullanici['sifre_hash'])) {
            $_SESSION['kullanici_id'] = (int)$kullanici['id'];
            $_SESSION['kullanici_ad'] = (string)$kullanici['ad_soyad'];
            $_SESSION['kullanici_rol'] = (string)$kullanici['rol'];
            $mesaj = 'Hoş geldiniz, ' . $kullanici['ad_soyad'] . '!';
        } else {
            $hata = 'E-posta veya şifre hatalı.';
        }
    }
}

$sepetAdet = isset($_SESSION['sepet']) && is_array($_SESSION['sepet']) ? count($_SESSION['sepet']) : 0;
$girisYapildi = !empty($_SESSION['kullanici_id']);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giriş Yap ve Kayıt Ol | Yeşil Market</title>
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
                    <li><a href="sepet.php">🧺 Sepetim <span class="sepet-rozet"><?= $sepetAdet ?></span></a></li>
                    <li><a href="giris-kayit.php" aria-current="page">👤 Giriş / Kayıt</a></li>
                    <li><a href="yonetim.php">⚙️ Manav Paneli</a></li>
                </ul>
            </nav>
        </div>
    </header>

    <main class="kapsayici">
        <h1>Hesabınıza Giriş Yapın veya Üye Olun</h1>
        <p>Adresinizi her seferinde tekrar yazmamak ve geçmiş siparişlerinizi görmek için hesabınızı kullanabilirsiniz.</p>

        <?php if ($mesaj !== ''): ?>
            <div class="bildirim" role="status"><?= e($mesaj) ?></div>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <div class="teslimat-bilgi-kutu" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <?php if ($girisYapildi): ?>
            <section class="panel">
                <p><strong><?= e((string)$_SESSION['kullanici_ad']) ?></strong> olarak giriş yaptınız.</p>
                <p><a class="btn btn-ikincil" href="index.php">← Alışverişe Devam Et</a></p>
                <form method="post" action="giris-kayit.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button type="submit" name="cikis" value="1" class="btn btn-tehlike">Çıkış Yap</button>
                </form>
            </section>
        <?php else: ?>
            <div class="iki-kart">
                <section class="panel" aria-labelledby="giris-baslik">
                    <h2 id="giris-baslik" style="margin-top:0;">Giriş Yap</h2>
                    <form method="post" action="giris-kayit.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="giris_eposta">E-posta Adresiniz</label>
                            <input class="form-kontrol" type="email" id="giris_eposta" name="eposta" required autocomplete="email">
                        </div>
                        <div class="form-grup" style="margin-bottom:1.25rem;">
                            <label for="giris_sifre">Şifreniz</label>
                            <input class="form-kontrol" type="password" id="giris_sifre" name="sifre" required autocomplete="current-password">
                        </div>
                        <button type="submit" name="giris" value="1" class="btn btn-ana" style="width:100%;">Giriş Yap</button>
                    </form>
                </section>

                <section class="panel" aria-labelledby="kayit-baslik">
                    <h2 id="kayit-baslik" style="margin-top:0;">Yeni Üyelik Oluştur</h2>
                    <form method="post" action="giris-kayit.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="kayit_ad">Adınız Soyadınız</label>
                            <input class="form-kontrol" type="text" id="kayit_ad" name="ad_soyad" required autocomplete="name">
                        </div>
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="kayit_eposta">E-posta Adresiniz</label>
                            <input class="form-kontrol" type="email" id="kayit_eposta" name="eposta" required autocomplete="email">
                        </div>
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="kayit_telefon">Telefon Numaranız</label>
                            <input class="form-kontrol" type="tel" id="kayit_telefon" name="telefon" required autocomplete="tel">
                        </div>
                        <div class="form-grup" style="margin-bottom:1.25rem;">
                            <label for="kayit_sifre">Şifre Belirleyin (En az 6 karakter)</label>
                            <input class="form-kontrol" type="password" id="kayit_sifre" name="sifre" minlength="6" required autocomplete="new-password">
                        </div>
                        <button type="submit" name="kayit" value="1" class="btn btn-ana" style="width:100%;">Kayıt Ol</button>
                    </form>
                </section>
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
