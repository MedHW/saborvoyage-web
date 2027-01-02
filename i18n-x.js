/* Règles communes au chinois, au japonais, au coréen, au russe et à l'allemand : les textes avec des nombres, des prix,
   des dates ou des noms de lieux. Même principe que les règles de i18n-dict.js : expression régulière sur le texte français,
   puis une fonction qui renvoie la phrase dans la langue affichée. Les phrases fixes sont dans i18n-zh.js, i18n-ja.js, etc.
   Une règle absente d'ici retombe sur l'anglais. */
(()=>{if(!window.I18N||!I18N.X)return;const {ruleX,t}=I18N,i=['zh','ja','ko','ru','de'].indexOf(I18N.L);if(i<0)return;
/* p(zh, ja, ko, ru, de) : la version de la langue affichée */
const p=(...a)=>a[i];
/* pluriels : russe (1 / 2-4 / 5+) et allemand (1 / plusieurs) */
const ru=(n,a,b,c)=>{n=Math.abs(+n)%100;const d=n%10;return n>10&&n<20?c:d===1?a:d>=2&&d<=4?b:c};
const de=(n,a,b)=>+n===1?a:b;
const dot=m=>m[0].endsWith('.')?p('。','。','.','.','.'):'';
const city=s=>s.replace(/Marrakech|Casablanca|Rabat|Fès|Tanger|Agadir|Essaouira|Ouarzazate|Tétouan|Meknès|Chefchaouen|Errachidia|Taghazout|Mohammedia/g,x=>t(x));
const iata=x=>x?' ('+x+')':'';
/* « 30 min », « 2 h » */
const dur=x=>x.replace('min',p('分钟','分','분','мин','Min.')).replace(/\bh\b/,p('小时','時間','시간','ч','Std.'));
const range=x=>x.replace(' à ',p('–','〜','~','–','–'));
const R=(re,f)=>ruleX(re,f);

/* location de voitures */
R(/^(\d+) jours?$/,m=>p(m[1]+' 天',m[1]+'日間',m[1]+'일',m[1]+' '+ru(m[1],'день','дня','дней'),m[1]+' '+de(m[1],'Tag','Tage')));
R(/^(Jusqu'à )?(\d+) places$/,m=>{const n=m[2],u=m[1];return p((u?'最多 ':'')+n+' 座',(u?'最大':'')+n+'人乗り',(u?'최대 ':'')+n+'인승',(u?'До ':'')+n+' мест',(u?'Bis zu ':'')+n+' Plätze')});
R(/^Facturation par tranche de 24 heures, (\d+) min offertes au retour\.$/,m=>p('按每 24 小时计费，还车可宽限 '+m[1]+' 分钟。','24時間単位の料金、返却時に'+m[1]+'分の猶予があります。','24시간 단위 요금, 반납 시 '+m[1]+'분 유예.','Оплата за каждые 24 часа, при возврате '+m[1]+' мин бесплатно.','Berechnung je 24 Stunden, '+m[1]+' Min. Kulanz bei der Rückgabe.'));
R(/^Franchise de (.+)$/,m=>p('自付额 ','免責額 ','자기부담금 ','Франшиза ','Selbstbeteiligung ')+m[1]);
R(/^Gratuits, (\d+) au maximum$/,m=>p('免费，最多 '+m[1]+' 个','無料、最大'+m[1]+'台','무료, 최대 '+m[1]+'개','Бесплатно, не более '+m[1],'Kostenlos, höchstens '+m[1]));
R(/^J'ai (\d+) ans ou plus et mon permis a plus de (\d+) ans\.$/,m=>p('我已年满 '+m[1]+' 岁，且持驾照超过 '+m[2]+' 年。','私は'+m[1]+'歳以上で、免許取得から'+m[2]+'年以上経っています。','만 '+m[1]+'세 이상이며 면허 취득 후 '+m[2]+'년이 지났습니다.','Мне не менее '+m[1]+' лет, стаж вождения больше '+m[2]+' '+ru(m[2],'года','лет','лет')+'.','Ich bin mindestens '+m[1]+' Jahre alt und besitze den Führerschein seit mehr als '+m[2]+' '+de(m[2],'Jahr','Jahren')+'.'));
R(/^La voiture se réserve au moins (\d+) h à l'avance\. Pour un départ plus proche, écrivez-nous sur WhatsApp\.$/,m=>p('车辆须至少提前 '+m[1]+' 小时预订。如需更早取车，请通过 WhatsApp 联系我们。','お車は'+m[1]+'時間前までにご予約ください。お急ぎの場合はWhatsAppでご連絡ください。','차량은 최소 '+m[1]+'시간 전에 예약해야 합니다. 더 빠른 인수는 WhatsApp으로 문의해 주세요.','Машину бронируют минимум за '+m[1]+' ч. Если нужно раньше, напишите нам в WhatsApp.','Bitte mindestens '+m[1]+' Std. im Voraus buchen. Für eine frühere Abholung schreiben Sie uns auf WhatsApp.'));
R(/^Location de (\d+) jours minimum\.$/,m=>p('最少租 '+m[1]+' 天。','最短'+m[1]+'日からのご利用です。','최소 대여 기간은 '+m[1]+'일입니다.','Минимальный срок аренды: '+m[1]+' '+ru(m[1],'день','дня','дней')+'.','Mindestmietdauer: '+m[1]+' '+de(m[1],'Tag','Tage')+'.'));
R(/^Location de (\d+) jours maximum en ligne\. Écrivez-nous sur WhatsApp\.$/,m=>p('在线最多可租 '+m[1]+' 天。请通过 WhatsApp 联系我们。','オンラインでは最長'+m[1]+'日までです。WhatsAppでご連絡ください。','온라인 대여는 최대 '+m[1]+'일입니다. WhatsApp으로 문의해 주세요.','Онлайн можно арендовать максимум на '+m[1]+' '+ru(m[1],'день','дня','дней')+'. Напишите нам в WhatsApp.','Online höchstens '+m[1]+' '+de(m[1],'Tag','Tage')+'. Schreiben Sie uns auf WhatsApp.'));
R(/^(\d+) sièges bébé au maximum\.$/,m=>p('最多 '+m[1]+' 个儿童座椅。','ベビーシートは最大'+m[1]+'台です。','유아용 카시트는 최대 '+m[1]+'개입니다.','Не более '+m[1]+' детских кресел.','Höchstens '+m[1]+' Kindersitze.'));

/* page Équipe */
R(/^(\d+) ans$/,m=>p(m[1]+' 岁',m[1]+'歳',m[1]+'세',m[1]+' '+ru(m[1],'год','года','лет'),m[1]+' Jahre'));

/* lieux : aéroports, gares, centre-ville */
R(/^Aéroport (.+?)(?: \(([A-Z]{3})\))?$/,m=>{const c=city(m[1]);return p(c+'机场',c+'空港',c+' 공항','Аэропорт '+c,'Flughafen '+c)+iata(m[2])});
R(/^Gare de (.+?)(?: \(ONCF\))?$/,m=>{const c=city(m[1]);return p(c+'火车站',c+'駅',c+' 기차역','Вокзал '+c,'Bahnhof '+c)+(/ONCF/.test(m[0])?' (ONCF)':'')});
R(/^Gare (.+)$/,m=>{const c=city(m[1]);return p(c+'火车站',c+'駅',c+' 기차역','Вокзал '+c,'Bahnhof '+c)});
R(/^(.+) centre-ville$/,m=>{const c=city(m[1]);return p(c+'市中心',c+' 中心部',c+' 시내 중심',c+', центр города',c+' Stadtzentrum')});
R(/^Autre adresse à (.+)$/,m=>{const c=city(m[1]);return p(c+'的其他地址',c+'のその他の住所',c+'의 다른 주소','Другой адрес: '+c,'Andere Adresse in '+c)});
R(/^Lieux fréquents à (.+)$/,m=>{const c=city(m[1]);return p(c+'的热门地点',c+'の人気の場所',c+'의 인기 장소','Популярные места: '+c,'Beliebte Orte in '+c)});

/* excursions, photos, logements */
R(/^De (\d+) à (\d+) personnes\.?$/,m=>p(m[1]+' 至 '+m[2]+' 人',m[1]+'〜'+m[2]+'名',m[1]+'~'+m[2]+'인','От '+m[1]+' до '+m[2]+' человек',m[1]+' bis '+m[2]+' Personen')+dot(m));
R(/^Jusqu'à (\d+) personnes\.?$/,m=>p('最多 '+m[1]+' 人','最大'+m[1]+'名','최대 '+m[1]+'인','До '+m[1]+' человек','Bis zu '+m[1]+' Personen')+dot(m));
R(/^Minimum (\d+) personnes\.?$/,m=>p('至少 '+m[1]+' 人','最少'+m[1]+'名','최소 '+m[1]+'인','Минимум '+m[1]+' '+ru(m[1],'человек','человека','человек'),'Mindestens '+m[1]+' Personen')+dot(m));
R(/^(Prix )?pour 1 (?:à (\d+) personnes|personne)$/,m=>{const n=m[2],c=!!m[1];return n?p('1 至 '+n+' 人'+(c?'价格':''),'1〜'+n+'名'+(c?'の料金':''),'1~'+n+'인'+(c?' 요금':''),(c?'Цена за ':'за ')+'1–'+n+' человек',(c?'Preis für ':'für ')+'1 bis '+n+' Personen'):p('1 人'+(c?'价格':''),'1名'+(c?'の料金':''),'1인'+(c?' 요금':''),(c?'Цена за ':'за ')+'1 человека',(c?'Preis für ':'für ')+'1 Person')});
R(/^(Prix )?pour (\d+) personnes$/,m=>{const n=m[2],c=!!m[1];return p(n+' 人'+(c?'价格':''),n+'名'+(c?'の料金':''),n+'인'+(c?' 요금':''),(c?'Цена за ':'за ')+n+' человек',(c?'Preis für ':'für ')+n+' Personen')});
R(/^Plus que (\d+) places ce jour-là\.$/,m=>p('当天仅剩 '+m[1]+' 个名额。','この日は残り'+m[1]+'席です。','해당 날짜에 '+m[1]+'자리 남았습니다.','На этот день осталось '+m[1]+' '+ru(m[1],'место','места','мест')+'.','Nur noch '+m[1]+' Plätze an diesem Tag.'));
R(/^Il reste environ (\d+) % des places ce jour-là\.$/,m=>p('当天约剩 '+m[1]+'% 的名额。','この日の空席は残り約'+m[1]+'%です。','해당 날짜에 약 '+m[1]+'%의 자리가 남았습니다.','На этот день осталось около '+m[1]+' % мест.','Noch etwa '+m[1]+' % der Plätze an diesem Tag.'));
R(/^Certains jours dès (.+) : ouvrez le calendrier\.$/,m=>p('部分日期 '+m[1]+' 起：请打开日历查看。','日によっては'+m[1]+'から。カレンダーでご確認ください。','일부 날짜는 '+m[1]+'부터: 달력을 열어 보세요.','В некоторые дни от '+m[1]+': откройте календарь.','An manchen Tagen ab '+m[1]+': Kalender öffnen.'));
R(/^(.+) par voyageur supplémentaire$/,m=>p('每增加一位旅客 '+m[1],'追加1名につき '+m[1],'추가 1인당 '+m[1],m[1]+' за каждого дополнительного путешественника',m[1]+' pro weitere Person'));
R(/^Jusqu'au (\d{2})\/(\d{2})\/(\d{4})$/,m=>p('截至 '+m[3]+'/'+m[2]+'/'+m[1],m[3]+'/'+m[2]+'/'+m[1]+' まで',m[3]+'.'+m[2]+'.'+m[1]+' 까지','До '+m[1]+'.'+m[2]+'.'+m[3],'Bis '+m[1]+'.'+m[2]+'.'+m[3]));
R(/^(\d+) à (\d+) h$/,m=>m[1]+'–'+m[2]+' h');
R(/^(\d+) avis · Booking\.com$/,m=>p(m[1]+' 条评价',m[1]+'件のクチコミ','후기 '+m[1]+'개',m[1]+' '+ru(m[1],'отзыв','отзыва','отзывов'),m[1]+' '+de(m[1],'Bewertung','Bewertungen'))+' · Booking.com');
R(/^(\d+) photos?$/,m=>p(m[1]+' 张照片','写真'+m[1]+'枚','사진 '+m[1]+'장',m[1]+' фото',m[1]+' '+de(m[1],'Foto','Fotos')));
R(/^Voir les (\d+) photos$/,m=>p('查看全部 '+m[1]+' 张照片','写真'+m[1]+'枚をすべて見る','사진 '+m[1]+'장 모두 보기','Смотреть все '+m[1]+' фото','Alle '+m[1]+' Fotos ansehen'));
R(/^Photo (\d+)$/,m=>p('照片 '+m[1],'写真 '+m[1],'사진 '+m[1],'Фото '+m[1],'Foto '+m[1]));
R(/^Photo (\d+) de (.+)$/,(m,t)=>p(t(m[2])+' · 照片 '+m[1],t(m[2])+' · 写真 '+m[1],t(m[2])+' · 사진 '+m[1],t(m[2])+' · фото '+m[1],t(m[2])+' · Foto '+m[1]));
R(/^Étape (\d+)$/,m=>p('第 '+m[1]+' 步','ステップ '+m[1],m[1]+'단계','Шаг '+m[1],'Schritt '+m[1]));
R(/^Étape (\d+) sur (\d+)$/,m=>p('第 '+m[1]+' 步，共 '+m[2]+' 步','ステップ '+m[1]+' / '+m[2],m[2]+'단계 중 '+m[1]+'단계','Шаг '+m[1]+' из '+m[2],'Schritt '+m[1]+' von '+m[2]));
R(/^(\d+) appartements et villas, photos réelles\.$/,m=>p(m[1]+' 套公寓与别墅，实拍照片。','アパートメントとヴィラ '+m[1]+'件、すべて実際の写真。','아파트와 빌라 '+m[1]+'곳, 실제 사진.',m[1]+' '+ru(m[1],'вариант','варианта','вариантов')+' апартаментов и вилл, настоящие фото.',m[1]+' Apartments und Villen, echte Fotos.'));
R(/^(\d+) résidences?, (\d+) logements?, photos réelles\.$/,m=>p(m[1]+' 处住宅，'+m[2]+' 套住宿，实拍照片。','レジデンス '+m[1]+'棟、宿泊先 '+m[2]+'件、すべて実際の写真。','레지던스 '+m[1]+'곳, 숙소 '+m[2]+'곳, 실제 사진.',m[1]+' '+ru(m[1],'резиденция','резиденции','резиденций')+', '+m[2]+' '+ru(m[2],'вариант','варианта','вариантов')+' жилья, настоящие фото.',m[1]+' '+de(m[1],'Residenz','Residenzen')+', '+m[2]+' '+de(m[2],'Unterkunft','Unterkünfte')+', echte Fotos.'));
R(/^(\d+) logements?$/,m=>p(m[1]+' 套住宿','宿泊先 '+m[1]+'件','숙소 '+m[1]+'곳',m[1]+' '+ru(m[1],'вариант','варианта','вариантов'),m[1]+' '+de(m[1],'Unterkunft','Unterkünfte')));
R(/^(≈?\s*[^/]*\d[^/]*?) \/ nuit$/,m=>m[1]+p(' / 晚',' / 泊',' / 박',' / ночь',' / Nacht'));
R(/^(≈?\s*[^/]*\d[^/]*?) \/ personne$/,m=>m[1]+p(' / 人',' / 名',' / 인',' / чел.',' / Person'));
R(/^dès (.+) \/ nuit$/,m=>p(m[1]+' 起 / 晚',m[1]+'〜 / 泊',m[1]+'부터 / 박','от '+m[1]+' / ночь','ab '+m[1]+' / Nacht'));
R(/^(\d+) (?:pl\.|places)$/,m=>p(m[1]+' 座',m[1]+'席',m[1]+'석',m[1]+' '+ru(m[1],'место','места','мест'),m[1]+' '+de(m[1],'Platz','Plätze')));
R(/^(\d+) valises?$/,m=>p(m[1]+' 件行李','スーツケース '+m[1]+'個','캐리어 '+m[1]+'개',m[1]+' '+ru(m[1],'чемодан','чемодана','чемоданов'),m[1]+' Koffer'));
R(/^(\d+) siège(s?) enfant$/,m=>p(m[1]+' 个儿童座椅','チャイルドシート '+m[1]+'台','카시트 '+m[1]+'개',m[1]+' '+ru(m[1],'детское кресло','детских кресла','детских кресел'),m[1]+' '+de(m[1],'Kindersitz','Kindersitze')));
R(/^(\d+ à \d+ h|\d+(?: ?h(?: \d+)?)?) · départ de (.+?) · prise en charge à votre hôtel$/,m=>{const c=city(m[2]);return m[1].replace(/(\d)h/,'$1 h').replace(' à ','–')+' · '+p(c+'出发 · 酒店接您',c+'発 · ホテルまでお迎え',c+' 출발 · 호텔 픽업','выезд из: '+c+' · забираем из отеля','ab '+c+' · Abholung am Hotel')});
R(/^(\d+) km inclus$/,m=>p('含 '+m[1]+' 公里',m[1]+' km 込み',m[1]+'km 포함',m[1]+' км включено',m[1]+' km inklusive'));

/* transferts : recherche, prix, paiement */
R(/^Aller simple pour (\d+) passagers?$/,m=>p('单程，'+m[1]+' 位乘客','片道、'+m[1]+'名','편도, 승객 '+m[1]+'명','В одну сторону, '+m[1]+' '+ru(m[1],'пассажир','пассажира','пассажиров'),'Einfache Fahrt für '+m[1]+' '+de(m[1],'Fahrgast','Fahrgäste')));
R(/^Aller-retour pour (\d+) passagers?$/,m=>p('往返，'+m[1]+' 位乘客','往復、'+m[1]+'名','왕복, 승객 '+m[1]+'명','Туда и обратно, '+m[1]+' '+ru(m[1],'пассажир','пассажира','пассажиров'),'Hin und zurück für '+m[1]+' '+de(m[1],'Fahrgast','Fahrgäste')));
R(/^De (.+) à (.+)$/,(m,t)=>p('从 '+t(m[1])+' 到 '+t(m[2]),t(m[1])+' から '+t(m[2])+' へ',t(m[1])+'에서 '+t(m[2])+'까지',t(m[1])+' → '+t(m[2]),'Von '+t(m[1])+' nach '+t(m[2])));
R(/^Environ (.+)$/,m=>p('约 '+m[1],'約 '+m[1],'약 '+m[1],'Около '+m[1],'Etwa '+m[1]));
R(/^Payer (.+) par carte$/,m=>p('银行卡支付 '+m[1],'カードで '+m[1]+' を支払う','카드로 '+m[1]+' 결제','Оплатить '+m[1]+' картой',m[1]+' mit Karte zahlen'));
R(/^(.+) par carte$/,m=>p(m[1]+'，银行卡支付',m[1]+'（カード払い）',m[1]+' (카드 결제)',m[1]+' картой',m[1]+' mit Karte'));
R(/^Réserver et payer (.+)$/,m=>p('预订并支付 '+m[1],'予約して '+m[1]+' を支払う','예약하고 '+m[1]+' 결제','Забронировать и оплатить '+m[1],'Buchen und '+m[1]+' zahlen'));
R(/^(.+) maintenant, (.+) au chauffeur$/,m=>p('现在付 '+m[1]+'，'+m[2]+' 付给司机','今 '+m[1]+'、ドライバーへ '+m[2],'지금 '+m[1]+', 기사에게 '+m[2],m[1]+' сейчас, '+m[2]+' водителю',m[1]+' jetzt, '+m[2]+' an den Fahrer'));
R(/^(.+) maintenant, (.+) sur place$/,m=>p('现在付 '+m[1]+'，'+m[2]+' 到场支付','今 '+m[1]+'、現地で '+m[2],'지금 '+m[1]+', 현장에서 '+m[2],m[1]+' сейчас, '+m[2]+' на месте',m[1]+' jetzt, '+m[2]+' vor Ort'));
R(/^\. Payé en ligne : (.+?)(?:, reste (.+) à régler au chauffeur)?\.$/,m=>p('。已在线支付：'+m[1]+(m[2]?'，余款 '+m[2]+' 付给司机':'')+'。','。オンラインでお支払い済み：'+m[1]+(m[2]?'、残額 '+m[2]+' はドライバーへ':'')+'。','. 온라인 결제 완료: '+m[1]+(m[2]?', 잔액 '+m[2]+'은(는) 기사에게 결제':'')+'.','. Оплачено онлайн: '+m[1]+(m[2]?', остаток '+m[2]+' оплачивается водителю':'')+'.','. Online bezahlt: '+m[1]+(m[2]?', Restbetrag '+m[2]+' an den Fahrer':'')+'.'));
R(/^Le bon de réservation part à (.+) et sur WhatsApp, avec le nom et le numéro du chauffeur la veille du trajet\.$/,m=>p('预订凭证将发送至 '+m[1]+' 和 WhatsApp，出行前一天附上司机的姓名与电话。','予約確認書は '+m[1]+' と WhatsApp に届きます。ご利用前日に、ドライバーの名前と電話番号をお知らせします。','예약 바우처는 '+m[1]+' 및 WhatsApp으로 전송되며, 이용 전날 기사 이름과 연락처를 알려 드립니다.','Ваучер придёт на '+m[1]+' и в WhatsApp, а накануне поездки вы получите имя и номер водителя.','Der Buchungsbeleg geht an '+m[1]+' und per WhatsApp, am Vortag der Fahrt mit Name und Nummer des Fahrers.'));
R(/^Ce logement est déjà réservé du (.+) au (.+)\. Choisissez d'autres dates ou un autre appartement\.$/,m=>p('此住宿在 '+m[1]+' 至 '+m[2]+' 期间已被预订。请选择其他日期或其他公寓。','この宿泊先は '+m[1]+' から '+m[2]+' まで予約済みです。別の日程または別のアパートメントをお選びください。','이 숙소는 '+m[1]+'부터 '+m[2]+'까지 이미 예약되어 있습니다. 다른 날짜나 다른 아파트를 선택해 주세요.','Это жильё уже забронировано с '+m[1]+' по '+m[2]+'. Выберите другие даты или другие апартаменты.','Diese Unterkunft ist vom '+m[1]+' bis '+m[2]+' bereits gebucht. Wählen Sie andere Daten oder ein anderes Apartment.'));
R(/^(.+) × (\d+) nuits?$/,m=>m[1]+' × '+p(m[2]+' 晚',m[2]+'泊',m[2]+'박',m[2]+' '+ru(m[2],'ночь','ночи','ночей'),m[2]+' '+de(m[2],'Nacht','Nächte')));
R(/^(.+) × (\d+) personnes?$/,m=>m[1]+' × '+p(m[2]+' 人',m[2]+'名',m[2]+'인',m[2]+' чел.',m[2]+' '+de(m[2],'Person','Personen')));
R(/^Cette sortie se réserve à partir de (\d+) personnes\.$/,m=>p('此行程 '+m[1]+' 人起订。','このツアーは'+m[1]+'名からご予約いただけます。','이 투어는 '+m[1]+'인부터 예약할 수 있습니다.','Эта поездка бронируется от '+m[1]+' человек.','Dieser Ausflug ist ab '+m[1]+' Personen buchbar.'));
R(/^Cette activité accepte (\d+) personnes au maximum\.$/,m=>p('此体验最多接待 '+m[1]+' 人。','このアクティビティは最大'+m[1]+'名までです。','이 액티비티는 최대 '+m[1]+'인까지 가능합니다.','Не более '+m[1]+' человек.','Dieses Erlebnis ist für höchstens '+m[1]+' Personen.'));
R(/^Code appliqué : −(.+)$/,m=>p('优惠码已使用：−','コードを適用しました：−','코드 적용: −','Код применён: −','Code angewendet: −')+m[1]);
R(/^Mode essai : réservation de test, sans paiement\.$/,()=>p('测试模式：测试预订，无需支付。','テストモード：テスト予約、お支払いなし。','테스트 모드: 테스트 예약, 결제 없음.','Тестовый режим: пробная бронь без оплаты.','Testmodus: Testbuchung ohne Zahlung.'));
R(/^Le prix a changé : le nouveau total est (.+)\. Rechargez la page pour le voir\.$/,m=>p('价格已变动：新的合计为 '+m[1]+'。请刷新页面查看。','料金が変更されました。新しい合計は '+m[1]+' です。ページを再読み込みしてご確認ください。','요금이 변경되었습니다. 새 합계는 '+m[1]+'입니다. 페이지를 새로 고쳐 확인해 주세요.','Цена изменилась: новая сумма '+m[1]+'. Обновите страницу, чтобы увидеть её.','Der Preis hat sich geändert: Der neue Gesamtbetrag ist '+m[1]+'. Laden Sie die Seite neu, um ihn zu sehen.'));
R(/^Réservation en ligne possible au moins (\d+ (?:min|h)) avant la prise en charge\. Pour un départ plus proche, écrivez-nous sur WhatsApp\.$/,m=>{const d=dur(m[1]);return p('在线预订须至少提前 '+d+'。如需更早出发，请通过 WhatsApp 联系我们。','オンライン予約は、お迎えの'+d+'前まで可能です。お急ぎの場合は WhatsApp でご連絡ください。','온라인 예약은 픽업 '+d+' 전까지 가능합니다. 더 빠른 출발은 WhatsApp으로 문의해 주세요.','Онлайн-бронирование возможно не позднее чем за '+d+' до подачи. Если нужно раньше, напишите нам в WhatsApp.','Online-Buchung ist bis mindestens '+d+' vor der Abholung möglich. Für eine frühere Abfahrt schreiben Sie uns per WhatsApp.')});
R(/^Réservation au moins (\d+ (?:min|h)) à l'avance pour l'aéroport de Marrakech, (\d+ (?:min|h)) pour Marrakech, (\d+ (?:min|h)) pour les trajets hors de Marrakech \(à partir de (\d+) km\)\.$/,m=>{const a=dur(m[1]),b=dur(m[2]),c=dur(m[3]);return p('马拉喀什机场须至少提前 '+a+' 预订，马拉喀什市内 '+b+'，马拉喀什以外的行程（'+m[4]+' 公里起）'+c+'。','マラケシュ空港は'+a+'前まで、マラケシュ市内は'+b+'前まで、マラケシュ外（'+m[4]+' km 以上）は'+c+'前までにご予約ください。','마라케시 공항은 '+a+' 전, 마라케시 시내는 '+b+' 전, 마라케시 외 지역('+m[4]+'km 이상)은 '+c+' 전까지 예약해 주세요.','Бронируйте не позднее чем за '+a+' для аэропорта Марракеша, за '+b+' для Марракеша, за '+c+' для поездок за пределы Марракеша (от '+m[4]+' км).','Buchung mindestens '+a+' im Voraus für den Flughafen Marrakesch, '+b+' für Marrakesch, '+c+' für Fahrten außerhalb von Marrakesch (ab '+m[4]+' km).')});
R(/^(\d+) km × (.+) par km, tout compris$/,m=>p(m[1]+' 公里 × 每公里 '+m[2]+'，全部包含',m[1]+' km × 1 km あたり '+m[2]+'、すべて込み',m[1]+'km × km당 '+m[2]+', 모두 포함',m[1]+' км × '+m[2]+' за км, всё включено',m[1]+' km × '+m[2]+' pro km, alles inklusive'));
R(/^Le chauffeur se réserve au moins (\d+) h à l'avance\. Le plus tôt possible : (\d\d)\/(\d\d) à (.+)\.$/,m=>p('司机须至少提前 '+m[1]+' 小时预订。最早可订：'+m[3]+'/'+m[2]+' '+m[4]+'。','ドライバーは'+m[1]+'時間前までにご予約ください。最短：'+m[3]+'/'+m[2]+' '+m[4]+'。','기사는 최소 '+m[1]+'시간 전에 예약해야 합니다. 가장 빠른 시간: '+m[3]+'/'+m[2]+' '+m[4]+'.','Водителя нужно бронировать не позднее чем за '+m[1]+' ч. Самое раннее: '+m[2]+'.'+m[3]+' в '+m[4]+'.','Der Fahrer ist mindestens '+m[1]+' Std. im Voraus zu buchen. Frühestens: '+m[2]+'.'+m[3]+'. um '+m[4]+' Uhr.'));
R(/^Réservation en ligne possible (\d+) h avant la prise en charge\. Pour un départ plus proche, écrivez-nous sur WhatsApp\.$/,m=>p('在线预订须提前 '+m[1]+' 小时。如需更早出发，请通过 WhatsApp 联系我们。','オンライン予約は、お迎えの'+m[1]+'時間前まで可能です。お急ぎの場合は WhatsApp でご連絡ください。','온라인 예약은 픽업 '+m[1]+'시간 전까지 가능합니다. 더 빠른 출발은 WhatsApp으로 문의해 주세요.','Онлайн-бронирование возможно не позднее чем за '+m[1]+' ч до подачи. Если нужно раньше, напишите нам в WhatsApp.','Online-Buchung ist bis '+m[1]+' Std. vor der Abholung möglich. Für eine frühere Abfahrt schreiben Sie uns per WhatsApp.'));

/* téléphone, contact, mentions */
R(/^(\d+(?: à \d+)?) chiffres pour ce pays$/,m=>{const n=range(m[1]);return p('该国号码为 '+n+' 位','この国の番号は'+n+'桁です','이 국가는 '+n+'자리입니다',n+' цифр для этой страны',n+' Ziffern für dieses Land')});
R(/^Numéro de téléphone incomplet : (\d+(?: à \d+)?) chiffres attendus\.$/,m=>{const n=range(m[1]);return p('电话号码不完整：应为 '+n+' 位。','電話番号が不完全です。'+n+'桁が必要です。','전화번호가 완전하지 않습니다. '+n+'자리가 필요합니다.','Номер телефона неполный: нужно '+n+' цифр.','Telefonnummer unvollständig: '+n+' Ziffern erwartet.')});
R(/^Appeler (.+)$/,m=>p('拨打 '+m[1],m[1]+' に電話する',m[1]+'에 전화하기','Позвонить '+m[1],m[1]+' anrufen'));
R(/^Indicatif du pays : (.+)$/,m=>p('国家区号：','国番号：','국가 번호: ','Код страны: ','Ländervorwahl: ')+m[1]);
R(/^Annulez avec votre lien : le remboursement part sur la carte utilisée pour le paiement, sous 14 jours\. Une question \? Écrivez à (.+) avec votre numéro de réservation\.$/,m=>p('通过您的链接取消：退款将在 14 天内退回至付款所用的银行卡。有疑问？请附上预订编号，写信至 '+m[1]+'。','お手元のリンクからキャンセルできます。返金は14日以内に、お支払いに使用したカードへ行われます。ご質問は、予約番号を添えて '+m[1]+' までご連絡ください。','보내 드린 링크로 취소하세요. 환불은 14일 이내에 결제에 사용한 카드로 처리됩니다. 문의는 예약 번호와 함께 '+m[1]+'(으)로 보내 주세요.','Отмените по вашей ссылке: деньги вернутся на карту, которой вы платили, в течение 14 дней. Есть вопрос? Напишите на '+m[1]+' и укажите номер брони.','Stornieren Sie über Ihren Link: Die Erstattung geht binnen 14 Tagen auf die verwendete Karte. Eine Frage? Schreiben Sie an '+m[1]+' und nennen Sie Ihre Buchungsnummer.'));
R(/^(Éditeur du site|Adresse|Téléphone|E-mail|Registre du commerce|ICE|Licence d'agence de tourisme et de transport|Déclaration CNDP|Raison sociale) : (.+)$/,(m,t)=>t(m[1])+p('：','：',': ',': ',': ')+m[2]);

/* lits : « Chambre 1: 1 grand lit double Salon : 2 canapés-lits » */
const BEDS=[
 [/très grand lit double/g,'特大双人床','キングサイズベッド','킹사이즈 침대','очень большая двуспальная кровать','Kingsize-Bett'],
 [/grand lit double/g,'大号双人床','クイーンサイズベッド','퀸사이즈 침대','большая двуспальная кровать','Queensize-Bett'],
 [/lit double/g,'双人床','ダブルベッド','더블 침대','двуспальная кровать','Doppelbett'],
 [/lits simples/g,'单人床','シングルベッド','싱글 침대','односпальные кровати','Einzelbetten'],
 [/lit simple/g,'单人床','シングルベッド','싱글 침대','односпальная кровать','Einzelbett'],
 [/lits superposés/g,'双层床','二段ベッド','이층 침대','двухъярусные кровати','Etagenbetten'],
 [/lit superposé/g,'双层床','二段ベッド','이층 침대','двухъярусная кровать','Etagenbett'],
 [/canapés-lits/g,'沙发床','ソファベッド','소파베드','дивана-кровати','Schlafsofas'],
 [/canapé-lit/g,'沙发床','ソファベッド','소파베드','диван-кровать','Schlafsofa'],
 [/Lits confortables/g,'舒适的床','快適なベッド','편안한 침대','Удобные кровати','Bequeme Betten'],
 [/\s*:\s*/g,'：','：',': ',': ',': '],
 [/Chambre/g,' · 卧室',' · ベッドルーム',' · 침실',' · Спальня',' · Schlafzimmer'],
 [/Salon/g,' · 客厅',' · リビング',' · 거실',' · Гостиная',' · Wohnzimmer'],
 [/ et /g,'、','、',', ',' и ',' und '],
 [/^ · /,'','','','',''],[/\s+·/g,' ·',' ·',' ·',' ·',' ·']];
R(/^(Chambre|Salon)\b.*\blits?\b/,m=>BEDS.reduce((x,r)=>x.replace(r[0],r[1+i]),m.input));
})();
