# NovaSektör v2 — Tarayıcı Tabanlı Uzay Strateji Motoru

**NovaSektör v2**, harici framework bağımlılığı olmadan saf **PHP 8+**, **MySQL / MariaDB (PDO)** ve **JavaScript** ile geliştirilmiş, açık kaynaklı ve çok oyunculu bir tarayıcı uzay strateji oyunu motorudur.

## Öne Çıkan Özellikler

- **Tek Tıkla Kurulum Sihirbazı (`kurulum.php`):** Veritabanı tablolarını, indeksleri ve yönetici hesabını otomatik oluşturur; kurulum sonrası kendini silerek güvenlik kilidi uygular.
- **Yapay Zekâ Bot Motoru (`AiBotEngine`):** Farklı kişilik profillerine (`balanced`, `raider`, `economist`) sahip otonom botlar gezegen geliştirir, filo basar ve saldırı düzenler.
- **Filo, Radar ve Savaş Sistemi (`FleetCombatEngine`):** Gerçek zamanlı sefer süreleri, casusluk, galaksi haritası, detaylı savaş raporları ve günlük korsan baskınları (`PirateRaidEngine`).
- **Gezegenler Arası Lojistik Ağı (`LogisticsEngine`):** Koloniler arası otomatik kaynak sevkiyatı ve merkezi depo yönetimi.
- **Ekonomi, Araştırma ve Görevler:** 18 farklı gezegen binası, 16 teknoloji araştırması, 14 gemi sınıfı, günlük görevler, giriş serisi ödülleri ve ticaret sistemi.
- **Gelişmiş Yönetim Paneli (`admin.php`):** Site adı/logosu özelleştirme, oyun hızı ve denge ayarları (`game_config`), bot yönetimi (`bot_manager.php`) ve oyuncu kontrolü.
- **Mobil / Harici API Desteği (`api/`):** Token tabanlı oturum açma, galaksi verisi ve oyuncu durumu uç noktaları.

## Gereksinimler

- **PHP:** 8.0 veya üzeri (`pdo_mysql`, `json`, `mbstring` eklentileri aktif)
- **Veritabanı:** MySQL 5.7+ veya MariaDB 10.3+
- **Web Sunucusu:** Apache (`.htaccess` destekli) veya Nginx

## Kurulum Adımları

1. Depoyu indirin veya klonlayın ve dosyaları sunucunuzun ana dizinine (`public_html` / `htdocs`) yükleyin.
2. Hosting panelinizden boş bir **MySQL / MariaDB** veritabanı oluşturun.
3. Tarayıcınızdan `https://siteadresiniz.com/kurulum.php` adresine gidin.
4. Veritabanı bilgilerini ve ilk yönetici hesabını girip **Kurulumu Başlat** butonuna basın.
5. Kurulum tamamlandığında sistem `config/db_config.json` dosyasını oluşturacak ve `kurulum.php` dosyasını otomatik olarak silecektir.

## Otomatik Zamanlayıcı (Cron Job) Ayarı

Botların hamle yapması, filoların varış işlemlerinin tamamlanması ve korsan baskınlarının tetiklenmesi için sunucu panelinizden (cPanel / Plesk) dakikada bir çalışacak şekilde Cron Job tanımlayın:

```bash
* * * * * php /sunucu/dosya/yolunuz/ai_bot_run.php >/dev/null 2>&1