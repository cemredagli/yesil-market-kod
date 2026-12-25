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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cikis'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);
    unset(
        $_SESSION['kullanici_id'],
        $_SESSION['kullanici_ad'],
        $_SESSION['kullanici_eposta'],
        $_SESSION['kullanici_telefon'],
        $_SESSION['kullanici_adres'],
        $_SESSION['kullanici_rol']
    );
    $mesaj = 'Başarıyla çıkış yaptınız.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kayit'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);

    $adSoyad = trim((string)($_POST['ad_soyad'] ?? ''));
    $eposta = trim((string)($_POST['eposta'] ?? ''));
    $telefon = trim((string)($_POST['telefon'] ?? ''));
    $adres = trim((string)($_POST['adres'] ?? ''));
    $sifre = (string)($_POST['sifre'] ?? '');

    if ($adSoyad === '' || $eposta === '' || $telefon === '' || strlen($sifre) < 6) {
        $hata = 'Lütfen tüm zorunlu alanları doldurun (şifre en az 6 karakter olmalı).';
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
                "INSERT INTO kullanicilar (ad_soyad, eposta, telefon, adres, sifre_hash, rol) VALUES (?, ?, ?, ?, ?, 'musteri')"
            );
            $ekle->execute([$adSoyad, $eposta, $telefon, $adres, $sifreHash]);
            $yeniId = (int)$pdo->lastInsertId();

            $_SESSION['kullanici_id'] = $yeniId;
            $_SESSION['kullanici_ad'] = $adSoyad;
            $_SESSION['kullanici_eposta'] = $eposta;
            $_SESSION['kullanici_telefon'] = $telefon;
            $_SESSION['kullanici_adres'] = $adres;
            $_SESSION['kullanici_rol'] = 'musteri';
            $mesaj = 'Kaydınız oluşturuldu ve giriş yapıldı, ' . $adSoyad . '.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['giris'])) {
    csrf_dogrula($_POST['csrf_token'] ?? null);

    $eposta = trim((string)($_POST['eposta'] ?? ''));
    $sifre = (string)($_POST['sifre'] ?? '');

    if ($eposta === '' || $sifre === '') {
        $hata = 'Lütfen e-posta ve şifrenizi girin.';
    } else {
        $stmt = $pdo->prepare("SELECT id, ad_soyad, eposta, telefon, adres, sifre_hash, rol FROM kullanicilar WHERE eposta = ?");
        $stmt->execute([$eposta]);
        $kullanici = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($kullanici && password_verify($sifre, (string)$kullanici['sifre_hash'])) {
            $_SESSION['kullanici_id'] = (int)$kullanici['id'];
            $_SESSION['kullanici_ad'] = (string)$kullanici['ad_soyad'];
            $_SESSION['kullanici_eposta'] = (string)$kullanici['eposta'];
            $_SESSION['kullanici_telefon'] = (string)$kullanici['telefon'];
            $_SESSION['kullanici_adres'] = (string)($kullanici['adres'] ?? '');
            $_SESSION['kullanici_rol'] = (string)$kullanici['rol'];
            $mesaj = 'Hoş geldiniz, ' . $kullanici['ad_soyad'] . '. Bilgileriniz sepet ekranında otomatik doldurulacaktır.';
        } else {
            $hata = 'E-posta veya şifre hatalı.';
        }
    }
}

$sepetAdet = isset($_SESSION['sepet']) && is_array($_SESSION['sepet']) ? count($_SESSION['sepet']) : 0;
$girisYapildi = !empty($_SESSION['kullanici_id']);
$yoneticiMi = ($_SESSION['kullanici_rol'] ?? '') === 'yonetici';
$hesapEtiket = !empty($_SESSION['kullanici_ad']) ? (string)$_SESSION['kullanici_ad'] : 'Giriş / Kayıt';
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
                        <a class="nav-link" href="index.php">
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
                        <a class="nav-link" href="giris-kayit.php" id="menu-hesap-link" aria-current="page">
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

    <main class="kapsayici">
        <h1 class="sayfa-baslik">Hesabınıza Giriş Yapın veya Üye Olun</h1>
        <p class="sayfa-alt-yazi">Giriş yaptığınızda adınız, telefon numaranız ve adresiniz sipariş ekranında otomatik olarak doldurulur.</p>

        <?php if ($mesaj !== ''): ?>
            <div class="bildirim" role="status"><?= e($mesaj) ?></div>
        <?php endif; ?>
        <?php if ($hata !== ''): ?>
            <div class="teslimat-bilgi-kutu" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <?php if ($girisYapildi): ?>
            <section class="panel" id="oturum-acik-panel">
                <div class="hesap-bilgi-seridi">
                    <div>
                        <h2 style="margin-bottom:0.25rem;"><?= e((string)$_SESSION['kullanici_ad']) ?></h2>
                        <p style="margin:0;color:var(--metin-soluk);font-size:0.9em;">
                            <?= $yoneticiMi ? 'Manav Yöneticisi' : 'Müşteri Hesabı' ?>
                            <?php if (!empty($_SESSION['kullanici_eposta'])): ?>
                                · <?= e((string)$_SESSION['kullanici_eposta']) ?>
                            <?php endif; ?>
                            <?php if (!empty($_SESSION['kullanici_telefon'])): ?>
                                · <?= e((string)$_SESSION['kullanici_telefon']) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:0.65rem;">
                        <a class="btn btn-ikincil" href="sepet.php">Sepete Git</a>
                        <?php if ($yoneticiMi): ?>
                            <a class="btn btn-ana" href="yonetim.php">Manav Paneli</a>
                        <?php endif; ?>
                        <form action="giris-kayit.php" method="post" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" name="cikis" value="1" class="btn btn-tehlike">Çıkış Yap</button>
                        </form>
                    </div>
                </div>
            </section>
        <?php else: ?>
            <div class="iki-kart" id="giris-kayit-formlari">
                <section class="panel" aria-labelledby="giris-baslik">
                    <h2 id="giris-baslik">Giriş Yap</h2>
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
                    <h2 id="kayit-baslik">Yeni Üyelik Oluştur</h2>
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
                            <input class="form-kontrol" type="tel" id="kayit_telefon" name="telefon" required autocomplete="tel" placeholder="05XX XXX XX XX">
                        </div>
                        <div class="form-grup" style="margin-bottom:1rem;">
                            <label for="kayit_adres">Teslimat Adresiniz (İsteğe Bağlı)</label>
                            <textarea class="form-kontrol" id="kayit_adres" name="adres" rows="2" autocomplete="street-address" placeholder="Mahalle, sokak, bina ve daire no"></textarea>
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
