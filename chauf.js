/* Voiture avec chauffeur privé, à l'heure. Trois pages : /chauffeur-prive (recherche), /chauffeur-prive/offre, /chauffeur-prive/reservation.
   Ville + durée + point de prise en charge (Google Places, comme Transfers) + date et heure ; prix fixe par ville et durée (admin > Chauffeur privé).
   Aucun prix n'est calculé ici pour être payé : le serveur recalcule tout à la réservation. Les textes sont écrits en français (voir i18n-dict.js). */
(function(){
const {esc,money,payAmt,curNote,iso,addDays}=K;
const DURS=['d2','d5','d8','d12'],KM0={d2:50,d5:100,d8:200,d12:500};
const LAB={d2:'Jusqu\'à 2 h',d5:'4 à 5 h',d8:'7 à 8 h',d12:'Jusqu\'à 12 h'};
const SLOGAN='Votre voiture, votre chauffeur, à l\'heure.';
const TXT=s=>window.I18N?I18N.t(s):s;
const nrm=x=>String(x||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
const num=v=>{const x=parseFloat(String(v).replace(',','.'));return isFinite(x)&&x>0?x:null};
const today=()=>iso(new Date());
const C={city:'',dur:'d5',pick:null,date:iso(addDays(new Date(),7)),time:'09:00',c:{fn:'',ln:'',mail:'',cc:'+212',tel:''},pax:2,sign:'',signTouched:false,notes:'',pay:'full',ok:false,t0:0};
const KIC={
 pin:'<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>',
 ok:'<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>',
 lock:'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>'
};
/* ---------- réglages (admin > Chauffeur privé) ---------- */
function conf(){
  const c=(SV.tarif||[]).find(x=>x.id==='chauf')||{},km={},base={};
  DURS.forEach(d=>{km[d]=num((c.km||{})[d])||KM0[d];base[d]=num((c.base||{})[d])});
  const cities=(Array.isArray(c.cities)?c.cities:[]).map(r=>{const p={};DURS.forEach(d=>p[d]=num((r.p||{})[d])||base[d]);return {city:String(r.city||''),p}}).filter(r=>r.city);
  return {on:![false,0,'0','off','non'].includes(c.on),km,base,cities,lead_h:c.lead_h==null?12:Math.max(0,+c.lead_h),lead:(c.lead_h==null?12:Math.max(0,+c.lead_h))*60,km_extra:c.km_extra>0?+c.km_extra:5,over_h:String(c.over_h||''),end_city:String(c.end_city||''),slogan:String(c.slogan||'')};
}
const offered=()=>{const c=conf();return c.on?c.cities.filter(r=>DURS.some(d=>r.p[d]>0)):[]};
const priceOf=(city,d)=>{const r=conf().cities.find(x=>nrm(x.city)===nrm(city));return r&&r.p[d]>0?r.p[d]:null};
const manager=()=>window.Transfer?Transfer.manager():{n:'Sabor Voyage',tel:'',watel:'',wa:'/contact'};
const dfr=d=>new Date(d+'T12:00').toLocaleDateString(window.I18N?I18N.LOC:'fr-FR',{weekday:'short',day:'numeric',month:'short'});
const still=()=>{try{return matchMedia('(prefers-reduced-motion: reduce)').matches}catch(e){return false}};
function leadErr(){
  if(!C.date)return '';const lead=conf().lead,f=ms=>new Date(ms).toLocaleString('sv-SE',{timeZone:'Africa/Casablanca'}).slice(0,16);
  if(!(lead>0&&C.date+' '+C.time<f(Date.now()+lead*6e4)))return '';
  const e=f(Date.now()+lead*6e4);
  return 'Le chauffeur se réserve au moins '+conf().lead_h+' h à l\'avance. Le plus tôt possible : '+e.slice(8,10)+'/'+e.slice(5,7)+' à '+e.slice(11,16)+'.';
}
/* ---------- recherche ---------- */
function search(){
  const cs=offered(),cf=conf();
  if(!cs.length)return '<section class="ch-hero"><div class="ch-ph" role="img" aria-label=""></div><div class="ch-in"><div class="ch-card"><p class="ch-kick">Mise à disposition · Tout le Maroc</p><h1>Voiture avec chauffeur privé</h1><p class="ch-sub">Ce service ouvre bientôt.</p><p>Écrivez-nous sur WhatsApp : nous organisons votre journée avec chauffeur.</p><a class="btn wa" href="'+esc(manager().wa)+'" target="_blank" rel="noopener">Écrire sur WhatsApp</a></div></div></section>';
  if(!C.city||!cs.some(r=>nrm(r.city)===nrm(C.city)))C.city=cs[0].city;
  if(!priceOf(C.city,C.dur))C.dur=DURS.find(d=>priceOf(C.city,d))||'d5';
  const durs=DURS.map(d=>{const p=priceOf(C.city,d),k=cf.km[d];return '<button type="button" class="ch-dur'+(C.dur===d?' on':'')+'" data-dur="'+d+'"'+(p?'':' disabled')+' aria-pressed="'+(C.dur===d)+'"><b>'+LAB[d]+'</b><small>'+k+' km inclus</small></button>'}).join('');
  const acf=(k,lab,ph,val)=>'<div class="tb-f tb-ac"><label><span>'+lab+'</span><input data-ac="'+k+'" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" placeholder="'+ph+'" value="'+esc(val)+'"></label><ul class="tb-list" role="listbox" hidden></ul></div>';
  const slogan=cf.slogan||SLOGAN;
  return '<section class="ch-hero"><div class="ch-ph" role="img" aria-label=""></div><div class="ch-in"><form class="tb ch-card" novalidate>'
   +'<p class="ch-kick">Mise à disposition · Tout le Maroc</p><h1>Voiture avec chauffeur privé</h1><p class="ch-sub">À l\'heure</p>'
   +acf('city','Ville de prise en charge','Choisissez une ville',C.city)
   +'<div class="ch-durs" role="group" aria-label="Durée">'+durs+'</div>'
   +acf('pick','Point de prise en charge','Hôtel, riad, adresse, gare, aéroport…',C.pick?C.pick.name:'')
   +'<div class="tb-f tb-d"><label><span>Date et heure</span><span class="tb-dt">'+Cal.date('data-k="date"',C.date,{min:today()})+Cal.time('data-k="time"',C.time)+'</span></label></div>'
   +'<p class="tb-err" role="alert" hidden></p><button class="btn ch-go">Afficher les offres</button></form></div></section>'
   +'<section class="ch-band"><div class="wrap"><h2>'+esc(slogan)+'</h2><p>Partout au Maroc.</p>'
   +'<ul class="ch-pts"><li><b>Chauffeur professionnel</b><span>Il vous accueille avec votre nom.</span></li><li><b>Véhicule confortable</b><span>Propre et choisi par notre équipe.</span></li><li><b>Prix clair, tout compris</b><span>Chauffeur, carburant et kilomètres inclus. Rien à régler sur place.</span></li></ul>'
   +'<div class="ch-cities">'+cs.map(r=>'<span>'+esc(r.city)+'</span>').join('')+'</div></div></section>';
}
function mountSearch(){
  const f=document.querySelector('.ch-card');if(!f||f.tagName!=='FORM')return;
  const err=t=>{const e=f.querySelector('.tb-err');e.textContent=t;e.hidden=!t};
  const cityList=q=>{const n=nrm(q);return offered().map(r=>r.city).filter(c=>!n||nrm(c).includes(n)||nrm(q)===nrm(C.city))};
  function show(inp){
    const k=inp.dataset.ac,ul=inp.closest('.tb-ac').querySelector('.tb-list');let res=[],head='';
    if(k==='city'){const q=inp.value===C.city?'':inp.value;res=cityList(q).map(c=>({id:'c:'+c,name:c,city:'',type:'city'}));head='<li class="tb-h" role="presentation">Villes</li>'}
    else{
      const q=inp.value.trim(),loc=Loc.search(C.pick?'':inp.value,C.city,'','').filter(l=>!q||true);
      res=(q?loc:loc.filter(l=>nrm(l.city)===nrm(C.city))).slice(0,8);head=!q?'<li class="tb-h" role="presentation">'+esc(C.city)+'</li>':'';
      if(q.length>=3&&window.Geo){clearTimeout(inp._t);inp._t=setTimeout(()=>{Geo.search(q,null).then(x=>{
        if(inp.value.trim()!==q||document.activeElement!==inp)return;const seen=new Set(res.map(r=>r.name.toLowerCase()));x=x.filter(r=>!seen.has(r.name.toLowerCase())).slice(0,6);
        draw(ul,[...res,...x],head,x.length?res.length:-1)}).catch(()=>{})},220)}
    }
    draw(ul,res,head,-1);inp.setAttribute('aria-expanded',String(!ul.hidden));
  }
  function draw(ul,res,head,extAt){
    ul._res=res;ul._i=-1;
    ul.innerHTML=head+res.map((l,i)=>(i===extAt?'<li class="tb-h" role="presentation">Autres adresses</li>':'')+'<li role="option" data-i="'+i+'">'+KIC.pin+'<span><b'+(l.type==='city'?'':' class="notranslate"')+'>'+esc(l.name)+'</b>'+(l.type==='city'?'':'<small>'+esc((l.ext?(l.kind?l.kind+' · ':'')+(l.sub||l.city):(Loc.LABEL[l.type]||'Lieu')+' · '+l.city))+'</small>')+'</span></li>').join('');
    ul.hidden=!res.length;
  }
  const hide=inp=>{const ul=inp.closest('.tb-ac').querySelector('.tb-list');ul.hidden=true;inp.setAttribute('aria-expanded','false')};
  function pick(inp,l){
    if(inp.dataset.ac==='city'){C.city=l.name;C.pick=null;page();return}
    if(l.g&&l.lat==null){inp.value=l.name;hide(inp);Geo.resolve(l).then(x=>{if(inp.value===l.name)pick(inp,x)}).catch(()=>err('Adresse introuvable, essayez une autre proposition.'));return}
    C.pick=l;inp.value=l.name;hide(inp);err('')}
  f.addEventListener('focusin',e=>{if(e.target.dataset.ac){e.target.select();show(e.target)}});
  f.addEventListener('input',e=>{const i=e.target;if(i.dataset.ac==='pick'){C.pick=null;show(i)}else if(i.dataset.ac==='city')show(i)});
  f.addEventListener('focusout',e=>{const i=e.target;if(i.dataset&&i.dataset.ac)setTimeout(()=>{if(document.activeElement!==i)hide(i);if(i.dataset.ac==='city'&&!offered().some(r=>nrm(r.city)===nrm(i.value)))i.value=C.city},160)});
  f.addEventListener('mousedown',e=>{if(e.target.closest('.tb-list'))e.preventDefault()});
  f.addEventListener('click',e=>{const li=e.target.closest('.tb-list li[data-i]');if(li&&!li.parentNode.hidden){const ul=li.parentNode;pick(ul.closest('.tb-ac').querySelector('input'),ul._res[+li.dataset.i]);return}
    const d=e.target.closest('[data-dur]');if(d&&!d.disabled){C.dur=d.dataset.dur;f.querySelectorAll('[data-dur]').forEach(b=>{b.classList.toggle('on',b===d);b.setAttribute('aria-pressed',String(b===d))})}});
  f.addEventListener('keydown',e=>{const i=e.target;if(!i.dataset||!i.dataset.ac)return;const ul=i.closest('.tb-ac').querySelector('.tb-list'),items=[...ul.querySelectorAll('li[data-i]')];
    if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(ul.hidden)show(i);ul._i=Math.max(0,Math.min(items.length-1,(ul._i??-1)+(e.key==='ArrowDown'?1:-1)));items.forEach((x,n)=>x.classList.toggle('on',n===ul._i))}
    else if(e.key==='Enter'&&!ul.hidden&&items.length){e.preventDefault();pick(i,ul._res[Math.max(0,ul._i)])}else if(e.key==='Escape')hide(i)});
  f.addEventListener('change',e=>{const t=e.target;if(t.dataset&&t.dataset.k){C[t.dataset.k]=t.value;if(t.dataset.k==='date'||t.dataset.k==='time')err(leadErr())}});
  f.addEventListener('submit',async e=>{
    e.preventDefault();const i=f.querySelector('[data-ac=pick]'),q=i.value.trim();
    if(!C.pick&&q){let p=Loc.search(q,C.city,'','')[0];
      if(!p&&window.Geo){try{const x=await Geo.search(q,null);p=x[0]&&(x[0].lat!=null?x[0]:await Geo.resolve(x[0]))}catch(_){}}
      if(!p){err('Lieu introuvable : choisissez une proposition dans la liste.');i.focus();return}C.pick=p;i.value=p.name}
    if(!C.pick){err('Indiquez le point de prise en charge.');i.focus();return}
    if(!priceOf(C.city,C.dur)){err('Cette durée n\'est pas proposée dans cette ville. Écrivez-nous sur WhatsApp.');return}
    if(!C.date||C.date<today()){err('Choisissez une date à venir.');return}
    const le=leadErr();if(le){err(le);return}
    err('');window.Stats&&Stats.step('chauf');SVgo('chauffeur-prive/offre')});
}
/* ---------- offre ---------- */
const crumbs=n=>'<div class="ch-crumbs">'+['Recherche','Offre','Réservation'].map((c,i)=>(i?'<i></i>':'')+'<span class="'+(i<n?'ok':i===n?'on':'')+'">'+(i+1)+' · '+c+'</span>').join('')+'</div>';
function recap(){const k=conf().km[C.dur];return '<div class="ch-recap"><div><small>Prise en charge</small><span class="notranslate">'+esc(C.pick.name)+'</span>, '+esc(C.city)+'</div><div><small>Quand</small>'+esc(dfr(C.date))+' · '+esc(C.time)+'</div><div><small>Durée</small>'+LAB[C.dur]+' · '+k+' km inclus</div><a class="ch-edit" href="/chauffeur-prive">Modifier</a></div>'}
function over(){const c=conf(),l=[];if(c.over_h)l.push('<li><b>Heure en plus</b><span>'+esc(c.over_h)+'</span></li>');l.push('<li><b>Kilomètre en plus</b><span>'+payAmt(c.km_extra)+' / km</span></li>');return l.length?'<ul class="ch-over">'+l.join('')+'</ul>':''}
function offer(){
  const p=priceOf(C.city,C.dur),k=conf().km[C.dur];
  return '<div class="wrap ch-pg">'+crumbs(1)+recap()+'<article class="ch-offer"><div class="ch-pic" role="img" aria-label=""><span>Voiture avec chauffeur privé</span></div><div class="ch-bd"><h2>Chauffeur privé · '+LAB[C.dur]+'</h2><p class="ch-mut">Véhicule confortable avec chauffeur dédié</p>'
   +'<div class="ch-specs"><div><small>Durée</small><b>'+LAB[C.dur]+'</b></div><div><small>Kilométrage</small><b>'+k+' km</b></div></div>'
   +'<ul class="ch-inc">'+['Chauffeur professionnel dédié','Carburant et péages inclus',k+' km inclus','Attente et arrêts libres pendant la durée','Remboursement intégral si annulation plus de 5 jours avant'].map(x=>'<li>'+KIC.ok+'<span>'+x+'</span></li>').join('')+'</ul>'+over()
   +'<div class="ch-price"><b>'+money(p)+'</b></div>'+(conf().end_city?'<p class="ch-mut">'+esc(conf().end_city)+'</p>':'')+'<button class="btn ch-cta" data-ch-next>Choisir cette offre</button></div></article>'
   +'</div>';
}
/* ---------- réservation ---------- */
/* offre flash (flash.js) : remise sur le prix de la durée, à la date choisie ; le serveur applique la même règle */
function sums(){const p0=priceOf(C.city,C.dur),p=window.Flash&&C.date&&p0?Flash.total('chauf','',C.date,p0).price:p0,dd=window.Promo?Promo.disc(p,'chauf',C.pay):0;return {p,p0,fl:Math.round((p0-p)*100)/100,dd,S:K.split(p,dd,C.pay),dep:K.split(p,dd,'dep').dep}}
function sumBox(){
  const {p,p0,fl,dd,S}=sums(),k=conf().km[C.dur],row=(a,b)=>'<p class="trow"><span>'+a+'</span><span>'+b+'</span></p>';
  return '<aside class="ch-sum"><h3>Votre réservation</h3>'+row('Service','Voiture avec chauffeur privé')+row('Prise en charge','<span class="notranslate">'+esc(C.pick.name)+'</span>, '+esc(C.city))+row('Quand',esc(dfr(C.date))+' · '+esc(C.time))+row('Passagers',C.pax)+row('Durée',LAB[C.dur])+row('Kilométrage',k+' km')
   +'<div class="ch-due">'+row('Chauffeur privé · '+LAB[C.dur],payAmt(p0))+(fl?row('Offre flash','−'+payAmt(fl)):'')+(dd?row('Remise (code promo)','−'+payAmt(dd)):'')+row('Total',payAmt(S.net))+K.dueBox(S,'k-duebox tduebox','Reste à payer au chauffeur')+row('Km supplémentaires',payAmt(conf().km_extra)+' / km')+'<p class="ch-mut ch-xk">Au-delà du kilométrage inclus, à régler au chauffeur.</p></div>'
   +'<button class="btn ch-cta" data-ch-pay>'+KIC.lock+'<span>Réserver maintenant</span></button><p class="ch-secure">'+KIC.lock+' Paiement sécurisé par Payzone</p></aside>';
}
function book(){
  const c=C.c,{S,dep}=sums(),net=S.net;
  if(window.Promo)Promo.attach({kind:'chauf',email:()=>C.c.mail,redraw:()=>page()});
  return '<div class="wrap ch-pg">'+crumbs(2)+'<div class="ch-book"><div class="ch-form"><h2>Détails du passager</h2><p class="ch-mut">Nous vous informons par e-mail, et nous vous contactons directement en cas de changement.</p>'
   +'<div class="tgrid"><label class="tf"><span>Prénom</span><input data-c="fn" autocomplete="given-name" value="'+esc(c.fn)+'"></label><label class="tf"><span>Nom</span><input data-c="ln" autocomplete="family-name" value="'+esc(c.ln)+'"></label></div>'
   +'<label class="tf"><span>E-mail</span><input data-c="mail" type="email" autocomplete="email" value="'+esc(c.mail)+'"></label>'
   +'<div class="tf"><span id="ch-tel-l">Téléphone (WhatsApp de préférence)</span><div class="ttel">'+Phone.html({value:c.cc,iso:c.iso})+'<input data-c="tel" type="tel" autocomplete="tel-national" inputmode="tel" placeholder="6 12 34 56 78" aria-labelledby="ch-tel-l" value="'+esc(c.tel)+'"></div></div>'
   +'<label class="tf"><span>Nombre de passagers</span><select data-ch="pax">'+[1,2,3,4,5,6,7,8].map(n=>'<option value="'+n+'"'+(C.pax===n?' selected':'')+'>'+n+'</option>').join('')+'</select></label>'
   +'<hr><h2>Détails supplémentaires</h2><p class="ch-mut">Ajoutez des notes pour le chauffeur ou personnalisez la pancarte d\'accueil.</p>'
   +'<label class="tf"><span>Notes pour le chauffeur</span><textarea data-ch="notes" rows="3" maxlength="500" placeholder="Vol, nombre de bagages, siège enfant…">'+esc(C.notes)+'</textarea></label>'
   +'<label class="tf"><span>Pancarte d\'accueil</span><input data-ch="sign" maxlength="60" placeholder="Le chauffeur accueillera le passager avec ce nom" value="'+esc(C.sign)+'"></label>'
   +'<div class="ch-sign"><div class="ch-board'+(C.sign?'':' e')+'" id="ch-board" data-fit>'+(C.sign?esc(C.sign):'—')+'</div><small>Le chauffeur tiendra cette pancarte à votre arrivée.</small></div>'
   +'<hr><h2>Paiement</h2>'+(window.Pay?Pay.methodsHtml():'')
   +'<fieldset class="k-pay"><legend>Combien payer maintenant</legend><label class="k-opt'+(C.pay==='full'?' on':'')+'"><input type="radio" name="chpay" value="full"'+(C.pay==='full'?' checked':'')+'><span><b>Tout payer maintenant</b><small>'+payAmt(net)+' par carte</small></span></label>'
   +'<label class="k-opt'+(C.pay==='dep'?' on':'')+'"><input type="radio" name="chpay" value="dep"'+(C.pay==='dep'?' checked':'')+'><span><b>Acompte de 30 %</b>'+K.splitTxt(dep,net-dep,'au chauffeur')+'</span></label></fieldset>'+curNote()
   +(window.Promo?Promo.html('chauf',C.pay):'')+'<p class="ch-mut ch-cx"><b>Annulation.</b> Remboursement intégral si vous annulez plus de 5 jours avant la prise en charge. Dans les 5 jours qui précèdent, l\'agence conserve le montant déjà payé.</p>'
   +'<label class="tok"><input type="checkbox" data-ok'+(C.ok?' checked':'')+'><span>J\'ai lu et j\'accepte les <a href="/conditions" data-cgv>conditions générales de vente</a>.</span></label><p class="k-cd"><a href="/conditions/chauffeur">Conditions de ce service</a></p><p class="tb-err" role="alert" hidden></p></div>'+sumBox()+'</div></div>'
   +'<div class="bar bar-due"><span class="bd"><small>À payer maintenant</small><b>'+payAmt(S.due)+'</b></span><button class="btn" data-ch-pay>Réserver maintenant</button></div>';
}
/* ---------- page ---------- */
function ready(){return C.pick&&C.city&&priceOf(C.city,C.dur)}
function page(step){
  const V=document.getElementById('view');
  step=step||C.step||'search';C.step=step;
  if(step!=='search'&&!ready()){C.step='search';SVgo('chauffeur-prive',true);return}
  V.innerHTML=step==='offre'?offer():step==='reservation'?book():search();
  document.body.classList.toggle('has-bar',step==='reservation');
  if(step==='search')mountSearch();
  if(step==='reservation')fit();
  return step;
}
function fit(){const b=document.getElementById('ch-board');if(!b)return;const n=Math.max(6,(b.textContent||'').length),w=(b.clientWidth||260)-24;b.style.fontSize=Math.max(13,Math.min(30,w/(n*.64)))+'px'}
const V=document.getElementById('view');
V.addEventListener('input',e=>{const t=e.target;if(!t.closest('.ch-pg'))return;
  if(t.dataset.c){C.c[t.dataset.c]=t.value;if(t.dataset.iso)C.c.iso=t.dataset.iso;if(!C.signTouched&&(t.dataset.c==='fn'||t.dataset.c==='ln')){C.sign=((C.c.fn||'')+' '+(C.c.ln||'')).trim();const s=V.querySelector('[data-ch=sign]');if(s)s.value=C.sign;board()}}
  if(t.dataset.ch==='notes')C.notes=t.value;
  if(t.dataset.ch==='pax')C.pax=Math.max(1,Math.min(8,+t.value||1));
  if(t.dataset.ch==='sign'){C.sign=t.value;C.signTouched=true;board()}});
function board(){const b=document.getElementById('ch-board');if(!b)return;b.textContent=C.sign||'—';b.classList.toggle('e',!C.sign);fit()}
V.addEventListener('change',e=>{const t=e.target;if(!t.closest('.ch-pg'))return;
  if(t.name==='chpay'){C.pay=t.value;page('reservation')}if(t.dataset.ok!=null)C.ok=t.checked});
V.addEventListener('click',e=>{
  if(!e.target.closest('.ch-pg,.bar'))return;
  if(e.target.closest('[data-ch-next]')){C.t0=Date.now();SVgo('chauffeur-prive/reservation');return}
  if(!e.target.closest('[data-ch-pay]'))return;
  const btn=e.target.closest('[data-ch-pay]'),err=t=>{const x=V.querySelector('.ch-form .tb-err');if(x){x.textContent=t;x.hidden=!t;if(t)x.scrollIntoView({block:'center',behavior:still()?'auto':'smooth'})}};
  const c=C.c;
  if(!c.fn.trim()||!c.ln.trim()){err('Indiquez votre prénom et votre nom.');return}
  if(!/^\S+@\S+\.\S+$/.test(c.mail.trim())){err('Vérifiez l\'adresse e-mail.');return}
  {const pb=window.Phone?Phone.problem(c.iso||'MA',c.tel,c.cc||'+212'):(c.tel.replace(/\D/g,'').length<6?'Indiquez un numéro de téléphone.':'');if(pb){err(pb);return}}
  if(!C.ok){err('Cochez la case des conditions générales pour continuer.');K.needOk();return}
  if(window.Promo&&Promo.unapplied()){err('Appliquez votre code promo, ou videz le champ.');return}
  if(window.Promo&&Promo.blocked(C.pay)){err('Ce code n\'est valable que si vous payez tout maintenant. Choisissez « Tout payer maintenant ».');return}
  const le=leadErr();if(le){err(le);return}
  const {p,dd,S}=sums(),lab=btn.innerHTML,pl=l=>({id:l.id,name:l.name,city:l.city,type:l.type,lat:l.lat,lng:l.lng});
  V.querySelectorAll('[data-ch-pay]').forEach(b=>b.disabled=true);btn.textContent='Redirection vers le paiement sécurisé…';
  window.Stats&&Stats.step('go');
  Pay.start((window.Stats||{pay:x=>x}).pay({kind:'chauf',city:C.city,dur:C.dur,pick:pl(C.pick),d:C.date,t:C.time,sign:C.sign,pax:C.pax,notes:C.notes,pay:C.pay,expect:S.net,expect_due:S.due,promo:window.Promo?Promo.code('chauf'):'',
    customer:{name:(c.fn+' '+c.ln).trim(),email:c.mail.trim(),phone:((c.cc||'')+' '+c.tel).trim()},accepted:true,lang:window.I18N?I18N.L:'fr',el:Date.now()-(C.t0||Date.now()),website:''}))
   .then(r=>{if(!r.ok){V.querySelectorAll('[data-ch-pay]').forEach(b=>b.disabled=false);btn.innerHTML=lab;err(Pay.errText(r))}});
});
addEventListener('resize',fit);
window.Chauf={page,offered,conf,labels:LAB,state:C};
})();
