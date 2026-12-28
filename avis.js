/* Página de opinión (enlace único del correo): /avis/<código>. El servidor decide todo (enlace válido, un solo uso, filtro); aquí solo se muestra y se envía.
   Idioma: el de la reserva (lo devuelve el servidor), o ?l=xx. Textos propios de esta página en los nueve idiomas. */
(()=>{
const API=/^essai\./i.test(location.hostname)?'https://admin-essai.saborvoyage.com':'https://admin.saborvoyage.com';
const m=location.pathname.match(/^\/avis\/([a-f0-9]{32})\/?$/),CODE=m?m[1]:'';
const I={
fr:{t:'Comment c’était, {n} ?',sub:'Votre avis aide les autres voyageurs, et nous aide à progresser.',note:'Votre note',lo:'Décevant',hi:'Exceptionnel',mood:['Décevant','Correct','Très bien','Exceptionnel'],cm:'Un commentaire',opt:'(facultatif)',ph:'Ce que vous avez le plus aimé, en quelques mots…',nm:'Comment afficher votre nom',vc:'Client vérifié',send:'Publier mon avis',fine:'Publié sur notre site avec la mention « réservation vérifiée ». Votre e-mail n’est jamais affiché.',thx:'Merci, {n}',ok:'Votre avis est publié sur notre site.',hold:'Merci. Votre avis sera publié après une courte vérification.',gq:'Souhaitez-vous le partager aussi sur Google ?',gb:'Partager sur Google',done:'Vous avez déjà donné votre avis. Merci !',expired:'Ce lien n’est plus valable. Merci de votre confiance.',invalid:'Ce lien n’est pas valide.',err:'Une erreur est survenue. Réessayez dans un instant.',back:'Retour au site',def:'Merci'},
en:{t:'How was it, {n}?',sub:'Your review helps other travellers, and helps us improve.',note:'Your rating',lo:'Disappointing',hi:'Exceptional',mood:['Disappointing','Fair','Very good','Exceptional'],cm:'A comment',opt:'(optional)',ph:'What you liked most, in a few words…',nm:'How to show your name',vc:'Verified customer',send:'Publish my review',fine:'Published on our website with a “verified booking” mark. Your e-mail is never shown.',thx:'Thank you, {n}',ok:'Your review is now published on our website.',hold:'Thank you. Your review will be published after a short check.',gq:'Would you also like to share it on Google?',gb:'Share on Google',done:'You have already shared your opinion. Thank you!',expired:'This link is no longer valid. Thank you for your trust.',invalid:'This link is not valid.',err:'Something went wrong. Please try again in a moment.',back:'Back to the website',def:'Thank you'},
es:{t:'¿Qué tal fue, {n}?',sub:'Su opinión ayuda a otros viajeros, y a nosotros a mejorar.',note:'Su nota',lo:'Decepcionante',hi:'Excepcional',mood:['Decepcionante','Correcto','Muy bien','Excepcional'],cm:'Un comentario',opt:'(opcional)',ph:'Lo que más le gustó, en pocas palabras…',nm:'Cómo mostrar su nombre',vc:'Cliente verificado',send:'Publicar mi opinión',fine:'Se publica en nuestra web con una marca de reserva verificada. Su correo nunca se muestra.',thx:'Gracias, {n}',ok:'Su opinión ya está publicada en nuestra web.',hold:'Gracias. Su opinión se publicará tras una breve comprobación.',gq:'¿Quiere compartirla también en Google?',gb:'Compartir en Google',done:'Ya ha dado su opinión. ¡Gracias!',expired:'Este enlace ya no es válido. Gracias por su confianza.',invalid:'Este enlace no es válido.',err:'Ha ocurrido un error. Inténtelo de nuevo en un momento.',back:'Volver a la web',def:'Gracias'},
ar:{t:'كيف كانت تجربتكم، {n}؟',sub:'رأيكم يساعد المسافرين الآخرين، ويساعدنا على التقدّم.',note:'تقييمكم',lo:'مخيّب',hi:'استثنائي',mood:['مخيّب','مقبول','جيد جداً','استثنائي'],cm:'تعليق',opt:'(اختياري)',ph:'ما أعجبكم أكثر، في بضع كلمات…',nm:'كيف يظهر اسمكم',vc:'عميل مؤكد',send:'انشروا رأيي',fine:'يُنشر على موقعنا مع علامة «حجز مؤكد». لا يظهر بريدكم الإلكتروني أبداً.',thx:'شكراً، {n}',ok:'تم نشر رأيكم على موقعنا.',hold:'شكراً. سيُنشر رأيكم بعد مراجعة قصيرة.',gq:'هل تودّون مشاركته على Google أيضاً؟',gb:'شاركوه على Google',done:'لقد أبديتم رأيكم من قبل. شكراً!',expired:'هذا الرابط لم يعد صالحاً. شكراً على ثقتكم.',invalid:'هذا الرابط غير صالح.',err:'حدث خطأ. حاولوا مرة أخرى بعد قليل.',back:'العودة إلى الموقع',def:'شكراً'},
de:{t:'Wie war es, {n}?',sub:'Ihre Bewertung hilft anderen Reisenden und uns, besser zu werden.',note:'Ihre Note',lo:'Enttäuschend',hi:'Außergewöhnlich',mood:['Enttäuschend','Ordentlich','Sehr gut','Außergewöhnlich'],cm:'Ein Kommentar',opt:'(optional)',ph:'Was Ihnen am besten gefallen hat, in wenigen Worten…',nm:'Wie soll Ihr Name erscheinen?',vc:'Geprüfter Kunde',send:'Bewertung veröffentlichen',fine:'Wird auf unserer Website mit dem Hinweis „geprüfte Buchung“ veröffentlicht. Ihre E-Mail wird nie angezeigt.',thx:'Danke, {n}',ok:'Ihre Bewertung ist auf unserer Website veröffentlicht.',hold:'Danke. Ihre Bewertung wird nach einer kurzen Prüfung veröffentlicht.',gq:'Möchten Sie sie auch auf Google teilen?',gb:'Auf Google teilen',done:'Sie haben Ihre Meinung bereits abgegeben. Danke!',expired:'Dieser Link ist nicht mehr gültig. Danke für Ihr Vertrauen.',invalid:'Dieser Link ist ungültig.',err:'Es ist ein Fehler aufgetreten. Bitte versuchen Sie es gleich noch einmal.',back:'Zurück zur Website',def:'Danke'},
ru:{t:'Как всё прошло, {n}?',sub:'Ваш отзыв помогает другим путешественникам и нам становиться лучше.',note:'Ваша оценка',lo:'Разочаровало',hi:'Превосходно',mood:['Разочаровало','Неплохо','Очень хорошо','Превосходно'],cm:'Комментарий',opt:'(по желанию)',ph:'Что понравилось больше всего, в нескольких словах…',nm:'Как показать ваше имя',vc:'Проверенный клиент',send:'Опубликовать отзыв',fine:'Публикуется на нашем сайте с отметкой «подтверждённое бронирование». Ваш e-mail не показывается.',thx:'Спасибо, {n}',ok:'Ваш отзыв опубликован на нашем сайте.',hold:'Спасибо. Ваш отзыв будет опубликован после короткой проверки.',gq:'Хотите поделиться им и в Google?',gb:'Поделиться в Google',done:'Вы уже оставили отзыв. Спасибо!',expired:'Эта ссылка больше не действительна. Спасибо за доверие.',invalid:'Эта ссылка недействительна.',err:'Произошла ошибка. Повторите попытку через минуту.',back:'Вернуться на сайт',def:'Спасибо'},
zh:{t:'{n}，体验如何？',sub:'您的评价能帮助其他旅客，也帮助我们做得更好。',note:'您的评分',lo:'失望',hi:'非常出色',mood:['失望','一般','很好','非常出色'],cm:'留言',opt:'（选填）',ph:'最喜欢的地方，简单说几句……',nm:'如何显示您的姓名',vc:'已验证客户',send:'发布我的评价',fine:'将以“已验证预订”标记发布在我们的网站上。您的电子邮箱不会显示。',thx:'谢谢，{n}',ok:'您的评价已发布在我们的网站上。',hold:'谢谢。您的评价将在简单审核后发布。',gq:'是否也想在 Google 上分享？',gb:'在 Google 上分享',done:'您已提交过评价，谢谢！',expired:'此链接已失效。感谢您的信任。',invalid:'此链接无效。',err:'出现错误，请稍后重试。',back:'返回网站',def:'谢谢'},
ja:{t:'{n}さん、いかがでしたか？',sub:'ご感想は、ほかの旅行者の参考になり、私たちの改善にもつながります。',note:'評価',lo:'残念',hi:'素晴らしい',mood:['残念','まずまず','とても良い','素晴らしい'],cm:'コメント',opt:'（任意）',ph:'いちばん良かった点を、ひとことで…',nm:'お名前の表示方法',vc:'確認済みのお客様',send:'投稿する',fine:'「予約確認済み」の表示付きで当サイトに掲載されます。メールアドレスは表示されません。',thx:'ありがとうございます、{n}さん',ok:'ご感想を当サイトに掲載しました。',hold:'ありがとうございます。簡単な確認のあと掲載されます。',gq:'Google にも共有しませんか？',gb:'Google で共有',done:'すでにご投稿いただいています。ありがとうございました。',expired:'このリンクは無効になりました。ご利用ありがとうございました。',invalid:'このリンクは無効です。',err:'エラーが発生しました。しばらくしてからもう一度お試しください。',back:'サイトに戻る',def:'ありがとうございます'},
ko:{t:'{n}님, 어떠셨나요?',sub:'후기는 다른 여행자에게 도움이 되고, 저희가 더 나아지는 데도 큰 힘이 됩니다.',note:'평점',lo:'아쉬웠어요',hi:'최고였어요',mood:['아쉬웠어요','괜찮았어요','아주 좋았어요','최고였어요'],cm:'한마디',opt:'(선택)',ph:'가장 좋았던 점을 짧게 남겨 주세요…',nm:'이름 표시 방법',vc:'확인된 고객',send:'후기 올리기',fine:'‘확인된 예약’ 표시와 함께 저희 사이트에 게시됩니다. 이메일은 표시되지 않습니다.',thx:'감사합니다, {n}님',ok:'후기가 저희 사이트에 게시되었습니다.',hold:'감사합니다. 간단한 확인 후 게시됩니다.',gq:'Google에도 공유하시겠어요?',gb:'Google에 공유',done:'이미 후기를 남겨 주셨습니다. 감사합니다!',expired:'이 링크는 더 이상 유효하지 않습니다. 이용해 주셔서 감사합니다.',invalid:'유효하지 않은 링크입니다.',err:'오류가 발생했습니다. 잠시 후 다시 시도해 주세요.',back:'사이트로 돌아가기',def:'감사합니다'}
};
const LOC={fr:'fr-FR',en:'en-GB',es:'es-ES',ar:'ar-MA-u-nu-latn',de:'de-DE',ru:'ru-RU',zh:'zh-CN',ja:'ja-JP',ko:'ko-KR'};
const $=document.getElementById('app'),esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let L='fr',S=null,score=0;
const tx=k=>(I[L]||I.fr)[k];
const greet=(k,n)=>n?tx(k).replace('{n}','<bdi>'+esc(n)+'</bdi>'):tx(k).replace(/[,，、،]?\s*\{n\}(?:さん|님)?[,，、]?\s*/,'').trim()||tx('def');
function setLang(l){L=I[l]?l:'fr';document.documentElement.lang=L;document.documentElement.dir=L==='ar'?'rtl':'ltr'}
function msg(k,tick){$.innerHTML=`<div class="msg">${tick?'<div class="tick" aria-hidden="true">✓</div>':''}<h1>${tx(tick?'def':'def')}</h1><p>${esc(tx(k))}</p><a class="btn" href="/">${esc(tx('back'))}</a></div>`;}
function form(){
  let d='';try{d=S.date?new Date(S.date+'T12:00:00').toLocaleDateString(LOC[L]||'fr-FR',{day:'numeric',month:'long',year:'numeric'}):''}catch(e){}
  $.innerHTML=`<h1>${greet('t',S.first)}</h1><p class="sub">${esc(tx('sub'))}</p>
  ${S.label?`<div class="svc"><i></i><div><b>${esc(S.label)}</b>${d?`<span>${esc(d)}</span>`:''}</div></div>`:''}
  <p class="lab" id="lb">${esc(tx('note'))}</p><div class="scale" role="radiogroup" aria-labelledby="lb" id="sc"></div>
  <div class="ends"><span>${esc(tx('lo'))}</span><span>${esc(tx('hi'))}</span></div><div class="mood" id="md"></div>
  <p class="lab">${esc(tx('cm'))} <em>${esc(tx('opt'))}</em></p><textarea id="tx" rows="4" maxlength="600" placeholder="${esc(tx('ph'))}"></textarea><div class="cnt"><span id="ct">0</span> / 600</div>
  <p class="lab" style="margin-top:14px">${esc(tx('nm'))}</p><div class="nm">
   ${S.full?`<label><input type="radio" name="nm" value="a" checked><span><bdi>${esc(S.full)}</bdi></span></label>`:''}
   ${S.first&&S.first!==S.full?`<label><input type="radio" name="nm" value="b"${S.full?'':' checked'}><span><bdi>${esc(S.first)}</bdi></span></label>`:''}
   <label><input type="radio" name="nm" value="c"${S.first?'':' checked'}><span>${esc(tx('vc'))}</span></label></div>
  <button class="send" id="go" disabled>${esc(tx('send'))}</button><p class="err" id="er" role="alert" hidden></p><p class="fine">${esc(tx('fine'))}</p>`;
  const sc=document.getElementById('sc'),md=document.getElementById('md'),go=document.getElementById('go');
  const paint=(n,h)=>[...sc.children].forEach((b,i)=>{b.setAttribute('aria-checked',String(!h&&i+1===score));b.classList.toggle('in',h?i+1<=n:i+1<score)});
  const mood=()=>{md.textContent=score?tx('mood')[score<=4?0:score<=6?1:score<=8?2:3]:''};
  for(let i=1;i<=10;i++){const b=document.createElement('button');b.type='button';b.textContent=i;b.setAttribute('role','radio');b.setAttribute('aria-checked','false');b.setAttribute('aria-label',i+' / 10');
    b.onclick=()=>{score=i;paint(i);mood();go.disabled=false};if(matchMedia('(hover:hover)').matches)b.onmouseenter=()=>paint(i,true);sc.append(b)}
  sc.onmouseleave=()=>paint(score);score=0;
  document.getElementById('tx').oninput=e=>{document.getElementById('ct').textContent=e.target.value.length};
  go.onclick=()=>{
    go.disabled=true;const er=document.getElementById('er');er.hidden=true;
    const body={score,text:document.getElementById('tx').value,name:(document.querySelector('input[name=nm]:checked')||{}).value||'c'};
    fetch(API+'/api/rv/'+CODE,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body),credentials:'omit'}).then(r=>r.json().then(j=>({s:r.status,j}))).then(({s,j})=>{
      if(j&&j.ok)return thanks(j);
      if(j&&(j.error==='done'))return msg('done');
      if(j&&j.error==='expired')return msg('expired');
      er.textContent=tx('err');er.hidden=false;go.disabled=false;
    }).catch(()=>{const er=document.getElementById('er');er.textContent=tx('err');er.hidden=false;go.disabled=false});
  };
}
function thanks(j){
  const g=j.state==='pub'&&j.g&&/^https:\/\//.test(j.g)?`<div class="g"><p>${esc(tx('gq'))}</p><a class="btn" href="${esc(j.g)}" target="_blank" rel="noopener noreferrer">${esc(tx('gb'))} ↗</a></div>`:'';
  $.innerHTML=`<div class="msg"><div class="tick" aria-hidden="true">✓</div><h1>${greet('thx',S.first)}</h1><p>${esc(tx(j.state==='pub'?'ok':'hold'))}</p>${g}<a class="back" href="/">${esc(tx('back'))}</a></div>`;
  scrollTo(0,0);
}
const ql=(new URLSearchParams(location.search).get('l')||'').toLowerCase();
if(!CODE){setLang(ql);msg('invalid');return}
fetch(API+'/api/rv/'+CODE,{credentials:'omit'}).then(r=>r.json()).then(j=>{
  S=j;setLang(I[ql]?ql:(j.lang||'fr'));document.title='Sabor Voyage';
  if(j.state==='open')form();else msg(j.state==='done'?'done':j.state==='expired'?'expired':'invalid');
}).catch(()=>{setLang(ql);msg('err')});
})();
