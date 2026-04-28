# Order Payment API

Bu proje Symfony, PHP 7.4, MySQL ve Docker kullanılarak geliştirilmiş bir sipariş ve ödeme akışı API servisidir.

Amaç; sipariş oluşturma, stok rezervasyonu, ödeme denemesi, ödeme sonucu ve iptal akışını tutarlı şekilde yönetmektir.

## Kullanılan Teknolojiler

- PHP 7.4
- Symfony 5.4
- MySQL 8.0
- Doctrine ORM
- Docker & Docker Compose
- Nginx

## Kurulum

Projeyi çalıştırmak için:

```bash
docker compose up -d --build
```

Bağımlılıkları yüklemek için:

```bash
docker compose exec php composer install
```

Veritabanını oluşturmak için:

```bash
docker compose exec php php bin/console doctrine:database:create --if-not-exists
```

Migration'ları çalıştırmak için:

```bash
docker compose exec php php bin/console doctrine:migrations:migrate
```

Uygulama şu adresten çalışır:

```text
http://localhost:8080
```

## Veritabanı

`.env` içinde kullanılan bağlantı:

```env
DATABASE_URL="mysql://app:app@mysql:3306/order_payment?serverVersion=8.0&charset=utf8mb4"
```

## Endpointler

### Sipariş oluşturma

```bash
curl -X POST http://localhost:8080/api/orders \
  -H "Content-Type: application/json" \
  -d '{"customerId":"customer-1","totalAmount":1500}'
```

Örnek cevap:

```json
{
  "id": 1,
  "customerId": "customer-1",
  "status": "stock_reserved",
  "totalAmount": 1500,
  "payment": null,
  "stockReservation": {
    "status": "reserved",
    "expiresAt": "2026-04-27T09:14:50+00:00"
  }
}
```

### Sipariş görüntüleme

```bash
curl http://localhost:8080/api/orders/1
```

### Ödeme başarılı senaryo

```bash
curl -X POST http://localhost:8080/api/orders/1/pay \
  -H "Content-Type: application/json" \
  -d '{"scenario":"success"}'
```

Bu durumda sipariş `ready_for_processing`, ödeme ise `succeeded` durumuna geçer.

### Ödeme başarısız senaryo

```bash
curl -X POST http://localhost:8080/api/orders/1/pay \
  -H "Content-Type: application/json" \
  -d '{"scenario":"failed"}'
```

Bu durumda sipariş `payment_failed`, ödeme `failed`, stok rezervasyonu ise `released` olur.

### Ödeme timeout senaryosu

```bash
curl -X POST http://localhost:8080/api/orders/1/pay \
  -H "Content-Type: application/json" \
  -d '{"scenario":"timeout"}'
```

Timeout durumunda sipariş belirsiz bırakılmaz. Sipariş `payment_pending`, ödeme ise `timeout` durumunda tutulur.

### Sipariş iptali

```bash
curl -X POST http://localhost:8080/api/orders/1/cancel
```

Sipariş işlenmeye hazır hale gelmediyse iptal edilir ve stok rezervasyonu serbest bırakılır.

## Mock Payment Provider

Gerçek ödeme sağlayıcısı entegrasyonu yapılmadı. Bunun yerine üç farklı sonucu simüle eden bir mock provider kullanıldı:

- `success`
- `failed`
- `timeout`

Scenario gönderilmezse mock provider rastgele sonuç döndürür.

## İş Kuralları

- Aynı sipariş için yalnızca bir payment kaydı oluşturulur.
- Siparişe bağlı payment ilişkisi veritabanında unique constraint ile korunur.
- Ödeme başarılı olursa sipariş `ready_for_processing` olur.
- Ödeme başarısız olursa stok rezervasyonu serbest bırakılır.
- Timeout durumunda sipariş `payment_pending` olarak kalır.
- İptal edilen sipariş tekrar ödenemez.
- İş kuralları controller içinde değil, service katmanında tutulur.
- Payment provider bir interface üzerinden soyutlanmıştır.

## Proje Yapısı

```text
src/
├── Controller/
│   └── OrderController.php
├── Entity/
│   ├── Order.php
│   ├── Payment.php
│   └── StockReservation.php
├── Enum/
│   ├── OrderStatus.php
│   ├── PaymentStatus.php
│   └── StockReservationStatus.php
├── Service/
│   ├── OrderService.php
│   └── PaymentService.php
└── Payment/
    ├── PaymentProviderInterface.php
    ├── MockPaymentProvider.php
    └── PaymentProviderResult.php
```

## Kontrol Komutları

Route listesini görmek için:

```bash
docker compose exec php php bin/console debug:router
```

Doctrine mapping ve database schema kontrolü için:

```bash
docker compose exec php php bin/console doctrine:schema:validate
```

Yaml kontrolü için:

```bash
docker compose exec php php bin/console lint:yaml config/services.yaml
```

Cache temizlemek için:

```bash
docker compose exec php php bin/console cache:clear
```

## Varsayımlar

- `totalAmount` kuruş bazlı integer olarak tutuldu.
- Ürün bazlı stok yönetimi case kapsamına dahil edilmedi.
- Stok rezervasyonu sipariş bazlı modellendi.
- Gerçek ödeme sağlayıcısı yerine mock provider kullanıldı.
- Timeout olan ödemelerin production ortamında bir job/worker ile tekrar kontrol edileceği varsayıldı.
- Kart bilgisi gibi hassas ödeme verileri bu serviste tutulmadı.
- Authentication / authorization case kapsamına alınmadı.
