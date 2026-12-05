# CHN Devlet Sistemleri Entegrasyonu — RESTful API Mimari Planı

Bu doküman, **CHN (Cyprus Health-Care Network)** veritabanındaki yetkili verileri onaylı ve token doğrulamalı devlet kurumlarına JSON formatında sunmak (ve Nüfus/Kimlik senkronizasyonu için sınırlı güncelleme almak) üzere tasarlanan **Raspberry Pi Zero W API Gateway + CHN Internal Backend** mimarisinin kesinleştirilmiş planıdır.

---

## 1. Genel Mimari ve Trafik Akışı

```text
[Devlet Kurumu / Dairesi]
        │  HTTPS + Authorization: Bearer chn_live_<64-hex>
        ▼
[ngrok (Statik Ücretsiz Domain)]
        │  HTTPS -> localhost:8000 (X-Forwarded-For ile kurum IP'si)
        ▼
[Raspberry Pi Zero W — Python FastAPI Gateway (api-gateway/)]
        │  - Rate Limit (in-memory, varsayılan 60 req/dk)
        │  - Pydantic girdi doğrulama & OpenAPI (/docs)
        │  - HMAC-SHA256 imzalama + X-Client-IP aktarımı
        │
        │  Yerel Ağ (LAN, sabit iç IP)
        ▼
[CHN Host — Apache / PHP Internal API (restful-api/v1/*)]
        │  - Pi LAN IP + HMAC-SHA256 + 30 sn replay kontrolü
        │  - Token SHA-256 + allowed_ip + SET permissions kontrolü
        │  - api_call_log audit kaydı + veri filtreleme
        ▼
[CHN MySQL DB]
```

### Katman Sorumlulukları
- **Raspberry Pi Zero W (`api-gateway/`):** Dış dünyaya açılan tek kapıdır. Veritabanına doğrudan bağlanmaz. İstek şemasını doğrular, rate-limit uygular, `/docs` Swagger arayüzünü sunar ve imzalı isteği CHN Host'a iletir.
- **CHN Host (`restful-api/v1/`):** İş kuralları, token/yetki/IP doğrulaması, veri maskeleme ve `api_call_log` kaydı tek merkezde burada tutulur.

---

## 2. Teknoloji ve Donanım Kararları

| Katman | Seçilen Teknoloji / Yaklaşım | Gerekçe / Not |
| :--- | :--- | :--- |
| **API Gateway (Pi)** | **Python + FastAPI + Uvicorn + httpx** | Düşük RAM (~40–60 MB), async proxy, Pydantic şema doğrulama, otomatik `/docs` |
| **Gateway Donanımı** | **Raspberry Pi Zero W** (`512 MB RAM`, ARMv6) | `uvicorn --workers 1` ile çalıştırılır; kurulumda `piwheels` kullanılır |
| **Dış Erişim & TLS** | **ngrok (Statik Ücretsiz Domain)** | Domain/port forwarding gerektirmez; sabit URL ile `.env` uyumu |
| **Pi ↔ CHN Bağlantısı** | **Aynı Yerel Ağ (LAN)** | İki cihaza modemden sabit yerel IP atanır |
| **Internal Backend** | **PHP 8 + PDO (`restful-api/v1/`)** | Mevcut CHN backend (`db.php`, `validation.php`) ile tam uyum |

---

## 3. Güvenlik Mimarisi

### 3.1. Kurum → Raspberry Pi (Dış Katman)
1. Tüm dış trafik `ngrok` üzerinden zorunlu **HTTPS** ile gelir.
2. Her istekte `Authorization: Bearer <raw_token>` zorunludur (`/health`, `/docs`, `/openapi.json` hariç).
3. **In-Memory Rate Limiting:** Pi Zero W üzerinde Redis olmadan hafif sliding-window sayaç çalışır (`api_auth_token.rate_limit_per_minute`, NULL ise varsayılan **60 istek/dakika**). Aşımda `429 Too Many Requests` döner.

### 3.2. Raspberry Pi → CHN Host (İç Katman)
CHN'nin web oturumu (`$_SESSION`) kullanılmaz. Pi, her iç isteğe şu imzalı başlıkları ekler:
- `X-Internal-Key`: İki taraftaki `.env` dosyasında tutulan gateway anahtarı.
- `X-Timestamp`: Unix epoch saniye (CHN tarafında `±30 saniye` penceresi ile replay koruması).
- `X-Client-IP`: `ngrok`'tan gelen `X-Forwarded-For` içindeki gerçek kurum IP'si.
- `X-Signature`: `HMAC-SHA256(INTERNAL_HMAC_SECRET, METHOD + "\n" + PATH + "\n" + TIMESTAMP + "\n" + CLIENT_IP + "\n" + BODY)`.

CHN PHP tarafı:
1. `$_SERVER['REMOTE_ADDR'] === getenv('ALLOWED_GATEWAY_IP')` kontrolü yapar.
2. `X-Internal-Key`, `X-Timestamp` ve `X-Signature` (`hash_equals`) doğrular.

---

## 4. Veritabanı Değişiklikleri (`db/schema.sql`)

Mevcut `db/schema.sql` yapısındaki API tabloları aşağıdaki kararlar doğrultusunda güncellenecektir:

### 4.1. `requester` Tablosu
- Tek kurum = tek yetkili cihaz kuralı gereği `allowed_ip VARCHAR(45) NULL` kolonu eklenir (**Esnek mod**):
  - `allowed_ip` **doluysa**: Geçerli token + eşleşen `X-Client-IP` zorunludur.
  - `allowed_ip` **`NULL` ise**: Yalnızca geçerli Bearer Token ile erişime izin verilir (geliştirme/test kolaylığı).

### 4.2. `api_permission` Tablosunun Kaldırılması
- `api_permission` tablosu şemadan tamamen kaldırılır; ara tablo kullanılmaz.

### 4.3. `api_auth` → `api_auth_token` Dönüşümü
- Tablo adı **`api_auth_token`** olarak değiştirilir (`api_call_log.fk_api_call_auth` ve `tr_api_auth_bi` / `tr_api_auth_bu` trigger'ları güncellenir).
- İçine `SET` tipinde **`permissions`** kolonu eklenir (8 yetki = MySQL'de 1 byte bitmask, SQL'de okunabilir metin):
  ```sql
  permissions SET(
    'patients:read',
    'patients:write',
    'cases:read',
    'appointments:read',
    'emergencies:read',
    'hospitals:read',
    'doctors:read',
    'stats:read'
  ) NOT NULL DEFAULT ''
  ```

### 4.4. Token Politikası
- **Format:** `chn_live_<64-char-hex>` (256-bit entropi). Oluşturulduğunda admin'e **tek seferlik** gösterilir; DB'de `api_auth_token.token` kolonunda yalnızca **`SHA-256` hash** saklanır.
- **Geçerlilik Süresi (`expires_at`):** Varsayılan **1 yıl (365 gün)**; istendiğinde süresiz (`NULL`) atanabilir.
- **Doğrulama Koşulları:** `is_active = 1`, `revoked_at IS NULL`, `valid_from <= NOW()`, `(expires_at IS NULL OR expires_at > NOW())` ve bağlı `requester.is_active = 1`.

---

## 5. Veri Kapsamı, Hukuki Sınırlar (KVKK / GDPR) ve Endpoint'ler

### 5.1. Kesinlikle Paylaşılmayacak Alanlar
- `user.password`, `verify`, `verify_token`, `failed_attempts`, `locked_until`, `is_banned`.
- `feedback`, `response`, `notification` tabloları.
- Doktor/personelin kişisel `email`, `phone`, `national_id` bilgileri.
- `emergency_log.ip_address`.
- **URL'de PII yasağı:** `national_id` veya `email` sorguları `GET` query string içinde değil `POST` gövdesinde gönderilir.

### 5.2. Endpoint Kataloğu (`/api/v1/...`)

| Endpoint | Metod | Gerekli Yetki (`SET`) | Açıklama |
| :--- | :--- | :--- | :--- |
| `/api/v1/health` | `GET` | *(Token gerekmez)* | Gateway + CHN Backend + DB bağlantı durumu |
| `/api/v1/patients/{patient_id}` | `GET` | `patients:read` | Hasta kimlik ve iletişim bilgileri (`user` + `patient`) |
| `/api/v1/patients/lookup` | `POST` | `patients:read` | Body'de `national_id` veya `email` ile hasta arama |
| `/api/v1/patients/{patient_id}` | `PATCH` | `patients:write` | Nüfus/Kimlik senkronizasyonu (yalnızca whitelist alanlar) |
| `/api/v1/patients/{patient_id}/cases` | `GET` | `cases:read` | Hastanın tıbbi vakaları (`state`, `tier` filtreli, sayfalamalı) |
| `/api/v1/cases/{case_id}` | `GET` | `cases:read` | Vaka detayı + bağlı `diagnosis` ve `treatment` listesi |
| `/api/v1/patients/{patient_id}/appointments` | `GET` | `appointments:read` | Hastanın randevu geçmişi (sayfalamalı) |
| `/api/v1/emergencies` | `GET` | `emergencies:read` | Tarih, hastane, durum filtreli acil kayıtlar (sayfalamalı) |
| `/api/v1/hospitals` | `GET` | `hospitals:read` | Aktif kamu hastaneleri ve bölümleri (sayfalamalı) |
| `/api/v1/doctors` | `GET` | `doctors:read` | Kamu doktor ve branş kadrosu — kişisel iletişimsiz (sayfalamalı) |
| `/api/v1/stats/overview` | `GET` | `stats:read` | Anonim toplu sağlık istatistikleri (`COUNT(*) ... GROUP BY`) |

### 5.3. `PATCH /api/v1/patients/{patient_id}` (`patients:write`) Kısıtları
- **İzinli Alanlar (Whitelist):** `name`, `surname`, `gender`, `birth_date`, `nationality`, `national_id`, `full_address`, `phone` (mevcut `backend/validation.php` kurallarıyla doğrulanır).
- **Yasaklılar:** `role`, `is_banned`, `verify`, `password`, `email` ve tüm tıbbi kayıtlar.

### 5.4. Sayfalama (Pagination) & Standart JSON Zarfı
- Liste dönen tüm endpoint'lerde **varsayılan `limit=20`**, **maksimum `limit=50`** uygulanır (Pi Zero W bellek koruması).
- Başarılı yanıt:
  ```json
  {
    "ok": true,
    "data": {},
    "meta": { "page": 1, "limit": 20, "total": 120, "total_pages": 6 },
    "timestamp": "2026-12-04T12:00:00Z"
  }
  ```
- Hata yanıtı:
  ```json
  {
    "ok": false,
    "error": "INVALID_TOKEN | IP_NOT_ALLOWED | INSUFFICIENT_PERMISSION | RATE_LIMITED | VALIDATION_ERROR | NOT_FOUND",
    "message": "...",
    "timestamp": "2026-12-04T12:00:00Z"
  }
  ```

---

## 6. Audit Loglama (`api_call_log`) ve Dokümantasyon (`/docs`)

- **`api_call_log`:** Hem `accepted` hem `rejected` (geçersiz token, hatalı IP, yetersiz yetki, süresi dolmuş token) istekler kaydedilir. Tanınmayan tokenlarda `api_auth_id = NULL` yazılır.
- **PII Koruması:** Ham token, `Authorization` başlığı, tıbbi yanıt gövdeleri ve PII içeren parametreler kesinlikle loglanmaz; `endpoint` kolonuna temiz rota şablonu (ör. `/api/v1/patients/{id}`) yazılır.
- **OpenAPI / Swagger:** Pi Gateway üzerindeki `/docs` ve `/openapi.json` açık bırakılır (gerçek veri içermez, yalnızca şema dokümantasyonu sunar).

---

## 7. Admin Paneli Yönetimi (`API Clients & Tokens`)

CHN Admin paneline eklenecek yeni yönetim ekranı:
- **Sayfa & Menü:** `pages/api-clients.php` + `include/sidebar-menu-manager.php` (`admin` rolüne özel).
- **Özellikler:**
  - `requester` ekleme / düzenleme / aktif-pasif yapma (`allowed_ip` dahil).
  - `api_auth_token` üretme: 8 `SET` yetkisi için checkbox'lar, geçerlilik süresi (varsayılan 1 yıl / süresiz), `rate_limit_per_minute` (varsayılan 60). Üretilen ham token modalda tek seferlik kopyalanır.
  - Tek tıkla token iptali (`revoke`) ve `api_call_log` denetim geçmişini görüntüleme.
- **Çoklu Dil:** `lang/{en,tr,ru}/api_clients.php` ile tam EN/TR/RU desteği.

---

## 8. Önerilen Klasör Yapısı

```text
CHN/
├── restful-api/
│   ├── api-gateway/                # Raspberry Pi Zero W (Python FastAPI)
│   │   ├── main.py                 # FastAPI app, route'lar, /docs
│   │   ├── config.py               # .env ayarları (CHN_BASE_URL, HMAC secret vb.)
│   │   ├── signing.py              # HMAC-SHA256 imza ve header üretimi
│   │   ├── rate_limit.py           # Hafif in-memory sliding window limiter
│   │   ├── schemas.py              # Pydantic request/response modelleri
│   │   ├── requirements.txt
│   │   ├── .env.example
│   │   └── tests/                  # pytest + TestClient testleri
│   └── v1/
│       ├── .htaccess
│       ├── index.php
│       ├── bootstrap.php           # HMAC + Pi IP + token + permission + audit log
│       ├── health.php
│       ├── patients.php            # GET /{id}, POST /lookup, PATCH /{id}
│       ├── cases.php               # GET /patients/{id}/cases, GET /cases/{id}
│       ├── appointments.php        # GET /patients/{id}/appointments
│       ├── emergencies.php         # GET /emergencies
│       ├── hospitals.php           # GET /hospitals
│       ├── doctors.php             # GET /doctors
│       └── stats.php               # GET /stats/overview
├── backend/
│   └── manage_api_clients.php      # Admin UI için requester/token/log CRUD
├── pages/
│   └── api-clients.php             # Admin "API Clients & Tokens" arayüzü
├── js/api-clients.js
├── css/api-clients.css
├── lang/{en,tr,ru}/api_clients.php
└── db/schema.sql                   # Güncellenmiş requester & api_auth_token şeması
```

---

## 9. Dağıtım ve Test Planı

1. **Pi Zero W Servisleri:** `uvicorn main:app --host 0.0.0.0 --port 8000 --workers 1` ve `ngrok http --url=... 8000` ayrı `systemd` servisleri olarak çalıştırılır.
2. **Gateway Testleri (`pytest`):** Eksik/bozuk bearer token (`401`), rate limit aşımı (`429`), şema hatası (`422`), doğru HMAC imzalı proxy yönlendirmesi.
3. **CHN Internal API Testleri (PHP/cURL):** Sahte/eski timestamp reddi, `allowed_ip` eşleşme/reddi, `SET` permission `403` kontrolü, `PATCH /patients/{id}` yasaklı alan reddi, `api_call_log` doğrulaması.
4. **Admin UI E2E:** Kurum ekleme, token üretme, tek tık `revoke` ve log görüntüleme.
