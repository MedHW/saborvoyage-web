<?php
declare(strict_types=1);
/* Idiomas añadidos a la web el 28-dic-2026: alemán (de), ruso (ru), chino (zh), japonés (ja) y coreano (ko).
   Aquí están SUS textos para los correos al cliente: bono, recordatorio, reseña, cambios y cancelaciones.
   Los cuatro idiomas de siempre (fr, en, es, ar) siguen en su archivo de origen; cada función suma estas filas a su tabla.
   La factura en PDF de estos cinco idiomas sale en inglés: la letra del PDF no tiene caracteres chinos, japoneses, coreanos ni cirílicos. */

/** Todos los idiomas de la web pública. */
const SITE_LANGS = ['fr', 'en', 'es', 'ar', 'de', 'ru', 'zh', 'ja', 'ko'];
/** Los cinco idiomas nuevos. */
const SITE_LANGS_X = ['de', 'ru', 'zh', 'ja', 'ko'];

/** Idioma válido de una reserva, o FR. */
function site_lang(?string $l): string { return in_array($l, SITE_LANGS, true) ? (string)$l : 'fr'; }
/** Idioma para un documento que solo existe en fr, en y es (factura PDF): los idiomas nuevos pasan a inglés. */
function doc_lang(?string $l): string { return in_array($l, ['fr', 'en', 'es'], true) ? (string)$l : (in_array($l, SITE_LANGS_X, true) ? 'en' : 'fr'); }

function langx(string $table): array {
    static $T = null;
    if ($T === null) $T = [
    /* bono de reserva, factura y abono (bureau.php: mail_texts) */
    'mail' => [
        'de' => ['voucher_title' => 'Buchung bestätigt', 'voucher_intro' => 'Vielen Dank für Ihr Vertrauen. Ihre Zahlung ist eingegangen: Hier ist Ihr Buchungsbeleg. Ihre Rechnung liegt dieser Nachricht als PDF bei.',
                 'invoice_title' => 'Ihre Rechnung', 'invoice_intro' => 'Anbei finden Sie Ihr Dokument als PDF. Es bleibt auch über die Seite Ihrer Buchung abrufbar.',
                 'closing' => 'Eine Frage? Antworten Sie einfach auf diese Nachricht oder schreiben Sie uns per WhatsApp. Wir sind vor, während und nach Ihrer Reise für Sie da.', 'footer_note' => 'Sabor Voyage · Keep travel simple',
                 'btn_policy' => 'Stornierung und Erstattung', 'btn_invoice' => 'Rechnung herunterladen (PDF)', 'ref' => 'Referenz', 'hello' => 'Guten Tag', 'balance' => 'Restbetrag vor Ort', 'credit_title' => 'Ihre Gutschrift', 'credit_intro' => 'Ihre Erstattung wurde verbucht. Die zugehörige Gutschrift liegt bei.'],
        'ru' => ['voucher_title' => 'Бронирование подтверждено', 'voucher_intro' => 'Спасибо за доверие. Оплата получена: это ваш ваучер. Счёт приложен к письму в формате PDF.',
                 'invoice_title' => 'Ваш счёт', 'invoice_intro' => 'Ваш документ приложен в формате PDF. Он также доступен на странице вашей брони.',
                 'closing' => 'Есть вопрос? Просто ответьте на это письмо или напишите нам в WhatsApp. Мы на связи до, во время и после поездки.', 'footer_note' => 'Sabor Voyage · Keep travel simple',
                 'btn_policy' => 'Отмена и возврат', 'btn_invoice' => 'Скачать счёт (PDF)', 'ref' => 'Номер брони', 'hello' => 'Здравствуйте', 'balance' => 'Остаток к оплате на месте', 'credit_title' => 'Ваша кредит-нота', 'credit_intro' => 'Возврат оформлен. Соответствующая кредит-нота приложена.'],
        'zh' => ['voucher_title' => '预订已确认', 'voucher_intro' => '感谢您的信任。我们已收到您的付款，以下是您的预订凭证。发票已以 PDF 附于本邮件。',
                 'invoice_title' => '您的发票', 'invoice_intro' => '您的文件已以 PDF 附上，也可随时在您的预订页面查看。',
                 'closing' => '有疑问？直接回复本邮件，或通过 WhatsApp 联系我们。行前、途中与行后，我们始终在。', 'footer_note' => 'Sabor Voyage · Keep travel simple',
                 'btn_policy' => '取消与退款', 'btn_invoice' => '下载发票（PDF）', 'ref' => '预订编号', 'hello' => '您好', 'balance' => '余款到场支付', 'credit_title' => '您的退款单', 'credit_intro' => '您的退款已登记，相应的退款单见附件。'],
        'ja' => ['voucher_title' => 'ご予約が確定しました', 'voucher_intro' => 'ご信頼ありがとうございます。お支払いを確認しました。こちらが予約確認書です。請求書は PDF で本メールに添付しています。',
                 'invoice_title' => '請求書', 'invoice_intro' => '書類を PDF で添付しています。ご予約ページからもいつでもご覧いただけます。',
                 'closing' => 'ご質問は、このメールへの返信または WhatsApp でお寄せください。ご出発前も、旅行中も、ご帰国後も対応いたします。', 'footer_note' => 'Sabor Voyage · Keep travel simple',
                 'btn_policy' => 'キャンセルと返金', 'btn_invoice' => '請求書をダウンロード（PDF）', 'ref' => '予約番号', 'hello' => 'こんにちは', 'balance' => '現地でお支払いいただく残額', 'credit_title' => '返金明細', 'credit_intro' => '返金を記録しました。対応する返金明細を添付しています。'],
        'ko' => ['voucher_title' => '예약이 확정되었습니다', 'voucher_intro' => '믿어 주셔서 감사합니다. 결제가 확인되었습니다. 예약 바우처를 보내 드립니다. 인보이스는 PDF로 첨부했습니다.',
                 'invoice_title' => '인보이스', 'invoice_intro' => '문서를 PDF로 첨부했습니다. 예약 페이지에서도 언제든 확인하실 수 있습니다.',
                 'closing' => '궁금한 점이 있으신가요? 이 메일에 답장하시거나 WhatsApp으로 연락 주세요. 여행 전, 여행 중, 여행 후에도 함께합니다.', 'footer_note' => 'Sabor Voyage · Keep travel simple',
                 'btn_policy' => '취소 및 환불', 'btn_invoice' => '인보이스 다운로드 (PDF)', 'ref' => '예약 번호', 'hello' => '안녕하세요', 'balance' => '현장 결제 잔액', 'credit_title' => '환불 명세서', 'credit_intro' => '환불이 등록되었습니다. 해당 환불 명세서를 첨부했습니다.'],
    ],
    /* líneas del bono (booking.php: voucher_lines) */
    'voucher' => [
        'de' => ['slot' => 'Uhrzeit', 'pax_l' => 'Personen', 'ref' => 'Referenz', 'service' => 'Service', 'pickup' => 'Abholung', 'place' => 'Ort', 'dest' => 'Ziel', 'ret' => 'Rückfahrt', 'veh' => 'Fahrzeug', 'pax' => 'Fahrgäste', 'seat' => 'Kindersitz(e)', 'flight' => 'Flug', 'stay' => 'Aufenthalt', 'nights' => 'Nächte', 'arr' => 'Ankunftszeit', 'ci' => 'Anreise ab 15:00 Uhr, Abreise bis 11:00 Uhr',
                 'date' => 'Datum', 'ppl' => 'Personen', 'promo' => 'Aktionscode', 'total' => 'Gesamt', 'paid' => 'Online bezahlt', 'rest' => 'Restbetrag vor Ort', 'kind' => ['transfer' => 'Transfer', 'acc' => 'Unterkunft', 'exc' => 'Ausflug', 'chauf' => 'Privater Fahrer', 'rent' => 'Mietwagen'], 'dur' => 'Dauer', 'km' => 'km inklusive', 'sign' => 'Namensschild', 'notes' => 'Hinweise für den Fahrer'],
        'ru' => ['slot' => 'Время', 'pax_l' => 'Человек', 'ref' => 'Номер брони', 'service' => 'Услуга', 'pickup' => 'Подача', 'place' => 'Место', 'dest' => 'Пункт назначения', 'ret' => 'Обратно', 'veh' => 'Автомобиль', 'pax' => 'пасс.', 'seat' => 'детск. кресло', 'flight' => 'Рейс', 'stay' => 'Проживание', 'nights' => 'ноч.', 'arr' => 'Время прибытия', 'ci' => 'Заезд с 15:00, выезд до 11:00',
                 'date' => 'Дата', 'ppl' => 'чел.', 'promo' => 'Промокод', 'total' => 'Итого', 'paid' => 'Оплачено онлайн', 'rest' => 'Остаток к оплате на месте', 'kind' => ['transfer' => 'Трансфер', 'acc' => 'Жильё', 'exc' => 'Экскурсия', 'chauf' => 'Личный водитель', 'rent' => 'Аренда автомобиля'], 'dur' => 'Длительность', 'km' => 'км включено', 'sign' => 'Табличка для встречи', 'notes' => 'Заметки для водителя'],
        'zh' => ['slot' => '时间', 'pax_l' => '人数', 'ref' => '预订编号', 'service' => '服务', 'pickup' => '上车点', 'place' => '地点', 'dest' => '目的地', 'ret' => '返程', 'veh' => '车辆', 'pax' => '位乘客', 'seat' => '个儿童座椅', 'flight' => '航班', 'stay' => '住宿', 'nights' => '晚', 'arr' => '到达时间', 'ci' => '15:00 起入住，11:00 前退房',
                 'date' => '日期', 'ppl' => '人', 'promo' => '优惠码', 'total' => '合计', 'paid' => '已在线支付', 'rest' => '余款到场支付', 'kind' => ['transfer' => '接送', 'acc' => '住宿', 'exc' => '行程', 'chauf' => '私人司机', 'rent' => '租车'], 'dur' => '时长', 'km' => '公里（已含）', 'sign' => '接机牌', 'notes' => '给司机的留言'],
        'ja' => ['slot' => '時間', 'pax_l' => '人数', 'ref' => '予約番号', 'service' => 'サービス', 'pickup' => 'お迎え', 'place' => '場所', 'dest' => '目的地', 'ret' => '復路', 'veh' => '車両', 'pax' => '名', 'seat' => '台（チャイルドシート）', 'flight' => '便名', 'stay' => 'ご宿泊', 'nights' => '泊', 'arr' => '到着時間', 'ci' => 'チェックインは15:00から、チェックアウトは11:00まで',
                 'date' => '日付', 'ppl' => '名', 'promo' => 'プロモコード', 'total' => '合計', 'paid' => 'オンラインでお支払い済み', 'rest' => '現地でお支払いいただく残額', 'kind' => ['transfer' => '送迎', 'acc' => '宿泊', 'exc' => 'ツアー', 'chauf' => '専属ドライバー', 'rent' => 'レンタカー'], 'dur' => 'ご利用時間', 'km' => 'km 込み', 'sign' => 'ネームボード', 'notes' => 'ドライバーへのメモ'],
        'ko' => ['slot' => '시간', 'pax_l' => '인원', 'ref' => '예약 번호', 'service' => '서비스', 'pickup' => '픽업', 'place' => '장소', 'dest' => '목적지', 'ret' => '오는 편', 'veh' => '차량', 'pax' => '명', 'seat' => '개(카시트)', 'flight' => '항공편', 'stay' => '숙박', 'nights' => '박', 'arr' => '도착 시간', 'ci' => '체크인 15:00부터, 체크아웃 11:00까지',
                 'date' => '날짜', 'ppl' => '명', 'promo' => '프로모션 코드', 'total' => '합계', 'paid' => '온라인 결제 완료', 'rest' => '현장 결제 잔액', 'kind' => ['transfer' => '트랜스퍼', 'acc' => '숙소', 'exc' => '투어', 'chauf' => '전용 기사', 'rent' => '렌터카'], 'dur' => '이용 시간', 'km' => 'km 포함', 'sign' => '피켓', 'notes' => '기사에게 남길 메모'],
    ],
    /* recordatorio de la víspera y WhatsApp (reminder.php: rem_texts) */
    'rem' => [
        'de' => ['title' => 'Bis morgen', 'in_acc' => 'Ihr Aufenthalt beginnt morgen. Anreise ab 15:00 Uhr, Abreise bis 11:00 Uhr.',
                 'in_transfer' => 'Ihr Transfer ist morgen. Bitte seien Sie einige Minuten früher bereit, das Telefon griffbereit.',
                 'in_ret' => 'Ihre Rückfahrt ist morgen. Bitte seien Sie einige Minuten früher bereit, das Telefon griffbereit.',
                 'in_chauf' => 'Ihr privater Fahrer erwartet Sie morgen. Bitte seien Sie einige Minuten früher bereit.',
                 'in_rent' => 'Ihr Mietwagen erwartet Sie morgen am Flughafen. Halten Sie Führerschein und Ausweis bereit.', 'in_rent_back' => 'Morgen geben Sie den Mietwagen am Flughafen zurück.',
                 'in_exc' => 'Ihr Ausflug ist morgen. Bitte seien Sie einige Minuten vor der Abholung bereit.',
                 'late' => 'Verspätung oder etwas dazwischengekommen? Schreiben Sie uns per WhatsApp.', 'subject' => 'Morgen', 'hello' => 'Guten Tag', 'confirm' => 'Buchung bestätigt', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => 'Ihre Rechnung:'],
        'ru' => ['title' => 'До завтра', 'in_acc' => 'Ваше проживание начинается завтра. Заезд с 15:00, выезд до 11:00.',
                 'in_transfer' => 'Ваш трансфер завтра. Будьте готовы на несколько минут раньше, держите телефон под рукой.',
                 'in_ret' => 'Ваша обратная поездка завтра. Будьте готовы на несколько минут раньше, держите телефон под рукой.',
                 'in_chauf' => 'Ваш личный водитель ждёт вас завтра. Будьте готовы на несколько минут раньше.',
                 'in_rent' => 'Завтра ваш автомобиль будет ждать вас в аэропорту. Подготовьте водительские права и документ.', 'in_rent_back' => 'Завтра вы возвращаете автомобиль в аэропорту.',
                 'in_exc' => 'Ваша экскурсия завтра. Будьте готовы за несколько минут до подачи.',
                 'late' => 'Опаздываете или что-то изменилось? Напишите нам в WhatsApp.', 'subject' => 'Завтра', 'hello' => 'Здравствуйте', 'confirm' => 'Бронирование подтверждено', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => 'Ваш счёт:'],
        'zh' => ['title' => '明天见', 'in_acc' => '您的住宿明天开始。15:00 起入住，11:00 前退房。',
                 'in_transfer' => '您的接送在明天。请提前几分钟准备好，并保持手机畅通。',
                 'in_ret' => '您的返程在明天。请提前几分钟准备好，并保持手机畅通。',
                 'in_chauf' => '您的私人司机明天等候您。请提前几分钟准备好。',
                 'in_rent' => '您的租车明天在机场等候。请备好驾照和身份证件。', 'in_rent_back' => '明天请在机场归还租车。',
                 'in_exc' => '您的行程在明天。请在接您之前几分钟准备好。',
                 'late' => '会迟到或临时有变？请通过 WhatsApp 联系我们。', 'subject' => '明天', 'hello' => '您好', 'confirm' => '预订已确认', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => '您的发票：'],
        'ja' => ['title' => '明日お会いしましょう', 'in_acc' => 'ご宿泊は明日からです。チェックインは15:00から、チェックアウトは11:00までです。',
                 'in_transfer' => '送迎は明日です。数分前にご準備のうえ、お電話をお手元にご用意ください。',
                 'in_ret' => '復路は明日です。数分前にご準備のうえ、お電話をお手元にご用意ください。',
                 'in_chauf' => '明日、専属ドライバーがお待ちしています。数分前にご準備ください。',
                 'in_rent' => '明日、空港でレンタカーをお渡しします。運転免許証と身分証明書をご用意ください。', 'in_rent_back' => '明日、空港で車をご返却ください。',
                 'in_exc' => 'ツアーは明日です。お迎えの数分前にご準備ください。',
                 'late' => '遅れる場合や予定が変わった場合は、WhatsApp でご連絡ください。', 'subject' => '明日', 'hello' => 'こんにちは', 'confirm' => 'ご予約が確定しました', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => '請求書：'],
        'ko' => ['title' => '내일 뵙겠습니다', 'in_acc' => '숙박이 내일 시작됩니다. 체크인 15:00부터, 체크아웃 11:00까지입니다.',
                 'in_transfer' => '트랜스퍼가 내일입니다. 몇 분 일찍 준비해 주시고 휴대전화를 가까이 두세요.',
                 'in_ret' => '오는 편이 내일입니다. 몇 분 일찍 준비해 주시고 휴대전화를 가까이 두세요.',
                 'in_chauf' => '내일 전용 기사가 기다립니다. 몇 분 일찍 준비해 주세요.',
                 'in_rent' => '내일 공항에서 렌터카를 전달해 드립니다. 운전면허증과 신분증을 준비해 주세요.', 'in_rent_back' => '내일 공항에서 차량을 반납합니다.',
                 'in_exc' => '투어가 내일입니다. 픽업 몇 분 전에 준비해 주세요.',
                 'late' => '늦어지거나 일정이 바뀌셨나요? WhatsApp으로 연락 주세요.', 'subject' => '내일', 'hello' => '안녕하세요', 'confirm' => '예약이 확정되었습니다', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => '인보이스:'],
    ],
    /* recogida y destino del regreso en el recordatorio */
    'rem_legs' => ['de' => ['Abholung', 'Ziel'], 'ru' => ['Подача', 'Пункт назначения'], 'zh' => ['上车点', '目的地'], 'ja' => ['お迎え', '目的地'], 'ko' => ['픽업', '목적지']],
    'code' => ['de' => 'Code', 'ru' => 'Код', 'zh' => '代码', 'ja' => 'コード', 'ko' => '코드'],
    /* correo de reseña (review_mail.php) */
    'review' => [
        'de' => ['subj' => 'Ihre Meinung zählt', 'hello' => 'Guten Tag', 'body' => 'Vielen Dank für Ihr Vertrauen. Wenn Sie 30 Sekunden haben, hilft uns Ihre Bewertung, besser zu werden.',
                 'btn' => ['google' => 'Bewertung auf Google schreiben', 'booking' => 'Bewertung auf Booking schreiben', 'airbnb' => 'Bewertung auf Airbnb schreiben'], 'bye' => 'Shukran,', 'sign' => 'The Sabor Voyage Team'],
        'ru' => ['subj' => 'Ваше мнение важно', 'hello' => 'Здравствуйте', 'body' => 'Спасибо за доверие. Если у вас есть 30 секунд, ваш отзыв поможет нам стать лучше.',
                 'btn' => ['google' => 'Оставить отзыв в Google', 'booking' => 'Оставить отзыв на Booking', 'airbnb' => 'Оставить отзыв на Airbnb'], 'bye' => 'Shukran,', 'sign' => 'The Sabor Voyage Team'],
        'zh' => ['subj' => '您的评价很重要', 'hello' => '您好', 'body' => '感谢您的信任。如果您有 30 秒，您的评价将帮助我们做得更好。',
                 'btn' => ['google' => '在 Google 上评价', 'booking' => '在 Booking 上评价', 'airbnb' => '在 Airbnb 上评价'], 'bye' => 'Shukran,', 'sign' => 'The Sabor Voyage Team'],
        'ja' => ['subj' => 'ご感想をお聞かせください', 'hello' => 'こんにちは', 'body' => 'ご信頼ありがとうございます。30秒ほどお時間があれば、クチコミをお寄せください。今後の改善に役立てます。',
                 'btn' => ['google' => 'Google でクチコミを書く', 'booking' => 'Booking でクチコミを書く', 'airbnb' => 'Airbnb でクチコミを書く'], 'bye' => 'Shukran,', 'sign' => 'The Sabor Voyage Team'],
        'ko' => ['subj' => '고객님의 의견이 중요합니다', 'hello' => '안녕하세요', 'body' => '믿어 주셔서 감사합니다. 30초만 시간을 내어 후기를 남겨 주시면 더 나아지는 데 큰 도움이 됩니다.',
                 'btn' => ['google' => 'Google에 후기 남기기', 'booking' => 'Booking에 후기 남기기', 'airbnb' => 'Airbnb에 후기 남기기'], 'bye' => 'Shukran,', 'sign' => 'The Sabor Voyage Team'],
    ],
    /* «Gestionar mi reserva»: correos y mensajes de cambios y cancelaciones (dgm.php) */
    'dgm' => [
        'de' => ['manage' => 'Meine Buchung verwalten', 'hello' => 'Guten Tag', 'ref' => 'Referenz', 'service' => 'Service', 'before' => 'Vorher', 'after' => 'Nachher', 'refund' => 'Erstattung', 'kept' => 'Einbehaltener Betrag',
            'req_title' => 'Anfrage eingegangen', 'req_intro' => 'Wir haben Ihre Änderungsanfrage erhalten. Ihre Buchung bleibt unverändert gültig, bis wir antworten. Wir tun unser Bestes, sie anzunehmen, können es aber nicht garantieren.',
            'ok_title' => 'Änderung bestätigt', 'ok_intro' => 'Ihre Buchung ist auf dem neuesten Stand. Das hat sich geändert.',
            'rej_title' => 'Änderung nicht möglich', 'rej_intro' => 'Leider konnten wir diese Änderung nicht annehmen. Ihre Buchung bleibt unverändert gültig. Wenn Sie stornieren, gelten die Allgemeinen Geschäftsbedingungen.',
            'cx_full_title' => 'Stornierung bestätigt', 'cx_full_intro' => 'Ihre Stornierung ist wirksam. Die Erstattung von {amount} trifft binnen 14 Tagen auf Ihrer Karte ein. Vielen Dank für Ihr Vertrauen: Wir sind jederzeit für Sie da.',
            'cx_kept_title' => 'Stornierung bestätigt', 'cx_kept_intro' => 'Ihre Stornierung ist wirksam. Sie liegt nach der Frist: Der gezahlte Betrag verbleibt gemäß den Bedingungen bei der Agentur. Vielen Dank für Ihr Vertrauen, wir sind weiter für Sie da.',
            'policy' => 'Stornierung und Erstattung', 'note' => 'Hinweis', 'closing' => 'Eine Frage? Antworten Sie auf diese Nachricht oder schreiben Sie uns per WhatsApp.',
            'e_closed' => 'Diese Änderung ist über die Website nicht mehr möglich. Schreiben Sie uns per WhatsApp: Wir versuchen zu helfen.', 'e_none' => 'Keine Änderung zu speichern.', 'e_pending' => 'Für diese Buchung wird bereits eine Anfrage bearbeitet.',
            'e_state' => 'Diese Buchung kann nicht mehr geändert werden.', 'e_busy' => 'Diese Daten sind nicht verfügbar.', 'e_date' => 'Ungültiges Datum oder ungültige Uhrzeit.', 'e_mail' => 'Bitte prüfen Sie die E-Mail-Adresse.', 'e_tel' => 'Bitte geben Sie eine gültige Telefonnummer an.',
            'e_rate' => 'Zu viele Anfragen, bitte versuchen Sie es später erneut.', 'find_ok' => 'Wenn diese Angaben zu einer Buchung passen, senden wir den Link an die E-Mail-Adresse der Buchung.',
            'f_date' => 'Datum', 'f_time' => 'Uhrzeit', 'f_rdate' => 'Datum der Rückfahrt', 'f_rtime' => 'Uhrzeit der Rückfahrt', 'f_flight' => 'Flug', 'f_phone' => 'Telefon', 'f_email' => 'E-Mail', 'f_sign' => 'Namensschild', 'f_a' => 'Anreise', 'f_b' => 'Abreise', 'f_arr' => 'Ankunftszeit', 'f_from' => 'Abholung', 'f_to' => 'Ziel', 'f_pick' => 'Abholung', 'f_hotel' => 'Abholung', 'f_pax' => 'Personen', 'f_total' => 'Gesamt', 'delta' => 'Preisdifferenz', 'newtotal' => 'Neuer Gesamtbetrag', 'moved' => 'Die E-Mail-Adresse dieser Buchung wurde ersetzt. Falls diese Änderung nicht von Ihnen stammt, antworten Sie auf diese Nachricht.',
            'st_cancel_full' => 'Storniert · Erstattung binnen 14 Tagen', 'st_cancel_kept' => 'Storniert · Betrag einbehalten', 'st_applied' => 'Übernommen', 'st_pending' => 'Wartet auf Bestätigung', 'st_rejected' => 'Abgelehnt'],
        'ru' => ['manage' => 'Управление бронью', 'hello' => 'Здравствуйте', 'ref' => 'Номер брони', 'service' => 'Услуга', 'before' => 'Было', 'after' => 'Стало', 'refund' => 'Возврат', 'kept' => 'Удержанная сумма',
            'req_title' => 'Запрос получен', 'req_intro' => 'Мы получили ваш запрос на изменение. До нашего ответа бронь остаётся в силе без изменений. Мы постараемся его принять, но гарантировать не можем.',
            'ok_title' => 'Изменение подтверждено', 'ok_intro' => 'Ваша бронь обновлена. Вот что изменилось.',
            'rej_title' => 'Изменение невозможно', 'rej_intro' => 'К сожалению, мы не смогли принять это изменение. Ваша бронь остаётся в силе в прежнем виде. При отмене действуют общие условия.',
            'cx_full_title' => 'Отмена подтверждена', 'cx_full_intro' => 'Ваша отмена вступила в силу. Возврат в размере {amount} поступит на карту в течение 14 дней. Спасибо за доверие: мы всегда к вашим услугам.',
            'cx_kept_title' => 'Отмена подтверждена', 'cx_kept_intro' => 'Ваша отмена вступила в силу. Она сделана после установленного срока: по условиям оплаченная сумма остаётся у агентства. Спасибо за доверие, мы всегда к вашим услугам.',
            'policy' => 'Отмена и возврат', 'note' => 'Примечание', 'closing' => 'Есть вопрос? Ответьте на это письмо или напишите нам в WhatsApp.',
            'e_closed' => 'Это изменение больше нельзя сделать на сайте. Напишите нам в WhatsApp: мы постараемся помочь.', 'e_none' => 'Нет изменений для сохранения.', 'e_pending' => 'По этой брони уже обрабатывается запрос.',
            'e_state' => 'Эту бронь больше нельзя изменить.', 'e_busy' => 'Эти даты недоступны.', 'e_date' => 'Неверная дата или время.', 'e_mail' => 'Проверьте адрес электронной почты.', 'e_tel' => 'Укажите действительный номер телефона.',
            'e_rate' => 'Слишком много запросов, повторите позже.', 'find_ok' => 'Если эти данные соответствуют брони, мы отправим ссылку на адрес электронной почты, указанный в ней.',
            'f_date' => 'Дата', 'f_time' => 'Время', 'f_rdate' => 'Дата обратной поездки', 'f_rtime' => 'Время обратной поездки', 'f_flight' => 'Рейс', 'f_phone' => 'Телефон', 'f_email' => 'Эл. почта', 'f_sign' => 'Табличка', 'f_a' => 'Заезд', 'f_b' => 'Выезд', 'f_arr' => 'Время прибытия', 'f_from' => 'Подача', 'f_to' => 'Пункт назначения', 'f_pick' => 'Подача', 'f_hotel' => 'Подача', 'f_pax' => 'Человек', 'f_total' => 'Итого', 'delta' => 'Разница в цене', 'newtotal' => 'Новая сумма', 'moved' => 'Адрес электронной почты этой брони был заменён. Если это сделали не вы, ответьте на это письмо.',
            'st_cancel_full' => 'Отменено · возврат в течение 14 дней', 'st_cancel_kept' => 'Отменено · сумма удержана', 'st_applied' => 'Применено', 'st_pending' => 'Ожидает подтверждения', 'st_rejected' => 'Отклонено'],
        'zh' => ['manage' => '管理我的预订', 'hello' => '您好', 'ref' => '预订编号', 'service' => '服务', 'before' => '更改前', 'after' => '更改后', 'refund' => '退款', 'kept' => '不予退还的金额',
            'req_title' => '已收到请求', 'req_intro' => '我们已收到您的更改请求。在我们回复之前，您的预订保持原样有效。我们会尽力接受，但无法保证。',
            'ok_title' => '更改已确认', 'ok_intro' => '您的预订已更新，以下是更改内容。',
            'rej_title' => '无法更改', 'rej_intro' => '很抱歉，我们无法接受此次更改。您的预订保持原样有效。如您取消，适用服务条款。',
            'cx_full_title' => '取消已确认', 'cx_full_intro' => '您的取消已生效。退款 {amount} 将在 14 天内退回您的银行卡。感谢您的信任，您有任何需要，我们随时为您服务。',
            'cx_kept_title' => '取消已确认', 'cx_kept_intro' => '您的取消已生效。此次取消已超过期限：按条款规定，已付款项不予退还。感谢您的信任，我们随时为您服务。',
            'policy' => '取消与退款', 'note' => '备注', 'closing' => '有疑问？回复本邮件，或通过 WhatsApp 联系我们。',
            'e_closed' => '此项更改已无法在网站上进行。请通过 WhatsApp 联系我们，我们会尽力协助。', 'e_none' => '没有需要保存的更改。', 'e_pending' => '此预订已有一项请求正在处理中。',
            'e_state' => '此预订已无法更改。', 'e_busy' => '这些日期不可订。', 'e_date' => '日期或时间无效。', 'e_mail' => '请核对电子邮箱。', 'e_tel' => '请填写有效的电话号码。',
            'e_rate' => '请求过多，请稍后再试。', 'find_ok' => '如果这些信息与某项预订相符，我们会将链接发送至该预订的电子邮箱。',
            'f_date' => '日期', 'f_time' => '时间', 'f_rdate' => '返程日期', 'f_rtime' => '返程时间', 'f_flight' => '航班', 'f_phone' => '电话', 'f_email' => '电子邮箱', 'f_sign' => '接机牌', 'f_a' => '入住', 'f_b' => '退房', 'f_arr' => '到达时间', 'f_from' => '上车点', 'f_to' => '目的地', 'f_pick' => '上车点', 'f_hotel' => '上车点', 'f_pax' => '人数', 'f_total' => '合计', 'delta' => '差价', 'newtotal' => '新的合计', 'moved' => '此预订的电子邮箱已被更换。如果不是您本人操作，请回复本邮件。',
            'st_cancel_full' => '已取消 · 14 天内退款', 'st_cancel_kept' => '已取消 · 款项不予退还', 'st_applied' => '已生效', 'st_pending' => '等待确认', 'st_rejected' => '已拒绝'],
        'ja' => ['manage' => '予約を管理する', 'hello' => 'こんにちは', 'ref' => '予約番号', 'service' => 'サービス', 'before' => '変更前', 'after' => '変更後', 'refund' => '返金', 'kept' => '返金されない金額',
            'req_title' => 'リクエストを受け付けました', 'req_intro' => '変更リクエストを受け付けました。ご返信するまで、ご予約は現在の内容のまま有効です。できる限りお応えしますが、保証はできません。',
            'ok_title' => '変更が確定しました', 'ok_intro' => 'ご予約を更新しました。変更内容は以下のとおりです。',
            'rej_title' => '変更できません', 'rej_intro' => '申し訳ありませんが、この変更はお受けできませんでした。ご予約は元の内容のまま有効です。キャンセルされる場合は、利用規約が適用されます。',
            'cx_full_title' => 'キャンセルが確定しました', 'cx_full_intro' => 'キャンセルが成立しました。{amount} の返金は14日以内にカードへ行われます。ご信頼ありがとうございます。必要な際は、いつでもお声がけください。',
            'cx_kept_title' => 'キャンセルが確定しました', 'cx_kept_intro' => 'キャンセルが成立しました。期限を過ぎているため、条件のとおりお支払い済みの金額は返金されません。ご信頼ありがとうございます。いつでもお声がけください。',
            'policy' => 'キャンセルと返金', 'note' => '備考', 'closing' => 'ご質問は、このメールへの返信または WhatsApp でお寄せください。',
            'e_closed' => 'この変更はサイトからは行えなくなりました。WhatsApp でご連絡ください。できる限りお手伝いします。', 'e_none' => '保存する変更はありません。', 'e_pending' => 'このご予約にはすでに対応中のリクエストがあります。',
            'e_state' => 'このご予約は変更できなくなりました。', 'e_busy' => 'この日程はご利用いただけません。', 'e_date' => '日付または時間が正しくありません。', 'e_mail' => 'メールアドレスをご確認ください。', 'e_tel' => '有効な電話番号をご入力ください。',
            'e_rate' => 'リクエストが多すぎます。しばらくしてからお試しください。', 'find_ok' => 'ご入力の内容がご予約と一致する場合、ご予約のメールアドレスへリンクをお送りします。',
            'f_date' => '日付', 'f_time' => '時間', 'f_rdate' => '復路の日付', 'f_rtime' => '復路の時間', 'f_flight' => '便名', 'f_phone' => '電話', 'f_email' => 'メールアドレス', 'f_sign' => 'ネームボード', 'f_a' => '到着', 'f_b' => '出発', 'f_arr' => '到着時間', 'f_from' => 'お迎え', 'f_to' => '目的地', 'f_pick' => 'お迎え', 'f_hotel' => 'お迎え', 'f_pax' => '人数', 'f_total' => '合計', 'delta' => '差額', 'newtotal' => '新しい合計', 'moved' => 'このご予約のメールアドレスが変更されました。お心当たりがない場合は、このメールにご返信ください。',
            'st_cancel_full' => 'キャンセル済み · 14日以内に返金', 'st_cancel_kept' => 'キャンセル済み · 返金なし', 'st_applied' => '反映済み', 'st_pending' => '確認待ち', 'st_rejected' => 'お受けできませんでした'],
        'ko' => ['manage' => '내 예약 관리', 'hello' => '안녕하세요', 'ref' => '예약 번호', 'service' => '서비스', 'before' => '변경 전', 'after' => '변경 후', 'refund' => '환불', 'kept' => '환불되지 않는 금액',
            'req_title' => '요청이 접수되었습니다', 'req_intro' => '변경 요청을 받았습니다. 답변드릴 때까지 예약은 현재 내용 그대로 유효합니다. 받아들이도록 최선을 다하겠지만 보장할 수는 없습니다.',
            'ok_title' => '변경이 확정되었습니다', 'ok_intro' => '예약이 업데이트되었습니다. 변경된 내용은 다음과 같습니다.',
            'rej_title' => '변경할 수 없습니다', 'rej_intro' => '죄송하지만 이 변경은 받아들일 수 없었습니다. 예약은 기존 내용 그대로 유효합니다. 취소하실 경우 이용 약관이 적용됩니다.',
            'cx_full_title' => '취소가 확정되었습니다', 'cx_full_intro' => '취소가 완료되었습니다. 환불 금액 {amount}은(는) 14일 이내에 카드로 입금됩니다. 믿어 주셔서 감사합니다. 필요하실 때 언제든 도와드리겠습니다.',
            'cx_kept_title' => '취소가 확정되었습니다', 'cx_kept_intro' => '취소가 완료되었습니다. 기한이 지난 취소이므로 이용 조건에 따라 결제 금액은 환불되지 않습니다. 믿어 주셔서 감사합니다. 언제든 도와드리겠습니다.',
            'policy' => '취소 및 환불', 'note' => '참고', 'closing' => '궁금한 점이 있으신가요? 이 메일에 답장하시거나 WhatsApp으로 연락 주세요.',
            'e_closed' => '이 변경은 더 이상 사이트에서 할 수 없습니다. WhatsApp으로 연락 주시면 도와드리겠습니다.', 'e_none' => '저장할 변경 사항이 없습니다.', 'e_pending' => '이 예약에 대해 이미 처리 중인 요청이 있습니다.',
            'e_state' => '이 예약은 더 이상 변경할 수 없습니다.', 'e_busy' => '해당 날짜는 예약할 수 없습니다.', 'e_date' => '날짜 또는 시간이 올바르지 않습니다.', 'e_mail' => '이메일 주소를 확인해 주세요.', 'e_tel' => '유효한 전화번호를 입력해 주세요.',
            'e_rate' => '요청이 너무 많습니다. 나중에 다시 시도해 주세요.', 'find_ok' => '입력하신 정보가 예약과 일치하면 예약에 등록된 이메일 주소로 링크를 보내 드립니다.',
            'f_date' => '날짜', 'f_time' => '시간', 'f_rdate' => '오는 편 날짜', 'f_rtime' => '오는 편 시간', 'f_flight' => '항공편', 'f_phone' => '전화', 'f_email' => '이메일', 'f_sign' => '피켓', 'f_a' => '도착', 'f_b' => '출발', 'f_arr' => '도착 시간', 'f_from' => '픽업', 'f_to' => '목적지', 'f_pick' => '픽업', 'f_hotel' => '픽업', 'f_pax' => '인원', 'f_total' => '합계', 'delta' => '차액', 'newtotal' => '새 합계', 'moved' => '이 예약의 이메일 주소가 변경되었습니다. 본인이 변경하지 않았다면 이 메일에 답장해 주세요.',
            'st_cancel_full' => '취소됨 · 14일 이내 환불', 'st_cancel_kept' => '취소됨 · 환불 없음', 'st_applied' => '반영됨', 'st_pending' => '확인 대기 중', 'st_rejected' => '거절됨'],
    ],
    /* etiquetas del correo de factura y abono (invoice.php) */
    'inv' => ['de' => ['code' => 'Code', 'FA' => 'Rechnung', 'AV' => 'Gutschrift'], 'ru' => ['code' => 'Код', 'FA' => 'Счёт', 'AV' => 'Кредит-нота'], 'zh' => ['code' => '代码', 'FA' => '发票', 'AV' => '退款单'],
              'ja' => ['code' => 'コード', 'FA' => '請求書', 'AV' => '返金明細'], 'ko' => ['code' => '코드', 'FA' => '인보이스', 'AV' => '환불 명세서']],
    'pax' => ['de' => 'Personen', 'ru' => 'Человек', 'zh' => '人数', 'ja' => '人数', 'ko' => '인원'],
    /* fechas largas (bureau.php: ldate) */
    'months' => [
        'de' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
        'ru' => ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'],
        'zh' => ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'], 'ja' => ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'], 'ko' => ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'],
    ],
    'weekdays' => [
        'de' => ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'],
        'ru' => ['воскресенье', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота'],
        'zh' => ['星期日', '星期一', '星期二', '星期三', '星期四', '星期五', '星期六'],
        'ja' => ['日', '月', '火', '水', '木', '金', '土'],
        'ko' => ['일요일', '월요일', '화요일', '수요일', '목요일', '금요일', '토요일'],
    ],
    'at' => ['de' => 'um', 'ru' => 'в', 'zh' => '', 'ja' => '', 'ko' => ''],
    /* horarios del globo (booking.php: slot_text) */
    'slot' => [
        'h1' => ['de' => 'Bei Sonnenaufgang', 'ru' => 'На рассвете', 'zh' => '日出时分', 'ja' => '日の出の時刻', 'ko' => '일출 시각'],
        'h2' => ['de' => 'Zwei Stunden nach Sonnenaufgang', 'ru' => 'Через два часа после рассвета', 'zh' => '日出后两小时', 'ja' => '日の出の2時間後', 'ko' => '일출 2시간 후'],
    ],
    /* enlace al mapa del alojamiento (geo.php: acc_map_row) */
    'map' => ['de' => ['Lage', 'In Google Maps öffnen'], 'ru' => ['Расположение', 'Открыть в Google Картах'], 'zh' => ['位置', '在 Google 地图中打开'], 'ja' => ['場所', 'Google マップで開く'], 'ko' => ['위치', 'Google 지도에서 열기']],
    /* alquiler de coches (rent.php: rent_w) */
    'rent' => [
        'de' => ['eco' => 'Economy', 'com' => 'Kompakt', 'suv' => 'SUV', 'fam' => 'Familie', 'van' => 'Minibus', 'a' => 'Automatik', 'm' => 'Schaltgetriebe', 'similar' => 'oder ähnlich, je nach Verfügbarkeit', 'days' => 'Tag(e)', 'back' => 'Rückgabe', 'seat' => 'Babysitze', 'ins' => 'Versicherung', 'insv' => 'Vollkasko, Selbstbeteiligung %s €', 'km' => 'Kilometer', 'kmv' => 'Unbegrenzt', 'drv' => 'Fahrer', 'drvv' => 'Mindestens %1$s Jahre alt, Führerschein seit über %2$s Jahren', 'docl' => 'Bitte mitbringen', 'docs' => 'Führerschein und Ausweis'],
        'ru' => ['eco' => 'Эконом', 'com' => 'Компакт', 'suv' => 'Внедорожник', 'fam' => 'Семейный', 'van' => 'Минивэн', 'a' => 'автомат', 'm' => 'механика', 'similar' => 'или аналогичный, при наличии', 'days' => 'дн.', 'back' => 'Возврат', 'seat' => 'Детские кресла', 'ins' => 'Страховка', 'insv' => 'Полная, франшиза %s €', 'km' => 'Пробег', 'kmv' => 'Без ограничений', 'drv' => 'Водитель', 'drvv' => 'От %1$s лет, стаж более %2$s лет', 'docl' => 'Возьмите с собой', 'docs' => 'Водительские права и документ'],
        'zh' => ['eco' => '经济型', 'com' => '紧凑型', 'suv' => 'SUV', 'fam' => '家庭型', 'van' => '小巴', 'a' => '自动挡', 'm' => '手动挡', 'similar' => '或同级车型，视供应情况而定', 'days' => '天', 'back' => '还车', 'seat' => '婴儿座椅', 'ins' => '保险', 'insv' => '全险，免赔额 %s 欧元', 'km' => '里程', 'kmv' => '不限', 'drv' => '驾驶人', 'drvv' => '年满 %1$s 岁，驾龄 %2$s 年以上', 'docl' => '请携带', 'docs' => '驾照和身份证件'],
        'ja' => ['eco' => 'エコノミー', 'com' => 'コンパクト', 'suv' => 'SUV', 'fam' => 'ファミリー', 'van' => 'ミニバス', 'a' => 'AT車', 'm' => 'MT車', 'similar' => 'または同等車種（空車状況による）', 'days' => '日', 'back' => '返却', 'seat' => 'ベビーシート', 'ins' => '保険', 'insv' => '車両保険付き、免責額 %s ユーロ', 'km' => '走行距離', 'kmv' => '無制限', 'drv' => '運転者', 'drvv' => '%1$s歳以上、免許取得後%2$s年以上', 'docl' => 'お持ちいただくもの', 'docs' => '運転免許証と身分証明書'],
        'ko' => ['eco' => '이코노미', 'com' => '콤팩트', 'suv' => 'SUV', 'fam' => '패밀리', 'van' => '미니버스', 'a' => '자동 변속', 'm' => '수동 변속', 'similar' => '또는 동급 차량(이용 가능 여부에 따름)', 'days' => '일', 'back' => '반납', 'seat' => '유아 시트', 'ins' => '보험', 'insv' => '종합 보험, 자기부담금 %s유로', 'km' => '주행거리', 'kmv' => '무제한', 'drv' => '운전자', 'drvv' => '만 %1$s세 이상, 면허 취득 %2$s년 이상', 'docl' => '지참 서류', 'docs' => '운전면허증과 신분증'],
    ],
    /* duración del chófer privado (chauf.php: chauf_dur_label) */
    'chauf_dur' => [
        'de' => ['d2' => 'bis 2 Std.', 'd5' => '4 bis 5 Std.', 'd8' => '7 bis 8 Std.', 'd12' => 'bis 12 Std.'],
        'ru' => ['d2' => 'до 2 ч', 'd5' => '4–5 ч', 'd8' => '7–8 ч', 'd12' => 'до 12 ч'],
        'zh' => ['d2' => '最长 2 小时', 'd5' => '4 至 5 小时', 'd8' => '7 至 8 小时', 'd12' => '最长 12 小时'],
        'ja' => ['d2' => '2時間まで', 'd5' => '4〜5時間', 'd8' => '7〜8時間', 'd12' => '12時間まで'],
        'ko' => ['d2' => '최대 2시간', 'd5' => '4~5시간', 'd8' => '7~8시간', 'd12' => '최대 12시간'],
    ],
    ];
    return $T[$table] ?? [];
}
/** Fecha larga en un idioma nuevo: «Samstag, 19. Dezember 2026», «2026年12月19日 星期六». */
function langx_date(string $lang, int $y, int $mo, int $day, int $w): string {
    $M = langx('months')[$lang][$mo - 1]; $W = langx('weekdays')[$lang][$w];
    return match ($lang) {
        'de' => "$W, $day. $M $y", 'ru' => "$W, $day $M $y г.", 'zh' => "{$y}年{$mo}月{$day}日 $W", 'ja' => "{$y}年{$mo}月{$day}日（{$W}）", 'ko' => "{$y}년 {$mo}월 {$day}일 $W", default => "$y-$mo-$day" };
}
