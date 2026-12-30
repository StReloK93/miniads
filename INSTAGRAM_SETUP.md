# Instagram ulash: qadamma-qadam yo'riqnoma

Bu hujjat Navoiy E'lonlari uchun ikki narsani ishga tushirishni tushuntiradi:

1. **Avtomatik Story**: e'lonlardan rasm yasalib, Instagram Story qilib chiqariladi.
2. **Direkt bot**: Instagram direktga yozganlarga tugmali avtomatik javob beradi.

Ikkalasi ham faqat **rasmiy Instagram API** (Instagram API with Instagram Login) orqali ishlaydi. Parol bilan kiradigan norasmiy kutubxonalar ishlatilmaydi, shuning uchun akkaunt bloklanish xavfi yo'q.

---

## 1. Instagram akkauntini Professional qilish

1. Instagram ilovasida: **Profil → menyu (uch chiziq) → Sozlamalar → Akkaunt turi va vositalar → Professional akkauntga o'tish**.
2. Turini **Business** deb tanlang. Story'ni API orqali chiqarish faqat Business akkauntda ishlaydi, Creator turida ishlamaydi.
3. Kategoriya sifatida masalan "Reklama" yoki "Mahalliy biznes" ni tanlang.
4. Direktga avtomatik javob uchun: **Sozlamalar → Xabarlar va hikoyaga javoblar → Xabar so'rovlari → Ulangan vositalar** (Connected tools) bo'limida **"Xabarlarga kirishga ruxsat berish"** ni yoqing.

## 2. Facebook sahifa (ixtiyoriy)

Biz ishlatadigan "Instagram Login" variantida **Facebook sahifa shart emas**. Agar sahifangiz bo'lsa yoki keyinchalik Facebook reklamasini ham yurgizmoqchi bo'lsangiz, Instagramni sahifaga ulashingiz mumkin, lekin bu sozlamaga ta'sir qilmaydi.

## 3. Meta Developer ilovasini yaratish

1. https://developers.facebook.com saytiga Facebook akkauntingiz bilan kiring. Birinchi marta bo'lsa, "Get started" orqali dasturchi sifatida ro'yxatdan o'ting.
2. **My Apps → Create App** ni bosing.
3. Use case (maqsad) sifatida **"Manage messaging & content on Instagram"** ni tanlang.
4. Ilova nomini yozing, masalan "Navoiy Elonlari Bot", va yaratib qo'ying.
5. Chap menyuda **Instagram → API setup with Instagram business login** sahifasini oching. Bu sahifa kerak bo'ladi:
   - **Instagram app ID** va **Instagram app secret** shu yerda ko'rinadi.
   - `Instagram app secret` ni `.env` dagi `META_APP_SECRET` ga yozing. Facebook ilovasining "App secret" i emas, aynan Instagram app secret kerak, chunki webhook imzosi shu bilan tekshiriladi.

## 4. Kerakli ruxsatlar

Ilovada quyidagi ruxsatlar yoqilgan bo'lishi kerak. Ular odatda use case tanlanganda avtomatik qo'shiladi, tekshirish uchun **App Review → Permissions and Features** sahifasiga qarang:

| Ruxsat | Nima uchun |
|---|---|
| `instagram_business_basic` | Akkaunt ma'lumotlari, foydalanuvchi nomi |
| `instagram_business_content_publish` | Story chiqarish |
| `instagram_business_manage_messages` | Direktdagi xabarlarni o'qish va javob berish |

## 5. Token olish

1. **API setup with Instagram business login** sahifasida **"Generate access tokens"** bo'limiga o'ting.
2. **Add account** ni bosing va Instagram akkauntingiz bilan kiring. So'ralgan ruxsatlarni bering.
3. Akkaunt qo'shilgach:
   - akkaunt yonida **Instagram user ID** ko'rinadi (17841... bilan boshlanadigan raqam). Uni `.env` dagi `IG_USER_ID` ga yozing;
   - **Generate token** ("Сгенерировать маркер") ni bosing va chiqqan tokenni `IG_ACCESS_TOKEN` ga yozing. Token oynada faqat bir marta ko'rsatiladi, darhol nusxalang.
4. Token ikki xil ko'rinishda chiqishi mumkin, ikkalasi ham ishlaydi, dastur turini o'zi aniqlaydi:
   - `EAA...` — Meta panelining yangi "Instagram API (единый вход)" sahifasi shunday beradi. So'rovlar `graph.facebook.com` ga ketadi. Bu token avtomatik yangilanmaydi: muddati tugasa yoki ishlamay qolsa, shu sahifada yangisini olib `.env` ga yozasiz.
   - `IGAA...` — eski "API setup with Instagram business login" sahifasi. So'rovlar `graph.instagram.com` ga ketadi. Uni `instagram:refresh-token` komandasi har kuni tekshiradi va muddat tugashiga 15 kundan kam qolganda o'zi yangilaydi (yangi token bazada shifrlangan holda saqlanadi).
   - Graph API Explorer yoki "Facebook Login" bo'limidan olingan token ishlamaydi.
5. Agar token baribir ishlamay qolsa (parol almashtirilgan yoki ruxsat bekor qilingan bo'lsa), bot sizga Telegramda xabar beradi. Shunda 2–3-qadamlarni takrorlab, yangi tokenni `.env` ga yozasiz. Dastur yangi tokenni o'zi aniqlaydi.

## 6. Serverni tayyorlash

`.env` ga yoziladi (namuna `.env.example` da):

```
IG_USER_ID=17841...
IG_ACCESS_TOKEN=EAA...            # yoki IGAA...
META_APP_SECRET=...            # Instagram app secret
WEBHOOK_VERIFY_TOKEN=...       # o'zingiz o'ylab topgan uzun tasodifiy satr
IG_DRY_RUN=true                # avval sinov rejimi
IG_DAILY_STORY_LIMIT=8
```

Keyin serverda:

```
php artisan migrate
php artisan config:cache
```

Yana quyidagilarni tekshiring:

- `APP_URL` tashqaridan ochiladigan **https** manzil bo'lishi kerak. Instagram story rasmini `APP_URL/storage/instagram/...` manzilidan yuklab oladi.
- `public/storage` havolasi bo'lishi kerak. Bo'lmasa `php artisan storage:link` bilan yarating.
- Cron'da `php artisan schedule:run` har daqiqada ishlashi kerak. U loyihada allaqachon ishlatiladi.

## 7. Story'ni sinash va yoqish

1. **Sinov rejimi** (`IG_DRY_RUN=true`): `php artisan instagram:story --now`
   Rasm `storage/app/public/instagram/dry-run/` papkasiga saqlanadi, Instagramga hech narsa chiqmaydi. Bir necha marta ishga tushirib, dizayn va kategoriya navbatini tekshiring.
2. Hammasi yoqsa: `IG_DRY_RUN=false`, keyin `php artisan config:cache`. Darhol bitta story chiqarib tekshirish: `php artisan instagram:story --now` (navbat va ish vaqtini kutmaydi, Instagram limiti baribir tekshiriladi).
3. Shundan keyin story o'zi chiqadi: 08:00–22:00 oralig'ida, kuniga ko'pi bilan `IG_DAILY_STORY_LIMIT` ta, orasida 90–120 daqiqa.
   Soni, soatlari va orasini admin panelda o'zgartirsa bo'ladi (Sozlama → Instagram). Panelda bir marta saqlangach, `.env` dagi shu uchta qiymat hisobga olinmaydi.
4. Natijalar bazadagi `instagram_stories` jadvalida yoziladi (status, xato matni). Xatolar sizga Telegramda keladi.

Story matnlari va kategoriya navbati: `config/instagram.php`.

## 8. Direkt botni ulash (webhook)

1. Meta Developer panelida: **Instagram → API setup with Instagram business login → Configure webhooks**.
2. Quyidagilarni yozing:
   - **Callback URL**: `https://<sizning-domen>/api/instagram/webhook`
   - **Verify token**: `.env` dagi `WEBHOOK_VERIFY_TOKEN` bilan aynan bir xil satr.
3. **Verify and save** ni bosing. Server tokenni tekshirib javob qaytaradi. Xato chiqsa, domen https ekanini, `config:cache` qilinganini va tokenlar bir xilligini tekshiring.
4. Webhook maydonlari (fields) ro'yxatida **messages** va **messaging_postbacks** ga obuna bo'ling (Subscribe).
5. Serverda bir marta ishga tushiring:
   ```
   php artisan instagram:setup-profile
   ```
   Bu komanda akkauntni webhookka obuna qiladi va 4 ta Ice Breakers savolini o'rnatadi. Ice Breakers matnini o'zgartirsangiz, komandani qayta ishga tushiring.
6. Bot matnlari va tugmalari `config/instagram_bot.php` da. O'zgartirgandan keyin `php artisan config:cache` qiling.

### Bot qanday ishlaydi

- Birinchi xabarga salom va tugmalar bilan javob beradi: E'lon joylash, Ish izlayapman, Ijara, Sotuv, Boshqa savol.
- Kategoriya tugmasi bosilsa, shu bo'limdagi oxirgi 3 ta e'lonni havolasi bilan yuboradi. Ostida "Yana ko'rsat", "E'lon joylash" va "Bosh menyu" tugmalari bo'ladi.
- "Boshqa savol" bosilsa yoki odam erkin matn yozsa, "Savolingizni yozing, admin tez orada javob beradi" deb javob beradi. Keyin shu suhbatda **12 soat jim turadi**, sizga Telegramda "Instagramda yangi savol" xabari keladi.
- Jim turgan paytda kelgan xabarlar ham sizga yetkaziladi, lekin bitta suhbatdan 15 daqiqada bir martadan ko'p emas.
- Siz Instagramdan o'zingiz javob yozsangiz, bot ham shu suhbatda 12 soat jim turadi.
- Bot hech kimga birinchi bo'lib yozmaydi. Faqat kelgan xabarga, 24 soat ichida javob beradi.

## 9. Sinov va App Review

**Development rejimi.** Ilova yaratilganda Development rejimida bo'ladi. Bu rejimda:

- Story **o'z akkauntingizga** chiqadi. Akkauntingiz ilovaga 5-qadamda qo'shilgan, shu yetarli.
- Bot faqat ilovada rol berilgan odamlarga javob beradi. Sinash uchun: **App roles → Roles → Add People → Instagram Tester**. Taklifni sinovchi Instagram ilovasida qabul qiladi: **Sozlamalar → Ilovalar va saytlar → Tester takliflari**.

**Hamma uchun ishlashi uchun** (har qanday odam direktga yozganda bot javob berishi uchun) **App Review** dan o'tib, ilovani **Live** rejimga o'tkazish kerak. Tayyorlash kerak bo'lganlar:

1. **Business verification**: Meta Business Suite'da biznesingizni tasdiqlash. Sizdan hujjat, telefon yoki domen tasdig'i so'ralishi mumkin.
2. **Privacy Policy URL**: maxfiylik siyosati sahifasi, masalan saytingizda `/privacy`. Unda Instagram xabarlari faqat javob berish uchun ishlatilishi, saqlash muddati va o'chirish tartibi yozilishi kerak.
3. **Data deletion**: foydalanuvchi ma'lumotlarini o'chirish yo'riqnomasi URL'i (yoki callback).
4. **App icon** (1024×1024) va **kategoriya**: **App settings → Basic** bo'limida.
5. **Har bir ruxsat uchun video (screencast)** va qisqa tushuntirish (inglizcha):
   - `instagram_business_manage_messages`: telefonda direktga xabar yozilgani, botning tugmali javobi va admin javob bergani ko'rinadigan 1–2 daqiqalik video.
   - `instagram_business_content_publish`: story avtomatik chiqqani (masalan `php artisan instagram:story` dan keyin Instagramda paydo bo'lishi).
   - `instagram_business_basic`: akkaunt ulanishi va foydalanuvchi nomi adminga ko'rsatilishi.
6. Ko'rib chiquvchi uchun izoh: "Bu Navoiy viloyatidagi bepul e'lonlar xizmati. Bot faqat foydalanuvchi o'zi yozganda javob beradi, birinchi bo'lib yozmaydi."
7. Barcha ruxsatlar uchun **Advanced Access** so'raladi.

Ko'rib chiqish odatda bir necha kundan 2 haftagacha davom etadi. Rad etilsa, sababi yoziladi: tuzatib, qayta yuborasiz.

## 10. Muammolar

| Belgi | Sabab va yechim |
|---|---|
| Telegramda "Token yaroqsiz" xabari | 5-qadam bo'yicha yangi token olib, `.env` ga yozing va `php artisan config:cache` qiling |
| "Instagram chiqarish limiti yarmiga yetdi" | 24 soat ichida juda ko'p post chiqqan. Kutish kerak, storylar o'zi davom etadi |
| Story chiqmayapti, xato yo'q | `IG_DRY_RUN=false` ekanini va oxirgi 3 kunda mos e'lonlar borligini tekshiring. Qo'lda ishga tushirib ko'ring: `php artisan instagram:story` |
| "Instagram rasmni qabul qilmadi" | `APP_URL` ochiq https emas yoki `public/storage` havolasi yo'q |
| Webhook "Verify" o'tmayapti | `WEBHOOK_VERIFY_TOKEN` panel bilan bir xil emas yoki `config:cache` qilinmagan |
| Bot javob bermayapti | `instagram:setup-profile` ishga tushirilganini, Instagram ilovasida "Ulangan vositalar" yoqilganini tekshiring. Development rejimida faqat testerlarga javob beradi |
| Log'da "imzo noto'g'ri" | `META_APP_SECRET` ga Facebook app secret emas, **Instagram app secret** yozilishi kerak |
