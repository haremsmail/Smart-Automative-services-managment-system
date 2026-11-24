# 📱 AutoMaster: ئەپی کڕیار (Flutter)

ئەپی مۆبایل بۆ کڕیارانی گەراج. پەیوەندی بە API ی Laravel ەوە دەکات (`../docs/API.md`).

## ✨ تایبەتمەندییەکان
| بەش | چی دەکات |
|---|---|
| 🔐 تۆمارکردن / چوونەژوورەوە | بە ژمارەی تەلەفۆن و پاسوۆرد. کڕیاری کۆنی گەراج بە ژمارەی تابلۆ پشتڕاست دەکرێتەوە |
| 🏠 سەرەکی | دوگمەی گەورەی 🚨، داواکارییە کراوەکان، نۆرەی داهاتوو |
| 🚨 داواکاری چاککردنەوە | ئۆتۆمبێل ← کێشە ← 📍 GPS + نەخشە ← ناردن ← 📡 بەدواداچوونی ڕاستەوخۆ (هەر ١٥ چرکە) |
| 🚗 ئۆتۆمبێلەکانم | لیست، زیادکردن، دەستکاری، 🔧 مێژووی چاککردنەوە (Timeline) |
| 📅 نۆرەکان | ٤ هەنگاو: خزمەتگوزاری ← ئۆتۆمبێل ← کاتی بەتاڵی ڕاستەقینە ← پشتڕاستکردنەوە |
| 👤 پرۆفایل | زانیاری، 📍 شوێن، گۆڕینی پاسوۆرد، دەرچوون |

کوردی (RTL) · Dark Mode · فۆنتی Vazirmatn · نەخشەی OpenStreetMap (خۆڕایی).

## 🔐 ئاسایش
- Token لە **Keystore/Keychain** هەڵدەگیرێت (`flutter_secure_storage`)، نەک لە فایلی ئاسایی
- `allowBackup=false` ← Token ناچێتە Backup ی Google
- `http` تەنها لە وەشانی **Debug** ڕێگەپێدراوە؛ Release ← تەنها `https`
- 📍 شوێن تەنها کاتێک وەردەگیرێت کە بەکارهێنەر خۆی دوگمەکە دابگرێت، هەرگیز لە پشتەوە نا
- ئەگەر Token بەسەرچوو (401) ← ئەپ خۆکارانە دەرت دەکات
- پاسوۆرد هەرگیز هەڵناگیرێت؛ پشکنینی خانەکان لە ئەپ و سێرڤەر هەردووکیاندا

## 🚀 ڕاکردن

### ١. سێرڤەری Laravel
```bash
cd automaster-dms
php artisan serve --host=0.0.0.0 --port=8000
```

### ٢. ئەپ: یەکێک لەمانە هەڵبژێرە

**أ) Chrome (خێراترین بۆ تاقیکردنەوە):**
```bash
cd mobile_app
flutter run -d chrome --dart-define=API_URL=http://localhost:8000/api/v1
```

**ب) Android Emulator:**
```bash
flutter run --dart-define=API_URL=http://10.0.2.2:8000/api/v1
```
(`10.0.2.2` = کۆمپیوتەرەکەت لە ناو Emulator ەوە)

**ج) مۆبایلی ڕاستەقینە (هەمان Wi-Fi):**
```bash
ipconfig                      # IPv4 ی کۆمپیوتەرەکەت بدۆزەرەوە، بۆ نموونە 192.168.1.10
flutter run --dart-define=API_URL=http://192.168.1.10:8000/api/v1
```

### ٣. دروستکردنی APK
```bash
flutter build apk --release --dart-define=API_URL=https://دۆمەینەکەت/api/v1
# ← build/app/outputs/flutter-apk/app-release.apk
```

## 🧪 تێست
```bash
flutter analyze   # پشکنینی کۆد
flutter test      # تێستەکان
```

## 📂 پێکهاتە
```
lib/
├── main.dart                 ← دەستپێک + دەروازەی چوونەژوورەوە
├── core/
│   ├── config.dart           ← ناونیشانی API
│   ├── api_client.dart       ← 🔌 HTTP + Token + هەڵەکان بە کوردی
│   ├── token_storage.dart    ← 🔐 هەڵگرتنی پارێزراو
│   ├── location.dart         ← 📍 GPS + مۆڵەت
│   └── theme.dart            ← 🎨 ڕەنگ و فۆنت
├── models/models.dart        ← 📐 داتاکان
├── data/api_service.dart     ← هەموو ناونیشانەکانی API
├── state/session.dart        ← 👤 کێ هاتووەتە ژوورەوە
├── widgets/                  ← بەشە هاوبەشەکان (نەخشە، دۆخ، بەتاڵ...)
└── screens/
    ├── auth/                 ← چوونەژوورەوە، تۆمارکردن
    ├── home/                 ← سەرەکی + ٤ تاب
    ├── repair/               ← 🚨 داواکاری + بەدواداچوون
    ├── vehicles/             ← 🚗 ئۆتۆمبێل + مێژوو
    ├── appointments/         ← 📅 نۆرە
    └── profile/              ← 👤 پرۆفایل
```
