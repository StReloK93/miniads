<?php

return [
    'new_ads' => '🔔 По запросу <b>«:label»</b> :count новое объявление:|🔔 По запросу <b>«:label»</b> :count новых объявления:|🔔 По запросу <b>«:label»</b> :count новых объявлений:',
    'more' => '…и ещё :count',
    'show_all' => 'Смотреть все (:count)',
    'expiring_one' => '⏳ <b>Срок вашего объявления заканчивается:</b>',
    'expiring_many' => '⏳ <b>Срок :count объявления заканчивается:</b>|⏳ <b>Срок :count объявлений заканчивается:</b>|⏳ <b>Срок :count объявлений заканчивается:</b>',
    'expiring_hint' => 'Продлите — и объявление снова поднимется в начало ленты.',
    // E'lon natijasi: ilovada va Telegram kanalda ko'rishlar, bog'langan odamlar
    'result_app' => "Просмотров в приложении: :count",
    'result_channel' => "Просмотров в канале: :count",
    'result_contacts' => "Связались: :count",
    'extend' => 'Продлить',
    'welcome' => "<b>Добро пожаловать!</b>\n\nУдобный поиск и размещение объявлений по Навоийской области.\n\n• Размещайте объявления сами, без администратора\n• Размещение — <b>бесплатно</b>\n• Всё внутри Telegram\n• Связь с продавцом напрямую\n\n📢 Ваши объявления также публикуются в канале <a href=\":channel_url\">:channel</a>.\n\n<b>👇 Откройте приложение или сразу подайте объявление.</b>",
    'open_app' => '🚀 Открыть объявления',
    'post_ad' => '📢 Подать объявление',
    'post_ad_prompt' => 'Выберите рубрику и заполните объявление — это займёт минуту. 👇',

    // Закреплённый «живой» пост в канале (ChannelLivePostService)
    'live_title' => '🔥 <b>Сейчас активно</b>',
    'live_line' => ':emoji <b>:name</b> — :count',
    'live_today' => ' · сегодня +:count',
    'live_total' => 'Всего: <b>:count</b> активных объявлений',
    'live_updated' => '🕐 <i>Обновлено: :time</i>',
    'live_post_ad' => '📢 Подать объявление',

    // Admin → e'lon muallifi (AdminMessageService)
    'admin_warning' => '⚠️ <b>Предупреждение от администрации</b>',
    'admin_info' => 'ℹ️ <b>Сообщение от администрации</b>',
    'admin_about_ad' => 'Объявление: <b>:title</b>',
    'open_ad' => 'Открыть объявление',

    // Витрина одобрена / отклонена (VitrinaController::adminUpdate)
    'vitrina_approved' => "✅ <b>Ваша витрина одобрена!</b>\n\n«:name» теперь видна всем: на главной, в каталоге витрин и в поиске.",
    'vitrina_rejected' => "❌ <b>Витрина не прошла проверку</b>\n\n«:name» пока не видна другим. Исправьте данные и сохраните — мы проверим снова.",
    'vitrina_reason' => "Причина: <i>:reason</i>",
    'vitrina_open' => "Открыть витрину",
    'vitrina_edit' => "Изменить витрину",

    'price_drop' => "📉 <b>Объявление из избранного подешевело!</b>\n\n:title\n<s>:old</s> → <b>:new</b>",

    // Проверка подписки на канал в группе (GroupSubscriptionGate)
    'gate_warning' => ":mention, чтобы писать в группе, подпишитесь на канал :channel.",
];
