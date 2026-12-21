# CHN — Register, E-posta Doğrulama, Login, Cookie & Session Akış Detayları

Bu doküman, CHN projesindeki **kayıt → e-posta doğrulama → giriş → cookie/session → yönlendirme → çıkış** döngüsünün teknik işleyişini adım adım açıklar.

---

## 1. İlk Giriş ve Yönlendirme (`index.php` & `.htaccess`)

1. Kullanıcı tarayıcıdan `https://localhost/CHN/` adresine girdiğinde `.htaccess` içindeki `DirectoryIndex index.php` kuralı isteği `index.php` dosyasına yönlendirir.
2. `index.php`, `backend/auth.php` içindeki `chnStartSession()` fonksiyonunu çağırır:
   - Tarayıcıdan gelen `PHPSESSID` cookie'si varsa PHP bunu sunucudaki session dosyasıyla eşleştirir ve `$_SESSION` dizisini doldurur.
   - `$_SESSION['last_activity']` üzerinden 30 dakikalık inaktivite zaman aşımı kontrol edilir.
3. `index.php` oturum durumuna göre yönlendirme yapar:
   - `$_SESSION['user_id']` ve `$_SESSION['role']` **doluysa**: `chnDashboardUrlForRole($_SESSION['role'])` ile rolüne uygun dashboard'a (`pages/dashboard-test.php?role=<rol>`) `Location` header'ı ile yönlendirir.
   - **Boşsa** (giriş yapılmamış veya session süresi dolmuşsa): `login.php` sayfasına yönlendirir.

---

## 2. Kayıt Akışı (Register Cycle)

### A. Ön Yüz (`register.php` + `js/auth.js`)
1. Kullanıcı kayıt formunu doldurup gönderdiğinde `js/auth.js` içindeki `initRegisterForm()` `submit` olayını yakalar (`event.preventDefault()`).
2. Tarayıcı tarafında ön doğrulama yapılır:
   - Ad / soyad formatı
   - Doğum tarihi aralığı (`1900-01-01` – bugün)
   - Cinsiyet (`female` / `male`)
   - Ülke kodu
   - Kimlik numarası (`TR` seçiliyse 11 haneli TC Kimlik No algoritması; diğer ülkeler için pasaport/kimlik formatı)
   - E-posta formatı
   - Telefon normalizasyonu (`+` ve rakamlar, max 16 karakter)
   - Şifre gücü ve şifre tekrarı eşleşmesi
   - Kullanım Koşulları onay kutusunun işaretli olması (baştan işaretsiz gelir). Koşullar metni formu kaybettirmeden `#terms-dialog` penceresinde açılır; aynı metin `terms.php` sayfasında da vardır (`include/terms-content.php` + `lang/<dil>/terms.php`).
3. `sendForm()` fonksiyonu `fetch('backend/register.php', ...)` ile isteği gönderir:
   - **Method:** `POST`
   - **Credentials:** `credentials: 'same-origin'`
   - **Headers:** `Content-Type: application/json`, `Accept: application/json`
   - **Body:** `first_name`, `last_name`, `birth_date`, `gender`, `nationality`, `national_id`, `email`, `phone`, `password`, `password_confirm`, `terms_accepted` (`true`) alanlarını içeren JSON.

### B. Arka Yüz (`backend/register.php`)
1. `chnRequireJsonPost()`:
   - HTTP metodunun `POST` olduğunu doğrular (değilse `405 METHOD_NOT_ALLOWED`).
   - `php://input` üzerinden ham JSON gövdesini `json_decode(..., true)` ile çözer (geçersizse `400 INVALID_JSON`).
   - `terms_accepted` değeri `true` değilse veritabanına dokunmadan `422 TERMS_NOT_ACCEPTED` döner. Onay DB'ye ayrıca yazılmaz: bu uçtan açılan her hesap koşulları kabul etmiştir, kabul zamanı `user.created_at` değeridir. Admin'in oluşturduğu hesaplar bu kontrolden geçmez.
2. **Sunucu Taraflı Karakter Seti ve Format Doğrulaması (`backend/validation.php`):**
   - Frontend doğrulaması atlatılsa bile backend tüm alanları bağımsız doğrular.
   - `CHN_ALLOWED_LETTERS` (`A-Za-zçÇğĞıİöÖşŞüÜ`) sabiti ile yalnızca İngilizce ve Türkçe Latin harflere + alan bazlı izinli noktalama işaretlerine izin verilir.
   - Geçersiz veri varsa veritabanına dokunmadan `400 INVALID_INPUT` döner.
3. **Tekrarlı E-posta Kontrolü:**
   - `backend/db.php` içindeki `chnGetPdo()` ile MySQL'e Prepared Statement (`SELECT user_id FROM user WHERE email = :email LIMIT 1`) atılır.
   - Kayıt varsa `409 EMAIL_EXISTS` döner.
4. **Şifre Hashleme & Doğrulama Token'ı:**
   - Şifre `password_hash($password, PASSWORD_DEFAULT)` ile tek yönlü hashlenir; düz şifre asla saklanmaz.
   - `bin2hex(random_bytes(32))` ile 64 karakterlik kriptografik olarak rastgele bir `verify_token` üretilir.
5. **PDO Transaction ile Çift Tablo Kaydı:**
   - İki tabloya yazılacağı için `$pdo->beginTransaction()` başlatılır:
     1. `user` tablosuna `role = 'patient'`, `verify = 0`, `verify_token = <64-char hex>` değerleriyle ekleme yapılır. (Public kayıt sadece `patient` rolü açar.)
     2. `$pdo->lastInsertId()` ile oluşan `user_id` alınır ve `patient` tablosuna `(user_id)` eklenir.
   - Her ikisi de başarılıysa `$pdo->commit()`, hata olursa `$pdo->rollBack()` çalışır ve hata `logs/error.log` dosyasına yazılır (`500 SERVER_ERROR`).
6. **Doğrulama Maili Gönderimi (`backend/mailer.php`):**
   - `APP_URL` (`.env` içinden) + `/verify-acc.php?token=<verify_token>` linki hazırlanır.
   - `sendEmail()` PHPMailer + SMTP (`STARTTLS`) üzerinden HTML e-postayı gönderir.
7. Frontend'e `201 Created` ile `{"ok": true, "data": {}, "message": "..."}` döner. `js/auth.js` formu gizleyip başarı kutusunu (`#register-success`) gösterir.

---

## 3. E-posta Doğrulama Akışı (`verify-acc.php`)

1. Kullanıcı e-postasındaki `https://localhost/CHN/verify-acc.php?token=...` linkine tıklar (`GET` isteği).
2. `verify-acc.php`, token'ın 64 karakterlik hex formatında (`^[a-f0-9]{64}$`) olduğunu kontrol eder.
3. `SELECT user_id, verify FROM user WHERE verify_token = :token LIMIT 1` sorgusu çalıştırılır.
4. Eşleşen kullanıcı bulunursa:
   - `UPDATE user SET verify = 1, verify_token = NULL WHERE user_id = :user_id` ile hesap doğrulanır ve token tek kullanımlık olacak şekilde silinir.
   - Ekranda doğrulama başarılı mesajı ve `login.php` butonu gösterilir.
5. Token geçersizse veya daha önce kullanılmışsa (`verify_token` artık `NULL` olduğu için) hata mesajı gösterilir.

### Yeniden Doğrulama E-postası (`backend/resend_verification.php`)
- Kullanıcı doğrulanmamış hesabıyla `login.php` üzerinden giriş yapmaya çalıştığında (`403 ACCOUNT_NOT_VERIFIED`), uyarı mesajının altında **Resend verification email** butonu görünür.
- Tıklandığında `js/auth.js`, e-posta adresini `POST backend/resend_verification.php` endpoint'ine gönderir:
  - Geçerli e-posta formatı ve aynı e-posta için 60 saniyelik oturum cooldown'ı kontrol edilir.
  - Hesap mevcut, doğrulanmamış (`verify = 0`) ve banlı değilse (`is_banned = 0`) `FOR UPDATE` transaction içinde yeni 64 karakterlik `verify_token` üretilir, commit sonrası `chnSendNotificationEmail()` ile yeni doğrulama e-postası gönderilir.
  - Hesap enumeration'ı önlemek için her geçerli e-postada aynı `200 OK` yanıtı döndürülür.

---

## 4. Giriş Akışı (Login Cycle)

### A. Ön Yüz (`login.php` + `js/auth.js`)
1. `initLoginForm()` e-posta ve şifrenin boş olmadığını kontrol eder.
2. `fetch('backend/login.php', { method: 'POST', credentials: 'same-origin', ... })` ile JSON gönderir.

### B. Arka Yüz (`backend/login.php`)
1. `chnStartSession()` çağrılır, ardından `chnRequireJsonPost()` ile JSON gövdesi alınır.
2. E-posta formatı geçersiz veya şifre boşsa `422 INVALID_INPUT` döner.
3. **Brute-Force Koruması & Yarış Durumu (Race Condition) Engeli:**
   - `$pdo->beginTransaction()` başlatılır ve `SELECT ... FROM user WHERE email = :email LIMIT 1 FOR UPDATE` çalıştırılır.
   - `FOR UPDATE` satırı transaction bitene kadar kilitler; eşzamanlı paralel istekler sıraya girer ve 5 deneme limiti aşılamaz.
4. **Kontrol Sırası:**
   - **Kullanıcı yoksa:** Transaction kapatılır ve `401 INVALID_CREDENTIALS` döner.
   - **Hesap zaten kilitliyse (`locked_until > şimdi`):** Transaction kapatılır ve `429 ACCOUNT_LOCKED` döner.
   - **Şifre yanlışsa (`!password_verify(...)`):**
     - `failed_attempts` 1 artırılır.
     - `failed_attempts >= 5` (`LOGIN_MAX_ATTEMPTS`) olduysa `locked_until` şu an + 15 dakika (`LOGIN_LOCKOUT_TIME = 900` sn) olarak güncellenir, `commit()` sonrası `429 ACCOUNT_LOCKED` döner.
     - 5'in altındaysa `commit()` sonrası `401 INVALID_CREDENTIALS` döner.
   - **Şifre doğru ama `verify !== 1` ise:**
     - Transaction kapatılır ve `403 ACCOUNT_NOT_VERIFIED` döner. (`js/auth.js` bunu sarı uyarı kutusu olarak gösterir.)
   - **Şifre doğru VE `verify === 1` ise:**
     - `failed_attempts = 0` ve `locked_until = NULL` yapılır, `$pdo->commit()` ile kilit açılır.
5. **Session Oluşturma ve Yanıt:**
   - `session_regenerate_id(true)` çağrılır (eski session ID'yi iptal edip yeni ID üretir — *Session Fixation* saldırısını önler).
   - `$_SESSION` içine şu veriler yazılır:
     - `user_id`
     - `role`
     - `name`
     - `surname`
     - `last_activity = time()`
   - Sunucu `200 OK` ile `{"ok": true, "data": {"redirect": "pages/dashboard-test.php?role=<rol>"}, "message": "Logged in."}` döner.
6. `js/auth.js` yanıtı alınca `safeRedirect()` ile URL'nin aynı origin'de olduğunu doğrular ve `window.location.assign(target)` ile kullanıcıyı dashboard'a yönlendirir.

---

## 5. Cookie ve Session Mimarisi

### A. PHP Session Cookie'si (`PHPSESSID`)
`backend/auth.php` içindeki `chnStartSession()` tarafından şu ayarlarla yönetilir:
- **`session.use_strict_mode = 1`:** Sunucu, kendi üretmediği bir `PHPSESSID` değerini kabul etmez; geçersiz/bilinmeyen bir cookie gelirse yeni ve temiz bir session ID üretir.
- **`lifetime = 0` (Session Cookie):** Tarayıcı tamamen kapatıldığında silinir (*Remember Me* kapalıdır).
- **`path = '/'`:** Sitenin tüm alt yollarında geçerlidir.
- **`httponly = true`:** JavaScript (`document.cookie`) bu cookie'yi okuyamaz; XSS saldırılarında session çalınmasını engeller.
- **`samesite = 'Lax'`:** Üçüncü parti sitelerden yapılan `POST` / `fetch` isteklerinde cookie gönderilmez (CSRF koruması).
- **`secure = true` (HTTPS ise):** Yerel `https://localhost` ve canlı HTTPS ortamında otomatik `true` olur (yalnızca düz HTTP üzerinde `false` kalır).

### B. Sunucu Tarafı Session Verisi ve 30 Dakika İnaktivite Zaman Aşımı
- Kullanıcının `user_id`, `role`, `name`, `surname` bilgileri **cookie içinde değil**, sunucu tarafında PHP'nin session deposunda (`$_SESSION`) tutulur; tarayıcıya sadece rastgele `PHPSESSID` anahtarı gönderilir.
- Her `chnStartSession()` çağrısında:
  1. `time() - $_SESSION['last_activity'] > 1800` (`SESSION_LIFETIME = 1800` sn = 30 dk) ise `chnDestroySession()` çağrılır:
     - `$_SESSION = []` ile RAM'deki dizi sıfırlanır.
     - `setcookie(session_name(), '', ['expires' => time() - 42000, ...])` ile tarayıcıdaki `PHPSESSID` cookie'si silinir.
     - `session_destroy()` ile sunucudaki session dosyası silinir.
     - Ardından temiz bir boş session başlatılır; kullanıcı artık giriş yapmamış sayılır.
  2. Süre dolmamışsa `$_SESSION['last_activity'] = time()` güncellenir (kayan 30 dakikalık pencere).

### C. Dil Tercihi Cookie'si (`chn_lang`)
- `include/i18n.php` tarafından `chn_lang` (`en`, `tr`, `ru`) kalıcı cookie'de tutulur.
- Aktif bir oturum varsa `chnStartSession()` bu cookie değerini `$_SESSION['lang']` ile senkronize eder.

### D. Korumalı Sayfa ve API Yetkilendirmesi (`requireRole()`)
- `backend/auth.php` içinde tanımlı `requireRole(array $allowedRoles, bool $isApi = true)`:
  - Oturum yoksa: API ise `401 UNAUTHORIZED` JSON, HTML sayfası ise `login.php`'ye yönlendirme yapar.
  - Oturum var ama rol yetkisizse: API ise `403 FORBIDDEN` JSON, HTML sayfası ise kullanıcının kendi rolünün dashboard'una yönlendirme yapar.

---

## 6. Çıkış Akışı (Logout Cycle)

### A. Ön Yüz (`include/top-bar.php` + `js/topbar.js`)
1. `include/top-bar.php`, `backend/logout.php` dosyasının mevcut olduğunu (`$chnHasLogoutEndpoint`) doğruladığında kullanıcı açılır menüsünde `.topbar__menu-item.topbar__menu-item--danger` sınıfıyla `<button type="button" id="chn-logout-btn" data-logout-button>` butonunu render eder (`data-logout-url` ve `data-login-url` öznitelikleriyle).
2. `pages/*.php` sayfaları `js/topbar.js?v=<?= filemtime(...) ?>` ile scriptin güncel sürümünü yükler.
3. Kullanıcı çıkış butonuna tıkladığında `js/topbar.js` içindeki `initLogoutButton()` çift gönderimi önlemek için butonu geçici olarak devre dışı bırakır (`disabled = true`, `aria-busy="true"`) ve `fetch(logoutUrl, ...)` isteğini atar:
   - **Method:** `POST`
   - **Credentials:** `credentials: 'same-origin'`
   - **Headers:** `Content-Type: application/json`, `Accept: application/json`
   - **Body:** `{}`
4. Sunucudan `response.ok && body.ok === true` yanıtı alındığında `safeRedirect(body.data?.redirect) || safeRedirect(button.dataset.loginUrl)` ile URL'nin aynı origin'de olduğu doğrulanır ve `window.location.assign(target)` ile kullanıcı `login.php` sayfasına yönlendirilir. İstek başarısız olursa buton yeniden aktif edilir.

### B. Arka Yüz (`backend/logout.php`)
1. `chnStartSession()` ile mevcut oturum yüklenir.
2. `chnRequireJsonPost()` ile isteğin `POST` ve gövdesinin geçerli JSON olduğu doğrulanır (GET istekleri veya geçersiz JSON reddedilir).
3. `chnDestroySession()` (`backend/auth.php`) çalıştırılır:
   - `$_SESSION = []` ile sunucu belleğindeki oturum dizisi temizlenir.
   - `setcookie(session_name(), '', ['expires' => time() - 42000, ...])` ile tarayıcıdaki `PHPSESSID` cookie'si geçersiz kılınarak silinir.
   - `session_destroy()` ile sunucudaki session dosyası kalıcı olarak silinir.
4. `chnJsonSuccess(['redirect' => $baseUrl . 'login.php'], 'Logged out.', 200)` ile `200 OK` JSON yanıtı döndürülür; yönlendirme istemci tarafında yapılır.

---

## 7. Şifremi Unuttum ve Şifre Sıfırlama Akışı (`forgot-password.php` & `reset-password.php`)

1. Kullanıcı `login.php` üzerindeki **Forgot password?** bağlantısına tıkladığında `forgot-password.php` sayfasına yönlendirilir.
2. E-posta adresi girilip gönderildiğinde `js/auth.js` (`initForgotPasswordForm()`) `POST backend/request_password_reset.php` isteği atar:
   - Geçerli e-posta formatı doğrulanır; aynı e-posta için oturum bazlı 60 saniyelik cooldown uygulanır.
   - Veritabanı şeması değiştirilmeden mevcut `user.verify_token` kolonu (`verify = 1` ve `is_banned = 0` olan doğrulanmış hesaplar için) kullanılır; 64 karakterlik rastgele kimlik + 30 dakikalık son kullanma zamanı + sunucu `HMAC-SHA256` imzasından oluşan imzalı token üretilir ve DB'de yalnızca ham kimliğin `hash('sha256', $rawId)` özeti saklanır (kayıt doğrulama ham token tuttuğu için çakışmaz).
   - Transaction commit edildikten sonra `chnSendNotificationEmail()` ile `reset-password.php?token=<imzali_token>` bağlantısını içeren e-posta gönderilir.
   - Hesap enumeration'ı önlemek için e-posta kayıtlı/uygun olsa da olmasa da aynı `200 OK` yanıtı döndürülür.
3. Kullanıcı e-postadaki bağlantıya tıkladığında `reset-password.php` önce HMAC imzasını ve 30 dakikalık süreyi (`chnParsePasswordResetToken()`), ardından DB'deki `verify_token = :hash AND verify = 1 AND is_banned = 0` kaydını kontrol eder; geçerliyse yeni şifre formunu gösterir.
4. Form gönderildiğinde `js/auth.js` (`initResetPasswordForm()`) `POST backend/reset_password.php` isteği atar:
   - Şifre gücü (`chnIsValidPassword()`) ve eşleşme doğrulanır.
   - `FOR UPDATE` transaction içinde token tekrar doğrulanır; yeni `password_hash` kaydedilir, `verify_token = NULL` yapılarak link **tek kullanımlık** olarak tüketilir ve `failed_attempts = 0`, `locked_until = NULL` sıfırlanır.
   - `chnCreateNotification()` ile top-bar bildirimi yazılır, transaction commit edilir ve ardından `chnSendNotificationEmail()` ile standart CHN şablonunda *"Your CHN password was changed"* bilgilendirme e-postası gönderilir.
