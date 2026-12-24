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
    <title>Giriş / Kayıt — Yeşil Market</title>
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

    <main class="container" style="max-width:850px;margin:24px auto;padding:0 16px;">
        <h1>Giriş Yap / Kayıt Ol</h1>

        <?php if ($mesaj !== ''): ?>
            <p style="background:#e6f4ea;color:#1e4620;padding:12px;border-radius:8px;"><?= e($mesaj) ?></p>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <p style="background:#fce8e6;color:#c5221f;padding:12px;border-radius:8px;"><?= e($hata) ?></p>
        <?php endif; ?>

        <?php if ($girisYapildi): ?>
            <div style="background:#f8f9fa;padding:20px;border-radius:8px;">
                <p><strong><?= e((string)$_SESSION['kullanici_ad']) ?></strong> olarak giriş yaptınız.</p>
                <p><a href="index.php">Alışverişe devam et</a></p>
                <form method="post" action="giris-kayit.php" style="margin-top:12px;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button type="submit" name="cikis" value="1">Çıkış Yap</button>
                </form>
            </div>
        <?php else: ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:24px;">
                <section style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:10px;">
                    <h2>Giriş Yap</h2>
                    <form method="post" action="giris-kayit.php" style="display:flex;flex-direction:column;gap:12px;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div>
                            <label for="giris_eposta">E-posta</label><br>
                            <input type="email" id="giris_eposta" name="eposta" required style="width:100%;padding:8px;">
                        </div>
                        <div>
                            <label for="giris_sifre">Şifre</label><br>
                            <input type="password" id="giris_sifre" name="sifre" required style="width:100%;padding:8px;">
                        </div>
                        <button type="submit" name="giris" value="1" style="padding:10px;cursor:pointer;">Giriş Yap</button>
                    </form>
                </section>

                <section style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:10px;">
                    <h2>Kayıt Ol</h2>
                    <form method="post" action="giris-kayit.php" style="display:flex;flex-direction:column;gap:12px;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div>
                            <label for="kayit_ad">Ad Soyad</label><br>
                            <input type="text" id="kayit_ad" name="ad_soyad" required style="width:100%;padding:8px;">
                        </div>
                        <div>
                            <label for="kayit_eposta">E-posta</label><br>
                            <input type="email" id="kayit_eposta" name="eposta" required style="width:100%;padding:8px;">
                        </div>
                        <div>
                            <label for="kayit_telefon">Telefon</label><br>
                            <input type="text" id="kayit_telefon" name="telefon" required style="width:100%;padding:8px;">
                        </div>
                        <div>
                            <label for="kayit_sifre">Şifre (en az 6 karakter)</label><br>
                            <input type="password" id="kayit_sifre" name="sifre" minlength="6" required style="width:100%;padding:8px;">
                        </div>
                        <button type="submit" name="kayit" value="1" style="padding:10px;cursor:pointer;">Kayıt Ol</button>
                    </form>
                </section>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>