# 📱 AutoMaster: API ی ئەپی کڕیار (v1)

API بۆ ئەپی مۆبایلی کڕیار. هەموو وەڵامەکان **JSON** ن.

- **ناونیشانی بنەڕەت:** `http://localhost:8000/api/v1` (لە سێرڤەری ڕاستەقینە: `https://دۆمەینەکەت/api/v1`)
- **هێدەرەکان (Headers) بۆ هەموو داواکارییەک:**
  ```
  Accept: application/json
  Content-Type: application/json
  ```
- **پاش چوونەژوورەوە** ← ئەم هێدەرەش زیاد بکە:
  ```
  Authorization: Bearer {token}
  ```

---

## 🔢 کۆدەکانی وەڵام

| کۆد | واتا |
|---|---|
| `200` | سەرکەوتوو |
| `201` | دروستکرا |
| `401` | نەهاتوویتە ژوورەوە (Token نییە یان بەسەرچووە) |
| `403` | ڕێگەپێنەدراو (هەژمارەکە ناچالاکە، یان هی کڕیار نییە) |
| `404` | نەدۆزرایەوە (یان هی تۆ نییە) |
| `422` | هەڵەی داتا، یان یاسای کار. پەیامەکە لە `message` و `errors` دایە |
| `429` | زۆر داواکاری. کەمێک چاوەڕێ بکە |

**نموونەی هەڵە (422):**
```json
{
  "message": "ژمارەی تەلەفۆن یان پاسوۆرد هەڵەیە.",
  "errors": { "phone": ["ژمارەی تەلەفۆن یان پاسوۆرد هەڵەیە."] }
}
```

---

## 🔐 ١. تۆمارکردن و چوونەژوورەوە (گشتی، بەبێ Token)

> سنوور: ٥ هەوڵ لە خولەکێکدا.

### `POST /register`: تۆمارکردن
```json
{
  "full_name": "ئاراس محەمەد",
  "phone": "0750 111 2233",
  "password": "secret123",
  "password_confirmation": "secret123",
  "email": "aras@gmail.com",
  "plate_number": "22 أ 45871",
  "device_name": "Galaxy S24"
}
```
| خانە | پێویستە؟ | تێبینی |
|---|:-:|---|
| `full_name` | ✅ | لانیکەم ٢ پیت |
| `phone` | ✅ | خۆکارانە یەکسان دەکرێت: `+964 750...` ← `0750...` |
| `password` + `password_confirmation` | ✅ | لانیکەم ٨ پیت |
| `email` | — | |
| `plate_number` | ⚠️ | **تەنها ئەگەر** ژمارەکە پێشتر لە گەراج تۆمارکرابێت و ئۆتۆمبێلی هەبێت. بۆ پشتڕاستکردنەوەی خاوەندارێتی |
| `device_name` | — | ناوی مۆبایل |

**وەڵام `201`:**
```json
{
  "message": "هەژمارەکەت دروستکرا. بەخێربێیت!",
  "token": "1|aBcD...",
  "customer": { "id": 1, "full_name": "ئاراس محەمەد", "phone": "07501112233", "location": null, ... }
}
```
> 🔑 `token` هەڵبگرە (لە Flutter: `flutter_secure_storage`) و لە هەموو داواکارییەکی دواتردا بینێرە.

### `POST /login`: چوونەژوورەوە
```json
{ "phone": "07501112233", "password": "secret123", "device_name": "Galaxy S24" }
```
وەڵام: هەمان شێوەی `/register` (`token` + `customer`).

### `POST /logout` 🔒: دەرچوون
تەنها Token ی ئەم مۆبایلە دەسڕێتەوە.

---

## 📋 ٢. زانیاری گشتی (بەبێ Token)

| ناونیشان | چی دەگەڕێنێتەوە |
|---|---|
| `GET /branches` | لقەکان + 📍 شوێنیان |
| `GET /services` | خزمەتگوزارییەکان + کات + نرخ |
| `GET /issue-types` | جۆرەکانی کێشە بۆ داواکاری چاککردنەوە |
| `GET /slots?branch_id=1&date=2026-11-25&service_ids[]=1&service_ids[]=3` | کاتە بەتاڵەکان بۆ نۆرە |

**نموونەی `/slots`:**
```json
{
  "duration_minutes": 120,
  "total_price": 65000,
  "data": [
    { "time": "09:00", "scheduled_at": "2026-11-25T09:00:00+03:00" },
    { "time": "09:30", "scheduled_at": "2026-11-25T09:30:00+03:00" }
  ]
}
```

**جۆرەکانی کێشە (`issue_type`):**
`battery` باتری · `flat_tire` پەنچەر · `overheating` گەرمبوونی بزوێنەر · `wont_start` دەست پێناکات · `brakes` بریک · `accident` ڕووداو · `other` تر

---

## 👤 ٣. پرۆفایل و 📍 شوێن 🔒

| ناونیشان | کار |
|---|---|
| `GET /me` | پرۆفایلی من |
| `PUT /me` | گۆڕینی زانیاری: `full_name` ✅، `email`، `whatsapp`، `address` |
| `PUT /me/location` | 📍 GPS: `latitude` ✅، `longitude` ✅، `address` |
| `PUT /me/password` | `current_password`، `password`، `password_confirmation`. ئامێرەکانی تر دەردەکرێن |

```json
// PUT /me/location
{ "latitude": 35.5617, "longitude": 45.4329, "address": "سلێمانی، سالم" }
```

---

## 🚗 ٤. ئۆتۆمبێلەکانم 🔒

> 🛡️ کڕیار تەنها ئۆتۆمبێلەکانی خۆی دەبینێت. ئۆتۆمبێلی خەڵکی تر ← `404`.

| ناونیشان | کار |
|---|---|
| `GET /vehicles` | لیستی ئۆتۆمبێلەکانم |
| `POST /vehicles` | زیادکردن |
| `GET /vehicles/{id}` | وردەکاری |
| `PUT /vehicles/{id}` | گۆڕین |
| `GET /vehicles/{id}/history` | 🔧 **مێژووی چاککردنەوە** |

```json
// POST /vehicles
{
  "plate_number": "22 أ 45871",   // ✅
  "make": "Toyota",               // ✅
  "model": "Land Cruiser",        // ✅
  "year": 2019,
  "color": "سپی",
  "vin": "JTMHV05J604123456",     // ١٧ پیت، بەبێ I/O/Q
  "engine_type": "petrol",        // petrol, diesel, hybrid, electric, lpg
  "transmission": "automatic",    // automatic, manual, cvt
  "current_mileage": 98500        // ⚠️ هەرگیز کەم نابێتەوە
}
```

**نموونەی `/history`:**
```json
{ "data": [
  { "type": "repair_request", "date": "2026-11-16T08:15:00+03:00", "title": "🚨 داواکاری چاککردنەوە RR-00001", "status": "لە شوێنی خۆی چاککرا", "mileage": null, "details": "باتری — باتری گۆڕدرا" },
  { "type": "appointment", "date": "2026-11-10T09:00:00+03:00", "title": "نۆرە BK-00012", "status": "تەواوبوو", "mileage": null, "details": "گۆڕینی ڕۆن" }
]}
```
`type`: `work_order` · `inspection` · `warranty` · `appointment` · `repair_request`

---

## 📅 ٥. نۆرە بۆ گەراج 🔒

| ناونیشان | کار |
|---|---|
| `GET /appointments` | نۆرەکانم (٢٠ دانە لە هەر لاپەڕەیەکدا، `?page=2`) |
| `POST /appointments` | نۆرەی نوێ ← دۆخ: `pending` تا گەراج پشتڕاستی دەکاتەوە |
| `GET /appointments/{id}` | وردەکاری |
| `POST /appointments/{id}/cancel` | هەڵوەشاندنەوە (تەنها زیاتر لە کاتژمێرێک پێش نۆرە) |

**ڕێگا:** سەرەتا `GET /slots` ← کڕیار کاتێک هەڵدەبژێرێت ← `POST /appointments`
```json
{
  "vehicle_id": 4,
  "branch_id": 1,
  "service_ids": [1, 3],
  "scheduled_at": "2026-11-25 09:30",
  "customer_notes": "دەنگێک لە بریک دێت"
}
```

**دۆخەکان (`status`):** `pending` چاوەڕێ · `scheduled` پشتڕاستکرایەوە · `arrived` گەیشت · `completed` تەواو · `cancelled` هەڵوەشایەوە · `no_show` نەهات

---

## 🚨 ٦. داواکاری چاککردنەوە (ئۆتۆمبێل لە شوێنێک تێکچووە) 🔒

| ناونیشان | کار |
|---|---|
| `GET /repair-requests` | داواکارییەکانم |
| `POST /repair-requests` | 🚨 داواکاری نوێ |
| `GET /repair-requests/{id}` | دۆخی ئێستا. **ئەپ هەر ١٥ تا ٣٠ چرکە جارێک بانگی بکات** بۆ نوێکردنەوە |
| `POST /repair-requests/{id}/cancel` | هەڵوەشاندنەوە (تەنها پێش ناردنی وەستا) |

```json
// POST /repair-requests
{
  "vehicle_id": 4,                       // ✅ ئۆتۆمبێلی خۆت
  "issue_type": "battery",               // ✅ لە /issue-types
  "description": "باتری مردووە",
  "latitude": 35.6012,                   // ✅ GPS ی مۆبایل
  "longitude": 45.4011,                  // ✅
  "location_note": "نزیک پردی سەرچنار"
}
```

**وەڵام `201`:**
```json
{ "data": {
  "id": 1, "reference": "RR-00001",
  "status": "pending", "status_label": "نێردرا، چاوەڕێی وەڵام",
  "issue_type": "battery", "issue_label": "باتری",
  "location": { "latitude": 35.6012, "longitude": 45.4011, "note": "نزیک پردی سەرچنار" },
  "branch": { "id": 1, "name": "لقی سلێمانی", "phone": "0533..." },
  "distance_km": 4.87,
  "technician": null,
  "can_cancel": true,
  "timeline": { "created_at": "...", "accepted_at": null, "dispatched_at": null, "arrived_at": null, "closed_at": null }
}}
```

**دۆخەکان:**
```
pending ──► accepted ──► dispatched ──► arrived ──► resolved (لە شوێنی خۆی چاککرا)
   │            │              │                 └► towed    (ڕاکێشرا بۆ گەراج)
   └► rejected / cancelled ◄───┘
```
- `technician` (ناو + تەلەفۆن) **تەنها پاش** `dispatched` پیشان دەدرێت
- یاسا: هەمان ئۆتۆمبێل تەنها **یەک** داواکاری کراوەی دەبێت، و هەر کڕیارێک زۆرترین **٢**
- سیستەم خۆکارانە **نزیکترین لق** دەدۆزێتەوە بە پێی 📍 GPS

---

## 🧪 تاقیکردنەوە بە Postman

1. Postman دابەزێنە (خۆڕاییە): https://www.postman.com/downloads
2. **Import** ← فایلی `docs/AutoMaster-API.postman_collection.json`
3. `php artisan serve` ڕابکە
4. `Register` یان `Login` بنێرە ← `token` خۆکارانە هەڵدەگیرێت
5. هەموو داواکارییەکانی تر ئێستا کاردەکەن ✅
