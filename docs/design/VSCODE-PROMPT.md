# Промпт для Claude в VS Code: новый дизайн мини-аппа

Вставляйте этапы по одному. После каждого этапа проверьте в Telegram и только потом давайте следующий.

---

## Общая часть (вставить в начале каждого этапа)

```
Ты работаешь в репозитории Navoiy E'lonlari (Laravel + Vue 3 + TS, Tailwind 4, Pinia, vue-i18n uz/ru/en, lucide-vue-next).
Мини-апп: resources/application. Общие токены: resources/shared/css/ui.scss.

Эталон дизайна — HTML-прототипы, открой их и повторяй максимально точно:
- docs/design/bosh-sahifa.html (+ bosh-sahifa.png): главная, Xizmatlar, E'lonlar, выбор города
- docs/design/sahifalar.html (+ sahifalar.png): Profil, Joylash (2 шага), страница объявления, витрина, E'lonlarim, Mening vitrinam

Правила стиля (из прототипа):
- Фон страницы #F3F5F9, карточки белые, рамка 1px #E2E8F0, радиус 14–16px, без glass/градиентов.
- Основной цвет — почти чёрный #0F172A (главные кнопки, активные чипы, кнопка звонка). Вторичные кнопки — #EEF1F6.
- Шрифт Inter (уже есть в public/fonts). Заголовок страницы 20px/700, секция 16px/700, текст 14–15px, мета 12–13px #64748B.
- Статус «Ochiq» — зелёный #15803D, 600.
- Все тап-цели ≥ 40px, у иконок всегда есть текстовая подпись или aria-label.
- Анимации 150–250ms ease-out, bottom sheet с видимой кнопкой ✕ и закрытием по Back.
- Кнопка «назад»: внутри Telegram используем только нативную кнопку Telegram (уже сделано: router/index.ts → web_app_setup_back_button, layouts/BackButton.vue → showAppBackButton). Свою стрелку «назад» в шапках НЕ рисуем; если она нужна вне Telegram — только через BackButton.vue, который сам её прячет в мини-аппе. В прототипах стрелок нет намеренно.
- Все новые строки — через i18n (uz, ru, en), никаких строк в шаблоне.
- Ничего не ломай в API и сторах; переиспользуй существующие компоненты и репозитории.
В конце: npm run build, проверь типы (vue-tsc, если настроен), покажи список изменённых файлов.
```

---

## Этап 1. Нижняя навигация и Профиль

```
1. resources/application/layouts/BottomNavigator.vue — пункты: Asosiy (home), E'lonlar (новая страница, шаг 2), Joylash (FAB, как сейчас), Xizmatlar (route vitrinas, иконка Store), Profil.
   «E'lonlarim» и «Sevimli» из таб-бара убрать. Красная точка на Profil — если есть объявление, у которого срок истекает ≤2 дней, или непрочитанные сообщения (как сейчас unreadCount).
2. resources/application/pages/ProfilePage.vue — как экран 1 в sahifalar.html:
   шапка (аватар, имя, @username · город) → три плитки E'lonlarim (N faol, красная точка если что-то истекает) / Sevimlilar (N ta) / Vitrinam (Ochiq или «Vitrina oching») → блок «Xabarlar» с тремя переключателями (существующие настройки уведомлений) → «Sozlamalar»: телефон, язык, помощь.
   Существующие блоки (кузатувлар, разрешение для бота) сохранить, но в этом же стиле.
3. Маршруты my-ads и favorites остаются, на них ведут плитки. На этих страницах кнопка «назад» в шапке (как экран 6).
```

## Этап 2. Выбор города (общий) и страница E'lonlar

```
1. Создай компонент CityButton (features/district): белая пилюля без рамки, мягкая тень, красная иконка MapPin, название города, ChevronDown. Город берётся из AuthStore.user.active_district (как сейчас в VitrinasPage), для гостя — «Butun viloyat».
2. По нажатию — bottom sheet «Shaharni tanlang» (экран 4 в bosh-sahifa.html): «Butun viloyat» + список районов, справа счётчики «e'lonlar · xizmatlar» (если API даёт), выбранный — жирный с чёрной галочкой, кнопка ✕. Смена города — через существующий AuthStore.changeDistrict / DistrictSwitcher-логику.
3. Новая страница pages/AdsPage.vue, route name "ads", path "ads": заголовок «E'lonlar» + CityButton справа, поиск, чипы категорий (первым «Hammasi · N»), лента ProductCard. Переиспользуй логику ленты с HomePage / CategoryIdPage.
4. CityButton поставить также в шапку VitrinasPage.
```

## Этап 3. Главная

```
resources/application/pages/HomePage.vue — как экран 1 в bosh-sahifa.html, сверху вниз:
1. Заголовок «Navoiy e'lonlari» + кнопка помощи.
2. Горизонтальные чипы городов (как сейчас), выбранный чёрный с MapPin; при загрузке прокрутить ряд так, чтобы выбранный был виден (scrollIntoView inline:"center").
3. Поиск «Usta, kafe, e'lon…» с кнопкой фильтра.
4. Один ряд из 6 иконок с подписью: Kafe, Ustalar, Go'zallik, Do'konlar, Taksi, Hammasi. Первые четыре ведут на vitrinas с нужным type/категорией, Taksi — на ads с категорией попутчиков, Hammasi — на categories.
5. Секция «{Город} xizmatlari», справа «Hammasi · N» → vitrinas. Компактный список из 3 витрин в одной белой карточке: аватар 40px (VitrinaAvatar), имя + галочка верификации, строка «Ochiq · Kafe · 07:00–15:00», справа круглая чёрная кнопка звонка 40px (callPhone из vitrinaKit). Тап по строке — страница витрины.
6. Тонкая строка поездок «Bugun N ta qatnov / 07:00 Navoiy → Uchquduq» → ads с категорией попутчиков. Если поездок нет — не показывать.
7. Секция «{Город} e'lonlari», «Hammasi · N» → ads, затем лента объявлений (как сейчас).
Удалить старую VitrinaStrip с главной (компонент можно оставить, если используется ещё где-то).
```

## Этап 4. Страница Xizmatlar (бывшая Vitrinalar)

```
resources/application/pages/VitrinasPage.vue — экран 2 в bosh-sahifa.html:
- Заголовок «Xizmatlar» (i18n), справа CityButton.
- Чипы типов со счётчиками («Ustalar · 6»).
- Список витрин в одной белой карточке, строки как на главной (аватар, имя, статус/часы, кнопка звонка).
- Если в других городах есть ещё — серая плашка «Boshqa shaharlarda yana N ta · Ko'rish» (переключает на «Butun viloyat»).
- В конце списка пунктирная карточка: «Xizmat ko'rsatasizmi?» / «Vitrina oching, mijoz o'zi qo'ng'iroq qiladi» + чёрная кнопка «Vitrina oching» → my-vitrina (или мастер создания, если витрины нет).
Слово «vitrina» для покупателей не используем, только для владельца (Vitrinam, Vitrina oching, Mening vitrinam).
```

## Этап 5. Подача объявления

```
Экраны 2 и 3 в sahifalar.html.
1. pages/Create/SelectCategoryPage.vue: шапка «Joylash» (без стрелки назад) + CityButton (выбор города переносится сюда, отдельный шаг SelectCityPage не нужен, если город уже выбран); полоска шагов 1/2;
   НЕ смешивать с витриной: здесь только объявления (витрина создаётся из Профиля → Vitrinam и со страницы Xizmatlar → «Vitrina oching»);
   чёрная карточка «Matn bilan joylash» (существующий AI-черновик);
   категории сеткой 2 колонки (иконка в сером квадрате, название, «N bo'lim»), последняя плитка «Yana N ta».
2. pages/Create/CreateProductPage.vue (ProductFormShell): шапка «Категория · Подкатегория» + CityButton; фото — ряд квадратов 76px + плитка «Qo'shish» вместо большого пустого блока;
   поля Sarlavha, Narx (с валютой справа), Izoh (ixtiyoriy), Bog'lanish; подпись «E'lon 7 kun turadi va kanalga ham chiqadi»; закреплённая снизу чёрная кнопка «E'lonni joylash».
   После успешной публикации — открыть страницу этого объявления.
```

## Этап 6. Страница объявления и витрины

```
1. pages/ProductPage.vue, экран 4: если фото нет — вместо пустого места светлый блок 170px (#E8EDF5, радиус 18) с иконкой категории в белом квадрате и подписью «Категория · Подкатегория». Над ним кнопки назад / поделиться / сердце (белые круги 36px).
   Далее: заголовок 21px/700, цена 24px/800, мета (город · время · просмотры), карточка «Izoh», карточка продавца, ссылка «Shikoyat qilish».
   Затем две горизонтальные ленты карточек 160px (фото 110px, название, цена, город · время): «{Имя}ning boshqa e'lonlari» с «Hammasi · N» и «O'xshash e'lonlar» с «Hammasi». Данные — те же, что сейчас выводятся на ProductPage (блоки продавца и похожих), просто в новом стиле; если блок пустой — не показывать.
   Внизу закреплено: «Yozish» (серая) + «Qo'ng'iroq qilish» (чёрная, шире).
2. pages/VitrinaPage.vue, экран 5: цветная обложка 96px (цвет аватара), аватар 64px наезжает на обложку, имя + верификация, тип · адрес, две плашки (статус/часы и доп. инфо), чипы разделов, позиции строками «название / описание / цена справа». Внизу «Telegram» + «Qo'ng'iroq qilish».
3. pages/MyVitrinaPage.vue, экран 7: статистика одной строкой из 3 чисел, разделы чипами с «+ Bo'lim», товары списком, внизу «Mahsulot qo'shish».
4. pages/MyAdsPage.vue (через features/profile), экран 6: сегмент Faol/O'chiq, карточки с «Ertaga tugaydi» оранжевым, кнопки «7 kunga uzaytirish» (если истекает) / «Ko'tarish» и «Tahrirlash».
```
