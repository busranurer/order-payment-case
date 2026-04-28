# Design Document

## Problem

Bu projede amaç, sipariş oluşturma ile ödeme sonucunun kesinleşmesi arasındaki süreci tutarlı şekilde yönetmektir.

Özellikle aşağıdaki durumları dikkate aldım:

- Aynı sipariş için birden fazla ödeme kaydı oluşmamalı.
- Ödeme sağlayıcısı timeout dönerse sipariş belirsiz kalmamalı.
- Ödeme başarısız olursa stok rezervasyonu serbest bırakılmalı.
- Sipariş iptal edilirse sistem tutarlı davranmalı.
- Ödeme sağlayıcısındaki problem tüm uygulamayı etkilememeli.
- Akış ileride kargo, bildirim veya muhasebe gibi adımlarla genişletilebilir olmalı.

## Genel Mimari

Projede basit bir katmanlı yapı kullandım:

```text
Controller → Service → Entity / Repository → Database
```

Controller katmanı sadece HTTP request ve response yönetir. İş kuralları `OrderService` ve `PaymentService` içinde tutulur.

Bu ayrımın nedeni controller'ın büyümesini engellemek ve iş kurallarını daha test edilebilir hale getirmektir.

## Ana Bileşenler

### Order

Sipariş bilgisini temsil eder.

Temel durumlar:

```text
created
stock_reserved
payment_pending
payment_failed
cancelled
ready_for_processing
```

Mevcut akışta sipariş oluşturulduktan sonra stok rezervasyonu da oluşturulur ve sipariş `stock_reserved` durumuna geçer.

### Payment

Siparişe ait ödeme bilgisini temsil eder.

Temel durumlar:

```text
pending
succeeded
failed
timeout
```

Aynı sipariş için tek payment oluşturulması gerekir. Bunu iki yerde korudum:

1. `PaymentService` mevcut payment varsa yeni kayıt oluşturmaz.
2. Veritabanında order-payment ilişkisi unique constraint ile korunur.

Bu sayede aynı endpoint birden fazla kez çağrılsa bile aynı sipariş için ikinci payment oluşmaz.

### StockReservation

Stok rezervasyonunu temsil eder.

Temel durumlar:

```text
reserved
released
```

Ödeme başarısız olduğunda veya sipariş iptal edildiğinde stok rezervasyonu `released` yapılır.

## Ödeme Akışı

Ödeme endpoint'i çağrıldığında önce siparişin ödeme alıp alamayacağı kontrol edilir.

Eğer sipariş iptal edilmişse ödeme alınmaz.

Eğer siparişin zaten payment kaydı varsa yeni payment oluşturulmaz ve mevcut payment döndürülür.

Yeni ödeme oluşturulacaksa payment önce `pending` olarak kaydedilir. Sonra mock payment provider çağrılır.

Provider sonucuna göre durumlar şu şekilde değişir:

```text
success
    payment → succeeded
    order   → ready_for_processing

failed
    payment          → failed
    order            → payment_failed
    stockReservation → released

timeout
    payment          → timeout
    order            → payment_pending
    stockReservation → reserved
```

Timeout durumunda payment başarısız kabul edilmedi. Çünkü gerçek hayatta provider tarafında işlem gerçekleşmiş ama cevap dönmemiş olabilir. Bu yüzden sipariş `payment_pending` durumunda bırakılır.

## İptal Akışı

Sipariş iptal edildiğinde:

- Sipariş `cancelled` olur.
- Stok rezervasyonu `released` yapılır.
- Eğer ödeme pending durumundaysa ödeme failed olarak işaretlenir.

`ready_for_processing` durumundaki siparişler iptal edilemez kabul edildi. Çünkü bu noktada sipariş artık işlenmeye hazır hale gelmiştir.

## Payment Provider Tasarımı

Payment provider doğrudan service içine gömülmedi. Bunun yerine bir interface kullandım:

```text
PaymentProviderInterface
```

Şu an bu interface'in mock implementasyonu var:

```text
MockPaymentProvider
```

Bu yapı sayesinde ileride gerçek bir provider eklemek daha kolay olur. Örneğin:

```text
StripePaymentProvider
IyzicoPaymentProvider
AdyenPaymentProvider
```

gibi sınıflar aynı interface'i implemente edebilir.

Bu yaklaşım adapter pattern olarak düşünülebilir.

## Transaction Kullanımı

Sipariş, payment ve stok rezervasyonu aynı iş akışının parçaları olduğu için kritik güncellemelerde transaction kullandım.

Özellikle ödeme sonucunda şu kayıtlar birlikte güncellenir:

- Order
- Payment
- StockReservation

Bunların bir kısmının güncellenip bir kısmının güncellenmemesi veri tutarsızlığı yaratacağı için transaction sınırı önemlidir.

## Timeout ve Reconciliation

Bu case kapsamında gerçek provider olmadığı için reconciliation worker yazmadım. Fakat durum modeli buna uygun olacak şekilde tasarlandı.

Production ortamında `timeout` durumundaki payment kayıtları bir scheduled command veya queue worker ile tekrar kontrol edilebilir.

Önerilen akış:

```text
payment.status = timeout
    → worker provider'a transaction durumunu sorar
        → succeeded ise order ready_for_processing olur
        → failed ise order payment_failed olur ve stok released yapılır
        → hala bilinmiyorsa daha sonra tekrar denenir
```

Bu sayede provider timeout durumları manuel müdahale olmadan toparlanabilir.

## Üçüncü Parti Kesintileri

Ödeme sağlayıcısındaki bir yavaşlık veya kesinti tüm uygulamayı etkilememelidir.

Bu proje içinde provider mock olduğu için circuit breaker veya queue yapısı eklemedim. Fakat production ortamında şu yaklaşımlar eklenebilir:

- Provider çağrılarına timeout koymak
- Retry işlemlerini senkron request içinde değil queue ile yapmak
- Circuit breaker kullanmak
- Provider bazlı hata ve latency metriği tutmak
- Timeout ödemeleri reconciliation worker ile toparlamak

## Sonuç

Bu projede temel hedef, sipariş ve ödeme akışının tutarlı ve genişletilebilir şekilde modellenmesiydi.

Mevcut yapı ile:

- Aynı sipariş için ikinci payment oluşmuyor.
- Timeout durumunda sipariş belirsiz kalmıyor.
- Başarısız ödemede stok serbest bırakılıyor.
- İptal akışı tutarlı çalışıyor.
- Payment provider bağımlılığı interface ile ayrılıyor.
- İş kuralları controller yerine service katmanında tutuluyor.
