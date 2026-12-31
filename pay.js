/* Paiement : démarre la réservation sur le serveur (qui recalcule le prix et ouvre la page Payzone)
   et affiche le résultat au retour. Le navigateur n'a aucun pouvoir de confirmer un paiement :
   il demande l'état au serveur, qui l'a vérifié auprès de Payzone. */
(function(){
const {esc,money,payAmt}=K;
const API=()=>window.SV_API||'https://admin.saborvoyage.com';
const wa=()=>{const t=String((SV.site||{}).wa||(SV.site||{}).tel1||'').replace(/\D/g,'');return t?'https://wa.me/'+t:'/contact'};
const J=r=>r.json().then(j=>({ok:r.ok,status:r.status,j}),()=>({ok:false,status:r.status,j:{}}));
/* Lista propia de metodos de pago (circulos). El servidor solo ofrece los activados y con proveedor listo; el elegido se vuelve a validar al reservar. */
const LBL={card:['Carte bancaire','Visa, Mastercard, carte marocaine'],gpay:['Google Pay',''],apple:['Apple Pay',''],paypal:['PayPal','']};
let M=['card'],sel='card';
/* Apple Pay solo se ofrece donde el aparato puede usarlo (Safari en iPhone, iPad o Mac con Apple Pay); en el resto no sale, para no dar una opcion que falla. */
function canApple(){try{return !!(window.ApplePaySession&&ApplePaySession.canMakePayments())}catch(e){return false}}
fetch(API()+'/api/pay/methods',{credentials:'omit'}).then(r=>r.ok?r.json():null).then(j=>{
  if(j&&Array.isArray(j.methods)&&j.methods.some(m=>m.id==='apple'))document.querySelectorAll('[data-apple]').forEach(e=>e.hidden=false);
  if(j&&Array.isArray(j.methods)&&j.methods.length){M=j.methods.map(m=>m.id).filter(id=>LBL[id]&&(id!=='apple'||canApple()));if(!M.includes(sel))sel=M[0]||'card'}}).catch(()=>{});
function methodsHtml(){
  if(M.length<2)return '';
  const T=x=>window.I18N?I18N.t(x):x;
  return '<fieldset class="k-pay k-meth"><legend>'+T('Moyen de paiement')+'</legend>'+M.map(id=>'<label class="k-opt'+(sel===id?' on':'')+'"><input type="radio" name="pmeth" value="'+id+'"'+(sel===id?' checked':'')+'><span><b>'+T(LBL[id][0])+'</b>'+(LBL[id][1]?'<small>'+T(LBL[id][1])+'</small>':'')+'</span></label>').join('')+'</fieldset><p class="k-meth-note"'+(sel==='apple'?'':' hidden')+'>'+T('Sur la page de paiement qui s\'ouvre, touchez le bouton Apple Pay.')+'</p>';
}
document.addEventListener('change',e=>{const t=e.target;if(!t||t.name!=='pmeth')return;sel=t.value;
  /* otros escuchadores pueden volver a dibujar el paso con el valor anterior: se sincroniza el DOM actual con lo elegido */
  setTimeout(()=>{document.querySelectorAll('.k-meth input[name=pmeth]').forEach(i=>{i.checked=i.value===sel;i.closest('.k-opt').classList.toggle('on',i.checked)});document.querySelectorAll('.k-meth-note').forEach(n=>n.hidden=sel!=='apple')},0)});
function start(payload){
  payload=Object.assign({method:sel},payload);
  return fetch(API()+'/api/booking',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload),credentials:'omit'}).then(J)
   .then(r=>{if(r.ok&&r.j.pay_url){location.href=r.j.pay_url;return {ok:true}}if(r.j.code==='promo'&&window.Promo)Promo.reset();return {ok:false,code:r.j.code||'',msg:r.j.error||'',total:r.j.total}})
   .catch(()=>({ok:false,code:'net'}));
}
function errText(r){
  if(r.code==='method')return 'Ce moyen de paiement n\'est pas disponible. Choisissez la carte bancaire.';
  if(r.code==='closed')return 'Le paiement en ligne n\'est pas encore ouvert. Écrivez-nous sur WhatsApp pour réserver.';
  if(r.code==='lead')return r.msg;
  if(r.code==='net')return 'Le service de paiement ne répond pas. Rien n\'a été débité. Réessayez dans un instant.';
  if(r.code==='gateway'){const T=x=>window.I18N?I18N.t(x):x,n=String((SV.site||{}).wa||(SV.site||{}).tel1||'').trim();
    return T('Le paiement en ligne est momentanément indisponible. Rien n\'a été débité. Réservez par WhatsApp, nous confirmons tout de suite :')+(n?' '+n:'')}
  if(r.code==='price')return 'Le prix a changé : le nouveau total est '+payAmt(r.total)+'. Rechargez la page pour le voir.';
  return r.msg||'La réservation n\'a pas pu être enregistrée. Rien n\'a été débité.';
}
let timer=0;
function page(ref,k){
  const V=document.getElementById('view');let n=0;clearTimeout(timer);
  const shell=(ic,h,body,cls)=>{V.innerHTML='<div class="wrap tp"><section class="tcard tdone '+(cls||'')+'"><div class="k-tick" aria-hidden="true">'+ic+'</div><h2>'+h+'</h2>'+body+'</section></div>'};
  const recap=d=>'<p>Référence <b>'+esc(d.ref)+'</b>'+(d.code?'<br>Code <b>'+esc(d.code)+'</b>':'')+'<br>'+esc(d.label)+(d.car?'<br><span class="notranslate">'+esc(d.car)+'</span> <span>ou similaire, selon disponibilité</span>':'')+'</p>';
  const docs=d=>(d.invoices&&d.invoices.length)?'<div class="tdone-docs">'+d.invoices.map(i=>'<a class="btn" href="'+esc(i.url)+'" target="_blank" rel="noopener" download><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0l-4-4m4 4l4-4M5 20h14"/></svg><span>'+(i.type==='AV'?'Télécharger l\'avoir':'Télécharger ma facture')+'</span><small>'+esc(i.n)+' · PDF</small></a>').join('')+'</div>':'';
  const ctr=d=>d.contract?'<div class="tdone-docs"><a class="btn" href="'+esc(d.contract)+'" target="_blank" rel="noopener" download><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0l-4-4m4 4l4-4M5 20h14"/></svg><span>Télécharger mon contrat</span><small>PDF</small></a></div>':'';
  const back='<a class="btn" href="/">Retour à l\'accueil</a>';
  const msg=d=>d.test?'<p class="note"><b>Mode test.</b> Aucun paiement réel n\'a eu lieu.</p>':'';
  const retry=d=>'<p class="tdone-a"><button class="btn" data-retry>Reprendre le paiement</button> <a class="btn ghost" href="'+esc(wa())+'" target="_blank" rel="noopener">Nous écrire sur WhatsApp</a></p>';
  function draw(d){
    if(d.status==='paid'){window.Promo&&Promo.done();
      shell('✓','Réservation confirmée',recap(d)+'<p>Payé en ligne : <b>'+payAmt(d.paid)+'</b>'+(d.balance>0?'. Reste à régler sur place : <b>'+payAmt(d.balance)+'</b>':'')+'.</p><p>Le bon de réservation part à <b>'+esc(d.email)+'</b>. Pensez à regarder les courriers indésirables.</p>'+ctr(d)+docs(d)+msg(d)+back);
    }else if(d.status==='pending'&&n<14){
      shell('…','Confirmation du paiement',recap(d)+'<p>Nous attendons la confirmation de Payzone. Cela prend quelques secondes.</p>');
      timer=setTimeout(poll,3000);
    }else if(d.status==='pending'){
      shell('!','Paiement non confirmé',recap(d)+'<p>Nous n\'avons pas encore reçu la confirmation de Payzone. Si votre banque vous a débité, le bon arrive par e-mail dès la confirmation. Sinon, vous pouvez reprendre le paiement ; si un second débit avait lieu, nous le remboursons.</p>'+retry(d)+msg(d),'warn');
    }else if(d.status==='failed'||d.status==='expired'){
      shell('×','Paiement non abouti',recap(d)+'<p>Le paiement a été refusé ou annulé. <b>Rien n\'a été débité</b> et la réservation n\'est pas confirmée.</p>'+retry(d)+msg(d),'warn');
    }else{
      shell('×','Réservation annulée',recap(d)+'<p>Cette réservation n\'est plus active. Pour toute question, écrivez-nous sur WhatsApp.</p><p><a class="btn" href="'+esc(wa())+'" target="_blank" rel="noopener">WhatsApp</a></p>');
    }
  }
  function poll(){n++;fetch(API()+'/api/booking/'+encodeURIComponent(ref)+'?k='+encodeURIComponent(k),{credentials:'omit'}).then(J).then(r=>{
    if(r.ok)draw(r.j);else shell('!','Réservation introuvable','<p>Ce lien n\'est pas valide. Vérifiez votre e-mail ou écrivez-nous sur WhatsApp.</p>'+back)})
   .catch(()=>{if(n<14){timer=setTimeout(poll,3000)}else shell('!','Connexion impossible','<p>Impossible de joindre le serveur. Votre réservation n\'est pas perdue : le bon arrive par e-mail si le paiement a abouti.</p>'+back)})}
  V.onclick=e=>{if(!e.target.closest('[data-retry]'))return;e.target.disabled=true;
    fetch(API()+'/api/booking/'+encodeURIComponent(ref)+'/pay?k='+encodeURIComponent(k),{method:'POST',credentials:'omit'}).then(J).then(r=>{
      if(r.ok&&r.j.pay_url)location.href=r.j.pay_url;else{e.target.disabled=false;alert(r.j.error||(window.I18N?I18N.t('Impossible de reprendre le paiement.'):'Impossible de reprendre le paiement.'))}})};
  shell('…','Un instant','<p>Vérification de votre réservation…</p>');poll();
}
window.Pay={start,errText,page,methodsHtml};
})();
