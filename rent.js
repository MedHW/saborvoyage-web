/* Location de voitures. Deux pages : /location-voitures (aéroport, dates, catégories) et /location-voitures/reservation.
   Une catégorie « ou similaire », boîte manuelle ou automatique, prix par tranche de 24 heures (admin > Location de voitures).
   Les prix viennent déjà calculés du serveur (SV.rent) ; il les recalcule à la réservation, rien n'est cru du navigateur.
   Textes en français, traductions dans i18n-rent.js et i18n-de.js… */
(function(){
const {esc,money,payAmt,curNote,iso,addDays}=K;
const CATS={eco:['Économique',['sandero','logan','picanto']],com:['Compacte',['clio']],suv:['SUV',['duster']],fam:['Familiale',['jogger','doblo']],van:['Minibus',['staria','scudo']]};
const MODEL={sandero:'Dacia Sandero',logan:'Dacia Logan',picanto:'Kia Picanto',clio:'Renault Clio',duster:'Dacia Duster',jogger:'Dacia Jogger',doblo:'Fiat Doblò',staria:'Hyundai Staria',scudo:'Fiat Scudo'};
/* photos recomposées à partir d'images de Wikimedia Commons : la licence demande de citer les auteurs */
const CRED=[["Dacia Sandero","Mihnea Lazăr","https://commons.wikimedia.org/wiki/File:Dacia_Sandero_2023_Front_1_%28cropped%29.jpg"],["Dacia Logan","ROCostiTheBunnyCZ","https://commons.wikimedia.org/wiki/File:2021_Dacia_Logan_III_%28front_angle_view%29.jpg"],["Kia Picanto","LuvsMG481","https://commons.wikimedia.org/wiki/File:2025_Kia_Picanto_Sport_front.jpg"],["Renault Clio","Calreyn88","https://commons.wikimedia.org/wiki/File:2024_Renault_Clio_Evolution_E-Tech_HEV_Auto.jpg"],["Dacia Duster","Mihnea Lazăr","https://commons.wikimedia.org/wiki/File:Dacia_Duster_2025_Front_1_%28cropped%29.jpg"],["Dacia Jogger","DieselFordMondeo","https://commons.wikimedia.org/wiki/File:2023_Dacia_Jogger_Expression_-_999cc_110PS_TCe_Petrol_-_Glacier_White_-_01-05-2023_-_Front_Right.jpg"],["Fiat Doblò","Alexander-93","https://commons.wikimedia.org/wiki/File:2024_Fiat_Dobl%C3%B2_Mk3_IMG_2377.jpg"],["Hyundai Staria","LuvsMG481","https://commons.wikimedia.org/wiki/File:2024_Hyundai_Staria_Plus_2.2_Turbo_Diesel_front.jpg"],["Fiat Scudo","Alexander Migl","https://commons.wikimedia.org/wiki/File:Fiat_Scudo_%282024%29_IMG_3540.jpg"]];
const pic=m=>'img/voitures/'+m+'.webp';
const today=()=>iso(new Date());
const R={cat:'',gear:'a',air:'rak',d1:iso(addDays(new Date(),7)),h1:'10:00',d2:iso(addDays(new Date(),11)),h2:'10:00',mod:'',seat:0,flight:'',drv:false,ok:false,pay:'full',c:{fn:'',ln:'',mail:'',cc:'+212',tel:''},step:'search',t0:0};
const svg=(p,c)=>'<svg class="rc-i'+(c||'')+'" viewBox="0 0 24 24" aria-hidden="true">'+p+'</svg>';
const IC={
 m:svg('<path d="M5 6v12M12 6v12M19 6v6M5 12h14"/><circle cx="5" cy="4.4" r="1.6"/><circle cx="12" cy="4.4" r="1.6"/><circle cx="19" cy="4.4" r="1.6"/><circle cx="5" cy="19.6" r="1.6"/><circle cx="12" cy="19.6" r="1.6"/>'),
 a:svg('<rect x="3.5" y="2.5" width="7" height="19" rx="3.5"/><circle cx="7" cy="17.6" r="2" fill="currentColor"/><path d="M15.5 7V2.8h2a1.3 1.3 0 0 1 0 2.6h-2M15.5 14v-4l3 4v-4M15.5 21.2V17h1.2a2.1 2.1 0 0 1 0 4.2z" stroke-width="1.4"/>'),
 km:svg('<path d="M7.5 8.5a3.5 3.5 0 1 0 0 7c3.5 0 5.5-7 9-7a3.5 3.5 0 1 1 0 7c-3.5 0-5.5-7-9-7z"/>'),
 air:svg('<path d="M3 20h18M4 13.5l3 1.5 12.5-4.5a1.7 1.7 0 0 0-1.2-3.2L14 9 8 4.5 6 5.2 9.5 10.6 6.5 11.7 4.5 10.5z"/>'),
 ins:svg('<path d="M12 3l7.5 2.8v5.4c0 4.6-3.1 8-7.5 9.8-4.4-1.8-7.5-5.2-7.5-9.8V5.8z"/><path d="M8.8 12l2.3 2.3 4.2-4.5"/>'),
 seat:svg('<circle cx="11" cy="5" r="2.3"/><path d="M7 9.5l1 7.5h7l1.5 4M8 13h6.5M6 21h7"/>'),
 lock:'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>'
};
/* une voiture de profil, la clé au-dessus : le signe de la location, le même que dans la barre du mobile et l'admin */
const MARK='<svg class="rc-mark" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.3 19.6H3.2a1 1 0 0 1-1-1v-2.3c0-.7.5-1.3 1.2-1.5l3.2-.8 2.1-2.4a2 2 0 0 1 1.5-.7h4.2a2 2 0 0 1 1.5.7l2.3 2.5 2.3.6a1.7 1.7 0 0 1 1.3 1.7v2.2a1 1 0 0 1-1 1h-1.1M8.7 19.6h6.6M6.6 14h11.4M12 10.9V14"/><circle cx="6.5" cy="19.6" r="2.1"/><circle cx="17.5" cy="19.6" r="2.1"/><circle cx="7.6" cy="4.6" r="2.5"/><path d="M10.1 4.6h8.3v2.6M15.3 4.6v2"/></svg>';
/* ---------- réglages et prix ---------- */
const conf=()=>SV.rent&&Array.isArray(SV.rent.cats)?SV.rent:null;
const cats=()=>{const c=conf();return c&&c.on?c.cats.filter(x=>CATS[x.id]):[]};
const catOf=id=>cats().find(x=>x.id===id)||null;
const rate=(c,g)=>c&&c[g]>0?+c[g]:null;
const airs=()=>{const c=conf();return (c&&window.Loc?c.air:[]).map(id=>Loc.get(id)).filter(Boolean)};
const at=(d,h)=>Date.parse(d+'T'+h+':00Z');
const days=()=>{const c=conf()||{},m=(at(R.d2,R.h2)-at(R.d1,R.h1))/6e4;return m<=0?0:Math.max(1,Math.ceil((m-(c.grace_min||0))/1440))};
const jours=n=>n+(n>1?' jours':' jour');
const eur=n=>String(n).replace(/\B(?=(\d{3})+$)/g,'\u202f')+' €';
const names=id=>CATS[id][1].map(m=>MODEL[m]).join(', ');
const places=c=>c.id==='fam'?'Jusqu\'à '+c.seats+' places':c.seats+' places';
const manager=()=>window.Transfer?Transfer.manager():{wa:'/contact'};
const dfr=d=>new Date(d+'T12:00').toLocaleDateString(window.I18N?I18N.LOC:'fr-FR',{weekday:'short',day:'numeric',month:'short'});
const still=()=>{try{return matchMedia('(prefers-reduced-motion: reduce)').matches}catch(e){return false}};
/* dates impossibles : message court, le serveur applique les mêmes règles */
function dateErr(){
  const c=conf();if(!c)return '';const n=days(),f=new Date(Date.now()+c.lead_h*36e5).toLocaleString('sv-SE',{timeZone:'Africa/Casablanca'}).slice(0,16);
  if(n<1)return 'Le retour doit être après le départ.';
  if(R.d1+' '+R.h1<f)return 'La voiture se réserve au moins '+c.lead_h+' h à l\'avance. Pour un départ plus proche, écrivez-nous sur WhatsApp.';
  if(n<c.min_days)return 'Location de '+c.min_days+' jours minimum.';
  if(n>c.max_days)return 'Location de '+c.max_days+' jours maximum en ligne. Écrivez-nous sur WhatsApp.';
  return '';
}
/* le retour suit le départ : jamais avant lui */
function fix(k){if(at(R.d2,R.h2)>at(R.d1,R.h1))return;R.d2=iso(addDays(new Date(R.d1+'T12:00'),1));if(k!=='h2')R.h2=R.h1}
/* ---------- morceaux ---------- */
function gears(c,sel){
  const n=days()||1;
  return '<div class="rc-gears" role="group" aria-label="Boîte de vitesses">'+['m','a'].filter(g=>c['g'+g]!==false).map(g=>{const p=rate(c,g);
    return '<button type="button" class="rc-gear" data-rc="'+c.id+'" data-g="'+g+'"'+(sel?' aria-pressed="'+(sel===g)+'"':'')+(sel&&!p?' disabled':'')+'>'+IC[g]+'<span><small>'+(g==='m'?'Manuelle':'Automatique')+'</small>'
     +(p?'<b>'+money(p*n)+'</b><small>'+money(p)+' / 24 h</small>':'<b class="q">Prix sur demande</b>')+'</span></button>'}).join('')+'</div>';
}
function finder(){
  const c=conf();
  return '<section class="rc-find"><label class="rc-f"><span>Lieu de prise en charge</span><select data-r="air">'+airs().map(a=>'<option value="'+esc(a.id)+'"'+(a.id===R.air?' selected':'')+'>'+esc(a.name)+'</option>').join('')+'</select></label>'
   +'<div class="rc-f rc-dt"><span>Départ</span><span class="tb-dt">'+Cal.date('data-r="d1"',R.d1,{min:today(),label:'Départ'})+Cal.time('data-r="h1"',R.h1,{label:'Départ'})+'</span></div>'
   +'<div class="rc-f rc-dt"><span>Retour</span><span class="tb-dt">'+Cal.date('data-r="d2"',R.d2,{min:R.d1,label:'Retour'})+Cal.time('data-r="h2"',R.h2,{label:'Retour'})+'</span></div>'
   +'<div class="rc-dur" aria-live="polite"><b>'+jours(days())+'</b><span>'+(c.grace_min>0?'Facturation par tranche de 24 heures, '+c.grace_min+' min offertes au retour.':'Facturation par tranche de 24 heures.')+'</span></div>'
   +'<p class="tb-err rc-err" role="alert"'+(dateErr()?'':' hidden')+'>'+dateErr()+'</p></section>';
}
const incl=()=>'<ul class="rc-inc"><li>'+IC.km+'<span>Kilométrage illimité</span></li><li>'+IC.air+'<span>Livraison et reprise gratuites</span></li><li>'+IC.ins+'<span>Assurance tous risques</span></li>'+(conf().max_seats>0?'<li>'+IC.seat+'<span>Siège bébé gratuit</span></li>':'')+'</ul>';
const credits=()=>'<p class="rc-cred"><span>Images d\'illustration, créées à partir de photos de Wikimedia Commons (CC BY-SA 4.0)</span> <span class="notranslate">'+CRED.map(x=>esc(x[0])+', <a href="'+esc(x[2])+'" target="_blank" rel="noopener">'+esc(x[1])+'</a>').join(' · ')+'</span></p>';
/* ---------- choix de la voiture ---------- */
function search(){
  if(!conf()&&!(window.Store&&Store.state!=='wait'))return '<div class="wrap rc-pg"><h1>Location de voitures</h1><p class="rc-sub" role="status">Un instant…</p></div>';
  const L=cats();
  if(!L.length||!airs().length)return '<div class="wrap rc-pg"><h1>Location de voitures</h1><p class="rc-sub">Écrivez-nous sur WhatsApp : nous vous réservons une voiture.</p><p><a class="btn wa" href="'+esc(manager().wa)+'" target="_blank" rel="noopener">Écrire sur WhatsApp</a></p></div>';
  if(!airs().some(a=>a.id===R.air))R.air=airs()[0].id;
  return '<div class="wrap rc-pg"><header class="rc-head">'+MARK+'<h1>Location de voitures</h1><p class="rc-sub">Elle vous attend à l\'aéroport.</p></header>'+finder()+incl()
   +'<section class="rc-list">'+L.map(c=>'<article class="rc-car"><div class="rc-ph"><img src="'+pic(CATS[c.id][1][0])+'" alt="" width="800" height="334" loading="lazy"></div><div><h2>'+CATS[c.id][0]+'</h2><p class="rc-sp"><span class="notranslate">'+esc(names(c.id))+'</span> <span>ou similaire, selon disponibilité</span></p><p class="rc-sp">'+places(c)+'</p></div>'+gears(c)+'</article>').join('')+'</section>'+credits()+'</div>';
}
/* ---------- réservation ---------- */
function sums(){const p=rate(catOf(R.cat),R.gear)*days(),dd=window.Promo?Promo.disc(p,'rent',R.pay):0;return {p,dd,S:K.split(p,dd,R.pay),dep:K.split(p,dd,'dep').dep}}
const row=(a,b,cl)=>'<p class="trow'+(cl||'')+'"><span>'+a+'</span><span>'+b+'</span></p>';
function sumBox(c){
  const {p,dd,S}=sums(),a=airs().find(x=>x.id===R.air);
  return '<aside class="ch-sum"><h3>Votre réservation</h3>'+row('Voiture','<span>'+CATS[c.id][0]+'</span>, <span>'+(R.gear==='m'?'Manuelle':'Automatique')+'</span>')+'<p class="rc-sim"><span class="notranslate">'+esc(names(c.id))+'</span> <span>ou similaire, selon disponibilité</span></p>'+row('Prise en charge',esc(a.name))
   +row('Départ',esc(dfr(R.d1))+' · '+esc(R.h1))+row('Retour',esc(dfr(R.d2))+' · '+esc(R.h2))+row('Durée',jours(days()))+(R.seat?row('Sièges bébé',R.seat):'')
   +'<div class="ch-due">'+row(payAmt(rate(c,R.gear))+' × '+days(),payAmt(p))+(dd?row('Remise (code promo)','−'+payAmt(dd)):'')+row('Total',payAmt(S.net))+K.dueBox(S,'k-duebox tduebox','Reste à payer sur place')+'</div>'
   +'<button class="btn ch-cta" data-rc-pay>'+IC.lock+'<span>Réserver maintenant</span></button><p class="ch-secure">'+IC.lock+' <span>Paiement sécurisé par Payzone</span></p></aside>';
}
function book(){
  const c=catOf(R.cat),cf=conf(),t=R.c,L=CATS[c.id][1];if(!L.includes(R.mod))R.mod=L[0];
  const {S,dep}=sums();
  if(window.Promo)Promo.attach({kind:'rent',email:()=>R.c.mail,redraw:()=>page()});
  return '<div class="wrap rc-pg rc-bk"><p class="rc-back"><a href="/location-voitures">Toutes les voitures</a></p><header class="rc-head"><h1>'+CATS[c.id][0]+'</h1><p class="rc-sub"><span class="notranslate">'+esc(names(c.id))+'</span> <span>ou similaire, selon disponibilité</span> · <span>'+places(c)+'</span></p></header>'
   +'<div class="ch-book"><div class="ch-form"><div class="rc-gal"><img src="'+pic(R.mod)+'" alt="'+esc(MODEL[R.mod])+'" width="800" height="334">'+(L.length>1?'<div class="rc-mods notranslate">'+L.map(m=>'<button type="button" data-rm="'+m+'" aria-pressed="'+(m===R.mod)+'">'+esc(MODEL[m])+'</button>').join('')+'</div>':'')+'</div>'
   +gears(c,R.gear)+finder()
   +'<div class="rc-rows"><div class="rc-row"><div><b>Livraison et reprise</b><small>À l\'aéroport choisi</small></div><span>Gratuit</span></div>'
   +'<div class="rc-row"><div><b>Assurance tous risques</b><small>Franchise de '+eur(c.fr)+'</small></div><span>Incluse</span></div>'
   +'<div class="rc-row"><div><b>Kilométrage</b></div><span>Illimité</span></div>'
   +(cf.max_seats>0?'<div class="rc-row"><div><b>Sièges bébé</b><small>Gratuits, '+cf.max_seats+' au maximum</small></div><div class="rc-step"><button type="button" data-rs="-1" aria-label="Retirer un siège bébé"'+(R.seat<1?' disabled':'')+'>−</button><output>'+R.seat+'</output><button type="button" data-rs="1" aria-label="Ajouter un siège bébé"'+(R.seat>=cf.max_seats?' disabled':'')+'>+</button></div></div>':'')+'</div>'
   +'<hr><h2>Le conducteur</h2><div class="tgrid"><label class="tf"><span>Prénom</span><input data-rf="fn" autocomplete="given-name" value="'+esc(t.fn)+'"></label><label class="tf"><span>Nom</span><input data-rf="ln" autocomplete="family-name" value="'+esc(t.ln)+'"></label></div>'
   +'<label class="tf"><span>E-mail</span><input data-rf="mail" type="email" autocomplete="email" value="'+esc(t.mail)+'"></label>'
   +'<div class="tf"><span id="rc-tel-l">Téléphone (WhatsApp de préférence)</span><div class="ttel">'+Phone.html({value:t.cc,iso:t.iso})+'<input data-rf="tel" type="tel" autocomplete="tel-national" inputmode="tel" placeholder="6 12 34 56 78" aria-labelledby="rc-tel-l" value="'+esc(t.tel)+'"></div></div>'
   +'<label class="tf"><span>Numéro de vol (facultatif)</span><input data-r="flight" maxlength="20" autocapitalize="characters" placeholder="AT 765" value="'+esc(R.flight)+'"></label>'
   +'<label class="tok"><input type="checkbox" data-rdrv'+(R.drv?' checked':'')+'><span>J\'ai '+cf.min_age+' ans ou plus et mon permis a plus de '+cf.lic_years+' ans.</span></label>'
   +'<hr><h2>Paiement</h2>'+(window.Pay?Pay.methodsHtml():'')
   +'<fieldset class="k-pay"><legend>Combien payer maintenant</legend><label class="k-opt'+(R.pay==='full'?' on':'')+'"><input type="radio" name="rcpay" value="full"'+(R.pay==='full'?' checked':'')+'><span><b>Tout payer maintenant</b><small>'+payAmt(S.net)+' par carte</small></span></label>'
   +'<label class="k-opt'+(R.pay==='dep'?' on':'')+'"><input type="radio" name="rcpay" value="dep"'+(R.pay==='dep'?' checked':'')+'><span><b>Acompte de 30 %</b>'+K.splitTxt(dep,Math.round((S.net-dep)*100)/100,'sur place')+'</span></label></fieldset>'+curNote()
   +(window.Promo?Promo.html('rent',R.pay):'')+'<p class="ch-mut ch-cx"><b>Annulation.</b> <span>Remboursement intégral si vous annulez plus de 5 jours avant la prise en charge. Dans les 5 jours qui précèdent, l\'agence conserve le montant déjà payé.</span></p>'
   +'<label class="tok"><input type="checkbox" data-ok'+(R.ok?' checked':'')+'><span>J\'ai lu et j\'accepte les <a href="/conditions" data-cgv>conditions générales de vente</a>.</span></label>'
   +'<label class="tok rc-tok"><input type="checkbox" data-rok'+(R.rok?' checked':'')+'><span>J\'ai lu et j\'accepte les <a href="/conditions/location" data-crent>conditions de location de voitures</a>.</span></label><p class="tb-err rc-perr" role="alert" hidden></p></div>'+sumBox(c)+'</div>'+credits()+'</div>'
   +'<div class="bar bar-due"><span class="bd"><small>À payer maintenant</small><b>'+payAmt(S.due)+'</b></span><button class="btn" data-rc-pay>Réserver maintenant</button></div>';
}
/* ---------- page ---------- */
const V=document.getElementById('view');
const on=()=>!!V.querySelector('.rc-pg');
function page(step){
  step=step||R.step||'search';R.step=step;
  const wait=!conf()&&!(window.Store&&Store.state!=='wait');
  if(step==='reservation'&&!wait&&!rate(catOf(R.cat),R.gear)){R.step='search';SVgo('location-voitures',true);return}
  const keep=on()&&V.querySelector(':focus'),kf=keep&&['rc','g','rm','rs','rf','r'].filter(k=>keep.dataset[k]!=null).map(k=>'[data-'+k+'="'+keep.dataset[k]+'"]').join('');
  V.innerHTML=step==='reservation'&&!wait?book():search();
  document.body.classList.toggle('has-bar',step==='reservation'&&!wait);
  if(kf){const e=V.querySelector(kf);if(e&&!e.disabled)e.focus({preventScroll:true})}
}
V.addEventListener('input',e=>{const t=e.target;if(!t.closest('.rc-pg'))return;
  if(t.dataset.rf){R.c[t.dataset.rf]=t.value;if(t.dataset.iso)R.c.iso=t.dataset.iso}
  if(t.dataset.c==='cc'){R.c.cc=t.value;if(t.dataset.iso)R.c.iso=t.dataset.iso}
  if(t.dataset.r==='flight')R.flight=t.value});
V.addEventListener('change',e=>{const t=e.target,k=t.dataset&&t.dataset.r;if(!t.closest('.rc-pg'))return;
  if(k==='air'){R.air=t.value;page()}
  else if(['d1','h1','d2','h2'].includes(k)&&t.value){const cal=document.activeElement;R[k]=t.value;fix(k);page();const b=V.querySelector('[data-r="'+k+'"]');if(b&&cal)b.parentNode.querySelector('.cal-b').focus({preventScroll:true})}
  else if(t.name==='rcpay'){R.pay=t.value;page()}
  else if(t.dataset.ok!=null)R.ok=t.checked;
  else if(t.dataset.rok!=null)R.rok=t.checked;
  else if(t.dataset.rdrv!=null)R.drv=t.checked});
V.addEventListener('click',e=>{
  if(!on())return;const q=s=>e.target.closest(s),g=q('[data-rc]'),m=q('[data-rm]'),s=q('[data-rs]');
  if(g){const c=catOf(g.dataset.rc);
    if(!rate(c,g.dataset.g)){window.open(manager().wa,'_blank','noopener');return}
    R.gear=g.dataset.g;
    if(R.step==='reservation'){page();return}
    const er=dateErr();if(er){const x=V.querySelector('.rc-err');if(x)x.scrollIntoView({block:'center',behavior:still()?'auto':'smooth'});return}
    if(R.cat!==c.id){R.cat=c.id;R.mod=''}R.t0=Date.now();window.Stats&&Stats.step('rent');SVgo('location-voitures/reservation');return}
  if(m){R.mod=m.dataset.rm;page();return}
  if(s){R.seat=Math.max(0,Math.min(conf().max_seats,R.seat+ +s.dataset.rs));page();return}
  const btn=q('[data-rc-pay]');if(btn)pay(btn)});
function pay(btn){
  const c=R.c,err=t=>{const x=V.querySelector('.rc-perr');if(x){x.textContent=t;x.hidden=!t;if(t)x.scrollIntoView({block:'center',behavior:still()?'auto':'smooth'})}};
  const de=dateErr();if(de){err(de);return}
  if(!c.fn.trim()||!c.ln.trim()){err('Indiquez votre prénom et votre nom.');return}
  if(!/^\S+@\S+\.\S+$/.test(c.mail.trim())){err('Vérifiez l\'adresse e-mail.');return}
  {const pb=window.Phone?Phone.problem(c.iso||'MA',c.tel,c.cc||'+212'):(c.tel.replace(/\D/g,'').length<6?'Indiquez un numéro de téléphone.':'');if(pb){err(pb);return}}
  if(!R.drv){err('Confirmez l\'âge et le permis du conducteur.');return}
  if(!R.ok){err('Cochez la case des conditions générales pour continuer.');K.needOk();return}
  if(!R.rok){err('Cochez la case des conditions de location pour continuer.');K.needOk('.rc-tok');return}
  if(window.Promo&&Promo.unapplied()){err('Appliquez votre code promo, ou videz le champ.');return}
  if(window.Promo&&Promo.blocked(R.pay)){err('Ce code n\'est valable que si vous payez tout maintenant. Choisissez « Tout payer maintenant ».');return}
  err('');const {S}=sums(),lab=btn.innerHTML,all=v=>V.querySelectorAll('[data-rc-pay]').forEach(b=>b.disabled=v);
  all(true);btn.textContent='Redirection vers le paiement sécurisé…';window.Stats&&Stats.step('go');
  Pay.start((window.Stats||{pay:x=>x}).pay({kind:'rent',cat:R.cat,gear:R.gear,air:R.air,d:R.d1,t:R.h1,rd:R.d2,rt:R.h2,seat:R.seat,flight:R.flight,driver:true,pay:R.pay,expect:S.net,expect_due:S.due,promo:window.Promo?Promo.code('rent'):'',
    customer:{name:(c.fn+' '+c.ln).trim(),email:c.mail.trim(),phone:((c.cc||'')+' '+c.tel).trim()},accepted:true,rent_ok:true,terms:conf().terms_v||'',lang:window.I18N?I18N.L:'fr',el:Date.now()-(R.t0||Date.now()),website:''}))
   .then(r=>{if(!r.ok){all(false);btn.innerHTML=lab;err(Pay.errText(r))}});
}
/* le catalogue répond (ou échoue) après l'ouverture directe de la page */
addEventListener('sv:data',()=>{if(on())page()});
window.Rent={page,state:R,conf,days,models:MODEL};
})();
